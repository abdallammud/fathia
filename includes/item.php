<?php
/**
 * Item module — backend.
 * ---------------------------------------------------------------------------
 * The services/products catalogue that feeds the quote & invoice line pickers.
 * No inventory tracking: an item is a name, a unit and a price.
 *
 * Two responsibilities (same shape as includes/customer.php):
 *   1. Data-access functions used by the item pages (fetch/list/options).
 *   2. An action router (POST) that create/update/delete items and returns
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

/** Fetch a single item by id, or null. */
function item_find(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM items WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return $row ?: null;
}

/**
 * List items with optional search + type + status filters.
 * Returns [rows, total] for simple pagination.
 */
function item_list(mysqli $conn, string $search = '', string $type = '', string $status = '', int $limit = 25, int $offset = 0): array
{
    $where = [];
    $types = '';
    $args  = [];

    if ($search !== '') {
        $where[] = '(name LIKE ? OR description LIKE ? OR unit LIKE ?)';
        $like = '%' . $search . '%';
        array_push($args, $like, $like, $like);
        $types .= 'sss';
    }
    if ($type !== '') {
        $where[] = 'type = ?';
        $args[] = $type;
        $types .= 's';
    }
    if ($status !== '') {
        $where[] = 'status = ?';
        $args[] = $status;
        $types .= 's';
    }
    $clause = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    // Total count
    $countSql = "SELECT COUNT(*) AS c FROM items $clause";
    $stmt = mysqli_prepare($conn, $countSql);
    if ($types) mysqli_stmt_bind_param($stmt, $types, ...$args);
    mysqli_stmt_execute($stmt);
    $total = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['c'];

    // Page of rows
    $sql = "SELECT * FROM items $clause ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $stmt = mysqli_prepare($conn, $sql);
    $pTypes = $types . 'ii';
    $pArgs  = array_merge($args, [$limit, $offset]);
    mysqli_stmt_bind_param($stmt, $pTypes, ...$pArgs);
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

    return [$rows, $total];
}

/** Lightweight list for the quote/invoice line pickers on other modules. */
function item_options(mysqli $conn): array
{
    $res = mysqli_query($conn, "SELECT id, name, unit, unit_price FROM items WHERE status='active' ORDER BY name ASC");
    return mysqli_fetch_all($res, MYSQLI_ASSOC);
}

/**
 * Units offered as suggestions on the form. `items.unit` is free text, so the
 * list is a convenience (a <datalist>), never a restriction.
 */
function item_units(): array
{
    return ['each', 'hour', 'day', 'piece', 'set', 'pack', 'dozen', 'person', 'plate', 'km', 'kg', 'litre', 'sqm'];
}

/** Validate incoming item fields. Returns array of field => error. */
function item_validate(array $data): array
{
    $errors = [];
    if ($data['name'] === '') {
        $errors['name'] = 'Item name is required.';
    }
    if (!in_array($data['type'], ['service', 'product'], true)) {
        $errors['type'] = 'Choose either service or product.';
    }
    // No check on `unit`: a blank one falls back to 'each' when $data is built.
    if ($data['unit_price'] === '' || !is_numeric($data['unit_price'])) {
        $errors['unit_price'] = 'Enter a unit price.';
    } elseif ((float) $data['unit_price'] < 0) {
        $errors['unit_price'] = 'Unit price cannot be negative.';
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
        'name'        => input('name'),
        'description' => input('description'),
        'type'        => input('type') ?: 'service',
        'unit'        => input('unit') ?: 'each',
        'unit_price'  => input('unit_price'),
        // Only 'active'/'inactive' are valid; anything else falls back to active.
        'status'      => in_array(input('status'), ['active', 'inactive'], true) ? input('status') : 'active',
    ];

    switch ($action) {

        case 'create':
            guard('items.create');

            $errors = item_validate($data);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            // New items are always active; status is only changed when editing.
            $price = (float) $data['unit_price'];
            $me    = auth_id();
            $stmt  = mysqli_prepare($conn,
                'INSERT INTO items (name, description, type, unit, unit_price, status, created_by)
                 VALUES (?, ?, ?, ?, ?, \'active\', ?)');
            mysqli_stmt_bind_param($stmt, 'ssssdi',
                $data['name'], $data['description'], $data['type'],
                $data['unit'], $price, $me);
            mysqli_stmt_execute($stmt);
            $newId = (int) mysqli_insert_id($conn);

            audit_log($conn, 'Added item "' . $data['name'] . '"', [
                'permission' => 'items.create', 'entity' => 'item',
                'entity_id'  => $newId,
            ]);

            // The row travels back with the response so the quotation/invoice
            // editor can drop the new item straight into the line it was raised
            // from — a page reload would lose the half-typed document. The keys
            // match the data-* attributes the line picker's options carry.
            json_response([
                'ok'      => true,
                'message' => 'Item added successfully.',
                'item'    => [
                    'id'         => $newId,
                    'name'       => $data['name'],
                    'unit'       => $data['unit'],
                    'unit_price' => number_format($price, 2, '.', ''),
                ],
            ]);
            break;

        case 'update':
            guard('items.update');

            $id = (int) input('id');
            if (!$id || !item_find($conn, $id)) {
                json_response(['ok' => false, 'message' => 'Item not found.'], 404);
            }
            $errors = item_validate($data);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            $price = (float) $data['unit_price'];
            $stmt  = mysqli_prepare($conn,
                'UPDATE items SET name=?, description=?, type=?, unit=?, unit_price=?, status=?
                 WHERE id=?');
            mysqli_stmt_bind_param($stmt, 'ssssdsi',
                $data['name'], $data['description'], $data['type'],
                $data['unit'], $price, $data['status'], $id);
            mysqli_stmt_execute($stmt);

            audit_log($conn, 'Updated item "' . $data['name'] . '"', [
                'permission' => 'items.update', 'entity' => 'item', 'entity_id' => $id,
            ]);

            json_response(['ok' => true, 'message' => 'Item updated successfully.']);
            break;

        case 'delete':
            guard('items.delete');

            $id = (int) input('id');
            $existing = $id ? item_find($conn, $id) : null;
            $stmt = mysqli_prepare($conn, 'DELETE FROM items WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'i', $id);
            try {
                mysqli_stmt_execute($stmt);
                audit_log($conn, 'Deleted item "' . ($existing['name'] ?? ('#' . $id)) . '"', [
                    'permission' => 'items.delete', 'entity' => 'item', 'entity_id' => $id,
                ]);
                json_response(['ok' => true, 'message' => 'Item deleted.']);
            } catch (mysqli_sql_exception $e) {
                json_response(['ok' => false, 'message' => 'This item is used on a quote or invoice and cannot be deleted.'], 409);
            }
            break;

        default:
            json_response(['ok' => false, 'message' => 'Unknown action.'], 400);
    }
}
