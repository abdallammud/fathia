<?php
/**
 * Dashboard — the query layer.
 * ---------------------------------------------------------------------------
 * Nothing here writes, so unlike customer.php or expense.php there is no action
 * router at the foot of this file: the dashboard only ever asks questions.
 *
 * EVERY FIGURE IS ITS OWN QUERY, and the view calls only the ones the user is
 * allowed to see. That is deliberate — `dashboard.view_financials` is a
 * permission of its own, so front-desk staff open the same screen without
 * revenue, spending or balances on it, and the numbers they may not see are
 * never computed rather than computed and hidden.
 *
 * The month-by-month series feed Chart.js through chart_canvas(); the tables
 * are the same rows the registers show, cut to the handful worth a glance.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utilities.php';
require_once __DIR__ . '/invoice.php';          // invoice_badge(), invoice_balance()

/**
 * A guarded single-value query. A half-migrated database (a table that is not
 * there yet) must not take the whole landing page down with it — the tile just
 * reads zero.
 */
function dash_scalar(mysqli $conn, string $sql, string $types = '', array $args = [], $default = 0)
{
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$args);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
        return $row ? $row[0] : $default;
    } catch (mysqli_sql_exception $e) {
        return $default;
    }
}

/** The same, for a set of rows. */
function dash_rows(mysqli $conn, string $sql, string $types = '', array $args = []): array
{
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$args);
        mysqli_stmt_execute($stmt);
        return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    } catch (mysqli_sql_exception $e) {
        return [];
    }
}

/**
 * The first day of the month $months back, inclusive of the current one:
 * dash_window(12) on 11 Aug 2026 -> '2025-09-01', which is twelve columns
 * ending with this month.
 */
function dash_window(int $months = 12): string
{
    return date('Y-m-01', strtotime('-' . ($months - 1) . ' months'));
}

/**
 * The headline figures. Each key is computed only when it is asked for, so the
 * caller passes what the user may see rather than filtering afterwards.
 */
function dash_summary(mysqli $conn, bool $money = true): array
{
    $monthStart = date('Y-m-01');
    $monthEnd   = date('Y-m-t');
    $out = [];

    if ($money) {
        $out['received'] = (float) dash_scalar($conn,
            'SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_date BETWEEN ? AND ?',
            'ss', [$monthStart, $monthEnd]);

        $out['spent'] = (float) dash_scalar($conn,
            'SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND ?',
            'ss', [$monthStart, $monthEnd]);

        // Everything still owed, of any age — not just this month's. "What are
        // we owed" is never a question about a calendar month.
        $out['outstanding'] = (float) dash_scalar($conn,
            "SELECT COALESCE(SUM(total - amount_paid),0) FROM invoices WHERE status <> 'paid'");

        $out['overdue'] = (float) dash_scalar($conn,
            "SELECT COALESCE(SUM(total - amount_paid),0) FROM invoices
              WHERE status <> 'paid' AND due_date IS NOT NULL AND due_date < CURDATE()");

        $out['overdue_count'] = (int) dash_scalar($conn,
            "SELECT COUNT(*) FROM invoices
              WHERE status <> 'paid' AND due_date IS NOT NULL AND due_date < CURDATE()");

        $out['invoiced'] = (float) dash_scalar($conn,
            'SELECT COALESCE(SUM(total),0) FROM invoices WHERE invoice_date BETWEEN ? AND ?',
            'ss', [$monthStart, $monthEnd]);
    }

    $out['customers'] = (int) dash_scalar($conn, 'SELECT COUNT(*) FROM customers');
    $out['invoices']  = (int) dash_scalar($conn,
        'SELECT COUNT(*) FROM invoices WHERE invoice_date BETWEEN ? AND ?', 'ss', [$monthStart, $monthEnd]);
    $out['quotes_open'] = (int) dash_scalar($conn,
        "SELECT COUNT(*) FROM quotations WHERE status IN ('draft','sent')");

    return $out;
}

/**
 * Money in against money out, one column per month.
 *
 * Returns ['labels' => ['Sep 2025', …], 'received' => [...], 'spent' => [...],
 * 'net' => [...]] — already gap-filled, because a month nothing happened in is
 * a fact about the business and dropping it would make three bars read as three
 * consecutive months.
 *
 * CASH BASIS on both sides: what actually arrived and what actually left, which
 * is the pair that can honestly be drawn on one axis. Invoiced-but-unpaid is
 * the outstanding tile's job, not this chart's.
 */
function dash_cashflow(mysqli $conn, int $months = 12): array
{
    $from = dash_window($months);

    $in = $out = [];
    foreach (dash_rows($conn,
        "SELECT DATE_FORMAT(payment_date,'%Y-%m') AS m, COALESCE(SUM(amount),0) AS t
           FROM payments WHERE payment_date >= ? GROUP BY m", 's', [$from]) as $r) {
        $in[$r['m']] = (float) $r['t'];
    }
    foreach (dash_rows($conn,
        "SELECT DATE_FORMAT(expense_date,'%Y-%m') AS m, COALESCE(SUM(amount),0) AS t
           FROM expenses WHERE expense_date >= ? GROUP BY m", 's', [$from]) as $r) {
        $out[$r['m']] = (float) $r['t'];
    }

    $labels = $received = $spent = $net = [];
    for ($i = 0; $i < $months; $i++) {
        $key = date('Y-m', strtotime($from . ' +' . $i . ' months'));
        $r = $in[$key]  ?? 0.0;
        $s = $out[$key] ?? 0.0;
        $labels[]   = date('M Y', strtotime($key . '-01'));
        $received[] = round($r, 2);
        $spent[]    = round($s, 2);
        $net[]      = round($r - $s, 2);
    }

    return ['labels' => $labels, 'received' => $received, 'spent' => $spent, 'net' => $net];
}

/**
 * How the invoice book stands, as counts and money.
 *
 * OVERDUE IS CARVED OUT of unpaid rather than sitting beside it: an invoice is
 * unpaid *or* overdue on this chart, never both, or the slices would add up to
 * more than the book. It is the same view invoice_badge() takes on the row.
 */
function dash_invoice_mix(mysqli $conn): array
{
    $rows = dash_rows($conn,
        "SELECT CASE
                    WHEN status = 'paid' THEN 'paid'
                    WHEN due_date IS NOT NULL AND due_date < CURDATE() THEN 'overdue'
                    ELSE status
                END AS bucket,
                COUNT(*) AS c, COALESCE(SUM(total),0) AS t, COALESCE(SUM(total - amount_paid),0) AS balance
           FROM invoices GROUP BY bucket");

    $order = ['paid' => 'Paid', 'partial' => 'Part paid', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue'];
    $out = [];
    foreach ($order as $key => $label) {
        foreach ($rows as $r) {
            if ($r['bucket'] === $key) {
                $out[] = ['key' => $key, 'label' => $label, 'count' => (int) $r['c'],
                          'total' => (float) $r['t'], 'balance' => (float) $r['balance']];
            }
        }
    }
    return $out;
}

/** Who paid the most over the window — the customers the business runs on. */
function dash_top_customers(mysqli $conn, int $months = 12, int $limit = 6): array
{
    return dash_rows($conn,
        'SELECT c.id, c.name, COALESCE(SUM(p.amount),0) AS total, COUNT(*) AS payments
           FROM payments p JOIN customers c ON c.id = p.customer_id
          WHERE p.payment_date >= ?
          GROUP BY c.id, c.name
          ORDER BY total DESC
          LIMIT ?', 'si', [dash_window($months), $limit]);
}

/** The expense breakdown over the window, biggest account first. */
function dash_expense_mix(mysqli $conn, int $months = 12, int $limit = 7): array
{
    return dash_rows($conn,
        'SELECT COALESCE(a.name, ?) AS name, COALESCE(SUM(x.amount),0) AS total, COUNT(*) AS vouchers
           FROM expenses x LEFT JOIN expense_accounts a ON a.id = x.account_id
          WHERE x.expense_date >= ?
          GROUP BY a.id, name
          ORDER BY total DESC
          LIMIT ?', 'ssi', ['Unclassified', dash_window($months), $limit]);
}

/** The latest invoices raised, for the table under the charts. */
function dash_recent_invoices(mysqli $conn, int $limit = 8): array
{
    return dash_rows($conn,
        'SELECT i.id, i.invoice_no, i.invoice_date, i.due_date, i.total, i.amount_paid, i.status,
                c.name AS customer_name
           FROM invoices i JOIN customers c ON c.id = i.customer_id
          ORDER BY i.invoice_date DESC, i.id DESC
          LIMIT ?', 'i', [$limit]);
}

/** The latest receipts taken. */
function dash_recent_payments(mysqli $conn, int $limit = 8): array
{
    return dash_rows($conn,
        'SELECT p.id, p.receipt_no, p.payment_date, p.amount,
                i.id AS invoice_id, i.invoice_no,
                c.name AS customer_name, m.name AS method_name
           FROM payments p
           JOIN invoices i ON i.id = p.invoice_id
           JOIN customers c ON c.id = p.customer_id
           JOIN payment_methods m ON m.id = p.method_id
          ORDER BY p.payment_date DESC, p.id DESC
          LIMIT ?', 'i', [$limit]);
}

/*
 * No dash_outstanding() here any more. The collections list that used to sit at
 * the foot of the dashboard has been removed along with its query: what is owed
 * is still on the screen as a figure (the Outstanding tile, from
 * dash_summary()), and the list behind it is the invoice register filtered to
 * unpaid — which is where chasing is actually done.
 */
