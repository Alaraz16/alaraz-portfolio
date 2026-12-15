<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This read-only verification must be run from the command line.\n");
}

require_once __DIR__ . '/../config/local_database_config.php';
try {
    load_local_database_config();
} catch (RuntimeException $exception) {
    fwrite(STDERR, "LOCAL_CONFIGURATION_ERROR=" . $exception->getMessage() . "\n");
    exit(2);
}

$required = [
    'PORTFOLIO_DB_HOST',
    'PORTFOLIO_DB_PORT',
    'PORTFOLIO_DB_NAME',
    'PORTFOLIO_DB_USER',
    'PORTFOLIO_DB_PASSWORD',
];

$missing = [];
foreach ($required as $name) {
    $value = getenv($name);
    if (!is_string($value) || ($name !== 'PORTFOLIO_DB_PASSWORD' && $value === '')) {
        $missing[] = $name;
    }
}

$sslCa = getenv('PORTFOLIO_DB_SSL_CA');
if (!is_string($sslCa) || $sslCa === '') {
    fwrite(STDERR, "TLS_CONFIGURATION_ERROR=PORTFOLIO_DB_SSL_CA is not set\n");
    exit(2);
}
if (!is_file($sslCa) || !is_readable($sslCa)) {
    fwrite(STDERR, "TLS_CONFIGURATION_ERROR=Configured CA file is missing or unreadable\n");
    exit(2);
}
if ($missing !== []) {
    fwrite(STDERR, 'CONFIGURATION_ERROR=Missing: ' . implode(', ', $missing) . "\n");
    exit(2);
}

$host = (string) getenv('PORTFOLIO_DB_HOST');
$port = (string) getenv('PORTFOLIO_DB_PORT');
$database = (string) getenv('PORTFOLIO_DB_NAME');
$username = (string) getenv('PORTFOLIO_DB_USER');
$password = (string) getenv('PORTFOLIO_DB_PASSWORD');

if (!preg_match('/^\d+$/D', $port)) {
    fwrite(STDERR, "CONFIGURATION_ERROR=PORTFOLIO_DB_PORT must be numeric\n");
    exit(2);
}
if ((int) $port !== 4000) {
    fwrite(STDERR, "CONFIGURATION_ERROR=TiDB Cloud Starter verification requires port 4000 unless the actual Connect dialog shows a different port\n");
    exit(2);
}

$pdo = null;
try {
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_SSL_CA => $sslCa,
            PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
        ]
    );

    echo "CONNECTION=SUCCESS\n";
    echo 'CONNECTION_HOST=' . $host . "\n";
    echo 'CONNECTION_PORT=' . $port . "\n";
    echo 'SERVER_VERSION=' . (string) $pdo->query('SELECT VERSION()')->fetchColumn() . "\n";
    echo 'DATABASE_NAME=' . (string) $pdo->query('SELECT DATABASE()')->fetchColumn() . "\n";
    echo 'TLS_VERIFY_SERVER_CERT=TRUE' . "\n";
    echo 'TLS_CA_READABLE=TRUE' . "\n";
    echo 'TLS_CA_SHA256=' . hash_file('sha256', $sslCa) . "\n";

    $sslStatus = $pdo->query("SHOW STATUS LIKE 'Ssl_cipher'");
    $sslRow = $sslStatus !== false ? $sslStatus->fetch(PDO::FETCH_ASSOC) : false;
    $cipher = is_array($sslRow) ? (string) ($sslRow['Value'] ?? '') : '';
    echo 'TLS_ACTIVE=' . ($cipher !== '' ? 'TRUE' : 'FALSE') . "\n";
    echo 'TLS_CIPHER=' . ($cipher !== '' ? $cipher : 'none') . "\n";

    $variables = [
        'max_allowed_packet',
        'txn_entry_size_limit',
        'transaction_isolation',
        'tx_isolation',
        'innodb_lock_wait_timeout',
    ];
    foreach ($variables as $variable) {
        $statement = $pdo->query(
            "SHOW VARIABLES LIKE '" . str_replace("'", "''", $variable) . "'"
        );
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        $value = is_array($row)
            ? (string) ($row['Value'] ?? $row['value'] ?? 'unknown')
            : 'unavailable';
        echo strtoupper($variable) . '=' . $value . "\n";
    }

    foreach (['portfolio_files', 'portfolio_file_chunks'] as $table) {
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = :database AND table_name = :table'
        );
        $statement->execute(['database' => $database, 'table' => $table]);
        echo strtoupper($table) . '_TABLE=' .
            ((int) $statement->fetchColumn() === 1 ? 'PRESENT' : 'MISSING') . "\n";
    }

    $objects = [
        'personal_info.section' => ['table' => 'personal_info', 'column' => 'section'],
        'personal_info.professional_interests' => ['table' => 'personal_info', 'column' => 'professional_interests'],
        'projects.project_attachment_path' => ['table' => 'projects', 'column' => 'project_attachment_path'],
        'projects.project_attachment_name' => ['table' => 'projects', 'column' => 'project_attachment_name'],
        'projects.project_attachment_mime' => ['table' => 'projects', 'column' => 'project_attachment_mime'],
        'projects.project_attachment_size' => ['table' => 'projects', 'column' => 'project_attachment_size'],
        'contact_messages' => ['table' => 'contact_messages', 'column' => null],
        'portfolio_comments' => ['table' => 'portfolio_comments', 'column' => null],
    ];
    foreach ($objects as $label => $object) {
        if ($object['column'] === null) {
            $statement = $pdo->prepare(
                'SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = :database AND table_name = :table'
            );
            $statement->execute(['database' => $database, 'table' => $object['table']]);
        } else {
            $statement = $pdo->prepare(
                'SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = :database AND table_name = :table AND column_name = :column'
            );
            $statement->execute([
                'database' => $database,
                'table' => $object['table'],
                'column' => $object['column'],
            ]);
        }
        echo str_replace('.', '_', strtoupper($label)) . '=' .
            ((int) $statement->fetchColumn() === 1 ? 'PRESENT' : 'MISSING') . "\n";
    }
} catch (Throwable $exception) {
    fwrite(STDERR, 'CONNECTION=FAILED' . "\n");
    fwrite(STDERR, 'ERROR=' . $exception->getMessage() . "\n");
    exit(1);
}
