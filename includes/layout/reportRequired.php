<?php
/**
 * What a report shows INSTEAD of itself when a filter it cannot run without has
 * not been chosen — see report_missing_filters().
 *
 * Not an empty table and not a zeroed summary: both of those are answers, and a
 * statement with no customer has no answer to give. A run of zeros on a screen
 * headed "Statement of account" is worse than no report at all, because it
 * reads as a customer who owes nothing.
 *
 * Set before including:
 *   $report_def  the report being drawn
 *   $missing     what report_missing_filters() returned
 *
 * The picker itself is already in the toolbar above, so this only has to point
 * at it.
 */
$what = implode(' and ', $missing);
?>
<div class="card">
    <div class="needs-filter">
        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 4h18M6 9h12M10 14h4M11 19h2"/>
        </svg>
        <h3 class="text-brand-800 font-semibold mb-1">Choose <?= e($what) ?> to run this report</h3>
        <p class="text-sm text-muted max-w-md mx-auto">
            <?= e($report_def['title'] ?? 'This report') ?> needs <?= e($what) ?> before it can be generated.
            Pick one in the filters above.
        </p>
    </div>
</div>
