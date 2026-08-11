<?php
/**
 * Settings — Expense accounts tab (/settings/accounts).
 * ---------------------------------------------------------------------------
 * The reasons money goes out: Rent, Internet, Electricity, Transport, Catering.
 * Like Payment methods this tab is not key/value settings but ROWS, with their
 * own add/edit/delete backend in includes/expenseAccount.php — and it is the
 * list the expense form's "What was this for?" picker is built from.
 *
 * Why a list and not a typed box on the expense form: typed reasons give
 * "Electricty", "electricity bill" and "Power" as three separate lines of the
 * profit & loss report. This screen is what keeps that report down to the
 * handful of lines the business actually recognises.
 *
 * Retire, don't delete: an account with spending filed against it can only be
 * set inactive, which takes it out of the picker while every expense already
 * booked to it still reports correctly. The Booked column is what makes that
 * visible, and it is why Delete only appears on an account nothing points at.
 *
 * Editable on `expenses.manage_accounts`, NOT `settings.update` — the chart of
 * accounts belongs to whoever runs the expenses side. That permission also
 * opens this route on its own (see `action_perms` in app_modules()), so an
 * Accountant reaches this tab without being let into the rest of Settings.
 */
require_once __DIR__ . '/../includes/expenseAccount.php';
require_once __DIR__ . '/../includes/setting.php';

$search   = input('q', '', 'GET');
$status   = input('status', '', 'GET');
if (!in_array($status, ['active', 'inactive'], true)) $status = '';

$accounts = expense_account_list($conn, $search, $status);
$editable = can('expenses.manage_accounts');

$page_title   = 'Expense accounts';
$active_menu  = 'settings';
$setting_tab  = 'accounts';
$page_scripts = [asset('js/expenseAccounts.js')];
require_once __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/settingTabs.php';
?>

<div class="card">
    <div class="card-header">
        <span class="grid place-items-center w-9 h-9 rounded-lg bg-brand-50 text-brand-700 shrink-0">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"
                 stroke-linecap="round" stroke-linejoin="round"><path d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/></svg>
        </span>
        <div class="min-w-0">
            <h3 class="card-title">Expense accounts</h3>
        </div>
        <?php if ($editable): ?>
            <button class="btn btn-primary btn-sm ml-auto shrink-0 js-add-account" data-modal="accountModal">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add account
            </button>
        <?php else: ?>
            <span class="badge badge-muted ml-auto shrink-0">Read only</span>
        <?php endif; ?>
    </div>

    <!-- The chart stays small by design, so there is no pagination — just a
         search for when it has grown past a screenful. -->
    <div class="card-pad border-b border-brand-100">
        <form method="get" class="flex flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[12rem] max-w-xs">
                <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
                <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search name, code…" class="form-input pl-9">
            </div>
            <select name="status" class="form-select w-40" data-autosubmit>
                <option value="">All statuses</option>
                <option value="active"   <?= $status === 'active'   ? 'selected' : '' ?>>Active</option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
            <button class="btn btn-secondary py-3">Filter</button>
            <?php if ($search || $status): ?>
                <a href="<?= url('settings', 'accounts') ?>" class="btn btn-ghost btn-sm">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Code</th><th>Account</th><th>Booked</th>
                    <th class="text-right">Total spent</th><th>Status</th>
                    <th class="text-center align-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($accounts): foreach ($accounts as $a):
                $used = (int) $a['expense_count'];
                // Delete is only honest on an account nothing points at — the
                // foreign key is RESTRICT and the backend refuses the rest.
                $deletable = $used === 0;
            ?>
                <tr>
                    <td class="whitespace-nowrap font-medium text-brand-800"><?= e($a['code']) ?: '<span class="text-muted">—</span>' ?></td>
                    <td>
                        <div class="font-medium text-brand-800"><?= e($a['name']) ?></div>
                        <?php if ($a['description']): ?><div class="text-xs text-muted"><?= e($a['description']) ?></div><?php endif; ?>
                    </td>
                    <td class="text-sm">
                        <?php if ($used === 0): ?>
                            <span class="text-muted">Nothing yet</span>
                        <?php else: ?>
                            <?= number_format($used) ?> expense<?= $used === 1 ? '' : 's' ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-right whitespace-nowrap"><?= $used ? e(money($a['expense_total'])) : '<span class="text-muted">—</span>' ?></td>
                    <td><?= status_badge($a['status']) ?></td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <?php if ($editable): ?>
                                <button class="btn btn-ghost btn-icon js-edit-account" title="Edit"
                                    data-modal="accountModal"
                                    data-id="<?= (int)$a['id'] ?>"
                                    data-code="<?= e($a['code']) ?>"
                                    data-name="<?= e($a['name']) ?>"
                                    data-description="<?= e($a['description']) ?>"
                                    data-status="<?= e($a['status']) ?>">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                </button>
                                <?php if ($deletable): ?>
                                <form action="<?= BASE_URL ?>/includes/expenseAccount.php" method="post" class="inline" data-ajax>
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                                    <button class="btn btn-ghost btn-icon text-red-600" title="Delete"
                                            data-confirm-title="Delete <?= e($a['name']) ?>?"
                                            data-confirm="Nothing has been booked to it yet, so it can go. Once an expense uses it, it can only be retired."
                                            data-confirm-ok="Delete account">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M1 7h22M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3"/></svg>
                                    </button>
                                </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-xs text-muted">—</span>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; else: ?>
                <tr><td colspan="6">
                    <div class="empty">
                        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/></svg>
                        <p class="mb-3">
                            <?php if ($search || $status): ?>
                                No accounts match that filter.
                            <?php else: ?>
                                No expense accounts yet — an expense cannot be recorded without one.
                            <?php endif; ?>
                        </p>
                        <?php if ($editable && !$search && !$status): ?>
                            <button class="btn btn-primary btn-sm js-add-account" data-modal="accountModal">Add the first account</button>
                        <?php endif; ?>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php // In includes/layout/ for the same reason settingMethodForm.php is: a file
      // at settings/settingAccountForm.php would be reachable as
      // /settings/accountform and would render this modal as a bare fragment
      // with no page around it. ?>
<?php if ($editable) require __DIR__ . '/../includes/layout/settingAccountForm.php'; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
