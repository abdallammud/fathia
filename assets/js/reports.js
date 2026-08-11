/* =============================================================================
   Reports module.
   Keeps the two halves of the period control from disagreeing, and submits the
   toolbar when a picker changes.

   THE PROBLEM IT SOLVES: the toolbar carries a preset dropdown AND two date
   boxes for the same thing. Left alone they drift — you pick "Last month" while
   two custom dates sit underneath it, and the screen tells you one thing while
   the URL says another. So:

     pick a preset  -> the date boxes are emptied (the server derives them) and
                       the form is submitted
     pick a date    -> the preset switches to "Custom range", and nothing is
                       submitted until Apply, because a range needs both ends

   The server is the authority either way: report_period() in includes/report.php
   resolves the same rules, so the screen is correct with JavaScript switched
   off — this only saves the extra click.

   Loaded by every report screen via $page_scripts.
   ========================================================================== */
(function ($) {
    'use strict';

    $(function () {
        var $form = $('form[data-report-filters]');
        if (!$form.length) return;

        var $period = $form.find('[data-report-period]'),
            $dates  = $form.find('input[name="from"], input[name="to"]');

        $period.on('change', function () {
            if ($(this).val() === 'custom') {
                // Nothing to submit yet — the range is whatever gets typed next.
                $form.find('input[name="from"]').trigger('focus');
                return;
            }
            // A named span derives its own dates server-side; leaving the old
            // ones in the query string would be two answers to one question.
            $dates.val('');
            $form.trigger('submit');
        });

        // Pikaday fires 'change' through app.js's onSelect, so this covers both
        // the calendar and someone typing a date straight in.
        $dates.on('change', function () {
            if ($(this).val() !== '') $period.val('custom');
        });

        // The remaining pickers are plain filters: one change, one answer, so
        // they run the report immediately rather than waiting for Apply.
        $form.find('select[name="customer"], select[name="method"], select[name="account"], select[name="status"], select[name="basis"]')
             .on('change', function () { $form.trigger('submit'); });
    });
})(jQuery);
