-- ---------------------------------------------------------------------------
-- Payment methods become data instead of an ENUM.
--
-- `payments.method` and `expenses.method` were the SAME hard-coded ENUM
-- ('cash','mpesa','bank','cheque','card','other'). Two problems with that:
--
--   1. Adding "Sahal" or "EVC Plus" meant an ALTER TABLE — a developer and a
--      deployment for what is a business decision the office should make.
--   2. An ENUM cannot carry anything ABOUT a method: no display name distinct
--      from the stored value ("mpesa" vs "M-Pesa"), no ordering, and no way to
--      retire one without rewriting history.
--
-- So: one `payment_methods` table, managed from Settings, that BOTH sides point
-- at by id. A method is a money channel whether cash is coming in or going out,
-- and a report totalling "by method" wants one set of names across both.
--
-- Retire, don't delete. `status` takes a method out of the pickers while every
-- payment ever recorded against it still reads correctly, and it stays available
-- as a report filter. The foreign keys are RESTRICT precisely so that a method
-- in use cannot be deleted out from under a receipt that has been printed;
-- includes/paymentMethod.php checks first and says so in plain words.
--
-- `slug` is the stable key ('mpesa' survives the name being changed to
-- "M-PESA"), derived from the name on create and never edited afterwards. It is
-- what the old ENUM values were, which is what makes the backfill below exact.
--
-- Safe to re-run: every step is conditional on the current shape of the table.
-- ---------------------------------------------------------------------------

-- ---- 1. The table -----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payment_methods` (
    `id`         SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`       VARCHAR(60) NOT NULL,                    -- "M-Pesa" — what people read
    `slug`       VARCHAR(40) NOT NULL,                    -- "mpesa"  — what code matches on
    `status`     ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,    -- picker order; lowest is the default
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_pm_slug` (`slug`),
    UNIQUE KEY `uq_pm_name` (`name`),
    KEY `idx_pm_status` (`status`, `sort_order`),
    CONSTRAINT `fk_pm_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The six the ENUM used to hold, so nothing changes on screen on day one.
-- Gaps of ten in sort_order leave room to slot a new method in between.
INSERT IGNORE INTO `payment_methods` (`name`, `slug`, `sort_order`) VALUES
    ('Cash',          'cash',   10),
    ('M-Pesa',        'mpesa',  20),
    ('Bank transfer', 'bank',   30),
    ('Cheque',        'cheque', 40),
    ('Card',          'card',   50),
    ('Other',         'other',  60);

-- ---- 2. payments.method -> payments.method_id -------------------------------
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `payments` ADD COLUMN `method_id` SMALLINT UNSIGNED DEFAULT NULL AFTER `amount`',
        'SELECT ''payments.method_id already exists'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND COLUMN_NAME = 'method_id'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Backfill from the old ENUM while it is still there. The ENUM values ARE the
-- slugs, so this maps one to one; anything unrecognised falls to 'other' rather
-- than being left NULL and blocking the NOT NULL below.
SET @sql = (
    SELECT IF(COUNT(*) = 1,
        'UPDATE `payments` p
            LEFT JOIN `payment_methods` m ON m.`slug` = p.`method`
            SET p.`method_id` = COALESCE(m.`id`, (SELECT `id` FROM `payment_methods` WHERE `slug` = ''other''))
          WHERE p.`method_id` IS NULL',
        'SELECT ''payments.method already dropped — nothing to backfill'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND COLUMN_NAME = 'method'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Now it can be required, and pointed at the lookup.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `payments`
             MODIFY COLUMN `method_id` SMALLINT UNSIGNED NOT NULL,
             ADD CONSTRAINT `fk_payment_method` FOREIGN KEY (`method_id`)
                 REFERENCES `payment_methods` (`id`) ON DELETE RESTRICT',
        'SELECT ''fk_payment_method already in place'' AS note')
    FROM information_schema.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'payments'
      AND CONSTRAINT_NAME = 'fk_payment_method'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 1,
        'ALTER TABLE `payments` DROP COLUMN `method`',
        'SELECT ''payments.method already dropped'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND COLUMN_NAME = 'method'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---- 3. expenses.method -> expenses.method_id -------------------------------
-- The Expenses module is not built yet (BUILD_PLAN Phase 3), so this is the
-- cheapest it will ever be: the column is converted before anything reads it.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `expenses` ADD COLUMN `method_id` SMALLINT UNSIGNED DEFAULT NULL AFTER `amount`',
        'SELECT ''expenses.method_id already exists'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND COLUMN_NAME = 'method_id'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 1,
        'UPDATE `expenses` e
            LEFT JOIN `payment_methods` m ON m.`slug` = e.`method`
            SET e.`method_id` = COALESCE(m.`id`, (SELECT `id` FROM `payment_methods` WHERE `slug` = ''other''))
          WHERE e.`method_id` IS NULL',
        'SELECT ''expenses.method already dropped — nothing to backfill'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND COLUMN_NAME = 'method'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `expenses`
             MODIFY COLUMN `method_id` SMALLINT UNSIGNED NOT NULL,
             ADD CONSTRAINT `fk_expense_method` FOREIGN KEY (`method_id`)
                 REFERENCES `payment_methods` (`id`) ON DELETE RESTRICT',
        'SELECT ''fk_expense_method already in place'' AS note')
    FROM information_schema.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses'
      AND CONSTRAINT_NAME = 'fk_expense_method'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(COUNT(*) = 1,
        'ALTER TABLE `expenses` DROP COLUMN `method`',
        'SELECT ''expenses.method already dropped'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND COLUMN_NAME = 'method'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
