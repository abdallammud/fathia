<?php
/**
 * Invoices — list page (the module landing page).
 * Toolbar (search + status filter + date range + New), a money strip for the
 * filtered set, and the invoices table. Add/edit is a full page
 * (invoiceForm.php), not a modal, because an invoice carries many line items.
 *
 * The status filter offers one option that is not a column: Overdue. It is a
 * view of an unpaid invoice past its due date — see invoice_is_overdue().
 */
require_once __DIR__ . '/../includes/invoice.php';

$search = input('q', '', 'GET');
$status = input('status', '', 'GET');
// The date filters are Pikaday text inputs, so anything typeable can arrive —
// normalise to Y-m-d and drop what isn't a date before it reaches the query.
$from   = iso_date(input('from', '', 'GET')) ?? '';
$to     = iso_date(input('to', '', 'GET')) ?? '';

$page = page_number();
[$rows, $total, $sums] = invoice_list($conn, $search, $status, $from, $to, PER_PAGE, page_offset($page));

$page_title  = 'Invoices';
$active_menu = 'invoices';
require_once __DIR__ . '/../includes/layout/header.php';
?>

<!-- Toolbar -->
<div class="card mb-5">
    <div class="card-pad flex flex-col sm:flex-row sm:items-center gap-3">
        <form method="get" class="flex flex-1 flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[12rem] max-w-xs">
                <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
                <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search invoice no. or customer…" class="form-input pl-9">
            </div>
            <select name="status" class="form-select w-36" data-autosubmit>
                <option value="">All statuses</option>
                <option value="unpaid"  <?= $status === 'unpaid'  ? 'selected' : '' ?>>Unpaid</option>
                <option value="partial" <?= $status === 'partial' ? 'selected' : '' ?>>Partial</option>
                <option value="paid"    <?= $status === 'paid'    ? 'selected' : '' ?>>Paid</option>
                <option value="overdue" <?= $status === 'overdue' ? 'selected' : '' ?>>Overdue</option>
            </select>
            <input type="text" name="from" value="<?= e($from) ?>" class="form-input w-40" data-datepicker
                   autocomplete="off" placeholder="From" aria-label="From date" title="From date">
            <input type="text" name="to" value="<?= e($to) ?>" class="form-input w-40" data-datepicker
                   autocomplete="off" placeholder="To" aria-label="To date" title="To date">
            <button class="btn btn-secondary py-3">Filter</button>
            <?php if ($search || $status || $from || $to): ?>
                <a href="<?= url('invoices') ?>" class="btn btn-ghost btn-sm">Clear</a>
            <?php endif; ?>
        </form>

        <?php if (can('invoices.create')): ?>
            <a href="<?= url('invoices', 'add') ?>" class="btn btn-primary ml-auto whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                New invoice
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Money for the whole filtered set, not just the page on screen. Gated on the
     same permission as the dashboard figures: someone may be allowed to work an
     invoice list without being shown what the business is owed in total. -->
<?php if (can('dashboard.view_financials')):
    // Same component as the dashboard (includes/layout/statCards.php), so a
    // figure quoted on both screens looks the same on both.
    $filtered = ($search || $status || $from || $to) ? ' (filtered)' : '';
    $stat_cards = [
        ['label' => 'Invoiced' . $filtered,    'value' => money($sums['invoiced']),
         'icon' => 'invoice', 'tone' => 'violet',
         'note' => number_format($total) . ' invoice' . ($total === 1 ? '' : 's')],
        ['label' => 'Received',                'value' => money($sums['paid']),
         'icon' => 'revenue', 'tone' => 'emerald'],
        ['label' => 'Outstanding',             'value' => money($sums['outstanding']),
         'icon' => 'outstanding', 'tone' => 'amber'],
    ];
    $stat_cols = 'sm:grid-cols-2 xl:grid-cols-3';
    ?>
    <div class="mb-5">
        <?php require __DIR__ . '/../includes/layout/statCards.php'; ?>
    </div>
<?php endif; ?>

<!-- Table -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">All invoices</h3>
        <span class="badge badge-muted ml-2"><?= number_format($total) ?></span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Invoice no.</th><th>Customer</th><th>Date</th><th>Due</th>
                    <th class="text-right">Total</th><th class="text-right">Balance</th>
                    <th>Status</th><th class="text-center align-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($rows): foreach ($rows as $inv): $balance = invoice_balance($inv); ?>
                <tr>
                    <td>
                        <a href="<?= url('invoices', 'view', (int)$inv['id']) ?>" class="font-medium text-brand-700 hover:underline"><?= e($inv['invoice_no']) ?></a>
                        <?php if ($inv['quotation_id']): ?>
                            <div class="text-xs text-muted">From a quotation</div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="text-brand-900"><?= e($inv['customer_name']) ?></div>
                        <?php if ($inv['customer_company']): ?><div class="text-xs text-muted"><?= e($inv['customer_company']) ?></div><?php endif; ?>
                    </td>
                    <td class="whitespace-nowrap"><?= e(fdate($inv['invoice_date'])) ?></td>
                    <td class="whitespace-nowrap <?= invoice_is_overdue($inv) ? 'text-red-600 font-medium' : '' ?>"><?= e(fdate($inv['due_date'])) ?></td>
                    <td class="text-right whitespace-nowrap font-medium"><?= e(money($inv['total'])) ?></td>
                    <td class="text-right whitespace-nowrap"><?= $balance > 0 ? e(money($balance)) : '<span class="text-muted">—</span>' ?></td>
                    <td><?= invoice_badge($inv) ?></td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <a href="<?= url('invoices', 'view', (int)$inv['id']) ?>" class="btn btn-ghost btn-icon" title="View">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </a>
                            <?php // The PDF is the printable document: it opens in the
                                  // browser's own viewer, which prints and saves it. ?>
                            <?php if (can('invoices.print')): ?>
                            <a href="<?= url('invoices', 'pdf', (int)$inv['id']) ?>" class="btn btn-ghost btn-icon" title="Open PDF" target="_blank" rel="noopener">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </a>
                            <?php endif; ?>
                            <?php // Paid in full means sealed; part-paid still opens, but
                                  // onto the due-date-and-notes form. See invoice_lock(). ?>
                            <?php $lock = invoice_lock($inv); ?>
                            <?php if (can('invoices.update') && $lock['editable']): ?>
                            <a href="<?= url('invoices', 'edit', (int)$inv['id']) ?>" class="btn btn-ghost btn-icon" title="<?= $lock['restricted'] ? 'Edit due date &amp; notes' : 'Edit' ?>">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            </a>
                            <?php endif; ?>
                            <?php // An invoice with money against it is not deletable — the
                                  // backend refuses it too; the button simply does not appear. ?>
                            <?php if (can('invoices.delete') && $lock['deletable']): ?>
                            <form action="<?= BASE_URL ?>/includes/invoice.php" method="post" class="inline" data-ajax>
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$inv['id'] ?>">
                                <button class="btn btn-ghost btn-icon text-red-600" title="Delete"
                                        data-confirm-title="Delete <?= e($inv['invoice_no']) ?>?"
                                        data-confirm="This cannot be undone. The invoice and all of its line items are removed<?= $inv['quotation_id'] ? ', and the quotation it came from is opened again' : '' ?>."
                                        data-confirm-ok="Delete invoice">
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
                        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 14l2 2 4-4m1 8H8a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <p class="mb-3">No invoices found<?= $search ? ' for “' . e($search) . '”' : '' ?>.</p>
                        <?php if (can('invoices.create')): ?>
                            <a href="<?= url('invoices', 'add') ?>" class="btn btn-primary btn-sm">Raise your first invoice</a>
                        <?php endif; ?>
                        <?php if (can('quotes.view') && can('quotes.convert')): ?>
                            <p class="text-xs mt-3">Or convert an accepted <a href="<?= url('quotes') ?>" class="text-brand-700 hover:underline">quotation</a> into one.</p>
                        <?php endif; ?>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php $pg = ['total' => $total, 'page' => $page, 'label' => 'invoices'];
          require __DIR__ . '/../includes/layout/pagination.php'; ?>
</div>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
