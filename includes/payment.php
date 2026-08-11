<?php
/**
 * Payment module — backend.
 * ---------------------------------------------------------------------------
 * A payment is money received against ONE invoice. It is the smallest record in
 * the system and the only one that moves an invoice's status, so two rules
 * shape this entire file:
 *
 *   1. `invoices.amount_paid` IS A CACHE OF SUM(payments.amount), NOT A RUNNING
 *      TOTAL. Every write here ends in payment_sync_invoice(), which re-reads
 *      the sum from the payments table and stores it, then hands over to
 *      invoice_sync_status() — still the only writer of `invoices.status`.
 *      Nothing in this file ever does `amount_paid = amount_paid + x`.
 *      Recomputing is what makes create, edit, reverse and moving a payment
 *      between invoices all the same operation, and what stops a failed
 *      half-write leaving an invoice permanently disagreeing with its receipts.
 *
 *   2. A PAYMENT CANNOT EXCEED WHAT IS OWED. The amount is checked against the
 *      target invoice's balance — its own amount added back when it is already
 *      recorded there — so `amount_paid` can never climb past `total` and no
 *      invoice can read as over-settled. An overpayment is a real event in a
 *      business, but it is a credit, not a payment, and this module has nowhere
 *      to hold one; refusing it is honest, silently absorbing it is not.
 *
 * The receipt number (PAY-2026-0001) comes from the shared numbering rule in
 * includes/document.php — see the note there.
 *
 * The router only runs when this file is requested directly with ?action=…
 * When merely required by a page, only the functions are defined.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utilities.php';
require_once __DIR__ . '/document.php';
// invoice_find() / invoice_balance() / invoice_sync_status(). The dependency
// runs one way only: invoice.php must never require this file back, which is
// why invoice_payment_count() there counts rows itself.
require_once __DIR__ . '/invoice.php';
// How the money arrived. Used to be an ENUM on this table; it is now a lookup
// the office maintains on the Payment methods tab of /settings, so a payment
// stores `method_id` and every screen joins for the name.
require_once __DIR__ . '/paymentMethod.php';

/* =========================================================================
 * Data access
 * ====================================================================== */

/** Fetch a single payment with its invoice and customer, or null. */
function payment_find(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn,
        'SELECT p.*, i.invoice_no, i.total AS invoice_total, i.amount_paid AS invoice_paid,
                i.status AS invoice_status, i.due_date AS invoice_due_date,
                c.name AS customer_name, c.company AS customer_company,
                c.email AS customer_email, c.phone AS customer_phone,
                c.address AS customer_address, c.city AS customer_city,
                m.name AS method_name, m.status AS method_status,
                u.name AS created_by_name
           FROM payments p
           JOIN invoices  i ON i.id = p.invoice_id
           JOIN customers c ON c.id = p.customer_id
           JOIN payment_methods m ON m.id = p.method_id
           LEFT JOIN users u ON u.id = p.created_by
          WHERE p.id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return $row ?: null;
}

/**
 * List payments with optional search + method + date-range + customer filters,
 * plus the money strip above the table.
 *
 * $methodId filters on the lookup row, not a string, so a method that has since
 * been renamed or retired still matches everything recorded against it — which
 * is the point of the id living on the payment.
 *
 * Returns [rows, total, received] where `received` is the sum over the whole
 * filtered set, not just the page on screen.
 */
function payment_list(mysqli $conn, string $search = '', int $methodId = 0, string $from = '', string $to = '', int $customerId = 0, int $limit = 50, int $offset = 0): array
{
    $where = [];
    $types = '';
    $args  = [];

    if ($search !== '') {
        $where[] = '(p.receipt_no LIKE ? OR i.invoice_no LIKE ? OR p.reference LIKE ? OR c.name LIKE ? OR c.company LIKE ? OR m.name LIKE ?)';
        $like = '%' . $search . '%';
        array_push($args, $like, $like, $like, $like, $like, $like);
        $types .= 'ssssss';
    }
    if ($methodId > 0) {
        $where[] = 'p.method_id = ?';
        $args[] = $methodId;
        $types .= 'i';
    }
    if ($from !== '') {
        $where[] = 'p.payment_date >= ?';
        $args[] = $from;
        $types .= 's';
    }
    if ($to !== '') {
        $where[] = 'p.payment_date <= ?';
        $args[] = $to;
        $types .= 's';
    }
    if ($customerId > 0) {
        $where[] = 'p.customer_id = ?';
        $args[] = $customerId;
        $types .= 'i';
    }
    $clause = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $joins = 'FROM payments p JOIN invoices i ON i.id = p.invoice_id
                              JOIN customers c ON c.id = p.customer_id
                              JOIN payment_methods m ON m.id = p.method_id';

    $stmt = mysqli_prepare($conn,
        "SELECT COUNT(*) AS c, COALESCE(SUM(p.amount), 0) AS received $joins $clause");
    if ($types) mysqli_stmt_bind_param($stmt, $types, ...$args);
    mysqli_stmt_execute($stmt);
    $agg = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    $sql = "SELECT p.*, i.invoice_no, i.total AS invoice_total, i.amount_paid AS invoice_paid,
                   c.name AS customer_name, c.company AS customer_company,
                   m.name AS method_name
              $joins $clause
             ORDER BY p.payment_date DESC, p.id DESC LIMIT ? OFFSET ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types . 'ii', ...array_merge($args, [$limit, $offset]));
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

    return [$rows, (int) $agg['c'], (float) $agg['received']];
}

/**
 * Every payment against one invoice, oldest first — the receipts panel on
 * invoiceShow.php reads as a statement, so it runs forwards in time.
 */
function payments_for_invoice(mysqli $conn, int $invoiceId): array
{
    $stmt = mysqli_prepare($conn,
        'SELECT p.*, m.name AS method_name, u.name AS created_by_name
           FROM payments p
           JOIN payment_methods m ON m.id = p.method_id
           LEFT JOIN users u ON u.id = p.created_by
          WHERE p.invoice_id = ?
          ORDER BY p.payment_date ASC, p.id ASC');
    mysqli_stmt_bind_param($stmt, 'i', $invoiceId);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

/** Latest payments from one customer — for the customer detail screen. */
function payments_for_customer(mysqli $conn, int $customerId, int $limit = 10): array
{
    $stmt = mysqli_prepare($conn,
        'SELECT p.*, i.invoice_no, m.name AS method_name
           FROM payments p
           JOIN invoices i ON i.id = p.invoice_id
           JOIN payment_methods m ON m.id = p.method_id
          WHERE p.customer_id = ?
          ORDER BY p.payment_date DESC, p.id DESC LIMIT ?');
    mysqli_stmt_bind_param($stmt, 'ii', $customerId, $limit);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

/**
 * Next receipt number, e.g. PAY-2026-0001. Restarts each year;
 * `uq_receipt_no` is the real guarantee — see the retry in the create action.
 */
function payment_next_number(mysqli $conn): string
{
    return document_next_number($conn, 'payments', 'receipt_no',
        (string) setting($conn, 'payment_prefix', 'PAY'));
}

/* =========================================================================
 * The rules
 * ====================================================================== */

/**
 * The most that may be recorded against $invoice by this payment: what is still
 * owed, plus whatever this same payment already contributes to that invoice.
 *
 * That second term is the whole reason this is a function. Editing a 500 payment
 * on a fully settled invoice must not be refused for "exceeding a balance of
 * zero" — the 500 already counted is being replaced, not added. It only applies
 * when the payment is already against THIS invoice: moving one to a different
 * invoice contributes nothing there yet, so the plain balance stands.
 */
function payment_allowance(array $invoice, ?array $existing = null): float
{
    $allowance = invoice_balance($invoice);

    if ($existing && (int) $existing['invoice_id'] === (int) $invoice['id']) {
        $allowance += (float) $existing['amount'];
    }

    return round($allowance, 2);
}

/**
 * payment_allowance() again, but reading the invoice under a row lock.
 * MUST be called inside a transaction.
 *
 * The validated check happens before the transaction opens, so two people
 * taking payment on the same invoice in the same second can both be told yes
 * against the same balance and between them overshoot the total — the one thing
 * this module promises cannot happen. SELECT … FOR UPDATE holds the invoice row
 * until the transaction commits, so the second one queues behind the first and
 * reads the balance it actually left behind.
 *
 * Returns the allowance in cents, which is how the callers compare it: the
 * figures are DECIMAL read back as floats, and this is a >= on money.
 */
function payment_locked_allowance_cents(mysqli $conn, int $invoiceId, ?array $existing = null): int
{
    $stmt = mysqli_prepare($conn,
        'SELECT id, total, amount_paid FROM invoices WHERE id = ? FOR UPDATE');
    mysqli_stmt_bind_param($stmt, 'i', $invoiceId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$row) return 0;

    return (int) round(payment_allowance($row, $existing) * 100);
}

/**
 * Re-derive `invoices.amount_paid` from the payments actually recorded, then let
 * invoice_sync_status() re-derive the status from it. THE single point through
 * which this module touches an invoice.
 *
 * Called with the invoice id after every create, update and delete — twice when
 * a payment moves between invoices, once for each side. Idempotent by
 * construction: running it again on an untouched invoice changes nothing, which
 * is what makes it safe to call from anywhere without tracking what was already
 * applied. Returns the new stored total.
 */
function payment_sync_invoice(mysqli $conn, int $invoiceId): float
{
    $stmt = mysqli_prepare($conn,
        'SELECT COALESCE(SUM(amount), 0) AS paid FROM payments WHERE invoice_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $invoiceId);
    mysqli_stmt_execute($stmt);
    $paid = round((float) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['paid'], 2);

    $stmt = mysqli_prepare($conn, 'UPDATE invoices SET amount_paid = ? WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'di', $paid, $invoiceId);
    mysqli_stmt_execute($stmt);

    // The money moved, so the status may have. This is the only writer of it.
    invoice_sync_status($conn, $invoiceId);

    return $paid;
}

/**
 * Validate an incoming payment. Returns array of field => error.
 *
 * $existing is the row being edited, or null on create — it is what
 * payment_allowance() needs to avoid refusing an edit for the money it is
 * itself replacing.
 */
function payment_validate(mysqli $conn, array $data, ?array $existing = null): array
{
    $errors = [];

    $invoice = $data['invoice_id'] ? invoice_find($conn, (int) $data['invoice_id']) : null;
    if (!$data['invoice_id']) {
        $errors['invoice_id'] = 'Choose the invoice this payment settles.';
    } elseif (!$invoice) {
        $errors['invoice_id'] = 'That invoice no longer exists.';
    }

    if ($data['payment_date'] === '' || !strtotime($data['payment_date'])) {
        $errors['payment_date'] = 'Enter a valid payment date.';
    } elseif (strtotime(iso_date($data['payment_date'])) > strtotime(date('Y-m-d'))) {
        // A receipt records money that HAS been received. A future date would
        // put revenue into a period it has not landed in yet.
        $errors['payment_date'] = 'A payment cannot be dated in the future.';
    }

    if ($data['amount'] === '' || !is_numeric($data['amount'])) {
        $errors['amount'] = 'Enter the amount received.';
    } elseif ((float) $data['amount'] <= 0) {
        $errors['amount'] = 'The amount must be more than zero.';
    } elseif ($invoice) {
        // Cents, not floats — the same comparison invoice_status() makes, and
        // for the same reason: paying off an exact balance must not be refused
        // for being a hundredth of a cent over it.
        $allowance = payment_allowance($invoice, $existing);
        if ((int) round((float) $data['amount'] * 100) > (int) round($allowance * 100)) {
            $errors['amount'] = $allowance > 0
                ? sprintf('That is more than the %s outstanding on %s.', money($allowance), $invoice['invoice_no'])
                : sprintf('%s is already settled in full.', $invoice['invoice_no']);
        }
    }

    // The method must exist, and must be one still on offer — unless the
    // payment is already recorded against it, in which case a since-retired
    // method is exactly what a correction should be allowed to keep.
    $method = $data['method_id'] ? payment_method_find($conn, (int) $data['method_id']) : null;
    if (!$method) {
        $errors['method_id'] = 'Choose how the payment was made.';
    } elseif ($method['status'] !== 'active'
              && (int) ($existing['method_id'] ?? 0) !== (int) $method['id']) {
        $errors['method_id'] = sprintf('%s is no longer in use. Pick another method.', $method['name']);
    }

    if (mb_strlen($data['reference']) > 80) {
        $errors['reference'] = 'Keep the reference under 80 characters.';
    }
    if (mb_strlen($data['notes']) > 255) {
        $errors['notes'] = 'Keep the note under 255 characters.';
    }

    return $errors;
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

    // customer_id is NOT here: it is copied from the invoice, never posted, so a
    // receipt can never claim to be from someone other than the invoice's
    // customer. receipt_no is not here either — it is issued once, on create.
    $data = [
        'invoice_id'   => (int) input('invoice_id'),
        'payment_date' => input('payment_date'),
        'amount'       => input('amount'),
        'method_id'    => (int) input('method_id'),
        'reference'    => input('reference'),
        'notes'        => input('notes'),
    ];

    switch ($action) {

        case 'create':
            guard('payments.create');

            $errors = payment_validate($conn, $data);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            $invoice = invoice_find($conn, (int) $data['invoice_id']);
            $method  = payment_method_find($conn, (int) $data['method_id']);
            $amount  = round((float) $data['amount'], 2);
            $paidOn  = iso_date($data['payment_date']);
            $me      = auth_id();
            $customer = (int) $invoice['customer_id'];

            $sql = 'INSERT INTO payments
                        (receipt_no, invoice_id, customer_id, payment_date, amount, method_id, reference, notes, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)';

            // receipt_no is derived from a MAX(); under a concurrent save the
            // unique key is what actually settles it, so retry once.
            $newId = 0;
            for ($attempt = 0; $attempt < 2; $attempt++) {
                mysqli_begin_transaction($conn);
                try {
                    // The balance as it stands with the invoice row held, not as
                    // it stood when the form was validated a moment ago.
                    if ((int) round($amount * 100) > payment_locked_allowance_cents($conn, (int) $data['invoice_id'])) {
                        mysqli_rollback($conn);
                        json_response(['ok' => false, 'errors' => ['amount' => sprintf(
                            'Another payment was recorded against %s while you were typing — only %s is outstanding now.',
                            $invoice['invoice_no'], money(invoice_balance(invoice_find($conn, (int) $data['invoice_id'])))
                        )]], 409);
                    }

                    $receiptNo = payment_next_number($conn);
                    $stmt = mysqli_prepare($conn, $sql);
                    mysqli_stmt_bind_param($stmt, 'siisdissi',
                        $receiptNo, $data['invoice_id'], $customer, $paidOn,
                        $amount, $data['method_id'], $data['reference'], $data['notes'], $me);
                    mysqli_stmt_execute($stmt);

                    $newId = (int) mysqli_insert_id($conn);
                    // Inside the transaction: the invoice's figures and the
                    // receipt that justifies them commit together or not at all.
                    payment_sync_invoice($conn, (int) $data['invoice_id']);
                    mysqli_commit($conn);
                    break;
                } catch (mysqli_sql_exception $e) {
                    mysqli_rollback($conn);
                    if ($attempt === 1 || !str_contains($e->getMessage(), 'uq_receipt_no')) {
                        json_response(['ok' => false, 'message' => 'Could not record the payment. Please try again.'], 500);
                    }
                }
            }

            // Re-read rather than working the balance out from the figures above:
            // the sync just rewrote them, and the message tells the user where the
            // invoice now stands.
            $after   = invoice_find($conn, (int) $data['invoice_id']);
            $balance = invoice_balance($after);

            audit_log($conn, sprintf('Recorded payment %s of %s against %s (%s)',
                $receiptNo, money($amount), $invoice['invoice_no'], $method['name']), [
                'permission' => 'payments.create', 'entity' => 'payment', 'entity_id' => $newId,
            ]);

            json_response([
                'ok'      => true,
                'message' => sprintf('%s received against %s. %s',
                    money($amount), $invoice['invoice_no'],
                    $balance > 0 ? money($balance) . ' still outstanding.' : 'It is now settled in full.'),
            ]);
            break;

        case 'update':
            guard('payments.update');

            $id       = (int) input('id');
            $existing = $id ? payment_find($conn, $id) : null;
            if (!$existing) {
                json_response(['ok' => false, 'message' => 'Payment not found.'], 404);
            }

            $errors = payment_validate($conn, $data, $existing);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            $invoice = invoice_find($conn, (int) $data['invoice_id']);
            $amount  = round((float) $data['amount'], 2);
            $paidOn  = iso_date($data['payment_date']);
            // The customer follows the invoice. A payment moved to another
            // invoice belongs to that invoice's customer, whoever it was before.
            $customer = (int) $invoice['customer_id'];
            $wasOn    = (int) $existing['invoice_id'];

            mysqli_begin_transaction($conn);
            try {
                // As in create: the check that counts is the one taken with the
                // target invoice's row held.
                if ((int) round($amount * 100) > payment_locked_allowance_cents($conn, (int) $data['invoice_id'], $existing)) {
                    mysqli_rollback($conn);
                    json_response(['ok' => false, 'errors' => ['amount' => sprintf(
                        'Another payment was recorded against %s while you were editing — this one can no longer be %s.',
                        $invoice['invoice_no'], money($amount)
                    )]], 409);
                }

                $stmt = mysqli_prepare($conn,
                    'UPDATE payments SET invoice_id=?, customer_id=?, payment_date=?, amount=?,
                            method_id=?, reference=?, notes=? WHERE id=?');
                mysqli_stmt_bind_param($stmt, 'iisdissi',
                    $data['invoice_id'], $customer, $paidOn, $amount,
                    $data['method_id'], $data['reference'], $data['notes'], $id);
                mysqli_stmt_execute($stmt);

                // Both sides when it moved: the invoice it left is owed that
                // money again, and it must not be left carrying a receipt that
                // is no longer against it.
                payment_sync_invoice($conn, (int) $data['invoice_id']);
                if ($wasOn !== (int) $data['invoice_id']) {
                    payment_sync_invoice($conn, $wasOn);
                }
                mysqli_commit($conn);
            } catch (mysqli_sql_exception $e) {
                mysqli_rollback($conn);
                json_response(['ok' => false, 'message' => 'Could not save the payment. Please try again.'], 500);
            }

            $moved = $wasOn !== (int) $data['invoice_id'];
            audit_log($conn, sprintf('Updated payment %s — %s against %s%s',
                $existing['receipt_no'] ?? ('#' . $id), money($amount), $invoice['invoice_no'],
                $moved ? sprintf(' (moved from %s, was %s)', $existing['invoice_no'], money((float) $existing['amount']))
                       : (abs((float) $existing['amount'] - $amount) > 0.001 ? sprintf(' (was %s)', money((float) $existing['amount'])) : '')), [
                'permission' => 'payments.update', 'entity' => 'payment', 'entity_id' => $id,
            ]);

            json_response(['ok' => true, 'message' => 'Payment updated.']);
            break;

        case 'delete':
            guard('payments.delete');

            $id       = (int) input('id');
            $existing = $id ? payment_find($conn, $id) : null;
            if (!$existing) {
                json_response(['ok' => false, 'message' => 'Payment not found.'], 404);
            }

            $invoiceId = (int) $existing['invoice_id'];

            mysqli_begin_transaction($conn);
            try {
                $stmt = mysqli_prepare($conn, 'DELETE FROM payments WHERE id = ?');
                mysqli_stmt_bind_param($stmt, 'i', $id);
                mysqli_stmt_execute($stmt);

                // The invoice is owed that money again — and, if it was settled
                // by this payment, is editable and deletable again with it.
                payment_sync_invoice($conn, $invoiceId);
                mysqli_commit($conn);
            } catch (mysqli_sql_exception $e) {
                mysqli_rollback($conn);
                json_response(['ok' => false, 'message' => 'Could not reverse the payment. Please try again.'], 500);
            }

            $after   = invoice_find($conn, $invoiceId);
            $balance = $after ? invoice_balance($after) : 0.0;

            audit_log($conn, sprintf('Reversed payment %s of %s against %s',
                $existing['receipt_no'] ?? ('#' . $id), money((float) $existing['amount']), $existing['invoice_no']), [
                'permission' => 'payments.delete', 'entity' => 'payment', 'entity_id' => $id,
            ]);

            // Reversed from the payment's own screen (payments/paymentShow.php):
            // the page the browser would reload is the record that just went, so
            // send it back to the register. A flag rather than a URL from the
            // form — nothing user-supplied is ever redirected to.
            $payload = [
                'ok'      => true,
                'message' => sprintf('Payment reversed. %s is owed %s.',
                    $existing['invoice_no'], money($balance)),
            ];
            if (input('from') === 'show') $payload['redirect'] = url('payments');

            json_response($payload);
            break;

        default:
            json_response(['ok' => false, 'message' => 'Unknown action.'], 400);
    }
}
