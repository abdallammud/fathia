<?php
/**
 * Quotation module — backend.
 * ---------------------------------------------------------------------------
 * The first document-style module: a quotation is a header (customer, dates,
 * tax, discount) plus many `quotation_items` lines. Two responsibilities, the
 * same shape as includes/customer.php:
 *   1. Data-access functions used by the quote pages.
 *   2. An action router (POST) that create/update/delete quotes and change
 *      their status, returning JSON for the AJAX form.
 *
 * TOTALS ARE ALWAYS RECOMPUTED HERE from the posted lines (document_totals()).
 * The figures the form shows while you type are a convenience; whatever the
 * browser posts as a total is ignored.
 *
 * The line arithmetic, the line cleaning and the document numbering are NOT in
 * this file: they are identical for an invoice, so they live in
 * includes/document.php and both modules call them. What stays here is what is
 * particular to a quotation — its manual status flow and its validity date.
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

/**
 * Statuses a quotation can hold, and the moves allowed out of each.
 *
 * accepted -> sent is the REOPEN move: it withdraws an acceptance, which is the
 * only way an accepted quotation becomes editable again (see quote_lock()). It
 * is phrased as such on the button and logged as such — a quotation quietly
 * slipping back to editable is exactly what the lock exists to prevent.
 */
function quote_statuses(): array
{
    return [
        'draft'     => ['sent', 'accepted', 'declined'],
        'sent'      => ['accepted', 'declined', 'draft'],
        'accepted'  => ['declined', 'sent'],   // 'sent' = reopen
        'declined'  => ['draft', 'sent'],
        'converted' => [],   // an invoice exists — the quote is settled
    ];
}

/**
 * What may still be DONE to a quotation, given where it stands.
 * ---------------------------------------------------------------------------
 * The one place this rule lives, the way invoice_status() is the one place the
 * invoice status rule lives. Three callers, so that the screen, the form page
 * and the action router can never drift apart:
 *
 *   quotes/quotePage.php  hides the row's Edit icon
 *   quotes/quoteForm.php  refuses to open the editor, with the reason
 *   quotes/quoteShow.php  hides Edit and prints the reason
 *   includes/quote.php    the update/delete actions, which are the real check
 *
 * EDITABLE ONLY IN draft AND sent. Once a customer has said yes or no, the
 * document they were shown stops being something anyone can quietly rewrite:
 * an accepted quotation has to be reopened first (withdrawing the acceptance,
 * which is audited), and a declined one moved back to draft.
 *
 * $invoice — the invoice raised from this quotation, from invoice_for_quote(),
 * when the caller has it. It is what makes the reason specific, and it catches
 * a row whose status drifted away from 'converted' at some point in the past.
 * Callers that have no cheap way to look it up (the list page, a row at a time)
 * pass nothing and fall back to the status, which the backend re-checks anyway.
 */
function quote_lock(array $quote, ?array $invoice = null): array
{
    $status = (string) $quote['status'];

    if ($invoice || $status === 'converted') {
        $as = $invoice ? ' as ' . $invoice['invoice_no'] : '';
        return [
            'editable'  => false,
            'deletable' => false,
            'reason'    => 'This quotation has been invoiced' . $as
                         . ' — correct the invoice instead, or delete it to open this quotation again.',
        ];
    }

    if ($status === 'accepted') {
        return [
            'editable'  => false,
            'deletable' => true,
            'reason'    => 'This quotation has been accepted by the customer. Reopen it to make changes.',
        ];
    }

    if ($status === 'declined') {
        return [
            'editable'  => false,
            'deletable' => true,
            'reason'    => 'This quotation was declined. Move it back to draft to make changes.',
        ];
    }

    return ['editable' => true, 'deletable' => true, 'reason' => ''];
}

/* =========================================================================
 * Data access
 * ====================================================================== */

/** Fetch a single quotation (with customer details), or null. */
function quote_find(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn,
        'SELECT q.*, c.name AS customer_name, c.company AS customer_company,
                c.email AS customer_email, c.phone AS customer_phone,
                c.address AS customer_address, c.city AS customer_city
           FROM quotations q
           JOIN customers c ON c.id = q.customer_id
          WHERE q.id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return $row ?: null;
}

/**
 * The line items of a quotation, in insertion order.
 *
 * `unit` ("each", "Hour", …) is NOT stored on the line — it belongs to the
 * catalogue item, so it is joined in for display next to the quantity. A custom
 * line has no item_id and therefore no unit, which comes back as null.
 */
function quote_items(mysqli $conn, int $quoteId): array
{
    $stmt = mysqli_prepare($conn,
        'SELECT qi.*, i.unit
           FROM quotation_items qi
           LEFT JOIN items i ON i.id = qi.item_id
          WHERE qi.quotation_id = ?
          ORDER BY qi.id ASC');
    mysqli_stmt_bind_param($stmt, 'i', $quoteId);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

/**
 * List quotations with optional search + status + date-range filters.
 * Returns [rows, total] for simple pagination.
 */
function quote_list(mysqli $conn, string $search = '', string $status = '', string $from = '', string $to = '', int $limit = 25, int $offset = 0): array
{
    $where = [];
    $types = '';
    $args  = [];

    if ($search !== '') {
        $where[] = '(q.quote_no LIKE ? OR c.name LIKE ? OR c.company LIKE ?)';
        $like = '%' . $search . '%';
        array_push($args, $like, $like, $like);
        $types .= 'sss';
    }
    if ($status !== '') {
        $where[] = 'q.status = ?';
        $args[] = $status;
        $types .= 's';
    }
    if ($from !== '') {
        $where[] = 'q.quote_date >= ?';
        $args[] = $from;
        $types .= 's';
    }
    if ($to !== '') {
        $where[] = 'q.quote_date <= ?';
        $args[] = $to;
        $types .= 's';
    }
    $clause = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    // Total count
    $countSql = "SELECT COUNT(*) AS c FROM quotations q JOIN customers c ON c.id = q.customer_id $clause";
    $stmt = mysqli_prepare($conn, $countSql);
    if ($types) mysqli_stmt_bind_param($stmt, $types, ...$args);
    mysqli_stmt_execute($stmt);
    $total = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['c'];

    // Page of rows
    $sql = "SELECT q.*, c.name AS customer_name, c.company AS customer_company
              FROM quotations q JOIN customers c ON c.id = q.customer_id
              $clause ORDER BY q.quote_date DESC, q.id DESC LIMIT ? OFFSET ?";
    $stmt = mysqli_prepare($conn, $sql);
    $pTypes = $types . 'ii';
    $pArgs  = array_merge($args, [$limit, $offset]);
    mysqli_stmt_bind_param($stmt, $pTypes, ...$pArgs);
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

    return [$rows, $total];
}

/**
 * The invoice raised from a quotation, if there is one. Used to stop a second
 * conversion, to link the two documents on screen, and — with quote_lock() —
 * to seal a quotation that has already been billed.
 *
 * It reads the `invoices` table from the quotation module on purpose: the
 * question it answers is a QUOTATION's ("have I been invoiced?"), and quote.php
 * is the lower of the two modules — includes/invoice.php requires this file, so
 * the dependency cannot run the other way without a circular include.
 */
function invoice_for_quote(mysqli $conn, int $quoteId): ?array
{
    $stmt = mysqli_prepare($conn,
        'SELECT id, invoice_no FROM invoices WHERE quotation_id = ? ORDER BY id ASC LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $quoteId);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
}

/**
 * Next quotation number, e.g. QUO-2026-0001. Restarts each year;
 * `uq_quote_no` is the real guarantee — see the retry in the create action.
 */
function quote_next_number(mysqli $conn): string
{
    return document_next_number($conn, 'quotations', 'quote_no',
        (string) setting($conn, 'quote_prefix', 'QUO'));
}

/**
 * Validate a quotation header + its lines. Returns array of field => error.
 *
 * $requireActiveCustomer is passed on CREATE only. customer_options() already
 * offers active customers alone, so this is the backstop for a crafted POST —
 * and, deliberately, it is not applied on update: suspending a customer must
 * not strand the quotations already raised for them.
 */
function quote_validate(mysqli $conn, array $data, array $lines, bool $requireActiveCustomer = false): array
{
    $errors = [];

    if (!$data['customer_id']) {
        $errors['customer_id'] = 'Choose a customer.';
    } elseif (!($customer = customer_find($conn, (int) $data['customer_id']))) {
        $errors['customer_id'] = 'That customer no longer exists.';
    } elseif ($requireActiveCustomer && $customer['status'] !== 'active') {
        $errors['customer_id'] = 'That customer is suspended. Reactivate them before quoting.';
    }

    if ($data['quote_date'] === '' || !strtotime($data['quote_date'])) {
        $errors['quote_date'] = 'Enter a valid quotation date.';
    }
    if ($data['valid_until'] !== '' && !strtotime($data['valid_until'])) {
        $errors['valid_until'] = 'Enter a valid date, or leave it blank.';
    }
    if ($data['valid_until'] !== '' && $data['quote_date'] !== ''
        && strtotime($data['valid_until']) < strtotime($data['quote_date'])) {
        $errors['valid_until'] = 'Valid-until cannot be before the quotation date.';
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

/** Replace a quotation's line items wholesale. Caller owns the transaction. */
function quote_save_lines(mysqli $conn, int $quoteId, array $lines): void
{
    $stmt = mysqli_prepare($conn, 'DELETE FROM quotation_items WHERE quotation_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $quoteId);
    mysqli_stmt_execute($stmt);

    $stmt = mysqli_prepare($conn,
        'INSERT INTO quotation_items (quotation_id, item_id, description, quantity, unit_price, discount, line_total)
         VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach ($lines as $l) {
        mysqli_stmt_bind_param($stmt, 'iisdddd',
            $quoteId, $l['item_id'], $l['description'],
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

    // NOTE: tax_rate is deliberately absent. It is not a form field — it is
    // read from the `tax_rate` setting, so a posted value is ignored outright.
    $data = [
        'customer_id' => (int) input('customer_id'),
        'quote_date'  => input('quote_date'),
        'valid_until' => input('valid_until'),
        'discount'    => input('discount'),
        'notes'       => input('notes'),
    ];

    // input() casts to string, so the line array is read straight from $_POST
    // (same as permissions[] in includes/role.php).
    $lines = document_clean_lines((array) ($_POST['lines'] ?? []));

    switch ($action) {

        case 'create':
            guard('quotes.create');

            $errors = quote_validate($conn, $data, $lines, true);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            // A new quotation is taxed at whatever the setting says today.
            $rate = (float) setting($conn, 'tax_rate', 0);

            [$subtotal, $tax, $total, $discount] =
                document_totals($lines, $rate, (float) $data['discount']);

            $me        = auth_id();
            $quoteDate = iso_date($data['quote_date']);
            $validTo   = iso_date($data['valid_until']);

            // New quotations always start as a draft — status is not on the
            // create form. Moving it on is a separate, permissioned action.
            $sql = 'INSERT INTO quotations
                        (quote_no, customer_id, quote_date, valid_until, status,
                         subtotal, tax_rate, tax_amount, discount, total, notes, created_by)
                    VALUES (?, ?, ?, ?, \'draft\', ?, ?, ?, ?, ?, ?, ?)';

            // quote_no is derived from a MAX(); under a concurrent create the
            // unique key is what actually settles it, so retry once.
            $newId = 0;
            for ($attempt = 0; $attempt < 2; $attempt++) {
                mysqli_begin_transaction($conn);
                try {
                    $quoteNo = quote_next_number($conn);
                    $stmt = mysqli_prepare($conn, $sql);
                    mysqli_stmt_bind_param($stmt, 'sissdddddsi',
                        $quoteNo, $data['customer_id'], $quoteDate, $validTo,
                        $subtotal, $rate, $tax, $discount, $total, $data['notes'], $me);
                    mysqli_stmt_execute($stmt);

                    $newId = (int) mysqli_insert_id($conn);
                    quote_save_lines($conn, $newId, $lines);
                    mysqli_commit($conn);
                    break;
                } catch (mysqli_sql_exception $e) {
                    mysqli_rollback($conn);
                    if ($attempt === 1 || !str_contains($e->getMessage(), 'uq_quote_no')) {
                        json_response(['ok' => false, 'message' => 'Could not save the quotation. Please try again.'], 500);
                    }
                }
            }

            audit_log($conn, sprintf('Created quotation %s (%d lines, %s)', $quoteNo, count($lines), money($total)), [
                'permission' => 'quotes.create', 'entity' => 'quotation', 'entity_id' => $newId,
            ]);

            json_response([
                'ok'       => true,
                'message'  => 'Quotation ' . $quoteNo . ' created.',
                'redirect' => url('quotes', 'view', $newId),
            ]);
            break;

        case 'update':
            guard('quotes.update');

            $id    = (int) input('id');
            $quote = $id ? quote_find($conn, $id) : null;
            if (!$quote) {
                json_response(['ok' => false, 'message' => 'Quotation not found.'], 404);
            }
            // The real check. quoteForm.php refuses to open the editor for a
            // locked quotation, but that is courtesy — this is what a POST
            // aimed straight at this file runs into.
            $lock = quote_lock($quote, invoice_for_quote($conn, $id));
            if (!$lock['editable']) {
                json_response(['ok' => false, 'message' => $lock['reason']], 409);
            }

            $errors = quote_validate($conn, $data, $lines);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            // An existing quotation keeps the rate it was raised at. Changing
            // the setting must not silently reprice a document already quoted
            // to a customer — see the note in quoteForm.php.
            $rate = (float) $quote['tax_rate'];

            [$subtotal, $tax, $total, $discount] =
                document_totals($lines, $rate, (float) $data['discount']);

            $quoteDate = iso_date($data['quote_date']);
            $validTo   = iso_date($data['valid_until']);

            mysqli_begin_transaction($conn);
            try {
                $stmt = mysqli_prepare($conn,
                    'UPDATE quotations SET customer_id=?, quote_date=?, valid_until=?,
                            subtotal=?, tax_rate=?, tax_amount=?, discount=?, total=?, notes=?
                      WHERE id=?');
                mysqli_stmt_bind_param($stmt, 'issdddddsi',
                    $data['customer_id'], $quoteDate, $validTo,
                    $subtotal, $rate, $tax, $discount, $total, $data['notes'], $id);
                mysqli_stmt_execute($stmt);

                quote_save_lines($conn, $id, $lines);
                mysqli_commit($conn);
            } catch (mysqli_sql_exception $e) {
                mysqli_rollback($conn);
                json_response(['ok' => false, 'message' => 'Could not save the quotation. Please try again.'], 500);
            }

            audit_log($conn, sprintf('Updated quotation %s (%d lines, %s)', $quote['quote_no'], count($lines), money($total)), [
                'permission' => 'quotes.update', 'entity' => 'quotation', 'entity_id' => $id,
            ]);

            json_response([
                'ok'       => true,
                'message'  => 'Quotation ' . $quote['quote_no'] . ' saved.',
                'redirect' => url('quotes', 'view', $id),
            ]);
            break;

        case 'change_status':
            guard('quotes.change_status');

            $id    = (int) input('id');
            $quote = $id ? quote_find($conn, $id) : null;
            if (!$quote) {
                json_response(['ok' => false, 'message' => 'Quotation not found.'], 404);
            }

            // An invoiced quotation is settled, whatever its status column says.
            // 'converted' has no moves out of it, so the map alone covers the
            // normal case; this catches a row whose status drifted and closes
            // the back door of walking it to draft and editing it.
            $existing = invoice_for_quote($conn, $id);
            if ($existing) {
                json_response(['ok' => false, 'message' =>
                    'This quotation has been invoiced as ' . $existing['invoice_no']
                    . ' — its status can no longer be changed.'], 409);
            }

            $to      = input('status');
            $allowed = quote_statuses()[$quote['status']] ?? [];
            if (!in_array($to, $allowed, true)) {
                json_response(['ok' => false, 'message' => 'Cannot change a quotation from ' . $quote['status'] . ' to ' . $to . '.'], 422);
            }

            $stmt = mysqli_prepare($conn, 'UPDATE quotations SET status = ? WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'si', $to, $id);
            mysqli_stmt_execute($stmt);

            // accepted -> sent is the one move that UNLOCKS a document: it takes
            // back an acceptance so the quotation can be edited again. The log
            // has to say that, not "marked as sent" — it is the entry someone
            // will be looking for when the figures turn out to have moved after
            // the customer agreed them.
            $reopened = $quote['status'] === 'accepted' && $to === 'sent';

            audit_log($conn, $reopened
                ? sprintf('Reopened quotation %s (acceptance withdrawn)', $quote['quote_no'])
                : sprintf('Marked quotation %s as %s', $quote['quote_no'], $to), [
                'permission' => 'quotes.change_status', 'entity' => 'quotation', 'entity_id' => $id,
            ]);

            json_response(['ok' => true, 'message' => $reopened
                ? 'Quotation ' . $quote['quote_no'] . ' reopened — the acceptance has been withdrawn.'
                : 'Quotation marked ' . $to . '.']);
            break;

        case 'delete':
            guard('quotes.delete');

            $id    = (int) input('id');
            $quote = $id ? quote_find($conn, $id) : null;
            if (!$quote) {
                json_response(['ok' => false, 'message' => 'Quotation not found.'], 404);
            }

            // An invoiced quotation cannot be deleted. This check is the one
            // that does the work: fk_invoice_quote WAS `ON DELETE SET NULL`, so
            // the delete below happily succeeded and quietly cut the invoice
            // loose from the quotation it came from — the invoice survived with
            // quotation_id = NULL and no trace of where its figures came from.
            // The 2026_08_08_document_locks migration makes that FK RESTRICT so
            // the database refuses it too; the catch is the backstop for a
            // database that has not had the migration run against it yet.
            $existing = invoice_for_quote($conn, $id);
            if ($existing) {
                json_response(['ok' => false, 'message' =>
                    'This quotation has been invoiced as ' . $existing['invoice_no']
                    . ' and cannot be deleted. Delete the invoice first if it was raised in error.'], 409);
            }

            // The lines go with it (fk_qitems_quote is ON DELETE CASCADE).
            $stmt = mysqli_prepare($conn, 'DELETE FROM quotations WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'i', $id);
            try {
                mysqli_stmt_execute($stmt);
                audit_log($conn, 'Deleted quotation ' . $quote['quote_no'], [
                    'permission' => 'quotes.delete', 'entity' => 'quotation', 'entity_id' => $id,
                ]);
                json_response(['ok' => true, 'message' => 'Quotation deleted.', 'redirect' => url('quotes')]);
            } catch (mysqli_sql_exception $e) {
                json_response(['ok' => false, 'message' => 'This quotation has an invoice raised against it and cannot be deleted.'], 409);
            }
            break;

        default:
            json_response(['ok' => false, 'message' => 'Unknown action.'], 400);
    }
}
