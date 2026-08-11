/* =============================================================================
   Expenses module.
   Drives the shared add/update modal (expenses/expenseForm.php) from the
   register: fill it from a row's data-* attributes to edit, blank it to add,
   plus the /expenses/add and /expenses/edit/{id} deep links.

   Nothing here validates anything. An expense has no ceiling to check against —
   unlike a payment, which cannot exceed what an invoice owes — so there is no
   browser-side arithmetic to mirror: expense_validate() is the whole rule.

   The one thing worth knowing: the account picker is a Select2 control, and
   .val() alone does not move one. It has to be told with .trigger('change'),
   which is why it is set apart from the plain FIELDS loop.

   Loaded by expenses/expensePage.php via $page_scripts.
   ========================================================================== */
(function ($) {
    'use strict';

    $(function () {
        var $modal = $('#expenseModal'),
            $form  = $('#expenseForm');

        // The partial is only included when the user may create or update.
        if (!$form.length) return;

        var $account = $('#xf_account'),
            // jQuery .data() lower-cases the key: data-expense_date -> d.expense_date.
            // account_id is handled separately (Select2), so it is not in here.
            FIELDS   = ['expense_date', 'description', 'amount', 'payee',
                        'method_id', 'reference', 'notes'];

        // The method the form opens on in add mode: this user's default, which
        // the server marked selected. Read once, before anything resets it away.
        var defaultMethod = $('#xf_method').val();

        function clearErrors() {
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.form-error').remove();
        }

        // Add mode: blank form, dated today, no voucher line.
        function reset() {
            $modal.find('.modal-title').text('Record expense');
            $form[0].reset();
            $form.find('[name=action]').val('create');
            $form.find('[name=id]').val('');
            $('#xf_voucher_row').addClass('hidden');
            $('#xf_date').val($form.attr('data-today'));
            $('#xf_method').val(defaultMethod);
            $account.val('').trigger('change');
            clearErrors();
        }

        // Edit mode: fill from the trigger's data-* attributes.
        $(document).on('click', '.js-edit-expense', function () {
            var d = $(this).data();

            $modal.find('.modal-title').text('Edit expense');
            $form.find('[name=action]').val('update');
            $form.find('[name=id]').val(d.id);
            clearErrors();

            FIELDS.forEach(function (f) {
                $form.find('[name=' + f + ']').val(d[f] != null ? d[f] : '');
            });
            $account.val(String(d.account_id)).trigger('change');

            $('#xf_expense_no').text(d.expense_no || '');
            $('#xf_voucher_row').toggleClass('hidden', !d.expense_no);
        });

        // Every "Record expense" button on the page.
        $(document).on('click', '.js-add-expense', reset);

        // Deep links: /expenses/add opens a blank modal; /expenses/edit/{id}
        // opens the pre-filled modal for that row (if it is on the page).
        var r = (window.APP && window.APP.route) || {};
        if (r.action === 'add' && window.APP.allows('expenses.create')) {
            reset();
            openModal('expenseModal');
        } else if (r.action === 'edit' && r.id) {
            var $row = $('.js-edit-expense[data-id="' + r.id + '"]');
            if ($row.length) $row.trigger('click');
        }
    });

})(jQuery);
