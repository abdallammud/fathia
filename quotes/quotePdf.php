<?php
/**
 * Quotation — the PDF, and the only rendering of the document.
 * ---------------------------------------------------------------------------
 * Reached at /quotes/pdf/{id}. This is a REAL PDF built server-side with
 * TCPDF — it owes nothing to the browser's print dialog, so the output is
 * identical on every machine, needs no user interaction, and can be attached
 * to an email later without a headless browser in the way.
 *
 * There is no HTML print view: the app opens this file in the browser's PDF
 * viewer and printing and saving happen there, so what goes on paper is the
 * same document the customer receives.
 *
 * Everything is drawn with TCPDF primitives rather than writeHTML(): the money
 * columns have to line up to the digit, and the table has to break across pages
 * with its header repeated, which HTML mode does not do reliably.
 */
require_once __DIR__ . '/../includes/quote.php';
require_once __DIR__ . '/../includes/pdf.php';

require_permission('quotes.print');

$id    = (int) input('id', 0, 'GET');
$quote = $id ? quote_find($conn, $id) : null;

if (!$quote) {
    set_flash('error', 'Quotation not found.');
    redirect(url('quotes'));
}

$lines   = quote_items($conn, (int) $quote['id']);
$company = company_details($conn);
$taxLabel = setting($conn, 'tax_label', 'VAT');
$taxRate  = rtrim(rtrim(number_format((float) $quote['tax_rate'], 2), '0'), '.');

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

$pdf   = pdf_new($quote['quote_no'], 'Quotation for ' . $quote['customer_name']);
$pdf->footerNote = document_footer_note($conn, $company['name'], $quote['quote_no']);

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

// Right-hand block: the word QUOTATION, its number, status and dates.
$pdf->SetXY($left + 100, $topY);
$pdf->SetFont('dejavusans', 'B', 20);
$pdf->SetTextColor(...PDF_BRAND_DARK);
$pdf->Cell($width - 100, 10, 'QUOTATION', 0, 2, 'R');

$pdf->SetFont('dejavusans', 'B', 11);
$pdf->SetTextColor(...PDF_BRAND_PRIMARY);
$pdf->Cell($width - 100, 6, $quote['quote_no'], 0, 2, 'R');

// Status pill, right-aligned under the number.
$status  = strtoupper((string) $quote['status']);
$pdf->SetFont('dejavusans', 'B', 7);
$pillW   = $pdf->GetStringWidth($status) + 6;
$pdf->SetX($right - $pillW);
$pdf->SetFillColor(...PDF_BRAND_WASH);
$pdf->SetTextColor(...PDF_BRAND_ACCENT);
$pdf->Cell($pillW, 5, $status, 0, 2, 'C', true);

$pdf->SetFont('dejavusans', '', 8);
$pdf->SetTextColor(...PDF_MUTED);
$pdf->SetX($left + 100);
$pdf->Cell($width - 100, 5, 'Date: ' . fdate($quote['quote_date']), 0, 2, 'R');
if ($quote['valid_until']) {
    $pdf->SetX($left + 100);
    $pdf->Cell($width - 100, 4, 'Valid until: ' . fdate($quote['valid_until']), 0, 2, 'R');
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
$pdf->Cell($width, 4, 'QUOTED TO', 0, 2, 'L');

$pdf->SetFont('dejavusans', 'B', 11);
$pdf->SetTextColor(...PDF_BRAND_INK);
$pdf->Cell($width, 6, $quote['customer_name'], 0, 2, 'L');

$pdf->SetFont('dejavusans', '', 8);
$pdf->SetTextColor(...PDF_MUTED);
foreach ([
    $quote['customer_company'],
    trim($quote['customer_address'] . ' ' . $quote['customer_city']),
    $quote['customer_phone'],
    $quote['customer_email'],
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

$totalRow('Subtotal', money($quote['subtotal']));
if ((float) $quote['discount'] > 0) {
    $totalRow('Discount', '− ' . money($quote['discount']));
}
$totalRow('Tax (' . $taxLabel . ' ' . $taxRate . '%)', money($quote['tax_amount']));

$pdf->SetDrawColor(...PDF_BRAND_LINE);
$pdf->Line($totalsX, $pdf->GetY() + 1, $right, $pdf->GetY() + 1);
$pdf->Ln(2);
$totalRow('Total', money($quote['total']), true);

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
if (trim((string) $quote['notes']) !== '') {
    $pdf->Ln(6);
    $pdf->SetX($left);
    $pdf->SetFont('dejavusans', '', 7);
    $pdf->SetTextColor(...PDF_MUTED);
    $pdf->Cell($width, 4, 'NOTES & TERMS', 0, 1, 'L');

    $pdf->SetX($left);
    $pdf->SetFont('dejavusans', '', 8);
    $pdf->SetTextColor(...PDF_BRAND_DARK);
    $pdf->MultiCell($width, 4.2, $quote['notes'], 0, 'L');
}

pdf_output($pdf, pdf_filename($quote['quote_no']), $inline ? 'I' : 'D');
