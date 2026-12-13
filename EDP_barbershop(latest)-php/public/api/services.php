<?php
/**
 * public/api/services.php
 * GET   — list services (everyone logged in; clients get active only)
 * POST  — add or edit a service (admin only)
 * PATCH — toggle a service active/inactive (admin only)
 */

declare(strict_types=1);
session_start();
require_once __DIR__ . '/../../db/barber_access.php';
header('Content-Type: application/json');
require_once __DIR__ . '/../../db/database.php';

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Not logged in.']);
    exit;
}

$user = $_SESSION['user'];
$isAdmin = $user['role'] === 'admin';
$pdo = get_pdo();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    echo json_encode(['ok' => true, 'services' => get_services($pdo, !$isAdmin)]);
    exit;
}

if (!$isAdmin) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Admins only.']);
    exit;
}

if ($method === 'DELETE') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $id = (int) ($body['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Choose a valid service.']);
        exit;
    }

    $find = $pdo->prepare('SELECT name, image_path FROM services WHERE id = :id');
    $find->execute([':id' => $id]);
    $service = $find->fetch(PDO::FETCH_ASSOC);
    if (!$service) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Service not found.']);
        exit;
    }

    $bookingCount = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE service_id = :id');
    $bookingCount->execute([':id' => $id]);
    if ((int) $bookingCount->fetchColumn() > 0) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'message' => 'This service has appointment records and cannot be deleted. Hide it to remove it from booking choices.']);
        exit;
    }

    try {
        delete_service($pdo, $id);
    } catch (Throwable $error) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'message' => 'Could not delete this service because it is still in use.']);
        exit;
    }

    $imagePath = (string) ($service['image_path'] ?? '');
    if ($imagePath !== '' && str_starts_with($imagePath, 'uploads/services/')) {
        $imageFile = __DIR__ . '/../' . $imagePath;
        if (is_file($imageFile)) unlink($imageFile);
    }
    echo json_encode(['ok' => true, 'message' => 'Service deleted.', 'id' => $id]);
    exit;
}

if ($method === 'POST') {
    $body = $_POST ?: (json_decode(file_get_contents('php://input'), true) ?? []);
    $name = trim((string) ($body['name'] ?? ''));
    $description = trim((string) ($body['description'] ?? ''));
    $price = (int) ($body['price'] ?? 0);
    $duration = (int) ($body['duration_minutes'] ?? 0);
    $category = (string) ($body['category'] ?? 'Adult');
    $action = (string) ($body['action'] ?? (isset($body['id']) ? 'update' : 'create'));
    if (!in_array($action, ['create', 'update'], true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Invalid service action.']);
        exit;
    }
    $id = $action === 'update' ? (int) ($body['id'] ?? 0) : 0;

    if ($action === 'update' && $id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'The service ID is missing. Reopen the service and try again.']);
        exit;
    }

    if (!in_array($category, ['Kids', 'Teenager', 'Adult'], true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Choose Kids, Teenager, or Adult.']);
        exit;
    }

    if ($name === '' || $price <= 0 || $duration <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Name, price, and duration are required.']);
        exit;
    }

    $existing = null;
    if ($id > 0) {
        $find = $pdo->prepare('SELECT id, image_path FROM services WHERE id = :id');
        $find->execute([':id' => $id]);
        $existing = $find->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'message' => 'Service not found.']);
            exit;
        }
    }

    $previousImage = (string) ($existing['image_path'] ?? '');
    $imagePath = !empty($body['remove_image']) ? '' : $previousImage;
    $uploadedImage = '';
    try {
        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['image'];
            if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
                throw new RuntimeException('Choose an image smaller than 2 MB.');
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if (!isset($extensions[$mime]) || @getimagesize($file['tmp_name']) === false) {
                throw new RuntimeException('Choose a valid JPG, PNG, or WebP image.');
            }
            $directory = __DIR__ . '/../uploads/services';
            if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
                throw new RuntimeException('Could not create the image folder.');
            }
            $uploadedImage = 'uploads/services/' . bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
            if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/../' . $uploadedImage)) {
                throw new RuntimeException('Could not save the image. Please try again.');
            }
            $imagePath = $uploadedImage;
        }
        if ($id > 0) {
            update_service($pdo, $id, $name, $description, $price, $duration, $imagePath, $category);
        } else {
            $id = create_service($pdo, $name, $description, $price, $duration, $imagePath, $category);
        }
    } catch (Throwable $error) {
        if ($uploadedImage !== '' && is_file(__DIR__ . '/../' . $uploadedImage)) unlink(__DIR__ . '/../' . $uploadedImage);
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => $error instanceof PDOException ? 'Could not save the service.' : $error->getMessage()]);
        exit;
    }
    if ($previousImage !== '' && $previousImage !== $imagePath && str_starts_with($previousImage, 'uploads/services/')) {
        $oldImageFile = __DIR__ . '/../' . $previousImage;
        if (is_file($oldImageFile)) unlink($oldImageFile);
    }
    echo json_encode(['ok' => true, 'message' => $action === 'update' ? 'Service updated.' : 'Service added.', 'action' => $action, 'id' => $id, 'category' => $category]);
    exit;
}

if ($method === 'PATCH') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $id = (int) ($body['id'] ?? 0);
    $active = (bool) ($body['active'] ?? true);

    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Invalid service.']);
        exit;
    }

    set_service_active($pdo, $id, $active);
    echo json_encode(['ok' => true, 'message' => 'Service updated.']);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);
