<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(404);
    exit('Project file not found.');
}

$statement = $pdo->prepare('SELECT project_attachment_path, project_attachment_name, project_attachment_mime, project_attachment_size FROM projects WHERE id=:id');
$statement->execute(['id' => $id]);
$attachment = $statement->fetch();
$relativePath = $attachment['project_attachment_path'] ?? '';
$filename = $attachment['project_attachment_name'] ?? '';

if (
    !$attachment
    || !is_string($relativePath)
    || !is_string($filename)
    || $filename === ''
) {
    http_response_code(404);
    exit('Project file not found.');
}

$safeFilename = preg_replace('/[\r\n"\\\\]/', '_', $filename) ?? 'project-file';
$fallbackFilename = preg_replace('/[^A-Za-z0-9._ -]/', '_', $safeFilename) ?: 'project-file';
$mime = (string) ($attachment['project_attachment_mime'] ?? '');
if (!preg_match('~^[a-zA-Z0-9!#$&^_.+-]+/[a-zA-Z0-9!#$&^_.+-]+$~D', $mime)) {
    $mime = 'application/octet-stream';
}

if (preg_match('~^stored/([a-f0-9]{32})\.[a-z0-9]+$~D', $relativePath, $matches)) {
    try {
        $verified = read_verified_database_file($pdo, $matches[1], 'private');
    } catch (Throwable $exception) {
        error_log('Private file read failed: ' . $exception->getMessage());
        $verified = null;
    }

    if (!$verified) {
        http_response_code(404);
        exit('Project file not found.');
    }

    $storedMime = (string) $verified['mime'];
    $size = (int) $verified['size'];
    $lob = $verified['stream'];
    if (is_string($storedMime) && preg_match('~^[a-zA-Z0-9!#$&^_.+-]+/[a-zA-Z0-9!#$&^_.+-]+$~D', $storedMime)) {
        $mime = $storedMime;
    }

    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $fallbackFilename . '"; filename*=UTF-8\'\'' . rawurlencode($safeFilename));
    header('Content-Length: ' . (string) $size);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    try {
        fpassthru($lob);
        fclose($lob);
    } catch (Throwable $exception) {
        error_log('Verified private file stream failed: ' . $exception->getMessage());
        http_response_code(503);
    }
    exit;
}

if (!preg_match('~^private_uploads/[a-f0-9]{32}\.[a-z0-9]+$~D', $relativePath)) {
    http_response_code(404);
    exit('Project file not found.');
}

$storageDirectory = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'private_uploads');
$filePath = realpath(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
if (
    $storageDirectory === false
    || $filePath === false
    || !str_starts_with($filePath, $storageDirectory . DIRECTORY_SEPARATOR)
    || !is_file($filePath)
    || !is_readable($filePath)
) {
    http_response_code(404);
    exit('Project file not found.');
}

header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $fallbackFilename . '"; filename*=UTF-8\'\'' . rawurlencode($safeFilename));
header('Content-Length: ' . (string) filesize($filePath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($filePath);
