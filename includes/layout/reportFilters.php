<?php
/**
 * The filter toolbar every report screen carries.
 *
 * Set before including:
 *   $report_def     the report being drawn (report_definitions() row)
 *   $report_filters what report_filters() returned
 *
 * WHICH CONTROLS APPEAR is the report's own `filters` list in the registry, so
 * a screen never renders a picker its query would ignore. The period box is on
 * every one of them, because there is no report here that means anything
 * without a span.
 *
 * PRESETS FIRST, DATES SECOND. Nine times in ten the answer wanted is "this
 * month" or "last month", and typing two dates to get it is the kind of small
 * friction that stops a report being run at all. Picking a preset clears the
 * date boxes and picking a date switches the preset to Custom — assets/js/
 * reports.js does both, so the two controls can never disagree about what is
 * being shown.
 *
 * A GET form, so every view of a report is a URL: bookmarkable, shareable, and
 * the same string the PDF and CSV links carry.
 */
$def     = $report_def;
$filters = $report_filters;
$uses    = $def['filters'];

$needsCustomer = in_array('customer', $uses, true) || in_array('customer_required', $uses, true);
$customers = $needsCustomer ? report_customer_options($conn) : [];
// Retired methods and accounts are listed too, for the same reason inactive
// customers are — see report_customer_options().
$methods   = in_array('method', $uses, true)  ? payment_method_list($conn) : [];
$accounts  = in_array('account', $uses, true) ? expense_account_list($conn) : [];

// "Clear" is only worth showing once something has been narrowed. The default
// view — this month, nothing else set — is not a filtered view.
$isFiltered = $filters['preset'] !== 'this_month' || $filters['customer'] || $filters['method']
              || $filters['account'] || $filters['status'] !== '' || $filters['basis'] !== 'cash';
?>
<div class="card mb-5">
    <form method="get" action="<?= e(url('reports', $def['slug'])) ?>"
          class="card-pad flex flex-wrap items-center gap-2" data-report-filters>
        <?php if (!CLEAN_URLS): ?>
            <?php /* Without pretty URLs the route lives in the query string, and
                     a GET form replaces it wholesale — so it is re-posted here. */ ?>
            <input type="hidden" name="menu" value="reports">
            <input type="hidden" name="action" value="<?= e($def['slug']) ?>">
        <?php endif; ?>

        <select name="period" class="form-select w-44" aria-label="Period" data-report-period>
            <?php foreach (report_presets() as $key => $label): ?>
                <option value="<?= e($key) ?>" <?= $filters['preset'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
            <option value="custom" <?= $filters['preset'] === 'custom' ? 'selected' : '' ?>>Custom range</option>
        </select>

        <input type="text" name="from" value="<?= e($filters['from']) ?>" class="form-input w-36" data-datepicker
               autocomplete="off" placeholder="From" aria-label="From date" title="From date">
        <input type="text" name="to" value="<?= e($filters['to']) ?>" class="form-input w-36" data-datepicker
               autocomplete="off" placeholder="To" aria-label="To date" title="To date">

        <?php if ($needsCustomer): ?>
            <?php /* Wrapped, because Select2 is initialised at width:100% (see
                     initSearchSelects in app.js) and would otherwise grow to
                     fill the whole toolbar row, pushing everything after it
                     onto a second line. The width belongs to the wrapper. */ ?>
            <div class="w-64">
                <select name="customer" class="form-select" data-search
                        aria-label="Customer"
                        data-search-placeholder="<?= in_array('customer_required', $uses, true) ? 'Choose a customer…' : 'All customers' ?>">
                    <option value=""><?= in_array('customer_required', $uses, true) ? 'Choose a customer…' : 'All customers' ?></option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= $filters['customer'] === (int) $c['id'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?><?= $c['company'] ? ' — ' . e($c['company']) : '' ?><?= $c['status'] === 'inactive' ? ' (inactive)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <?php if (in_array('account', $uses, true)): ?>
            <select name="account" class="form-select w-48" aria-label="Expense account">
                <option value="">All accounts</option>
                <?php foreach ($accounts as $a): ?>
                    <option value="<?= (int) $a['id'] ?>" <?= $filters['account'] === (int) $a['id'] ? 'selected' : '' ?>>
                        <?= e(expense_account_label($a['code'], $a['name'])) ?><?= $a['status'] === 'inactive' ? ' (retired)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>

        <?php if (in_array('method', $uses, true)): ?>
            <select name="method" class="form-select w-40" aria-label="Payment method">
                <option value="">All methods</option>
                <?php foreach ($methods as $m): ?>
                    <option value="<?= (int) $m['id'] ?>" <?= $filters['method'] === (int) $m['id'] ? 'selected' : '' ?>>
                        <?= e($m['name']) ?><?= $m['status'] === 'inactive' ? ' (retired)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>

        <?php if (in_array('status', $uses, true)): ?>
            <select name="status" class="form-select w-36" aria-label="Invoice status">
                <option value="">Any status</option>
                <?php foreach (['unpaid' => 'Unpaid', 'partial' => 'Part paid', 'paid' => 'Paid'] as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= $filters['status'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>

        <?php if (in_array('basis', $uses, true)): ?>
            <?php /* Cash or accrual. The visible "Income counted when" label has
                     come off — the options say it themselves. The control keeps
                     its aria-label and title, so it is still announced to a
                     screen reader and still names itself on hover; the options
                     were reworded to read as whole phrases now that nothing
                     precedes them. */ ?>
            <select name="basis" class="form-select w-52"
                    aria-label="Accounting basis — when income is counted"
                    title="When income is counted">
                <option value="cash"    <?= $filters['basis'] === 'cash'    ? 'selected' : '' ?>>Income when received (cash)</option>
                <option value="accrual" <?= $filters['basis'] === 'accrual' ? 'selected' : '' ?>>Income when invoiced (accrual)</option>
            </select>
        <?php endif; ?>

        <button class="btn btn-secondary py-3">Apply</button>
        <?php if ($isFiltered): ?>
            <a href="<?= e(url('reports', $def['slug'])) ?>" class="btn btn-ghost btn-sm">Clear</a>
        <?php endif; ?>
    </form>
</div>
