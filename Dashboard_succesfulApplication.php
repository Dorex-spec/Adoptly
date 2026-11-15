<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/adoption_flow.php';
require_once __DIR__ . '/database/db.php';

// Restore user data from database if logged in
$loggedInUser = trim((string)($_SESSION['loggedInUser'] ?? ''));
if ($loggedInUser === '') {
    $_SESSION['login_required_notice'] = 'Please log in or sign in to your Adoptly account to view your application status.';
    header('Location: php/log_in.php?msg=login_required');
    exit;
}
db_enforce_active_user_session('php/log_in.php');
db_restore_user_session($loggedInUser);

$userApp = ($loggedInUser !== '') ? db_get_user_application($loggedInUser) : null;
$flow = get_adoption_milestone_state();
if ((int)($flow['stage'] ?? 0) < 3 || ($flow['decision'] ?? '') !== 'approved') {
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
$shelterRaw = trim((string)($userApp['shelter_location'] ?? ''));
$shelterLocationDisplay = ($shelterRaw === '' || stripos($shelterRaw, 'austin') !== false) ? 'Quezon City Animal Shelter' : $shelterRaw;
$formDataDecoded = [];
if (!empty($userApp['form_data'])) {
    $tmpDecoded = json_decode((string)$userApp['form_data'], true);
    if (is_array($tmpDecoded)) {
        $formDataDecoded = $tmpDecoded;
    }
}
$petListing = db_get_pet_listing($petTarget);
$petPhotoUrl = db_resolve_pet_photo($petTarget, false);
$rawFeeDigits = is_array($petListing) ? preg_replace('/[^0-9.]/', '', (string)($petListing['fee'] ?? '')) : '';
$feeAmountNum = ($rawFeeDigits !== '' && is_numeric($rawFeeDigits)) ? (float)$rawFeeDigits : 1500.0;
$feeFormatted = '₱' . number_format($feeAmountNum, 2);

$paymentRecord = is_array($formDataDecoded['payment_settlement'] ?? null)
    ? $formDataDecoded['payment_settlement']
    : (is_array($_SESSION['payment_settlement'] ?? null) ? $_SESSION['payment_settlement'] : null);
$existingProofPath = is_array($paymentRecord) ? trim((string)($paymentRecord['proof_path'] ?? '')) : '';
$existingProofName = is_array($paymentRecord) ? trim((string)($paymentRecord['proof_name'] ?? '')) : '';
$hasSubmittedPayment = is_array($paymentRecord)
    && !empty($paymentRecord['submitted_at'])
    && !empty($paymentRecord['reference_number'])
    && $existingProofPath !== ''
    && $existingProofName !== ''
    && $existingProofName !== 'gcash_payment_receipt_1500php_sample.png';
if (!$hasSubmittedPayment) {
    $paymentRecord = null;
}
$paymentSuccessMsg = $_SESSION['payment_saved_success'] ?? '';
unset($_SESSION['payment_saved_success']);
$paymentErrorMsg = '';

// Check existing signature status
$existingSig = db_get_adopter_signature($appRef ?: $loggedInUser);
$isContractSigned = !empty($existingSig);

$signatureSuccessMsg = $_SESSION['contract_signed_success'] ?? '';
unset($_SESSION['contract_signed_success']);
$signatureErrorMsg = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'sign_contract') {
    $legalName = trim((string)($_POST['legal_name'] ?? $applicantName));
    $sigData = trim((string)($_POST['signature_data'] ?? ''));
    $sigType = trim((string)($_POST['signature_type'] ?? 'draw'));
    $legalConsent = !empty($_POST['legal_consent']);

    if (!$legalConsent) {
        $signatureErrorMsg = 'Please verify and agree to the legal terms before executing the contract.';
    } elseif ($legalName === '') {
        $signatureErrorMsg = 'Please enter your full legal signatory name.';
    } elseif (empty($sigData)) {
        $signatureErrorMsg = 'Please draw or type your electronic signature before submitting.';
    } else {
        $saved = db_save_adopter_signature($appRef ?: $loggedInUser, [
            'name' => $legalName,
            'signature' => $sigData,
            'type' => $sigType,
            'signed_at' => date('Y-m-d H:i:s'),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
        ]);
        if ($saved) {
            // Signing executes the contract; custody finalization waits for shelter pickup handover.
            db_update_application_stage($appRef, 'record_adoptions', 4, 'approved', 'Ready for Adoption');
            $_SESSION['contract_signed_success'] = 'Adoption Contract successfully signed and legally executed! Record submitted to shelter.';
            header('Location: Dashboard_successfulApplication.php?signed=1#step-contract');
            exit;
        } else {
            $signatureErrorMsg = 'Could not save signature. Please try again.';
        }
    }
} elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_payment') {
    $paymentChannel = trim((string)($_POST['payment_channel'] ?? 'GCash (0917-882-9402)'));
    $referenceNumber = trim((string)($_POST['reference_number'] ?? ''));
    $uploadErr = (int)($_FILES['payment_proof']['error'] ?? UPLOAD_ERR_NO_FILE);
    $hasNewFile = !empty($_FILES['payment_proof']['name']) && $uploadErr !== UPLOAD_ERR_NO_FILE;

    if ($referenceNumber === '') {
        $paymentErrorMsg = 'Please enter your transaction or reference number.';
    } elseif (!$hasNewFile && !$hasSubmittedPayment) {
        $paymentErrorMsg = 'Please upload your payment screenshot or receipt before submitting proof of settlement.';
    } else {
        $proofName = $hasSubmittedPayment ? (string)($paymentRecord['proof_name'] ?? '') : '';
        $proofSizeLabel = $hasSubmittedPayment ? (string)($paymentRecord['proof_size'] ?? '') : '';
        $proofPath = $hasSubmittedPayment ? (string)($paymentRecord['proof_path'] ?? '') : '';

        if ($hasNewFile) {
            if ($uploadErr !== UPLOAD_ERR_OK) {
                $paymentErrorMsg = 'Receipt upload failed (error code ' . $uploadErr . '). Please choose a smaller image or PDF.';
            } else {
                $origName = basename((string)$_FILES['payment_proof']['name']);
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf'];
                $fileSize = (int)($_FILES['payment_proof']['size'] ?? 0);
                if (!in_array($ext, $allowedExts, true)) {
                    $paymentErrorMsg = 'Invalid file format. Please upload a JPG, PNG, WEBP, GIF, or PDF receipt.';
                } elseif ($fileSize <= 0 || $fileSize > 10 * 1024 * 1024) {
                    $paymentErrorMsg = 'Receipt file must be between 1 byte and 10 MB.';
                } else {
                    $uploadDir = __DIR__ . '/uploads/payments';
                    if (!is_dir($uploadDir)) {
                        @mkdir($uploadDir, 0775, true);
                    }
                    $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $origName);
                    try {
                        $randSuffix = bin2hex(random_bytes(4));
                    } catch (Throwable $e) {
                        $randSuffix = substr(md5((string)microtime(true)), 0, 8);
                    }
                    $destName = date('YmdHis') . '_' . $randSuffix . '_' . $safeName;
                    $destAbsPath = $uploadDir . '/' . $destName;
                    $tmpName = (string)($_FILES['payment_proof']['tmp_name'] ?? '');
                    if (is_uploaded_file($tmpName) && @move_uploaded_file($tmpName, $destAbsPath)) {
                        $proofName = $origName;
                        $proofPath = 'uploads/payments/' . $destName;
                        $sizeKb = max(1, (int)round($fileSize / 1024));
                        $proofSizeLabel = $sizeKb >= 1024 ? number_format($sizeKb / 1024, 1) . ' MB' : $sizeKb . ' KB';
                    } else {
                        $paymentErrorMsg = 'Could not store uploaded payment receipt on the server. Please try again.';
                    }
                }
            }
        }

        if ($paymentErrorMsg === '' && $proofPath !== '') {
            $paymentPayload = [
                'channel' => $paymentChannel,
                'reference_number' => $referenceNumber,
                'amount' => $feeFormatted . ' PHP',
                'proof_name' => $proofName,
                'proof_size' => $proofSizeLabel,
                'proof_path' => $proofPath,
                'submitted_at' => date('Y-m-d H:i:s'),
                'status' => 'Submitted for Verification',
            ];
            $_SESSION['payment_settlement'] = $paymentPayload;
            $formDataDecoded['payment_settlement'] = $paymentPayload;
            if (is_array($userApp)) {
                $userApp['form_data'] = json_encode($formDataDecoded);
                db_save_or_update_application($userApp);
            }
            $_SESSION['payment_saved_success'] = 'Proof of settlement saved (Ref: ' . $referenceNumber . '). Shelter staff will verify within 1–2 working hours.';
            header('Location: Dashboard_successfulApplication.php?paid=1#step-payment');
            exit;
        }
    }
}

$rawHandoverSlot = trim((string)($userApp['interview_slot'] ?? ''));
$estHandoverLabel = ($rawHandoverSlot !== '' && strcasecmp($rawHandoverSlot, 'Not Scheduled') !== 0)
    ? $rawHandoverSlot
    : (!empty($userApp['created_at']) ? date('M d, Y', strtotime((string)$userApp['created_at'] . ' + 3 days')) : 'Pending Schedule');
$petBreedLabel = trim((string)($petListing['breed'] ?? ($userApp['pet_breed'] ?? ($userApp['pet_type'] ?? 'Companion Pet'))));
$microchipDisplay = (is_array($petListing) && !empty($petListing['microchip_id'])) ? (string)$petListing['microchip_id'] : 'Pending Assignment';
$vaccRaw = is_array($petListing) ? trim((string)($petListing['vaccinated'] ?? '')) : '';
$healthRaw = is_array($petListing) ? trim((string)($petListing['health_status'] ?? '')) : '';
$spayedRaw = is_array($petListing) ? trim((string)($petListing['spayed'] ?? '')) : '';
$isMedicallyCleared = is_array($petListing)
    && $vaccRaw !== ''
    && !preg_match('/^(no|none|pending|0|incomplete|overdue)/i', $vaccRaw)
    && stripos($healthRaw, 'hold') === false
    && stripos($healthRaw, 'pending') === false;
$sexStatusLabel = is_array($petListing)
    ? (trim((string)($petListing['gender'] ?? 'Unknown')) . ' • ' . (($spayedRaw !== '' && !preg_match('/^(no|none|pending|0|intact)/i', $spayedRaw)) ? 'Spayed/Neutered' : 'Intact / Pending'))
    : 'Pending Shelter Record';
$ageWeightLabel = is_array($petListing)
    ? (trim((string)($petListing['age'] ?? 'TBD')) . ' • ' . trim((string)($petListing['breed'] ?? 'Verified Pet')))
    : $petBreedLabel;
$healthDisplayLabel = is_array($petListing)
    ? (($healthRaw !== '' ? $healthRaw : 'Cleared') . ($isMedicallyCleared ? ' • Vaccinated' : ''))
    : 'Pending Veterinary Clearance';

?>
<!DOCTYPE html><html class="scroll-smooth" lang="en"><head>
<meta charset="utf-8">
<meta content="width=device-width, initial-scale=1.0" name="viewport">
<title>Adoptly - Adoption Finalization &amp; Custody Settlement</title>
<!-- Google Fonts: Poppins -->
<link href="https://fonts.googleapis.com" rel="preconnect">
<link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect">
<link href="https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,300;0,400;0,500;0,600;0,700;1,400&amp;display=swap" rel="stylesheet">
<!-- Tailwind CSS CDN with plugins -->
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<!-- Tailwind Configuration -->
<script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            brand: {
              coral: '#E05A4F',
              'coral-hover': '#CC4B40',
              'coral-light': '#FFE1DD',
              'coral-soft': '#FFF5F4',
              beige: '#F7E9D7',
              dark: '#1F1F1F',
              gray: '#F2F2F2',
              card: '#FFFFFF',
              green: '#4CAF50',
              'green-light': '#E8F5E9'
            }
          },
          fontFamily: {
            poppins: ['Poppins', 'sans-serif'],
          },
          boxShadow: {
            'subtle': '0 2px 10px rgba(0, 0, 0, 0.04)',
            'elevated': '0 8px 25px -4px rgba(224, 90, 79, 0.12), 0 4px 10px -2px rgba(0, 0, 0, 0.03)'
          }
        }
      }
    }
  </script>
<style data-purpose="typography">
    body {
      font-family: 'Poppins', sans-serif;
      background-color: #F4F5F7;
      color: #1F1F1F;
      -webkit-font-smoothing: antialiased;
    }
  </style>
<style data-purpose="scrollbar">
    /* Subtle custom scrollbar for legal terms container */
    .custom-scroll::-webkit-scrollbar {
      width: 5px;
    }
    .custom-scroll::-webkit-scrollbar-track {
      background: #F1F1F1;
      border-radius: 8px;
    }
    .custom-scroll::-webkit-scrollbar-thumb {
      background: #D4D4D8;
      border-radius: 8px;
    }
    .custom-scroll::-webkit-scrollbar-thumb:hover {
      background: #A1A1AA;
    }
  </style>
</head>
<body class="bg-[#F4F5F7] text-[#1F1F1F] min-h-screen flex flex-col antialiased">
<div id="navbar-placeholder"></div>
<!-- BEGIN: BreadcrumbNavigation -->
<section class="max-w-7xl mx-auto w-full px-4 sm:px-6 lg:px-8 pt-6 pb-2" data-purpose="breadcrumbs">
<nav class="flex text-xs font-medium text-gray-500 space-x-2">
<a class="hover:text-brand-dark transition-colors" href="Welcome_page.php">Home</a>
<span class="">/</span>
<a class="hover:text-brand-dark transition-colors" href="Dashboard_userProfile.php">Dashboard</a>
<span class="">/</span>
<a class="hover:text-brand-dark transition-colors" href="Resume_profile.php">Account Settings</a>
<span class="">/</span>
<span class="text-brand-dark font-semibold">Adoption Information</span>
</nav>
</section>
<!-- END: BreadcrumbNavigation -->
<!-- BEGIN: MainContent -->
<main class="max-w-7xl mx-auto w-full px-4 sm:px-6 lg:px-8 py-4 flex-grow space-y-6">
<!-- BEGIN: HeroApprovalCard -->
<section class="bg-white rounded-2xl border border-gray-200 p-6 md:p-8 shadow-subtle relative overflow-hidden" data-purpose="approval-hero">
<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
<!-- Left Hero Text & Badges -->
<div class="max-w-3xl space-y-4">
<!-- Status Badge Row -->
<div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
<span class="bg-brand-coral text-white px-3 py-1 rounded-full flex items-center gap-1.5">
<span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
              STAGE 03 • FINAL APPROVAL
            </span>
<span class="border border-brand-green bg-brand-green-light text-brand-green px-3 py-1 rounded-full flex items-center gap-1">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
<path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>
              OFFICIALLY APPROVED
            </span>
<span class="bg-brand-coral-light text-brand-coral px-3 py-1 rounded-full">
              Action Required Today
            </span>
</div>
<!-- Hero Heading -->
<h1 class="text-2xl sm:text-3xl md:text-4xl font-bold text-brand-dark tracking-tight leading-tight">
            Congratulations, <?= htmlspecialchars($firstName) ?>! You're Approved to Adopt <span class="text-brand-coral underline decoration-brand-coral/30 underline-offset-4"><?= htmlspecialchars($petTarget) ?>!</span>
</h1>
<!-- Hero Subtext -->
<p class="text-gray-600 text-sm md:text-base leading-relaxed">
            Your Meet &amp; Greet was confirmed as an ideal mutual match. Execute your digital contract and finalize the shelter fee settlement below to unlock <?= htmlspecialchars($petTarget) ?>'s certified medical dossier and schedule fast-track handover pickup.
          </p>
</div>
<!-- Right Pet Mini Card -->
<div class="w-full lg:w-80 bg-stone-50 border border-gray-200 rounded-xl p-3.5 flex items-center gap-4 shrink-0 shadow-sm hover:border-brand-coral/40 transition-colors">
<div class="relative w-20 h-20 rounded-lg overflow-hidden bg-gray-200 shrink-0 border border-gray-100">
<img alt="<?= htmlspecialchars($petTarget) ?>" class="w-full h-full object-cover" loading="lazy" decoding="async" src="<?= htmlspecialchars($petPhotoUrl) ?>">
<span class="absolute bottom-1 right-1 bg-black/60 text-white text-[9px] font-bold px-1 rounded uppercase">Photo</span>
</div>
<div class="flex-1 min-w-0">
<div class="flex items-center justify-between">
<h2 class="text-sm font-bold text-brand-dark truncate"><?= htmlspecialchars($petTarget) ?> <span class="text-xs font-normal text-brand-coral ml-1"><?= htmlspecialchars($appRef) ?></span></h2>
<svg class="w-4 h-4 text-brand-green shrink-0" fill="currentColor" viewBox="0 0 20 20">
<path clip-rule="evenodd" d="M6.267 3.455a3.066 3.066 0 001.745-.723 3.066 3.066 0 013.976 0 3.066 3.066 0 001.745.723 3.066 3.066 0 012.812 2.812c.051.643.304 1.254.723 1.745a3.066 3.066 0 010 3.976 3.066 3.066 0 00-.723 1.745 3.066 3.066 0 01-2.812 2.812 3.066 3.066 0 00-1.745.723 3.066 3.066 0 01-3.976 0 3.066 3.066 0 00-1.745-.723 3.066 3.066 0 01-2.812-2.812 3.066 3.066 0 00-.723-1.745 3.066 3.066 0 010-3.976 3.066 3.066 0 00.723-1.745 3.066 3.066 0 012.812-2.812zm7.44 5.252a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" fill-rule="evenodd"></path>
</svg>
</div>
<p class="text-[11px] font-semibold text-brand-coral mt-0.5 flex items-center">
<span class="w-1.5 h-1.5 rounded-full bg-brand-coral mr-1"></span> Stage 03 • Ready for Departure
            </p>
<p class="text-[11px] text-gray-500 mt-1">Est. Handover: <strong class="text-brand-dark"><?= htmlspecialchars($estHandoverLabel) ?></strong></p>
</div>
</div>
</div>
</section>
<!-- END: HeroApprovalCard -->
<!-- BEGIN: PipelineProgressTracker -->
<section class="bg-white rounded-2xl border border-gray-200 p-6 shadow-subtle space-y-4" data-purpose="pipeline-workflow">
<div class="flex flex-col sm:flex-row sm:items-center justify-between pb-2 border-b border-gray-100 gap-2">
<div class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">
          SEQUENTIAL PIPELINE WORKFLOW — <span class="text-brand-dark font-bold">Application Progress Tracker</span>
</div>
<div class="text-xs font-semibold text-gray-600 flex items-center gap-1.5 bg-gray-50 px-3 py-1 rounded-md border border-gray-200">
<svg class="w-4 h-4 text-brand-coral" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
<path d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>
          Target Handover: <span class="text-brand-dark font-bold"><?= htmlspecialchars($estHandoverLabel) ?></span>
</div>
</div>
<!-- 3 Workflow Steps Grid -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
<!-- Step 1 (Completed) -->
<div class="bg-stone-50 border border-gray-200 rounded-xl p-4 flex flex-col justify-between hover:bg-stone-100 transition-colors">
<div>
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold text-gray-500 uppercase">STEP 01</span>
<span class="text-[10px] font-bold text-brand-green bg-brand-green-light border border-brand-green/30 px-2 py-0.5 rounded-full flex items-center gap-1">
<svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                COMPLETED
              </span>
</div>
<h3 class="text-sm font-bold text-brand-dark mt-2">1. Application Submitted</h3>
<p class="text-xs text-gray-500 mt-0.5">Completed Oct 12 • 98/100 Score</p>
</div>
<div class="mt-4 pt-2 border-t border-gray-200">
<a class="text-xs font-semibold text-brand-coral hover:text-brand-coral-hover inline-flex items-center gap-1" href="Dashboard_applicationReview.php">
              Review Dossier →
            </a>
</div>
</div>
<!-- Step 2 (Completed) -->
<div class="bg-stone-50 border border-gray-200 rounded-xl p-4 flex flex-col justify-between hover:bg-stone-100 transition-colors">
<div>
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold text-gray-500 uppercase">STEP 02</span>
<span class="text-[10px] font-bold text-brand-green bg-brand-green-light border border-brand-green/30 px-2 py-0.5 rounded-full flex items-center gap-1">
<svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                COMPLETED
              </span>
</div>
<h3 class="text-sm font-bold text-brand-dark mt-2">2. Meet &amp; Greet Session</h3>
<p class="text-xs text-gray-500 mt-0.5">Completed Oct 14 • Temperament Certified</p>
</div>
<div class="mt-4 pt-2 border-t border-gray-200">
<span class="text-xs font-semibold text-gray-600">Shelter Bay #9034 Sign-off</span>
</div>
</div>
<!-- Step 3 (Current Stage - Highlighted Dark Card) -->
<div class="bg-brand-dark text-white rounded-xl p-4 flex flex-col justify-between shadow-elevated border-2 border-brand-coral relative overflow-hidden">
<div class="absolute -right-6 -bottom-6 w-24 h-24 bg-brand-coral/10 rounded-full blur-xl pointer-events-none"></div>
<div>
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">STEP 03</span>
<span class="text-[10px] font-bold bg-brand-coral text-white px-2 py-0.5 rounded-full flex items-center gap-1">
<span class="w-1.5 h-1.5 rounded-full bg-white animate-ping"></span>
                CURRENT STAGE
              </span>
</div>
<h3 class="text-sm font-bold text-white mt-2">3. Ready for Adoption</h3>
<p class="text-xs text-gray-300 mt-0.5">Digital agreement execution &amp; fee settlement</p>
</div>
<div class="mt-4 pt-2 border-t border-gray-800 flex items-center text-xs font-bold text-brand-coral gap-1.5">
<svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
<path clip-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" fill-rule="evenodd"></path>
</svg>
            Action Required Today
          </div>
</div>
</div>
</section>
<!-- END: PipelineProgressTracker -->
<!-- BEGIN: TwoColumnLayout -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
<!-- BEGIN: LeftSidebar -->
<aside class="lg:col-span-3 space-y-4" data-purpose="user-navigation-menu">
<div class="bg-white rounded-2xl border border-gray-200 p-3 shadow-subtle">
<div class="px-3 pt-2 pb-3 border-b border-gray-100">
<h4 class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Navigation Menu</h4>
</div>
<nav class="mt-2 space-y-1 text-xs font-medium">
<!-- Personal Info -->
<a class="flex items-center justify-between px-3 py-2.5 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors" href="Resume_profile.php">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Personal Information
              </span>
<svg class="w-4 h-4 text-brand-green" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
</a>
<!-- Adoption Info -->
<a class="flex items-center justify-between px-3 py-2.5 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors" href="php/Adoption_information.php">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Adoption Information
              </span>
<svg class="w-4 h-4 text-brand-green" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
</a>
<!-- Household Info -->
<a class="flex items-center justify-between px-3 py-2.5 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors" href="Household.php">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Household Information
              </span>
<svg class="w-4 h-4 text-brand-green" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
</a>
<!-- Security -->
<a class="flex items-center justify-between px-3 py-2.5 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors" href="Security.php">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Security
              </span>
<span class="text-xs text-gray-400">&gt;</span>
</a>
<!-- Requirements & Eligibility -->
<a class="flex items-center justify-between px-3 py-2.5 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors" href="php/requirements.php">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Requirements &amp; Eligibility
              </span>
<svg class="w-4 h-4 text-brand-green" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
</a>
<!-- Active Dashboard -->
<a class="flex items-center justify-between px-3 py-2.5 rounded-lg bg-brand-coral text-white font-semibold shadow-sm" href="Dashboard_userProfile.php">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Dashboard
              </span>
<span class="w-2 h-2 rounded-full bg-white"></span>
</a>
<!-- Notifications -->
<a class="flex items-center justify-between px-3 py-2.5 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors" href="Dashboard_userProfile.php#notifications">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Notifications
              </span>
<span class="bg-gray-100 text-gray-700 font-bold px-2 py-0.5 rounded-full text-[10px]">2</span>
</a>
<!-- Sign Out -->
<div class="pt-2 border-t border-gray-100 mt-2">
<a class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-gray-500 hover:text-brand-coral hover:bg-stone-50 transition-colors" href="php/sign_out.php">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Sign Out
              </a>
</div>
</nav>
</div>
<!-- Info / Compliance Callout -->
<div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-subtle space-y-2 text-xs">
<div class="flex items-center gap-2 text-brand-coral font-bold">
<svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
<path d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>
<span class="">Why Shelters Ask This</span>
</div>
<p class="text-gray-500 leading-relaxed text-[11px]">
            Shelters verify lease compliance and living spaces prior to meet-and-greets to prevent adoption returns and ensure safety compliance across certified rescue networks.
          </p>
</div>
</aside>
<!-- END: LeftSidebar -->
<!-- BEGIN: RightMainActions -->
<div class="lg:col-span-9 space-y-8" data-purpose="adoption-steps-workflow">
<!-- ==============================================
             SECTION 1: Digital Adoption Contract
             ============================================== -->
<!-- BEGIN: Section1Contract -->
<section class="bg-white rounded-2xl border border-gray-200 p-6 md:p-8 shadow-subtle space-y-6" id="step-contract">
<!-- Header and Badges -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between pb-4 border-b border-gray-100 gap-3">
<div>
<div class="flex items-center gap-2">
<h2 class="text-lg md:text-xl font-bold text-brand-dark">1. Digital Adoption Contract &amp; Legal Custody Agreement</h2>
<?php if ($isContractSigned): ?>
  <span class="bg-brand-green text-white text-[10px] font-bold px-2.5 py-0.5 rounded-full tracking-wider uppercase flex items-center gap-1">
    <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
    CONTRACT SIGNED &amp; EXECUTED
  </span>
<?php else: ?>
  <span class="bg-brand-coral text-white text-[10px] font-bold px-2.5 py-0.5 rounded-full tracking-wider uppercase">ACTION REQUIRED</span>
<?php endif; ?>
</div>
<p class="text-xs text-gray-500 mt-1">Binding legal transfer of responsibility under municipal animal protection ordinance.</p>
</div>
<div class="text-xs font-mono text-gray-500 bg-gray-50 border border-gray-200 px-3 py-1 rounded-md shrink-0">
  Doc ID: <span class="font-bold text-brand-dark"><?= htmlspecialchars($existingSig['contract_doc_id'] ?? 'AAC-2026-CTR-8842') ?></span>
</div>
</div>

<?php if (!empty($signatureSuccessMsg)): ?>
  <div class="bg-emerald-50 border border-emerald-300 text-emerald-800 rounded-xl p-4 flex items-center gap-3 text-xs font-semibold">
    <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
    <span><?= htmlspecialchars($signatureSuccessMsg) ?></span>
  </div>
<?php endif; ?>

<?php if (!empty($signatureErrorMsg)): ?>
  <div class="bg-red-50 border border-red-200 text-red-600 rounded-xl p-4 flex items-center gap-3 text-xs font-semibold">
    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
    <span><?= htmlspecialchars($signatureErrorMsg) ?></span>
  </div>
<?php endif; ?>

<!-- 4 Policy Summary Badges -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
<div class="bg-stone-50 border border-gray-200 p-3 rounded-xl space-y-1">
<span class="text-[10px] font-bold text-brand-coral tracking-wide uppercase">NON-TRANSFERABLE</span>
<p class="text-gray-600 text-[11px] leading-tight">Custody cannot be rehomed without shelter authorization.</p>
</div>
<div class="bg-stone-50 border border-gray-200 p-3 rounded-xl space-y-1">
<span class="text-[10px] font-bold text-brand-coral tracking-wide uppercase">HUMANE STANDARD</span>
<p class="text-gray-600 text-[11px] leading-tight">Commitment to indoor boarding &amp; regular vet care.</p>
</div>
<div class="bg-stone-50 border border-gray-200 p-3 rounded-xl space-y-1">
<span class="text-[10px] font-bold text-brand-coral tracking-wide uppercase">SPAY/NEUTER</span>
<p class="text-gray-600 text-[11px] leading-tight">Completed and certified by <?= htmlspecialchars($shelterLocationDisplay) ?>.</p>
</div>
<div class="bg-stone-50 border border-gray-200 p-3 rounded-xl space-y-1">
<span class="text-[10px] font-bold text-brand-coral tracking-wide uppercase">RETURN GRACE POLICY</span>
<p class="text-gray-600 text-[11px] leading-tight">Guaranteed shelter intake acceptance at any time.</p>
</div>
</div>

<!-- Master Rescue Agreement Legal Text Box -->
<div class="bg-stone-50 border border-gray-200 rounded-xl p-4 md:p-5 font-mono text-xs text-gray-700 space-y-3 custom-scroll max-h-56 overflow-y-auto border-l-4 border-l-brand-coral">
<div class="flex items-center justify-between text-[11px] text-gray-400 font-sans pb-2 border-b border-gray-200">
<span class="font-bold tracking-wider uppercase">MASTER RESCUE AGREEMENT &amp; BILL OF CUSTODY</span>
<span class="text-[10px] font-mono">SHA-256: <?= !empty($existingSig['hash']) ? substr($existingSig['hash'], 0, 16) . '...' : '4f89ac...92b01' ?></span>
</div>
<p class="leading-relaxed">
<strong class="text-brand-dark font-semibold">PARTIES:</strong> This Agreement is executed between <span class="underline decoration-dotted font-medium"><?= htmlspecialchars($shelterLocationDisplay) ?></span> (hereafter "Shelter") and <span class="underline decoration-dotted font-medium"><?= htmlspecialchars($applicantName) ?></span> (Ref <?= htmlspecialchars($appRef) ?>, hereafter "Adopter").
</p>
<p class="leading-relaxed">
<strong class="text-brand-dark font-semibold">IDENTIFICATION:</strong> Companion named <strong class="text-brand-dark"><?= htmlspecialchars($petTarget) ?></strong>. Age: Young Companion, Microchip ID: <span class="font-bold text-brand-dark">985-1410-0923-481</span>.
</p>
<p class="leading-relaxed">
<strong class="text-brand-dark font-semibold">TERMS:</strong> Adopter agrees to provide proper nourishment, humane shelter, medical treatment, and annual vaccination. Adopter confirms compliance with local leash, containment, and licensing laws. The Shelter holds rights of reclamation if gross negligence or abuse is formally reported.
</p>
</div>

<?php if ($isContractSigned): ?>
  <!-- Signed Certificate Verification Display -->
  <div class="bg-[#f0fdf4] border-2 border-emerald-400 rounded-2xl p-5 md:p-6 space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3 border-b border-emerald-200 gap-2">
      <div class="flex items-center gap-2.5">
        <div class="w-8 h-8 rounded-full bg-emerald-600 text-white flex items-center justify-center font-bold shrink-0">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
        </div>
        <div>
          <h4 class="text-sm font-bold text-gray-900">Cryptographically Signed &amp; Legally Executed</h4>
          <p class="text-[11px] text-gray-600">Recorded on Adoptly Immutable Ledger &bull; RA 8792 (PH E-Commerce Act) Compliant</p>
        </div>
      </div>
      <span class="text-[11px] font-mono font-bold text-emerald-800 bg-emerald-100 px-3 py-1 rounded-md border border-emerald-300 shrink-0">
        VERIFIED ADOPTER SIGNATORY
      </span>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-center">
      <!-- Signature Stamp Display -->
      <div class="bg-white rounded-xl border border-emerald-200 p-4 flex flex-col items-center justify-center min-h-[120px] shadow-xs">
        <span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-2">RECORDED DIGITAL SIGNATURE</span>
        <?php if (!empty($existingSig['signature']) && str_starts_with($existingSig['signature'], 'data:image')): ?>
          <img src="<?= htmlspecialchars($existingSig['signature']) ?>" class="max-h-16 max-w-[260px] object-contain" alt="Adopter Electronic Signature" />
        <?php else: ?>
          <span class="font-serif italic text-2xl font-bold text-gray-800"><?= htmlspecialchars($existingSig['name'] ?? $applicantName) ?></span>
        <?php endif; ?>
        <span class="text-[9px] font-mono text-gray-400 mt-2 uppercase">STAMP #ESIGN-<?= substr($existingSig['hash'] ?? '000000', 0, 8) ?></span>
      </div>

      <!-- Metadata Details -->
      <div class="space-y-2 text-xs font-mono">
        <div class="flex justify-between py-1 border-b border-emerald-100">
          <span class="text-gray-500 font-sans">Legal Signatory:</span>
          <span class="font-bold text-gray-900"><?= htmlspecialchars($existingSig['name'] ?? $applicantName) ?></span>
        </div>
        <div class="flex justify-between py-1 border-b border-emerald-100">
          <span class="text-gray-500 font-sans">Execution Timestamp:</span>
          <span class="font-bold text-gray-900"><?= date('M d, Y • g:i A', strtotime($existingSig['signed_at'] ?? 'now')) ?> PHT</span>
        </div>
        <div class="flex justify-between py-1 border-b border-emerald-100">
          <span class="text-gray-500 font-sans">IP Address:</span>
          <span class="font-bold text-gray-900"><?= htmlspecialchars($existingSig['ip'] ?? '127.0.0.1') ?></span>
        </div>
        <div class="flex justify-between py-1">
          <span class="text-gray-500 font-sans">SHA-256 Ledger Hash:</span>
          <span class="font-bold text-emerald-700 truncate max-w-[180px]" title="<?= htmlspecialchars($existingSig['hash'] ?? '') ?>">#<?= substr($existingSig['hash'] ?? '', 0, 16) ?>...</span>
        </div>
      </div>
    </div>

    <div class="pt-2 flex flex-col sm:flex-row sm:items-center justify-between text-xs text-gray-600 gap-2 border-t border-emerald-100">
      <div class="flex items-center gap-1.5 text-emerald-800 font-medium">
        <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
        <span>Contract recorded on shelter ledger. Shelter officers can now proceed to handover.</span>
      </div>
      <button onclick="window.print()" type="button" class="px-3 py-1.5 bg-white border border-gray-300 hover:border-gray-400 rounded-lg text-gray-700 font-bold inline-flex items-center gap-1.5 self-start sm:self-auto transition-colors">
        <svg class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
        Print / Download Contract
      </button>
    </div>
  </div>
<?php else: ?>
  <!-- Interactive Signature Form -->
  <form class="space-y-4 pt-2" id="contractSignForm" method="POST" action="Dashboard_successfulApplication.php#step-contract">
    <input type="hidden" name="action" value="sign_contract">
    <input type="hidden" name="signature_data" id="signatureDataInput" value="">
    <input type="hidden" name="signature_type" id="signatureTypeInput" value="draw">

    <!-- Signature Mode Switcher (Draw or Type) -->
    <div>
      <div class="flex items-center justify-between mb-2">
        <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500">
          ADOPTER ELECTRONIC SIGNATURE
        </label>
        <div class="inline-flex rounded-lg border border-gray-200 bg-stone-50 p-0.5 text-xs">
          <button type="button" id="tabDrawBtn" onclick="switchSignatureTab('draw')" class="px-3 py-1 font-semibold rounded-md bg-white text-brand-coral shadow-xs">
            ✍️ Draw Signature
          </button>
          <button type="button" id="tabTypeBtn" onclick="switchSignatureTab('type')" class="px-3 py-1 font-semibold rounded-md text-gray-600 hover:text-brand-dark">
            ⌨️ Type Name
          </button>
        </div>
      </div>

      <!-- Draw Signature Canvas Tab -->
      <div id="drawSignatureTab" class="space-y-2">
        <div class="relative bg-white border-2 border-dashed border-gray-300 hover:border-brand-coral/60 transition-colors rounded-xl overflow-hidden p-1">
          <canvas id="signatureCanvas" class="w-full h-36 bg-white cursor-crosshair touch-none block" style="touch-action: none;"></canvas>
          <div class="absolute bottom-2 left-3 pointer-events-none text-[10px] text-gray-400 flex items-center gap-1 font-mono">
            <svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
            Draw signature inside box above
          </div>
          <button type="button" onclick="clearSignatureCanvas()" class="absolute top-2 right-2 px-2.5 py-1 text-[11px] font-semibold bg-stone-100 hover:bg-stone-200 text-gray-600 rounded-md transition-colors flex items-center gap-1 cursor-pointer">
            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" stroke-linecap="round" stroke-linejoin="round"></path></svg>
            Clear
          </button>
        </div>
        <p class="text-[11px] text-gray-400">Use your mouse, fingertip, or stylus to draw your official signature inside the box above.</p>
      </div>

      <!-- Type Signature Tab -->
      <div id="typeSignatureTab" class="hidden space-y-2">
        <div class="bg-white border-2 border-gray-300 rounded-xl p-4 flex flex-col items-center justify-center min-h-[144px]">
          <span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-1">SIGNATURE PREVIEW</span>
          <div id="typeSignaturePreview" class="text-3xl sm:text-4xl italic text-brand-dark font-serif tracking-wide py-2 min-h-[52px] flex items-center justify-center border-b border-gray-200 w-full text-center">
            <?= htmlspecialchars($applicantName) ?>
          </div>
          <span class="text-[9px] font-mono text-gray-400 mt-1">E-SIGN SCRIPT RENDERING</span>
        </div>
      </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div>
        <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1.5" for="legalName">
          FULL LEGAL NAME (SIGNATORY)
        </label>
        <input class="w-full text-xs font-semibold rounded-lg border-gray-300 focus:border-brand-coral focus:ring focus:ring-brand-coral/20 px-3.5 py-2.5" id="legalName" name="legal_name" type="text" value="<?= htmlspecialchars($applicantName) ?>" oninput="updateTypePreview(this.value)" required>
      </div>
      <div>
        <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1.5" for="timestamp">
          EXECUTION TIMESTAMP (AUTO-GENERATED)
        </label>
        <input class="w-full text-xs font-medium bg-gray-50 text-gray-600 rounded-lg border-gray-200 px-3.5 py-2.5 cursor-not-allowed font-mono" id="timestamp" readonly="" type="text" value="<?= date('M d, Y • g:i A T') ?>">
      </div>
    </div>

    <!-- Agreement Checkbox -->
    <div class="flex items-start gap-2.5 pt-1">
      <input checked="" class="mt-0.5 h-4 w-4 rounded border-gray-300 text-brand-coral focus:ring-brand-coral" id="legalConsent" name="legal_consent" value="1" type="checkbox" required>
      <label class="text-xs text-gray-600 font-medium leading-snug cursor-pointer" for="legalConsent">
        I hereby declare under penalty of perjury that I am at least 18 years of age, the legal adopter named above, and agree to all terms stated within the Adoptly Master Adoption Agreement.
      </label>
    </div>

    <!-- Action CTA Button -->
    <div class="flex flex-col sm:flex-row items-center justify-between pt-2 gap-3 border-t border-gray-100">
      <div class="text-[11px] text-gray-400 font-mono flex items-center gap-1.5">
        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
        256-Bit SSL Encrypted &bull; Legally Binding (RA 8792)
      </div>
      <button class="w-full sm:w-auto px-6 py-2.5 bg-brand-coral hover:bg-brand-coral-hover text-white text-xs font-bold rounded-lg shadow-sm transition-all duration-150 flex items-center justify-center gap-2 cursor-pointer" type="submit" id="submitSignBtn">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
        Sign &amp; Execute Contract
      </button>
    </div>
  </form>
<?php endif; ?>
</section>
<!-- END: Section1Contract -->
<!-- ==============================================
             SECTION 2: External Payment & Settlement
             ============================================== -->
<!-- BEGIN: Section2Payment -->
<section class="bg-white rounded-2xl border border-gray-200 p-6 md:p-8 shadow-subtle space-y-6" id="step-payment">
<!-- Header and Badges -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between pb-4 border-b border-gray-100 gap-3">
<div>
<h2 class="text-lg md:text-xl font-bold text-brand-dark">2. Adoption Fee Settlement via External Payment</h2>
<p class="text-xs text-gray-500 mt-1">Pay securely through approved payment channels and submit reference proof.</p>
</div>
<div class="bg-stone-50 border border-gray-200 px-4 py-1.5 rounded-lg text-right shrink-0">
<div class="text-[10px] uppercase font-bold text-gray-400">Total Fee Due</div>
<div class="text-lg font-bold text-brand-dark tracking-tight leading-none mt-0.5"><?= htmlspecialchars($feeFormatted) ?> <span class="text-xs font-semibold text-gray-500">PHP</span></div>
</div>
</div>
<!-- Payment Columns Grid -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">
<!-- Left Sub-column: Itemized Ledger Breakdown & Channels -->
<div class="space-y-4">
<div class="bg-stone-50 border border-gray-200 rounded-xl p-4 space-y-2.5">
<div class="text-[11px] font-bold uppercase tracking-wider text-gray-500 border-b border-gray-200 pb-2">
                  ITEMIZED LEDGER BREAKDOWN
                </div>
<div class="flex justify-between text-xs text-gray-600">
<span class="">Base Adoption Fee (Shelter)</span>
<span class="font-semibold text-brand-dark">₱<?= number_format(max(0, $feeAmountNum - 300), 2) ?></span>
</div>
<div class="flex justify-between text-xs text-gray-600">
<span class="">County Rabies &amp; Microchip Registry</span>
<span class="font-semibold text-brand-dark">₱200.00</span>
</div>
<div class="flex justify-between text-xs text-gray-600">
<span class="">Shelter Care &amp; Preventative Pack</span>
<span class="font-semibold text-brand-dark">₱100.00</span>
</div>
<div class="flex justify-between text-xs font-bold text-brand-dark pt-2 border-t border-gray-200">
<span class="">Total Fee Due</span>
<span class="text-brand-coral text-sm"><?= htmlspecialchars($feeFormatted) ?></span>
</div>
</div>
<!-- Channel Selection Tabs -->
<?php $activeChannelStr = (string)($paymentRecord['channel'] ?? 'GCash (0917-882-9402)'); ?>
<div class="space-y-2">
<label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500">SELECT PAYMENT CHANNEL</label>
<div class="grid grid-cols-3 gap-2" id="paymentChannelTabs">
<button onclick="selectPaymentChannel(this, 'GCash (0917-882-9402)')" data-channel="GCash (0917-882-9402)" class="pay-channel-btn py-2 text-xs rounded-lg flex items-center justify-center gap-1 <?= stripos($activeChannelStr, 'Maya') === false && stripos($activeChannelStr, 'BDO') === false ? 'font-bold border-2 border-brand-coral bg-brand-coral-soft text-brand-coral shadow-sm' : 'font-medium border border-gray-200 bg-white text-gray-600 hover:bg-gray-50' ?>" type="button">
                    GCash
                  </button>
<button onclick="selectPaymentChannel(this, 'Maya (0917-882-9402)')" data-channel="Maya (0917-882-9402)" class="pay-channel-btn py-2 text-xs rounded-lg flex items-center justify-center <?= stripos($activeChannelStr, 'Maya') !== false ? 'font-bold border-2 border-brand-coral bg-brand-coral-soft text-brand-coral shadow-sm' : 'font-medium border border-gray-200 bg-white text-gray-600 hover:bg-gray-50' ?>" type="button">
                    Maya
                  </button>
<button onclick="selectPaymentChannel(this, 'BDO (Acc #7721-0048-91)')" data-channel="BDO (Acc #7721-0048-91)" class="pay-channel-btn py-2 text-xs rounded-lg flex items-center justify-center <?= stripos($activeChannelStr, 'BDO') !== false ? 'font-bold border-2 border-brand-coral bg-brand-coral-soft text-brand-coral shadow-sm' : 'font-medium border border-gray-200 bg-white text-gray-600 hover:bg-gray-50' ?>" type="button">
                    BDO
                  </button>
</div>
</div>
<!-- Account Destination Callout -->
<div class="bg-gray-50 border border-gray-200 rounded-xl p-3 flex items-center gap-3">
<div class="w-12 h-12 bg-white border border-gray-300 rounded flex items-center justify-center text-gray-400 shrink-0">
<!-- QR Code placeholder icon -->
<svg class="w-8 h-8 text-brand-dark" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
<path d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>
</div>
<div class="text-xs">
<div class="text-[10px] font-bold text-gray-500 uppercase">ACCOUNT DESTINATION</div>
<div id="channelDestAccount" class="font-bold text-brand-dark font-mono">0917-882-9402</div>
<div id="channelDestLabel" class="text-[11px] text-gray-500"><?= htmlspecialchars($shelterLocationDisplay) ?> Operations (BDO-7721-0)</div>
</div>
</div>
</div>
<!-- Right Sub-column: Submission Form -->
<form id="step-payment" class="space-y-4" method="POST" enctype="multipart/form-data">
<input type="hidden" name="action" value="submit_payment">
<input type="hidden" id="hasExistingPaymentFlag" value="<?= $hasSubmittedPayment ? '1' : '0' ?>">
<?php if ($paymentSuccessMsg !== ''): ?>
<div class="p-3 bg-emerald-50 border border-emerald-200 rounded-lg text-emerald-800 text-[11px] font-semibold"><?= htmlspecialchars($paymentSuccessMsg) ?></div>
<?php elseif ($paymentErrorMsg !== ''): ?>
<div class="p-3 bg-red-50 border border-red-200 rounded-lg text-red-700 text-[11px] font-semibold"><?= htmlspecialchars($paymentErrorMsg) ?></div>
<?php endif; ?>
<div>
<label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1.5" for="chosenChannel">
                  PAYMENT CHANNEL CHOSEN
                </label>
<input class="w-full text-xs font-semibold bg-gray-50 rounded-lg border-gray-200 text-gray-700 px-3.5 py-2.5" id="chosenChannel" name="payment_channel" readonly="" type="text" value="<?= htmlspecialchars($activeChannelStr) ?>">
</div>
<div>
<label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1.5" for="referenceNumber">
                  TRANSACTION / REFERENCE NO.
                </label>
<input class="w-full text-xs font-semibold rounded-lg border-gray-300 focus:border-brand-coral focus:ring focus:ring-brand-coral/20 px-3.5 py-2.5 font-mono" id="referenceNumber" name="reference_number" required="" type="text" placeholder="Enter transaction reference number (e.g. MP-98402194820)" value="<?= htmlspecialchars($hasSubmittedPayment ? (string)($paymentRecord['reference_number'] ?? '') : '') ?>">
</div>
<!-- Upload Proof Box -->
<div>
<label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1.5" for="paymentProofInput">
                  PROOF OF PAYMENT (SCREENSHOT / RECEIPT)
                </label>
<label id="paymentProofDropzone" for="paymentProofInput" class="<?= $hasSubmittedPayment ? 'border border-brand-green/40 bg-brand-green-light/40 hover:bg-brand-green-light/60' : 'border border-dashed border-gray-300 bg-gray-50 hover:bg-stone-100 hover:border-brand-coral/50' ?> rounded-xl p-3 flex items-center justify-between cursor-pointer transition-colors">
<input type="file" name="payment_proof" id="paymentProofInput" accept="image/*,.pdf" class="sr-only" onchange="handlePaymentProofSelected(this)">
<div class="flex items-center space-x-3 overflow-hidden">
<div id="paymentProofIconBox" class="w-8 h-8 rounded <?= $hasSubmittedPayment ? 'bg-brand-green text-white' : 'bg-gray-200 text-gray-500' ?> flex items-center justify-center shrink-0">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
<path d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>
</div>
<div class="truncate text-xs">
<div id="paymentProofLabel" class="font-bold <?= $hasSubmittedPayment ? 'text-brand-dark font-mono' : 'text-gray-700' ?> truncate"><?= htmlspecialchars($hasSubmittedPayment ? (string)($paymentRecord['proof_name'] ?? '') : 'No receipt image uploaded yet') ?></div>
<div id="paymentProofMeta" class="text-[10px] text-gray-500"><?= htmlspecialchars($hasSubmittedPayment ? ((string)($paymentRecord['proof_size'] ?? 'Uploaded') . ' • ' . (string)($paymentRecord['status'] ?? 'Submitted for Verification')) : 'Upload PNG, JPG, or PDF screenshot (required before submitting)') ?></div>
</div>
</div>
<span id="paymentProofActionBadge" class="text-[11px] font-semibold text-brand-coral px-2 py-1 rounded hover:bg-white shrink-0"><?= $hasSubmittedPayment ? 'Replace' : 'Choose File' ?></span>
</label>
<?php if ($hasSubmittedPayment && !empty($paymentRecord['proof_path'])): ?>
<div class="mt-2 flex items-center justify-between text-[11px] text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-1.5">
<span class="font-medium">Receipt saved on shelter ledger</span>
<a href="<?= htmlspecialchars((string)$paymentRecord['proof_path']) ?>" target="_blank" rel="noopener noreferrer" class="font-bold underline hover:text-emerald-900">View Uploaded Receipt ↗</a>
</div>
<?php endif; ?>
</div>
<!-- Shelter Note -->
<div class="bg-stone-50 border border-gray-200 rounded-lg p-3 text-[11px] text-gray-500 leading-relaxed">
<strong class="text-brand-dark font-medium">Shelter Note:</strong> Verified within 1-2 working hours. Once verified, your pickup QR boarding pass and Welcome Home Digital Kit will unlock automatically.
              </div>
<!-- CTA Button -->
<button class="w-full py-3 bg-brand-coral hover:bg-brand-coral-hover text-white text-xs font-bold rounded-lg shadow-sm transition-all duration-150 flex items-center justify-center gap-2 cursor-pointer" type="submit">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                <?= $hasSubmittedPayment ? ('Update Proof of Settlement (' . htmlspecialchars($feeFormatted) . ')') : ('Submit Proof of Settlement (' . htmlspecialchars($feeFormatted) . ')') ?>
              </button>
</form>
</div>
</section>
<!-- END: Section2Payment -->
<!-- ==============================================
             SECTION 3: Logistics & Facility Pickup
             ============================================== -->
<!-- BEGIN: Section3Logistics -->
<section class="bg-white rounded-2xl border border-gray-200 p-6 md:p-8 shadow-subtle space-y-6" id="step-logistics">
<!-- Header and Badges -->
<div class="pb-4 border-b border-gray-100">
<h2 class="text-lg md:text-xl font-bold text-brand-dark">3. Logistics &amp; Facility Pickup — Handover Appointment</h2>
<p class="text-xs text-gray-500 mt-1">Review scheduled bay access and select your preferred authorized pickup station.</p>
</div>
<!-- 3-Column Logistics Info Grid -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-3">
<div class="bg-stone-50 border border-gray-200 rounded-xl p-3.5">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block mb-1">HANDOVER WINDOW</span>
<div class="text-xs font-bold text-brand-dark">Wednesday, Oct 15</div>
<div class="text-[11px] text-gray-500">10:00 AM – 11:30 AM PHT</div>
</div>
<div class="bg-stone-50 border border-gray-200 rounded-xl p-3.5">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block mb-1">ASSIGNED SHELTER OFFICER</span>
<div class="text-xs font-bold text-brand-dark">Marco Reyes</div>
<div class="text-[11px] text-gray-500">Badge #QCAS-7714</div>
</div>
<div class="bg-stone-50 border border-gray-200 rounded-xl p-3.5">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block mb-1">INTAKE BAY AREA</span>
<div class="text-xs font-bold text-brand-dark">Building A, Express Bay #2</div>
<div class="text-[11px] text-gray-500">Quezon City Animal Shelter Main</div>
</div>
</div>
<!-- Pickup Station Radio Options -->
<div class="space-y-3">
<label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500">CHOOSE AUTHORIZED PICKUP LOCATION</label>
<!-- Option 1: Selected / Active -->
<div class="border-2 border-brand-coral bg-brand-coral-soft/50 rounded-xl p-4 relative cursor-pointer">
<div class="flex items-start justify-between">
<div class="flex items-start space-x-3">
<input checked="" class="mt-1 h-4 w-4 text-brand-coral focus:ring-brand-coral border-gray-300" name="pickupLocation" type="radio">
<div class="space-y-1">
<div class="flex items-center gap-2 flex-wrap">
<span class="text-xs font-bold text-brand-dark">Primary Shelter Intake Hub (Quezon City Animal Shelter)</span>
<span class="bg-brand-coral text-white text-[9px] font-bold px-2 py-0.5 rounded uppercase">ACTIVE MATCH</span>
</div>
<p class="text-xs text-gray-600">114 Katipunan Ave, Project 4, Quezon City 1109</p>
<p class="text-[11px] text-gray-500">Hours: Mon–Sun 10:00 AM – 6:00 PM • East Bay Intake Gate • Visitor Stalls 1–8</p>
</div>
</div>
<a class="text-xs font-semibold text-brand-coral hover:underline inline-flex items-center gap-1 shrink-0 ml-2" href="https://maps.google.com/?q=Katipunan+Ave+Quezon+City" target="_blank" rel="noopener">
                  🗺 Facility Map
                </a>
</div>
</div>
<!-- Option 2 -->
<div class="border border-gray-200 bg-white hover:bg-stone-50 rounded-xl p-4 relative cursor-pointer transition-colors">
<div class="flex items-start justify-between">
<div class="flex items-start space-x-3">
<input class="mt-1 h-4 w-4 text-brand-coral focus:ring-brand-coral border-gray-300" name="pickupLocation" type="radio">
<div class="space-y-1">
<div class="flex items-center gap-2 flex-wrap">
<span class="text-xs font-bold text-brand-dark">North Manila Partner Foster Center (Adoptly North Annex)</span>
<span class="bg-gray-100 text-gray-600 text-[10px] font-semibold px-2 py-0.5 rounded">14 km</span>
</div>
<p class="text-xs text-gray-600">45 Mindanao Ave, Brgy. Bahay Toro, Quezon City 1106</p>
<p class="text-[11px] text-gray-500">Hours: Tue–Sat 11:00 AM – 5:00 PM • Annex Desk Suite 110</p>
</div>
</div>
<a class="text-xs font-semibold text-gray-500 hover:text-brand-coral inline-flex items-center gap-1 shrink-0 ml-2" href="https://maps.google.com/?q=Mindanao+Ave+Quezon+City" target="_blank" rel="noopener">
                  🗺 Facility Map
                </a>
</div>
</div>
<!-- Option 3 -->
<div class="border border-gray-200 bg-white hover:bg-stone-50 rounded-xl p-4 relative cursor-pointer transition-colors">
<div class="flex items-start justify-between">
<div class="flex items-start space-x-3">
<input class="mt-1 h-4 w-4 text-brand-coral focus:ring-brand-coral border-gray-300" name="pickupLocation" type="radio">
<div class="space-y-1">
<div class="flex items-center gap-2 flex-wrap">
<span class="text-xs font-bold text-brand-dark">Makati Curbside Handover Station (Metro South Hub)</span>
<span class="bg-gray-100 text-gray-600 text-[10px] font-semibold px-2 py-0.5 rounded">9 km</span>
</div>
<p class="text-xs text-gray-600">88 Paseo de Roxas, Makati City, Metro Manila 1226</p>
<p class="text-[11px] text-gray-500">Hours: Mon–Fri 9:00 AM – 4:00 PM • Curbside Express Bay</p>
</div>
</div>
<a class="text-xs font-semibold text-gray-500 hover:text-brand-coral inline-flex items-center gap-1 shrink-0 ml-2" href="https://maps.google.com/?q=Paseo+de+Roxas+Makati+City" target="_blank" rel="noopener">
                  🗺 Facility Map
                </a>
</div>
</div>
</div>
<!-- Mandatory Handover Checklist -->
<div class="bg-stone-50 border border-gray-200 rounded-xl p-4 space-y-3">
<span class="text-[10px] font-bold uppercase tracking-wider text-gray-500 block">MANDATORY HANDOVER CHECKLIST</span>
<div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
<label class="flex items-center space-x-2 text-xs font-medium text-gray-700 cursor-pointer">
<input checked="" class="h-4 w-4 rounded border-gray-300 text-brand-coral focus:ring-brand-coral" type="checkbox">
<span class="">Bring Pet Carrier / Travel Crate</span>
</label>
<label class="flex items-center space-x-2 text-xs font-medium text-gray-700 cursor-pointer">
<input checked="" class="h-4 w-4 rounded border-gray-300 text-brand-coral focus:ring-brand-coral" type="checkbox">
<span class="">Government Photo ID (<?= htmlspecialchars($applicantName) ?>)</span>
</label>
<label class="flex items-center space-x-2 text-xs font-medium text-gray-700 cursor-pointer">
<input class="h-4 w-4 rounded border-gray-300 text-brand-coral focus:ring-brand-coral" type="checkbox">
<span class="">Digital Boarding QR Pass on Phone</span>
</label>
</div>
</div>
</section>
<!-- END: Section3Logistics -->
<!-- ==============================================
             SECTION 4: Pet Dossier & Post-Adoption Resources
             ============================================== -->
<!-- BEGIN: Section4Dossier -->
<section class="bg-white rounded-2xl border border-gray-200 p-6 md:p-8 shadow-subtle space-y-6" id="step-dossier">
<!-- Header and Badges -->
<div class="pb-4 border-b border-gray-100">
<h2 class="text-lg md:text-xl font-bold text-brand-dark">4. Pet Dossier &amp; Post-Adoption Resources</h2>
<p class="text-xs text-gray-500 mt-1">Review medical documents, registration, and transition guidelines for <?= htmlspecialchars($petTarget) ?>.</p>
</div>
<!-- Content Grid: Left Dossier / Right Digital Kit -->
<div class="grid grid-cols-1 md:grid-cols-12 gap-6 items-start">
<!-- Left Pet Detail Box (5 cols) -->
<div class="md:col-span-5 bg-stone-50 border border-gray-200 rounded-xl p-4 space-y-3">
<div class="relative w-full aspect-video rounded-lg overflow-hidden bg-gray-200 border border-gray-200">
<img alt="<?= htmlspecialchars($petTarget) ?>" class="w-full h-full object-cover" loading="lazy" decoding="async" src="<?= htmlspecialchars($petPhotoUrl) ?>">
<div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
<div class="absolute bottom-2 left-2 text-[10px] text-white font-mono bg-black/50 px-2 py-0.5 rounded backdrop-blur-sm">
                  <?= htmlspecialchars($petTarget) ?> • <?= htmlspecialchars($petBreedLabel) ?>
                </div>
</div>
<div class="flex items-center justify-between pt-1">
<div>
<h3 class="text-base font-bold text-brand-dark"><?= htmlspecialchars($petTarget) ?></h3>
<p class="text-[11px] font-mono text-gray-500">Chip: <?= htmlspecialchars($microchipDisplay) ?></p>
</div>
<span class="<?= ($isMedicallyCleared && $isContractSigned && $hasSubmittedPayment) ? 'bg-brand-green text-white' : 'bg-brand-dark text-white' ?> text-[10px] font-bold px-2 py-0.5 rounded uppercase tracking-wider"><?= ($isMedicallyCleared && $isContractSigned && $hasSubmittedPayment) ? 'READY' : 'DOSSIER' ?></span>
</div>
<!-- Metadata List -->
<div class="pt-2 border-t border-gray-200 space-y-1.5 text-xs">
<div class="flex justify-between">
<span class="text-gray-500">Sex / Status:</span>
<span class="font-semibold text-brand-dark"><?= htmlspecialchars($sexStatusLabel) ?></span>
</div>
<div class="flex justify-between">
<span class="text-gray-500">Age / Breed:</span>
<span class="font-semibold text-brand-dark"><?= htmlspecialchars($ageWeightLabel) ?></span>
</div>
<div class="flex justify-between">
<span class="text-gray-500">Location:</span>
<span class="font-semibold text-brand-dark"><?= htmlspecialchars($shelterLocationDisplay) ?></span>
</div>
<div class="flex justify-between">
<span class="text-gray-500">Health:</span>
<span class="font-semibold <?= $isMedicallyCleared ? 'text-brand-green' : 'text-amber-600' ?>"><?= htmlspecialchars($healthDisplayLabel) ?></span>
</div>
</div>
</div>
<!-- Right Welcome Home Digital Kit (7 cols) -->
<div class="md:col-span-7 space-y-3">
<span class="text-[11px] font-bold uppercase tracking-wider text-gray-500 block">WELCOME HOME DIGITAL KIT</span>
<!-- 4 Resource Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
<!-- Resource 1 -->
<div class="border border-gray-200 rounded-xl p-3 bg-white hover:border-brand-coral/50 transition-colors flex items-start justify-between">
<div class="space-y-0.5">
<div class="flex items-center gap-1.5 text-xs font-bold text-brand-dark">
<svg class="w-4 h-4 text-brand-coral shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
<span class="">Certified Medical Dossier</span>
</div>
<p class="text-[10px] text-gray-500 pl-5.5">PDF (1.4 MB) • Vaccines &amp; Deworm</p>
</div>
<button class="text-gray-400 hover:text-brand-coral p-1" title="Download" type="button">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" stroke-linecap="round" stroke-linejoin="round"></path></svg>
</button>
</div>
<!-- Resource 2 -->
<div class="border border-gray-200 rounded-xl p-3 bg-white hover:border-brand-coral/50 transition-colors flex items-start justify-between">
<div class="space-y-0.5">
<div class="flex items-center gap-1.5 text-xs font-bold text-brand-dark">
<svg class="w-4 h-4 text-brand-coral shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
<span class="">Microchip Registry Certificate</span>
</div>
<p class="text-[10px] text-gray-500 pl-5.5">HomeAgain National Registry</p>
</div>
<button class="text-gray-400 hover:text-brand-coral p-1" title="Download" type="button">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" stroke-linecap="round" stroke-linejoin="round"></path></svg>
</button>
</div>
<!-- Resource 3 -->
<div class="border border-gray-200 rounded-xl p-3 bg-white hover:border-brand-coral/50 transition-colors flex items-start justify-between">
<div class="space-y-0.5">
<div class="flex items-center gap-1.5 text-xs font-bold text-brand-dark">
<svg class="w-4 h-4 text-brand-coral shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" stroke-linecap="round" stroke-linejoin="round"></path></svg>
<span class="">The 3-3-3 Decompression Guide</span>
</div>
<p class="text-[10px] text-gray-500 pl-5.5">3 Days, 3 Weeks, 3 Months Protocol</p>
</div>
<button class="text-gray-400 hover:text-brand-coral p-1" title="Download" type="button">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" stroke-linecap="round" stroke-linejoin="round"></path></svg>
</button>
</div>
<!-- Resource 4 -->
<div class="border border-gray-200 rounded-xl p-3 bg-white hover:border-brand-coral/50 transition-colors flex items-start justify-between">
<div class="space-y-0.5">
<div class="flex items-center gap-1.5 text-xs font-bold text-brand-dark">
<svg class="w-4 h-4 text-brand-coral shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
<span class="">Starter Nutrition Schedule</span>
</div>
<p class="text-[10px] text-gray-500 pl-5.5">Purina Pro Plan Chicken &amp; Rice</p>
</div>
<button class="text-gray-400 hover:text-brand-coral p-1" title="Download" type="button">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" stroke-linecap="round" stroke-linejoin="round"></path></svg>
</button>
</div>
</div>
<!-- Bottom Badges Grid -->
<div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
<div class="bg-stone-50 border border-gray-200 rounded-lg p-2.5 text-center">
<span class="text-[9px] font-bold text-gray-400 uppercase tracking-wider block">CONTINUOUS CARE SAFEGUARDS</span>
<div class="text-xs font-bold text-brand-dark mt-0.5">24/7 Care Helpline: <span class="text-brand-coral">+63 917 555 0199</span></div>
</div>
<div class="bg-stone-50 border border-gray-200 rounded-lg p-2.5 text-center">
<span class="text-[9px] font-bold text-gray-400 uppercase tracking-wider block">14-DAY FREE VET VOUCHER CODE</span>
<div class="text-xs font-bold text-brand-dark font-mono mt-0.5">QCAS-VET-2026-8492</div>
</div>
</div>
</div>
</div>
</section>
<!-- END: Section4Dossier -->
<!-- BEGIN: AssistanceBar -->
<div class="bg-white rounded-xl border border-gray-200 p-4 shadow-subtle flex flex-col sm:flex-row items-center justify-between text-xs gap-3">
<span class="text-gray-600 font-medium text-center sm:text-left">Need to adjust plans or reschedule pickup?</span>
<div class="flex items-center space-x-4">
<a class="font-bold text-brand-coral hover:underline inline-flex items-center gap-1" href="Dashboard_Meet&Greet.php">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" stroke-linecap="round" stroke-linejoin="round"></path></svg>
              Request Counselor Callback
            </a>
<span class="text-gray-300">|</span>
<a class="text-gray-400 hover:text-red-600 transition-colors" href="Dashboard_userProfile.php">Back to Profile Dashboard</a>
</div>
</div>
<!-- END: AssistanceBar -->
</div>
<!-- END: RightMainActions -->
</div>
<!-- END: TwoColumnLayout -->
</main>
<!-- END: MainContent -->
<div id="footer-placeholder"></div>
<script src="Js/Components.js"></script>


<script>
(function() {
  let currentSigMode = 'draw';
  let hasDrawnOnCanvas = false;

  window.switchSignatureTab = function(mode) {
    currentSigMode = mode;
    const sigTypeInput = document.getElementById('signatureTypeInput');
    if (sigTypeInput) sigTypeInput.value = mode;

    const drawTab = document.getElementById('drawSignatureTab');
    const typeTab = document.getElementById('typeSignatureTab');
    const tabDrawBtn = document.getElementById('tabDrawBtn');
    const tabTypeBtn = document.getElementById('tabTypeBtn');

    if (mode === 'draw') {
      if (drawTab) drawTab.classList.remove('hidden');
      if (typeTab) typeTab.classList.add('hidden');
      if (tabDrawBtn) tabDrawBtn.className = 'px-3 py-1 font-semibold rounded-md bg-white text-brand-coral shadow-xs';
      if (tabTypeBtn) tabTypeBtn.className = 'px-3 py-1 font-semibold rounded-md text-gray-600 hover:text-brand-dark';
      resizeSignCanvas();
    } else {
      if (drawTab) drawTab.classList.add('hidden');
      if (typeTab) typeTab.classList.remove('hidden');
      if (tabTypeBtn) tabTypeBtn.className = 'px-3 py-1 font-semibold rounded-md bg-white text-brand-coral shadow-xs';
      if (tabDrawBtn) tabDrawBtn.className = 'px-3 py-1 font-semibold rounded-md text-gray-600 hover:text-brand-dark';
      const legalNameInput = document.getElementById('legalName');
      if (legalNameInput) updateTypePreview(legalNameInput.value);
    }
  };

  window.updateTypePreview = function(val) {
    const preview = document.getElementById('typeSignaturePreview');
    if (preview) {
      preview.textContent = val.trim() || 'Your Signature';
    }
  };

  const signCanvas = document.getElementById('signatureCanvas');
  let signCtx = null;
  let isPainting = false;

  window.resizeSignCanvas = function() {
    if (!signCanvas) return;
    const rect = signCanvas.getBoundingClientRect();
    if (rect.width <= 0) return;
    const dpr = window.devicePixelRatio || 1;
    signCanvas.width = rect.width * dpr;
    signCanvas.height = rect.height * dpr;
    signCtx = signCanvas.getContext('2d');
    signCtx.scale(dpr, dpr);
    signCtx.lineWidth = 2.5;
    signCtx.lineCap = 'round';
    signCtx.lineJoin = 'round';
    signCtx.strokeStyle = '#1F1F1F';
  };

  window.clearSignatureCanvas = function() {
    if (!signCanvas || !signCtx) return;
    signCtx.clearRect(0, 0, signCanvas.width, signCanvas.height);
    hasDrawnOnCanvas = false;
  };

  if (signCanvas) {
    setTimeout(resizeSignCanvas, 200);
    window.addEventListener('resize', resizeSignCanvas);

    function getCanvasCoords(e) {
      const rect = signCanvas.getBoundingClientRect();
      const cx = (e.touches && e.touches.length > 0) ? e.touches[0].clientX : e.clientX;
      const cy = (e.touches && e.touches.length > 0) ? e.touches[0].clientY : e.clientY;
      return {
        x: cx - rect.left,
        y: cy - rect.top
      };
    }

    function startPaint(e) {
      isPainting = true;
      hasDrawnOnCanvas = true;
      const pos = getCanvasCoords(e);
      if (signCtx) {
        signCtx.beginPath();
        signCtx.moveTo(pos.x, pos.y);
      }
      if (e.cancelable && e.type.startsWith('touch')) e.preventDefault();
    }

    function paint(e) {
      if (!isPainting || !signCtx) return;
      const pos = getCanvasCoords(e);
      signCtx.lineTo(pos.x, pos.y);
      signCtx.stroke();
      if (e.cancelable && e.type.startsWith('touch')) e.preventDefault();
    }

    function endPaint() {
      if (isPainting && signCtx) {
        signCtx.closePath();
        isPainting = false;
      }
    }

    signCanvas.addEventListener('mousedown', startPaint);
    signCanvas.addEventListener('mousemove', paint);
    signCanvas.addEventListener('mouseup', endPaint);
    signCanvas.addEventListener('mouseleave', endPaint);

    signCanvas.addEventListener('touchstart', startPaint, { passive: false });
    signCanvas.addEventListener('touchmove', paint, { passive: false });
    signCanvas.addEventListener('touchend', endPaint);
  }

  const signForm = document.getElementById('contractSignForm');
  if (signForm) {
    signForm.addEventListener('submit', function(e) {
      const dataInput = document.getElementById('signatureDataInput');
      const legalNameInput = document.getElementById('legalName');
      const legalName = legalNameInput ? legalNameInput.value.trim() : '';

      if (!legalName) {
        alert('Please enter your full legal name.');
        e.preventDefault();
        return;
      }

      if (currentSigMode === 'draw') {
        if (!hasDrawnOnCanvas) {
          alert('Please draw your signature inside the box before executing.');
          e.preventDefault();
          return;
        }
        dataInput.value = signCanvas.toDataURL('image/png');
      } else {
        const offCanvas = document.createElement('canvas');
        offCanvas.width = 400;
        offCanvas.height = 100;
        const offCtx = offCanvas.getContext('2d');
        offCtx.font = "italic 38px 'Brush Script MT', 'Dancing Script', cursive, serif";
        offCtx.fillStyle = '#1F1F1F';
        offCtx.textBaseline = 'middle';
        offCtx.textAlign = 'center';
        offCtx.fillText(legalName, 200, 50);
        dataInput.value = offCanvas.toDataURL('image/png');
      }
    });
  }
  const paymentForm = document.getElementById('step-payment');
  if (paymentForm) {
    paymentForm.addEventListener('submit', function(e) {
      const refInput = document.getElementById('referenceNumber');
      const fileInput = document.getElementById('paymentProofInput');
      const hasExisting = document.getElementById('hasExistingPaymentFlag')?.value === '1';
      if (refInput && !refInput.value.trim()) {
        alert('Please enter your payment transaction or reference number.');
        refInput.focus();
        e.preventDefault();
        return;
      }
      if (!hasExisting && (!fileInput || !fileInput.files || fileInput.files.length === 0)) {
        alert('Please upload your payment receipt screenshot or PDF before submitting proof of settlement.');
        const dz = document.getElementById('paymentProofDropzone');
        if (dz) dz.scrollIntoView({ behavior: 'smooth', block: 'center' });
        e.preventDefault();
      }
    });
  }
})();

function selectPaymentChannel(btnEl, channelName) {
  const chosenInput = document.getElementById('chosenChannel');
  if (chosenInput) chosenInput.value = channelName;
  document.querySelectorAll('.pay-channel-btn').forEach(function(btn) {
    btn.className = 'pay-channel-btn py-2 text-xs font-medium rounded-lg border border-gray-200 bg-white text-gray-600 hover:bg-gray-50 flex items-center justify-center';
  });
  if (btnEl) {
    btnEl.className = 'pay-channel-btn py-2 text-xs font-bold rounded-lg border-2 border-brand-coral bg-brand-coral-soft text-brand-coral flex items-center justify-center gap-1 shadow-sm';
  }
  const destAcc = document.getElementById('channelDestAccount');
  if (destAcc) {
    destAcc.textContent = channelName.indexOf('BDO') !== -1 ? 'BDO-7721-0048-91' : '0917-882-9402';
  }
}

function handlePaymentProofSelected(inputEl) {
  if (!inputEl || !inputEl.files || !inputEl.files[0]) return;
  const file = inputEl.files[0];
  const lbl = document.getElementById('paymentProofLabel');
  const meta = document.getElementById('paymentProofMeta');
  const dz = document.getElementById('paymentProofDropzone');
  const iconBox = document.getElementById('paymentProofIconBox');
  const badge = document.getElementById('paymentProofActionBadge');
  const sizeKb = Math.max(1, Math.round(file.size / 1024));
  const sizeLabel = sizeKb >= 1024 ? (sizeKb / 1024).toFixed(1) + ' MB' : sizeKb + ' KB';

  if (lbl) {
    lbl.textContent = file.name;
    lbl.className = 'font-bold text-brand-dark font-mono truncate';
  }
  if (meta) meta.textContent = sizeLabel + ' • Ready to submit';
  if (dz) dz.className = 'border border-brand-green/40 bg-brand-green-light/40 hover:bg-brand-green-light/60 rounded-xl p-3 flex items-center justify-between cursor-pointer transition-colors';
  if (iconBox) iconBox.className = 'w-8 h-8 rounded bg-brand-green text-white flex items-center justify-center shrink-0';
  if (badge) badge.textContent = 'Replace';
}
</script>
</body></html>

