-- ---------------------------------------------------------------------------
-- Invoices module.
--
-- An invoice is the same shape as a quotation, so its line items need the same
-- per-line discount `quotation_items` gained in 2026_08_03. Without it a
-- quotation carrying line discounts could not be converted into an invoice
-- without flattening them into a single document figure — the two documents
-- would stop reconciling line for line.
--
-- Order of operations (document_totals() in includes/document.php, shared by
-- both modules):
--   line_total = (quantity × unit_price) − line discount        [floored at 0]
--   subtotal   = Σ (quantity × unit_price)
--   taxable    = subtotal − discount                            [floored at 0]
--   total      = taxable + tax
--
-- Safe to re-run: the column is only added when it is missing, and existing
-- rows default to 0.00, which leaves every stored line_total correct as-is.
-- ---------------------------------------------------------------------------

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `invoice_items`
             ADD COLUMN `discount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `unit_price`',
        'SELECT ''invoice_items.discount already exists — nothing to do'' AS note'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'invoice_items'
      AND COLUMN_NAME  = 'discount'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Two more managed settings, mirroring the quotation pair the Settings screen
-- already carries (quote_validity_days / quote_terms).
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES
    ('invoice_due_days', '14'),
    ('invoice_terms',    '');
