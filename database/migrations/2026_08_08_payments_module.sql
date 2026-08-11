-- ---------------------------------------------------------------------------
-- Payments module.
--
-- Two things the `payments` table was seeded without:
--
--   1. `receipt_no` — PAY-2026-0001. The Settings screen has carried a
--      "Receipt prefix" (`payment_prefix`) since the settings screen landed,
--      with nothing to apply it to. A payment is the one document in the system
--      that goes back to the customer as proof, so it needs a number of its own
--      that is quotable over the phone — not an auto-increment id. Numbered the
--      same way as quotations and invoices: prefix, year, four digits,
--      restarting each year (document_next_number() in includes/document.php).
--
--      NULL is allowed by the column but never written by the app: it is what
--      lets this run against a table that already holds rows. The UNIQUE key
--      tolerates many NULLs and is the real guarantee against two payments
--      taking the same number under a concurrent save — includes/payment.php
--      retries once on it, exactly as the invoice create action does.
--
--   2. `payments.print` — the permission behind the receipt PDF, mirroring
--      `quotes.print` / `invoices.print`. Without it the PDF would have to
--      shelter under payments.view, and "may see the register" would silently
--      mean "may issue receipts". Granted to every role that can already see
--      payments; Administrator picks it up from the CROSS JOIN in schema.sql.
--
-- Safe to re-run: the column is only added when missing, the index only when
-- missing, and both INSERTs are IGNORE / conditional.
-- ---------------------------------------------------------------------------

-- ---- 1. payments.receipt_no --------------------------------------------------
SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `payments`
             ADD COLUMN `receipt_no` VARCHAR(30) DEFAULT NULL AFTER `id`',
        'SELECT ''payments.receipt_no already exists — nothing to do'' AS note'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'payments'
      AND COLUMN_NAME  = 'receipt_no'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `payments` ADD UNIQUE KEY `uq_receipt_no` (`receipt_no`)',
        'SELECT ''uq_receipt_no already exists — nothing to do'' AS note'
    )
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'payments'
      AND INDEX_NAME   = 'uq_receipt_no'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Any payment recorded before this migration has no receipt number. Number them
-- in the order they were entered, using the year each was recorded in, so the
-- sequence the app continues from is unbroken.
SET @seq := 0;
SET @yr  := '';
UPDATE `payments` p
   JOIN (
       SELECT `id`,
              DATE_FORMAT(`payment_date`, '%Y') AS `yr`,
              @seq := IF(@yr = DATE_FORMAT(`payment_date`, '%Y'), @seq + 1, 1) AS `n`,
              @yr  := DATE_FORMAT(`payment_date`, '%Y') AS `dummy`
         FROM `payments`
        WHERE `receipt_no` IS NULL
        ORDER BY DATE_FORMAT(`payment_date`, '%Y'), `id`
   ) AS s ON s.`id` = p.`id`
    SET p.`receipt_no` = CONCAT(
        (SELECT COALESCE(NULLIF(`value`, ''), 'PAY') FROM `settings` WHERE `key` = 'payment_prefix'),
        '-', s.`yr`, '-', LPAD(s.`n`, 4, '0'))
  WHERE p.`receipt_no` IS NULL;

-- ---- 2. payments.print -------------------------------------------------------
INSERT IGNORE INTO `permissions` (`code`, `module`, `action`, `label`, `description`, `group_label`, `sort_order`)
VALUES ('payments.print', 'payments', 'print', 'Print receipts', 'Open the payment receipt PDF, to print or send.', 'Payments', 550);

-- Administrator is `is_super` and bypasses the table, but schema.sql still
-- mirrors every permission onto it so the matrix reads accurately.
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id` FROM `roles` r JOIN `permissions` p
WHERE r.`slug` IN ('admin', 'manager', 'accountant', 'staff')
  AND p.`code` = 'payments.print';
