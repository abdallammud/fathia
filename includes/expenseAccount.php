<?php
/**
 * Expense accounts — backend.
 * ---------------------------------------------------------------------------
 * The chart of accounts spending is booked to: the line an expense lands on in
 * the profit & loss report. Reference data, not business data, which is why the
 * screen sits under Settings (settings/settingAccounts.php) next to the tax
 * rate and the document prefixes rather than inside the expense register.
 *
 * Two rules shape the file:
 *
 *   1. AN ACCOUNT WITH SPENDING AGAINST IT IS NEVER DELETED. It is retired.
 *      Deleting one would take its expenses' only classification with it, and
 *      the money would silently stop appearing in every report that groups by
 *      account. `fk_expense_account` is ON DELETE RESTRICT so the database
 *      refuses it outright; the delete action counts first and explains, rather
 *      than letting the user meet a constraint error. Setting the account
 *      inactive is the answer: it stops being offered on new expenses and every
 *      expense already filed under it stays exactly where it is.
 *
 *   2. THE NAME IS THE IDENTITY. `uq_expacct_name` keeps two accounts from
 *      sharing one, because a picker with "Transport" twice in it is a picker
 *      that will be filled in wrongly. The optional `code` is unique on the
 *      same reasoning, but only when set — most people will never use it.
 *
 * The router only runs when this file is requested directly with ?action=…
 * When merely required by a page, only the functions are defined.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utilities.php';

/* =========================================================================
 * Data access
 * ====================================================================== */

/** Fetch a single account by id, or null. */
function expense_account_find(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM expense_accounts WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
}

/**
 * Every account, with what has actually been booked to each — the count and the
 * total, which is what makes the management screen worth opening: an account
 * nobody has ever used is one to delete, and an account carrying half the year's
 * spending is one to leave alone.
 *
 * Ordered by code when there is one, then by name, so a numbered chart of
 * accounts reads in its own order and an unnumbered one reads alphabetically.
 */
function expense_account_list(mysqli $conn, string $search = '', string $status = ''): array
{
    $where = [];
    $types = '';
    $args  = [];

    if ($search !== '') {
        $where[] = '(a.name LIKE ? OR a.code LIKE ? OR a.description LIKE ?)';
        $like = '%' . $search . '%';
        array_push($args, $like, $like, $like);
        $types .= 'sss';
    }
    if ($status !== '') {
        $where[] = 'a.status = ?';
        $args[] = $status;
        $types .= 's';
    }
    $clause = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $sql = "SELECT a.*,
                   COUNT(x.id)                 AS expense_count,
                   COALESCE(SUM(x.amount), 0)  AS expense_total
              FROM expense_accounts a
              LEFT JOIN expenses x ON x.account_id = a.id
              $clause
             GROUP BY a.id
             ORDER BY (a.code IS NULL OR a.code = ''), a.code ASC, a.name ASC";
    $stmt = mysqli_prepare($conn, $sql);
    if ($types) mysqli_stmt_bind_param($stmt, $types, ...$args);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

/**
 * The accounts offered on the expense form.
 *
 * Active ones, plus whichever accounts the expenses on screen are already
 * booked to — an account retired last month must still appear when an expense
 * filed under it is edited, or saving that expense would quietly move it
 * somewhere else. Same reasoning as invoice_payable_options().
 */
function expense_account_options(mysqli $conn, array $keepIds = []): array
{
    $keep = array_values(array_unique(array_filter(array_map('intval', $keepIds))));

    $sql  = "SELECT id, code, name, status FROM expense_accounts WHERE status = 'active'";
    $args = [];
    $types = '';

    if ($keep) {
        $in   = implode(',', array_fill(0, count($keep), '?'));
        $sql .= " OR id IN ($in)";
        $args  = $keep;
        $types = str_repeat('i', count($keep));
    }
    $sql .= " ORDER BY (code IS NULL OR code = ''), code ASC, name ASC";

    $stmt = mysqli_prepare($conn, $sql);
    if ($types) mysqli_stmt_bind_param($stmt, $types, ...$args);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

/** How many expenses are booked to this account. The delete guard. */
function expense_account_usage(mysqli $conn, int $id): int
{
    $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS c FROM expenses WHERE account_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    return (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['c'];
}

/** An account's label as the register and the picker print it: "5100 · Catering". */
function expense_account_label(?string $code, ?string $name): string
{
    $code = trim((string) $code);
    $name = trim((string) $name);

    if ($name === '') return $code !== '' ? $code : 'Unassigned';
    return $code !== '' ? $code . ' · ' . $name : $name;
}

/* =========================================================================
 * The rules
 * ====================================================================== */

/**
 * Validate an incoming account. Returns [field => error].
 * $id is the row being edited, 0 on create — it is what keeps the uniqueness
 * checks from reporting a row as a duplicate of itself.
 */
function expense_account_validate(mysqli $conn, array $data, int $id = 0): array
{
    $errors = [];

    if ($data['name'] === '') {
        $errors['name'] = 'Give the account a name.';
    } elseif (mb_strlen($data['name']) > 120) {
        $errors['name'] = 'Keep the name under 120 characters.';
    } else {
        $stmt = mysqli_prepare($conn, 'SELECT id FROM expense_accounts WHERE name = ? AND id <> ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 'si', $data['name'], $id);
        mysqli_stmt_execute($stmt);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
            $errors['name'] = 'There is already an account with that name.';
        }
    }

    if ($data['code'] !== '') {
        if (mb_strlen($data['code']) > 20) {
            $errors['code'] = 'Keep the code under 20 characters.';
        } else {
            $stmt = mysqli_prepare($conn, 'SELECT id FROM expense_accounts WHERE code = ? AND id <> ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'si', $data['code'], $id);
            mysqli_stmt_execute($stmt);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
                $errors['code'] = 'That code is already in use.';
            }
        }
    }

    if (mb_strlen($data['description']) > 255) {
        $errors['description'] = 'Keep the description under 255 characters.';
    }
    if (!in_array($data['status'], ['active', 'inactive'], true)) {
        $errors['status'] = 'Choose whether the account is active.';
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

    // One permission covers all three actions: managing the chart of accounts is
    // a single job, and splitting it into create/update/delete would be three
    // switches nobody would ever set differently.
    guard('expenses.manage_accounts');

    $data = [
        'name'        => input('name'),
        'code'        => strtoupper(input('code')),
        'description' => input('description'),
        'status'      => in_array(input('status'), ['active', 'inactive'], true) ? input('status') : 'active',
    ];

    switch (input('action')) {

        case 'create':
            $errors = expense_account_validate($conn, $data);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            // New accounts are always active — status is only chosen on edit,
            // exactly as items.php treats an item.
            $code = $data['code'] !== '' ? $data['code'] : null;
            $me   = auth_id();
            $stmt = mysqli_prepare($conn,
                "INSERT INTO expense_accounts (code, name, description, status, created_by)
                 VALUES (?, ?, ?, 'active', ?)");
            mysqli_stmt_bind_param($stmt, 'sssi', $code, $data['name'], $data['description'], $me);
            mysqli_stmt_execute($stmt);
            $newId = (int) mysqli_insert_id($conn);

            audit_log($conn, 'Added expense account "' . $data['name'] . '"', [
                'permission' => 'expenses.manage_accounts', 'entity' => 'expense_account', 'entity_id' => $newId,
            ]);

            json_response(['ok' => true, 'message' => 'Expense account added.']);
            break;

        case 'update':
            $id       = (int) input('id');
            $existing = $id ? expense_account_find($conn, $id) : null;
            if (!$existing) {
                json_response(['ok' => false, 'message' => 'Expense account not found.'], 404);
            }

            $errors = expense_account_validate($conn, $data, $id);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            $code = $data['code'] !== '' ? $data['code'] : null;
            $stmt = mysqli_prepare($conn,
                'UPDATE expense_accounts SET code = ?, name = ?, description = ?, status = ? WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'ssssi',
                $code, $data['name'], $data['description'], $data['status'], $id);
            mysqli_stmt_execute($stmt);

            $renamed = $existing['name'] !== $data['name'];
            audit_log($conn, sprintf('Updated expense account "%s"%s%s',
                $data['name'],
                $renamed ? ' (was "' . $existing['name'] . '")' : '',
                $existing['status'] !== $data['status'] ? ' — now ' . $data['status'] : ''), [
                'permission' => 'expenses.manage_accounts', 'entity' => 'expense_account', 'entity_id' => $id,
            ]);

            json_response(['ok' => true, 'message' => 'Expense account updated.']);
            break;

        case 'delete':
            $id       = (int) input('id');
            $existing = $id ? expense_account_find($conn, $id) : null;
            if (!$existing) {
                json_response(['ok' => false, 'message' => 'Expense account not found.'], 404);
            }

            // Counted here rather than caught from the constraint: the user is
            // owed the number and the way out, not a failed query.
            $used = expense_account_usage($conn, $id);
            if ($used > 0) {
                json_response(['ok' => false, 'message' => sprintf(
                    '%s has %d expense%s booked to it. Set it inactive instead — it will stop being offered on new expenses and the ones already filed under it stay put.',
                    $existing['name'], $used, $used === 1 ? '' : 's')], 409);
            }

            $stmt = mysqli_prepare($conn, 'DELETE FROM expense_accounts WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'i', $id);
            mysqli_stmt_execute($stmt);

            audit_log($conn, 'Deleted expense account "' . $existing['name'] . '"', [
                'permission' => 'expenses.manage_accounts', 'entity' => 'expense_account', 'entity_id' => $id,
            ]);

            json_response(['ok' => true, 'message' => 'Expense account deleted.']);
            break;

        default:
            json_response(['ok' => false, 'message' => 'Unknown action.'], 400);
    }
}
