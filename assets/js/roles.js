/* =============================================================================
   Roles module.
   The role editor's permission checklist: a live grant count and per-group
   "select all" toggles that show a partial selection as indeterminate.

   Loaded by roles/roleForm.php via $page_scripts.
   ========================================================================== */
(function ($) {
    'use strict';

    $(function () {
        var $form = $('#roleForm');

        if (!$form.length) return;

        function refresh() {
            $('#grantCount').text($form.find('.js-perm:checked').length);
            $form.find('.js-group-toggle').each(function () {
                var group = $(this).data('group'),
                    $in   = $form.find('.js-perm[data-group="' + group + '"]'),
                    on    = $in.filter(':checked').length;
                this.checked       = on === $in.length && on > 0;
                this.indeterminate = on > 0 && on < $in.length;
            });
        }

        $(document).on('change', '.js-perm', refresh);
        $(document).on('change', '.js-group-toggle', function () {
            var group = $(this).data('group');
            $form.find('.js-perm[data-group="' + group + '"]').prop('checked', this.checked);
            refresh();
        });
        $('#btnSelectAll').on('click', function () { $form.find('.js-perm').prop('checked', true);  refresh(); });
        $('#btnClearAll').on('click',  function () { $form.find('.js-perm').prop('checked', false); refresh(); });

        refresh();
    });

})(jQuery);
