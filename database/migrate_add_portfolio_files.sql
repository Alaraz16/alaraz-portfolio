USE alaraz_portfolio_db;

DROP PROCEDURE IF EXISTS migrate_add_portfolio_files;
DELIMITER //
CREATE PROCEDURE migrate_add_portfolio_files()
BEGIN
    CREATE TABLE IF NOT EXISTS portfolio_files (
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
    ) ENGINE=InnoDB;

    CREATE TABLE IF NOT EXISTS portfolio_file_chunks (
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
    ) ENGINE=InnoDB;

END //
DELIMITER ;

CALL migrate_add_portfolio_files();
DROP PROCEDURE migrate_add_portfolio_files;
