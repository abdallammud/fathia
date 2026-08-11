<?php
/**
 * Shared add/update modal for a payment.
 * Included by paymentPage.php (and by invoices/invoiceShow.php, so a payment can
 * be taken without leaving the invoice). One form handles both create and
 * update: assets/js/payments.js toggles the hidden `action` + `id` fields, the
 * modal title, and the receipt line — open it in edit mode by giving a trigger
 * the class `js-edit-payment` plus the payment's data-* attributes, or in add
 * mode with `js-add-payment` (optionally carrying data-invoice_id to point it at
 * one invoice).
 * Submits via AJAX (data-ajax) to ../includes/payment.php.
 *
 * Expects two lists from the including page: $invoices from
 * invoice_payable_options(), and $methods from payment_method_options() — the
 * payment methods managed on the Payment methods tab of /settings.
 *
 * THE AMOUNT FOLLOWS THE INVOICE. Each option carries its outstanding balance in
 * data-balance, and payments.js uses it for both halves of the same rule: the
 * field is readonly until an invoice is picked — there is no meaningful amount
 * before then — and picking one fills in the full balance, since settling an
 * invoice outright is what nearly every payment is. Typing over it is fine; the
 * balance is the ceiling, not the only option.
 *
 * That figure is a convenience: payment_validate() re-derives the allowance
 * server-side and is the check that counts.
 */

// A payment is recorded on the day it is received far more often than not.
$today     = date('Y-m-d');
$preselect = (int) ($preselect ?? 0);
// The signed-in user's own default method, so whoever takes money at the
// counter opens on the way they nearly always take it. 0 when they have not
// been given one, or when the one they had has since been retired.
$myMethod  = payment_method_default_id($conn);
?>
<div id="paymentModal" class="modal-overlay hidden">
    <div class="modal">
        <div class="modal-header">
            <h3 class="modal-title">Record payment</h3>
            <button class="modal-close" data-close aria-label="Close">&times;</button>
        </div>

        <form id="paymentForm" action="<?= BASE_URL ?>/includes/payment.php" method="post" data-ajax
              data-preselect="<?= $preselect ?: '' ?>" data-today="<?= e($today) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="id" value="">

            <div class="modal-body">
                <!-- Edit only: which receipt is being corrected. A receipt number
                     is issued once and never changes, so it is shown, not edited. -->
                <div id="pf_receipt_row" class="hidden mb-4 text-sm text-muted">
                    Receipt <span id="pf_receipt_no" class="font-medium text-brand-800"></span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="form-group sm:col-span-2">
                        <label class="form-label" for="pf_invoice">Invoice <span class="text-red-500">*</span></label>
                        <select id="pf_invoice" name="invoice_id" class="form-select" data-search required
                                data-search-placeholder="Search invoice or customer…">
                            <option value="">Choose an invoice…</option>
                            <?php foreach ($invoices as $inv): ?>
                                <?php $bal = round((float) $inv['total'] - (float) $inv['amount_paid'], 2); ?>
                                <option value="<?= (int)$inv['id'] ?>"
                                        data-balance="<?= e(number_format(max(0, $bal), 2, '.', '')) ?>"
                                        data-customer="<?= e($inv['customer_name']) ?>"
                                        data-invoice_no="<?= e($inv['invoice_no']) ?>">
                                    <?= e($inv['invoice_no']) ?> — <?= e($inv['customer_name']) ?>
                                    <?= $bal > 0 ? '(' . e(money($bal)) . ' due)' : '(settled)' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p id="pf_balance_hint" class="form-hint hidden"></p>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="pf_date">Payment date <span class="text-red-500">*</span></label>
                        <!-- Pikaday text input, not type="date": iso_date() normalises
                             whatever arrives, and a future date is refused server-side. -->
                        <input id="pf_date" name="payment_date" type="text" class="form-input" data-datepicker
                               autocomplete="off" value="<?= e($today) ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="pf_amount">Amount <span class="text-red-500">*</span></label>
                        <?php /* Starts readonly: until an invoice is chosen there is nothing
                                 to cap it at. payments.js opens it and fills in the balance
                                 the moment one is. */ ?>
                        <input id="pf_amount" name="amount" type="number" step="0.01" min="0.01" class="form-input"
                               placeholder="Choose an invoice first" readonly required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="pf_method">Method <span class="text-red-500">*</span></label>
                        <?php /* The active methods from Settings, alphabetically, opening on
                                 this user's own default. A retired method is not here, so it
                                 cannot be chosen for new money; a payment already on one
                                 keeps it, and payments.js reselects it when such a receipt is
                                 opened for correction. */ ?>
                        <select id="pf_method" name="method_id" class="form-select" required>
                            <?php foreach ($methods as $m): ?>
                                <option value="<?= (int)$m['id'] ?>" <?= $myMethod === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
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
                        <label class="form-label" for="pf_reference">Reference</label>
                        <input id="pf_reference" name="reference" type="text" class="form-input" maxlength="80"
                               placeholder="Transaction code, cheque no…">
                    </div>

                    <div class="form-group sm:col-span-2">
                        <label class="form-label" for="pf_notes">Notes</label>
                        <textarea id="pf_notes" name="notes" rows="2" class="form-textarea" maxlength="255"
                                  placeholder="Anything worth recording about this payment…"></textarea>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save payment</button>
            </div>
        </form>
    </div>
</div>
