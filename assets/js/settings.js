/* =============================================================================
   Settings module.
   Keeps the three "this is what it will look like" previews under the cards in
   step with what is being typed, and forces upper case on the fields that store
   it that way (document prefixes, currency code) so the input never disagrees
   with what the server will save.

   The formatting rules here mirror setting_preview_*() in includes/setting.php
   and money() / doc_number() in includes/utilities.php — change one, change the
   others.

   Loaded by settings/settingPage.php via $page_scripts.
   ========================================================================== */
(function ($) {
    'use strict';

    $(function () {
        var $form = $('#settingsForm');
        if (!$form.length) return;

        function val(name) { return $.trim($form.find('[name="' + name + '"]').val() || ''); }

        // 1234.5 -> "1,234.50"
        function thousands(amount) {
            var parts = amount.toFixed(2).split('.');
            return parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',') + '.' + parts[1];
        }

        // doc_number(): PREFIX-YEAR-0001
        function docNumber(prefix, fallback) {
            return (prefix || fallback) + '-' + new Date().getFullYear() + '-0001';
        }

        function refresh() {
            // Tax: "VAT 16%" — trailing zeros dropped, as the document prints it.
            var label = val('tax_label') || 'VAT',
                rate  = parseFloat(val('tax_rate'));
            if (isNaN(rate)) rate = 0;
            $('#taxPreview').text(label + ' ' + String(parseFloat(rate.toFixed(2))) + '%');

            // Money: a word-like symbol (KSh) takes a space, a sign ($) does not.
            var symbol = val('currency') || '$',
                gap    = /[A-Za-z]$/.test(symbol) ? ' ' : '';
            $('#moneyPreview').text(symbol + gap + thousands(1234.5));

            $('#numberPreview').text([
                docNumber(val('quote_prefix'), 'QUO'),
                docNumber(val('invoice_prefix'), 'INV'),
                docNumber(val('payment_prefix'), 'PAY'),
                docNumber(val('expense_prefix'), 'EXP')
            ].join(' · '));
        }

        // Upper-case as you type, keeping the caret where the user left it.
        $form.on('input', '.js-upper', function () {
            var start = this.selectionStart, end = this.selectionEnd, upper = this.value.toUpperCase();
            if (upper !== this.value) {
                this.value = upper;
                if (start !== null) this.setSelectionRange(start, end);
            }
        });

        $form.on('input change', 'input, textarea', refresh);
        refresh();
    });

})(jQuery);
