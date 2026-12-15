<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$key = $_GET['key'] ?? '';
if (!is_string($key) || !preg_match('/^[a-f0-9]{32}$/D', $key)) {
    http_response_code(404);
    exit('Image not found.');
}

try {
    $verified = read_verified_database_file($pdo, $key, 'public');
} catch (Throwable $exception) {
    error_log('Public file read failed: ' . $exception->getMessage());
    $verified = null;
}

if (!$verified) {
    http_response_code(404);
    exit('Image not found.');
}

$mime = (string) $verified['mime'];
$size = (int) $verified['size'];
$stream = $verified['stream'];

if (!preg_match('~^[a-zA-Z0-9!#$&^_.+-]+/[a-zA-Z0-9!#$&^_.+-]+$~D', $mime)) {
    $mime = 'application/octet-stream';
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) $size);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400');
fpassthru($stream);
fclose($stream);
exit;
