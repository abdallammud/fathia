<?php
/**
 * Reports — the PDF route (/reports/pdf/{slug}?period=…).
 *
 * ONE DISPATCHER FOR ALL FIVE, rather than five files. The route carries the
 * report as its id segment (`/reports/pdf/sales`) and the filters as the same
 * query string the screen was showing, so the PDF button is a plain link and
 * the document is by construction what was on screen when it was pressed. The
 * layouts live in includes/reportPdf.php; this file is only the route.
 *
 * IT CHECKS PERMISSIONS TWICE OVER, and both matter:
 *   - `reports.export`, because being trusted to read figures on screen is not
 *     the same as being able to walk out of the building with the file;
 *   - the individual report's own permission, because this is a real path on
 *     disk and a URL typed by hand does not pass through index.php's guard.
 *
 * Exports are audited. A report is the one thing in the system that leaves it
 * in bulk, so who took what, and when, is worth a row in the activity log.
 */
require_once __DIR__ . '/../includes/report.php';
require_once __DIR__ . '/../includes/reportPdf.php';

// The route puts the report in the id segment; ?report= is accepted too, for a
// link built by hand.
$slug = strtolower(trim((string) (input('id', '', 'GET') ?: input('report', '', 'GET'))));
$def  = report_find($slug);

if (!$def) {
    set_flash('error', 'That report does not exist.');
    redirect(url('reports'));
}

require_permission('reports.export', 'You do not have permission to download reports.');
require_permission($def['perm'], 'You do not have permission to open the ' . strtolower($def['label']) . ' report.');
// The figures are the report. Without the financial-figures permission there is
// nothing here to print, and a blank PDF would be worse than being told so.
require_permission('dashboard.view_financials', 'You do not have permission to see financial figures.');

$filters = report_filters();

// A report with a required filter is not run without it — the same rule the
// screen enforces, read from the same registry, so a bookmarked or hand-typed
// export link cannot get round it. Checked BEFORE the query: there is nothing
// to ask the database for yet.
$missing = report_missing_filters($def, $filters);
if ($missing) {
    set_flash('error', 'Choose ' . implode(' and ', $missing) . ' before downloading this report.');
    redirect(url('reports', $def['slug']));
}

$data = report_run($conn, $def['slug'], $filters);

// The filter was supplied but resolved to nothing — a customer deleted since
// the link was saved. Same outcome: back to the screen rather than an empty
// document.
if ($data === null) {
    set_flash('error', 'That report could not be generated. Check the filters and try again.');
    redirect(url('reports', $def['slug']));
}

$pdf = report_pdf($conn, $def, $filters, $data);

// The name the file lands in somebody's Downloads folder under. The period is
// in it because a folder full of "sales-report.pdf" is a folder full of
// nothing — and for the statement, so is the customer.
$stem = $def['slug'] . '-report';
if ($def['slug'] === 'statement') {
    $stem = 'statement-' . strtolower(str_replace(' ', '-', $data['customer']['name']));
}
$stem .= '-' . ($filters['from'] !== '' ? $filters['from'] : 'start')
       . '-to-' . ($filters['to'] !== '' ? $filters['to'] : date('Y-m-d'));

audit_log($conn, 'Downloaded the ' . strtolower($def['label']) . ' report (' . $filters['label'] . ')', [
    'permission' => 'reports.export',
    'entity'     => 'report',
    'outcome'    => 'success',
]);

// 'D' downloads, which is what the button says. ?disposition=inline opens it in
// the browser's viewer instead, for a quick look before printing.
$inline = strtolower((string) input('disposition', '', 'GET')) === 'inline';

pdf_output($pdf, pdf_filename($stem), $inline ? 'I' : 'D');
