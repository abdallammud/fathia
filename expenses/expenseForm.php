<?php
/**
 * Shared add/update modal for an expense.
 * Included by expensePage.php. One form handles both create and update:
 * assets/js/expenses.js toggles the hidden `action` + `id` fields, the modal
 * title and the voucher line — open it in edit mode by giving a trigger the
 * class `js-edit-expense` plus the expense's data-* attributes, or in add mode
 * with `js-add-expense`.
 * Submits via AJAX (data-ajax) to ../includes/expense.php.
 *
 * Expects $accounts (expense_account_options()) and $methods
 * (payment_method_options()) from the including page.
 *
 * The two ends of an expense, and why they are different kinds of field:
 *   • WHAT IT WAS FOR is a picker over the expense accounts, because it is what
 *     every report groups by and typed reasons would splinter it.
 *   • WHO WAS PAID is a plain text box with nothing behind it. The landlord and
 *     the power company are not customers, and making somebody create a record
 *     for them before logging a receipt is how a register ends up empty.
 */

// An expense is logged on the day it is paid far more often than not.
$today = date('Y-m-d');
// The signed-in user's own default method, exactly as the payment form uses it:
// money mostly leaves the same way it arrives for a given person. 0 when they
// have not been given one, or when the one they had has since been retired.
$myMethod = payment_method_default_id($conn);
?>
<div id="expenseModal" class="modal-overlay hidden">
    <div class="modal">
        <div class="modal-header">
            <h3 class="modal-title">Record expense</h3>
            <button class="modal-close" data-close aria-label="Close">&times;</button>
        </div>

        <form id="expenseForm" action="<?= BASE_URL ?>/includes/expense.php" method="post" data-ajax
              data-today="<?= e($today) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="id" value="">

            <div class="modal-body">
                <!-- Edit only: which voucher is being corrected. A voucher number
                     is issued once and never changes, so it is shown, not edited. -->
                <div id="xf_voucher_row" class="hidden mb-4 text-sm text-muted">
                    Voucher <span id="xf_expense_no" class="font-medium text-brand-800"></span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="form-group sm:col-span-2">
                        <label class="form-label" for="xf_account">What was this for? <span class="text-red-500">*</span></label>
                        <select id="xf_account" name="account_id" class="form-select" data-search required
                                data-search-placeholder="Search accounts…">
                            <option value="">Choose an account…</option>
                            <?php foreach ($accounts as $a): ?>
                                <option value="<?= (int)$a['id'] ?>">
                                    <?= e(expense_account_label($a['code'], $a['name'])) ?><?= $a['status'] !== 'active' ? ' (retired)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="xf_date">Date <span class="text-red-500">*</span></label>
                        <!-- Pikaday text input, not type="date": iso_date() normalises
                             whatever arrives, and a future date is refused server-side. -->
                        <input id="xf_date" name="expense_date" type="text" class="form-input" data-datepicker
                               autocomplete="off" value="<?= e($today) ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="xf_amount">Amount <span class="text-red-500">*</span></label>
                        <input id="xf_amount" name="amount" type="number" step="0.01" min="0.01" class="form-input"
                               placeholder="0.00" required>
                    </div>

                    <div class="form-group sm:col-span-2">
                        <label class="form-label" for="xf_description">Description <span class="text-red-500">*</span></label>
                        <input id="xf_description" name="description" type="text" class="form-input" maxlength="255" required
                               placeholder="e.g. October electricity bill">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="xf_payee">Paid to</label>
                        <!-- Free text on purpose — see the note at the top. -->
                        <input id="xf_payee" name="payee" type="text" class="form-input" maxlength="160"
                               placeholder="Who received the money">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="xf_method">Paid by <span class="text-red-500">*</span></label>
                        <select id="xf_method" name="method_id" class="form-select" required>
                            <?php foreach ($methods as $m): ?>
                                <option value="<?= (int)$m['id'] ?>" <?= $myMethod === (int)$m['id'] ? 'selected' : '' ?>>
                                    <?= e($m['name']) ?><?= $m['status'] !== 'active' ? ' (retired)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$methods): ?>
                            <p class="form-hint text-red-600">
                                No payment methods are set up.
                                <?php if (can('settings.update')): ?>
                                    <a href="<?= url('settings', 'methods') ?>" class="underline">Add one in Settings</a> first.
                                <?php else: ?>
                                    Ask an administrator to add one in Settings.
                                <?php endif; ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="xf_reference">Reference</label>
                        <input id="xf_reference" name="reference" type="text" class="form-input" maxlength="80"
                               placeholder="Receipt no, transaction code…">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="xf_notes">Notes</label>
                        <input id="xf_notes" name="notes" type="text" class="form-input" maxlength="255"
                               placeholder="Anything worth recording…">
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save expense</button>
            </div>
        </form>
    </div>
</div>
