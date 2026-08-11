/* =============================================================================
   Users module.
   Three independent blocks, each guarded by the element it drives so the one
   file can serve every screen in the module:
     1. the add/update modal + reset-password modal (users/userForm.php,
        included by both the list and the detail page)
     2. the /users/add deep link (users/userPage.php)
     3. the per-user permission matrix (users/userPermissions.php)

   Loaded by userPage.php, userShow.php and userPermissions.php via $page_scripts.
   ========================================================================== */
(function ($) {
    'use strict';

    /* ---- 1. Add / update modal + reset-password modal -------------------- */
    function initUserForm() {
        var $modal = $('#userModal'),
            $form  = $('#userForm');

        if (!$form.length) return;

        // Show/hide the create-only password block. Hidden fields are DISABLED
        // as well, so an edit submit cannot carry empty password values along.
        function passwordFields(show) {
            var $block = $form.find('.js-password-block');
            $block.toggleClass('hidden', !show);
            $block.find('input').prop('disabled', !show);
            $block.find('input[type=text]').prop('required', show);
            if (!show) $block.find('input[type=text]').val('');
        }

        // Add: blank form, password block back on.
        function reset() {
            $form.find('.js-password-block input').prop('disabled', false);  // reset() skips disabled fields
            $form[0].reset();
            $modal.find('.modal-title').text('Add user');
            $form.find('[name=action]').val('create');
            $form.find('[name=id]').val('');
            passwordFields(true);
            $form.find('.js-save-label').text('Create user');
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.form-error').remove();
        }

        // Edit: fill the form from the trigger's data-* attributes.
        // EDIT NEVER SHOWS PASSWORD FIELDS — a password is set at creation or
        // reset separately, never edited in place.
        $(document).on('click', '.js-edit-user', function () {
            var d = $(this).data();
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.form-error').remove();
            $modal.find('.modal-title').text('Edit user');
            $form.find('[name=action]').val('update');
            $form.find('[name=id]').val(d.id);
            ['name', 'email', 'phone', 'status'].forEach(function (f) {
                $form.find('[name=' + f + ']').val(d[f] != null ? d[f] : '');
            });
            $form.find('[name=role_id]').val(d.role_id || '');
            // 0 means no default was set — and also what a since-retired method
            // comes back as, since the picker only carries the active ones.
            $form.find('[name=default_method_id]').val(d.default_method_id || '');
            passwordFields(false);
            $form.find('.js-save-label').text('Save changes');
        });

        // Every "Add user" button on the page.
        $(document).on('click', '.js-add-user', reset);

        // Reset-password modal: carry the target user across.
        $(document).on('click', '.js-reset-password', function () {
            var d = $(this).data(), $rp = $('#resetPasswordForm');
            if (!$rp.length) return;
            $rp[0].reset();
            $rp.find('[name=id]').val(d.id);
            $('#resetPasswordModal').find('.js-target-name').text(d.name);
        });

        // Deep link: /users/add opens a blank modal.
        var r = (window.APP && window.APP.route) || {};
        if (r.action === 'add' && window.APP.allows('users.create')) {
            reset();
            openModal('userModal');
        }
    }

    /* ---- 2. Permission matrix ------------------------------------------- */
    // Live "Result" column: shows exactly what the server will resolve, so the
    // administrator sees the outcome before saving. Deny always wins.
    function initPermissionMatrix() {
        var $form = $('#permissionsForm');

        if (!$form.length) return;

        function paint($select) {
            var $row     = $select.closest('tr'),
                fromRole = $select.data('from-role') === 1,
                value    = $select.val(),
                label;

            if (value === 'inherit') {
                label = '<span class="text-muted">Inherit — ' + (fromRole ? 'allowed by role' : 'not in role') + '</span>';
            } else if (value === 'allow') {
                label = '<span class="badge badge-success">Allowed</span>' +
                        (fromRole ? ' <span class="text-xs text-muted">(role already grants it)</span>' : ' <span class="text-xs text-muted">extra grant</span>');
            } else {
                label = '<span class="badge badge-danger">Blocked</span>' +
                        (fromRole ? ' <span class="text-xs text-muted">overrides the role</span>' : '');
            }

            $row.find('.js-result').html(label);
            $row.find('.js-note').prop('disabled', value === 'inherit').toggleClass('opacity-50', value === 'inherit');
            $row.toggleClass('bg-red-50/40', value === 'deny');
        }

        function repaintAll() {
            var overrides = 0;
            $form.find('.js-effect').each(function () {
                paint($(this));
                if ($(this).val() !== 'inherit') overrides++;
            });
            $('#overrideCount').text(overrides);
        }

        $(document).on('change', '.js-effect', repaintAll);

        $('#btnInheritAll').on('click', function () { $form.find('.js-effect').val('inherit'); repaintAll(); });
        $('#btnBlockAll').on('click', function () {
            confirmDialog({
                title: 'Block every action?',
                text: 'They will still be able to sign in, but will not be able to do anything until you save a different set.',
                confirmText: 'Block everything'
            }).then(function (ok) {
                if (!ok) return;
                $form.find('.js-effect').val('deny');
                repaintAll();
            });
        });
        $(document).on('click', '.js-group-set', function () {
            var group = $(this).data('group'), value = $(this).data('value');
            $form.find('tr[data-group="' + group + '"]').find('.js-effect').val(value);
            repaintAll();
        });

        repaintAll();
    }

    $(function () {
        initUserForm();
        initPermissionMatrix();
    });

})(jQuery);
