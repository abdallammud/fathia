<?php
/**
 * Dashboard — the landing view (menu=dashboard).
 * Loaded through the front controller (index.php).
 *
 * WHAT THE SCREEN IS FOR, top to bottom: the figures that matter this month,
 * then the shape of the year in charts, then the rows behind them. Nothing on
 * it is an action — every card and table row links into the module that owns
 * the record, which is where the doing happens.
 *
 * EVERYTHING IS PERMISSION-GATED. Money is `dashboard.view_financials`, a
 * permission of its own, so front-desk staff open this same page without
 * revenue, spending or balances anywhere on it — and includes/dashboard.php is
 * never asked for the figures rather than being asked and then hidden. Each
 * table likewise needs the view permission for its own module.
 */
require_once __DIR__ . '/../includes/dashboard.php';

$showMoney = can('dashboard.view_financials');
$stats     = dash_summary($conn, $showMoney);

// Twelve months is one full seasonal cycle — the shortest window in which an
// events business can see that December is not like February.
$MONTHS = 12;

$cashflow    = $showMoney ? dash_cashflow($conn, $MONTHS) : [];
$invoiceMix  = can('invoices.view') ? dash_invoice_mix($conn) : [];
$topCustomers= ($showMoney && can('customers.view')) ? dash_top_customers($conn, $MONTHS) : [];
$expenseMix  = ($showMoney && can('expenses.view'))  ? dash_expense_mix($conn, $MONTHS) : [];

$recentInvoices = can('invoices.view') ? dash_recent_invoices($conn) : [];
$recentPayments = can('payments.view') ? dash_recent_payments($conn) : [];

$page_title  = 'Dashboard';
$active_menu = 'dashboard';
$page_charts = true;                       // loads Chart.js — see footer.php
require_once __DIR__ . '/../includes/layout/header.php';
?>

<!-- Greeting -->
<div class="mb-6">
    <p class="text-sm text-muted"><?= date('l, ') . fdate(date('Y-m-d')) ?></p>
    <h2 class="text-xl font-semibold text-brand-800">
        Welcome back<?= ($me = current_user()) ? ', ' . e(explode(' ', $me['name'])[0]) : '' ?> 👋
    </h2>
</div>

<!-- The month so far -->
<?php
$stat_cards = [];
if ($showMoney) {
    $stat_cards[] = ['label' => 'Received this month', 'value' => money($stats['received']),
                     'icon' => 'revenue', 'tone' => 'emerald',
                     'note' => 'invoiced ' . money($stats['invoiced']),
                     'href' => can('payments.view') ? url('payments') : null];
    $stat_cards[] = ['label' => 'Spent this month', 'value' => money($stats['spent']),
                     'icon' => 'expense', 'tone' => 'rose',
                     'note' => 'net ' . money($stats['received'] - $stats['spent']),
                     'href' => can('expenses.view') ? url('expenses') : null];
    $stat_cards[] = ['label' => 'Outstanding', 'value' => money($stats['outstanding']),
                     'icon' => 'outstanding', 'tone' => 'amber',
                     'note' => $stats['overdue_count'] > 0
                        ? money($stats['overdue']) . ' overdue on ' . number_format($stats['overdue_count'])
                          . ' invoice' . ($stats['overdue_count'] === 1 ? '' : 's')
                        : 'nothing overdue',
                     'href' => can('invoices.view') ? url_query('invoices', '', null, ['status' => 'overdue']) : null];
}
if (can('customers.view')) {
    $stat_cards[] = ['label' => 'Customers', 'value' => number_format($stats['customers']),
                     'icon' => 'customers', 'tone' => 'violet',
                     'note' => number_format($stats['invoices']) . ' invoice'
                               . ($stats['invoices'] === 1 ? '' : 's') . ' raised this month',
                     'href' => url('customers')];
}
if (!$showMoney && can('quotes.view')) {
    $stat_cards[] = ['label' => 'Open quotations', 'value' => number_format($stats['quotes_open']),
                     'icon' => 'quote', 'tone' => 'sky', 'href' => url('quotes')];
}
$stat_cols = count($stat_cards) <= 2 ? 'sm:grid-cols-2' : 'sm:grid-cols-2 xl:grid-cols-4';
require __DIR__ . '/../includes/layout/statCards.php';
?>

<?php if ($showMoney || $invoiceMix): ?>
<!-- The year in shape -->
<div class="grid grid-cols-1 xl:grid-cols-3 gap-4 mt-6">

    <?php if ($showMoney): ?>
        <div class="card xl:col-span-2">
            <div class="card-header">
                <h3 class="card-title">Income vs expenses</h3>
                <span class="badge badge-muted ml-2">Last <?= $MONTHS ?> months</span>
            </div>
            <div class="card-pad">
                <?php chart_canvas('cashflowChart', [
                    'type'   => 'bar',
                    'labels' => $cashflow['labels'],
                    'money'  => true,
                    'datasets' => [
                        ['label' => 'Received', 'data' => $cashflow['received'], 'color' => '#1F9D55'],
                        ['label' => 'Spent',    'data' => $cashflow['spent'],    'color' => '#C0341D'],
                        ['label' => 'Net', 'type' => 'line', 'data' => $cashflow['net'], 'color' => '#51105E'],
                    ],
                ], 'No money has moved in the last ' . $MONTHS . ' months.', 'chart-box chart-box-tall'); ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($invoiceMix): ?>
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Invoice book</h3>
                <?php if (can('invoices.view')): ?>
                    <a href="<?= url('invoices') ?>" class="btn btn-ghost btn-sm ml-auto">View all</a>
                <?php endif; ?>
            </div>
            <div class="card-pad">
                <?php // Counts, not money: this slice answers "how many are still
                      // open", which everyone who may open the module can be shown.
                      // What they are worth is the outstanding tile, behind the
                      // financials permission.
                chart_canvas('invoiceMixChart', [
                    'type'     => 'doughnut',
                    'labels'   => array_column($invoiceMix, 'label'),
                    'datasets' => [[
                        'label' => 'Invoices',
                        'data'  => array_map(fn($r) => $r['count'], $invoiceMix),
                        'backgroundColor' => array_map(fn($r) => [
                            'paid' => '#1F9D55', 'partial' => '#C77700',
                            'unpaid' => '#6B6570', 'overdue' => '#C0341D',
                        ][$r['key']] ?? '#51105E', $invoiceMix),
                    ]],
                ], 'No invoices have been raised yet.', 'chart-box chart-box-tall'); ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($topCustomers || $expenseMix): ?>
<div class="grid grid-cols-1 xl:grid-cols-2 gap-4 mt-4">

    <?php if ($topCustomers): ?>
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Top customers by receipts</h3>
                <span class="badge badge-muted ml-2">Last <?= $MONTHS ?> months</span>
            </div>
            <div class="card-pad">
                <?php chart_canvas('topCustomersChart', [
                    'type'       => 'bar',
                    'horizontal' => true,
                    'hideLegend' => true,
                    'money'      => true,
                    'labels'     => array_column($topCustomers, 'name'),
                    'datasets'   => [[
                        'label' => 'Received',
                        'data'  => array_map(fn($r) => (float) $r['total'], $topCustomers),
                        'colorPerPoint' => true,
                    ]],
                ], 'No payments have been recorded yet.'); ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($expenseMix): ?>
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Expense breakdown</h3>
                <span class="badge badge-muted ml-2">Last <?= $MONTHS ?> months</span>
                <?php if (can('expenses.view')): ?>
                    <a href="<?= url('expenses') ?>" class="btn btn-ghost btn-sm ml-auto">View all</a>
                <?php endif; ?>
            </div>
            <div class="card-pad">
                <?php chart_canvas('expenseMixChart', [
                    'type'     => 'doughnut',
                    'money'    => true,
                    'labels'   => array_column($expenseMix, 'name'),
                    'datasets' => [[
                        'label' => 'Spent',
                        'data'  => array_map(fn($r) => (float) $r['total'], $expenseMix),
                    ]],
                ], 'Nothing has been spent yet.'); ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- The rows behind the figures -->
<div class="grid grid-cols-1 xl:grid-cols-2 gap-4 mt-4">

    <?php if (can('invoices.view')): ?>
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Recent invoices</h3>
                <a href="<?= url('invoices') ?>" class="btn btn-ghost btn-sm ml-auto">View all</a>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Invoice</th><th>Customer</th><th>Date</th>
                            <?php if ($showMoney): ?><th class="text-right">Total</th><?php endif; ?>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($recentInvoices): foreach ($recentInvoices as $r): ?>
                        <tr>
                            <td class="whitespace-nowrap">
                                <a href="<?= url('invoices', 'view', (int)$r['id']) ?>" class="font-medium text-brand-700 hover:underline"><?= e($r['invoice_no']) ?></a>
                            </td>
                            <td><?= e($r['customer_name']) ?></td>
                            <td class="text-muted whitespace-nowrap"><?= e(fdate($r['invoice_date'])) ?></td>
                            <?php if ($showMoney): ?>
                                <td class="text-right whitespace-nowrap font-medium"><?= e(money($r['total'])) ?></td>
                            <?php endif; ?>
                            <td><?= invoice_badge($r) ?></td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="<?= $showMoney ? 5 : 4 ?>">
                            <div class="empty">
                                <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 14l2 2 4-4m1 8H8a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                <p>No invoices yet.</p>
                            </div>
                        </td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <?php if (can('payments.view')): ?>
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Recent payments</h3>
                <a href="<?= url('payments') ?>" class="btn btn-ghost btn-sm ml-auto">View all</a>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Receipt</th><th>Customer</th><th>Date</th><th>Method</th>
                            <?php if ($showMoney): ?><th class="text-right">Amount</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($recentPayments): foreach ($recentPayments as $r): ?>
                        <tr>
                            <td class="whitespace-nowrap">
                                <a href="<?= url('payments', 'view', (int)$r['id']) ?>" class="font-medium text-brand-700 hover:underline"><?= e($r['receipt_no']) ?: '—' ?></a>
                            </td>
                            <td><?= e($r['customer_name']) ?></td>
                            <td class="text-muted whitespace-nowrap"><?= e(fdate($r['payment_date'])) ?></td>
                            <td><span class="badge badge-muted"><?= e($r['method_name']) ?></span></td>
                            <?php if ($showMoney): ?>
                                <td class="text-right whitespace-nowrap font-medium"><?= e(money($r['amount'])) ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="<?= $showMoney ? 5 : 4 ?>">
                            <div class="empty">
                                <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                                <p>No payments yet.</p>
                            </div>
                        </td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
