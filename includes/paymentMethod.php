<?php
/**
 * Payment methods — the managed lookup behind every "how was this paid?" field.
 * ---------------------------------------------------------------------------
 * Cash, M-Pesa, Bank transfer… used to be an ENUM shared by `payments.method`
 * and `expenses.method`, which meant adding one was an ALTER TABLE. It is now a
 * table the office maintains itself on the Payment methods tab of /settings,
 * and both sides point at it by id. Money moving in and money moving out travel
 * the same channels, so they read from one list — which is also what lets a
 * report total "by method" across both.
 *
 * A METHOD IS JUST A NAME — "EVC", "Bank - Salaam", "Bank - Dahabshiil",
 * whatever the customer paid through. There is no code, no key and no ordering
 * to keep in step with it: the list reads alphabetically, and which method a
 * given person starts on is a property of THAT PERSON
 * (`users.default_method_id`), not of the list.
 *
 * Not to be confused with expense ACCOUNTS (Rent, Internet, Fuel), which are
 * what an expense was FOR. An expense carries both: the account it is booked to
 * and, from this table, the channel the money left by.
 *
 * THE ONE RULE: RETIRE, DON'T DELETE. A method with history behind it is never
 * removed — `status = 'inactive'` takes it out of the pickers while every
 * payment already recorded against it still reads correctly, and it stays
 * available as a filter on the register and in reports. Delete is only offered
 * for one that was never used; the foreign keys on `payments` and `expenses`
 * are RESTRICT, so the database refuses the rest even if the check here is
 * bypassed. Renaming is always safe: the name is stored in one place, so every
 * document and report follows at once.
 *
 * Managed under `settings.update` rather than a permission of its own: this is
 * a settings screen, and whoever may change the tax rate may name the ways the
 * business takes money. Manager sees the tab read-only, exactly as they see the
 * rest of Settings.
 *
 * The router only runs when this file is requested directly with ?action=…
 * When merely required by a page, only the functions are defined.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utilities.php';

/* =========================================================================
 * Data access
 * ====================================================================== */

/** Fetch one method, or null. */
function payment_method_find(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM payment_methods WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return $row ?: null;
}

/**
 * Every method, each with a count of what is recorded against it. The counts
 * are what the management screen decides between "Delete" and "Retire" on, and
 * they are why this is one query rather than a loop. Active first, then
 * alphabetical.
 */
function payment_method_list(mysqli $conn): array
{
    $res = mysqli_query($conn,
        'SELECT m.*,
                (SELECT COUNT(*) FROM payments p WHERE p.method_id = m.id) AS payment_count,
                (SELECT COUNT(*) FROM expenses e WHERE e.method_id = m.id) AS expense_count,
                (SELECT COUNT(*) FROM users u WHERE u.default_method_id = m.id) AS user_count
           FROM payment_methods m
          ORDER BY m.status ASC, m.name ASC');
    return mysqli_fetch_all($res, MYSQLI_ASSOC);
}

/**
 * The methods a form may offer: the ACTIVE ones, and only those. Retired means
 * "not for new entries", so a retired method has no business in a picker.
 *
 * The one case that needs one back is correcting a payment taken by cheque last
 * year, opened after Cheque was retired: without its own method in the list,
 * saving would silently move it to whatever option happened to be first. That
 * is a single option belonging to that one row, so assets/js/payments.js
 * injects it from the row's data-method_name attribute while the modal is open
 * — the same way it handles an invoice since settled.
 */
function payment_method_options(mysqli $conn): array
{
    $res = mysqli_query($conn,
        "SELECT * FROM payment_methods WHERE status = 'active' ORDER BY name ASC");

    return mysqli_fetch_all($res, MYSQLI_ASSOC);
}

/**
 * The method the signed-in user's payment form opens on: their own
 * `default_method_id`, or 0 when they have not been given one.
 *
 * Read from the database rather than the session snapshot: an admin can change
 * it while they are signed in, and a stale preference is a payment filed under
 * the wrong channel. 0 also comes back for a default pointing at a method that
 * has since been retired — the picker does not offer it, so neither does this.
 */
function payment_method_default_id(mysqli $conn, int $userId = 0): int
{
    $userId = $userId ?: auth_id();
    if (!$userId) return 0;

    $stmt = mysqli_prepare($conn,
        "SELECT m.id FROM users u
           JOIN payment_methods m ON m.id = u.default_method_id
          WHERE u.id = ? AND m.status = 'active' LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    return (int) ($row['id'] ?? 0);
}

/** How many active methods there are — the payment form has nothing to offer at 0. */
function payment_method_active_count(mysqli $conn): int
{
    $res = mysqli_query($conn, "SELECT COUNT(*) AS c FROM payment_methods WHERE status = 'active'");
    return (int) mysqli_fetch_assoc($res)['c'];
}

/** Validate a submitted method. Returns [field => error]. $id excludes self. */
function payment_method_validate(mysqli $conn, array $data, int $id = 0): array
{
    $errors = [];

    if ($data['name'] === '') {
        $errors['name'] = 'Give the method a name.';
    } elseif (mb_strlen($data['name']) > 60) {
        $errors['name'] = 'Keep the name under 60 characters.';
    } else {
        $stmt = mysqli_prepare($conn, 'SELECT id FROM payment_methods WHERE name = ? AND id <> ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 'si', $data['name'], $id);
        mysqli_stmt_execute($stmt);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
            $errors['name'] = 'There is already a method with that name.';
        }
    }

    if (!in_array($data['status'], ['active', 'inactive'], true)) {
        $errors['status'] = 'Choose active or inactive.';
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

    $data = [
        'name'   => input('name'),
        'status' => in_array(input('status'), ['active', 'inactive'], true) ? input('status') : 'active',
    ];

    switch (input('action')) {

        case 'create':
            guard('settings.update');

            $errors = payment_method_validate($conn, $data);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            $me = auth_id();

            $stmt = mysqli_prepare($conn,
                'INSERT INTO payment_methods (name, status, created_by) VALUES (?, ?, ?)');
            mysqli_stmt_bind_param($stmt, 'ssi', $data['name'], $data['status'], $me);
            try {
                mysqli_stmt_execute($stmt);
            } catch (mysqli_sql_exception $e) {
                json_response(['ok' => false, 'message' => 'Could not add the payment method. Please try again.'], 500);
            }
            $newId = (int) mysqli_insert_id($conn);

            audit_log($conn, 'Added payment method "' . $data['name'] . '"', [
                'permission' => 'settings.update', 'entity' => 'payment_method', 'entity_id' => $newId,
            ]);

            json_response(['ok' => true, 'message' => 'Payment method added.']);
            break;

        case 'update':
            guard('settings.update');

            $id       = (int) input('id');
            $existing = $id ? payment_method_find($conn, $id) : null;
            if (!$existing) {
                json_response(['ok' => false, 'message' => 'Payment method not found.'], 404);
            }

            $errors = payment_method_validate($conn, $data, $id);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            // Retiring the last active method would leave the payment form with
            // nothing to offer and no way back except the database.
            if ($data['status'] === 'inactive' && $existing['status'] === 'active'
                && payment_method_active_count($conn) <= 1) {
                json_response(['ok' => false, 'errors' => ['status' =>
                    'This is the only active method left. Add another one before retiring it.']], 409);
            }

            $stmt = mysqli_prepare($conn,
                'UPDATE payment_methods SET name = ?, status = ? WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'ssi', $data['name'], $data['status'], $id);
            try {
                mysqli_stmt_execute($stmt);
            } catch (mysqli_sql_exception $e) {
                json_response(['ok' => false, 'message' => 'Could not save the payment method. Please try again.'], 500);
            }

            $renamed = $existing['name'] !== $data['name'];
            $retired = $existing['status'] !== $data['status'];
            audit_log($conn, sprintf('Updated payment method "%s"%s%s',
                $data['name'],
                $renamed ? ' (was "' . $existing['name'] . '")' : '',
                $retired ? ' — now ' . $data['status'] : ''), [
                'permission' => 'settings.update', 'entity' => 'payment_method', 'entity_id' => $id,
            ]);

            json_response(['ok' => true, 'message' => 'Payment method saved.']);
            break;

        case 'delete':
            guard('settings.update');

            $id       = (int) input('id');
            $existing = $id ? payment_method_find($conn, $id) : null;
            if (!$existing) {
                json_response(['ok' => false, 'message' => 'Payment method not found.'], 404);
            }

            // Retire, don't delete — see the file header. The FKs are RESTRICT,
            // so this check is about giving a usable answer, not about safety.
            $stmt = mysqli_prepare($conn,
                'SELECT (SELECT COUNT(*) FROM payments p WHERE p.method_id = ?) AS payments,
                        (SELECT COUNT(*) FROM expenses e WHERE e.method_id = ?) AS expenses');
            mysqli_stmt_bind_param($stmt, 'ii', $id, $id);
            mysqli_stmt_execute($stmt);
            $used = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            $inUse = (int) $used['payments'] + (int) $used['expenses'];

            if ($inUse > 0) {
                json_response(['ok' => false, 'message' => sprintf(
                    '"%s" is recorded against %d %s and cannot be deleted. Set it to inactive instead — it stops being offered on new entries, and the history keeps reading correctly.',
                    $existing['name'], $inUse, $inUse === 1 ? 'entry' : 'entries'
                )], 409);
            }

            if ($existing['status'] === 'active' && payment_method_active_count($conn) <= 1) {
                json_response(['ok' => false, 'message' =>
                    'This is the only active method left. Add another one before deleting it.'], 409);
            }

            // Anyone defaulting to it simply loses their default —
            // fk_users_default_method is ON DELETE SET NULL, because a
            // preference is not history the way a receipt is.
            $stmt = mysqli_prepare($conn, 'DELETE FROM payment_methods WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'i', $id);
            try {
                mysqli_stmt_execute($stmt);
            } catch (mysqli_sql_exception $e) {
                json_response(['ok' => false, 'message' =>
                    'That method is in use and cannot be deleted. Set it to inactive instead.'], 409);
            }

            audit_log($conn, 'Deleted payment method "' . $existing['name'] . '"', [
                'permission' => 'settings.update', 'entity' => 'payment_method', 'entity_id' => $id,
            ]);

            json_response(['ok' => true, 'message' => 'Payment method deleted.']);
            break;

        default:
            json_response(['ok' => false, 'message' => 'Unknown action.'], 400);
    }
}
