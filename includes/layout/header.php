<?php
/**
 * Shared page head + top bar.
 * Set these before including:
 *   $page_title   – shown in the browser tab & page header
 *   $active_menu  – slug of the current module (dashboard, customers, …)
 *   $page_scripts – extra module scripts, printed by footer.php
 *   $page_charts  – true to load Chart.js + charts.js (see chart_canvas())
 * Usage:
 *   $page_title = 'Customers'; $active_menu = 'customers';
 *   require_once __DIR__ . '/../includes/layout/header.php';
 */

require_once dirname(__DIR__) . '/utilities.php';
require_login();

$page_title  = $page_title  ?? APP_NAME;
$active_menu = $active_menu ?? '';
$user        = current_user();
?>
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($page_title) ?> · <?= e(APP_NAME) ?></title>

    <!-- EVERY third-party library is served from assets/plugins — no request on
         this page leaves the server. See assets/plugins/README.md for the
         versions and how to refresh them. -->

    <!-- Tailwind. The brand theme lives in assets/js/theme.js and must load
         before Tailwind scans the page — hence right here, in order. -->
    <script src="<?= e(asset('plugins/tailwind/tailwind.js')) ?>"></script>
    <script src="<?= e(asset('js/theme.js')) ?>"></script>

    <!-- Poppins, self-hosted (was fonts.googleapis.com) -->
    <link rel="stylesheet" href="<?= e(asset('plugins/poppins/poppins.css')) ?>">

    <!-- Select2 (searchable <select>) and Pikaday (date picker). Both are
         wired up declaratively in app.js — see [data-search] and
         [data-datepicker] — and themed to match .form-select / .form-input at
         the end of app.css. app.css loads last so those overrides win. -->
    <link rel="stylesheet" href="<?= e(asset('plugins/select2/css/select2.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('plugins/pikaday/css/pikaday.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">

    <!-- The vendor libraries load HERE so everything that follows can count on
         them. The app's own scripts all sit in the footer — app.js plus the
         per-module file each page asks for via $page_scripts (see footer.php).
         No view file carries JavaScript inline. -->
    <script src="<?= e(asset('plugins/jquery/jquery.min.js')) ?>"></script>

    <!-- SweetAlert2 — every confirmation in the app goes through it
         (confirmDialog() / data-confirm in app.js). -->
    <script src="<?= e(asset('plugins/sweetalert2/sweetalert2.all.min.js')) ?>"></script>

    <!-- Select2 needs jQuery, so it follows it. Pikaday is standalone. -->
    <script src="<?= e(asset('plugins/select2/js/select2.min.js')) ?>"></script>
    <script src="<?= e(asset('plugins/pikaday/js/pikaday.js')) ?>"></script>
</head>
<body class="h-full bg-cream text-brand-900 font-sans antialiased">
<!-- App shell. From lg up the shell is exactly one viewport tall and does NOT
     scroll: the sidebar and the top bar stay put and only the content region
     between them scrolls (see the scroll container below). Below lg the page
     scrolls normally — the sidebar is an off-canvas drawer there anyway. -->
<div class="min-h-full lg:h-full lg:flex lg:overflow-hidden">

    <?php require __DIR__ . '/sidebar.php'; ?>

    <!-- Main column -->
    <div class="flex-1 min-w-0 flex flex-col lg:h-full lg:min-h-0">

        <!-- Top bar — fixed height, never scrolls away -->
        <header class="shrink-0 sticky top-0 z-30 flex items-center gap-4 h-16 px-4 sm:px-6 bg-white/90 backdrop-blur border-b border-brand-100">
            <button id="sidebarToggle" class="lg:hidden -ml-1 p-2 rounded-lg text-brand-700 hover:bg-brand-50" aria-label="Open menu">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>

            <div class="min-w-0">
                <h1 class="text-lg font-semibold text-brand-800 truncate"><?= e($page_title) ?></h1>
            </div>

            <!-- Account menu: the only route to My profile and Sign out
                 (the sidebar no longer carries either). -->
            <div class="dropdown ml-auto">
                <button type="button" class="flex items-center gap-3 rounded-lg px-2 py-1 hover:bg-brand-50"
                        data-dropdown-toggle aria-haspopup="menu" aria-expanded="false" aria-label="Account menu">
                    <div class="hidden sm:flex flex-col items-end leading-tight">
                        <span class="text-sm font-medium text-brand-800"><?= e($user['name'] ?? 'Guest') ?></span>
                        <span class="text-xs text-muted"><?= e($user['role'] ?? '') ?></span>
                    </div>
                    <div class="w-9 h-9 rounded-full bg-brand-700 text-white grid place-items-center text-sm font-semibold">
                        <?= e(strtoupper(substr($user['name'] ?? 'A', 0, 1))) ?>
                    </div>
                    <svg class="w-4 h-4 text-muted hidden sm:block" fill="none" stroke="currentColor" stroke-width="2"
                         viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                </button>

                <div class="dropdown-menu" role="menu">
                    <!-- Name/role repeat for small screens, where the button shows only the avatar. -->
                    <div class="dropdown-heading sm:hidden">
                        <span class="block font-medium text-brand-800 truncate"><?= e($user['name'] ?? 'Guest') ?></span>
                        <span class="block text-xs text-muted truncate"><?= e($user['role'] ?? '') ?></span>
                    </div>
                    <a href="<?= url('profile') ?>" class="dropdown-item" role="menuitem">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM6 21v-1a6 6 0 0112 0v1"/></svg>
                        My profile
                    </a>
                    <a href="<?= BASE_URL ?>/auth/logout.php" class="dropdown-item dropdown-item-danger" role="menuitem">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                        Sign out
                    </a>
                </div>
            </div>
        </header>

        <!-- Scroll region: the ONLY thing that scrolls on desktop. Holds the
             flashes, the page content and the footer; footer.php closes it. -->
        <div id="pageScroll" class="flex-1 flex flex-col lg:min-h-0 lg:overflow-y-auto">

        <!-- Flash messages -->
        <?php $flashes = get_flashes(); ?>
        <?php if ($flashes): ?>
            <div class="px-4 sm:px-6 pt-4 space-y-2">
                <?php foreach ($flashes as $f): ?>
                    <div class="flash flash-<?= e($f['type']) ?>" role="alert">
                        <span><?= e($f['message']) ?></span>
                        <button type="button" class="flash-close" aria-label="Dismiss">&times;</button>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Page content — flex-1 so the footer sits at the bottom on short pages -->
        <main class="flex-1 p-4 sm:p-6">
