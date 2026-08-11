<?php
/**
 * Payment — the receipt PDF, and the only rendering of it.
 * ---------------------------------------------------------------------------
 * Reached at /payments/pdf/{id}. Built with TCPDF for the same reasons as
 * invoicePdf.php: identical output on every machine, and attachable to an email
 * later without a headless browser. There is no HTML print view — it opens in
 * the browser's PDF viewer, and printing and saving happen there.
 *
 * THE LAYOUT (a receipt-voucher house style, not the quotation's):
 *   · an angled RECEIPT ribbon top-left, with the receipt's own details under it
 *   · the letterhead and the payer top-right, split by a rule
 *   · THE INVOICE'S LINE ITEMS under a dark header bar — a receipt that only
 *     says "$40.00 received" answers nothing six months later; what the money
 *     was for is the reason anybody keeps it
 *   · PAYMENT INFO facing a totals stack that ends on the figure received
 *   · notes and a signature line
 *   · a full-bleed contact band (FathiaPdf::$footerStyle = 'band')
 *
 * WHOSE FIGURES ARE WHOSE: the table and the Sub Total / Tax / Invoice total
 * stack belong to the INVOICE and are read from it live, so a reprint always
 * matches the invoice as it now stands. Only "Amount received" is this
 * payment's; "Paid to date" and "Balance" are the invoice's running position,
 * which is why a receipt reprinted after a later payment shows the newer
 * balance rather than the one that was true on the day.
 *
 * The amount is quoted in words as well as figures — that is what stops a
 * printed receipt being altered by hand after it leaves the office.
 */
require_once __DIR__ . '/../includes/payment.php';
require_once __DIR__ . '/../includes/pdf.php';

require_permission('payments.print');

$id      = (int) input('id', 0, 'GET');
$payment = $id ? payment_find($conn, $id) : null;

if (!$payment) {
    set_flash('error', 'Payment not found.');
    redirect(url('payments'));
}

// The invoice this settles, as it stands now, plus what was billed on it.
$invoice = invoice_find($conn, (int) $payment['invoice_id']);
$lines   = $invoice ? invoice_items($conn, (int) $invoice['id']) : [];

$company  = company_details($conn);
$amount   = (float) $payment['amount'];
$paid     = (float) $payment['invoice_paid'];
$balance  = invoice_balance([
    'total'       => $payment['invoice_total'],
    'amount_paid' => $payment['invoice_paid'],
]);
$settled  = $balance <= 0;

$taxLabel = setting($conn, 'tax_label', 'VAT');
$taxRate  = $invoice ? rtrim(rtrim(number_format((float) $invoice['tax_rate'], 2), '0'), '.') : '0';
$currency = trim((string) setting($conn, 'currency_code', CURRENCY_CODE));

// 'I' opens it in the browser's viewer, 'D' forces the download. Inline is the
// default: the PDF *is* the printable receipt.
$inline = strtolower((string) input('disposition', '', 'GET')) !== 'download';

$receiptNo = (string) ($payment['receipt_no'] ?: 'RECEIPT');

/* ---- Geometry -----------------------------------------------------------
   A4 is 210mm; 15mm margins leave 180mm of content. The line-item columns are
   sized to that total, with Description taking whatever the figures don't. */
const W_NO    = 14;
const W_PRICE = 30;
const W_QTY   = 22;
const W_TOTAL = 30;

$left  = 15;
$right = 195;
$width = $right - $left;                       // 180
$wDesc = $width - (W_NO + W_PRICE + W_QTY + W_TOTAL);

$pdf = pdf_new($receiptNo, 'Receipt for ' . $payment['customer_name']);

// The contact band replaces the hairline footer. Auto page breaks have to stop
// above it, or a long invoice would run its last rows underneath the band.
$pdf->footerStyle      = 'band';
$pdf->footerBandHeight = 18;
$pdf->footerContacts   = array_filter([
    $company['phone'],
    $company['email'],
    // The address is a textarea and can be several lines; the band is one line.
    trim(preg_replace('/\s*\R\s*/', ', ', (string) $company['address'])),
]);
$pdf->SetAutoPageBreak(true, 26);

$pdf->AddPage();

/* =========================================================================
 * 1. Ribbon + letterhead
 * ====================================================================== */
$topY = $pdf->GetY();

// The RECEIPT ribbon: a bar with a chevron point on its right edge.
$ribbonW = 74;
$ribbonH = 13;
$pdf->SetFillColor(...PDF_BRAND_PRIMARY);
$pdf->Polygon([
    $left,                $topY,
    $left + $ribbonW,     $topY,
    $left + $ribbonW + 7, $topY + ($ribbonH / 2),
    $left + $ribbonW,     $topY + $ribbonH,
    $left,                $topY + $ribbonH,
], 'F');

$pdf->SetFont('dejavusans', 'B', 19);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetXY($left + 6, $topY + 2.6);
$pdf->Cell($ribbonW - 6, 8, 'RECEIPT', 0, 0, 'L');

// Receipt details, under the ribbon.
$pdf->SetXY($left, $topY + $ribbonH + 5);
$pdf->SetFont('dejavusans', 'B', 8.5);
$pdf->SetTextColor(...PDF_BRAND_INK);
$pdf->Cell(80, 5, 'Receipt Details', 0, 2, 'L');

$pdf->SetFont('dejavusans', '', 8);
$pdf->SetTextColor(...PDF_MUTED);
foreach ([
    'Receipt No: ' . $receiptNo,
    'Date: ' . fdate($payment['payment_date']),
    'Invoice No: ' . $payment['invoice_no'],
    'Invoice Date: ' . ($invoice ? fdate($invoice['invoice_date']) : '—'),
] as $line) {
    $pdf->SetX($left);
    $pdf->Cell(80, 4.6, $line, 0, 2, 'L');
}
$leftBottom = $pdf->GetY();

/* ---- Right column: who it is from, then who it is for ------------------- */
$rx = $left + 100;                             // right column origin
$rw = $right - $rx;

$logo = pdf_logo_path();
$pdf->SetXY($rx, $topY);

if ($logo) {
    // Width only — TCPDF keeps the aspect ratio when the height is 0.
    $pdf->Image($logo, $rx, $topY, 38, 0, 'PNG', '', 'T', true, 300);
    $pdf->SetY($topY + 24);
} else {
    $pdf->SetFont('dejavusans', 'B', 14);
    $pdf->SetTextColor(...PDF_BRAND_DARK);
    $pdf->Cell($rw, 8, $company['name'], 0, 2, 'L');
    $pdf->SetY($topY + 10);
}

$pdf->SetFont('dejavusans', '', 7.5);
$pdf->SetTextColor(...PDF_MUTED);
foreach (['address', 'phone', 'email', 'website', 'tax_number'] as $field) {
    if ($company[$field] === '') continue;
    foreach (preg_split('/\R/', (string) $company[$field]) as $detail) {
        if (trim($detail) === '') continue;
        $pdf->SetX($rx);
        $pdf->Cell($rw, 4, trim($detail), 0, 2, 'L');
    }
}

$pdf->Ln(2);
$pdf->SetX($rx);
$pdf->SetFont('dejavusans', '', 7);
$pdf->SetTextColor(...PDF_MUTED);
$pdf->Cell($rw, 4, 'RECEIVED FROM :', 0, 2, 'L');

$pdf->SetX($rx);
$pdf->SetFont('dejavusans', 'B', 9.5);
$pdf->SetTextColor(...PDF_BRAND_INK);
$pdf->Cell($rw, 5, $payment['customer_name'], 0, 2, 'L');

$pdf->SetFont('dejavusans', '', 7.5);
$pdf->SetTextColor(...PDF_MUTED);
foreach ([
    $payment['customer_company'],
    trim($payment['customer_address'] . ' ' . $payment['customer_city']),
    $payment['customer_phone'],
    $payment['customer_email'],
] as $detail) {
    if (trim((string) $detail) === '') continue;
    $pdf->SetX($rx);
    $pdf->Cell($rw, 4, $detail, 0, 2, 'L');
}
$rightBottom = $pdf->GetY();

// The rule between the two columns, run to whichever is taller.
$pdf->SetDrawColor(...PDF_BRAND_LINE);
$pdf->SetLineWidth(0.3);
$pdf->Line($rx - 8, $topY + 2, $rx - 8, max($leftBottom, $rightBottom));

$pdf->SetY(max($leftBottom, $rightBottom) + 7);

/* =========================================================================
 * 2. What was invoiced
 * ====================================================================== */
/**
 * Draw the table head. Called again after every page break.
 *
 * The bar is ONE rectangle with the labels written over it, not five filled
 * cells: adjacent Cell() fills land on rounded device pixels and leave hairline
 * seams down the bar, which show up plainly on a dark header.
 */
$tableHead = function () use ($pdf, $left, $width, $wDesc) {
    $y = $pdf->GetY();

    $pdf->SetFillColor(...PDF_BRAND_INK);
    $pdf->Rect($left, $y, $width, 8, 'F');

    $pdf->SetXY($left, $y);
    $pdf->SetFont('dejavusans', 'B', 8);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(W_NO,    8, 'NO',          0, 0, 'C');
    $pdf->Cell($wDesc,  8, 'DESCRIPTION', 0, 0, 'L');
    $pdf->Cell(W_PRICE, 8, 'UNIT PRICE',  0, 0, 'R');
    $pdf->Cell(W_QTY,   8, 'QTY',         0, 0, 'R');
    $pdf->Cell(W_TOTAL, 8, 'TOTAL',       0, 1, 'R');
};
$tableHead();
$pdf->Ln(1);

$pdf->SetFont('dejavusans', '', 8);
foreach ($lines as $n => $l) {
    $desc = (string) $l['description'];
    // A discounted line would otherwise fail to reconcile on the page: the
    // table has no discount column, so it is said in words under the item.
    $note = (float) $l['discount'] > 0 ? 'less discount ' . money($l['discount']) : '';

    $rowH = max(10, $pdf->getNumLines($desc, $wDesc - 4) * 4.4 + ($note !== '' ? 4.2 : 0) + 4);

    // Break before the row rather than through it, and repeat the head.
    if ($pdf->GetY() + $rowH > $pdf->getPageHeight() - 34) {
        $pdf->AddPage();
        $tableHead();
        $pdf->Ln(1);
        $pdf->SetFont('dejavusans', '', 8);
    }

    $y = $pdf->GetY();

    $pdf->SetTextColor(...PDF_MUTED);
    $pdf->SetXY($left, $y);
    $pdf->Cell(W_NO, $rowH, str_pad((string) ($n + 1), 2, '0', STR_PAD_LEFT), 0, 0, 'C');

    $pdf->SetTextColor(...PDF_BRAND_INK);
    $pdf->MultiCell($wDesc - 4, $rowH, $desc, 0, 'L', false, 0,
                    $left + W_NO, $y, true, 0, false, true, $rowH, $note !== '' ? 'T' : 'M');
    if ($note !== '') {
        $pdf->SetFont('dejavusans', 'I', 7);
        $pdf->SetTextColor(...PDF_MUTED);
        $pdf->SetXY($left + W_NO, $y + $rowH - 6);
        $pdf->Cell($wDesc - 4, 4, $note, 0, 0, 'L');
        $pdf->SetFont('dejavusans', '', 8);
        $pdf->SetTextColor(...PDF_BRAND_INK);
    }

    $pdf->SetXY($left + W_NO + $wDesc, $y);
    $pdf->Cell(W_PRICE, $rowH, money($l['unit_price']), 0, 0, 'R');
    $pdf->Cell(W_QTY,   $rowH, qty_unit($l['quantity'], $l['unit'] ?? ''), 0, 0, 'R');
    $pdf->SetFont('dejavusans', 'B', 8);
    $pdf->Cell(W_TOTAL, $rowH, money($l['line_total']), 0, 1, 'R');
    $pdf->SetFont('dejavusans', '', 8);

    // The hairline between rows, as on the reference.
    $pdf->SetDrawColor(...PDF_BRAND_LINE);
    $pdf->Line($left, $pdf->GetY(), $right, $pdf->GetY());
}

if (!$lines) {
    $pdf->SetX($left);
    $pdf->SetFont('dejavusans', 'I', 8);
    $pdf->SetTextColor(...PDF_MUTED);
    $pdf->Cell($width, 10, 'This invoice has no line items.', 0, 1, 'C');
    $pdf->Line($left, $pdf->GetY(), $right, $pdf->GetY());
}

$pdf->Ln(7);

/* =========================================================================
 * 3. Payment info (left)  ·  totals (right)
 * ====================================================================== */
$blockY  = $pdf->GetY();
$totalsW = 74;
$totalsX = $right - $totalsW;

/* ---- Left: how the money arrived ---------------------------------------- */
$pdf->SetXY($left, $blockY);
$pdf->SetFont('dejavusans', 'B', 8);
$pdf->SetTextColor(...PDF_BRAND_INK);
$pdf->Cell(90, 5, 'PAYMENT INFO', 0, 2, 'L');
$pdf->Ln(1);

/** One "Label : value" line in the payment-info block. */
$infoRow = function (string $label, string $value) use ($pdf, $left) {
    $pdf->SetX($left);
    $pdf->SetFont('dejavusans', '', 7.5);
    $pdf->SetTextColor(...PDF_MUTED);
    $pdf->Cell(24, 4.8, $label, 0, 0, 'L');
    $pdf->SetTextColor(...PDF_BRAND_INK);
    $pdf->Cell(66, 4.8, $value, 0, 1, 'L');
};

$infoRow('Method :',      (string) $payment['method_name']);
if (trim((string) $payment['reference']) !== '') {
    $infoRow('Reference :', (string) $payment['reference']);
}
$infoRow('Received on :', fdate($payment['payment_date']));
$infoRow('Received by :', (string) ($payment['created_by_name'] ?: $company['name']));

// The figure in words, wrapped under the block.
$pdf->Ln(1);
$pdf->SetX($left);
$pdf->SetFont('dejavusans', '', 7);
$pdf->SetTextColor(...PDF_MUTED);
$pdf->Cell(90, 4, 'AMOUNT IN WORDS', 0, 2, 'L');
$pdf->SetX($left);
$pdf->SetFont('dejavusans', 'I', 7.5);
$pdf->SetTextColor(...PDF_BRAND_DARK);
$pdf->MultiCell(90, 4, amount_in_words($amount, $currency), 0, 'L');
$infoBottom = $pdf->GetY();

/* ---- Right: what the invoice comes to, and what this settles ------------ */
/** One right-hand totals line. */
$totalRow = function (string $label, string $value, string $weight = '')
        use ($pdf, $totalsX, $totalsW) {
    $strong = $weight === 'strong';
    $pdf->SetX($totalsX);
    $pdf->SetFont('dejavusans', $strong ? 'B' : '', $strong ? 11 : 8);
    $pdf->SetTextColor(...($strong ? PDF_BRAND_PRIMARY : PDF_MUTED));
    $pdf->Cell($totalsW * 0.52, $strong ? 8 : 5.6, $label, 0, 0, 'L');
    $pdf->SetTextColor(...($strong ? PDF_BRAND_PRIMARY : PDF_BRAND_INK));
    $pdf->Cell($totalsW * 0.48, $strong ? 8 : 5.6, $value, 0, 1, 'R');
};

$pdf->SetY($blockY);

if ($invoice) {
    $totalRow('Sub Total', money($invoice['subtotal']));
    if ((float) $invoice['discount'] > 0) {
        $totalRow('Discount', '− ' . money($invoice['discount']));
    }
    $totalRow('Tax (' . $taxLabel . ' ' . $taxRate . '%)', money($invoice['tax_amount']));

    $pdf->SetDrawColor(...PDF_BRAND_LINE);
    $pdf->Line($totalsX, $pdf->GetY() + 1, $right, $pdf->GetY() + 1);
    $pdf->Ln(2);
    $totalRow('Invoice Total', money($invoice['total']));
}

// The figure this document exists to certify, on a wash so the eye lands on it.
$boxY = $pdf->GetY() + 2;
$pdf->SetFillColor(...PDF_BRAND_WASH);
$pdf->Rect($totalsX, $boxY, $totalsW, 12, 'F');
$pdf->SetXY($totalsX + 3, $boxY + 1.4);
$pdf->SetFont('dejavusans', '', 7);
$pdf->SetTextColor(...PDF_MUTED);
$pdf->Cell($totalsW - 6, 4, 'AMOUNT RECEIVED', 0, 2, 'L');
$pdf->SetFont('dejavusans', 'B', 13);
$pdf->SetTextColor(...PDF_BRAND_PRIMARY);
$pdf->Cell($totalsW - 6, 6, money($amount), 0, 2, 'R');

$pdf->SetY($boxY + 14);
// $totalRow('Paid to date', money($paid));
$totalRow('Balance Due', $settled ? money(0) : money($balance), 'strong');

// A zero balance is the thing the customer is really checking for, so it says
// so in words rather than leaving them to read a figure and infer it.
// if ($settled) {
//     $pdf->SetX($totalsX);
//     $pdf->SetFont('dejavusans', 'B', 7);
//     $pdf->SetTextColor(...PDF_BRAND_ACCENT);
//     $pdf->Cell($totalsW, 4, 'THIS INVOICE IS SETTLED IN FULL', 0, 1, 'R');
// }

if ($currency !== '') {
    $pdf->SetX($totalsX);
    $pdf->SetFont('dejavusans', '', 6.5);
    $pdf->SetTextColor(...PDF_MUTED);
    // $pdf->Cell($totalsW, 4, 'All amounts in ' . $currency, 0, 1, 'R');
}

$pdf->SetY(max($infoBottom, $pdf->GetY()) + 8);

/* =========================================================================
 * 4. Notes  ·  signature
 * ====================================================================== */
$footY = $pdf->GetY();

if (trim((string) $payment['notes']) !== '') {
    $pdf->SetXY($left, $footY);
    $pdf->SetFont('dejavusans', 'B', 8);
    $pdf->SetTextColor(...PDF_BRAND_INK);
    $pdf->Cell(95, 5, 'NOTES', 0, 2, 'L');

    $pdf->SetX($left);
    $pdf->SetFont('dejavusans', '', 7.5);
    $pdf->SetTextColor(...PDF_MUTED);
    $pdf->MultiCell(95, 4, (string) $payment['notes'], 0, 'L');
}

// A receipt is worth as much as the person who signed it, so the line is over
// the name of whoever took the money rather than left blank.
$sigW = 62;
$sigX = $right - $sigW;
$sigY = $footY + 12;

$pdf->SetDrawColor(...PDF_MUTED);
$pdf->SetLineWidth(0.2);
$pdf->Line($sigX, $sigY, $right, $sigY);

$pdf->SetXY($sigX, $sigY + 1);
$pdf->SetFont('dejavusans', '', 8);
$pdf->SetTextColor(...PDF_BRAND_INK);
$pdf->Cell($sigW, 4.5, 'Signature', 0, 2, 'C');
$pdf->SetFont('dejavusans', '', 7);
$pdf->SetTextColor(...PDF_MUTED);
$pdf->Cell($sigW, 4, (string) ($payment['created_by_name'] ?: $company['name']), 0, 1, 'C');

pdf_output($pdf, pdf_filename($receiptNo), $inline ? 'I' : 'D');
