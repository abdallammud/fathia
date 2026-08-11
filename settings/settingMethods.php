<?php
/**
 * Settings — Payment methods tab (/settings/methods).
 * ---------------------------------------------------------------------------
 * The one tab that is not key/value settings: Cash, M-Pesa, Bank transfer… are
 * ROWS, with their own add/edit/delete backend in includes/paymentMethod.php.
 * They feed every "how was this paid?" field in the system — the payment form,
 * the register's filter, and (when that module lands) expenses, since money
 * travels the same channels going out as coming in.
 *
 * Retire, don't delete: a method with history behind it can only be set
 * inactive, which takes it out of the pickers while every payment recorded
 * against it still reads correctly. The Usage column is what makes that visible
 * on screen, and it is why Delete only appears on a method nothing points at.
 *
 * Editable on `settings.update`, exactly like the other tabs — Manager reads it,
 * Administrator changes it.
 */
require_once __DIR__ . '/../includes/paymentMethod.php';
require_once __DIR__ . '/../includes/setting.php';

$methods  = payment_method_list($conn);
$editable = can('settings.update');
$active   = payment_method_active_count($conn);

$page_title   = 'Payment methods';
$active_menu  = 'settings';
$setting_tab  = 'methods';
$page_scripts = [asset('js/paymentMethods.js')];
require_once __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/settingTabs.php';
?>

<div class="card">
    <div class="card-header">
        <span class="grid place-items-center w-9 h-9 rounded-lg bg-brand-50 text-brand-700 shrink-0">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"
                 stroke-linecap="round" stroke-linejoin="round"><path d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
        </span>
        <div class="min-w-0">
            <h3 class="card-title">Payment methods</h3>
        </div>
        <?php if ($editable): ?>
            <button class="btn btn-primary btn-sm ml-auto shrink-0 js-add-method" data-modal="methodModal">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add method
            </button>
        <?php else: ?>
            <span class="badge badge-muted ml-auto shrink-0">Read only</span>
        <?php endif; ?>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Method</th><th>Usage</th><th>Status</th>
                    <th class="text-center align-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($methods): foreach ($methods as $m):
                $used = (int) $m['payment_count'] + (int) $m['expense_count'];
                // Delete is only honest on a method nothing points at — the
                // foreign keys are RESTRICT and the backend refuses the rest.
                $deletable = $used === 0 && !($m['status'] === 'active' && $active <= 1);
            ?>
                <tr>
                    <td class="font-medium text-brand-800"><?= e($m['name']) ?></td>
                    <td class="text-sm">
                        <?php if ($used === 0): ?>
                            <span class="text-muted">Not used yet</span>
                        <?php else: ?>
                            <?= (int) $m['payment_count'] ?> payment<?= (int) $m['payment_count'] === 1 ? '' : 's' ?><?php
                                if ((int) $m['expense_count'] > 0): ?>, <?= (int) $m['expense_count'] ?> expense<?= (int) $m['expense_count'] === 1 ? '' : 's' ?><?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td><?= status_badge($m['status']) ?></td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <?php if ($editable): ?>
                                <button class="btn btn-ghost btn-icon js-edit-method" title="Edit"
                                    data-modal="methodModal"
                                    data-id="<?= (int)$m['id'] ?>"
                                    data-name="<?= e($m['name']) ?>"
                                    data-status="<?= e($m['status']) ?>">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                </button>
                                <?php if ($deletable): ?>
                                <form action="<?= BASE_URL ?>/includes/paymentMethod.php" method="post" class="inline" data-ajax>
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                                    <button class="btn btn-ghost btn-icon text-red-600" title="Delete"
                                            data-confirm-title="Delete <?= e($m['name']) ?>?"
                                            data-confirm="Nothing has been recorded against it yet, so it can go. Once a payment uses it, it can only be retired."
                                            data-confirm-ok="Delete method">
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
                <tr><td colspan="4">
                    <div class="empty">
                        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                        <p class="mb-3">No payment methods yet — payments cannot be recorded without one.</p>
                        <?php if ($editable): ?>
                            <button class="btn btn-primary btn-sm js-add-method" data-modal="methodModal">Add the first method</button>
                        <?php endif; ?>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>

<?php // In includes/layout/ for the same reason settingSection.php is: a file at
      // settings/settingMethodForm.php would be reachable as /settings/methodform
      // and would render this modal as a bare fragment with no page around it. ?>
<?php if ($editable) require __DIR__ . '/../includes/layout/settingMethodForm.php'; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
