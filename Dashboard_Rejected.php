<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/adoption_flow.php';
require_once __DIR__ . '/database/db.php';

// Restore user data from database if logged in (or via Remember Me cookie)
if (empty($_SESSION['loggedInUser']) && function_exists('db_try_auto_login_remembered_user')) {
    db_try_auto_login_remembered_user();
}
$loggedInUser = trim((string)($_SESSION['loggedInUser'] ?? ''));
if ($loggedInUser === '') {
    $qs = !empty($_SERVER['QUERY_STRING']) ? ('?' . $_SERVER['QUERY_STRING']) : '';
    $_SESSION['after_login_redirect'] = 'Dashboard_Rejected.php' . $qs;
    $_SESSION['login_required_notice'] = 'Please log in or sign in to your Adoptly account to view your application status.';
    header('Location: php/log_in.php?msg=login_required');
    exit;
}
db_enforce_active_user_session('php/log_in.php');
db_restore_user_session($loggedInUser);
if (!defined('ADOPTLY_PET_DATA_ONLY')) {
    define('ADOPTLY_PET_DATA_ONLY', true);
}
require_once __DIR__ . '/php/Browse_page.php';

$userApps = ($loggedInUser !== '') ? db_get_user_applications($loggedInUser, false) : [];
$isPostRequest = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST');
$explicitPostRef = $isPostRequest ? trim((string)($_POST['app_ref'] ?? '')) : '';
$requestedRef = $explicitPostRef !== ''
    ? $explicitPostRef
    : trim((string)($_GET['app'] ?? ($_SESSION['selected_app_ref'] ?? '')));
$userApp = null;
if ($requestedRef !== '' && !empty($userApps)) {
    foreach ($userApps as $candidateApp) {
        if (strcasecmp((string)($candidateApp['reference_id'] ?? ''), $requestedRef) === 0
            || strcasecmp((string)($candidateApp['id'] ?? ''), $requestedRef) === 0) {
            $userApp = $candidateApp;
            break;
        }
    }
}
if (!$userApp && $explicitPostRef !== '') {
    $_SESSION['dashboard_flash'] = ['type' => 'error', 'text' => 'Selected application could not be verified. Please refresh and try again.'];
    header('Location: Dashboard_userProfile.php');
    exit;
}
if (!$userApp && !empty($userApps)) {
    foreach ($userApps as $candidateApp) {
        $candMapped = db_map_application_to_user_milestone($candidateApp);
        if (($candMapped['decision'] ?? '') === 'rejected') {
            $userApp = $candidateApp;
            break;
        }
    }
}
if (!$userApp) {
    $userApp = ($loggedInUser !== '') ? db_get_user_application($loggedInUser) : null;
}

if ($userApp) {
    $mappedDecision = db_map_application_to_user_milestone($userApp);
    $isRejected = (($mappedDecision['decision'] ?? '') === 'rejected');
    if (!empty($userApp['reference_id'])) {
        $_SESSION['selected_app_ref'] = (string)$userApp['reference_id'];
    }
} else {
    $flow = get_adoption_milestone_state();
    $isRejected = ((int)($flow['stage'] ?? 0) >= 3 && ($flow['decision'] ?? '') === 'rejected');
}

if (!$isRejected) {
    header('Location: Dashboard_userProfile.php');
    exit;
}

$appRef = $userApp['reference_id'] ?? ($_SESSION['current_app_ref'] ?? ('#APP-' . strtoupper(substr(md5(($loggedInUser ?: 'ADOPTER') . 'app'), 0, 4))));
$_SESSION['current_app_ref'] = $appRef;

$adopter = $_SESSION['adopter_profile'] ?? ($_SESSION['adopter_profile_draft'] ?? []);
$ans = $_SESSION['adoptly']['answers'] ?? [];
$petTarget = trim((string)($userApp['pet_name'] ?? ($ans['target_pet'] ?? ($_SESSION['target_pet'] ?? 'Bella')))) ?: 'Bella';
$_SESSION['target_pet'] = $petTarget;

$applicantName = trim((string)($_SESSION['full_name'] ?? ($userApp['applicant_name'] ?? ($ans['full_name'] ?? ''))));
if ($applicantName === '') {
    $applicantName = trim(($adopter['first_name'] ?? '') . ' ' . ($adopter['last_name'] ?? ''));
}
if ($applicantName === '') {
    $applicantName = $loggedInUser ?: 'Adoptly Adopter';
}
$firstName = trim(explode(' ', $applicantName)[0]) ?: 'Adopter';

$rejection = function_exists('db_get_application_rejection_data')
    ? db_get_application_rejection_data($userApp ?: ['applicant_name' => $applicantName, 'pet_name' => $petTarget])
    : [];
$rejAdminName = trim((string)($rejection['admin_name'] ?? 'Marco Reyes')) ?: 'Marco Reyes';
$rejAdminPos = trim((string)($rejection['admin_position'] ?? 'Adoption Coordinator')) ?: 'Adoption Coordinator';
$rejAdminHub = trim((string)($rejection['admin_hub'] ?? 'Quezon City Shelter Hub')) ?: 'Quezon City Shelter Hub';
$rejAdminInitials = trim((string)($rejection['admin_initials'] ?? 'MR')) ?: 'MR';
$rejAdminVerified = !empty($rejection['admin_verified']);
$rejCategory = trim((string)($rejection['reason_category'] ?? 'Pet Compatibility')) ?: 'Pet Compatibility';
$rejHeadline = trim((string)($rejection['headline'] ?? ''));
$rejNote = trim((string)($rejection['note'] ?? ''));
if ($rejNote === '') {
    $rejNote = "Hi {$firstName}, thank you for submitting your application for {$petTarget}. After careful shelter evaluation, our team concluded that {$petTarget} requires a different household match. Your profile remains verified and in good standing to adopt another companion immediately.";
}
$rejUpdatedDisplay = 'Updated Recently (PHT)';
$rejUpdatedRaw = trim((string)($rejection['updated_at'] ?? ''));
$rawDbFinalized = trim((string)($userApp['finalized_at'] ?? ($userApp['updated_at'] ?? '')));
$parsedRejTs = false;
if ($rawDbFinalized !== '') {
    $parsedRejTs = strtotime($rawDbFinalized);
}
if ($parsedRejTs === false && $rejUpdatedRaw !== '' && stripos($rejUpdatedRaw, 'Updated Today') === false) {
    $cleanedRejDate = trim(str_ireplace([' PHT', '(PHT)', '•'], ['', '', ' '], $rejUpdatedRaw));
    $parsedRejTs = strtotime($cleanedRejDate);
}
if ($parsedRejTs !== false) {
    $rejUpdatedDisplay = date('M j, Y • g:i A', $parsedRejTs) . ' PHT';
} elseif ($rejUpdatedRaw !== '') {
    $rejUpdatedDisplay = $rejUpdatedRaw;
}
$rejAuditCode = 'DEC-' . strtoupper(substr(md5((string)$appRef), 0, 4));

// Decode form_data and handle Request Clarification POST submission
$formDataDecoded = [];
if (is_array($userApp) && !empty($userApp['form_data'])) {
    $tmpFd = json_decode((string)$userApp['form_data'], true);
    if (is_array($tmpFd)) {
        $formDataDecoded = $tmpFd;
    }
}
$adopterPhone = trim((string)($adopter['phone'] ?? ($userApp['phone'] ?? ($ans['phone'] ?? ''))));
$appQuery = '?app=' . rawurlencode((string)$appRef);

if ($isPostRequest && trim((string)($_POST['action'] ?? '')) === 'request_clarification') {
    if (!is_array($userApp) || empty($userApp['id'])) {
        $_SESSION['rej_flash'] = ['type' => 'error', 'text' => 'Unable to locate this application record. Please refresh and try again.'];
        header('Location: Dashboard_Rejected.php' . $appQuery);
        exit;
    }

    $allowedTopics = [
        'Specific unmet screening criteria',
        'What to update before re-applying',
        'Document or lease verification question',
        'Pet compatibility and household match',
        'Other decision question',
    ];
    $topicRaw = trim((string)($_POST['clarification_topic'] ?? ''));
    $topic = in_array($topicRaw, $allowedTopics, true) ? $topicRaw : $allowedTopics[0];

    $allowedContacts = ['Email', 'Phone Call', 'In-App Portal Note'];
    $contactRaw = trim((string)($_POST['contact_preference'] ?? 'Email'));
    $contactPref = in_array($contactRaw, $allowedContacts, true) ? $contactRaw : 'Email';

    $contactPhoneInput = trim((string)($_POST['contact_phone'] ?? $adopterPhone));
    if (mb_strlen($contactPhoneInput) > 40) {
        $contactPhoneInput = mb_substr($contactPhoneInput, 0, 40);
    }

    $messageRaw = trim((string)($_POST['clarification_message'] ?? ''));
    if ($messageRaw === '') {
        $_SESSION['rej_flash'] = ['type' => 'error', 'text' => 'Please enter your question or details before sending a clarification request.'];
        header('Location: Dashboard_Rejected.php' . $appQuery . '#clarification-history');
        exit;
    }
    if (mb_strlen($messageRaw) > 1200) {
        $messageRaw = mb_substr($messageRaw, 0, 1200);
    }
    if ($contactPref === 'Phone Call' && $contactPhoneInput === '') {
        $_SESSION['rej_flash'] = ['type' => 'error', 'text' => 'Please provide a callback phone number when selecting Phone Call as your contact method.'];
        header('Location: Dashboard_Rejected.php' . $appQuery . '#clarification-history');
        exit;
    }

    try {
        $ticketCode = 'CLR-' . strtoupper(bin2hex(random_bytes(2)));
    } catch (Throwable $e) {
        $ticketCode = 'CLR-' . strtoupper(substr(md5($appRef . microtime(true)), 0, 4));
    }

    $existingRequests = is_array($formDataDecoded['clarification_requests'] ?? null)
        ? array_values($formDataDecoded['clarification_requests'])
        : [];
    $existingRequests[] = [
        'ticket_id' => $ticketCode,
        'topic' => $topic,
        'contact_preference' => $contactPref,
        'contact_phone' => $contactPref === 'Phone Call' ? $contactPhoneInput : '',
        'message' => $messageRaw,
        'reviewer' => $rejAdminName,
        'hub' => $rejAdminHub,
        'submitted_at' => date('Y-m-d H:i:s'),
        'status' => 'Pending Shelter Response',
    ];
    $formDataDecoded['clarification_requests'] = $existingRequests;

    $pdo = db_get_connection();
    $stmtClr = $pdo->prepare("UPDATE adoption_applications SET form_data = :fd, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    $okClr = $stmtClr->execute([
        ':fd' => json_encode($formDataDecoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ':id' => (int)$userApp['id'],
    ]);

    $_SESSION['rej_flash'] = $okClr
        ? ['type' => 'success', 'text' => "Clarification request {$ticketCode} submitted to {$rejAdminName} ({$rejAdminHub}). Expect a response within 1–2 business days."]
        : ['type' => 'error', 'text' => 'Unable to save your clarification request right now. Please try again.'];

    header('Location: Dashboard_Rejected.php' . $appQuery . '#clarification-history');
    exit;
}

$rejFlash = $_SESSION['rej_flash'] ?? null;
unset($_SESSION['rej_flash']);
$clarificationRequests = is_array($formDataDecoded['clarification_requests'] ?? null)
    ? array_reverse(array_values($formDataDecoded['clarification_requests']))
    : [];
$clarificationCount = count($clarificationRequests);

// Dynamic pipeline milestone dates from DB
$createdTs = !empty($userApp['created_at']) ? strtotime((string)$userApp['created_at']) : false;
$submittedDateDisplay = $createdTs !== false ? date('M j, Y', $createdTs) : date('M j, Y');
$screenedDateDisplay = $parsedRejTs !== false ? date('M j, Y', $parsedRejTs) : $submittedDateDisplay;
$applicantLocationDisplay = function_exists('db_normalize_ph_location')
    ? db_normalize_ph_location((string)($userApp['location'] ?? ''))
    : trim((string)($userApp['location'] ?? 'Quezon City, Metro Manila'));

$petListing = function_exists('db_get_pet_listing') ? db_get_pet_listing($petTarget) : null;
$petCode = trim((string)($userApp['pet_id'] ?? ''));
if ($petCode === '' && !empty($petListing['id'])) {
    $petCode = '#P-' . str_pad((string)$petListing['id'], 4, '0', STR_PAD_LEFT);
} elseif ($petCode === '') {
    $petCode = '#PET-' . strtoupper(substr(md5($petTarget), 0, 4));
}
$petType = trim((string)($petListing['type'] ?? ($userApp['pet_type'] ?? 'Companion')));
$petBreed = trim((string)($petListing['breed'] ?? ($userApp['pet_breed'] ?? 'Shelter Rescue')));
$petAge = trim((string)(!empty($petListing['age_details']) ? $petListing['age_details'] : ($petListing['age'] ?? 'Adult')));
$petSize = trim((string)($petListing['size'] ?? 'Standard Size'));
$petCoat = trim((string)($petListing['coat'] ?? ''));
$petFee = function_exists('db_format_peso')
    ? db_format_peso((string)($petListing['fee'] ?? '₱1,500.00'))
    : trim((string)($petListing['fee'] ?? '₱1,500.00'));
$petVax = trim((string)($petListing['vaccinated'] ?? 'Up to date'));
$petHealthSummary = $petVax !== '' ? $petVax : 'Shelter Vet Cleared';
$petListingStatus = strtolower(trim((string)($petListing['status'] ?? 'available')));
$petPoolStatusLabel = match ($petListingStatus) {
    'adopted' => 'Adopted by Another Family',
    'pending' => 'Currently Reserved / Pending',
    default => 'Returned to Available Pool',
};

$petGender = trim((string)($petListing['gender'] ?? 'Verified'));
if (!empty($petListing['spayed']) && stripos($petListing['spayed'], 'yes') !== false) {
    $petGender .= stripos((string)($petListing['type'] ?? ''), 'cat') !== false || stripos($petGender, 'female') !== false ? ' (Fixed)' : ' (Neutered)';
}
$petShelterRaw = trim((string)($userApp['shelter_location'] ?? ($petListing['location'] ?? $rejAdminHub)));
$petShelter = function_exists('db_normalize_ph_location') ? db_normalize_ph_location($petShelterRaw) : ($petShelterRaw ?: 'Quezon City Animal Shelter');

// Resolve target pet photo via db_resolve_pet_photo() with segment URL encoding
$petPhotoCandidate = trim((string)($petListing['photo'] ?? ($userApp['pet_photo'] ?? '')));
$petPhotoCandidate = preg_replace('/^(?:\.\.\/)+|\.\/+/', '', ltrim(str_replace('\\', '/', $petPhotoCandidate), '/'));
if ($petPhotoCandidate === '' || !is_file(__DIR__ . '/' . $petPhotoCandidate)) {
    $resolvedPhoto = db_resolve_pet_photo($petTarget, false, $petBreed, $petType);
    $petPhotoCandidate = preg_replace('/^(?:\.\.\/)+|\.\/+/', '', ltrim(str_replace('\\', '/', (string)$resolvedPhoto), '/'));
}
if ($petPhotoCandidate === '') {
    $petPhotoCandidate = 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg';
}
$petPhotoEsc = implode('/', array_map(static function (string $seg): string {
    return rawurlencode(rawurldecode($seg));
}, array_values(array_filter(explode('/', ltrim((string)$petPhotoCandidate, '/')), static fn($s) => $s !== '' && $s !== '..'))));
$fallbackPetPhoto = 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg';

// Dynamic Pre-Approved Fits: up to 2 actually AVAILABLE pets from live catalog (excluding adopted/draft/pending/current pet)
$recommendedPets = [];
if (function_exists('browse_get_merged_pets_catalog')) {
    $allCatalogPets = browse_get_merged_pets_catalog([
        'include_drafts' => false,
        'resolve_paths' => true,
        'asset_prefix' => '',
    ]);
    $sameTypeMatches = [];
    $otherTypeMatches = [];
    foreach ($allCatalogPets as $cand) {
        $cName = trim((string)($cand['name'] ?? ''));
        $cStatus = strtolower(trim((string)($cand['status'] ?? 'available')));
        if ($cName === '' || $cStatus !== 'available' || strcasecmp($cName, $petTarget) === 0) {
            continue;
        }
        $cType = trim((string)($cand['type'] ?? ''));
        if ($petType !== '' && strcasecmp($cType, $petType) === 0) {
            $sameTypeMatches[] = $cand;
        } else {
            $otherTypeMatches[] = $cand;
        }
    }
    $recommendedPets = array_slice(array_merge($sameTypeMatches, $otherTypeMatches), 0, 2);
}

// Dynamic sidebar checkmarks & live notification count
$profileData = db_get_user_profile_data($loggedInUser);
$notifReadAt = strtotime((string)($profileData['notification_read_at'] ?? '')) ?: 0;
$unreadNotifCount = 0;
foreach ($userApps as $uApp) {
    $uTs = strtotime((string)($uApp['updated_at'] ?? ($uApp['created_at'] ?? ''))) ?: 0;
    if ($uTs > $notifReadAt) {
        $unreadNotifCount++;
    }
}
$notifBadgeCount = $unreadNotifCount > 0 ? $unreadNotifCount : count($userApps);
$appQuery = '?app=' . rawurlencode((string)$appRef);

$stepProfileDone = adoption_flow_is_complete('profile');
$stepAdoptionDone = adoption_flow_is_complete('adoption');
$stepHouseholdDone = adoption_flow_is_complete('household');
$stepSecurityDone = adoption_flow_is_complete('security');
$stepRequirementsDone = adoption_flow_is_complete('requirements');
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="utf-8">
<meta content="width=device-width, initial-scale=1.0" name="viewport">
<title>Application Decision Notice - Adoptly</title>
<!-- Tailwind CSS v3 with Plugins -->
<script src="assets/vendor/tailwindcss.js"></script>
<!-- Tailwind Configuration for Custom Colors & Fonts -->
<script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            brand: {
              DEFAULT: '#E05344',
              hover: '#cf4637',
              light: '#fdf4f3',
              dark: '#212529',
            },
            status: {
              danger: '#e05344',
              success: '#10b981',
              warning: '#f59e0b',
            }
          },
          fontFamily: {
            sans: ['Inter', 'system-ui', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'Roboto', 'sans-serif'],
          }
        }
      }
    }
  </script>
<!-- Google Fonts -->
<link href="assets/vendor/fonts/fonts.css" rel="stylesheet">
<style data-purpose="custom-utilities">
    body {
      font-family: 'Inter', system-ui, -apple-system, sans-serif;
      background-color: #f8fafc;
      color: #1e293b;
    }
    .custom-border-dashed {
      border: 1px dashed #cbd5e1;
    }
    dialog:modal {
      overscroll-behavior: contain;
    }
    dialog::backdrop {
      background-color: rgba(15, 23, 42, 0.55);
      backdrop-filter: blur(2px);
      overflow: hidden;
      overscroll-behavior: contain;
    }
    @media print {
      #navbar-placeholder, #footer-placeholder, dialog, .no-print {
        display: none !important;
      }
    }
  </style>
</head>
<body class="min-h-screen flex flex-col justify-between text-slate-800 antialiased">
<div id="navbar-placeholder"></div>
<!-- BEGIN: PageContent -->
<main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full flex-grow space-y-6">
<!-- Breadcrumb -->
<nav class="flex items-center space-x-2 text-xs text-slate-500 font-medium">
<a class="hover:text-slate-800 transition-colors" href="Welcome_page.php">Home</a>
<span class="">/</span>
<a class="hover:text-slate-800 transition-colors" href="Dashboard_userProfile.php">Dashboard</a>
<span class="">/</span>
<a class="hover:text-slate-800 transition-colors" href="Dashboard_userProfile.php">Application Status</a>
<span class="">/</span>
<span class="text-slate-900 font-semibold">Outcome Review</span>
</nav>
<?php if (is_array($rejFlash) && !empty($rejFlash['text'])): ?>
<?php
  $rejFlashCls = ($rejFlash['type'] ?? 'info') === 'error'
      ? 'border-red-200 bg-red-50 text-red-800'
      : 'border-emerald-200 bg-emerald-50 text-emerald-900';
?>
<div class="no-print rounded-xl border px-4 py-3 text-xs font-semibold flex items-center justify-between gap-3 shadow-sm <?= $rejFlashCls ?>" role="status">
  <span><?= htmlspecialchars((string)$rejFlash['text']) ?></span>
  <button type="button" onclick="this.parentElement.remove()" class="text-slate-400 hover:text-slate-700 px-1" aria-label="Dismiss notification">✕</button>
</div>
<?php endif; ?>
<!-- Top Banner Card: Decision Summary Header -->
<div class="bg-white border border-slate-200 rounded-2xl p-6 md:p-8 shadow-sm space-y-6">
<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6 pb-6 border-b border-slate-100">
<!-- Left: Status & Main Title -->
<div class="space-y-3 max-w-2xl">
<div class="flex flex-wrap items-center gap-2.5">
<span class="px-2.5 py-1 bg-red-600 text-white text-[11px] font-bold uppercase rounded tracking-wider">
              Decision Concluded
            </span>
<span class="text-xs font-semibold text-slate-400">REF <span class="text-slate-700"><?= htmlspecialchars($appRef) ?></span></span>
<span class="text-slate-300">•</span>
<span class="text-xs text-slate-500 font-medium"><?= htmlspecialchars($rejUpdatedDisplay) ?></span>
</div>
<h1 class="text-3xl sm:text-4xl font-extrabold text-slate-950 tracking-tight">
            Application Decision Notice
          </h1>
<p class="text-slate-600 text-sm leading-relaxed">
            Detailed outcome statement regarding your adoption application for <strong class="text-slate-900"><?= htmlspecialchars($petTarget) ?></strong>. Please review the shelter screening findings, counselor feedback, and recommended fast-track alternatives below.
          </p>
</div>
<!-- Right: Action Buttons Group -->
<div class="flex flex-wrap items-center gap-3">
<button type="button" onclick="window.print()" class="inline-flex items-center px-4 py-2 text-xs font-semibold border border-slate-200 rounded-xl bg-white hover:bg-slate-50 text-slate-700 shadow-sm transition">
<svg class="w-4 h-4 mr-2 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
            Print Record
          </button>
<a href="Html/Adoption_process.html#faq" class="inline-flex items-center px-4 py-2 text-xs font-semibold border border-slate-200 rounded-xl bg-white hover:bg-slate-50 text-slate-700 shadow-sm transition">
<svg class="w-4 h-4 mr-2 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
            Adoption Policy FAQ
          </a>
<button id="openClarificationModalBtn" type="button" class="no-print inline-flex items-center px-4 py-2 text-xs font-semibold rounded-xl bg-slate-900 hover:bg-slate-800 text-white shadow-sm transition cursor-pointer">
<span class="">Request Clarification</span>
<?php if ($clarificationCount > 0): ?>
<span class="ml-2 px-1.5 py-0.5 rounded-full bg-white/15 text-[10px] font-bold"><?= (int)$clarificationCount ?></span>
<?php endif; ?>
<svg class="w-3.5 h-3.5 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M9 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"></path>
</svg>
</button>
</div>
</div>
<!-- Decision Sub-Banner Statement -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between text-xs text-slate-600 bg-red-50/50 border border-red-100 rounded-xl p-4 gap-3">
<div class="flex items-center space-x-3">
<span class="w-2.5 h-2.5 rounded-full bg-brand flex-shrink-0 animate-pulse"></span>
<div class="">
<strong class="text-slate-900">Verified Shelter Review (<?= htmlspecialchars($rejCategory) ?>):</strong> <?= htmlspecialchars($rejHeadline !== '' ? $rejHeadline : "Decision finalized for {$petTarget} by {$rejAdminName} ({$rejAdminPos}).") ?> <span class="font-semibold text-slate-800">Your account remains in good standing &amp; fully verified</span> to match with compatible pets immediately.
          </div>
</div>
<div class="text-slate-600 font-medium whitespace-nowrap text-right flex items-center gap-1.5 justify-end">
          <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">Verified Admin</span>
          <span><?= htmlspecialchars($rejAdminName) ?> • <?= htmlspecialchars($rejAdminPos) ?></span>
        </div>
</div>
</div>
<!-- Main Grid Content: 3 Columns -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
<!-- LEFT COLUMN: Navigation Sidebar (col-span-3) -->
<aside class="lg:col-span-3 space-y-6">
<!-- Navigation Menu -->
<div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm space-y-1">
<div class="px-3 py-2 text-[11px] font-bold tracking-wider text-slate-400 uppercase">
            Navigation Menu
          </div>
<a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition" href="Resume_profile.php">
<div class="flex items-center space-x-2.5">
<span class="<?= $stepProfileDone ? 'text-emerald-500' : 'text-slate-300' ?> font-bold"><?= $stepProfileDone ? '✓' : '•' ?></span>
<span class="">Personal Information</span>
</div>
</a>
<a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition" href="php/Adoption_information.php">
<div class="flex items-center space-x-2.5">
<span class="<?= $stepAdoptionDone ? 'text-emerald-500' : 'text-slate-300' ?> font-bold"><?= $stepAdoptionDone ? '✓' : '•' ?></span>
<span class="">Adoption Information</span>
</div>
</a>
<a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition" href="Household.php">
<div class="flex items-center space-x-2.5">
<span class="<?= $stepHouseholdDone ? 'text-emerald-500' : 'text-slate-300' ?> font-bold"><?= $stepHouseholdDone ? '✓' : '•' ?></span>
<span class="">Household Information</span>
</div>
</a>
<a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition" href="Security.php">
<div class="flex items-center space-x-2.5">
<span class="<?= $stepSecurityDone ? 'text-emerald-500' : 'text-slate-300' ?> font-bold"><?= $stepSecurityDone ? '✓' : '•' ?></span>
<span class="">Security</span>
</div>
</a>
<a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition" href="php/requirements.php">
<div class="flex items-center space-x-2.5">
<span class="<?= $stepRequirementsDone ? 'text-emerald-500' : 'text-slate-300' ?> font-bold"><?= $stepRequirementsDone ? '✓' : '•' ?></span>
<span class="">Requirements &amp; Eligibility</span>
</div>
</a>
<div class="pt-2 border-t border-slate-100 space-y-1">
<a class="flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold bg-slate-900 text-white shadow-sm transition" href="Dashboard_userProfile.php<?= htmlspecialchars($appQuery) ?>">
<div class="flex items-center space-x-2.5">
<svg class="w-4 h-4 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span class="">Dashboard</span>
</div>
<span class="w-2 h-2 rounded-full bg-brand"></span>
</a>
<a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-50 transition" href="Dashboard_userProfile.php<?= htmlspecialchars($appQuery) ?>#notifications">
<div class="flex items-center space-x-2.5">
<svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span class="">Notifications</span>
</div>
<span class="w-5 h-5 rounded-full <?= $unreadNotifCount > 0 ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600' ?> font-bold text-[10px] flex items-center justify-center"><?= (int)$notifBadgeCount ?></span>
</a>
<a class="flex items-center space-x-2.5 px-3 py-2.5 rounded-xl text-xs font-medium text-slate-500 hover:text-slate-800 hover:bg-slate-50 transition" href="php/sign_out.php">
<svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span class="">Sign Out</span>
</a>
</div>
</div>
<!-- Explanatory Tip Box: Why Shelters Ask This -->
<div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm space-y-3">
<div class="flex items-center space-x-2 text-xs font-bold text-slate-800">
<svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span class="">Why Shelters Ask This</span>
</div>
<p class="text-xs text-slate-500 leading-relaxed">
            Shelters verify lease compliance and living spaces prior to meet-and-greets to prevent adoption returns and ensure safety compliance across certified rescue networks.
          </p>
</div>
</aside>
<!-- CENTER COLUMN: Application Pipeline & Decision Findings (col-span-5) -->
<section class="lg:col-span-5 space-y-6">
<!-- Stage Pipeline Tracker -->
<div class="space-y-2">
<div class="flex items-center justify-between text-[11px] font-bold uppercase tracking-wider text-slate-400 px-1">
<span class="">Adoption Pipeline Tracker</span>
<span class="text-slate-500 font-medium lowercase">Application Lifecycle • Completed with Decision</span>
</div>
<div class="grid grid-cols-1 md:grid-cols-3 gap-3">
<!-- Stage 01 -->
<div class="bg-white border border-slate-200 rounded-xl p-3.5 space-y-1.5 shadow-sm">
<div class="flex items-center justify-between">
<span class="text-[10px] font-bold text-slate-400">01 / STAGE</span>
<span class="inline-flex items-center text-[10px] font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200">
<span class="mr-1">✓</span> Completed
                </span>
</div>
<div class="font-bold text-xs text-slate-800">Application Submitted</div>
<p class="text-[10px] text-slate-400 leading-snug"><?= htmlspecialchars($submittedDateDisplay) ?> • Application dossier received by coordinators.</p>
</div>
<!-- Stage 02 -->
<div class="bg-white border border-slate-200 rounded-xl p-3.5 space-y-1.5 shadow-sm">
<div class="flex items-center justify-between">
<span class="text-[10px] font-bold text-slate-400">02 / STAGE</span>
<span class="inline-flex items-center text-[10px] font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200">
<span class="mr-1">✓</span> Completed
                </span>
</div>
<div class="font-bold text-xs text-slate-800">Shelter Screening</div>
<p class="text-[10px] text-slate-400 leading-snug"><?= htmlspecialchars($screenedDateDisplay) ?> • Environment &amp; questionnaire assessed.</p>
</div>
<!-- Stage 03 -->
<div class="bg-white border-2 border-red-300 rounded-xl p-3.5 space-y-1.5 shadow-sm">
<div class="flex items-center justify-between">
<span class="text-[10px] font-bold text-slate-400">03 / STAGE</span>
<span class="inline-flex items-center text-[10px] font-semibold text-white bg-red-500 px-1.5 py-0.5 rounded">
                  ✕ Not Approved
                </span>
</div>
<div class="font-bold text-xs text-slate-900">Application Closed</div>
<p class="text-[10px] text-slate-500 leading-snug"><?= htmlspecialchars($rejCategory) ?> • Alternative paths unlocked.</p>
</div>
</div>
</div>
<!-- Decision Notes Card -->
<div class="bg-white border border-slate-200 rounded-2xl p-6 shadow-sm space-y-6">
<div class="flex items-start justify-between border-b border-slate-100 pb-4">
<div>
<h2 class="font-bold text-slate-900 text-lg">Application Decision Notes</h2>
<p class="text-xs text-slate-400 font-medium">Formal screening findings logged by <?= htmlspecialchars($rejAdminName) ?> (<?= htmlspecialchars($rejAdminPos) ?>)</p>
</div>
<span class="text-[10px] font-mono font-semibold bg-slate-100 text-slate-600 px-2 py-1 rounded">
              AUDIT #<?= htmlspecialchars($rejAuditCode) ?>
            </span>
</div>
<!-- Highlight Box: Primary Reason -->
<div class="bg-slate-50/80 border border-slate-200 rounded-xl p-5 space-y-3">
<div class="flex items-center justify-between">
<span class="text-xs font-bold text-slate-700 flex items-center space-x-1.5">
<span class="w-1.5 h-1.5 rounded-full bg-slate-900"></span>
<span class="">PRIMARY DECISION REASON</span>
</span>
<span class="text-[11px] font-semibold text-slate-600 bg-white px-2 py-0.5 rounded border border-slate-200">
                <?= htmlspecialchars($rejCategory) ?>
              </span>
</div>
<p class="text-sm font-bold text-slate-900 leading-snug">
              “<?= htmlspecialchars($rejHeadline !== '' ? $rejHeadline : "Application outcome for {$petTarget} reviewed under {$rejCategory}.") ?>”
            </p>
<p class="text-xs text-slate-500 leading-relaxed">
              Formal determination recorded on <?= htmlspecialchars($rejUpdatedDisplay) ?> by <?= htmlspecialchars($rejAdminName) ?> (<?= htmlspecialchars($rejAdminPos) ?>) at <?= htmlspecialchars($rejAdminHub) ?>. Please review the coordinator's personalized feedback below.
            </p>
</div>
<!-- Evaluation Rubric & Findings -->
<div class="space-y-3">
<div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
              Evaluation Rubric &amp; Findings
            </div>
<!-- Rubric 1: Primary Decision Category (Criteria Unmet) -->
<div class="border border-red-200 bg-red-50/20 rounded-xl p-4 flex items-start space-x-3.5">
<div class="w-6 h-6 rounded-md bg-red-100 text-red-600 flex items-center justify-center font-bold text-xs flex-shrink-0 mt-0.5">
                !
              </div>
<div class="flex-grow space-y-1">
<div class="flex items-center justify-between gap-2">
<span class="text-xs font-bold text-slate-900"><?= htmlspecialchars($rejCategory) ?></span>
<span class="text-[10px] font-bold text-red-600 uppercase tracking-wide shrink-0">Criteria Unmet</span>
</div>
<p class="text-xs text-slate-500 leading-snug">
                  <?= htmlspecialchars($rejHeadline !== '' ? $rejHeadline : "Shelter evaluation concluded that {$petTarget} requires a different household match under {$rejCategory}.") ?>
                </p>
</div>
</div>
<!-- Rubric 2: Applicant Profile & Residence Record -->
<div class="border border-emerald-200 bg-emerald-50/20 rounded-xl p-4 flex items-start space-x-3.5">
<div class="w-6 h-6 rounded-md bg-emerald-100 text-emerald-600 flex items-center justify-center font-bold text-xs flex-shrink-0 mt-0.5">
                ✓
              </div>
<div class="flex-grow space-y-1">
<div class="flex items-center justify-between gap-2">
<span class="text-xs font-bold text-slate-900">Adopter Profile &amp; Residence Record</span>
<span class="text-[10px] font-bold text-emerald-600 uppercase tracking-wide shrink-0">Verified on File</span>
</div>
<p class="text-xs text-slate-500 leading-snug">
                  Applicant profile for <?= htmlspecialchars($applicantName) ?> (<?= htmlspecialchars($applicantLocationDisplay) ?>) remains verified and in good standing under Adoptly shelter standards.
                </p>
</div>
</div>
<!-- Rubric 3: Re-Application Fast-Track Eligibility -->
<div class="border border-emerald-200 bg-emerald-50/20 rounded-xl p-4 flex items-start space-x-3.5">
<div class="w-6 h-6 rounded-md bg-emerald-100 text-emerald-600 flex items-center justify-center font-bold text-xs flex-shrink-0 mt-0.5">
                ✓
              </div>
<div class="flex-grow space-y-1">
<div class="flex items-center justify-between gap-2">
<span class="text-xs font-bold text-slate-900">Fast-Track Re-Application Standing</span>
<span class="text-[10px] font-bold text-emerald-600 uppercase tracking-wide shrink-0">Eligible Now</span>
</div>
<p class="text-xs text-slate-500 leading-snug">
                  You can apply immediately for another compatible rescue pet without waiting periods or repeating account identity verification.
                </p>
</div>
</div>
</div>
<!-- Counselor Note Quote Block -->
<div class="pt-4 border-t border-slate-100 space-y-3">
<div class="flex items-center justify-between gap-2 flex-wrap">
<div class="flex items-center space-x-3">
<div class="w-8 h-8 rounded-full bg-slate-900 text-white font-bold text-[11px] flex items-center justify-center">
                <?= htmlspecialchars($rejAdminInitials) ?>
              </div>
<div>
<div class="flex items-center gap-1.5 flex-wrap">
<span class="text-xs font-bold text-slate-900 leading-tight"><?= htmlspecialchars($rejAdminName) ?></span>
<?php if ($rejAdminVerified): ?>
<span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">✓ Verified Admin</span>
<?php endif; ?>
</div>
<div class="text-[11px] text-slate-500 font-medium"><?= htmlspecialchars($rejAdminPos) ?> • <?= htmlspecialchars($rejAdminHub) ?></div>
</div>
</div>
<span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Personalized Admin Note</span>
</div>
<div class="border-l-2 border-slate-900 pl-4 py-1 italic text-xs text-slate-700 leading-relaxed">
              “<?= nl2br(htmlspecialchars($rejNote)) ?>”
            </div>
</div>
<!-- Submitted Clarification Requests Log -->
<div id="clarification-history" class="pt-4 border-t border-slate-100 space-y-3">
<div class="flex items-center justify-between gap-2 flex-wrap">
  <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
    Clarification Inquiries <?= $clarificationCount > 0 ? '(' . (int)$clarificationCount . ')' : '' ?>
  </span>
  <button type="button" class="no-print text-[11px] font-bold text-brand hover:underline cursor-pointer" data-open-clarification>
    <?= $clarificationCount > 0 ? '+ Submit Follow-Up Inquiry' : 'Ask Counselor for Clarification →' ?>
  </button>
</div>
<?php if (empty($clarificationRequests)): ?>
<p class="text-xs text-slate-500 bg-slate-50 border border-slate-200 rounded-xl p-3.5 leading-relaxed">
  Have questions about this screening outcome or what to adjust before applying again? Click <strong class="text-slate-800">Request Clarification</strong> to send a logged inquiry directly to <?= htmlspecialchars($rejAdminName) ?>.
</p>
<?php else: ?>
<div class="space-y-2.5">
<?php foreach ($clarificationRequests as $clr):
  $clrTicket = trim((string)($clr['ticket_id'] ?? 'CLR-0000'));
  $clrTopic = trim((string)($clr['topic'] ?? 'Decision Clarification'));
  $clrContact = trim((string)($clr['contact_preference'] ?? 'Email'));
  $clrPhone = trim((string)($clr['contact_phone'] ?? ''));
  $clrMsg = trim((string)($clr['message'] ?? ''));
  $clrStatus = trim((string)($clr['status'] ?? 'Pending Shelter Response'));
  $clrTs = !empty($clr['submitted_at']) ? strtotime((string)$clr['submitted_at']) : false;
  $clrDateDisplay = $clrTs !== false ? (date('M j, Y • g:i A', $clrTs) . ' PHT') : 'Just now';
?>
<div class="border border-slate-200 bg-slate-50/70 rounded-xl p-3.5 space-y-2">
  <div class="flex items-center justify-between gap-2 flex-wrap">
    <div class="flex items-center gap-2">
      <span class="text-[10px] font-mono font-bold bg-slate-900 text-white px-2 py-0.5 rounded"><?= htmlspecialchars($clrTicket) ?></span>
      <span class="text-xs font-bold text-slate-900"><?= htmlspecialchars($clrTopic) ?></span>
    </div>
    <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200"><?= htmlspecialchars($clrStatus) ?></span>
  </div>
  <p class="text-xs text-slate-700 leading-relaxed whitespace-pre-line"><?= htmlspecialchars($clrMsg) ?></p>
  <div class="flex items-center justify-between text-[10px] text-slate-500 pt-1 border-t border-slate-200/70 flex-wrap gap-2">
    <span>Preferred contact: <strong class="text-slate-700"><?= htmlspecialchars($clrContact) ?><?= $clrPhone !== '' ? (' (' . htmlspecialchars($clrPhone) . ')') : '' ?></strong></span>
    <span>Logged <?= htmlspecialchars($clrDateDisplay) ?></span>
  </div>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div>
</div>
<!-- Next Steps & Alternatives Container -->
<div class="bg-white border border-slate-200 rounded-2xl p-6 shadow-sm space-y-5">
<div>
<h3 class="font-bold text-slate-900 text-base">Next Steps &amp; Alternatives</h3>
<p class="text-xs text-slate-400">Constructive pathways to continue your adoption journey with zero re-entry delay</p>
</div>
<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
<!-- Browse Compatible Pets Card -->
<div class="border border-slate-200 rounded-xl p-4 flex flex-col justify-between space-y-4 hover:border-slate-300 transition">
<div class="space-y-2">
<div class="w-8 h-8 rounded-lg bg-red-50 text-brand flex items-center justify-center">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
</div>
<div class="font-bold text-xs text-slate-900">Browse Compatible Pets</div>
<p class="text-[11px] text-slate-500 leading-snug">
                  Explore available companions across verified Philippine shelters matched to your household setup.
                </p>
</div>
<a href="Html/Browse_page.html" class="w-full inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-xs font-semibold bg-brand hover:bg-brand-hover text-white shadow-sm transition">
<span class="">Browse Compatible Pets</span>
<svg class="w-3.5 h-3.5 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M14 5l7 7m0 0l-7 7m7-7H3" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
</a>
</div>
<!-- Update Your Profile Card -->
<div class="border border-slate-200 rounded-xl p-4 flex flex-col justify-between space-y-4 hover:border-slate-300 transition">
<div class="space-y-2">
<div class="w-8 h-8 rounded-lg bg-slate-100 text-slate-700 flex items-center justify-center">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
</div>
<div class="font-bold text-xs text-slate-900">Update Your Profile</div>
<p class="text-[11px] text-slate-500 leading-snug">
                  Keep your application dossier active. Update personal info, household details, or supporting documents.
                </p>
</div>
<a href="Resume_profile.php" class="w-full inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-xs font-semibold border border-slate-200 hover:bg-slate-50 text-slate-700 shadow-sm transition">
<span class="">Update Profile &amp; Files</span>
</a>
</div>
</div>
<!-- Bottom Appeal Link Strip -->
<div class="pt-2 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between text-xs text-slate-500 gap-2">
<div class="flex items-center space-x-2">
<svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span class="">Need to correct details in your household information?</span>
</div>
<a class="font-semibold text-slate-900 hover:text-brand underline inline-flex items-center" href="Household.php">
<span class="">Review Household Details</span>
<svg class="w-3.5 h-3.5 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M14 5l7 7m0 0l-7 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
</a>
</div>
</div>
</section>
<!-- RIGHT COLUMN: Pet Snapshot, Requirements & Fast-Track (col-span-4) -->
<aside class="lg:col-span-4 space-y-6">
<!-- Target Pet Snapshot Card -->
<div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm space-y-5">
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Target Pet Snapshot</span>
<span class="text-[11px] font-mono font-semibold text-slate-500"><?= htmlspecialchars($petCode) ?></span>
</div>
<h3 class="text-base font-bold text-slate-900 -mt-2">Application Subject</h3>
<!-- Pet Info Row -->
<div class="flex items-center space-x-4">
<div class="w-20 h-20 bg-slate-100 border border-slate-200 rounded-xl flex items-center justify-center relative overflow-hidden flex-shrink-0">
<img src="<?= htmlspecialchars($petPhotoEsc) ?>" alt="<?= htmlspecialchars($petTarget) ?>" class="w-full h-full object-cover" loading="lazy" decoding="async" onerror="this.onerror=null;this.src='<?= htmlspecialchars($fallbackPetPhoto) ?>';"/>
</div>
<div class="space-y-1">
<div class="flex items-center space-x-2">
<span class="text-lg font-bold text-slate-900 leading-tight"><?= htmlspecialchars($petTarget) ?></span>
<span class="text-xs text-slate-500 font-medium"><?= htmlspecialchars($petGender) ?></span>
</div>
<div class="text-xs text-slate-600 font-medium"><?= htmlspecialchars($petBreed) ?></div>
<div class="text-[11px] text-slate-400"><?= htmlspecialchars($petShelter) ?></div>
</div>
</div>
<!-- Pet Status Badge -->
<div class="flex items-center justify-center space-x-2 py-2 px-3 bg-slate-50 rounded-xl text-xs font-semibold text-slate-600 border border-slate-100">
<span class="w-2 h-2 rounded-full <?= $petListingStatus === 'available' ? 'bg-emerald-500' : 'bg-slate-400' ?>"></span>
<span class=""><?= htmlspecialchars($petPoolStatusLabel) ?></span>
</div>
<!-- Pet Profile Specifications -->
<div class="space-y-3 pt-2 border-t border-slate-100">
<div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
              Pet Profile &amp; Listing Specs
            </div>
<div class="grid grid-cols-2 gap-2 text-xs">
<div class="bg-slate-50 border border-slate-100 p-2.5 rounded-xl">
<div class="text-[10px] text-slate-400 font-medium">Species / Age</div>
<div class="font-bold text-slate-800 text-xs mt-0.5"><?= htmlspecialchars($petType . ' • ' . $petAge) ?></div>
</div>
<div class="bg-slate-50 border border-slate-100 p-2.5 rounded-xl">
<div class="text-[10px] text-slate-400 font-medium">Size / Coat</div>
<div class="font-bold text-slate-800 text-xs mt-0.5"><?= htmlspecialchars($petSize . ($petCoat !== '' ? ' • ' . $petCoat : '')) ?></div>
</div>
<div class="bg-slate-50 border border-slate-100 p-2.5 rounded-xl">
<div class="text-[10px] text-slate-400 font-medium">Health &amp; Vaccines</div>
<div class="font-bold text-slate-800 text-xs mt-0.5"><?= htmlspecialchars($petHealthSummary) ?></div>
</div>
<div class="bg-slate-50 border border-slate-100 p-2.5 rounded-xl">
<div class="text-[10px] text-slate-400 font-medium">Adoption Fee</div>
<div class="font-bold text-slate-800 text-xs mt-0.5"><?= htmlspecialchars($petFee) ?></div>
</div>
</div>
</div>
<!-- Counselor Direct Hotline Box -->
<div class="bg-white border border-slate-200 rounded-xl p-3 flex items-center justify-between text-xs">
<div class="flex items-center space-x-2.5">
<div class="w-8 h-8 rounded-full bg-slate-50 text-slate-500 border border-slate-200 flex items-center justify-center">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
</div>
<div>
<div class="font-bold text-slate-800 leading-tight">Counselor Direct Hotline</div>
<div class="text-[11px] text-slate-400 font-medium">+63 (2) 8912-4567 • Loc. 104</div>
</div>
</div>
<a href="tel:+63289124567" class="px-3 py-1.5 text-xs font-semibold rounded-lg border border-slate-200 hover:bg-slate-50 text-slate-700 inline-flex items-center">
              Call
            </a>
</div>
</div>
<!-- Fast-Track Matching: Pre-Approved Fits -->
<div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm space-y-4">
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Fast-Track Matching</span>
<a class="text-xs font-semibold text-slate-800 hover:text-brand" href="Html/Browse_page.html">View All</a>
</div>
<h3 class="text-sm font-bold text-slate-900 -mt-2">Available Pets Ready for Your Home</h3>
<?php if (empty($recommendedPets)): ?>
<div class="border border-slate-200 rounded-xl p-4 text-center space-y-2">
<p class="text-xs text-slate-500">Explore our full shelter roster to find available companions.</p>
<a href="Html/Browse_page.html" class="inline-flex items-center px-3.5 py-2 bg-brand hover:bg-brand-hover text-white text-xs font-bold rounded-lg transition">Browse Available Pets →</a>
</div>
<?php else: ?>
<?php foreach ($recommendedPets as $recPet):
  $recName = trim((string)($recPet['name'] ?? 'Companion'));
  $recBreed = trim((string)($recPet['breed'] ?? 'Shelter Rescue'));
  $recAge = trim((string)($recPet['age'] ?? 'Adult'));
  $recLoc = trim((string)($recPet['location'] ?? 'Quezon City'));
  $recImg = trim((string)($recPet['img'] ?? $fallbackPetPhoto));
  $recGood = is_array($recPet['goodWith'] ?? null) && !empty($recPet['goodWith'])
      ? ('Good with ' . implode(', ', array_map('ucfirst', array_slice($recPet['goodWith'], 0, 2))))
      : ('Available in ' . $recLoc);
?>
<div class="border border-slate-200 rounded-xl p-3 flex items-center justify-between gap-3 hover:border-slate-300 transition">
<div class="flex items-center space-x-3 min-w-0">
<div class="w-12 h-12 bg-slate-100 border border-slate-200 rounded-lg flex items-center justify-center relative overflow-hidden flex-shrink-0">
<img src="<?= htmlspecialchars($recImg) ?>" alt="<?= htmlspecialchars($recName) ?>" class="w-full h-full object-cover" loading="lazy" decoding="async" onerror="this.onerror=null;this.src='<?= htmlspecialchars($fallbackPetPhoto) ?>';"/>
</div>
<div class="space-y-1 min-w-0">
<div class="text-xs font-bold text-slate-900 truncate"><?= htmlspecialchars($recName) ?></div>
<div class="text-[11px] text-slate-500 leading-tight truncate"><?= htmlspecialchars($recBreed) ?> • <?= htmlspecialchars($recAge) ?></div>
<div class="inline-flex items-center text-[10px] text-brand font-medium bg-red-50/70 px-1.5 py-0.5 rounded">
                  ★ <?= htmlspecialchars($recGood) ?>
                </div>
</div>
</div>
<a href="Adoption_process_form.php?pet=<?= rawurlencode($recName) ?>" class="px-3 py-1.5 bg-brand hover:bg-brand-hover text-white text-xs font-bold rounded-lg shadow-sm transition inline-flex items-center shrink-0">
              Apply
            </a>
</div>
<?php endforeach; ?>
<?php endif; ?>
</div>
</aside>
</div>
<!-- Request Clarification Modal Dialog -->
<dialog id="clarificationDialog" closedby="any" aria-labelledby="clarificationDialogTitle" class="p-0 rounded-2xl border border-slate-200 shadow-2xl w-[92vw] max-w-lg bg-white text-slate-800 m-auto overflow-hidden">
  <div class="bg-slate-900 text-white px-6 py-4 flex items-center justify-between gap-4">
    <div>
      <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">DECISION FOLLOW-UP • <?= htmlspecialchars($appRef) ?></span>
      <h1 id="clarificationDialogTitle" class="text-base font-bold text-white leading-snug">Request Decision Clarification</h1>
    </div>
    <button type="button" id="closeClarificationDialogBtn" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-sm font-bold transition cursor-pointer" aria-label="Close clarification dialog">✕</button>
  </div>
  <form method="POST" action="Dashboard_Rejected.php<?= htmlspecialchars($appQuery) ?>" id="clarificationForm" class="p-6 space-y-4">
    <input type="hidden" name="action" value="request_clarification"/>
    <input type="hidden" name="app_ref" value="<?= htmlspecialchars($appRef) ?>"/>
    <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 text-xs space-y-1">
      <div class="flex items-center justify-between gap-2">
        <span class="text-slate-500">Application Subject:</span>
        <strong class="text-slate-900"><?= htmlspecialchars($petTarget) ?> (<?= htmlspecialchars($petCode) ?>)</strong>
      </div>
      <div class="flex items-center justify-between gap-2">
        <span class="text-slate-500">Decision Category:</span>
        <strong class="text-slate-900"><?= htmlspecialchars($rejCategory) ?></strong>
      </div>
      <div class="flex items-center justify-between gap-2">
        <span class="text-slate-500">Assigned Counselor:</span>
        <strong class="text-slate-900"><?= htmlspecialchars($rejAdminName) ?> • <?= htmlspecialchars($rejAdminHub) ?></strong>
      </div>
    </div>
    <div>
      <label for="clarificationTopic" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">Clarification Topic</label>
      <select id="clarificationTopic" name="clarification_topic" autofocus class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs font-medium text-slate-800 focus:border-brand focus:ring focus:ring-brand/20">
        <option value="Specific unmet screening criteria">Specific unmet screening criteria</option>
        <option value="What to update before re-applying">What to update before re-applying</option>
        <option value="Document or lease verification question">Document or lease verification question</option>
        <option value="Pet compatibility and household match">Pet compatibility and household match</option>
        <option value="Other decision question">Other decision question</option>
      </select>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
      <div>
        <label for="contactPreference" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">Preferred Reply Method</label>
        <select id="contactPreference" name="contact_preference" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs font-medium text-slate-800 focus:border-brand focus:ring focus:ring-brand/20">
          <option value="Email">Email (<?= htmlspecialchars($loggedInUser) ?>)</option>
          <option value="Phone Call">Phone Call</option>
          <option value="In-App Portal Note">In-App Portal Note</option>
        </select>
      </div>
      <div id="clarificationPhoneWrap">
        <label for="contactPhone" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">Phone Number <span id="phoneReqTag" class="text-slate-400 font-normal normal-case">(optional)</span></label>
        <input id="contactPhone" name="contact_phone" type="tel" maxlength="40" value="<?= htmlspecialchars($adopterPhone) ?>" placeholder="e.g. +63 917 123 4567" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs font-medium text-slate-800 focus:border-brand focus:ring focus:ring-brand/20"/>
      </div>
    </div>
    <div>
      <div class="flex items-center justify-between mb-1.5">
        <label for="clarificationMessage" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500">Your Question / Details</label>
        <span id="clarificationCharCount" class="text-[10px] font-mono text-slate-400">0 / 1200</span>
      </div>
      <textarea id="clarificationMessage" name="clarification_message" rows="4" maxlength="1200" required placeholder="Share what part of the decision you would like clarified, or any updated details about your home or documents..." class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs text-slate-800 focus:border-brand focus:ring focus:ring-brand/20 resize-y"></textarea>
    </div>
    <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-slate-100">
      <button type="button" id="cancelClarificationDialogBtn" class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition cursor-pointer">Cancel</button>
      <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-xs font-bold text-white shadow-sm transition cursor-pointer">Send Clarification Request</button>
    </div>
  </form>
</dialog>
</main>
<!-- END: PageContent -->
<div id="footer-placeholder"></div>
<script src="Js/Components.js"></script>
<script>
(function () {
  const dialog = document.getElementById('clarificationDialog');
  const openBtn = document.getElementById('openClarificationModalBtn');
  const altOpenBtns = document.querySelectorAll('[data-open-clarification]');
  const closeBtn = document.getElementById('closeClarificationDialogBtn');
  const cancelBtn = document.getElementById('cancelClarificationDialogBtn');
  const msgEl = document.getElementById('clarificationMessage');
  const countEl = document.getElementById('clarificationCharCount');
  const contactPrefEl = document.getElementById('contactPreference');
  const phoneInputEl = document.getElementById('contactPhone');
  const phoneReqTag = document.getElementById('phoneReqTag');

  function openClarificationDialog() {
    if (!dialog) return;
    if (typeof dialog.showModal === 'function') {
      dialog.showModal();
    } else {
      dialog.setAttribute('open', '');
    }
  }

  function closeClarificationDialog() {
    if (!dialog) return;
    if (typeof dialog.close === 'function') {
      dialog.close();
    } else {
      dialog.removeAttribute('open');
    }
  }

  if (openBtn) openBtn.addEventListener('click', openClarificationDialog);
  altOpenBtns.forEach(function (btn) {
    btn.addEventListener('click', openClarificationDialog);
  });
  if (closeBtn) closeBtn.addEventListener('click', closeClarificationDialog);
  if (cancelBtn) cancelBtn.addEventListener('click', closeClarificationDialog);

  // Fallback for browsers without native <dialog closedby="any"> light-dismiss
  if (dialog && !('closedBy' in HTMLDialogElement.prototype)) {
    const isOutside = function (e) {
      const r = dialog.getBoundingClientRect();
      return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
    };
    let pressedOutside = false;
    dialog.addEventListener('pointerdown', function (e) {
      pressedOutside = isOutside(e);
    });
    dialog.addEventListener('pointerup', function (e) {
      if (pressedOutside && isOutside(e)) {
        closeClarificationDialog();
      }
      pressedOutside = false;
    });
  }

  if (msgEl && countEl) {
    const syncCount = function () {
      countEl.textContent = msgEl.value.length + ' / 1200';
    };
    msgEl.addEventListener('input', syncCount);
    syncCount();
  }

  if (contactPrefEl && phoneInputEl) {
    const syncPhoneReq = function () {
      const needsPhone = contactPrefEl.value === 'Phone Call';
      phoneInputEl.required = needsPhone;
      if (phoneReqTag) {
        phoneReqTag.textContent = needsPhone ? '(required)' : '(optional)';
        phoneReqTag.className = needsPhone
          ? 'text-brand font-semibold normal-case'
          : 'text-slate-400 font-normal normal-case';
      }
    };
    contactPrefEl.addEventListener('change', syncPhoneReq);
    syncPhoneReq();
  }
})();
</script>
</body></html>

