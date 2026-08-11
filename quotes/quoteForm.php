<?php
/**
 * Quotation — create / edit.
 * ---------------------------------------------------------------------------
 * A full page rather than a modal: a quotation carries an unbounded list of
 * line items. Reached at /quotes/add and /quotes/edit/{id} ('quotes' is listed
 * in form_page_modules()).
 *
 * Rows are posted as lines[IDX][item_id|description|quantity|unit_price]. The
 * running figures below the table are a convenience only — includes/quote.php
 * recomputes every total from the posted lines before saving.
 */
require_once __DIR__ . '/../includes/quote.php';
require_once __DIR__ . '/../includes/item.php';

$id    = (int) input('id', 0, 'GET');
$quote = $id ? quote_find($conn, $id) : null;

if ($id && !$quote) {
    set_flash('error', 'Quotation not found.');
    redirect(url('quotes'));
}
if ($quote) {
    require_permission('quotes.update');
    // Only a draft or a sent quotation is editable — quote_lock() holds the
    // whole rule, and includes/quote.php re-checks it on the POST. Sending the
    // reason back with the redirect is what stops this reading as a dead link.
    $lock = quote_lock($quote, invoice_for_quote($conn, $id));
    if (!$lock['editable']) {
        set_flash('error', $lock['reason']);
        redirect(url('quotes', 'view', $id));
    }
} else {
    require_permission('quotes.create');
}

$lines     = $quote ? quote_items($conn, (int) $quote['id']) : [];
$customers = customer_options($conn);
// NOT $items: includes/layout/sidebar.php reuses the globals $items/$item for
// the nav, and header.php pulls it in below — the catalogue would be clobbered.
$catalogue = item_options($conn);

// Drives the + beside each line's item picker — see the item cell below.
$canAddItem = can('items.create');

// A new quotation starts on today's date at the configured tax rate, valid for
// the configured number of days, carrying the standard terms. All three come
// from Settings; an existing quotation keeps whatever it was saved with, so
// changing a setting never rewrites a document already issued.
$taxRate = $quote ? $quote['tax_rate'] : (float) setting($conn, 'tax_rate', 0);

$validDays   = (int) setting($conn, 'quote_validity_days', 0);
$validUntil  = $quote
    ? (string) ($quote['valid_until'] ?? '')
    : ($validDays > 0 ? date('Y-m-d', strtotime('+' . $validDays . ' days')) : '');
$defaultNotes = $quote ? (string) ($quote['notes'] ?? '') : (string) setting($conn, 'quote_terms', '');

// True when the discount was set on the document rather than spread across the
// lines. assets/js/document.js needs it to know which of the two is in charge:
// without it, clearing the line discounts back to zero would leave their old
// sum sitting in the document figure.
$docDiscountSet = $quote
    && (float) ($quote['discount'] ?? 0) > 0
    && array_sum(array_map(fn($l) => (float) ($l['discount'] ?? 0), $lines)) <= 0;

$page_title   = $quote ? 'Edit ' . $quote['quote_no'] : 'New quotation';
$active_menu  = 'quotes';
$page_scripts = [asset('js/document.js')];
require_once __DIR__ . '/../includes/layout/header.php';
?>

<nav class="text-sm text-muted mb-4">
    <a href="<?= url('quotes') ?>" class="hover:text-brand-700">Quotes</a>
    <span class="mx-1">/</span>
    <span class="text-brand-800"><?= e($quote ? $quote['quote_no'] : 'New quotation') ?></span>
</nav>

<?php if (!$customers): ?>
    <!-- js-no-customers: document.js removes this the moment one is added from
         the picker's + button, so the warning cannot outlive the problem. -->
    <div class="flash flash-warning mb-5 js-no-customers">
        <span>You need at least one active customer before you can raise a quotation.
            <?php if (can('customers.create')): ?>
                Use the <strong>+</strong> beside the customer field to add one.
            <?php else: ?>
                <a href="<?= url('customers', 'add') ?>" class="underline font-medium">Add a customer</a>.
            <?php endif; ?></span>
    </div>
<?php endif; ?>

<!-- The data-* attributes are what assets/js/document.js reads to mirror
     quote_totals() live: see the header comment in that file. -->
<form id="documentForm" action="<?= BASE_URL ?>/includes/quote.php" method="post" data-ajax
      data-currency="<?= e(app_currency()) ?>"
      data-tax-rate="<?= e(number_format(round((float) $taxRate, 2), 2, '.', '')) ?>"
      data-next-index="<?= count($lines) ?>"
      data-doc-discount="<?= $docDiscountSet ? '1' : '0' ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $quote ? 'update' : 'create' ?>">
    <input type="hidden" name="id" value="<?= $quote ? (int)$quote['id'] : '' ?>">

    <!-- Details -->
    <div class="card mb-5">
        <div class="card-header">
            <h3 class="card-title">Details</h3>
            <?php if ($quote): ?>
                <span class="badge badge-muted ml-2"><?= e($quote['quote_no']) ?></span>
                <span class="ml-2"><?= status_badge($quote['status']) ?></span>
            <?php endif; ?>
        </div>
        <div class="card-pad grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="form-group mb-0 sm:col-span-1">
                <label class="form-label" for="qf_customer">Customer <span class="text-red-500">*</span></label>
                <!-- The + raises the customer modal without leaving the page;
                     the new customer lands in this picker already chosen. See
                     initCustomerQuickAdd() in assets/js/document.js. -->
                <div class="flex items-start gap-2">
                    <div class="flex-1 min-w-0">
                        <select id="qf_customer" name="customer_id" class="form-select" required
                                data-search data-search-placeholder="Search customers…">
                            <option value="">Choose a customer…</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= (int)$c['id'] ?>" <?= $quote && (int)$quote['customer_id'] === (int)$c['id'] ? 'selected' : '' ?>>
                                    <?= e($c['name']) ?><?= $c['company'] ? ' — ' . e($c['company']) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if (can('customers.create')): ?>
                        <button type="button" class="btn btn-secondary btn-icon js-add-customer shrink-0"
                                title="Add a new customer" aria-label="Add a new customer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="form-group mb-0">
                <label class="form-label" for="qf_date">Quotation date <span class="text-red-500">*</span></label>
                <input id="qf_date" name="quote_date" type="text" class="form-input" required
                       data-datepicker autocomplete="off" placeholder="YYYY-MM-DD"
                       value="<?= e($quote['quote_date'] ?? date('Y-m-d')) ?>">
            </div>
            <div class="form-group mb-0">
                <label class="form-label" for="qf_valid">Valid until</label>
                <input id="qf_valid" name="valid_until" type="text" class="form-input"
                       data-datepicker autocomplete="off" placeholder="YYYY-MM-DD"
                       value="<?= e($validUntil) ?>">
            </div>
        </div>
    </div>

    <!-- Line items -->
    <div class="card mb-5">
        <div class="card-header">
            <h3 class="card-title">Line items</h3>
            <button type="button" class="btn btn-secondary btn-sm ml-auto" id="btnAddLine">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add line
            </button>
        </div>
        <div class="table-wrap">
            <table class="table" id="lineTable">
                <thead>
                    <!-- Every column is sized so the browser distributes the row
                         proportionally. Item and Description share one width;
                         the money columns only need to fit a figure. -->
                    <tr>
                        <th class="w-56">Item</th>
                        <th class="w-56">Description</th>
                        <th class="w-32 text-right">Qty</th>
                        <th class="w-28 text-right">Unit price</th>
                        <th class="w-28 text-right">Discount</th>
                        <th class="w-28 text-right">Line total</th>
                        <th class="w-12"></th>
                    </tr>
                </thead>
                <tbody id="lineBody">
                <?php foreach ($lines as $n => $l): ?>
                    <tr class="js-line">
                        <!-- The + adds an item that isn't in the catalogue yet
                             and drops it into THIS line. See the item cell in
                             #lineTemplate and initItemQuickAdd() in document.js. -->
                        <td>
                            <div class="flex items-start gap-1.5">
                                <div class="flex-1 min-w-0">
                                    <select name="lines[<?= $n ?>][item_id]" class="form-select js-item"
                                            data-search data-search-placeholder="Search items…">
                                        <option value="">Custom line</option>
                                        <?php foreach ($catalogue as $it): ?>
                                            <option value="<?= (int)$it['id'] ?>"
                                                    data-desc="<?= e($it['name']) ?>"
                                                    data-price="<?= e($it['unit_price']) ?>"
                                                    data-unit="<?= e($it['unit']) ?>"
                                                    <?= (int)$l['item_id'] === (int)$it['id'] ? 'selected' : '' ?>>
                                                <?= e($it['name']) ?> (<?= e($it['unit']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <?php if ($canAddItem): ?>
                                    <button type="button" class="btn btn-secondary btn-icon js-add-item shrink-0"
                                            title="Add a new item" aria-label="Add a new item">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td><input name="lines[<?= $n ?>][description]" type="text" class="form-input js-desc" value="<?= e($l['description']) ?>" placeholder=""></td>
                        <!-- The unit is the catalogue item's, so it is a label
                             beside the field, not something typed per line. -->
                        <td>
                            <div class="flex items-center gap-1.5">
                                <input name="lines[<?= $n ?>][quantity]" type="number" step="0.01" min="0" class="form-input text-right js-qty" value="<?= e($l['quantity']) ?>">
                                <span class="js-unit text-xs text-muted whitespace-nowrap"><?= e($l['unit'] ?? '') ?></span>
                            </div>
                        </td>
                        <td><input name="lines[<?= $n ?>][unit_price]" type="number" step="0.01" min="0" class="form-input text-right js-price" value="<?= e($l['unit_price']) ?>"></td>
                        <td><input name="lines[<?= $n ?>][discount]" type="number" step="0.01" min="0" class="form-input text-right js-line-discount" value="<?= e($l['discount'] ?? '0.00') ?>"></td>
                        <td class="text-right whitespace-nowrap js-line-total"><?= e(money($l['line_total'])) ?></td>
                        <td>
                            <button type="button" class="btn btn-ghost btn-icon text-red-600 js-remove-line" title="Remove line">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-5">
        <!-- Notes -->
        <div class="card lg:col-span-2">
            <div class="card-header"><h3 class="card-title">Notes</h3></div>
            <div class="card-pad">
                <textarea name="notes" rows="5" class="form-textarea" placeholder="Terms, inclusions, payment conditions… shown on the printed quotation."><?= e($defaultNotes) ?></textarea>
            </div>
        </div>

        <!-- Totals -->
        <div class="card">
            <div class="card-header"><h3 class="card-title">Totals</h3></div>
            <div class="card-pad space-y-3 text-sm">
                <div class="flex items-center justify-between">
                    <span class="text-muted">Subtotal</span>
                    <span class="font-medium text-brand-900" id="sumSubtotal"><?= e(money($quote['subtotal'] ?? 0)) ?></span>
                </div>
                <!-- The discount is a figure, not a field. It mirrors the sum of
                     the line discounts; the pencil sets it directly instead,
                     which clears every line discount so the two can't disagree.
                     The real value rides in the hidden input. -->
                <div class="flex items-center justify-between">
                    <span class="text-muted">Discount</span>
                    <span class="flex items-center gap-2">
                        <button type="button" id="btnEditDiscount" class="btn btn-ghost btn-icon" title="Set discount" aria-label="Set discount">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        </button>
                        <span class="font-medium text-brand-900" id="sumDiscount">− <?= e(money($quote['discount'] ?? 0)) ?></span>
                    </span>
                    <input type="hidden" id="qf_discount" name="discount"
                           value="<?= e(number_format((float)($quote['discount'] ?? 0), 2, '.', '')) ?>">
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-muted">Tax (<?= e(setting($conn, 'tax_label', 'VAT')) ?> <?= e(rtrim(rtrim(number_format((float)$taxRate, 2), '0'), '.')) ?>%)</span>
                    <span class="font-medium text-brand-900" id="sumTax"><?= e(money($quote['tax_amount'] ?? 0)) ?></span>
                </div>
                <div class="flex items-center justify-between pt-3 border-t border-brand-100">
                    <span class="font-semibold text-brand-800">Total</span>
                    <span class="text-lg font-semibold text-brand-700" id="sumTotal"><?= e(money($quote['total'] ?? 0)) ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Actions sit at the right, Cancel then Save, so the primary action is the
         last thing under the cursor — same order as the modals' footers. -->
    <div class="flex items-center justify-end gap-3">
        <a href="<?= $quote ? url('quotes', 'view', (int)$quote['id']) : url('quotes') ?>" class="btn btn-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary"><?= $quote ? 'Save quotation' : 'Create quotation' ?></button>
    </div>
</form>

<!-- Row template for "Add line". __N__ is replaced with the next index. -->
<template id="lineTemplate">
    <tr class="js-line">
        <!-- document.js appends any item added from the + to this template's
             picker as well, so a row cloned afterwards carries it too. -->
        <td>
            <div class="flex items-start gap-1.5">
                <div class="flex-1 min-w-0">
                    <select name="lines[__N__][item_id]" class="form-select js-item"
                            data-search data-search-placeholder="Search items…">
                        <option value="">Custom line</option>
                        <?php foreach ($catalogue as $it): ?>
                            <option value="<?= (int)$it['id'] ?>" data-desc="<?= e($it['name']) ?>" data-price="<?= e($it['unit_price']) ?>" data-unit="<?= e($it['unit']) ?>">
                                <?= e($it['name']) ?> (<?= e($it['unit']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($canAddItem): ?>
                    <button type="button" class="btn btn-secondary btn-icon js-add-item shrink-0"
                            title="Add a new item" aria-label="Add a new item">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                    </button>
                <?php endif; ?>
            </div>
        </td>
        <td><input name="lines[__N__][description]" type="text" class="form-input js-desc" placeholder="What this line covers"></td>
        <td>
            <div class="flex items-center gap-1.5">
                <input name="lines[__N__][quantity]" type="number" step="0.01" min="0" class="form-input text-right js-qty" value="1">
                <span class="js-unit text-xs text-muted whitespace-nowrap"></span>
            </div>
        </td>
        <td><input name="lines[__N__][unit_price]" type="number" step="0.01" min="0" class="form-input text-right js-price" value="0.00"></td>
        <td><input name="lines[__N__][discount]" type="number" step="0.01" min="0" class="form-input text-right js-line-discount" value="0.00"></td>
        <td class="text-right whitespace-nowrap js-line-total"><?= e(money(0)) ?></td>
        <td>
            <button type="button" class="btn btn-ghost btn-icon text-red-600 js-remove-line" title="Remove line">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </td>
    </tr>
</template>

<!-- The customers and items modules' own add/edit modals, reused verbatim by the
     + beside the customer picker and the one on each line. They must sit outside
     #documentForm — each is a form of its own and forms cannot nest. -->
<?php if (can('customers.create')) require __DIR__ . '/../customers/customerForm.php'; ?>
<?php if ($canAddItem)            require __DIR__ . '/../items/itemForm.php'; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
