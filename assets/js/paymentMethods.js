/* =============================================================================
   Payment methods (the Payment methods tab of /settings).
   Drives the shared add/update modal (includes/layout/settingMethodForm.php)
   from the list: fill it from a row's data-* attributes to edit, blank it to
   add. Same shape as items.js — a method is a name and a status, nothing more.

   Loaded by settings/settingMethods.php via $page_scripts.
   ========================================================================== */
(function ($) {
    'use strict';

    $(function () {
        var $modal = $('#methodModal'),
            $form  = $('#methodForm');

        // The partial is only included when the user may change settings.
        if (!$form.length) return;

        // Add mode: blank form, no status field (a method is created active).
        function reset() {
            $modal.find('.modal-title').text('Add payment method');
            $form[0].reset();
            $form.find('[name=action]').val('create');
            $form.find('[name=id]').val('');
            $('#mf_status_group').addClass('hidden');
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.form-error').remove();
        }

        // Edit mode: fill from the trigger's data-* attributes.
        $(document).on('click', '.js-edit-method', function () {
            var d = $(this).data();

            $modal.find('.modal-title').text('Edit payment method');
            $form.find('[name=action]').val('update');
            $form.find('[name=id]').val(d.id);
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.form-error').remove();

            ['name', 'status'].forEach(function (f) {
                $form.find('[name=' + f + ']').val(d[f] != null ? d[f] : '');
            });

            $('#mf_status_group').removeClass('hidden');   // status is editable only on update
        });

        // Every "Add method" button on the page.
        $(document).on('click', '.js-add-method', reset);
    });

})(jQuery);
