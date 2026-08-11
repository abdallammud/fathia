-- ---------------------------------------------------------------------------
-- Documents are printed from the PDF, not from the browser.
--
-- The HTML print views (quotes/quotePrint.php, invoices/invoicePrint.php) are
-- gone: a quotation or an invoice is now opened as its PDF, and the browser's
-- own viewer does the printing and the saving. The permission codes are
-- UNCHANGED — `quotes.print` and `invoices.print` still gate the same thing,
-- getting the document out of the app — so no role loses or gains anything.
-- Only what the Roles & access screen reads out loud is corrected here.
--
-- Safe to re-run.
-- ---------------------------------------------------------------------------

UPDATE `permissions`
   SET `description` = 'Open the quotation PDF, to print or save.'
 WHERE `code` = 'quotes.print';

UPDATE `permissions`
   SET `description` = 'Open the invoice PDF, to print or save.'
 WHERE `code` = 'invoices.print';
