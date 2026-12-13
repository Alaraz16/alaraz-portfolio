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

    $directory = dirname(__DIR__) . DIRECTORY_SEPARATOR . $directoryName;
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create the file storage directory.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extension;
    if (!move_uploaded_file($tmpName, $directory . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('Unable to save the uploaded file. Check the storage folder permissions and available disk space.');
    }

    return [
        'path' => $directoryName . '/' . $filename,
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

function remove_uploaded_file(?string $path): void
{
    if ($path === null || !preg_match('~^(?:uploads|private_uploads)/[a-f0-9]{32}\.[a-z0-9]+$~D', $path)) {
        return;
    }

    $file = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    if (is_file($file) && !@unlink($file)) {
        error_log('Unable to remove uploaded file: ' . $path);
    }
}

function remove_uploaded_image(?string $path): void
{
    remove_uploaded_file($path);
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
