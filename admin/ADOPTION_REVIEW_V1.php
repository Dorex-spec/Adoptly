<?php
header('Content-Type: text/html; charset=UTF-8');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../database/db.php';

$adminFeedback = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['admin_action'])) {
    $targetAppId = $_POST['target_app_id'] ?? null;
    $targetApp = $targetAppId ? db_get_application($targetAppId) : null;
    $targetRef = $targetApp['reference_id'] ?? '#APP-8492';
    $targetApplicant = $targetApp['applicant_name'] ?? 'Applicant';
    $targetPet = $targetApp['pet_name'] ?? 'Pet';

    $isCurrentSessionUser = (!empty($_SESSION['current_app_ref']) && $_SESSION['current_app_ref'] === $targetRef)
        || (!empty($_SESSION['loggedInUser']) && strtolower((string)$_SESSION['loggedInUser']) === strtolower((string)($targetApp['user_email'] ?? '')))
        || ($targetRef === '#APP-8492' || $targetApplicant === 'Sarah Jenkins');

    if ($_POST['admin_action'] === 'reject') {
        db_update_application_stage($targetRef, 'record_adoptions', 3, 'rejected', 'Application Rejected');
        if ($isCurrentSessionUser) {
            $_SESSION['adoption_submitted'] = true;
            $_SESSION['adoption_milestone_stage'] = 3;
            $_SESSION['adoption_decision'] = 'rejected';
        }
        $adminFeedback = ['type' => 'rejected', 'text' => "Application for {$targetApplicant} (adopting {$targetPet}) marked REJECTED."];
    } elseif ($_POST['admin_action'] === 'advance_meet') {
        db_update_application_stage($targetRef, 'schedule_interviews', 2, 'interview_scheduled', 'Interview Scheduled');
        if ($isCurrentSessionUser) {
            $_SESSION['adoption_submitted'] = true;
            $_SESSION['adoption_milestone_stage'] = 2;
        }
        $adminFeedback = ['type' => 'meet', 'text' => "Application for {$targetApplicant} (adopting {$targetPet}) advanced to Schedule Interviews (Stage 02)."];
    } elseif ($_POST['admin_action'] === 'advance_verify') {
        db_update_application_stage($targetRef, 'verify_documents', 1, 'verify_docs', 'Docs in Review');
        if ($isCurrentSessionUser) {
            $_SESSION['adoption_submitted'] = true;
            $_SESSION['adoption_milestone_stage'] = 1;
        }
        $adminFeedback = ['type' => 'verify', 'text' => "Application for {$targetApplicant} (adopting {$targetPet}) advanced to Verify Documents (Stage 01)."];
    } elseif ($_POST['admin_action'] === 'approve_advance') {
        db_update_application_stage($targetRef, 'record_adoptions', 3, 'approved', 'Adopted / Finalized');
        if ($isCurrentSessionUser) {
            $_SESSION['adoption_submitted'] = true;
            $_SESSION['adoption_milestone_stage'] = 3;
            $_SESSION['adoption_decision'] = 'approved';
        }
        $adminFeedback = ['type' => 'approved', 'text' => "Application for {$targetApplicant} (adopting {$targetPet}) APPROVED & Finalized!"];
    }
}

// Stage counts from SQL database
$counts = db_get_stage_counts();
$activeTab = $_POST['tab'] ?? ($_GET['tab'] ?? 'review_applications');
$searchQuery = $_GET['search'] ?? '';
$speciesFilter = $_GET['species'] ?? 'all';
$applications = db_get_applications($activeTab, $searchQuery, $speciesFilter);

$selectedAppId = $_GET['app_id'] ?? null;
$selectedApp = null;
if ($selectedAppId) {
    $selectedApp = db_get_application($selectedAppId);
}
if (!$selectedApp && !empty($applications)) {
    $selectedApp = $applications[0];
}
?>
<!DOCTYPE html>

<html class="h-full" lang="en"><head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Adoptly Admin Portal - Applications Review</title>
<!-- Google Fonts: Poppins & Plus Jakarta Sans -->
<link href="https://fonts.googleapis.com" rel="preconnect"/>
<link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect"/>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&amp;family=Poppins:wght@300;400;500;600;700&amp;family=JetBrains+Mono:wght@400;500;600&amp;display=swap" rel="stylesheet"/>
<!-- Material Symbols Outlined -->
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
<!-- Tailwind CSS CDN -->
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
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
            slate: {
              850: "#15202B",
            }
          },
          fontFamily: {
            sans: ['Poppins', 'Plus Jakarta Sans', 'sans-serif'],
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
<!-- 1. LEFT SIDEBAR (fixed width 64) -->
<?php require __DIR__ . '/admin_sidebar.php'; ?>
<!-- 2. MAIN CONTENT AREA (fluid, flex-1, overflow-y-auto) -->
<div class="ml-64 flex-1 min-w-0 flex flex-col h-screen overflow-y-auto bg-[#f8f9fa]">
<!-- Top Header Navigation Bar -->
<header class="h-16 bg-white border-b border-slate-200 flex-shrink-0 px-8 flex items-center justify-between sticky top-0 z-20">
<!-- Breadcrumbs Navigation -->
<div class="flex items-center gap-2 text-xs text-slate-500 font-medium">
<a href="v1_dashboard.php" class="hover:text-slate-800 cursor-pointer">ADMIN PORTAL</a>
<span class="material-symbols-outlined text-slate-400 text-[16px]">chevron_right</span>
<span class="text-slate-800 font-semibold">Adoption Workflow</span>
</div>
<!-- Center & Right Utilities -->
<div class="flex items-center gap-6">
<!-- Search Bar -->
<form action="ADOPTION_REVIEW_V1.php" method="GET" class="relative w-80">
<span class="material-symbols-outlined absolute left-3 top-2.5 text-slate-400 text-[18px]">search</span>
<input name="search" value="<?= htmlspecialchars($searchQuery ?? '') ?>" class="w-full h-9 pl-9 pr-12 rounded-lg bg-slate-100/80 border-transparent text-xs text-slate-700 placeholder-slate-400 focus:bg-white focus:border-brand focus:ring-1 focus:ring-brand outline-none transition-all" placeholder="Search pets, applications, users..." type="text"/>
<span class="absolute right-2.5 top-2 px-1.5 py-0.5 rounded border border-slate-200 bg-white font-mono text-[10px] text-slate-400 select-none">⌘K</span>
</form>
<!-- Notification & Help Icons -->
<div class="flex items-center gap-2 text-slate-500">
<button onclick="window.location.href='alert_notif.php'" class="relative p-2 rounded-lg hover:bg-slate-100 hover:text-slate-700 transition-colors" title="Notifications">
<span class="material-symbols-outlined text-[20px]">notifications</span>
<span class="absolute top-1.5 right-1.5 w-4 h-4 bg-brand text-white font-mono text-[10px] font-bold rounded-full flex items-center justify-center leading-none">4</span>
</button>
<button onclick="window.location.href='alert_notif.php'" class="p-2 rounded-lg hover:bg-slate-100 hover:text-slate-700 transition-colors" title="Help &amp; Support">
<span class="material-symbols-outlined text-[20px]">help</span>
</button>
</div>
<div class="h-6 w-px bg-slate-200"></div>
<!-- User Profile -->
<div onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISION_.php'" class="flex items-center gap-3 cursor-pointer group" title="Staff Access Settings">
<div class="w-9 h-9 rounded-full bg-brand text-white flex items-center justify-center font-bold text-sm shadow-sm group-hover:bg-brand-600 transition-colors">
<span class="material-symbols-outlined text-[20px]">person</span>
</div>
<div class="flex flex-col text-left">
<span class="text-xs font-semibold text-slate-900 leading-tight">Admin User</span>
<span class="text-[11px] text-slate-400 leading-tight">Super Administrator</span>
</div>
<span class="material-symbols-outlined text-slate-400 text-[18px]">arrow_drop_down</span>
</div>
</div>
</header>
<!-- Main Operational Body -->
<main class="flex-1 p-8 space-y-6">
<?php if ($adminFeedback): ?>
<div class="p-4 rounded-xl <?= ($adminFeedback['type'] === 'rejected') ? 'bg-rose-50 border border-rose-200 text-rose-800' : 'bg-emerald-50 border border-emerald-200 text-emerald-800' ?> text-xs font-bold flex items-center justify-between shadow-sm">
  <div class="flex items-center gap-2">
    <span class="material-symbols-outlined text-[20px]"><?= ($adminFeedback['type'] === 'rejected') ? 'cancel' : 'check_circle' ?></span>
    <span><?= htmlspecialchars($adminFeedback['text']) ?></span>
  </div>
  <a href="../Dashboard_userProfile.php" target="_blank" class="underline font-bold ml-4 hover:opacity-80">
    Preview User Dashboard ↗
  </a>
</div>
<?php endif; ?>
<!-- Breadcrumb & SLA Queue Indicator Row -->
<div class="flex items-center justify-between">
<div class="flex items-center gap-1.5 text-xs text-slate-400">
<a href="v1_dashboard.php" class="hover:text-slate-700 cursor-pointer">Admin Portal</a>
<span class="material-symbols-outlined text-[14px]">chevron_right</span>
<a href="ADOPTION_REVIEW_V1.php" class="hover:text-slate-700 cursor-pointer">Adoption Management</a>
<span class="material-symbols-outlined text-[14px]">chevron_right</span>
<span class="text-brand font-semibold">Applications Review</span>
</div>
<div class="flex items-center gap-3 text-xs">
<div class="flex items-center gap-2 px-3 py-1 rounded-full bg-slate-100 border border-slate-200/60 font-mono text-slate-700">
<span class="w-2 h-2 rounded-full bg-brand animate-ping"></span>
<span class="font-bold"><?= (int)$counts['total'] ?></span>
<span class="text-slate-500 font-sans">Active in Intake Queue</span>
</div>
<div class="h-3.5 w-px bg-slate-300"></div>
<span class="font-mono text-slate-500">SLA Target: &lt; 48 hrs</span>
</div>
</div>
<!-- Page Title & Operational Action Buttons -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
<div>
<div class="flex items-center gap-3">
<h1 class="text-2xl font-bold tracking-tight text-slate-900">Adoption Workflow</h1>
<span class="px-2.5 py-0.5 rounded text-[11px] font-bold tracking-wider uppercase bg-brand-100 text-brand">Live Pipeline</span>
</div>
<p class="text-xs text-slate-500 mt-1">
              Review, verify qualifications, and advance live adopter applications across all affiliated municipal shelters.
            </p>
</div>
<div class="flex items-center gap-2.5">
<button onclick="alert('Batch Actions: Selected applicant records updated.');" class="px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50 hover:border-slate-300 transition-colors flex items-center gap-1.5 shadow-sm">
<span class="material-symbols-outlined text-slate-500 text-[18px]">checklist</span>
<span>Batch Actions</span>
</button>
<button onclick="window.location.href='ADOPTION_METRICS_V1_.php?tab=export'" class="px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50 hover:border-slate-300 transition-colors flex items-center gap-1.5 shadow-sm">
<span class="material-symbols-outlined text-slate-500 text-[18px]">file_download</span>
<span>Export Queue CSV</span>
</button>
<button onclick="window.location.href='../Adoption_process_form.php'" class="px-4 py-2 rounded-lg bg-brand text-white text-xs font-semibold hover:bg-brand-600 transition-all flex items-center gap-1.5 shadow-sm">
<span class="material-symbols-outlined text-white text-[18px]">add</span>
<span>+ Manual Application</span>
</button>
</div>
</div>
<?php if ($adminFeedback): ?>
<div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs flex items-center justify-between shadow-xs">
  <div class="flex items-center gap-2">
    <span class="material-symbols-outlined text-emerald-600 text-[20px]">check_circle</span>
    <span class="font-semibold"><?= htmlspecialchars($adminFeedback['text']) ?></span>
  </div>
  <a href="?tab=<?= urlencode($activeTab) ?>" class="text-slate-400 hover:text-slate-600 font-bold px-2 py-0.5">✕</a>
</div>
<?php endif; ?>
<!-- Pipeline Stages Tabs -->
<div class="flex items-center gap-2 p-1.5 bg-slate-200/60 rounded-xl overflow-x-auto text-xs font-medium">
  <!-- Tab 1: Review Applications -->
  <a href="?tab=review_applications" class="flex items-center gap-2 px-4 py-2 rounded-lg transition-all <?= ($activeTab === 'review_applications') ? 'bg-white text-slate-900 font-semibold shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60' ?>">
    <span class="material-symbols-outlined <?= ($activeTab === 'review_applications') ? 'text-brand' : 'text-slate-400' ?> text-[18px]">rate_review</span>
    <span>1. Review Applications</span>
    <span class="px-1.5 py-0.5 rounded text-[11px] <?= ($activeTab === 'review_applications') ? 'bg-brand text-white font-mono font-bold' : 'bg-slate-300/60 text-slate-600 font-mono font-bold' ?>">
      <?= (int)$counts['review_applications'] ?>
    </span>
  </a>

  <!-- Tab 2: Verify Documents -->
  <a href="?tab=verify_documents" class="flex items-center gap-2 px-4 py-2 rounded-lg transition-all <?= ($activeTab === 'verify_documents') ? 'bg-white text-slate-900 font-semibold shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60' ?>">
    <span class="material-symbols-outlined <?= ($activeTab === 'verify_documents') ? 'text-brand' : 'text-slate-400' ?> text-[18px]">verified_user</span>
    <span>2. Verify Documents</span>
    <span class="px-1.5 py-0.5 rounded text-[11px] <?= ($activeTab === 'verify_documents') ? 'bg-brand text-white font-mono font-bold' : 'bg-slate-300/60 text-slate-600 font-mono font-bold' ?>">
      <?= (int)$counts['verify_documents'] ?>
    </span>
  </a>

  <!-- Tab 3: Schedule Interviews -->
  <a href="?tab=schedule_interviews" class="flex items-center gap-2 px-4 py-2 rounded-lg transition-all <?= ($activeTab === 'schedule_interviews') ? 'bg-white text-slate-900 font-semibold shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60' ?>">
    <span class="material-symbols-outlined <?= ($activeTab === 'schedule_interviews') ? 'text-brand' : 'text-slate-400' ?> text-[18px]">calendar_add_on</span>
    <span>3. Schedule Interviews</span>
    <span class="px-1.5 py-0.5 rounded text-[11px] <?= ($activeTab === 'schedule_interviews') ? 'bg-brand text-white font-mono font-bold' : 'bg-slate-300/60 text-slate-600 font-mono font-bold' ?>">
      <?= (int)$counts['schedule_interviews'] ?>
    </span>
  </a>

  <!-- Tab 4: Record Adoptions -->
  <a href="?tab=record_adoptions" class="flex items-center gap-2 px-4 py-2 rounded-lg transition-all <?= ($activeTab === 'record_adoptions') ? 'bg-white text-slate-900 font-semibold shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60' ?>">
    <span class="material-symbols-outlined <?= ($activeTab === 'record_adoptions') ? 'text-brand' : 'text-slate-400' ?> text-[18px]">inventory_2</span>
    <span>4. Record Adoptions</span>
    <span class="px-1.5 py-0.5 rounded text-[11px] <?= ($activeTab === 'record_adoptions') ? 'bg-brand text-white font-mono font-bold' : 'bg-slate-300/60 text-slate-600 font-mono font-bold' ?>">
      <?= (int)$counts['record_adoptions'] ?>
    </span>
  </a>

  <!-- Tab All -->
  <a href="?tab=all" class="flex items-center gap-1.5 px-3 py-2 rounded-lg transition-all <?= ($activeTab === 'all') ? 'bg-white text-slate-900 font-semibold shadow-sm' : 'text-slate-500 hover:text-slate-900 hover:bg-white/60' ?>">
    <span class="material-symbols-outlined text-[16px]">list</span>
    <span>All</span>
    <span class="px-1.5 py-0.5 rounded text-[10px] bg-slate-200 text-slate-600 font-mono font-bold">
      <?= (int)$counts['total'] ?>
    </span>
  </a>
</div>
<!-- Filter & Control Toolbar -->
<form method="get" class="bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-sm flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3 text-xs">
  <input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">
  <!-- Applicant Search -->
  <div class="relative flex-1 max-w-md">
    <span class="material-symbols-outlined absolute left-3 top-2.5 text-slate-400 text-[18px]">search</span>
    <input name="search" class="w-full h-9 pl-9 pr-8 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:bg-white focus:border-brand focus:ring-1 focus:ring-brand outline-none" placeholder="Search applicant, pet, or email..." type="text" value="<?= htmlspecialchars($searchQuery) ?>"/>
    <?php if ($searchQuery !== ''): ?>
      <a href="?tab=<?= htmlspecialchars($activeTab) ?>" class="absolute right-2.5 top-2.5 text-slate-400 hover:text-slate-600" title="Clear search">
        <span class="material-symbols-outlined text-[16px]">cancel</span>
      </a>
    <?php endif; ?>
  </div>
  <!-- Dropdowns & Tags Filter Group -->
  <div class="flex items-center gap-2 flex-wrap">
    <!-- Species Filter -->
    <div class="flex items-center gap-1 px-3 h-9 rounded-lg bg-slate-50 border border-slate-200 text-slate-700">
      <span class="text-slate-400">Species:</span>
      <select name="species" onchange="this.form.submit()" class="bg-transparent border-none text-slate-800 font-medium text-xs focus:ring-0 cursor-pointer outline-none">
        <option value="all" <?= ($speciesFilter === 'all') ? 'selected' : '' ?>>All Species</option>
        <option value="cat" <?= ($speciesFilter === 'cat') ? 'selected' : '' ?>>Cats</option>
        <option value="dog" <?= ($speciesFilter === 'dog') ? 'selected' : '' ?>>Dogs</option>
        <option value="small pet" <?= ($speciesFilter === 'small pet') ? 'selected' : '' ?>>Small Pets</option>
      </select>
    </div>
    <!-- Queue Counter Tag -->
    <div class="flex items-center gap-1.5 px-3 h-9 rounded-lg bg-brand-50 border border-brand-200 text-brand font-medium">
      <span class="w-1.5 h-1.5 rounded-full bg-brand"></span>
      <span><?= count($applications) ?> Applicants in Queue</span>
    </div>
  </div>
</form>
<!-- Two-Column Primary Workspace Grid -->
<div class="grid grid-cols-12 gap-6 items-start">
<!-- LEFT COLUMN: Applications Review Table (Col 7) -->
<div class="col-span-12 xl:col-span-7 bg-white rounded-xl border border-slate-200/80 shadow-sm overflow-hidden flex flex-col">
<!-- Table Header Utility -->
<div class="px-4 py-3 bg-slate-50/80 border-b border-slate-200 flex items-center justify-between text-xs">
<div class="flex items-center gap-2 text-slate-500">
<span>Showing <strong class="text-slate-800"><?= count($applications) ?></strong> applications under <strong class="text-slate-900"><?= ucwords(str_replace('_', ' ', $activeTab)) ?></strong></span>
<span class="w-1 h-1 rounded-full bg-slate-300"></span>
<span class="text-brand font-semibold flex items-center gap-1">
<span class="material-symbols-outlined text-[15px]">pets</span> Live Adoption Database
</span>
</div>
<div class="flex items-center gap-1">
<a href="?tab=<?= htmlspecialchars($activeTab) ?>" class="p-1 rounded text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors" title="Refresh queue">
<span class="material-symbols-outlined text-[16px]">sync</span>
</a>
</div>
</div>
<!-- Table -->
<div class="overflow-x-auto">
<table class="w-full text-left border-collapse text-xs">
<thead>
<tr class="bg-slate-100/70 border-b border-slate-200 text-[11px] font-bold text-slate-400 uppercase tracking-wider h-9">
<th class="pl-4 pr-2 py-2.5 w-8">
<input class="rounded border-slate-300 text-brand focus:ring-brand accent-brand" type="checkbox"/>
</th>
<th class="px-3 py-2.5">APPLICANT</th>
<th class="px-3 py-2.5">PET REQUESTED</th>
<th class="px-3 py-2.5">QUEUE AGE / SLA</th>
<th class="px-3 py-2.5">STATUS</th>
<th class="px-3 py-2.5">REVIEWER</th>
</tr>
</thead>
<tbody class="divide-y divide-slate-100 text-slate-700">
<?php if (empty($applications)): ?>
<tr>
  <td colspan="6" class="px-4 py-12 text-center text-slate-400 text-xs">
    <div class="flex flex-col items-center justify-center gap-1.5">
      <span class="material-symbols-outlined text-[32px] text-slate-300">inbox</span>
      <span class="font-bold text-slate-700 text-sm">No applications in this category</span>
      <span class="text-[11px] text-slate-400">Applications submitted from the adopter portal will automatically appear here.</span>
    </div>
  </td>
</tr>
<?php else: ?>
<?php foreach ($applications as $app): 
  $isSelected = ($selectedApp && (int)$selectedApp['id'] === (int)$app['id']);
  $petImg = db_resolve_pet_photo($app['pet_name'] ?? 'Bella', true);
  $appUrl = "?tab=" . urlencode($activeTab) . "&app_id=" . (int)$app['id'] . ($searchQuery ? "&search=" . urlencode($searchQuery) : '') . ($speciesFilter !== 'all' ? "&species=" . urlencode($speciesFilter) : '');
?>
<tr class="<?= $isSelected ? 'bg-brand-50/40 hover:bg-brand-50/70 border-l-4 border-brand font-semibold' : 'hover:bg-slate-50 transition-colors border-l-4 border-transparent' ?> cursor-pointer" onclick="window.location.href='<?= $appUrl ?>'">
  <td class="pl-3 pr-2 py-3.5 align-middle" onclick="event.stopPropagation()">
    <input <?= $isSelected ? 'checked' : '' ?> class="rounded border-slate-300 text-brand focus:ring-brand accent-brand cursor-pointer" type="checkbox"/>
  </td>
  <td class="px-3 py-3.5 align-middle">
    <div class="flex flex-col">
      <span class="font-bold text-slate-900 text-[13px] flex items-center gap-1.5">
        <?= htmlspecialchars($app['applicant_name']) ?>
        <?php if (!empty($app['user_email'])): ?>
          <span class="px-1.5 py-0.2 rounded text-[9px] bg-brand text-white font-bold tracking-wider">VERIFIED USER</span>
        <?php endif; ?>
      </span>
      <span class="text-slate-400 font-mono text-[11px]"><?= htmlspecialchars($app['email']) ?></span>
      <span class="text-slate-400 text-[11px] flex items-center gap-0.5 mt-0.5">
        <span class="material-symbols-outlined text-[12px]">location_on</span> <?= htmlspecialchars($app['location']) ?>
      </span>
    </div>
  </td>
  <td class="px-3 py-3.5 align-middle">
    <div class="flex items-center gap-2.5">
      <div class="w-10 h-10 rounded-lg overflow-hidden bg-slate-100 flex-shrink-0 border border-slate-200">
        <img alt="<?= htmlspecialchars($app['pet_name']) ?>" class="w-full h-full object-cover" loading="lazy" decoding="async" src="<?= htmlspecialchars($petImg) ?>" onerror="this.src='../photos/BROWSE%20PAGE/BELLA.jpg'"/>
      </div>
      <div class="flex flex-col">
        <span class="font-semibold text-slate-900"><?= htmlspecialchars($app['pet_name']) ?></span>
        <span class="text-[11px] text-slate-400"><?= htmlspecialchars($app['pet_breed'] ?: $app['pet_type']) ?></span>
        <span class="font-mono text-[10px] text-brand font-semibold"><?= htmlspecialchars($app['pet_id']) ?></span>
      </div>
    </div>
  </td>
  <td class="px-3 py-3.5 align-middle">
    <div class="flex flex-col">
      <span class="font-mono text-[11px] font-medium text-slate-900"><?= date('M d, Y', strtotime($app['created_at'])) ?></span>
      <span class="mt-1 px-1.5 py-0.5 rounded text-[10px] font-bold <?= ($app['sla_type'] === 'urgent') ? 'bg-brand-100 text-brand' : (($app['sla_type'] === 'overdue') ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-600') ?> w-fit">
        <?= htmlspecialchars($app['sla_badge']) ?>
      </span>
    </div>
  </td>
  <td class="px-3 py-3.5 align-middle">
    <?php
      $statusClass = match($app['status']) {
        'approved' => 'bg-emerald-50 text-emerald-700',
        'rejected' => 'bg-rose-50 text-rose-700',
        'interview_scheduled' => 'bg-amber-50 text-amber-700',
        'verify_docs' => 'bg-purple-50 text-purple-700',
        default => 'bg-blue-50 text-blue-700',
      };
      $dotClass = match($app['status']) {
        'approved' => 'bg-emerald-500',
        'rejected' => 'bg-rose-500',
        'interview_scheduled' => 'bg-amber-500',
        'verify_docs' => 'bg-purple-500',
        default => 'bg-blue-500',
      };
    ?>
    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full <?= $statusClass ?> font-medium text-[11px]">
      <span class="w-1.5 h-1.5 rounded-full <?= $dotClass ?>"></span>
      <?= htmlspecialchars($app['status_label']) ?>
    </span>
  </td>
  <td class="px-3 py-3.5 align-middle">
    <div class="flex items-center gap-1.5">
      <div class="w-6 h-6 rounded-full bg-slate-800 text-white font-mono text-[10px] flex items-center justify-center font-bold">
        <?= strtoupper(substr($app['reviewer'], 0, 1) . substr(strrchr($app['reviewer'], ' ') ?: '', 1, 1)) ?: 'SK' ?>
      </div>
      <span class="text-slate-800 font-medium"><?= htmlspecialchars($app['reviewer']) ?></span>
    </div>
  </td>
</tr>
<?php endforeach; ?>
<?php endif; ?>
</tbody>
</table>
</div>
<!-- Pagination Footer -->
<div class="px-4 py-3 bg-slate-50/80 border-t border-slate-200 flex items-center justify-between text-xs text-slate-500 mt-auto">
<div class="flex items-center gap-2">
<span>Rows per page:</span>
<select class="bg-white border border-slate-200 rounded px-2 py-1 text-slate-700 font-mono text-xs focus:ring-1 focus:ring-brand outline-none">
<option selected="">10</option>
<option>25</option>
<option>50</option>
</select>
</div>
<div class="flex items-center gap-3">
<span class="font-mono">Page 1 of 3</span>
<div class="flex items-center gap-1">
<button class="p-1.5 rounded bg-slate-100 text-slate-400 cursor-not-allowed" disabled="">
<span class="material-symbols-outlined text-[16px]">chevron_left</span>
</button>
<button class="p-1.5 rounded bg-white border border-slate-200 text-slate-600 hover:bg-slate-50 transition-colors shadow-xs">
<span class="material-symbols-outlined text-[16px]">chevron_right</span>
</button>
</div>
</div>
</div>
</div>
<!-- RIGHT COLUMN: Inspection Dossier Drawer (Col 5) -->
<div class="col-span-12 xl:col-span-5 bg-white rounded-xl border border-slate-200/80 shadow-md flex flex-col overflow-hidden">
<?php if ($selectedApp): ?>
<!-- Drawer Header Bar -->
<div class="p-4 bg-slate-50/90 border-b border-slate-200 flex items-start justify-between">
<div class="flex items-center gap-3">
<div class="w-14 h-14 rounded-xl overflow-hidden bg-white border border-slate-200 shrink-0 shadow-sm">
  <img src="<?= htmlspecialchars(db_resolve_pet_photo($selectedApp['pet_name'] ?? 'Bella', true)) ?>" alt="<?= htmlspecialchars($selectedApp['pet_name'] ?? 'Pet') ?>" class="w-full h-full object-cover" onerror="this.src='../photos/BROWSE%20PAGE/BELLA.jpg'"/>
</div>
<div>
<div class="flex items-center gap-2">
<span class="font-mono text-xs font-bold text-brand"><?= htmlspecialchars($selectedApp['reference_id']) ?></span>
<?php if ($selectedApp['sla_type'] === 'urgent'): ?>
<span class="px-2 py-0.5 rounded text-[10px] font-bold tracking-wider uppercase bg-rose-100 text-rose-700">
  URGENT SLA
</span>
<?php elseif ($selectedApp['sla_type'] === 'overdue'): ?>
<span class="px-2 py-0.5 rounded text-[10px] font-bold tracking-wider uppercase bg-rose-200 text-rose-800">
  OVERDUE
</span>
<?php else: ?>
<span class="px-2 py-0.5 rounded text-[10px] font-bold tracking-wider uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">
  <?= htmlspecialchars($selectedApp['sla_badge'] ?: 'ON SCHEDULE') ?>
</span>
<?php endif; ?>
</div>
<h2 class="text-lg font-bold text-slate-900 mt-1"><?= htmlspecialchars($selectedApp['applicant_name']) ?></h2>
<div class="flex items-center gap-2 mt-1 text-xs text-slate-500">
<span>Target:</span>
<div class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-white border border-slate-200 font-medium text-slate-800">
<span class="material-symbols-outlined text-[14px] text-brand">pets</span>
<span><?= htmlspecialchars($selectedApp['pet_name']) ?> (<?= htmlspecialchars($selectedApp['pet_breed'] ?: $selectedApp['pet_type']) ?> <?= htmlspecialchars($selectedApp['pet_id']) ?>)</span>
</div>
<span class="font-mono text-[11px] text-slate-400">• <?= date('M d, Y', strtotime($selectedApp['created_at'])) ?></span>
</div>
</div>
</div>
<div class="flex items-center gap-1 text-slate-400">
<button type="button" class="p-1.5 rounded hover:bg-slate-200/60 hover:text-slate-700 transition-colors" title="Expand view">
<span class="material-symbols-outlined text-[18px]">open_in_full</span>
</button>
<button type="button" class="p-1.5 rounded hover:bg-slate-200/60 hover:text-slate-700 transition-colors" title="Close dossier">
<span class="material-symbols-outlined text-[18px]">close</span>
</button>
</div>
</div>

<!-- Adoptly Compatibility Index Banner -->
<div class="px-4 py-3 bg-brand-50/60 border-b border-brand-100 flex items-center justify-between text-xs">
<div class="flex items-center gap-2.5">
<span class="material-symbols-outlined text-brand text-[22px]">verified</span>
<div>
<span class="font-bold text-slate-900 block">Adoptly Compatibility Index: 94% Match</span>
<span class="text-[11px] text-slate-500">Household structure matches <?= htmlspecialchars($selectedApp['pet_name']) ?>'s low-stress temperament profile.</span>
</div>
</div>
<span class="px-2 py-0.5 rounded font-mono font-bold text-[11px] bg-brand text-white">HIGH</span>
</div>

<!-- Drawer Tab Bar -->
<div class="flex items-center border-b border-slate-200 px-4 pt-2 gap-2 text-xs font-medium bg-white">
<button type="button" class="pb-2.5 px-2 border-b-2 border-brand text-brand font-bold flex items-center gap-1.5">
<span class="material-symbols-outlined text-[16px]">quiz</span>
<span>Questionnaire</span>
</button>
<button type="button" class="pb-2.5 px-2 text-slate-500 hover:text-slate-800 flex items-center gap-1.5 transition-colors">
<span class="material-symbols-outlined text-[16px]">folder_open</span>
<span>Documents (<?= htmlspecialchars($selectedApp['documents_status'] ?: '3/3') ?>)</span>
</button>
<button type="button" class="pb-2.5 px-2 text-slate-500 hover:text-slate-800 flex items-center gap-1.5 transition-colors">
<span class="material-symbols-outlined text-[16px]">video_chat</span>
<span>Interview</span>
</button>
<button type="button" class="pb-2.5 px-2 text-slate-500 hover:text-slate-800 flex items-center gap-1.5 transition-colors">
<span class="material-symbols-outlined text-[16px]">description</span>
<span>Agreement</span>
</button>
</div>

<!-- Scrollable Drawer Body -->
<div class="p-4 space-y-4 max-h-[580px] overflow-y-auto text-xs">
<!-- Housing & Environment Card -->
<div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 space-y-2">
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">HOUSING &amp; ENVIRONMENT</span>
<span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">Verified Guardian</span>
</div>
<div class="grid grid-cols-2 gap-2.5 pt-1">
<div>
<span class="text-[11px] text-slate-400 block">Home Type &amp; Space</span>
<span class="font-semibold text-slate-900 text-xs"><?= htmlspecialchars($selectedApp['household_info'] ?: 'Single Family Residence') ?></span>
</div>
<div>
<span class="text-[11px] text-slate-400 block">Yard / Outdoor Safety</span>
<span class="font-semibold text-slate-900 text-xs">Fenced / Enclosed (Verified)</span>
</div>
<div>
<span class="text-[11px] text-slate-400 block">Contact Information</span>
<span class="text-slate-800 text-xs truncate block"><?= htmlspecialchars($selectedApp['email']) ?></span>
<span class="text-slate-500 text-[11px] font-mono"><?= htmlspecialchars($selectedApp['phone']) ?></span>
</div>
<div>
<span class="text-[11px] text-slate-400 block">Location &amp; Facility</span>
<span class="text-slate-800 text-xs font-semibold"><?= htmlspecialchars($selectedApp['location'] ?: 'Austin, TX') ?></span>
<span class="text-slate-500 text-[11px] block"><?= htmlspecialchars($selectedApp['shelter_location'] ?: 'Austin Animal Center') ?></span>
</div>
</div>
</div>

<!-- Pet Ownership Track Record Card -->
<div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 space-y-2">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">PET OWNERSHIP &amp; CARE EXPERIENCE</span>
<p class="text-slate-700 leading-relaxed text-xs">
  "<?= htmlspecialchars($selectedApp['care_experience'] ?: 'Has cared for domestic pets with regular wellness checkups, routine vaccinations, and proper enrichment.') ?>"
</p>
<div class="p-2.5 bg-white rounded-lg border border-slate-200 flex items-center justify-between mt-1">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-brand text-[20px]">local_hospital</span>
<div class="flex flex-col">
<span class="font-semibold text-slate-900 text-xs">Austin Central Animal Clinic</span>
<span class="text-[10px] font-mono text-slate-400">Ref #VET-8820 • Dr. Patricia Gomez</span>
</div>
</div>
<span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">Good Standing</span>
</div>
</div>

<!-- Applicant Personal Statement Card -->
<div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 space-y-1.5">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">APPLICANT PERSONAL STATEMENT</span>
<div class="text-slate-700 italic bg-white p-3 rounded-lg border border-slate-200 leading-relaxed text-xs">
  "<?= htmlspecialchars($selectedApp['notes'] ?: 'Looking for an affectionate indoor companion that gets along well with gentle family members. Ready to give a loving forever home.') ?>"
</div>
</div>

<!-- Financial Feasibility Card -->
<div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 space-y-1.5">
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">FINANCIAL &amp; CARE READINESS</span>
<span class="font-mono text-xs font-bold text-brand bg-brand-50 px-2 py-0.5 rounded border border-brand-200">Tier A Approved</span>
</div>
<p class="text-slate-700 leading-relaxed text-xs">
  Confirmed recurring pet health insurance readiness and emergency medical cushion ($3,000+). Household agreement signed.
</p>
</div>

<!-- Document Verification Status -->
<div class="space-y-2">
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">UPLOADED DOCUMENTS STATUS</span>
<span class="text-[11px] font-mono text-brand font-semibold"><?= htmlspecialchars($selectedApp['documents_status'] ?: '3 of 4 Submitted') ?></span>
</div>
<div class="space-y-1.5">
<div class="flex items-center justify-between p-2.5 bg-slate-50 rounded-lg border border-slate-200">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-slate-500 text-[18px]">badge</span>
<div>
<span class="font-semibold text-slate-800 block text-xs">Government Photo ID</span>
<span class="font-mono text-[10px] text-slate-400">Gov_ID_<?= preg_replace('/[^a-zA-Z0-9]/', '', $selectedApp['applicant_name']) ?>.pdf</span>
</div>
</div>
<span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-bold flex items-center gap-1">
<span class="material-symbols-outlined text-[12px]">check</span> Verified
</span>
</div>

<div class="flex items-center justify-between p-2.5 bg-slate-50 rounded-lg border border-slate-200">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-slate-500 text-[18px]">receipt_long</span>
<div>
<span class="font-semibold text-slate-800 block text-xs">Proof of Home Ownership / Deed</span>
<span class="font-mono text-[10px] text-slate-400">Address_Verification_Deed.pdf</span>
</div>
</div>
<span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-bold flex items-center gap-1">
<span class="material-symbols-outlined text-[12px]">check</span> Verified
</span>
</div>

<div class="flex items-center justify-between p-2.5 bg-slate-50 rounded-lg border border-slate-200">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-slate-500 text-[18px]">photo_camera</span>
<div>
<span class="font-semibold text-slate-800 block text-xs">Home Living Space Photos (3)</span>
<span class="font-mono text-[10px] text-slate-400">Living_Space_Photos.zip (4.2 MB)</span>
</div>
</div>
<div class="flex items-center gap-1">
<button type="button" class="px-2 py-1 rounded bg-white border border-slate-200 text-slate-700 text-[11px] font-medium hover:bg-slate-100 transition-colors">
View
</button>
<button type="button" class="px-2 py-1 rounded bg-slate-100 text-slate-700 text-[11px] font-semibold hover:bg-slate-200 transition-colors">
Verify
</button>
</div>
</div>
</div>
</div>
</div>

<!-- Drawer Operational Action Footer -->
<div class="p-4 bg-slate-50 border-t border-slate-200 space-y-2 mt-auto">
<div class="flex items-center justify-between gap-2">
<form method="post" class="inline">
<input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">
<input type="hidden" name="target_app_id" value="<?= (int)$selectedApp['id'] ?>">
<input type="hidden" name="admin_action" value="reject">
<button type="submit" class="px-3 py-2 rounded-lg bg-white border border-slate-200 text-rose-600 text-xs font-semibold hover:bg-rose-50 hover:border-rose-200 transition-colors flex items-center gap-1 shadow-xs cursor-pointer">
<span class="material-symbols-outlined text-[16px]">close</span>
<span>Reject</span>
</button>
</form>

<form method="post" class="inline">
<input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">
<input type="hidden" name="target_app_id" value="<?= (int)$selectedApp['id'] ?>">
<input type="hidden" name="admin_action" value="advance_meet">
<button type="submit" class="px-3 py-2 rounded-lg bg-white border border-slate-200 text-amber-700 text-xs font-medium hover:bg-amber-50 hover:border-amber-200 transition-colors flex items-center gap-1 shadow-xs cursor-pointer">
<span class="material-symbols-outlined text-amber-600 text-[16px]">video_call</span>
<span>Advance to Meet &amp; Greet</span>
</button>
</form>

<?php
  $primaryAction = 'advance_verify';
  $primaryLabel = 'Approve & Advance to Docs';
  $primaryIcon = 'arrow_forward';

  if ($activeTab === 'verify_documents') {
      $primaryAction = 'advance_meet';
      $primaryLabel = 'Verify & Schedule Meet';
      $primaryIcon = 'video_call';
  } elseif ($activeTab === 'schedule_interviews') {
      $primaryAction = 'approve_advance';
      $primaryLabel = 'Approve & Finalize Adoption';
      $primaryIcon = 'task_alt';
  } elseif ($activeTab === 'record_adoptions') {
      $primaryAction = 'approve_advance';
      $primaryLabel = 'Adoption Recorded / Finalized';
      $primaryIcon = 'verified';
  }
?>
<form method="post" class="flex-1 flex">
<input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">
<input type="hidden" name="target_app_id" value="<?= (int)$selectedApp['id'] ?>">
<input type="hidden" name="admin_action" value="<?= $primaryAction ?>">
<button type="submit" class="w-full px-4 py-2 rounded-lg bg-brand text-white text-xs font-bold hover:bg-brand-600 transition-all shadow-sm flex items-center justify-center gap-1.5 cursor-pointer">
<span><?= $primaryLabel ?></span>
<span class="material-symbols-outlined text-[16px]"><?= $primaryIcon ?></span>
</button>
</form>
</div>
<div class="flex items-center justify-between text-[11px] text-slate-400 px-1 pt-1">
<span>Assigned to: <strong class="text-slate-800 font-semibold"><?= htmlspecialchars($selectedApp['reviewer'] ?: 'Sarah K. (Intake Lead)') ?></strong></span>
<span class="cursor-pointer text-brand hover:underline font-medium">Reassign Reviewer</span>
</div>
</div>
<?php else: ?>
<!-- Empty Dossier State -->
<div class="p-12 text-center text-slate-400 my-auto flex flex-col items-center justify-center">
  <span class="material-symbols-outlined text-5xl mb-3 text-slate-300">folder_open</span>
  <h3 class="text-sm font-bold text-slate-700">No Application Selected</h3>
  <p class="text-xs text-slate-400 mt-1 max-w-xs">Please choose an application from the queue table on the left to inspect applicant credentials, housing verification, and pet records.</p>
</div>
<?php endif; ?>
</div>
</div>
<!-- 3. BOTTOM WORKSPACE METRIC & VELOCITY BAR -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 pt-2">
<!-- Card 1 -->
<div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs flex items-center justify-between">
<div class="flex flex-col">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">AVG REVIEW TURNAROUND</span>
<span class="text-xl font-bold text-slate-900 mt-0.5">26.4 hrs</span>
<span class="text-[11px] text-emerald-600 font-medium flex items-center gap-0.5 mt-0.5">
<span class="material-symbols-outlined text-[13px]">trending_down</span> 4.2h faster than last week
              </span>
</div>
<div class="w-10 h-10 rounded-xl bg-brand-50 flex items-center justify-center text-brand">
<span class="material-symbols-outlined text-[22px]">speed</span>
</div>
</div>
<!-- Card 2 -->
<div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs flex items-center justify-between">
<div class="flex flex-col">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">RECORDED ADOPTIONS</span>
<span class="text-xl font-bold text-slate-900 mt-0.5"><?= (int)$counts['record_adoptions'] ?> Pets</span>
<span class="text-[11px] text-slate-400 mt-0.5">Finalized in registry</span>
</div>
<div class="w-10 h-10 rounded-xl bg-blue-50 flex items-center justify-center text-blue-600">
<span class="material-symbols-outlined text-[22px]">task_alt</span>
</div>
</div>
<!-- Card 3 -->
<div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs flex items-center justify-between">
<div class="flex flex-col">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">PENDING MEET &amp; GREETS</span>
<span class="text-xl font-bold text-slate-900 mt-0.5"><?= (int)$counts['schedule_interviews'] ?> Scheduled</span>
<span class="text-[11px] text-brand font-medium mt-0.5">Stage 03 queue</span>
</div>
<div class="w-10 h-10 rounded-xl bg-rose-50 flex items-center justify-center text-brand">
<span class="material-symbols-outlined text-[22px]">handshake</span>
</div>
</div>
<!-- Card 4 -->
<div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs flex items-center justify-between">
<div class="flex flex-col">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">SYSTEM THROUGHPUT</span>
<span class="text-xl font-bold text-slate-900 mt-0.5">91.8%</span>
<span class="text-[11px] text-slate-400 mt-0.5">Target SLA Compliance (&lt;48h)</span>
</div>
<div class="w-10 h-10 rounded-xl bg-slate-100 flex items-center justify-center text-slate-600">
<span class="material-symbols-outlined text-[22px]">analytics</span>
</div>
</div>
</div>
</main>
</div>
</div>
</body></html>
