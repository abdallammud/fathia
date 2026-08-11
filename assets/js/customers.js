/* =============================================================================
   Customers module.
   Drives the shared add/update modal (customers/customerForm.php) from the
   list page: fill it from a row's data-* attributes to edit, blank it to add,
   plus the /customers/add and /customers/edit/{id} deep links.

   Loaded by customers/customerPage.php via $page_scripts.
   ========================================================================== */
(function ($) {
    'use strict';

    $(function () {
        var $modal = $('#customerModal'),
            $form  = $('#customerForm');

        // The partial is only included when the user may create or update, so
        // on a read-only visit there is nothing here to drive.
        if (!$form.length) return;

        var FIELDS = ['name', 'company', 'email', 'phone', 'address', 'city', 'notes', 'status'];

        // Add mode: blank form, no status field (new customers are always active).
        function reset() {
            $modal.find('.modal-title').text('Add customer');
            $form[0].reset();
            $form.find('[name=action]').val('create');
            $form.find('[name=id]').val('');
            $('#cf_status_group').addClass('hidden');
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.form-error').remove();
        }

        // Edit mode: fill from the trigger's data-* attributes.
        $(document).on('click', '.js-edit-customer', function () {
            var d = $(this).data();
            $modal.find('.modal-title').text('Edit customer');
            $form.find('[name=action]').val('update');
            $form.find('[name=id]').val(d.id);
            FIELDS.forEach(function (f) {
                $form.find('[name=' + f + ']').val(d[f] != null ? d[f] : '');
            });
            $('#cf_status_group').removeClass('hidden'); // status is editable only on update
        });

        // Every "Add customer" button on the page.
        $(document).on('click', '.js-add-customer', reset);

        // Deep links: /customers/add opens a blank modal; /customers/edit/{id}
        // opens the pre-filled modal for that row (if it's on the current page).
        var r = (window.APP && window.APP.route) || {};
        if (r.action === 'add' && window.APP.allows('customers.create')) {
            reset();
            openModal('customerModal');
        } else if (r.action === 'edit' && r.id) {
            var $row = $('.js-edit-customer[data-id="' + r.id + '"]');
            if ($row.length) $row.trigger('click');
        }
    });

})(jQuery);
