<?php
/**
 * Fathia Events Management System
 * Global configuration
 * ---------------------------------------------------------------------------
 * Edit the values in this file only. Everything else derives from here.
 */

// ---- Environment ----------------------------------------------------------
define('APP_ENV', 'development');          // 'development' | 'production'
define('APP_NAME', 'Fathia Events');
define('APP_TAGLINE', 'Events Management System');

// ---- Database credentials -------------------------------------------------
// 127.0.0.1 (not 'localhost') forces a TCP connection, so DB_PORT is honoured.
//   3306 – XAMPP's own MySQL: the server phpMyAdmin manages. Use this when
//          running the app under Apache at http://localhost/…  (the default).
//   3307 – the private MariaDB that ./start.sh launches for `php -S` dev work.
//          It has its OWN data directory, so databases there are invisible to
//          phpMyAdmin. Only switch to 3307 if you started the app that way.
define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'fathia_sys');
define('DB_PORT', 3306);

// ---- Paths & URLs ---------------------------------------------------------
// BASE_URL is the web root of the app: the URL prefix every in-app link is
// built on. It is DETECTED, not hard-coded, so the app runs unchanged from
// any folder — /fathia_sys, /projects/2026/fathia_sys, or a domain root ('').
// Nothing here needs editing when the app moves. To force a value anyway
// (reverse proxy, sub-domain mounted at a path), set the APP_BASE_URL
// environment variable, e.g. SetEnv APP_BASE_URL /app in Apache config.
define('BASE_PATH', dirname(__DIR__));      // filesystem root (…/fathia_sys)

/**
 * Work out the app's URL prefix by subtracting the web document root from the
 * app's own directory on disk.
 *
 *   app dir  /Applications/XAMPP/xamppfiles/htdocs/projects/2026/fathia_sys
 *   doc root /Applications/XAMPP/xamppfiles/htdocs
 *   -------------------------------------------------------------------
 *   BASE_URL /projects/2026/fathia_sys
 *
 * The doc root is preferably derived by comparing SCRIPT_FILENAME (disk path)
 * with SCRIPT_NAME (URL path): that stays correct under Alias / UserDir /
 * VirtualDocumentRoot, where $_SERVER['DOCUMENT_ROOT'] can be misleading. The
 * DOCUMENT_ROOT value is the fallback (it is what `php -S` reports).
 */
function detect_base_url(): string
{
    $override = getenv('APP_BASE_URL');
    if ($override === false) $override = $_SERVER['APP_BASE_URL'] ?? false;
    if (is_string($override)) return rtrim(trim($override), '/');

    $norm = static fn($p) => rtrim(str_replace('\\', '/', (string) $p), '/');

    $appDir = $norm(BASE_PATH);
    $script = $norm($_SERVER['SCRIPT_FILENAME'] ?? '');
    $urlPath = $norm($_SERVER['SCRIPT_NAME'] ?? '');

    $roots = [];
    if ($script !== '' && $urlPath !== '' && str_ends_with($script, $urlPath)) {
        $roots[] = $norm(substr($script, 0, -strlen($urlPath)));
    }
    $roots[] = $norm($_SERVER['DOCUMENT_ROOT'] ?? '');

    foreach ($roots as $root) {
        if ($root === '') continue;
        foreach ([[$appDir, $root], [$norm(realpath(BASE_PATH)), $norm(realpath($root))]] as [$dir, $rt]) {
            if ($rt !== '' && $dir !== '' && str_starts_with($dir . '/', $rt . '/')) {
                return rtrim(substr($dir, strlen($rt)), '/');
            }
        }
    }

    // App lives outside the document root (or CLI): assume it is served at /.
    return '';
}

define('BASE_URL', detect_base_url());      // no trailing slash; '' at a domain root
define('ASSETS_URL', BASE_URL . '/assets');

// ---- Routing --------------------------------------------------------------
// The whole app is served through the front controller (index.php). Links are
// built with url() in utilities.php.
//   CLEAN_URLS = true  -> pretty paths like /customers/view/2  (needs .htaccess
//                         + Apache mod_rewrite).
//   CLEAN_URLS = false -> query-string paths like index.php?menu=customers&
//                         action=view&id=2 (works everywhere, incl. `php -S`).
define('CLEAN_URLS', true);

// ---- Localisation ---------------------------------------------------------
define('CURRENCY', '$');                    // displayed currency symbol
define('CURRENCY_CODE', 'USD');
define('DATE_FMT', 'd M Y');                // e.g. 28 Jul 2026
define('DATETIME_FMT', 'd M Y, H:i');
define('DEFAULT_TAX_RATE', 16);             // % VAT applied on quotes/invoices

// ---- Authentication & sessions --------------------------------------------
// See ACCESS_CONTROL_PLAN.md §5. Set a timeout to 0 to disable it.
define('SESSION_IDLE_TIMEOUT', 1800);       // sign out after 30 min of inactivity
define('SESSION_MAX_LIFETIME', 43200);      // …and after 12 h regardless
define('LOGIN_MAX_ATTEMPTS', 5);            // failures per email/IP…
define('LOGIN_ATTEMPT_WINDOW', 900);        // …within 15 min triggers a lockout
define('PASSWORD_MIN_LENGTH', 8);

// ---- Error reporting (driven by APP_ENV) ----------------------------------
if (APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}

date_default_timezone_set('Africa/Nairobi');

// Start the session for flash messages / auth.
// HttpOnly keeps the cookie away from JavaScript, SameSite=Lax blocks it on
// cross-site POSTs (CSRF defence in depth), Secure is set whenever the request
// is already over HTTPS.
if (session_status() === PHP_SESSION_NONE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => (BASE_URL === '' ? '/' : BASE_URL . '/'),
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $https,
    ]);
    session_name('FATHIASESSID');
    session_start();
}
