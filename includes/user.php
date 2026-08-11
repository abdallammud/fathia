<?php
/**
 * Users module — backend.
 * ---------------------------------------------------------------------------
 *   1. Data-access functions used by the user screens (find/list/validate).
 *   2. An action router (POST) that creates, edits, suspends, deletes users and
 *      writes per-user permission overrides, returning JSON for the AJAX modals.
 *
 * Every branch of the router opens with guard(): these files are directly
 * reachable over HTTP, so this is the line that actually blocks a determined
 * user, not the hidden button. Every state change is written to activity_log,
 * and anything that alters access bumps permissions_version so open sessions
 * pick the change up on their next request.
 *
 * Guard rails (ACCESS_CONTROL_PLAN.md §5):
 *   • nobody can delete or suspend their own account;
 *   • the last active super administrator cannot be deleted, suspended or demoted;
 *   • only a super administrator can create, edit or delete another super
 *     administrator, or hand out the super role (else users.update would be a
 *     free upgrade to full access).
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utilities.php';
require_once __DIR__ . '/role.php';
// The staff member's usual payment channel, which their payment form opens on.
require_once __DIR__ . '/paymentMethod.php';

/* =========================================================================
 * Data access
 * ====================================================================== */

/** Fetch a single user (with role) by id, or null. */
function user_find(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn,
        'SELECT u.*, r.name AS role_name, r.slug AS role_slug, r.is_super AS role_is_super,
                m.name AS default_method_name, m.status AS default_method_status,
                c.name AS created_by_name
           FROM users u
           LEFT JOIN roles r ON r.id = u.role_id
           LEFT JOIN payment_methods m ON m.id = u.default_method_id
           LEFT JOIN users c ON c.id = u.created_by
          WHERE u.id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
}

/** True when a user with this email already exists (optionally excluding one id). */
function user_email_taken(mysqli $conn, string $email, int $exceptId = 0): bool
{
    $stmt = mysqli_prepare($conn, 'SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'si', $email, $exceptId);
    mysqli_stmt_execute($stmt);
    return (bool) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

/**
 * List users with optional search + role/status filters.
 * Returns [rows, total]; each row carries its role name and override count.
 */
function user_list(mysqli $conn, string $search = '', $roleId = '', string $status = '', int $limit = 50, int $offset = 0): array
{
    $where = [];
    $types = '';
    $args  = [];

    if ($search !== '') {
        $where[] = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
        $like = '%' . $search . '%';
        array_push($args, $like, $like, $like);
        $types .= 'sss';
    }
    if ($roleId !== '' && $roleId !== null) {
        $where[] = 'u.role_id = ?';
        $args[]  = (int) $roleId;
        $types  .= 'i';
    }
    if ($status !== '') {
        $where[] = 'u.status = ?';
        $args[]  = $status;
        $types  .= 's';
    }
    $clause = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM users u $clause");
    if ($types) mysqli_stmt_bind_param($stmt, $types, ...$args);
    mysqli_stmt_execute($stmt);
    $total = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['c'];

    $sql = "SELECT u.*, r.name AS role_name, r.is_super AS role_is_super,
                   (SELECT COUNT(*) FROM user_permissions up WHERE up.user_id = u.id) AS override_count
              FROM users u LEFT JOIN roles r ON r.id = u.role_id
              $clause ORDER BY u.name ASC LIMIT ? OFFSET ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types . 'ii', ...array_merge($args, [$limit, $offset]));
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

    return [$rows, $total];
}

/** How many active super administrators exist, ignoring one user id. */
function super_admin_count(mysqli $conn, int $exceptId = 0): int
{
    $stmt = mysqli_prepare($conn,
        "SELECT COUNT(*) AS c FROM users u JOIN roles r ON r.id = u.role_id
          WHERE r.is_super = 1 AND u.status = 'active' AND u.id <> ?");
    mysqli_stmt_bind_param($stmt, 'i', $exceptId);
    mysqli_stmt_execute($stmt);
    return (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['c'];
}

/**
 * Is this user the only active super administrator left? Such an account
 * cannot be deleted, suspended or demoted — that is what keeps the system
 * from locking everybody out.
 */
function user_is_last_super(mysqli $conn, array $user): bool
{
    if (empty($user['role_is_super']) || $user['status'] !== 'active') return false;
    return super_admin_count($conn, (int) $user['id']) === 0;
}

/**
 * May the signed-in user administer this account? Only a super admin may touch
 * another super admin — otherwise anyone holding users.update could promote
 * themselves through a super-admin account.
 */
function user_is_manageable(array $target): bool
{
    return empty($target['role_is_super']) || is_super();
}

/**
 * The data-* attributes the edit modal reads to fill itself in.
 * Kept here so the user list and the user detail page raise the SAME modal from
 * the same payload — add a field once and both triggers carry it.
 * Pair it with users/userForm.php, which renders the modal and its script.
 */
function user_edit_attrs(array $u): string
{
    $attrs = [
        'data-modal'             => 'userModal',
        'data-id'                => (int) $u['id'],
        'data-name'              => $u['name'],
        'data-email'             => $u['email'],
        'data-phone'             => $u['phone'],
        'data-role_id'           => (int) $u['role_id'],
        'data-default_method_id' => (int) ($u['default_method_id'] ?? 0),
        'data-status'            => $u['status'],
    ];
    $out = '';
    foreach ($attrs as $k => $v) $out .= ' ' . $k . '="' . e($v) . '"';
    return $out;
}

/** Validate incoming user fields. Returns [field => error]. */
function user_validate(mysqli $conn, array $data, int $id = 0): array
{
    $errors = [];

    if ($data['name'] === '') {
        $errors['name'] = 'Full name is required.';
    }
    if ($data['email'] === '') {
        $errors['email'] = 'Email is required — it is what they sign in with.';
    } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    } elseif (user_email_taken($conn, $data['email'], $id)) {
        $errors['email'] = 'Another account already uses this email.';
    }
    if (!$data['role_id']) {
        $errors['role_id'] = 'Choose a role.';
    } elseif (!role_find($conn, (int) $data['role_id'])) {
        $errors['role_id'] = 'That role no longer exists.';
    }
    // Optional: somebody with no usual channel simply has no default, and their
    // payment form opens on nothing in particular. A retired method is refused
    // — it is not offered on the payment form, so defaulting to it would leave
    // them permanently pointed at an option that is not there.
    if ($data['default_method_id']) {
        $method = payment_method_find($conn, (int) $data['default_method_id']);
        if (!$method) {
            $errors['default_method_id'] = 'That payment method no longer exists.';
        } elseif ($method['status'] !== 'active') {
            $errors['default_method_id'] = $method['name'] . ' is no longer in use. Pick another one.';
        }
    }
    if (!in_array($data['status'], ['active', 'inactive'], true)) {
        $errors['status'] = 'Choose a status.';
    }
    return $errors;
}

/** Replace a user's overrides with the submitted matrix. Returns counts. */
function user_save_overrides(mysqli $conn, int $userId, array $effects, array $notes): array
{
    $valid   = permission_id_map($conn);          // id => code
    $allowed = 0;
    $denied  = 0;

    $stmt = mysqli_prepare($conn, 'DELETE FROM user_permissions WHERE user_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);

    $insert = mysqli_prepare($conn,
        'INSERT INTO user_permissions (user_id, permission_id, effect, note, granted_by)
         VALUES (?, ?, ?, ?, ?)');

    foreach ($effects as $permId => $effect) {
        $permId = (int) $permId;
        if (!isset($valid[$permId]) || !in_array($effect, ['allow', 'deny'], true)) continue;

        $note      = substr(trim((string) ($notes[$permId] ?? '')), 0, 255);
        $grantedBy = auth_id();
        mysqli_stmt_bind_param($insert, 'iissi', $userId, $permId, $effect, $note, $grantedBy);
        mysqli_stmt_execute($insert);

        $effect === 'allow' ? $allowed++ : $denied++;
    }

    return ['allowed' => $allowed, 'denied' => $denied];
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

    $data = [
        'name'              => input('name'),
        'email'             => strtolower(input('email')),
        'phone'             => input('phone'),
        'role_id'           => (int) input('role_id'),
        'default_method_id' => (int) input('default_method_id'),
        'status'            => input('status') ?: 'active',
    ];

    switch ($action) {

        /* ---- Create ---------------------------------------------------- */
        case 'create':
            guard('users.create');

            $errors = user_validate($conn, $data);
            $errors = array_merge($errors, password_validate(input('password'), input('password_confirm')));

            $role = role_find($conn, $data['role_id']);
            if ($role && $role['is_super'] && !is_super()) {
                $errors['role_id'] = 'Only a super administrator can create another administrator.';
            }
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            $hash   = password_hash(input('password'), PASSWORD_DEFAULT);
            $forced = input('must_change_password') === '1' ? 1 : 0;   // unchecked box sends nothing
            $me     = auth_id();

            // No default method chosen stores NULL, not 0 — the column is a
            // foreign key, and 0 is not a payment method.
            $defaultMethod = $data['default_method_id'] ?: null;

            $stmt = mysqli_prepare($conn,
                'INSERT INTO users (name, email, phone, password_hash, role_id, default_method_id, status, must_change_password, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            mysqli_stmt_bind_param($stmt, 'ssssiisii',
                $data['name'], $data['email'], $data['phone'], $hash,
                $data['role_id'], $defaultMethod, $data['status'], $forced, $me);
            mysqli_stmt_execute($stmt);
            $newId = (int) mysqli_insert_id($conn);

            audit_log($conn, 'Created user "' . $data['name'] . '" (' . $data['email'] . ')', [
                'permission' => 'users.create', 'entity' => 'user', 'entity_id' => $newId,
            ]);

            json_response(['ok' => true, 'message' => 'User created. They will be asked to set their own password at first sign-in.']);
            break;

        /* ---- Update ---------------------------------------------------- */
        case 'update':
            guard('users.update');

            $target = $id ? user_find($conn, $id) : null;
            if (!$target) json_response(['ok' => false, 'message' => 'User not found.'], 404);
            if (!user_is_manageable($target)) {
                json_response(['ok' => false, 'message' => 'Only a super administrator can edit an administrator account.'], 403);
            }

            $errors = user_validate($conn, $data, $id);

            $role = role_find($conn, $data['role_id']);
            if ($role && $role['is_super'] && !is_super()) {
                $errors['role_id'] = 'Only a super administrator can grant the administrator role.';
            }
            // Demoting or suspending the last super admin would lock everyone out.
            if (user_is_last_super($conn, $target)) {
                if ($role && !$role['is_super']) {
                    $errors['role_id'] = 'This is the last active administrator — give someone else the role first.';
                }
                if ($data['status'] !== 'active') {
                    $errors['status'] = 'This is the last active administrator and cannot be suspended.';
                }
            }
            if ($id === auth_id() && $data['status'] !== 'active') {
                $errors['status'] = 'You cannot suspend your own account.';
            }
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            $defaultMethod = $data['default_method_id'] ?: null;

            $stmt = mysqli_prepare($conn,
                'UPDATE users SET name = ?, email = ?, phone = ?, role_id = ?, default_method_id = ?, status = ?
                  WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'sssiisi',
                $data['name'], $data['email'], $data['phone'], $data['role_id'],
                $defaultMethod, $data['status'], $id);
            mysqli_stmt_execute($stmt);

            $roleChanged = (int) $target['role_id'] !== $data['role_id'];
            if ($roleChanged) bump_permissions_version($conn);

            audit_log($conn, 'Updated user "' . $data['name'] . '"'
                . ($roleChanged ? ' — role is now ' . ($role['name'] ?? '—') : ''), [
                'permission' => 'users.update', 'entity' => 'user', 'entity_id' => $id,
            ]);

            if ($id === auth_id()) auth_refresh_user($conn);

            json_response(['ok' => true, 'message' => 'User updated.']);
            break;

        /* ---- Delete ---------------------------------------------------- */
        case 'delete':
            guard('users.delete');

            $target = $id ? user_find($conn, $id) : null;
            if (!$target) json_response(['ok' => false, 'message' => 'User not found.'], 404);
            if ($id === auth_id()) {
                json_response(['ok' => false, 'message' => 'You cannot delete your own account.'], 409);
            }
            if (!user_is_manageable($target)) {
                json_response(['ok' => false, 'message' => 'Only a super administrator can delete an administrator account.'], 403);
            }
            if (user_is_last_super($conn, $target)) {
                json_response(['ok' => false, 'message' => 'This is the last active administrator and cannot be deleted. Suspend is safer than delete in any case.'], 409);
            }

            try {
                $stmt = mysqli_prepare($conn, 'DELETE FROM users WHERE id = ?');
                mysqli_stmt_bind_param($stmt, 'i', $id);
                mysqli_stmt_execute($stmt);
            } catch (mysqli_sql_exception $e) {
                json_response(['ok' => false, 'message' => 'This user could not be deleted. Suspend the account instead.'], 409);
            }

            audit_log($conn, 'Deleted user "' . $target['name'] . '" (' . $target['email'] . ')', [
                'permission' => 'users.delete', 'entity' => 'user', 'entity_id' => $id,
            ]);

            json_response(['ok' => true, 'message' => 'User deleted. Records they created are untouched.']);
            break;

        /* ---- Activate / suspend ---------------------------------------- */
        case 'toggle_status':
            guard('users.toggle_status');

            $target = $id ? user_find($conn, $id) : null;
            if (!$target) json_response(['ok' => false, 'message' => 'User not found.'], 404);
            if ($id === auth_id()) {
                json_response(['ok' => false, 'message' => 'You cannot suspend your own account.'], 409);
            }
            if (!user_is_manageable($target)) {
                json_response(['ok' => false, 'message' => 'Only a super administrator can suspend an administrator account.'], 403);
            }

            $new = $target['status'] === 'active' ? 'inactive' : 'active';
            if ($new === 'inactive' && user_is_last_super($conn, $target)) {
                json_response(['ok' => false, 'message' => 'This is the last active administrator and cannot be suspended.'], 409);
            }

            $stmt = mysqli_prepare($conn, 'UPDATE users SET status = ? WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'si', $new, $id);
            mysqli_stmt_execute($stmt);

            audit_log($conn, ($new === 'active' ? 'Reactivated' : 'Suspended') . ' user "' . $target['name'] . '"', [
                'permission' => 'users.toggle_status', 'entity' => 'user', 'entity_id' => $id,
            ]);

            json_response([
                'ok'      => true,
                'message' => $new === 'active'
                    ? $target['name'] . ' can sign in again.'
                    : $target['name'] . ' has been suspended and signed out.',
            ]);
            break;

        /* ---- Reset another user's password ----------------------------- */
        case 'reset_password':
            guard('users.reset_password');

            $target = $id ? user_find($conn, $id) : null;
            if (!$target) json_response(['ok' => false, 'message' => 'User not found.'], 404);
            if (!user_is_manageable($target)) {
                json_response(['ok' => false, 'message' => 'Only a super administrator can reset an administrator password.'], 403);
            }

            $errors = password_validate(input('password'), input('password_confirm'));
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            $hash   = password_hash(input('password'), PASSWORD_DEFAULT);
            $forced = input('must_change_password') === '1' ? 1 : 0;   // unchecked box sends nothing

            $stmt = mysqli_prepare($conn,
                'UPDATE users SET password_hash = ?, must_change_password = ? WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'sii', $hash, $forced, $id);
            mysqli_stmt_execute($stmt);

            audit_log($conn, 'Reset the password for "' . $target['name'] . '"', [
                'permission' => 'users.reset_password', 'entity' => 'user', 'entity_id' => $id,
            ]);

            json_response(['ok' => true, 'message' => 'Password reset. Share it with ' . $target['name'] . ' — they will be asked to change it at sign-in.']);
            break;

        /* ---- Per-user permission overrides (the granular switch) -------- */
        case 'save_permissions':
            guard('users.assign_permissions');

            $target = $id ? user_find($conn, $id) : null;
            if (!$target) json_response(['ok' => false, 'message' => 'User not found.'], 404);
            if (!user_is_manageable($target)) {
                json_response(['ok' => false, 'message' => 'Only a super administrator can change an administrator account.'], 403);
            }
            if (!empty($target['role_is_super'])) {
                json_response(['ok' => false, 'message' => 'Super administrators bypass every permission check, so overrides would have no effect.'], 409);
            }

            $effects = (array) ($_POST['effect'] ?? []);
            $notes   = (array) ($_POST['note'] ?? []);
            $counts  = user_save_overrides($conn, $id, $effects, $notes);
            bump_permissions_version($conn);

            audit_log($conn, sprintf('Set permission overrides for "%s" — %d allowed, %d blocked',
                $target['name'], $counts['allowed'], $counts['denied']), [
                'permission' => 'users.assign_permissions', 'entity' => 'user', 'entity_id' => $id,
            ]);

            json_response([
                'ok'      => true,
                'message' => sprintf('Saved — %d extra allowed, %d blocked. It applies immediately, even to an open session.',
                    $counts['allowed'], $counts['denied']),
            ]);
            break;

        /* ---- Clear every override (back to the plain role) -------------- */
        case 'reset_permissions':
            guard('users.assign_permissions');

            $target = $id ? user_find($conn, $id) : null;
            if (!$target) json_response(['ok' => false, 'message' => 'User not found.'], 404);
            if (!user_is_manageable($target)) {
                json_response(['ok' => false, 'message' => 'Only a super administrator can change an administrator account.'], 403);
            }

            $stmt = mysqli_prepare($conn, 'DELETE FROM user_permissions WHERE user_id = ?');
            mysqli_stmt_bind_param($stmt, 'i', $id);
            mysqli_stmt_execute($stmt);
            bump_permissions_version($conn);

            audit_log($conn, 'Cleared all permission overrides for "' . $target['name'] . '"', [
                'permission' => 'users.assign_permissions', 'entity' => 'user', 'entity_id' => $id,
            ]);

            json_response(['ok' => true, 'message' => $target['name'] . ' is back to exactly what the ' . ($target['role_name'] ?? 'assigned') . ' role grants.']);
            break;

        /* ---- My own profile (no permission needed — it is your account) - */
        case 'update_profile':
            $me = auth_id();
            $data['role_id'] = (int) ($_SESSION['user']['role_id'] ?? 0);
            $data['status']  = 'active';

            $errors = [];
            if ($data['name'] === '')  $errors['name']  = 'Your name is required.';
            if ($data['email'] === '') {
                $errors['email'] = 'Email is required.';
            } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Enter a valid email address.';
            } elseif (user_email_taken($conn, $data['email'], $me)) {
                $errors['email'] = 'Another account already uses this email.';
            }
            if ($errors) json_response(['ok' => false, 'errors' => $errors]);

            $stmt = mysqli_prepare($conn, 'UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'sssi', $data['name'], $data['email'], $data['phone'], $me);
            mysqli_stmt_execute($stmt);

            auth_refresh_user($conn);
            audit_log($conn, 'Updated own profile', [
                'permission' => 'profile.update', 'entity' => 'user', 'entity_id' => $me,
            ]);

            json_response(['ok' => true, 'message' => 'Your profile has been updated.']);
            break;

        default:
            json_response(['ok' => false, 'message' => 'Unknown action.'], 400);
    }
}
