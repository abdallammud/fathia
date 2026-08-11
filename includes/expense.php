<?php
/**
 * Expense module — backend.
 * ---------------------------------------------------------------------------
 * Money going OUT. The mirror of includes/payment.php, and the differences
 * between the two are the whole design:
 *
 *   1. AN EXPENSE ANSWERS TO NOBODY. A payment settles an invoice, which
 *      belongs to a customer; an expense settles nothing. Rent, internet,
 *      electricity, fuel, a crate of water for the crew — none of it has a
 *      customer behind it, so there is no customer_id on this table and no
 *      picker for one on the form. Nothing here touches an invoice's figures
 *      either, which is why this file carries no equivalent of
 *      payment_sync_invoice() and needs no transaction around a plain insert.
 *
 *   2. WHO WAS PAID IS TYPED, NOT CHOSEN. `payee` is free text. The landlord,
 *      the power company and the boda rider are not customers and never will
 *      be, and making somebody create a customer record before they can log a
 *      500 fuel receipt is how expense registers end up empty. It is the one
 *      field on the form with no list behind it, and that is deliberate.
 *
 *   3. WHAT IT WAS FOR IS CHOSEN, NOT TYPED. `account_id` points at an expense
 *      account — Rent, Internet, Electricity, Transport — maintained on the
 *      Expense accounts tab of /settings (includes/expenseAccount.php). Typed
 *      reasons would give "Electricty", "electricity bill" and "Power" as three
 *      lines of the profit & loss report; a list gives one. This is the field
 *      every report groups by, so it is required.
 *
 * How the money left (`method_id`) comes from the same managed list the
 * payments side uses — see includes/paymentMethod.php.
 *
 * The voucher number (EXP-2026-0001) comes from the shared numbering rule in
 * includes/document.php — see the note there.
 *
 * The router only runs when this file is requested directly with ?action=…
 * When merely required by a page, only the functions are defined.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utilities.php';
// document_next_number(). Nothing else from that file applies: an expense is a
// single figure, not a header with taxed lines under it.
require_once __DIR__ . '/document.php';
// What it was for, and how it left.
require_once __DIR__ . '/expenseAccount.php';
require_once __DIR__ . '/paymentMethod.php';

/* =========================================================================
 * Data access
 * ====================================================================== */

/** Fetch a single expense with its account and method, or null. */
function expense_find(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn,
        'SELECT x.*,
                a.name AS account_name, a.code AS account_code, a.status AS account_status,
                m.name AS method_name, m.status AS method_status,
                u.name AS created_by_name
           FROM expenses x
           LEFT JOIN expense_accounts a ON a.id = x.account_id
           JOIN payment_methods m ON m.id = x.method_id
           LEFT JOIN users u ON u.id = x.created_by
          WHERE x.id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
}

/**
 * List expenses with optional search + account + method + date-range filters,
 * plus the money strip above the table.
 *
 * Returns [rows, total, spent] where `spent` is the sum over the whole filtered
 * set, not just the page on screen — the figure the register is opened for is
 * "what did we spend on this in March", and a per-page total would answer a
 * different question.
 *
 * The account join is LEFT: `account_id` is nullable at the database level (see
 * the note in schema.sql) even though the app always writes one, and an expense
 * must never vanish from the register because of a gap in its classification.
 */
function expense_list(mysqli $conn, string $search = '', int $accountId = 0, int $methodId = 0, string $from = '', string $to = '', int $limit = 50, int $offset = 0): array
{
    $where = [];
    $types = '';
    $args  = [];

    if ($search !== '') {
        $where[] = '(x.expense_no LIKE ? OR x.description LIKE ? OR x.payee LIKE ? OR x.reference LIKE ?)';
        $like = '%' . $search . '%';
        array_push($args, $like, $like, $like, $like);
        $types .= 'ssss';
    }
    if ($accountId > 0) {
        $where[] = 'x.account_id = ?';
        $args[] = $accountId;
        $types .= 'i';
    }
    if ($methodId > 0) {
        $where[] = 'x.method_id = ?';
        $args[] = $methodId;
        $types .= 'i';
    }
    if ($from !== '') {
        $where[] = 'x.expense_date >= ?';
        $args[] = $from;
        $types .= 's';
    }
    if ($to !== '') {
        $where[] = 'x.expense_date <= ?';
        $args[] = $to;
        $types .= 's';
    }
    $clause = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $stmt = mysqli_prepare($conn,
        "SELECT COUNT(*) AS c, COALESCE(SUM(x.amount), 0) AS spent FROM expenses x $clause");
    if ($types) mysqli_stmt_bind_param($stmt, $types, ...$args);
    mysqli_stmt_execute($stmt);
    $agg = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    $sql = "SELECT x.*,
                   a.name AS account_name, a.code AS account_code,
                   m.name AS method_name
              FROM expenses x
              LEFT JOIN expense_accounts a ON a.id = x.account_id
              JOIN payment_methods m ON m.id = x.method_id
              $clause
             ORDER BY x.expense_date DESC, x.id DESC LIMIT ? OFFSET ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types . 'ii', ...array_merge($args, [$limit, $offset]));
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

    return [$rows, (int) $agg['c'], (float) $agg['spent']];
}

/**
 * What was spent per account over a date range, biggest first — the shape the
 * profit & loss and expenses reports need, and the breakdown under the
 * register. Accounts with nothing against them are left out: a report of what
 * was spent should not be mostly zeros.
 */
function expense_totals_by_account(mysqli $conn, string $from = '', string $to = ''): array
{
    $where = [];
    $types = '';
    $args  = [];

    if ($from !== '') { $where[] = 'x.expense_date >= ?'; $args[] = $from; $types .= 's'; }
    if ($to   !== '') { $where[] = 'x.expense_date <= ?'; $args[] = $to;   $types .= 's'; }
    $clause = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $stmt = mysqli_prepare($conn,
        "SELECT a.id, a.code, a.name,
                COUNT(x.id) AS expense_count, COALESCE(SUM(x.amount), 0) AS total
           FROM expenses x
           LEFT JOIN expense_accounts a ON a.id = x.account_id
           $clause
          GROUP BY a.id, a.code, a.name
          ORDER BY total DESC");
    if ($types) mysqli_stmt_bind_param($stmt, $types, ...$args);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

/**
 * Next voucher number, e.g. EXP-2026-0001. Restarts each year;
 * `uq_expense_no` is the real guarantee — see the retry in the create action.
 */
function expense_next_number(mysqli $conn): string
{
    return document_next_number($conn, 'expenses', 'expense_no',
        (string) setting($conn, 'expense_prefix', 'EXP'));
}

/* =========================================================================
 * The rules
 * ====================================================================== */

/**
 * Validate an incoming expense. Returns [field => error].
 *
 * $existing is the row being edited, or null on create. It is what lets a
 * correction keep an account or a method that has since been retired: the
 * classification an expense was filed under is a fact about the past, and
 * opening an old voucher to fix a typo must not quietly re-file it.
 */
function expense_validate(mysqli $conn, array $data, ?array $existing = null): array
{
    $errors = [];

    $account = $data['account_id'] ? expense_account_find($conn, (int) $data['account_id']) : null;
    if (!$data['account_id']) {
        $errors['account_id'] = 'Choose what this expense was for.';
    } elseif (!$account) {
        $errors['account_id'] = 'That expense account no longer exists.';
    } elseif ($account['status'] !== 'active'
              && (int) ($existing['account_id'] ?? 0) !== (int) $account['id']) {
        $errors['account_id'] = sprintf('%s is no longer in use. Pick another account.', $account['name']);
    }

    if ($data['expense_date'] === '' || !strtotime($data['expense_date'])) {
        $errors['expense_date'] = 'Enter a valid expense date.';
    } elseif (strtotime(iso_date($data['expense_date'])) > strtotime(date('Y-m-d'))) {
        // A voucher records money that HAS gone out. Dating one forward would
        // put the cost in a period it has not been paid in — that is a
        // commitment, and this register does not hold those.
        $errors['expense_date'] = 'An expense cannot be dated in the future.';
    }

    if ($data['description'] === '') {
        $errors['description'] = 'Say what this expense was.';
    } elseif (mb_strlen($data['description']) > 255) {
        $errors['description'] = 'Keep the description under 255 characters.';
    }

    if ($data['amount'] === '' || !is_numeric($data['amount'])) {
        $errors['amount'] = 'Enter the amount spent.';
    } elseif ((float) $data['amount'] <= 0) {
        // There is no ceiling to check against, unlike a payment: nothing caps
        // what a business can spend. Zero and below are simply not expenses.
        $errors['amount'] = 'The amount must be more than zero.';
    }

    // The method must exist, and must be one still on offer — unless the
    // expense is already recorded against it. Same rule, same reason, as
    // payment_validate().
    $method = $data['method_id'] ? payment_method_find($conn, (int) $data['method_id']) : null;
    if (!$method) {
        $errors['method_id'] = 'Choose how it was paid.';
    } elseif ($method['status'] !== 'active'
              && (int) ($existing['method_id'] ?? 0) !== (int) $method['id']) {
        $errors['method_id'] = sprintf('%s is no longer in use. Pick another method.', $method['name']);
    }

    // `payee` is optional on purpose: a bank charge is paid to nobody in
    // particular, and refusing the record over it would only teach people to
    // type "-".
    if (mb_strlen($data['payee']) > 160) {
        $errors['payee'] = 'Keep the name under 160 characters.';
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

    if (!csrf_verify(input('csrf'))) {
        json_response(['ok' => false, 'message' => 'Your session expired. Please refresh and try again.'], 419);
    }

    // expense_no is not here: it is issued once, on create, and never changes.
    $data = [
        'account_id'   => (int) input('account_id'),
        'expense_date' => input('expense_date'),
        'description'  => input('description'),
        'amount'       => input('amount'),
        'payee'        => input('payee'),
        'method_id'    => (int) input('method_id'),
        'reference'    => input('reference'),
        'notes'        => input('notes'),
    ];

    switch (input('action')) {

        case 'create':
            guard('expenses.create');

            $errors = expense_validate($conn, $data);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            $account = expense_account_find($conn, $data['account_id']);
            $amount  = round((float) $data['amount'], 2);
            $spentOn = iso_date($data['expense_date']);
            $me      = auth_id();

            $sql = 'INSERT INTO expenses
                        (expense_no, account_id, expense_date, description, amount, payee, method_id, reference, notes, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

            // expense_no is derived from a MAX(); under a concurrent save the
            // unique key is what actually settles it, so retry once.
            $newId     = 0;
            $expenseNo = '';
            for ($attempt = 0; $attempt < 2; $attempt++) {
                try {
                    $expenseNo = expense_next_number($conn);
                    $stmt = mysqli_prepare($conn, $sql);
                    mysqli_stmt_bind_param($stmt, 'sissdsissi',
                        $expenseNo, $data['account_id'], $spentOn, $data['description'],
                        $amount, $data['payee'], $data['method_id'],
                        $data['reference'], $data['notes'], $me);
                    mysqli_stmt_execute($stmt);
                    $newId = (int) mysqli_insert_id($conn);
                    break;
                } catch (mysqli_sql_exception $e) {
                    if ($attempt === 1 || !str_contains($e->getMessage(), 'uq_expense_no')) {
                        json_response(['ok' => false, 'message' => 'Could not record the expense. Please try again.'], 500);
                    }
                }
            }

            audit_log($conn, sprintf('Recorded expense %s of %s for %s%s',
                $expenseNo, money($amount), $account['name'],
                $data['payee'] !== '' ? ' (paid to ' . $data['payee'] . ')' : ''), [
                'permission' => 'expenses.create', 'entity' => 'expense', 'entity_id' => $newId,
            ]);

            json_response([
                'ok'      => true,
                'message' => sprintf('%s recorded against %s.', money($amount), $account['name']),
            ]);
            break;

        case 'update':
            guard('expenses.update');

            $id       = (int) input('id');
            $existing = $id ? expense_find($conn, $id) : null;
            if (!$existing) {
                json_response(['ok' => false, 'message' => 'Expense not found.'], 404);
            }

            $errors = expense_validate($conn, $data, $existing);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            $account = expense_account_find($conn, $data['account_id']);
            $amount  = round((float) $data['amount'], 2);
            $spentOn = iso_date($data['expense_date']);

            $stmt = mysqli_prepare($conn,
                'UPDATE expenses
                    SET account_id = ?, expense_date = ?, description = ?, amount = ?,
                        payee = ?, method_id = ?, reference = ?, notes = ?
                  WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'issdsissi',
                $data['account_id'], $spentOn, $data['description'], $amount,
                $data['payee'], $data['method_id'], $data['reference'], $data['notes'], $id);
            mysqli_stmt_execute($stmt);

            // What changed, in the log entry itself: the two things anyone ever
            // goes back to the activity log to ask about are the figure and the
            // account it was filed under.
            $moved   = (int) $existing['account_id'] !== (int) $data['account_id'];
            $repriced = abs((float) $existing['amount'] - $amount) > 0.001;
            audit_log($conn, sprintf('Updated expense %s — %s for %s%s%s',
                $existing['expense_no'] ?? ('#' . $id), money($amount), $account['name'],
                $moved ? sprintf(' (moved from %s)', $existing['account_name'] ?? 'no account') : '',
                $repriced ? sprintf(' (was %s)', money((float) $existing['amount'])) : ''), [
                'permission' => 'expenses.update', 'entity' => 'expense', 'entity_id' => $id,
            ]);

            json_response(['ok' => true, 'message' => 'Expense updated.']);
            break;

        case 'delete':
            guard('expenses.delete');

            $id       = (int) input('id');
            $existing = $id ? expense_find($conn, $id) : null;
            if (!$existing) {
                json_response(['ok' => false, 'message' => 'Expense not found.'], 404);
            }

            // Nothing downstream depends on an expense — no invoice balance to
            // put right, no status to re-derive — so a delete is just a delete.
            $stmt = mysqli_prepare($conn, 'DELETE FROM expenses WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'i', $id);
            mysqli_stmt_execute($stmt);

            audit_log($conn, sprintf('Deleted expense %s of %s for %s',
                $existing['expense_no'] ?? ('#' . $id), money((float) $existing['amount']),
                $existing['account_name'] ?? 'no account'), [
                'permission' => 'expenses.delete', 'entity' => 'expense', 'entity_id' => $id,
            ]);

            // Deleted from the expense's own screen (expenses/expenseShow.php):
            // the page the browser would reload is the record that just went, so
            // send it back to the register. A flag rather than a URL from the
            // form — nothing user-supplied is ever redirected to.
            $payload = ['ok' => true, 'message' => 'Expense deleted.'];
            if (input('from') === 'show') $payload['redirect'] = url('expenses');

            json_response($payload);
            break;

        default:
            json_response(['ok' => false, 'message' => 'Unknown action.'], 400);
    }
}
