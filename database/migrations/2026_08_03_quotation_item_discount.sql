-- ---------------------------------------------------------------------------
-- Per-line discounts on quotations.
--
-- A quotation now carries a discount at TWO levels:
--   • quotation_items.discount  — money off a single line
--   • quotations.discount       — money off the whole document (already existed)
--
-- Order of operations (see quote_totals() in includes/quote.php):
--   line_total = (quantity × unit_price) − line discount        [floored at 0]
--   subtotal   = Σ line_total
--   taxable    = subtotal − document discount                   [floored at 0]
--   total      = taxable + tax
--
-- Safe to re-run: the column is only added when it is missing. Existing rows
-- default to 0.00, which leaves every stored line_total correct as-is.
-- ---------------------------------------------------------------------------

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `quotation_items`
             ADD COLUMN `discount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `unit_price`',
        'SELECT ''quotation_items.discount already exists — nothing to do'' AS note'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'quotation_items'
      AND COLUMN_NAME  = 'discount'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
