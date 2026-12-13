<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../../db/barber_access.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../db/profile_validation.php';

function profile_error(int $code, string $message): never {
    http_response_code($code);
    echo json_encode(['ok' => false, 'message' => $message]);
    exit;
}
if (!isset($_SESSION['user'])) profile_error(401, 'Your session has expired. Sign in again before saving.');
if ($_SESSION['user']['role'] !== 'client') profile_error(403, 'Please sign in as a client.');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') profile_error(405, 'Method not allowed.');
$body = $_POST ?: json_decode(file_get_contents('php://input'), true);
if (!is_array($body) || array_is_list($body)) profile_error(400, 'Invalid request. Refresh the page and try again.');
foreach (['token', 'action', 'display_name', 'current_password', 'new_password', 'confirm_password'] as $field) {
    if (isset($body[$field]) && !is_string($body[$field])) profile_error(400, 'Invalid form details. Please try again.');
}
if (!is_string($body['token'] ?? null) || !isset($_SESSION['profile_token']) || !hash_equals($_SESSION['profile_token'], $body['token'])) profile_error(403, 'Refresh the page and try again.');
try {
$pdo = get_pdo();
$id = (int) $_SESSION['user']['id'];
if (($body['action'] ?? '') === 'photo') {
    $file = $_FILES['image'] ?? null;
    if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) profile_error(400, 'Choose a photo up to 2 MB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $size = @getimagesize($file['tmp_name']);
    if (!isset($extensions[$mime]) || !$size) profile_error(400, 'Choose a valid JPG, PNG or WebP photo.');
    if ($size[0] > 6000 || $size[1] > 6000) profile_error(400, 'Choose a photo no larger than 6000 pixels on each side.');
    $directory = __DIR__ . '/../uploads/profiles';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) throw new RuntimeException('Cannot create photo folder');
    $imagePath = 'uploads/profiles/' . bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/../' . $imagePath)) throw new RuntimeException('Cannot save photo');
    try {
        $stmt = $pdo->prepare("UPDATE users SET image_path = ? WHERE id = ? AND role = 'client'");
        $stmt->execute([$imagePath, $id]);
        if ($stmt->rowCount() !== 1) throw new RuntimeException('Account missing');
    } catch (Throwable $error) {
        unlink(__DIR__ . '/../' . $imagePath);
        throw $error;
    }
    echo json_encode(['ok' => true, 'message' => 'Profile photo updated.', 'image_path' => $imagePath]);
} elseif (($body['action'] ?? '') === 'details') {
    $name = trim((string) ($body['display_name'] ?? ''));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 60) profile_error(400, 'Enter a display name with 2–60 characters.');
    $stmt = $pdo->prepare("UPDATE users SET display_name = :name WHERE id = :id AND role = 'client'");
    $stmt->execute([':name' => $name, ':id' => $id]);
    $_SESSION['user']['display_name'] = $name;
    echo json_encode(['ok' => true, 'message' => 'Your profile has been updated.', 'display_name' => $name]);
} elseif (($body['action'] ?? '') === 'password') {
    $current = (string) ($body['current_password'] ?? '');
    $password = (string) ($body['new_password'] ?? '');
    if ($current === '' || str_contains($current, "\0")) profile_error(400, 'Enter your current password.');
    $attempts = $_SESSION['profile_password_attempts'] ?? ['count' => 0, 'started' => time()];
    if (time() - $attempts['started'] >= 300) $attempts = ['count' => 0, 'started' => time()];
    if ($attempts['count'] >= 5) {
        header('Retry-After: ' . max(1, 300 - (time() - $attempts['started'])));
        profile_error(429, 'Too many incorrect attempts. Wait five minutes before trying again.');
    }
    $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ? AND role = 'client'");
    $stmt->execute([$id]);
    $hash = $stmt->fetchColumn();
    if (!$hash) profile_error(401, 'Your account could not be found. Please sign in again.');
    if (!password_verify($current, $hash)) {

        $attempts['count']++;
        $_SESSION['profile_password_attempts'] = $attempts;
        profile_error(400, 'Your current password is incorrect.');
    }
    $validationError = profile_password_error($current, $password, $body['confirm_password'] ?? '');
    if ($validationError !== null) profile_error(400, $validationError);
    if (password_verify($password, $hash)) profile_error(400, 'Choose a password different from your current password.');
    update_client_password($pdo, $id, $password);
    unset($_SESSION['profile_password_attempts']);

    session_regenerate_id(true);
    echo json_encode(['ok' => true, 'message' => 'Your password has been changed.']);
} else {
    profile_error(400, 'Choose a valid profile action.');
}
} catch (Throwable $error) {
    error_log('Profile update failed: ' . $error->getMessage());
    profile_error(500, 'We could not save your changes. Please try again shortly.');
}
