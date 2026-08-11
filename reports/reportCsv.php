<?php
/**
 * Reports — the CSV route (/reports/csv/{slug}?period=…).
 *
 * The same dispatcher shape as reportPdf.php, off the same report_run() call
 * with the same filters, and using the same report_columns() list — so the
 * spreadsheet, the PDF and the screen cannot disagree about what is in the
 * report or what the columns are called.
 *
 * WHAT DIFFERS FROM THE PDF is only formatting, and it is the point of having
 * a CSV at all: money goes out as a bare 1234.50 and dates as 2026-03-14
 * (report_cell()'s $raw), because a column formatted for reading is a column of
 * text that Excel will not sum or sort. The symbol and the display date format
 * are on the screen and the PDF, which are what a person reads.
 *
 * The file opens with three lines naming the report, its period and who ran it,
 * the way every accounting package's export does: a spreadsheet that has been
 * emailed twice has nothing else left to say what it is.
 */
require_once __DIR__ . '/../includes/report.php';

$slug = strtolower(trim((string) (input('id', '', 'GET') ?: input('report', '', 'GET'))));
$def  = report_find($slug);

if (!$def) {
    set_flash('error', 'That report does not exist.');
    redirect(url('reports'));
}

require_permission('reports.export', 'You do not have permission to export reports.');
require_permission($def['perm'], 'You do not have permission to open the ' . strtolower($def['label']) . ' report.');
require_permission('dashboard.view_financials', 'You do not have permission to see financial figures.');

$filters = report_filters();

// The same registry-driven required-filter rule the screen and the PDF enforce
// — see report_missing_filters(). Checked before the query.
$missing = report_missing_filters($def, $filters);
if ($missing) {
    set_flash('error', 'Choose ' . implode(' and ', $missing) . ' before exporting this report.');
    redirect(url('reports', $def['slug']));
}

$data = report_run($conn, $def['slug'], $filters);

if ($data === null) {
    set_flash('error', 'That report could not be generated. Check the filters and try again.');
    redirect(url('reports', $def['slug']));
}

/* ---- What goes in the sheet --------------------------------------------
   Four of the five are a column list and a row list. The profit & loss is
   two blocks of lines rather than one table, so it is assembled here into the
   shape the others already have — a Section column in front of the lines — and
   the writer below stays a single loop.

   $blocks carries any FURTHER tables the report shows, in the order the screen
   and the PDF show them: the profit & loss month-by-month run and the
   statement's ageing. Without them the spreadsheet would be a different report
   from the other two renderings of the same request, which is the one thing
   the three must never be. Each block is
       ['title' => …, 'columns' => [...], 'rows' => [...], 'totals' => [...]] */
$columns = report_columns($def['slug']);
$rows    = [];
$totals  = [];
$blocks  = [];

switch ($def['slug']) {
    case 'sales':
        $rows   = $data['rows'];
        $totals = ['invoice_no' => 'TOTAL', 'subtotal' => $data['totals']['subtotal'],
                   'tax_amount' => $data['totals']['tax'], 'total' => $data['totals']['total'],
                   'amount_paid' => $data['totals']['paid'], 'balance' => $data['totals']['balance']];
        break;

    case 'payments':
        $rows   = $data['rows'];
        $totals = ['receipt_no' => 'TOTAL', 'amount' => $data['totals']['received']];
        break;

    case 'expenses':
        // account_name is NULL on an unclassified voucher; the sheet says so
        // rather than leaving a blank cell somebody has to interpret.
        $rows = array_map(function ($r) {
            $r['account_name'] = $r['account_name']
                ? expense_account_label($r['account_code'], $r['account_name'])
                : 'Unclassified';
            return $r;
        }, $data['rows']);
        $totals = ['expense_no' => 'TOTAL', 'amount' => $data['totals']['spent']];
        break;

    case 'profit':
        $columns = array_merge(
            [['key' => 'section', 'label' => 'Section', 'type' => 'text']],
            report_columns('profit')
        );
        foreach ($data['income_lines'] as $line) {
            $rows[] = ['section' => 'Income', 'name' => $line['name'],
                       'entry_count' => $line['entry_count'], 'total' => $line['total']];
        }
        $rows[] = ['section' => 'Income', 'name' => 'Total income', 'entry_count' => '', 'total' => $data['income']];
        foreach ($data['expense_lines'] as $line) {
            $rows[] = ['section' => 'Expenses', 'name' => $line['name'],
                       'entry_count' => $line['entry_count'], 'total' => $line['total']];
        }
        $rows[] = ['section' => 'Expenses', 'name' => 'Total expenses', 'entry_count' => '', 'total' => $data['expense']];
        $totals = ['section' => $data['net'] >= 0 ? 'NET PROFIT' : 'NET LOSS', 'name' => '', 'total' => $data['net']];

        // The month-by-month run, as on the screen and in the PDF — and dropped
        // for a single-month period in all three, since one month has nothing
        // to trend.
        if (count($data['by_month']) > 1) {
            $blocks[] = [
                'title'   => 'Month by month',
                'columns' => [
                    ['key' => 'month',   'label' => 'Month',    'type' => 'text'],
                    ['key' => 'income',  'label' => 'Income',   'type' => 'money'],
                    ['key' => 'expense', 'label' => 'Expenses', 'type' => 'money'],
                    ['key' => 'net',     'label' => 'Net',      'type' => 'money'],
                ],
                'rows' => array_map(fn($m) => [
                    'month'   => report_month_label($m['month']),
                    'income'  => $m['income'],
                    'expense' => $m['expense'],
                    'net'     => $m['net'],
                ], array_values($data['by_month'])),
                'totals' => ['month' => 'TOTAL', 'income' => $data['income'],
                             'expense' => $data['expense'], 'net' => $data['net']],
            ];
        }
        break;

    case 'statement':
        // The opening balance leads, as it does everywhere else: the running
        // balance column has to start from something.
        $rows = array_merge([[
            'date'   => $filters['from'] !== '' ? $filters['from'] : '',
            'ref'    => '',
            'detail' => $filters['from'] !== '' ? 'Balance brought forward' : 'Opening balance',
            'debit'  => 0, 'credit' => 0, 'balance' => $data['opening'],
        ]], $data['rows']);
        // 'date' is named even though it is blank: without it the writer would
        // fall back to stamping TOTAL in the first column, and the row already
        // says CLOSING BALANCE where it belongs.
        $totals = ['date' => '', 'ref' => '', 'detail' => 'CLOSING BALANCE',
                   'debit' => $data['debits'], 'credit' => $data['credits'],
                   'balance' => $data['closing']];

        // The ageing, as on the screen and in the PDF — and, as in both, only
        // when something is actually owed: a settled account should not end on
        // a table of five zeros.
        if ($data['aging']['total'] > 0) {
            $blocks[] = [
                'title'   => 'How overdue the balance is, as at ' . fdate($data['aging']['as_of']),
                'columns' => [
                    ['key' => 'label', 'label' => 'Age',      'type' => 'text'],
                    ['key' => 'count', 'label' => 'Invoices', 'type' => 'number'],
                    ['key' => 'total', 'label' => 'Amount',   'type' => 'money'],
                ],
                'rows' => array_map(fn($b) => [
                    'label' => $b['label'], 'count' => $b['count'], 'total' => $b['total'],
                ], array_values($data['aging']['buckets'])),
                'totals' => ['label' => 'TOTAL OUTSTANDING', 'count' => '',
                             'total' => $data['aging']['total']],
            ];
        }
        break;
}

/* ---- Write it ----------------------------------------------------------- */
$stem = $def['slug'] . '-report';
if ($def['slug'] === 'statement') {
    $stem = 'statement-' . strtolower(str_replace(' ', '-', $data['customer']['name']));
}
$stem .= '-' . ($filters['from'] !== '' ? $filters['from'] : 'start')
       . '-to-' . ($filters['to'] !== '' ? $filters['to'] : date('Y-m-d'));

audit_log($conn, 'Exported the ' . strtolower($def['label']) . ' report to CSV (' . $filters['label'] . ')', [
    'permission' => 'reports.export',
    'entity'     => 'report',
    'outcome'    => 'success',
]);

// Any stray output would land inside the file, exactly as it would inside a PDF.
while (ob_get_level() > 0) ob_end_clean();

// Sanitised here rather than through pdf_filename(): that helper lives in
// includes/pdf.php, and requiring it would load the whole of TCPDF to name a
// text file.
$filename = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $stem), '-');
$filename = ($filename !== '' ? $filename : 'report') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

$out  = fopen('php://output', 'w');
$user = current_user();

/**
 * One row. Every argument is passed explicitly, including the escape character
 * as '' — PHP 8.4 deprecates calling fputcsv() without it, and the historical
 * default (a backslash) is not CSV at all: it makes a Windows path typed into a
 * reference field come out unreadable in Excel. RFC 4180 escapes a quote by
 * doubling it, which is what '' selects.
 */
$row_out = function (array $fields) use ($out): void {
    fputcsv($out, $fields, ',', '"', '');
};

// The byte-order mark. Without it Excel on Windows reads a UTF-8 CSV as
// latin-1 and turns every accented name into mojibake.
fwrite($out, "\xEF\xBB\xBF");

$row_out([$def['title']]);
$row_out(['Period', $filters['label']]);
$row_out(['Generated', date('Y-m-d H:i') . ($user ? ' by ' . $user['name'] : '')]);
if ($def['slug'] === 'statement')  $row_out(['Customer', $data['customer']['name']]);
if ($def['slug'] === 'profit')     $row_out(['Basis', $data['basis_label']]);
$row_out(['Currency', trim((string) setting($conn, 'currency_code', CURRENCY_CODE))]);
$row_out([]);

/**
 * One table: its column headings, its rows, and a totals line under them.
 * The main table and every follow-on block go through here, so a section added
 * to a report cannot come out formatted differently from the rest of the sheet.
 */
$block_out = function (array $columns, array $rows, array $totals) use ($row_out): void {
    $row_out(array_column($columns, 'label'));

    foreach ($rows as $row) {
        $line = [];
        foreach ($columns as $col) {
            $line[] = report_cell($row[$col['key']] ?? '', $col['type'], true);
        }
        $row_out($line);
    }

    if ($totals) {
        $line = [];
        foreach ($columns as $i => $col) {
            $line[] = array_key_exists($col['key'], $totals)
                ? report_cell($totals[$col['key']], $col['type'], true)
                : ($i === 0 ? 'TOTAL' : '');
        }
        $row_out([]);
        $row_out($line);
    }
};

$block_out($columns, $rows, $totals);

// Anything the report shows after its main table — see $blocks above.
foreach ($blocks as $block) {
    $row_out([]);
    $row_out([$block['title']]);
    $block_out($block['columns'], $block['rows'], $block['totals'] ?? []);
}

fclose($out);
exit;
