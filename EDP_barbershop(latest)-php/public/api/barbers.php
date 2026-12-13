<?php
/**
 * public/api/barbers.php
 * GET   — list barbers (everyone logged in; clients get active only)
 * POST  — add a new barber (admin only)
 * PATCH — toggle a barber active/inactive (admin only)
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
    echo json_encode(['ok' => true, 'barbers' => get_barbers($pdo, !$isAdmin)]);
    exit;
}

if (!$isAdmin) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Admins only.']);
    exit;
}

if ($method === 'POST') {
    $body = $_POST ?: (json_decode(file_get_contents('php://input'), true) ?? []);

    if (($body['action'] ?? '') === 'reset_password') {
        $token = (string) ($body['token'] ?? '');
        if (!isset($_SESSION['profile_token']) || !hash_equals($_SESSION['profile_token'], $token)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
            exit;
        }

        $id = (int) ($body['id'] ?? 0);
        $password = (string) ($body['password'] ?? '');
        $length = mb_strlen($password, 'UTF-8');
        if ($id <= 0 || $length < 8 || strlen($password) > 72 || str_contains($password, "\0")
            || !preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Use a password with at least 8 characters, including uppercase, lowercase, and a number.']);
            exit;
        }

        $account = $pdo->prepare("SELECT id FROM users WHERE barber_id = ? AND role = 'barber'");
        $account->execute([$id]);
        $accountId = $account->fetchColumn();
        if ($accountId === false) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'message' => 'No login account was found for this barber.']);
            exit;
        }

        $update = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ? AND role = 'barber'");
        $update->execute([password_hash($password, PASSWORD_BCRYPT), (int) $accountId]);
        echo json_encode(['ok' => true, 'message' => 'Barber password updated.']);
        exit;
    }

    $name = trim((string) ($body['name'] ?? ''));
    // Specialty remains in the legacy schema, but barber profiles now use a neutral bio only.
    $specialty = '';
    $bio = trim((string) ($body['bio'] ?? ''));

    if (($body['action'] ?? '') === 'update') {
        $id = (int) ($body['id'] ?? 0);
        $existingStmt = $pdo->prepare('SELECT * FROM barbers WHERE id = ?');
        $existingStmt->execute([$id]);
        $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
        if (!$existing || $name === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => !$existing ? 'Barber not found.' : 'A barber name is required.']);
            exit;
        }

        $newImagePath = null;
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
                $directory = __DIR__ . '/../uploads/barbers';
                if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
                    throw new RuntimeException('Could not create the image folder.');
                }
                $newImagePath = 'uploads/barbers/' . bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
                if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/../' . $newImagePath)) {
                    throw new RuntimeException('Could not save the image. Please try again.');
                }
            }
            update_barber($pdo, $id, $name, $specialty, $bio, $newImagePath);
            $requestedActive = array_key_exists('active', $body)
                ? filter_var($body['active'], FILTER_VALIDATE_BOOLEAN)
                : (bool) $existing['active'];
            if ((bool) $existing['active'] !== $requestedActive) {
                set_barber_active($pdo, $id, $requestedActive);
            }
            if ($newImagePath !== null && str_starts_with((string)$existing['image_path'], 'uploads/barbers/')) {
                $oldFile = __DIR__ . '/../' . $existing['image_path'];
                if (is_file($oldFile)) unlink($oldFile);
            }
        } catch (Throwable $error) {
            if ($newImagePath !== null && is_file(__DIR__ . '/../' . $newImagePath)) unlink(__DIR__ . '/../' . $newImagePath);
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => $error instanceof PDOException ? 'Could not update the barber.' : $error->getMessage()]);
            exit;
        }

        echo json_encode(['ok' => true, 'message' => 'Barber updated.']);
        exit;
    }

    if ($name === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'A barber name is required.']);
        exit;
    }

    $imagePath = '';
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
            $directory = __DIR__ . '/../uploads/barbers';
            if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
                throw new RuntimeException('Could not create the image folder.');
            }
            $imagePath = 'uploads/barbers/' . bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
            if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/../' . $imagePath)) {
                throw new RuntimeException('Could not save the image. Please try again.');
            }
        }
        $id = create_barber($pdo, $name, $specialty, $bio, $imagePath);
    } catch (Throwable $error) {
        if ($imagePath !== '' && is_file(__DIR__ . '/../' . $imagePath)) unlink(__DIR__ . '/../' . $imagePath);
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => $error instanceof PDOException ? 'Could not save the barber.' : $error->getMessage()]);
        exit;
    }

    echo json_encode(['ok' => true, 'message' => 'Barber added.', 'id' => $id]);
    exit;
}

if ($method === 'PATCH') {
    $body = $_POST ?: (json_decode(file_get_contents('php://input'), true) ?? []);
    $id = (int) ($body['id'] ?? 0);
    $active = (bool) ($body['active'] ?? true);

    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Invalid barber.']);
        exit;
    }

    set_barber_active($pdo, $id, $active);
    echo json_encode(['ok' => true, 'message' => 'Barber updated.']);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);
