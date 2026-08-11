<?php
/**
 * Customer module — backend.
 * ---------------------------------------------------------------------------
 * Two responsibilities:
 *   1. Data-access functions used by the customer pages (fetch/list/count).
 *   2. An action router (POST) that create/update/delete customers and returns
 *      JSON for the AJAX modals.
 *
 * The router only runs when this file is requested directly with ?action=…
 * When merely required by a page, only the functions are defined.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utilities.php';

/* =========================================================================
 * Data access
 * ====================================================================== */

/** Fetch a single customer by id, or null. */
function customer_find(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM customers WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return $row ?: null;
}

/**
 * List customers with optional search + status filter.
 * Returns [rows, total] for simple pagination.
 */
function customer_list(mysqli $conn, string $search = '', string $status = '', int $limit = 25, int $offset = 0): array
{
    $where = [];
    $types = '';
    $args  = [];

    if ($search !== '') {
        $where[] = '(name LIKE ? OR company LIKE ? OR email LIKE ? OR phone LIKE ?)';
        $like = '%' . $search . '%';
        array_push($args, $like, $like, $like, $like);
        $types .= 'ssss';
    }
    if ($status !== '') {
        $where[] = 'status = ?';
        $args[] = $status;
        $types .= 's';
    }
    $clause = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    // Total count
    $countSql = "SELECT COUNT(*) AS c FROM customers $clause";
    $stmt = mysqli_prepare($conn, $countSql);
    if ($types) mysqli_stmt_bind_param($stmt, $types, ...$args);
    mysqli_stmt_execute($stmt);
    $total = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['c'];

    // Page of rows
    $sql = "SELECT * FROM customers $clause ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $stmt = mysqli_prepare($conn, $sql);
    $pTypes = $types . 'ii';
    $pArgs  = array_merge($args, [$limit, $offset]);
    mysqli_stmt_bind_param($stmt, $pTypes, ...$pArgs);
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

    return [$rows, $total];
}

/** Lightweight list for <select> dropdowns on other modules. */
function customer_options(mysqli $conn): array
{
    $res = mysqli_query($conn, "SELECT id, name, company FROM customers WHERE status='active' ORDER BY name ASC");
    return mysqli_fetch_all($res, MYSQLI_ASSOC);
}

/** Validate incoming customer fields. Returns array of field => error. */
function customer_validate(array $data): array
{
    $errors = [];
    if ($data['name'] === '') {
        $errors['name'] = 'Customer name is required.';
    }
    if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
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

    $data = [
        'name'    => input('name'),
        'company' => input('company'),
        'email'   => input('email'),
        'phone'   => input('phone'),
        'address' => input('address'),
        'city'    => input('city'),
        'notes'   => input('notes'),
        // Only 'active'/'inactive' are valid; anything else falls back to active.
        'status'  => in_array(input('status'), ['active', 'inactive'], true) ? input('status') : 'active',
    ];

    switch ($action) {

        case 'create':
            guard('customers.create');

            $errors = customer_validate($data);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            // New customers are always active; status is only changed when editing.
            $me = auth_id();
            $stmt = mysqli_prepare($conn,
                'INSERT INTO customers (name, company, email, phone, address, city, notes, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, \'active\', ?)');
            mysqli_stmt_bind_param($stmt, 'sssssssi',
                $data['name'], $data['company'], $data['email'], $data['phone'],
                $data['address'], $data['city'], $data['notes'], $me);
            mysqli_stmt_execute($stmt);
            $newId = (int) mysqli_insert_id($conn);

            audit_log($conn, 'Added customer "' . $data['name'] . '"', [
                'permission' => 'customers.create', 'entity' => 'customer',
                'entity_id'  => $newId,
            ]);

            // The row travels back with the response so a caller that cannot
            // afford a page reload — the quotation/invoice editor, which would
            // lose a half-typed document — can drop the new customer straight
            // into its picker. The list page simply ignores it and reloads.
            json_response([
                'ok'       => true,
                'message'  => 'Customer added successfully.',
                'customer' => [
                    'id'      => $newId,
                    'name'    => $data['name'],
                    'company' => $data['company'],
                ],
            ]);
            break;

        case 'update':
            guard('customers.update');

            $id = (int) input('id');
            if (!$id || !customer_find($conn, $id)) {
                json_response(['ok' => false, 'message' => 'Customer not found.'], 404);
            }
            $errors = customer_validate($data);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            $stmt = mysqli_prepare($conn,
                'UPDATE customers SET name=?, company=?, email=?, phone=?, address=?, city=?, notes=?, status=?
                 WHERE id=?');
            mysqli_stmt_bind_param($stmt, 'ssssssssi',
                $data['name'], $data['company'], $data['email'], $data['phone'],
                $data['address'], $data['city'], $data['notes'], $data['status'], $id);
            mysqli_stmt_execute($stmt);

            audit_log($conn, 'Updated customer "' . $data['name'] . '"', [
                'permission' => 'customers.update', 'entity' => 'customer', 'entity_id' => $id,
            ]);

            json_response(['ok' => true, 'message' => 'Customer updated successfully.']);
            break;

        case 'delete':
            guard('customers.delete');

            $id = (int) input('id');
            $existing = $id ? customer_find($conn, $id) : null;
            $stmt = mysqli_prepare($conn, 'DELETE FROM customers WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'i', $id);
            try {
                mysqli_stmt_execute($stmt);
                audit_log($conn, 'Deleted customer "' . ($existing['name'] ?? ('#' . $id)) . '"', [
                    'permission' => 'customers.delete', 'entity' => 'customer', 'entity_id' => $id,
                ]);
                json_response(['ok' => true, 'message' => 'Customer deleted.']);
            } catch (mysqli_sql_exception $e) {
                json_response(['ok' => false, 'message' => 'This customer has related records and cannot be deleted.'], 409);
            }
            break;

        default:
            json_response(['ok' => false, 'message' => 'Unknown action.'], 400);
    }
}
