USE alaraz_portfolio_db;

DELIMITER //
CREATE PROCEDURE migrate_add_professional_interests()
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = 'alaraz_portfolio_db'
          AND TABLE_NAME = 'personal_info'
          AND COLUMN_NAME = 'professional_interests'
    ) THEN
        ALTER TABLE personal_info
            ADD COLUMN professional_interests TEXT DEFAULT NULL;
    END IF;
END //
DELIMITER ;

CALL migrate_add_professional_interests();
DROP PROCEDURE migrate_add_professional_interests;
