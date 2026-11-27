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
$exportMode = strtolower(trim((string)($_GET['export'] ?? '')));
$needsAuditRows = ($metricsTab === 'audit' || $exportMode === 'audit' || ($metricsTab === 'audit' && $exportMode === 'csv'));
$auditLogRows = ($needsAuditRows && function_exists('db_get_staff_audit_logs'))
    ? db_get_staff_audit_logs(
        $auditStaffFilter !== '' ? $auditStaffFilter : null,
        $auditStaffFilter !== '' ? $auditStaffFilter : null,
        $exportMode !== '' ? 200 : 80,
        $auditActionFilter
    )
    : [];

$matchesSpeciesFilter = static function (string $rawType, string $filter): bool {
    if ($filter === 'all' || $filter === '') {
        return true;
    }
    $t = strtolower(trim($rawType));
    $f = strtolower(trim($filter));
    if ($f === 'other' || $f === 'small') {
        return !str_contains($t, 'dog') && !str_contains($t, 'canine') && !str_contains($t, 'cat') && !str_contains($t, 'feline');
    }
    if ($f === 'dog') {
        return str_contains($t, 'dog') || str_contains($t, 'canine');
    }
    if ($f === 'cat') {
        return str_contains($t, 'cat') || str_contains($t, 'feline');
    }
    return stripos($t, $f) !== false;
};

$filteredPets = array_values(array_filter($allPetsMetrics, static function (array $p) use ($filterHub, $filterSpecies, $matchesSpeciesFilter): bool {
    if (!$matchesSpeciesFilter((string)($p['type'] ?? ''), $filterSpecies)) {
        return false;
    }
    if ($filterHub !== 'all' && stripos((string)($p['location'] ?? ''), $filterHub) === false) {
        return false;
    }
    return true;
}));
$filteredApps = array_values(array_filter($allAppsMetrics, static function (array $a) use ($filterHub, $filterSpecies, $matchesSpeciesFilter): bool {
    if (!$matchesSpeciesFilter((string)($a['pet_type'] ?? ''), $filterSpecies)) {
        return false;
    }
    if ($filterHub !== 'all' && stripos((string)($a['shelter_location'] ?? ($a['location'] ?? '')), $filterHub) === false) {
        return false;
    }
    return true;
}));

if ($exportMode !== '' && in_array($exportMode, ['csv', 'analytics', 'audit', 'pets'], true)) {
    $isAuditExport = ($exportMode === 'audit' || ($metricsTab === 'audit' && $exportMode === 'csv'));
    $isPetsExport = ($exportMode === 'pets');
    if (function_exists('db_log_staff_audit')) {
        $actAdmin = get_logged_in_admin_profile();
        db_log_staff_audit([
            'staff_id' => (int)($actAdmin['db_id'] ?? 0),
            'staff_email' => $actAdmin['email'],
            'staff_name' => $actAdmin['name'],
            'action_type' => 'csv_exported',
            'target_ref' => $isAuditExport ? '#AUDIT-CSV' : ($isPetsExport ? '#PETS-CSV' : '#METRICS-CSV'),
            'summary' => $isAuditExport
                ? 'Exported Security Audit Log CSV'
                : ($isPetsExport ? 'Exported Pet Listings Registry CSV' : 'Exported Adoption Metrics & Analytics CSV'),
            'actor_name' => $actAdmin['name'],
            'actor_email' => $actAdmin['email'],
        ]);
    }
    header('Content-Type: text/csv; charset=UTF-8');
    if ($isAuditExport) {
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
    if ($isPetsExport) {
        header('Content-Disposition: attachment; filename="Adoptly_PH_Pet_Listings_' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Pet ID', 'Name', 'Species', 'Breed', 'Age', 'Gender', 'Adoption Fee', 'Location', 'Vaccinated', 'Health Status', 'Listing Status', 'Updated At']);
        foreach ($filteredPets as $petRow) {
            fputcsv($out, [
                $petRow['id'] ?? '',
                $petRow['name'] ?? '',
                $petRow['type'] ?? '',
                $petRow['breed'] ?? '',
                $petRow['age'] ?? '',
                $petRow['gender'] ?? '',
                $petRow['fee'] ?? '',
                db_normalize_ph_location((string)($petRow['location'] ?? '')),
                $petRow['vaccinated'] ?? '',
                $petRow['health_status'] ?? '',
                $petRow['status'] ?? '',
                $petRow['updated_at'] ?? '',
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
$availablePetsCount = count(array_filter($filteredPets, static fn(array $p): bool => strtolower((string)($p['status'] ?? 'available')) === 'available'));
$ratioAdopted = $totalIntakeCount > 0 ? round($adoptedPetsCount / $totalIntakeCount, 2) : 0.0;
$clearancePct = $totalIntakeCount > 0 ? round(($adoptedPetsCount / $totalIntakeCount) * 100, 1) : 0.0;

$totalAppsCount = count($filteredApps);
$approvedCount = 0;
$finalizedCount = 0;
$rejectedCount = 0;
$withdrawnCount = 0;
$stageCounts = [
    'review' => 0,
    'docs' => 0,
    'interview' => 0,
    'decision' => 0,
    'contract' => 0,
];
$turnaroundHoursAll = [];
$speciesTurnaroundHours = ['Canine' => [], 'Feline' => [], 'Small' => []];
$rejectionBuckets = [
    'docs' => ['label' => 'Incomplete Docs', 'color' => '#515F74', 'count' => 0, 'is_danger' => false],
    'housing' => ['label' => 'Landlord / Housing', 'color' => '#007BB9', 'count' => 0, 'is_danger' => false],
    'compatibility' => ['label' => 'Compatibility / M&G', 'color' => '#8C716D', 'count' => 0, 'is_danger' => false],
    'safety' => ['label' => 'Safety / Welfare Flags', 'color' => '#E53935', 'count' => 0, 'is_danger' => true],
];
$interceptFraudCount = 0;
$interceptWelfareCount = 0;
$interceptHazardCount = 0;

foreach ($filteredApps as $a) {
    $st = strtolower(trim((string)($a['status'] ?? '')));
    $tab = strtolower(trim((string)($a['tab_category'] ?? '')));
    $spApp = strtolower(trim((string)($a['pet_type'] ?? '')));
    $spKey = (str_contains($spApp, 'dog') || str_contains($spApp, 'canine'))
        ? 'Canine'
        : ((str_contains($spApp, 'cat') || str_contains($spApp, 'feline')) ? 'Feline' : 'Small');

    if (in_array($st, ['approved', 'finalized', 'adopted', 'completed'], true)) {
        $approvedCount++;
        if (in_array($st, ['finalized', 'adopted', 'completed'], true)) {
            $finalizedCount++;
        }
    } elseif ($st === 'rejected') {
        $rejectedCount++;
    } elseif ($st === 'withdrawn') {
        $withdrawnCount++;
    }

    if ($st !== 'rejected' && $st !== 'withdrawn') {
        if ($tab === 'review_applications' || $st === 'pending_review') {
            $stageCounts['review']++;
        } elseif ($tab === 'verify_documents' || $st === 'verify_docs') {
            $stageCounts['docs']++;
        } elseif ($tab === 'schedule_interviews' && $st !== 'contract_pending') {
            $stageCounts['interview']++;
        } elseif ($st === 'contract_pending' || $st === 'approved') {
            $stageCounts['decision']++;
        } elseif (in_array($st, ['finalized', 'adopted', 'completed'], true)) {
            $stageCounts['contract']++;
        }
    }

    $createdTs = !empty($a['created_at']) ? strtotime((string)$a['created_at']) : false;
    $doneRaw = !empty($a['finalized_at']) ? (string)$a['finalized_at'] : (in_array($st, ['approved', 'finalized', 'adopted', 'completed', 'rejected'], true) ? (string)($a['updated_at'] ?? '') : '');
    $doneTs = $doneRaw !== '' ? strtotime($doneRaw) : false;
    if ($createdTs !== false && $doneTs !== false && $doneTs >= $createdTs) {
        $hrs = max(0.5, ($doneTs - $createdTs) / 3600);
        $turnaroundHoursAll[] = $hrs;
        $speciesTurnaroundHours[$spKey][] = $hrs;
    }

    if ($st === 'rejected') {
        $formData = [];
        if (!empty($a['form_data'])) {
            $dec = json_decode((string)$a['form_data'], true);
            if (is_array($dec)) {
                $formData = $dec;
            }
        }
        $fb = is_array($formData['rejection_feedback'] ?? null) ? $formData['rejection_feedback'] : [];
        $reasonText = strtolower(trim((string)($fb['reason_category'] ?? '') . ' ' . (string)($fb['headline'] ?? '') . ' ' . (string)($fb['note'] ?? '') . ' ' . (string)($a['notes'] ?? '')));
        if (str_contains($reasonText, 'fraud') || str_contains($reasonText, 'safety') || str_contains($reasonText, 'welfare') || str_contains($reasonText, 'blacklist') || str_contains($reasonText, 'citation') || str_contains($reasonText, 'forged')) {
            $rejectionBuckets['safety']['count']++;
            if (str_contains($reasonText, 'forged') || str_contains($reasonText, 'identity') || str_contains($reasonText, 'fraud')) {
                $interceptFraudCount++;
            } else {
                $interceptWelfareCount++;
            }
        } elseif (str_contains($reasonText, 'landlord') || str_contains($reasonText, 'lease') || str_contains($reasonText, 'housing') || str_contains($reasonText, 'enclosure') || str_contains($reasonText, 'fence') || str_contains($reasonText, 'yard') || str_contains($reasonText, 'hazard')) {
            $rejectionBuckets['housing']['count']++;
            if (str_contains($reasonText, 'hazard') || str_contains($reasonText, 'enclosure') || str_contains($reasonText, 'fence')) {
                $interceptHazardCount++;
            }
        } elseif (str_contains($reasonText, 'doc') || str_contains($reasonText, 'id') || str_contains($reasonText, 'verif') || str_contains($reasonText, 'incomplete')) {
            $rejectionBuckets['docs']['count']++;
        } else {
            $rejectionBuckets['compatibility']['count']++;
        }
    }
}

// Also count banned / suspended users from live user directory for Safety Screening telemetry
$flaggedUsersCount = 0;
$totalUsersScreened = 0;
try {
    if (function_exists('db_get_all_users_with_stats')) {
        $allUsersStats = db_get_all_users_with_stats();
        $totalUsersScreened = count($allUsersStats);
        foreach ($allUsersStats as $uStat) {
            $uStatus = strtolower(trim((string)($uStat['account_status'] ?? 'active')));
            if ($uStatus === 'banned' || $uStatus === 'suspended') {
                $flaggedUsersCount++;
                if ($uStatus === 'banned') {
                    $interceptFraudCount++;
                }
            }
        }
    }
} catch (Throwable $e) {}

$reviewedCount = $approvedCount + $rejectedCount;
$activeQueueCount = max(0, $totalAppsCount - $reviewedCount - $withdrawnCount);
$approvalRate = $reviewedCount > 0 ? round(($approvedCount / $reviewedCount) * 100, 1) : 0.0;

$avgTurnaroundHours = !empty($turnaroundHoursAll) ? round(array_sum($turnaroundHoursAll) / count($turnaroundHoursAll), 1) : 0.0;
$avgTurnaroundDays = $avgTurnaroundHours > 0 ? round($avgTurnaroundHours / 24, 1) : 0.0;

$safetyFlaggedTotal = $rejectionBuckets['safety']['count'] + $flaggedUsersCount;
$safetyScreenedDenom = max($totalAppsCount, $totalUsersScreened);
$safetyFlagRate = $safetyScreenedDenom > 0 ? round(($safetyFlaggedTotal / $safetyScreenedDenom) * 100, 1) : 0.0;

$retentionDenom = $finalizedCount + $withdrawnCount;
$retentionRate = $retentionDenom > 0 ? round(($finalizedCount / $retentionDenom) * 100, 1) : ($approvedCount > 0 ? 100.0 : 0.0);
$withdrawalRate = $retentionDenom > 0 ? round(($withdrawnCount / $retentionDenom) * 100, 1) : 0.0;

$speciesBuckets = [
    'Canine' => ['label' => 'Canine (Dogs & Puppies)', 'icon' => 'sound_detection_dog_barking', 'intake' => 0, 'adopted' => 0, 'days' => '—'],
    'Feline' => ['label' => 'Feline (Cats & Kittens)', 'icon' => 'pet_supplies', 'intake' => 0, 'adopted' => 0, 'days' => '—'],
    'Small'  => ['label' => 'Small Pets (Rabbits / Others)', 'icon' => 'cruelty_free', 'intake' => 0, 'adopted' => 0, 'days' => '—'],
];
foreach ($filteredPets as $p) {
    $sp = strtolower((string)($p['type'] ?? ''));
    $key = (str_contains($sp, 'dog') || str_contains($sp, 'canine'))
        ? 'Canine'
        : ((str_contains($sp, 'cat') || str_contains($sp, 'feline')) ? 'Feline' : 'Small');
    $speciesBuckets[$key]['intake']++;
    if (in_array(strtolower((string)($p['status'] ?? '')), ['adopted', 'placed'], true)) {
        $speciesBuckets[$key]['adopted']++;
    }
}
$fastestSpeciesLabel = 'No completed reviews yet';
$fastestSpeciesDays = null;
foreach ($speciesBuckets as $k => &$sb) {
    if (!empty($speciesTurnaroundHours[$k])) {
        $dAvg = round((array_sum($speciesTurnaroundHours[$k]) / count($speciesTurnaroundHours[$k])) / 24, 1);
        $sb['days'] = number_format($dAvg, 1) . ' Days';
        if ($fastestSpeciesDays === null || $dAvg < $fastestSpeciesDays) {
            $fastestSpeciesDays = $dAvg;
            $fastestSpeciesLabel = 'Fastest: ' . $k . ' (' . number_format($dAvg, 1) . 'd)';
        }
    }
}
unset($sb);

// Build live 10-month rolling throughput series from DB timestamps
$monthlySeries = [];
$curMonthStart = strtotime(date('Y-m-01'));
for ($mOffset = 9; $mOffset >= 0; $mOffset--) {
    $mTs = strtotime("-{$mOffset} months", $curMonthStart);
    $ym = date('Y-m', $mTs);
    $monthlySeries[$ym] = [
        'label' => strtoupper(date('M', $mTs)),
        'full_label' => date('M Y', $mTs),
        'intake' => 0,
        'adopted' => 0,
        'is_current' => ($mOffset === 0),
    ];
}
$currentYmKey = date('Y-m');
foreach ($filteredPets as $p) {
    $ts = !empty($p['updated_at']) ? strtotime((string)$p['updated_at']) : false;
    $ym = ($ts !== false) ? date('Y-m', $ts) : $currentYmKey;
    if (isset($monthlySeries[$ym])) {
        $monthlySeries[$ym]['intake']++;
    }
}
foreach ($filteredApps as $a) {
    $st = strtolower(trim((string)($a['status'] ?? '')));
    if (in_array($st, ['approved', 'finalized', 'adopted', 'completed'], true)) {
        $rawDt = !empty($a['finalized_at']) ? (string)$a['finalized_at'] : (string)($a['updated_at'] ?? ($a['created_at'] ?? ''));
        $ts = $rawDt !== '' ? strtotime($rawDt) : false;
        $ym = ($ts !== false) ? date('Y-m', $ts) : $currentYmKey;
        if (isset($monthlySeries[$ym])) {
            $monthlySeries[$ym]['adopted']++;
        }
    }
}
$maxMonthlyBarVal = 1;
foreach ($monthlySeries as $ms) {
    $maxMonthlyBarVal = max($maxMonthlyBarVal, $ms['intake'], $ms['adopted']);
}

$activeHubLabel = $filterHub === 'all' ? 'All Hubs (Quezon City HQ)' : $filterHub;
$metricsAlertBadgeCount = function_exists('get_admin_alert_badge_count') ? get_admin_alert_badge_count() : 0;
$canExportReports = admin_has_permission('audit_export');
$canOpenStaffAccess = admin_can_access_page('STAFF_ACCESS_AND_ROLE_PERMISSION.php');
$canOpenReview = admin_can_access_page('ADOPTION_REVIEW_V1.php');
$canOpenMeetGreet = admin_can_access_page('Meet_and_Greet_V1.php');
$canOpenContracts = admin_can_access_page('Adoption_Contracts.php');
$canOpenUsers = admin_can_access_page('Adopters_and_User_Management_V1.php');
$metricsProfileHref = $canOpenStaffAccess ? 'STAFF_ACCESS_AND_ROLE_PERMISSION.php' : 'v1_dashboard.php#my-access';

// Determine dynamic bottleneck stage from live active queue counts
$activeStageLabels = [
    'review' => ['Stage 1: ID & Application Screening', $stageCounts['review']],
    'docs' => ['Stage 2: Landlord & Document Verification', $stageCounts['docs']],
    'interview' => ['Stage 3: Meet & Greet Scheduling', $stageCounts['interview']],
    'decision' => ['Stage 4: Contract & Handover Release', $stageCounts['decision']],
];
$bottleneckName = '';
$bottleneckCount = 0;
foreach ($activeStageLabels as [$sLabel, $sCnt]) {
    if ($sCnt > $bottleneckCount) {
        $bottleneckCount = $sCnt;
        $bottleneckName = $sLabel;
    }
}
?>
<!DOCTYPE html>

<html lang="en"><head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Adoptly Admin Portal - Adoption Metrics &amp; Operational Analytics</title>
<!-- Google Fonts: Poppins & JetBrains Mono -->
<link href="../assets/vendor/fonts/fonts.css" rel="stylesheet"/>
<!-- Material Symbols Outlined -->
<link href="../assets/vendor/fonts/material-symbols.css" rel="stylesheet"/>
<!-- Tailwind CSS CDN -->
<script src="../assets/vendor/tailwindcss.js"></script>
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
<a href="ADOPTION_METRICS_V1.php" class="hover:text-[#1F1F1F]">Analytics &amp; Reports</a>
<span class="material-symbols-outlined text-[14px]">chevron_right</span>
<span class="text-[#1F1F1F] font-bold"><?= $metricsTab === 'audit' ? 'Security Audit Log' : ($metricsTab === 'export' ? 'Export Reports' : 'Adoption Metrics') ?></span>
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
<?php if ($metricsAlertBadgeCount > 0): ?>
<span class="absolute top-1 right-1 w-4 h-4 bg-[#E05A4F] text-white font-mono text-[9px] font-bold rounded-full flex items-center justify-center"><?= (int)$metricsAlertBadgeCount ?></span>
<?php endif; ?>
</button>
<button onclick="window.location.href='alert_notif.php'" class="p-2 rounded-lg hover:bg-[#F8F8F8] text-[#555555] transition-colors" title="Help &amp; Support" type="button">
<span class="material-symbols-outlined text-[20px]">help</span>
</button>
</div>
<div class="h-6 w-px bg-[#E5E5E5]"></div>
<!-- User Avatar / Profile -->
<div onclick="window.location.href='<?= htmlspecialchars($metricsProfileHref, ENT_QUOTES, 'UTF-8') ?>'" class="flex items-center gap-2.5 cursor-pointer pl-1 hover:opacity-90 transition-opacity" title="<?= $canOpenStaffAccess ? 'Staff Access Settings' : 'Active Staff Profile' ?>">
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
<!-- Sub-Navigation Tabs (Metrics vs Security Audit Log vs Export Reports) -->
<div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#E5E5E5] pb-3">
  <div class="flex items-center gap-2 flex-wrap">
    <a href="ADOPTION_METRICS_V1.php" class="px-3.5 py-2 rounded-lg text-xs font-semibold transition-colors <?= ($metricsTab !== 'audit' && $metricsTab !== 'export') ? 'bg-[#E05A4F] text-white shadow-xs' : 'bg-white border border-[#E5E5E5] text-[#555555] hover:text-[#1F1F1F]' ?>">Operational Metrics</a>
    <?php if ($canExportReports): ?>
    <a href="ADOPTION_METRICS_V1.php?tab=audit" class="px-3.5 py-2 rounded-lg text-xs font-semibold transition-colors inline-flex items-center gap-1.5 <?= $metricsTab === 'audit' ? 'bg-[#E05A4F] text-white shadow-xs' : 'bg-white border border-[#E5E5E5] text-[#555555] hover:text-[#1F1F1F]' ?>">
      <span class="material-symbols-outlined text-[16px]">security</span>
      <span>Security &amp; RBAC Audit Log</span>
    </a>
    <a href="ADOPTION_METRICS_V1.php?tab=export" class="px-3.5 py-2 rounded-lg text-xs font-semibold transition-colors inline-flex items-center gap-1.5 <?= $metricsTab === 'export' ? 'bg-[#E05A4F] text-white shadow-xs' : 'bg-white border border-[#E5E5E5] text-[#555555] hover:text-[#1F1F1F]' ?>">
      <span class="material-symbols-outlined text-[16px]">file_download</span>
      <span>Export Center</span>
    </a>
    <?php endif; ?>
  </div>
  <?php if ($canOpenStaffAccess): ?>
  <a href="STAFF_ACCESS_AND_ROLE_PERMISSION.php" class="text-xs font-semibold text-[#E05A4F] hover:underline flex items-center gap-1">
    <span class="material-symbols-outlined text-[15px]">badge</span>
    <span>Manage Staff Access &amp; Roles &rarr;</span>
  </a>
  <?php endif; ?>
</div>

<?php if ($metricsTab === 'export'): ?>
<div class="space-y-6">
  <div class="bg-white rounded-xl border border-[#E5E5E5] p-6 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
    <div>
      <h1 class="text-2xl font-bold text-[#1F1F1F] tracking-tight">Shelter Reports &amp; CSV Export Center</h1>
      <p class="text-xs text-[#71717A] mt-1">Generate audited CSV downloads directly from the live Adoptly MySQL database for shelter compliance and executive reporting.</p>
    </div>
    <span class="px-3 py-1.5 rounded-lg bg-[#F8F8F8] border border-[#E5E5E5] font-mono text-xs text-[#555555]">Snapshot: <?= date('M d, Y g:i A') ?> PHT</span>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
    <div class="bg-white rounded-xl border border-[#E5E5E5] p-6 shadow-xs flex flex-col justify-between gap-4">
      <div class="space-y-2">
        <div class="w-10 h-10 rounded-lg bg-[#FFE1DD] text-[#E05A4F] flex items-center justify-center">
          <span class="material-symbols-outlined text-[22px]">analytics</span>
        </div>
        <h2 class="text-base font-bold text-[#1F1F1F]">Adoption Analytics CSV</h2>
        <p class="text-xs text-[#71717A] leading-relaxed">Exports all filtered adoption applications with reference IDs, applicant info, target pet species, shelter hub, pipeline stage, and timestamps.</p>
        <div class="pt-1 font-mono text-xs font-semibold text-[#1F1F1F]"><?= $totalAppsCount ?> application record<?= $totalAppsCount === 1 ? '' : 's' ?> ready</div>
      </div>
      <a href="ADOPTION_METRICS_V1.php?tab=export&amp;hub=<?= urlencode($filterHub) ?>&amp;species=<?= urlencode($filterSpecies) ?>&amp;export=csv" class="w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 rounded-lg bg-[#E05A4F] hover:bg-[#C84B41] text-white text-xs font-semibold transition-colors shadow-xs">
        <span class="material-symbols-outlined text-[16px]">file_download</span>
        <span>Download Analytics CSV</span>
      </a>
    </div>

    <div class="bg-white rounded-xl border border-[#E5E5E5] p-6 shadow-xs flex flex-col justify-between gap-4">
      <div class="space-y-2">
        <div class="w-10 h-10 rounded-lg bg-slate-100 text-[#515F74] flex items-center justify-center">
          <span class="material-symbols-outlined text-[22px]">security</span>
        </div>
        <h2 class="text-base font-bold text-[#1F1F1F]">Security Audit Log CSV</h2>
        <p class="text-xs text-[#71717A] leading-relaxed">Exports chronological staff authentication events, RBAC permission modifications, credential resets, CSV exports, and blocked access attempts.</p>
        <div class="pt-1 font-mono text-xs font-semibold text-[#1F1F1F]">Up to 200 latest audit events</div>
      </div>
      <a href="ADOPTION_METRICS_V1.php?tab=export&amp;export=audit" class="w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 rounded-lg bg-[#1F1F1F] hover:bg-black text-white text-xs font-semibold transition-colors shadow-xs">
        <span class="material-symbols-outlined text-[16px]">file_download</span>
        <span>Download Security Audit Log CSV</span>
      </a>
    </div>

    <div class="bg-white rounded-xl border border-[#E5E5E5] p-6 shadow-xs flex flex-col justify-between gap-4">
      <div class="space-y-2">
        <div class="w-10 h-10 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center">
          <span class="material-symbols-outlined text-[22px]">pets</span>
        </div>
        <h2 class="text-base font-bold text-[#1F1F1F]">Pet Listings CSV</h2>
        <p class="text-xs text-[#71717A] leading-relaxed">Exports the pet dossier registry including species, breed, age, adoption fee, vaccination compliance, health clearance status, and listing state.</p>
        <div class="pt-1 font-mono text-xs font-semibold text-[#1F1F1F]"><?= $totalIntakeCount ?> pet dossier<?= $totalIntakeCount === 1 ? '' : 's' ?> ready</div>
      </div>
      <a href="ADOPTION_METRICS_V1.php?tab=export&amp;hub=<?= urlencode($filterHub) ?>&amp;species=<?= urlencode($filterSpecies) ?>&amp;export=pets" class="w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors shadow-xs">
        <span class="material-symbols-outlined text-[16px]">file_download</span>
        <span>Download Pet Listings CSV</span>
      </a>
    </div>
  </div>
</div>
<?php elseif ($metricsTab === 'audit'): ?>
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
<option value="Dog" <?= strcasecmp($filterSpecies, 'Dog') === 0 ? 'selected' : '' ?>>Dogs / Canines</option>
<option value="Cat" <?= strcasecmp($filterSpecies, 'Cat') === 0 ? 'selected' : '' ?>>Cats / Felines</option>
<option value="Rabbit" <?= strcasecmp($filterSpecies, 'Rabbit') === 0 ? 'selected' : '' ?>>Rabbits</option>
<option value="Bird" <?= strcasecmp($filterSpecies, 'Bird') === 0 ? 'selected' : '' ?>>Birds</option>
<option value="Hamster" <?= strcasecmp($filterSpecies, 'Hamster') === 0 ? 'selected' : '' ?>>Hamsters</option>
<option value="Other" <?= strcasecmp($filterSpecies, 'Other') === 0 ? 'selected' : '' ?>>Small Pets / Other</option>
</select>
</div>
<?php if ($canExportReports): ?>
<!-- Export Button (#E05A4F) -->
<a href="?hub=<?= urlencode($filterHub) ?>&amp;species=<?= urlencode($filterSpecies) ?>&amp;export=csv" class="flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#E05A4F] hover:bg-[#C84B41] text-white text-xs font-semibold tracking-wide uppercase transition-colors shadow-xs">
<span class="material-symbols-outlined text-[16px]">file_download</span>
<span>Export CSV / Report</span>
</a>
<?php endif; ?>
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
<span class="font-mono text-xs font-semibold text-[#71717A]"><?= number_format($clearancePct, 1) ?>%</span>
</div>
<div class="mt-1 text-xs text-[#71717A]">
                <?= $totalIntakeCount ?> Listed vs. <span class="font-semibold text-[#1F1F1F]"><?= $adoptedPetsCount ?> Adopted</span>
              </div>
</div>
<div class="mt-3 pt-2 bg-[#F8F8F8] border border-[#EBEBEB] px-2.5 py-1.5 rounded-lg flex items-center justify-between">
<div class="flex items-center gap-1 text-[#4CAF50]">
<span class="material-symbols-outlined text-[14px]">pets</span>
<span class="font-mono text-[11px] font-bold"><?= $availablePetsCount ?> Available</span>
</div>
<span class="text-[10px] text-[#71717A] font-medium">Live Registry</span>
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
<span class="font-mono text-2xl font-bold text-[#1F1F1F] leading-none"><?= number_format($avgTurnaroundDays, 1) ?></span>
<span class="text-xs text-[#71717A] font-semibold">Days</span>
</div>
<div class="mt-1 text-xs text-[#71717A]">
                Target threshold: <span class="font-mono font-medium text-[#1F1F1F]">&lt; 4.0 Days</span>
</div>
</div>
<div class="mt-3 pt-2 bg-[#F8F8F8] border border-[#EBEBEB] px-2.5 py-1.5 rounded-lg flex items-center justify-between">
<span class="font-mono text-[11px] <?= ($avgTurnaroundDays <= 4.0) ? 'text-[#4CAF50]' : 'text-[#E53935]' ?> font-bold"><?= number_format($avgTurnaroundHours, 1) ?>h avg</span>
<span class="text-[10px] text-[#E05A4F] font-bold truncate ml-1"><?= htmlspecialchars($fastestSpeciesLabel) ?></span>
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
<span class="font-mono text-2xl font-bold text-[#1F1F1F] leading-none"><?= number_format($approvalRate, 1) ?>%</span>
<span class="text-xs text-[#4CAF50] font-semibold"><?= $reviewedCount > 0 ? 'Approved' : 'No Decisions' ?></span>
</div>
<div class="mt-1 text-xs text-[#71717A]">
                <?= $approvedCount ?> Approved · <span class="font-mono font-medium text-[#1F1F1F]"><?= $rejectedCount ?></span> Rejected
              </div>
</div>
<div class="mt-3 pt-2 bg-[#F8F8F8] border border-[#EBEBEB] px-2.5 py-1.5 rounded-lg flex items-center justify-between">
<span class="text-[10px] text-[#71717A]">Active Queue: <?= $activeQueueCount ?></span>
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
<span class="font-mono text-2xl font-bold <?= $safetyFlaggedTotal > 0 ? 'text-[#E53935]' : 'text-[#4CAF50]' ?> leading-none"><?= number_format($safetyFlagRate, 1) ?>%</span>
<span class="text-[10px] <?= $safetyFlaggedTotal > 0 ? 'text-[#E53935]' : 'text-[#4CAF50]' ?> font-bold uppercase tracking-wide"><?= $safetyFlaggedTotal > 0 ? 'Flagged' : 'All Clear' ?></span>
</div>
<div class="mt-1 text-xs text-[#71717A]">
                <?= $safetyFlaggedTotal ?> Flagged / <?= $safetyScreenedDenom ?> Screened
              </div>
</div>
<div class="mt-3 pt-2 <?= $safetyFlaggedTotal > 0 ? 'bg-[#FFE5E5] border-[#FFD0D0]' : 'bg-emerald-50 border-emerald-200' ?> px-2.5 py-1.5 rounded-lg flex items-center justify-between border">
<span class="text-[10px] <?= $safetyFlaggedTotal > 0 ? 'text-[#E53935]' : 'text-emerald-700' ?> font-semibold"><?= $flaggedUsersCount ?> Restricted Accounts</span>
<span class="material-symbols-outlined text-[14px] <?= $safetyFlaggedTotal > 0 ? 'text-[#E53935]' : 'text-emerald-700' ?>">verified_user</span>
</div>
</div>
<!-- Card 5: Placement Retention / Completion Rate -->
<div class="flex flex-col justify-between p-4 rounded-xl bg-white border border-[#E5E5E5] shadow-xs">
<div>
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold uppercase tracking-wider text-[#71717A]">Placement Completion</span>
<span class="material-symbols-outlined text-[18px] text-[#4CAF50]">task_alt</span>
</div>
<div class="mt-2.5 flex items-baseline gap-1.5">
<span class="font-mono text-2xl font-bold text-[#1F1F1F] leading-none"><?= number_format($retentionRate, 1) ?>%</span>
<span class="text-xs text-[#4CAF50] font-semibold">Retained</span>
</div>
<div class="mt-1 text-xs text-[#71717A]">
                Withdrawn: <span class="font-mono font-semibold text-[#1F1F1F]"><?= $withdrawnCount ?></span> (<?= number_format($withdrawalRate, 1) ?>%)
              </div>
</div>
<div class="mt-3 pt-2 bg-[#F8F8F8] border border-[#EBEBEB] px-2.5 py-1.5 rounded-lg flex items-center justify-between">
<span class="text-[10px] text-[#4CAF50] font-bold"><?= $finalizedCount ?> Finalized</span>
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
<p class="text-xs text-[#71717A]">Live 10-month database throughput grouped by listing activity &amp; finalized placements.</p>
</div>
<div class="flex items-center gap-4 text-xs">
<div class="flex items-center gap-1.5">
<span class="w-3 h-3 rounded bg-[#515F74]"></span>
<span class="text-[#71717A] font-medium">Intake / Listed</span>
</div>
<div class="flex items-center gap-1.5">
<span class="w-3 h-3 rounded bg-[#E05A4F]"></span>
<span class="text-[#71717A] font-medium">Approved / Adopted</span>
</div>
</div>
</div>
<!-- Chart Bar Visualization (Live DB Series) -->
<div class="bg-[#F8F8F8] border border-[#EBEBEB] p-4 rounded-xl flex flex-col justify-between">
<div class="h-48 w-full flex items-end justify-between gap-2 pt-4 px-2">
<?php foreach ($monthlySeries as $ms):
    $intakePctBar = $ms['intake'] > 0 ? max(8, (int)round(($ms['intake'] / $maxMonthlyBarVal) * 100)) : 2;
    $adoptedPctBar = $ms['adopted'] > 0 ? max(8, (int)round(($ms['adopted'] / $maxMonthlyBarVal) * 100)) : 2;
    $colHighlight = $ms['is_current'] ? 'p-1 rounded-lg bg-[#FFE1DD]' : '';
    $lblHighlight = $ms['is_current'] ? 'text-[#E05A4F] font-bold' : 'text-[#71717A]';
?>
<div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end <?= $colHighlight ?>" title="<?= htmlspecialchars($ms['full_label'] . ': ' . $ms['intake'] . ' intake, ' . $ms['adopted'] . ' adopted') ?>">
<div class="w-full flex items-end justify-center gap-1.5 h-36">
<div class="w-2.5 sm:w-3 bg-[#515F74] rounded-t transition-all <?= $ms['intake'] === 0 ? 'opacity-25' : '' ?>" style="height: <?= $intakePctBar ?>%;"></div>
<div class="w-2.5 sm:w-3 bg-[#E05A4F] rounded-t transition-all <?= $ms['adopted'] === 0 ? 'opacity-25' : '' ?>" style="height: <?= $adoptedPctBar ?>%;"></div>
</div>
<span class="font-mono text-[10px] <?= $lblHighlight ?>"><?= htmlspecialchars($ms['label']) ?></span>
</div>
<?php endforeach; ?>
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
<th class="py-2.5 px-3.5 text-right">Avg Turnaround</th>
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
<td class="py-2.5 px-3.5 text-right font-mono font-semibold text-[#4CAF50]"><?= number_format($rate, 1) ?>%</td>
<td class="py-2.5 px-3.5 text-right font-mono text-[#71717A]"><?= htmlspecialchars($bucket['days']) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>
</div>
<!-- Right Column (5 cols): Turnaround SLA Funnel -->
<?php
$funnelDenom = max(1, array_sum($stageCounts));
$funnelRows = [
    ['1. ID & Screening', $stageCounts['review'], '#515F74', 'Verified via PhilSys National ID & Barangay ID check', $canOpenReview ? "ADOPTION_REVIEW_V1.php?tab=review_applications" : ''],
    ['2. Landlord & Doc Clearance', $stageCounts['docs'], '#515F74', 'Barangay clearance & lease verification queue', $canOpenReview ? "ADOPTION_REVIEW_V1.php?tab=verify_documents" : ''],
    ['3. Meet & Greet Interaction', $stageCounts['interview'], '#E05A4F', 'Scheduled counselor interviews & rubric evaluations', $canOpenMeetGreet ? "Meet_and_Greet_V1.php" : ''],
    ['4. Contract & Director Approval', $stageCounts['decision'], '#E53935', 'Pending contract signatures & handover release', $canOpenContracts ? "Adoption_Contracts.php" : ''],
    ['5. Finalized Placements', $stageCounts['contract'], '#4CAF50', 'Completed adoptions logged to Adoptly PH registry', $canOpenReview ? "ADOPTION_REVIEW_V1.php?tab=record_adoptions" : ''],
];
?>
<div class="xl:col-span-5 flex flex-col justify-between p-6 rounded-xl bg-white border border-[#E5E5E5] shadow-xs space-y-4">
<div>
<div class="flex items-center justify-between border-b border-[#E5E5E5] pb-4">
<div>
<h2 class="text-base font-bold text-[#1F1F1F]">Pipeline Stage Distribution</h2>
<p class="text-xs text-[#71717A]">Live application volume across all 5 verification phases.</p>
</div>
<span class="px-2.5 py-1 rounded-md bg-[#FFE1DD] text-[#E05A4F] font-mono text-xs font-bold">
                  Avg <?= number_format($avgTurnaroundHours, 1) ?>h
                </span>
</div>
<!-- 5 Pipeline Verification Stages -->
<div class="space-y-3 mt-4">
<?php foreach ($funnelRows as [$fLabel, $fCount, $fColor, $fDesc, $fHref]):
    $fPct = (int)round(($fCount / $funnelDenom) * 100);
?>
<div <?= $fHref !== '' ? 'onclick="window.location.href=\'' . htmlspecialchars($fHref, ENT_QUOTES, 'UTF-8') . '\'"' : '' ?> class="p-3 rounded-lg bg-[#F8F8F8] border border-[#EBEBEB] space-y-1.5 <?= $fHref !== '' ? 'cursor-pointer hover:bg-slate-100 hover:border-slate-300 transition-colors' : '' ?>">
<div class="flex items-center justify-between text-xs">
<span class="font-semibold text-[#1F1F1F]"><?= htmlspecialchars($fLabel) ?></span>
<span class="font-mono font-bold text-[#1F1F1F]"><?= (int)$fCount ?> app<?= $fCount === 1 ? '' : 's' ?> (<?= $fPct ?>%)</span>
</div>
<div class="w-full h-1.5 rounded-full bg-[#E5E5E5] overflow-hidden">
<div class="h-full rounded-full" style="width: <?= $fPct ?>%; background-color: <?= htmlspecialchars($fColor) ?>;"></div>
</div>
<span class="text-[11px] text-[#71717A] block"><?= htmlspecialchars($fDesc) ?></span>
</div>
<?php endforeach; ?>
</div>
</div>
<!-- Dynamic Bottleneck Alert Banner -->
<?php if ($bottleneckCount > 0): ?>
<div <?= $canOpenUsers ? 'onclick="window.location.href=\'Adopters_and_User_Management_V1.php\'"' : '' ?> class="p-3 rounded-lg bg-[#FFE5E5] border border-[#FFD0D0] flex items-start gap-2.5 <?= $canOpenUsers ? 'cursor-pointer hover:bg-red-100/60 transition-colors' : '' ?>">
<span class="material-symbols-outlined text-[20px] text-[#E53935] shrink-0 mt-0.5">warning</span>
<div class="flex flex-col">
<span class="text-xs font-bold text-[#E53935]">Active Queue Concentration: <?= htmlspecialchars($bottleneckName) ?></span>
<span class="text-[11px] text-[#71717A] mt-0.5">
                  <?= $bottleneckCount ?> active application<?= $bottleneckCount === 1 ? '' : 's' ?> currently waiting in this stage across <?= htmlspecialchars($activeHubLabel) ?>.
                </span>
</div>
</div>
<?php else: ?>
<div class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 flex items-start gap-2.5">
<span class="material-symbols-outlined text-[20px] text-emerald-600 shrink-0 mt-0.5">check_circle</span>
<div class="flex flex-col">
<span class="text-xs font-bold text-emerald-800">Pipeline Queues Clear</span>
<span class="text-[11px] text-emerald-700 mt-0.5">No pending stage bottlenecks detected for <?= htmlspecialchars($activeHubLabel) ?>.</span>
</div>
</div>
<?php endif; ?>
</div>
</div>
<!-- Secondary Analytics Row: Rejection Root Cause Analysis -->
<div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
<div class="xl:col-span-12 flex flex-col p-6 rounded-xl bg-white border border-[#E5E5E5] shadow-xs space-y-4">
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-[#E5E5E5] pb-4">
<div>
<h2 class="text-base font-bold text-[#1F1F1F]">Rejection Root Cause Analysis</h2>
<p class="text-xs text-[#71717A]">Live categorization of <?= $rejectedCount ?> denied application<?= $rejectedCount === 1 ? '' : 's' ?> from screening feedback records.</p>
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
<span class="font-mono text-[#1F1F1F]"><?= $rejectedCount > 0 ? '100% Categorized' : 'No Denials Recorded' ?></span>
</div>
<!-- 4-segment progress bar -->
<div class="w-full h-4 rounded-md overflow-hidden flex shadow-2xs bg-[#EAEAEA]">
<?php if ($rejectedCount > 0): foreach ($rejectionBuckets as $rb):
    $rbPct = round(($rb['count'] / $rejectedCount) * 100, 1);
    if ($rb['count'] <= 0) continue;
?>
<div class="h-full" style="width: <?= $rbPct ?>%; background-color: <?= htmlspecialchars($rb['color']) ?>;" title="<?= htmlspecialchars($rb['label'] . ' (' . $rbPct . '%)') ?>"></div>
<?php endforeach; endif; ?>
</div>
<!-- Legend Cards -->
<div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-1">
<?php foreach ($rejectionBuckets as $rb):
    $rbPct = $rejectedCount > 0 ? round(($rb['count'] / $rejectedCount) * 100, 1) : 0.0;
?>
<div class="p-2.5 rounded-lg <?= $rb['is_danger'] ? 'bg-[#FFE5E5] border border-[#FFD0D0]' : 'bg-[#F8F8F8] border border-[#EBEBEB]' ?>">
<div class="flex items-center gap-1.5 mb-1">
<span class="w-2.5 h-2.5 rounded-full" style="background-color: <?= htmlspecialchars($rb['color']) ?>;"></span>
<span class="text-[11px] font-semibold <?= $rb['is_danger'] ? 'text-[#E53935]' : 'text-[#1F1F1F]' ?>"><?= htmlspecialchars($rb['label']) ?></span>
</div>
<span class="font-mono text-sm font-bold <?= $rb['is_danger'] ? 'text-[#E53935]' : 'text-[#1F1F1F]' ?>"><?= number_format($rbPct, 1) ?>%</span>
<span class="text-[10px] text-[#71717A] block"><?= (int)$rb['count'] ?> application<?= $rb['count'] === 1 ? '' : 's' ?></span>
</div>
<?php endforeach; ?>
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
<span class="text-[#555555]">Fraud / Blacklisted &amp; Identity Mismatch</span>
<span class="font-mono font-bold text-[#1F1F1F]"><?= (int)$interceptFraudCount ?> case<?= $interceptFraudCount === 1 ? '' : 's' ?></span>
</div>
<div class="py-2 flex items-center justify-between">
<span class="text-[#555555]">Animal Welfare &amp; Safety Citations</span>
<span class="font-mono font-bold <?= $interceptWelfareCount > 0 ? 'text-[#E53935]' : 'text-[#1F1F1F]' ?>"><?= (int)$interceptWelfareCount ?> case<?= $interceptWelfareCount === 1 ? '' : 's' ?></span>
</div>
<div class="py-2 flex items-center justify-between">
<span class="text-[#555555]">Hazardous Enclosure / Housing Flag</span>
<span class="font-mono font-bold text-[#1F1F1F]"><?= (int)$interceptHazardCount ?> case<?= $interceptHazardCount === 1 ? '' : 's' ?></span>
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
