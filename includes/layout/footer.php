<?php $user = $user ?? current_user(); ?>
        </main>

        <footer class="shrink-0 px-4 sm:px-6 py-5 text-xs text-muted border-t border-brand-100">
            &copy; <?= date('Y') ?> <?= e(APP_NAME) ?>. All rights reserved. ·
            <span class="text-brand-400">Built by BARTEK ICT</span>
        </footer>

        </div><!-- /#pageScroll (opened in header.php) -->
    </div>
</div>

<!-- Modal host: page-level modals get injected / toggled here -->
<div id="modalRoot"></div>

<!-- Request bootstrap. DATA, not code: app.js parses it into window.APP the
     moment it loads. Keeping it a JSON island is what lets every line of
     JavaScript in the app live in a .js file under assets/js.
     The `can` map is for client-side niceties ONLY, never security — every
     action is re-checked server-side by guard() / require_permission(). -->
<script type="application/json" id="appConfig"><?= json_encode([
    'baseUrl'   => BASE_URL,
    'csrf'      => csrf_token(),
    'currency'  => app_currency(),
    'cleanUrls' => (bool) CLEAN_URLS,
    'route'     => [
        'menu'   => resolve_menu((string) ($_GET['menu'] ?? '')),
        'action' => strtolower((string) ($_GET['action'] ?? '')),
        'id'     => (string) ($_GET['id'] ?? ''),
    ],
    'user' => [
        'id'       => (int) ($user['id'] ?? 0),
        'name'     => $user['name'] ?? '',
        'role'     => $user['role'] ?? '',
        'is_super' => (int) ($user['is_super'] ?? 0),
    ],
    'can' => (object) my_permissions(),
], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

<!-- App scripts (jQuery itself is loaded in the <head> — see header.php).
     app.js is global; after it come the module scripts the view asked for by
     setting $page_scripts before the header, e.g.
         $page_scripts = [asset('js/customers.js')]; -->
<script src="<?= e(asset('js/app.js')) ?>"></script>

<?php /* Chart.js and its wiring, only on the screens that draw something — a
         page asks for them with $page_charts = true before the header. The
         library is 200 KB, and most screens are tables. charts.js follows the
         library and precedes the module scripts, so a module file can call
         window.initCharts() on markup it injects. */ ?>
<?php if (!empty($page_charts)): ?>
<script src="<?= e(asset('plugins/chartjs/chart.umd.js')) ?>"></script>
<script src="<?= e(asset('js/charts.js')) ?>"></script>
<?php endif; ?>

<?php if (!empty($page_scripts)) foreach ($page_scripts as $src): ?>
<script src="<?= e($src) ?>"></script>
<?php endforeach; ?>
</body>
</html>
