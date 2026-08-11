-- ---------------------------------------------------------------------------
-- Expenses module.
--
-- The schema was seeded with `expense_categories` + `expenses` back in Phase 0,
-- before the module was designed. Building it turned up four things to settle
-- before any code could be written against those tables:
--
--   1. AN EXPENSE ACCOUNT, NOT A CATEGORY. Spending is booked against a named
--      account — the line it lands on in the profit & loss report — and an
--      account carries more than a name: an optional code (5100, VEN) for
--      whoever keeps the books, a description of what belongs in it, and an
--      active/inactive switch so last year's account can be retired without
--      deleting the history filed under it. `expense_categories` becomes
--      `expense_accounts`, and `expenses.category_id` becomes `account_id`.
--
--   2. THE ACCOUNT IS THE ONLY THING AN EXPENSE POINTS AT. There is no
--      customer_id here and there will not be one: rent, fuel and a staff
--      lunch belong to nobody. Who was paid is `payee` — free text, typed, not
--      chosen from a list, because most of the people a business pays are never
--      going to be customers of it.
--
--   3. `expenses.expense_no` — EXP-2026-0001. Every other money record in the
--      system carries a quotable number (QUO/INV/PAY); an expense is the voucher
--      behind a payment out and needs the same, or the only way to name one
--      across a desk is "the 4,500 one from Tuesday". Numbered by the shared
--      rule in includes/document.php off a new `expense_prefix` setting.
--
--      NULL is allowed by the column but never written by the app — that is
--      what lets this run against a table already holding rows. `uq_expense_no`
--      is the real guarantee against two vouchers taking the same number under
--      a concurrent save; includes/expense.php retries once on it.
--
--   4. `expenses.manage_categories` becomes `expenses.manage_accounts`, and the
--      screen behind it moves onto Settings, where the rest of the system's
--      reference data is configured.
--
-- The account reference is ON DELETE RESTRICT, not SET NULL. An account with
-- spending filed against it must not be deletable: silently emptying
-- `account_id` would drop those expenses out of every report that groups by
-- account, and the money would simply stop appearing anywhere. The UI refuses
-- the delete before the database has to, and offers deactivation instead.
--
-- Safe to re-run: every rename, column, key and constraint is applied only when
-- it is missing, and every INSERT is IGNORE or conditional.
-- ---------------------------------------------------------------------------

-- ---- 1. expense_categories -> expense_accounts ------------------------------
SET @sql = (
    SELECT IF(
        SUM(`TABLE_NAME` = 'expense_categories') = 1 AND SUM(`TABLE_NAME` = 'expense_accounts') = 0,
        'RENAME TABLE `expense_categories` TO `expense_accounts`',
        'SELECT ''expense_accounts already in place — nothing to rename'' AS note'
    )
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME IN ('expense_categories', 'expense_accounts')
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- A fresh database that never had the Phase 0 table gets it outright.
CREATE TABLE IF NOT EXISTS `expense_accounts` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code`        VARCHAR(20)  DEFAULT NULL,
    `name`        VARCHAR(120) NOT NULL,
    `description` VARCHAR(255) DEFAULT NULL,
    `status`      ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by`  INT UNSIGNED DEFAULT NULL,
    `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_expacct_name` (`name`),
    UNIQUE KEY `uq_expacct_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- 2. The columns an account grew ------------------------------------------
-- The renamed table still has only (id, name), so fill in the rest one at a
-- time; each is skipped when it is already there.
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `expense_accounts` ADD COLUMN `code` VARCHAR(20) DEFAULT NULL AFTER `id`',
    'SELECT ''expense_accounts.code exists'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expense_accounts' AND COLUMN_NAME = 'code');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `expense_accounts` ADD COLUMN `description` VARCHAR(255) DEFAULT NULL AFTER `name`',
    'SELECT ''expense_accounts.description exists'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expense_accounts' AND COLUMN_NAME = 'description');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `expense_accounts` ADD COLUMN `status` ENUM(''active'',''inactive'') NOT NULL DEFAULT ''active'' AFTER `description`',
    'SELECT ''expense_accounts.status exists'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expense_accounts' AND COLUMN_NAME = 'status');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `expense_accounts` ADD COLUMN `created_by` INT UNSIGNED DEFAULT NULL',
    'SELECT ''expense_accounts.created_by exists'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expense_accounts' AND COLUMN_NAME = 'created_by');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `expense_accounts` ADD COLUMN `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
    'SELECT ''expense_accounts.created_at exists'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expense_accounts' AND COLUMN_NAME = 'created_at');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `expense_accounts` ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
    'SELECT ''expense_accounts.updated_at exists'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expense_accounts' AND COLUMN_NAME = 'updated_at');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- The unique key on the name came through the rename under its old name.
SET @sql = (SELECT IF(COUNT(*) = 1,
    'ALTER TABLE `expense_accounts` DROP INDEX `uq_expcat_name`',
    'SELECT ''uq_expcat_name already gone'' AS note')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expense_accounts' AND INDEX_NAME = 'uq_expcat_name');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `expense_accounts` ADD UNIQUE KEY `uq_expacct_name` (`name`)',
    'SELECT ''uq_expacct_name exists'' AS note')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expense_accounts' AND INDEX_NAME = 'uq_expacct_name');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- A code is optional, so the key tolerates many NULLs and only stops two
-- accounts claiming the same code.
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `expense_accounts` ADD UNIQUE KEY `uq_expacct_code` (`code`)',
    'SELECT ''uq_expacct_code exists'' AS note')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expense_accounts' AND INDEX_NAME = 'uq_expacct_code');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `expense_accounts`
         ADD CONSTRAINT `fk_expacct_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'SELECT ''fk_expacct_creator exists'' AS note')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expense_accounts' AND CONSTRAINT_NAME = 'fk_expacct_creator');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---- 3. expenses.category_id -> account_id ----------------------------------
-- The old constraint has to go before the column it points through can be
-- renamed; the new one is added at the end, as RESTRICT.
SET @sql = (SELECT IF(COUNT(*) = 1,
    'ALTER TABLE `expenses` DROP FOREIGN KEY `fk_expense_category`',
    'SELECT ''fk_expense_category already gone'' AS note')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND CONSTRAINT_NAME = 'fk_expense_category');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
        SUM(`COLUMN_NAME` = 'category_id') = 1 AND SUM(`COLUMN_NAME` = 'account_id') = 0,
        'ALTER TABLE `expenses` CHANGE COLUMN `category_id` `account_id` INT UNSIGNED DEFAULT NULL',
        'SELECT ''expenses.account_id already in place'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses'
      AND COLUMN_NAME IN ('category_id', 'account_id'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---- 4. expenses.expense_no + notes -----------------------------------------
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `expenses` ADD COLUMN `expense_no` VARCHAR(30) DEFAULT NULL AFTER `id`',
    'SELECT ''expenses.expense_no exists'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND COLUMN_NAME = 'expense_no');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `expenses` ADD COLUMN `notes` VARCHAR(255) DEFAULT NULL AFTER `reference`',
    'SELECT ''expenses.notes exists'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND COLUMN_NAME = 'notes');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `expenses` ADD UNIQUE KEY `uq_expense_no` (`expense_no`)',
    'SELECT ''uq_expense_no exists'' AS note')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND INDEX_NAME = 'uq_expense_no');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `expenses` ADD KEY `idx_expenses_account` (`account_id`)',
    'SELECT ''idx_expenses_account exists'' AS note')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND INDEX_NAME = 'idx_expenses_account');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `expenses`
         ADD CONSTRAINT `fk_expense_account` FOREIGN KEY (`account_id`) REFERENCES `expense_accounts` (`id`) ON DELETE RESTRICT',
    'SELECT ''fk_expense_account exists'' AS note')
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND CONSTRAINT_NAME = 'fk_expense_account');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Anything recorded before this migration has no voucher number. Number them in
-- the order they were entered, within the year each was dated, so the sequence
-- the app continues from is unbroken — the same backfill the payments module
-- ran for its receipts.
SET @seq := 0;
SET @yr  := '';
UPDATE `expenses` x
   JOIN (
       SELECT `id`,
              DATE_FORMAT(`expense_date`, '%Y') AS `yr`,
              @seq := IF(@yr = DATE_FORMAT(`expense_date`, '%Y'), @seq + 1, 1) AS `n`,
              @yr  := DATE_FORMAT(`expense_date`, '%Y') AS `dummy`
         FROM `expenses`
        WHERE `expense_no` IS NULL
        ORDER BY DATE_FORMAT(`expense_date`, '%Y'), `id`
   ) AS s ON s.`id` = x.`id`
    SET x.`expense_no` = CONCAT('EXP-', s.`yr`, '-', LPAD(s.`n`, 4, '0'))
  WHERE x.`expense_no` IS NULL;

-- ---- 5. expenses.manage_categories -> expenses.manage_accounts --------------
-- An UPDATE, not a new row: the grants already hanging off this permission
-- (Accountant holds it) have to survive the rename, and they are keyed on the
-- permission id, not the code.
SET @sql = (SELECT IF(
        SUM(`code` = 'expenses.manage_categories') = 1 AND SUM(`code` = 'expenses.manage_accounts') = 0,
        'UPDATE `permissions`
            SET `code` = ''expenses.manage_accounts'', `action` = ''manage_accounts'',
                `label` = ''Manage expense accounts'',
                `description` = ''Add, rename or retire the accounts expenses are booked to.''
          WHERE `code` = ''expenses.manage_categories''',
        'SELECT ''expenses.manage_accounts already in place'' AS note')
    FROM `permissions`);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Whichever way round the two ran, make sure the permission exists.
INSERT IGNORE INTO `permissions` (`code`, `module`, `action`, `label`, `description`, `group_label`, `sort_order`)
VALUES ('expenses.manage_accounts', 'expenses', 'manage_accounts', 'Manage expense accounts',
        'Add, rename or retire the accounts expenses are booked to.', 'Expenses', 650);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id` FROM `roles` r JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'manager', 'accountant')
  AND p.`code` = 'expenses.manage_accounts';

-- A blocked action has to reach an open session: every live session compares
-- its cached permission map against this counter on its next request.
INSERT INTO `settings` (`key`, `value`) VALUES ('permissions_version', '1')
ON DUPLICATE KEY UPDATE `value` = CAST(`value` AS UNSIGNED) + 1;

-- ---- 6. The voucher prefix ---------------------------------------------------
-- Managed on the Settings screen like the other three — setting_definitions()
-- in includes/setting.php is what makes it editable.
INSERT INTO `settings` (`key`, `value`) VALUES ('expense_prefix', 'EXP')
ON DUPLICATE KEY UPDATE `key` = `key`;

-- ---- 7. Seed accounts --------------------------------------------------------
-- The Phase 0 categories carried a name and nothing else. Give the ones still
-- untouched a code and a line explaining what belongs in them; anything renamed
-- since is left exactly as it is.
--
-- The running costs are listed one per account — Rent, Electricity, Water,
-- Internet & Airtime — rather than rolled into a single "Utilities". They are
-- separate questions ("what is rent costing us?" is not "what is power costing
-- us?") and a report can always add two lines together, but it can never take
-- one apart. Anything genuinely too small to track has Miscellaneous.
--
-- An earlier run of this file seeded that single "Utilities" account. Drop it
-- FIRST — it holds code 5700, which Rent now wants, and the unique key would
-- otherwise turn the whole Rent row into a no-op. Only when it is still exactly
-- as seeded and nothing has been booked to it: a renamed or used account is
-- somebody's decision, and a migration has no business overruling one.
DELETE FROM `expense_accounts`
 WHERE `name` = 'Utilities'
   AND `code` = '5700'
   AND `description` = 'Rent, power, water, internet and airtime.'
   AND `id` NOT IN (SELECT DISTINCT `account_id` FROM `expenses` WHERE `account_id` IS NOT NULL);

INSERT INTO `expense_accounts` (`code`, `name`, `description`) VALUES
    ('5100', 'Venue & Decor',      'Venue hire, staging, flowers, lighting and dressing.'),
    ('5200', 'Catering',           'Food, drink and the catering staff that come with them.'),
    ('5300', 'Equipment Hire',     'Sound, seating, marquees and anything else hired in for an event.'),
    ('5400', 'Transport',          'Fuel, vehicle hire, deliveries and courier runs.'),
    ('5500', 'Staff & Labour',     'Casual crew, setup labour and event-day staff.'),
    ('5600', 'Marketing',          'Advertising, printing, photography and the website.'),
    ('5700', 'Rent',               'Office and store rent.'),
    ('5710', 'Electricity',        'Power bills and generator fuel.'),
    ('5720', 'Water',              'Water bills and deliveries.'),
    ('5730', 'Internet & Airtime', 'Internet, phone bundles and airtime.'),
    ('5800', 'Bank & Charges',     'Bank charges, transfer fees and mobile money costs.'),
    ('5900', 'Miscellaneous',      'Anything with no better home — keep this one small.')
ON DUPLICATE KEY UPDATE
    `code`        = COALESCE(`expense_accounts`.`code`, VALUES(`code`)),
    `description` = COALESCE(`expense_accounts`.`description`, VALUES(`description`));

-- ---- 8. expenses.print -------------------------------------------------------
-- The voucher PDF, mirroring `payments.print` behind the receipt. A permission
-- of its own rather than sheltering under `expenses.view`, for the same reason
-- the payments module gave: "may see the register" must not silently mean "may
-- issue the paper that says money left this business".
--
-- Granted to every role that can already see expenses, except Viewer — which
-- holds `view` on everything and nothing else by design. Administrator picks it
-- up from the CROSS JOIN in schema.sql.
INSERT IGNORE INTO `permissions` (`code`, `module`, `action`, `label`, `description`, `group_label`, `sort_order`)
VALUES ('expenses.print', 'expenses', 'print', 'Print expense vouchers',
        'Open the expense voucher PDF, to print or file.', 'Expenses', 660);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id` FROM `roles` r JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'manager', 'accountant', 'staff')
  AND p.`code` = 'expenses.print';

-- Live sessions re-resolve their cached permission map off this counter.
INSERT INTO `settings` (`key`, `value`) VALUES ('permissions_version', '1')
ON DUPLICATE KEY UPDATE `value` = CAST(`value` AS UNSIGNED) + 1;
