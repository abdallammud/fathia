<?php
/**
 * Authentication — sign in / sign out, the session guard, and session state.
 * ---------------------------------------------------------------------------
 * What happens on a successful sign-in:
 *   1. Throttle check (login_attempts) — 5 failures in 15 minutes locks out.
 *   2. password_verify() + password_needs_rehash() upgrade.
 *   3. session_regenerate_id(true) — closes session fixation.
 *   4. The effective permission set is resolved once and cached in the session.
 *
 * What happens on every subsequent request (require_login):
 *   • no session            -> auth/login.php
 *   • idle too long         -> signed out
 *   • account suspended     -> signed out immediately
 *   • permissions changed   -> the cached map is re-resolved (no re-login)
 *   • must_change_password  -> auth/password.php, before any page loads
 */

require_once __DIR__ . '/permission.php';
require_once __DIR__ . '/audit.php';

/* =========================================================================
 * Session state
 * ====================================================================== */

/** The signed-in user (session snapshot), or null. */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/** Signed-in user id, or 0 when signed out. */
function auth_id(): int
{
    return (int) ($_SESSION['user']['id'] ?? 0);
}

/** Is the signed-in user a super administrator? */
function is_super(): bool
{
    return !empty($_SESSION['user']['is_super']);
}

/** Fetch a user row joined to its role. */
function auth_user_row(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn,
        'SELECT u.*, r.name AS role_name, r.slug AS role_slug, r.is_super
           FROM users u LEFT JOIN roles r ON r.id = u.role_id
          WHERE u.id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
}

/** Same, by email. */
function auth_user_by_email(mysqli $conn, string $email): ?array
{
    $stmt = mysqli_prepare($conn,
        'SELECT u.*, r.name AS role_name, r.slug AS role_slug, r.is_super
           FROM users u LEFT JOIN roles r ON r.id = u.role_id
          WHERE u.email = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
}

/** Put a freshly authenticated user into the session (with a new session id). */
function auth_start_session(mysqli $conn, array $row): void
{
    session_regenerate_id(true);

    $_SESSION['user'] = [
        'id'                   => (int) $row['id'],
        'name'                 => $row['name'],
        'email'                => $row['email'],
        'phone'                => $row['phone'],
        'role_id'              => $row['role_id'] !== null ? (int) $row['role_id'] : null,
        'role'                 => $row['role_name'] ?? 'No role',
        'role_slug'            => $row['role_slug'] ?? '',
        'is_super'             => (int) ($row['is_super'] ?? 0),
        'must_change_password' => (int) $row['must_change_password'],
    ];
    $_SESSION['login_at']  = time();
    $_SESSION['last_seen'] = time();
    auth_refresh_permissions($conn);
}

/** Re-resolve and cache the effective permission map for the signed-in user. */
function auth_refresh_permissions(mysqli $conn): void
{
    $id = auth_id();
    if (!$id) return;
    $_SESSION['perms']         = resolve_permissions($conn, $id);
    $_SESSION['perms_version'] = permissions_version($conn);
}

/** Refresh the cached session snapshot after the user edits their own profile. */
function auth_refresh_user(mysqli $conn): void
{
    $row = auth_user_row($conn, auth_id());
    if (!$row) return;
    $_SESSION['user'] = array_merge($_SESSION['user'], [
        'name'                 => $row['name'],
        'email'                => $row['email'],
        'phone'                => $row['phone'],
        'role_id'              => $row['role_id'] !== null ? (int) $row['role_id'] : null,
        'role'                 => $row['role_name'] ?? 'No role',
        'role_slug'            => $row['role_slug'] ?? '',
        'is_super'             => (int) ($row['is_super'] ?? 0),
        'must_change_password' => (int) $row['must_change_password'],
    ]);
}

/** Clear the session (keeping it alive so a flash message survives). */
function auth_logout(?mysqli $conn = null, string $message = '', string $type = 'info'): void
{
    if ($conn && current_user()) {
        audit_log($conn, 'Signed out', ['permission' => 'auth.logout', 'entity' => 'user', 'entity_id' => auth_id()]);
    }
    $_SESSION = [];
    session_regenerate_id(true);
    if ($message !== '') set_flash($type, $message);
}

/* =========================================================================
 * Sign in  (+ throttling)
 * ====================================================================== */

/** Record one login attempt for throttling. */
function login_record_attempt(mysqli $conn, string $email, bool $successful): void
{
    try {
        $ip = client_ip();
        $ok = $successful ? 1 : 0;
        $stmt = mysqli_prepare($conn, 'INSERT INTO login_attempts (email, ip, successful) VALUES (?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'ssi', $email, $ip, $ok);
        mysqli_stmt_execute($stmt);
    } catch (mysqli_sql_exception $e) {
        // Throttling is best-effort; never block a legitimate sign-in on it.
    }
}

/** Clear the failure history for an email once they get in. */
function login_clear_attempts(mysqli $conn, string $email): void
{
    try {
        $stmt = mysqli_prepare($conn, 'DELETE FROM login_attempts WHERE email = ? AND successful = 0');
        mysqli_stmt_bind_param($stmt, 's', $email);
        mysqli_stmt_execute($stmt);
    } catch (mysqli_sql_exception $e) {
    }
}

/**
 * Seconds remaining on a lockout, or 0 when not locked.
 * LOGIN_MAX_ATTEMPTS failures against this email, *or* the same number from
 * this IP, inside LOGIN_ATTEMPT_WINDOW seconds locks further attempts until the
 * window clears. The two are counted separately on purpose: mixing them would
 * let one mistyped address and one wrong password add up to a lockout.
 */
function login_lock_seconds(mysqli $conn, string $email): int
{
    try {
        $ip     = client_ip();
        $window = LOGIN_ATTEMPT_WINDOW;
        $stmt = mysqli_prepare($conn,
            "SELECT COALESCE(SUM(email = ?), 0) AS by_email,
                    COALESCE(SUM(ip = ?), 0)    AS by_ip,
                    COALESCE(MAX(UNIX_TIMESTAMP(attempted_at)), 0) AS last_at
               FROM login_attempts
              WHERE successful = 0 AND (email = ? OR ip = ?)
                AND attempted_at > (NOW() - INTERVAL ? SECOND)");
        mysqli_stmt_bind_param($stmt, 'ssssi', $email, $ip, $email, $ip, $window);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        $worst = max((int) $row['by_email'], (int) $row['by_ip']);
        if ($worst < LOGIN_MAX_ATTEMPTS) return 0;

        return max(((int) $row['last_at'] + LOGIN_ATTEMPT_WINDOW) - time(), 0);
    } catch (mysqli_sql_exception $e) {
        return 0;
    }
}

/**
 * Attempt a sign-in. Returns ['ok' => bool, 'message' => string].
 * Error messages stay generic on purpose — they must not reveal whether an
 * email exists.
 */
function auth_attempt(mysqli $conn, string $email, string $password): array
{
    $generic = 'Invalid email or password.';

    $locked = login_lock_seconds($conn, $email);
    if ($locked > 0) {
        $minutes = max(1, (int) ceil($locked / 60));
        audit_log($conn, 'Sign-in blocked by lockout: ' . $email, ['permission' => 'auth.login', 'outcome' => 'denied']);
        return ['ok' => false, 'message' => "Too many failed attempts. Try again in {$minutes} minute" . ($minutes > 1 ? 's' : '') . '.'];
    }

    if ($email === '' || $password === '') {
        return ['ok' => false, 'message' => $generic];
    }

    $row = auth_user_by_email($conn, $email);

    if (!$row || !password_verify($password, $row['password_hash'])) {
        login_record_attempt($conn, $email, false);
        audit_log($conn, 'Failed sign-in: ' . $email, [
            'permission' => 'auth.login',
            'outcome'    => 'failed',
            'user_id'    => $row['id'] ?? null,
        ]);
        return ['ok' => false, 'message' => $generic];
    }

    if ($row['status'] !== 'active') {
        login_record_attempt($conn, $email, false);
        audit_log($conn, 'Sign-in refused, account suspended: ' . $email, [
            'permission' => 'auth.login', 'outcome' => 'denied', 'user_id' => (int) $row['id'],
        ]);
        return ['ok' => false, 'message' => 'This account has been suspended. Please contact an administrator.'];
    }

    // Upgrade an old hash transparently.
    if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($conn, 'UPDATE users SET password_hash = ? WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'si', $newHash, $row['id']);
        mysqli_stmt_execute($stmt);
    }

    login_record_attempt($conn, $email, true);
    login_clear_attempts($conn, $email);

    $ip = client_ip();
    $stmt = mysqli_prepare($conn, 'UPDATE users SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $ip, $row['id']);
    mysqli_stmt_execute($stmt);

    auth_start_session($conn, $row);
    audit_log($conn, 'Signed in', ['permission' => 'auth.login', 'entity' => 'user', 'entity_id' => (int) $row['id']]);

    return ['ok' => true, 'message' => 'Welcome back, ' . $row['name'] . '.'];
}

/* =========================================================================
 * Password rules
 * ====================================================================== */

/**
 * Validate a new password + confirmation.
 * Returns [field => message] (empty when the password is acceptable).
 */
function password_validate(string $password, string $confirm, string $field = 'password'): array
{
    $errors = [];
    if (strlen($password) < PASSWORD_MIN_LENGTH) {
        $errors[$field] = 'Use at least ' . PASSWORD_MIN_LENGTH . ' characters.';
    } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors[$field] = 'Use a mix of letters and numbers.';
    } elseif ($confirm !== '' && $password !== $confirm) {
        $errors[$field . '_confirm'] = 'The two passwords do not match.';
    }
    return $errors;
}

/* =========================================================================
 * The session guard
 * ====================================================================== */

/**
 * Re-check the account against the database once per request: suspension,
 * role change and permission-version bumps all land here, so an administrator's
 * change reaches an open session without waiting for a logout.
 */
function auth_sync(mysqli $conn, bool $json = false): void
{
    static $done = false;
    if ($done || !auth_id()) return;
    $done = true;

    $row = auth_user_row($conn, auth_id());

    // Account deleted or suspended mid-session — end it here.
    if (!$row || $row['status'] !== 'active') {
        $message = $row ? 'Your account has been suspended.' : 'Your account is no longer available.';
        auth_logout($row ? $conn : null, $message, 'warning');
        if ($json) json_response(['ok' => false, 'message' => $message], 401);
        redirect('auth/login.php');
    }

    $roleChanged    = (int) ($_SESSION['user']['role_id'] ?? 0) !== (int) ($row['role_id'] ?? 0);
    $versionChanged = ($_SESSION['perms_version'] ?? -1) !== permissions_version($conn);

    $_SESSION['user']['name']                 = $row['name'];
    $_SESSION['user']['email']                = $row['email'];
    $_SESSION['user']['phone']                = $row['phone'];
    $_SESSION['user']['role_id']              = $row['role_id'] !== null ? (int) $row['role_id'] : null;
    $_SESSION['user']['role']                 = $row['role_name'] ?? 'No role';
    $_SESSION['user']['role_slug']            = $row['role_slug'] ?? '';
    $_SESSION['user']['is_super']             = (int) ($row['is_super'] ?? 0);
    $_SESSION['user']['must_change_password'] = (int) $row['must_change_password'];

    if ($roleChanged || $versionChanged) {
        auth_refresh_permissions($conn);
    }
}

/**
 * Page guard — called by the front controller and by the shared header.
 * Not authenticated (or no longer allowed to be) → off to the login screen.
 *
 * The forced-password-change screen defines AUTH_PASSWORD_SCREEN before
 * including the layout, so it is exempt from its own redirect.
 */
function require_login(): void
{
    global $conn;

    if (!current_user()) {
        $_SESSION['intended'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect('auth/login.php');
    }

    // Idle timeout, then absolute session lifetime.
    $idle = time() - (int) ($_SESSION['last_seen'] ?? time());
    if (SESSION_IDLE_TIMEOUT > 0 && $idle > SESSION_IDLE_TIMEOUT) {
        auth_logout($conn, 'You were signed out after a period of inactivity.', 'info');
        redirect('auth/login.php');
    }
    $age = time() - (int) ($_SESSION['login_at'] ?? time());
    if (SESSION_MAX_LIFETIME > 0 && $age > SESSION_MAX_LIFETIME) {
        auth_logout($conn, 'Your session expired. Please sign in again.', 'info');
        redirect('auth/login.php');
    }
    $_SESSION['last_seen'] = time();

    if (isset($conn)) auth_sync($conn);

    if (!empty($_SESSION['user']['must_change_password']) && !defined('AUTH_PASSWORD_SCREEN')) {
        redirect('auth/password.php');
    }
}

/**
 * Guard for the AJAX backends under includes/: JSON 401 instead of a redirect.
 * Permission checks still go through guard(); this only asserts a session.
 */
function require_login_json(): void
{
    global $conn;

    if (!current_user()) {
        json_response(['ok' => false, 'message' => 'Your session has ended. Please sign in again.'], 401);
    }
    if (isset($conn)) auth_sync($conn, true);
    $_SESSION['last_seen'] = time();
}
