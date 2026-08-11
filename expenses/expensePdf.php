<?php
/**
 * Expense — the voucher PDF, and the only rendering of it.
 * ---------------------------------------------------------------------------
 * Reached at /expenses/pdf/{id}. Built with TCPDF exactly as paymentPdf.php is,
 * and in the same house style, so the paper a business files looks like one set
 * of documents rather than four.
 *
 * WHAT MAKES IT DIFFERENT FROM A RECEIPT, and it is the whole shape of the page:
 * a receipt is given to a customer as proof money was received. A voucher is the
 * business's OWN record that money left — the sheet the physical receipt from
 * the shop gets stapled to and filed. So it is addressed to nobody, and instead
 * of "what is still owing" (an expense settles nothing, so there is no balance
 * to report) it answers the three questions an auditor opens a box file to ask:
 *
 *   WHAT was it for   — the expense account, printed as the pill and again in
 *                       full, because that is the line it lands on in the
 *                       profit & loss.
 *   WHO got the money — the payee, free text, whoever it was.
 *   WHO authorised it — the member of staff who recorded it, named, plus a
 *                       second signature line for the person who took the cash.
 *
 * "Amount paid" is quoted in words as well as figures, for the same reason the
 * receipt does it: a printed figure can be altered by hand after it is filed.
 */
require_once __DIR__ . '/../includes/expense.php';
require_once __DIR__ . '/../includes/pdf.php';

require_permission('expenses.print');

$id      = (int) input('id', 0, 'GET');
$expense = $id ? expense_find($conn, $id) : null;

if (!$expense) {
    set_flash('error', 'Expense not found.');
    redirect(url('expenses'));
}

$company = company_details($conn);
$amount  = (float) $expense['amount'];
$account = expense_account_label($expense['account_code'], $expense['account_name']);

// 'I' opens it in the browser's viewer, 'D' forces the download. Inline is the
// default: the PDF *is* the printable voucher.
$inline = strtolower((string) input('disposition', '', 'GET')) !== 'download';

$voucherNo = (string) ($expense['expense_no'] ?: 'EXPENSE');

$pdf = pdf_new($voucherNo, 'Expense voucher — ' . $account);
$pdf->footerNote = document_footer_note($conn, $company['name'], $voucherNo);

$left  = 15;
$right = 195;
$width = $right - $left;                       // 180

$pdf->AddPage();

/* ---- Letterhead: logo + company (left), document meta (right) ----------- */
$topY = $pdf->GetY();
$logo = pdf_logo_path();

if ($logo) {
    // Width only — TCPDF keeps the aspect ratio when the height is 0.
    $pdf->Image($logo, $left, $topY, 42, 0, 'PNG', '', 'T', true, 300);
    $pdf->SetY($topY + 28);
} else {
    $pdf->SetFont('dejavusans', 'B', 16);
    $pdf->SetTextColor(...PDF_BRAND_PRIMARY);
    $pdf->Cell(90, 8, $company['name'], 0, 2, 'L');
    $pdf->SetY($topY + 14);
}

$pdf->SetFont('dejavusans', '', 8);
$pdf->SetTextColor(...PDF_MUTED);
foreach (['address', 'phone', 'email', 'website', 'tax_number'] as $field) {
    if ($company[$field] === '') continue;
    // The address is a textarea on the Settings screen, so it can arrive as
    // more than one line — Cell() does not wrap, print it as it was typed.
    foreach (preg_split('/\R/', (string) $company[$field]) as $detail) {
        if (trim($detail) === '') continue;
        $pdf->SetX($left);
        $pdf->Cell(90, 4, trim($detail), 0, 2, 'L');
    }
}
$leftBottom = $pdf->GetY();

// Right-hand block: the words EXPENSE VOUCHER, its number, and the date paid.
$pdf->SetXY($left + 90, $topY);
$pdf->SetFont('dejavusans', 'B', 17);
$pdf->SetTextColor(...PDF_BRAND_DARK);
$pdf->Cell($width - 90, 10, 'EXPENSE VOUCHER', 0, 2, 'R');

$pdf->SetFont('dejavusans', 'B', 11);
$pdf->SetTextColor(...PDF_BRAND_PRIMARY);
$pdf->Cell($width - 90, 6, $voucherNo, 0, 2, 'R');

// The pill carries the account. On a receipt this slot says how the invoice
// stands; nothing here is outstanding, and what the money was for is the thing
// anyone flicking through a file is looking for.
$stamp = mb_strtoupper($account);
$pdf->SetFont('dejavusans', 'B', 7);
$pillW = min($pdf->GetStringWidth($stamp) + 6, $width - 90);
$pdf->SetX($right - $pillW);
$pdf->SetFillColor(...PDF_BRAND_WASH);
$pdf->SetTextColor(...PDF_BRAND_ACCENT);
$pdf->Cell($pillW, 5, $stamp, 0, 2, 'C', true);

$pdf->SetFont('dejavusans', '', 8);
$pdf->SetTextColor(...PDF_MUTED);
$pdf->SetX($left + 90);
$pdf->Cell($width - 90, 5, 'Paid: ' . fdate($expense['expense_date']), 0, 2, 'R');

// Rule under the taller of the two columns.
$pdf->SetY(max($leftBottom, $pdf->GetY()) + 4);
$pdf->SetDrawColor(...PDF_BRAND_LINE);
$pdf->SetLineWidth(0.3);
$pdf->Line($left, $pdf->GetY(), $right, $pdf->GetY());
$pdf->Ln(6);

/* ---- Payee -------------------------------------------------------------- */
// Free text, and often empty — a bank charge is paid to nobody in particular.
// The label is printed either way so the voucher reads the same every time and
// a blank is visibly a blank, not a missing section.
$pdf->SetFont('dejavusans', '', 7);
$pdf->SetTextColor(...PDF_MUTED);
$pdf->Cell($width, 4, 'PAID TO', 0, 2, 'L');

$payee = trim((string) $expense['payee']);
$pdf->SetFont('dejavusans', 'B', 11);
$pdf->SetTextColor(...($payee !== '' ? PDF_BRAND_INK : PDF_MUTED));
$pdf->Cell($width, 6, $payee !== '' ? $payee : '—', 0, 2, 'L');
$pdf->Ln(6);

/* ---- The amount --------------------------------------------------------- */
// The one figure the whole document exists to state, so it gets the full width
// and a wash behind it rather than sitting in a totals column.
$boxY = $pdf->GetY();
$pdf->SetFillColor(...PDF_BRAND_WASH);
$pdf->Rect($left, $boxY, $width, 22, 'F');

$pdf->SetXY($left + 6, $boxY + 4);
$pdf->SetFont('dejavusans', '', 7);
$pdf->SetTextColor(...PDF_MUTED);
$pdf->Cell($width - 12, 4, 'AMOUNT PAID', 0, 2, 'L');

$pdf->SetFont('dejavusans', 'B', 18);
$pdf->SetTextColor(...PDF_BRAND_PRIMARY);
$pdf->Cell($width - 12, 10, money($amount), 0, 2, 'L');

// …and again in words, along the bottom of the box.
$pdf->SetFont('dejavusans', 'I', 8);
$pdf->SetTextColor(...PDF_BRAND_DARK);
$pdf->MultiCell($width - 12, 4, amount_in_words($amount, (string) setting($conn, 'currency_code', CURRENCY_CODE)), 0, 'L');

$pdf->SetY($boxY + 26);

/* ---- What it was, and how it left --------------------------------------- */
/** One label/value row across the full content width. */
$detailRow = function (string $label, string $value, bool $strong = false)
        use ($pdf, $left, $width) {
    $pdf->SetX($left);
    $pdf->SetFont('dejavusans', '', 8);
    $pdf->SetTextColor(...PDF_MUTED);
    $pdf->Cell(45, $strong ? 7 : 6, $label, 0, 0, 'L');
    $pdf->SetFont('dejavusans', $strong ? 'B' : '', $strong ? 10 : 8);
    $pdf->SetTextColor(...($strong ? PDF_BRAND_PRIMARY : PDF_BRAND_INK));
    $pdf->Cell($width - 45, $strong ? 7 : 6, $value, 0, 1, 'L');
};

// The description can be a full 255 characters, so it wraps rather than being
// clipped by a Cell() the way the short fields safely can be.
$pdf->SetX($left);
$pdf->SetFont('dejavusans', '', 8);
$pdf->SetTextColor(...PDF_MUTED);
$pdf->Cell(45, 6, 'Description', 0, 0, 'L');
$pdf->SetFont('dejavusans', '', 8);
$pdf->SetTextColor(...PDF_BRAND_INK);
$pdf->MultiCell($width - 45, 6, (string) $expense['description'], 0, 'L');

$detailRow('Payment method', (string) $expense['method_name']);
if (trim((string) $expense['reference']) !== '') {
    $detailRow('Reference', (string) $expense['reference']);
}

$pdf->SetDrawColor(...PDF_BRAND_LINE);
$pdf->Line($left, $pdf->GetY() + 1, $right, $pdf->GetY() + 1);
$pdf->Ln(2);

$detailRow('Expense account', $account, true);

// Which currency those figures are in — obvious in the office, not to an
// auditor abroad. The code is a setting, so it follows whatever the symbol is.
$currencyCode = trim((string) setting($conn, 'currency_code', CURRENCY_CODE));
if ($currencyCode !== '') {
    $pdf->SetX($left);
    $pdf->SetFont('dejavusans', '', 7);
    $pdf->SetTextColor(...PDF_MUTED);
    // $pdf->Cell($width, 4, 'All amounts in ' . $currencyCode, 0, 1, 'L');
}

/* ---- Notes -------------------------------------------------------------- */
if (trim((string) $expense['notes']) !== '') {
    $pdf->Ln(4);
    $pdf->SetX($left);
    $pdf->SetFont('dejavusans', '', 7);
    $pdf->SetTextColor(...PDF_MUTED);
    $pdf->Cell($width, 4, 'NOTES', 0, 1, 'L');

    $pdf->SetX($left);
    $pdf->SetFont('dejavusans', '', 8);
    $pdf->SetTextColor(...PDF_BRAND_DARK);
    $pdf->MultiCell($width, 4.2, (string) $expense['notes'], 0, 'L');
}

/* ---- The two signatures ------------------------------------------------- */
// A voucher with one signature proves only that somebody typed it. Two columns:
// who paid it out (named by the system, because it knows) and who took it
// (blank, because only the person holding the pen can answer that).
$pdf->Ln(12);
$signY = $pdf->GetY();
$col   = ($width - 10) / 2;

/** One signature block: caption, printed name, rule, role. */
$signature = function (float $x, string $caption, string $name, string $role)
        use ($pdf, $signY, $col) {
    $pdf->SetXY($x, $signY);
    $pdf->SetFont('dejavusans', '', 7);
    $pdf->SetTextColor(...PDF_MUTED);
    $pdf->Cell($col, 4, $caption, 0, 2, 'L');

    $pdf->SetFont('dejavusans', '', 9);
    $pdf->SetTextColor(...($name !== '' ? PDF_BRAND_INK : PDF_MUTED));
    $pdf->Cell($col, 5, $name !== '' ? $name : ' ', 0, 2, 'L');

    $pdf->SetDrawColor(...PDF_BRAND_LINE);
    $pdf->Line($x, $pdf->GetY() + 6, $x + $col - 10, $pdf->GetY() + 6);

    $pdf->SetXY($x, $pdf->GetY() + 7);
    $pdf->SetFont('dejavusans', '', 7);
    $pdf->SetTextColor(...PDF_MUTED);
    $pdf->Cell($col, 4, $role, 0, 2, 'L');
};

$signature($left, 'PAID BY', (string) ($expense['created_by_name'] ?: $company['name']), 'Signature');
$signature($left + $col + 10, 'RECEIVED BY', $payee, 'Signature');

pdf_output($pdf, pdf_filename($voucherNo), $inline ? 'I' : 'D');
