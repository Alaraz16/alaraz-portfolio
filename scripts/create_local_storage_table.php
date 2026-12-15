<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$databaseName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($databaseName !== 'alaraz_portfolio_db') {
    fwrite(STDERR, 'Refusing to create storage tables outside alaraz_portfolio_db. Current database=' . $databaseName . "\n");
    exit(2);
}

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS portfolio_files (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        storage_key CHAR(32) NOT NULL,
        original_name VARCHAR(255) NOT NULL,
        mime_type VARCHAR(127) NOT NULL,
        file_size BIGINT UNSIGNED NOT NULL,
        sha256 CHAR(64) NOT NULL,
        visibility ENUM('public', 'private') NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_portfolio_files_storage_key (storage_key),
        UNIQUE KEY uq_portfolio_files_content_visibility (sha256, visibility)
    ) ENGINE=InnoDB"
);
try {
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS portfolio_file_chunks (
            storage_key CHAR(32) NOT NULL,
            chunk_index SMALLINT UNSIGNED NOT NULL,
            chunk_size INT UNSIGNED NOT NULL,
            sha256 CHAR(64) NOT NULL,
            content MEDIUMBLOB NOT NULL,
            PRIMARY KEY (storage_key, chunk_index),
            CONSTRAINT fk_portfolio_file_chunks_storage
                FOREIGN KEY (storage_key)
                REFERENCES portfolio_files(storage_key)
                ON DELETE CASCADE
        ) ENGINE=InnoDB"
    );
} catch (PDOException $exception) {
    echo "CHUNK_TABLE_ERROR=" . $exception->getMessage() . "\n";
}

echo "portfolio_files ready\n";
$packet = $pdo->query("SHOW VARIABLES LIKE 'max_allowed_packet'")->fetch();
echo 'max_allowed_packet=' . (string) ($packet['Value'] ?? 'unknown') . "\n";
