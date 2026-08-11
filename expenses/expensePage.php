<?php
/**
 * Expenses — the register (the module landing page).
 * Toolbar (search + account/method filters + date range + Record), a money strip
 * for the filtered set, the table, and the shared add/edit modal
 * (expenseForm.php).
 *
 * Add & edit are a modal, not a page: an expense is eight fields, and it is
 * nearly always logged in a batch off a pile of receipts, where losing the list
 * between each one would be the whole cost of the screen.
 *
 * The account and method pickers carry the accounts and methods on screen as
 * well as the active ones — see expense_account_options() — so editing an old
 * voucher filed under a since-retired account keeps it there.
 */
require_once __DIR__ . '/../includes/expense.php';

$search  = input('q', '', 'GET');
$account = (int) input('account', 0, 'GET');
$method  = (int) input('method', 0, 'GET');
// The date filters are Pikaday text inputs, so anything typeable can arrive —
// normalise to Y-m-d and drop what isn't a date before it reaches the query.
$from    = iso_date(input('from', '', 'GET')) ?? '';
$to      = iso_date(input('to', '', 'GET')) ?? '';

$page = page_number();
[$rows, $total, $spent] = expense_list($conn, $search, $account, $method, $from, $to, PER_PAGE, page_offset($page));

$canWrite = can('expenses.create') || can('expenses.update');

// Every account, for the filter — including retired ones, since the register is
// most often filtered to look back at something.
$allAccounts = expense_account_list($conn);
$accounts    = $canWrite ? expense_account_options($conn, array_column($rows, 'account_id')) : [];
$methods     = $canWrite ? payment_method_options($conn, array_column($rows, 'method_id')) : [];
$filterMethods = payment_method_list($conn);

// An expense cannot be recorded without somewhere to book it. Said plainly on
// screen, with the way out, rather than opening a modal onto an empty picker.
$hasAccounts = (bool) array_filter($allAccounts, fn($a) => $a['status'] === 'active');

$page_title   = 'Expenses';
$active_menu  = 'expenses';
$page_scripts = [asset('js/expenses.js')];
require_once __DIR__ . '/../includes/layout/header.php';
?>

<!-- Toolbar -->
<div class="card mb-5">
    <div class="card-pad flex flex-col sm:flex-row sm:items-center gap-3">
        <form method="get" class="flex flex-1 flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[12rem] max-w-xs">
                <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
                <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search voucher, description, paid to…" class="form-input pl-9">
            </div>
            <select name="account" class="form-select w-48" data-autosubmit>
                <option value="">All accounts</option>
                <?php foreach ($allAccounts as $a): ?>
                    <option value="<?= (int)$a['id'] ?>" <?= $account === (int)$a['id'] ? 'selected' : '' ?>>
                        <?= e(expense_account_label($a['code'], $a['name'])) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="method" class="form-select w-40" data-autosubmit>
                <option value="">All methods</option>
                <?php foreach ($filterMethods as $m): ?>
                    <option value="<?= (int)$m['id'] ?>" <?= $method === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="from" value="<?= e($from) ?>" class="form-input w-40" data-datepicker
                   autocomplete="off" placeholder="From" aria-label="From date" title="From date">
            <input type="text" name="to" value="<?= e($to) ?>" class="form-input w-40" data-datepicker
                   autocomplete="off" placeholder="To" aria-label="To date" title="To date">
            <button class="btn btn-secondary py-3">Filter</button>
            <?php if ($search || $account || $method || $from || $to): ?>
                <a href="<?= url('expenses') ?>" class="btn btn-ghost btn-sm">Clear</a>
            <?php endif; ?>
        </form>

        <?php if (can('expenses.create') && $hasAccounts): ?>
            <button class="btn btn-primary ml-auto whitespace-nowrap js-add-expense" data-modal="expenseModal">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Record expense
            </button>
        <?php endif; ?>
    </div>
</div>

<?php // Nothing to book against: the register is unusable until Settings has an
      // account in it, so say so once, at the top, with the link. ?>
<?php if (!$hasAccounts && can('expenses.create')): ?>
    <div class="flash flash-warning mb-5" role="alert">
        <span>
            There are no active expense accounts yet, so nothing can be recorded.
            <?php if (can('expenses.manage_accounts')): ?>
                <a href="<?= url('settings', 'accounts') ?>" class="font-medium underline">Add one in Settings</a> first.
            <?php else: ?>
                Ask an administrator to add one under Settings.
            <?php endif; ?>
        </span>
    </div>
<?php endif; ?>

<!-- Money for the whole filtered set, not just the page on screen. Gated on the
     same permission as the dashboard figures, exactly as the payments list is. -->
<?php if (can('dashboard.view_financials')):
    // The dashboard's card component (includes/layout/statCards.php).
    $filtered = ($from || $to || $account || $method || $search) ? ' (filtered)' : '';
    $stat_cards = [
        ['label' => 'Spent' . $filtered,  'value' => money($spent),
         'icon' => 'expense', 'tone' => 'rose'],
        ['label' => 'Vouchers',           'value' => number_format($total),
         'icon' => 'folder', 'tone' => 'violet'],
    ];
    // Two cards, so two columns all the way up — a three-column grid would leave
    // a hole where the third card used to be.
    $stat_cols = 'sm:grid-cols-2';
    ?>
    <div class="mb-5">
        <?php require __DIR__ . '/../includes/layout/statCards.php'; ?>
    </div>
<?php endif; ?>

<!-- Table -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Expenses</h3>
        <span class="badge badge-muted ml-2"><?= number_format($total) ?></span>
        <?php if (can('expenses.manage_accounts')): ?>
            <a href="<?= url('settings', 'accounts') ?>" class="btn btn-ghost btn-sm ml-auto shrink-0">Manage accounts</a>
        <?php endif; ?>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Voucher</th><th>Date</th><th>Account</th><th>Description</th>
                    <th>Paid to</th><th>Method</th>
                    <th class="text-right">Amount</th><th class="text-center align-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($rows): foreach ($rows as $x): ?>
                <tr>
                    <td class="font-medium whitespace-nowrap">
                        <a href="<?= url('expenses', 'view', (int)$x['id']) ?>" class="text-brand-700 hover:underline"><?= e($x['expense_no']) ?: 'Expense #' . (int)$x['id'] ?></a>
                    </td>
                    <td class="whitespace-nowrap"><?= e(fdate($x['expense_date'])) ?></td>
                    <td>
                        <?php if ($x['account_name']): ?>
                            <span class="badge badge-muted"><?= e(expense_account_label($x['account_code'], $x['account_name'])) ?></span>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="text-brand-900"><?= e($x['description']) ?></div>
                        <?php if ($x['reference']): ?><div class="text-xs text-muted">Ref <?= e($x['reference']) ?></div><?php endif; ?>
                    </td>
                    <td><?= e($x['payee']) ?: '<span class="text-muted">—</span>' ?></td>
                    <td class="text-sm"><?= e($x['method_name']) ?></td>
                    <td class="text-right whitespace-nowrap font-medium"><?= e(money($x['amount'])) ?></td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <a href="<?= url('expenses', 'view', (int)$x['id']) ?>" class="btn btn-ghost btn-icon" title="View">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </a>
                            <?php if (can('expenses.print') && $x['expense_no']): ?>
                            <a href="<?= url('expenses', 'pdf', (int)$x['id']) ?>" class="btn btn-ghost btn-icon" title="Open voucher PDF" target="_blank" rel="noopener">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </a>
                            <?php endif; ?>
                            <?php if (can('expenses.update')): ?>
                            <button class="btn btn-ghost btn-icon js-edit-expense" title="Edit"
                                data-modal="expenseModal"
                                data-id="<?= (int)$x['id'] ?>"
                                data-expense_no="<?= e($x['expense_no']) ?>"
                                data-account_id="<?= (int)$x['account_id'] ?>"
                                data-expense_date="<?= e($x['expense_date']) ?>"
                                data-description="<?= e($x['description']) ?>"
                                data-amount="<?= e($x['amount']) ?>"
                                data-payee="<?= e($x['payee']) ?>"
                                data-method_id="<?= (int)$x['method_id'] ?>"
                                data-reference="<?= e($x['reference']) ?>"
                                data-notes="<?= e($x['notes']) ?>">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            </button>
                            <?php endif; ?>
                            <?php if (can('expenses.delete')): ?>
                            <form action="<?= BASE_URL ?>/includes/expense.php" method="post" class="inline" data-ajax>
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
                                <button class="btn btn-ghost btn-icon text-red-600" title="Delete"
                                        data-confirm-title="Delete <?= e($x['expense_no'] ?: 'this expense') ?>?"
                                        data-confirm="<?= e(money($x['amount'])) ?> for <?= e($x['description']) ?> is removed from the register and from every report. This cannot be undone."
                                        data-confirm-ok="Delete expense">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M1 7h22M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3"/></svg>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; else: ?>
                <tr><td colspan="8">
                    <div class="empty">
                        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <p class="mb-3">No expenses found<?= $search ? ' for “' . e($search) . '”' : '' ?>.</p>
                        <?php if (can('expenses.create') && $hasAccounts): ?>
                            <button class="btn btn-primary btn-sm js-add-expense" data-modal="expenseModal">Record an expense</button>
                        <?php endif; ?>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php $pg = ['total' => $total, 'page' => $page, 'label' => 'expenses'];
          require __DIR__ . '/../includes/layout/pagination.php'; ?>
</div>

<?php // The per-account breakdown that used to sit under this table is now only
      // on the expenses report (/reports/expenses), where it belongs: the
      // register answers "what did we pay for", and "what are we spending on" is
      // a report question with its own period and its own export. ?>

<?php // $accounts, not $hasAccounts: with every account retired there is nothing
      // new to record, but the vouchers already on screen must still be editable
      // — and their accounts are in the picker.
      if ($canWrite && $accounts) require __DIR__ . '/expenseForm.php'; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
