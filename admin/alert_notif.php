<?php
/**
 * Adoptly Admin Portal - Inbox & Operational Alerts
 * Dynamically queries live verified user applications across the site:
 * - Breaches (Urgent SLA deadlines)
 * - Pending (Meet & Greet holds / interview room ready)
 * - Covenants (Unsigned contracts / pending countersign)
 * - Pickups (Handover readiness & finalized pick-ups)
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/admin_helpers.php';
require_once __DIR__ . '/../database/db.php';
admin_require_login();

if (!function_exists('h')) {
    function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}
$self = basename($_SERVER['PHP_SELF']);

// ------------------------------------------------------------------
// 1. Reset handler (?reset=1)
// ------------------------------------------------------------------
if (isset($_GET['reset'])) {
    unset($_SESSION['read_alerts']);
    unset($_SESSION['resolved_alerts']);
    try {
        db_get_connection()->exec("DELETE FROM alert_states");
    } catch (Throwable $e) {}
    $_SESSION['flash'] = 'Operational alerts restored from live site data.';
    header("Location: $self");
    exit;
}

// ------------------------------------------------------------------
// 2. POST actions (Post/Redirect/Get so refresh doesn't resubmit)
// ------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $adminActor = function_exists('get_current_admin_name') ? get_current_admin_name() : 'Admin Staff';
    $msg = '';

    if ($action === 'mark_all_read') {
        $liveAlerts = db_get_operational_alerts();
        foreach ($liveAlerts as $alt) {
            $_SESSION['read_alerts'][$alt['id']] = true;
            if (function_exists('db_set_alert_state')) {
                db_set_alert_state((string)$alt['id'], 'read', $adminActor);
            }
        }
        $msg = 'All operational alerts have been marked as read.';
    } elseif ($action === 'batch_acknowledge') {
        $liveAlerts = db_get_operational_alerts();
        foreach ($liveAlerts as $alt) {
            if (($alt['severity'] ?? '') === 'critical' || ($alt['status'] ?? '') === 'unread') {
                $_SESSION['read_alerts'][$alt['id']] = true;
                if (function_exists('db_set_alert_state')) {
                    db_set_alert_state((string)$alt['id'], 'read', $adminActor);
                }
            }
        }
        $msg = 'Batch acknowledgement executed for active queue items.';
    } elseif ($action === 'mark_read') {
        $rid = trim((string)($_POST['alert_id'] ?? ''));
        if ($rid !== '') {
            $_SESSION['read_alerts'][$rid] = true;
            if (function_exists('db_set_alert_state')) {
                db_set_alert_state($rid, 'read', $adminActor, 'Marked read in Inbox');
            }
            $msg = "Alert {$rid} marked as read.";
        }
    } elseif ($action === 'resolve_alert') {
        $rid = trim((string)($_POST['alert_id'] ?? ''));
        if ($rid !== '') {
            $_SESSION['resolved_alerts'][$rid] = true;
            if (function_exists('db_set_alert_state')) {
                db_set_alert_state($rid, 'resolved', $adminActor, 'Resolved in Inbox');
            }
            $msg = "Alert {$rid} successfully resolved and archived.";
        }
    } elseif ($action === 'snooze_alert') {
        $rid = trim((string)($_POST['alert_id'] ?? ''));
        if ($rid !== '') {
            $_SESSION['read_alerts'][$rid] = true;
            if (function_exists('db_set_alert_state')) {
                db_set_alert_state($rid, 'snoozed', $adminActor, 'Snoozed for 4 hours (PHT)');
            }
            $msg = "Alert {$rid} snoozed for 4 hours.";
        }
    } elseif ($action === 'reassign_alert') {
        $rid = trim((string)($_POST['alert_id'] ?? ''));
        if ($rid !== '') {
            $_SESSION['read_alerts'][$rid] = true;
            if (function_exists('db_set_alert_state')) {
                db_set_alert_state($rid, 'assigned', 'Shelter Operations Manager', 'Escalated by ' . $adminActor);
            }
            $msg = "Alert {$rid} reassigned to Shelter Operations Manager (Quezon City HQ).";
        }
    } elseif ($action === 'logout') {
        header("Location: LOG_IN_ADMIN.php?logout=1");
        exit;
    }

    if ($msg) { $_SESSION['flash'] = $msg; }
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    header("Location: $self" . ($qs ? "?$qs" : ''));
    exit;
}

$feedback_message = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

// ------------------------------------------------------------------
// 3. Fetch live operational alerts from site database
// ------------------------------------------------------------------
$all_alerts     = db_get_operational_alerts();
$active_filter  = trim((string)($_GET['filter'] ?? 'all'));
$active_shelter = trim((string)($_GET['shelter'] ?? 'all'));
$search_query   = trim((string)($_GET['q'] ?? ''));

$alerts = array_values(array_filter($all_alerts, static function (array $item) use ($active_shelter): bool {
    if ($active_shelter === '' || strtolower($active_shelter) === 'all') {
        return true;
    }
    $bayHay = strtolower((string)($item['pet_bay'] ?? '') . ' ' . (string)($item['details'] ?? ''));
    return strpos($bayHay, strtolower($active_shelter)) !== false;
}));

$filter_types = [
    'sla'          => ['sla_breach'],
    'applications' => ['sla_breach', 'doc_verification'],
    'meet_greet'   => ['meet_greet'],
    'contracts'    => ['pending_contract'],
    'handover'     => ['ready_handover'],
];

$filtered_alerts = array_values(array_filter($alerts, function ($item) use ($active_filter, $search_query, $filter_types) {
    if (isset($filter_types[$active_filter]) && !in_array($item['type'], $filter_types[$active_filter], true)) return false;
    if ($search_query !== '') {
        $hay = strtolower($item['pet_name'].' '.$item['applicant_name'].' '.$item['details'].' '.$item['id'].' '.($item['pet_bay'] ?? '').' '.($item['assigned_to'] ?? ''));
        if (strpos($hay, strtolower($search_query)) === false) return false;
    }
    return true;
}));

// Selected alert must be one that is currently visible in the feed
$selected_alert = null;
$want = $_GET['selected_id'] ?? '';
foreach ($filtered_alerts as $a) { if ($a['id'] === $want) { $selected_alert = $a; break; } }
if (!$selected_alert && $filtered_alerts) { $selected_alert = $filtered_alerts[0]; }
$selected_alert_id = $selected_alert['id'] ?? '';

$count_type = function ($t) use ($alerts) { return count(array_filter($alerts, fn($a) => $a['type'] === $t)); };
$total_alerts_count = count($alerts);
$sla_breaches_count = $count_type('sla_breach');
$meet_greet_count   = $count_type('meet_greet');
$contracts_count    = $count_type('pending_contract');
$handover_count     = $count_type('ready_handover');
$doc_count          = $count_type('doc_verification');

$critical_sla_count = count(array_filter($alerts, fn($a) => ($a['type'] ?? '') === 'sla_breach' && ($a['severity'] ?? '') === 'critical'));
$unread_alerts_count = count(array_filter($alerts, fn($a) => ($a['status'] ?? '') === 'unread'));
$handover_bays = array_values(array_unique(array_filter(array_map(
    static fn($a) => ($a['type'] ?? '') === 'ready_handover' ? trim((string)($a['pet_bay'] ?? '')) : '',
    $alerts
))));
$sla_subtitle = $sla_breaches_count > 0
    ? ($critical_sla_count > 0 ? "{$critical_sla_count} overdue (>48h SLA)" : "{$sla_breaches_count} active within 48h SLA")
    : 'All SLAs On Track';
$meet_greet_subtitle = $meet_greet_count > 0
    ? "{$meet_greet_count} pending slot lock"
    : 'No sessions scheduled';
$contracts_subtitle = $contracts_count > 0
    ? "{$contracts_count} awaiting shelter countersign"
    : 'No unsigned contracts';
$handover_subtitle = $handover_count > 0
    ? (count($handover_bays) . ' shelter ' . (count($handover_bays) === 1 ? 'bay' : 'bays') . ' active')
    : 'No pending pickups';

// Helper to build query strings preserving active filter, shelter, and search
$buildAlertQuery = static function (array $overrides = []) use ($active_filter, $active_shelter, $search_query): string {
    $params = [
        'filter' => $active_filter,
        'shelter' => $active_shelter,
        'q' => $search_query,
    ];
    foreach ($overrides as $k => $v) {
        if ($v === null || $v === '') {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    return '?' . http_build_query($params);
};

$currentPostAction = $self . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
$canAccessStaffSettings = function_exists('admin_can_access_page') && admin_can_access_page('STAFF_ACCESS_AND_ROLE_PERMISSION.php');
$alertProfileHref = $canAccessStaffSettings ? 'STAFF_ACCESS_AND_ROLE_PERMISSION.php' : 'v1_dashboard.php#my-access';

// ------------------------------------------------------------------
// 4. UI config
// ------------------------------------------------------------------
$kpis = [
  ['Urgent SLA Deadlines', 'High Priority', "$sla_breaches_count Breaches", 'Applications pending > 48h without review', 'bg-[#E05A4F]', 'bg-[#FFE1DD] text-[#E05A4F]', 'text-[#E05A4F]', $sla_subtitle, 'Immediate Action', 'sla'],
  ['Meet & Greet Holds', 'Needs Action', "$meet_greet_count Pending", 'Virtual room invites pending counselor slot lock', 'bg-amber-500', 'bg-amber-50 text-amber-700', 'text-[#1F1F1F]', $meet_greet_subtitle, 'Video Rooms Ready', 'meet_greet'],
  ['Unsigned Contracts', 'Countersign', "$contracts_count Covenants", 'Adopter signed, awaiting shelter executive sign', 'bg-sky-500', 'bg-sky-50 text-sky-700', 'text-[#1F1F1F]', $contracts_subtitle, 'e-Vault Ready', 'contracts'],
  ['Handover Readiness', 'Ready', "$handover_count Pickups", 'Health clearances verified, ready at bay', 'bg-emerald-500', 'bg-emerald-50 text-emerald-700', 'text-[#1F1F1F]', $handover_subtitle, 'Clearances Active', 'handover'],
];
$kpi_footer_color = ['text-[#E05A4F]', 'text-amber-600', 'text-sky-600', 'text-emerald-600'];

$chips = [
  'all' => "All Alerts ($total_alerts_count)",
  'sla' => "Urgent SLA Breaches ($sla_breaches_count)",
  'applications' => "Applications Review (" . ($sla_breaches_count + $doc_count) . ")",
  'meet_greet' => "Meet & Greet Requests ($meet_greet_count)",
  'contracts' => "Pending Contracts ($contracts_count)",
  'handover' => "Ready for Handover ($handover_count)",
];

$dot = [
  'warning' => 'bg-amber-500', 'info' => 'bg-sky-500', 'neutral' => 'bg-neutral-400', 'success' => 'bg-emerald-500',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Adoptly Admin Portal - Inbox &amp; Operational Alerts</title>
  <link href="../assets/vendor/fonts/fonts.css" rel="stylesheet">
  <script src="../assets/vendor/tailwindcss.js"></script>
  <script>
    tailwind.config = { theme: { extend: { fontFamily: {
      sans: ['Plus Jakarta Sans', 'Poppins', 'sans-serif'],
      display: ['Poppins', 'Plus Jakarta Sans', 'sans-serif']
    } } } }
  </script>
  <style>
    body { background-color:#FCF9F8; color:#1F1F1F; font-family:'Plus Jakarta Sans',sans-serif; }
    .custom-scrollbar::-webkit-scrollbar { width:6px; height:6px; }
    .custom-scrollbar::-webkit-scrollbar-track { background:#F6F3F2; }
    .custom-scrollbar::-webkit-scrollbar-thumb { background:#D9D2D0; border-radius:9999px; }
    .line-clamp-2 { display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
  </style>
</head>
<body class="min-h-screen flex flex-col">
<div class="flex flex-1 w-full min-h-screen">

  <!-- SIDEBAR -->
  <?php require __DIR__ . '/admin_sidebar.php'; ?>

  <!-- MAIN -->
  <div class="pl-64 flex-1 flex flex-col min-w-0">

    <header class="h-16 bg-white border-b border-[#EAE5E3] sticky top-0 z-20 flex items-center justify-between px-8">
      <div class="flex items-center space-x-2 text-xs font-medium text-neutral-500">
        <span class="text-neutral-400 uppercase tracking-wider font-bold">Admin Portal</span>
        <span>&rsaquo;</span><span>Adoption Management</span><span>&rsaquo;</span>
        <span class="text-[#E05A4F] font-semibold">Inbox &amp; Alerts</span>
      </div>

      <div class="flex items-center space-x-4">
        <form method="GET" action="" class="relative">
          <input type="hidden" name="filter" value="<?= h($active_filter) ?>">
          <input type="hidden" name="shelter" value="<?= h($active_shelter) ?>">
          <input type="text" name="q" value="<?= h($search_query) ?>" placeholder="Search alerts, pets, adopters..."
                 class="w-64 pl-3 pr-8 py-1.5 text-xs rounded-lg border border-[#EAE5E3] bg-[#FCF9F8] focus:outline-none focus:border-[#E05A4F] focus:bg-white transition">
          <?php if ($search_query !== ''): ?>
            <a href="<?= h($buildAlertQuery(['q' => null])) ?>" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-neutral-400 hover:text-neutral-700 text-sm">&times;</a>
          <?php endif; ?>
        </form>

        <div class="relative" id="alertBellContainer">
          <button type="button" id="alertBellBtn" aria-haspopup="true" aria-expanded="false" aria-controls="alertBellDropdown" aria-label="Toggle quick notifications menu" class="p-2 text-neutral-500 hover:text-neutral-800 rounded-lg hover:bg-neutral-100 transition relative cursor-pointer">
            <svg class="w-5 h-5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
            <?php if ($unread_alerts_count > 0): ?><span class="absolute top-1 right-1 w-2.5 h-2.5 bg-[#E05A4F] rounded-full ring-2 ring-white"></span><?php endif; ?>
          </button>
          <div id="alertBellDropdown" class="hidden absolute right-0 mt-2 w-80 sm:w-96 bg-white rounded-xl border border-[#EAE5E3] shadow-xl z-40 overflow-hidden">
            <div class="px-4 py-3 bg-[#FCF9F8] border-b border-[#EAE5E3] flex items-center justify-between gap-2">
              <div class="flex items-center gap-2">
                <span class="text-xs font-bold text-neutral-900">Operational Notifications</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold <?= $unread_alerts_count > 0 ? 'bg-[#FFE1DD] text-[#E05A4F]' : 'bg-emerald-50 text-emerald-700' ?>"><?= (int)$unread_alerts_count ?> unread</span>
              </div>
              <?php if ($unread_alerts_count > 0): ?>
              <form method="POST" action="<?= h($currentPostAction) ?>" class="inline">
                <input type="hidden" name="action" value="mark_all_read">
                <button type="submit" class="text-[11px] font-bold text-[#E05A4F] hover:underline cursor-pointer">Mark all read</button>
              </form>
              <?php endif; ?>
            </div>
            <div class="max-h-72 overflow-y-auto divide-y divide-[#F6F3F2] custom-scrollbar">
              <?php $bellPreviewItems = array_slice($alerts, 0, 5); ?>
              <?php if (empty($bellPreviewItems)): ?>
              <div class="px-4 py-6 text-center text-xs text-neutral-400">All operational queues are clear.</div>
              <?php else: ?>
              <?php foreach ($bellPreviewItems as $bItem):
                $bUnread = (($bItem['status'] ?? '') === 'unread');
                $bSev = (string)($bItem['severity'] ?? 'info');
                $bDotCls = $bSev === 'critical' ? 'bg-[#E05A4F]' : ($dot[$bSev] ?? 'bg-sky-500');
              ?>
              <a href="<?= h($buildAlertQuery(['selected_id' => $bItem['id']])) ?>" class="flex items-start gap-3 px-4 py-3 hover:bg-[#FCF9F8] transition-colors <?= $bUnread ? 'bg-[#FFF5F4]/50' : '' ?>">
                <span class="w-2 h-2 rounded-full mt-1.5 shrink-0 <?= $bDotCls ?>"></span>
                <div class="min-w-0 flex-1">
                  <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-neutral-900 truncate"><?= h($bItem['pet_name'] . ' — ' . $bItem['applicant_name']) ?></span>
                    <span class="text-[10px] font-mono text-neutral-400 shrink-0"><?= h($bItem['time_ago'] ?? '') ?></span>
                  </div>
                  <p class="text-[11px] text-neutral-500 line-clamp-2 mt-0.5"><?= h($bItem['details'] ?? '') ?></p>
                </div>
              </a>
              <?php endforeach; ?>
              <?php endif; ?>
            </div>
            <div class="px-4 py-2.5 bg-[#FCF9F8] border-t border-[#EAE5E3] flex items-center justify-between text-[11px]">
              <a href="<?= h($buildAlertQuery(['filter' => 'sla'])) ?>" class="font-semibold text-[#E05A4F] hover:underline">Urgent SLAs (<?= (int)$sla_breaches_count ?>)</a>
              <a href="<?= h($buildAlertQuery(['filter' => 'all', 'selected_id' => null])) ?>" class="font-semibold text-neutral-600 hover:text-neutral-900">View all <?= (int)$total_alerts_count ?> alerts &rarr;</a>
            </div>
          </div>
        </div>

        <a href="<?= h($alertProfileHref) ?>" class="flex items-center space-x-3 border-l border-neutral-200 pl-4 hover:opacity-80 transition-opacity" title="<?= $canAccessStaffSettings ? 'Staff Access Settings' : 'Active Staff Profile' ?>">
          <div class="text-right leading-tight">
            <div class="text-xs font-semibold text-neutral-800"><?= h(get_current_admin_name()) ?></div>
            <div class="text-[10px] text-neutral-400"><?= h(get_current_admin_role()) ?></div>
          </div>
          <div class="w-8 h-8 rounded-full bg-[#FFE1DD] text-[#E05A4F] font-bold text-xs flex items-center justify-center border border-[#E05A4F]/20"><?= h(get_logged_in_admin_profile()['initials']) ?></div>
        </a>
      </div>
    </header>

    <?php if ($feedback_message !== ''): ?>
      <div class="mx-8 mt-4 p-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-xs flex items-center justify-between shadow-sm">
        <span class="font-medium"><?= h($feedback_message) ?></span>
        <button type="button" onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-800 font-bold">&times;</button>
      </div>
    <?php endif; ?>

    <main class="flex-1 p-8 space-y-6">

      <!-- Title + actions -->
      <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <div class="flex items-center space-x-3">
            <span class="w-2.5 h-2.5 rounded-full bg-[#E05A4F] animate-ping"></span>
            <h1 class="text-2xl font-bold tracking-tight">Inbox &amp; Operational Alerts</h1>
            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase tracking-wider bg-[#FFE1DD] text-[#E05A4F]">Live Queue</span>
          </div>
          <p class="text-xs text-neutral-500 mt-1 max-w-2xl">Central triage hub for high-priority adoption events, time-sensitive SLA breaches, applicant document verification, and scheduled meet &amp; greet approvals for verified users.</p>
        </div>

        <div class="flex items-center space-x-3 flex-wrap gap-y-2">
          <form method="GET" action="<?= h($self) ?>" class="inline-flex">
            <input type="hidden" name="filter" value="<?= h($active_filter) ?>">
            <?php if ($search_query !== ''): ?>
              <input type="hidden" name="q" value="<?= h($search_query) ?>">
            <?php endif; ?>
            <select name="shelter" onchange="this.form.submit()" class="text-xs rounded-lg border border-[#EAE5E3] bg-white px-3 py-2 text-neutral-700 font-medium focus:outline-none focus:border-[#E05A4F] cursor-pointer">
              <option value="all" <?= strtolower($active_shelter) === 'all' ? 'selected' : '' ?>>All Philippine Shelters</option>
              <option value="Quezon City" <?= strcasecmp($active_shelter, 'Quezon City') === 0 ? 'selected' : '' ?>>Quezon City Central Shelter</option>
              <option value="Makati" <?= strcasecmp($active_shelter, 'Makati') === 0 ? 'selected' : '' ?>>Makati Companion Animal Hub</option>
              <option value="Cebu" <?= strcasecmp($active_shelter, 'Cebu') === 0 ? 'selected' : '' ?>>Cebu City Rescue Sanctuary</option>
              <option value="Davao" <?= strcasecmp($active_shelter, 'Davao') === 0 ? 'selected' : '' ?>>Davao Paws Care Annex</option>
            </select>
          </form>
          <a href="?reset=1" class="px-3 py-2 text-xs font-semibold rounded-lg border border-dashed border-[#EAE5E3] text-neutral-500 hover:bg-neutral-50 transition" title="Restore live alerts">Reset Live Queue</a>
          <form method="POST" action="<?= h($currentPostAction) ?>">
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" class="px-3 py-2 text-xs font-semibold rounded-lg border border-[#EAE5E3] bg-white text-neutral-700 hover:bg-neutral-50 transition shadow-sm">&#10003; Mark All Read</button>
          </form>
          <form method="POST" action="<?= h($currentPostAction) ?>">
            <input type="hidden" name="action" value="batch_acknowledge">
            <button type="submit" class="px-3.5 py-2 text-xs font-semibold rounded-lg bg-[#E05A4F] hover:bg-[#C94B41] text-white transition shadow-sm">Batch Acknowledge</button>
          </form>
        </div>
      </div>

      <!-- KPI cards (interactive, click to filter) -->
      <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <?php foreach ($kpis as $i => $k): 
            $is_kpi_active = ($active_filter === $k[9]); ?>
          <a href="<?= h($buildAlertQuery(['filter' => $k[9]])) ?>" class="bg-white rounded-xl border <?= $is_kpi_active ? 'border-[#E05A4F] ring-2 ring-[#E05A4F]/20 shadow-md' : 'border-[#EAE5E3]' ?> p-4 relative overflow-hidden shadow-sm hover:shadow transition block">
            <div class="absolute top-0 inset-x-0 h-1 <?= $k[4] ?>"></div>
            <div class="flex items-center justify-between mb-2">
              <span class="text-[11px] font-bold uppercase tracking-wider text-neutral-400"><?= h($k[0]) ?></span>
              <span class="px-2 py-0.5 rounded text-[10px] font-bold <?= $k[5] ?>"><?= h($k[1]) ?></span>
            </div>
            <span class="text-2xl font-extrabold font-display <?= $k[6] ?>"><?= h($k[2]) ?></span>
            <p class="text-xs text-neutral-500 mt-1"><?= h($k[3]) ?></p>
            <div class="mt-3 pt-2.5 border-t border-[#F6F3F2] flex items-center justify-between text-[11px] text-neutral-500">
              <span><?= h($k[7]) ?></span>
              <span class="<?= $kpi_footer_color[$i] ?> font-semibold"><?= h($k[8]) ?> &rarr;</span>
            </div>
          </a>
        <?php endforeach; ?>
      </div>

      <!-- Filter chips -->
      <div class="flex items-center space-x-2 overflow-x-auto pb-1 text-xs font-semibold custom-scrollbar">
        <?php foreach ($chips as $key => $label): ?>
          <a href="<?= h($buildAlertQuery(['filter' => $key])) ?>"
             class="px-3.5 py-1.5 rounded-full whitespace-nowrap transition <?= $active_filter === $key ? 'bg-[#E05A4F] text-white shadow-sm' : 'bg-white border border-[#EAE5E3] text-neutral-600 hover:bg-neutral-50' ?>">
            <?= h($label) ?>
          </a>
        <?php endforeach; ?>
      </div>

      <!-- Feed + dossier -->
      <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

        <!-- Left Feed -->
        <div class="lg:col-span-7 space-y-3">
          <?php if (empty($filtered_alerts)): ?>
            <div class="bg-white rounded-xl border border-[#EAE5E3] p-12 text-center shadow-sm">
              <h3 class="text-sm font-bold text-neutral-800">Inbox Zero Reached</h3>
              <p class="text-xs text-neutral-500 mt-1">No operational alerts matching your current filter criteria.</p>
              <a href="<?= h($self) ?>" class="mt-4 inline-block px-3 py-1.5 text-xs font-semibold rounded-lg bg-[#E05A4F] text-white">Reset Filters</a>
            </div>
          <?php else: foreach ($filtered_alerts as $alert):
              $is_sel = ($alert['id'] === $selected_alert_id); ?>
            <div class="bg-white rounded-xl border <?= $is_sel ? 'border-[#E05A4F] ring-2 ring-[#E05A4F]/10' : 'border-[#EAE5E3]' ?> p-4 shadow-sm hover:border-[#E05A4F]/50 transition">
              <div class="flex items-start space-x-3">
                <div class="mt-1">
                  <?php if ($alert['severity'] === 'critical'): ?>
                    <span class="flex h-2.5 w-2.5 relative">
                      <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-[#E05A4F] opacity-75"></span>
                      <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-[#E05A4F]"></span>
                    </span>
                  <?php else: ?>
                    <span class="inline-flex rounded-full h-2.5 w-2.5 <?= $dot[$alert['severity']] ?? 'bg-neutral-400' ?>"></span>
                  <?php endif; ?>
                </div>

                <div class="flex-1 min-w-0">
                  <div class="flex items-center gap-2 flex-wrap">
                    <span class="text-xs <?= $alert['status'] === 'unread' ? 'font-extrabold' : 'font-semibold' ?> text-neutral-800"><?= h($alert['category_label']) ?></span>
                    <span class="text-[10px] text-neutral-400">&bull; <?= h($alert['time_ago']) ?></span>
                    <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-[#F6F3F2] text-neutral-500"><?= h($alert['id']) ?></span>
                    <?php if ($alert['status'] === 'unread'): ?>
                      <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-[#FFE1DD] text-[#E05A4F]">NEW</span>
                    <?php elseif ($alert['status'] === 'snoozed'): ?>
                      <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">SNOOZED</span>
                    <?php endif; ?>
                    <?php if (!empty($alert['assigned_to']) && strcasecmp(trim((string)$alert['assigned_to']), 'Unassigned') !== 0): ?>
                      <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 border border-sky-200">Assigned: <?= h($alert['assigned_to']) ?></span>
                    <?php endif; ?>
                  </div>

                  <div class="text-xs text-neutral-700 font-semibold mt-1">
                    Applicant: <span class="text-neutral-900"><?= h($alert['applicant_name']) ?></span>
                    <span class="inline-flex items-center px-1.5 py-0.2 rounded text-[9px] font-bold bg-[#FFE1DD] text-[#E05A4F] border border-[#E05A4F]/20 ml-1">VERIFIED USER</span>
                    &rarr;
                    Target: <span class="text-[#E05A4F] font-bold"><?= h($alert['pet_name']) ?></span> (<?= h($alert['pet_bay']) ?>)
                  </div>

                  <p class="text-xs text-neutral-500 mt-1 line-clamp-2"><?= h($alert['details']) ?></p>

                  <div class="mt-3 pt-2.5 border-t border-[#F6F3F2] flex items-center justify-between gap-2 flex-wrap text-xs">
                    <span class="text-[11px] font-medium text-neutral-500">Status: <strong class="text-neutral-700"><?= h($alert['sla_status']) ?></strong></span>

                    <div class="flex items-center space-x-2">
                      <a href="<?= h($buildAlertQuery(['selected_id' => $alert['id']])) ?>"
                         class="px-2.5 py-1 rounded text-xs font-semibold <?= $is_sel ? 'bg-[#FFE1DD] text-[#E05A4F]' : 'text-neutral-600 hover:bg-neutral-100' ?>">
                        <?= $is_sel ? 'Inspecting' : 'View Details' ?>
                      </a>

                      <!-- Primary action navigates directly to the target operational page -->
                      <a href="<?= h($alert['action_link']) ?>" class="px-3 py-1 rounded bg-[#E05A4F] hover:bg-[#C94B41] text-white font-semibold text-xs transition">
                        <?= h($alert['primary_action']) ?>
                      </a>

                      <!-- Archive / resolve action -->
                      <form method="POST" action="<?= h($currentPostAction) ?>" onsubmit="return confirm('Resolve and archive <?= h($alert['id']) ?>?');">
                        <input type="hidden" name="action" value="resolve_alert">
                        <input type="hidden" name="alert_id" value="<?= h($alert['id']) ?>">
                        <button type="submit" class="px-2.5 py-1 rounded border border-[#EAE5E3] text-neutral-600 hover:bg-neutral-50 font-semibold text-xs transition">Resolve</button>
                      </form>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          <?php endforeach; endif; ?>
        </div>

        <!-- Right Dossier Inspection Column -->
        <div class="lg:col-span-5 sticky top-24">
          <?php if ($selected_alert): ?>
            <div class="bg-white rounded-xl border border-[#EAE5E3] p-6 shadow-sm relative overflow-hidden">
              <div class="absolute top-0 inset-x-0 h-1.5 bg-[#E05A4F]"></div>

              <div class="flex items-center justify-between pb-4 border-b border-[#F6F3F2]">
                <div>
                  <span class="text-[10px] font-bold uppercase tracking-wider text-neutral-400">Selected Triage Dossier</span>
                  <h2 class="text-base font-bold text-neutral-900"><?= h($selected_alert['category_label']) ?></h2>
                </div>
                <span class="font-mono text-xs px-2 py-0.5 rounded bg-[#F6F3F2] text-neutral-600 font-semibold"><?= h($selected_alert['id']) ?></span>
              </div>

              <div class="mt-4 p-3.5 bg-[#FCF9F8] border border-[#EAE5E3] rounded-lg flex items-center space-x-3">
                <img src="<?= h(get_admin_pet_image($selected_alert['pet_name'])) ?>" alt="<?= h($selected_alert['pet_name']) ?>" class="w-12 h-12 rounded-lg object-cover border border-[#EAE5E3] shadow-sm flex-shrink-0">
                <div class="min-w-0 flex-1">
                  <div class="flex items-center justify-between">
                    <h4 class="text-xs font-bold text-neutral-900"><?= h($selected_alert['pet_name']) ?></h4>
                    <span class="text-[10px] font-semibold text-neutral-500"><?= h($selected_alert['pet_bay']) ?></span>
                  </div>
                  <p class="text-[11px] text-neutral-500 truncate"><?= h($selected_alert['pet_meta']) ?></p>
                </div>
              </div>

              <div class="mt-4 space-y-3 text-xs">
                <div>
                  <div class="text-[11px] font-semibold text-neutral-400 uppercase tracking-wider">Applicant Dossier</div>
                  <div class="flex items-center gap-1.5 mt-0.5">
                    <span class="text-neutral-900 font-bold"><?= h($selected_alert['applicant_name']) ?></span>
                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-[#FFE1DD] text-[#E05A4F] border border-[#E05A4F]/20">VERIFIED USER</span>
                  </div>
                  <div class="text-neutral-500 text-[11px]"><?= h($selected_alert['applicant_email']) ?> &bull; <?= h($selected_alert['applicant_phone']) ?></div>
                </div>
                <div>
                  <div class="text-[11px] font-semibold text-neutral-400 uppercase tracking-wider">Operational Pipeline Stage</div>
                  <div class="inline-block mt-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-[#FFE1DD] text-[#E05A4F]"><?= h($selected_alert['stage']) ?></div>
                </div>
                <div>
                  <div class="text-[11px] font-semibold text-neutral-400 uppercase tracking-wider">Time Critical SLA Status</div>
                  <div class="text-neutral-700 font-medium mt-0.5"><?= h($selected_alert['sla_status']) ?></div>
                </div>
                <?php if (!empty($selected_alert['assigned_to']) && strcasecmp(trim((string)$selected_alert['assigned_to']), 'Unassigned') !== 0): ?>
                <div>
                  <div class="text-[11px] font-semibold text-neutral-400 uppercase tracking-wider">Assigned Operator</div>
                  <div class="inline-flex items-center mt-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-sky-50 text-sky-700 border border-sky-200"><?= h($selected_alert['assigned_to']) ?></div>
                </div>
                <?php endif; ?>
                <div>
                  <div class="text-[11px] font-semibold text-neutral-400 uppercase tracking-wider">Supervisor Notes &amp; Instructions</div>
                  <p class="text-neutral-600 mt-1 leading-relaxed bg-[#FCF9F8] p-3 rounded-lg border border-[#EAE5E3]"><?= h($selected_alert['details']) ?></p>
                </div>
              </div>

              <div class="mt-6 pt-4 border-t border-[#F6F3F2] space-y-2">
                <a href="<?= h($selected_alert['action_link']) ?>" class="block w-full py-2.5 rounded-lg bg-[#E05A4F] hover:bg-[#C94B41] text-white font-bold text-xs shadow-sm transition text-center">
                  <?= h($selected_alert['primary_action']) ?> &rarr;
                </a>
                <?php if (($selected_alert['status'] ?? '') === 'unread'): ?>
                <form method="POST" action="<?= h($currentPostAction) ?>">
                  <input type="hidden" name="action" value="mark_read">
                  <input type="hidden" name="alert_id" value="<?= h($selected_alert['id']) ?>">
                  <button type="submit" class="w-full py-2 rounded-lg border border-[#EAE5E3] bg-[#FCF9F8] hover:bg-neutral-100 text-neutral-700 text-xs font-semibold transition">&#10003; Mark Alert as Read</button>
                </form>
                <?php endif; ?>
                <div class="flex items-center space-x-2">
                  <form method="POST" action="<?= h($currentPostAction) ?>" class="flex-1" onsubmit="return confirm('Resolve and archive <?= h($selected_alert['id']) ?>?');">
                    <input type="hidden" name="action" value="resolve_alert">
                    <input type="hidden" name="alert_id" value="<?= h($selected_alert['id']) ?>">
                    <button type="submit" class="w-full py-2 rounded-lg border border-[#EAE5E3] bg-white hover:bg-neutral-50 text-neutral-700 text-xs font-semibold transition">Mark Resolved</button>
                  </form>
                  <form method="POST" action="<?= h($currentPostAction) ?>" class="flex-1">
                    <input type="hidden" name="action" value="snooze_alert">
                    <input type="hidden" name="alert_id" value="<?= h($selected_alert['id']) ?>">
                    <button type="submit" class="w-full py-2 rounded-lg border border-[#EAE5E3] bg-white hover:bg-neutral-50 text-neutral-600 text-xs font-semibold transition" title="Snooze reminder">Snooze (4h)</button>
                  </form>
                  <form method="POST" action="<?= h($currentPostAction) ?>" class="flex-1">
                    <input type="hidden" name="action" value="reassign_alert">
                    <input type="hidden" name="alert_id" value="<?= h($selected_alert['id']) ?>">
                    <button type="submit" class="w-full py-2 rounded-lg border border-[#EAE5E3] bg-white hover:bg-neutral-50 text-neutral-600 text-xs font-semibold transition" title="Notify supervisor">Reassign</button>
                  </form>
                </div>
              </div>

              <div class="mt-4 p-2.5 rounded-lg bg-amber-50/70 border border-amber-200/60 text-[11px] text-amber-800 flex items-center justify-between">
                <span>Shelter Supervisor Dispatch:</span>
                <a href="tel:+639175550199" class="font-bold underline hover:text-amber-900">+63 917 555 0199</a>
              </div>
            </div>
          <?php else: ?>
            <div class="bg-white rounded-xl border border-[#EAE5E3] p-8 text-center text-xs text-neutral-400">
              Select an alert from the feed to view inspection details and execute next actions.
            </div>
          <?php endif; ?>
        </div>

      </div>
    </main>
  </div>
</div>
<script>
(function () {
  const bellBtn = document.getElementById('alertBellBtn');
  const bellMenu = document.getElementById('alertBellDropdown');
  const bellWrap = document.getElementById('alertBellContainer');
  if (!bellBtn || !bellMenu) return;

  function setBellOpen(open) {
    bellMenu.classList.toggle('hidden', !open);
    bellBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  bellBtn.addEventListener('click', function (e) {
    e.stopPropagation();
    setBellOpen(bellMenu.classList.contains('hidden'));
  });

  document.addEventListener('click', function (e) {
    if (!bellMenu.classList.contains('hidden') && bellWrap && !bellWrap.contains(e.target)) {
      setBellOpen(false);
    }
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !bellMenu.classList.contains('hidden')) {
      setBellOpen(false);
      bellBtn.focus();
    }
  });
})();
</script>
</body>
</html>
