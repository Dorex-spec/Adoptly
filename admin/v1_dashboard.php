<?php 
header('Content-Type: text/html; charset=UTF-8'); 
require_once __DIR__ . '/admin_helpers.php';
admin_require_login();

$pdoDash = db_get_connection();
$dashAdminProfile = get_logged_in_admin_profile();
$dashAlertBadgeCount = function_exists('get_admin_alert_badge_count') ? get_admin_alert_badge_count() : 0;
$dashApps = $pdoDash->query("SELECT * FROM adoption_applications ORDER BY id DESC")->fetchAll();
if (!defined('ADOPTLY_PET_DATA_ONLY')) {
    define('ADOPTLY_PET_DATA_ONLY', true);
}
require_once __DIR__ . '/../php/Browse_page.php';
$dashPetsTotal = function_exists('browse_get_merged_pets_catalog')
    ? count(browse_get_merged_pets_catalog(['include_drafts' => false, 'resolve_paths' => false]))
    : (int)$pdoDash->query("SELECT COUNT(*) FROM pet_listings WHERE LOWER(COALESCE(status, 'available')) != 'draft'")->fetchColumn();
$dashTotalTasks = count($dashApps);
$dashPendingCount = 0;
$dashInterviewApps = [];
foreach ($dashApps as $da) {
    $daSt = strtolower(trim((string)($da['status'] ?? '')));
    if (in_array($daSt, ['pending_review', 'verify_docs', 'interview_scheduled', 'contract_pending'], true)) {
        $dashPendingCount++;
    }
    if (($da['tab_category'] ?? '') === 'schedule_interviews' && $daSt !== 'contract_pending' && !in_array($daSt, ['approved', 'finalized', 'adopted', 'completed', 'rejected', 'withdrawn'], true)) {
        $dashInterviewApps[] = $da;
    }
}
$dashTaskFilter = trim((string)($_GET['task'] ?? 'all'));
$dashStatusFilter = trim((string)($_GET['status'] ?? 'all'));
$dashSearchFilter = trim((string)($_GET['search'] ?? ''));
$dashFilteredApps = array_values(array_filter($dashApps, static function (array $row) use ($dashTaskFilter, $dashStatusFilter, $dashSearchFilter): bool {
    if ($dashTaskFilter !== 'all' && ($row['tab_category'] ?? '') !== $dashTaskFilter) {
        return false;
    }
    $rowSt = strtolower(trim((string)($row['status'] ?? '')));
    if ($dashStatusFilter !== 'all') {
        if ($dashStatusFilter === 'finalized') {
            if (!in_array($rowSt, ['finalized', 'adopted', 'completed'], true)) {
                return false;
            }
        } elseif ($rowSt !== strtolower($dashStatusFilter)) {
            return false;
        }
    }
    if ($dashSearchFilter !== '') {
        $haystack = strtolower(
            (string)($row['applicant_name'] ?? '') . ' '
            . (string)($row['pet_name'] ?? '') . ' '
            . (string)($row['pet_id'] ?? '') . ' '
            . (string)($row['reference_id'] ?? '') . ' '
            . (string)($row['email'] ?? '') . ' '
            . (string)($row['location'] ?? '') . ' '
            . (string)($row['status_label'] ?? '')
        );
        if (strpos($haystack, strtolower($dashSearchFilter)) === false) {
            return false;
        }
    }
    return true;
}));
$dashPage = max(1, (int)($_GET['page'] ?? 1));
$dashPerPage = 5;
$dashFilteredTotal = count($dashFilteredApps);
$dashTotalPages = max(1, (int)ceil($dashFilteredTotal / $dashPerPage));
$dashPage = min($dashPage, $dashTotalPages);
$dashPageRows = array_slice($dashFilteredApps, ($dashPage - 1) * $dashPerPage, $dashPerPage);
?>
<!DOCTYPE html>

<html class="h-full" lang="en"><head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Adoptly Admin Portal - Dashboard &amp; Overview</title>
<!-- Google Fonts: Poppins, Plus Jakarta Sans, Hanken Grotesk -->
<link href="../assets/vendor/fonts/fonts.css" rel="stylesheet"/>
<!-- Material Symbols Outlined -->
<link href="../assets/vendor/fonts/material-symbols.css" rel="stylesheet"/>
<!-- Tailwind CSS CDN -->
<script src="../assets/vendor/tailwindcss.js"></script>
<script id="tailwind-config">
    tailwind.config = {
      darkMode: "class",
      theme: {
        extend: {
          colors: {
            brand: {
              DEFAULT: "#E05A4F",
              50: "#FDFAF9",
              100: "#FBECEB",
              200: "#F7D3D0",
              500: "#E05A4F",
              600: "#CB493E",
              700: "#B0372D",
            },
            surface: "#F8F9FA",
            card: "#FFFFFF",
          },
          fontFamily: {
            sans: ['Poppins', 'Plus Jakarta Sans', 'Hanken Grotesk', 'sans-serif'],
            mono: ['JetBrains Mono', 'monospace'],
          }
        }
      }
    }
  </script>
<style>
    .material-symbols-outlined {
      font-family: 'Material Symbols Outlined';
      font-weight: normal;
      font-style: normal;
      font-size: 20px;
      line-height: 1;
      display: inline-block;
      text-transform: none;
      letter-spacing: normal;
      word-wrap: normal;
      white-space: nowrap;
      direction: ltr;
      -webkit-font-smoothing: antialiased;
      vertical-align: middle;
    }
    ::-webkit-scrollbar {
      width: 5px;
      height: 5px;
    }
    ::-webkit-scrollbar-track {
      background: #F1F3F5;
    }
    ::-webkit-scrollbar-thumb {
      background: #D1D5DB;
      border-radius: 4px;
    }
  </style>
</head>
<body class="h-full bg-[#f8f9fa] font-sans text-slate-800 antialiased overflow-x-hidden">
<div class="flex min-h-screen w-full">
<!-- 1. FIXED LEFT SIDEBAR (w-64) -->
<?php require __DIR__ . '/admin_sidebar.php'; ?>
<!-- 2. MAIN CONTENT AREA -->
<div class="ml-64 flex-1 min-w-0 flex flex-col h-screen overflow-y-auto bg-[#f8f9fa]">
<!-- Top Header Navigation Bar -->
<header class="h-16 bg-white border-b border-slate-200 flex-shrink-0 px-8 flex items-center justify-between sticky top-0 z-20">
<!-- Breadcrumbs Navigation -->
<div class="flex items-center gap-2 text-xs text-slate-500 font-medium">
<span class="hover:text-slate-800 cursor-pointer">ADMIN PORTAL</span>
<span class="material-symbols-outlined text-slate-400 text-[16px]">chevron_right</span>
<span class="text-slate-800 font-semibold">Dashboard</span>
</div>
<!-- Center & Right Utilities -->
<div class="flex items-center gap-6">
<!-- Universal Search Bar -->
<form action="ADOPTION_REVIEW_V1.php" method="GET" class="relative w-80">
<span class="material-symbols-outlined absolute left-3 top-2.5 text-slate-400 text-[18px]">search</span>
<input name="search" class="w-full h-9 pl-9 pr-12 rounded-lg bg-slate-100/80 border-transparent text-xs text-slate-700 placeholder-slate-400 focus:bg-white focus:border-brand focus:ring-1 focus:ring-brand outline-none transition-all" placeholder="Search pets, applications, users..." type="text"/>
<button type="submit" class="absolute right-2.5 top-2 px-1.5 py-0.5 rounded border border-slate-200 bg-white font-mono text-[10px] text-slate-400 select-none hover:text-slate-700">↵</button>
</form>
<!-- Notification & Help Icons -->
<div class="flex items-center gap-2 text-slate-500">
<button onclick="window.location.href='alert_notif.php'" class="relative p-2 rounded-lg hover:bg-slate-100 hover:text-slate-700 transition-colors" type="button" title="View Notifications">
<span class="material-symbols-outlined text-[20px]">notifications</span>
<?php if ($dashAlertBadgeCount > 0): ?>
<span class="absolute top-1.5 right-1.5 w-4 h-4 bg-brand text-white font-mono text-[10px] font-bold rounded-full flex items-center justify-center leading-none"><?= (int)$dashAlertBadgeCount ?></span>
<?php endif; ?>
</button>
<button onclick="window.location.href='alert_notif.php'" class="p-2 rounded-lg hover:bg-slate-100 hover:text-slate-700 transition-colors" type="button" title="System Alerts & Help">
<span class="material-symbols-outlined text-[20px]">help</span>
</button>
</div>
<div class="h-6 w-px bg-slate-200"></div>
<!-- Admin User Profile -->
<?php $dashProfileTarget = admin_has_permission('staff_management', $dashAdminProfile) ? "STAFF_ACCESS_AND_ROLE_PERMISSION.php" : "v1_dashboard.php#my-access"; ?>
<div onclick="window.location.href='<?= $dashProfileTarget ?>'" class="flex items-center gap-3 cursor-pointer group" title="<?= admin_has_permission('staff_management', $dashAdminProfile) ? 'Staff Role & Permissions' : 'Active Staff Profile' ?>">
<div class="w-9 h-9 rounded-full bg-brand text-white flex items-center justify-center font-bold text-sm shadow-sm group-hover:bg-brand-600 transition-colors">
<span class="material-symbols-outlined text-[20px]">person</span>
</div>
<div class="flex flex-col text-left">
<span class="text-xs font-semibold text-slate-900 leading-tight"><?= htmlspecialchars(get_current_admin_name()) ?></span>
<span class="text-[11px] text-slate-400 leading-tight"><?= htmlspecialchars(get_current_admin_role()) ?></span>
</div>
<span class="material-symbols-outlined text-slate-400 text-[18px]">arrow_drop_down</span>
</div>
</div>
</header>
<!-- Main Operational Body -->
<main class="flex-1 p-8 space-y-6">
<?php if (!empty($_GET['denied'])): ?>
<div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-xs flex items-center justify-between shadow-xs">
  <div class="flex items-center gap-2.5">
    <span class="material-symbols-outlined text-red-600 text-[20px]">gpp_bad</span>
    <div>
      <span class="font-bold">Access Denied:</span>
      Your assigned role (<strong><?= htmlspecialchars($dashAdminProfile['role'] ?? 'Staff') ?></strong>) does not have permission to open <strong><?= htmlspecialchars((string)($_GET['module'] ?? 'that module')) ?></strong>
      <?php if (!empty($_GET['req'])): ?>
        <span class="font-mono text-[11px] text-red-700">(Required flag: <?= htmlspecialchars((string)$_GET['req']) ?>)</span>
      <?php endif; ?>.
      Contact a Tier 1 Shelter Administrator to grant access in Staff Access &amp; Role Permissions.
    </div>
  </div>
  <a href="v1_dashboard.php" class="text-red-700 hover:underline font-bold ml-4 shrink-0">Dismiss</a>
</div>
<?php endif; ?>
<!-- Welcome Header & Action Bar -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
<div>
<div class="flex items-center gap-3 flex-wrap">
<h1 class="text-2xl font-bold tracking-tight text-slate-900">Welcome back, <?= htmlspecialchars($dashAdminProfile['name']) ?></h1>
<span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-slate-100 border border-slate-200/60 font-mono text-slate-700 text-[11px]">
<span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
              LIVE PORTAL
            </span>
<span id="my-access" class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-brand-50 border border-brand-200 text-brand text-[11px] font-semibold">
  <?= htmlspecialchars($dashAdminProfile['tier'] ?? 'Staff Policy') ?> • <?= htmlspecialchars($dashAdminProfile['role'] ?? '') ?>
</span>
</div>
<p class="text-xs text-slate-500 mt-1">
            Here is what requires your attention across Philippine shelters and adopter queues today. • <span class="text-slate-600 font-medium"><?= $dashPendingCount ?> active queues • <?= $dashPetsTotal ?> live pets</span>
</p>
</div>
<!-- Action Bar: Date selector, Refresh button, + Add New Pet -->
<div class="flex items-center gap-2.5">
<div class="flex items-center gap-1.5 px-3 py-2 rounded-lg bg-white border border-slate-200 text-slate-700 text-xs font-semibold shadow-sm cursor-pointer hover:bg-slate-50 transition-colors">
<span class="material-symbols-outlined text-slate-500 text-[16px]">calendar_today</span>
<span>Today: <?= date('M d, Y') ?></span>
<span class="material-symbols-outlined text-slate-400 text-[16px]">arrow_drop_down</span>
</div>
<button onclick="window.location.reload()" class="px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50 hover:border-slate-300 transition-colors flex items-center gap-1.5 shadow-sm" title="Refresh data" type="button">
<span class="material-symbols-outlined text-slate-500 text-[18px]">refresh</span>
<span>Refresh</span>
</button>
<?php if (admin_has_permission('medical_records', $dashAdminProfile)): ?>
<button class="px-4 py-2 rounded-lg bg-brand text-white text-xs font-semibold hover:bg-brand-600 transition-all flex items-center gap-1.5 shadow-sm" type="button" onclick="window.location.href='ADD_PET_LISTING.php?edit_pet=new'">
<span class="material-symbols-outlined text-white text-[18px]">add</span>
<span>+ Add New Pet</span>
</button>
<?php endif; ?>
</div>
</div>
<!-- Main Content 2-Column Grid -->
<div class="grid grid-cols-12 gap-6 items-start">
<!-- LEFT COLUMN: Action Items & Recent Activity (Col 8) -->
<div class="col-span-12 xl:col-span-8 bg-white rounded-xl border border-slate-200/80 shadow-sm overflow-hidden flex flex-col">
<!-- Card Header & View All Link -->
<div class="px-6 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
<div>
<h2 class="text-base font-bold text-slate-900">Action Items &amp; Recent Activity</h2>
<p class="text-xs text-slate-500 mt-0.5">High-priority operational queue items across intake, licensing, and screening</p>
</div>
<a class="text-xs font-semibold text-brand hover:underline flex items-center gap-1 self-start sm:self-center" href="ADOPTION_REVIEW_V1.php">
<span>View All <?= $dashTotalTasks ?> Tasks</span>
<span class="material-symbols-outlined text-[16px]">arrow_forward</span>
</a>
</div>
<!-- Filter Row Toolbar -->
<form method="GET" action="v1_dashboard.php" class="p-3.5 bg-slate-50/60 border-b border-slate-200/80 flex flex-col md:flex-row items-stretch md:items-center gap-2.5 text-xs">
<!-- Search tasks input -->
<div class="relative flex-1">
<span class="material-symbols-outlined absolute left-3 top-2.5 text-slate-400 text-[18px]">search</span>
<input name="search" value="<?= htmlspecialchars($dashSearchFilter, ENT_QUOTES, 'UTF-8') ?>" class="w-full h-9 pl-9 pr-14 rounded-lg bg-white border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:border-brand focus:ring-1 focus:ring-brand outline-none transition-all" placeholder="Filter tasks, applicants, pet IDs..." type="text"/>
<?php if ($dashSearchFilter !== ''): ?>
<a href="v1_dashboard.php?task=<?= urlencode($dashTaskFilter) ?>&amp;status=<?= urlencode($dashStatusFilter) ?>" class="absolute right-8 top-2 text-slate-400 hover:text-slate-700 px-1" title="Clear search">&times;</a>
<?php endif; ?>
<button type="submit" class="absolute right-2 top-2 px-1.5 py-0.5 rounded border border-slate-200 bg-slate-50 font-mono text-[10px] text-slate-500 hover:text-slate-800" title="Apply search">↵</button>
</div>
<!-- Task & Status filter dropdowns -->
<div class="flex items-center gap-2 flex-wrap">
<select name="task" onchange="this.form.submit()" class="h-9 px-3 rounded-lg bg-white border border-slate-200 text-slate-700 font-medium text-xs outline-none cursor-pointer">
<option value="all" <?= $dashTaskFilter === 'all' ? 'selected' : '' ?>>Task: All Types</option>
<option value="review_applications" <?= $dashTaskFilter === 'review_applications' ? 'selected' : '' ?>>Task: New Review</option>
<option value="verify_documents" <?= $dashTaskFilter === 'verify_documents' ? 'selected' : '' ?>>Task: Doc Verification</option>
<option value="schedule_interviews" <?= $dashTaskFilter === 'schedule_interviews' ? 'selected' : '' ?>>Task: Meet &amp; Greet</option>
<option value="record_adoptions" <?= $dashTaskFilter === 'record_adoptions' ? 'selected' : '' ?>>Task: Finalized Record</option>
</select>
<select name="status" onchange="this.form.submit()" class="h-9 px-3 rounded-lg bg-white border border-slate-200 text-slate-700 font-medium text-xs outline-none cursor-pointer">
<option value="all" <?= $dashStatusFilter === 'all' ? 'selected' : '' ?>>Status: All Active</option>
<option value="pending_review" <?= $dashStatusFilter === 'pending_review' ? 'selected' : '' ?>>Status: Pending Review</option>
<option value="verify_docs" <?= $dashStatusFilter === 'verify_docs' ? 'selected' : '' ?>>Status: Docs in Review</option>
<option value="interview_scheduled" <?= $dashStatusFilter === 'interview_scheduled' ? 'selected' : '' ?>>Status: Interview Scheduled</option>
<option value="contract_pending" <?= $dashStatusFilter === 'contract_pending' ? 'selected' : '' ?>>Status: Contract Pending</option>
<option value="approved" <?= $dashStatusFilter === 'approved' ? 'selected' : '' ?>>Status: Approved</option>
<option value="finalized" <?= $dashStatusFilter === 'finalized' ? 'selected' : '' ?>>Status: Finalized / Adopted</option>
<option value="rejected" <?= $dashStatusFilter === 'rejected' ? 'selected' : '' ?>>Status: Rejected</option>
</select>
</div>
</form>
<!-- Data Table styled identically to SCREEN_3 -->
<div class="overflow-x-auto">
<table class="w-full text-left border-collapse text-xs">
<thead>
<tr class="bg-slate-100/70 border-b border-slate-200 text-[11px] font-bold text-slate-400 uppercase tracking-wider h-9">
<th class="px-4 py-2.5">SUBJECT / ENTITY</th>
<th class="px-3 py-2.5">TASK TYPE</th>
<th class="px-3 py-2.5">DATE SUBMITTED</th>
<th class="px-3 py-2.5">STATUS</th>
</tr>
</thead>
<tbody class="divide-y divide-slate-100 text-slate-700">
<?php if (empty($dashPageRows)): ?>
<tr><td colspan="4" class="px-4 py-8 text-center text-slate-400">No applications match the current filter.</td></tr>
<?php else: foreach ($dashPageRows as $row):
    $appName = trim((string)($row['applicant_name'] ?? 'Applicant'));
    $nameParts = preg_split('/\s+/', preg_replace('/[^A-Za-z\s]/', '', $appName)) ?: ['A', 'P'];
    $initials = strtoupper(substr($nameParts[0] ?? 'A', 0, 1) . substr($nameParts[1] ?? ($nameParts[0] ?? 'P'), 0, 1));
    $petName = trim((string)($row['pet_name'] ?? 'Bella'));
    $petId = trim((string)($row['pet_id'] ?? '#A8492'));
    $petImg = get_admin_pet_image($petName);
    $tabCat = (string)($row['tab_category'] ?? 'review_applications');
    $st = strtolower(trim((string)($row['status'] ?? 'pending_review')));
    $stLabel = (string)($row['status_label'] ?? 'Pending Review');
    $targetHref = $tabCat === 'schedule_interviews'
        ? ('Meet_and_Greet_V1.php?app_id=' . (int)($row['id'] ?? 0) . '&pet=' . urlencode($petName))
        : ('ADOPTION_REVIEW_V1.php?tab=' . urlencode($tabCat) . '&search=' . urlencode((string)($row['reference_id'] ?? $appName)));
    if (in_array($st, ['approved', 'finalized', 'adopted', 'completed'], true)) {
        $badgeCls = 'bg-emerald-50 text-emerald-700 border-emerald-200'; $dotCls = 'bg-emerald-500';
    } elseif ($st === 'rejected') {
        $badgeCls = 'bg-rose-50 text-rose-700 border-rose-200'; $dotCls = 'bg-rose-500';
    } elseif ($st === 'withdrawn') {
        $badgeCls = 'bg-slate-100 text-slate-600 border-slate-200'; $dotCls = 'bg-slate-400';
    } elseif (in_array($st, ['interview_scheduled', 'contract_pending'], true)) {
        $badgeCls = 'bg-blue-50 text-blue-700 border-blue-200'; $dotCls = 'bg-blue-500';
    } elseif ($st === 'verify_docs') {
        $badgeCls = 'bg-purple-50 text-purple-700 border-purple-200'; $dotCls = 'bg-purple-500';
    } else {
        $badgeCls = 'bg-amber-50 text-amber-700 border-amber-200'; $dotCls = 'bg-amber-500';
    }
    $taskTitle = $tabCat === 'verify_documents' ? 'Document Verification' : ($tabCat === 'schedule_interviews' ? 'Meet & Greet Evaluation' : ($tabCat === 'record_adoptions' ? 'Placement Record' : 'Adoption Application'));
    $taskSub = db_normalize_ph_location((string)($row['location'] ?? 'Quezon City, Metro Manila')) . ' • ' . ($row['reference_id'] ?? '#APP');
    $submittedAt = !empty($row['created_at']) ? date('M d, Y', strtotime((string)$row['created_at'])) : date('M d, Y');
?>
<tr class="hover:bg-slate-50 transition-colors cursor-pointer" onclick="window.location.href='<?= htmlspecialchars($targetHref, ENT_QUOTES, 'UTF-8') ?>'">
<td class="px-4 py-3.5 align-middle">
<div class="flex items-center gap-3">
<div class="w-9 h-9 rounded-full bg-slate-100 text-slate-700 font-mono font-bold text-xs flex items-center justify-center border border-slate-200 flex-shrink-0">
<?= htmlspecialchars($initials) ?>
</div>
<div class="flex flex-col">
<span class="font-bold text-slate-900 text-[13px]"><?= htmlspecialchars($appName) ?></span>
<span class="text-slate-400 text-[11px] flex items-center gap-1.5 mt-0.5">
<img src="<?= htmlspecialchars($petImg) ?>" alt="<?= htmlspecialchars($petName) ?>" class="w-4 h-4 rounded-full object-cover inline-block" onerror="this.src='../photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg'"/>
Target: <span class="font-medium text-slate-600"><?= htmlspecialchars($petName) ?> (<?= htmlspecialchars($petId) ?>)</span>
</span>
</div>
</div>
</td>
<td class="px-3 py-3.5 align-middle">
<div class="flex flex-col">
<span class="font-medium text-slate-900"><?= htmlspecialchars($taskTitle) ?></span>
<span class="text-slate-400 text-[11px]"><?= htmlspecialchars($taskSub) ?></span>
</div>
</td>
<td class="px-3 py-3.5 align-middle">
<span class="font-mono text-[11px] font-medium text-slate-900"><?= htmlspecialchars($submittedAt) ?></span>
</td>
<td class="px-3 py-3.5 align-middle">
<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border font-medium text-[11px] <?= $badgeCls ?>">
<span class="w-1.5 h-1.5 rounded-full <?= $dotCls ?>"></span>
<?= htmlspecialchars($stLabel) ?>
</span>
</td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
<!-- Table Footer Pagination -->
<div class="px-4 py-3 bg-slate-50/80 border-t border-slate-200 flex items-center justify-between text-xs text-slate-500 mt-auto">
<span>Showing <strong class="text-slate-800"><?= count($dashPageRows) ?></strong> of <?= $dashFilteredTotal ?> operational items</span>
<div class="flex items-center gap-3">
<span class="font-mono">Page <?= $dashPage ?> of <?= $dashTotalPages ?></span>
<div class="flex items-center gap-1">
<a href="?task=<?= urlencode($dashTaskFilter) ?>&amp;status=<?= urlencode($dashStatusFilter) ?>&amp;search=<?= urlencode($dashSearchFilter) ?>&amp;page=<?= max(1, $dashPage - 1) ?>" class="p-1.5 rounded <?= $dashPage <= 1 ? 'bg-slate-100 text-slate-400 pointer-events-none' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50 shadow-sm' ?>">
<span class="material-symbols-outlined text-[16px]">chevron_left</span>
</a>
<a href="?task=<?= urlencode($dashTaskFilter) ?>&amp;status=<?= urlencode($dashStatusFilter) ?>&amp;search=<?= urlencode($dashSearchFilter) ?>&amp;page=<?= min($dashTotalPages, $dashPage + 1) ?>" class="p-1.5 rounded <?= $dashPage >= $dashTotalPages ? 'bg-slate-100 text-slate-400 pointer-events-none' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50 shadow-sm' ?>">
<span class="material-symbols-outlined text-[16px]">chevron_right</span>
</a>
</div>
</div>
</div>
</div>
<!-- RIGHT COLUMN: Tactical Action Widgets (Col 4) -->
<div class="col-span-12 xl:col-span-4 flex flex-col gap-6">
<!-- Card 1: Upcoming Interviews -->
<div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-5 flex flex-col">
<div class="flex items-center justify-between pb-3 border-b border-slate-100">
<div class="flex items-center gap-2">
<h3 class="text-sm font-bold text-slate-900">Upcoming Interviews</h3>
<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-blue-50 text-blue-700 font-mono"><?= count($dashInterviewApps) ?> Active</span>
</div>
<a class="text-xs font-semibold text-brand hover:underline" href="Meet_and_Greet_V1.php">Calendar</a>
</div>
<div class="flex flex-col gap-3 mt-3.5">
<?php if (empty($dashInterviewApps)): ?>
<div class="p-3 rounded-lg bg-slate-50 border border-slate-200/80 text-xs text-slate-500">
No upcoming Meet &amp; Greet interviews queued right now. <a href="Meet_and_Greet_V1.php" class="text-brand font-semibold hover:underline">Open Meet &amp; Greet Hub →</a>
</div>
<?php else: foreach (array_slice($dashInterviewApps, 0, 3) as $idx => $iv):
    $ivSlot = str_ireplace(['CST', 'EST'], 'PHT', trim((string)($iv['interview_slot'] ?? 'Tomorrow, 2:30 PM PHT')));
    $ivHostMeta = function_exists('db_resolve_verified_staff_meta')
        ? db_resolve_verified_staff_meta((string)($iv['reviewer'] ?? ''))
        : ['name' => 'Marco Reyes'];
    $ivHost = $ivHostMeta['name'];
?>
<div class="p-3 rounded-lg bg-slate-50 border border-slate-200/80 flex flex-col gap-2">
<div class="flex items-center justify-between">
<span class="px-2 py-0.5 rounded <?= $idx === 0 ? 'bg-brand text-white' : 'bg-slate-200 text-slate-700' ?> font-mono text-[10px] font-bold"><?= htmlspecialchars($ivSlot) ?></span>
<a class="text-brand font-semibold text-xs flex items-center gap-0.5 hover:underline" href="Meet_and_Greet_V1.php?app_id=<?= (int)($iv['id'] ?? 0) ?>&amp;pet=<?= urlencode((string)($iv['pet_name'] ?? '')) ?>">
Join <span class="material-symbols-outlined text-[14px]">videocam</span>
</a>
</div>
<div>
<span class="font-bold text-slate-900 text-xs block"><?= htmlspecialchars((string)($iv['applicant_name'] ?? 'Adopter')) ?></span>
<span class="text-[11px] text-slate-500">Applicant for <span class="font-medium text-slate-700"><?= htmlspecialchars((string)($iv['pet_name'] ?? 'Pet')) ?> (<?= htmlspecialchars((string)($iv['pet_id'] ?? '#PET')) ?>)</span></span>
</div>
<div class="flex items-center justify-between text-[11px] text-slate-400 pt-1 border-t border-slate-200/60">
<span>Host: <?= htmlspecialchars($ivHost) ?></span>
<span class="font-mono text-[10px]"><?= htmlspecialchars((string)($iv['reference_id'] ?? '#APP')) ?></span>
</div>
</div>
<?php endforeach; endif; ?>
</div>
</div>
<!-- Card 2: System Health & Sync (ALL OK) -->
<div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-5 flex flex-col">
<div class="flex items-center justify-between pb-3 border-b border-slate-100">
<div class="flex items-center gap-2">
<span class="w-2 h-2 rounded-full bg-emerald-500"></span>
<h3 class="text-sm font-bold text-slate-900">System Health &amp; Sync</h3>
</div>
<span class="font-mono text-xs font-bold text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">ALL OK</span>
</div>
<div class="flex flex-col gap-2.5 mt-3.5">
<!-- Item 1: Shelter API Feed -->
<div class="flex items-center justify-between p-2.5 rounded-lg bg-slate-50 border border-slate-200/70">
<div class="flex items-center gap-2.5">
<span class="material-symbols-outlined text-[18px] text-emerald-600">check_circle</span>
<div class="flex flex-col">
<span class="text-xs font-semibold text-slate-900">Shelter API Feed (18/18)</span>
<span class="text-[10px] text-slate-400">Chameleon &amp; PetPoint endpoints live</span>
</div>
</div>
<span class="font-mono text-xs text-emerald-600 font-bold">99.9%</span>
</div>
<!-- Item 2: Doc Encryption Vault -->
<div class="flex items-center justify-between p-2.5 rounded-lg bg-slate-50 border border-slate-200/70">
<div class="flex items-center gap-2.5">
<span class="material-symbols-outlined text-[18px] text-emerald-600">check_circle</span>
<div class="flex flex-col">
<span class="text-xs font-semibold text-slate-900">Doc Encryption Vault</span>
<span class="text-[10px] text-slate-400">AES-256 ID documents active</span>
</div>
</div>
<span class="font-mono text-[11px] text-emerald-600 font-bold">Secure</span>
</div>
<!-- Item 3: Database Snapshot -->
<div class="flex items-center justify-between p-2.5 rounded-lg bg-slate-50 border border-slate-200/70">
<div class="flex items-center gap-2.5">
<span class="material-symbols-outlined text-[18px] text-blue-600">cloud_sync</span>
<div class="flex flex-col">
<span class="text-xs font-semibold text-slate-900">Database Snapshot</span>
<span class="text-[10px] text-slate-400">AWS RDS Multi-AZ Replication</span>
</div>
</div>
<span class="font-mono text-[11px] text-slate-400">10m ago</span>
</div>
</div>
</div>
</div>
</div>
</main>
</div>
</div>
</body></html>
