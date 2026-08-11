<?php
/**
 * Payments — the receipts register (the module landing page).
 * Toolbar (search + method filter + date range + Record), a money strip for the
 * filtered set, the table, and the shared add/update modal (paymentForm.php).
 *
 * Add & edit are a modal, not a page: a payment is six fields and is nearly
 * always recorded in the middle of doing something else — which is also why
 * invoiceShow.php links straight here with ?invoice={id}, and the modal opens
 * pre-pointed at that invoice.
 */
require_once __DIR__ . '/../includes/payment.php';

$search   = input('q', '', 'GET');
$methodId = (int) input('method', 0, 'GET');
// The date filters are Pikaday text inputs, so anything typeable can arrive —
// normalise to Y-m-d and drop what isn't a date before it reaches the query.
$from     = iso_date(input('from', '', 'GET')) ?? '';
$to       = iso_date(input('to', '', 'GET')) ?? '';
$customer = (int) input('customer', 0, 'GET');

$page = page_number();
[$rows, $total, $received] = payment_list($conn, $search, $methodId, $from, $to, $customer, PER_PAGE, page_offset($page));

// EVERY method, retired ones included: the filter is how you find the payments
// taken by a channel the business has since stopped using, which is exactly
// when you go looking for them.
$allMethods = payment_method_list($conn);

// The invoice this screen was opened to settle (…/payments/add?invoice=7 from
// the Receive payment button). Checked, not trusted: an id for an invoice that
// is gone or already settled simply opens the modal on nothing in particular.
$preselect = (int) input('invoice', 0, 'GET');
if ($preselect) {
    $target = invoice_find($conn, $preselect);
    if (!$target || invoice_balance($target) <= 0) $preselect = 0;
}

// Only invoices that still owe something. A receipt being corrected carries its
// own invoice with it — see invoice_payable_options() and the data-invoice_*
// attributes on the edit buttons below.
$canWrite = can('payments.create') || can('payments.update');
$invoices = $canWrite ? invoice_payable_options($conn) : [];
// Active methods only. A receipt taken on a since-retired one carries it in its
// own data-method_name — see payment_method_options().
$methods  = $canWrite ? payment_method_options($conn) : [];

$page_title   = 'Payments';
$active_menu  = 'payments';
$page_scripts = [asset('js/payments.js')];
require_once __DIR__ . '/../includes/layout/header.php';
?>

<!-- Toolbar -->
<div class="card mb-5">
    <div class="card-pad flex flex-col sm:flex-row sm:items-center gap-3">
        <form method="get" class="flex flex-1 flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[12rem] max-w-xs">
                <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
                <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search receipt, invoice, customer, reference…" class="form-input pl-9">
            </div>
            <select name="method" class="form-select w-40" data-autosubmit>
                <option value="">All methods</option>
                <?php foreach ($allMethods as $m): ?>
                    <option value="<?= (int)$m['id'] ?>" <?= $methodId === (int)$m['id'] ? 'selected' : '' ?>>
                        <?= e($m['name']) ?><?= $m['status'] === 'inactive' ? ' (retired)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="from" value="<?= e($from) ?>" class="form-input w-40" data-datepicker
                   autocomplete="off" placeholder="From" aria-label="From date" title="From date">
            <input type="text" name="to" value="<?= e($to) ?>" class="form-input w-40" data-datepicker
                   autocomplete="off" placeholder="To" aria-label="To date" title="To date">
            <?php if ($customer): ?>
                <input type="hidden" name="customer" value="<?= (int)$customer ?>">
            <?php endif; ?>
            <button class="btn btn-secondary py-3">Filter</button>
            <?php if ($search || $methodId || $from || $to || $customer): ?>
                <a href="<?= url('payments') ?>" class="btn btn-ghost btn-sm">Clear</a>
            <?php endif; ?>
        </form>

        <?php if (can('payments.create')): ?>
            <button class="btn btn-primary ml-auto whitespace-nowrap js-add-payment" data-modal="paymentModal">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Record payment
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Money for the whole filtered set, not just the page on screen. Gated on the
     same permission as the dashboard figures, exactly as the invoice list is. -->
<?php if (can('dashboard.view_financials')):
    // The dashboard's card component (includes/layout/statCards.php).
    $filtered = ($from || $to || $methodId || $search || $customer) ? ' (filtered)' : '';
    $stat_cards = [
        ['label' => 'Received' . $filtered, 'value' => money($received),
         'icon' => 'revenue', 'tone' => 'emerald'],
        ['label' => 'Receipts',            'value' => number_format($total),
         'icon' => 'receipt', 'tone' => 'violet'],
    ];
    // Two cards, so two columns all the way up — a three-column grid would leave
    // a hole where the third card used to be.
    $stat_cols = 'sm:grid-cols-2';
    ?>
    <div class="mb-5">
        <?php require __DIR__ . '/../includes/layout/statCards.php'; ?>
    </div>
<?php endif; ?>

<!-- Table -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Receipts</h3>
        <span class="badge badge-muted ml-2"><?= number_format($total) ?></span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Receipt</th><th>Date</th><th>Customer</th><th>Invoice</th>
                    <th>Method</th><th>Reference</th>
                    <th class="text-right">Amount</th><th class="text-center align-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($rows): foreach ($rows as $p): ?>
                <tr>
                    <td class="font-medium whitespace-nowrap">
                        <a href="<?= url('payments', 'view', (int)$p['id']) ?>" class="text-brand-700 hover:underline"><?= e($p['receipt_no']) ?: 'Receipt #' . (int)$p['id'] ?></a>
                    </td>
                    <td class="whitespace-nowrap"><?= e(fdate($p['payment_date'])) ?></td>
                    <td>
                        <div class="text-brand-900"><?= e($p['customer_name']) ?></div>
                        <?php if ($p['customer_company']): ?><div class="text-xs text-muted"><?= e($p['customer_company']) ?></div><?php endif; ?>
                    </td>
                    <td>
                        <?php if (can('invoices.view')): ?>
                            <a href="<?= url('invoices', 'view', (int)$p['invoice_id']) ?>" class="text-brand-700 hover:underline"><?= e($p['invoice_no']) ?></a>
                        <?php else: ?>
                            <?= e($p['invoice_no']) ?>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge badge-muted"><?= e($p['method_name']) ?></span></td>
                    <td class="text-sm"><?= e($p['reference']) ?: '<span class="text-muted">—</span>' ?></td>
                    <td class="text-right whitespace-nowrap font-medium"><?= e(money($p['amount'])) ?></td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <a href="<?= url('payments', 'view', (int)$p['id']) ?>" class="btn btn-ghost btn-icon" title="View">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </a>
                            <?php if (can('payments.print') && $p['receipt_no']): ?>
                            <a href="<?= url('payments', 'pdf', (int)$p['id']) ?>" class="btn btn-ghost btn-icon" title="Open receipt PDF" target="_blank" rel="noopener">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </a>
                            <?php endif; ?>
                            <?php if (can('payments.update')): ?>
                            <?php // This receipt's own invoice, which the picker does not
                                  // carry once it is settled. payments.js adds it back as a
                                  // single option while this payment is open for editing.
                                  // The balance is the invoice's, NOT counting this payment —
                                  // allowance() adds its own amount back on top. ?>
                            <button class="btn btn-ghost btn-icon js-edit-payment" title="Edit"
                                data-modal="paymentModal"
                                data-id="<?= (int)$p['id'] ?>"
                                data-receipt_no="<?= e($p['receipt_no']) ?>"
                                data-invoice_id="<?= (int)$p['invoice_id'] ?>"
                                data-invoice_no="<?= e($p['invoice_no']) ?>"
                                data-invoice_label="<?= e($p['invoice_no'] . ' — ' . $p['customer_name']) ?>"
                                data-invoice_balance="<?= e(number_format(max(0, (float)$p['invoice_total'] - (float)$p['invoice_paid']), 2, '.', '')) ?>"
                                data-payment_date="<?= e($p['payment_date']) ?>"
                                data-amount="<?= e($p['amount']) ?>"
                                data-method_id="<?= (int)$p['method_id'] ?>"
                                data-method_name="<?= e($p['method_name']) ?>"
                                data-reference="<?= e($p['reference']) ?>"
                                data-notes="<?= e($p['notes']) ?>">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            </button>
                            <?php endif; ?>
                            <?php // Deleting a payment IS reversing it: the money goes back on
                                  // the invoice's balance and its status follows. Worded that
                                  // way on the confirm so nobody expects a tidy-up. ?>
                            <?php if (can('payments.delete')): ?>
                            <form action="<?= BASE_URL ?>/includes/payment.php" method="post" class="inline" data-ajax>
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                <button class="btn btn-ghost btn-icon text-red-600" title="Reverse"
                                        data-confirm-title="Reverse <?= e($p['receipt_no'] ?: 'this payment') ?>?"
                                        data-confirm="<?= e(money($p['amount'])) ?> goes back onto <?= e($p['invoice_no']) ?>'s balance and the receipt is removed. This cannot be undone."
                                        data-confirm-ok="Reverse payment">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M1 7h22M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3"/></svg>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; else: ?>
                <tr><td colspan="8">
                    <div class="empty">
                        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                        <p class="mb-3">No payments found<?= $search ? ' for “' . e($search) . '”' : '' ?>.</p>
                        <?php if (can('payments.create')): ?>
                            <?php if ($invoices): ?>
                                <button class="btn btn-primary btn-sm js-add-payment" data-modal="paymentModal">Record a payment</button>
                            <?php elseif (can('invoices.view')): ?>
                                <p class="text-xs">Nothing is outstanding — every invoice is settled. <a href="<?= url('invoices') ?>" class="text-brand-700 hover:underline">Raise an invoice</a> first.</p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php $pg = ['total' => $total, 'page' => $page, 'label' => 'receipts'];
          require __DIR__ . '/../includes/layout/pagination.php'; ?>
</div>

<?php if ($canWrite) require __DIR__ . '/paymentForm.php'; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
