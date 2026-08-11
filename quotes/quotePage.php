<?php
/**
 * Quotes — list page (the module landing page).
 * Toolbar (search + status filter + date range + New) and the quotations table.
 * Unlike Customers and Items there is no modal here: add/edit is a full page
 * (quoteForm.php) because a quotation carries many line items.
 */
require_once __DIR__ . '/../includes/quote.php';

$search = input('q', '', 'GET');
$status = input('status', '', 'GET');
// The date filters are Pikaday text inputs, so anything typeable can arrive —
// normalise to Y-m-d and drop what isn't a date before it reaches the query.
$from   = iso_date(input('from', '', 'GET')) ?? '';
$to     = iso_date(input('to', '', 'GET')) ?? '';

$page = page_number();
[$rows, $total] = quote_list($conn, $search, $status, $from, $to, PER_PAGE, page_offset($page));

$page_title  = 'Quotes';
$active_menu = 'quotes';
require_once __DIR__ . '/../includes/layout/header.php';
?>

<!-- Toolbar -->
<div class="card mb-5">
    <div class="card-pad flex flex-col sm:flex-row sm:items-center gap-3">
        <form method="get" class="flex flex-1 flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[12rem] max-w-xs">
                <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
                <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search quote no. or customer…" class="form-input pl-9">
            </div>
            <select name="status" class="form-select w-36" data-autosubmit>
                <option value="">All statuses</option>
                <?php foreach (array_keys(quote_statuses()) as $s): ?>
                    <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="from" value="<?= e($from) ?>" class="form-input w-40" data-datepicker
                   autocomplete="off" placeholder="From" aria-label="From date" title="From date">
            <input type="text" name="to" value="<?= e($to) ?>" class="form-input w-40" data-datepicker
                   autocomplete="off" placeholder="To" aria-label="To date" title="To date">
            <button class="btn btn-secondary py-3">Filter</button>
            <?php if ($search || $status || $from || $to): ?>
                <a href="<?= url('quotes') ?>" class="btn btn-ghost btn-sm">Clear</a>
            <?php endif; ?>
        </form>

        <?php if (can('quotes.create')): ?>
            <a href="<?= url('quotes', 'add') ?>" class="btn btn-primary ml-auto whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                New quotation
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Table -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">All quotations</h3>
        <span class="badge badge-muted ml-2"><?= number_format($total) ?></span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Quote no.</th><th>Customer</th><th>Date</th><th>Valid until</th>
                    <th class="text-right">Total</th><th>Status</th><th class="text-center align-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($rows): foreach ($rows as $q): ?>
                <tr>
                    <td>
                        <a href="<?= url('quotes', 'view', (int)$q['id']) ?>" class="font-medium text-brand-700 hover:underline"><?= e($q['quote_no']) ?></a>
                    </td>
                    <td>
                        <div class="text-brand-900"><?= e($q['customer_name']) ?></div>
                        <?php if ($q['customer_company']): ?><div class="text-xs text-muted"><?= e($q['customer_company']) ?></div><?php endif; ?>
                    </td>
                    <td class="whitespace-nowrap"><?= e(fdate($q['quote_date'])) ?></td>
                    <td class="whitespace-nowrap"><?= e(fdate($q['valid_until'])) ?></td>
                    <td class=" whitespace-nowrap font-medium"><?= e(money($q['total'])) ?></td>
                    <td><?= status_badge($q['status']) ?></td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <a href="<?= url('quotes', 'view', (int)$q['id']) ?>" class="btn btn-ghost btn-icon" title="View">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </a>
                            <?php // The PDF is the printable document: it opens in the
                                  // browser's own viewer, which prints and saves it. ?>
                            <?php if (can('quotes.print')): ?>
                            <a href="<?= url('quotes', 'pdf', (int)$q['id']) ?>" class="btn btn-ghost btn-icon" title="Open PDF" target="_blank" rel="noopener">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </a>
                            <?php endif; ?>
                            <?php // Status alone, without the invoice lookup a row at a
                                  // time — quoteShow.php and the action router do the
                                  // authoritative check. See quote_lock(). ?>
                            <?php if (can('quotes.update') && quote_lock($q)['editable']): ?>
                            <a href="<?= url('quotes', 'edit', (int)$q['id']) ?>" class="btn btn-ghost btn-icon" title="Edit">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            </a>
                            <?php endif; ?>
                            <?php // A converted quotation has an invoice pointing at it and
                                  // is not deletable — the backend refuses it too. ?>
                            <?php if (can('quotes.delete') && quote_lock($q)['deletable']): ?>
                            <form action="<?= BASE_URL ?>/includes/quote.php" method="post" class="inline" data-ajax>
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$q['id'] ?>">
                                <button class="btn btn-ghost btn-icon text-red-600" title="Delete"
                                        data-confirm-title="Delete <?= e($q['quote_no']) ?>?"
                                        data-confirm="This cannot be undone. The quotation and all of its line items are removed."
                                        data-confirm-ok="Delete quotation">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M1 7h22M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3"/></svg>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; else: ?>
                <tr><td colspan="7">
                    <div class="empty">
                        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <p class="mb-3">No quotations found<?= $search ? ' for “' . e($search) . '”' : '' ?>.</p>
                        <?php if (can('quotes.create')): ?>
                            <a href="<?= url('quotes', 'add') ?>" class="btn btn-primary btn-sm">Create your first quotation</a>
                        <?php endif; ?>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php $pg = ['total' => $total, 'page' => $page, 'label' => 'quotations'];
          require __DIR__ . '/../includes/layout/pagination.php'; ?>
</div>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
