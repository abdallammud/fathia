<?php
/**
 * Activity log — the audit trail viewer (gated by audit.view).
 * Every state-changing action and every DENIED attempt lands here, so this is
 * where you find out that someone tried to delete an invoice they could not.
 */
require_once __DIR__ . '/../includes/user.php';

$filters = [
    'user_id' => input('user', '', 'GET'),
    'outcome' => input('outcome', '', 'GET'),
    'entity'  => input('entity', '', 'GET'),
    'q'       => input('q', '', 'GET'),
    // Pikaday text inputs, not type="date" — normalise before they reach SQL.
    'from'    => iso_date(input('from', '', 'GET')) ?? '',
    'to'      => iso_date(input('to', '', 'GET')) ?? '',
];

// The log is the one list that is read a page at a time by design, so it keeps
// its own deeper page size rather than the registers' PER_PAGE.
$perPage = 50;
$page    = page_number();
[$rows, $total] = audit_list($conn, $filters, $perPage, page_offset($page, $perPage));

[$people] = user_list($conn, '', '', '', 200);
$entities = audit_entities($conn);

$page_title  = 'Activity log';
$active_menu = 'users';          // one sidebar entry covers users/roles/audit
$admin_tab   = 'audit';
require_once __DIR__ . '/../includes/layout/header.php';
require __DIR__ . '/../includes/layout/adminTabs.php';
?>

<!-- Filters -->
<div class="card mb-5">
    <form method="get" class="card-pad grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
        <?php if (!CLEAN_URLS): ?><input type="hidden" name="menu" value="audit"><?php endif; ?>
        <div class="form-group mb-0 lg:col-span-2">
            <label class="form-label" for="af_q">Search</label>
            <input id="af_q" type="text" name="q" value="<?= e($filters['q']) ?>" class="form-input" placeholder="Description or permission code…">
        </div>
        <div class="form-group mb-0">
            <label class="form-label" for="af_user">User</label>
            <select id="af_user" name="user" class="form-select">
                <option value="">Everyone</option>
                <?php foreach ($people as $p): ?>
                    <option value="<?= (int)$p['id'] ?>" <?= (string)$filters['user_id'] === (string)$p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0">
            <label class="form-label" for="af_outcome">Outcome</label>
            <select id="af_outcome" name="outcome" class="form-select">
                <option value="">Any</option>
                <?php foreach (['success' => 'Success', 'denied' => 'Denied', 'failed' => 'Failed'] as $v => $label): ?>
                    <option value="<?= $v ?>" <?= $filters['outcome'] === $v ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0">
            <label class="form-label" for="af_from">From</label>
            <input id="af_from" type="text" name="from" value="<?= e($filters['from']) ?>" class="form-input"
                   data-datepicker autocomplete="off" placeholder="YYYY-MM-DD">
        </div>
        <div class="form-group mb-0">
            <label class="form-label" for="af_to">To</label>
            <input id="af_to" type="text" name="to" value="<?= e($filters['to']) ?>" class="form-input"
                   data-datepicker autocomplete="off" placeholder="YYYY-MM-DD">
        </div>
        <div class="flex items-center gap-2 lg:col-span-6">
            <button class="btn btn-primary btn-sm">Apply filters</button>
            <a href="<?= url('audit') ?>" class="btn btn-secondary btn-sm">Clear</a>
            <?php if ($entities): ?>
                <div class="ml-auto flex items-center gap-2">
                    <span class="text-xs text-muted">Record type</span>
                    <select name="entity" class="form-select w-40" data-autosubmit>
                        <option value="">All</option>
                        <?php foreach ($entities as $en): ?>
                            <option value="<?= e($en) ?>" <?= $filters['entity'] === $en ? 'selected' : '' ?>><?= e(ucfirst($en)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Log -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Recorded activity</h3>
        <span class="badge badge-muted ml-2"><?= number_format($total) ?></span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr><th>When</th><th>User</th><th>Action</th><th>Permission</th><th>Outcome</th><th>IP</th></tr>
            </thead>
            <tbody>
            <?php if ($rows): foreach ($rows as $r): ?>
                <tr class="<?= $r['outcome'] === 'denied' ? 'bg-red-50/40' : '' ?>">
                    <td class="text-muted whitespace-nowrap"><?= fdate($r['created_at'], DATETIME_FMT) ?></td>
                    <td>
                        <?php if ($r['user_id'] && can('users.view')): ?>
                            <a href="<?= url('users', 'view', (int)$r['user_id']) ?>" class="text-brand-700 hover:underline"><?= e($r['user_name'] ?? 'Deleted user') ?></a>
                        <?php else: ?>
                            <?= e($r['user_name'] ?? 'System') ?>
                        <?php endif; ?>
                    </td>
                    <td><?= e($r['description']) ?></td>
                    <td><code class="text-xs text-brand-400"><?= e($r['permission']) ?: '—' ?></code></td>
                    <td><?= audit_outcome_badge($r['outcome']) ?></td>
                    <td class="text-muted text-xs"><?= e($r['ip']) ?: '—' ?></td>
                </tr>
            <?php endforeach; else: ?>
                <tr><td colspan="6">
                    <div class="empty">
                        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <p>Nothing matches these filters.</p>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php $pg = ['total' => $total, 'page' => $page, 'per_page' => $perPage, 'label' => 'entries'];
          require __DIR__ . '/../includes/layout/pagination.php'; ?>
</div>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
