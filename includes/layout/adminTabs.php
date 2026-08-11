<?php
/**
 * Tab strip for the Administration group (Users · Roles & access · Activity log).
 * These are three routes sharing one sidebar entry, so each of their landing
 * pages renders this bar to move between them.
 *
 * Set $admin_tab to the current slug before including:
 *   $admin_tab = 'roles';
 *   require __DIR__ . '/../includes/layout/adminTabs.php';
 *
 * The tab list is permission-filtered by admin_tabs(); the bar hides itself
 * when the user can only reach one of the three.
 */
$adminTabs = admin_tabs();
$admin_tab = $admin_tab ?? 'users';
?>
<?php if (count($adminTabs) > 1): ?>
<nav class="tabs mb-5" aria-label="Administration">
    <?php foreach ($adminTabs as $t): $on = $admin_tab === $t['slug']; ?>
        <a href="<?= e(url($t['slug'])) ?>"
           class="tab<?= $on ? ' tab-active' : '' ?>"
           <?= $on ? 'aria-current="page"' : '' ?>><?= e($t['label']) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
