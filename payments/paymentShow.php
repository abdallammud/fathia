<?php
/**
 * Payment — detail view (/payments/view/{id}).
 *
 * The receipt as it stands, the invoice it settles and the customer it came
 * from, plus the actions the register offers on the same row: open the PDF,
 * edit, reverse.
 *
 * EDITING STAYS A MODAL. A payment is six fields and paymentForm.php already
 * serves the register and the invoice screen; this page includes the same
 * modal and hands it the same data-* payload, so there is one payment form in
 * the app rather than three. Deleting is still reversing — the money goes back
 * onto the invoice's balance — and the confirm says so.
 *
 * The figures are behind `dashboard.view_financials`, exactly as they are on
 * the register: somebody may be allowed to see that a receipt exists without
 * being shown what the business took.
 */
require_once __DIR__ . '/../includes/payment.php';   // requires invoice.php

$id      = (int) input('id', 0, 'GET');
$payment = $id ? payment_find($conn, $id) : null;

if (!$payment) {
    set_flash('error', 'Payment not found.');
    redirect(url('payments'));
}

$showMoney = can('dashboard.view_financials');

// The invoice this receipt belongs to, and every other receipt against it —
// "who else paid what on this invoice" is the question this screen is opened
// with when a figure does not add up.
$invoice  = invoice_find($conn, (int) $payment['invoice_id']);
$siblings = $invoice ? payments_for_invoice($conn, (int) $invoice['id']) : [];
$balance  = $invoice ? invoice_balance($invoice) : 0.0;

// The edit modal, wired exactly as the register wires it. The balance handed to
// the picker EXCLUDES this payment — payment_allowance() adds its own amount
// back on top, so editing a receipt cannot be blocked by itself.
$canWrite = can('payments.update');
$invoices = $canWrite ? invoice_payable_options($conn) : [];
$methods  = $canWrite ? payment_method_options($conn) : [];
$preselect = 0;

$page_title   = $payment['receipt_no'] ?: 'Payment';
$active_menu  = 'payments';
$page_scripts = $canWrite ? [asset('js/payments.js')] : [];
require_once __DIR__ . '/../includes/layout/header.php';
?>

<nav class="text-sm text-muted mb-4">
    <a href="<?= url('payments') ?>" class="hover:text-brand-700">Payments</a>
    <span class="mx-1">/</span>
    <span class="text-brand-800"><?= e($payment['receipt_no']) ?: 'Payment #' . $id ?></span>
</nav>

<!-- Action bar -->
<div class="card mb-5">
    <div class="card-pad flex flex-wrap items-center gap-2">
        <div class="mr-auto flex items-center gap-3">
            <h2 class="text-lg font-semibold text-brand-800"><?= e($payment['receipt_no']) ?: 'Payment #' . $id ?></h2>
            <span class="badge badge-success">Received</span>
        </div>

        <?php if (can('payments.print') && $payment['receipt_no']): ?>
            <a href="<?= url('payments', 'pdf', $id) ?>" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Open receipt PDF
            </a>
        <?php endif; ?>

        <?php if (can('invoices.view') && $invoice): ?>
            <a href="<?= url('invoices', 'view', (int)$invoice['id']) ?>" class="btn btn-secondary btn-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 14l2 2 4-4m1 8H8a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <?= e($payment['invoice_no']) ?>
            </a>
        <?php endif; ?>

        <?php if ($canWrite): ?>
            <button class="btn btn-secondary btn-sm js-edit-payment"
                data-modal="paymentModal"
                data-id="<?= $id ?>"
                data-receipt_no="<?= e($payment['receipt_no']) ?>"
                data-invoice_id="<?= (int)$payment['invoice_id'] ?>"
                data-invoice_no="<?= e($payment['invoice_no']) ?>"
                data-invoice_label="<?= e($payment['invoice_no'] . ' — ' . $payment['customer_name']) ?>"
                data-invoice_balance="<?= e(number_format(max(0, (float)$payment['invoice_total'] - (float)$payment['invoice_paid']), 2, '.', '')) ?>"
                data-payment_date="<?= e($payment['payment_date']) ?>"
                data-amount="<?= e($payment['amount']) ?>"
                data-method_id="<?= (int)$payment['method_id'] ?>"
                data-method_name="<?= e($payment['method_name']) ?>"
                data-reference="<?= e($payment['reference']) ?>"
                data-notes="<?= e($payment['notes']) ?>">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                Edit
            </button>
        <?php endif; ?>

        <?php if (can('payments.delete')): ?>
            <form action="<?= BASE_URL ?>/includes/payment.php" method="post" class="inline" data-ajax>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $id ?>">
                <?php // The register reloads itself after a reversal; from here the
                      // record it would reload is the one that just went, so the
                      // backend answers with a redirect to the register instead.
                      // A flag, not a URL — nothing user-supplied gets redirected to. ?>
                <input type="hidden" name="from" value="show">
                <button class="btn btn-ghost btn-sm text-red-600"
                        data-confirm-title="Reverse <?= e($payment['receipt_no'] ?: 'this payment') ?>?"
                        data-confirm="<?= e(money($payment['amount'])) ?> goes back onto <?= e($payment['invoice_no']) ?>'s balance and the receipt is removed. This cannot be undone."
                        data-confirm-ok="Reverse payment">Reverse</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($showMoney):
    $stat_cards = [
        ['label' => 'Amount received', 'value' => money($payment['amount']),
         'icon' => 'revenue', 'tone' => 'emerald', 'note' => fdate($payment['payment_date'])],
        ['label' => 'Invoice total', 'value' => money($payment['invoice_total']),
         'icon' => 'invoice', 'tone' => 'violet',
         'note' => $payment['invoice_no'],
         'href' => can('invoices.view') ? url('invoices', 'view', (int)$payment['invoice_id']) : null],
        ['label' => 'Invoice balance', 'value' => money($balance),
         'icon' => $balance > 0 ? 'outstanding' : 'check',
         'tone' => $balance > 0 ? 'amber' : 'emerald'],
    ];
    $stat_cols = 'sm:grid-cols-2 xl:grid-cols-3';
    ?>
    <div class="mb-5">
        <?php require __DIR__ . '/../includes/layout/statCards.php'; ?>
    </div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

    <!-- Who it came from -->
    <div class="card card-pad">
        <h3 class="card-title mb-3">Received from</h3>
        <p class="font-medium text-brand-900"><?= e($payment['customer_name']) ?></p>
        <?php if ($payment['customer_company']): ?>
            <p class="text-sm text-muted"><?= e($payment['customer_company']) ?></p>
        <?php endif; ?>

        <dl class="space-y-3 text-sm mt-4">
            <div class="flex gap-3"><dt class="w-24 text-muted shrink-0">Phone</dt><dd class="text-brand-900"><?= e($payment['customer_phone']) ?: '—' ?></dd></div>
            <div class="flex gap-3"><dt class="w-24 text-muted shrink-0">Email</dt><dd class="text-brand-900 break-all"><?= e($payment['customer_email']) ?: '—' ?></dd></div>
            <div class="flex gap-3"><dt class="w-24 text-muted shrink-0">Address</dt><dd class="text-brand-900"><?= e(trim($payment['customer_address'] . ' ' . $payment['customer_city'])) ?: '—' ?></dd></div>
        </dl>

        <?php if (can('customers.view')): ?>
            <a href="<?= url('customers', 'view', (int)$payment['customer_id']) ?>" class="btn btn-secondary btn-sm w-full mt-5 justify-center">View customer</a>
        <?php endif; ?>
    </div>

    <div class="lg:col-span-2 space-y-5">

        <!-- The receipt itself -->
        <div class="card">
            <div class="card-header"><h3 class="card-title">Receipt details</h3></div>
            <div class="card-pad">
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-4 text-sm">
                    <div>
                        <dt class="text-muted">Receipt number</dt>
                        <dd class="text-brand-900 font-medium mt-0.5"><?= e($payment['receipt_no']) ?: '—' ?></dd>
                    </div>
                    <div>
                        <dt class="text-muted">Date received</dt>
                        <dd class="text-brand-900 font-medium mt-0.5"><?= e(fdate($payment['payment_date'])) ?></dd>
                    </div>
                    <div>
                        <dt class="text-muted">Method</dt>
                        <dd class="mt-0.5">
                            <span class="badge badge-muted"><?= e($payment['method_name']) ?></span>
                            <?php if (($payment['method_status'] ?? '') !== 'active'): ?>
                                <span class="text-xs text-muted ml-1">(retired)</span>
                            <?php endif; ?>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted">Reference</dt>
                        <dd class="text-brand-900 font-medium mt-0.5"><?= e($payment['reference']) ?: '—' ?></dd>
                    </div>
                    <?php if ($showMoney): ?>
                        <div>
                            <dt class="text-muted">Amount</dt>
                            <dd class="text-brand-700 font-semibold text-base mt-0.5"><?= e(money($payment['amount'])) ?></dd>
                        </div>
                        <div>
                            <dt class="text-muted">In words</dt>
                            <dd class="text-brand-900 mt-0.5"><?= e(amount_in_words((float) $payment['amount'], CURRENCY_CODE)) ?></dd>
                        </div>
                    <?php endif; ?>
                    <div>
                        <dt class="text-muted">Recorded by</dt>
                        <dd class="text-brand-900 mt-0.5"><?= e($payment['created_by_name']) ?: '—' ?></dd>
                    </div>
                    <div>
                        <dt class="text-muted">Recorded on</dt>
                        <dd class="text-brand-900 mt-0.5"><?= e(fdate($payment['created_at'], DATETIME_FMT)) ?></dd>
                    </div>
                </dl>

                <?php if ($payment['notes']): ?>
                    <div class="mt-5 pt-4 border-t border-brand-100">
                        <p class="text-xs text-muted mb-1">Notes</p>
                        <p class="text-sm text-brand-800"><?= nl2br(e($payment['notes'])) ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Everything against the same invoice -->
        <?php if ($invoice && count($siblings) > 1): ?>
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Other payments on <?= e($payment['invoice_no']) ?></h3>
                    <span class="badge badge-muted ml-2"><?= count($siblings) ?></span>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Receipt</th><th>Date</th><th>Method</th><th>Reference</th>
                                <?php if ($showMoney): ?><th class="text-right">Amount</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($siblings as $s): $isThis = (int) $s['id'] === $id; ?>
                            <tr class="<?= $isThis ? 'bg-brand-50' : '' ?>">
                                <td class="whitespace-nowrap">
                                    <?php if ($isThis): ?>
                                        <span class="font-medium text-brand-800"><?= e($s['receipt_no']) ?: 'Receipt #' . (int)$s['id'] ?></span>
                                        <span class="badge badge-info ml-1">This one</span>
                                    <?php else: ?>
                                        <a href="<?= url('payments', 'view', (int)$s['id']) ?>" class="font-medium text-brand-700 hover:underline"><?= e($s['receipt_no']) ?: 'Receipt #' . (int)$s['id'] ?></a>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap"><?= e(fdate($s['payment_date'])) ?></td>
                                <td><span class="badge badge-muted"><?= e($s['method_name']) ?></span></td>
                                <td class="text-sm"><?= e($s['reference']) ?: '<span class="text-muted">—</span>' ?></td>
                                <?php if ($showMoney): ?>
                                    <td class="text-right whitespace-nowrap font-medium"><?= e(money($s['amount'])) ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <?php if ($showMoney): ?>
                            <tfoot>
                                <tr>
                                    <td colspan="4" class="text-right text-muted">Received on this invoice</td>
                                    <td class="text-right whitespace-nowrap font-semibold text-brand-800"><?= e(money($invoice['amount_paid'])) ?></td>
                                </tr>
                            </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canWrite) require __DIR__ . '/paymentForm.php'; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
