<?php
/**
 * Left navigation. Expects $active_menu to be set by the including page.
 * Each item maps a slug to a module landing page + inline SVG icon.
 *
 * The nav is PERMISSION-FILTERED: an item only renders when the user holds its
 * `perm`, so a blocked module simply is not there. (The route guard in
 * autoloader() is what actually enforces it — ACCESS_CONTROL_PLAN.md §3.)
 * A section heading disappears together with its last visible item.
 */
// href is built from the module slug via url() unless an item supplies its own;
// the front controller resolves it.
$nav = [
    'Main' => [
        ['slug' => 'dashboard', 'label' => 'Dashboard', 'perm' => 'dashboard.view',
         'icon' => '<path d="M3 12l9-9 9 9M5 10v10a1 1 0 001 1h4v-6h4v6h4a1 1 0 001-1V10"/>'],
        ['slug' => 'customers', 'label' => 'Customers', 'perm' => 'customers.view',
         'icon' => '<path d="M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-2a4 4 0 10-4-4 4 4 0 004 4zm6 0a4 4 0 10-3-6.7"/>'],
        ['slug' => 'items', 'label' => 'Items', 'perm' => 'items.view',
         'icon' => '<path d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-14L4 7m8 4v10M4 7v10l8 4"/>'],
        ['slug' => 'quotes', 'label' => 'Quotes', 'perm' => 'quotes.view',
         'icon' => '<path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>'],
        ['slug' => 'invoices', 'label' => 'Invoices', 'perm' => 'invoices.view',
         'icon' => '<path d="M9 14l2 2 4-4m1 8H8a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>'],
        ['slug' => 'payments', 'label' => 'Payments', 'perm' => 'payments.view',
         'icon' => '<path d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>'],
        ['slug' => 'expenses', 'label' => 'Expenses', 'perm' => 'expenses.view',
         'icon' => '<path d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>'],
        ['slug' => 'reports', 'label' => 'Reports', 'perm' => 'reports.view',
         'icon' => '<path d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>'],
    ],
];

/*
 * Administration carries TWO entries.
 *
 * Settings is a strip of tabs, and it appears whenever the user can open ANY of
 * them — landing on the first they may open, exactly as the Users entry below
 * does. Usually that is `settings.view`; but the Expense accounts tab answers
 * to `expenses.manage_accounts`, which an Accountant holds without being let
 * into the rest of Settings, and a permission a role is granted has to be
 * reachable from the menu.
 *
 * Users is ONE entry, not three: Users, Roles & access and Activity log are
 * tabs of each other (includes/layout/adminTabs.php), so the sidebar shows a
 * single item that lands on the first tab the user may open — and disappears
 * entirely when they may open none. Those pages all set $active_menu = 'users',
 * which is what lights that item up.
 */
$admin = [];

// setting_tabs() is already permission-filtered, so an empty list is the whole
// test. Required here rather than through a page: the sidebar renders on every
// screen, including the ones that never touch the settings backend.
require_once dirname(__DIR__) . '/setting.php';
$settingTabsNav = setting_tabs();

if ($settingTabsNav) {
    $admin[] = [
        'slug'  => 'settings',
        'href'  => url('settings', $settingTabsNav[0]['slug']),
        'label' => 'Settings',
        'perm'  => null,
        'icon'  => '<path d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>',
    ];
}

$adminTabs = admin_tabs();
if ($adminTabs) {
    $admin[] = [
        'slug'  => 'users',
        'href'  => url($adminTabs[0]['slug']),
        'label' => can('users.view') ? 'Users' : $adminTabs[0]['label'],
        'perm'  => null,
        'icon'  => '<path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM6 21v-1a6 6 0 0112 0v1"/>',
    ];
}

if ($admin) $nav['Administration'] = $admin;

// Drop items the user cannot view, then drop any section left empty.
foreach ($nav as $section => $items) {
    $visible = array_values(array_filter($items, fn($i) => $i['perm'] === null || can($i['perm'])));
    if ($visible) { $nav[$section] = $visible; } else { unset($nav[$section]); }
}
?>
<!-- Backdrop for mobile drawer -->
<div id="sidebarBackdrop" class="fixed inset-0 z-40 bg-brand-900/40 backdrop-blur-sm hidden lg:hidden"></div>

<!-- The sidebar itself never scrolls with the page: off-canvas + fixed below lg,
     a full-height column of the non-scrolling shell from lg up. Only its nav
     list scrolls, and only when the menu is taller than the sidebar. -->
<aside id="sidebar"
       class="fixed inset-y-0 left-0 z-50 w-64 flex flex-col bg-brand-800 text-white -translate-x-full lg:translate-x-0 lg:static lg:inset-auto lg:h-full lg:shrink-0 transition-transform duration-200 ease-out">

    <!-- Brand -->
    <!-- The logo artwork is white and cropped tight, so it sits directly on the
         brand-800 sidebar with only the padding below for breathing room. -->
    <a href="<?= url('dashboard') ?>" class="block shrink-0 px-5 py-5 border-b border-white/10">
        <img src="<?= ASSETS_URL ?>/img/logo.svg"
             alt="<?= e(APP_NAME) ?>"
             class="w-full h-auto">
    </a>

    <!-- Nav -->
    <nav class="flex-1 min-h-0 overflow-y-auto py-4 px-3 space-y-1">
        <?php foreach ($nav as $section => $items): ?>
            <?php if ($section !== 'Main'): ?>
                <p class="px-3 pt-4 pb-1 text-[11px] font-semibold uppercase tracking-wider text-white/40"><?= e($section) ?></p>
            <?php endif; ?>
            <?php foreach ($items as $item): $on = $active_menu === $item['slug']; ?>
                <a href="<?= e($item['href'] ?? url($item['slug'])) ?>"
                   class="group flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors
                          <?= $on ? 'bg-white text-brand-800 shadow-sm' : 'text-white/80 hover:bg-white/10 hover:text-white' ?>">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8"
                         viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><?= $item['icon'] ?></svg>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
    <!-- No sidebar footer: own profile and sign out live in the top-bar
         account menu (includes/layout/header.php). -->
</aside>
