-- Add city support for customer records used by the new-order wizard.
-- Safe for both current and older installations.

SET @column_exists := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'customers'
    AND COLUMN_NAME = 'city'
);
SET @add_city_sql := IF(
  @column_exists = 0,
  'ALTER TABLE `customers` ADD COLUMN `city` VARCHAR(100) DEFAULT NULL AFTER `address`',
  'SELECT 1'
);
PREPARE add_city_statement FROM @add_city_sql;
EXECUTE add_city_statement;
DEALLOCATE PREPARE add_city_statement;
