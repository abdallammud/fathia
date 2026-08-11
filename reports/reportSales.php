<?php
/**
 * Sales report — what was invoiced over a period (/reports/sales).
 *
 * INVOICE-DATE BASIS. This screen answers "what did we sell in March", so an
 * invoice belongs to the month it was raised in even if it was settled in May.
 * What was collected in March is the payments report, and the two disagreeing
 * is exactly why both exist — see the note on report_sales().
 *
 * The permission is re-asserted here as well as in the router: this file is a
 * real path on disk (reports/reportSales.php) and therefore reachable without
 * going through index.php.
 */
require_once __DIR__ . '/../includes/report.php';

$report_def = report_find('sales');
require_permission($report_def['perm'], 'You do not have permission to open the sales report.');

$report_filters = report_filters();
$data   = report_sales($conn, $report_filters);
$totals = $data['totals'];

// The figures themselves are behind the same permission that hides money on the
// dashboard and the registers. Without it there is nothing to show here, so say
// so rather than rendering an empty shell.
$showMoney = can('dashboard.view_financials');

// The table pages; the totals, breakdowns and exports still cover the whole
// period — see report_page_rows().
$page     = page_number();
$pageRows = report_page_rows($data['rows'], $page);

$page_title   = 'Sales report';
$active_menu  = 'reports';
$page_scripts = [asset('js/reports.js')];
require_once __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/reportHeader.php';
require __DIR__ . '/../includes/layout/reportFilters.php';
?>

<?php if (!$showMoney): ?>
    <div class="flash flash-info" role="status">
        <span>You can open this report, but not the figures on it. Ask an administrator for the “See financial figures” permission.</span>
    </div>
<?php else: ?>

    <!-- What the period came to -->
    <?php
    $stat_cards = [
        ['label' => 'Invoiced',        'value' => money($totals['total']),   'icon' => 'invoice', 'tone' => 'violet'],
        ['label' => 'Paid',            'value' => money($totals['paid']),    'icon' => 'revenue', 'tone' => 'emerald'],
        ['label' => 'Outstanding',     'value' => money($totals['balance']),
         'icon' => 'outstanding', 'tone' => $totals['balance'] > 0 ? 'amber' : 'emerald'],
        ['label' => 'Invoices',        'value' => number_format($totals['count']), 'icon' => 'folder', 'tone' => 'slate'],
        ['label' => 'Average invoice', 'value' => money($totals['average']), 'icon' => 'average', 'tone' => 'sky'],
    ];
    $stat_cols = 'sm:grid-cols-2 xl:grid-cols-5';
    ?>
    <div class="mb-5"><?php require __DIR__ . '/../includes/layout/statCards.php'; ?></div>

    <!-- The invoices themselves -->
    <?php // The one table this report is. The by-customer and month-by-month
          // breakdowns have come off: a sales report is the list of invoices
          // raised, and a reader who wants it grouped has the filters above. ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Invoices raised</h3>
            <span class="badge badge-muted ml-2"><?= number_format($totals['count']) ?></span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Invoice</th><th>Date</th><th>Customer</th><th>Status</th>
                        <th class="text-right">Subtotal</th>
                        <th class="text-right">Tax</th>
                        <th class="text-right">Total</th>
                        <th class="text-right">Paid</th>
                        <th class="text-right">Balance</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($pageRows): foreach ($pageRows as $r): ?>
                    <tr>
                        <td class="font-medium text-brand-800 whitespace-nowrap">
                            <?php if (can('invoices.view')): ?>
                                <a href="<?= e(url('invoices', 'view', $r['id'])) ?>" class="hover:underline"><?= e($r['invoice_no']) ?></a>
                            <?php else: ?>
                                <?= e($r['invoice_no']) ?>
                            <?php endif; ?>
                        </td>
                        <td class="whitespace-nowrap"><?= e(fdate($r['invoice_date'])) ?></td>
                        <td>
                            <?php if (can('customers.view')): ?>
                                <a href="<?= e(url('customers', 'view', $r['customer_id'])) ?>" class="hover:underline"><?= e($r['customer']) ?></a>
                            <?php else: ?>
                                <?= e($r['customer']) ?>
                            <?php endif; ?>
                        </td>
                        <td><?= invoice_badge($r) ?></td>
                        <td class="text-right whitespace-nowrap"><?= e(money($r['subtotal'])) ?></td>
                        <td class="text-right whitespace-nowrap text-muted"><?= e(money($r['tax_amount'])) ?></td>
                        <td class="text-right font-medium whitespace-nowrap"><?= e(money($r['total'])) ?></td>
                        <td class="text-right whitespace-nowrap"><?= e(money($r['amount_paid'])) ?></td>
                        <td class="text-right whitespace-nowrap <?= (float) $r['balance'] > 0 ? 'text-rose-700 font-medium' : 'text-muted' ?>">
                            <?= e(money($r['balance'])) ?>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="9" class="text-center text-muted py-10">No invoices were raised in this period.</td></tr>
                <?php endif; ?>
                </tbody>
                <?php // The foot is the PERIOD's total, not the page's — a report
                      // footer that changed as you paged would be a different
                      // figure on every screen. ?>
                <?php if ($data['rows']): ?>
                    <tfoot>
                        <tr class="bg-brand-50 font-semibold text-brand-800">
                            <td colspan="4">Total</td>
                            <td class="text-right whitespace-nowrap"><?= e(money($totals['subtotal'])) ?></td>
                            <td class="text-right whitespace-nowrap"><?= e(money($totals['tax'])) ?></td>
                            <td class="text-right whitespace-nowrap"><?= e(money($totals['total'])) ?></td>
                            <td class="text-right whitespace-nowrap"><?= e(money($totals['paid'])) ?></td>
                            <td class="text-right whitespace-nowrap"><?= e(money($totals['balance'])) ?></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>

        <?php $pg = ['total' => count($data['rows']), 'page' => $page, 'label' => 'invoices'];
              require __DIR__ . '/../includes/layout/pagination.php'; ?>
    </div>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
