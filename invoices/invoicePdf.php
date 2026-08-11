<?php
/**
 * Invoice — the PDF, and the only rendering of the document.
 * ---------------------------------------------------------------------------
 * Reached at /invoices/pdf/{id}. A REAL PDF built server-side with TCPDF, for
 * the same reasons as quotePdf.php: identical output on every machine, no user
 * interaction, and attachable to an email later without a headless browser.
 * There is no HTML print view — it opens in the browser's PDF viewer, and
 * printing and saving happen there.
 *
 * Deliberately the twin of quotePdf.php — same geometry, same letterhead, same
 * table — so a customer sees one house style across both documents. The
 * differences are the ones a demand for payment needs: the word INVOICE, a due
 * date, a PAID / OVERDUE stamp, and a balance rather than a total when part of
 * it has already been received.
 */
require_once __DIR__ . '/../includes/invoice.php';
require_once __DIR__ . '/../includes/pdf.php';

require_permission('invoices.print');

$id      = (int) input('id', 0, 'GET');
$invoice = $id ? invoice_find($conn, $id) : null;

if (!$invoice) {
    set_flash('error', 'Invoice not found.');
    redirect(url('invoices'));
}

$lines    = invoice_items($conn, (int) $invoice['id']);
$company  = company_details($conn);
$taxLabel = setting($conn, 'tax_label', 'VAT');
$taxRate  = rtrim(rtrim(number_format((float) $invoice['tax_rate'], 2), '0'), '.');

$paid    = (float) $invoice['amount_paid'];
$balance = invoice_balance($invoice);

// 'I' opens it in the browser's viewer, 'D' forces the download. Inline is the
// default: the PDF *is* the printable document, so the UI opens it in the
// viewer and whoever has it prints or saves it from there.
// ?disposition=download is there for a link that must push the file down.
$inline = strtolower((string) input('disposition', '', 'GET')) !== 'download';

/* ---- Geometry -----------------------------------------------------------
   A4 is 210mm; 15mm margins leave 180mm of content. The line-item columns are
   sized to that total, with Description taking whatever the figures don't. */
const W_NO    = 10;
const W_QTY   = 26;
const W_PRICE = 24;
const W_DISC  = 22;
const W_AMT   = 24;

$pdf   = pdf_new($invoice['invoice_no'], 'Invoice for ' . $invoice['customer_name']);
$pdf->footerNote = document_footer_note($conn, $company['name'], $invoice['invoice_no']);

$left  = 15;
$right = 195;
$width = $right - $left;                       // 180
$wDesc = $width - (W_NO + W_QTY + W_PRICE + W_DISC + W_AMT);

$pdf->AddPage();

/* ---- Letterhead: logo + company (left), document meta (right) ----------- */
$topY = $pdf->GetY();
$logo = pdf_logo_path();

if ($logo) {
    // Width only — TCPDF keeps the aspect ratio when the height is 0.
    $pdf->Image($logo, $left, $topY, 42, 0, 'PNG', '', 'T', true, 300);
    $pdf->SetY($topY + 28);
} else {
    // No artwork on disk: fall back to the company name set large, so the
    // document still reads as letterhead.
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

// Right-hand block: the word INVOICE, its number, status and dates.
$pdf->SetXY($left + 100, $topY);
$pdf->SetFont('dejavusans', 'B', 20);
$pdf->SetTextColor(...PDF_BRAND_DARK);
$pdf->Cell($width - 100, 10, 'INVOICE', 0, 2, 'R');

$pdf->SetFont('dejavusans', 'B', 11);
$pdf->SetTextColor(...PDF_BRAND_PRIMARY);
$pdf->Cell($width - 100, 6, $invoice['invoice_no'], 0, 2, 'R');

// Status pill, right-aligned under the number. OVERDUE is not a stored status
// (invoice_is_overdue()) but it is the one the reader most needs to see.
$status = invoice_is_overdue($invoice) ? 'OVERDUE' : strtoupper((string) $invoice['status']);
$pdf->SetFont('dejavusans', 'B', 7);
$pillW  = $pdf->GetStringWidth($status) + 6;
$pdf->SetX($right - $pillW);
$pdf->SetFillColor(...PDF_BRAND_WASH);
$pdf->SetTextColor(...PDF_BRAND_ACCENT);
$pdf->Cell($pillW, 5, $status, 0, 2, 'C', true);

$pdf->SetFont('dejavusans', '', 8);
$pdf->SetTextColor(...PDF_MUTED);
$pdf->SetX($left + 100);
$pdf->Cell($width - 100, 5, 'Date: ' . fdate($invoice['invoice_date']), 0, 2, 'R');
$pdf->SetX($left + 100);
$pdf->Cell($width - 100, 4, 'Due: ' . ($invoice['due_date'] ? fdate($invoice['due_date']) : 'On receipt'), 0, 2, 'R');
if ($invoice['source_quote_no']) {
    $pdf->SetX($left + 100);
    $pdf->Cell($width - 100, 4, 'Quotation: ' . $invoice['source_quote_no'], 0, 2, 'R');
}

// Rule under the taller of the two columns.
$pdf->SetY(max($leftBottom, $pdf->GetY()) + 4);
$pdf->SetDrawColor(...PDF_BRAND_LINE);
$pdf->SetLineWidth(0.3);
$pdf->Line($left, $pdf->GetY(), $right, $pdf->GetY());
$pdf->Ln(6);

/* ---- Recipient ---------------------------------------------------------- */
$pdf->SetFont('dejavusans', '', 7);
$pdf->SetTextColor(...PDF_MUTED);
$pdf->Cell($width, 4, 'BILLED TO', 0, 2, 'L');

$pdf->SetFont('dejavusans', 'B', 11);
$pdf->SetTextColor(...PDF_BRAND_INK);
$pdf->Cell($width, 6, $invoice['customer_name'], 0, 2, 'L');

$pdf->SetFont('dejavusans', '', 8);
$pdf->SetTextColor(...PDF_MUTED);
foreach ([
    $invoice['customer_company'],
    trim($invoice['customer_address'] . ' ' . $invoice['customer_city']),
    $invoice['customer_phone'],
    $invoice['customer_email'],
] as $detail) {
    if (trim((string) $detail) !== '') {
        $pdf->Cell($width, 4, $detail, 0, 2, 'L');
    }
}
$pdf->Ln(5);

/* ---- Line items --------------------------------------------------------- */
/** Draw the table head. Called again after every page break. */
$tableHead = function () use ($pdf, $left, $wDesc) {
    $pdf->SetX($left);
    $pdf->SetFont('dejavusans', 'B', 8);
    $pdf->SetFillColor(...PDF_BRAND_PRIMARY);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(W_NO,    7, '#',          0, 0, 'L', true);
    $pdf->Cell($wDesc,  7, 'Description', 0, 0, 'L', true);
    $pdf->Cell(W_QTY,   7, 'Qty',        0, 0, 'R', true);
    $pdf->Cell(W_PRICE, 7, 'Unit price', 0, 0, 'R', true);
    $pdf->Cell(W_DISC,  7, 'Discount',   0, 0, 'R', true);
    $pdf->Cell(W_AMT,   7, 'Amount',     0, 1, 'R', true);
};
$tableHead();

$pdf->SetFont('dejavusans', '', 8);
foreach ($lines as $n => $l) {
    $desc = (string) $l['description'];

    // How tall does this row need to be? A long description wraps, and every
    // other cell in the row has to match that height or the borders stagger.
    $rowH = max(7, $pdf->getNumLines($desc, $wDesc) * 4.2 + 2.6);

    // Break before the row rather than through it, and repeat the head.
    if ($pdf->GetY() + $rowH > $pdf->getPageHeight() - 30) {
        $pdf->AddPage();
        $tableHead();
        $pdf->SetFont('dejavusans', '', 8);
    }

    $y = $pdf->GetY();
    // Zebra striping, drawn behind the text.
    if ($n % 2 === 1) {
        $pdf->SetFillColor(...PDF_BRAND_WASH);
        $pdf->Rect($left, $y, $width, $rowH, 'F');
    }

    $pdf->SetTextColor(...PDF_MUTED);
    $pdf->SetXY($left, $y);
    $pdf->Cell(W_NO, $rowH, (string) ($n + 1), 0, 0, 'L');

    $pdf->SetTextColor(...PDF_BRAND_INK);
    // MultiCell wraps; the row height was measured for exactly this text.
    $pdf->MultiCell($wDesc, $rowH, $desc, 0, 'L', false, 0, $left + W_NO, $y, true, 0, false, true, $rowH, 'M');

    $pdf->SetXY($left + W_NO + $wDesc, $y);
    $pdf->Cell(W_QTY,   $rowH, qty_unit($l['quantity'], $l['unit'] ?? ''), 0, 0, 'R');
    $pdf->Cell(W_PRICE, $rowH, money($l['unit_price']), 0, 0, 'R');
    // A zero discount prints as a figure, never a dash — on paper it has to be
    // unmistakable that nothing was taken off.
    $pdf->Cell(W_DISC,  $rowH, (float) $l['discount'] > 0 ? '− ' . money($l['discount']) : money(0), 0, 0, 'R');
    $pdf->SetFont('dejavusans', 'B', 8);
    $pdf->Cell(W_AMT,   $rowH, money($l['line_total']), 0, 1, 'R');
    $pdf->SetFont('dejavusans', '', 8);
}

// Close the table off.
$pdf->SetDrawColor(...PDF_BRAND_LINE);
$pdf->Line($left, $pdf->GetY(), $right, $pdf->GetY());
$pdf->Ln(4);

/* ---- Totals ------------------------------------------------------------- */
$totalsW = 70;
$totalsX = $right - $totalsW;

/** One right-hand totals line. */
$totalRow = function (string $label, string $value, bool $strong = false)
        use ($pdf, $totalsX, $totalsW) {
    $pdf->SetX($totalsX);
    $pdf->SetFont('dejavusans', $strong ? 'B' : '', $strong ? 11 : 9);
    $pdf->SetTextColor(...($strong ? PDF_BRAND_PRIMARY : PDF_MUTED));
    $pdf->Cell($totalsW * 0.55, $strong ? 8 : 6, $label, 0, 0, 'L');
    $pdf->SetTextColor(...($strong ? PDF_BRAND_PRIMARY : PDF_BRAND_INK));
    $pdf->Cell($totalsW * 0.45, $strong ? 8 : 6, $value, 0, 1, 'R');
};

$totalRow('Subtotal', money($invoice['subtotal']));
if ((float) $invoice['discount'] > 0) {
    $totalRow('Discount', '− ' . money($invoice['discount']));
}
$totalRow('Tax (' . $taxLabel . ' ' . $taxRate . '%)', money($invoice['tax_amount']));

$pdf->SetDrawColor(...PDF_BRAND_LINE);
$pdf->Line($totalsX, $pdf->GetY() + 1, $right, $pdf->GetY() + 1);
$pdf->Ln(2);

// With nothing paid, Total IS what is owed and is the emphasised figure. Once
// money has come in, the emphasis moves to the balance — that is the number the
// customer needs, and leading on the total would misstate what they owe.
if ($paid > 0) {
    $totalRow('Total', money($invoice['total']));
    $totalRow('Paid', '− ' . money($paid));
    $pdf->Line($totalsX, $pdf->GetY() + 1, $right, $pdf->GetY() + 1);
    $pdf->Ln(2);
    $totalRow('Balance due', money($balance), true);
} else {
    $totalRow('Total', money($invoice['total']), true);
}

// Which currency those figures are in — obvious in the office, not to a client
// abroad. The code is a setting, so it follows whatever the symbol is set to.
$currencyCode = trim((string) setting($conn, 'currency_code', CURRENCY_CODE));
if ($currencyCode !== '') {
    $pdf->SetX($totalsX);
    $pdf->SetFont('dejavusans', '', 7);
    $pdf->SetTextColor(...PDF_MUTED);
    // $pdf->Cell($totalsW, 4, 'All amounts in ' . $currencyCode, 0, 1, 'R');
}

/* ---- Notes -------------------------------------------------------------- */
if (trim((string) $invoice['notes']) !== '') {
    $pdf->Ln(6);
    $pdf->SetX($left);
    $pdf->SetFont('dejavusans', '', 7);
    $pdf->SetTextColor(...PDF_MUTED);
    $pdf->Cell($width, 4, 'NOTES & TERMS', 0, 1, 'L');

    $pdf->SetX($left);
    $pdf->SetFont('dejavusans', '', 8);
    $pdf->SetTextColor(...PDF_BRAND_DARK);
    $pdf->MultiCell($width, 4.2, $invoice['notes'], 0, 'L');
}

pdf_output($pdf, pdf_filename($invoice['invoice_no']), $inline ? 'I' : 'D');
