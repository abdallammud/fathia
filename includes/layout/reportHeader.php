<?php
/**
 * The band every report screen opens on: WHAT the report is and WHICH SPAN it
 * covers, then the exports.
 *
 * Replaces the old tab strip. Tabs put five reports across the top of each
 * other and made the title compete with them; a report is a document, and the
 * first two things a document has to say are its name and its period — the two
 * things somebody reading a printout in a week needs and cannot recover. The
 * way to another report is the hub, one click away on the left.
 *
 * Set before including:
 *   $report_def     the row from report_definitions() for the screen being drawn
 *   $report_filters what report_filters() returned (so the exports carry them)
 *
 * The exports are gated on `reports.export` — a user may be trusted to read
 * figures on screen without being able to walk out with the file — and they are
 * dropped entirely while a required filter is missing, since there is no report
 * yet to export.
 */
$filters   = $report_filters ?? report_filters();
$canExport = can('reports.export') && !empty($report_def['slug']);
$missing   = !empty($report_def['slug']) ? report_missing_filters($report_def, $filters) : [];
?>
<header class="page-head mb-5">
    <div class="min-w-0">
        <a href="<?= e(url('reports')) ?>" class="inline-flex items-center gap-1.5 text-xs text-white/60 hover:text-white mb-1">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            All reports
        </a>

        <h2 class="page-head-title"><?= e($report_def['title'] ?? $report_def['label'] ?? 'Reports') ?></h2>

        <p class="page-head-meta">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M8 7V3m8 4V3M3 11h18M5 5h14a2 2 0 012 2v12a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2z"/></svg>
            <?= e($filters['label']) ?>
        </p>
    </div>

    <?php if ($canExport && !$missing): ?>
        <div class="flex items-center gap-2">
            <a href="<?= e(report_export_url($report_def, $filters, 'csv')) ?>" class="btn btn-secondary btn-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4h10l6 6v10a1 1 0 01-1 1H5a1 1 0 01-1-1V5a1 1 0 011-1z"/><path stroke-linecap="round" stroke-linejoin="round" d="M14 4v6h6"/></svg>
                CSV
            </a>
            <a href="<?= e(report_export_url($report_def, $filters, 'pdf')) ?>" class="btn btn-primary btn-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0l-4-4m4 4l4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2"/></svg>
                Download PDF
            </a>
        </div>
    <?php endif; ?>
</header>
