<?php
/**
 * Customer — detail view.
 * The profile, what the account comes to, and the customer's recent financial
 * activity: their invoices and their receipts.
 *
 * BOTH LISTS ARE FILTERED IN SQL, not in the view — invoice_list() takes a
 * customer id and payment_list() takes one too, so the counts, the money and
 * the pages all narrow to this customer rather than reporting the whole book
 * beside their rows.
 *
 * TWO LISTS, TWO PAGE PARAMETERS. Each table pages independently (?ip= for
 * invoices, ?pp= for payments) so moving through one does not reset the other;
 * page_url() carries whichever it is not changing.
 */
require_once __DIR__ . '/../includes/payment.php';   // requires invoice.php

$id       = (int) input('id', 0, 'GET');
$customer = $id ? customer_find($conn, $id) : null;

if (!$customer) {
    set_flash('error', 'Customer not found.');
    redirect(url('customers'));
}

// Ten a page: two pages is the ~20 most recent, and the rest of the history
// stays reachable rather than being cut off at an arbitrary line.
const CUSTOMER_ROWS = 10;

$showMoney = can('dashboard.view_financials');

$invPage = page_number('ip');
$payPage = page_number('pp');

[$invoices, $invTotal, $invSums] = can('invoices.view')
    ? invoice_list($conn, '', '', '', '', CUSTOMER_ROWS, page_offset($invPage, CUSTOMER_ROWS), $id)
    : [[], 0, ['invoiced' => 0, 'paid' => 0, 'outstanding' => 0]];

[$payments, $payTotal, $payReceived] = can('payments.view')
    ? payment_list($conn, '', 0, '', '', $id, CUSTOMER_ROWS, page_offset($payPage, CUSTOMER_ROWS))
    : [[], 0, 0.0];

$page_title  = $customer['name'];
$active_menu = 'customers';
require_once __DIR__ . '/../includes/layout/header.php';
?>

<!-- Breadcrumb -->
<nav class="text-sm text-muted mb-4">
    <a href="<?= url('customers') ?>" class="hover:text-brand-700">Customers</a>
    <span class="mx-1">/</span>
    <span class="text-brand-800"><?= e($customer['name']) ?></span>
</nav>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">

    <!-- Profile card -->
    <div class="card card-pad">
        <div class="flex items-center gap-3 mb-4">
            <div class="w-14 h-14 rounded-full bg-brand-700 text-white grid place-items-center text-xl font-semibold">
                <?= e(strtoupper(substr($customer['name'], 0, 1))) ?>
            </div>
            <div class="min-w-0">
                <h2 class="text-lg font-semibold text-brand-800 truncate"><?= e($customer['name']) ?></h2>
                <?php if ($customer['company']): ?><p class="text-sm text-muted truncate"><?= e($customer['company']) ?></p><?php endif; ?>
                <div class="mt-1"><?= status_badge($customer['status']) ?></div>
            </div>
        </div>

        <dl class="space-y-3 text-sm">
            <div class="flex gap-3"><dt class="w-20 text-muted shrink-0">Phone</dt><dd class="text-brand-900"><?= e($customer['phone']) ?: '—' ?></dd></div>
            <div class="flex gap-3"><dt class="w-20 text-muted shrink-0">Email</dt><dd class="text-brand-900 break-all"><?= e($customer['email']) ?: '—' ?></dd></div>
            <div class="flex gap-3"><dt class="w-20 text-muted shrink-0">City</dt><dd class="text-brand-900"><?= e($customer['city']) ?: '—' ?></dd></div>
            <div class="flex gap-3"><dt class="w-20 text-muted shrink-0">Address</dt><dd class="text-brand-900"><?= e($customer['address']) ?: '—' ?></dd></div>
            <div class="flex gap-3"><dt class="w-20 text-muted shrink-0">Added</dt><dd class="text-brand-900"><?= fdate($customer['created_at']) ?></dd></div>
        </dl>

        <?php if ($customer['notes']): ?>
            <div class="mt-4 p-3 rounded-lg bg-brand-50 text-sm text-brand-800"><?= nl2br(e($customer['notes'])) ?></div>
        <?php endif; ?>

        <div class="mt-5 space-y-2">
            <?php if (can('invoices.create')): ?>
                <a href="<?= url('invoices', 'add') ?>" class="btn btn-primary btn-sm w-full justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                    New invoice
                </a>
            <?php endif; ?>
            <?php if (can('reports.customer_statement')): ?>
                <a href="<?= e(url_query('reports', 'statement', null, ['customer' => $id, 'period' => 'all'])) ?>"
                   class="btn btn-secondary btn-sm w-full justify-center">Statement of account</a>
            <?php endif; ?>
            <a href="<?= url('customers') ?>" class="btn btn-ghost btn-sm w-full justify-center">Back to list</a>
        </div>
    </div>

    <div class="lg:col-span-2 space-y-4">

        <?php // What the account comes to — this customer's figures, from the
              // same queries that fill the tables below, so the two agree.
        if ($showMoney && (can('invoices.view') || can('payments.view'))):
            $stat_cards = [];
            if (can('invoices.view')) {
                $stat_cards[] = ['label' => 'Invoiced', 'value' => money($invSums['invoiced']),
                                 'icon' => 'invoice', 'tone' => 'violet',
                                 'note' => number_format($invTotal) . ' invoice' . ($invTotal === 1 ? '' : 's')];
                $stat_cards[] = ['label' => 'Outstanding', 'value' => money($invSums['outstanding']),
                                 'icon' => 'outstanding',
                                 'tone' => $invSums['outstanding'] > 0 ? 'amber' : 'emerald'];
            }
            if (can('payments.view')) {
                $stat_cards[] = ['label' => 'Received', 'value' => money($payReceived),
                                 'icon' => 'revenue', 'tone' => 'emerald',
                                 'note' => number_format($payTotal) . ' receipt' . ($payTotal === 1 ? '' : 's')];
            }
            $stat_cols = count($stat_cards) === 3 ? 'sm:grid-cols-3' : 'sm:grid-cols-2';
            require __DIR__ . '/../includes/layout/statCards.php';
        endif; ?>

        <!-- Their invoices -->
        <?php if (can('invoices.view')): ?>
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Invoices</h3>
                    <span class="badge badge-muted ml-2"><?= number_format($invTotal) ?></span>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Invoice</th><th>Date</th><th>Due</th>
                                <?php if ($showMoney): ?>
                                    <th class="text-right">Total</th><th class="text-right">Balance</th>
                                <?php endif; ?>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if ($invoices): foreach ($invoices as $inv): $balance = invoice_balance($inv); ?>
                            <tr>
                                <td class="whitespace-nowrap">
                                    <a href="<?= url('invoices', 'view', (int)$inv['id']) ?>" class="font-medium text-brand-700 hover:underline"><?= e($inv['invoice_no']) ?></a>
                                </td>
                                <td class="whitespace-nowrap"><?= e(fdate($inv['invoice_date'])) ?></td>
                                <td class="whitespace-nowrap <?= invoice_is_overdue($inv) ? 'text-red-600 font-medium' : '' ?>">
                                    <?= $inv['due_date'] ? e(fdate($inv['due_date'])) : 'On receipt' ?>
                                </td>
                                <?php if ($showMoney): ?>
                                    <td class="text-right whitespace-nowrap font-medium"><?= e(money($inv['total'])) ?></td>
                                    <td class="text-right whitespace-nowrap"><?= $balance > 0 ? e(money($balance)) : '<span class="text-muted">—</span>' ?></td>
                                <?php endif; ?>
                                <td><?= invoice_badge($inv) ?></td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="<?= $showMoney ? 6 : 4 ?>">
                                <div class="empty">
                                    <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 14l2 2 4-4m1 8H8a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    <p class="mb-3">Nothing has been invoiced to <?= e($customer['name']) ?> yet.</p>
                                    <?php if (can('invoices.create')): ?>
                                        <a href="<?= url('invoices', 'add') ?>" class="btn btn-primary btn-sm">Raise an invoice</a>
                                    <?php endif; ?>
                                </div>
                            </td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php $pg = ['total' => $invTotal, 'page' => $invPage, 'per_page' => CUSTOMER_ROWS,
                             'param' => 'ip', 'label' => 'invoices'];
                      require __DIR__ . '/../includes/layout/pagination.php'; ?>
            </div>
        <?php endif; ?>

        <!-- Their receipts -->
        <?php if (can('payments.view')): ?>
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Payments</h3>
                    <span class="badge badge-muted ml-2"><?= number_format($payTotal) ?></span>
                    <a href="<?= e(url_query('payments', '', null, ['customer' => $id])) ?>" class="btn btn-ghost btn-sm ml-auto">Open in payments</a>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Receipt</th><th>Date</th><th>Invoice</th><th>Method</th><th>Reference</th>
                                <?php if ($showMoney): ?><th class="text-right">Amount</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if ($payments): foreach ($payments as $p): ?>
                            <tr>
                                <td class="whitespace-nowrap">
                                    <a href="<?= url('payments', 'view', (int)$p['id']) ?>" class="font-medium text-brand-700 hover:underline"><?= e($p['receipt_no']) ?: 'Receipt #' . (int)$p['id'] ?></a>
                                </td>
                                <td class="whitespace-nowrap"><?= e(fdate($p['payment_date'])) ?></td>
                                <td class="whitespace-nowrap">
                                    <?php if (can('invoices.view')): ?>
                                        <a href="<?= url('invoices', 'view', (int)$p['invoice_id']) ?>" class="text-brand-700 hover:underline"><?= e($p['invoice_no']) ?></a>
                                    <?php else: ?>
                                        <?= e($p['invoice_no']) ?>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge badge-muted"><?= e($p['method_name']) ?></span></td>
                                <td class="text-sm"><?= e($p['reference']) ?: '<span class="text-muted">—</span>' ?></td>
                                <?php if ($showMoney): ?>
                                    <td class="text-right whitespace-nowrap font-medium"><?= e(money($p['amount'])) ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="<?= $showMoney ? 6 : 5 ?>">
                                <div class="empty">
                                    <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                                    <p>Nothing has been received from <?= e($customer['name']) ?> yet.</p>
                                </div>
                            </td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php $pg = ['total' => $payTotal, 'page' => $payPage, 'per_page' => CUSTOMER_ROWS,
                             'param' => 'pp', 'label' => 'receipts'];
                      require __DIR__ . '/../includes/layout/pagination.php'; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/layout/footer.php'; ?>
