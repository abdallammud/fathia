<?php
/**
 * Expense — detail view (/expenses/view/{id}).
 *
 * The voucher as it stands: what was bought, which account it was booked to,
 * how it was paid and who filed it — plus the actions the register offers on
 * the same row: open the PDF, edit, delete.
 *
 * EDITING STAYS A MODAL, for the same reason the register uses one:
 * expenseForm.php is the single expense form in the app and this page includes
 * it, handing it the same data-* payload the register's edit button carries.
 *
 * The account picker is built with THIS voucher's account included even when it
 * has since been retired — see expense_account_options() — so editing an old
 * voucher cannot silently reclassify it.
 *
 * The figures are behind `dashboard.view_financials`, exactly as they are on
 * the register.
 */
require_once __DIR__ . '/../includes/expense.php';

$id      = (int) input('id', 0, 'GET');
$expense = $id ? expense_find($conn, $id) : null;

if (!$expense) {
    set_flash('error', 'Expense not found.');
    redirect(url('expenses'));
}

$showMoney = can('dashboard.view_financials');

$canWrite = can('expenses.update');
$accounts = $canWrite ? expense_account_options($conn, [$expense['account_id']]) : [];
$methods  = $canWrite ? payment_method_options($conn, [$expense['method_id']]) : [];

// What else went to the same account recently — the context that turns one
// voucher into "is this normal for us". Only when the figures are on show,
// since it is a list of amounts.
$sameAccount = ($showMoney && $expense['account_id'])
    ? expense_list($conn, '', (int) $expense['account_id'], 0, '', '', 6, 0)[0]
    : [];

$page_title   = $expense['expense_no'] ?: 'Expense';
$active_menu  = 'expenses';
$page_scripts = $canWrite ? [asset('js/expenses.js')] : [];
require_once __DIR__ . '/../includes/layout/header.php';
?>

<nav class="text-sm text-muted mb-4">
    <a href="<?= url('expenses') ?>" class="hover:text-brand-700">Expenses</a>
    <span class="mx-1">/</span>
    <span class="text-brand-800"><?= e($expense['expense_no']) ?: 'Expense #' . $id ?></span>
</nav>

<!-- Action bar -->
<div class="card mb-5">
    <div class="card-pad flex flex-wrap items-center gap-2">
        <div class="mr-auto flex items-center gap-3">
            <h2 class="text-lg font-semibold text-brand-800"><?= e($expense['expense_no']) ?: 'Expense #' . $id ?></h2>
            <?php if ($expense['account_name']): ?>
                <span class="badge badge-muted"><?= e(expense_account_label($expense['account_code'], $expense['account_name'])) ?></span>
            <?php else: ?>
                <span class="badge badge-warning">Unclassified</span>
            <?php endif; ?>
        </div>

        <?php if (can('expenses.print') && $expense['expense_no']): ?>
            <a href="<?= url('expenses', 'pdf', $id) ?>" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Open voucher PDF
            </a>
        <?php endif; ?>

        <?php if ($canWrite && $accounts): ?>
            <button class="btn btn-secondary btn-sm js-edit-expense"
                data-modal="expenseModal"
                data-id="<?= $id ?>"
                data-expense_no="<?= e($expense['expense_no']) ?>"
                data-account_id="<?= (int)$expense['account_id'] ?>"
                data-expense_date="<?= e($expense['expense_date']) ?>"
                data-description="<?= e($expense['description']) ?>"
                data-amount="<?= e($expense['amount']) ?>"
                data-payee="<?= e($expense['payee']) ?>"
                data-method_id="<?= (int)$expense['method_id'] ?>"
                data-reference="<?= e($expense['reference']) ?>"
                data-notes="<?= e($expense['notes']) ?>">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                Edit
            </button>
        <?php endif; ?>

        <?php if (can('expenses.delete')): ?>
            <form action="<?= BASE_URL ?>/includes/expense.php" method="post" class="inline" data-ajax>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="from" value="show">
                <button class="btn btn-ghost btn-sm text-red-600"
                        data-confirm-title="Delete <?= e($expense['expense_no'] ?: 'this expense') ?>?"
                        data-confirm="<?= e(money($expense['amount'])) ?> for <?= e($expense['description']) ?> is removed from the register and from every report. This cannot be undone."
                        data-confirm-ok="Delete expense">Delete</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($showMoney):
    $stat_cards = [
        ['label' => 'Amount', 'value' => money($expense['amount']),
         'icon' => 'expense', 'tone' => 'rose', 'note' => fdate($expense['expense_date'])],
        ['label' => 'Booked to',
         'value' => $expense['account_name']
            ? expense_account_label($expense['account_code'], $expense['account_name'])
            : 'Unclassified',
         'icon' => 'folder', 'tone' => $expense['account_name'] ? 'violet' : 'amber',
         'href' => can('expenses.view')
            ? url_query('expenses', '', null, ['account' => (int) $expense['account_id']]) : null],
        ['label' => 'Paid by', 'value' => $expense['method_name'],
         'icon' => 'wallet', 'tone' => 'sky',
         'note' => $expense['reference'] ? 'Ref ' . $expense['reference'] : null],
    ];
    $stat_cols = 'sm:grid-cols-2 xl:grid-cols-3';
    ?>
    <div class="mb-5">
        <?php require __DIR__ . '/../includes/layout/statCards.php'; ?>
    </div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

    <!-- Who was paid -->
    <div class="card card-pad">
        <h3 class="card-title mb-3">Paid to</h3>
        <p class="font-medium text-brand-900"><?= e($expense['payee']) ?: '—' ?></p>

        <dl class="space-y-3 text-sm mt-4">
            <div class="flex gap-3">
                <dt class="w-24 text-muted shrink-0">Method</dt>
                <dd>
                    <span class="badge badge-muted"><?= e($expense['method_name']) ?></span>
                    <?php if (($expense['method_status'] ?? '') !== 'active'): ?>
                        <span class="text-xs text-muted ml-1">(retired)</span>
                    <?php endif; ?>
                </dd>
            </div>
            <div class="flex gap-3"><dt class="w-24 text-muted shrink-0">Reference</dt><dd class="text-brand-900"><?= e($expense['reference']) ?: '—' ?></dd></div>
            <div class="flex gap-3"><dt class="w-24 text-muted shrink-0">Filed by</dt><dd class="text-brand-900"><?= e($expense['created_by_name']) ?: '—' ?></dd></div>
            <div class="flex gap-3"><dt class="w-24 text-muted shrink-0">Filed on</dt><dd class="text-brand-900"><?= e(fdate($expense['created_at'], DATETIME_FMT)) ?></dd></div>
        </dl>

        <a href="<?= url('expenses') ?>" class="btn btn-secondary btn-sm w-full mt-5 justify-center">Back to register</a>
    </div>

    <div class="lg:col-span-2 space-y-5">

        <!-- The voucher -->
        <div class="card">
            <div class="card-header"><h3 class="card-title">Voucher details</h3></div>
            <div class="card-pad">
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-4 text-sm">
                    <div>
                        <dt class="text-muted">Voucher number</dt>
                        <dd class="text-brand-900 font-medium mt-0.5"><?= e($expense['expense_no']) ?: '—' ?></dd>
                    </div>
                    <div>
                        <dt class="text-muted">Date</dt>
                        <dd class="text-brand-900 font-medium mt-0.5"><?= e(fdate($expense['expense_date'])) ?></dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-muted">Description</dt>
                        <dd class="text-brand-900 font-medium mt-0.5"><?= e($expense['description']) ?></dd>
                    </div>
                    <div>
                        <dt class="text-muted">Expense account</dt>
                        <dd class="mt-0.5">
                            <?php if ($expense['account_name']): ?>
                                <span class="text-brand-900 font-medium"><?= e(expense_account_label($expense['account_code'], $expense['account_name'])) ?></span>
                                <?php if (($expense['account_status'] ?? '') !== 'active'): ?>
                                    <span class="text-xs text-muted ml-1">(retired)</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge badge-warning">Unclassified</span>
                            <?php endif; ?>
                        </dd>
                    </div>
                    <?php if ($showMoney): ?>
                        <div>
                            <dt class="text-muted">Amount</dt>
                            <dd class="text-brand-700 font-semibold text-base mt-0.5"><?= e(money($expense['amount'])) ?></dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-muted">In words</dt>
                            <dd class="text-brand-900 mt-0.5"><?= e(amount_in_words((float) $expense['amount'], CURRENCY_CODE)) ?></dd>
                        </div>
                    <?php endif; ?>
                </dl>

                <?php if ($expense['notes']): ?>
                    <div class="mt-5 pt-4 border-t border-brand-100">
                        <p class="text-xs text-muted mb-1">Notes</p>
                        <p class="text-sm text-brand-800"><?= nl2br(e($expense['notes'])) ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- The same account, recently -->
        <?php if (count($sameAccount) > 1): ?>
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Recent on this account</h3>
                    <a href="<?= e(url_query('expenses', '', null, ['account' => (int) $expense['account_id']])) ?>"
                       class="btn btn-ghost btn-sm ml-auto">View all</a>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr><th>Voucher</th><th>Date</th><th>Description</th><th>Paid to</th><th class="text-right">Amount</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($sameAccount as $x): $isThis = (int) $x['id'] === $id; ?>
                            <tr class="<?= $isThis ? 'bg-brand-50' : '' ?>">
                                <td class="whitespace-nowrap">
                                    <?php if ($isThis): ?>
                                        <span class="font-medium text-brand-800"><?= e($x['expense_no']) ?: 'Expense #' . (int)$x['id'] ?></span>
                                        <span class="badge badge-info ml-1">This one</span>
                                    <?php else: ?>
                                        <a href="<?= url('expenses', 'view', (int)$x['id']) ?>" class="font-medium text-brand-700 hover:underline"><?= e($x['expense_no']) ?: 'Expense #' . (int)$x['id'] ?></a>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap"><?= e(fdate($x['expense_date'])) ?></td>
                                <td><?= e($x['description']) ?></td>
                                <td class="text-muted"><?= e($x['payee']) ?: '—' ?></td>
                                <td class="text-right whitespace-nowrap font-medium"><?= e(money($x['amount'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canWrite && $accounts) require __DIR__ . '/expenseForm.php'; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
