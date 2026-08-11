<?php
/**
 * Customers — list page (the module landing page).
 * Toolbar (search + status filter + Add), data table, and the shared
 * add/update modal (customerForm.php). Add & edit reuse one form.
 */
require_once __DIR__ . '/../includes/customer.php';

$search = input('q', '', 'GET');
$status = input('status', '', 'GET');

// One page at a time; page_url() in the pagination strip carries the search and
// the status filter forward, so paging never widens the set being read.
$page = page_number();
[$rows, $total] = customer_list($conn, $search, $status, PER_PAGE, page_offset($page));

$page_title    = 'Customers';
$active_menu   = 'customers';
$page_scripts  = [asset('js/customers.js')];
require_once __DIR__ . '/../includes/layout/header.php';
?>

<!-- Toolbar -->
<div class="card mb-5">
    <div class="card-pad flex flex-col sm:flex-row sm:items-center gap-3">
        <form method="get" class="flex flex-1 items-center gap-2">
            <div class="relative flex-1 max-w-md">
                <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
                <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search name, company, email, phone…" class="form-input pl-9">
            </div>
            <select name="status" class="form-select w-40" data-autosubmit>
                <option value="">All statuses</option>
                <option value="active"   <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
            <button class="btn btn-secondary py-3">Filter</button>
        </form>

        <?php if (can('customers.create')): ?>
            <button class="btn btn-primary ml-auto js-add-customer" data-modal="customerModal">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add customer
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Table -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">All customers</h3>
        <span class="badge badge-muted ml-2"><?= number_format($total) ?></span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Name</th><th>Company</th><th>Phone</th><th>Email</th>
                    <th>Status</th><th class="text-center align-center">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($rows): foreach ($rows as $c): ?>
                <tr>
                    <td>
                        <a href="<?= url('customers', 'view', (int)$c['id']) ?>" class="font-medium text-brand-700 hover:underline"><?= e($c['name']) ?></a>
                        <?php if ($c['city']): ?><div class="text-xs text-muted"><?= e($c['city']) ?></div><?php endif; ?>
                    </td>
                    <td><?= e($c['company']) ?: '<span class="text-muted">—</span>' ?></td>
                    <td><?= e($c['phone']) ?: '<span class="text-muted">—</span>' ?></td>
                    <td><?= e($c['email']) ?: '<span class="text-muted">—</span>' ?></td>
                    <td><?= status_badge($c['status']) ?></td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <a href="<?= url('customers', 'view', (int)$c['id']) ?>" class="btn btn-ghost btn-icon" title="View">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </a>
                            <?php if (can('customers.update')): ?>
                            <button class="btn btn-ghost btn-icon js-edit-customer" title="Edit"
                                data-modal="customerModal"
                                data-id="<?= (int)$c['id'] ?>"
                                data-name="<?= e($c['name']) ?>"
                                data-company="<?= e($c['company']) ?>"
                                data-email="<?= e($c['email']) ?>"
                                data-phone="<?= e($c['phone']) ?>"
                                data-address="<?= e($c['address']) ?>"
                                data-city="<?= e($c['city']) ?>"
                                data-notes="<?= e($c['notes']) ?>"
                                data-status="<?= e($c['status']) ?>">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            </button>
                            <?php endif; ?>
                            <?php if (can('customers.delete')): ?>
                            <form action="<?= BASE_URL ?>/includes/customer.php" method="post" class="inline" data-ajax>
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                <button class="btn btn-ghost btn-icon text-red-600" title="Delete"
                                        data-confirm-title="Delete <?= e($c['name']) ?>?"
                                        data-confirm="This cannot be undone. Any quotes and invoices already raised for them stay in the system."
                                        data-confirm-ok="Delete customer">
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
                        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-2a4 4 0 10-4-4 4 4 0 004 4z"/></svg>
                        <p class="mb-3">No customers found<?= $search ? ' for “' . e($search) . '”' : '' ?>.</p>
                        <?php if (can('customers.create')): ?>
                            <button class="btn btn-primary btn-sm js-add-customer" data-modal="customerModal">Add your first customer</button>
                        <?php endif; ?>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php $pg = ['total' => $total, 'page' => $page, 'label' => 'customers'];
          require __DIR__ . '/../includes/layout/pagination.php'; ?>
</div>

<?php if (can('customers.create') || can('customers.update')) require __DIR__ . '/customerForm.php'; ?>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
