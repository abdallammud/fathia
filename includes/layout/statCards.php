<?php
/**
 * The KPI card row — ONE component for the dashboard and the three registers
 * (invoices, payments, expenses), so a figure looks the same wherever it is
 * quoted.
 *
 * Set $stat_cards before including; each entry is:
 *   label  what the figure is                      (required)
 *   value  the figure, already formatted           (required)
 *   icon   an SVG path `d` — see stat_icon()       (or 'icon_svg' for raw markup)
 *   tone   which accent the icon tile wears: violet | emerald | amber | rose |
 *          sky | indigo | slate                    (default violet)
 *   note   a small line under the figure           (optional)
 *   href   makes the whole card a link             (optional)
 *
 * Optionally set $stat_cols to override the grid (default: 1 → 2 → 4).
 * Both are cleared afterwards so a screen can render a second row without the
 * first one's settings leaking into it.
 */
$cards = $stat_cards ?? [];
$cols  = $stat_cols ?? 'sm:grid-cols-2 xl:grid-cols-4';

if ($cards): ?>
<div class="grid grid-cols-1 <?= e($cols) ?> gap-4">
    <?php foreach ($cards as $c):
        $tag  = !empty($c['href']) ? 'a' : 'div';
        $tone = $c['tone'] ?? 'violet';
    ?>
        <<?= $tag ?> class="kpi"<?= !empty($c['href']) ? ' href="' . e($c['href']) . '"' : '' ?>>
            <span class="kpi-icon kpi-icon-<?= e($tone) ?>">
                <?php if (!empty($c['icon_svg'])): ?>
                    <?= $c['icon_svg'] ?>
                <?php else: ?>
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8"
                         viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="<?= e(stat_icon($c['icon'] ?? 'chart')) ?>"/></svg>
                <?php endif; ?>
            </span>
            <div class="min-w-0">
                <p class="kpi-label"><?= e($c['label']) ?></p>
                <p class="kpi-value"><?= e($c['value']) ?></p>
                <?php if (!empty($c['note'])): ?>
                    <p class="kpi-note"><?= e($c['note']) ?></p>
                <?php endif; ?>
            </div>
        </<?= $tag ?>>
    <?php endforeach; ?>
</div>
<?php endif;

// Leave nothing behind for the next row on the same screen.
$stat_cards = null;
$stat_cols  = null;
