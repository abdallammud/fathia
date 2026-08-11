/* =============================================================================
   Shared document editor — quotations AND invoices.
   The browser-side counterpart of includes/document.php: the two documents are
   the same shape, so they get the same editor rather than a copy each.

   It drives the line-item editor on quotes/quoteForm.php and
   invoices/invoiceForm.php — add/remove rows, prefill from the catalogue, live
   totals — and is guarded by the presence of #documentForm. Alongside it sit the
   two quick-adds: the + beside the customer picker and the + on each line, which
   raise the customers' and items' own modals for a record that does not exist
   yet and drop it straight into the field it was raised from, without the page
   reload that would cost the user a half-typed document.

   The figures the editor shows are display only: the backend recomputes every
   total from the posted lines with document_totals() before saving.

   The server passes its numbers in on #documentForm's data-* attributes:
     data-currency     the currency symbol from Settings, for formatting figures
                       the way money() does
     data-tax-rate     the rate for THIS document — a system setting, not a field
     data-next-index   the next lines[N] index to hand out
     data-doc-discount 1 when the discount was set on the document rather than
                       spread across the lines

   Anything true of only ONE of the two documents belongs in its own file —
   invoices.js is the worked example.

   Loaded by quoteForm.php · invoiceForm.php via $page_scripts.
   ========================================================================== */
(function ($) {
    'use strict';

    /* ---- 1. Line-item editor -------------------------------------------- */
    function initLineEditor() {
        var $form = $('#documentForm');

        if (!$form.length) return;

        var $body = $('#lineBody'),
            CUR   = String($form.attr('data-currency') || ''),
            GAP   = /[a-z]$/i.test(CUR) ? ' ' : '',        // matches money() in utilities.php
            TAX   = parseFloat($form.attr('data-tax-rate')) || 0,
            next  = parseInt($form.attr('data-next-index'), 10) || 0,
            // True when the discount was set on the document rather than spread
            // across the lines. Without it, clearing the line discounts back to
            // zero would leave their old sum sitting in the document figure.
            docDiscountSet = $form.attr('data-doc-discount') === '1';

        function fmt(n) {
            return CUR + GAP + (isFinite(n) ? n : 0).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        }
        function num($el) { var v = parseFloat($el.val()); return isFinite(v) ? v : 0; }
        function r2(n)    { return Math.round(n * 100) / 100; }

        // Published so a module file can format money the same way (invoices.js).
        window.docFormatMoney = fmt;

        // Mirrors document_totals() in includes/document.php. Subtotal is GROSS;
        // the one discount is either the sum of the line discounts or the figure
        // set on the document — never both, so nothing is ever counted twice.
        function recalc() {
            var subtotal = 0, lineDiscounts = 0;
            $body.find('.js-line').each(function () {
                var $r    = $(this),
                    gross = r2(num($r.find('.js-qty')) * num($r.find('.js-price'))),
                    // A line can never be discounted below nothing.
                    disc  = Math.min(Math.max(num($r.find('.js-line-discount')), 0), gross);
                $r.find('.js-line-total').text(fmt(r2(gross - disc)));
                lineDiscounts += disc;
                subtotal      += gross;
            });
            subtotal      = r2(subtotal);
            lineDiscounts = r2(lineDiscounts);

            // Line discounts win. Only when there are none does the document
            // figure apply, and the hidden input is kept in step either way.
            var discount = lineDiscounts > 0
                    ? lineDiscounts
                    : (docDiscountSet ? Math.max(num($('#qf_discount')), 0) : 0);
            discount = Math.min(discount, subtotal);
            $('#qf_discount').val(discount.toFixed(2));

            var taxable = r2(subtotal - discount),
                // taxable × TAX / 100, rounded to 2dp — the /100 and the ×100 of
                // the rounding cancel, leaving round(taxable × TAX) / 100.
                tax     = Math.round(taxable * Math.max(TAX, 0)) / 100,
                total   = r2(taxable + tax);

            $('#sumSubtotal').text(fmt(subtotal));
            $('#sumDiscount').text('− ' + fmt(discount));
            $('#sumTax').text(fmt(tax));
            $('#sumTotal').text(fmt(total));

            // Let a module file react to the new total without re-deriving it.
            $form.trigger('document:totals', [{ subtotal: subtotal, discount: discount, tax: tax, total: total }]);
        }

        // Pencil → a SweetAlert prompt. Setting a discount here clears every
        // line discount, which keeps the totals and the line table agreeing.
        $('#btnEditDiscount').on('click', function () {
            var gross = 0;
            $body.find('.js-line').each(function () {
                gross += r2(num($(this).find('.js-qty')) * num($(this).find('.js-price')));
            });
            gross = r2(gross);

            var hasLineDiscounts = $body.find('.js-line-discount').filter(function () {
                return num($(this)) > 0;
            }).length > 0;

            Swal.fire({
                title: 'Set discount',
                input: 'number',
                inputLabel: 'Amount in ' + CUR,
                inputValue: num($('#qf_discount')).toFixed(2),
                inputAttributes: { min: '0', max: String(gross), step: '0.01' },
                text: hasLineDiscounts
                    ? 'This will clear the discounts on every line.'
                    : '',
                icon: hasLineDiscounts ? 'warning' : undefined,
                heightAuto: false,
                scrollbarPadding: false,
                showCancelButton: true,
                confirmButtonText: 'Set discount',
                cancelButtonText: 'Cancel',
                reverseButtons: true,
                buttonsStyling: false,
                customClass: {
                    popup: 'swal-brand',
                    confirmButton: 'btn btn-primary',
                    cancelButton: 'btn btn-secondary'
                },
                inputValidator: function (value) {
                    var n = parseFloat(value);
                    if (value === '' || !isFinite(n)) return 'Enter an amount.';
                    if (n < 0) return 'The discount cannot be negative.';
                    if (n > gross) return 'That is more than the subtotal (' + fmt(gross) + ').';
                    return null;
                }
            }).then(function (res) {
                if (!res.isConfirmed) return;
                $body.find('.js-line-discount').val('0.00');   // the two cannot coexist
                $('#qf_discount').val(r2(parseFloat(res.value)).toFixed(2));
                docDiscountSet = true;
                recalc();
            });
        });

        function addLine() {
            $body.append($('#lineTemplate').html().replace(/__N__/g, next++));
            // The cloned row's item picker is [data-search] — turn it into a
            // Select2 now, or a row added after page load stays a plain <select>.
            if (window.refreshWidgets) window.refreshWidgets($body.find('.js-line').last());
            recalc();
        }

        $('#btnAddLine').on('click', addLine);

        $body.on('click', '.js-remove-line', function () {
            $(this).closest('.js-line').remove();
            if (!$body.find('.js-line').length) addLine();   // never leave the table empty
            recalc();
        });

        // Choosing a catalogue item fills the blanks but never overwrites typing.
        $body.on('change', '.js-item', function () {
            var $opt = $(this).find('option:selected'), $row = $(this).closest('.js-line');
            // The unit label follows the item unconditionally — it is the
            // catalogue's, not the line's — so switching back to "Custom line"
            // clears it rather than leaving the previous item's unit behind.
            $row.find('.js-unit').text($opt.val() ? ($opt.data('unit') || '') : '');
            if (!$opt.val()) return;
            var $desc = $row.find('.js-desc'), $price = $row.find('.js-price');
            if (!$desc.val()) $desc.val($opt.data('desc'));
            if (!parseFloat($price.val())) $price.val($opt.data('price'));
            recalc();
        });

        $body.on('input', '.js-qty, .js-price', recalc);
        // Touching a line discount puts the document back into line-driven mode,
        // so a figure previously set via the pencil is dropped rather than
        // lingering once the line discounts are cleared back to zero.
        $body.on('input', '.js-line-discount', function () {
            docDiscountSet = false;
            recalc();
        });

        if (!$body.find('.js-line').length) addLine();   // a blank row to start on
        recalc();
    }

    /* ---- 2. Customer quick-add ------------------------------------------
       The + beside the customer picker opens customers/customerForm.php — the
       very same modal the Customers page uses, included by the two form pages
       when the user may create customers.

       The modal posts through the ordinary [data-ajax] path, which would
       normally reload the page on success; a half-typed document would go with
       it. So the save is intercepted at `ajax:success`: preventDefault() holds
       the page still and the customer the backend hands back is appended to the
       picker and selected. customers.js is deliberately NOT loaded here — its
       deep-link block would pop the modal open on /quotes/add. */
    function initCustomerQuickAdd() {
        var $picker = $('#documentForm select[name="customer_id"]'),
            $modal  = $('#customerModal'),
            $form   = $('#customerForm');

        if (!$picker.length || !$form.length) return;

        // Always a blank create — editing a customer stays on the Customers
        // page, where the rest of the record is in view.
        $(document).on('click', '.js-add-customer', function () {
            $modal.find('.modal-title').text('Add customer');
            $form[0].reset();
            $form.find('[name=action]').val('create');
            $form.find('[name=id]').val('');
            $('#cf_status_group').addClass('hidden');   // new customers are active
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.form-error').remove();
            openModal('customerModal');
        });

        $form.on('ajax:success', function (e, res) {
            if (!res.customer) return;
            e.preventDefault();                          // no reload — see above

            var c     = res.customer,
                label = c.name + (c.company ? ' — ' + c.company : '');

            // new Option(text, value, defaultSelected, selected); the change is
            // what tells Select2 to redraw its closed control.
            $picker.append(new Option(label, c.id, true, true)).trigger('change');
            $picker.removeClass('is-invalid').closest('.form-group').find('.form-error').remove();

            // The "you need a customer first" warning no longer applies.
            $('.js-no-customers').remove();
        });
    }

    /* ---- 3. Item quick-add ----------------------------------------------
       The + on a line opens items/itemForm.php — the same modal the Items page
       uses — for something the catalogue does not carry yet. Same trick as the
       customer above: `ajax:success` is intercepted so the page does not reload.

       Two differences from the customer. The picker is per line, so the row the
       + was pressed on is remembered and is the one that gets the new item;
       and the option is appended to EVERY picker, #lineTemplate included, so
       the item is there for the other lines and for rows added afterwards. */
    function initItemQuickAdd() {
        var $doc  = $('#documentForm'),
            $form = $('#itemForm'),
            $tpl  = $('#lineTemplate'),
            $pendingRow = null;              // the line the modal was opened from

        if (!$doc.length || !$form.length) return;

        // Always a blank create — editing the catalogue stays on the Items page.
        $doc.on('click', '.js-add-item', function () {
            $pendingRow = $(this).closest('.js-line');
            $('#itemModal').find('.modal-title').text('Add item');
            $form[0].reset();
            $form.find('[name=action]').val('create');
            $form.find('[name=id]').val('');
            $('#if_status_group').addClass('hidden');    // new items are active
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.form-error').remove();
            openModal('itemModal');
        });

        // An option carrying the data-* the .js-item change handler reads.
        function buildOption(item) {
            var opt = new Option(item.name + ' (' + item.unit + ')', item.id);
            $(opt).attr({
                'data-desc':  item.name,
                'data-price': item.unit_price,
                'data-unit':  item.unit
            });
            return opt;
        }

        $form.on('ajax:success', function (e, res) {
            if (!res.item) return;
            e.preventDefault();                          // no reload — see above

            // Every existing picker, and the template so later rows have it too.
            // Setting a <template>'s content is reflected by .html(), which is
            // what addLine() clones from.
            $doc.find('.js-item').each(function () {
                $(this).append(buildOption(res.item));
            });
            if ($tpl.length && $tpl[0].content) {
                $($tpl[0].content).find('.js-item').append(buildOption(res.item));
            }

            // Choose it on the line the + was pressed on. The change handler
            // does the rest — description, price, unit label, totals — exactly
            // as if the item had been picked from the catalogue.
            if ($pendingRow && $pendingRow.closest('body').length) {
                $pendingRow.find('.js-item').val(res.item.id).trigger('change');
            }
            $pendingRow = null;
        });
    }

    $(function () {
        initLineEditor();
        initCustomerQuickAdd();
        initItemQuickAdd();
    });

})(jQuery);
