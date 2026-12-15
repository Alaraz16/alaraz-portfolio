<?php
declare(strict_types=1);

$localConfigurationPath = __DIR__ . '/local_database_config.php';
if (is_file($localConfigurationPath) && is_readable($localConfigurationPath)) {
    require_once $localConfigurationPath;
    if (function_exists('load_local_database_config')) {
        try {
            load_local_database_config();
        } catch (RuntimeException $exception) {
            error_log('Local database configuration failed: ' . $exception->getMessage());
            http_response_code(500);
            exit('Database configuration failed. Please check the local configuration.');
        }
    }
}

$databaseEnvironmentNames = [
    'PORTFOLIO_DB_HOST',
    'PORTFOLIO_DB_PORT',
    'PORTFOLIO_DB_NAME',
    'PORTFOLIO_DB_USER',
    'PORTFOLIO_DB_PASSWORD',
    'PORTFOLIO_DB_SSL_CA',
];
$hasDatabaseEnvironment = false;
foreach ($databaseEnvironmentNames as $environmentName) {
    if (getenv($environmentName) !== false) {
        $hasDatabaseEnvironment = true;
        break;
    }
}
$dbHost = getenv('PORTFOLIO_DB_HOST') ?: 'localhost';
$dbPort = getenv('PORTFOLIO_DB_PORT');
if (!is_string($dbPort) || $dbPort === '') {
    $dbPort = in_array(strtolower($dbHost), ['localhost', '127.0.0.1', '::1'], true)
        ? '3306'
        : '4000';
}
$dbName = getenv('PORTFOLIO_DB_NAME') ?: 'alaraz_portfolio_db';
$dbUsername = getenv('PORTFOLIO_DB_USER') ?: 'root';
$dbPassword = getenv('PORTFOLIO_DB_PASSWORD');
if ($dbPassword === false) {
    $dbPassword = '';
}

try {
    if ($hasDatabaseEnvironment) {
        foreach (['PORTFOLIO_DB_HOST', 'PORTFOLIO_DB_PORT', 'PORTFOLIO_DB_NAME', 'PORTFOLIO_DB_USER', 'PORTFOLIO_DB_PASSWORD'] as $requiredName) {
            if (getenv($requiredName) === false || getenv($requiredName) === '') {
                throw new PDOException('Database environment configuration is incomplete: ' . $requiredName);
            }
        }
    }

    $pdoOptions = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    $sslCa = getenv('PORTFOLIO_DB_SSL_CA');
    $isLocalDatabase = in_array(strtolower($dbHost), ['localhost', '127.0.0.1', '::1'], true);
    if (is_string($sslCa) && $sslCa !== '') {
        if (!is_file($sslCa) || !is_readable($sslCa)) {
            throw new PDOException('Configured database CA certificate is not readable.');
        }

        $pdoOptions[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        $pdoOptions[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    } elseif (!$isLocalDatabase) {
        throw new PDOException('A verified database CA certificate is required for remote database connections.');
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
