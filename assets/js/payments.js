/* =============================================================================
   Payments module.
   Drives the shared add/update modal (payments/paymentForm.php) from the
   register and from the invoice screen: fill it from a row's data-* attributes
   to edit, blank it to add, plus the /payments/add?invoice={id} deep link the
   invoice's "Receive payment" button uses.

   The one rule it mirrors from the server:

     A PAYMENT CANNOT EXCEED WHAT THE INVOICE STILL OWES.

   Each option in the invoice picker carries data-balance, so the cap is known
   the moment an invoice is chosen. THE AMOUNT FIELD FOLLOWS FROM THAT:

     no invoice chosen  -> readonly and empty. There is no amount to type before
                           there is something to pay it against.
     invoice chosen     -> opens, and is FILLED IN with the whole balance —
                           settling an invoice outright is what nearly every
                           payment is, so the common case needs no typing. Type
                           over it for a part payment; the balance is the
                           ceiling, not the only option.
     typed over the cap -> REFUSED as it is typed. The keystroke that would take
                           the figure past the ceiling is rolled back to the last
                           value that fitted, so the field can never show an
                           amount the invoice cannot take.

   The picker itself only ever lists invoices that still owe something. The one
   exception is correcting a receipt written against an invoice since settled:
   that single invoice is injected from the edit button's data-invoice_*
   attributes while the modal is open, and removed again on the next add.

   When EDITING, the payment's own amount is added back to the invoice it is
   already against: the money being replaced is not money being added, which is
   the same allowance payment_allowance() works out server-side. An edit opens on
   the amount actually recorded, NOT on the balance — only changing the invoice
   refills it.

   This is convenience, never security: payment_validate() is the real check.

   Loaded by payments/paymentPage.php and invoices/invoiceShow.php via
   $page_scripts.
   ========================================================================== */
(function ($) {
    'use strict';

    $(function () {
        var $modal = $('#paymentModal'),
            $form  = $('#paymentForm');

        // The partial is only included when the user may create or update.
        if (!$form.length) return;

        var $invoice = $('#pf_invoice'),
            $amount  = $('#pf_amount'),
            $method  = $('#pf_method'),
            $hint    = $('#pf_balance_hint'),
            // jQuery .data() lower-cases the key: data-payment_date -> d.payment_date.
            FIELDS   = ['payment_date', 'amount', 'method_id', 'reference', 'notes'];

        // The payment being edited: which invoice it is already against, and for
        // how much. Both zero in add mode, which makes the allowance below the
        // plain balance without a special case.
        var editing = { invoiceId: 0, amount: 0 };

        // Same shape as money() in utilities.php: a symbol made of letters
        // ("KSh") gets a space, a sign ($, €) sits flush against the figure.
        var CUR = String((window.APP && window.APP.currency) || ''),
            GAP = /[a-z]$/i.test(CUR) ? ' ' : '';

        function money(n) {
            return CUR + GAP + (isFinite(n) ? n : 0).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        }

        /**
         * How much of this payment is already counted against the invoice now
         * chosen — its own amount when editing a receipt still on that invoice,
         * 0 in add mode or once it has been moved elsewhere.
         */
        function ownContribution() {
            var val = $invoice.val();
            return (editing.invoiceId && String(editing.invoiceId) === String(val))
                ? editing.amount
                : 0;
        }

        /** What the chosen invoice can still take from THIS payment. */
        function allowance() {
            var $opt = $invoice.find('option:selected'),
                bal  = parseFloat($opt.attr('data-balance'));

            if (!$opt.val() || !isFinite(bal)) return null;

            // Editing a payment already against this invoice: its own amount is
            // being replaced, not added, so it comes back into the allowance.
            return Math.round((bal + ownContribution()) * 100) / 100;
        }

        /**
         * Point the amount field at whatever invoice is now chosen: open or lock
         * it, cap it, and say what is outstanding.
         *
         * $fill is true only when the INVOICE just changed — that is the moment
         * the balance becomes the right answer. Opening an existing receipt for
         * correction passes false, so the amount it actually carries survives.
         */
        function refreshBalance(fill) {
            var max = allowance(),
                // How much of that ceiling is this payment's own money coming
                // back — i.e. whether `max` is the invoice's balance or this
                // payment's limit. The two are different numbers when editing,
                // and the line under the picker must not call one the other.
                own = ownContribution();

            // No invoice, or one with nothing left owing: there is no amount to
            // type. Locked and cleared beats an open box that can only be wrong.
            if (max === null || max <= 0) {
                setAmount('');
                $amount.prop('readonly', true).removeAttr('max')
                       .attr('placeholder', max === null ? 'Choose an invoice first' : 'Nothing outstanding');
                $hint.toggleClass('hidden', max === null).text(max === null ? '' : 'This invoice is settled in full.');
                return;
            }

            $amount.prop('readonly', false).attr('max', max.toFixed(2)).attr('placeholder', '0.00');
            // Editing: `max` is the balance PLUS this payment's own money, so it
            // is this payment's ceiling and not what the invoice is owed.
            $hint.removeClass('hidden').text(own > 0
                ? money(max) + ' is the most this payment can be.'
                : money(max) + ' outstanding on this invoice.');

            if (fill) setAmount(max.toFixed(2));
        }

        // A new invoice means a new balance, and that balance is the amount.
        $invoice.on('change', function () { refreshBalance(true); });

        /* ---- The one settled invoice an edit is allowed to keep -------------
           The picker holds only invoices that still owe something, so a receipt
           written against one since settled has no option to sit on. Rather
           than loosening the list for everybody, the edit brings its own: one
           option built from the row's data-invoice_* attributes, dropped again
           the moment the modal is reused for anything else. */
        function clearInjected() {
            $invoice.find('option.js-injected').remove();
            $method.find('option.js-injected').remove();
        }

        /**
         * The same problem, one field down: the method picker holds only ACTIVE
         * methods, so a receipt taken on one since retired has no option to sit
         * on. Its name rides along on the edit button.
         */
        function injectMethod(d) {
            if (!d.method_id) return;
            if ($method.find('option[value="' + d.method_id + '"]').length) return;

            $('<option>')
                .addClass('js-injected')
                .attr('value', d.method_id)
                .text((d.method_name || 'Method #' + d.method_id) + ' (retired)')
                .appendTo($method);
        }

        function injectInvoice(d) {
            clearInjected();
            if (!d.invoice_id) return;

            // Already in the list (the invoice still owes something): nothing
            // to add, and adding it would duplicate the option.
            if ($invoice.find('option[value="' + d.invoice_id + '"]').length) return;

            var bal   = parseFloat(d.invoice_balance),
                label = d.invoice_label || d.invoice_no || ('Invoice #' + d.invoice_id);

            if (!isFinite(bal)) bal = 0;

            $('<option>')
                .addClass('js-injected')
                .attr('value', d.invoice_id)
                .attr('data-balance', bal.toFixed(2))
                .attr('data-invoice_no', d.invoice_no || '')
                .text(label + (bal > 0 ? '' : ' (settled)'))
                .appendTo($invoice);
        }

        /* ---- The cap, enforced as it is typed ---------------------------
           A keystroke that would take the figure past what the invoice can
           take is rolled back to the last value that fitted, so an amount over
           the ceiling never appears in the box at all. `lastGood` is that
           value, and setAmount() is the only other thing allowed to move it —
           every programmatic write goes through there so a rollback can never
           restore a figure from a different invoice.

           This covers pasting and the spinner arrows too: both raise `input`. */
        var lastGood = '';

        function setAmount(value) {
            lastGood = value;
            $amount.val(value);
        }

        $amount.on('input', function () {
            var max = allowance(),
                raw = $amount.val();

            // No invoice: the field is readonly anyway, nothing to enforce.
            if (max === null) { lastGood = raw; return; }

            // An empty box is allowed — and is also what a number input reports
            // mid-way through typing "11." — so `lastGood` is deliberately NOT
            // cleared here. Wiping it would make the next over-the-limit
            // keystroke empty the field instead of falling back to "11".
            if (raw === '') return;

            // A number input reports '' for un-parseable content ("1e"), so
            // anything reaching here is either a number or already handled.
            var val = parseFloat(raw);
            if (!isFinite(val) || val > max) {
                $amount.val(lastGood);
                return;
            }
            lastGood = raw;
        });

        // Backstop for a value that arrives without an `input` event at all.
        $amount.on('change', function () {
            var max = allowance(),
                val = parseFloat($amount.val());

            if (max !== null && isFinite(val) && val > max) setAmount(max.toFixed(2));
        });

        // Add mode: blank form, dated today, no receipt line. $invoiceId
        // pre-points it at one invoice (the Receive payment button).
        function reset(invoiceId) {
            $modal.find('.modal-title').text('Record payment');
            $form[0].reset();
            $form.find('[name=action]').val('create');
            $form.find('[name=id]').val('');
            $('#pf_receipt_row').addClass('hidden');
            $('#pf_date').val($form.attr('data-today'));
            setAmount('');
            editing = { invoiceId: 0, amount: 0 };
            // A settled invoice left over from a previous edit is not payable.
            clearInjected();
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.form-error').remove();

            // .val() alone does not move a Select2 control — it needs telling.
            // A plain 'change' is wanted here: it runs refreshBalance(true), so
            // an invoice named by the Receive payment button arrives with its
            // balance already filled in, and a blank add locks the amount field.
            $invoice.val(invoiceId ? String(invoiceId) : '').trigger('change');
        }

        // Edit mode: fill from the trigger's data-* attributes.
        $(document).on('click', '.js-edit-payment', function () {
            var d = $(this).data();

            $modal.find('.modal-title').text('Edit payment');
            $form.find('[name=action]').val('update');
            $form.find('[name=id]').val(d.id);
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.form-error').remove();

            editing = { invoiceId: d.invoice_id, amount: parseFloat(d.amount) || 0 };

            // Its own invoice and method, in case the pickers no longer carry
            // them. Both go in BEFORE the fields are written, or .val() would
            // find no option to select and silently fall back to the first.
            injectInvoice(d);
            injectMethod(d);

            FIELDS.forEach(function (f) {
                $form.find('[name=' + f + ']').val(d[f] != null ? d[f] : '');
            });
            // The amount was just written straight into the field, so the
            // typing guard has to be told what it is looking at.
            setAmount($amount.val());

            // 'change.select2' redraws the control WITHOUT running the handler
            // above — that one refills the amount from the balance, which would
            // throw away the amount this receipt was actually written for. The
            // refresh is then made by hand, with fill off.
            $invoice.val(String(d.invoice_id)).trigger('change.select2');
            refreshBalance(false);

            $('#pf_receipt_no').text(d.receipt_no || '');
            $('#pf_receipt_row').toggleClass('hidden', !d.receipt_no);
        });

        // Every "Record payment" button on the page. One may name an invoice.
        $(document).on('click', '.js-add-payment', function () {
            reset($(this).data('invoice_id'));
        });

        // Deep links. /payments/add opens a blank modal — pre-pointed at an
        // invoice when the page resolved a ?invoice={id} (see paymentPage.php),
        // which is how "Receive payment" arrives from the invoice screen.
        // /payments/edit/{id} opens the pre-filled modal for that row.
        var r = (window.APP && window.APP.route) || {};
        if (r.action === 'add' && window.APP.allows('payments.create')) {
            reset(parseInt($form.attr('data-preselect'), 10) || 0);
            openModal('paymentModal');
        } else if (r.action === 'edit' && r.id) {
            var $row = $('.js-edit-payment[data-id="' + r.id + '"]');
            if ($row.length) $row.trigger('click');
        }
    });

})(jQuery);
