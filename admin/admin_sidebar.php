<?php
require_once __DIR__ . '/admin_helpers.php';
if (function_exists('admin_require_login')) {
    admin_require_login();
}
$alertBadgeNum = function_exists('get_admin_alert_badge_count') ? get_admin_alert_badge_count() : 0;
$alertBadge = $alertBadgeNum > 0 ? (string)$alertBadgeNum : null;
$sidebarDbOnline = false;
$sidebarDbLatencyMs = 0;
try {
    $sbPingStart = microtime(true);
    if (function_exists('db_get_connection')) {
        $sbPdo = db_get_connection();
        $sbPdo->query('SELECT 1');
        $sidebarDbOnline = true;
        $sidebarDbLatencyMs = max(1, (int)round((microtime(true) - $sbPingStart) * 1000));
    }
} catch (Throwable $_) {
    $sidebarDbOnline = false;
}
$currentAdminPage = basename($_SERVER['PHP_SELF'] ?? '');
$childPageParentMap = [
    'ADD_PET_LISTING.php' => 'PET_LISTING_V1.php',
    'Provision_New_Staff_Account_V1.php' => 'STAFF_ACCESS_AND_ROLE_PERMISSION.php',
];
$effectiveAdminPage = $childPageParentMap[$currentAdminPage] ?? $currentAdminPage;
$currentAdminTab = (string)($_GET['tab'] ?? '');
$adminNavigation = [
    'Main' => [
        ['v1_dashboard.php', 'Dashboard / Overview', 'grid_view', null],
        ['alert_notif.php', 'Alert Notifications', 'inbox', $alertBadge],
    ],
    'Adoption Management' => [
        ['ADOPTION_REVIEW_V1.php', 'Applications Review', 'rate_review', null],
        ['Meet_and_Greet_V1.php', 'Meet & Greets', 'handshake', null],
        ['Adoption_Contracts.php', 'Adoption Contracts', 'description', null],
        ['READY_FOR_ADOPTION_V1.php', 'Ready for Adoption', 'check_circle', null],
    ],
    'Pet Management' => [
        ['PET_LISTING_V1.php', 'Pet Listings', 'format_list_bulleted', null],
        ['INTAKE_AND_HEALTH_MANAGEMENT_V1.php', 'Intake & Health', 'medical_services', null],
    ],
    'User & Partner Management' => [
        ['Adopters_and_User_Management_V1.php', 'Manage Users', 'groups', null],
        ['STAFF_ACCESS_AND_ROLE_PERMISSION.php', 'Staff Access', 'badge', null],
    ],
    'Analytics & Reports' => [
        ['ADOPTION_METRICS_V1.php', 'Adoption Metrics', 'analytics', null],
        ['ADOPTION_METRICS_V1.php?tab=export', 'Export Reports', 'file_download', null],
    ],
];
?>
<style>
  @import url('../assets/vendor/fonts/material-symbols.css');
  .material-symbols-outlined {
    font-family: 'Material Symbols Outlined';
    font-weight: normal;
    font-style: normal;
    line-height: 1;
    letter-spacing: normal;
    text-transform: none;
    white-space: nowrap;
    direction: ltr;
    font-feature-settings: 'liga';
    -webkit-font-smoothing: antialiased;
    font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 20;
  }
</style>
<aside class="fixed left-0 top-0 z-30 flex h-screen w-64 flex-shrink-0 select-none flex-col justify-between border-r border-slate-200 bg-white">
  <div class="flex flex-col overflow-y-auto">
    <a href="../Html/index.html" title="Adoptly Home (Public Website)" class="flex h-16 items-center gap-3 border-b border-slate-100 px-6 hover:bg-slate-50 transition-colors">
      <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#FDF2F0] text-[#E05A4F]">
        <span class="material-symbols-outlined text-[24px]">pets</span>
      </div>
      <div class="flex flex-col">
        <span class="text-[15px] font-bold leading-none tracking-tight text-slate-900">ADOPTLY</span>
        <span class="mt-0.5 text-[10px] font-semibold uppercase tracking-widest text-[#E05A4F]">Admin Portal</span>
      </div>
    </a>

    <nav class="space-y-6 px-3 py-4 text-[13px]" aria-label="Admin navigation">
      <?php foreach ($adminNavigation as $section => $items):
        $visibleItems = array_values(array_filter($items, static function ($it): bool {
          return !function_exists('admin_can_access_page') || admin_can_access_page($it[0]);
        }));
        if (empty($visibleItems)) {
          continue;
        }
      ?>
        <div>
          <div class="mb-1.5 px-3 text-[11px] font-bold uppercase tracking-wider text-slate-400"><?= htmlspecialchars($section, ENT_QUOTES, 'UTF-8') ?></div>
          <div class="space-y-0.5">
            <?php foreach ($visibleItems as [$href, $label, $icon, $badge]):
              if ($href === 'ADOPTION_METRICS_V1.php?tab=export') {
                $active = ($effectiveAdminPage === 'ADOPTION_METRICS_V1.php' && $currentAdminTab === 'export');
              } elseif ($href === 'ADOPTION_METRICS_V1.php') {
                $active = ($effectiveAdminPage === 'ADOPTION_METRICS_V1.php' && $currentAdminTab !== 'export');
              } else {
                $active = ($effectiveAdminPage === $href);
              }
            ?>
              <a
                href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>"
                class="<?= $active ? 'flex items-center gap-3 rounded-lg bg-[#E05A4F] px-3 py-2 font-medium text-white shadow-sm transition-all' : 'flex items-center gap-3 rounded-lg px-3 py-2 font-medium text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900' ?>"
                <?= $active ? 'aria-current="page"' : '' ?>
              >
                <span class="material-symbols-outlined text-[20px] <?= $active ? 'text-white' : 'text-slate-400' ?>"><?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?></span>
                <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
                <?php if ($badge !== null): ?>
                  <span class="ml-auto rounded px-1.5 py-0.5 text-[11px] font-semibold <?= $active ? 'bg-white/20 text-white' : 'bg-[#FDF2F0] text-[#E05A4F]' ?>"><?= htmlspecialchars($badge, ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </nav>
  </div>

  <div class="space-y-2 border-t border-slate-200 bg-slate-50/70 p-3">
    <div class="flex items-center justify-between rounded-lg border border-slate-200/80 bg-white px-3 py-2 text-[11px]" title="<?= $sidebarDbOnline ? ('Connected to local XAMPP MySQL (adoptly_db) — ping ' . $sidebarDbLatencyMs . 'ms') : 'Local MySQL connection unavailable' ?>">
      <div class="flex items-center gap-2">
        <span class="h-2 w-2 rounded-full <?= $sidebarDbOnline ? 'animate-pulse bg-emerald-500' : 'bg-amber-500' ?>"></span>
        <span class="font-medium text-slate-700"><?= $sidebarDbOnline ? 'Local DB Online' : 'DB Offline' ?></span>
      </div>
      <span class="font-mono font-semibold <?= $sidebarDbOnline ? 'text-emerald-600' : 'text-amber-600' ?>"><?= $sidebarDbOnline ? ($sidebarDbLatencyMs . 'ms') : 'ERR' ?></span>
    </div>
    <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-[13px] font-medium text-slate-600 transition-colors hover:bg-white hover:text-[#E05A4F]" href="LOG_IN_ADMIN.php?logout=1">
      <span class="material-symbols-outlined text-[18px] text-[#E05A4F]">logout</span>
      <span>Admin Sign Out</span>
    </a>
  </div>
</aside>
<script>
(function () {
  if (window.__adoptlyAdminCmdKBound) return;
  window.__adoptlyAdminCmdKBound = true;

  function findAdminSearchInput() {
    const selectors = [
      'header input[type="search"]',
      'header input[name="search"]',
      'header input[name="q"]',
      'header input[type="text"]',
      '#petTableSearchInput',
      '#appointment_search_input',
      'input[name="search"]',
      'input[name="q"]'
    ];
    for (let i = 0; i < selectors.length; i++) {
      const el = document.querySelector(selectors[i]);
      if (el && el.offsetParent !== null && !el.disabled) {
        return el;
      }
    }
    return null;
  }

  document.addEventListener('keydown', function (e) {
    if (e.defaultPrevented) return;
    if ((e.metaKey || e.ctrlKey) && String(e.key || '').toLowerCase() === 'k') {
      const input = findAdminSearchInput();
      if (input) {
        e.preventDefault();
        input.focus();
        if (typeof input.select === 'function') {
          input.select();
        }
      }
    }
  });

  // Make clicking any ⌘K badge focus its paired search input
  document.addEventListener('click', function (e) {
    const el = e.target;
    if (!el || el.children.length > 0) return;
    if ((el.textContent || '').trim() === '⌘K') {
      const parentForm = el.closest('form') || el.parentElement;
      const input = (parentForm && parentForm.querySelector('input[type="text"], input[type="search"]')) || findAdminSearchInput();
      if (input) {
        input.focus();
        if (typeof input.select === 'function') input.select();
      }
    }
  });
})();
</script>
<script src="../Js/lazy-load.js" async></script>
