<?php
/**
 * Generic "module coming soon" scaffold used by not-yet-built module pages.
 * The including page sets: $page_title, $active_menu, and optionally
 * $placeholder_note describing what the module will do.
 */
require_once dirname(__DIR__) . '/utilities.php';
require_once __DIR__ . '/header.php';
?>
<div class="card">
    <div class="empty">
        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
        <h3 class="text-brand-800 font-semibold mb-1"><?= e($page_title) ?> module</h3>
        <p class="max-w-md mx-auto"><?= e($placeholder_note ?? 'This module is part of the build plan and will be implemented next. The layout, navigation, and design system are already in place.') ?></p>
    </div>
</div>
<?php require_once __DIR__ . '/footer.php'; ?>
