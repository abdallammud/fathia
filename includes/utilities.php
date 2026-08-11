<?php
/**
 * Shared helper functions used across every module.
 * Pure, reusable, side-effect-light utilities live here.
 */

require_once __DIR__ . '/config.php';

/* -------------------------------------------------------------------------
 * Input / output safety
 * ---------------------------------------------------------------------- */

/** Escape a value for safe output inside HTML. */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Trim + return a POST/GET field, or a default when absent. */
function input(string $key, $default = '', string $method = 'POST')
{
    $bag = $method === 'GET' ? $_GET : $_POST;
    return isset($bag[$key]) ? trim((string) $bag[$key]) : $default;
}

/** Escape a raw string for a SQL statement (fallback; prefer prepared stmts). */
function clean($conn, $value): string
{
    return mysqli_real_escape_string($conn, trim((string) $value));
}

/* -------------------------------------------------------------------------
 * Navigation / flash messages
 * ---------------------------------------------------------------------- */

/**
 * Redirect and stop. Accepts:
 *   - a full URL           (http…)                -> used as-is
 *   - an absolute path     (/fathia_sys/customers, e.g. from url()) -> used as-is
 *   - an app-relative path (auth/login.php)       -> prefixed with BASE_URL
 */
function redirect(string $path): void
{
    if (str_starts_with($path, 'http') || str_starts_with($path, '/')) {
        $url = $path;
    } else {
        $url = BASE_URL . '/' . ltrim($path, '/');
    }
    header('Location: ' . $url);
    exit;
}

/** Queue a one-time flash message. Types: success | error | warning | info. */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** Pull and clear all queued flash messages. */
function get_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

/* -------------------------------------------------------------------------
 * CSRF protection
 * ---------------------------------------------------------------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Hidden input to drop inside every form. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

/** Validate a submitted token; on failure, flash + redirect back. */
function csrf_verify(?string $token): bool
{
    return is_string($token) && hash_equals($_SESSION['csrf'] ?? '', $token);
}

/* -------------------------------------------------------------------------
 * Assets
 * ---------------------------------------------------------------------- */

/**
 * URL for a file under /assets, stamped with its modification time so a changed
 * stylesheet or script is never served from a stale browser cache.
 *   asset('js/customers.js') -> /fathia_sys/assets/js/customers.js?v=1754300000
 *
 * Every module keeps its JavaScript in assets/js/{module}.js and asks for it by
 * setting $page_scripts before the header is included; footer.php prints the
 * tags. No view file carries JavaScript of its own.
 *   $page_scripts = [asset('js/customers.js')];
 */
function asset(string $path): string
{
    $path  = ltrim($path, '/');
    $file  = dirname(__DIR__) . '/assets/' . $path;
    $stamp = is_file($file) ? filemtime($file) : 0;

    return ASSETS_URL . '/' . $path . ($stamp ? '?v=' . $stamp : '');
}

/* ----------------------------------------------------------------------
 * Formatting
 * ---------------------------------------------------------------------- */

/**
 * The display currency symbol. The `currency` row in `settings` (edited on the
 * Settings screen) wins; CURRENCY in config.php is the fallback for the
 * handful of contexts with no database — the login screen, CLI, a half-migrated
 * install. Resolved once per request.
 */
function app_currency(): string
{
    static $symbol = null;
    if ($symbol !== null) return $symbol;

    $conn = $GLOBALS['conn'] ?? null;
    return $symbol = ($conn instanceof mysqli)
        ? (string) setting($conn, 'currency', CURRENCY)
        : CURRENCY;
}

/**
 * Money: 1234.5 -> "$1,234.50".
 * A symbol made of letters reads better with a space ("KSh 1,234.50"); a sign
 * like $ or € sits flush against the figure.
 *
 * A negative carries its sign OUTSIDE the symbol — "-$153.40", not "$-153.40",
 * which is where a reader looks for it. Most figures in the app cannot go
 * negative (an amount is validated as > 0), but a net one can: the profit &
 * loss and the dashboard's month net are both a subtraction.
 */
function money($amount): string
{
    $amount = (float) $amount;
    $symbol = app_currency();
    $gap    = ($symbol !== '' && ctype_alpha(substr($symbol, -1))) ? ' ' : '';
    $sign   = $amount < 0 ? '-' : '';

    return $sign . $symbol . $gap . number_format(abs($amount), 2);
}

/**
 * A figure written out in words, for the payment receipt:
 *   amount_in_words(1234.50, 'USD') -> "One thousand two hundred and thirty-four
 *                                       USD and fifty cents only"
 *
 * Why a receipt needs it: figures on a printed document can be altered by hand
 * after it leaves the office — words cannot, which is why cheques have carried
 * both for a century. It is also what a customer compares against their own
 * record when the two disagree.
 *
 * Written out rather than using NumberFormatter: intl is a non-default PHP
 * extension, and the app is built to run on plain shared hosting (BUILD_PLAN
 * §1). Negatives cannot occur — a payment amount is validated as > 0 — but are
 * handled rather than silently mangled.
 */
function amount_in_words(float $amount, string $currencyCode = ''): string
{
    $units = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine',
              'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen',
              'seventeen', 'eighteen', 'nineteen'];
    $tens  = [2 => 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    /** 0–999 in words. Recursive on the hundreds. */
    $small = function (int $n) use (&$small, $units, $tens): string {
        if ($n < 20)  return $units[$n];
        if ($n < 100) {
            $rest = $n % 10;
            return $tens[intdiv($n, 10)] . ($rest ? '-' . $units[$rest] : '');
        }
        $rest = $n % 100;
        // "and" before the remainder is the British reading, and the one the
        // rest of the app's copy uses.
        return $units[intdiv($n, 100)] . ' hundred' . ($rest ? ' and ' . $small($rest) : '');
    };

    $negative = $amount < 0;
    $amount   = round(abs($amount), 2);
    $whole    = (int) floor($amount);
    // round(), not (int) cast: 0.70 subtracted from its whole part comes out as
    // 0.69999… in binary floating point, and truncating it would print a
    // receipt for sixty-nine cents.
    $cents    = (int) round(($amount - $whole) * 100);

    $chunks = [];
    foreach ([1000000000 => 'billion', 1000000 => 'million', 1000 => 'thousand'] as $size => $name) {
        if ($whole >= $size) {
            $chunks[] = $small(intdiv($whole, $size)) . ' ' . $name;
            $whole   %= $size;
        }
    }
    if ($whole > 0) {
        // "one thousand and five", but "one thousand two hundred".
        $chunks[] = ($chunks && $whole < 100 ? 'and ' : '') . $small($whole);
    }

    $words = $chunks ? implode(' ', $chunks) : 'zero';
    $code  = trim($currencyCode);
    if ($code !== '') $words .= ' ' . $code;
    if ($cents > 0)   $words .= ' and ' . $small($cents) . ' cent' . ($cents === 1 ? '' : 's');

    return ucfirst(($negative ? 'minus ' : '') . $words) . ' only';
}

/**
 * A quantity with its unit of measure, as shown on quotation & invoice lines:
 *   qty_unit(12.02, 'Hour') -> "12.02 Hour"
 *   qty_unit(3.00,  'each') -> "3 each"
 *   qty_unit(3.00,  '')     -> "3"
 * Trailing zeros are dropped so whole numbers read cleanly. The unit lives on
 * the catalogue item, so a custom line has none and the figure stands alone.
 */
function qty_unit($quantity, ?string $unit = ''): string
{
    $figure = rtrim(rtrim(number_format((float) $quantity, 2), '0'), '.');
    $unit   = trim((string) $unit);

    return $unit !== '' ? $figure . ' ' . $unit : $figure;
}

/**
 * Normalise a user-entered date to the Y-m-d a DATE column needs, or null when
 * it is blank or unreadable. Date fields are Pikaday-backed TEXT inputs (see
 * [data-datepicker] in app.js), not type="date", so the browser no longer
 * guarantees the format — everything typed goes through here first.
 */
function iso_date(?string $raw): ?string
{
    $raw = trim((string) $raw);
    $ts  = $raw !== '' ? strtotime($raw) : false;
    return $ts === false ? null : date('Y-m-d', $ts);
}

/** Format a date string using the app default format. */
function fdate(?string $date, string $fmt = DATE_FMT): string
{
    if (empty($date) || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') {
        return '—';
    }
    return date($fmt, strtotime($date));
}

/**
 * Build a document number, e.g. INV-2026-0007.
 * $prefix e.g. 'INV', 'QUO'; $number the running integer.
 */
function doc_number(string $prefix, int $number, int $pad = 4): string
{
    return sprintf('%s-%s-%s', $prefix, date('Y'), str_pad((string) $number, $pad, '0', STR_PAD_LEFT));
}

/**
 * Print a chart: the canvas plus its spec, as the JSON island assets/js/
 * charts.js reads. Keeps this file's rule intact — no view carries JavaScript,
 * only data.
 *
 *   chart_canvas('revenueChart', [
 *       'type'   => 'bar',
 *       'labels' => ['Jan', 'Feb'],
 *       'datasets' => [['label' => 'Received', 'data' => [10, 20]]],
 *       'money'  => true,
 *   ]);
 *
 * The page must ask for the library by setting $page_charts = true before the
 * header, or nothing draws. An empty `datasets` renders $empty instead of a
 * blank rectangle — "nothing happened in this period" is an answer.
 */
function chart_canvas(string $id, array $spec, string $empty = 'Nothing to chart for this period.', string $class = 'chart-box'): void
{
    $hasData = false;
    foreach ($spec['datasets'] ?? [] as $set) {
        if (array_filter((array) ($set['data'] ?? []), fn($v) => (float) $v != 0.0)) { $hasData = true; break; }
    }

    echo '<div class="' . e($class) . '">';
    if (!$hasData) {
        echo '<p class="chart-empty">' . e($empty) . '</p>';
    } else {
        echo '<canvas data-chart id="' . e($id) . '"></canvas>';
        echo '<script type="application/json" data-chart-for="' . e($id) . '">'
           . json_encode($spec, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
           . '</script>';
    }
    echo '</div>';
}

/**
 * The icon library the KPI cards draw from — a name to an SVG path `d`, in the
 * same Heroicons-outline style as the sidebar and every other icon in the app.
 *
 * Named rather than pasted: the same figure appears on the dashboard and on its
 * own register (money received is a card on both), and the two have to carry
 * the same picture or the pair stops reading as one system. Anything unknown
 * falls back to the chart glyph rather than rendering an empty box.
 *
 * See includes/layout/statCards.php, which is the only caller.
 */
function stat_icon(string $name): string
{
    $icons = [
        'revenue'     => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8V7m0 9v1M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        'expense'     => 'M12 8v8m0 0l3-3m-3 3l-3-3M4 6a2 2 0 012-2h12a2 2 0 012 2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V6z',
        'outstanding' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
        'customers'   => 'M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-2a4 4 0 10-4-4 4 4 0 004 4zm6 0a4 4 0 10-3-6.7',
        'invoice'     => 'M9 14l2 2 4-4m1 8H8a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
        'quote'       => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
        'payment'     => 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z',
        'receipt'     => 'M9 14h6m-6-4h6m3 10l-2-1-2 1-2-1-2 1-2-1-2 1V5a2 2 0 012-2h8a2 2 0 012 2v15z',
        'wallet'      => 'M3 7a2 2 0 012-2h12a2 2 0 012 2m0 0v10a2 2 0 01-2 2H5a2 2 0 01-2-2V7m16 0h2v4h-4a2 2 0 010-4h2z',
        'chart'       => 'M9 17V9m4 8V5m4 12v-5M4 20h16',
        'trend'       => 'M3 17l6-6 4 4 7-8m0 0h-5m5 0v5',
        'profit'      => 'M12 3v18m5-14H9.5a2.5 2.5 0 000 5h5a2.5 2.5 0 010 5H6',
        'average'     => 'M4 18v-6m5 6V8m5 10v-4m5 4V6',
        'clock'       => 'M12 8v4l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z',
        'tag'         => 'M7 7h.01M3 5v5.586a1 1 0 00.293.707l8.414 8.414a1 1 0 001.414 0l5.586-5.586a1 1 0 000-1.414L10.293 4.293A1 1 0 009.586 4H4a1 1 0 00-1 1z',
        'folder'      => 'M3 7a2 2 0 012-2h4l2 2h7a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z',
        'alert'       => 'M12 9v2m0 4h.01M4.93 19h14.14a2 2 0 001.74-3L13.74 4a2 2 0 00-3.48 0L3.19 16a2 2 0 001.74 3z',
        'check'       => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
        'users'       => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM6 21v-1a6 6 0 0112 0v1',
    ];

    return $icons[$name] ?? $icons['chart'];
}

/** A coloured status pill class map, used by list/show views. */
function status_badge(string $status): string
{
    $map = [
        'paid'      => 'badge-success',
        'partial'   => 'badge-warning',
        'unpaid'    => 'badge-muted',
        // Not a stored status — a view of an unpaid invoice past its due date.
        // See invoice_is_overdue() / invoice_badge() in includes/invoice.php.
        'overdue'   => 'badge-danger',
        'draft'     => 'badge-muted',
        'sent'      => 'badge-info',
        'accepted'  => 'badge-success',
        'declined'  => 'badge-danger',
        'converted' => 'badge-info',
        'active'    => 'badge-success',
        'inactive'  => 'badge-muted',
    ];
    $cls = $map[strtolower($status)] ?? 'badge-muted';
    return '<span class="badge ' . $cls . '">' . e(ucfirst($status)) . '</span>';
}

/* -------------------------------------------------------------------------
 * Pagination
 * ----------------------------------------------------------------------
 * Every list in the app pages the same way: a `?p=` in the query string, a
 * LIMIT/OFFSET on the model call (each *_list() already takes both), and the
 * shared strip from includes/layout/pagination.php under the table.
 *
 *   $page = page_number();
 *   [$rows, $total] = customer_list($conn, $search, $status, PER_PAGE, page_offset($page));
 *   …
 *   $pg = ['total' => $total, 'page' => $page, 'per_page' => PER_PAGE];
 *   require __DIR__ . '/../includes/layout/pagination.php';
 *
 * A table with more than one page of rows must never be rendered without it.
 * ---------------------------------------------------------------------- */

/** Rows per page for the registers. One number, so every list feels the same. */
const PER_PAGE = 25;

/** The requested page number, floored at 1. $param lets one screen carry two lists. */
function page_number(string $param = 'p'): int
{
    return max(1, (int) input($param, 1, 'GET'));
}

/** The SQL OFFSET for a page. */
function page_offset(int $page, int $perPage = PER_PAGE): int
{
    return max(0, ($page - 1) * $perPage);
}

/** How many pages $total rows come to (always at least 1). */
function page_count(int $total, int $perPage = PER_PAGE): int
{
    return max(1, (int) ceil($total / max(1, $perPage)));
}

/**
 * A link to page $n of the CURRENT screen, carrying every search/filter
 * parameter already in the query string.
 *
 * `menu`, `action` and `id` are dropped and rebuilt through url(): under clean
 * URLs .htaccess puts them in $_GET as well as in the path, and echoing them
 * back would produce /customers?menu=customers. Any other page's `p` (a second
 * list on the same screen) is preserved, since only $param is overwritten.
 */
function page_url(int $n, string $param = 'p', array $extra = []): string
{
    $route = current_route();
    $query = array_diff_key($_GET, array_flip(['menu', 'action', 'id']));
    $query = array_merge($query, $extra, [$param => $n]);

    // Page 1 is the bare URL — a link people copy should not carry ?p=1.
    if ($n <= 1) unset($query[$param]);
    $query = array_filter($query, fn($v) => $v !== '' && $v !== null);

    $base = url(resolve_menu($route['menu']), $route['action'], $route['id']);
    return $query ? $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($query) : $base;
}

/* -------------------------------------------------------------------------
 * Settings
 * ---------------------------------------------------------------------- */

/**
 * Read a row from the `settings` table (company details, tax rate, document
 * prefixes). The whole table is small, so it is fetched once per request and
 * cached; $default comes back for a missing key or an empty value.
 *
 *   setting($conn, 'tax_rate', 0)        -> '16'
 *   setting($conn, 'quote_prefix', 'QUO')
 */
function setting(mysqli $conn, string $key, $default = '')
{
    static $cache = null;

    if ($cache === null) {
        $cache = [];
        try {
            $res = mysqli_query($conn, 'SELECT `key`, `value` FROM settings');
            while ($row = mysqli_fetch_assoc($res)) {
                $cache[$row['key']] = $row['value'];
            }
        } catch (mysqli_sql_exception $e) {
            // Missing table on a half-migrated database — fall back to defaults.
        }
    }

    $value = $cache[$key] ?? null;
    return ($value === null || $value === '') ? $default : $value;
}

/* -------------------------------------------------------------------------
 * Routing  (front controller — index.php + the autoloader below)
 * ----------------------------------------------------------------------
 * The app has ONE entry point: index.php. A request carries a `menu`
 * (module) and an optional `action` + `id`, supplied either as a clean path
 * (/customers/view/2, rewritten by .htaccess) or a query string
 * (index.php?menu=customers&action=view&id=2). autoloader() maps those to a
 * file inside the module's folder and includes it.
 * ---------------------------------------------------------------------- */

/**
 * Module registry: URL slug => where its files live and how they're named.
 *   folder – directory under the app root
 *   stem   – file-name prefix (customer -> customerPage.php / customerShow.php)
 *   label  – human name (used by the 404 page, breadcrumbs, etc.)
 *   perm   – permission required to open ANY view of the module; null = open to
 *            every signed-in user. Asserted by autoloader() before the view is
 *            included, so a typed URL for a blocked module gets a 403 page.
 *   action_perms – optional per-action overrides of `perm`, for the rare screen
 *            inside a module that answers to a different permission. Settings
 *            is the only one: its Expense accounts tab belongs to whoever runs
 *            the expenses side, and an Accountant holds `expenses.manage_accounts`
 *            without holding `settings.view`. Without this the route guard would
 *            refuse them a screen their role is explicitly granted.
 */
function app_modules(): array
{
    return [
        'dashboard' => ['folder' => 'dashboard', 'stem' => 'dashboard', 'label' => 'Dashboard',    'perm' => 'dashboard.view'],
        'customers' => ['folder' => 'customers', 'stem' => 'customer',  'label' => 'Customers',    'perm' => 'customers.view'],
        'items'     => ['folder' => 'items',     'stem' => 'item',      'label' => 'Items',        'perm' => 'items.view'],
        'quotes'    => ['folder' => 'quotes',    'stem' => 'quote',     'label' => 'Quotes',       'perm' => 'quotes.view'],
        'invoices'  => ['folder' => 'invoices',  'stem' => 'invoice',   'label' => 'Invoices',     'perm' => 'invoices.view'],
        'payments'  => ['folder' => 'payments',  'stem' => 'payment',   'label' => 'Payments',     'perm' => 'payments.view'],
        'expenses'  => ['folder' => 'expenses',  'stem' => 'expense',   'label' => 'Expenses',     'perm' => 'expenses.view'],
        // `reports.view` opens the section; each individual report answers to a
        // permission of its own (reports.sales, reports.profit_loss, …). Those
        // are NOT listed here as action_perms: the map would have to be
        // duplicated from the registry in includes/report.php, and this file
        // cannot require that one — report.php requires utilities.php. Each
        // report view asserts its own permission as its first statement
        // instead, which every report also needs against direct file access.
        'reports'   => ['folder' => 'reports',   'stem' => 'report',    'label' => 'Reports',      'perm' => 'reports.view'],
        'users'     => ['folder' => 'users',     'stem' => 'user',      'label' => 'Users',        'perm' => 'users.view'],
        'roles'     => ['folder' => 'roles',     'stem' => 'role',      'label' => 'Roles',        'perm' => 'roles.view'],
        'audit'     => ['folder' => 'audit',     'stem' => 'audit',     'label' => 'Activity log', 'perm' => 'audit.view'],
        'settings'  => ['folder' => 'settings',  'stem' => 'setting',   'label' => 'Settings',     'perm' => 'settings.view',
                        'action_perms' => ['accounts' => 'expenses.manage_accounts']],
        // Own profile & password — every signed-in user reaches this.
        'profile'   => ['folder' => 'users',     'stem' => 'profile',   'label' => 'My profile',   'perm' => null],
    ];
}

/** Singular / friendly aliases -> canonical module slug. */
function module_aliases(): array
{
    return [
        'home' => 'dashboard', 'customer' => 'customers', 'item' => 'items',
        'quote' => 'quotes', 'invoice' => 'invoices', 'payment' => 'payments',
        'expense' => 'expenses', 'report' => 'reports', 'user' => 'users',
        'role' => 'roles', 'staff' => 'users', 'activity' => 'audit',
        'me' => 'profile', 'account' => 'profile',
        'setting' => 'settings', 'company' => 'settings', 'config' => 'settings',
    ];
}

/** Modules whose add/edit action is a full-page form (not an embedded modal). */
function form_page_modules(): array
{
    return [
        'roles',     // the permission matrix is too big for a modal
        'quotes',    // header + an unbounded list of line items
        'invoices',  // the same line-item editor as quotes
    ];
}

/** Normalise a raw menu slug (apply aliases, default to dashboard). */
function resolve_menu(string $menu): string
{
    $menu = strtolower(trim($menu));
    if ($menu === '') return 'dashboard';
    $aliases = module_aliases();
    return $aliases[$menu] ?? $menu;
}

/**
 * Resolve a module + action to an absolute view file path, or null if none.
 * view/show -> …Show.php · add/edit -> …Form.php (only for form-page modules) ·
 * a named extra screen -> …{Action}.php when that file exists
 * (/users/permissions/4 -> users/userPermissions.php, /quotes/pdf/4 ->
 * quotes/quotePdf.php) · everything else -> …Page.php. Anything unresolved
 * falls back to the module's list page.
 */
function resolve_view(string $menu, string $folder, string $stem, string $action): ?string
{
    $base = BASE_PATH . '/' . $folder . '/' . $stem;

    switch ($action) {
        case 'view':
        case 'show':
            $candidate = $base . 'Show.php';
            break;
        case 'add':
        case 'edit':
        case 'form':
        case 'create':
            // Modal-based modules keep add/edit inside the list page; only
            // full-page-form modules get a dedicated Form view.
            $candidate = in_array($menu, form_page_modules(), true)
                ? $base . 'Form.php'
                : $base . 'Page.php';
            break;
        default:
            // A module may expose extra named screens: action 'permissions'
            // resolves to userPermissions.php when that file exists.
            $extra = $base . ucfirst(preg_replace('/[^a-z0-9]/', '', $action));
            $candidate = ($action !== '' && is_file($extra . '.php')) ? $extra . '.php' : $base . 'Page.php';
    }

    if (is_file($candidate)) return $candidate;

    $page = $base . 'Page.php';
    return is_file($page) ? $page : null;
}

/**
 * Work out the requested route: [menu, action, id].
 * Priority: explicit query-string params (Apache QSA, CLEAN_URLS=false, or
 * ?menu=…) first; otherwise parse the clean path from REQUEST_URI. Parsing the
 * URI here means the app self-routes even when .htaccess isn't in play (e.g. the
 * PHP built-in server) — the request only has to reach index.php.
 */
function current_route(): array
{
    if (isset($_GET['menu']) && $_GET['menu'] !== '') {
        return [
            'menu'   => (string) $_GET['menu'],
            'action' => (string) ($_GET['action'] ?? ''),
            'id'     => (string) ($_GET['id'] ?? ''),
        ];
    }

    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
    $path = rawurldecode($path);

    $base = rtrim(BASE_URL, '/');
    if ($base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base));
    }
    $path = preg_replace('#^/index\.php#', '', $path); // tolerate /index.php/…

    $seg = array_values(array_filter(explode('/', trim($path, '/')), 'strlen'));
    return [
        'menu'   => $seg[0] ?? '',
        'action' => $seg[1] ?? '',
        'id'     => $seg[2] ?? '',
    ];
}

/**
 * Front-controller dispatcher. Works out the route, resolves the view file and
 * includes it. Renders a 404 for unknown modules/files. Called from index.php
 * at global scope; $conn stays available to the view. Also normalises $_GET so
 * downstream code (input('id','GET'), window.APP.route) sees the same values
 * whether the request came in as a clean path or a query string.
 *
 * Two guards run before anything is included: require_login() (no session ->
 * login screen) and the module's `view` permission (no permission -> 403 page).
 * Deep links like /invoices/view/7 are covered by the same check.
 */
function autoloader(): void
{
    global $conn;

    require_login();

    $route = current_route();
    $_GET['menu']   = $route['menu'] !== '' ? $route['menu'] : 'dashboard';
    $_GET['action'] = $route['action'];
    if ($route['id'] !== '') $_GET['id'] = $route['id'];

    $menu   = resolve_menu($_GET['menu']);
    $action = strtolower(trim($_GET['action']));
    $modules = app_modules();

    if (!isset($modules[$menu])) {
        render_not_found("We couldn't find the page you were looking for.");
        return;
    }

    // Route guard: the module's view permission, before any view file loads —
    // or the action's own, for a screen that answers to a different one.
    $perm = $modules[$menu]['action_perms'][$action] ?? ($modules[$menu]['perm'] ?? null);
    if ($perm !== null) {
        require_permission($perm, 'You do not have permission to open ' . strtolower($modules[$menu]['label']) . '.');
    }

    $file = resolve_view($menu, $modules[$menu]['folder'], $modules[$menu]['stem'], $action);
    if ($file === null) {
        render_not_found('That module has not been built yet.');
        return;
    }

    require $file;
}

/**
 * Build an in-app URL. Honours CLEAN_URLS.
 *   url('customers')            -> /base/customers
 *   url('customers','view',2)   -> /base/customers/view/2
 */
function url(string $menu = 'dashboard', string $action = '', $id = null): string
{
    $menu = $menu === '' ? 'dashboard' : $menu;

    if (CLEAN_URLS) {
        $path = '/' . rawurlencode($menu);
        if ($action !== '')            $path .= '/' . rawurlencode($action);
        if ($id !== null && $id !== '') $path .= '/' . rawurlencode((string) $id);
        return BASE_URL . $path;
    }

    $query = ['menu' => $menu];
    if ($action !== '')            $query['action'] = $action;
    if ($id !== null && $id !== '') $query['id'] = $id;
    return BASE_URL . '/index.php?' . http_build_query($query);
}

/**
 * An in-app URL carrying a query string — a list opened onto a filter, or a
 * report opened onto a period.
 *
 *   url_query('invoices', '', null, ['status' => 'overdue'])
 *     CLEAN_URLS  -> /base/invoices?status=overdue
 *     otherwise   -> /base/index.php?menu=invoices&status=overdue
 *
 * Always use this rather than url(…) . '?…': without pretty URLs url() already
 * returns a query string, and a second '?' silently swallows the filter — which
 * is how a link meant for one user's records ends up showing everybody's.
 */
function url_query(string $menu, string $action = '', $id = null, array $query = []): string
{
    $base  = url($menu, $action, $id);
    $query = array_filter($query, fn($v) => $v !== '' && $v !== null);
    if (!$query) return $base;

    return $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($query);
}

/**
 * The Administration screens, presented as ONE sidebar entry with tabs.
 * Users / Roles & access / Activity log stay separate routes (and separate
 * permissions) — they are simply surfaced as tabs across the top of each
 * other, so the sidebar carries a single "Users" item instead of three.
 * Permission-filtered: a tab the user cannot open is not rendered, and the
 * whole group disappears when none of the three is available.
 * Used by includes/layout/sidebar.php and includes/layout/adminTabs.php.
 */
function admin_tabs(): array
{
    $tabs = [
        ['slug' => 'users', 'label' => 'Users',          'perm' => 'users.view'],
        ['slug' => 'roles', 'label' => 'Roles & access', 'perm' => 'roles.view'],
        ['slug' => 'audit', 'label' => 'Activity log',   'perm' => 'audit.view'],
    ];
    return array_values(array_filter($tabs, fn($t) => can($t['perm'])));
}

/** Render a styled 404 page inside the app shell and stop. */
function render_not_found(string $message = 'Page not found.'): void
{
    http_response_code(404);
    $page_title  = 'Not found';
    $active_menu = '';
    require __DIR__ . '/layout/header.php';
    ?>
    <div class="card">
        <div class="empty">
            <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <h3 class="text-brand-800 font-semibold mb-1">404 — Not found</h3>
            <p class="max-w-md mx-auto mb-4"><?= e($message) ?></p>
            <a href="<?= url('dashboard') ?>" class="btn btn-primary btn-sm">Back to dashboard</a>
        </div>
    </div>
    <?php
    require __DIR__ . '/layout/footer.php';
    exit;
}

/* -------------------------------------------------------------------------
 * AJAX helpers
 * ---------------------------------------------------------------------- */

/** Emit a JSON response and stop. */
function json_response(array $payload, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

/** True when the request came from fetch/jQuery ajax. */
function is_ajax(): bool
{
    return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
}

/* -------------------------------------------------------------------------
 * Access control
 * ----------------------------------------------------------------------
 * Loaded last because these files build on the helpers above (redirect, e,
 * json_response…). They provide:
 *   permission.php – can() · require_permission() · guard() · resolution
 *   auth.php       – current_user() · require_login() · sign in / sign out
 *   audit.php      – audit_log() and the activity-log queries
 * Requiring them here means every page and every AJAX backend that pulls in
 * utilities.php gets the guards, with nothing to remember.
 * ---------------------------------------------------------------------- */

require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/permission.php';
require_once __DIR__ . '/auth.php';
