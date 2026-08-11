<?php
/**
 * Reports — the hub (the module landing page, /reports).
 *
 * A card per report the user may open, plus a snapshot of the month so far.
 * Nothing is filtered here: the hub is the index, and every question is asked
 * on the report itself.
 *
 * NO TAB STRIP. Reports are documents, not tabs of one screen — the way to a
 * report is this page, and the way back is the link in each report's header.
 * That also lets a report's own title and period own the top of its page, which
 * is what a printed copy is read by.
 *
 * THE SNAPSHOT IS BUILT PER PERMISSION, not per role — each figure is computed
 * only when its own report is open to this user, so an Accountant blocked from
 * the profit & loss sees income and spending without being handed the net they
 * were not meant to see.
 */
require_once __DIR__ . '/../includes/report.php';

$reports = report_visible();

// This month, for the snapshot — not report_filters(), which reads the query
// string: the hub takes no filters, so it always answers for the current month.
$period = ['from' => date('Y-m-01'), 'to' => date('Y-m-t'), 'preset' => 'this_month',
           'label' => report_period_label(date('Y-m-01'), date('Y-m-t')),
           'customer' => 0, 'method' => 0, 'account' => 0, 'status' => '', 'basis' => 'cash'];

$showMoney = can('dashboard.view_financials');
$snapshot  = [];

if ($showMoney) {
    if (can('reports.sales')) {
        $sales = report_sales($conn, $period);
        $snapshot[] = ['label' => 'Invoiced', 'value' => money($sales['totals']['total']),
                       'icon' => 'invoice', 'tone' => 'violet',
                       'note'  => number_format($sales['totals']['count']) . ' invoices', 'slug' => 'sales'];
        $snapshot[] = ['label' => 'Outstanding', 'value' => money($sales['totals']['balance']),
                       'icon' => 'outstanding', 'tone' => 'amber',
                       'note'  => 'on invoices raised this month', 'slug' => 'sales'];
    }
    if (can('reports.payments')) {
        $payments = report_payments($conn, $period);
        $snapshot[] = ['label' => 'Received', 'value' => money($payments['totals']['received']),
                       'icon' => 'revenue', 'tone' => 'emerald',
                       'note'  => number_format($payments['totals']['count']) . ' receipts', 'slug' => 'payments'];
    }
    if (can('reports.expenses')) {
        $expenses = report_expenses($conn, $period);
        $snapshot[] = ['label' => 'Spent', 'value' => money($expenses['totals']['spent']),
                       'icon' => 'expense', 'tone' => 'rose',
                       'note'  => number_format($expenses['totals']['count']) . ' vouchers', 'slug' => 'expenses'];
    }
}

$page_title   = 'Reports';
$active_menu  = 'reports';
$page_scripts = [asset('js/reports.js')];
require_once __DIR__ . '/../includes/layout/header.php';
?>

<header class="page-head mb-5">
    <div>
        <h2 class="page-head-title">Reports</h2>
        <p class="page-head-meta">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M8 7V3m8 4V3M3 11h18M5 5h14a2 2 0 012 2v12a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2z"/></svg>
            <?= e($period['label']) ?>
        </p>
    </div>
</header>

<?php // The month so far, on the dashboard's card component — each tile links
      // into the report the figure came out of.
if ($snapshot):
    $stat_cards = array_map(fn($t) => [
        'label' => $t['label'], 'value' => $t['value'], 'note' => $t['note'],
        'icon'  => $t['icon'],  'tone'  => $t['tone'],
        'href'  => url('reports', $t['slug']),
    ], $snapshot);
    $stat_cols = count($stat_cards) <= 2 ? 'sm:grid-cols-2' : 'sm:grid-cols-2 xl:grid-cols-4';
    require __DIR__ . '/../includes/layout/statCards.php';
endif; ?>

<?php if (!$reports): ?>
    <div class="card mt-5">
        <div class="empty">
            <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3v18h18M7 15l3-4 3 3 5-7"/></svg>
            <p class="font-medium text-brand-800">No reports are open to you</p>
            <p class="text-sm mt-1">Ask an administrator for access to the reports you need.</p>
        </div>
    </div>
<?php else: ?>
    <div class="card mt-5">
        <div class="card-header">
            <h3 class="card-title">Available reports</h3>
            <span class="badge badge-muted ml-2"><?= count($reports) ?></span>
        </div>

        <div class="card-pad grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
            <?php foreach ($reports as $r):
                // A report that cannot run without a choice says so on its card,
                // so nobody clicks through expecting figures.
                $needs = report_required_filters($r);
                // One tone per report, in registry order, matching the KPI tiles.
                $tone  = ['sales' => 'violet', 'payments' => 'emerald', 'expenses' => 'rose',
                          'profit' => 'sky', 'statement' => 'indigo'][$r['slug']] ?? 'slate';
            ?>
                <a href="<?= e(url('reports', $r['slug'])) ?>"
                   class="flex items-start gap-3 p-4 rounded-xl border border-brand-100 bg-white hover:border-brand-200 hover:shadow-card transition group">
                    <span class="kpi-icon kpi-icon-<?= e($tone) ?>"><?= report_icon($r['slug']) ?></span>
                    <div class="min-w-0">
                        <h4 class="font-semibold text-brand-800 group-hover:text-brand-700"><?= e($r['label']) ?></h4>
                        <p class="text-sm text-muted mt-1"><?= e($r['blurb']) ?></p>
                        <?php if ($needs): ?>
                            <p class="text-xs text-amber-700 mt-2">Needs <?= e(implode(' and ', $needs)) ?></p>
                        <?php endif; ?>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
