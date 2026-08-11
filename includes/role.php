<?php
/**
 * Roles module — backend.
 * ---------------------------------------------------------------------------
 * A role is a named bundle of permissions. Users hold exactly one; per-user
 * overrides (includes/user.php) handle the exceptions.
 *
 * Rules enforced here:
 *   • a super role (Administrator) bypasses every check, so its permission set
 *     is not editable — and only a super admin may touch it at all;
 *   • a system role keeps its name (it is referenced in the docs and seeds) but
 *     its permission grants can still be tuned, except when it is super;
 *   • a role in use cannot be deleted — reassign those users first.
 * Any change bumps permissions_version so open sessions re-resolve.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utilities.php';

/* =========================================================================
 * Data access
 * ====================================================================== */

/** Fetch one role, or null. */
function role_find(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM roles WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
}

/** Every role with its grant count and how many users hold it. */
function role_list(mysqli $conn): array
{
    $sql = "SELECT r.*,
                   (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS grant_count,
                   (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS user_count
              FROM roles r
             ORDER BY r.is_super DESC, r.is_system DESC, r.name ASC";
    return mysqli_fetch_all(mysqli_query($conn, $sql), MYSQLI_ASSOC);
}

/** Lightweight list for <select> dropdowns. */
function role_options(mysqli $conn): array
{
    return mysqli_fetch_all(
        mysqli_query($conn, 'SELECT id, name, is_super FROM roles ORDER BY name ASC'),
        MYSQLI_ASSOC
    );
}

/** URL/slug form of a role name: "Front Desk" -> "front-desk". */
function role_slugify(string $name): string
{
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-'));
    return $slug !== '' ? substr($slug, 0, 60) : 'role';
}

/** True when another role already uses this slug. */
function role_slug_taken(mysqli $conn, string $slug, int $exceptId = 0): bool
{
    $stmt = mysqli_prepare($conn, 'SELECT id FROM roles WHERE slug = ? AND id <> ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'si', $slug, $exceptId);
    mysqli_stmt_execute($stmt);
    return (bool) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

/** How many users currently hold a role. */
function role_user_count(mysqli $conn, int $roleId): int
{
    $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS c FROM users WHERE role_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $roleId);
    mysqli_stmt_execute($stmt);
    return (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['c'];
}

/** Replace a role's grants with the submitted permission ids. */
function role_sync_permissions(mysqli $conn, int $roleId, array $permissionIds): int
{
    $valid = permission_id_map($conn);

    $stmt = mysqli_prepare($conn, 'DELETE FROM role_permissions WHERE role_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $roleId);
    mysqli_stmt_execute($stmt);

    $insert = mysqli_prepare($conn, 'INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
    $saved  = 0;
    foreach (array_unique(array_map('intval', $permissionIds)) as $pid) {
        if (!isset($valid[$pid])) continue;
        mysqli_stmt_bind_param($insert, 'ii', $roleId, $pid);
        mysqli_stmt_execute($insert);
        $saved++;
    }
    return $saved;
}

/** Validate role fields. Returns [field => error]. */
function role_validate(mysqli $conn, array $data, int $id = 0): array
{
    $errors = [];
    if ($data['name'] === '') {
        $errors['name'] = 'Role name is required.';
    } elseif (role_slug_taken($conn, role_slugify($data['name']), $id)) {
        $errors['name'] = 'Another role already uses that name.';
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

    $action = input('action');
    $id     = (int) input('id');
    $data   = [
        'name'        => input('name'),
        'description' => input('description'),
    ];

    switch ($action) {

        case 'create':
            guard('roles.create');

            $errors = role_validate($conn, $data);
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            $slug = role_slugify($data['name']);
            $stmt = mysqli_prepare($conn,
                'INSERT INTO roles (name, slug, description, is_system, is_super) VALUES (?, ?, ?, 0, 0)');
            mysqli_stmt_bind_param($stmt, 'sss', $data['name'], $slug, $data['description']);
            mysqli_stmt_execute($stmt);
            $newId = (int) mysqli_insert_id($conn);

            $saved = role_sync_permissions($conn, $newId, (array) ($_POST['permissions'] ?? []));
            bump_permissions_version($conn);

            audit_log($conn, sprintf('Created role "%s" with %d permissions', $data['name'], $saved), [
                'permission' => 'roles.create', 'entity' => 'role', 'entity_id' => $newId,
            ]);

            json_response(['ok' => true, 'message' => 'Role created.', 'redirect' => url('roles')]);
            break;

        case 'update':
            guard('roles.update');

            $role = $id ? role_find($conn, $id) : null;
            if (!$role) json_response(['ok' => false, 'message' => 'Role not found.'], 404);
            if ($role['is_super'] && !is_super()) {
                json_response(['ok' => false, 'message' => 'Only a super administrator can edit this role.'], 403);
            }

            // System roles keep their name; everything else is editable.
            if (!$role['is_system']) {
                $errors = role_validate($conn, $data, $id);
                if ($errors) json_response(['ok' => false, 'errors' => $errors]);

                $slug = role_slugify($data['name']);
                $stmt = mysqli_prepare($conn, 'UPDATE roles SET name = ?, slug = ?, description = ? WHERE id = ?');
                mysqli_stmt_bind_param($stmt, 'sssi', $data['name'], $slug, $data['description'], $id);
                mysqli_stmt_execute($stmt);
            } else {
                $stmt = mysqli_prepare($conn, 'UPDATE roles SET description = ? WHERE id = ?');
                mysqli_stmt_bind_param($stmt, 'si', $data['description'], $id);
                mysqli_stmt_execute($stmt);
            }

            // A super role always holds everything — its matrix is read-only.
            $saved = (int) $role['is_super']
                ? (int) mysqli_fetch_assoc(mysqli_query($conn, 'SELECT COUNT(*) AS c FROM permissions'))['c']
                : role_sync_permissions($conn, $id, (array) ($_POST['permissions'] ?? []));

            bump_permissions_version($conn);

            audit_log($conn, sprintf('Updated role "%s" — %d permissions granted', $role['name'], $saved), [
                'permission' => 'roles.update', 'entity' => 'role', 'entity_id' => $id,
            ]);

            json_response([
                'ok'      => true,
                'message' => 'Role saved. Everyone holding it picks the change up immediately.',
                'redirect' => url('roles'),
            ]);
            break;

        case 'delete':
            guard('roles.delete');

            $role = $id ? role_find($conn, $id) : null;
            if (!$role) json_response(['ok' => false, 'message' => 'Role not found.'], 404);
            if ($role['is_system'] || $role['is_super']) {
                json_response(['ok' => false, 'message' => 'Built-in roles cannot be deleted.'], 409);
            }
            $holders = role_user_count($conn, $id);
            if ($holders > 0) {
                json_response(['ok' => false, 'message' => sprintf(
                    '%d user%s still hold%s this role. Move them to another role first.',
                    $holders, $holders === 1 ? '' : 's', $holders === 1 ? 's' : ''
                )], 409);
            }

            $stmt = mysqli_prepare($conn, 'DELETE FROM roles WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'i', $id);
            mysqli_stmt_execute($stmt);
            bump_permissions_version($conn);

            audit_log($conn, 'Deleted role "' . $role['name'] . '"', [
                'permission' => 'roles.delete', 'entity' => 'role', 'entity_id' => $id,
            ]);

            json_response(['ok' => true, 'message' => 'Role deleted.']);
            break;

        default:
            json_response(['ok' => false, 'message' => 'Unknown action.'], 400);
    }
}
