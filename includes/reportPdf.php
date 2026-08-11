<?php
/**
 * Reports — the printed form of all five.
 * ---------------------------------------------------------------------------
 * One renderer per report, all built on the shared engine at the bottom of
 * includes/pdf.php (pdf_report_head / _kpis / _heading / _table), so the five
 * come off the printer as one set of documents rather than five people's ideas
 * of a report.
 *
 * NOTHING HERE QUERIES ANYTHING. Every function is handed the same $data the
 * screen rendered from, produced by the same report_*() call with the same
 * filters — which is the only way a printed report can be trusted to be what
 * was on screen when the button was pressed.
 *
 * THE PDF SAYS WHAT NARROWED IT. Every report prints its period, who ran it and
 * when, and any filter in force. A page of figures that quietly omits half the
 * data is worse than no page at all, and paper outlives the screen it was
 * printed from.
 *
 * Called by reports/reportPdf.php, which is the route; this file is the layout.
 */

require_once __DIR__ . '/report.php';
require_once __DIR__ . '/pdf.php';

/**
 * Render $slug's PDF and return the document, ready for pdf_output().
 * $data is what report_run() gave back.
 */
function report_pdf(mysqli $conn, array $def, array $filters, $data): FathiaPdf
{
    switch ($def['slug']) {
        case 'sales':     return report_pdf_sales($conn, $def, $filters, $data);
        case 'payments':  return report_pdf_payments($conn, $def, $filters, $data);
        case 'expenses':  return report_pdf_expenses($conn, $def, $filters, $data);
        case 'profit':    return report_pdf_profit($conn, $def, $filters, $data);
        case 'statement': return report_pdf_statement($conn, $def, $filters, $data);
    }

    throw new RuntimeException('No renderer for report: ' . $def['slug']);
}

/**
 * The small print under every report's title: who ran it, when, and what was
 * filtered out. Assembled here so the five cannot describe themselves in five
 * different ways.
 */
function report_pdf_meta(array $notes = []): array
{
    $user = current_user();
    $meta = array_values(array_filter($notes, fn($n) => trim((string) $n) !== ''));
    $meta[] = 'Generated ' . fdate(date('Y-m-d')) . ' at ' . date('H:i')
            . ($user ? ' by ' . $user['name'] : '');

    return $meta;
}

/** Open a report PDF with the letterhead already drawn. */
function report_pdf_open(mysqli $conn, string $title, string $period, array $meta, string $orientation = 'L'): FathiaPdf
{
    $company = company_details($conn);

    $pdf = pdf_report_new($title, $title . ' — ' . $period, $orientation);
    $pdf->footerNote = document_footer_note($conn, $company['name'], $title);
    $pdf->AddPage();

    pdf_report_head($pdf, $company, $title, $period, $meta);

    return $pdf;
}

/* =========================================================================
 * 1. Sales
 * ====================================================================== */

function report_pdf_sales(mysqli $conn, array $def, array $filters, array $data): FathiaPdf
{
    $t = $data['totals'];

    $notes = [];
    if ($filters['customer']) {
        $c = customer_find($conn, (int) $filters['customer']);
        if ($c) $notes[] = 'Customer: ' . $c['name'];
    }
    if ($filters['status'] !== '') $notes[] = 'Status: ' . ucfirst($filters['status']);

    $pdf = report_pdf_open($conn, $def['title'], $filters['label'], report_pdf_meta($notes));

    pdf_report_kpis($pdf, [
        ['label' => 'Invoiced',    'value' => money($t['total'])],
        ['label' => 'Paid',        'value' => money($t['paid']), 'tone' => 'good'],
        ['label' => 'Outstanding', 'value' => money($t['balance']), 'tone' => $t['balance'] > 0 ? 'bad' : 'default'],
        ['label' => 'Invoices',    'value' => number_format($t['count'])],
        ['label' => 'Average',     'value' => money($t['average'])],
    ]);

    pdf_report_table($pdf, report_columns('sales'), $data['rows'], [
        'invoice_no'  => 'Total',
        'subtotal'    => $t['subtotal'],
        'tax_amount'  => $t['tax'],
        'total'       => $t['total'],
        'amount_paid' => $t['paid'],
        'balance'     => $t['balance'],
    ]);

    // One table, exactly as the screen and the CSV carry it — see the note at
    // the head of this file on the three renderings staying the same report.

    return $pdf;
}

/* =========================================================================
 * 2. Payments
 * ====================================================================== */

function report_pdf_payments(mysqli $conn, array $def, array $filters, array $data): FathiaPdf
{
    $t = $data['totals'];

    $notes = [];
    if ($filters['customer']) {
        $c = customer_find($conn, (int) $filters['customer']);
        if ($c) $notes[] = 'Customer: ' . $c['name'];
    }
    if ($filters['method']) {
        $m = payment_method_find($conn, (int) $filters['method']);
        if ($m) $notes[] = 'Method: ' . $m['name'];
    }

    $pdf = report_pdf_open($conn, $def['title'], $filters['label'], report_pdf_meta($notes));

    pdf_report_kpis($pdf, [
        ['label' => 'Received',  'value' => money($t['received']), 'tone' => 'good'],
        ['label' => 'Receipts',  'value' => number_format($t['count'])],
        ['label' => 'Customers', 'value' => number_format($t['customers'])],
        ['label' => 'Average',   'value' => money($t['average'])],
    ]);

    pdf_report_table($pdf, report_columns('payments'), $data['rows'],
        ['receipt_no' => 'Total', 'amount' => $t['received']]);

    // One table, exactly as the screen and the CSV carry it.

    return $pdf;
}

/* =========================================================================
 * 3. Expenses
 * ====================================================================== */

function report_pdf_expenses(mysqli $conn, array $def, array $filters, array $data): FathiaPdf
{
    $t = $data['totals'];

    $notes = [];
    if ($filters['account']) {
        $a = expense_account_find($conn, (int) $filters['account']);
        if ($a) $notes[] = 'Account: ' . expense_account_label($a['code'], $a['name']);
    }
    if ($filters['method']) {
        $m = payment_method_find($conn, (int) $filters['method']);
        if ($m) $notes[] = 'Method: ' . $m['name'];
    }

    $pdf = report_pdf_open($conn, $def['title'], $filters['label'], report_pdf_meta($notes));

    pdf_report_kpis($pdf, [
        ['label' => 'Spent',    'value' => money($t['spent']), 'tone' => 'bad'],
        ['label' => 'Vouchers', 'value' => number_format($t['count'])],
        ['label' => 'Accounts', 'value' => number_format($t['accounts'])],
        ['label' => 'Average',  'value' => money($t['average'])],
    ]);

    // One table, exactly as the screen and the CSV carry it.
    pdf_report_heading($pdf, 'All expenses');
    pdf_report_table($pdf, report_columns('expenses'), $data['rows'],
        ['expense_no' => 'Total', 'amount' => $t['spent']]);

    return $pdf;
}

/* =========================================================================
 * 4. Profit & loss
 * ====================================================================== */

/**
 * Portrait, and laid out as a statement rather than a register: income lines,
 * expense lines, and the net between them. It is the one report that gets read
 * top to bottom instead of scanned.
 */
function report_pdf_profit(mysqli $conn, array $def, array $filters, array $data): FathiaPdf
{
    $pdf = report_pdf_open($conn, $def['title'], $filters['label'],
        report_pdf_meta(['Basis: ' . $data['basis_label']]), 'P');

    $net = $data['net'];

    pdf_report_kpis($pdf, [
        ['label' => 'Income',   'value' => money($data['income']), 'tone' => 'good'],
        ['label' => 'Expenses', 'value' => money($data['expense']), 'tone' => 'bad'],
        ['label' => $net >= 0 ? 'Net profit' : 'Net loss',
         'value' => money(abs($net)), 'tone' => $net >= 0 ? 'good' : 'bad'],
        ['label' => 'Margin',
         'value' => $data['margin'] === null ? '—' : number_format($data['margin'], 1) . '%'],
    ]);

    $cols = report_columns('profit');

    pdf_report_heading($pdf, 'Income' . ($data['basis'] === 'cash' ? ' — received, by method' : ' — invoiced'));
    pdf_report_table($pdf, $cols, $data['income_lines'], ['name' => 'Total income', 'total' => $data['income']]);

    pdf_report_heading($pdf, 'Expenses — by account');
    pdf_report_table($pdf, $cols, $data['expense_lines'], ['name' => 'Total expenses', 'total' => $data['expense']]);

    // The bottom line, given the weight of the whole page rather than a fourth
    // row in a table: it is the one figure anybody opens this report for.
    [$left, , $width] = pdf_report_bounds($pdf);
    pdf_report_break($pdf, 24);

    $y = $pdf->GetY() + 2;
    $pdf->SetFillColor(...($net >= 0 ? PDF_BRAND_WASH : [253, 240, 237]));
    $pdf->Rect($left, $y, $width, 16, 'F');

    $pdf->SetXY($left + 5, $y + 4.5);
    $pdf->SetFont('dejavusans', 'B', 11);
    $pdf->SetTextColor(...PDF_BRAND_DARK);
    $pdf->Cell($width / 2, 7, $net >= 0 ? 'NET PROFIT' : 'NET LOSS', 0, 0, 'L');

    $pdf->SetFont('dejavusans', 'B', 14);
    $pdf->SetTextColor(...($net >= 0 ? [32, 122, 79] : [190, 60, 45]));
    $pdf->Cell($width / 2 - 10, 7, money(abs($net)), 0, 0, 'R');
    $pdf->SetY($y + 20);

    if (count($data['by_month']) > 1) {
        pdf_report_heading($pdf, 'Month by month');
        pdf_report_table($pdf, [
            ['key' => 'label',   'label' => 'Month',    'type' => 'text',  'w' => 40],
            ['key' => 'income',  'label' => 'Income',   'type' => 'money', 'w' => 30],
            ['key' => 'expense', 'label' => 'Expenses', 'type' => 'money', 'w' => 30],
            ['key' => 'net',     'label' => 'Net',      'type' => 'money', 'w' => 30],
        ], array_map(fn($m) => [
            'label'   => report_month_label($m['month']),
            'income'  => $m['income'],
            'expense' => $m['expense'],
            'net'     => $m['net'],
        ], $data['by_month']),
        ['label' => 'Total', 'income' => $data['income'], 'expense' => $data['expense'], 'net' => $net],
        // A losing month is coloured, so a bad patch is visible without reading
        // the column.
        fn($row) => $row['net'] < 0 ? 'bad' : '');
    }

    return $pdf;
}

/* =========================================================================
 * 5. Customer statement
 * ====================================================================== */

/**
 * The one report that leaves the building. It is addressed to the customer, so
 * it carries their name and address the way an invoice does, and it ends on the
 * contact band rather than a hairline — this is a document they will hold, not
 * an internal print-out.
 */
function report_pdf_statement(mysqli $conn, array $def, array $filters, array $data): FathiaPdf
{
    $customer = $data['customer'];
    $company  = company_details($conn);

    $title = $def['title'];
    $pdf   = pdf_report_new($title, $title . ' — ' . $customer['name'], 'P');

    // The customer-facing footer, as on the receipt.
    $pdf->footerStyle    = 'band';
    $pdf->footerContacts = array_filter([
        $company['phone'], $company['email'], $company['website'],
    ], fn($v) => trim((string) $v) !== '');
    $pdf->SetAutoPageBreak(false, 26);

    $pdf->AddPage();
    pdf_report_head($pdf, $company, $title, $filters['label'], report_pdf_meta());

    [$left, $right, $width] = pdf_report_bounds($pdf);

    /* ---- Addressed to ---------------------------------------------------- */
    $pdf->SetX($left);
    $pdf->SetFont('dejavusans', '', 7);
    $pdf->SetTextColor(...PDF_MUTED);
    $pdf->Cell($width, 4, 'STATEMENT FOR', 0, 2, 'L');

    $pdf->SetFont('dejavusans', 'B', 12);
    $pdf->SetTextColor(...PDF_BRAND_INK);
    $pdf->Cell($width, 6, $customer['name'], 0, 2, 'L');

    $pdf->SetFont('dejavusans', '', 8);
    $pdf->SetTextColor(...PDF_MUTED);
    foreach (['company', 'address', 'city', 'phone', 'email'] as $field) {
        $value = trim((string) ($customer[$field] ?? ''));
        if ($value === '' || $value === $customer['name']) continue;
        $pdf->SetX($left);
        $pdf->Cell($width, 4, $value, 0, 2, 'L');
    }
    $pdf->Ln(4);

    /* ---- Where the account stands ---------------------------------------- */
    $closing = $data['closing'];
    pdf_report_kpis($pdf, [
        ['label' => 'Opening balance', 'value' => money($data['opening'])],
        ['label' => 'Invoiced',        'value' => money($data['debits'])],
        ['label' => 'Paid',            'value' => money($data['credits']), 'tone' => 'good'],
        ['label' => $closing > 0 ? 'Balance due' : 'Balance',
         'value' => money($closing), 'tone' => $closing > 0 ? 'bad' : 'good'],
    ]);

    /* ---- The ledger ------------------------------------------------------- */
    // The opening balance is the ledger's first line, not a figure floating
    // above it: the running balance column has to start from something.
    // Each line moves the balance one way or the other, so the side it did not
    // move is left EMPTY rather than printed as 0.00 — a column of zeros beside
    // every figure is what makes a statement hard to read down.
    $ledger = $data['rows'];
    foreach ($ledger as $i => $r) {
        if ((float) $r['debit']  == 0.0) $ledger[$i]['debit']  = '';
        if ((float) $r['credit'] == 0.0) $ledger[$i]['credit'] = '';
    }

    $rows = array_merge([[
        'date'    => $filters['from'] !== '' ? $filters['from'] : '',
        'ref'     => '',
        'detail'  => $filters['from'] !== ''
                        ? 'Balance brought forward'
                        : 'Opening balance',
        'debit'   => '',
        'credit'  => '',
        'balance' => $data['opening'],
    ]], $ledger);

    pdf_report_table($pdf, report_columns('statement'), $rows, [
        'date'    => '',
        'ref'     => '',
        'detail'  => 'Closing balance',
        'debit'   => $data['debits'],
        'credit'  => $data['credits'],
        'balance' => $closing,
    ], fn($row) => ($row['detail'] === 'Balance brought forward' || $row['detail'] === 'Opening balance') ? 'muted' : '');

    /* ---- Ageing ----------------------------------------------------------- */
    // Only when something is actually owed. A settled account should end on
    // "nothing outstanding", not on a table of five zeros.
    $aging = $data['aging'];
    if ($aging['total'] > 0) {
        pdf_report_heading($pdf, 'How overdue the balance is, as at ' . fdate($aging['as_of']));
        pdf_report_table($pdf, [
            ['key' => 'label', 'label' => 'Age',      'type' => 'text',   'w' => 50],
            ['key' => 'count', 'label' => 'Invoices', 'type' => 'number', 'w' => 20],
            ['key' => 'total', 'label' => 'Amount',   'type' => 'money',  'w' => 30],
        ], array_map(fn($b) => [
            'label' => $b['label'], 'count' => $b['count'], 'total' => $b['total'],
        ], array_values($aging['buckets'])),
        ['label' => 'Total outstanding', 'total' => $aging['total']],
        fn($row) => $row['total'] > 0 ? '' : 'muted');

        $pdf->SetX($left);
        $pdf->SetFont('dejavusans', 'I', 7.5);
        $pdf->SetTextColor(...PDF_MUTED);
        $pdf->MultiCell($width, 4,
            'Please quote the invoice number with any payment. Contact us if any entry on this statement does not agree with your own records.',
            0, 'L');
    } elseif ($closing <= 0) {
        $pdf->SetX($left);
        $pdf->SetFont('dejavusans', 'B', 9);
        $pdf->SetTextColor(32, 122, 79);
        $pdf->Cell($width, 6, 'There is nothing outstanding on this account. Thank you.', 0, 1, 'L');
    }

    return $pdf;
}
