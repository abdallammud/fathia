<?php
/**
 * The pagination strip that sits under every data table.
 *
 * Set $pg before including, then unset nothing — the partial reads it and
 * leaves it alone, so a screen with two lists just sets it twice:
 *
 *   $pg = ['total' => $total, 'page' => $page, 'per_page' => PER_PAGE];
 *   require __DIR__ . '/../includes/layout/pagination.php';
 *
 * Keys:
 *   total     rows in the whole filtered set (NOT the page on screen)
 *   page      the page being shown, 1-based
 *   per_page  rows per page                       (default PER_PAGE)
 *   param     the query-string key                (default 'p' — a second
 *             list on the same screen uses its own, e.g. 'ip' / 'pp')
 *   label     what the rows are called            (default 'records')
 *
 * Links come from page_url(), which carries the current search and filters, so
 * paging never silently widens the set being read. Nothing renders at all when
 * everything fits on one page: an empty table should not grow a footer.
 *
 * The window is at most seven numbers around the current page — enough to jump
 * a few pages, short enough to stay on one line on a phone.
 */
$pgTotal   = (int)   ($pg['total']    ?? 0);
$pgPer     = max(1, (int) ($pg['per_page'] ?? PER_PAGE));
$pgPages   = page_count($pgTotal, $pgPer);
$pgPage    = min(max(1, (int) ($pg['page'] ?? 1)), $pgPages);
$pgParam   = (string) ($pg['param'] ?? 'p');
$pgLabel   = (string) ($pg['label'] ?? 'records');

if ($pgPages > 1):
    $pgFirst = ($pgPage - 1) * $pgPer + 1;
    $pgLast  = min($pgPage * $pgPer, $pgTotal);

    // A seven-wide window, clamped to the ends so it never runs past page 1
    // or the last page.
    $pgStart = max(1, min($pgPage - 3, $pgPages - 6));
    $pgEnd   = min($pgPages, max($pgPage + 3, 7));
?>
<nav class="pagination" aria-label="Pagination">
    <p class="pagination-count">
        <?= number_format($pgFirst) ?>–<?= number_format($pgLast) ?>
        of <?= number_format($pgTotal) ?> <?= e($pgLabel) ?>
    </p>

    <ul class="pagination-list">
        <li>
            <?php if ($pgPage > 1): ?>
                <a href="<?= e(page_url($pgPage - 1, $pgParam)) ?>" class="page-link" rel="prev" aria-label="Previous page">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                </a>
            <?php else: ?>
                <span class="page-link is-disabled" aria-hidden="true">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                </span>
            <?php endif; ?>
        </li>

        <?php if ($pgStart > 1): ?>
            <li><a href="<?= e(page_url(1, $pgParam)) ?>" class="page-link">1</a></li>
            <?php if ($pgStart > 2): ?><li><span class="page-gap">…</span></li><?php endif; ?>
        <?php endif; ?>

        <?php for ($n = $pgStart; $n <= $pgEnd; $n++): ?>
            <li>
                <?php if ($n === $pgPage): ?>
                    <span class="page-link is-current" aria-current="page"><?= $n ?></span>
                <?php else: ?>
                    <a href="<?= e(page_url($n, $pgParam)) ?>" class="page-link"><?= $n ?></a>
                <?php endif; ?>
            </li>
        <?php endfor; ?>

        <?php if ($pgEnd < $pgPages): ?>
            <?php if ($pgEnd < $pgPages - 1): ?><li><span class="page-gap">…</span></li><?php endif; ?>
            <li><a href="<?= e(page_url($pgPages, $pgParam)) ?>" class="page-link"><?= $pgPages ?></a></li>
        <?php endif; ?>

        <li>
            <?php if ($pgPage < $pgPages): ?>
                <a href="<?= e(page_url($pgPage + 1, $pgParam)) ?>" class="page-link" rel="next" aria-label="Next page">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                </a>
            <?php else: ?>
                <span class="page-link is-disabled" aria-hidden="true">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                </span>
            <?php endif; ?>
        </li>
    </ul>
</nav>
<?php endif; ?>
