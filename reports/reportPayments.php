<?php
/**
 * Payments report — money received over a period (/reports/payments).
 *
 * The mirror of the sales report, and the one to reconcile a bank statement
 * against: it counts money on the day it ARRIVED, whatever the invoice behind
 * it is dated. That is why "by method" is the breakdown that leads — a
 * reconciliation is done one channel at a time.
 */
require_once __DIR__ . '/../includes/report.php';

$report_def = report_find('payments');
require_permission($report_def['perm'], 'You do not have permission to open the payments report.');

$report_filters = report_filters();
$data   = report_payments($conn, $report_filters);
$totals = $data['totals'];

$showMoney = can('dashboard.view_financials');

// The table pages; the totals, breakdowns and exports still cover the whole
// period — see report_page_rows().
$page     = page_number();
$pageRows = report_page_rows($data['rows'], $page);

$page_title   = 'Payments report';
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

    <?php
    $stat_cards = [
        ['label' => 'Received',        'value' => money($totals['received']),      'icon' => 'revenue',  'tone' => 'emerald'],
        ['label' => 'Receipts',        'value' => number_format($totals['count']), 'icon' => 'receipt',  'tone' => 'violet'],
        ['label' => 'Customers',       'value' => number_format($totals['customers']), 'icon' => 'customers', 'tone' => 'indigo'],
        ['label' => 'Average receipt', 'value' => money($totals['average']),       'icon' => 'average',  'tone' => 'sky'],
    ];
    ?>
    <div class="mb-5"><?php require __DIR__ . '/../includes/layout/statCards.php'; ?></div>

    <?php // The one table this report is. The by-method and month-by-month
          // breakdowns have come off: a payments report is the list of
          // receipts, and the method filter above answers the grouping. ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Receipts</h3>
            <span class="badge badge-muted ml-2"><?= number_format($totals['count']) ?></span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Receipt</th><th>Date</th><th>Customer</th><th>Invoice</th>
                        <th>Method</th><th>Reference</th>
                        <th class="text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($pageRows): foreach ($pageRows as $r): ?>
                    <tr>
                        <td class="font-medium whitespace-nowrap">
                            <?php if (can('payments.view')): ?>
                                <a href="<?= e(url('payments', 'view', $r['id'])) ?>" class="text-brand-700 hover:underline"><?= e($r['receipt_no'] ?: 'Receipt #' . $r['id']) ?></a>
                            <?php else: ?>
                                <span class="text-brand-800"><?= e($r['receipt_no'] ?: '—') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="whitespace-nowrap"><?= e(fdate($r['payment_date'])) ?></td>
                        <td>
                            <?php if (can('customers.view')): ?>
                                <a href="<?= e(url('customers', 'view', $r['customer_id'])) ?>" class="hover:underline"><?= e($r['customer']) ?></a>
                            <?php else: ?>
                                <?= e($r['customer']) ?>
                            <?php endif; ?>
                        </td>
                        <td class="whitespace-nowrap">
                            <?php if (can('invoices.view')): ?>
                                <a href="<?= e(url('invoices', 'view', $r['invoice_id'])) ?>" class="hover:underline text-brand-700"><?= e($r['invoice_no']) ?></a>
                            <?php else: ?>
                                <?= e($r['invoice_no']) ?>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge badge-muted"><?= e($r['method_name']) ?></span></td>
                        <td class="text-muted"><?= e($r['reference'] ?: '—') ?></td>
                        <td class="text-right font-medium whitespace-nowrap"><?= e(money($r['amount'])) ?></td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="7" class="text-center text-muted py-10">No money was received in this period.</td></tr>
                <?php endif; ?>
                </tbody>
                <?php // The foot is the PERIOD's total, not the page's. ?>
                <?php if ($data['rows']): ?>
                    <tfoot>
                        <tr class="bg-brand-50 font-semibold text-brand-800">
                            <td colspan="6">Total received</td>
                            <td class="text-right whitespace-nowrap"><?= e(money($totals['received'])) ?></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>

        <?php $pg = ['total' => count($data['rows']), 'page' => $page, 'label' => 'receipts'];
              require __DIR__ . '/../includes/layout/pagination.php'; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
