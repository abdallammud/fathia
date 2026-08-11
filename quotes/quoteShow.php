<?php
/**
 * Quotation — detail view.
 * The quotation as it stands, plus the actions available on it: edit, print,
 * the status transitions allowed out of its current state (quote_statuses()),
 * and delete. Every action is wrapped in can() and re-checked by guard() in
 * includes/quote.php.
 */
require_once __DIR__ . '/../includes/quote.php';
// invoice_for_quote() — has this quotation already been invoiced?
require_once __DIR__ . '/../includes/invoice.php';

$id    = (int) input('id', 0, 'GET');
$quote = $id ? quote_find($conn, $id) : null;

if (!$quote) {
    set_flash('error', 'Quotation not found.');
    redirect(url('quotes'));
}

$lines = quote_items($conn, (int) $quote['id']);
$next  = quote_statuses()[$quote['status']] ?? [];

// The invoice raised from this quotation, if there is one. Its existence — not
// the quotation's status — is what decides whether Convert is still offered, so
// a status moved by hand can never produce a second invoice for the same work.
$invoice = invoice_for_quote($conn, $id);

// What is still allowed on this quotation — editing, deleting, and why not.
// The same call the form page and the action router make.
$lock = quote_lock($quote, $invoice);

// Converting is offered once the customer has said yes. A draft or a declined
// quotation is not something to invoice, and the backend agrees.
$canConvert = !$invoice && can('quotes.convert') && $quote['status'] === 'accepted';

// A quotation with an invoice against it is frozen outright — the status
// buttons come off the screen, not just the Edit button.
$next = $invoice ? [] : $next;

// How each onward status is phrased on its button. 'sent' reads differently
// depending on where it is coming FROM: out of an accepted quotation it is not
// "mark as sent", it is taking the acceptance back, which is what unlocks the
// document for editing. Saying so on the button is the point.
$reopening = $quote['status'] === 'accepted';
$verbs = ['draft' => 'Back to draft', 'accepted' => 'Mark accepted', 'declined' => 'Mark declined',
          'sent'  => $reopening ? 'Reopen' : 'Mark as sent'];

$page_title  = $quote['quote_no'];
$active_menu = 'quotes';
require_once __DIR__ . '/../includes/layout/header.php';
?>

<nav class="text-sm text-muted mb-4">
    <a href="<?= url('quotes') ?>" class="hover:text-brand-700">Quotes</a>
    <span class="mx-1">/</span>
    <span class="text-brand-800"><?= e($quote['quote_no']) ?></span>
</nav>

<!-- Action bar -->
<div class="card mb-5">
    <div class="card-pad flex flex-wrap items-center gap-2">
        <div class="mr-auto flex items-center gap-3">
            <h2 class="text-lg font-semibold text-brand-800"><?= e($quote['quote_no']) ?></h2>
            <?= status_badge($quote['status']) ?>
        </div>

        <?php /* Built by TCPDF in quotePdf.php — the file that reaches the
                 customer is identical whatever they open it on. It opens in the
                 browser's PDF viewer, which is where printing and saving now
                 happen; the app has no print view of its own. */ ?>
        <?php if (can('quotes.print')): ?>
            <a href="<?= url('quotes', 'pdf', (int)$quote['id']) ?>" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Open PDF
            </a>
        <?php endif; ?>

        <?php if (can('quotes.update') && $lock['editable']): ?>
            <a href="<?= url('quotes', 'edit', (int)$quote['id']) ?>" class="btn btn-secondary btn-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                Edit
            </a>
        <?php endif; ?>

        <?php if ($canConvert): ?>
            <form action="<?= BASE_URL ?>/includes/invoice.php" method="post" class="inline" data-ajax>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="convert">
                <input type="hidden" name="quote_id" value="<?= (int)$quote['id'] ?>">
                <button class="btn btn-primary btn-sm"
                        data-confirm-title="Invoice <?= e($quote['quote_no']) ?>?"
                        data-confirm="An invoice is raised for <?= e(money($quote['total'])) ?> with these exact lines and figures. This quotation is then closed and can no longer be edited."
                        data-confirm-ok="Create invoice"
                        data-confirm-style="primary"
                        data-confirm-icon="question">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 14l2 2 4-4m1 8H8a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Convert to invoice
                </button>
            </form>
        <?php endif; ?>

        <?php if ($invoice && can('invoices.view')): ?>
            <a href="<?= url('invoices', 'view', (int)$invoice['id']) ?>" class="btn btn-secondary btn-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 14l2 2 4-4m1 8H8a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <?= e($invoice['invoice_no']) ?>
            </a>
        <?php endif; ?>

        <?php if (can('quotes.change_status')): foreach ($next as $to): ?>
            <?php // Reopening is the one status move that hands editing back, so
                  // it is the one that asks first — everything else is a plain
                  // click. See quote_statuses() and quote_lock(). ?>
            <?php $isReopen = $reopening && $to === 'sent'; ?>
            <form action="<?= BASE_URL ?>/includes/quote.php" method="post" class="inline" data-ajax>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_status">
                <input type="hidden" name="id" value="<?= (int)$quote['id'] ?>">
                <input type="hidden" name="status" value="<?= e($to) ?>">
                <button class="btn <?= $to === 'accepted' ? 'btn-primary' : 'btn-secondary' ?> btn-sm"
                        <?php if ($isReopen): ?>
                        data-confirm-title="Reopen <?= e($quote['quote_no']) ?>?"
                        data-confirm="This withdraws the customer's acceptance and puts the quotation back to sent, so its figures can be edited again. It cannot be converted to an invoice until it is accepted a second time."
                        data-confirm-ok="Reopen quotation"
                        data-confirm-icon="warning"
                        <?php endif; ?>>
                    <?= e($verbs[$to] ?? ('Mark ' . $to)) ?>
                </button>
            </form>
        <?php endforeach; endif; ?>

        <?php if (can('quotes.delete') && $lock['deletable']): ?>
            <form action="<?= BASE_URL ?>/includes/quote.php" method="post" class="inline" data-ajax>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$quote['id'] ?>">
                <button class="btn btn-ghost btn-sm text-red-600"
                        data-confirm-title="Delete <?= e($quote['quote_no']) ?>?"
                        data-confirm="This cannot be undone. The quotation and all of its line items are removed."
                        data-confirm-ok="Delete quotation">Delete</button>
            </form>
        <?php endif; ?>
    </div>

    <?php // The status badge and the invoice button beside it already say where
          // this quotation stands; the paragraph that used to explain why Edit
          // is missing has come off, along with the rest of the app's running
          // commentary. ?>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <!-- Customer & dates -->
    <div class="card card-pad">
        <h3 class="card-title mb-3">Quoted to</h3>
        <p class="font-medium text-brand-900"><?= e($quote['customer_name']) ?></p>
        <?php if ($quote['customer_company']): ?><p class="text-sm text-muted"><?= e($quote['customer_company']) ?></p><?php endif; ?>

        <dl class="space-y-3 text-sm mt-4">
            <div class="flex gap-3"><dt class="w-24 text-muted shrink-0">Phone</dt><dd class="text-brand-900"><?= e($quote['customer_phone']) ?: '—' ?></dd></div>
            <div class="flex gap-3"><dt class="w-24 text-muted shrink-0">Email</dt><dd class="text-brand-900 break-all"><?= e($quote['customer_email']) ?: '—' ?></dd></div>
            <div class="flex gap-3"><dt class="w-24 text-muted shrink-0">Address</dt><dd class="text-brand-900"><?= e(trim($quote['customer_address'] . ' ' . $quote['customer_city'])) ?: '—' ?></dd></div>
            <div class="flex gap-3 pt-3 border-t border-brand-100"><dt class="w-24 text-muted shrink-0">Date</dt><dd class="text-brand-900"><?= e(fdate($quote['quote_date'])) ?></dd></div>
            <div class="flex gap-3"><dt class="w-24 text-muted shrink-0">Valid until</dt><dd class="text-brand-900"><?= e(fdate($quote['valid_until'])) ?></dd></div>
        </dl>

        <a href="<?= url('customers', 'view', (int)$quote['customer_id']) ?>" class="btn btn-secondary btn-sm w-full mt-5 justify-center">View customer</a>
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
                    <div class="flex justify-between"><span class="text-muted">Subtotal</span><span class="text-brand-900"><?= e(money($quote['subtotal'])) ?></span></div>
                    <?php if ((float)$quote['discount'] > 0): ?>
                        <div class="flex justify-between"><span class="text-muted">Discount</span><span class="text-brand-900">− <?= e(money($quote['discount'])) ?></span></div>
                    <?php endif; ?>
                    <div class="flex justify-between"><span class="text-muted">Tax (<?= e(setting($conn, 'tax_label', 'VAT')) ?> <?= e(rtrim(rtrim(number_format((float)$quote['tax_rate'], 2), '0'), '.')) ?>%)</span><span class="text-brand-900"><?= e(money($quote['tax_amount'])) ?></span></div>
                    <div class="flex justify-between pt-2 border-t border-brand-100">
                        <span class="font-semibold text-brand-800">Total</span>
                        <span class="text-lg font-semibold text-brand-700"><?= e(money($quote['total'])) ?></span>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($quote['notes']): ?>
            <div class="card">
                <div class="card-header"><h3 class="card-title">Notes</h3></div>
                <div class="card-pad text-sm text-brand-800"><?= nl2br(e($quote['notes'])) ?></div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
