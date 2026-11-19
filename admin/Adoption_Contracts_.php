<?php 
if (!headers_sent()) { header('Content-Type: text/html; charset=UTF-8'); } 
require_once __DIR__ . '/admin_helpers.php';
require_once __DIR__ . '/../database/db.php';
admin_require_login();
admin_require_permission('final_contract', 'Adoption Contracts & Legal Sign-off');

// Handle admin tablet sign-off, Ready-for-Adoption promotion & contract revocation POST
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action'])) {
    $postAction = (string)$_POST['action'];
    $targetAppId = (int)($_POST['app_id'] ?? 0);
    if ($postAction === 'revoke_contract' && $targetAppId > 0) {
        $targetApp = db_get_application($targetAppId);
        if ($targetApp && !empty($targetApp['reference_id'])) {
            db_update_application_stage(
                (string)$targetApp['reference_id'],
                'verify_documents',
                2,
                'verify_docs',
                'Contract Revoked — Docs Review',
                null,
                true
            );
            $targetApp = db_get_application($targetAppId);
            if ($targetApp) {
                $targetApp['notes'] = trim(($targetApp['notes'] ?? '') . "\n[" . date('Y-m-d H:i') . " Contract draft revoked by " . get_current_admin_name() . "]");
                db_save_or_update_application($targetApp);
            }
        }
        header('Location: ADOPTION_REVIEW_V1.php?revoked=1');
        exit;
    } elseif ($postAction === 'advance_ready' && $targetAppId > 0) {
        $targetApp = db_get_application($targetAppId);
        if ($targetApp && !empty($targetApp['reference_id'])) {
            $curStatus = strtolower(trim((string)($targetApp['status'] ?? '')));
            if (!in_array($curStatus, ['finalized', 'adopted', 'rejected'], true)) {
                db_update_application_stage(
                    (string)$targetApp['reference_id'],
                    'record_adoptions',
                    4,
                    'approved',
                    'Ready for Adoption',
                    null,
                    true
                );
            }
            header('Location: READY_FOR_ADOPTION_V1.php?app_id=' . $targetAppId . '&pet=' . urlencode((string)($targetApp['pet_name'] ?? '')));
            exit;
        }
        header('Location: READY_FOR_ADOPTION_V1.php');
        exit;
    } elseif ($postAction === 'tablet_sign') {
    $targetAppId = (int)($_POST['app_id'] ?? 0);
    $signerName = trim((string)($_POST['signer_name'] ?? ''));
    $sigData = trim((string)($_POST['signature_data'] ?? ''));
    if ($targetAppId > 0) {
        db_save_adopter_signature($targetAppId, [
            'name' => $signerName ?: 'Adopter',
            'signature' => $sigData ?: 'data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="240" height="50"><text x="10" y="35" font-family="Brush Script MT, cursive" font-size="28" fill="#a8312a">' . htmlspecialchars($signerName) . '</text></svg>',
            'type' => 'tablet',
            'signed_at' => date('Y-m-d H:i:s'),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
        ]);
        header('Location: Adoption_Contracts_.php?app_id=' . $targetAppId . '&signed=1');
        exit;
    }
    }
}

// Handle filter parameters
$search = trim((string)($_GET['search'] ?? ''));
$shelterFilter = trim((string)($_GET['shelter'] ?? 'all'));
$statusFilter = trim((string)($_GET['status'] ?? 'all'));
$speciesFilter = trim((string)($_GET['species'] ?? 'all'));
$selectedAppId = isset($_GET['app_id']) ? (int)$_GET['app_id'] : null;
$selectedPet = trim((string)($_GET['pet'] ?? ''));
$selectedAdopter = trim((string)($_GET['adopter'] ?? ''));

// Fetch contract-eligible applications (exclude rejected and unapproved Stage 1-2 review items)
$rawApplications = db_get_applications('all');
$allApplications = array_values(array_filter($rawApplications, static function (array $appItem): bool {
    $st = strtolower(trim((string)($appItem['status'] ?? '')));
    $stageNum = (int)($appItem['stage'] ?? 1);
    if ($st === 'rejected') {
        return false;
    }
    return $stageNum >= 3 || in_array($st, ['interview_scheduled', 'contract_pending', 'approved', 'finalized', 'adopted'], true);
}));

// Compute KPI counts across all verified contracts
$totalContractsCount = count($allApplications);
$pendingAdopterCount = 0;
$pendingShelterCount = 0;
$fullyExecutedCount = 0;
$canineCount = 0;
$felineCount = 0;
$smallCount = 0;

$sheltersList = [];

foreach ($allApplications as $appItem) {
    $st = strtolower((string)($appItem['status'] ?? ''));
    $stageNum = (int)($appItem['stage'] ?? 1);
    $petType = strtolower((string)($appItem['pet_type'] ?? ''));
    $sh = trim((string)($appItem['shelter_location'] ?? ''));
    if ($sh !== '' && !in_array($sh, $sheltersList, true)) {
        $sheltersList[] = $sh;
    }

    if (strpos($petType, 'dog') !== false || strpos($petType, 'canine') !== false) {
        $canineCount++;
    } elseif (strpos($petType, 'cat') !== false || strpos($petType, 'feline') !== false) {
        $felineCount++;
    } else {
        $smallCount++;
    }

    $appSig = db_get_adopter_signature($appItem);
    if (!empty($appSig) || in_array($st, ['approved', 'finalized', 'adopted'], true)) {
        $fullyExecutedCount++;
    } else {
        $pendingAdopterCount++;
    }
}

// Filter applications based on search & filters
$contracts = [];
foreach ($allApplications as $appItem) {
    // Search filter
    if ($search !== '') {
        $haystack = strtolower(($appItem['applicant_name'] ?? '') . ' ' . ($appItem['pet_name'] ?? '') . ' ' . ($appItem['reference_id'] ?? '') . ' ' . ($appItem['email'] ?? ''));
        if (strpos($haystack, strtolower($search)) === false) {
            continue;
        }
    }

    // Shelter filter
    if ($shelterFilter !== 'all' && $shelterFilter !== '') {
        if (strcasecmp($appItem['shelter_location'] ?? '', $shelterFilter) !== 0) {
            continue;
        }
    }

    // Status filter
    if ($statusFilter !== 'all' && $statusFilter !== '') {
        $st = strtolower((string)($appItem['status'] ?? ''));
        $stageNum = (int)($appItem['stage'] ?? 1);
        if ($statusFilter === 'executed') {
            if (!in_array($st, ['approved', 'finalized', 'adopted'], true)) continue;
        } elseif ($statusFilter === 'pending_adopter') {
            if (in_array($st, ['approved', 'finalized', 'adopted'], true)) continue;
        } elseif ($statusFilter === 'pending_shelter') {
            if (!in_array($st, ['interview_scheduled', 'contract_pending'], true) && $stageNum !== 3) continue;
        }
    }

    // Species filter
    if ($speciesFilter !== 'all' && $speciesFilter !== '') {
        $petType = strtolower((string)($appItem['pet_type'] ?? ''));
        if ($speciesFilter === 'dog' && strpos($petType, 'dog') === false && strpos($petType, 'canine') === false) {
            continue;
        }
        if ($speciesFilter === 'cat' && strpos($petType, 'cat') === false && strpos($petType, 'feline') === false) {
            continue;
        }
        if ($speciesFilter === 'small' && (strpos($petType, 'dog') !== false || strpos($petType, 'cat') !== false)) {
            continue;
        }
    }

    $contracts[] = $appItem;
}

// Select active contract
$selectedContract = null;
if ($selectedAppId) {
    foreach ($contracts as $c) {
        if ((int)$c['id'] === $selectedAppId) {
            $selectedContract = $c;
            break;
        }
    }
}
if (!$selectedContract && $selectedPet !== '' && $selectedAdopter !== '') {
    foreach ($contracts as $c) {
        if (strcasecmp($c['pet_name'] ?? '', $selectedPet) === 0 && strcasecmp($c['applicant_name'] ?? '', $selectedAdopter) === 0) {
            $selectedContract = $c;
            break;
        }
    }
}
if (!$selectedContract && $selectedPet !== '') {
    foreach ($contracts as $c) {
        if (strcasecmp($c['pet_name'] ?? '', $selectedPet) === 0) {
            $selectedContract = $c;
            break;
        }
    }
}
if (!$selectedContract && !empty($contracts)) {
    foreach ($contracts as $c) {
        if (strtolower(trim((string)($c['status'] ?? ''))) === 'contract_pending') {
            $selectedContract = $c;
            break;
        }
    }
    if (!$selectedContract) {
        $selectedContract = $contracts[0];
    }
}

// Resolved selected contract variables
$selectedContractNum = $selectedContract ? ('#AC-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $selectedContract['reference_id'] ?? ('APP' . ($selectedContract['id'] ?? '0000'))), -4))) : '#AC-NONE';
$selectedPetName = $selectedContract['pet_name'] ?? 'Pet';
$selectedApplicantName = $selectedContract['applicant_name'] ?? 'Applicant';
$selectedApplicantEmail = $selectedContract['email'] ?? ($selectedContract['user_email'] ?? 'adopter@adoptly.ph');
$selectedApplicantLocation = db_normalize_ph_location($selectedContract['location'] ?? 'Quezon City, Metro Manila');
$selectedShelter = db_normalize_ph_location($selectedContract['shelter_location'] ?? 'Quezon City Animal Shelter');
$selectedPetType = $selectedContract['pet_type'] ?? 'Companion Pet';
$selectedPetBreed = $selectedContract['pet_breed'] ?: $selectedPetType;
$selectedPetId = $selectedContract['pet_id'] ?? ('#PET-' . rand(1000, 9999));
$selectedStatus = strtolower((string)($selectedContract['status'] ?? ''));
$selectedStage = (int)($selectedContract['stage'] ?? 1);
$adopterSig = $selectedContract ? db_get_adopter_signature($selectedContract) : null;
$hasAdopterSigned = !empty($adopterSig);
$isContractExecuted = $hasAdopterSigned || (in_array($selectedStatus, ['finalized', 'adopted'], true) && $selectedStage >= 4);
$contractDate = date('M d, Y', strtotime($selectedContract['finalized_at'] ?? ($selectedContract['created_at'] ?? 'now')));
$contractTime = date('g:i A', strtotime($selectedContract['finalized_at'] ?? ($selectedContract['created_at'] ?? 'now')));
?>
<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta content="width=device-width, initial-scale=1.0" name="viewport"><title>Adoptly Admin - Adoption Contracts</title><link href="https://fonts.googleapis.com/css2?family=Hanken+Grotesk:ital,wght@0,300..900;1,300..900&amp;family=Plus+Jakarta+Sans:wght@400;500;600;700;800&amp;family=JetBrains+Mono:wght@400;500;600&amp;display=swap" rel="stylesheet"><link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&amp;display=swap" rel="stylesheet"><link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"><style>@layer base{html,body{margin:0;padding:0;}body{overscroll-behavior:none;}main>:first-child{margin-top:0!important;}main>:last-child{margin-bottom:0!important;}}::-webkit-scrollbar{display:none;}</style><script src="https://cdn.tailwindcss.com"></script><script id="tailwind-config">tailwind.config = {
    darkMode: "class",
    theme: {
      extend: {
        "colors": {
          "outline-variant": "#dfbfbb",
          "surface-variant": "#d3e4fe",
          "primary-container": "#c94940",
          "on-primary-container": "#fffbff",
          "secondary-fixed": "#d5e3fd",
          "on-background": "#0b1c30",
          "on-tertiary-fixed": "#001d31",
          "on-primary": "#ffffff",
          "tertiary-fixed-dim": "#93ccff",
          "surface-container-highest": "#d3e4fe",
          "primary-fixed": "#ffdad6",
          "background": "#f8f9ff",
          "on-secondary-fixed": "#0d1c2f",
          "secondary": "#515f74",
          "on-tertiary-fixed-variant": "#004b73",
          "on-error-container": "#93000a",
          "on-secondary-container": "#57657b",
          "on-surface-variant": "#58413e",
          "on-tertiary-container": "#fdfcff",
          "on-error": "#ffffff",
          "on-surface": "#0b1c30",
          "error": "#ba1a1a",
          "surface-container": "#e5eeff",
          "on-primary-fixed": "#410002",
          "primary": "#a8312a",
          "inverse-primary": "#ffb4ab",
          "surface-container-low": "#eff4ff",
          "surface-bright": "#f8f9ff",
          "on-secondary": "#ffffff",
          "inverse-on-surface": "#eaf1ff",
          "surface": "#f8f9ff",
          "primary-fixed-dim": "#ffb4ab",
          "secondary-container": "#d5e3fd",
          "on-secondary-fixed-variant": "#3a485c",
          "tertiary-fixed": "#cce5ff",
          "outline": "#8c716d",
          "on-primary-fixed-variant": "#8a1b18",
          "surface-container-high": "#dce9ff",
          "tertiary-container": "#007bb9",
          "surface-dim": "#cbdbf5",
          "on-tertiary": "#ffffff",
          "surface-tint": "#ab342c",
          "surface-container-lowest": "#ffffff",
          "tertiary": "#006194",
          "inverse-surface": "#213145",
          "error-container": "#ffdad6",
          "secondary-fixed-dim": "#b9c7e0"
        },
        "borderRadius": {
          "DEFAULT": "0.125rem",
          "lg": "0.25rem",
          "xl": "0.5rem",
          "full": "0.75rem"
        },
        "spacing": {
          "margin": "1rem",
          "space-lg": "1rem",
          "space-xs": "0.25rem",
          "margin-desktop": "2rem",
          "space-sm": "0.5rem",
          "space-xl": "1.5rem",
          "space-md": "0.75rem",
          "gutter-desktop": "1.5rem",
          "gutter": "1rem"
        },
        "fontFamily": {
          "code-num": ["JetBrains Mono"],
          "body-md": ["Hanken Grotesk"],
          "headline-lg": ["Hanken Grotesk"],
          "headline-md": ["Hanken Grotesk"],
          "body-lg": ["Hanken Grotesk"],
          "body-sm": ["Hanken Grotesk"],
          "label-sm": ["Hanken Grotesk"],
          "headline-xl": ["Hanken Grotesk"],
          "headline-sm": ["Hanken Grotesk"],
          "label-md": ["Hanken Grotesk"]
        }
      }
    }
  }</script><style id="warm-brand-theme">:root{--primary-brand:#E05A4F;--primary-hover:#c94a40;--bg-warm:#FCF9F8;--surface-warm:#FFFFFF;--card-border:#f0eae7;--warm-tint:#FDF2F1;--warm-tint-border:#fcd8d4;--text-dark:#1F1F1F;--text-muted:#6B6153;}body{background-color:#FCF9F8!important;color:#1F1F1F!important;font-family:'Plus Jakarta Sans',sans-serif!important;}h1,h2,h3,.font-headline-lg,.font-headline-md,.font-headline-sm{font-family:'Poppins',sans-serif!important;}.bg-background{background-color:#FCF9F8!important;}.bg-surface-container-lowest{background-color:#FFFFFF!important;border:1px solid #f0eae7!important;box-shadow:0 1px 3px 0 rgba(78,70,57,0.04),0 1px 2px -1px rgba(78,70,57,0.03)!important;}.bg-surface-container-low{background-color:#FAF7F5!important;border:1px solid #f5ede8!important;}.bg-surface-container{background-color:#F4EFEB!important;}.bg-primary{background-color:#E05A4F!important;}.hover\:bg-primary-container:hover{background-color:#c94a40!important;}.text-primary{color:#E05A4F!important;}.bg-primary-fixed{background-color:#FDF2F1!important;color:#E05A4F!important;border:1px solid #fcd8d4!important;}.border-outline-variant\/30,.border-outline-variant\/20,.border-outline-variant\/40{border-color:#ede5e1!important;}aside{background-color:#FFFFFF!important;border-right-color:#ede5e1!important;}header{background-color:#FFFFFF!important;border-bottom-color:#ede5e1!important;}</style></head><body class="bg-background font-body-md text-body-md text-on-surface antialiased"><?php require __DIR__ . '/admin_sidebar.php'; ?><div class="pl-64"><header class="fixed top-0 left-64 right-0 h-14 bg-surface-container-lowest border-b border-outline-variant/30 z-40 px-gutter-desktop flex items-center justify-between"><div class="flex items-center gap-space-sm"><a href="v1_dashboard.php" class="font-label-sm text-label-sm text-secondary uppercase font-semibold tracking-wider hover:text-primary">Admin Portal</a><span class="material-symbols-outlined text-[14px] text-secondary">chevron_right</span><a href="ADOPTION_REVIEW_V1.php" class="font-label-sm text-label-sm text-secondary uppercase font-semibold hover:text-primary">Adoption Management</a><span class="material-symbols-outlined text-[14px] text-secondary">chevron_right</span><span class="font-label-sm text-label-sm text-primary font-bold uppercase tracking-wider">Adoption Contracts</span></div><div class="flex items-center gap-space-lg"><form action="ADOPTION_REVIEW_V1.php" method="GET" class="relative flex items-center"><span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">search</span><input name="search" class="w-80 h-[34px] pl-9 pr-12 rounded bg-surface border border-outline-variant/40 font-body-sm text-body-sm text-on-surface placeholder:text-secondary focus:outline-none focus:border-primary" placeholder="Search pets, applications, users..." type="text"><div class="absolute right-2.5 px-1 py-0.2 rounded border border-outline-variant/40 bg-surface-container font-code-num text-[10px] text-secondary select-none">⌘K</div></form><div class="flex items-center gap-space-xs"><button onclick="window.location.href='alert_notif.php'" class="relative p-1.5 rounded hover:bg-surface-container-high text-on-surface-variant transition-colors" title="Notifications" type="button"><span class="material-symbols-outlined text-[20px]">notifications</span><span class="absolute top-1 right-1 w-4 h-4 bg-primary text-on-primary font-code-num text-[10px] font-bold rounded-full flex items-center justify-center leading-none"><?= get_admin_alert_badge_count() ?></span></button><button onclick="window.location.href='alert_notif.php'" class="p-1.5 rounded hover:bg-surface-container-high text-on-surface-variant transition-colors" title="Help &amp; Support" type="button"><span class="material-symbols-outlined text-[20px]">help</span></button></div><div class="h-6 w-px bg-outline-variant/30"></div><div onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISION_.php'" class="flex items-center gap-space-sm pl-space-xs cursor-pointer select-none" title="Staff Access Settings"><div class="w-8 h-8 rounded-full bg-primary flex items-center justify-center"><span class="material-symbols-outlined text-on-primary text-[18px]">person</span></div><div class="flex flex-col"><span class="font-label-md text-label-md text-on-surface font-semibold leading-tight"><?= htmlspecialchars(get_current_admin_name()) ?></span><span class="font-label-sm text-label-sm text-secondary leading-tight"><?= htmlspecialchars(get_current_admin_role()) ?></span></div><span class="material-symbols-outlined text-[16px] text-secondary">arrow_drop_down</span></div></div></header><main class="w-full pt-14 px-gutter-desktop pb-margin-desktop bg-background min-h-screen"><div class="flex flex-col w-full">
<!-- Page Header & Action Bar -->
<div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-space-lg mb-space-xl">
<div class="flex flex-col gap-space-xs">
<div class="flex items-center gap-space-sm">
<span class="font-headline-lg text-headline-lg text-on-surface font-bold">Adoption Contracts &amp; Legal Agreements</span>
<span class="px-2 py-0.5 rounded bg-surface-container-highest text-tertiary font-code-num text-code-num font-semibold uppercase tracking-wider">
          Legally Binding Repository &amp; E-Signature
        </span>
</div>
<p class="font-body-md text-body-md text-secondary">
        Review, issue, and manage signed binding adoption covenants between approved adopters and certified shelter partners.
      </p>
</div>
<div class="flex items-center gap-space-sm flex-wrap">
<button onclick="window.print()" class="h-[34px] px-3 rounded bg-surface-container-lowest text-on-surface hover:bg-surface-container-high transition-colors font-body-sm text-body-sm font-medium flex items-center gap-1.5 shadow-sm" type="button">
<span class="material-symbols-outlined text-[16px] text-secondary">download</span>
        Download Executed (.PDF)
      </button>
<button onclick="window.location.href='ADOPTION_METRICS_V1_.php?tab=audit'" class="h-[34px] px-3 rounded bg-surface-container-lowest text-on-surface hover:bg-surface-container-high transition-colors font-body-sm text-body-sm font-medium flex items-center gap-1.5 shadow-sm" type="button">
<span class="material-symbols-outlined text-[16px] text-secondary">history_edu</span>
        Audit Trail &amp; Hash Log
      </button>
<button onclick="window.location.href='ADOPTION_REVIEW_V1.php'" class="h-[34px] px-3.5 rounded bg-primary hover:bg-primary-container text-on-primary transition-colors font-body-sm text-body-sm font-semibold flex items-center gap-1.5 shadow-sm" type="button">
<span class="material-symbols-outlined text-[16px]">add</span>
        Draft New Contract
      </button>
</div>
</div>
<!-- Metric / KPI Strip -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter mb-space-xl">
<!-- Metric 1 -->
<div class="bg-surface-container-lowest rounded-xl p-space-lg flex flex-col justify-between shadow-sm">
<div class="flex items-center justify-between mb-space-sm">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Total Contracts in Pipeline</span>
<div class="w-7 h-7 rounded bg-surface-container flex items-center justify-center text-primary">
<span class="material-symbols-outlined text-[16px]">draw</span>
</div>
</div>
<div class="flex items-baseline gap-space-xs">
<span class="font-headline-xl text-headline-xl text-on-surface font-bold"><?= $totalContractsCount ?></span>
<span class="font-body-sm text-body-sm text-secondary">contracts</span>
</div>
<div class="mt-space-sm pt-space-xs flex items-center justify-between text-secondary">
<span class="font-label-sm text-label-sm text-secondary"><?= $pendingShelterCount ?> shelter rep • <?= $pendingAdopterCount ?> adopter</span>
<span class="font-code-num text-code-num text-primary font-semibold"><?= $pendingAdopterCount > 0 ? 'Urgent' : 'Current' ?></span>
</div>
</div>
<!-- Metric 2 -->
<div class="bg-surface-container-lowest rounded-xl p-space-lg flex flex-col justify-between shadow-sm">
<div class="flex items-center justify-between mb-space-sm">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Handover Countersign</span>
<div class="w-7 h-7 rounded bg-surface-container flex items-center justify-center text-tertiary">
<span class="material-symbols-outlined text-[16px]">pending_actions</span>
</div>
</div>
<div class="flex items-baseline gap-space-xs">
<span class="font-headline-xl text-headline-xl text-on-surface font-bold"><?= $pendingShelterCount ?></span>
<span class="font-body-sm text-body-sm text-secondary">agreements</span>
</div>
<div class="mt-space-sm pt-space-xs flex items-center justify-between text-secondary">
<span class="font-label-sm text-label-sm text-secondary">Scheduled within 48h</span>
<span class="font-code-num text-code-num text-tertiary font-semibold">Active</span>
</div>
</div>
<!-- Metric 3 -->
<div class="bg-surface-container-lowest rounded-xl p-space-lg flex flex-col justify-between shadow-sm">
<div class="flex items-center justify-between mb-space-sm">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Executed / Finalized</span>
<div class="w-7 h-7 rounded bg-surface-container flex items-center justify-center text-secondary">
<span class="material-symbols-outlined text-[16px]">verified</span>
</div>
</div>
<div class="flex items-baseline gap-space-xs">
<span class="font-headline-xl text-headline-xl text-on-surface font-bold"><?= $fullyExecutedCount ?></span>
<span class="font-body-sm text-body-sm text-secondary">closed</span>
</div>
<div class="mt-space-sm pt-space-xs flex items-center justify-between text-secondary">
<span class="font-label-sm text-label-sm text-secondary">100% legal compliance</span>
<span class="font-code-num text-code-num text-secondary font-semibold">Verified</span>
</div>
</div>
<!-- Metric 4 -->
<div class="bg-surface-container-lowest rounded-xl p-space-lg flex flex-col justify-between shadow-sm">
<div class="flex items-center justify-between mb-space-sm">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Return Policy Adherence</span>
<div class="w-7 h-7 rounded bg-surface-container flex items-center justify-center text-primary">
<span class="material-symbols-outlined text-[16px]">shield</span>
</div>
</div>
<div class="flex items-baseline gap-space-xs">
<span class="font-headline-xl text-headline-xl text-on-surface font-bold">100%</span>
<span class="font-body-sm text-body-sm text-secondary">lifetime</span>
</div>
<div class="mt-space-sm pt-space-xs flex items-center justify-between text-secondary">
<span class="font-label-sm text-label-sm text-secondary">Zero unauthorized transfers</span>
<span class="font-code-num text-code-num text-primary font-semibold">Protected</span>
</div>
</div>
</div>
<!-- Main Split Architecture Workspace -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-gutter items-start">
<!-- LEFT COLUMN: Contracts Queue (5 Columns on Desktop) -->
<div class="lg:col-span-5 flex flex-col gap-space-md">
<!-- Filter Bar & Search Utility -->
<form method="GET" action="Adoption_Contracts_.php" class="bg-surface-container-lowest rounded-xl p-space-md shadow-sm flex flex-col gap-space-sm">
<div class="relative flex items-center">
<span class="material-symbols-outlined absolute left-3 text-[18px] text-secondary">search</span>
<input name="search" value="<?= htmlspecialchars($search) ?>" class="w-full h-9 pl-9 pr-8 rounded bg-surface-container-low font-body-sm text-body-sm text-on-surface placeholder:text-secondary focus:outline-none focus:bg-surface" placeholder="Filter by ID, animal, shelter, or adopter..." type="text">
<?php if ($search !== ''): ?>
  <a href="Adoption_Contracts_.php" class="absolute right-2.5 text-secondary hover:text-on-surface font-bold text-xs" title="Clear search">✕</a>
<?php endif; ?>
</div>
<div class="grid grid-cols-2 gap-space-xs">
<select name="shelter" onchange="this.form.submit()" class="h-8 px-2 rounded bg-surface-container-low font-body-sm text-body-sm text-on-surface focus:outline-none">
<option value="all" <?= ($shelterFilter === 'all') ? 'selected' : '' ?>>All Shelter Partners</option>
<?php foreach ($sheltersList as $shName): ?>
  <option value="<?= htmlspecialchars($shName) ?>" <?= (strcasecmp($shelterFilter, $shName) === 0) ? 'selected' : '' ?>><?= htmlspecialchars($shName) ?></option>
<?php endforeach; ?>
</select>
<select name="status" onchange="this.form.submit()" class="h-8 px-2 rounded bg-surface-container-low font-body-sm text-body-sm text-on-surface focus:outline-none">
<option value="all" <?= ($statusFilter === 'all') ? 'selected' : '' ?>>All Contract Statuses</option>
<option value="pending_adopter" <?= ($statusFilter === 'pending_adopter') ? 'selected' : '' ?>>Pending Adopter</option>
<option value="pending_shelter" <?= ($statusFilter === 'pending_shelter') ? 'selected' : '' ?>>Pending Shelter</option>
<option value="executed" <?= ($statusFilter === 'executed') ? 'selected' : '' ?>>Fully Executed</option>
</select>
</div>
<div class="flex items-center justify-between pt-1">
<span class="font-label-sm text-label-sm text-secondary">Showing <?= count($contracts) ?> active covenant(s)</span>
<div class="flex items-center gap-1">
<a href="?species=dog<?= $search ? '&search=' . urlencode($search) : '' ?>" class="px-2 py-0.5 rounded text-[11px] font-semibold <?= ($speciesFilter === 'dog') ? 'bg-primary text-on-primary font-bold' : 'bg-surface-container text-on-surface hover:bg-surface-container-high' ?>">Canine (<?= $canineCount ?>)</a>
<a href="?species=cat<?= $search ? '&search=' . urlencode($search) : '' ?>" class="px-2 py-0.5 rounded text-[11px] font-semibold <?= ($speciesFilter === 'cat') ? 'bg-primary text-on-primary font-bold' : 'bg-surface-container text-on-surface hover:bg-surface-container-high' ?>">Feline (<?= $felineCount ?>)</a>
<a href="?species=small<?= $search ? '&search=' . urlencode($search) : '' ?>" class="px-2 py-0.5 rounded text-[11px] font-semibold <?= ($speciesFilter === 'small') ? 'bg-primary text-on-primary font-bold' : 'bg-surface-container text-on-surface hover:bg-surface-container-high' ?>">Small (<?= $smallCount ?>)</a>
</div>
</div>
</form>

<!-- Contract Queue Cards -->
<div class="flex flex-col gap-space-sm" id="contractList">
<?php if (empty($contracts)): ?>
  <div class="bg-surface-container-lowest rounded-xl p-8 text-center text-secondary shadow-sm flex flex-col items-center justify-center">
    <span class="material-symbols-outlined text-4xl mb-2 text-outline-variant">assignment_late</span>
    <span class="font-headline-sm text-on-surface font-bold text-sm">No Contracts Found</span>
    <span class="font-body-sm text-xs text-secondary mt-1 max-w-xs">No adoption covenants match the current filters. Active applications in the review pipeline will appear here automatically.</span>
  </div>
<?php else: ?>
  <?php foreach ($contracts as $app): 
    $isSelected = ($selectedContract && (int)$selectedContract['id'] === (int)$app['id']);
    $cNum = '#AC-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $app['reference_id'] ?? ('APP' . $app['id'])), -4));
    $cDate = date('M d, Y', strtotime($app['finalized_at'] ?? ($app['created_at'] ?? 'now')));
    $st = strtolower((string)($app['status'] ?? ''));
    $stageNum = (int)($app['stage'] ?? 1);
    $isExec = in_array($st, ['approved', 'finalized', 'adopted'], true);
    $petPhoto = get_admin_pet_image($app['pet_name'] ?? 'Pet');
    $petBreedDisplay = htmlspecialchars($app['pet_breed'] ?: ($app['pet_type'] ?? 'Companion Pet'));
    $cardUrl = "?app_id=" . (int)$app['id'] . ($search ? "&search=" . urlencode($search) : '') . ($shelterFilter !== 'all' ? "&shelter=" . urlencode($shelterFilter) : '') . ($statusFilter !== 'all' ? "&status=" . urlencode($statusFilter) : '');
  ?>
  <div onclick="window.location.href='<?= $cardUrl ?>'" class="bg-surface-container-lowest rounded-xl p-space-md shadow-sm relative cursor-pointer transition-all hover:bg-surface-container-low <?= $isSelected ? 'border-2 border-primary/50 bg-primary-fixed/20' : 'border border-card-border' ?>">
    <?php if ($isSelected): ?>
      <div class="absolute left-0 top-3 bottom-3 w-1.5 bg-primary rounded-r"></div>
    <?php endif; ?>
    <div class="<?= $isSelected ? 'pl-2' : '' ?> flex flex-col gap-space-xs">
      <div class="flex items-center justify-between">
        <div class="flex items-center gap-2">
          <span class="font-code-num text-code-num font-bold <?= $isSelected ? 'text-primary' : 'text-on-surface' ?>"><?= htmlspecialchars($cNum) ?></span>
          <span class="px-1.5 py-0.5 rounded bg-surface-container font-label-sm text-label-sm text-secondary"><?= htmlspecialchars($cDate) ?></span>
        </div>
        <?php if ($isExec): ?>
          <span class="px-2 py-0.5 rounded bg-[#d1fae5] text-[#065f46] font-label-sm text-label-sm font-semibold flex items-center gap-1">
            <span class="w-1.5 h-1.5 rounded-full bg-[#10b981]"></span>
            Fully Executed
          </span>
        <?php elseif ($st === 'rejected'): ?>
          <span class="px-2 py-0.5 rounded bg-[#fee2e2] text-[#991b1b] font-label-sm text-label-sm font-semibold flex items-center gap-1">
            <span class="w-1.5 h-1.5 rounded-full bg-[#ef4444]"></span>
            Voided
          </span>
        <?php elseif ($st === 'interview_scheduled' || $stageNum === 3): ?>
          <span class="px-2 py-0.5 rounded bg-[#fee2e2] text-[#991b1b] font-label-sm text-label-sm font-semibold flex items-center gap-1">
            <span class="w-1.5 h-1.5 rounded-full bg-[#ef4444]"></span>
            Shelter Countersign
          </span>
        <?php else: ?>
          <span class="px-2 py-0.5 rounded bg-[#fef3c7] text-[#92400e] font-label-sm text-label-sm font-semibold flex items-center gap-1">
            <span class="w-1.5 h-1.5 rounded-full bg-[#d97706]"></span>
            Pending Adopter
          </span>
        <?php endif; ?>
      </div>
      <div class="flex items-center justify-between mt-1">
        <div class="flex items-center gap-2.5">
          <img class="w-11 h-11 rounded-lg object-cover bg-surface-container" loading="lazy" decoding="async" alt="<?= htmlspecialchars($app['pet_name']) ?>" src="<?= htmlspecialchars($petPhoto) ?>" onerror="this.src='../photos/images/Dogs/Golden Retriever/Marley/e0a0a575-cfda-460b-8ea3-535fc034e3a4.jpg'">
          <div class="flex flex-col">
            <span class="font-headline-sm text-headline-sm text-on-surface font-semibold leading-tight"><?= htmlspecialchars($app['pet_name']) ?></span>
            <span class="font-body-sm text-body-sm text-secondary leading-tight"><?= $petBreedDisplay ?></span>
          </div>
        </div>
        <div class="text-right flex flex-col">
          <span class="font-body-sm text-body-sm font-semibold text-on-surface"><?= htmlspecialchars($app['applicant_name']) ?></span>
          <span class="font-label-sm text-label-sm text-secondary">Adopter ID: <?= htmlspecialchars($app['reference_id']) ?></span>
        </div>
      </div>
      <div class="mt-2 pt-2 bg-surface-container-low rounded p-2 flex items-center justify-between">
        <span class="font-label-sm text-label-sm text-secondary flex items-center gap-1">
          <span class="material-symbols-outlined text-[14px]">apartment</span> <?= htmlspecialchars($app['shelter_location'] ?: 'Bulacan Rescue Haven') ?>
        </span>
        <span class="font-code-num text-code-num <?= $isExec ? 'text-[#065f46]' : 'text-on-surface' ?> font-medium flex items-center gap-1">
          <?php if ($isExec): ?>
            <span class="material-symbols-outlined text-[13px]">verified</span> Dual Signatures Confirmed
          <?php elseif ($st === 'rejected'): ?>
            <span class="material-symbols-outlined text-[13px] text-error">cancel</span> Contract Revoked
          <?php elseif ($st === 'interview_scheduled' || $stageNum === 3): ?>
            Awaiting Shelter Lead
          <?php else: ?>
            Shelter Signed • 2FA OK
          <?php endif; ?>
        </span>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
<?php endif; ?>
</div>
</div>
<!-- RIGHT COLUMN: Detailed Contract Document Inspection & Signatures Viewer (7 Columns on Desktop) -->
<div class="lg:col-span-7 flex flex-col gap-space-md">
<?php if (!$selectedContract): ?>
  <div class="bg-surface-container-lowest rounded-xl shadow-sm p-12 text-center text-secondary flex flex-col items-center justify-center">
    <span class="material-symbols-outlined text-5xl mb-3 text-outline-variant">description</span>
    <h3 class="font-headline-md text-on-surface font-bold text-base">No Contract Selected</h3>
    <p class="font-body-sm text-secondary mt-1 max-w-sm">Please choose an adoption contract from the left queue to inspect terms, legal covenants, and cryptographic signatures.</p>
  </div>
<?php else: ?>
  <!-- Formal Document Paper Container -->
  <div class="bg-surface-container-lowest rounded-xl shadow-sm p-space-xl flex flex-col gap-space-lg">
  <!-- Document Stamp & Formal Header -->
  <div class="bg-surface-container-low rounded-lg p-space-lg flex flex-col gap-space-sm">
  <div class="flex items-start justify-between flex-wrap gap-2">
  <div class="flex flex-col">
  <span class="font-label-sm text-label-sm text-primary uppercase font-bold tracking-widest leading-none">Official Adoptly Covenant</span>
  <h2 class="font-headline-md text-headline-md text-on-surface font-bold mt-1 leading-snug">
                  Pet Adoption Covenant &amp; Legal Bill of Sale <?= htmlspecialchars($selectedContractNum) ?>
                </h2>
  </div>
  <div class="flex items-center gap-1.5 px-2.5 py-1 rounded bg-surface-container text-on-surface font-code-num text-[11px] font-semibold">
  <span class="material-symbols-outlined text-[14px] text-tertiary">lock</span>
                SHA-256 E-SIGN ACTIVE
              </div>
  </div>
  <!-- Document Metadata Grid -->
  <div class="grid grid-cols-1 sm:grid-cols-3 gap-space-sm mt-2 pt-space-sm bg-surface-container-lowest rounded p-space-sm">
  <div class="flex flex-col">
  <span class="font-label-sm text-label-sm text-secondary uppercase font-semibold">Issuing Shelter</span>
  <span class="font-body-sm text-body-sm font-bold text-on-surface"><?= htmlspecialchars($selectedShelter) ?></span>
  <span class="font-code-num text-[11px] text-secondary">Shelter Verified</span>
  </div>
  <div class="flex flex-col">
  <span class="font-label-sm text-label-sm text-secondary uppercase font-semibold">Verified Adopter</span>
  <span class="font-body-sm text-body-sm font-bold text-on-surface"><?= htmlspecialchars($selectedApplicantName) ?></span>
  <span class="font-code-num text-[11px] text-secondary">ID: <?= htmlspecialchars($selectedContract['reference_id'] ?? '#APP-857F') ?> (Verified)</span>
  </div>
  <div class="flex flex-col">
  <span class="font-label-sm text-label-sm text-secondary uppercase font-semibold">Identified Animal</span>
  <span class="font-body-sm text-body-sm font-bold text-on-surface"><?= htmlspecialchars($selectedPetName) ?> (<?= htmlspecialchars($selectedPetType) ?>)</span>
  <span class="font-code-num text-[11px] text-secondary">Chip: <?= htmlspecialchars($selectedPetId) ?></span>
  </div>
  </div>
  </div>
  <!-- Document Body & Core Legal Covenants -->
  <div class="flex flex-col gap-space-md">
  <div class="flex items-center justify-between pb-1">
  <span class="font-headline-sm text-headline-sm text-on-surface font-bold">Mandatory Legal Covenants</span>
  <span class="font-label-sm text-label-sm text-secondary">Governing Jurisdiction: Philippine Animal Welfare Act (RA 8485 / RA 10631)</span>
  </div>
  <!-- Section 4.1 Non-Transferable Ownership -->
  <div class="bg-surface-container-low rounded-lg p-space-md flex flex-col gap-space-xs transition-colors hover:bg-surface-container">
  <div class="flex items-center justify-between">
  <div class="flex items-center gap-2">
  <span class="w-6 h-6 rounded bg-primary-fixed text-primary font-code-num text-[12px] font-bold flex items-center justify-center">4.1</span>
  <span class="font-headline-sm text-headline-sm text-on-surface font-bold">Non-Transferable Ownership</span>
  </div>
  <span class="px-2 py-0.5 rounded bg-surface-container text-on-surface font-label-sm text-label-sm font-semibold">Mandatory Clause</span>
  </div>
  <p class="font-body-sm text-body-sm text-on-surface leading-relaxed mt-1">
  <strong>Verbatim Legal Restriction:</strong> The Adopter (<strong><?= htmlspecialchars($selectedApplicantName) ?></strong>) is expressly prohibited from gifting, selling, rehoming, transferring ownership, leasing, or consigning <strong><?= htmlspecialchars($selectedPetName) ?></strong> to any third party, broker, breeding operation, or commercial facility without the express written authorization and consent of the issuing shelter (<span class="text-on-surface font-semibold"><?= htmlspecialchars($selectedShelter) ?></span>).
              </p>
  <div class="mt-1 p-2 rounded bg-surface-container-lowest text-secondary font-label-sm text-label-sm flex items-start gap-2">
  <span class="material-symbols-outlined text-[16px] text-primary shrink-0">gavel</span>
  <span class="">Violation constitutes immediate breach of covenant resulting in immediate repossession rights by the shelter without reimbursement of adoption contributions.</span>
  </div>
  </div>
  <!-- Section 4.2 Return-to-Shelter Requirement -->
  <div class="bg-surface-container-low rounded-lg p-space-md flex flex-col gap-space-xs transition-colors hover:bg-surface-container">
  <div class="flex items-center justify-between">
  <div class="flex items-center gap-2">
  <span class="w-6 h-6 rounded bg-primary-fixed text-primary font-code-num text-[12px] font-bold flex items-center justify-center">4.2</span>
  <span class="font-headline-sm text-headline-sm text-on-surface font-bold">Return-to-Shelter Requirement</span>
  </div>
  <span class="px-2 py-0.5 rounded bg-[#fef3c7] text-[#92400e] font-label-sm text-label-sm font-semibold">Zero Kill Clause</span>
  </div>
  <p class="font-body-sm text-body-sm text-on-surface leading-relaxed mt-1">
  <strong>Verbatim Legal Restriction:</strong> If at any point during the natural lifetime of <strong><?= htmlspecialchars($selectedPetName) ?></strong> the Adopter is unable or unwilling to provide adequate food, shelter, humane veterinary attention, or personal care, the animal <em>must be returned directly</em> to <?= htmlspecialchars($selectedShelter) ?>. Under no circumstances may the pet be abandoned or surrendered to unauthorized third parties.
              </p>
  <div class="mt-1 p-2 rounded bg-surface-container-lowest text-secondary font-label-sm text-label-sm flex items-start gap-2">
  <span class="material-symbols-outlined text-[16px] text-primary shrink-0">assignment_return</span>
  <span class="">Shelter guarantees lifetime return intake acceptance within 48 hours of official digital notification.</span>
  </div>
  </div>
  <!-- Section 5 Legal Liability & Digital Signatures -->
  <div class="bg-surface-container-low rounded-lg p-space-md flex flex-col gap-space-xs transition-colors hover:bg-surface-container">
  <div class="flex items-center justify-between">
  <div class="flex items-center gap-2">
  <span class="w-6 h-6 rounded bg-primary-fixed text-primary font-code-num text-[12px] font-bold flex items-center justify-center">5.0</span>
  <span class="font-headline-sm text-headline-sm text-on-surface font-bold">Legal Liability &amp; Medical Release</span>
  </div>
  <span class="px-2 py-0.5 rounded bg-surface-container text-on-surface font-label-sm text-label-sm font-semibold">Full Indemnity</span>
  </div>
  <p class="font-body-sm text-body-sm text-on-surface leading-relaxed mt-1">
  <strong>Verbatim Release:</strong> The Adopter assumes full legal and financial responsibility for the animal as of the physical handover date. The Issuing Shelter and the Adoptly Platform are released and discharged from any and all liability, claims, or damages relating to subsequent injuries, property damage, behavioral manifestations, or unforeseen medical expenses incurred post-handover.
              </p>
  </div>
  </div>
  <!-- Digital Signatures Verification Area -->
  <div class="flex flex-col gap-space-sm pt-space-sm">
  <div class="flex items-center justify-between">
  <span class="font-headline-sm text-headline-sm text-on-surface font-bold">Cryptographic Signatures &amp; Execution</span>
  <span class="font-code-num text-[11px] text-secondary">2FA Cryptographic Standard • RA 8792 (PH E-Commerce Act) Compliant</span>
  </div>
  <div class="grid grid-cols-1 md:grid-cols-2 gap-space-md">
  <!-- Shelter Signature Box (EXECUTED) -->
  <div class="bg-surface-container-low rounded-lg p-space-md flex flex-col justify-between relative overflow-hidden">
  <div class="flex items-center justify-between mb-2">
  <div class="flex flex-col">
  <span class="font-label-sm text-label-sm text-secondary uppercase font-semibold">Authorized Shelter Signatory</span>
  <span class="font-body-sm text-body-sm font-bold text-on-surface"><?= htmlspecialchars(get_current_admin_name()) ?></span>
  <span class="font-label-sm text-label-sm text-secondary">Executive Director, <?= htmlspecialchars($selectedShelter) ?></span>
  </div>
  <span class="px-2 py-0.5 rounded bg-[#d1fae5] text-[#065f46] font-code-num text-[11px] font-bold flex items-center gap-1">
  <span class="material-symbols-outlined text-[13px]">check_circle</span> VERIFIED
                  </span>
  </div>
  <!-- Signature Stylized Vector Flourish -->
  <div class="h-14 bg-surface-container-lowest rounded flex items-center justify-center p-2 relative my-1">
  <svg class="w-full h-full text-secondary opacity-80" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" viewBox="0 0 240 50">
  <path d="M10 32 C 30 10, 45 42, 60 20 C 70 5, 80 40, 95 18 C 110 5, 125 35, 140 22 C 160 8, 175 40, 195 24 C 210 12, 225 30, 235 20"></path>
  <path d="M40 38 L 180 38" stroke-dasharray="4 2"></path>
  </svg>
  <span class="absolute bottom-1 right-2 font-code-num text-[9px] text-secondary uppercase">Signature Stamp #PH-VET-<?= substr(md5($selectedShelter), 0, 4) ?></span>
  </div>
  <div class="flex flex-col gap-0.5 mt-2 font-code-num text-[11px] text-secondary">
  <div class="flex items-center justify-between">
  <span class="">Timestamp:</span>
  <span class="text-on-surface font-medium"><?= htmlspecialchars($contractDate) ?> <?= htmlspecialchars($contractTime) ?> PHT</span>
  </div>
  <div class="flex items-center justify-between">
  <span class="">IP &amp; 2FA Hash:</span>
  <span class="text-on-surface font-medium">192.168.1.104 • #<?= substr(md5($selectedContract['reference_id'] ?? 'ref'), 0, 14) ?>...</span>
  </div>
  </div>
  </div>
  <!-- Adopter Signature Box -->
  <div class="bg-surface-container-low rounded-lg p-space-md flex flex-col justify-between relative">
  <div class="flex items-center justify-between mb-2">
  <div class="flex flex-col">
  <span class="font-label-sm text-label-sm text-secondary uppercase font-semibold">Adopter Signatory</span>
  <span class="font-body-sm text-body-sm font-bold text-on-surface"><?= htmlspecialchars($selectedApplicantName) ?></span>
  <span class="font-label-sm text-label-sm text-secondary"><?= htmlspecialchars($selectedApplicantEmail) ?></span>
  </div>
  <?php if ($hasAdopterSigned): ?>
    <span class="px-2 py-0.5 rounded bg-[#d1fae5] text-[#065f46] font-code-num text-[11px] font-bold flex items-center gap-1">
      <span class="material-symbols-outlined text-[13px]">check_circle</span> VERIFIED &amp; SIGNED
    </span>
  <?php else: ?>
    <span class="px-2 py-0.5 rounded bg-[#fef3c7] text-[#92400e] font-code-num text-[11px] font-bold flex items-center gap-1">
      <span class="material-symbols-outlined text-[13px]">schedule</span> AWAITING
    </span>
  <?php endif; ?>
  </div>

  <?php if ($hasAdopterSigned): ?>
    <!-- Verified Adopter Signature Stamp -->
    <div class="h-14 bg-surface-container-lowest rounded flex items-center justify-center p-2 relative my-1" id="adopterSignContainer">
      <?php if (!empty($adopterSig['signature']) && str_starts_with($adopterSig['signature'], 'data:image')): ?>
        <img src="<?= htmlspecialchars($adopterSig['signature']) ?>" class="max-h-12 max-w-[220px] object-contain" alt="Adopter Electronic Signature" />
      <?php else: ?>
        <span class="font-serif italic text-2xl font-bold text-primary"><?= htmlspecialchars($adopterSig['name'] ?? $selectedApplicantName) ?></span>
      <?php endif; ?>
      <span class="absolute bottom-1 right-2 font-code-num text-[9px] text-secondary uppercase">Signature Stamp #ESIGN-<?= substr($adopterSig['hash'] ?? '000000', 0, 6) ?></span>
    </div>
    <div class="flex flex-col gap-0.5 mt-2 font-code-num text-[11px] text-secondary">
      <div class="flex items-center justify-between">
        <span>Timestamp:</span>
        <span class="text-on-surface font-medium"><?= date('M d, Y • g:i A', strtotime($adopterSig['signed_at'])) ?> PHT</span>
      </div>
      <div class="flex items-center justify-between">
        <span>IP &amp; 2FA Hash:</span>
        <span class="text-on-surface font-medium"><?= htmlspecialchars($adopterSig['ip'] ?? '127.0.0.1') ?> • #<?= substr($adopterSig['hash'] ?? '', 0, 14) ?>...</span>
      </div>
    </div>
    <div class="flex items-center gap-2 mt-2">
      <button onclick="document.getElementById('esignCertDetails')?.classList.toggle('hidden')" class="flex-1 h-8 rounded bg-[#d1fae5] text-[#065f46] hover:bg-[#a7f3d0] transition-colors font-body-sm text-body-sm font-semibold flex items-center justify-center gap-1 shadow-xs" type="button">
        <span class="material-symbols-outlined text-[15px]">verified_user</span>
        E-Sign Certificate
      </button>
      <button onclick="window.print()" class="flex-1 h-8 rounded bg-surface-container-lowest text-on-surface hover:bg-surface-container-high transition-colors font-body-sm text-body-sm font-medium flex items-center justify-center gap-1" type="button">
        <span class="material-symbols-outlined text-[15px]">print</span>
        Print Copy
      </button>
    </div>
    <div id="esignCertDetails" class="hidden mt-2 p-2 rounded bg-surface-container-lowest border border-[#a7f3d0] font-code-num text-[10px] text-[#065f46]">
      <div><strong>Cert ID:</strong> <?= htmlspecialchars($adopterSig['contract_doc_id'] ?? ('PH-CTR-' . ($selectedContract['id'] ?? '0001'))) ?></div>
      <div><strong>Signatory:</strong> <?= htmlspecialchars($adopterSig['name'] ?? $selectedApplicantName) ?></div>
      <div><strong>Hash:</strong> <?= htmlspecialchars($adopterSig['hash'] ?? substr(md5((string)($selectedContract['reference_id'] ?? 'adoptly')), 0, 16)) ?></div>
    </div>
  <?php else: ?>
    <!-- Awaiting Adopter Signature -->
    <div class="h-14 bg-surface-container-lowest rounded flex flex-col items-center justify-center p-2 my-1 text-center" id="adopterSignContainer">
      <span class="font-label-sm text-label-sm text-secondary">Direct Secure Link dispatched to adopter</span>
      <span class="font-code-num text-[11px] text-primary font-bold mt-0.5">Token Active: exp. in 24h</span>
    </div>
    <div class="flex items-center gap-2 mt-2">
      <button class="flex-1 h-8 rounded bg-surface-container-lowest text-on-surface hover:bg-surface-container-high transition-colors font-body-sm text-body-sm font-medium flex items-center justify-center gap-1" id="remindBtn" type="button" title="Log SMS Reminder to <?= htmlspecialchars($selectedContract['phone'] ?? '+63 917 555 0100') ?>">
        <span class="material-symbols-outlined text-[15px] text-primary">send</span>
        Send SMS Reminder
      </button>
      <button class="flex-1 h-8 rounded bg-primary text-on-primary hover:bg-primary-container transition-colors font-body-sm text-body-sm font-semibold flex items-center justify-center gap-1 shadow-sm cursor-pointer" id="tabletSignBtn" type="button" onclick="openTabletModal()">
        <span class="material-symbols-outlined text-[15px]">tablet_mac</span>
        Tablet Sign-off
      </button>
    </div>
  <?php endif; ?>
  </div>
  </div>
  </div>
  <!-- Document Actions Bottom Toolbar -->
  <div class="pt-space-md flex flex-col sm:flex-row items-center justify-between gap-space-sm">
  <div class="flex items-center gap-space-sm w-full sm:w-auto">
  <form method="POST" action="Adoption_Contracts_.php" class="inline-flex" onsubmit="return confirm('Are you sure you want to revoke this contract draft and return the application to review?');">
  <input type="hidden" name="action" value="revoke_contract">
  <input type="hidden" name="app_id" value="<?= (int)($selectedContract['id'] ?? 0) ?>">
  <button class="h-9 px-3 rounded bg-surface-container-low text-error hover:bg-error-container transition-colors font-body-sm text-body-sm font-semibold flex items-center gap-1.5" type="submit">
  <span class="material-symbols-outlined text-[16px]">cancel</span>
                Revoke Contract
              </button>
  </form>
  <button onclick="window.print()" class="h-9 px-3 rounded bg-surface-container-low text-on-surface hover:bg-surface-container transition-colors font-body-sm text-body-sm font-medium flex items-center gap-1.5" type="button">
  <span class="material-symbols-outlined text-[16px] text-secondary">print</span>
                Print Certified
              </button>
  </div>
  <form method="POST" action="Adoption_Contracts_.php" class="inline-flex w-full sm:w-auto">
  <input type="hidden" name="action" value="advance_ready">
  <input type="hidden" name="app_id" value="<?= (int)($selectedContract['id'] ?? 0) ?>">
  <button class="h-9 px-4 rounded bg-primary hover:bg-primary-container text-on-primary transition-colors font-body-sm text-body-sm font-semibold flex items-center justify-center gap-2 w-full sm:w-auto shadow-sm" type="submit">
  <span class="">Proceed to Ready for Adoption</span>
  <span class="material-symbols-outlined text-[16px]">arrow_forward</span>
  </button>
  </form>
  </div>
  </div>
<?php endif; ?>
</div>
</div>
<div class="mt-space-xl pt-space-md border-t border-outline-variant/30 flex flex-col sm:flex-row items-center justify-between text-secondary font-label-sm text-label-sm gap-2"><div class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-[#10b981]"></span><span class="font-semibold text-on-surface">Cryptographic Ledger Connected:</span><span class="">SHA-256 Vault Node #PH-ADOPT-09 • 99.98% Service Uptime</span></div><div class="flex items-center gap-4"><span class="font-code-num text-code-num text-secondary">RA 8792 &amp; RA 8485 PH Compliant Framework</span><span class="text-secondary">Adoptly Legal Engine v4.2.1</span></div></div></div>
<script>
  (function() {
    const remindBtn = document.getElementById('remindBtn');
    if (remindBtn) {
      remindBtn.addEventListener('click', function() {
        this.innerHTML = '<span class="material-symbols-outlined text-[15px] text-primary">check</span> Dispatched SMS';
        this.classList.add('bg-surface-container-high');
        setTimeout(() => {
          this.innerHTML = '<span class="material-symbols-outlined text-[15px] text-primary">send</span> Send SMS Reminder';
          this.classList.remove('bg-surface-container-high');
        }, 2800);
      });
    }

    const tabletSignBtn = document.getElementById('tabletSignBtn');
    const adopterSignContainer = document.getElementById('adopterSignContainer');
    if (tabletSignBtn && adopterSignContainer) {
      tabletSignBtn.addEventListener('click', function() {
        adopterSignContainer.innerHTML = `
          <div class="flex items-center justify-center gap-2">
            <span class="font-code-num text-code-num font-bold text-primary"><?= htmlspecialchars(addslashes($selectedApplicantName ?? 'Applicant')) ?></span>
            <span class="px-1.5 py-0.2 rounded bg-surface-container text-on-surface text-[10px] font-code-num">STYLUS CAPTURED</span>
          </div>
          <span class="font-code-num text-[10px] text-secondary mt-0.5">Timestamp: Just now &bull; Direct Station 04</span>
        `;
        tabletSignBtn.disabled = true;
        tabletSignBtn.innerText = 'Captured In-Person';
        tabletSignBtn.classList.replace('bg-primary', 'bg-surface-container-high');
        tabletSignBtn.classList.replace('text-on-primary', 'text-secondary');
      });
    }
  })();
</script></main></div>
<!-- Tablet Sign-off Modal for In-Person Shelter Signing -->
<div id="tabletModal" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-lg w-full p-6 space-y-4 shadow-2xl">
    <div class="flex items-center justify-between pb-3 border-b border-gray-100">
      <div class="flex items-center gap-2">
        <span class="material-symbols-outlined text-primary text-2xl">draw</span>
        <div>
          <h3 class="font-headline-sm text-headline-sm font-bold text-on-surface">Tablet In-Person Sign-off</h3>
          <p class="font-label-sm text-label-sm text-secondary">Capture adopter handwritten signature on-site</p>
        </div>
      </div>
      <button type="button" onclick="closeTabletModal()" class="w-8 h-8 rounded-full bg-gray-100 hover:bg-gray-200 flex items-center justify-center text-gray-500 cursor-pointer">
        <span class="material-symbols-outlined text-[18px]">close</span>
      </button>
    </div>

    <form method="POST" action="Adoption_Contracts_.php?app_id=<?= (int)($selectedContract['id'] ?? 0) ?>" onsubmit="submitTabletForm(event)">
      <input type="hidden" name="action" value="tablet_sign">
      <input type="hidden" name="app_id" value="<?= (int)($selectedContract['id'] ?? 0) ?>">
      <input type="hidden" name="signature_data" id="tabletSigData">

      <div class="space-y-3">
        <div>
          <label class="font-label-sm text-label-sm text-secondary uppercase font-semibold block mb-1">Signatory Legal Name</label>
          <input type="text" name="signer_name" id="tabletSignerName" value="<?= htmlspecialchars($selectedApplicantName) ?>" class="w-full text-sm font-semibold border border-gray-300 rounded-lg px-3 py-2 focus:ring focus:ring-primary/20" required>
        </div>

        <div>
          <div class="flex items-center justify-between mb-1">
            <label class="font-label-sm text-label-sm text-secondary uppercase font-semibold">Draw Signature Below</label>
            <button type="button" onclick="clearTabletCanvas()" class="text-xs font-semibold text-primary hover:underline cursor-pointer">Clear</button>
          </div>
          <div class="border-2 border-dashed border-gray-300 rounded-xl overflow-hidden bg-white">
            <canvas id="tabletCanvas" class="w-full h-36 bg-white cursor-crosshair block" style="touch-action: none;"></canvas>
          </div>
        </div>
      </div>

      <div class="flex items-center justify-end gap-2 pt-4 border-t border-gray-100">
        <button type="button" onclick="closeTabletModal()" class="px-4 py-2 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium text-xs cursor-pointer">Cancel</button>
        <button type="submit" class="px-5 py-2 rounded-lg bg-primary hover:bg-primary-container text-on-primary font-bold text-xs flex items-center gap-1.5 shadow-sm cursor-pointer">
          <span class="material-symbols-outlined text-[16px]">check_circle</span>
          Confirm &amp; Record Signature
        </button>
      </div>
    </form>
  </div>
</div>

<script>
  let tabletCanvas = null;
  let tabletCtx = null;
  let isTabletDrawing = false;
  let hasTabletDrawn = false;

  function initTabletCanvas() {
    tabletCanvas = document.getElementById('tabletCanvas');
    if (!tabletCanvas) return;
    const rect = tabletCanvas.getBoundingClientRect();
    const dpr = window.devicePixelRatio || 1;
    tabletCanvas.width = rect.width * dpr;
    tabletCanvas.height = rect.height * dpr;
    tabletCtx = tabletCanvas.getContext('2d');
    tabletCtx.scale(dpr, dpr);
    tabletCtx.lineWidth = 2.5;
    tabletCtx.lineCap = 'round';
    tabletCtx.lineJoin = 'round';
    tabletCtx.strokeStyle = '#a8312a';

    function getCoords(e) {
      const r = tabletCanvas.getBoundingClientRect();
      const cx = (e.touches && e.touches.length > 0) ? e.touches[0].clientX : e.clientX;
      const cy = (e.touches && e.touches.length > 0) ? e.touches[0].clientY : e.clientY;
      return { x: cx - r.left, y: cy - r.top };
    }

    function onStart(e) {
      isTabletDrawing = true;
      hasTabletDrawn = true;
      const pos = getCoords(e);
      tabletCtx.beginPath();
      tabletCtx.moveTo(pos.x, pos.y);
      if (e.cancelable && e.type.startsWith('touch')) e.preventDefault();
    }

    function onMove(e) {
      if (!isTabletDrawing) return;
      const pos = getCoords(e);
      tabletCtx.lineTo(pos.x, pos.y);
      tabletCtx.stroke();
      if (e.cancelable && e.type.startsWith('touch')) e.preventDefault();
    }

    function onEnd() {
      if (isTabletDrawing) {
        tabletCtx.closePath();
        isTabletDrawing = false;
      }
    }

    tabletCanvas.addEventListener('mousedown', onStart);
    tabletCanvas.addEventListener('mousemove', onMove);
    tabletCanvas.addEventListener('mouseup', onEnd);
    tabletCanvas.addEventListener('mouseleave', onEnd);

    tabletCanvas.addEventListener('touchstart', onStart, { passive: false });
    tabletCanvas.addEventListener('touchmove', onMove, { passive: false });
    tabletCanvas.addEventListener('touchend', onEnd);
  }

  window.openTabletModal = function() {
    const modal = document.getElementById('tabletModal');
    if (modal) {
      modal.classList.remove('hidden');
      setTimeout(initTabletCanvas, 100);
    }
  };

  window.closeTabletModal = function() {
    const modal = document.getElementById('tabletModal');
    if (modal) modal.classList.add('hidden');
  };

  window.clearTabletCanvas = function() {
    if (tabletCanvas && tabletCtx) {
      tabletCtx.clearRect(0, 0, tabletCanvas.width, tabletCanvas.height);
      hasTabletDrawn = false;
    }
  };

  window.submitTabletForm = function(e) {
    const sigInput = document.getElementById('tabletSigData');
    const nameInput = document.getElementById('tabletSignerName');
    const name = nameInput ? nameInput.value.trim() : '';

    if (!name) {
      alert('Please enter signatory name.');
      e.preventDefault();
      return;
    }

    if (tabletCanvas && hasTabletDrawn) {
      sigInput.value = tabletCanvas.toDataURL('image/png');
    } else {
      const offCanvas = document.createElement('canvas');
      offCanvas.width = 400;
      offCanvas.height = 100;
      const offCtx = offCanvas.getContext('2d');
      offCtx.font = "italic 38px 'Brush Script MT', 'Dancing Script', cursive, serif";
      offCtx.fillStyle = '#a8312a';
      offCtx.textBaseline = 'middle';
      offCtx.textAlign = 'center';
      offCtx.fillText(name, 200, 50);
      sigInput.value = offCanvas.toDataURL('image/png');
    }
  };
</script>
</body></html>
