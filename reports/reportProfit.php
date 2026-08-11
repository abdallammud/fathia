<?php
/**
 * Profit & loss — income against spending (/reports/profit).
 *
 * TWO BASES, ONE SWITCH on the toolbar, and the screen says which is in force
 * in plain words rather than leaving "cash"/"accrual" as jargon on a dropdown:
 *
 *   cash    — income is money RECEIVED. The default: it is what the business
 *             can actually spend and what the bank statement agrees with. An
 *             invoice nobody has paid is not profit.
 *   accrual — income is what was INVOICED, paid or not. The accountant's view,
 *             and the one that ties back to the sales report.
 *
 * Spending is the same under both — an expense is recorded when the money
 * leaves, so it has only one date it can be counted on.
 *
 * This is the one report where a figure can be NEGATIVE, so it is also the one
 * that colours its figures: a loss must not read like a profit to someone
 * glancing at the page.
 */
require_once __DIR__ . '/../includes/report.php';

$report_def = report_find('profit');
require_permission($report_def['perm'], 'You do not have permission to open the profit & loss report.');

$report_filters = report_filters();
$data = report_profit_loss($conn, $report_filters);

$net    = $data['net'];
$profit = $net >= 0;

$showMoney = can('dashboard.view_financials');

$page_title   = 'Profit & loss';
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
    // The basis is on the CARD rather than in a sentence above the page: it
    // changes what "income" means here, so it belongs against the figure it
    // qualifies, not in a paragraph that reads as instructions.
    $stat_cards = [
        ['label' => 'Income', 'value' => money($data['income']),
         'icon' => 'revenue', 'tone' => 'emerald',
         'note' => $data['basis'] === 'cash' ? 'money received' : 'invoiced, paid or not'],
        ['label' => 'Expenses', 'value' => money($data['expense']),
         'icon' => 'expense', 'tone' => 'rose'],
        ['label' => $profit ? 'Net profit' : 'Net loss', 'value' => money(abs($net)),
         'icon' => 'profit', 'tone' => $profit ? 'emerald' : 'rose'],
        // No income means no margin — not 0%, which would read as "we broke
        // even" when nothing came in at all.
        ['label' => 'Margin',
         'value' => $data['margin'] === null ? '—' : number_format($data['margin'], 1) . '%',
         'icon' => 'trend', 'tone' => 'sky'],
    ];
    ?>
    <div class="mb-5"><?php require __DIR__ . '/../includes/layout/statCards.php'; ?></div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 mb-5">
        <!-- Income -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Income<?= $data['basis'] === 'cash' ? ' — by method' : '' ?></h3>
                <span class="ml-auto text-sm font-semibold text-emerald-700"><?= e(money($data['income'])) ?></span>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Line</th><th class="text-right">Entries</th><th class="text-right">Amount</th></tr></thead>
                    <tbody>
                    <?php if ($data['income_lines'] && $data['income'] > 0): foreach ($data['income_lines'] as $line): ?>
                        <tr>
                            <td class="font-medium text-brand-800"><?= e($line['name']) ?></td>
                            <td class="text-right text-muted"><?= number_format((int) $line['entry_count']) ?></td>
                            <td class="text-right font-medium whitespace-nowrap"><?= e(money($line['total'])) ?></td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="3" class="text-center text-muted py-8">No income in this period.</td></tr>
                    <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="bg-brand-50 font-semibold text-brand-800">
                            <td colspan="2">Total income</td>
                            <td class="text-right whitespace-nowrap"><?= e(money($data['income'])) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Expenses -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Expenses — by account</h3>
                <span class="ml-auto text-sm font-semibold text-rose-700"><?= e(money($data['expense'])) ?></span>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Account</th><th class="text-right">Vouchers</th><th class="text-right">Amount</th></tr></thead>
                    <tbody>
                    <?php if ($data['expense_lines'] && $data['expense'] > 0): foreach ($data['expense_lines'] as $line): ?>
                        <tr>
                            <td class="font-medium text-brand-800"><?= e($line['name']) ?></td>
                            <td class="text-right text-muted"><?= number_format((int) $line['entry_count']) ?></td>
                            <td class="text-right font-medium whitespace-nowrap"><?= e(money($line['total'])) ?></td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="3" class="text-center text-muted py-8">Nothing was spent in this period.</td></tr>
                    <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="bg-brand-50 font-semibold text-brand-800">
                            <td colspan="2">Total expenses</td>
                            <td class="text-right whitespace-nowrap"><?= e(money($data['expense'])) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <!-- The bottom line, given the weight of the page. -->
    <div class="card card-pad mb-5 flex flex-wrap items-center justify-between gap-3 <?= $profit ? 'bg-emerald-50' : 'bg-rose-50' ?>">
        <div>
            <p class="text-sm font-semibold <?= $profit ? 'text-emerald-800' : 'text-rose-800' ?>">
                <?= $profit ? 'Net profit' : 'Net loss' ?>
            </p>
            <p class="text-xs text-muted"><?= e($report_filters['label']) ?> · <?= e($data['basis_label']) ?></p>
        </div>
        <p class="text-3xl font-bold <?= $profit ? 'text-emerald-700' : 'text-rose-700' ?>"><?= e(money(abs($net))) ?></p>
    </div>

    <?php if (count($data['by_month']) > 1): ?>
        <div class="card">
            <div class="card-header"><h3 class="card-title">Month by month</h3></div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Month</th>
                            <th class="text-right">Income</th>
                            <th class="text-right">Expenses</th>
                            <th class="text-right">Net</th>
                            <th class="w-1/3">&nbsp;</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    // Both bars are scaled to the same peak, so income and
                    // spending in one month are directly comparable — scaling
                    // each to its own maximum would make a tiny expense look
                    // like a big one.
                    $peak = max(array_merge([1.0], array_map(fn($m) => max($m['income'], $m['expense']), $data['by_month'])));
                    foreach ($data['by_month'] as $m):
                        $up = $m['net'] >= 0;
                    ?>
                        <tr>
                            <td class="font-medium text-brand-800 whitespace-nowrap"><?= e(report_month_label($m['month'])) ?></td>
                            <td class="text-right whitespace-nowrap text-emerald-700"><?= e(money($m['income'])) ?></td>
                            <td class="text-right whitespace-nowrap text-rose-700"><?= e(money($m['expense'])) ?></td>
                            <td class="text-right whitespace-nowrap font-medium <?= $up ? 'text-emerald-700' : 'text-rose-700' ?>">
                                <?= ($up ? '' : '−') . e(money(abs($m['net']))) ?>
                            </td>
                            <td>
                                <div class="space-y-1">
                                    <div class="h-1.5 rounded-full bg-brand-50 overflow-hidden">
                                        <div class="h-full rounded-full bg-emerald-500" style="width: <?= number_format(($m['income'] / $peak) * 100, 1) ?>%"></div>
                                    </div>
                                    <div class="h-1.5 rounded-full bg-brand-50 overflow-hidden">
                                        <div class="h-full rounded-full bg-rose-400" style="width: <?= number_format(($m['expense'] / $peak) * 100, 1) ?>%"></div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="bg-brand-50 font-semibold text-brand-800">
                            <td>Total</td>
                            <td class="text-right whitespace-nowrap"><?= e(money($data['income'])) ?></td>
                            <td class="text-right whitespace-nowrap"><?= e(money($data['expense'])) ?></td>
                            <td class="text-right whitespace-nowrap"><?= ($profit ? '' : '−') . e(money(abs($net))) ?></td>
                            <td>&nbsp;</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
