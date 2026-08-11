<?php
/**
 * Shared document core — the arithmetic behind quotations and invoices.
 * ---------------------------------------------------------------------------
 * A quotation and an invoice are the same shape: a header plus many lines, each
 * line carrying a quantity, a unit price and its own discount, with one
 * document-level tax rate over the lot. Everything that is genuinely IDENTICAL
 * between them lives here and nowhere else.
 *
 * Why this file exists: a money formula copied into two modules is a formula
 * that will eventually disagree with itself. The invoice a customer is asked to
 * pay must total exactly what the quotation they accepted said, to the cent, so
 * both modules go through document_totals() rather than each keeping their own.
 *
 * What stays in the module: anything that differs. Quotations have a manual
 * status flow and a validity date; invoices derive their status from what has
 * been paid and carry a due date. Those belong in quote.php / invoice.php.
 *
 * assets/js/document.js is the browser-side twin of this file and mirrors
 * document_totals() so the figures move as you type — display only. Whatever
 * the browser posts as a total is ignored; the server always recomputes from
 * the lines.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utilities.php';

/* =========================================================================
 * Money
 * ====================================================================== */

/**
 * What one line is worth: its own discount comes off before anything else.
 * Floored at 0 so a discount bigger than the line cannot go negative.
 * The single place line money is worked out — document_clean_lines() and
 * document_totals() both come through here.
 */
function document_line_total(float $qty, float $unitPrice, float $discount): float
{
    $gross = $qty * $unitPrice;
    return round(max(0.0, $gross - max(0.0, $discount)), 2);
}

/**
 * The one totals formula in the system.
 *
 * There is exactly ONE discount on a document. It can be expressed two ways,
 * and the two never coexist:
 *   • spread across the lines — the document discount IS their sum; or
 *   • as a single figure on the document — every line discount is then 0.
 * Whichever way it was entered, the arithmetic is identical, and the totals
 * always reconcile against the line-items table:
 *   subtotal = Σ (quantity × unit_price)          — gross, before any discount
 *   discount = Σ line discounts, or the document figure when there are none
 *   taxable  = max(0, subtotal − discount)
 *   tax      = taxable × rate / 100
 *   total    = taxable + tax
 * With line discounts, `subtotal − discount` equals the sum of the Line total
 * column exactly; with a document discount the lines are gross and sum to
 * `subtotal`. Either way nothing is counted twice.
 *
 * Returns [subtotal, tax_amount, total, discount] — the discount is clamped to
 * the subtotal so a fat-fingered figure can never produce a negative document.
 */
function document_totals(array $lines, float $taxRate, float $discount): array
{
    $subtotal     = 0.0;
    $lineDiscount = 0.0;

    foreach ($lines as $l) {
        $gross         = round((float) $l['quantity'] * (float) $l['unit_price'], 2);
        $subtotal     += $gross;
        // A line can never be discounted below nothing.
        $lineDiscount += min(max((float) ($l['discount'] ?? 0), 0.0), $gross);
    }
    $subtotal     = round($subtotal, 2);
    $lineDiscount = round($lineDiscount, 2);

    // Line discounts win: if any line carries one, their sum is the discount
    // and a document figure is ignored outright.
    $discount = $lineDiscount > 0 ? $lineDiscount : max(0.0, $discount);
    $discount = round(min($discount, $subtotal), 2);

    $taxable = round($subtotal - $discount, 2);
    $tax     = round($taxable * max(0.0, $taxRate) / 100, 2);

    return [$subtotal, $tax, round($taxable + $tax, 2), $discount];
}

/* =========================================================================
 * Lines
 * ====================================================================== */

/**
 * Normalise the posted `lines[]` into clean rows, dropping blank ones.
 * A line needs a description; an item_id is optional (ad-hoc lines are fine —
 * both `quotation_items.item_id` and `invoice_items.item_id` are nullable).
 */
function document_clean_lines(array $raw): array
{
    $lines = [];
    foreach ($raw as $r) {
        if (!is_array($r)) continue;

        $desc = trim((string) ($r['description'] ?? ''));
        $qty  = (float) ($r['quantity'] ?? 0);
        $rate = (float) ($r['unit_price'] ?? 0);
        $disc = max(0.0, (float) ($r['discount'] ?? 0));

        // A row the user added but never filled in is not an error, just noise.
        if ($desc === '' && $qty <= 0 && $rate <= 0) continue;

        // Never let a line discount exceed the line itself.
        $disc = min($disc, round($qty * $rate, 2));

        $itemId = isset($r['item_id']) && $r['item_id'] !== '' ? (int) $r['item_id'] : null;
        $lines[] = [
            'item_id'     => $itemId ?: null,
            'description' => mb_substr($desc, 0, 255),
            'quantity'    => $qty,
            'unit_price'  => $rate,
            'discount'    => $disc,
            'line_total'  => document_line_total($qty, $rate, $disc),
        ];
    }
    return $lines;
}

/**
 * Validate the line table. Returns a single message for the whole table (they
 * are reported against the form as `lines`, not per input), or '' when fine.
 */
function document_validate_lines(array $lines): string
{
    if (!$lines) return 'Add at least one line item.';

    foreach ($lines as $i => $l) {
        $n = $i + 1;
        if ($l['description'] === '') return "Line $n needs a description.";
        if ($l['quantity'] <= 0)      return "Line $n needs a quantity greater than zero.";
        if ($l['unit_price'] < 0)     return "Line $n cannot have a negative price.";
    }
    return '';
}

/* =========================================================================
 * Numbering
 * ====================================================================== */

/**
 * The next document number, e.g. QUO-2026-0001 / INV-2026-0001. The sequence
 * restarts each year (BUILD_PLAN §6), so it is the highest number already
 * issued this year + 1.
 *
 * This is a hint, not a guarantee: two people saving at the same instant can
 * both read the same MAX(). The UNIQUE key on the number column is what
 * actually settles it — see the retry loop in each module's create action.
 *
 * A payment receipt (PAY-2026-0001) and an expense voucher (EXP-2026-0001) are
 * numbered the same way. Neither is a "document" in the header-plus-lines sense
 * the rest of this file is about, but the numbering rule is identical and there
 * is no reason for a second copy of it — see payment_next_number() in
 * includes/payment.php and expense_next_number() in includes/expense.php.
 *
 * $table and $column are interpolated, not bound, because SQL cannot bind an
 * identifier. They are never request data: every caller passes a literal
 * ('quotations','quote_no' / 'invoices','invoice_no' / 'payments','receipt_no' /
 * 'expenses','expense_no'), and the whitelist below refuses anything else
 * outright rather than trusting that to stay true.
 */
function document_next_number(mysqli $conn, string $table, string $column, string $prefix): string
{
    $allowed = [
        'quotations' => 'quote_no',
        'invoices'   => 'invoice_no',
        'payments'   => 'receipt_no',
        'expenses'   => 'expense_no',
    ];
    if (($allowed[$table] ?? null) !== $column) {
        throw new InvalidArgumentException('Unknown document table: ' . $table);
    }

    $like = $prefix . '-' . date('Y') . '-%';
    $stmt = mysqli_prepare($conn,
        "SELECT MAX(CAST(SUBSTRING_INDEX(`$column`, '-', -1) AS UNSIGNED)) AS n
           FROM `$table` WHERE `$column` LIKE ?");
    mysqli_stmt_bind_param($stmt, 's', $like);
    mysqli_stmt_execute($stmt);
    $max = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['n'] ?? 0);

    return doc_number($prefix, $max + 1);
}
