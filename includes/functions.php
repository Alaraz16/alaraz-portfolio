<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/upload.php';

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    if (request_exceeds_post_max_size()) {
        flash('error', 'The complete upload request is larger than PHP post_max_size (' . ini_get('post_max_size') . '). Increase post_max_size in C:\\xampp\\php\\php.ini and restart Apache.');
        header('Location: ' . basename($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
        exit;
    }

    $submitted = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted) || !hash_equals(csrf_token(), $submitted)) {
        http_response_code(419);
        exit('Your session expired. Go back, refresh the page, and try again.');
    }
}

function require_admin(): void
{
    if (empty($_SESSION['admin_id'])) {
        header('Location: login.php');
        exit;
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function take_flash(): ?array
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return $message;
}

function allow_public_submission(string $form, int $limit = 3, int $window = 600): bool
{
    $now = time();
    $attempts = $_SESSION['public_submission_attempts'][$form] ?? [];
    $attempts = array_values(array_filter(
        $attempts,
        static fn ($timestamp): bool => is_numeric($timestamp) && (int) $timestamp > $now - $window
    ));

    if (count($attempts) >= $limit) {
        $_SESSION['public_submission_attempts'][$form] = $attempts;
        return false;
    }

    $attempts[] = $now;
    $_SESSION['public_submission_attempts'][$form] = $attempts;

    return true;
}

function php_size_bytes(string $value): int
{
    $value = trim($value);
    if ($value === '') {
        return 0;
    }

    $unit = strtolower(substr($value, -1));
    $number = (float) $value;
    if ($unit === 'g') {
        $number *= 1024;
    }
    if ($unit === 'g' || $unit === 'm') {
        $number *= 1024;
    }
    if ($unit === 'g' || $unit === 'm' || $unit === 'k') {
        $number *= 1024;
    }

    return (int) $number;
}

function request_exceeds_post_max_size(): bool
{
    $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    $postLimit = php_size_bytes((string) ini_get('post_max_size'));

    return $contentLength > 0 && $postLimit > 0 && $contentLength > $postLimit;
}

function upload_limit_label(): string
{
    return number_format(PORTFOLIO_MAX_UPLOAD_BYTES / (1024 * 1024), 0) . ' MB';
}

function format_file_size(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }

    $units = ['KB', 'MB', 'GB'];
    $size = (float) $bytes;
    foreach ($units as $unit) {
        $size /= 1024;
        if ($size < 1024 || $unit === 'GB') {
            return number_format($size, 1) . ' ' . $unit;
        }
    }

    return number_format($size, 1) . ' GB';
}

function upload_file_error_message(int $error): string
{
    if ($error === UPLOAD_ERR_INI_SIZE) {
        return 'The file exceeds PHP upload_max_filesize (' . ini_get('upload_max_filesize') . '). Increase that setting and restart Apache.';
    }
    if ($error === UPLOAD_ERR_FORM_SIZE) {
        return 'The file exceeds the maximum size allowed by this form (' . upload_limit_label() . ').';
    }
    if ($error === UPLOAD_ERR_PARTIAL) {
        return 'The file was only partially uploaded. Please try again.';
    }
    if ($error === UPLOAD_ERR_NO_TMP_DIR) {
        return 'PHP could not find its temporary upload folder. Check the upload_tmp_dir setting.';
    }
    if ($error === UPLOAD_ERR_CANT_WRITE) {
        return 'The server could not write the uploaded file. Check the upload folder permissions and available disk space.';
    }
    if ($error === UPLOAD_ERR_EXTENSION) {
        return 'A PHP extension stopped the upload. Check the PHP and Apache error logs.';
    }

    return 'The file could not be uploaded. Please try again.';
}

function store_uploaded_file(string $field, string $directoryName, array $types, string $description): ?array
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        return null;
    }

    $file = $_FILES[$field];
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException(upload_file_error_message($error));
    }

    $tmpName = $file['tmp_name'] ?? '';
    $size = isset($file['size']) ? (int) $file['size'] : 0;
    if ($size > PORTFOLIO_MAX_UPLOAD_BYTES) {
        throw new RuntimeException('The file is larger than the configured maximum of ' . upload_limit_label() . '.');
    }
    if ($size <= 0 || !is_string($tmpName) || !is_uploaded_file($tmpName)) {
        throw new RuntimeException('The uploaded file is empty or could not be verified.');
    }

    $originalName = str_replace('\\', '/', (string) ($file['name'] ?? ''));
    $originalName = basename($originalName);
    $originalName = preg_replace('/[\x00-\x1F\x7F]/u', '', $originalName) ?? '';
    $originalName = trim($originalName);
    $extension = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
    if (!isset($types[$extension])) {
        throw new RuntimeException('Unsupported ' . $description . ' file type. Choose one of the listed supported formats.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpName);
    if (!is_string($mime) || !in_array($mime, $types[$extension], true)) {
        throw new RuntimeException('The file contents do not match the .' . $extension . ' extension. Choose a valid supported file.');
    }

    if ($directoryName === 'uploads') {
        if (!str_starts_with((string) $mime, 'image/') || @getimagesize($tmpName) === false) {
            throw new RuntimeException('Choose a valid JPG, PNG, GIF, or WEBP image.');
        }
    }

    $storageKey = bin2hex(random_bytes(16));
    $sha256 = hash_file('sha256', $tmpName);
    if (!is_string($sha256) || strlen($sha256) !== 64) {
        throw new RuntimeException('Unable to verify the uploaded file.');
    }

    $visibility = $directoryName === 'uploads' ? 'public' : 'private';
    try {
        $pdo = $GLOBALS['pdo'];
        $existing = $pdo->prepare(
            'SELECT storage_key FROM portfolio_files WHERE sha256=:sha256 AND visibility=:visibility LIMIT 1'
        );
        $existing->execute(['sha256' => $sha256, 'visibility' => $visibility]);
        $existingKey = $existing->fetchColumn();
        if (is_string($existingKey) && preg_match('/^[a-f0-9]{32}$/D', $existingKey)) {
            store_database_file_chunks($pdo, $existingKey, $tmpName, $size);
            return [
                'path' => 'stored/' . $existingKey . '.' . $extension,
                'name' => mb_substr($originalName, 0, 255),
                'mime' => $mime,
                'size' => $size,
            ];
        }
    } catch (PDOException | RuntimeException $exception) {
        error_log('Unable to check duplicate database file: ' . $exception->getMessage());
        throw new RuntimeException('Unable to save the file permanently. Please try again.');
    }

    try {
        $pdo = $GLOBALS['pdo'];
        $statement = $pdo->prepare(
            'INSERT INTO portfolio_files
             (storage_key, original_name, mime_type, file_size, sha256, visibility)
             VALUES (:storage_key, :original_name, :mime_type, :file_size, :sha256, :visibility)'
        );
        $statement->bindValue(':storage_key', $storageKey, PDO::PARAM_STR);
        $statement->bindValue(':original_name', mb_substr($originalName, 0, 255), PDO::PARAM_STR);
        $statement->bindValue(':mime_type', $mime, PDO::PARAM_STR);
        $statement->bindValue(':file_size', $size, PDO::PARAM_INT);
        $statement->bindValue(':sha256', $sha256, PDO::PARAM_STR);
        $statement->bindValue(':visibility', $visibility, PDO::PARAM_STR);
        $statement->execute();
        try {
            store_database_file_chunks($pdo, $storageKey, $tmpName, $size);
        } catch (Throwable $chunkException) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pdo->prepare('DELETE FROM portfolio_file_chunks WHERE storage_key=:key')->execute(['key' => $storageKey]);
            $pdo->prepare('DELETE FROM portfolio_files WHERE storage_key=:key')->execute(['key' => $storageKey]);
            throw $chunkException;
        }
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Database file storage failed: ' . $exception->getMessage());
        throw new RuntimeException('Unable to save the file permanently. Please try again.');
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    $path = 'stored/' . $storageKey . '.' . $extension;

    return [
        'path' => $path,
        'name' => mb_substr($originalName, 0, 255),
        'mime' => $mime,
        'size' => $size,
    ];
}

function upload_image(string $field, ?string $currentPath = null): ?string
{
    $types = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
    ];
    $uploaded = store_uploaded_file($field, 'uploads', $types, 'image');

    return $uploaded['path'] ?? $currentPath;
}

function upload_project_attachment(string $field, ?array $currentFile = null): ?array
{
    $types = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
        'png' => ['image/png'], 'gif' => ['image/gif'], 'webp' => ['image/webp'],
        'svg' => ['image/svg+xml', 'text/xml', 'application/xml'],
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/x-ole-storage'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/x-zip'],
        'txt' => ['text/plain', 'text/csv'],
        'rtf' => ['application/rtf', 'text/rtf', 'application/x-rtf'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/x-zip'],
        'csv' => ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/x-ole-storage'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/x-zip'],
        'md' => ['text/markdown', 'text/plain'],
        'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip', 'application/x-zip'],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip', 'application/x-zip'],
        'odp' => ['application/vnd.oasis.opendocument.presentation', 'application/zip', 'application/x-zip'],
        'zip' => ['application/zip', 'application/x-zip', 'application/x-zip-compressed'],
        'rar' => ['application/vnd.rar', 'application/x-rar', 'application/x-rar-compressed'],
        '7z' => ['application/x-7z-compressed'],
        'tar' => ['application/x-tar'],
        'gz' => ['application/gzip', 'application/x-gzip'],
    ];
    $uploaded = store_uploaded_file($field, 'private_uploads', $types, 'attachment');

    return $uploaded ?? $currentFile;
}

function store_database_file_chunks(PDO $pdo, string $storageKey, string $filePath, int $fileSize): void
{
    if (!preg_match('/^[a-f0-9]{32}$/D', $storageKey)) {
        throw new RuntimeException('Invalid storage key.');
    }
    $source = fopen($filePath, 'rb');
    if ($source === false) {
        throw new RuntimeException('Unable to read the file for storage.');
    }

    $chunkSize = 4 * 1024 * 1024;
    $countStatement = $pdo->prepare(
        'SELECT COUNT(*), COALESCE(SUM(chunk_size), 0)
         FROM portfolio_file_chunks
         WHERE storage_key=:key'
    );
    $countStatement->execute(['key' => $storageKey]);
    $countRow = $countStatement->fetch(PDO::FETCH_NUM);
    $existingCount = (int) ($countRow[0] ?? 0);
    $existingSize = (int) ($countRow[1] ?? 0);

    try {
        if ($existingCount > 0) {
            $chunks = $pdo->prepare(
                'SELECT chunk_index, chunk_size, sha256
                 FROM portfolio_file_chunks
                 WHERE storage_key=:key
                 ORDER BY chunk_index'
            );
            $chunks->execute(['key' => $storageKey]);
            $rows = $chunks->fetchAll();
            $expectedCount = (int) ceil($fileSize / $chunkSize);
            $rowByIndex = [];
            foreach ($rows as $row) {
                $index = (int) $row['chunk_index'];
                if (isset($rowByIndex[$index])) {
                    throw new RuntimeException('Duplicate existing chunk index.');
                }
                $rowByIndex[$index] = $row;
            }

            if ($existingSize > $fileSize) {
                throw new RuntimeException('Existing chunks exceed the source file size.');
            }

            for ($position = 0; $position < $expectedCount; $position++) {
                $row = $rowByIndex[$position] ?? null;
                if ($row === null) {
                    continue;
                }
                $index = (int) $row['chunk_index'];
                $expectedSize = (int) $row['chunk_size'];
                if ($index !== $position) {
                    throw new RuntimeException('Existing chunk indexes are incomplete.');
                }
                $calculatedSize = $position === $expectedCount - 1
                    ? $fileSize - ($position * $chunkSize)
                    : $chunkSize;
                if ($expectedSize !== $calculatedSize) {
                    throw new RuntimeException('Existing chunk size is invalid.');
                }
                fseek($source, $position * $chunkSize);
                $data = fread($source, $chunkSize);
                if (!is_string($data) || strlen($data) !== $expectedSize) {
                    throw new RuntimeException('Existing chunk could not be verified.');
                }
                if (!hash_equals((string) $row['sha256'], hash('sha256', $data))) {
                    throw new RuntimeException('Existing chunk failed SHA-256 verification.');
                }
            }

            for ($position = 0; $position < $expectedCount; $position++) {
                if (isset($rowByIndex[$position])) {
                    continue;
                }
                fseek($source, $position * $chunkSize);
                $data = fread($source, $chunkSize);
                if (!is_string($data) || $data === '') {
                    throw new RuntimeException('Unable to recover the missing chunk.');
                }

                $chunkStream = fopen('php://temp', 'w+b');
                if ($chunkStream === false) {
                    throw new RuntimeException('Unable to create a temporary chunk.');
                }
                fwrite($chunkStream, $data);
                rewind($chunkStream);

                $pdo->beginTransaction();
                try {
                    $insert = $pdo->prepare(
                        'INSERT INTO portfolio_file_chunks
                         (storage_key, chunk_index, chunk_size, sha256, content)
                         VALUES (:key, :index, :size, :sha256, :content)'
                    );
                    $insert->bindValue(':key', $storageKey, PDO::PARAM_STR);
                    $insert->bindValue(':index', $position, PDO::PARAM_INT);
                    $insert->bindValue(':size', strlen($data), PDO::PARAM_INT);
                    $insert->bindValue(':sha256', hash('sha256', $data), PDO::PARAM_STR);
                    $insert->bindValue(':content', $chunkStream, PDO::PARAM_LOB);
                    $insert->execute();
                    $pdo->commit();
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    fclose($chunkStream);
                    throw $exception;
                }
                fclose($chunkStream);
            }
            return;
        }

        $index = 0;
        while (!feof($source)) {
            $data = fread($source, $chunkSize);
            if (!is_string($data) || $data === '') {
                break;
            }

            $chunkStream = fopen('php://temp', 'w+b');
            if ($chunkStream === false) {
                throw new RuntimeException('Unable to create a temporary chunk.');
            }
            fwrite($chunkStream, $data);
            rewind($chunkStream);

            $pdo->beginTransaction();
            try {
                $insert = $pdo->prepare(
                    'INSERT INTO portfolio_file_chunks
                     (storage_key, chunk_index, chunk_size, sha256, content)
                     VALUES (:key, :index, :size, :sha256, :content)'
                );
                $insert->bindValue(':key', $storageKey, PDO::PARAM_STR);
                $insert->bindValue(':index', $index, PDO::PARAM_INT);
                $insert->bindValue(':size', strlen($data), PDO::PARAM_INT);
                $insert->bindValue(':sha256', hash('sha256', $data), PDO::PARAM_STR);
                $insert->bindValue(':content', $chunkStream, PDO::PARAM_LOB);
                $insert->execute();
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                fclose($chunkStream);
                throw $exception;
            }
            fclose($chunkStream);
            unset($data);
            $index++;
        }
    } catch (Throwable $exception) {
        throw $exception instanceof RuntimeException
            ? $exception
            : new RuntimeException('Unable to store file chunks.');
    } finally {
        fclose($source);
    }
}

function read_verified_database_file(PDO $pdo, string $storageKey, string $visibility): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/D', $storageKey)
        || !in_array($visibility, ['public', 'private'], true)
    ) {
        return null;
    }

    $metadata = $pdo->prepare(
        'SELECT mime_type, file_size, sha256
         FROM portfolio_files
         WHERE storage_key=:key AND visibility=:visibility'
    );
    $metadata->execute(['key' => $storageKey, 'visibility' => $visibility]);
    $file = $metadata->fetch(PDO::FETCH_ASSOC);
    if (!$file) {
        return null;
    }

    $output = fopen('php://temp', 'w+b');
    if ($output === false) {
        return null;
    }

    $total = 0;
    $chunks = $pdo->prepare(
        'SELECT chunk_index, chunk_size, sha256, content
         FROM portfolio_file_chunks
         WHERE storage_key=:key
         ORDER BY chunk_index'
    );
    $chunks->execute(['key' => $storageKey]);
    $expectedIndex = 0;
    $foundChunks = false;

    while ($chunk = $chunks->fetch(PDO::FETCH_ASSOC)) {
        $foundChunks = true;
        if ((int) $chunk['chunk_index'] !== $expectedIndex) {
            fclose($output);
            return null;
        }

        $lob = $chunk['content'];
        if (is_string($lob)) {
            $lobStream = fopen('php://temp', 'w+b');
            if ($lobStream === false) {
                fclose($output);
                return null;
            }
            fwrite($lobStream, $lob);
            rewind($lobStream);
            $lob = $lobStream;
        }
        if (!is_resource($lob)) {
            fclose($output);
            return null;
        }

        $chunkHash = hash_init('sha256');
        $chunkTotal = 0;
        while (!feof($lob)) {
            $data = fread($lob, 8192);
            if ($data === false || $data === '') {
                break;
            }
            hash_update($chunkHash, $data);
            fwrite($output, $data);
            $chunkTotal += strlen($data);
            $total += strlen($data);
        }

        if ($chunkTotal !== (int) $chunk['chunk_size']
            || !hash_equals((string) $chunk['sha256'], hash_final($chunkHash))
        ) {
            fclose($lob);
            fclose($output);
            return null;
        }
        fclose($lob);
        $expectedIndex++;
    }

    if (!$foundChunks) {
        fclose($output);
        return null;
    }

    if ($total !== (int) $file['file_size']) {
        fclose($output);
        return null;
    }

    rewind($output);
    rewind($output);
    $aggregateHashContext = hash_init('sha256');
    while (!feof($output)) {
        $data = fread($output, 8192);
        if ($data === false || $data === '') {
            break;
        }
        hash_update($aggregateHashContext, $data);
    }
    $aggregateHash = hash_final($aggregateHashContext);

    if (!hash_equals((string) $file['sha256'], $aggregateHash)) {
        fclose($output);
        return null;
    }

    rewind($output);
    return [
        'stream' => $output,
        'size' => $total,
        'mime' => (string) $file['mime_type'],
        'sha256' => $aggregateHash,
    ];
}

function remove_uploaded_file(?string $path): void
{
    if ($path === null) {
        return;
    }

    if (preg_match('~^stored/([a-f0-9]{32})\.[a-z0-9]+$~D', $path, $matches)) {
        try {
            $pdo = $GLOBALS['pdo'];
            $key = $matches[1];
            $inPersonal = $pdo->prepare('SELECT COUNT(*) FROM personal_info WHERE profile_image=:path');
            $inPersonal->execute(['path' => $path]);
            $inProjects = $pdo->prepare(
                'SELECT COUNT(*) FROM projects
                 WHERE project_image=:path OR project_attachment_path=:path'
            );
            $inProjects->execute(['path' => $path]);
            if ((int) $inPersonal->fetchColumn() === 0 && (int) $inProjects->fetchColumn() === 0) {
                $pdo->beginTransaction();
                $pdo->prepare('DELETE FROM portfolio_file_chunks WHERE storage_key=:key')->execute(['key' => $key]);
                $pdo->prepare('DELETE FROM portfolio_files WHERE storage_key=:key')->execute(['key' => $key]);
                $pdo->commit();
            }
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Unable to remove database-stored file: ' . $exception->getMessage());
        }
        return;
    }

    if (!preg_match('~^(?:uploads|private_uploads)/[a-f0-9]{32}\.[a-z0-9]+$~D', $path)) {
        return;
    }

    // Legacy source files are migration/rollback inputs and must never be deleted
    // by profile, project, or attachment lifecycle operations.
}

function remove_uploaded_image(?string $path): void
{
    remove_uploaded_file($path);
}

function uploaded_file_url(?string $path, string $base = ''): ?string
{
    if (!$path) {
        return null;
    }
    if (preg_match('~^stored/([a-f0-9]{32})\.[a-z0-9]+$~D', $path, $matches)) {
        return rtrim($base, '/') . ($base === '' ? '' : '/') . 'file.php?key=' . rawurlencode($matches[1]);
    }
    if (preg_match('~^uploads/[a-f0-9]{32}\.[a-z0-9]+$~D', $path)) {
        return rtrim($base, '/') . ($base === '' ? '' : '/') . $path;
    }

    return null;
}

function is_valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();

    return $date !== false
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $date->format('Y-m-d') === $value;
}

function is_valid_external_url(string $value): bool
{
    $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

    return in_array($scheme, ['http', 'https'], true)
        && filter_var($value, FILTER_VALIDATE_URL) !== false;
}

function admin_header(string $title): void
{
    $notice = take_flash();
    $currentPage = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    $navigation = [
        'dashboard.php' => ['Dashboard', '◈'],
        'messages.php' => ['Messages & Comments', '✉'],
        'personal.php' => ['Personal Information', '◎'],
        'skills.php' => ['Skills Management', '✳'],
        'projects.php' => ['Projects Management', '▧'],
        'experience.php' => ['Experience Management', '◷'],
        'account.php' => ['Account Settings', '⚙'],
    ];
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= e($title) ?> · Portfolio Studio</title>
        <?php theme_bootstrap_script(); ?>
        <link rel="stylesheet" href="../assets/css/admin.css?v=20261214-1">
    </head>
    <body class="admin-body">
    <aside class="sidebar" id="admin-sidebar">
        <div class="sidebar-top">
            <div class="admin-logo-lockup">
                <?php logo_pull_cord('admin'); ?>
                <strong>Earl Alaraz<br><small>Portfolio Studio</small></strong>
            </div>
            <button class="sidebar-menu-toggle" type="button" aria-controls="admin-navigation" aria-expanded="false">Menu <span>☰</span></button>
        </div>
        <p class="sidebar-label">Workspace</p>
        <nav class="side-nav" id="admin-navigation" aria-label="Administration">
            <?php foreach ($navigation as $path => [$label, $icon]): ?>
                <a href="<?= e($path) ?>"<?= $currentPage === $path || ($currentPage === 'index.php' && $path === 'dashboard.php') ? ' class="is-active" aria-current="page"' : '' ?>><span class="nav-icon" aria-hidden="true"><?= e($icon) ?></span><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-bottom">
            <a href="../index.php" target="_blank" rel="noopener"><span aria-hidden="true">↗</span> View Public Portfolio</a>
            <a href="logout.php"><span aria-hidden="true">⇥</span> Logout</a>
        </div>
    </aside>
    <main class="admin-main">
        <header class="admin-topbar">
            <span>ADMINISTRATION / <?= e(strtoupper($title)) ?></span>
            <div class="admin-topbar-actions"><span>Portfolio dashboard</span><?php theme_switch(); ?></div>
        </header>
        <?php if ($notice): ?>
            <div class="notice notice-<?= e($notice['type']) ?>"><?= e($notice['message']) ?></div>
        <?php endif; ?>
    <?php
}

function admin_footer(): void
{
    ?>
    </main>
    <script src="../assets/js/admin.js?v=20261213-1"></script>
    <script src="../assets/js/ui.js?v=20261208-3"></script>
    </body>
    </html>
    <?php
}
