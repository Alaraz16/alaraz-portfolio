<?php
declare(strict_types=1);

$dbHost = getenv('PORTFOLIO_DB_HOST') ?: 'localhost';
$dbPort = getenv('PORTFOLIO_DB_PORT') ?: '3306';
$dbName = getenv('PORTFOLIO_DB_NAME') ?: 'alaraz_portfolio_db';
$dbUsername = getenv('PORTFOLIO_DB_USER') ?: 'root';
$dbPassword = getenv('PORTFOLIO_DB_PASSWORD');
if ($dbPassword === false) {
    $dbPassword = '';
}

try {
    $pdoOptions = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    $sslCa = getenv('PORTFOLIO_DB_SSL_CA');
    if (is_string($sslCa) && $sslCa !== '') {
        if (!is_file($sslCa) || !is_readable($sslCa)) {
            throw new PDOException('Configured database CA certificate is not readable.');
        }

        $pdoOptions[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        $pdoOptions[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }

    $pdo = new PDO(
        "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4",
        $dbUsername,
        $dbPassword,
        $pdoOptions
    );
} catch (PDOException $exception) {
    error_log('Database connection failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('Database connection failed. Please try again later.');
}
