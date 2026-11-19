<?php 
header('Content-Type: text/html; charset=UTF-8'); 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!defined('ADOPTLY_PET_DATA_ONLY')) {
    define('ADOPTLY_PET_DATA_ONLY', true);
}
require_once __DIR__ . '/admin_helpers.php';
require_once __DIR__ . '/../php/Browse_page.php';
admin_require_login();
admin_require_permission('medical_records', 'Pet Listings Directory');

// Handle quick publish action for draft/foster pet listings
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['quick_publish_pet'])) {
    $pubName = trim((string)$_POST['quick_publish_pet']);
    if ($pubName !== '' && function_exists('db_update_pet_status')) {
        db_update_pet_status($pubName, 'available');
        if (!headers_sent()) {
            header('Location: PET_LISTING_V1.php?published_pet=' . rawurlencode($pubName));
            exit;
        }
    }
}

// Retrieve database dossiers
$dbPets = db_get_all_pet_listings();
$dbMap = [];
foreach ($dbPets as $dbp) {
    $dbMap[strtolower(trim($dbp['name']))] = $dbp;
}

// Retrieve all adoption applications to compute real-time status and queue for every pet
$pdo = db_get_connection();
$appsByPet = [];
try {
    $appStmt = $pdo->query("SELECT * FROM adoption_applications ORDER BY id DESC");
    if ($appStmt) {
        while ($appRow = $appStmt->fetch(PDO::FETCH_ASSOC)) {
            $pnameLower = strtolower(trim($appRow['pet_name'] ?? ''));
            if ($pnameLower !== '') {
                $appsByPet[$pnameLower][] = $appRow;
            }
        }
    }
} catch (Throwable $e) {}

$adoptedLookup = array_fill_keys(array_map('strtolower', db_get_adopted_pet_names()), true);

// Status resolver closure for accurate live statuses
$resolvePetStatusInfo = function(string $petName, ?array $dbp) use ($appsByPet, $adoptedLookup): array {
    $lower = strtolower(trim($petName));
    $isAdopted = false;
    $isPending = false;
    $adopterName = '';
    $activeApplicantCount = 0;

    if (!empty($appsByPet[$lower])) {
        foreach ($appsByPet[$lower] as $app) {
            $st = strtolower((string)($app['status'] ?? ''));
            $stage = (int)($app['stage'] ?? 1);
            $isReject = ($st === 'rejected' || stripos($app['status_label'] ?? '', 'reject') !== false);
            if ($isReject) {
                continue;
            }
            $activeApplicantCount++;
            if (in_array($st, ['finalized', 'adopted', 'approved'], true) && ($stage >= 4 || !empty($app['finalized_at']) || ($app['tab_category'] ?? '') === 'record_adoptions')) {
                $isAdopted = true;
                if (empty($adopterName) && !empty($app['applicant_name'])) {
                    $adopterName = $app['applicant_name'];
                }
            } else {
                $isPending = true;
                if (empty($adopterName) && !empty($app['applicant_name'])) {
                    $adopterName = $app['applicant_name'];
                }
            }
        }
    }

    $dbStatus = strtolower(trim($dbp['status'] ?? ''));
    if ($isAdopted || isset($adoptedLookup[$lower]) || $dbStatus === 'adopted') {
        $status = 'adopted';
    } elseif ($isPending || $dbStatus === 'pending') {
        $status = 'pending';
    } else {
        $status = ($dbStatus === 'available' || $dbStatus === '') ? 'available' : $dbStatus;
        if (!in_array($status, ['available', 'pending', 'adopted', 'draft', 'foster'], true)) {
            $status = 'available';
        }
    }

    return [$status, $activeApplicantCount, $adopterName];
};

$allListings = [];
$speciesCounts = ['all' => 0, 'dog' => 0, 'cat' => 0, 'other' => 0];
$statusCounts = ['available' => 0, 'pending' => 0, 'adopted' => 0, 'draft' => 0, 'foster' => 0];

foreach ($morePets as $mp) {
    $lower = strtolower(trim($mp['name']));
    $dbp = $dbMap[$lower] ?? null;
    
    $type = $dbp['type'] ?? $mp['type'];
    [$status, $applicantCount, $adopterName] = $resolvePetStatusInfo($mp['name'], $dbp);

    $rawLoc = $dbp['location'] ?? ($mp['location'] ?? 'Quezon City, Metro Manila');
    $normLoc = function_exists('db_normalize_ph_location') ? db_normalize_ph_location($rawLoc) : $rawLoc;
    $rawFee = $dbp['fee'] ?? ($mp['fee'] ?? '1500');
    $fmtFee = function_exists('db_format_peso') ? db_format_peso($rawFee) : ('₱' . number_format((float)$rawFee, 2));

    $entry = [
        'name' => $mp['name'],
        'type' => $type,
        'breed' => $dbp['breed'] ?? $mp['breed'],
        'age' => $dbp['age'] ?? $mp['age'],
        'gender' => $dbp['gender'] ?? $mp['gender'],
        'location' => $normLoc,
        'fee' => $fmtFee,
        'status' => $status,
        'microchip_id' => $dbp['microchip_id'] ?? ('#MC-' . strtoupper(substr(md5($mp['name']), 0, 10))),
        'vaccinated' => $dbp['vaccinated'] ?? 'Up to date (Fully Core)',
        'photo' => get_admin_pet_image($mp['name']),
        'applicant_count' => $applicantCount,
        'adopter_name' => $adopterName,
    ];
    $allListings[] = $entry;

    $speciesCounts['all']++;
    $typeLower = strtolower($type);
    if ($typeLower === 'dog') $speciesCounts['dog']++;
    elseif ($typeLower === 'cat') $speciesCounts['cat']++;
    else $speciesCounts['other']++;

    $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
}

// Any additional pets in DB not in $morePets
foreach ($dbPets as $dbp) {
    $lower = strtolower(trim($dbp['name']));
    $exists = false;
    foreach ($morePets as $mp) {
        if (strcasecmp($mp['name'], $dbp['name']) === 0) {
            $exists = true;
            break;
        }
    }
    if (!$exists && !empty($dbp['name'])) {
        $type = $dbp['type'] ?? 'Dog';
        [$status, $applicantCount, $adopterName] = $resolvePetStatusInfo($dbp['name'], $dbp);
        $rawLocDb = $dbp['location'] ?? 'Quezon City, Metro Manila';
        $normLocDb = function_exists('db_normalize_ph_location') ? db_normalize_ph_location($rawLocDb) : $rawLocDb;
        $rawFeeDb = $dbp['fee'] ?? '1500';
        $fmtFeeDb = function_exists('db_format_peso') ? db_format_peso($rawFeeDb) : ('₱' . number_format((float)$rawFeeDb, 2));

        $entry = [
            'name' => $dbp['name'],
            'type' => $type,
            'breed' => $dbp['breed'] ?? 'Mixed Breed',
            'age' => $dbp['age'] ?? 'Adult',
            'gender' => $dbp['gender'] ?? 'Female',
            'location' => $normLocDb,
            'fee' => $fmtFeeDb,
            'status' => $status,
            'microchip_id' => $dbp['microchip_id'] ?? ('#MC-' . strtoupper(substr(md5($dbp['name']), 0, 10))),
            'vaccinated' => $dbp['vaccinated'] ?? 'Up to date (Fully Core)',
            'photo' => get_admin_pet_image($dbp['name']),
            'applicant_count' => $applicantCount,
            'adopter_name' => $adopterName,
        ];
        array_unshift($allListings, $entry);

        $speciesCounts['all']++;
        $typeLower = strtolower($type);
        if ($typeLower === 'dog') $speciesCounts['dog']++;
        elseif ($typeLower === 'cat') $speciesCounts['cat']++;
        else $speciesCounts['other']++;

        $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
    }
}

$totalCount = $speciesCounts['all'];
$dogCount = $speciesCounts['dog'];
$catCount = $speciesCounts['cat'];
$otherCount = $speciesCounts['other'];
$availableCount = $statusCounts['available'];
$pendingCount = $statusCounts['pending'];
$adoptedCount = $statusCounts['adopted'];
$draftCount = $statusCounts['draft'] ?? 0;
$fosterCount = $statusCounts['foster'] ?? 0;

// CSV Export handler for Pet Listings
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="adoptly_ph_pet_listings_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Name', 'Species', 'Breed', 'Age', 'Gender', 'Location', 'Adoption Fee', 'Microchip ID', 'Medical Status', 'Listing Status', 'Applicants', 'Adopter']);
    foreach ($allListings as $row) {
        fputcsv($out, [
            $row['name'],
            $row['type'],
            $row['breed'],
            $row['age'],
            $row['gender'],
            $row['location'],
            $row['fee'],
            $row['microchip_id'],
            $row['vaccinated'],
            strtoupper($row['status']),
            $row['applicant_count'],
            $row['adopter_name'],
        ]);
    }
    fclose($out);
    exit;
}
$alertBadgeCount = function_exists('get_admin_alert_badge_count') ? get_admin_alert_badge_count() : 0;

// Prioritize newly adopted pet so it appears right at the top of Page 1
if (!empty($_GET['adopted_pet'])) {
    $highlightTarget = strtolower(trim($_GET['adopted_pet']));
    usort($allListings, function($a, $b) use ($highlightTarget) {
        $aMatch = strtolower(trim($a['name'])) === $highlightTarget;
        $bMatch = strtolower(trim($b['name'])) === $highlightTarget;
        if ($aMatch && !$bMatch) return -1;
        if (!$aMatch && $bMatch) return 1;
        return 0;
    });
}
?>
<!DOCTYPE html>

<html lang="en"><head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Adoptly Admin Portal - Pet Listings</title>
<!-- Google Fonts: Poppins & JetBrains Mono -->
<link href="https://fonts.googleapis.com" rel="preconnect"/>
<link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect"/>
<link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&amp;family=Poppins:ital,wght@0,300;0,400;0,500;0,600;0,700;1,400&amp;display=swap" rel="stylesheet"/>
<!-- Material Symbols Outlined -->
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
<!-- Tailwind CSS -->
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<script id="tailwind-config">
    tailwind.config = {
      darkMode: "class",
      theme: {
        extend: {
          colors: {
            brand: {
              main: '#F2F2F2',
              card: '#FFFFFF',
              dark: '#1F1F1F',
              coral: '#E05A4F',
              coralHover: '#c94940',
              coralSoft: '#FFE1DD',
              warmBeige: '#F7E9D7',
              green: '#4CAF50',
              red: '#E53935',
              border: '#E5E5E5'
            }
          },
          fontFamily: {
            sans: ['Poppins', 'sans-serif'],
            mono: ['JetBrains Mono', 'monospace']
          }
        }
      }
    }
  </script>
<style>
    body {
      background-color: #F2F2F2;
      color: #1F1F1F;
      font-family: 'Poppins', sans-serif;
      margin: 0;
      padding: 0;
    }
    .material-symbols-outlined {
      font-family: 'Material Symbols Outlined' !important;
      font-weight: normal;
      font-style: normal;
      font-size: 20px;
      line-height: 1;
      letter-spacing: normal;
      text-transform: none;
      display: inline-block;
      white-space: nowrap;
      word-wrap: normal;
      direction: ltr;
      -webkit-font-feature-settings: 'liga';
      -webkit-font-smoothing: antialiased;
    }
    ::-webkit-scrollbar {
      width: 6px;
      height: 6px;
    }
    ::-webkit-scrollbar-track {
      background: #F2F2F2;
    }
    ::-webkit-scrollbar-thumb {
      background: #D1D5DB;
      border-radius: 3px;
    }
    ::-webkit-scrollbar-thumb:hover {
      background: #9CA3AF;
    }
  </style>
</head>
<body class="bg-[#F2F2F2] text-[#1F1F1F] min-h-screen antialiased flex flex-col">
<!-- Fixed Left Sidebar -->
<?php require __DIR__ . '/admin_sidebar.php'; ?>
<!-- Main View Area (Offset by 64 Tailwind units = 256px) -->
<div class="pl-64 flex flex-col min-h-screen w-full">
<!-- Top Navigation Header -->
<header class="fixed top-0 left-64 right-0 h-14 bg-white border-b border-[#E5E5E5] z-40 px-6 flex items-center justify-between">
<!-- Breadcrumb -->
<div class="flex items-center gap-2">
<span class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Admin Portal</span>
<span class="material-symbols-outlined text-[14px] text-gray-400">chevron_right</span>
<span class="text-[12px] font-bold text-[#1F1F1F]">Pet Listings</span>
</div>
<!-- Right Controls: Global Search, Quick Tools & Admin Avatar -->
<div class="flex items-center gap-5">
<!-- Quick Search -->
<form action="ADOPTION_REVIEW_V1.php" method="GET" class="relative flex items-center">
<span class="material-symbols-outlined absolute left-3 text-[18px] text-gray-400">search</span>
<input name="search" class="w-72 h-8 pl-9 pr-12 rounded-md bg-[#F2F2F2] border border-[#E5E5E5] text-[13px] text-[#1F1F1F] placeholder:text-gray-400 focus:outline-none focus:border-[#E05A4F] focus:bg-white transition-all" placeholder="Search pets, applications, users..." type="text"/>
<div class="absolute right-2 px-1.5 py-0.5 rounded border border-gray-300 bg-white font-mono text-[10px] text-gray-400 select-none">⌘K</div>
</form>
<!-- Notification & Help Icons -->
<div class="flex items-center gap-1.5">
<button onclick="window.location.href='alert_notif.php'" class="relative p-2 rounded-md hover:bg-gray-100 text-gray-500 hover:text-[#1F1F1F] transition-colors" title="Notifications" type="button">
<span class="material-symbols-outlined text-[20px]">notifications</span>
<?php if ($alertBadgeCount > 0): ?>
<span class="absolute top-1.5 right-1.5 w-4 h-4 bg-[#E05A4F] text-white font-mono text-[9px] font-bold rounded-full flex items-center justify-center leading-none"><?= (int)$alertBadgeCount ?></span>
<?php endif; ?>
</button>
<button onclick="window.location.href='alert_notif.php'" class="p-2 rounded-md hover:bg-gray-100 text-gray-500 hover:text-[#1F1F1F] transition-colors" title="Help &amp; Support" type="button">
<span class="material-symbols-outlined text-[20px]">help</span>
</button>
</div>
<div class="h-6 w-px bg-gray-200"></div>
<!-- Super Administrator Profile -->
<div onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISION_.php'" class="flex items-center gap-2.5 cursor-pointer group select-none" title="Staff &amp; Role Settings">
<div class="w-8 h-8 rounded-full bg-[#E05A4F] flex items-center justify-center text-white text-[16px] font-semibold">
<span class="material-symbols-outlined text-[18px]">person</span>
</div>
<div class="flex flex-col text-left">
<span class="text-[12px] font-semibold text-[#1F1F1F] leading-tight group-hover:text-[#E05A4F] transition-colors"><?= htmlspecialchars(get_current_admin_name()) ?></span>
<span class="text-[11px] text-gray-500 leading-tight"><?= htmlspecialchars(get_current_admin_role()) ?></span>
</div>
<span class="material-symbols-outlined text-[18px] text-gray-400 group-hover:text-[#1F1F1F]">arrow_drop_down</span>
</div>
</div>
</header>
<!-- Main Content Container (Full Fluidity with max-w-[1600px] centered) -->
<main class="w-full pt-20 px-6 pb-12 flex-1">
<div class="w-full max-w-[1600px] mx-auto flex flex-col gap-6">
<!-- Top Title & Page Actions Row -->
<div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
<div class="flex flex-col gap-1">
<div class="flex items-center gap-2 text-[11px] font-bold tracking-wider text-gray-400 uppercase">
<span>ADMIN PORTAL</span>
<span>/</span>
<span>PET MANAGEMENT</span>
<span>/</span>
<span class="text-[#E05A4F]">PET LISTINGS</span>
</div>
<div class="flex items-center gap-3">
<h1 class="text-2xl font-bold tracking-tight text-[#1F1F1F]">Pet Listings Management</h1>
<div class="flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white border border-[#E5E5E5] shadow-xs">
<span class="w-2 h-2 rounded-full bg-[#4CAF50] animate-pulse"></span>
<span class="font-mono text-[11px] text-gray-600">Live DB: <?= (int)$totalCount ?> Active Listings</span>
</div>
</div>
</div>
<!-- Action Buttons -->
<div class="flex items-center gap-2.5 flex-wrap">
<button onclick="window.location.href='ADOPTION_METRICS_V1_.php?tab=export'" class="h-9 px-3.5 rounded-md bg-white border border-[#E5E5E5] hover:bg-gray-50 hover:text-[#1F1F1F] text-gray-700 text-[13px] font-medium flex items-center gap-1.5 shadow-xs transition-colors" type="button">
<span class="material-symbols-outlined text-[18px]">file_download</span>
<span>Export CSV / Report</span>
</button>
<button onclick="window.location.href='PET_LISTING_V1.php?export=csv'" class="h-9 px-3.5 rounded-md bg-white border border-[#E5E5E5] hover:bg-gray-50 hover:text-[#1F1F1F] text-gray-700 text-[13px] font-medium flex items-center gap-1.5 shadow-xs transition-colors" type="button">
<span class="material-symbols-outlined text-[18px]">tune</span>
<span>Export Pets CSV</span>
</button>
<button class="h-9 px-4 rounded-md bg-[#E05A4F] hover:bg-[#c94940] text-white text-[13px] font-semibold flex items-center gap-1.5 shadow-xs transition-colors" type="button" onclick="window.location.href='ADD_PET_LISTING.php?edit_pet=new'">
<span class="material-symbols-outlined text-[18px]">add</span>
<span>Add New Pet</span>
</button>
</div>
</div>
<?php if (!empty($_GET['published_pet'])): ?>
<div class="flex items-center justify-between px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-950 shadow-sm animate-fade-in mb-3">
  <div class="flex items-center gap-3">
    <div class="w-9 h-9 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center flex-shrink-0 shadow-xs">
      <span class="material-symbols-outlined text-[22px]">publish</span>
    </div>
    <div class="flex items-center gap-2 text-[13px] flex-wrap">
      <span class="font-bold text-emerald-900">Listing Published Live:</span>
      <span><strong><?= htmlspecialchars((string)$_GET['published_pet']) ?></strong> is now marked <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 font-bold text-xs">Available</span> and visible on Browse Pets &amp; the Home Page.</span>
    </div>
  </div>
  <div class="flex items-center gap-2">
    <a href="../Html/Browse_page.html" target="_blank" class="px-3 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors">View Browse Pets</a>
    <button onclick="this.parentElement.parentElement.remove()" class="text-emerald-600 hover:text-emerald-900 p-1 rounded-md hover:bg-emerald-100 transition-colors" title="Dismiss">
      <span class="material-symbols-outlined text-[18px]">close</span>
    </button>
  </div>
</div>
<?php endif; ?>
<?php if (!empty($_GET['adopted_pet'])): ?>
<div class="flex items-center justify-between px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-950 shadow-sm animate-fade-in mb-3">
  <div class="flex items-center gap-3">
    <div class="w-9 h-9 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center flex-shrink-0 shadow-xs">
      <span class="material-symbols-outlined text-[22px]">check_circle</span>
    </div>
    <div class="flex items-center gap-2 text-[13px] flex-wrap">
      <span class="font-bold text-emerald-900">Custody Handover Confirmed:</span>
      <span><strong><?= htmlspecialchars($_GET['adopted_pet']) ?></strong> has been successfully adopted<?= !empty($_GET['adopter']) ? ' by <strong>' . htmlspecialchars($_GET['adopter']) . '</strong>' : '' ?>! The listing status is updated to <span class="px-2 py-0.5 rounded-md bg-blue-100 text-blue-800 font-bold text-xs inline-flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>Adopted / Placed</span>.</span>
    </div>
  </div>
  <button onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-900 p-1 rounded-md hover:bg-emerald-100 transition-colors" title="Dismiss">
    <span class="material-symbols-outlined text-[18px]">close</span>
  </button>
</div>
<?php endif; ?>
<!-- System Notification Banner: Auto-Locking Active -->
<div class="flex items-center justify-between px-4 py-3 rounded-lg bg-[#FFE1DD]/60 border border-[#FFE1DD] text-[#1F1F1F]">
<div class="flex items-center gap-3">
<div class="w-8 h-8 rounded-full bg-[#FFE1DD] flex items-center justify-center text-[#E05A4F] flex-shrink-0">
<span class="material-symbols-outlined text-[20px]">lock_reset</span>
</div>
<div class="flex items-center gap-2 text-[13px] flex-wrap">
<span class="font-bold text-[#1F1F1F]">Listing Auto-Locking Active:</span>
<span class="text-gray-700">Approving an applicant auto-shifts status to <span class="font-semibold text-[#1F1F1F]">Pending Screening</span> to prevent duplicate submissions across public endpoints.</span>
</div>
</div>
<div class="flex items-center gap-3">
<span class="font-mono text-[11px] text-gray-500">Policy Engine: V2.4-STABLE</span>
<button onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISION_.php'" class="text-[#E05A4F] text-[12px] font-bold hover:underline cursor-pointer" type="button">Config Rules</button>
</div>
</div>
<!-- 4 KPI Inventory Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
<!-- Card 1: Total Inventory -->
<div onclick="window.location.reload()" class="bg-white rounded-lg border border-[#E5E5E5] p-4 flex flex-col justify-between shadow-xs cursor-pointer hover:border-[#E05A4F] transition-colors" title="Reload active inventory">
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Total Inventory</span>
<div class="w-7 h-7 rounded bg-gray-100 flex items-center justify-center text-gray-600">
<span class="material-symbols-outlined text-[17px]">inventory_2</span>
</div>
</div>
<div class="my-2">
<span class="text-3xl font-bold text-[#1F1F1F]"><?= $totalCount ?></span>
</div>
<div class="flex items-center justify-between text-[12px] text-gray-500">
<span class="text-[#4CAF50] font-semibold flex items-center gap-0.5">
<span class="material-symbols-outlined text-[14px]">trending_up</span> +8 this month
              </span>
<span class="font-mono text-[11px]">100% Registered</span>
</div>
</div>
<!-- Card 2: Available Pets -->
<div onclick="filterByStatus('available')" class="bg-white rounded-lg border border-[#E5E5E5] p-4 flex flex-col justify-between shadow-xs cursor-pointer hover:border-[#4CAF50] transition-colors" title="Filter Available">
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Available Pets</span>
<div class="w-7 h-7 rounded bg-emerald-50 flex items-center justify-center text-[#4CAF50]">
<span class="material-symbols-outlined text-[17px]">public</span>
</div>
</div>
<div class="my-2">
<span class="text-3xl font-bold text-[#4CAF50]"><?= $availableCount ?></span>
</div>
<div class="flex items-center justify-between text-[12px] text-gray-500">
<span>Active in Public Directory</span>
<span class="font-mono text-[11px] text-[#4CAF50] font-semibold">60.5% Ratio</span>
</div>
</div>
<!-- Card 3: Pending Adoption -->
<div onclick="filterByStatus('pending')" class="bg-white rounded-lg border border-[#E5E5E5] p-4 flex flex-col justify-between shadow-xs cursor-pointer hover:border-[#d97706] transition-colors" title="Go to Applications Review">
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Pending Adoption</span>
<div class="w-7 h-7 rounded bg-amber-50 flex items-center justify-center text-[#d97706]">
<span class="material-symbols-outlined text-[17px]">pending_actions</span>
</div>
</div>
<div class="my-2">
<span class="text-3xl font-bold text-[#d97706]"><?= $pendingCount ?></span>
</div>
<div class="flex items-center justify-between text-[12px] text-gray-500">
<span class="flex items-center gap-1 text-[#d97706] font-medium">
<span class="material-symbols-outlined text-[13px]">lock</span> Applications Locked
              </span>
<span class="font-mono text-[11px]">24% Intake</span>
</div>
</div>
<!-- Card 4: Adopted / Placed -->
<div onclick="filterByStatus('adopted')" class="bg-white rounded-lg border border-[#E5E5E5] p-4 flex flex-col justify-between shadow-xs cursor-pointer hover:border-blue-500 transition-colors" title="Go to Final Handover">
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Adopted / Placed</span>
<div class="w-7 h-7 rounded bg-blue-50 flex items-center justify-center text-blue-600">
<span class="material-symbols-outlined text-[17px]">task_alt</span>
</div>
</div>
<div class="my-2">
<span class="text-3xl font-bold text-blue-600"><?= $adoptedCount ?></span>
</div>
<div class="flex items-center justify-between text-[12px] text-gray-500">
<span>Final Contracts Signed</span>
<span class="font-mono text-[11px] text-[#4CAF50] font-semibold">100% Archived</span>
</div>
</div>
</div>
<!-- Filter Controls & Data Table Card -->
<div class="bg-white rounded-lg border border-[#E5E5E5] p-5 shadow-xs flex flex-col gap-4">
<!-- Filters Row -->
<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
<!-- Species Category Tabs -->
<div class="flex items-center p-1 bg-gray-100 rounded-lg max-w-fit">
<button id="catTab_all" onclick="filterBySpecies('all')" class="species-tab px-3.5 py-1.5 text-[13px] font-semibold rounded-md bg-white text-[#1F1F1F] shadow-xs flex items-center gap-1.5 transition-all" type="button">
<span>All Animals</span>
<span class="font-mono text-[11px] px-1.5 py-0.2 rounded bg-gray-100 text-gray-600"><?= $totalCount ?></span>
</button>
<button id="catTab_dog" onclick="filterBySpecies('dog')" class="species-tab px-3.5 py-1.5 text-[13px] font-medium text-gray-600 hover:text-[#1F1F1F] transition-all flex items-center gap-1.5" type="button">
<span>Dogs</span>
<span class="font-mono text-[11px] px-1.5 py-0.2 rounded bg-gray-200 text-gray-600"><?= $dogCount ?></span>
</button>
<button id="catTab_cat" onclick="filterBySpecies('cat')" class="species-tab px-3.5 py-1.5 text-[13px] font-medium text-gray-600 hover:text-[#1F1F1F] transition-all flex items-center gap-1.5" type="button">
<span>Cats</span>
<span class="font-mono text-[11px] px-1.5 py-0.2 rounded bg-gray-200 text-gray-600"><?= $catCount ?></span>
</button>
<button id="catTab_other" onclick="filterBySpecies('other')" class="species-tab px-3.5 py-1.5 text-[13px] font-medium text-gray-600 hover:text-[#1F1F1F] transition-all flex items-center gap-1.5" type="button">
<span>Other Critters</span>
<span class="font-mono text-[11px] px-1.5 py-0.2 rounded bg-gray-200 text-gray-600"><?= $otherCount ?></span>
</button>
</div>
<!-- Search, Dropdown Selects, and Reset -->
<div class="flex items-center gap-2.5 flex-wrap">
<div class="relative flex items-center min-w-[240px] flex-1">
<span class="material-symbols-outlined absolute left-2.5 text-[18px] text-gray-400">search</span>
<input class="w-full h-9 pl-9 pr-3 rounded-md bg-[#F2F2F2] border border-[#E5E5E5] text-[13px] text-[#1F1F1F] placeholder:text-gray-400 focus:outline-none focus:bg-white focus:border-[#E05A4F] transition-all" id="petTableSearchInput" oninput="onSearchInput(this.value)" placeholder="Search pet name, microchip ID, breed..." type="text"/>
</div>
<select id="statusFilterSelect" onchange="filterByStatus(this.value)" class="h-9 px-3 rounded-md bg-white border border-[#E5E5E5] text-[13px] text-gray-700 focus:outline-none focus:border-[#E05A4F] cursor-pointer">
<option value="all">All Statuses (<?= $totalCount ?>)</option>
<option value="available">Available (<?= $availableCount ?>)</option>
<option value="pending">Pending Screening (<?= $pendingCount ?>)</option>
<option value="adopted">Adopted / Placed (<?= $adoptedCount ?>)</option>
<option value="draft">Draft (<?= $draftCount ?>)</option>
<?php if ($fosterCount > 0): ?><option value="foster">Foster Care (<?= $fosterCount ?>)</option><?php endif; ?>
</select>
<select id="healthFilterSelect" onchange="renderAdminTable()" class="h-9 px-3 rounded-md bg-white border border-[#E5E5E5] text-[13px] text-gray-700 focus:outline-none focus:border-[#E05A4F] cursor-pointer">
<option value="all">All Health Clearances</option>
<option value="cleared">Fully Cleared</option>
<option value="vaccines">Missing Vaccines</option>
<option value="pending-vet">Pending Vet Clearance</option>
</select>
<select id="locationFilterSelect" onchange="renderAdminTable()" class="h-9 px-3 rounded-md bg-white border border-[#E5E5E5] text-[13px] text-gray-700 focus:outline-none focus:border-[#E05A4F] cursor-pointer">
<option value="all">All PH Locations / Shelters</option>
<option value="quezon city">Quezon City, Metro Manila</option>
<option value="manila">Manila / Makati / Pasig</option>
<option value="cebu">Cebu City, Cebu</option>
<option value="davao">Davao City, Davao</option>
<option value="bulacan">Bulacan Rescue Haven</option>
</select>
<button onclick="clearAllFilters()" class="h-9 px-3 rounded-md bg-gray-100 border border-[#E5E5E5] text-gray-600 hover:text-[#1F1F1F] text-[12px] font-semibold flex items-center gap-1 transition-colors" title="Reset Filters" type="button">
<span class="material-symbols-outlined text-[16px]">refresh</span>
<span>Reset</span>
</button>
</div>
</div>
<!-- Active Filter Tags -->
<div class="flex items-center gap-2 pt-1 flex-wrap text-[12px]">
<span class="font-bold text-gray-400 uppercase tracking-wider text-[11px]">Active Filter Tags:</span>
<span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-gray-100 border border-gray-200 text-[#1F1F1F] font-mono text-[11px]">
              Species: All Animals
              <button class="hover:text-[#E05A4F] flex items-center" type="button"><span class="material-symbols-outlined text-[13px]">close</span></button>
</span>
<span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-gray-100 border border-gray-200 text-[#1F1F1F] font-mono text-[11px]">
              Location: All Shelters
              <button class="hover:text-[#E05A4F] flex items-center" type="button"><span class="material-symbols-outlined text-[13px]">close</span></button>
</span>
<button onclick="clearAllFilters()" class="text-[12px] font-bold text-[#E05A4F] hover:underline ml-1" type="button">Clear all filters</button>
</div>
<!-- Pet Listings Data Table -->
<div class="overflow-x-auto w-full border border-[#E5E5E5] rounded-lg">
<table class="w-full text-left border-collapse">
<thead>
<tr class="h-10 bg-gray-50 border-b border-[#E5E5E5] text-gray-500 text-[11px] font-bold uppercase tracking-wider">
<th class="px-4 py-2 w-10 text-center">
<input class="w-4 h-4 rounded border-gray-300 text-[#E05A4F] focus:ring-0 cursor-pointer" type="checkbox"/>
</th>
<th class="px-4 py-2 font-semibold">Pet Dossier</th>
<th class="px-4 py-2 font-semibold">Category &amp; Bio</th>
<th class="px-4 py-2 font-semibold text-right">Fee</th>
<th class="px-4 py-2 font-semibold">Medical Status</th>
<th class="px-4 py-2 font-semibold">Listing Status</th>
<th class="px-4 py-2 font-semibold">Applicant Queue</th>
<th class="px-4 py-2 font-semibold text-center w-28">Actions</th>
</tr>
</thead>
<tbody id="petListingsTableBody" class="divide-y divide-[#E5E5E5] text-[13px]">
  <!-- Populated dynamically by JavaScript -->
</tbody>
</table>
</div>
<!-- Pagination Bar -->
<div class="flex flex-col sm:flex-row items-center justify-between gap-4 pt-2">
<div class="flex items-center gap-2 text-gray-500 text-[12px]">
<span id="paginationSummary">Showing <span class="font-mono text-[#1F1F1F] font-semibold">1-10</span> of <span class="font-mono text-[#1F1F1F] font-semibold"><?= $totalCount ?></span> total listings</span>
<span class="text-xs text-gray-300">•</span>
<select id="itemsPerPageSelect" onchange="changePageSize(parseInt(this.value))" class="h-7 px-2 rounded-md bg-gray-100 border border-gray-200 font-mono text-[11px] text-gray-600 focus:outline-none cursor-pointer">
<option value="10" selected>10 per page</option>
<option value="25">25 per page</option>
<option value="50">50 per page</option>
<option value="200">All listings</option>
</select>
</div>
<!-- Page Buttons -->
<div class="flex items-center gap-1">
<button id="adminPrevBtn" onclick="goToAdminPage(currentAdminPage - 1)" class="h-8 px-2.5 rounded-md bg-gray-100 border border-gray-200 text-gray-600 hover:bg-gray-200 hover:text-[#1F1F1F] text-[12px] font-semibold flex items-center gap-1 transition-colors" type="button">
<span class="material-symbols-outlined text-[16px]">chevron_left</span>
<span>Prev</span>
</button>
<div id="adminPageButtons" class="flex items-center gap-1 px-1 flex-wrap"></div>
<button id="adminNextBtn" onclick="goToAdminPage(currentAdminPage + 1)" class="h-8 px-2.5 rounded-md bg-gray-100 border border-gray-200 text-gray-600 hover:bg-gray-200 hover:text-[#1F1F1F] text-[12px] font-semibold flex items-center gap-1 transition-colors" type="button">
<span>Next</span>
<span class="material-symbols-outlined text-[16px]">chevron_right</span>
</button>
</div>
</div>
</div>
<!-- Bottom Analytics Grid: 3 Cards -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
<!-- Analytics 1: Species Distribution -->
<div class="bg-white rounded-lg border border-[#E5E5E5] p-5 shadow-xs flex flex-col justify-between">
<div class="flex items-center justify-between mb-4">
<span class="font-bold text-[14px] text-[#1F1F1F]">Species Distribution</span>
<span class="font-mono text-[11px] text-gray-500">N=142</span>
</div>
<div class="space-y-3.5">
<div>
<div class="flex justify-between text-[13px] mb-1">
<span class="text-gray-700 font-medium">Canines (Dogs)</span>
<span class="font-mono font-semibold text-gray-600">78 (54.9%)</span>
</div>
<div class="w-full h-2 bg-gray-100 rounded-full overflow-hidden">
<div class="h-full bg-[#E05A4F] rounded-full" style="width: 55%"></div>
</div>
</div>
<div>
<div class="flex justify-between text-[13px] mb-1">
<span class="text-gray-700 font-medium">Felines (Cats)</span>
<span class="font-mono font-semibold text-gray-600">52 (36.6%)</span>
</div>
<div class="w-full h-2 bg-gray-100 rounded-full overflow-hidden">
<div class="h-full bg-blue-600 rounded-full" style="width: 37%"></div>
</div>
</div>
<div>
<div class="flex justify-between text-[13px] mb-1">
<span class="text-gray-700 font-medium">Small Critters &amp; Other</span>
<span class="font-mono font-semibold text-gray-600">12 (8.5%)</span>
</div>
<div class="w-full h-2 bg-gray-100 rounded-full overflow-hidden">
<div class="h-full bg-amber-500 rounded-full" style="width: 9%"></div>
</div>
</div>
</div>
</div>
<!-- Analytics 2: Medical Pipeline Alerts -->
<div class="bg-white rounded-lg border border-[#E5E5E5] p-5 shadow-xs flex flex-col justify-between">
<div class="flex items-center justify-between mb-4">
<span class="font-bold text-[14px] text-[#1F1F1F]">Medical Pipeline Alerts</span>
<span class="px-2 py-0.5 rounded-full bg-[#FFE1DD] text-[#E53935] text-[11px] font-bold">5 Action Items</span>
</div>
<div class="space-y-2.5">
<div onclick="window.location.href='INTAKE_AND_HEALTH_MANAGEMENT_V1.php'" class="flex items-center justify-between p-3 rounded-lg bg-gray-50 border border-gray-100 cursor-pointer hover:bg-red-50/50 hover:border-red-200 transition-colors" title="Review Rabies Boosters">
<div class="flex items-center gap-2.5">
<span class="material-symbols-outlined text-[20px] text-[#E53935]">warning</span>
<span class="text-[13px] font-medium text-[#1F1F1F]">Pending Rabies Boosters</span>
</div>
<span class="font-mono text-[12px] font-bold text-[#E53935]">3 Dogs</span>
</div>
<div onclick="window.location.href='INTAKE_AND_HEALTH_MANAGEMENT_V1.php'" class="flex items-center justify-between p-3 rounded-lg bg-gray-50 border border-gray-100 cursor-pointer hover:bg-amber-50/50 hover:border-amber-200 transition-colors" title="Review Spay/Neuter Appts">
<div class="flex items-center gap-2.5">
<span class="material-symbols-outlined text-[20px] text-[#d97706]">pending</span>
<span class="text-[13px] font-medium text-[#1F1F1F]">Awaiting Spay/Neuter Appt</span>
</div>
<span class="font-mono text-[12px] font-bold text-[#d97706]">2 Juveniles</span>
</div>
</div>
</div>
<!-- Analytics 3: Adoption Readiness Index -->
<div class="bg-white rounded-lg border border-[#E5E5E5] p-5 shadow-xs flex flex-col justify-between">
<div class="flex items-center justify-between mb-3">
<span class="font-bold text-[14px] text-[#1F1F1F]">Adoption Readiness Index</span>
<span class="material-symbols-outlined text-[19px] text-blue-600">speed</span>
</div>
<div class="flex items-center gap-4 my-auto py-1">
<div class="relative w-16 h-16 flex items-center justify-center flex-shrink-0">
<svg class="w-full h-full -rotate-90" viewbox="0 0 36 36">
<path class="text-gray-100" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="currentColor" stroke-width="3.5"></path>
<path class="text-[#4CAF50]" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="currentColor" stroke-dasharray="84, 100" stroke-linecap="round" stroke-width="3.5"></path>
</svg>
<span class="absolute font-mono text-[12px] font-bold text-[#1F1F1F]">84%</span>
</div>
<div class="flex flex-col">
<span class="text-[13px] font-bold text-[#1F1F1F]">120 Pets Adopt-Ready</span>
<span class="text-[12px] text-gray-500 leading-snug">Fully vetted, microchipped &amp; dossier published online.</span>
</div>
</div>
<button onclick="window.location.href='INTAKE_AND_HEALTH_MANAGEMENT_V1.php'" class="text-left text-[12px] font-bold text-[#E05A4F] hover:underline flex items-center gap-1 mt-3 cursor-pointer" type="button">
<span>Review Medical Queue</span>
<span class="material-symbols-outlined text-[14px]">arrow_forward</span>
</button>
</div>
</div>
</div>
</main>
</div>
<script>
const allAdminPets = <?= json_encode($allListings, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
let currentAdminPage = 1;
let adminItemsPerPage = 10;
let activeSpeciesFilter = 'all';
let activeStatusFilter = 'all';
let searchKeyword = '';

function getFilteredAdminPets() {
  return allAdminPets.filter(p => {
    // Species filter
    if (activeSpeciesFilter !== 'all') {
      const typeLower = (p.type || '').toLowerCase();
      if (activeSpeciesFilter === 'dog' && typeLower !== 'dog') return false;
      if (activeSpeciesFilter === 'cat' && typeLower !== 'cat') return false;
      if (activeSpeciesFilter === 'other' && (typeLower === 'dog' || typeLower === 'cat')) return false;
    }
    // Status filter
    if (activeStatusFilter !== 'all') {
      if ((p.status || 'available').toLowerCase() !== activeStatusFilter) return false;
    }
    // Health filter
    const hVal = document.getElementById('healthFilterSelect')?.value || 'all';
    if (hVal !== 'all') {
      const vLow = (p.vaccinated || '').toLowerCase();
      if (hVal === 'cleared' && !vLow.includes('up to date') && !vLow.includes('clear') && !vLow.includes('fully')) return false;
      if (hVal === 'vaccines' && (vLow.includes('up to date') || vLow.includes('fully'))) return false;
      if (hVal === 'pending-vet' && !vLow.includes('pending')) return false;
    }
    // Location filter
    const locVal = document.getElementById('locationFilterSelect')?.value || 'all';
    if (locVal !== 'all') {
      const pLoc = (p.location || '').toLowerCase();
      if (locVal === 'manila') {
        if (!pLoc.includes('manila') && !pLoc.includes('makati') && !pLoc.includes('pasig') && !pLoc.includes('taguig')) return false;
      } else if (!pLoc.includes(locVal)) {
        return false;
      }
    }
    // Search keyword
    if (searchKeyword) {
      const target = `${p.name} ${p.breed} ${p.microchip_id} ${p.location} ${p.type}`.toLowerCase();
      if (!target.includes(searchKeyword)) return false;
    }
    return true;
  });
}

function renderAdminTable() {
  const filtered = getFilteredAdminPets();
  const totalItems = filtered.length;
  const totalPages = Math.ceil(totalItems / adminItemsPerPage) || 1;
  currentAdminPage = Math.min(Math.max(currentAdminPage, 1), totalPages);

  const startIdx = (currentAdminPage - 1) * adminItemsPerPage;
  const endIdx = Math.min(startIdx + adminItemsPerPage, totalItems);
  const pageItems = filtered.slice(startIdx, endIdx);

  // Update summary
  const summaryEl = document.getElementById('paginationSummary');
  if (summaryEl) {
    if (totalItems === 0) {
      summaryEl.innerHTML = 'Showing <span class="font-mono text-[#1F1F1F] font-semibold">0</span> listings';
    } else {
      summaryEl.innerHTML = `Showing <span class="font-mono text-[#1F1F1F] font-semibold">${startIdx + 1}-${endIdx}</span> of <span class="font-mono text-[#1F1F1F] font-semibold">${totalItems}</span> total listings`;
    }
  }

  // Render Table Rows
  const tbody = document.getElementById('petListingsTableBody');
  if (!tbody) return;
  tbody.innerHTML = '';

  if (pageItems.length === 0) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center py-10 text-gray-500 font-medium">No pet listings match your search or filter criteria.</td></tr>`;
    renderAdminPaginationButtons(1, 1);
    return;
  }

  pageItems.forEach(p => {
    const tr = document.createElement('tr');
    tr.className = 'h-16 hover:bg-gray-50/80 transition-colors group';

    const speciesIcon = p.type === 'Dog' ? 'pets' : (p.type === 'Cat' ? 'cruelty_free' : 'pest_control_rodent');
    const isMale = (p.gender || '').toLowerCase() === 'male';
    const genderIcon = isMale ? 'male' : 'female';
    const genderColor = isMale ? 'text-blue-600' : 'text-rose-500';

    let statusBadge = '';
    const st = (p.status || 'available').toLowerCase();
    if (st === 'available') {
      statusBadge = `<div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-emerald-50 text-emerald-800 text-[12px] font-semibold">
        <span class="w-2 h-2 rounded-full bg-[#4CAF50]"></span><span>Available</span></div>`;
    } else if (st === 'pending') {
      statusBadge = `<div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-amber-50 text-amber-800 text-[12px] font-semibold">
        <span class="w-2 h-2 rounded-full bg-[#d97706]"></span><span>Pending Screening</span></div>`;
    } else if (st === 'draft') {
      statusBadge = `<div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-100 text-slate-700 text-[12px] font-semibold">
        <span class="w-2 h-2 rounded-full bg-slate-400"></span><span>Internal Draft</span></div>`;
    } else if (st === 'foster') {
      statusBadge = `<div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-purple-50 text-purple-800 text-[12px] font-semibold">
        <span class="w-2 h-2 rounded-full bg-purple-500"></span><span>Foster Care</span></div>`;
    } else {
      statusBadge = `<div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-blue-50 text-blue-700 text-[12px] font-semibold">
        <span class="w-2 h-2 rounded-full bg-blue-500"></span><span>Adopted / Placed</span></div>`;
    }

    const encName = encodeURIComponent(p.name);

    tr.innerHTML = `
      <td class="px-4 py-2 text-center">
        <input class="w-4 h-4 rounded border-gray-300 text-[#E05A4F] focus:ring-0 cursor-pointer" type="checkbox"/>
      </td>
      <td class="px-4 py-2">
        <div class="flex items-center gap-3">
          <div class="w-11 h-11 rounded-lg bg-gray-100 border border-gray-200 flex-shrink-0 overflow-hidden cursor-pointer" onclick="window.location.href='../Pet_details.php?pet=${encName}'" title="View Public Pet Dossier">
            <img src="${escapeHtml(p.photo)}" alt="${escapeHtml(p.name)}" class="w-full h-full object-cover" loading="lazy" decoding="async" onerror="this.src='../photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg'"/>
          </div>
          <div class="flex flex-col">
            <div class="flex items-center gap-1.5">
              <a href="../Pet_details.php?pet=${encName}" class="font-bold text-[#1F1F1F] group-hover:text-[#E05A4F] transition-colors text-[14px]" title="Open Pet Details">${escapeHtml(p.name)}</a>
              <span class="material-symbols-outlined text-[15px] text-blue-600" title="Verified Intake Dossier">verified</span>
            </div>
            <span class="text-[12px] text-gray-500">${escapeHtml(p.breed)}</span>
            <span class="font-mono text-[11px] text-gray-400">${escapeHtml(p.microchip_id)}</span>
          </div>
        </div>
      </td>
      <td class="px-4 py-2">
        <div class="flex flex-col gap-1">
          <div class="flex items-center gap-1.5 text-[13px]">
            <span class="material-symbols-outlined text-[16px] text-gray-400">${speciesIcon}</span>
            <span class="text-[#1F1F1F] font-medium">${escapeHtml(p.type)}</span>
            <span class="text-gray-300 text-xs">•</span>
            <span class="text-gray-500">${escapeHtml(p.age)}</span>
          </div>
          <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded w-max bg-gray-100 text-gray-700 font-mono text-[11px]">
            <span class="material-symbols-outlined text-[12px] ${genderColor}">${genderIcon}</span> ${escapeHtml(p.gender)}
          </span>
        </div>
      </td>
      <td class="px-4 py-2 text-right">
        <div class="flex flex-col items-end">
          <span class="font-mono text-[14px] font-bold text-[#1F1F1F]">${escapeHtml(p.fee)}</span>
          <span class="font-mono text-[10px] text-gray-400">Standard ${escapeHtml(p.type)}</span>
        </div>
      </td>
      <td class="px-4 py-2">
        <div class="flex flex-wrap gap-1 max-w-[210px]">
          <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 text-[11px] font-semibold">
            <span class="w-1.5 h-1.5 rounded-full bg-[#4CAF50]"></span> Core Vax
          </span>
          <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-gray-100 text-gray-700 text-[11px] font-semibold">
            Health Cleared
          </span>
        </div>
      </td>
      <td class="px-4 py-2">
        ${statusBadge}
      </td>
      <td class="px-4 py-2">
        <div class="flex items-center gap-2">
          ${st === 'adopted' ? `
            <a class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-blue-50 hover:bg-blue-100 text-blue-700 text-[12px] font-medium transition-colors" href="ADOPTION_REVIEW_V1.php?search=${encName}" title="View Finalized Adoption Dossier">
              <span class="material-symbols-outlined text-[15px] text-blue-500">task_alt</span>
              <span>${p.adopter_name ? 'Adopted (' + escapeHtml(p.adopter_name.split(' ')[0]) + ')' : 'Adopted'}</span>
            </a>
          ` : (p.applicant_count > 0 ? `
            <a class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-amber-50 hover:bg-amber-100 text-amber-800 text-[12px] font-medium transition-colors" href="ADOPTION_REVIEW_V1.php?search=${encName}" title="Review Active Applicant Pipeline">
              <span class="material-symbols-outlined text-[15px] text-amber-600">group</span>
              <span>${p.applicant_count} Applicant${p.applicant_count > 1 ? 's' : ''}</span>
            </a>
          ` : `
            <a class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-gray-100 hover:bg-[#FFE1DD] text-gray-600 hover:text-[#E05A4F] text-[12px] font-medium transition-colors" href="ADOPTION_REVIEW_V1.php?search=${encName}" title="Review Applicants">
              <span class="material-symbols-outlined text-[15px] text-gray-400">group</span>
              <span>Review Queue</span>
            </a>
          `)}
        </div>
      </td>
      <td class="px-4 py-2 text-center">
        <div class="flex items-center justify-center gap-1">
          ${st === 'draft' ? `
          <button onclick="quickPublishPet('${escapeHtml(p.name)}')" class="p-1.5 rounded-md hover:bg-emerald-50 text-emerald-600 hover:text-emerald-700 transition-colors" title="Publish Live Now" type="button">
            <span class="material-symbols-outlined text-[18px]">publish</span>
          </button>` : ''}
          <button onclick="window.location.href='ADD_PET_LISTING.php?edit_pet=${encName}'" class="p-1.5 rounded-md hover:bg-gray-100 text-gray-500 hover:text-[#1F1F1F] transition-colors" title="Edit Dossier" type="button">
            <span class="material-symbols-outlined text-[18px]">edit</span>
          </button>
          <button onclick="window.location.href='ADOPTION_REVIEW_V1.php?search=${encName}'" class="p-1.5 rounded-md hover:bg-gray-100 text-gray-500 hover:text-[#1F1F1F] transition-colors" title="Adoption Workflow" type="button">
            <span class="material-symbols-outlined text-[18px]">how_to_reg</span>
          </button>
          <button onclick="window.location.href='Adoption_Contracts_.php?pet=${encName}'" class="p-1.5 rounded-md hover:bg-gray-100 text-gray-500 hover:text-[#1F1F1F] transition-colors" title="Placement & Contracts" type="button">
            <span class="material-symbols-outlined text-[18px]">description</span>
          </button>
        </div>
      </td>
    `;
    tbody.appendChild(tr);
  });

  renderAdminPaginationButtons(currentAdminPage, totalPages);
}

function renderAdminPaginationButtons(curr, total) {
  const container = document.getElementById('adminPageButtons');
  if (!container) return;
  container.innerHTML = '';

  const prevBtn = document.getElementById('adminPrevBtn');
  const nextBtn = document.getElementById('adminNextBtn');
  if (prevBtn) prevBtn.disabled = curr === 1;
  if (nextBtn) nextBtn.disabled = curr === total;

  // Max 7 buttons displayed with ellipsis if large
  let pages = [];
  if (total <= 7) {
    for (let i = 1; i <= total; i++) pages.push(i);
  } else if (curr <= 4) {
    pages = [1, 2, 3, 4, 5, '...', total];
  } else if (curr >= total - 3) {
    pages = [1, '...', total - 4, total - 3, total - 2, total - 1, total];
  } else {
    pages = [1, '...', curr - 1, curr, curr + 1, '...', total];
  }

  pages.forEach(p => {
    if (p === '...') {
      const span = document.createElement('span');
      span.className = 'px-1 text-gray-400 font-mono text-xs';
      span.textContent = '...';
      container.appendChild(span);
    } else {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = (p === curr)
        ? 'w-8 h-8 rounded-md bg-[#E05A4F] text-white font-mono text-[12px] font-bold shadow-xs'
        : 'w-8 h-8 rounded-md hover:bg-gray-100 text-gray-600 font-mono text-[12px] transition-colors';
      btn.textContent = p;
      btn.onclick = () => goToAdminPage(p);
      container.appendChild(btn);
    }
  });
}

function goToAdminPage(page) {
  currentAdminPage = page;
  renderAdminTable();
  const table = document.querySelector('table');
  if (table) table.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function changePageSize(size) {
  adminItemsPerPage = size;
  currentAdminPage = 1;
  renderAdminTable();
}

function filterBySpecies(species) {
  activeSpeciesFilter = species;
  currentAdminPage = 1;

  // Update tabs active styling
  document.querySelectorAll('.species-tab').forEach(tab => {
    tab.className = 'species-tab px-3.5 py-1.5 text-[13px] font-medium text-gray-600 hover:text-[#1F1F1F] transition-all flex items-center gap-1.5';
  });
  const activeTab = document.getElementById('catTab_' + species);
  if (activeTab) {
    activeTab.className = 'species-tab px-3.5 py-1.5 text-[13px] font-semibold rounded-md bg-white text-[#1F1F1F] shadow-xs flex items-center gap-1.5 transition-all';
  }

  renderAdminTable();
}

function filterByStatus(status) {
  activeStatusFilter = status;
  currentAdminPage = 1;
  const statusSelect = document.getElementById('statusFilterSelect');
  if (statusSelect) statusSelect.value = status;
  renderAdminTable();
}

// Parse URL parameters on initial load
(function initUrlFilters() {
  const params = new URLSearchParams(window.location.search);
  const stParam = params.get('status');
  if (stParam && ['available', 'pending', 'adopted', 'draft', 'foster'].includes(stParam.toLowerCase())) {
    activeStatusFilter = stParam.toLowerCase();
    const statusSelect = document.getElementById('statusFilterSelect');
    if (statusSelect) statusSelect.value = activeStatusFilter;
  }
  const searchParam = params.get('search') || params.get('q');
  if (searchParam) {
    searchKeyword = searchParam.toLowerCase().trim();
    const searchInput = document.getElementById('petTableSearchInput');
    if (searchInput) searchInput.value = searchParam;
  }
})();

function quickPublishPet(petName) {
  if (!petName) return;
  const form = document.createElement('form');
  form.method = 'POST';
  form.action = 'PET_LISTING_V1.php';
  const input = document.createElement('input');
  input.type = 'hidden';
  input.name = 'quick_publish_pet';
  input.value = petName;
  form.appendChild(input);
  document.body.appendChild(form);
  form.submit();
}

function onSearchInput(val) {
  searchKeyword = val.toLowerCase().trim();
  currentAdminPage = 1;
  renderAdminTable();
}

function clearAllFilters() {
  activeSpeciesFilter = 'all';
  activeStatusFilter = 'all';
  searchKeyword = '';

  const searchInput = document.getElementById('petTableSearchInput');
  if (searchInput) searchInput.value = '';

  const statusSelect = document.getElementById('statusFilterSelect');
  if (statusSelect) statusSelect.value = 'all';

  const healthSelect = document.getElementById('healthFilterSelect');
  if (healthSelect) healthSelect.value = 'all';

  const locSelect = document.getElementById('locationFilterSelect');
  if (locSelect) locSelect.value = 'all';

  filterBySpecies('all');
}

function escapeHtml(str) {
  if (!str) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

document.addEventListener('DOMContentLoaded', () => {
  renderAdminTable();
});
</script>
</body></html>
