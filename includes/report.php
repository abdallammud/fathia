<?php
/**
 * Reports — the query layer, and the registry the whole module is driven from.
 * ---------------------------------------------------------------------------
 * A report is not a module in the CRUD sense: nothing here writes, so there is
 * no AJAX router at the bottom of this file the way customer.php and expense.php
 * carry one. What it does instead is answer five questions off tables that
 * other modules own.
 *
 * ONE REGISTRY, FIVE SURFACES. report_definitions() is the single source of
 * truth: it names each report, the permission that opens it, and which filters
 * it takes. From that one array come
 *   - the cards on the hub (reports/reportPage.php),
 *   - the title-and-period band on every report screen
 *     (includes/layout/reportHeader.php),
 *   - the toolbar's controls (includes/layout/reportFilters.php),
 *   - the PDF dispatcher (reports/reportPdf.php),
 *   - and the CSV export (reports/reportCsv.php).
 * Adding a sixth report is a row here, a view file, a query function and a
 * renderer — nothing to wire up in four other places.
 *
 * EVERY REPORT ASSERTS ITS OWN PERMISSION as the first statement of its view.
 * The router only knows `reports.view` (see the note in app_modules()), and
 * these files are real paths on disk that a typed URL reaches without passing
 * through index.php — so the check has to be in the file either way.
 *
 * ONE QUERY PER REPORT, THREE RENDERINGS. The screen, the PDF and the CSV all
 * call the same report_*() function with the same filters, so a printed report
 * is by construction what was on screen. report_columns() likewise gives the
 * PDF and the CSV one column list — the HTML tables are hand-written, because
 * only they carry links and status pills, and that is the one duplication worth
 * keeping.
 *
 * PERIODS ARE PART OF THE ANSWER. Every figure here is meaningless without the
 * span it covers, so report_period() resolves one for every screen (defaulting
 * to this month) and every rendering prints it.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utilities.php';
require_once __DIR__ . '/invoice.php';          // invoice_balance(), invoice_is_overdue()
require_once __DIR__ . '/customer.php';         // customer_options() for the statement picker
require_once __DIR__ . '/paymentMethod.php';    // the method filter
require_once __DIR__ . '/expenseAccount.php';   // the account filter + expense_account_label()

/* =========================================================================
 * The registry
 * ====================================================================== */

/**
 * Every report, in the order they are presented.
 *
 * `slug`    also the route: /reports/{slug} -> reports/report{Slug}.php
 * `label`   the short name, for the tab strip and the hub card
 * `title`   the full name a printed copy carries. Not the same string: a tab
 *           reading "Sales report" beside four others is noise, while a sheet
 *           of paper headed "Sales" says nothing once it is out of the office.
 * `perm`    asserted by the report's own view, and again by the PDF and CSV
 *           dispatchers, which are reachable as plain files.
 * `filters` which controls the shared toolbar renders for this report.
 */
function report_definitions(): array
{
    return [
        'sales' => [
            'slug'    => 'sales',
            'title'   => 'Sales report',
            'label'   => 'Sales',
            'perm'    => 'reports.sales',
            'blurb'   => 'Invoices raised over a period, with what has been paid against them.',
            'filters' => ['customer', 'status'],
        ],
        'payments' => [
            'slug'    => 'payments',
            'title'   => 'Payments report',
            'label'   => 'Payments',
            'perm'    => 'reports.payments',
            'blurb'   => 'Money received, by receipt — and which channel it came in on.',
            'filters' => ['customer', 'method'],
        ],
        'expenses' => [
            'slug'    => 'expenses',
            'title'   => 'Expenses report',
            'label'   => 'Expenses',
            'perm'    => 'reports.expenses',
            'blurb'   => 'Spending over a period, broken down by the account it was booked to.',
            'filters' => ['account', 'method'],
        ],
        'profit' => [
            'slug'    => 'profit',
            'title'   => 'Profit & loss',
            'label'   => 'Profit & loss',
            'perm'    => 'reports.profit_loss',
            'blurb'   => 'Income against spending, month by month, and what is left.',
            'filters' => ['basis'],
        ],
        'statement' => [
            'slug'    => 'statement',
            'title'   => 'Statement of account',
            'label'   => 'Customer statement',
            'perm'    => 'reports.customer_statement',
            'blurb'   => 'One customer’s ledger: invoices, receipts, running balance and ageing.',
            'filters' => ['customer_required'],
        ],
    ];
}

/** A single report definition, or null for a slug that isn't one. */
function report_find(string $slug): ?array
{
    return report_definitions()[strtolower(trim($slug))] ?? null;
}

/** The reports this user may open, in registry order. */
function report_visible(): array
{
    return array_values(array_filter(report_definitions(), fn($r) => can($r['perm'])));
}

/* =========================================================================
 * Required filters
 * ----------------------------------------------------------------------
 * Some reports cannot say anything until a choice is made. A statement of
 * account is one customer's ledger — run without a customer it is not an empty
 * report, it is not a report at all.
 *
 * The registry already declares this: a `customer_required` entry in a report's
 * `filters` list. These two functions turn that declaration into the rule the
 * screens, the PDF and the CSV all enforce, so a required filter cannot be
 * skipped by typing a URL or by bookmarking an export link.
 * ====================================================================== */

/**
 * The filters a report cannot run without: [filter key => what to call it].
 * Driven off the `*_required` suffix in the registry, so declaring a new one is
 * a single word in report_definitions().
 */
function report_required_filters(array $def): array
{
    $labels = ['customer' => 'a customer', 'account' => 'an expense account',
               'method' => 'a payment method'];

    $required = [];
    foreach ($def['filters'] as $filter) {
        if (!str_ends_with($filter, '_required')) continue;
        $key = substr($filter, 0, -strlen('_required'));
        $required[$key] = $labels[$key] ?? ('a ' . $key);
    }
    return $required;
}

/**
 * Which required filters have NOT been supplied, in the same shape.
 * An empty array means the report may be generated.
 */
function report_missing_filters(array $def, array $filters): array
{
    $missing = [];
    foreach (report_required_filters($def) as $key => $label) {
        if (empty($filters[$key])) $missing[$key] = $label;
    }
    return $missing;
}

/**
 * The page of rows a report table shows.
 *
 * Sliced in PHP rather than in SQL, deliberately: a report is ONE query with
 * three renderings (screen, PDF, CSV), and its totals, breakdowns and exports
 * all have to cover the whole period. Paging the query would either shrink the
 * totals to the page on screen or need a second query that could disagree with
 * the first. So the full answer is computed once, the totals are taken from all
 * of it, and only the table on screen is cut into pages.
 */
function report_page_rows(array $rows, int $page, int $perPage = PER_PAGE): array
{
    // Clamped to the pages that exist, matching what the pagination strip does
    // with the same numbers — a typed ?p=99 lands on the last page rather than
    // on an empty table that reads as "nothing in this period".
    $page = min(max(1, $page), page_count(count($rows), $perPage));

    return array_slice($rows, page_offset($page, $perPage), $perPage);
}

/* =========================================================================
 * The period
 * ====================================================================== */

/**
 * The named spans on the toolbar. 'custom' is not listed: it is what the two
 * date boxes mean, and it is selected by typing in them.
 */
function report_presets(): array
{
    return [
        'this_month'    => 'This month',
        'last_month'    => 'Last month',
        'this_quarter'  => 'This quarter',
        'this_year'     => 'This year',
        'last_year'     => 'Last year',
        'all'           => 'All time',
    ];
}

/**
 * Resolve the period for the current request: [from, to, preset, label].
 *
 * A preset wins over the date boxes when it is present, so clicking "Last
 * month" doesn't leave a stale custom range underneath it. Absent both, a
 * report opens on the current month — the span it is nearly always wanted for,
 * and a bounded one, so nobody's first click sums the whole database.
 *
 * 'all' returns empty strings, which every query below reads as "no bound".
 */
function report_period(): array
{
    $preset = strtolower(trim((string) input('period', '', 'GET')));
    $from   = iso_date(input('from', '', 'GET')) ?? '';
    $to     = iso_date(input('to', '', 'GET')) ?? '';

    if ($preset === '' ) {
        $preset = ($from !== '' || $to !== '') ? 'custom' : 'this_month';
    }

    switch ($preset) {
        case 'this_month':
            $from = date('Y-m-01');
            $to   = date('Y-m-t');
            break;
        case 'last_month':
            $from = date('Y-m-01', strtotime('first day of last month'));
            $to   = date('Y-m-t', strtotime('last day of last month'));
            break;
        case 'this_quarter':
            $q    = (int) ceil((int) date('n') / 3);
            $from = date('Y-m-01', mktime(0, 0, 0, ($q - 1) * 3 + 1, 1, (int) date('Y')));
            $to   = date('Y-m-t', mktime(0, 0, 0, $q * 3, 1, (int) date('Y')));
            break;
        case 'this_year':
            $from = date('Y-01-01');
            $to   = date('Y-12-31');
            break;
        case 'last_year':
            $year = (int) date('Y') - 1;
            $from = $year . '-01-01';
            $to   = $year . '-12-31';
            break;
        case 'all':
            $from = $to = '';
            break;
        default:
            // Custom: whatever survived iso_date(). A range typed backwards is
            // swapped rather than returning nothing at all.
            $preset = 'custom';
            if ($from !== '' && $to !== '' && $from > $to) {
                [$from, $to] = [$to, $from];
            }
    }

    return ['from' => $from, 'to' => $to, 'preset' => $preset, 'label' => report_period_label($from, $to)];
}

/** The period in words, for the page header, the PDF and the CSV. */
function report_period_label(string $from, string $to): string
{
    if ($from === '' && $to === '') return 'All time';
    if ($from === '') return 'Up to ' . fdate($to);
    if ($to === '')   return 'From ' . fdate($from);
    if ($from === $to) return fdate($from);

    return fdate($from) . ' — ' . fdate($to);
}

/**
 * Every filter a report screen can carry, read from the query string and
 * normalised once. Handed straight to the report_*() functions, and echoed back
 * into the PDF/CSV links so all three see the same request.
 */
function report_filters(): array
{
    $period = report_period();

    return $period + [
        'customer' => (int) input('customer', 0, 'GET'),
        'method'   => (int) input('method', 0, 'GET'),
        'account'  => (int) input('account', 0, 'GET'),
        'status'   => in_array(input('status', '', 'GET'), ['unpaid', 'partial', 'paid'], true)
                        ? (string) input('status', '', 'GET') : '',
        // Profit & loss only: 'cash' counts money received, 'accrual' counts
        // invoices raised. See report_profit_loss().
        'basis'    => input('basis', '', 'GET') === 'accrual' ? 'accrual' : 'cash',
    ];
}

/**
 * The filters that actually apply to a report, as a query string — what the
 * Download / Export links carry, and what a "Clear" link is tested against.
 * Dropping the ones a report does not use keeps its PDF link honest: a customer
 * left over from the sales screen must not silently narrow the expenses PDF.
 */
function report_query(array $def, array $filters): array
{
    $query = ['period' => $filters['preset']];
    if ($filters['preset'] === 'custom') {
        $query['from'] = $filters['from'];
        $query['to']   = $filters['to'];
    }

    $uses = $def['filters'];
    if (in_array('customer', $uses, true) || in_array('customer_required', $uses, true)) {
        if ($filters['customer']) $query['customer'] = $filters['customer'];
    }
    if (in_array('method', $uses, true)  && $filters['method'])  $query['method']  = $filters['method'];
    if (in_array('account', $uses, true) && $filters['account']) $query['account'] = $filters['account'];
    if (in_array('status', $uses, true)  && $filters['status'] !== '') $query['status'] = $filters['status'];
    if (in_array('basis', $uses, true))  $query['basis'] = $filters['basis'];

    return $query;
}

/** A link to this report's PDF or CSV, carrying the filters on screen. */
function report_export_url(array $def, array $filters, string $kind = 'pdf'): string
{
    return url('reports', $kind, $def['slug']) .
           (CLEAN_URLS ? '?' : '&') . http_build_query(report_query($def, $filters));
}

/**
 * The hub card icons. Inline SVG like everything else in the app (there is no
 * icon font), kept beside the registry so a new report declares its icon in the
 * same place it declares everything else.
 */
function report_icon(string $slug): string
{
    $paths = [
        'sales'     => 'M9 17V9m4 8V5m4 12v-5M4 20h16',
        'payments'  => 'M3 10h18M3 7a2 2 0 012-2h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V7z',
        'expenses'  => 'M12 8v8m0 0l3-3m-3 3l-3-3M4 6a2 2 0 012-2h12a2 2 0 012 2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V6z',
        'profit'    => 'M3 17l6-6 4 4 7-8m0 0h-5m5 0v5',
        'statement' => 'M9 12h6m-6 4h4M7 4h10a1 1 0 011 1v14a1 1 0 01-1 1H7a1 1 0 01-1-1V5a1 1 0 011-1z',
    ];

    return '<svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">'
         . '<path stroke-linecap="round" stroke-linejoin="round" d="' . e($paths[$slug] ?? $paths['sales']) . '"/>'
         . '</svg>';
}

/**
 * Every customer, for the filter pickers — not customer_options(), which
 * returns only the active ones.
 *
 * A report is nearly always run to look back at something, and a customer the
 * business has since stopped dealing with is exactly the kind of thing it is
 * run to look back at. Leaving them out would make their invoices unreachable
 * and their statement impossible to print, which is the moment somebody most
 * needs one.
 */
function report_customer_options(mysqli $conn): array
{
    $res = mysqli_query($conn,
        'SELECT id, name, company, status FROM customers ORDER BY name ASC');

    return mysqli_fetch_all($res, MYSQLI_ASSOC);
}

/* =========================================================================
 * Shared query plumbing
 * ====================================================================== */

/**
 * Run a prepared SELECT and return every row.
 * Reports are read-only and every one of them builds the same WHERE-clause
 * shape from the same filter array, so this is the one place the bind dance
 * happens rather than eight copies of it.
 */
function report_rows(mysqli $conn, string $sql, string $types = '', array $args = []): array
{
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$args);
    mysqli_stmt_execute($stmt);

    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

/** A date-range WHERE fragment for one column: ['sql', 'types', [args]]. */
function report_range(string $column, array $filters): array
{
    $sql = '';
    $types = '';
    $args = [];

    if ($filters['from'] !== '') { $sql .= " AND $column >= ?"; $types .= 's'; $args[] = $filters['from']; }
    if ($filters['to']   !== '') { $sql .= " AND $column <= ?"; $types .= 's'; $args[] = $filters['to']; }

    return [$sql, $types, $args];
}

/**
 * Fill the gaps in a monthly series so a chart or a table reads as a timeline.
 * A month nothing happened in is a fact about the business, not a row to leave
 * out — three bars for a twelve-month range would misread as three months.
 *
 * $series is [ 'YYYY-MM' => [...] ]; $blank is what an empty month looks like.
 * With no bounds (All time) the span is taken from the data itself.
 */
function report_month_series(array $series, array $blank, string $from = '', string $to = ''): array
{
    if (!$series && ($from === '' || $to === '')) return [];

    $keys  = array_keys($series);
    $start = $from !== '' ? substr($from, 0, 7) : min($keys);
    $end   = $to   !== '' ? substr($to, 0, 7)   : max($keys);
    if ($start > $end) return [];

    // A very wide "All time" would otherwise render hundreds of columns.
    $cap    = 60;
    $out    = [];
    $cursor = $start . '-01';
    while (substr($cursor, 0, 7) <= $end && count($out) < $cap) {
        $month = substr($cursor, 0, 7);
        $out[$month] = $series[$month] ?? (['month' => $month] + $blank);
        $out[$month]['month'] = $month;
        $cursor = date('Y-m-01', strtotime($cursor . ' +1 month'));
    }

    return $out;
}

/** 'YYYY-MM' -> 'Mar 2026', for a column heading. */
function report_month_label(string $month): string
{
    $ts = strtotime($month . '-01');
    return $ts ? date('M Y', $ts) : $month;
}

/* =========================================================================
 * 1. Sales — invoices raised
 * ====================================================================== */

/**
 * Invoices dated inside the period, with what has been paid against each.
 *
 * INVOICE-DATE BASIS, deliberately: this report answers "what did we sell in
 * March", so an invoice belongs to the month it was raised in even if it was
 * settled in May. What was *collected* in March is the payments report, and the
 * two disagreeing is the point of having both.
 *
 * `paid` is the invoice's running amount_paid, not payments-within-the-period —
 * it is the invoice's own state, which is what the balance column has to mean.
 */
function report_sales(mysqli $conn, array $filters): array
{
    [$range, $types, $args] = report_range('i.invoice_date', $filters);
    $where = 'WHERE 1=1' . $range;

    if ($filters['customer']) { $where .= ' AND i.customer_id = ?'; $types .= 'i'; $args[] = $filters['customer']; }
    if ($filters['status'] !== '') { $where .= ' AND i.status = ?'; $types .= 's'; $args[] = $filters['status']; }

    $rows = report_rows($conn,
        "SELECT i.id, i.invoice_no, i.invoice_date, i.due_date, i.status,
                i.subtotal, i.discount, i.tax_amount, i.total, i.amount_paid,
                (i.total - i.amount_paid) AS balance,
                c.id AS customer_id, c.name AS customer
           FROM invoices i
           JOIN customers c ON c.id = i.customer_id
           $where
          ORDER BY i.invoice_date ASC, i.id ASC", $types, $args);

    // Overdue is a VIEW of an invoice rather than a stored status (see
    // invoice_is_overdue()), and the screen shows it as one. The PDF and the
    // CSV read a column, not a badge, so the same wording is worked out here —
    // otherwise the printout would call an invoice "Unpaid" that the screen
    // beside it calls "Overdue".
    foreach ($rows as $i => $r) {
        $rows[$i]['status_label'] = invoice_is_overdue($r) ? 'Overdue' : ucfirst($r['status']);
    }

    $totals = ['count' => count($rows), 'subtotal' => 0.0, 'discount' => 0.0,
               'tax' => 0.0, 'total' => 0.0, 'paid' => 0.0, 'balance' => 0.0];
    foreach ($rows as $r) {
        $totals['subtotal'] += (float) $r['subtotal'];
        $totals['discount'] += (float) $r['discount'];
        $totals['tax']      += (float) $r['tax_amount'];
        $totals['total']    += (float) $r['total'];
        $totals['paid']     += (float) $r['amount_paid'];
        $totals['balance']  += (float) $r['balance'];
    }
    $totals['average'] = $totals['count'] ? $totals['total'] / $totals['count'] : 0.0;

    $byCustomer = report_rows($conn,
        "SELECT c.id, c.name,
                COUNT(i.id) AS invoice_count,
                COALESCE(SUM(i.total), 0) AS total,
                COALESCE(SUM(i.total - i.amount_paid), 0) AS balance
           FROM invoices i
           JOIN customers c ON c.id = i.customer_id
           $where
          GROUP BY c.id, c.name
          ORDER BY total DESC", $types, $args);

    $byMonth = [];
    foreach (report_rows($conn,
        "SELECT DATE_FORMAT(i.invoice_date, '%Y-%m') AS month,
                COUNT(i.id) AS invoice_count,
                COALESCE(SUM(i.total), 0) AS total,
                COALESCE(SUM(i.amount_paid), 0) AS paid
           FROM invoices i
           $where
          GROUP BY month
          ORDER BY month ASC", $types, $args) as $m) {
        $byMonth[$m['month']] = $m;
    }

    return [
        'rows'        => $rows,
        'totals'      => $totals,
        'by_customer' => $byCustomer,
        'by_month'    => report_month_series($byMonth,
                            ['invoice_count' => 0, 'total' => 0, 'paid' => 0],
                            $filters['from'], $filters['to']),
    ];
}

/* =========================================================================
 * 2. Payments — money received
 * ====================================================================== */

/**
 * Receipts inside the period. The mirror of the sales report and the one to
 * reconcile a bank statement against: it counts money on the day it arrived,
 * whatever the invoice behind it is dated.
 */
function report_payments(mysqli $conn, array $filters): array
{
    [$range, $types, $args] = report_range('p.payment_date', $filters);
    $where = 'WHERE 1=1' . $range;

    if ($filters['customer']) { $where .= ' AND p.customer_id = ?'; $types .= 'i'; $args[] = $filters['customer']; }
    if ($filters['method'])   { $where .= ' AND p.method_id = ?';   $types .= 'i'; $args[] = $filters['method']; }

    $rows = report_rows($conn,
        "SELECT p.id, p.receipt_no, p.payment_date, p.amount, p.reference,
                c.id AS customer_id, c.name AS customer,
                i.id AS invoice_id, i.invoice_no,
                m.name AS method_name
           FROM payments p
           JOIN customers c ON c.id = p.customer_id
           JOIN invoices  i ON i.id = p.invoice_id
           JOIN payment_methods m ON m.id = p.method_id
           $where
          ORDER BY p.payment_date ASC, p.id ASC", $types, $args);

    $received = array_sum(array_map(fn($r) => (float) $r['amount'], $rows));
    $totals = [
        'count'    => count($rows),
        'received' => $received,
        'average'  => $rows ? $received / count($rows) : 0.0,
        // How many customers the money came from — a period carried by one
        // customer and one spread over thirty are different businesses.
        'customers' => count(array_unique(array_column($rows, 'customer_id'))),
    ];

    $byMethod = report_rows($conn,
        "SELECT m.id, m.name,
                COUNT(p.id) AS payment_count, COALESCE(SUM(p.amount), 0) AS total
           FROM payments p
           JOIN payment_methods m ON m.id = p.method_id
           $where
          GROUP BY m.id, m.name
          ORDER BY total DESC", $types, $args);

    $byMonth = [];
    foreach (report_rows($conn,
        "SELECT DATE_FORMAT(p.payment_date, '%Y-%m') AS month,
                COUNT(p.id) AS payment_count, COALESCE(SUM(p.amount), 0) AS total
           FROM payments p
           $where
          GROUP BY month
          ORDER BY month ASC", $types, $args) as $m) {
        $byMonth[$m['month']] = $m;
    }

    return [
        'rows'      => $rows,
        'totals'    => $totals,
        'by_method' => $byMethod,
        'by_month'  => report_month_series($byMonth, ['payment_count' => 0, 'total' => 0],
                            $filters['from'], $filters['to']),
    ];
}

/* =========================================================================
 * 3. Expenses — money spent
 * ====================================================================== */

/**
 * Spending inside the period, and what it was booked to.
 *
 * The by-account breakdown is queried here rather than through
 * expense_totals_by_account(): that one takes a date range and nothing else, so
 * on a screen filtered to one method it would quietly report every account's
 * whole spend and disagree with the table above it.
 *
 * The account join is LEFT, exactly as in the register — account_id is nullable
 * at the database level, and money must never drop out of a report because of a
 * gap in its classification. Those rows group under "Unclassified".
 */
function report_expenses(mysqli $conn, array $filters): array
{
    [$range, $types, $args] = report_range('x.expense_date', $filters);
    $where = 'WHERE 1=1' . $range;

    if ($filters['account']) { $where .= ' AND x.account_id = ?'; $types .= 'i'; $args[] = $filters['account']; }
    if ($filters['method'])  { $where .= ' AND x.method_id = ?';  $types .= 'i'; $args[] = $filters['method']; }

    $rows = report_rows($conn,
        "SELECT x.id, x.expense_no, x.expense_date, x.description, x.payee, x.amount, x.reference,
                a.id AS account_id, a.code AS account_code, a.name AS account_name,
                m.name AS method_name
           FROM expenses x
           LEFT JOIN expense_accounts a ON a.id = x.account_id
           JOIN payment_methods m ON m.id = x.method_id
           $where
          ORDER BY x.expense_date ASC, x.id ASC", $types, $args);

    $spent = array_sum(array_map(fn($r) => (float) $r['amount'], $rows));
    $totals = [
        'count'    => count($rows),
        'spent'    => $spent,
        'average'  => $rows ? $spent / count($rows) : 0.0,
        'accounts' => count(array_unique(array_column($rows, 'account_id'))),
    ];

    $byAccount = report_rows($conn,
        "SELECT a.id, a.code, a.name,
                COUNT(x.id) AS expense_count, COALESCE(SUM(x.amount), 0) AS total
           FROM expenses x
           LEFT JOIN expense_accounts a ON a.id = x.account_id
           $where
          GROUP BY a.id, a.code, a.name
          ORDER BY total DESC", $types, $args);

    $byMethod = report_rows($conn,
        "SELECT m.id, m.name,
                COUNT(x.id) AS expense_count, COALESCE(SUM(x.amount), 0) AS total
           FROM expenses x
           JOIN payment_methods m ON m.id = x.method_id
           $where
          GROUP BY m.id, m.name
          ORDER BY total DESC", $types, $args);

    $byMonth = [];
    foreach (report_rows($conn,
        "SELECT DATE_FORMAT(x.expense_date, '%Y-%m') AS month,
                COUNT(x.id) AS expense_count, COALESCE(SUM(x.amount), 0) AS total
           FROM expenses x
           $where
          GROUP BY month
          ORDER BY month ASC", $types, $args) as $m) {
        $byMonth[$m['month']] = $m;
    }

    return [
        'rows'       => $rows,
        'totals'     => $totals,
        'by_account' => $byAccount,
        'by_method'  => $byMethod,
        'by_month'   => report_month_series($byMonth, ['expense_count' => 0, 'total' => 0],
                            $filters['from'], $filters['to']),
    ];
}

/* =========================================================================
 * 4. Profit & loss
 * ====================================================================== */

/**
 * Income against spending for the period, and what is left.
 *
 * TWO BASES, ONE SWITCH ($filters['basis']):
 *   cash    — income is money RECEIVED (payments). The default, because it is
 *             what a business reconciles against its bank and what it can
 *             actually spend. An invoice nobody has paid is not profit.
 *   accrual — income is what was INVOICED in the period, paid or not. The
 *             accountant's view, and the one that matches the sales report.
 * Expenses are the same under both: an expense is recorded when the money
 * leaves, so it has only one date to be counted on.
 *
 * Income is not broken down by "account" the way spending is — there is no
 * chart of income accounts in this system. It is broken down by payment method
 * (cash) or left as a single line (accrual), which is the honest shape of the
 * data rather than an invented one.
 */
function report_profit_loss(mysqli $conn, array $filters): array
{
    $accrual = $filters['basis'] === 'accrual';

    $incomeColumn = $accrual ? 'i.invoice_date' : 'p.payment_date';
    [$range, $types, $args] = report_range($incomeColumn, $filters);

    if ($accrual) {
        $incomeRows = report_rows($conn,
            "SELECT 'Invoiced sales' AS name, COUNT(i.id) AS entry_count,
                    COALESCE(SUM(i.total), 0) AS total
               FROM invoices i
              WHERE 1=1 $range", $types, $args);
        $incomeMonthRows = report_rows($conn,
            "SELECT DATE_FORMAT(i.invoice_date, '%Y-%m') AS month, COALESCE(SUM(i.total), 0) AS total
               FROM invoices i
              WHERE 1=1 $range
              GROUP BY month", $types, $args);
    } else {
        $incomeRows = report_rows($conn,
            "SELECT m.name AS name, COUNT(p.id) AS entry_count,
                    COALESCE(SUM(p.amount), 0) AS total
               FROM payments p
               JOIN payment_methods m ON m.id = p.method_id
              WHERE 1=1 $range
              GROUP BY m.id, m.name
              ORDER BY total DESC", $types, $args);
        $incomeMonthRows = report_rows($conn,
            "SELECT DATE_FORMAT(p.payment_date, '%Y-%m') AS month, COALESCE(SUM(p.amount), 0) AS total
               FROM payments p
              WHERE 1=1 $range
              GROUP BY month", $types, $args);
    }

    // Spending: same shape, always dated by when the money left.
    [$xRange, $xTypes, $xArgs] = report_range('x.expense_date', $filters);
    $expenseRows = report_rows($conn,
        "SELECT COALESCE(a.name, 'Unclassified') AS name, a.code,
                COUNT(x.id) AS entry_count, COALESCE(SUM(x.amount), 0) AS total
           FROM expenses x
           LEFT JOIN expense_accounts a ON a.id = x.account_id
          WHERE 1=1 $xRange
          GROUP BY a.id, a.name, a.code
          ORDER BY total DESC", $xTypes, $xArgs);
    $expenseMonthRows = report_rows($conn,
        "SELECT DATE_FORMAT(x.expense_date, '%Y-%m') AS month, COALESCE(SUM(x.amount), 0) AS total
           FROM expenses x
          WHERE 1=1 $xRange
          GROUP BY month", $xTypes, $xArgs);

    $income  = array_sum(array_map(fn($r) => (float) $r['total'], $incomeRows));
    $expense = array_sum(array_map(fn($r) => (float) $r['total'], $expenseRows));
    $net     = $income - $expense;

    // Month columns: both sides merged onto one timeline, so a month with
    // spending and no income still shows its loss.
    $merged = [];
    foreach ($incomeMonthRows as $m)  $merged[$m['month']]['income']  = (float) $m['total'];
    foreach ($expenseMonthRows as $m) $merged[$m['month']]['expense'] = (float) $m['total'];
    ksort($merged);

    $byMonth = [];
    foreach (report_month_series($merged, ['income' => 0, 'expense' => 0],
                                 $filters['from'], $filters['to']) as $month => $m) {
        $in  = (float) ($m['income'] ?? 0);
        $out = (float) ($m['expense'] ?? 0);
        $byMonth[$month] = ['month' => $month, 'income' => $in, 'expense' => $out, 'net' => $in - $out];
    }

    return [
        'basis'         => $accrual ? 'accrual' : 'cash',
        'basis_label'   => $accrual ? 'Accrual — income is what was invoiced'
                                    : 'Cash — income is what was received',
        'income_lines'  => $incomeRows,
        'expense_lines' => $expenseRows,
        'income'        => $income,
        'expense'       => $expense,
        'net'           => $net,
        // Margin against income, and undefined rather than 0% when nothing came
        // in — a month with expenses and no income has no margin, it has a loss.
        'margin'        => $income > 0 ? ($net / $income) * 100 : null,
        'by_month'      => $byMonth,
    ];
}

/* =========================================================================
 * 5. Customer statement
 * ====================================================================== */

/**
 * One customer's account: what they were billed, what they have paid, and what
 * is left — as a ledger, in date order, with a running balance.
 *
 * OPENING BALANCE is what makes it a statement rather than a filtered list.
 * Everything before `from` is collapsed into a single figure, so the closing
 * balance is the customer's REAL balance and not just the period's movement.
 * With no `from` (All time) the opening balance is zero and the ledger is the
 * whole history.
 *
 * Debits are invoices at their full value; credits are receipts. The invoice's
 * own amount_paid is deliberately not used — it would double-count the very
 * receipts listed underneath it.
 *
 * Returns null for a customer that doesn't exist; the caller decides what to
 * say about it.
 */
function report_statement(mysqli $conn, array $filters): ?array
{
    $customerId = (int) $filters['customer'];
    $customer   = $customerId ? customer_find($conn, $customerId) : null;
    if (!$customer) return null;

    $from = $filters['from'];
    $to   = $filters['to'];

    // ---- Opening balance: everything dated before the period starts.
    $opening = 0.0;
    if ($from !== '') {
        $billed = report_rows($conn,
            'SELECT COALESCE(SUM(total), 0) AS t FROM invoices
              WHERE customer_id = ? AND invoice_date < ?', 'is', [$customerId, $from]);
        $paid = report_rows($conn,
            'SELECT COALESCE(SUM(amount), 0) AS t FROM payments
              WHERE customer_id = ? AND payment_date < ?', 'is', [$customerId, $from]);
        $opening = (float) $billed[0]['t'] - (float) $paid[0]['t'];
    }

    // ---- The ledger. Two queries rather than a UNION so each side keeps its
    // own columns; they are merged and sorted in PHP, which also lets an
    // invoice and a receipt dated the same day fall in the readable order
    // (billed first, then settled).
    [$iRange, $iTypes, $iArgs] = report_range('invoice_date', $filters);
    $invoices = report_rows($conn,
        "SELECT id, invoice_no AS ref, invoice_date AS entry_date, due_date, total, status
           FROM invoices
          WHERE customer_id = ? $iRange", 'i' . $iTypes, array_merge([$customerId], $iArgs));

    [$pRange, $pTypes, $pArgs] = report_range('p.payment_date', $filters);
    $payments = report_rows($conn,
        "SELECT p.id, p.receipt_no AS ref, p.payment_date AS entry_date, p.amount,
                i.invoice_no, m.name AS method_name
           FROM payments p
           JOIN invoices i ON i.id = p.invoice_id
           JOIN payment_methods m ON m.id = p.method_id
          WHERE p.customer_id = ? $pRange", 'i' . $pTypes, array_merge([$customerId], $pArgs));

    $ledger = [];
    foreach ($invoices as $r) {
        $ledger[] = [
            'date'    => $r['entry_date'],
            'kind'    => 'invoice',
            'id'      => (int) $r['id'],
            'ref'     => (string) $r['ref'],
            'detail'  => 'Invoice' . ($r['due_date'] ? ' · due ' . fdate($r['due_date']) : ''),
            'debit'   => (float) $r['total'],
            'credit'  => 0.0,
        ];
    }
    foreach ($payments as $r) {
        $ledger[] = [
            'date'    => $r['entry_date'],
            'kind'    => 'payment',
            'id'      => (int) $r['id'],
            'ref'     => (string) ($r['ref'] ?: '—'),
            'detail'  => 'Payment · ' . $r['method_name'] . ' · against ' . $r['invoice_no'],
            'debit'   => 0.0,
            'credit'  => (float) $r['amount'],
        ];
    }

    usort($ledger, function ($a, $b) {
        if ($a['date'] !== $b['date']) return strcmp($a['date'], $b['date']);
        // Same day: the invoice comes before the receipt that settles it.
        if ($a['kind'] !== $b['kind']) return $a['kind'] === 'invoice' ? -1 : 1;
        return $a['id'] <=> $b['id'];
    });

    $balance = $opening;
    $debits  = 0.0;
    $credits = 0.0;
    foreach ($ledger as $i => $row) {
        $balance += $row['debit'] - $row['credit'];
        $debits  += $row['debit'];
        $credits += $row['credit'];
        $ledger[$i]['balance'] = $balance;
    }

    return [
        'customer' => $customer,
        'opening'  => $opening,
        'rows'     => $ledger,
        'debits'   => $debits,
        'credits'  => $credits,
        'closing'  => $balance,
        'aging'    => report_aging($conn, $customerId, $to),
    ];
}

/**
 * How overdue a customer's unpaid invoices are, as of $asOf (today when the
 * period has no end). Buckets are counted from the DUE date, falling back to the
 * invoice date where none was set — an invoice with no terms is due when it is
 * raised.
 *
 * "Current" is everything not yet due; the four buckets after it are the
 * standard 30-day ladder a collections call is made off.
 */
function report_aging(mysqli $conn, int $customerId, string $asOf = ''): array
{
    // Never later than today. A statement is often run to the end of the
    // current month, and ageing against a date that has not arrived yet would
    // report an invoice as 1–30 days overdue while it is still within terms.
    $today = date('Y-m-d');
    $asOf  = ($asOf !== '' && $asOf < $today) ? $asOf : $today;

    $rows = report_rows($conn,
        "SELECT invoice_no, invoice_date, due_date, total, amount_paid,
                (total - amount_paid) AS balance
           FROM invoices
          WHERE customer_id = ? AND (total - amount_paid) > 0 AND invoice_date <= ?
          ORDER BY COALESCE(due_date, invoice_date) ASC", 'is', [$customerId, $asOf]);

    $buckets = [
        'current' => ['label' => 'Not yet due', 'total' => 0.0, 'count' => 0],
        '1_30'    => ['label' => '1 – 30 days', 'total' => 0.0, 'count' => 0],
        '31_60'   => ['label' => '31 – 60 days', 'total' => 0.0, 'count' => 0],
        '61_90'   => ['label' => '61 – 90 days', 'total' => 0.0, 'count' => 0],
        'over_90' => ['label' => 'Over 90 days', 'total' => 0.0, 'count' => 0],
    ];

    $asOfTs = strtotime($asOf);
    $total  = 0.0;
    foreach ($rows as $r) {
        $due  = $r['due_date'] ?: $r['invoice_date'];
        $days = (int) floor(($asOfTs - strtotime($due)) / 86400);

        if     ($days <= 0) $key = 'current';
        elseif ($days <= 30) $key = '1_30';
        elseif ($days <= 60) $key = '31_60';
        elseif ($days <= 90) $key = '61_90';
        else                 $key = 'over_90';

        $buckets[$key]['total'] += (float) $r['balance'];
        $buckets[$key]['count']++;
        $total += (float) $r['balance'];
    }

    return ['buckets' => $buckets, 'total' => $total, 'as_of' => $asOf, 'invoices' => $rows];
}

/* =========================================================================
 * The dataset — what the PDF and the CSV are built from
 * ====================================================================== */

/**
 * Run whichever report $slug names. The screens call the report_*() functions
 * directly (they want the breakdowns too); this is the one entry point the two
 * dispatchers use, so neither of them carries a switch of its own.
 */
function report_run(mysqli $conn, string $slug, array $filters)
{
    switch ($slug) {
        case 'sales':     return report_sales($conn, $filters);
        case 'payments':  return report_payments($conn, $filters);
        case 'expenses':  return report_expenses($conn, $filters);
        case 'profit':    return report_profit_loss($conn, $filters);
        case 'statement': return report_statement($conn, $filters);
    }
    return null;
}

/**
 * The detail table's columns — shared by the PDF and the CSV so the two can
 * never drift apart. `w` is a relative width, scaled to the paper in
 * pdf_report_table(). `type` decides alignment and formatting in both.
 *
 * The HTML tables on the screens are written out by hand instead: they carry
 * links to the invoice and status pills, which are not columns of data.
 */
function report_columns(string $slug): array
{
    switch ($slug) {
        case 'sales':
            return [
                ['key' => 'invoice_no',   'label' => 'Invoice',  'type' => 'text',  'w' => 16],
                ['key' => 'invoice_date', 'label' => 'Date',     'type' => 'date',  'w' => 16],
                ['key' => 'customer',     'label' => 'Customer', 'type' => 'text',  'w' => 40],
                ['key' => 'status_label', 'label' => 'Status',   'type' => 'text',  'w' => 14],
                ['key' => 'subtotal',     'label' => 'Subtotal', 'type' => 'money', 'w' => 20],
                ['key' => 'tax_amount',   'label' => 'Tax',      'type' => 'money', 'w' => 18],
                ['key' => 'total',        'label' => 'Total',    'type' => 'money', 'w' => 20],
                ['key' => 'amount_paid',  'label' => 'Paid',     'type' => 'money', 'w' => 20],
                ['key' => 'balance',      'label' => 'Balance',  'type' => 'money', 'w' => 20],
            ];
        case 'payments':
            return [
                ['key' => 'receipt_no',   'label' => 'Receipt',  'type' => 'text',  'w' => 18],
                ['key' => 'payment_date', 'label' => 'Date',     'type' => 'date',  'w' => 18],
                ['key' => 'customer',     'label' => 'Customer', 'type' => 'text',  'w' => 44],
                ['key' => 'invoice_no',   'label' => 'Invoice',  'type' => 'text',  'w' => 18],
                ['key' => 'method_name',  'label' => 'Method',   'type' => 'text',  'w' => 24],
                ['key' => 'reference',    'label' => 'Reference','type' => 'text',  'w' => 24],
                ['key' => 'amount',       'label' => 'Amount',   'type' => 'money', 'w' => 22],
            ];
        case 'expenses':
            return [
                ['key' => 'expense_no',   'label' => 'Voucher',     'type' => 'text',  'w' => 18],
                ['key' => 'expense_date', 'label' => 'Date',        'type' => 'date',  'w' => 18],
                ['key' => 'account_name', 'label' => 'Account',     'type' => 'text',  'w' => 26],
                ['key' => 'description',  'label' => 'Description', 'type' => 'text',  'w' => 42],
                ['key' => 'payee',        'label' => 'Paid to',     'type' => 'text',  'w' => 26],
                ['key' => 'method_name',  'label' => 'Method',      'type' => 'text',  'w' => 22],
                ['key' => 'amount',       'label' => 'Amount',      'type' => 'money', 'w' => 22],
            ];
        case 'profit':
            return [
                ['key' => 'name',        'label' => 'Line',    'type' => 'text',   'w' => 70],
                ['key' => 'entry_count', 'label' => 'Entries', 'type' => 'number', 'w' => 20],
                ['key' => 'total',       'label' => 'Amount',  'type' => 'money',  'w' => 30],
            ];
        case 'statement':
            // "Invoiced" and "Paid", not "Debit" and "Credit": those are the
            // headings the screen carries, the three renderings have to agree
            // on their columns, and they are the plainer pair for a document
            // that goes to a customer rather than to a bookkeeper.
            return [
                ['key' => 'date',    'label' => 'Date',     'type' => 'date',  'w' => 16],
                ['key' => 'ref',     'label' => 'Ref',      'type' => 'text',  'w' => 26],
                ['key' => 'detail',  'label' => 'Details',  'type' => 'text',  'w' => 62],
                ['key' => 'debit',   'label' => 'Invoiced', 'type' => 'money', 'w' => 22],
                ['key' => 'credit',  'label' => 'Paid',     'type' => 'money', 'w' => 22],
                ['key' => 'balance', 'label' => 'Balance',  'type' => 'money', 'w' => 24],
            ];
    }
    return [];
}

/**
 * One cell, formatted for print or for a spreadsheet.
 *
 * $raw = true is the CSV: money goes out as a bare number so the column can be
 * summed in Excel, and a date as YYYY-MM-DD so it sorts. Formatting a figure for
 * a spreadsheet is how a column of money becomes a column of text.
 */
function report_cell($value, string $type, bool $raw = false): string
{
    // A blank in a money or count column stays blank. Casting it would print
    // 0.00 against a subtotal row that has no count of its own, and a zero is a
    // claim about the figures rather than the absence of one.
    if (($value === '' || $value === null) && $type !== 'text') {
        return '';
    }

    switch ($type) {
        case 'money':
            return $raw ? number_format((float) $value, 2, '.', '') : money((float) $value);
        case 'number':
            return $raw ? (string) (int) $value : number_format((int) $value);
        case 'date':
            return $raw ? (string) $value : fdate($value);
        default:
            // Blank, not an em dash. These two renderings are dense tables on
            // paper and in a spreadsheet, where an empty cell reads as empty;
            // the dash the screens print is there to hold a table row open,
            // which is a problem the printed grid does not have.
            return trim((string) $value);
    }
}
