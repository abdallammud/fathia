<?php
/**
 * Expenses report — what was spent, and on what (/reports/expenses).
 *
 * THE BREAKDOWN LEADS, the voucher list follows. Every other register on this
 * screen is a list with a summary under it; here it is the other way round,
 * because "where did the money go" is the question and the vouchers are the
 * evidence for the answer rather than the answer itself. It is also the whole
 * reason `account_id` is a picker and not a text box — see includes/expense.php.
 */
require_once __DIR__ . '/../includes/report.php';

$report_def = report_find('expenses');
require_permission($report_def['perm'], 'You do not have permission to open the expenses report.');

$report_filters = report_filters();
$data   = report_expenses($conn, $report_filters);
$totals = $data['totals'];

$showMoney = can('dashboard.view_financials');

// The table pages; the totals, breakdowns and exports still cover the whole
// period — see report_page_rows().
$page     = page_number();
$pageRows = report_page_rows($data['rows'], $page);

$page_title   = 'Expenses report';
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
        ['label' => 'Spent',           'value' => money($totals['spent']),            'icon' => 'expense', 'tone' => 'rose'],
        ['label' => 'Vouchers',        'value' => number_format($totals['count']),    'icon' => 'folder',  'tone' => 'violet'],
        ['label' => 'Accounts used',   'value' => number_format($totals['accounts']), 'icon' => 'tag',     'tone' => 'indigo'],
        ['label' => 'Average voucher', 'value' => money($totals['average']),          'icon' => 'average', 'tone' => 'sky'],
    ];
    ?>
    <div class="mb-5"><?php require __DIR__ . '/../includes/layout/statCards.php'; ?></div>

    <?php // The one table this report is. The by-account, by-method and
          // month-by-month breakdowns have come off: this report is the
          // voucher list, and the account and method filters above are how
          // it is narrowed. ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">All expenses</h3>
            <span class="badge badge-muted ml-2"><?= number_format($totals['count']) ?></span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Voucher</th><th>Date</th><th>Account</th><th>Description</th>
                        <th>Paid to</th><th>Method</th>
                        <th class="text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($pageRows): foreach ($pageRows as $r): ?>
                    <tr>
                        <td class="font-medium whitespace-nowrap">
                            <?php if (can('expenses.view')): ?>
                                <a href="<?= e(url('expenses', 'view', $r['id'])) ?>" class="text-brand-700 hover:underline"><?= e($r['expense_no'] ?: 'Expense #' . $r['id']) ?></a>
                            <?php else: ?>
                                <span class="text-brand-800"><?= e($r['expense_no'] ?: '—') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="whitespace-nowrap"><?= e(fdate($r['expense_date'])) ?></td>
                        <td class="whitespace-nowrap">
                            <?= $r['account_name']
                                ? e(expense_account_label($r['account_code'], $r['account_name']))
                                : '<span class="text-muted">Unclassified</span>' ?>
                        </td>
                        <td><?= e($r['description']) ?></td>
                        <td class="text-muted"><?= e($r['payee'] ?: '—') ?></td>
                        <td><span class="badge badge-muted"><?= e($r['method_name']) ?></span></td>
                        <td class="text-right font-medium whitespace-nowrap"><?= e(money($r['amount'])) ?></td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="7" class="text-center text-muted py-10">Nothing was spent in this period.</td></tr>
                <?php endif; ?>
                </tbody>
                <?php // The foot is the PERIOD's total, not the page's. ?>
                <?php if ($data['rows']): ?>
                    <tfoot>
                        <tr class="bg-brand-50 font-semibold text-brand-800">
                            <td colspan="6">Total spent</td>
                            <td class="text-right whitespace-nowrap"><?= e(money($totals['spent'])) ?></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>

        <?php $pg = ['total' => count($data['rows']), 'page' => $page, 'label' => 'vouchers'];
              require __DIR__ . '/../includes/layout/pagination.php'; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
