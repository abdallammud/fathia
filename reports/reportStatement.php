<?php
/**
 * Customer statement — one customer's account (/reports/statement).
 *
 * THE ONE REPORT THAT LEAVES THE BUILDING. The other four are internal; this is
 * sent to a customer, which is why its PDF is addressed to them and ends on the
 * contact band the receipt uses.
 *
 * WHAT MAKES IT A STATEMENT and not a filtered list is the OPENING BALANCE:
 * everything before the period is collapsed into one figure, so the closing
 * balance is the customer's real balance rather than the period's movement. A
 * "statement" that starts from zero every month is how a business ends up
 * chasing the wrong figure.
 *
 * It is the only report that needs a customer chosen before it can say
 * anything, so it opens on the picker rather than on an empty table.
 */
require_once __DIR__ . '/../includes/report.php';

$report_def = report_find('statement');
require_permission($report_def['perm'], 'You do not have permission to open customer statements.');

$report_filters = report_filters();

// THE REQUIRED FILTER. A statement is one customer's ledger, so it is not run
// at all until a customer is chosen — the query is not even made. Declared as
// `customer_required` in report_definitions() and read back here through the
// shared helper, so the rule lives in the registry rather than in this file.
$missing = report_missing_filters($report_def, $report_filters);
$data    = $missing ? null : report_statement($conn, $report_filters);

// A customer that has since been deleted resolves to nothing, which is the same
// situation as not having chosen one: there is no ledger to draw.
if (!$missing && !$data) {
    $missing = report_required_filters($report_def);
}

$showMoney = can('dashboard.view_financials');

// The ledger pages; the opening balance, the closing balance and the ageing
// still cover the whole period — see report_page_rows().
$page     = page_number();
$pageRows = $data ? report_page_rows($data['rows'], $page) : [];

$page_title   = 'Customer statement';
$active_menu  = 'reports';
$page_scripts = [asset('js/reports.js')];
require_once __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/reportHeader.php';
require __DIR__ . '/../includes/layout/reportFilters.php';
?>

<?php if ($missing): ?>
    <?php require __DIR__ . '/../includes/layout/reportRequired.php'; ?>

<?php elseif (!$showMoney): ?>
    <div class="flash flash-info" role="status">
        <span>You can open this report, but not the figures on it. Ask an administrator for the “See financial figures” permission.</span>
    </div>

<?php else:
    $customer = $data['customer'];
    $closing  = $data['closing'];
    $aging    = $data['aging'];
?>

    <!-- Who this is for -->
    <div class="card card-pad mb-5 flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs text-muted uppercase tracking-wide">Statement for</p>
            <h3 class="text-lg font-semibold text-brand-800">
                <?php if (can('customers.view')): ?>
                    <a href="<?= e(url('customers', 'view', $customer['id'])) ?>" class="hover:underline"><?= e($customer['name']) ?></a>
                <?php else: ?>
                    <?= e($customer['name']) ?>
                <?php endif; ?>
            </h3>
            <p class="text-sm text-muted">
                <?= e(implode(' · ', array_filter([$customer['company'], $customer['phone'], $customer['email']]))) ?>
            </p>
        </div>
        <div class="text-right">
            <p class="text-xs text-muted uppercase tracking-wide"><?= $closing > 0 ? 'Balance due' : 'Balance' ?></p>
            <p class="text-2xl font-bold <?= $closing > 0 ? 'text-rose-700' : 'text-emerald-700' ?>"><?= e(money($closing)) ?></p>
        </div>
    </div>

    <?php
    $stat_cards = [
        ['label' => 'Opening balance', 'value' => money($data['opening']),
         'icon' => 'clock', 'tone' => 'slate',
         'note' => $report_filters['from'] !== ''
            ? 'as at ' . fdate($report_filters['from']) : 'no earlier history'],
        ['label' => 'Invoiced in period', 'value' => money($data['debits']),
         'icon' => 'invoice', 'tone' => 'violet'],
        ['label' => 'Paid in period', 'value' => money($data['credits']),
         'icon' => 'revenue', 'tone' => 'emerald'],
        ['label' => 'Closing balance', 'value' => money($closing),
         'icon' => $closing > 0 ? 'outstanding' : 'check',
         'tone' => $closing > 0 ? 'amber' : 'emerald'],
    ];
    ?>
    <div class="mb-5"><?php require __DIR__ . '/../includes/layout/statCards.php'; ?></div>

    <!-- The ledger -->
    <div class="card mb-5">
        <div class="card-header">
            <h3 class="card-title">Account activity</h3>
            <span class="badge badge-muted ml-2"><?= number_format(count($data['rows'])) ?></span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Date</th><th>Ref</th><th>Details</th>
                        <th class="text-right">Invoiced</th>
                        <th class="text-right">Paid</th>
                        <th class="text-right">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php // The opening balance is the ledger's first line, not a
                          // figure floating above it: the running balance column
                          // has to start from something. It belongs to page one —
                          // on page three it would claim the balance restarted
                          // there, which is the one thing a ledger must not say. ?>
                    <?php if ($page === 1): ?>
                    <tr class="text-muted">
                        <td class="whitespace-nowrap"><?= $report_filters['from'] !== '' ? e(fdate($report_filters['from'])) : '—' ?></td>
                        <td>—</td>
                        <td><?= $report_filters['from'] !== '' ? 'Balance brought forward' : 'Opening balance' ?></td>
                        <td class="text-right">—</td>
                        <td class="text-right">—</td>
                        <td class="text-right whitespace-nowrap"><?= e(money($data['opening'])) ?></td>
                    </tr>
                    <?php endif; ?>
                <?php foreach ($pageRows as $r): $isPayment = $r['kind'] === 'payment'; ?>
                    <tr>
                        <td class="whitespace-nowrap"><?= e(fdate($r['date'])) ?></td>
                        <td class="font-medium whitespace-nowrap <?= $isPayment ? 'text-emerald-700' : 'text-brand-800' ?>">
                            <?php if (!$isPayment && can('invoices.view')): ?>
                                <a href="<?= e(url('invoices', 'view', $r['id'])) ?>" class="hover:underline"><?= e($r['ref']) ?></a>
                            <?php else: ?>
                                <?= e($r['ref']) ?>
                            <?php endif; ?>
                        </td>
                        <td class="text-muted"><?= e($r['detail']) ?></td>
                        <td class="text-right whitespace-nowrap"><?= $r['debit'] > 0 ? e(money($r['debit'])) : '—' ?></td>
                        <td class="text-right whitespace-nowrap text-emerald-700"><?= $r['credit'] > 0 ? e(money($r['credit'])) : '—' ?></td>
                        <td class="text-right whitespace-nowrap font-medium"><?= e(money($r['balance'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$pageRows): ?>
                    <tr><td colspan="6" class="text-center text-muted py-10">Nothing happened on this account in the period.</td></tr>
                <?php endif; ?>
                </tbody>
                <?php // The foot is the PERIOD's closing balance, not the page's. ?>
                <tfoot>
                    <tr class="bg-brand-50 font-semibold text-brand-800">
                        <td colspan="3">Closing balance</td>
                        <td class="text-right whitespace-nowrap"><?= e(money($data['debits'])) ?></td>
                        <td class="text-right whitespace-nowrap"><?= e(money($data['credits'])) ?></td>
                        <td class="text-right whitespace-nowrap"><?= e(money($closing)) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <?php $pg = ['total' => count($data['rows']), 'page' => $page, 'label' => 'entries'];
              require __DIR__ . '/../includes/layout/pagination.php'; ?>
    </div>

    <!-- Ageing: only when something is actually owed. A settled account should
         end on "nothing outstanding", not on a table of five zeros. -->
    <?php if ($aging['total'] > 0): ?>
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">How overdue the balance is</h3>
                <span class="ml-auto text-sm text-muted">as at <?= e(fdate($aging['as_of'])) ?></span>
            </div>
            <div class="card-pad grid grid-cols-2 xl:grid-cols-5 gap-3">
                <?php foreach ($aging['buckets'] as $key => $b):
                    $hot = $b['total'] > 0 && $key !== 'current';
                ?>
                    <div class="rounded-xl border p-3 <?= $hot ? 'border-rose-200 bg-rose-50' : 'border-brand-100 bg-brand-50' ?>">
                        <p class="text-xs <?= $hot ? 'text-rose-700' : 'text-muted' ?>"><?= e($b['label']) ?></p>
                        <p class="text-lg font-bold <?= $hot ? 'text-rose-700' : 'text-brand-800' ?>"><?= e(money($b['total'])) ?></p>
                        <p class="text-xs text-muted"><?= number_format($b['count']) ?> invoice<?= $b['count'] === 1 ? '' : 's' ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="card-pad pt-0">
                <p class="text-sm text-muted">
                    <span class="font-semibold text-brand-800"><?= e(money($aging['total'])) ?></span>
                    outstanding across <?= number_format(count($aging['invoices'])) ?> unpaid invoice<?= count($aging['invoices']) === 1 ? '' : 's' ?>.
                </p>
            </div>
        </div>
    <?php elseif ($closing <= 0): ?>
        <div class="flash flash-success" role="status">
            <span>There is nothing outstanding on this account.</span>
        </div>
    <?php endif; ?>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
