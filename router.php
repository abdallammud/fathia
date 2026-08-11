<?php
/**
 * Dev router for the PHP built-in server (which ignores .htaccess).
 * ---------------------------------------------------------------------------
 * Serve the app with clean URLs locally by pointing `php -S` at this file:
 *
 *   # from the folder that CONTAINS the app folder (so /<app>/... resolves):
 *   php -S localhost:8000 -t . fathia_sys/router.php
 *
 *   then open  http://localhost:8000/fathia_sys/dashboard
 *
 * ./start.sh does exactly this for you. BASE_URL works out the /<app> prefix
 * from the server's document root, so nothing needs editing per environment.
 *
 * It serves real files (assets, AJAX backends) directly and sends everything
 * else to the front controller, which self-routes from the URL path.
 * (In production, Apache + .htaccess does this job — router.php isn't used.)
 */

$uri  = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$root = $_SERVER['DOCUMENT_ROOT'] ?? getcwd();
$file = realpath($root . $uri);

// Let the built-in server serve any real file that lives under the docroot.
if ($file && is_file($file) && str_starts_with($file, realpath($root))) {
    return false;
}

// Everything else -> the app front controller.
require __DIR__ . '/index.php';
