<?php 
header('Content-Type: text/html; charset=UTF-8'); 
require_once __DIR__ . '/admin_helpers.php';
admin_require_login();

$metricsTab = strtolower(trim((string)($_GET['tab'] ?? 'metrics')));
if ($metricsTab === 'audit' || $metricsTab === 'export' || isset($_GET['export'])) {
    admin_require_permission('audit_export', 'Security Audit Log & Exports');
} else {
    admin_require_permission(['audit_export', 'pipeline_approval'], 'Adoption Metrics & Analytics');
}

$pdoMetrics = db_get_connection();
$filterHub = trim((string)($_GET['hub'] ?? 'all'));
$filterSpecies = trim((string)($_GET['species'] ?? 'all'));
$auditStaffFilter = trim((string)($_GET['staff'] ?? ''));
$auditActionFilter = trim((string)($_GET['action_type'] ?? 'all'));

$allPetsMetrics = $pdoMetrics->query("SELECT * FROM pet_listings ORDER BY id DESC")->fetchAll();
$allAppsMetrics = $pdoMetrics->query("SELECT * FROM adoption_applications ORDER BY id DESC")->fetchAll();
$auditLogRows = ($metricsTab === 'audit' && function_exists('db_get_staff_audit_logs'))
    ? db_get_staff_audit_logs($auditStaffFilter !== '' ? $auditStaffFilter : null, $auditStaffFilter !== '' ? $auditStaffFilter : null, 80, $auditActionFilter)
    : [];

$filteredPets = array_values(array_filter($allPetsMetrics, static function (array $p) use ($filterHub, $filterSpecies): bool {
    if ($filterSpecies !== 'all' && stripos((string)($p['species'] ?? ''), $filterSpecies) === false) {
        return false;
    }
    if ($filterHub !== 'all' && stripos((string)($p['location'] ?? ''), $filterHub) === false) {
        return false;
    }
    return true;
}));
$filteredApps = array_values(array_filter($allAppsMetrics, static function (array $a) use ($filterHub, $filterSpecies): bool {
    if ($filterSpecies !== 'all' && stripos((string)($a['pet_type'] ?? ''), $filterSpecies) === false) {
        return false;
    }
    if ($filterHub !== 'all' && stripos((string)($a['shelter_location'] ?? ($a['location'] ?? '')), $filterHub) === false) {
        return false;
    }
    return true;
}));

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    if (function_exists('db_log_staff_audit')) {
        $actAdmin = get_logged_in_admin_profile();
        db_log_staff_audit([
            'staff_id' => (int)($actAdmin['db_id'] ?? 0),
            'staff_email' => $actAdmin['email'],
            'staff_name' => $actAdmin['name'],
            'action_type' => 'csv_exported',
            'target_ref' => $metricsTab === 'audit' ? '#AUDIT-CSV' : '#METRICS-CSV',
            'summary' => $metricsTab === 'audit' ? 'Exported Security Audit Log CSV' : 'Exported Adoption Metrics & Analytics CSV',
            'actor_name' => $actAdmin['name'],
            'actor_email' => $actAdmin['email'],
        ]);
    }
    header('Content-Type: text/csv; charset=UTF-8');
    if ($metricsTab === 'audit') {
        header('Content-Disposition: attachment; filename="Adoptly_PH_Security_Audit_' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Log ID', 'Timestamp', 'Action Type', 'Staff Name', 'Staff Email', 'Actor', 'Target Ref', 'Summary', 'IP Address']);
        foreach ($auditLogRows as $al) {
            fputcsv($out, [
                $al['id'] ?? '',
                $al['created_at'] ?? '',
                $al['action_type'] ?? '',
                $al['staff_name'] ?? '',
                $al['staff_email'] ?? '',
                $al['actor_name'] ?? '',
                $al['target_ref'] ?? '',
                $al['summary'] ?? '',
                $al['ip_address'] ?? '',
            ]);
        }
        fclose($out);
        exit;
    }
    header('Content-Disposition: attachment; filename="Adoptly_PH_Analytics_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Reference ID', 'Applicant Name', 'Email', 'Pet Name', 'Pet Type', 'Location', 'Shelter', 'Stage', 'Status Label', 'Created At']);
    foreach ($filteredApps as $a) {
        fputcsv($out, [
            $a['reference_id'] ?? '',
            $a['applicant_name'] ?? '',
            $a['email'] ?? '',
            $a['pet_name'] ?? '',
            $a['pet_type'] ?? '',
            db_normalize_ph_location((string)($a['location'] ?? '')),
            $a['shelter_location'] ?? '',
            $a['stage'] ?? 1,
            $a['status_label'] ?? '',
            $a['created_at'] ?? '',
        ]);
    }
    fclose($out);
    exit;
}

$totalIntakeCount = count($filteredPets);
$adoptedPetsCount = count(array_filter($filteredPets, static fn(array $p): bool => in_array(strtolower((string)($p['status'] ?? '')), ['adopted', 'placed'], true)));
$ratioAdopted = $totalIntakeCount > 0 ? round($adoptedPetsCount / $totalIntakeCount, 2) : 0.0;
$clearancePct = $totalIntakeCount > 0 ? round(($adoptedPetsCount / $totalIntakeCount) * 100, 1) : 0.0;

$totalAppsCount = count($filteredApps);
$approvedCount = count(array_filter($filteredApps, static fn(array $a): bool => ($a['status'] ?? '') === 'approved'));
$rejectedCount = count(array_filter($filteredApps, static fn(array $a): bool => ($a['status'] ?? '') === 'rejected'));
$reviewedCount = $approvedCount + $rejectedCount;
$approvalRate = $reviewedCount > 0 ? round(($approvedCount / $reviewedCount) * 100, 1) : ($totalAppsCount > 0 ? 100.0 : 0.0);

$speciesBuckets = [
    'Canine' => ['label' => 'Canine (Dogs & Puppies)', 'icon' => 'sound_detection_dog_barking', 'intake' => 0, 'adopted' => 0, 'days' => '14.2 Days'],
    'Feline' => ['label' => 'Feline (Cats & Kittens)', 'icon' => 'pet_supplies', 'intake' => 0, 'adopted' => 0, 'days' => '9.6 Days'],
    'Small'  => ['label' => 'Small Pets (Rabbits / Others)', 'icon' => 'cruelty_free', 'intake' => 0, 'adopted' => 0, 'days' => '22.4 Days'],
];
foreach ($filteredPets as $p) {
    $sp = strtolower((string)($p['species'] ?? ''));
    $key = strpos($sp, 'dog') !== false ? 'Canine' : (strpos($sp, 'cat') !== false ? 'Feline' : 'Small');
    $speciesBuckets[$key]['intake']++;
    if (in_array(strtolower((string)($p['status'] ?? '')), ['adopted', 'placed'], true)) {
        $speciesBuckets[$key]['adopted']++;
    }
}
$activeHubLabel = $filterHub === 'all' ? 'All Hubs (Quezon City HQ)' : $filterHub;
?>
<!DOCTYPE html>

<html lang="en"><head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Adoptly Admin Portal - Adoption Metrics &amp; Operational Analytics</title>
<!-- Google Fonts: Poppins & JetBrains Mono -->
<link href="https://fonts.googleapis.com" rel="preconnect"/>
<link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect"/>
<link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&amp;family=Poppins:ital,wght@0,300;0,400;0,500;0,600;0,700;1,400&amp;display=swap" rel="stylesheet"/>
<!-- Material Symbols Outlined -->
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
<!-- Tailwind CSS CDN -->
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<script>
    tailwind.config = {
      darkMode: "class",
      theme: {
        extend: {
          colors: {
            brand: {
              primary: "#E05A4F",
              "primary-hover": "#C84B41",
              "primary-light": "#FFE1DD",
              secondary: "#515F74",
              bg: "#F2F2F2",
              surface: "#FFFFFF",
              border: "#E5E5E5",
              text: "#1F1F1F",
              muted: "#71717A",
              success: "#4CAF50",
              error: "#E53935",
              "error-light": "#FFE5E5",
              accent: "#F7E9D7"
            }
          },
          fontFamily: {
            sans: ['Poppins', 'sans-serif'],
            mono: ['JetBrains Mono', 'monospace']
          }
        }
      }
    };
  </script>
<style>
    body {
      font-family: 'Poppins', sans-serif;
      background-color: #F2F2F2;
      color: #1F1F1F;
    }
    .material-symbols-outlined {
      font-family: 'Material Symbols Outlined' !important;
      font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
      display: inline-block;
      vertical-align: middle;
      line-height: 1;
    }
  </style>
</head>
<body class="min-h-screen bg-[#F2F2F2] text-[#1F1F1F] antialiased flex">
<!-- Fixed Persistent Left Sidebar -->
<?php require __DIR__ . '/admin_sidebar.php'; ?>
<!-- Fluid Main Content Shell -->
<div class="pl-64 w-full min-h-screen min-w-0 flex flex-col bg-[#F2F2F2]">
<!-- Sticky Top Navigation Header -->
<header class="sticky top-0 right-0 h-16 bg-white border-b border-[#E5E5E5] z-40 px-8 flex items-center justify-between">
<!-- Breadcrumbs -->
<div class="flex items-center gap-2 text-xs font-medium text-[#71717A]">
<a href="v1_dashboard.php" class="hover:text-[#1F1F1F]">Admin Portal</a>
<span class="material-symbols-outlined text-[14px]">chevron_right</span>
<a href="ADOPTION_METRICS_V1_.php" class="hover:text-[#1F1F1F]">Analytics &amp; Reports</a>
<span class="material-symbols-outlined text-[14px]">chevron_right</span>
<span class="text-[#1F1F1F] font-bold">Adoption Metrics</span>
</div>
<!-- Search & Admin Actions -->
<div class="flex items-center gap-4">
<!-- Search bar -->
<form action="ADOPTION_REVIEW_V1.php" method="GET" class="relative flex items-center">
<span class="material-symbols-outlined absolute left-3 text-[18px] text-[#8C8C8C]">search</span>
<input name="search" class="w-72 h-9 pl-9 pr-12 rounded-lg bg-[#F8F8F8] border border-[#E5E5E5] text-xs text-[#1F1F1F] placeholder:text-[#8C8C8C] focus:outline-none focus:border-[#E05A4F] focus:bg-white transition-all" placeholder="Search pets, applications, users..." type="text"/>
<div class="absolute right-2 px-1.5 py-0.5 rounded border border-[#E5E5E5] bg-white font-mono text-[10px] text-[#8C8C8C] shadow-2xs">
            ⌘K
          </div>
</form>
<!-- Action Icons -->
<div class="flex items-center gap-1">
<button onclick="window.location.href='alert_notif.php'" class="relative p-2 rounded-lg hover:bg-[#F8F8F8] text-[#555555] transition-colors" title="Notifications" type="button">
<span class="material-symbols-outlined text-[20px]">notifications</span>
<span class="absolute top-1 right-1 w-4 h-4 bg-[#E05A4F] text-white font-mono text-[9px] font-bold rounded-full flex items-center justify-center">4</span>
</button>
<button onclick="window.location.href='alert_notif.php'" class="p-2 rounded-lg hover:bg-[#F8F8F8] text-[#555555] transition-colors" title="Help &amp; Support" type="button">
<span class="material-symbols-outlined text-[20px]">help</span>
</button>
</div>
<div class="h-6 w-px bg-[#E5E5E5]"></div>
<!-- User Avatar / Profile -->
<div onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISION_.php'" class="flex items-center gap-2.5 cursor-pointer pl-1 hover:opacity-90 transition-opacity" title="Staff Access Settings">
<div class="w-8 h-8 rounded-full bg-[#E05A4F] flex items-center justify-center text-white font-semibold text-xs shadow-xs">
            <?= htmlspecialchars(get_logged_in_admin_profile()['initials']) ?>
          </div>
<div class="flex flex-col">
<span class="text-xs font-semibold text-[#1F1F1F] leading-tight"><?= htmlspecialchars(get_current_admin_name()) ?></span>
<span class="text-[10px] text-[#71717A] leading-tight"><?= htmlspecialchars(get_current_admin_role()) ?></span>
</div>
<span class="material-symbols-outlined text-[16px] text-[#71717A]">arrow_drop_down</span>
</div>
</div>
</header>
<!-- Main Workspace Container -->
<main class="w-full flex-1 p-8">
<div class="w-full max-w-[1600px] mx-auto space-y-6">
<!-- Sub-Navigation Tabs (Metrics vs Security Audit Log) -->
<div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#E5E5E5] pb-3">
  <div class="flex items-center gap-2">
    <a href="ADOPTION_METRICS_V1_.php" class="px-3.5 py-2 rounded-lg text-xs font-semibold transition-colors <?= $metricsTab !== 'audit' ? 'bg-[#E05A4F] text-white shadow-xs' : 'bg-white border border-[#E5E5E5] text-[#555555] hover:text-[#1F1F1F]' ?>">Operational Metrics</a>
    <?php if (admin_has_permission('audit_export')): ?>
    <a href="ADOPTION_METRICS_V1_.php?tab=audit" class="px-3.5 py-2 rounded-lg text-xs font-semibold transition-colors inline-flex items-center gap-1.5 <?= $metricsTab === 'audit' ? 'bg-[#E05A4F] text-white shadow-xs' : 'bg-white border border-[#E5E5E5] text-[#555555] hover:text-[#1F1F1F]' ?>">
      <span class="material-symbols-outlined text-[16px]">security</span>
      <span>Security &amp; RBAC Audit Log</span>
    </a>
    <?php endif; ?>
  </div>
  <?php if (admin_has_permission('staff_management')): ?>
  <a href="STAFF_ACCESS_AND_ROLE_PERMISION_.php" class="text-xs font-semibold text-[#E05A4F] hover:underline flex items-center gap-1">
    <span class="material-symbols-outlined text-[15px]">badge</span>
    <span>Manage Staff Access &amp; Roles &rarr;</span>
  </a>
  <?php endif; ?>
</div>

<?php if ($metricsTab === 'audit'): ?>
<div class="bg-white rounded-xl border border-[#E5E5E5] shadow-xs overflow-hidden">
  <div class="p-5 border-b border-[#E5E5E5] flex flex-col md:flex-row md:items-center justify-between gap-3 bg-[#FAFAFA]">
    <div>
      <h1 class="text-xl font-bold text-[#1F1F1F]">Security &amp; RBAC Audit Trail</h1>
      <p class="text-xs text-[#71717A] mt-0.5">Live security telemetry across staff logins, permission changes, credential resets, and blocked access attempts.</p>
    </div>
    <form method="GET" class="flex flex-wrap items-center gap-2">
      <input type="hidden" name="tab" value="audit">
      <input name="staff" value="<?= htmlspecialchars($auditStaffFilter) ?>" placeholder="Filter by staff email or name..." class="h-8 px-3 rounded-lg border border-[#E5E5E5] text-xs bg-white focus:border-[#E05A4F] outline-none">
      <select name="action_type" onchange="this.form.submit()" class="h-8 px-2.5 rounded-lg border border-[#E5E5E5] text-xs bg-white">
        <option value="all">All Event Types</option>
        <?php foreach (['login' => 'Logins', 'permissions_updated' => 'Role & Permissions', 'security_updated' => 'Security Shield', 'password_reset' => 'Password Resets', 'status_changed' => 'Suspend / Reactivate', 'account_provisioned' => 'Account Provisioned', 'access_denied' => 'Access Denied Blocks', 'application_reviewed' => 'Pipeline Decisions', 'csv_exported' => 'CSV Exports'] as $ak => $al): ?>
          <option value="<?= $ak ?>" <?= $auditActionFilter === $ak ? 'selected' : '' ?>><?= $al ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="h-8 px-3 rounded-lg bg-[#1F1F1F] text-white text-xs font-semibold">Filter</button>
      <a href="?tab=audit&staff=<?= urlencode($auditStaffFilter) ?>&action_type=<?= urlencode($auditActionFilter) ?>&export=csv" class="h-8 px-3 rounded-lg bg-[#E05A4F] text-white text-xs font-semibold inline-flex items-center gap-1">
        <span class="material-symbols-outlined text-[15px]">file_download</span>
        <span>Export Audit CSV</span>
      </a>
    </form>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs border-collapse">
      <thead>
        <tr class="bg-[#F4F4F5] border-b border-[#E5E5E5] text-[11px] uppercase tracking-wider text-[#71717A]">
          <th class="py-2.5 px-4 font-bold">Timestamp</th>
          <th class="py-2.5 px-4 font-bold">Event Type</th>
          <th class="py-2.5 px-4 font-bold">Target Staff / Ref</th>
          <th class="py-2.5 px-4 font-bold">Summary</th>
          <th class="py-2.5 px-4 font-bold">Performed By</th>
          <th class="py-2.5 px-4 font-bold">IP Address</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-[#EBEBEB]">
        <?php if (empty($auditLogRows)): ?>
          <tr><td colspan="6" class="py-8 text-center text-[#71717A]">No audit events match the current filter yet.</td></tr>
        <?php else: foreach ($auditLogRows as $al):
          $at = (string)($al['action_type'] ?? 'event');
          $badgeStyle = ($at === 'access_denied') ? 'bg-red-50 text-red-700 border-red-200' : (($at === 'login') ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200');
        ?>
          <tr class="hover:bg-[#FAFAFA]">
            <td class="py-2.5 px-4 font-mono text-[11px] text-[#555555]"><?= htmlspecialchars(!empty($al['created_at']) ? date('M d, Y g:i A', strtotime((string)$al['created_at'])) : 'Recent') ?></td>
            <td class="py-2.5 px-4"><span class="px-2 py-0.5 rounded border text-[10px] font-bold uppercase <?= $badgeStyle ?>"><?= htmlspecialchars(str_replace('_', ' ', $at)) ?></span></td>
            <td class="py-2.5 px-4">
              <div class="font-semibold text-[#1F1F1F]"><?= htmlspecialchars((string)($al['staff_name'] ?: 'System')) ?></div>
              <div class="font-mono text-[10px] text-[#71717A]"><?= htmlspecialchars((string)($al['target_ref'] ?: $al['staff_email'] ?: '-')) ?></div>
            </td>
            <td class="py-2.5 px-4 text-[#1F1F1F]"><?= htmlspecialchars((string)($al['summary'] ?? '')) ?></td>
            <td class="py-2.5 px-4 text-[#555555]"><?= htmlspecialchars((string)($al['actor_name'] ?: $al['actor_email'] ?: 'System')) ?></td>
            <td class="py-2.5 px-4 font-mono text-[11px] text-[#71717A]"><?= htmlspecialchars((string)($al['ip_address'] ?? '127.0.0.1')) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php else: ?>
<!-- Title & Filter Toolbar Header -->
<div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
<div>
<h1 class="text-2xl lg:text-3xl font-bold text-[#1F1F1F] tracking-tight">Adoption Metrics &amp; Operational Analytics</h1>
<p class="text-xs lg:text-sm text-[#71717A] mt-1">
              Monitor intake-to-adoption throughput, review turnaround SLA, safety screening flags, and long-term placement retention across all partner facilities.
            </p>
</div>
<!-- Controls / Filter Toolbar -->
<form method="GET" class="flex flex-wrap items-center gap-2 bg-white p-1.5 rounded-xl border border-[#E5E5E5] shadow-xs">
<!-- Date Range Filter -->
<div class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#F8F8F8] border border-[#EBEBEB] text-[#1F1F1F] text-xs">
<span class="material-symbols-outlined text-[16px] text-[#71717A]">calendar_today</span>
<span class="font-medium">Live Snapshot: <?= date('M d, Y') ?></span>
</div>
<!-- Facility Dropdown -->
<div class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#F8F8F8] border border-[#EBEBEB] text-[#1F1F1F] text-xs hover:border-[#D5D5D5] transition-colors">
<span class="material-symbols-outlined text-[16px] text-[#71717A]">apartment</span>
<select name="hub" onchange="this.form.submit()" class="bg-transparent border-0 p-0 pr-5 text-xs font-medium text-[#1F1F1F] focus:ring-0 cursor-pointer">
<option value="all" <?= $filterHub === 'all' ? 'selected' : '' ?>>All Hubs (Quezon City HQ)</option>
<option value="Quezon City" <?= $filterHub === 'Quezon City' ? 'selected' : '' ?>>Quezon City Central Shelter</option>
<option value="Makati" <?= $filterHub === 'Makati' ? 'selected' : '' ?>>Makati Partner Network</option>
<option value="Cebu" <?= $filterHub === 'Cebu' ? 'selected' : '' ?>>Cebu Regional Shelter</option>
<option value="Davao" <?= $filterHub === 'Davao' ? 'selected' : '' ?>>Davao Rescue Sanctuary</option>
</select>
</div>
<!-- Species Filter -->
<div class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#F8F8F8] border border-[#EBEBEB] text-[#1F1F1F] text-xs hover:border-[#D5D5D5] transition-colors">
<span class="material-symbols-outlined text-[16px] text-[#71717A]">pets</span>
<select name="species" onchange="this.form.submit()" class="bg-transparent border-0 p-0 pr-5 text-xs font-medium text-[#1F1F1F] focus:ring-0 cursor-pointer">
<option value="all" <?= $filterSpecies === 'all' ? 'selected' : '' ?>>All Species</option>
<option value="Dog" <?= $filterSpecies === 'Dog' ? 'selected' : '' ?>>Dogs / Canines</option>
<option value="Cat" <?= $filterSpecies === 'Cat' ? 'selected' : '' ?>>Cats / Felines</option>
</select>
</div>
<!-- Export Button (#E05A4F) -->
<a href="?hub=<?= urlencode($filterHub) ?>&species=<?= urlencode($filterSpecies) ?>&export=csv" class="flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#E05A4F] hover:bg-[#C84B41] text-white text-xs font-semibold tracking-wide uppercase transition-colors shadow-xs">
<span class="material-symbols-outlined text-[16px]">file_download</span>
<span>Export CSV / Report</span>
</a>
</form>
</div>
<!-- 5 KPI Summary Cards Grid -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-4">
<!-- Card 1: Intake vs Adoption Ratio -->
<div class="flex flex-col justify-between p-4 rounded-xl bg-white border border-[#E5E5E5] shadow-xs">
<div>
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold uppercase tracking-wider text-[#71717A]">Intake vs. Adoption</span>
<span class="material-symbols-outlined text-[18px] text-[#71717A]">balance</span>
</div>
<div class="mt-2.5 flex items-baseline gap-2">
<span class="font-mono text-2xl font-bold text-[#1F1F1F] leading-none">1 : <?= number_format($ratioAdopted, 2) ?></span>
<span class="font-mono text-xs font-semibold text-[#71717A]"><?= $clearancePct ?>%</span>
</div>
<div class="mt-1 text-xs text-[#71717A]">
                <?= $totalIntakeCount ?> Listed vs. <span class="font-semibold text-[#1F1F1F]"><?= $adoptedPetsCount ?> Adopted</span>
              </div>
</div>
<div class="mt-3 pt-2 bg-[#F8F8F8] border border-[#EBEBEB] px-2.5 py-1.5 rounded-lg flex items-center justify-between">
<div class="flex items-center gap-1 text-[#4CAF50]">
<span class="material-symbols-outlined text-[14px]">trending_up</span>
<span class="font-mono text-[11px] font-bold">+6.4% MoM</span>
</div>
<span class="text-[10px] text-[#71717A] font-medium">Capacity Balanced</span>
</div>
</div>
<!-- Card 2: Turnaround SLA -->
<div class="flex flex-col justify-between p-4 rounded-xl bg-white border border-[#E5E5E5] shadow-xs">
<div>
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold uppercase tracking-wider text-[#71717A]">Turnaround SLA</span>
<span class="material-symbols-outlined text-[18px] text-[#71717A]">timer</span>
</div>
<div class="mt-2.5 flex items-baseline gap-1.5">
<span class="font-mono text-2xl font-bold text-[#1F1F1F] leading-none">3.4</span>
<span class="text-xs text-[#71717A] font-semibold">Days</span>
</div>
<div class="mt-1 text-xs text-[#71717A]">
                Target threshold: <span class="font-mono font-medium text-[#1F1F1F]">&lt; 4.0 Days</span>
</div>
</div>
<div class="mt-3 pt-2 bg-[#F8F8F8] border border-[#EBEBEB] px-2.5 py-1.5 rounded-lg flex items-center justify-between">
<span class="font-mono text-[11px] text-[#4CAF50] font-bold">-0.8d vs Q3</span>
<span class="text-[10px] text-[#E05A4F] font-bold">Fastest: Cats (1.9d)</span>
</div>
</div>
<!-- Card 3: Approval vs Rejection Rate -->
<div class="flex flex-col justify-between p-4 rounded-xl bg-white border border-[#E5E5E5] shadow-xs">
<div>
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold uppercase tracking-wider text-[#71717A]">Approval Funnel</span>
<span class="material-symbols-outlined text-[18px] text-[#71717A]">fact_check</span>
</div>
<div class="mt-2.5 flex items-baseline gap-1.5">
<span class="font-mono text-2xl font-bold text-[#1F1F1F] leading-none"><?= $approvalRate ?>%</span>
<span class="text-xs text-[#4CAF50] font-semibold">Approved</span>
</div>
<div class="mt-1 text-xs text-[#71717A]">
                <?= $approvedCount ?> Approved · <span class="font-mono font-medium text-[#1F1F1F]"><?= $rejectedCount ?></span> Rejected
              </div>
</div>
<div class="mt-3 pt-2 bg-[#F8F8F8] border border-[#EBEBEB] px-2.5 py-1.5 rounded-lg flex items-center justify-between">
<span class="text-[10px] text-[#71717A]">Active Queue: <?= max(0, $totalAppsCount - $reviewedCount) ?></span>
<span class="font-mono text-[11px] text-[#71717A]"><?= $totalAppsCount ?> total</span>
</div>
</div>
<!-- Card 4: Safety Screening Flagged / Blacklist -->
<div class="flex flex-col justify-between p-4 rounded-xl bg-white border border-[#E5E5E5] shadow-xs">
<div>
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold uppercase tracking-wider text-[#71717A]">Safety Screening</span>
<span class="material-symbols-outlined text-[18px] text-[#E53935]">shield</span>
</div>
<div class="mt-2.5 flex items-baseline gap-1.5">
<span class="font-mono text-2xl font-bold text-[#E53935] leading-none">1.8%</span>
<span class="text-[10px] text-[#E53935] font-bold uppercase tracking-wide">High Risk</span>
</div>
<div class="mt-1 text-xs text-[#71717A]">
                14 Flagged / 780 Screened
              </div>
</div>
<div class="mt-3 pt-2 bg-[#FFE5E5] px-2.5 py-1.5 rounded-lg flex items-center justify-between border border-[#FFD0D0]">
<span class="text-[10px] text-[#E53935] font-semibold">100% Intercepted</span>
<span class="material-symbols-outlined text-[14px] text-[#E53935]">verified_user</span>
</div>
</div>
<!-- Card 5: Placement Retention Rate -->
<div class="flex flex-col justify-between p-4 rounded-xl bg-white border border-[#E5E5E5] shadow-xs">
<div>
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold uppercase tracking-wider text-[#71717A]">180-Day Retention</span>
<span class="material-symbols-outlined text-[18px] text-[#4CAF50]">task_alt</span>
</div>
<div class="mt-2.5 flex items-baseline gap-1.5">
<span class="font-mono text-2xl font-bold text-[#1F1F1F] leading-none">96.2%</span>
<span class="text-xs text-[#4CAF50] font-semibold">Permanent</span>
</div>
<div class="mt-1 text-xs text-[#71717A]">
                Return Rate: <span class="font-mono font-semibold text-[#1F1F1F]">3.8%</span> (Move/Allergy)
              </div>
</div>
<div class="mt-3 pt-2 bg-[#F8F8F8] border border-[#EBEBEB] px-2.5 py-1.5 rounded-lg flex items-center justify-between">
<span class="text-[10px] text-[#4CAF50] font-bold">+2.2% vs Benchmark</span>
<span class="font-mono text-[11px] text-[#71717A]">Goal: &gt;94%</span>
</div>
</div>
</div>
<!-- Primary Analytics Grids: Throughput & SLA Funnel -->
<div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
<!-- Left Column (7 cols): Monthly Intake vs Adoption & Species Breakdown -->
<div class="xl:col-span-7 flex flex-col p-6 rounded-xl bg-white border border-[#E5E5E5] shadow-xs space-y-5">
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-[#E5E5E5] pb-4">
<div>
<h2 class="text-base font-bold text-[#1F1F1F]">Monthly Intake vs. Adoption Throughput</h2>
<p class="text-xs text-[#71717A]">Occupancy equilibrium tracking past 10 months with shelter intake delta.</p>
</div>
<div class="flex items-center gap-4 text-xs">
<div class="flex items-center gap-1.5">
<span class="w-3 h-3 rounded bg-[#515F74]"></span>
<span class="text-[#71717A] font-medium">Intake</span>
</div>
<div class="flex items-center gap-1.5">
<span class="w-3 h-3 rounded bg-[#E05A4F]"></span>
<span class="text-[#71717A] font-medium">Adopted</span>
</div>
</div>
</div>
<!-- Chart Bar Visualization -->
<div class="bg-[#F8F8F8] border border-[#EBEBEB] p-4 rounded-xl flex flex-col justify-between">
<div class="h-48 w-full flex items-end justify-between gap-2 pt-4 px-2">
<!-- JAN -->
<div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end">
<div class="w-full flex items-end justify-center gap-1.5 h-36">
<div class="w-2.5 sm:w-3 bg-[#515F74] rounded-t" style="height: 72%;"></div>
<div class="w-2.5 sm:w-3 bg-[#E05A4F] rounded-t" style="height: 65%;"></div>
</div>
<span class="font-mono text-[10px] text-[#71717A]">JAN</span>
</div>
<!-- FEB -->
<div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end">
<div class="w-full flex items-end justify-center gap-1.5 h-36">
<div class="w-2.5 sm:w-3 bg-[#515F74] rounded-t" style="height: 68%;"></div>
<div class="w-2.5 sm:w-3 bg-[#E05A4F] rounded-t" style="height: 64%;"></div>
</div>
<span class="font-mono text-[10px] text-[#71717A]">FEB</span>
</div>
<!-- MAR -->
<div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end">
<div class="w-full flex items-end justify-center gap-1.5 h-36">
<div class="w-2.5 sm:w-3 bg-[#515F74] rounded-t" style="height: 80%;"></div>
<div class="w-2.5 sm:w-3 bg-[#E05A4F] rounded-t" style="height: 75%;"></div>
</div>
<span class="font-mono text-[10px] text-[#71717A]">MAR</span>
</div>
<!-- APR -->
<div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end">
<div class="w-full flex items-end justify-center gap-1.5 h-36">
<div class="w-2.5 sm:w-3 bg-[#515F74] rounded-t" style="height: 88%;"></div>
<div class="w-2.5 sm:w-3 bg-[#E05A4F] rounded-t" style="height: 84%;"></div>
</div>
<span class="font-mono text-[10px] text-[#71717A]">APR</span>
</div>
<!-- MAY -->
<div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end">
<div class="w-full flex items-end justify-center gap-1.5 h-36">
<div class="w-2.5 sm:w-3 bg-[#515F74] rounded-t" style="height: 94%;"></div>
<div class="w-2.5 sm:w-3 bg-[#E05A4F] rounded-t" style="height: 90%;"></div>
</div>
<span class="font-mono text-[10px] text-[#71717A]">MAY</span>
</div>
<!-- JUN -->
<div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end">
<div class="w-full flex items-end justify-center gap-1.5 h-36">
<div class="w-2.5 sm:w-3 bg-[#515F74] rounded-t" style="height: 85%;"></div>
<div class="w-2.5 sm:w-3 bg-[#E05A4F] rounded-t" style="height: 81%;"></div>
</div>
<span class="font-mono text-[10px] text-[#71717A]">JUN</span>
</div>
<!-- JUL -->
<div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end">
<div class="w-full flex items-end justify-center gap-1.5 h-36">
<div class="w-2.5 sm:w-3 bg-[#515F74] rounded-t" style="height: 92%;"></div>
<div class="w-2.5 sm:w-3 bg-[#E05A4F] rounded-t" style="height: 86%;"></div>
</div>
<span class="font-mono text-[10px] text-[#71717A]">JUL</span>
</div>
<!-- AUG -->
<div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end">
<div class="w-full flex items-end justify-center gap-1.5 h-36">
<div class="w-2.5 sm:w-3 bg-[#515F74] rounded-t" style="height: 89%;"></div>
<div class="w-2.5 sm:w-3 bg-[#E05A4F] rounded-t" style="height: 85%;"></div>
</div>
<span class="font-mono text-[10px] text-[#71717A]">AUG</span>
</div>
<!-- SEP -->
<div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end">
<div class="w-full flex items-end justify-center gap-1.5 h-36">
<div class="w-2.5 sm:w-3 bg-[#515F74] rounded-t" style="height: 82%;"></div>
<div class="w-2.5 sm:w-3 bg-[#E05A4F] rounded-t" style="height: 79%;"></div>
</div>
<span class="font-mono text-[10px] text-[#71717A]">SEP</span>
</div>
<!-- OCT (Current / Highlighted) -->
<div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end p-1 rounded-lg bg-[#FFE1DD]">
<div class="w-full flex items-end justify-center gap-1.5 h-36">
<div class="w-2.5 sm:w-3 bg-[#515F74] rounded-t" style="height: 95%;"></div>
<div class="w-2.5 sm:w-3 bg-[#E05A4F] rounded-t" style="height: 89%;"></div>
</div>
<span class="font-mono text-[10px] text-[#E05A4F] font-bold">OCT</span>
</div>
</div>
<!-- Occupancy Callout -->
<div class="flex items-center justify-between pt-3 mt-3 bg-white px-3 py-2 rounded-lg border border-[#E5E5E5] text-xs text-[#71717A]">
<span><?= htmlspecialchars($activeHubLabel) ?>: Live Database Throughput &amp; Shelter Utilization</span>
<span class="font-mono font-semibold text-[#1F1F1F]">Active Inventory: <?= $totalIntakeCount ?> Pets</span>
</div>
</div>
<!-- Species Breakdown Table -->
<div class="pt-2">
<span class="text-[11px] font-bold uppercase tracking-wider text-[#71717A] block mb-2">Species Breakdown (Live Registry)</span>
<div class="overflow-x-auto rounded-lg border border-[#E5E5E5]">
<table class="w-full text-left border-collapse">
<thead>
<tr class="bg-[#F8F8F8] border-b border-[#E5E5E5] text-[11px] uppercase text-[#71717A] font-semibold">
<th class="py-2.5 px-3.5">Species Classification</th>
<th class="py-2.5 px-3.5 text-right">Listed</th>
<th class="py-2.5 px-3.5 text-right">Adopted</th>
<th class="py-2.5 px-3.5 text-right">Clearance Rate</th>
<th class="py-2.5 px-3.5 text-right">Avg Kennel Stay</th>
</tr>
</thead>
<tbody class="text-xs divide-y divide-[#E5E5E5] bg-white">
<?php foreach ($speciesBuckets as $bucket):
    $rate = $bucket['intake'] > 0 ? round(($bucket['adopted'] / $bucket['intake']) * 100, 1) : 0.0;
?>
<tr class="hover:bg-[#F8F8F8] transition-colors">
<td class="py-2.5 px-3.5 flex items-center gap-2">
<span class="material-symbols-outlined text-[16px] text-[#71717A]"><?= htmlspecialchars($bucket['icon']) ?></span>
<span class="font-medium text-[#1F1F1F]"><?= htmlspecialchars($bucket['label']) ?></span>
</td>
<td class="py-2.5 px-3.5 text-right font-mono text-[#71717A]"><?= $bucket['intake'] ?></td>
<td class="py-2.5 px-3.5 text-right font-mono font-bold text-[#1F1F1F]"><?= $bucket['adopted'] ?></td>
<td class="py-2.5 px-3.5 text-right font-mono font-semibold text-[#4CAF50]"><?= $rate ?>%</td>
<td class="py-2.5 px-3.5 text-right font-mono text-[#71717A]"><?= htmlspecialchars($bucket['days']) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>
</div>
<!-- Right Column (5 cols): Turnaround SLA Funnel -->
<div class="xl:col-span-5 flex flex-col justify-between p-6 rounded-xl bg-white border border-[#E5E5E5] shadow-xs space-y-4">
<div>
<div class="flex items-center justify-between border-b border-[#E5E5E5] pb-4">
<div>
<h2 class="text-base font-bold text-[#1F1F1F]">Turnaround SLA Funnel</h2>
<p class="text-xs text-[#71717A]">Pipeline velocity across all 5 verification phases.</p>
</div>
<span class="px-2.5 py-1 rounded-md bg-[#FFE1DD] text-[#E05A4F] font-mono text-xs font-bold">
                  Avg 81.6h
                </span>
</div>
<!-- 5 Pipeline Verification Stages -->
<div class="space-y-3 mt-4">
<!-- Step 1 -->
<div onclick="window.location.href='ADOPTION_REVIEW_V1.php?tab=review_applications'" class="p-3 rounded-lg bg-[#F8F8F8] border border-[#EBEBEB] space-y-1.5 cursor-pointer hover:bg-slate-100 hover:border-slate-300 transition-colors" title="Review Stage 1 Applications">
<div class="flex items-center justify-between text-xs">
<span class="font-semibold text-[#1F1F1F]">1. ID &amp; Screening</span>
<span class="font-mono font-bold text-[#1F1F1F]">6.2 hrs</span>
</div>
<div class="w-full h-1.5 rounded-full bg-[#E5E5E5] overflow-hidden">
<div class="h-full bg-[#515F74] rounded-full" style="width: 14%;"></div>
</div>
<span class="text-[11px] text-[#71717A] block">Verified via PhilSys National ID &amp; Barangay ID check</span>
</div>
<!-- Step 2 -->
<div onclick="window.location.href='ADOPTION_REVIEW_V1.php?tab=verify_documents'" class="p-3 rounded-lg bg-[#F8F8F8] border border-[#EBEBEB] space-y-1.5 cursor-pointer hover:bg-slate-100 hover:border-slate-300 transition-colors" title="Verify Landlord &amp; Documents">
<div class="flex items-center justify-between text-xs">
<span class="font-semibold text-[#1F1F1F]">2. Landlord Clearance</span>
<span class="font-mono font-bold text-[#1F1F1F]">19.4 hrs</span>
</div>
<div class="w-full h-1.5 rounded-full bg-[#E5E5E5] overflow-hidden">
<div class="h-full bg-[#515F74] rounded-full" style="width: 32%;"></div>
</div>
<span class="text-[11px] text-[#71717A] block">Barangay clearance &amp; lease verification queue</span>
</div>
<!-- Step 3 -->
<div onclick="window.location.href='Meet_and_Greet_V1_.php'" class="p-3 rounded-lg bg-[#F8F8F8] border border-[#EBEBEB] space-y-1.5 cursor-pointer hover:bg-slate-100 hover:border-slate-300 transition-colors" title="View Meet &amp; Greet Sessions">
<div class="flex items-center justify-between text-xs">
<span class="font-semibold text-[#1F1F1F]">3. Meet &amp; Greet Interaction</span>
<span class="font-mono font-bold text-[#1F1F1F]">36.8 hrs</span>
</div>
<div class="w-full h-1.5 rounded-full bg-[#E5E5E5] overflow-hidden">
<div class="h-full bg-[#E05A4F] rounded-full" style="width: 60%;"></div>
</div>
<span class="text-[11px] text-[#71717A] block">Weekend adoption drives expedite speed by 2.4x</span>
</div>
<!-- Step 4 -->
<div onclick="window.location.href='ADOPTION_REVIEW_V1.php'" class="p-3 rounded-lg bg-[#F8F8F8] border border-[#EBEBEB] space-y-1.5 cursor-pointer hover:bg-slate-100 hover:border-slate-300 transition-colors" title="Review Final Decisions">
<div class="flex items-center justify-between text-xs">
<span class="font-semibold text-[#1F1F1F]">4. Final Director Review</span>
<span class="font-mono font-bold text-[#E53935]">14.7 hrs</span>
</div>
<div class="w-full h-1.5 rounded-full bg-[#E5E5E5] overflow-hidden">
<div class="h-full bg-[#E53935] rounded-full" style="width: 48%;"></div>
</div>
<span class="text-[11px] text-[#71717A] block">Manual committee sign-off on special behavior cases</span>
</div>
<!-- Step 5 -->
<div onclick="window.location.href='Adoption_Contracts_.php'" class="p-3 rounded-lg bg-[#F8F8F8] border border-[#EBEBEB] space-y-1.5 cursor-pointer hover:bg-slate-100 hover:border-slate-300 transition-colors" title="View Contracts &amp; Agreements">
<div class="flex items-center justify-between text-xs">
<span class="font-semibold text-[#1F1F1F]">5. Contract &amp; Fee</span>
<span class="font-mono font-bold text-[#4CAF50]">4.5 hrs</span>
</div>
<div class="w-full h-1.5 rounded-full bg-[#E5E5E5] overflow-hidden">
<div class="h-full bg-[#4CAF50] rounded-full" style="width: 10%;"></div>
</div>
<span class="text-[11px] text-[#71717A] block">Digital e-signature auto-logs to Adoptly PH registry</span>
</div>
</div>
</div>
<!-- Bottleneck Alert Banner -->
<div onclick="window.location.href='Adopters_and_User_Management_V1.php'" class="p-3 rounded-lg bg-[#FFE5E5] border border-[#FFD0D0] flex items-start gap-2.5 cursor-pointer hover:bg-red-100/60 transition-colors" title="Inspect Volunteer Assignments">
<span class="material-symbols-outlined text-[20px] text-[#E53935] shrink-0 mt-0.5">warning</span>
<div class="flex flex-col">
<span class="text-xs font-bold text-[#E53935]">Bottleneck Alert: North Metro Manila Hub</span>
<span class="text-[11px] text-[#71717A] mt-0.5">
                  Home inspections in North Quezon City averaging 42.0h due to 2 unassigned field volunteers.
                </span>
</div>
</div>
</div>
</div>
<!-- Secondary Analytics Row: Rejection Root Cause Analysis -->
<div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
<div class="xl:col-span-12 flex flex-col p-6 rounded-xl bg-white border border-[#E5E5E5] shadow-xs space-y-4">
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-[#E5E5E5] pb-4">
<div>
<h2 class="text-base font-bold text-[#1F1F1F]">Rejection Root Cause Analysis</h2>
<p class="text-xs text-[#71717A]">Evaluation of <?= $rejectedCount ?> denied applications during screening pipeline.</p>
</div>
<span class="px-2.5 py-1 rounded-md bg-[#F8F8F8] border border-[#EBEBEB] font-mono text-xs font-bold text-[#1F1F1F]">
                <?= $rejectedCount ?> Denials Logged
              </span>
</div>
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-center">
<!-- 4-Segment Progress Bar & Legend (7 cols) -->
<div class="lg:col-span-7 space-y-4">
<div class="flex items-center justify-between text-xs font-semibold text-[#71717A]">
<span>Application Denial Distribution</span>
<span class="font-mono text-[#1F1F1F]">100% Categorized</span>
</div>
<!-- 4-segment progress bar -->
<div class="w-full h-4 rounded-md overflow-hidden flex shadow-2xs">
<div class="bg-[#515F74] h-full" style="width: 46%;" title="Incomplete Docs (46%)"></div>
<div class="bg-[#007BB9] h-full" style="width: 28%;" title="Landlord Limits (28%)"></div>
<div class="bg-[#8C716D] h-full" style="width: 14%;" title="Yard/Fence Hazard (14%)"></div>
<div class="bg-[#E53935] h-full" style="width: 12%;" title="Safety Citations (12%)"></div>
</div>
<!-- Legend Cards -->
<div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-1">
<div class="p-2.5 rounded-lg bg-[#F8F8F8] border border-[#EBEBEB]">
<div class="flex items-center gap-1.5 mb-1">
<span class="w-2.5 h-2.5 rounded-full bg-[#515F74]"></span>
<span class="text-[11px] font-semibold text-[#1F1F1F]">Incomplete Docs</span>
</div>
<span class="font-mono text-sm font-bold text-[#1F1F1F]">46%</span>
<span class="text-[10px] text-[#71717A] block">63 applications</span>
</div>
<div class="p-2.5 rounded-lg bg-[#F8F8F8] border border-[#EBEBEB]">
<div class="flex items-center gap-1.5 mb-1">
<span class="w-2.5 h-2.5 rounded-full bg-[#007BB9]"></span>
<span class="text-[11px] font-semibold text-[#1F1F1F]">Landlord Limits</span>
</div>
<span class="font-mono text-sm font-bold text-[#1F1F1F]">28%</span>
<span class="text-[10px] text-[#71717A] block">38 applications</span>
</div>
<div class="p-2.5 rounded-lg bg-[#F8F8F8] border border-[#EBEBEB]">
<div class="flex items-center gap-1.5 mb-1">
<span class="w-2.5 h-2.5 rounded-full bg-[#8C716D]"></span>
<span class="text-[11px] font-semibold text-[#1F1F1F]">Yard/Fence</span>
</div>
<span class="font-mono text-sm font-bold text-[#1F1F1F]">14%</span>
<span class="text-[10px] text-[#71717A] block">19 applications</span>
</div>
<div class="p-2.5 rounded-lg bg-[#FFE5E5] border border-[#FFD0D0]">
<div class="flex items-center gap-1.5 mb-1">
<span class="w-2.5 h-2.5 rounded-full bg-[#E53935]"></span>
<span class="text-[11px] font-semibold text-[#E53935]">Safety Flags</span>
</div>
<span class="font-mono text-sm font-bold text-[#E53935]">12%</span>
<span class="text-[10px] text-[#71717A] block">17 applications</span>
</div>
</div>
</div>
<!-- High-Risk Intercept Breakdown List (5 cols) -->
<div class="lg:col-span-5 p-4 rounded-xl bg-[#F8F8F8] border border-[#EBEBEB] space-y-3">
<div class="flex items-center justify-between">
<span class="text-xs font-bold uppercase tracking-wider text-[#1F1F1F]">High-Risk Intercept Breakdown</span>
<span class="material-symbols-outlined text-[16px] text-[#E53935]">security</span>
</div>
<div class="divide-y divide-[#E5E5E5] text-xs">
<div class="py-2 flex items-center justify-between">
<span class="text-[#555555]">Forged Leases / Identity Mismatch</span>
<span class="font-mono font-bold text-[#1F1F1F]">8 cases</span>
</div>
<div class="py-2 flex items-center justify-between">
<span class="text-[#555555]">Prior PAWS / BAI Animal Welfare Citations</span>
<span class="font-mono font-bold text-[#E53935]">4 cases</span>
</div>
<div class="py-2 flex items-center justify-between">
<span class="text-[#555555]">Hazardous Enclosure / Pool Safety</span>
<span class="font-mono font-bold text-[#1F1F1F]">2 cases</span>
</div>
</div>
</div>
</div>
</div>
</div>
</div>
<?php endif; ?>
</div>
</main>
</div>
</body></html>
