<?php
/**
 * Shared add/update modal for an item.
 * Included by itemPage.php, and — in create-only mode, behind the + on each line
 * of a document — by quotes/quoteForm.php and invoices/invoiceForm.php, where
 * assets/js/document.js drives it. The same form handles both create and update:
 * assets/js/items.js toggles the hidden `action` + `id` fields, the modal
 * title, and the edit-only Status field — open it in edit mode by giving a
 * trigger the class `js-edit-item` plus the item's data-* attributes, or in
 * add mode with the class `js-add-item`.
 * Submits via AJAX (data-ajax) to ../includes/item.php.
 */
?>
<div id="itemModal" class="modal-overlay hidden">
    <div class="modal">
        <div class="modal-header">
            <h3 class="modal-title">Add item</h3>
            <button class="modal-close" data-close aria-label="Close">&times;</button>
        </div>

        <form id="itemForm" action="<?= BASE_URL ?>/includes/item.php" method="post" data-ajax>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="id" value="">

            <div class="modal-body">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="form-group sm:col-span-2">
                        <label class="form-label" for="if_name">Item name <span class="text-red-500">*</span></label>
                        <input id="if_name" name="name" type="text" class="form-input" required autofocus placeholder="e.g. Round table hire">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="if_type">Type <span class="text-red-500">*</span></label>
                        <select id="if_type" name="type" class="form-select">
                            <option value="service">Service</option>
                            <option value="product">Product</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="if_unit">Unit <span class="text-red-500">*</span></label>
                        <!-- Free text with suggestions — items.unit is a VARCHAR, not an ENUM. -->
                        <input id="if_unit" name="unit" type="text" class="form-input" list="if_units" value="" required placeholder="e.g. each">
                        
                    </div>
                    <div class="form-group sm:col-span-2">
                        <label class="form-label" for="if_unit_price">Unit Price <span class="text-red-500">*</span></label>
                        <input id="if_unit_price" name="unit_price" type="number" step="0.01" min="0" class="form-input" placeholder="0.00" required>
                        <!-- <p class="form-hint">Price for one unit. Quotes and invoices multiply this by the quantity.</p> -->
                    </div>
                    <div class="form-group sm:col-span-2">
                        <label class="form-label" for="if_description">Description</label>
                        <textarea id="if_description" name="description" rows="2" class="form-textarea" placeholder="What this covers — shown on quotes and invoices…"></textarea>
                    </div>
                    <!-- Status is edit-only: new items are always created active. -->
                    <div id="if_status_group" class="form-group hidden">
                        <label class="form-label" for="if_status">Status</label>
                        <select id="if_status" name="status" class="form-select">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save item</button>
            </div>
        </form>
    </div>
</div>
