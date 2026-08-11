/* =============================================================================
   Invoices module.
   The line-item editor itself is shared with quotations and lives in
   document.js, which this file loads alongside. What is here is the one thing
   that is true of an invoice and not of a quotation:

     MONEY ALREADY RECEIVED IS A FLOOR ON THE TOTAL.

   includes/invoice.php refuses an edit that would take the total below
   `amount_paid`. Waiting for that refusal means the user fills the whole form
   in, presses Save and is then told no — so the same rule is mirrored here and
   shown the instant the total crosses the line, with the Save button disabled
   while it is over.

   This is convenience, never security: the server check is the real one.

   Loaded by invoices/invoiceForm.php via $page_scripts, after document.js.
   ========================================================================== */
(function ($) {
    'use strict';

    $(function () {
        var $form = $('#documentForm');
        if (!$form.length) return;

        var paid = parseFloat($form.attr('data-amount-paid'));
        if (!isFinite(paid) || paid <= 0) return;      // nothing received; no floor

        var $warning = $('#paidWarning'),
            $balance = $('#sumBalance'),
            $save    = $form.find('[type=submit]'),
            fmt      = window.docFormatMoney || function (n) { return n.toFixed(2); };

        // Cents, not floats — the same comparison invoice_status() makes, for the
        // same reason (0.1 + 0.2 is not 0.3).
        function cents(n) { return Math.round(n * 100); }

        // document.js fires this on every recalculation with the new figures, so
        // the total never has to be re-derived or re-parsed off the page.
        $form.on('document:totals', function (e, sums) {
            var short = cents(paid) - cents(sums.total);

            $balance.text(fmt(Math.max(0, sums.total - paid)));

            if (short > 0) {
                $warning
                    .text('This invoice already has ' + fmt(paid) + ' recorded against it, so its total cannot '
                        + 'be reduced to ' + fmt(sums.total) + '. Issue a credit instead.')
                    .removeClass('hidden');
                $save.prop('disabled', true);
            } else {
                $warning.addClass('hidden');
                $save.prop('disabled', false);
            }
        });
    });

})(jQuery);
