/* =============================================================================
   Expense accounts (the Expense accounts tab of /settings).
   Drives the shared add/update modal (includes/layout/settingAccountForm.php)
   from the list: fill it from a row's data-* attributes to edit, blank it to
   add. Same shape as paymentMethods.js — an account is a name, an optional
   code, a description and a status.

   Loaded by settings/settingAccounts.php via $page_scripts.
   ========================================================================== */
(function ($) {
    'use strict';

    $(function () {
        var $modal = $('#accountModal'),
            $form  = $('#accountForm');

        // The partial is only included when the user may manage accounts.
        if (!$form.length) return;

        var FIELDS = ['code', 'name', 'description', 'status'];

        function clearErrors() {
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.form-error').remove();
        }

        // Add mode: blank form, no status field (an account is created active).
        function reset() {
            $modal.find('.modal-title').text('Add expense account');
            $form[0].reset();
            $form.find('[name=action]').val('create');
            $form.find('[name=id]').val('');
            $('#af_status_group').addClass('hidden');
            clearErrors();
        }

        // Edit mode: fill from the trigger's data-* attributes.
        $(document).on('click', '.js-edit-account', function () {
            var d = $(this).data();

            $modal.find('.modal-title').text('Edit expense account');
            $form.find('[name=action]').val('update');
            $form.find('[name=id]').val(d.id);
            clearErrors();

            FIELDS.forEach(function (f) {
                $form.find('[name=' + f + ']').val(d[f] != null ? d[f] : '');
            });

            $('#af_status_group').removeClass('hidden');   // status is editable only on update
        });

        // Every "Add account" button on the page.
        $(document).on('click', '.js-add-account', reset);

        // The code is stored upper case (the router does it), so the field shows
        // upper case as it is typed — keeping the caret where it was. Same rule
        // as the document prefixes in settings.js; repeated here because this
        // modal is not part of #settingsForm and that file never sees it.
        $form.on('input', '.js-upper', function () {
            var start = this.selectionStart, end = this.selectionEnd, upper = this.value.toUpperCase();
            if (upper !== this.value) {
                this.value = upper;
                if (start !== null) this.setSelectionRange(start, end);
            }
        });
    });

})(jQuery);
