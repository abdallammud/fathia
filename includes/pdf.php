<?php
/**
 * PDF generation — branded TCPDF base.
 * ---------------------------------------------------------------------------
 * WHY TCPDF AND NOT FPDF (both are vendored in assets/plugins):
 *   - UTF-8. FPDF speaks latin-1 only. Customer names, addresses and the free
 *     text in a quotation's notes are whatever the user typed, and the
 *     documents also print a real minus sign (−, U+2212) on discounts. Under
 *     FPDF every one of those becomes mojibake unless each string is hand
 *     converted, and anything outside latin-1 is simply unrepresentable.
 *   - Images. TCPDF places PNGs (the logo) without the alpha/palette
 *     workarounds FPDF needs.
 *   - Page furniture. Repeating headers/footers and page numbers are built in.
 * FPDF is faster and far smaller, so it stays available for anything trivial
 * and ASCII-only, but a customer-facing document is not that.
 *
 * A document is built by subclassing or by calling pdf_new() and driving TCPDF
 * directly; see quotes/quotePdf.php for the worked example.
 */

require_once __DIR__ . '/utilities.php';
require_once __DIR__ . '/setting.php';          // company_details() for the letterhead
require_once BASE_PATH . '/assets/plugins/tcpdf/tcpdf.php';

/* ---- Brand palette, as RGB triples for TCPDF's set*Color() ---------------
   Mirrors assets/js/theme.js — keep the two in step. */
const PDF_BRAND_PRIMARY = [81, 16, 94];    // #51105E
const PDF_BRAND_DARK    = [57, 34, 88];    // #392258
const PDF_BRAND_INK     = [38, 35, 41];    // #262329
const PDF_BRAND_ACCENT  = [169, 81, 156];  // #A9519C
const PDF_BRAND_LINE    = [241, 228, 245]; // #F1E4F5
const PDF_BRAND_WASH    = [249, 243, 252]; // #F9F3FC
const PDF_MUTED         = [140, 140, 145];

/**
 * The document logo: dark artwork on white, for paper.
 * NOT assets/img/logo.svg — that one is white, drawn for the dark sidebar, and
 * would come out invisible on a white page.
 */
function pdf_logo_path(): ?string
{
    $path = BASE_PATH . '/assets/img/logo-print.png';

    return is_file($path) ? $path : null;
}

/*
 * The letterhead itself — who the document is from, and the line along its
 * bottom — is NOT defined here. It comes from the Settings screen, and the
 * printable HTML view needs exactly the same values without dragging TCPDF in
 * with them, so company_details() and document_footer_note() live next to the
 * rest of the settings layer in includes/setting.php.
 */

/**
 * The app's TCPDF. Only the running footer is overridden — the letterhead is
 * drawn by each document, since it differs between a quotation and a receipt.
 *
 * TWO FOOTERS, one class. 'line' is the quiet hairline the quotation and the
 * invoice carry. 'band' is the full-bleed contact strip on the receipt, where
 * the page ends on a block of colour rather than trailing off. Everything else
 * about the two documents' geometry is identical, so this is a property rather
 * than a second class.
 */
class FathiaPdf extends TCPDF
{
    /** Text shown at the bottom left of every page ('line' style). */
    public string $footerNote = '';

    /** 'line' — hairline + note · 'band' — full-bleed contact strip. */
    public string $footerStyle = 'line';

    /** ['label' => 'value', …] printed across the band, left to right. */
    public array $footerContacts = [];

    /** Height of the band, in mm. Keep SetAutoPageBreak clear of it. */
    public float $footerBandHeight = 18.0;

    public function Footer()
    {
        if ($this->footerStyle === 'band') {
            $this->footerBand();
            return;
        }

        $this->SetY(-15);
        $this->SetFont('dejavusans', '', 7);
        $this->SetTextColor(...PDF_MUTED);

        // Hairline above the footer, full content width.
        $this->SetDrawColor(...PDF_BRAND_LINE);
        $this->Line($this->getMargins()['left'], $this->GetY(),
                    $this->getPageWidth() - $this->getMargins()['right'], $this->GetY());
        $this->Ln(2);

        $this->Cell(0, 5, $this->footerNote, 0, 0, 'L');
        // getAliasNbPages() is substituted with the real total once the
        // document is closed, so it is correct even on page 1.
        $this->Cell(0, 5, 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages(),
                    0, 0, 'R');
    }

    /**
     * The contact strip: a pale band the full width of the paper, with a dark
     * wedge closing it off on the right. Full-bleed, so it is drawn from x=0 to
     * the page width and ignores the margins entirely.
     */
    protected function footerBand(): void
    {
        $w = $this->getPageWidth();
        $h = $this->footerBandHeight;
        $y = $this->getPageHeight() - $h;

        // The pale strip, then the dark wedge over its right-hand end. The
        // wedge's left edge is angled, which is what stops the two blocks
        // reading as one plain rectangle.
        $this->SetFillColor(...PDF_BRAND_WASH);
        $this->Rect(0, $y, $w, $h, 'F');

        $this->SetFillColor(...PDF_BRAND_INK);
        $this->Polygon([
            $w - 46, $y + $h,
            $w - 34, $y,
            $w,      $y,
            $w,      $y + $h,
        ], 'F');

        // Contacts, evenly spaced across the pale part, each behind a small
        // accent dot in place of the reference's icons.
        $items = array_values(array_filter($this->footerContacts, fn($v) => trim((string) $v) !== ''));
        if ($items) {
            $left  = 15.0;
            $usable = ($w - 50) - $left;               // stop short of the wedge
            $slot   = $usable / count($items);

            foreach ($items as $i => $text) {
                $x = $left + ($i * $slot);

                $this->SetFillColor(...PDF_BRAND_ACCENT);
                $this->Circle($x + 2, $y + ($h / 2), 1.6, 0, 360, 'F');

                $this->SetFont('dejavusans', '', 7);
                $this->SetTextColor(...PDF_BRAND_DARK);
                $this->SetXY($x + 5, $y + ($h / 2) - 2.2);
                $this->Cell($slot - 6, 4.4, $text, 0, 0, 'L');
            }
        }

        // Page numbers sit on the dark wedge, in white.
        $this->SetFont('dejavusans', '', 7);
        $this->SetTextColor(255, 255, 255);
        $this->SetXY($w - 40, $y + ($h / 2) - 2.2);
        $this->Cell(32, 4.4, $this->getAliasNumPage() . ' / ' . $this->getAliasNbPages(), 0, 0, 'R');
    }
}

/**
 * Branded PDF instance with the app's margins, fonts and metadata set.
 *
 * $title goes into the PDF metadata.
 * dejavusans is the font: it is the TCPDF face with full Unicode coverage, so
 * accented names and the − sign render rather than dropping to boxes.
 */
function pdf_new(string $title, string $subject = ''): FathiaPdf
{
    $pdf = new FathiaPdf('P', 'mm', 'A4', true, 'UTF-8');

    $pdf->SetCreator(APP_NAME);
    $pdf->SetAuthor(APP_NAME);
    $pdf->SetTitle($title);
    $pdf->SetSubject($subject !== '' ? $subject : $title);

    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(true);

    $pdf->SetMargins(15, 15, 15);
    $pdf->SetAutoPageBreak(true, 22);
    $pdf->SetFont('dejavusans', '', 9);

    return $pdf;
}

/**
 * Send a finished document to the browser.
 * $disposition: 'D' downloads, 'I' opens it inline in the viewer.
 *
 * Any stray output — a stray echo, a BOM, a PHP notice — lands in the response
 * body before the PDF and corrupts the file, so the buffer is discarded first.
 */
function pdf_output(TCPDF $pdf, string $filename, string $disposition = 'D'): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $pdf->Output($filename, $disposition);
    exit;
}

/**
 * A filename-safe slug of a document number: "QUO-2026-0001" -> "QUO-2026-0001".
 * Anything a filesystem or Content-Disposition header would trip over goes.
 */
function pdf_filename(string $stem, string $ext = 'pdf'): string
{
    $stem = preg_replace('/[^A-Za-z0-9._-]+/', '-', $stem);
    $stem = trim((string) $stem, '-');

    return ($stem !== '' ? $stem : 'document') . '.' . $ext;
}

/* =========================================================================
 * REPORTS — a shared table engine
 * -------------------------------------------------------------------------
 * A quotation, an invoice, a receipt and a voucher are four different sheets of
 * paper, so each builds its own layout on top of pdf_new(). The five reports are
 * not: they are all a letterhead, a title, a period, some figures and a long
 * table that runs over pages. Written five times that would be five drifting
 * copies of the same header row, so it is written once here and each report only
 * says what its columns are (report_columns() in includes/report.php) and what
 * goes above them.
 *
 * The table draws its own header on every page rather than leaning on TCPDF's
 * automatic page break: a break mid-table would otherwise leave page 3 as a
 * column of unlabelled numbers.
 * ====================================================================== */

/**
 * A report PDF, sized for its content.
 *
 * LANDSCAPE IS THE DEFAULT for the three registers: nine columns of invoice
 * across 180mm of portrait A4 either clips the customer name or shrinks the
 * figures to the point of being unreadable. The profit & loss and the statement
 * are narrow and read as documents, so they pass 'P'.
 */
function pdf_report_new(string $title, string $subject = '', string $orientation = 'L'): FathiaPdf
{
    $pdf = new FathiaPdf($orientation, 'mm', 'A4', true, 'UTF-8');

    $pdf->SetCreator(APP_NAME);
    $pdf->SetAuthor(APP_NAME);
    $pdf->SetTitle($title);
    $pdf->SetSubject($subject !== '' ? $subject : $title);

    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(true);

    $margin = $orientation === 'L' ? 12 : 15;
    $pdf->SetMargins($margin, 12, $margin);
    // Off, so the table controls its own breaks — see pdf_report_table().
    $pdf->SetAutoPageBreak(false, 20);
    $pdf->SetFont('dejavusans', '', 8);

    return $pdf;
}

/** [left, right, width] of the content area, whatever the orientation is. */
function pdf_report_bounds(TCPDF $pdf): array
{
    $left  = $pdf->getMargins()['left'];
    $right = $pdf->getPageWidth() - $pdf->getMargins()['right'];

    return [$left, $right, $right - $left];
}

/**
 * The letterhead every report opens on: the logo and company block on the left,
 * the report's name and the span it covers on the right.
 *
 * The period is printed as prominently as the title on purpose — a report handed
 * across a desk without the dates on it is a page of numbers nobody can check.
 * $meta is the small print under it (who ran it, when, and any filter narrowing
 * the figures), because a filtered report that doesn't say so is misleading.
 */
function pdf_report_head(FathiaPdf $pdf, array $company, string $title, string $period, array $meta = []): void
{
    [$left, $right, $width] = pdf_report_bounds($pdf);

    $topY = $pdf->GetY();
    $logo = pdf_logo_path();
    $colW = min(90.0, $width * 0.45);

    if ($logo) {
        $pdf->Image($logo, $left, $topY, 38, 0, 'PNG', '', 'T', true, 300);
        $pdf->SetY($topY + 24);
    } else {
        $pdf->SetFont('dejavusans', 'B', 15);
        $pdf->SetTextColor(...PDF_BRAND_PRIMARY);
        $pdf->SetX($left);
        $pdf->Cell($colW, 8, $company['name'], 0, 2, 'L');
        $pdf->SetY($topY + 12);
    }

    $pdf->SetFont('dejavusans', '', 7.5);
    $pdf->SetTextColor(...PDF_MUTED);
    foreach (['address', 'phone', 'email'] as $field) {
        if (($company[$field] ?? '') === '') continue;
        foreach (preg_split('/\R/', (string) $company[$field]) as $line) {
            if (trim($line) === '') continue;
            $pdf->SetX($left);
            $pdf->Cell($colW, 3.8, trim($line), 0, 2, 'L');
        }
    }
    $leftBottom = $pdf->GetY();

    // Right-hand block: what this is, and the span it covers.
    $pdf->SetXY($left + $colW, $topY);
    $pdf->SetFont('dejavusans', 'B', 16);
    $pdf->SetTextColor(...PDF_BRAND_DARK);
    $pdf->Cell($width - $colW, 9, mb_strtoupper($title), 0, 2, 'R');

    $pdf->SetFont('dejavusans', 'B', 9.5);
    $pdf->SetTextColor(...PDF_BRAND_PRIMARY);
    $pdf->Cell($width - $colW, 5.5, $period, 0, 2, 'R');

    $pdf->SetFont('dejavusans', '', 7);
    $pdf->SetTextColor(...PDF_MUTED);
    foreach ($meta as $line) {
        if (trim((string) $line) === '') continue;
        $pdf->SetX($left + $colW);
        $pdf->Cell($width - $colW, 3.8, (string) $line, 0, 2, 'R');
    }

    $pdf->SetY(max($leftBottom, $pdf->GetY()) + 3);
    $pdf->SetDrawColor(...PDF_BRAND_LINE);
    $pdf->SetLineWidth(0.3);
    $pdf->Line($left, $pdf->GetY(), $right, $pdf->GetY());
    $pdf->Ln(5);
}

/**
 * The figures a report is opened for, as a row of boxes across the page —
 * the printed form of the stat tiles on the screen.
 *
 * $tiles is [['label' => …, 'value' => …, 'tone' => 'default|good|bad'], …].
 * `tone` colours the figure: a negative net profit must not read the same as a
 * healthy one when the page is glanced at rather than read.
 */
function pdf_report_kpis(FathiaPdf $pdf, array $tiles): void
{
    $tiles = array_values(array_filter($tiles));
    if (!$tiles) return;

    [$left, , $width] = pdf_report_bounds($pdf);

    $gap  = 4.0;
    $boxW = ($width - $gap * (count($tiles) - 1)) / count($tiles);
    $boxH = 16.0;
    $y    = $pdf->GetY();

    foreach ($tiles as $i => $tile) {
        $x = $left + $i * ($boxW + $gap);

        $pdf->SetFillColor(...PDF_BRAND_WASH);
        $pdf->Rect($x, $y, $boxW, $boxH, 'F');

        $pdf->SetXY($x + 3, $y + 2.5);
        $pdf->SetFont('dejavusans', '', 6.5);
        $pdf->SetTextColor(...PDF_MUTED);
        $pdf->Cell($boxW - 6, 3.5, mb_strtoupper((string) $tile['label']), 0, 2, 'L');

        $tone = $tile['tone'] ?? 'default';
        $pdf->SetFont('dejavusans', 'B', 11);
        $pdf->SetTextColor(...($tone === 'bad' ? [190, 60, 45]
                            : ($tone === 'good' ? [32, 122, 79] : PDF_BRAND_PRIMARY)));
        $pdf->Cell($boxW - 6, 7, (string) $tile['value'], 0, 2, 'L');
    }

    $pdf->SetY($y + $boxH + 5);
}

/** A section heading between blocks — "By payment method", "Ageing", … */
function pdf_report_heading(FathiaPdf $pdf, string $text): void
{
    [$left, , $width] = pdf_report_bounds($pdf);

    pdf_report_break($pdf, 14);
    $pdf->SetX($left);
    $pdf->SetFont('dejavusans', 'B', 9);
    $pdf->SetTextColor(...PDF_BRAND_DARK);
    $pdf->Cell($width, 6, $text, 0, 1, 'L');
    $pdf->Ln(0.5);
}

/**
 * Start a new page if $needed mm would not fit above the footer. Auto page
 * breaks are off for reports, so this is what keeps a heading from being
 * orphaned at the foot of a page or a totals row from landing alone on page 2.
 * Returns true when it broke.
 */
function pdf_report_break(FathiaPdf $pdf, float $needed): bool
{
    if ($pdf->GetY() + $needed <= $pdf->getPageHeight() - 20) return false;

    $pdf->AddPage();
    $pdf->SetY($pdf->getMargins()['top']);

    return true;
}

/**
 * The table itself: a header band, the rows, and an optional totals row.
 *
 * $columns is report_columns()'s list — `w` values are relative and scaled to
 * whatever paper this is, so one definition serves portrait and landscape.
 * $totals, when given, is a [key => value] map printed as a closing row in the
 * brand colour; keys it doesn't mention are left blank rather than zeroed,
 * because a blank says "this column does not sum" and a 0.00 says something
 * false.
 *
 * $rowStyle is an optional callback (array $row): string returning 'muted',
 * 'good' or 'bad' to colour one line — used by the profit & loss.
 */
function pdf_report_table(FathiaPdf $pdf, array $columns, array $rows, array $totals = [], ?callable $rowStyle = null): void
{
    if (!$columns) return;

    [$left, , $width] = pdf_report_bounds($pdf);

    // Scale the relative widths onto the page.
    $sum    = array_sum(array_column($columns, 'w')) ?: 1;
    $widths = [];
    foreach ($columns as $i => $col) {
        $widths[$i] = ($col['w'] / $sum) * $width;
    }

    $lineH  = 5.6;
    $headH  = 6.6;
    $fontSz = count($columns) > 7 ? 6.8 : 7.4;

    $header = function () use ($pdf, $columns, $widths, $left, $headH, $fontSz) {
        $pdf->SetX($left);
        $pdf->SetFillColor(...PDF_BRAND_PRIMARY);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('dejavusans', 'B', $fontSz);
        foreach ($columns as $i => $col) {
            $align = in_array($col['type'], ['money', 'number'], true) ? 'R' : 'L';
            $pdf->Cell($widths[$i], $headH, $col['label'], 0, 0, $align, true);
        }
        $pdf->Ln($headH);
    };

    pdf_report_break($pdf, $headH + $lineH * 3);
    $header();

    $pdf->SetFont('dejavusans', '', $fontSz);
    // Counted, not keyed: a monthly series arrives keyed '2026-03', so the
    // zebra has to come from the row's position rather than its array key.
    $n = 0;
    foreach ($rows as $row) {
        // A break inside the table takes the header with it, so every page is
        // readable on its own.
        if (pdf_report_break($pdf, $lineH + 8)) $header();

        $tone  = $rowStyle ? (string) $rowStyle($row) : '';
        $zebra = ($n++ % 2) === 1;

        if ($zebra) {
            $pdf->SetFillColor(250, 247, 251);
        }
        $pdf->SetX($left);
        $pdf->SetTextColor(...($tone === 'bad' ? [190, 60, 45]
                            : ($tone === 'good' ? [32, 122, 79]
                            : ($tone === 'muted' ? PDF_MUTED : PDF_BRAND_INK))));
        $pdf->SetFont('dejavusans', $tone === 'strong' ? 'B' : '', $fontSz);

        foreach ($columns as $i => $col) {
            $align = in_array($col['type'], ['money', 'number'], true) ? 'R' : 'L';
            $text  = report_cell($row[$col['key']] ?? '', $col['type']);
            // Cell() clips rather than wraps, which is what a fixed-height row
            // needs; long free text is shortened with an ellipsis instead of
            // running under the next column.
            $pdf->Cell($widths[$i], $lineH, pdf_report_fit($pdf, $text, $widths[$i] - 2), 0, 0, $align, $zebra);
        }
        $pdf->Ln($lineH);
    }

    if (!$rows) {
        $pdf->SetX($left);
        $pdf->SetFont('dejavusans', 'I', $fontSz);
        $pdf->SetTextColor(...PDF_MUTED);
        $pdf->Cell($width, $lineH * 1.6, 'Nothing recorded in this period.', 0, 1, 'C');
    }

    if ($totals) {
        if (pdf_report_break($pdf, $lineH + 8)) $header();

        $pdf->SetX($left);
        $pdf->SetFillColor(...PDF_BRAND_WASH);
        $pdf->SetTextColor(...PDF_BRAND_PRIMARY);
        $pdf->SetFont('dejavusans', 'B', $fontSz);
        foreach ($columns as $i => $col) {
            $align = in_array($col['type'], ['money', 'number'], true) ? 'R' : 'L';
            $value = array_key_exists($col['key'], $totals)
                ? report_cell($totals[$col['key']], $col['type'])
                : ($i === 0 ? 'Total' : '');
            $pdf->Cell($widths[$i], $lineH + 1, $value, 0, 0, $align, true);
        }
        $pdf->Ln($lineH + 1);
    }

    $pdf->Ln(3);
}

/** Shorten a string with an ellipsis until it fits $max mm at the current font. */
function pdf_report_fit(TCPDF $pdf, string $text, float $max): string
{
    if ($max <= 0 || $pdf->GetStringWidth($text) <= $max) return $text;

    while ($text !== '' && $pdf->GetStringWidth($text . '…') > $max) {
        $text = mb_substr($text, 0, mb_strlen($text) - 1);
    }

    return $text . '…';
}
