USE alaraz_portfolio_db;

DROP PROCEDURE IF EXISTS migrate_add_project_attachments;
DELIMITER //
CREATE PROCEDURE migrate_add_project_attachments()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = 'alaraz_portfolio_db'
          AND TABLE_NAME = 'projects'
          AND COLUMN_NAME = 'project_attachment_path'
    ) THEN
        ALTER TABLE projects ADD COLUMN project_attachment_path VARCHAR(255) DEFAULT NULL;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = 'alaraz_portfolio_db'
          AND TABLE_NAME = 'projects'
          AND COLUMN_NAME = 'project_attachment_name'
    ) THEN
        ALTER TABLE projects ADD COLUMN project_attachment_name VARCHAR(255) DEFAULT NULL;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = 'alaraz_portfolio_db'
          AND TABLE_NAME = 'projects'
          AND COLUMN_NAME = 'project_attachment_mime'
    ) THEN
        ALTER TABLE projects ADD COLUMN project_attachment_mime VARCHAR(127) DEFAULT NULL;
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = 'alaraz_portfolio_db'
          AND TABLE_NAME = 'projects'
          AND COLUMN_NAME = 'project_attachment_size'
    ) THEN
        ALTER TABLE projects ADD COLUMN project_attachment_size BIGINT UNSIGNED DEFAULT NULL;
    END IF;
END //
DELIMITER ;

CALL migrate_add_project_attachments();
DROP PROCEDURE migrate_add_project_attachments;
