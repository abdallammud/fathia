<?php
/**
 * Shared add/update modal for an expense account (the Expense accounts tab).
 * One form handles both: assets/js/expenseAccounts.js toggles the hidden
 * `action` + `id` fields, the modal title and the edit-only Status field — open
 * it in edit mode by giving a trigger the class `js-edit-account` plus the
 * account's data-* attributes, or in add mode with `js-add-account`.
 * Submits via AJAX (data-ajax) to includes/expenseAccount.php.
 *
 * An account is a reason money leaves — Rent, Internet, Electricity. The code
 * is optional: it is there for whoever keeps the books in a numbered chart of
 * accounts, and most offices will never fill it in.
 */
?>
<div id="accountModal" class="modal-overlay hidden">
    <div class="modal">
        <div class="modal-header">
            <h3 class="modal-title">Add expense account</h3>
            <button class="modal-close" data-close aria-label="Close">&times;</button>
        </div>

        <form id="accountForm" action="<?= BASE_URL ?>/includes/expenseAccount.php" method="post" data-ajax>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="id" value="">

            <div class="modal-body">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="form-group sm:col-span-2">
                        <label class="form-label" for="af_name">Name <span class="text-red-500">*</span></label>
                        <input id="af_name" name="name" type="text" class="form-input" maxlength="120" required autofocus
                               placeholder="e.g. Electricity">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="af_code">Code</label>
                        <!-- Upper-cased on save, so the field shows what will be
                             stored (.js-upper is wired in settings.js). -->
                        <input id="af_code" name="code" type="text" class="form-input js-upper" maxlength="20"
                               placeholder="e.g. 5700">
                    </div>

                    <div class="form-group sm:col-span-3">
                        <label class="form-label" for="af_description">Description</label>
                        <textarea id="af_description" name="description" rows="2" class="form-textarea" maxlength="255"
                                  placeholder="What belongs in this account…"></textarea>
                    </div>

                    <!-- Edit only: an account is always created active. -->
                    <div id="af_status_group" class="form-group hidden sm:col-span-3">
                        <label class="form-label" for="af_status">Status</label>
                        <select id="af_status" name="status" class="form-select">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                        <p class="form-hint">Inactive accounts stop being offered on new expenses. Everything already booked to them stays put.</p>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save account</button>
            </div>
        </form>
    </div>
</div>
