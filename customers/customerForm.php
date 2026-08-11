<?php
/**
 * Shared add/update modal for a customer.
 * Included by customerPage.php, and — in create-only mode, behind the + on the
 * customer picker — by quotes/quoteForm.php and invoices/invoiceForm.php, where
 * assets/js/document.js drives it. The same form handles both create and update:
 * assets/js/customers.js toggles the hidden `action` + `id` fields, the modal
 * title, and the edit-only Status field — open it in edit mode by giving a
 * trigger the class `js-edit-customer` plus the customer's data-* attributes,
 * or in add mode with the class `js-add-customer`.
 * Submits via AJAX (data-ajax) to ../includes/customer.php.
 */
?>
<div id="customerModal" class="modal-overlay hidden">
    <div class="modal">
        <div class="modal-header">
            <h3 class="modal-title">Add customer</h3>
            <button class="modal-close" data-close aria-label="Close">&times;</button>
        </div>

        <form id="customerForm" action="<?= BASE_URL ?>/includes/customer.php" method="post" data-ajax>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="id" value="">

            <div class="modal-body">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="form-group sm:col-span-2">
                        <label class="form-label" for="cf_name">Full name <span class="text-red-500">*</span></label>
                        <input id="cf_name" name="name" type="text" class="form-input" required autofocus placeholder="e.g. Amina Hassan">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="cf_company">Company</label>
                        <input id="cf_company" name="company" type="text" class="form-input" placeholder="Optional">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="cf_phone">Phone</label>
                        <input id="cf_phone" name="phone" type="text" class="form-input" placeholder="+254 7…">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="cf_email">Email</label>
                        <input id="cf_email" name="email" type="email" class="form-input" placeholder="name@example.com">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="cf_city">City / Town</label>
                        <input id="cf_city" name="city" type="text" class="form-input" placeholder="e.g. Nairobi">
                    </div>
                    <div class="form-group sm:col-span-2">
                        <label class="form-label" for="cf_address">Address</label>
                        <input id="cf_address" name="address" type="text" class="form-input" placeholder="Street, building, etc.">
                    </div>
                    <div class="form-group sm:col-span-2">
                        <label class="form-label" for="cf_notes">Notes</label>
                        <textarea id="cf_notes" name="notes" rows="2" class="form-textarea" placeholder="Anything worth remembering about this customer…"></textarea>
                    </div>
                    <!-- Status is edit-only: new customers are always created active. -->
                    <div id="cf_status_group" class="form-group hidden">
                        <label class="form-label" for="cf_status">Status</label>
                        <select id="cf_status" name="status" class="form-select">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save customer</button>
            </div>
        </form>
    </div>
</div>
