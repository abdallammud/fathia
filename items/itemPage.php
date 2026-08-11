<?php
/**
 * Items — list page (the module landing page).
 * The services/products catalogue that feeds the quote & invoice line pickers.
 * Toolbar (search + type/status filters + Add), data table, and the shared
 * add/update modal (itemForm.php). Add & edit reuse one form.
 */
require_once __DIR__ . '/../includes/item.php';

$search = input('q', '', 'GET');
$type   = input('type', '', 'GET');
$status = input('status', '', 'GET');

$page = page_number();
[$rows, $total] = item_list($conn, $search, $type, $status, PER_PAGE, page_offset($page));

$page_title   = 'Items';
$active_menu  = 'items';
$page_scripts = [asset('js/items.js')];
require_once __DIR__ . '/../includes/layout/header.php';
?>

<!-- Toolbar -->
<div class="card mb-5">
    <div class="card-pad flex flex-col sm:flex-row sm:items-center gap-3">
        <form method="get" class="flex flex-1 flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[12rem] max-w-md">
                <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
                <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search name, description, unit…" class="form-input pl-9">
            </div>
            <select name="type" class="form-select w-36" data-autosubmit>
                <option value="">All types</option>
                <option value="service" <?= $type === 'service' ? 'selected' : '' ?>>Service</option>
                <option value="product" <?= $type === 'product' ? 'selected' : '' ?>>Product</option>
            </select>
            <select name="status" class="form-select w-40" data-autosubmit>
                <option value="">All statuses</option>
                <option value="active"   <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
            <button class="btn btn-secondary py-3">Filter</button>
        </form>

        <?php if (can('items.create')): ?>
            <button class="btn btn-primary ml-auto js-add-item" data-modal="itemModal">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add item
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Table -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Catalogue</h3>
        <span class="badge badge-muted ml-2"><?= number_format($total) ?></span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Item</th><th>Type</th><th>Unit</th><th class="text-right">Unit price</th>
                    <th>Status</th><th class="text-center align-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($rows): foreach ($rows as $i): ?>
                <tr>
                    <td>
                        <div class="font-medium text-brand-800"><?= e($i['name']) ?></div>
                        <?php if ($i['description']): ?><div class="text-xs text-muted"><?= e($i['description']) ?></div><?php endif; ?>
                    </td>
                    <td><span class="badge <?= $i['type'] === 'product' ? 'badge-info' : 'badge-muted' ?>"><?= e(ucfirst($i['type'])) ?></span></td>
                    <td><?= e($i['unit']) ?: '<span class="text-muted">—</span>' ?></td>
                    <td class="text-right whitespace-nowrap"><?= e(money($i['unit_price'])) ?></td>
                    <td><?= status_badge($i['status']) ?></td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <?php if (can('items.update')): ?>
                            <button class="btn btn-ghost btn-icon js-edit-item" title="Edit"
                                data-modal="itemModal"
                                data-id="<?= (int)$i['id'] ?>"
                                data-name="<?= e($i['name']) ?>"
                                data-description="<?= e($i['description']) ?>"
                                data-type="<?= e($i['type']) ?>"
                                data-unit="<?= e($i['unit']) ?>"
                                data-unit_price="<?= e($i['unit_price']) ?>"
                                data-status="<?= e($i['status']) ?>">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            </button>
                            <?php endif; ?>
                            <?php if (can('items.delete')): ?>
                            <form action="<?= BASE_URL ?>/includes/item.php" method="post" class="inline" data-ajax>
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
                                <button class="btn btn-ghost btn-icon text-red-600" title="Delete"
                                        data-confirm-title="Delete <?= e($i['name']) ?>?"
                                        data-confirm="This cannot be undone. Quotes and invoices already using it keep the line as it was priced."
                                        data-confirm-ok="Delete item">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M1 7h22M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3"/></svg>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; else: ?>
                <tr><td colspan="6">
                    <div class="empty">
                        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                        <p class="mb-3">No items found<?= $search ? ' for “' . e($search) . '”' : '' ?>.</p>
                        <?php if (can('items.create')): ?>
                            <button class="btn btn-primary btn-sm js-add-item" data-modal="itemModal">Add your first item</button>
                        <?php endif; ?>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php $pg = ['total' => $total, 'page' => $page, 'label' => 'items'];
          require __DIR__ . '/../includes/layout/pagination.php'; ?>
</div>

<?php if (can('items.create') || can('items.update')) require __DIR__ . '/itemForm.php'; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
