<?php
/**
 * Invoice — detail view.
 * The invoice as it stands, plus the actions available on it: edit, print, PDF
 * and delete. Every action is wrapped in can() and re-checked by guard() in
 * includes/invoice.php.
 *
 * There are no status buttons here, unlike a quotation. An invoice is unpaid,
 * partial or paid because of what has been received against it, never because
 * somebody chose — see the header of includes/invoice.php. What moves it is
 * recording a payment, which is the Payments module's job — and the reason this
 * screen carries the payment modal itself: money is most often taken while
 * looking at the invoice it settles, and bouncing to another screen to type six
 * fields loses the thread.
 */
require_once __DIR__ . '/../includes/payment.php';   // requires invoice.php

$id      = (int) input('id', 0, 'GET');
$invoice = $id ? invoice_find($conn, $id) : null;

if (!$invoice) {
    set_flash('error', 'Invoice not found.');
    redirect(url('invoices'));
}

$lines    = invoice_items($conn, (int) $invoice['id']);
$balance  = invoice_balance($invoice);
$paid     = (float) $invoice['amount_paid'];
$overdue  = invoice_is_overdue($invoice);
$receipts = can('payments.view') ? payments_for_invoice($conn, (int) $invoice['id']) : [];

// What the money still allows: full edit, due-date-and-notes only, or nothing.
// The same call invoiceForm.php and the update action make.
$lock     = invoice_lock($invoice);
// Raised from a quotation, but no longer totalling what was quoted.
$diverged = invoice_diverges_from_quote($invoice);

// The payment modal is on this page when the user may record one against this
// invoice — receiving payment is gated on BOTH the invoice-side shortcut and the
// payments module's own create permission, so one can be blocked without the
// other. Editing a receipt from here needs payments.update as well.
$canReceive = $balance > 0 && can('invoices.record_payment') && can('payments.create');
$canWrite   = $canReceive || can('payments.update');
// Only invoices that still owe something. This one may not be among them — a
// receipt on a settled invoice can still be corrected, and payments.js puts its
// invoice back as a single option from the edit button's data-* attributes.
$invoices   = $canWrite ? invoice_payable_options($conn) : [];
// Active payment methods only; a receipt on a retired one brings its own.
$methods    = $canWrite ? payment_method_options($conn) : [];
$preselect  = $canReceive ? (int) $invoice['id'] : 0;

$page_title   = $invoice['invoice_no'];
$active_menu  = 'invoices';
$page_scripts = $canWrite ? [asset('js/payments.js')] : [];
require_once __DIR__ . '/../includes/layout/header.php';
?>

<nav class="text-sm text-muted mb-4">
    <a href="<?= url('invoices') ?>" class="hover:text-brand-700">Invoices</a>
    <span class="mx-1">/</span>
    <span class="text-brand-800"><?= e($invoice['invoice_no']) ?></span>
</nav>

<!-- Action bar -->
<div class="card mb-5">
    <div class="card-pad flex flex-wrap items-center gap-2">
        <div class="mr-auto flex items-center gap-3">
            <h2 class="text-lg font-semibold text-brand-800"><?= e($invoice['invoice_no']) ?></h2>
            <?= invoice_badge($invoice) ?>
        </div>

        <?php /* Built by TCPDF in invoicePdf.php — the file that reaches the
                 customer is identical whatever they open it on. It opens in the
                 browser's PDF viewer, which is where printing and saving now
                 happen; the app has no print view of its own. */ ?>
        <?php if (can('invoices.print')): ?>
            <a href="<?= url('invoices', 'pdf', (int)$invoice['id']) ?>" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Open PDF
            </a>
        <?php endif; ?>

        <?php // Part-paid invoices still open, but onto a form that can only move
              // the due date and the notes — so the button says which it is
              // rather than promising an edit the next screen will not give. ?>
        <?php if (can('invoices.update') && $lock['editable']): ?>
            <a href="<?= url('invoices', 'edit', (int)$invoice['id']) ?>" class="btn btn-secondary btn-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                <?= $lock['restricted'] ? 'Due date &amp; notes' : 'Edit' ?>
            </a>
        <?php endif; ?>

        <?php /* Opens the payment modal already pointed at this invoice, rather
                 than sending the user to /payments to find it again. The modal
                 markup is included at the foot of this page. */ ?>
        <?php if ($canReceive): ?>
            <button class="btn btn-primary btn-sm js-add-payment" data-modal="paymentModal"
                    data-invoice_id="<?= (int)$invoice['id'] ?>">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                Receive payment
            </button>
        <?php endif; ?>

        <?php if (can('invoices.delete') && $lock['deletable']): ?>
            <form action="<?= BASE_URL ?>/includes/invoice.php" method="post" class="inline" data-ajax>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$invoice['id'] ?>">
                <button class="btn btn-ghost btn-sm text-red-600"
                        data-confirm-title="Delete <?= e($invoice['invoice_no']) ?>?"
                        data-confirm="This cannot be undone. The invoice and all of its line items are removed<?= $invoice['quotation_id'] ? ', and the quotation it came from is opened again' : '' ?>."
                        data-confirm-ok="Delete invoice">Delete</button>
            </form>
        <?php endif; ?>
    </div>

    <?php // No commentary on what has been received or why a button is missing:
          // the badge, the due date and the totals panel already carry it, and
          // spelling the same state out in a sentence is noise on a document.
          //
          // The divergence notice stays, because it is the one thing on this
          // screen no other element says: the invoice was raised from a
          // quotation and no longer totals what the customer accepted. That is
          // data, not an explanation of the UI. ?>
    <?php if ($diverged): ?>
        <div class="px-6 pb-5 -mt-1">
            <p class="text-xs text-amber-700">
                No longer matches <strong><?= e($invoice['source_quote_no']) ?></strong>:
                quoted <?= e(money((float)$invoice['source_quote_total'])) ?>, invoiced <?= e(money((float)$invoice['total'])) ?>.
            </p>
        </div>
    <?php endif; ?>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <!-- Customer & dates -->
    <div class="card card-pad">
        <h3 class="card-title mb-3">Billed to</h3>
        <p class="font-medium text-brand-900"><?= e($invoice['customer_name']) ?></p>
        <?php if ($invoice['customer_company']): ?><p class="text-sm text-muted"><?= e($invoice['customer_company']) ?></p><?php endif; ?>

        <dl class="space-y-3 text-sm mt-4">
            <div class="flex gap-3"><dt class="w-24 text-muted shrink-0">Phone</dt><dd class="text-brand-900"><?= e($invoice['customer_phone']) ?: '—' ?></dd></div>
            <div class="flex gap-3"><dt class="w-24 text-muted shrink-0">Email</dt><dd class="text-brand-900 break-all"><?= e($invoice['customer_email']) ?: '—' ?></dd></div>
            <div class="flex gap-3"><dt class="w-24 text-muted shrink-0">Address</dt><dd class="text-brand-900"><?= e(trim($invoice['customer_address'] . ' ' . $invoice['customer_city'])) ?: '—' ?></dd></div>
            <div class="flex gap-3 pt-3 border-t border-brand-100"><dt class="w-24 text-muted shrink-0">Date</dt><dd class="text-brand-900"><?= e(fdate($invoice['invoice_date'])) ?></dd></div>
            <div class="flex gap-3">
                <dt class="w-24 text-muted shrink-0">Due</dt>
                <dd class="<?= $overdue ? 'text-red-600 font-medium' : 'text-brand-900' ?>">
                    <?= $invoice['due_date'] ? e(fdate($invoice['due_date'])) : 'On receipt' ?>
                </dd>
            </div>
            <?php if ($invoice['source_quote_no']): ?>
                <div class="flex gap-3">
                    <dt class="w-24 text-muted shrink-0">Quotation</dt>
                    <dd>
                        <a href="<?= url('quotes', 'view', (int)$invoice['quotation_id']) ?>" class="text-brand-700 hover:underline">
                            <?= e($invoice['source_quote_no']) ?>
                        </a>
                    </dd>
                </div>
            <?php endif; ?>
        </dl>

        <a href="<?= url('customers', 'view', (int)$invoice['customer_id']) ?>" class="btn btn-secondary btn-sm w-full mt-5 justify-center">View customer</a>
    </div>

    <!-- Lines & totals -->
    <div class="lg:col-span-2 space-y-5">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Line items</h3>
                <span class="badge badge-muted ml-2"><?= count($lines) ?></span>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Description</th>
                            <th class="w-28">Qty</th>
                            <th class="w-28">Unit price</th>
                            <th class="w-28">Discount</th>
                            <th class="w-28">Line total</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($lines as $l): ?>
                        <tr>
                            <td class="text-brand-900"><?= e($l['description']) ?></td>
                            <td class="whitespace-nowrap"><?= e(qty_unit($l['quantity'], $l['unit'] ?? '')) ?></td>
                            <td class="whitespace-nowrap"><?= e(money($l['unit_price'])) ?></td>
                            <!-- A zero discount reads as a figure, not a dash — it is
                                 plainer than “—” that nothing was taken off. -->
                            <td class="whitespace-nowrap"><?= (float)$l['discount'] > 0 ? '− ' . e(money($l['discount'])) : e(money(0)) ?></td>
                            <td class="whitespace-nowrap font-medium"><?= e(money($l['line_total'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Totals -->
            <div class="card-pad border-t border-brand-100">
                <div class="ml-auto w-full sm:w-72 space-y-2 text-sm">
                    <div class="flex justify-between"><span class="text-muted">Subtotal</span><span class="text-brand-900"><?= e(money($invoice['subtotal'])) ?></span></div>
                    <?php if ((float)$invoice['discount'] > 0): ?>
                        <div class="flex justify-between"><span class="text-muted">Discount</span><span class="text-brand-900">− <?= e(money($invoice['discount'])) ?></span></div>
                    <?php endif; ?>
                    <div class="flex justify-between"><span class="text-muted">Tax (<?= e(setting($conn, 'tax_label', 'VAT')) ?> <?= e(rtrim(rtrim(number_format((float)$invoice['tax_rate'], 2), '0'), '.')) ?>%)</span><span class="text-brand-900"><?= e(money($invoice['tax_amount'])) ?></span></div>
                    <div class="flex justify-between pt-2 border-t border-brand-100">
                        <span class="font-semibold text-brand-800">Total</span>
                        <span class="text-lg font-semibold text-brand-700"><?= e(money($invoice['total'])) ?></span>
                    </div>
                    <?php if ($paid > 0): ?>
                        <div class="flex justify-between"><span class="text-muted">Paid</span><span class="text-brand-900">− <?= e(money($paid)) ?></span></div>
                        <div class="flex justify-between pt-2 border-t border-brand-100">
                            <span class="font-semibold text-brand-800">Balance due</span>
                            <span class="font-semibold <?= $balance > 0 ? 'text-brand-700' : 'text-brand-400' ?>"><?= e(money($balance)) ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php /* The receipts behind `amount_paid`. Shown whenever the user may see
                 payments — including on a settled invoice, where "who paid what,
                 when" is the whole question people come to this screen with. The
                 figures reconcile by construction: payment_sync_invoice() derives
                 amount_paid from exactly these rows. */ ?>
        <?php if (can('payments.view')): ?>
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Payments received</h3>
                    <span class="badge badge-muted ml-2"><?= count($receipts) ?></span>
                    <?php if ($canReceive): ?>
                        <button class="btn btn-secondary btn-sm ml-auto js-add-payment" data-modal="paymentModal"
                                data-invoice_id="<?= (int)$invoice['id'] ?>">Record payment</button>
                    <?php endif; ?>
                </div>
                <?php if ($receipts): ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Receipt</th><th>Date</th><th>Method</th><th>Reference</th>
                                    <th class="text-right">Amount</th><th class="text-center align-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($receipts as $r): ?>
                                <tr>
                                    <td class="font-medium text-brand-800 whitespace-nowrap"><?= e($r['receipt_no']) ?: '<span class="text-muted">—</span>' ?></td>
                                    <td class="whitespace-nowrap"><?= e(fdate($r['payment_date'])) ?></td>
                                    <td><span class="badge badge-muted"><?= e($r['method_name']) ?></span></td>
                                    <td class="text-sm"><?= e($r['reference']) ?: '<span class="text-muted">—</span>' ?></td>
                                    <td class="text-right whitespace-nowrap font-medium"><?= e(money($r['amount'])) ?></td>
                                    <td>
                                        <div class="flex items-center justify-end gap-1">
                                            <?php if (can('payments.print') && $r['receipt_no']): ?>
                                            <a href="<?= url('payments', 'pdf', (int)$r['id']) ?>" class="btn btn-ghost btn-icon" title="Open receipt PDF" target="_blank" rel="noopener">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                            </a>
                                            <?php endif; ?>
                                            <?php if (can('payments.update')): ?>
                                            <?php // This invoice, for the picker — it is not in the
                                                  // list once it is settled. The balance excludes
                                                  // this payment; allowance() adds it back. ?>
                                            <button class="btn btn-ghost btn-icon js-edit-payment" title="Edit"
                                                data-modal="paymentModal"
                                                data-id="<?= (int)$r['id'] ?>"
                                                data-receipt_no="<?= e($r['receipt_no']) ?>"
                                                data-invoice_id="<?= (int)$invoice['id'] ?>"
                                                data-invoice_no="<?= e($invoice['invoice_no']) ?>"
                                                data-invoice_label="<?= e($invoice['invoice_no'] . ' — ' . $invoice['customer_name']) ?>"
                                                data-invoice_balance="<?= e(number_format($balance, 2, '.', '')) ?>"
                                                data-payment_date="<?= e($r['payment_date']) ?>"
                                                data-amount="<?= e($r['amount']) ?>"
                                                data-method_id="<?= (int)$r['method_id'] ?>"
                                                data-method_name="<?= e($r['method_name']) ?>"
                                                data-reference="<?= e($r['reference']) ?>"
                                                data-notes="<?= e($r['notes']) ?>">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            </button>
                                            <?php endif; ?>
                                            <?php if (can('payments.delete')): ?>
                                            <form action="<?= BASE_URL ?>/includes/payment.php" method="post" class="inline" data-ajax>
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                                <button class="btn btn-ghost btn-icon text-red-600" title="Reverse"
                                                        data-confirm-title="Reverse <?= e($r['receipt_no'] ?: 'this payment') ?>?"
                                                        data-confirm="<?= e(money($r['amount'])) ?> goes back onto this invoice's balance and the receipt is removed. This cannot be undone."
                                                        data-confirm-ok="Reverse payment">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M1 7h22M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3"/></svg>
                                                </button>
                                            </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="4" class="text-right text-muted">Received</td>
                                    <td class="text-right whitespace-nowrap font-semibold text-brand-800"><?= e(money($paid)) ?></td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty py-10">
                        <p class="text-sm">Nothing received yet.</p>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($invoice['notes']): ?>
            <div class="card">
                <div class="card-header"><h3 class="card-title">Notes</h3></div>
                <div class="card-pad text-sm text-brand-800"><?= nl2br(e($invoice['notes'])) ?></div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canWrite) require __DIR__ . '/../payments/paymentForm.php'; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
