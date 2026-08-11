-- ---------------------------------------------------------------------------
-- Document locks: a quotation with an invoice against it cannot be deleted.
--
-- `fk_invoice_quote` was ON DELETE SET NULL, which meant deleting a converted
-- quotation SUCCEEDED and quietly cut its invoice loose: the invoice survived
-- with quotation_id = NULL and no record of where its figures had come from.
-- The catch block in includes/quote.php that claimed to prevent this could
-- never fire, because the delete never raised an error.
--
-- RESTRICT makes the database refuse it, behind the explicit check now in the
-- delete action. Deleting an INVOICE is unaffected — that direction is the
-- invoice's own row going away, and includes/invoice.php still releases the
-- quotation back to 'accepted' when it does.
--
-- Invoices already carrying quotation_id = NULL (raised directly, or orphaned
-- before this) are untouched: RESTRICT only bites when a referenced parent is
-- deleted, and NULL references nothing.
--
-- Safe to re-run: the DROP is conditional on the constraint existing.
-- ---------------------------------------------------------------------------

SET @drop := (
    SELECT IF(COUNT(*) > 0,
        'ALTER TABLE `invoices` DROP FOREIGN KEY `fk_invoice_quote`',
        'SELECT "fk_invoice_quote not present, nothing to drop"')
      FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE()
       AND TABLE_NAME        = 'invoices'
       AND CONSTRAINT_NAME   = 'fk_invoice_quote'
);
PREPARE stmt FROM @drop;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

ALTER TABLE `invoices`
    ADD CONSTRAINT `fk_invoice_quote`
    FOREIGN KEY (`quotation_id`) REFERENCES `quotations` (`id`)
    ON DELETE RESTRICT;
