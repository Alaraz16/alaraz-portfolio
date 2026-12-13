USE alaraz_portfolio_db;

DELIMITER //
CREATE PROCEDURE migrate_add_personal_section()
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = 'alaraz_portfolio_db'
          AND TABLE_NAME = 'personal_info'
          AND COLUMN_NAME = 'section'
    ) THEN
        ALTER TABLE personal_info
            ADD COLUMN section VARCHAR(80) DEFAULT NULL;
    END IF;
END //
DELIMITER ;

CALL migrate_add_personal_section();
DROP PROCEDURE migrate_add_personal_section;
