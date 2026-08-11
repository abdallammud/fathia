<?php
/**
 * Permission layer — resolution + the three enforcement helpers.
 * ---------------------------------------------------------------------------
 *   effective(user) = is_super ? EVERY permission
 *                   : (role grants ∪ user 'allow' overrides) − user 'deny' overrides
 *
 * DENY ALWAYS WINS. That is the "block this one action for this one person"
 * switch described in ACCESS_CONTROL_PLAN.md.
 *
 * The resolved set is cached in the session as a flat `code => true` map and
 * re-resolved whenever `permissions_version` changes (bumped by any role or
 * override edit), so a block reaches a live session without a re-login.
 *
 * Three helpers, one source of truth:
 *   can('invoices.delete')              bool          — view logic
 *   require_permission('invoices.delete')  403 page   — page guard
 *   guard('invoices.delete')               403 JSON   — AJAX guard
 * Only the last two are security; can() just stops the UI offering buttons
 * that would fail.
 */

require_once __DIR__ . '/utilities.php';

/* =========================================================================
 * The registry
 * ====================================================================== */

/** Every permission row, ordered for the matrix. Cached per request. */
function permission_all(mysqli $conn): array
{
    static $cache = null;
    if ($cache !== null) return $cache;

    $res = mysqli_query($conn, 'SELECT * FROM permissions ORDER BY sort_order ASC, id ASC');
    return $cache = mysqli_fetch_all($res, MYSQLI_ASSOC);
}

/** Permissions bucketed by `group_label`, in matrix order: [group => rows]. */
function permission_groups(mysqli $conn): array
{
    $groups = [];
    foreach (permission_all($conn) as $p) {
        $groups[$p['group_label']][] = $p;
    }
    return $groups;
}

/** All permission codes as a flat `code => true` map (what a super admin holds). */
function permission_code_map(mysqli $conn): array
{
    $map = [];
    foreach (permission_all($conn) as $p) $map[$p['code']] = true;
    return $map;
}

/** id => code lookup, used when saving the role matrix / user overrides. */
function permission_id_map(mysqli $conn): array
{
    $map = [];
    foreach (permission_all($conn) as $p) $map[(int) $p['id']] = $p['code'];
    return $map;
}

/* =========================================================================
 * Resolution
 * ====================================================================== */

/** Permission ids granted by a role. */
function role_permission_ids(mysqli $conn, int $roleId): array
{
    $stmt = mysqli_prepare($conn, 'SELECT permission_id FROM role_permissions WHERE role_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $roleId);
    mysqli_stmt_execute($stmt);
    $ids = [];
    foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $r) {
        $ids[] = (int) $r['permission_id'];
    }
    return $ids;
}

/** Permission codes granted by a role, as `code => true`. */
function role_permission_codes(mysqli $conn, int $roleId): array
{
    $stmt = mysqli_prepare($conn,
        'SELECT p.code FROM role_permissions rp
           JOIN permissions p ON p.id = rp.permission_id
          WHERE rp.role_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $roleId);
    mysqli_stmt_execute($stmt);
    $map = [];
    foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $r) {
        $map[$r['code']] = true;
    }
    return $map;
}

/**
 * Per-user overrides: [code => ['effect' => 'allow'|'deny', 'note' => …]].
 */
function user_overrides(mysqli $conn, int $userId): array
{
    $stmt = mysqli_prepare($conn,
        'SELECT p.code, up.permission_id, up.effect, up.note
           FROM user_permissions up
           JOIN permissions p ON p.id = up.permission_id
          WHERE up.user_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $map = [];
    foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $r) {
        $map[$r['code']] = [
            'permission_id' => (int) $r['permission_id'],
            'effect'        => $r['effect'],
            'note'          => $r['note'],
        ];
    }
    return $map;
}

/**
 * The whole rule in one function: resolve a user's effective permissions to a
 * flat `code => true` map. Returns [] for an unknown user.
 */
function resolve_permissions(mysqli $conn, int $userId): array
{
    $stmt = mysqli_prepare($conn,
        'SELECT u.role_id, r.is_super
           FROM users u LEFT JOIN roles r ON r.id = u.role_id
          WHERE u.id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$row) return [];

    // Super admins hold everything — the lock-out safety valve.
    if ((int) $row['is_super'] === 1) return permission_code_map($conn);

    $map = $row['role_id'] !== null ? role_permission_codes($conn, (int) $row['role_id']) : [];

    foreach (user_overrides($conn, $userId) as $code => $o) {
        if ($o['effect'] === 'allow') {
            $map[$code] = true;
        } else {
            unset($map[$code]);          // deny wins over anything the role grants
        }
    }
    return $map;
}

/* =========================================================================
 * Version counter — makes a change land in a live session
 * ====================================================================== */

/** Current permissions version (stored in `settings`). */
function permissions_version(mysqli $conn): int
{
    try {
        $res = mysqli_query($conn, "SELECT `value` FROM settings WHERE `key` = 'permissions_version' LIMIT 1");
        $row = $res ? mysqli_fetch_assoc($res) : null;
        return (int) ($row['value'] ?? 0);
    } catch (mysqli_sql_exception $e) {
        return 0;
    }
}

/**
 * Bump the counter after any role/override/user-role change. Every live
 * session notices the mismatch on its next request and re-resolves.
 */
function bump_permissions_version(mysqli $conn): void
{
    try {
        mysqli_query($conn,
            "INSERT INTO settings (`key`, `value`) VALUES ('permissions_version', '1')
             ON DUPLICATE KEY UPDATE `value` = CAST(`value` AS UNSIGNED) + 1");
    } catch (mysqli_sql_exception $e) {
        // Never let an audit/versioning failure break the action itself.
    }
}

/* =========================================================================
 * The three enforcement helpers
 * ====================================================================== */

/** Does the signed-in user hold this permission? Session-only, no queries. */
function can(string $code): bool
{
    $user = $_SESSION['user'] ?? null;
    if (!$user) return false;
    if (!empty($user['is_super'])) return true;
    return !empty($_SESSION['perms'][$code]);
}

/** True when the user holds at least one of the codes. */
function can_any(array $codes): bool
{
    foreach ($codes as $code) if (can($code)) return true;
    return false;
}

/** The signed-in user's whole permission map (for the profile screen). */
function my_permissions(): array
{
    return $_SESSION['perms'] ?? [];
}

/**
 * Page guard. Renders a 403 page and stops when the permission is missing.
 * Every denied attempt is written to the audit trail.
 */
function require_permission(string $code, string $message = ''): void
{
    if (can($code)) return;

    global $conn;
    if (isset($conn)) {
        audit_log($conn, 'Blocked page access: ' . $code, [
            'permission' => $code,
            'outcome'    => 'denied',
        ]);
    }
    render_forbidden($message !== '' ? $message : 'You do not have permission to open this page.');
}

/**
 * AJAX guard — the line that actually blocks a determined user, because the
 * backends under includes/ are directly reachable files. Every branch of every
 * action router opens with this.
 */
function guard(string $code): void
{
    if (can($code)) return;

    global $conn;
    if (isset($conn)) {
        audit_log($conn, 'Blocked action: ' . $code, [
            'permission' => $code,
            'outcome'    => 'denied',
        ]);
    }
    json_response([
        'ok'      => false,
        'message' => 'You do not have permission to perform this action.',
    ], 403);
}

/** Render a styled 403 page inside the app shell and stop. */
function render_forbidden(string $message = 'You do not have permission to do that.'): void
{
    http_response_code(403);
    $page_title  = 'Not allowed';
    $active_menu = '';
    require_once __DIR__ . '/layout/header.php';
    ?>
    <div class="card">
        <div class="empty">
            <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            <h3 class="text-brand-800 font-semibold mb-1">403 — Not allowed</h3>
            <p class="max-w-md mx-auto mb-4"><?= e($message) ?></p>
            <p class="text-xs mb-4">If you need this access, ask an administrator to grant it.</p>
            <a href="<?= url('dashboard') ?>" class="btn btn-primary btn-sm">Back to dashboard</a>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/layout/footer.php';
    exit;
}
