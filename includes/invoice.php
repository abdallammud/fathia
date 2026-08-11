<?php
/**
 * Invoice module — backend.
 * ---------------------------------------------------------------------------
 * An invoice is the same document as a quotation — a header plus many
 * `invoice_items` lines — with two differences that shape this whole file:
 *
 *   1. STATUS IS NOT A CHOICE. A quotation is moved through draft → sent →
 *      accepted by hand; an invoice is unpaid / partial / paid purely as a
 *      consequence of `amount_paid` against `total`. There is no
 *      change_status action here, and there must never be one: the only way
 *      the status moves is by the money moving. invoice_status() is the single
 *      place that decision is made, and invoice_sync_status() is the only
 *      writer of the column.
 *
 *   2. MONEY HAS ALREADY CHANGED HANDS. Once a payment is recorded, the
 *      document stops being freely editable: the total may not drop below what
 *      has been paid, and the invoice cannot be deleted at all. Those two rules
 *      are enforced in the update and delete actions, not just in the UI.
 *
 * Everything genuinely identical to a quotation — the line arithmetic, the
 * totals formula, line cleaning, document numbering — is in
 * includes/document.php and shared. TOTALS ARE ALWAYS RECOMPUTED HERE from the
 * posted lines; whatever the browser posts as a total is ignored.
 *
 * The router only runs when this file is requested directly with ?action=…
 * When merely required by a page, only the functions are defined.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utilities.php';
require_once __DIR__ . '/document.php';
// customer_find() for validation, customer_options() for the form. Its own
// action router stays dormant — it only fires when it IS the requested script.
require_once __DIR__ . '/customer.php';
// quote_find() / quote_items() for the convert action.
require_once __DIR__ . '/quote.php';

/* =========================================================================
 * Status — derived, never chosen
 * ====================================================================== */

/**
 * What an invoice's status IS, given the money. The one place the rule lives.
 *
 * Compared in cents, not floats: `$paid >= $total` on two DECIMAL(12,2) values
 * read back as PHP floats can be false for figures that are equal to the cent
 * (0.1 + 0.2 is the classic), which would leave a fully paid invoice showing
 * as partial forever.
 */
function invoice_status(float $total, float $paid): string
{
    $totalCents = (int) round($total * 100);
    $paidCents  = (int) round($paid * 100);

    if ($paidCents <= 0)          return 'unpaid';
    if ($paidCents >= $totalCents) return 'paid';
    return 'partial';
}

/**
 * Recompute and store the status from the row's own figures. Called after
 * anything that can move either side of the comparison — editing the document,
 * or (once the Payments module lands) recording or reversing a payment.
 */
function invoice_sync_status(mysqli $conn, int $invoiceId): string
{
    $stmt = mysqli_prepare($conn, 'SELECT total, amount_paid FROM invoices WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $invoiceId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$row) return 'unpaid';

    $status = invoice_status((float) $row['total'], (float) $row['amount_paid']);

    $stmt = mysqli_prepare($conn, 'UPDATE invoices SET status = ? WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $status, $invoiceId);
    mysqli_stmt_execute($stmt);

    return $status;
}

/** What is still owed on an invoice. Never negative — an overpayment reads 0. */
function invoice_balance(array $invoice): float
{
    return round(max(0.0, (float) $invoice['total'] - (float) $invoice['amount_paid']), 2);
}

/**
 * Overdue is a VIEW of an invoice, not a status: it is unpaid or part-paid and
 * its due date has gone by. Deliberately not stored — it would need a nightly
 * job to stay true, and it is one date comparison to work out on the spot.
 */
function invoice_is_overdue(array $invoice): bool
{
    if ($invoice['status'] === 'paid') return false;
    if (empty($invoice['due_date']))   return false;

    return strtotime($invoice['due_date']) < strtotime(date('Y-m-d'));
}

/** The badge to show for an invoice: its status, or Overdue when it is. */
function invoice_badge(array $invoice): string
{
    return invoice_is_overdue($invoice)
        ? status_badge('overdue')
        : status_badge($invoice['status']);
}

/**
 * What may still be DONE to an invoice, given the money against it.
 * ---------------------------------------------------------------------------
 * The counterpart of quote_lock(), and derived the same way the status is: from
 * `amount_paid` against `total`, never from a stored flag. Three states:
 *
 *   nothing received  → editable in full, deletable
 *   part received     → RESTRICTED: due date and notes only. The lines, the
 *                       customer, the invoice date and the discount are frozen,
 *                       so the total cannot move once money has come in against
 *                       it. Extending a due date or noting a payment plan is
 *                       ordinary admin and stays possible.
 *   paid in full      → sealed. Nothing is editable and it cannot be deleted.
 *
 * 'restricted' is only ever true when 'editable' is — a sealed invoice is not a
 * restricted one. Callers that only care whether the editor opens read
 * 'editable'; the update action reads both.
 *
 * The customer is frozen from the FIRST payment for a reason of its own:
 * `payments` carries its own customer_id, so moving the invoice to a different
 * customer would split a receipt from the invoice it settles.
 */
function invoice_lock(array $invoice): array
{
    $totalCents = (int) round((float) $invoice['total'] * 100);
    $paidCents  = (int) round((float) $invoice['amount_paid'] * 100);

    if ($paidCents <= 0) {
        return ['editable' => true, 'restricted' => false, 'deletable' => true, 'reason' => ''];
    }

    if ($paidCents >= $totalCents) {
        return [
            'editable'   => false,
            'restricted' => false,
            'deletable'  => false,
            'reason'     => 'This invoice has been paid in full and can no longer be edited. '
                          . 'Reverse the payment first if it was recorded in error.',
        ];
    }

    return [
        'editable'   => true,
        'restricted' => true,
        'deletable'  => false,
        'reason'     => sprintf(
            '%s has been received against this invoice, so its figures are fixed — only the due date and notes can be changed.',
            money((float) $invoice['amount_paid'])
        ),
    ];
}

/**
 * True when an invoice raised from a quotation no longer totals what that
 * quotation did — i.e. it was edited after conversion.
 *
 * Derived, not stored: invoice_find() already joins the quotation for its
 * number, so carrying its total across costs nothing and cannot fall out of
 * date the way a flag would. Informational only — nothing is blocked by it;
 * it exists so that "we billed them something else" is visible rather than
 * buried in the activity log. Needs a row from invoice_find().
 */
function invoice_diverges_from_quote(array $invoice): bool
{
    if (empty($invoice['quotation_id']) || !isset($invoice['source_quote_total'])) {
        return false;
    }

    return (int) round((float) $invoice['total'] * 100)
        !== (int) round((float) $invoice['source_quote_total'] * 100);
}

/* =========================================================================
 * Data access
 * ====================================================================== */

/** Fetch a single invoice (with customer details + source quote no.), or null. */
function invoice_find(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn,
        'SELECT i.*, c.name AS customer_name, c.company AS customer_company,
                c.email AS customer_email, c.phone AS customer_phone,
                c.address AS customer_address, c.city AS customer_city,
                q.quote_no AS source_quote_no, q.total AS source_quote_total
           FROM invoices i
           JOIN customers c ON c.id = i.customer_id
           LEFT JOIN quotations q ON q.id = i.quotation_id
          WHERE i.id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return $row ?: null;
}

/**
 * The line items of an invoice, in insertion order.
 *
 * `unit` ("each", "Hour", …) is NOT stored on the line — it belongs to the
 * catalogue item, so it is joined in for display next to the quantity. A custom
 * line has no item_id and therefore no unit, which comes back as null.
 */
function invoice_items(mysqli $conn, int $invoiceId): array
{
    $stmt = mysqli_prepare($conn,
        'SELECT ii.*, i.unit
           FROM invoice_items ii
           LEFT JOIN items i ON i.id = ii.item_id
          WHERE ii.invoice_id = ?
          ORDER BY ii.id ASC');
    mysqli_stmt_bind_param($stmt, 'i', $invoiceId);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

/**
 * List invoices with optional search + status + date-range + customer filters,
 * plus the totals strip above the table.
 *
 * `status` also accepts the pseudo-status 'overdue', which is not a column —
 * see invoice_is_overdue(). It is expressed here as the same rule in SQL.
 *
 * Returns [rows, total, sums] where sums has invoiced / paid / outstanding for
 * the whole filtered set, not just the page on screen.
 */
function invoice_list(mysqli $conn, string $search = '', string $status = '', string $from = '', string $to = '', int $limit = 25, int $offset = 0, int $customerId = 0): array
{
    $where = [];
    $types = '';
    $args  = [];

    // One customer's invoices — what customerShow.php reads. Applied as a WHERE
    // like every other filter, so the count and the money strip narrow to that
    // customer too rather than reporting the whole book beside their rows.
    if ($customerId > 0) {
        $where[] = 'i.customer_id = ?';
        $args[] = $customerId;
        $types .= 'i';
    }

    if ($search !== '') {
        $where[] = '(i.invoice_no LIKE ? OR c.name LIKE ? OR c.company LIKE ?)';
        $like = '%' . $search . '%';
        array_push($args, $like, $like, $like);
        $types .= 'sss';
    }
    if ($status === 'overdue') {
        $where[] = "(i.status <> 'paid' AND i.due_date IS NOT NULL AND i.due_date < CURDATE())";
    } elseif ($status !== '') {
        $where[] = 'i.status = ?';
        $args[] = $status;
        $types .= 's';
    }
    if ($from !== '') {
        $where[] = 'i.invoice_date >= ?';
        $args[] = $from;
        $types .= 's';
    }
    if ($to !== '') {
        $where[] = 'i.invoice_date <= ?';
        $args[] = $to;
        $types .= 's';
    }
    $clause = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    // Count + money for the whole filtered set (the strip above the table).
    $sumSql = "SELECT COUNT(*) AS c,
                      COALESCE(SUM(i.total), 0)       AS invoiced,
                      COALESCE(SUM(i.amount_paid), 0) AS paid
                 FROM invoices i JOIN customers c ON c.id = i.customer_id $clause";
    $stmt = mysqli_prepare($conn, $sumSql);
    if ($types) mysqli_stmt_bind_param($stmt, $types, ...$args);
    mysqli_stmt_execute($stmt);
    $agg = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    $sums = [
        'invoiced'    => (float) $agg['invoiced'],
        'paid'        => (float) $agg['paid'],
        'outstanding' => round((float) $agg['invoiced'] - (float) $agg['paid'], 2),
    ];

    // Page of rows
    $sql = "SELECT i.*, c.name AS customer_name, c.company AS customer_company
              FROM invoices i JOIN customers c ON c.id = i.customer_id
              $clause ORDER BY i.invoice_date DESC, i.id DESC LIMIT ? OFFSET ?";
    $stmt = mysqli_prepare($conn, $sql);
    $pTypes = $types . 'ii';
    $pArgs  = array_merge($args, [$limit, $offset]);
    mysqli_stmt_bind_param($stmt, $pTypes, ...$pArgs);
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

    return [$rows, (int) $agg['c'], $sums];
}

/**
 * Next invoice number, e.g. INV-2026-0001. Restarts each year;
 * `uq_invoice_no` is the real guarantee — see the retry in the create action.
 */
function invoice_next_number(mysqli $conn): string
{
    return document_next_number($conn, 'invoices', 'invoice_no',
        (string) setting($conn, 'invoice_prefix', 'INV'));
}

/**
 * Invoices a payment can be recorded against: the ones still owing something,
 * newest first, with the balance carried along for the picker to show.
 *
 * ONLY those. A settled invoice has nothing to pay and has no business in the
 * dropdown — there is deliberately no "…plus these ids" escape hatch, because
 * the one case that needs a settled invoice back is correcting a receipt
 * already written against it, and that is a single option belonging to that one
 * row. assets/js/payments.js injects it from the row's own data-* attributes
 * when the edit modal opens, and drops it again afterwards.
 */
function invoice_payable_options(mysqli $conn): array
{
    $res = mysqli_query($conn,
        'SELECT i.id, i.invoice_no, i.total, i.amount_paid, i.invoice_date, i.due_date, i.status,
                c.name AS customer_name, c.company AS customer_company
           FROM invoices i JOIN customers c ON c.id = i.customer_id
          WHERE i.amount_paid < i.total
          ORDER BY i.invoice_date DESC, i.id DESC');

    return mysqli_fetch_all($res, MYSQLI_ASSOC);
}

/** How many payments are recorded against an invoice. */
function invoice_payment_count(mysqli $conn, int $invoiceId): int
{
    try {
        $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS c FROM payments WHERE invoice_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $invoiceId);
        mysqli_stmt_execute($stmt);
        return (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['c'];
    } catch (mysqli_sql_exception $e) {
        return 0;      // Payments module not provisioned yet.
    }
}

// invoice_for_quote() used to live here. It moved to includes/quote.php: "has
// this quotation been invoiced?" is a question about a quotation, and quote.php
// — which cannot require this file back without a circular include — is where
// the lock and the delete guard need to ask it.

/**
 * Validate an invoice header + its lines. Returns array of field => error.
 *
 * $requireActiveCustomer is passed on CREATE only — see the note on
 * quote_validate(). Conversion does not go through here at all: the customer
 * was settled when the quotation was raised, and a suspension since then is no
 * reason to refuse to bill work already accepted.
 */
function invoice_validate(mysqli $conn, array $data, array $lines, bool $requireActiveCustomer = false): array
{
    $errors = [];

    if (!$data['customer_id']) {
        $errors['customer_id'] = 'Choose a customer.';
    } elseif (!($customer = customer_find($conn, (int) $data['customer_id']))) {
        $errors['customer_id'] = 'That customer no longer exists.';
    } elseif ($requireActiveCustomer && $customer['status'] !== 'active') {
        $errors['customer_id'] = 'That customer is suspended. Reactivate them before invoicing.';
    }

    if ($data['invoice_date'] === '' || !strtotime($data['invoice_date'])) {
        $errors['invoice_date'] = 'Enter a valid invoice date.';
    }
    if ($data['due_date'] !== '' && !strtotime($data['due_date'])) {
        $errors['due_date'] = 'Enter a valid date, or leave it blank.';
    }
    if ($data['due_date'] !== '' && $data['invoice_date'] !== ''
        && strtotime($data['due_date']) < strtotime($data['invoice_date'])) {
        $errors['due_date'] = 'The due date cannot be before the invoice date.';
    }

    // No check on tax_rate: it is not a form field. It comes from the
    // `tax_rate` setting, never from the request.
    if ($data['discount'] !== '' && (!is_numeric($data['discount']) || (float) $data['discount'] < 0)) {
        $errors['discount'] = 'Discount must be zero or more.';
    }

    $lineError = document_validate_lines($lines);
    if ($lineError !== '') $errors['lines'] = $lineError;

    return $errors;
}

/** Replace an invoice's line items wholesale. Caller owns the transaction. */
function invoice_save_lines(mysqli $conn, int $invoiceId, array $lines): void
{
    $stmt = mysqli_prepare($conn, 'DELETE FROM invoice_items WHERE invoice_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $invoiceId);
    mysqli_stmt_execute($stmt);

    $stmt = mysqli_prepare($conn,
        'INSERT INTO invoice_items (invoice_id, item_id, description, quantity, unit_price, discount, line_total)
         VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach ($lines as $l) {
        mysqli_stmt_bind_param($stmt, 'iisdddd',
            $invoiceId, $l['item_id'], $l['description'],
            $l['quantity'], $l['unit_price'], $l['discount'], $l['line_total']);
        mysqli_stmt_execute($stmt);
    }
}

/* =========================================================================
 * Action router  (only executes on direct POST requests)
 * ====================================================================== */

if (basename($_SERVER['SCRIPT_FILENAME']) === basename(__FILE__)
    && $_SERVER['REQUEST_METHOD'] === 'POST') {

    require_login_json();

    $action = input('action');

    if (!csrf_verify(input('csrf'))) {
        json_response(['ok' => false, 'message' => 'Your session expired. Please refresh and try again.'], 419);
    }

    // NOTE: neither tax_rate nor status is here. The rate comes from the
    // `tax_rate` setting; the status is derived from the money by
    // invoice_sync_status(). A posted value for either is ignored outright.
    $data = [
        'customer_id'  => (int) input('customer_id'),
        'invoice_date' => input('invoice_date'),
        'due_date'     => input('due_date'),
        'discount'     => input('discount'),
        'notes'        => input('notes'),
    ];

    // input() casts to string, so the line array is read straight from $_POST
    // (same as permissions[] in includes/role.php).
    $lines = document_clean_lines((array) ($_POST['lines'] ?? []));

    switch ($action) {

        case 'create':
            guard('invoices.create');

            $errors = invoice_validate($conn, $data, $lines, true);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            // A new invoice is taxed at whatever the setting says today.
            $rate = (float) setting($conn, 'tax_rate', 0);

            [$subtotal, $tax, $total, $discount] =
                document_totals($lines, $rate, (float) $data['discount']);

            $me          = auth_id();
            $invoiceDate = iso_date($data['invoice_date']);
            $dueDate     = iso_date($data['due_date']);

            // Nothing is paid on a brand-new invoice, so it starts 'unpaid'.
            // The column is still only ever written through the derived value.
            $sql = 'INSERT INTO invoices
                        (invoice_no, customer_id, quotation_id, invoice_date, due_date, status,
                         subtotal, tax_rate, tax_amount, discount, total, amount_paid, notes, created_by)
                    VALUES (?, ?, NULL, ?, ?, \'unpaid\', ?, ?, ?, ?, ?, 0.00, ?, ?)';

            // invoice_no is derived from a MAX(); under a concurrent create the
            // unique key is what actually settles it, so retry once.
            $newId = 0;
            for ($attempt = 0; $attempt < 2; $attempt++) {
                mysqli_begin_transaction($conn);
                try {
                    $invoiceNo = invoice_next_number($conn);
                    $stmt = mysqli_prepare($conn, $sql);
                    mysqli_stmt_bind_param($stmt, 'sissdddddsi',
                        $invoiceNo, $data['customer_id'], $invoiceDate, $dueDate,
                        $subtotal, $rate, $tax, $discount, $total, $data['notes'], $me);
                    mysqli_stmt_execute($stmt);

                    $newId = (int) mysqli_insert_id($conn);
                    invoice_save_lines($conn, $newId, $lines);
                    mysqli_commit($conn);
                    break;
                } catch (mysqli_sql_exception $e) {
                    mysqli_rollback($conn);
                    if ($attempt === 1 || !str_contains($e->getMessage(), 'uq_invoice_no')) {
                        json_response(['ok' => false, 'message' => 'Could not save the invoice. Please try again.'], 500);
                    }
                }
            }

            audit_log($conn, sprintf('Created invoice %s (%d lines, %s)', $invoiceNo, count($lines), money($total)), [
                'permission' => 'invoices.create', 'entity' => 'invoice', 'entity_id' => $newId,
            ]);

            json_response([
                'ok'       => true,
                'message'  => 'Invoice ' . $invoiceNo . ' created.',
                'redirect' => url('invoices', 'view', $newId),
            ]);
            break;

        case 'update':
            guard('invoices.update');

            $id      = (int) input('id');
            $invoice = $id ? invoice_find($conn, $id) : null;
            if (!$invoice) {
                json_response(['ok' => false, 'message' => 'Invoice not found.'], 404);
            }

            // What the money allows. invoiceForm.php shows the matching editor,
            // but this is the check that counts — a POST aimed straight at this
            // file never went near that page.
            $lock = invoice_lock($invoice);
            if (!$lock['editable']) {
                json_response(['ok' => false, 'message' => $lock['reason']], 409);
            }

            // A part-paid invoice: the due date and the notes, and NOTHING else.
            // The posted lines, customer, invoice date and discount are dropped
            // on the floor rather than validated and rejected — the totals are
            // never recomputed here, so no crafted POST can move the money on an
            // invoice a customer has already paid against.
            if ($lock['restricted']) {
                if ($data['due_date'] !== '' && !strtotime($data['due_date'])) {
                    json_response(['ok' => false, 'errors' => ['due_date' => 'Enter a valid date, or leave it blank.']]);
                }
                $dueDate = iso_date($data['due_date']);
                if ($dueDate !== null && strtotime($dueDate) < strtotime((string) $invoice['invoice_date'])) {
                    json_response(['ok' => false, 'errors' => ['due_date' => 'The due date cannot be before the invoice date.']]);
                }

                $stmt = mysqli_prepare($conn, 'UPDATE invoices SET due_date = ?, notes = ? WHERE id = ?');
                mysqli_stmt_bind_param($stmt, 'ssi', $dueDate, $data['notes'], $id);
                mysqli_stmt_execute($stmt);

                audit_log($conn, sprintf('Updated invoice %s (due date and notes; figures locked by %s received)',
                    $invoice['invoice_no'], money((float) $invoice['amount_paid'])), [
                    'permission' => 'invoices.update', 'entity' => 'invoice', 'entity_id' => $id,
                ]);

                json_response([
                    'ok'       => true,
                    'message'  => 'Invoice ' . $invoice['invoice_no'] . ' saved.',
                    'redirect' => url('invoices', 'view', $id),
                ]);
            }

            $errors = invoice_validate($conn, $data, $lines);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            // An existing invoice keeps the rate it was raised at. Changing the
            // setting must not silently reprice a document already sent out.
            $rate = (float) $invoice['tax_rate'];

            [$subtotal, $tax, $total, $discount] =
                document_totals($lines, $rate, (float) $data['discount']);

            // Money already received is the floor. invoice_lock() now stops an
            // edit long before this — the full path is only reached when nothing
            // has been received at all — so this is the backstop for a payment
            // landing between the row being read above and the write below.
            $paid = (float) $invoice['amount_paid'];
            if ((int) round($total * 100) < (int) round($paid * 100)) {
                json_response(['ok' => false, 'message' => sprintf(
                    'This invoice already has %s recorded against it, so its total cannot be reduced to %s.',
                    money($paid), money($total)
                )], 409);
            }

            $invoiceDate = iso_date($data['invoice_date']);
            $dueDate     = iso_date($data['due_date']);

            mysqli_begin_transaction($conn);
            try {
                $stmt = mysqli_prepare($conn,
                    'UPDATE invoices SET customer_id=?, invoice_date=?, due_date=?,
                            subtotal=?, tax_rate=?, tax_amount=?, discount=?, total=?, notes=?
                      WHERE id=?');
                mysqli_stmt_bind_param($stmt, 'issdddddsi',
                    $data['customer_id'], $invoiceDate, $dueDate,
                    $subtotal, $rate, $tax, $discount, $total, $data['notes'], $id);
                mysqli_stmt_execute($stmt);

                invoice_save_lines($conn, $id, $lines);
                // The total moved, so the paid/total comparison may have too.
                invoice_sync_status($conn, $id);
                mysqli_commit($conn);
            } catch (mysqli_sql_exception $e) {
                mysqli_rollback($conn);
                json_response(['ok' => false, 'message' => 'Could not save the invoice. Please try again.'], 500);
            }

            // An invoice that came from a quotation and no longer totals what
            // was quoted says so in the log. The edit is allowed — the customer
            // may well have agreed the change — but "we billed something other
            // than what was accepted" should never be something you have to
            // reconstruct by hand later. invoiceShow.php shows it on screen too.
            $diverged = $invoice['quotation_id']
                && isset($invoice['source_quote_total'])
                && (int) round($total * 100) !== (int) round((float) $invoice['source_quote_total'] * 100);

            audit_log($conn, sprintf('Updated invoice %s (%d lines, %s)%s',
                $invoice['invoice_no'], count($lines), money($total),
                $diverged ? sprintf(' — now differs from %s, quoted %s',
                    $invoice['source_quote_no'], money((float) $invoice['source_quote_total'])) : ''), [
                'permission' => 'invoices.update', 'entity' => 'invoice', 'entity_id' => $id,
            ]);

            json_response([
                'ok'       => true,
                'message'  => 'Invoice ' . $invoice['invoice_no'] . ' saved.',
                'redirect' => url('invoices', 'view', $id),
            ]);
            break;

        case 'convert':
            // The quotation's permission, not the invoice's: this is the action
            // on the quote screen that settles that quotation. Whoever may
            // convert may raise the invoice it produces.
            guard('quotes.convert');

            $quoteId = (int) input('quote_id');
            $quote   = $quoteId ? quote_find($conn, $quoteId) : null;
            if (!$quote) {
                json_response(['ok' => false, 'message' => 'Quotation not found.'], 404);
            }

            // Two guards against raising the same invoice twice: the quote's
            // own status, and an actual look for an invoice pointing at it —
            // the status could have been moved back by hand at some point.
            $existing = invoice_for_quote($conn, $quoteId);
            if ($existing) {
                json_response(['ok' => false, 'message' =>
                    'That quotation was already invoiced as ' . $existing['invoice_no'] . '.',
                    'redirect' => url('invoices', 'view', (int) $existing['id']),
                ], 409);
            }
            if ($quote['status'] === 'converted') {
                json_response(['ok' => false, 'message' => 'That quotation has already been converted.'], 409);
            }
            // Only an accepted quotation becomes an invoice. Marking it accepted
            // is one click, and it is what makes the audit trail mean something:
            // every invoice traces back to a quotation the customer said yes to.
            if ($quote['status'] !== 'accepted') {
                json_response(['ok' => false, 'message' => sprintf(
                    'Only an accepted quotation can be invoiced. %s is currently %s — mark it accepted first.',
                    $quote['quote_no'], $quote['status']
                )], 422);
            }

            $quoteLines = quote_items($conn, $quoteId);
            if (!$quoteLines) {
                json_response(['ok' => false, 'message' => 'That quotation has no line items to invoice.'], 422);
            }

            // Copy the lines across as they stand. document_clean_lines() is
            // not involved: these figures were already validated and stored
            // when the quotation was saved, and re-deriving them could only
            // introduce a difference between the two documents.
            $lines = array_map(fn($l) => [
                'item_id'     => $l['item_id'] !== null ? (int) $l['item_id'] : null,
                'description' => $l['description'],
                'quantity'    => (float) $l['quantity'],
                'unit_price'  => (float) $l['unit_price'],
                'discount'    => (float) $l['discount'],
                'line_total'  => (float) $l['line_total'],
            ], $quoteLines);

            // The invoice inherits the quotation's figures wholesale — rate
            // included. The customer accepted THAT total; today's tax setting
            // is irrelevant to a price already agreed.
            $rate     = (float) $quote['tax_rate'];
            $subtotal = (float) $quote['subtotal'];
            $tax      = (float) $quote['tax_amount'];
            $discount = (float) $quote['discount'];
            $total    = (float) $quote['total'];

            $me       = auth_id();
            $dueDays  = (int) setting($conn, 'invoice_due_days', 0);
            $today    = date('Y-m-d');
            $dueDate  = $dueDays > 0 ? date('Y-m-d', strtotime('+' . $dueDays . ' days')) : null;

            $sql = 'INSERT INTO invoices
                        (invoice_no, customer_id, quotation_id, invoice_date, due_date, status,
                         subtotal, tax_rate, tax_amount, discount, total, amount_paid, notes, created_by)
                    VALUES (?, ?, ?, ?, ?, \'unpaid\', ?, ?, ?, ?, ?, 0.00, ?, ?)';

            $newId = 0;
            for ($attempt = 0; $attempt < 2; $attempt++) {
                mysqli_begin_transaction($conn);
                try {
                    $invoiceNo = invoice_next_number($conn);
                    $stmt = mysqli_prepare($conn, $sql);
                    mysqli_stmt_bind_param($stmt, 'siissdddddsi',
                        $invoiceNo, $quote['customer_id'], $quoteId, $today, $dueDate,
                        $subtotal, $rate, $tax, $discount, $total, $quote['notes'], $me);
                    mysqli_stmt_execute($stmt);

                    $newId = (int) mysqli_insert_id($conn);
                    invoice_save_lines($conn, $newId, $lines);

                    // The quotation is settled — it stops being editable and
                    // drops out of the open pipeline.
                    $stmt = mysqli_prepare($conn, "UPDATE quotations SET status = 'converted' WHERE id = ?");
                    mysqli_stmt_bind_param($stmt, 'i', $quoteId);
                    mysqli_stmt_execute($stmt);

                    mysqli_commit($conn);
                    break;
                } catch (mysqli_sql_exception $e) {
                    mysqli_rollback($conn);
                    if ($attempt === 1 || !str_contains($e->getMessage(), 'uq_invoice_no')) {
                        json_response(['ok' => false, 'message' => 'Could not convert the quotation. Please try again.'], 500);
                    }
                }
            }

            audit_log($conn, sprintf('Converted quotation %s to invoice %s (%s)',
                $quote['quote_no'], $invoiceNo, money($total)), [
                'permission' => 'quotes.convert', 'entity' => 'invoice', 'entity_id' => $newId,
            ]);

            json_response([
                'ok'       => true,
                'message'  => $quote['quote_no'] . ' converted to invoice ' . $invoiceNo . '.',
                'redirect' => url('invoices', 'view', $newId),
            ]);
            break;

        case 'delete':
            guard('invoices.delete');

            $id      = (int) input('id');
            $invoice = $id ? invoice_find($conn, $id) : null;
            if (!$invoice) {
                json_response(['ok' => false, 'message' => 'Invoice not found.'], 404);
            }

            // fk_payment_invoice is ON DELETE CASCADE, so deleting an invoice
            // would silently take its receipts with it. Money that has been
            // received has to be reversed deliberately, on the payment.
            $payments = invoice_payment_count($conn, $id);
            if ($payments > 0 || (float) $invoice['amount_paid'] > 0) {
                json_response(['ok' => false, 'message' => sprintf(
                    'This invoice has %s recorded against it. Reverse the payment%s before deleting it.',
                    money((float) $invoice['amount_paid']), $payments === 1 ? '' : 's'
                )], 409);
            }

            mysqli_begin_transaction($conn);
            try {
                // The lines go with it (fk_iitems_invoice is ON DELETE CASCADE).
                $stmt = mysqli_prepare($conn, 'DELETE FROM invoices WHERE id = ?');
                mysqli_stmt_bind_param($stmt, 'i', $id);
                mysqli_stmt_execute($stmt);

                // Deleting the invoice raised from a quotation releases that
                // quotation: left as 'converted' it would point at nothing and
                // could never be invoiced or edited again.
                if ($invoice['quotation_id']) {
                    $qid  = (int) $invoice['quotation_id'];
                    $stmt = mysqli_prepare($conn,
                        "UPDATE quotations SET status = 'accepted' WHERE id = ? AND status = 'converted'");
                    mysqli_stmt_bind_param($stmt, 'i', $qid);
                    mysqli_stmt_execute($stmt);
                }

                mysqli_commit($conn);
            } catch (mysqli_sql_exception $e) {
                mysqli_rollback($conn);
                json_response(['ok' => false, 'message' => 'Could not delete the invoice. Please try again.'], 500);
            }

            audit_log($conn, 'Deleted invoice ' . $invoice['invoice_no'], [
                'permission' => 'invoices.delete', 'entity' => 'invoice', 'entity_id' => $id,
            ]);

            json_response([
                'ok'       => true,
                'message'  => 'Invoice ' . $invoice['invoice_no'] . ' deleted.'
                            . ($invoice['quotation_id'] ? ' The quotation it came from is open again.' : ''),
                'redirect' => url('invoices'),
            ]);
            break;

        default:
            json_response(['ok' => false, 'message' => 'Unknown action.'], 400);
    }
}
