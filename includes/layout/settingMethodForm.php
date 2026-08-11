<?php
/**
 * Shared add/update modal for a payment method (the Payment methods tab).
 * One form handles both: assets/js/paymentMethods.js toggles the hidden
 * `action` + `id` fields, the modal title and the edit-only Status field — open
 * it in edit mode by giving a trigger the class `js-edit-method` plus the
 * method's data-* attributes, or in add mode with `js-add-method`.
 * Submits via AJAX (data-ajax) to includes/paymentMethod.php.
 *
 * A method is a name and nothing else — "EVC", "Bank - Salaam". Which one a
 * given person's payment form opens on is set per user, not here.
 */
?>
<div id="methodModal" class="modal-overlay hidden">
    <div class="modal">
        <div class="modal-header">
            <h3 class="modal-title">Add payment method</h3>
            <button class="modal-close" data-close aria-label="Close">&times;</button>
        </div>

        <form id="methodForm" action="<?= BASE_URL ?>/includes/paymentMethod.php" method="post" data-ajax>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="id" value="">

            <div class="modal-body">
                <div class="grid grid-cols-1 gap-4">
                    <div class="form-group">
                        <label class="form-label" for="mf_name">Name <span class="text-red-500">*</span></label>
                        <input id="mf_name" name="name" type="text" class="form-input" maxlength="60" required autofocus
                               placeholder="e.g. Bank - Dahabshiil">
                    </div>

                    <!-- Edit only: a method is always created active. -->
                    <div id="mf_status_group" class="form-group hidden">
                        <label class="form-label" for="mf_status">Status</label>
                        <select id="mf_status" name="status" class="form-select">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save method</button>
            </div>
        </form>
    </div>
</div>
