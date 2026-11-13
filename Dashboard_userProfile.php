<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/adoption_flow.php';
require_once __DIR__ . '/database/db.php';

// Restore user application and milestone state from database
$loggedInUser = trim((string)($_SESSION['loggedInUser'] ?? ''));
if ($loggedInUser === '') {
    $_SESSION['login_required_notice'] = 'Please log in or sign in to your Adoptly account to view your adopter dashboard.';
    header('Location: php/log_in.php?msg=login_required');
    exit;
}
db_restore_user_session($loggedInUser);

$flow = get_adoption_milestone_state();
$isSubmitted = $flow['is_submitted'];
$stage = $flow['stage'];
$decision = $flow['decision'];
$stage3Url = $flow['stage3_url'];

// Adopter profile details (from session or real signed in user)
$adopter = $_SESSION['adopter_profile_draft'] ?? ($_SESSION['adopter_profile'] ?? []);
$firstName = trim((string)($adopter['first_name'] ?? ''));
$lastName = trim((string)($adopter['last_name'] ?? ''));
$userName = trim((string)($_SESSION['full_name'] ?? ''));
if ($userName === '' && ($firstName !== '' || $lastName !== '')) {
    $userName = trim($firstName . ' ' . $lastName);
}
if ($userName === '') {
    $userName = trim((string)($_SESSION['adoptly']['answers']['full_name'] ?? ''));
}
if ($userName === '') {
    $userName = trim((string)($_SESSION['loggedInUser'] ?? 'New Adopter'));
}

$userInitials = compute_user_initials($firstName, $lastName, $userName);

// Target Pet details
$targetPetName = $_SESSION['adoptly']['answers']['target_pet'] ?? ($_SESSION['target_pet'] ?? 'Bella');
if (empty($targetPetName)) $targetPetName = 'Bella';
$targetPetPhoto = db_resolve_pet_photo($targetPetName, false);
?>
<!DOCTYPE html><html class="h-full bg-[#FCF9F8] stitch-anim-fade-in" lang="en" style=""><head>
<meta charset="utf-8">
<meta content="width=device-width, initial-scale=1.0" name="viewport">
<title>Application Progress | Adopter Dashboard - Adoptly</title>
<!-- Google Fonts: Poppins & Plus Jakarta Sans -->
<link href="https://fonts.googleapis.com" rel="preconnect">
<link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,400&amp;family=Poppins:ital,wght@0,400;0,500;0,600;0,700;0,800;1,400&amp;display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet">
<!-- Tailwind CSS v3 with Forms & Container Queries -->
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            brand: {
              coral: '#E05A4F',
              'coral-hover': '#cf4f44',
              'coral-soft': '#FFE1DD',
              'warm-beige': '#F7E9D7',
              dark: '#1F1F1F',
              bg: '#FCF9F8',
              border: '#EAE5E3',
              green: '#4CAF50',
              'green-light': '#E8F5E9'
            }
          },
          fontFamily: {
            sans: ['"Plus Jakarta Sans"', 'system-ui', 'sans-serif'],
            display: ['Poppins', '"Plus Jakarta Sans"', 'sans-serif'],
          }
        }
      }
    }
  </script>
<style>
    body {
      font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
      color: #1F1F1F;
      background-color: #FCF9F8;
      -webkit-font-smoothing: antialiased;
    }
    .font-display {
      font-family: 'Poppins', sans-serif;
    }
    .material-symbols-outlined {
      font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
    }
    .material-symbols-outlined.filled {
      font-variation-settings: 'FILL' 1;
    }
  </style>
</head>
<body class="flex flex-col min-h-screen text-[#1F1F1F] bg-[#FCF9F8] antialiased w-full">
<div id="navbar-placeholder"></div>
<!-- BEGIN: BreadcrumbNavigation -->
<div class="border-b border-[#EAE5E3] bg-white/60 backdrop-blur-xs">
<nav aria-label="Breadcrumb" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5 w-full">
<ol class="flex items-center space-x-2 text-xs text-neutral-500 font-medium">
<li class=""><a class="hover:text-[#E05A4F] transition-colors" href="Welcome_page.php">Home</a></li>
<li class=""><span class="text-neutral-300">/</span></li>
<li class=""><a class="hover:text-[#E05A4F] transition-colors" href="Dashboard_userProfile.php">Dashboard</a></li>
<li class=""><span class="text-neutral-300">/</span></li>
<li class=""><a class="hover:text-[#E05A4F] transition-colors" href="Resume_profile.php">Account Settings</a></li>
<li class=""><span class="text-neutral-300">/</span></li>
<li aria-current="page" class="text-neutral-900 font-semibold">Application Progress</li>
</ol>
</nav>
</div>
<!-- END: BreadcrumbNavigation -->
<!-- BEGIN: MainContentArea -->
<main class="flex-grow max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full flex-1">
<div class="flex flex-col lg:flex-row gap-6 items-start w-full">
<!-- LEFT SIDEBAR -->
<aside class="w-full lg:w-56 flex-shrink-0 flex flex-col gap-5">
<!-- Profile Mini Header Card -->
<div class="bg-white rounded-2xl border border-[#EAE5E3] p-4 shadow-sm flex flex-col gap-3">
<div class="flex items-center gap-3 pb-3 border-b border-[#EAE5E3]">
<div class="w-10 h-10 rounded-full border border-[#F8B7B0] bg-[#FFE1DD] flex items-center justify-center text-[#E05A4F] font-bold text-sm flex-shrink-0">
              <?= htmlspecialchars($userInitials) ?>
            </div>
<div class="flex flex-col min-w-0">
<span class="font-bold text-neutral-900 text-sm truncate"><?= htmlspecialchars($userName) ?></span>
<span class="text-neutral-400 text-xs flex items-center gap-1.5">
<span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> ID #AD-84091
              </span>
</div>
</div>
<div class="px-2 pt-1">
<span class="text-[10px] font-bold text-neutral-400 uppercase tracking-wider block">NAVIGATION MENU</span>
</div>
<!-- Navigation Items -->
<nav aria-label="Adopter Account Navigation" class="flex flex-col gap-1">
<!-- Applicant's Personal Information -->
<a class="flex items-center justify-between px-3 py-2 rounded-xl text-neutral-700 hover:bg-[#FCF9F8] transition-all text-xs font-medium" href="Resume_profile.php">
<span class="truncate">Applicant's Personal Information</span>
<span class="w-4 h-4 rounded-full bg-[#E8F5E9] text-emerald-600 flex items-center justify-center text-[10px] font-bold flex-shrink-0">✓</span>
</a>
<!-- Adoption Information -->
<a class="flex items-center justify-between px-3 py-2 rounded-xl text-neutral-700 hover:bg-[#FCF9F8] transition-all text-xs font-medium" href="php/Adoption_information.php">
<span class="truncate">Adoption Information</span>
<span class="w-4 h-4 rounded-full bg-[#E8F5E9] text-emerald-600 flex items-center justify-center text-[10px] font-bold flex-shrink-0">✓</span>
</a>
<!-- Household Information -->
<a class="flex items-center justify-between px-3 py-2 rounded-xl text-neutral-700 hover:bg-[#FCF9F8] transition-all text-xs font-medium" href="Household.php">
<span class="truncate">Household Information</span>
<span class="w-4 h-4 rounded-full bg-[#E8F5E9] text-emerald-600 flex items-center justify-center text-[10px] font-bold flex-shrink-0">✓</span>
</a>
<!-- Security -->
<a class="flex items-center justify-between px-3 py-2 rounded-xl text-neutral-700 hover:bg-[#FCF9F8] transition-all text-xs font-medium" href="Security.php">
<span class="truncate">Security</span>
<span class="w-4 h-4 rounded-full bg-[#E8F5E9] text-emerald-600 flex items-center justify-center text-[10px] font-bold flex-shrink-0">✓</span>
</a>
<!-- Requirements & Eligibility -->
<a class="flex items-center justify-between px-3 py-2 rounded-xl text-neutral-700 hover:bg-[#FCF9F8] transition-all text-xs font-medium" href="php/requirements.php">
<span class="truncate">Requirements &amp; Eligibility</span>
<span class="w-4 h-4 rounded-full bg-[#E8F5E9] text-emerald-600 flex items-center justify-center text-[10px] font-bold flex-shrink-0">✓</span>
</a>
<!-- Dashboard (Active) -->
<a class="flex items-center justify-between px-3.5 py-2.5 rounded-xl bg-[#E05A4F] text-white font-semibold text-xs shadow-sm transition-all" href="Dashboard_userProfile.php">
<div class="flex items-center gap-2">
<span class="w-1.5 h-1.5 rounded-full bg-white"></span>
<span class="">Dashboard</span>
</div>
<span class="material-symbols-outlined text-white text-[16px]">chevron_right</span>
</a>
<div class="my-1.5 border-t border-[#EAE5E3]"></div>
<!-- Sign Out -->
<a class="flex items-center gap-2 px-3 py-2 rounded-xl text-red-600 hover:bg-red-50/70 transition-all text-xs font-medium" href="php/sign_out.php">
<span class="material-symbols-outlined text-[16px]">logout</span>
<span class="">Sign Out</span>
</a>
</nav>
</div>
<!-- Why Shelters Ask This Card -->
<div class="rounded-xl bg-[#FCF9F8] border border-[#EAE5E3] p-4 flex flex-col gap-2">
<div class="flex items-center gap-1.5 text-neutral-800">
<span class="material-symbols-outlined filled text-[#E05A4F] text-[18px]">help</span>
<span class="font-display font-bold text-xs">Why Shelters Ask This</span>
</div>
<p class="text-[11px] leading-relaxed text-neutral-600">
            Certified shelters use verified profiles to prioritize applications, match temperaments correctly, and expedite safe home placements.
          </p>
<a class="inline-flex items-center gap-1 text-[11px] font-bold text-[#E05A4F] hover:text-[#cf4f44] transition-colors mt-1" href="#shelter-standards">
<span class="">Read Partner Verification Standards</span>
<span class="material-symbols-outlined text-[13px]">arrow_forward</span>
</a>
</div>
</aside>
<!-- RIGHT MAIN AREA -->
<section class="flex-1 min-w-0 w-full flex flex-col gap-6">
<!-- Top Header & Pipeline Badge -->
<div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
<div class="flex flex-col gap-2">
<div>
<span class="inline-flex items-center gap-1.5 bg-[#FFE1DD] text-[#E05A4F] text-[11px] font-bold px-3 py-1 rounded-full uppercase tracking-wider">
<span class="w-1.5 h-1.5 rounded-full bg-[#E05A4F]"></span>
                ADOPTER PROFILE CENTER • APPLICATION STATUS
              </span>
</div>
<h1 class="font-display font-bold text-2xl text-neutral-900 tracking-tight">Adoption Progress Tracker</h1>
<p class="text-xs text-neutral-600 max-w-2xl leading-relaxed">
              Track real-time progress for your active adoption applications, review next milestones, and submit required verification documents.
            </p>
</div>
<div class="inline-flex items-center gap-2 bg-neutral-100 border border-[#EAE5E3] px-3.5 py-1.5 rounded-full self-start md:self-auto">
<?php if (!$isSubmitted): ?>
  <span class="w-2 h-2 rounded-full bg-neutral-400"></span>
  <span class="text-xs font-semibold text-neutral-600">Pending Application Form</span>
<?php elseif ($stage === 1): ?>
  <span class="w-2 h-2 rounded-full bg-[#E05A4F] animate-pulse"></span>
  <span class="text-xs font-bold text-[#E05A4F]">Stage 01: Application Sent &amp; In Review</span>
<?php elseif ($stage === 2): ?>
  <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
  <span class="text-xs font-bold text-amber-700">Stage 02: Virtual Meet &amp; Greet Active</span>
<?php elseif ($decision === 'rejected'): ?>
  <span class="w-2 h-2 rounded-full bg-rose-500"></span>
  <span class="text-xs font-bold text-rose-700">Stage 03: Decision Notice (Rejected)</span>
<?php else: ?>
  <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
  <span class="text-xs font-bold text-emerald-700">Stage 03: Home Match &amp; Handover (Approved)</span>
<?php endif; ?>
</div>
</div>
<?php if (!$isSubmitted): ?>
<!-- Informative Notice Banner (Not Applied Yet) -->
<div class="rounded-xl bg-amber-50/80 border border-amber-200/90 p-4 text-xs text-amber-900 flex items-start space-x-3 shadow-xs">
<span class="material-symbols-outlined filled text-amber-600 text-[20px] flex-shrink-0 mt-0.5">lightbulb</span>
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 w-full">
<p class="leading-relaxed text-amber-950">
<strong class="font-bold text-amber-900">Notice:</strong> This dashboard is designed specifically to display and track your live adoption application progress. You need to apply to adopt a pet first by submitting <a href="Adoption_process_form.php?new=1" class="underline font-bold text-[#E05A4F]">Adoption_process_form.php</a> before any tracking features, timeline updates, or status details will appear here.
</p>
<a class="flex-shrink-0 font-bold text-[#E05A4F] hover:text-[#cf4f44] transition-colors flex items-center gap-1 text-xs whitespace-nowrap" href="Adoption_process_form.php?new=1">
<span class="">Fill Application Form</span>
<span class="material-symbols-outlined text-[14px]">arrow_forward</span>
</a>
</div>
</div>
<!-- Empty State Hero Card -->
<div class="bg-white rounded-2xl border border-[#EAE5E3] p-8 md:p-10 text-center shadow-sm relative overflow-hidden">
<!-- Ambient background halos -->
<div class="absolute -right-16 -top-16 w-56 h-56 rounded-full bg-[#FFE1DD]/40 blur-3xl pointer-events-none"></div>
<div class="absolute -left-16 -bottom-16 w-56 h-56 rounded-full bg-[#F7E9D7]/40 blur-3xl pointer-events-none"></div>
<!-- Illustrative Icon Halo -->
<div class="w-20 h-20 bg-[#FFE1DD] text-[#E05A4F] rounded-full mx-auto flex items-center justify-center mb-4 relative shadow-inner">
<svg class="w-10 h-10 text-[#E05A4F]" fill="currentColor" viewBox="0 0 24 24">
<circle cx="5" cy="8" r="2.2"></circle>
<circle cx="19" cy="8" r="2.2"></circle>
<circle cx="9.5" cy="4" r="2.2"></circle>
<circle cx="14.5" cy="4" r="2.2"></circle>
<path d="M5.5 14c0-3.5 3-6 6.5-6s6.5 2.5 6.5 6c0 2.5-2 4.5-6.5 4.5S5.5 16.5 5.5 14z"></path>
</svg>
<span class="absolute -bottom-1 -right-1 bg-white text-[#E05A4F] w-6 h-6 rounded-full shadow border border-[#FFE1DD] flex items-center justify-center">
<span class="material-symbols-outlined filled text-[13px]">favorite</span>
</span>
</div>
<h2 class="font-display font-bold text-xl text-neutral-900 mb-2">No Active Applications Found</h2>
<p class="max-w-lg mx-auto text-xs text-neutral-600 mb-6 leading-relaxed">
            You haven't applied to adopt a pet yet. Ready to start your journey? Fill out the adoption process form, or browse our adoptable animals, and return here anytime to monitor your application progress, scheduled interviews, and final approval!
          </p>
<div class="flex flex-col sm:flex-row items-center justify-center gap-3">
<a class="px-6 py-2.5 rounded-full bg-[#E05A4F] hover:bg-[#cf4f44] text-white font-bold text-xs shadow-sm transition inline-flex items-center space-x-2" href="Adoption_process_form.php?new=1">
<span class="material-symbols-outlined text-[16px]">edit_document</span>
<span class="">Fill Adoption Process Form</span>
</a>
<a class="px-5 py-2.5 rounded-full bg-neutral-100 hover:bg-neutral-200 text-neutral-800 font-bold text-xs transition inline-flex items-center space-x-1.5" href="Html/Browse_page.html">
<span class="material-symbols-outlined text-[16px]">pets</span>
<span class="">Browse Available Pets</span>
</a>
<a class="px-4 py-2.5 rounded-full border border-[#EAE5E3] hover:border-neutral-400 bg-white text-[#E05A4F] font-bold text-xs transition inline-flex items-center space-x-1.5" href="Html/heart.html">
<span class="material-symbols-outlined filled text-[15px]">favorite</span>
<span class="">Check Saved Pets (4)</span>
</a>
</div>
</div>
<?php else: ?>
<!-- Active Application Hero Card -->
<div class="bg-white rounded-2xl border border-[#EAE5E3] p-6 md:p-8 shadow-sm relative overflow-hidden">
<div class="absolute -right-16 -top-16 w-56 h-56 rounded-full bg-[#FFE1DD]/30 blur-3xl pointer-events-none"></div>
<div class="flex flex-col md:flex-row md:items-center justify-between gap-6 relative z-10">
  <div class="flex items-center gap-4">
    <div class="relative w-18 h-18 sm:w-20 sm:h-20 rounded-2xl overflow-hidden bg-neutral-100 border border-neutral-200 flex-shrink-0 shadow-sm">
      <img src="<?= htmlspecialchars($targetPetPhoto) ?>" alt="<?= htmlspecialchars($targetPetName) ?>" class="w-full h-full object-cover" loading="lazy" decoding="async">
      <span class="absolute bottom-1 right-1 bg-neutral-900/80 text-white text-[9px] font-bold px-1.5 py-0.5 rounded">RESCUE</span>
    </div>
    <div class="space-y-1">
      <div class="flex items-center gap-2">
        <h2 class="font-display font-bold text-lg text-neutral-900"><?= htmlspecialchars($targetPetName) ?></h2>
        <span class="text-[10px] font-bold bg-[#FFE1DD] text-[#E05A4F] px-2 py-0.5 rounded-full">Ref: #AD-92841</span>
      </div>
      <p class="text-xs text-neutral-600">Current Milestone: 
        <strong class="text-neutral-900">
          <?php if ($stage === 1): ?>
            Stage 01: Application Sent &amp; Review (Staff Screening)
          <?php elseif ($stage === 2): ?>
            Stage 02: Virtual Meet &amp; Greet (Consultation Scheduled)
          <?php elseif ($decision === 'rejected'): ?>
            Stage 03: Decision Concluded (Application Rejected)
          <?php else: ?>
            Stage 03: Final Home Match &amp; Handover (Approved by Admin)
          <?php endif; ?>
        </strong>
      </p>
      <div class="flex items-center gap-4 text-[11px] text-neutral-400">
        <span>Applicant: <strong class="text-neutral-700"><?= htmlspecialchars($userName) ?></strong></span>
        <span>•</span>
        <span>Shelter: <strong class="text-neutral-700">Austin Animal Center</strong></span>
      </div>
    </div>
  </div>
  <div class="flex flex-wrap items-center gap-2.5">
    <?php if ($stage === 1): ?>
      <a href="Dashboard_applicationReview.php" class="px-5 py-2.5 rounded-xl bg-[#E05A4F] hover:bg-[#cf4f44] text-white font-bold text-xs shadow-sm transition inline-flex items-center gap-1.5">
        <span class="material-symbols-outlined text-[16px]">visibility</span>
        <span>Open Stage 01 Review</span>
      </a>
    <?php elseif ($stage === 2): ?>
      <a href="Dashboard_Meet&Greet.php" class="px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white font-bold text-xs shadow-sm transition inline-flex items-center gap-1.5">
        <span class="material-symbols-outlined text-[16px]">video_call</span>
        <span>Open Stage 02 Meet &amp; Greet</span>
      </a>
    <?php else: ?>
      <a href="<?= htmlspecialchars($stage3Url) ?>" class="px-5 py-2.5 rounded-xl <?= ($decision === 'rejected') ? 'bg-rose-600 hover:bg-rose-700' : 'bg-emerald-600 hover:bg-emerald-700' ?> text-white font-bold text-xs shadow-sm transition inline-flex items-center gap-1.5">
        <span class="material-symbols-outlined text-[16px]"><?= ($decision === 'rejected') ? 'visibility' : 'celebration' ?></span>
        <span>Open Stage 03 Decision Notice</span>
      </a>
    <?php endif; ?>
    <a href="Html/Browse_page.html" class="px-4 py-2.5 rounded-xl border border-[#EAE5E3] hover:border-neutral-400 bg-white text-neutral-700 font-bold text-xs transition inline-flex items-center gap-1.5">
      <span class="material-symbols-outlined text-[16px]">pets</span>
      <span>Browse More Pets</span>
    </a>
  </div>
</div>
</div>
<?php endif; ?>
<!-- 3-Step Unlock Preview Grid -->
<div class="flex flex-col gap-3">
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
  <div>
    <h3 class="font-display font-bold text-sm text-neutral-800">What Unlocks on This Dashboard Once You Apply</h3>
    <p class="text-xs text-neutral-500">
      <?php if (!$isSubmitted): ?>
        Locked Preview: Complete and submit the adoption process form to unlock Stage 01.
      <?php elseif ($stage === 1): ?>
        <strong class="text-[#E05A4F]">Stage 01 is unlocked!</strong> Click "Application Sent &amp; Review" to view real-time clearance.
      <?php elseif ($stage === 2): ?>
        <strong class="text-amber-600">Stage 02 is unlocked!</strong> Click "Virtual Meet &amp; Greet" to access the consultation hub.
      <?php elseif ($decision === 'rejected'): ?>
        <strong class="text-rose-600">Stage 03 is unlocked!</strong> Click below to review the decision notice.
      <?php else: ?>
        <strong class="text-emerald-600">Stage 03 is unlocked!</strong> Approved by Admin! Click to proceed with handover.
      <?php endif; ?>
    </p>
  </div>
  <!-- Interactive Stage Simulator for Testing & Grading -->
  <div class="flex flex-wrap items-center gap-1 p-1 bg-neutral-100 rounded-lg text-[10px] text-neutral-600">
    <span class="px-1.5 font-bold text-neutral-400 uppercase">Test Stage:</span>
    <a href="?stage=0" class="px-2 py-0.5 rounded <?= (!$isSubmitted || $stage === 0) ? 'bg-neutral-800 text-white font-bold shadow-xs' : 'bg-white hover:bg-neutral-200 text-neutral-700' ?>">Locked</a>
    <a href="?stage=1" class="px-2 py-0.5 rounded <?= ($isSubmitted && $stage === 1) ? 'bg-[#E05A4F] text-white font-bold shadow-xs' : 'bg-white hover:bg-neutral-200 text-neutral-700' ?>">Stage 1</a>
    <a href="?stage=2" class="px-2 py-0.5 rounded <?= ($isSubmitted && $stage === 2) ? 'bg-amber-600 text-white font-bold shadow-xs' : 'bg-white hover:bg-neutral-200 text-neutral-700' ?>">Stage 2</a>
    <a href="?stage=3_approved" class="px-2 py-0.5 rounded <?= ($isSubmitted && $stage === 3 && $decision !== 'rejected') ? 'bg-emerald-600 text-white font-bold shadow-xs' : 'bg-white hover:bg-neutral-200 text-neutral-700' ?>">Stage 3 (Approved)</a>
    <a href="?stage=3_rejected" class="px-2 py-0.5 rounded <?= ($isSubmitted && $stage === 3 && $decision === 'rejected') ? 'bg-rose-600 text-white font-bold shadow-xs' : 'bg-white hover:bg-neutral-200 text-neutral-700' ?>">Stage 3 (Rejected)</a>
  </div>
</div>
<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
<!-- Stage 1 -->
<?php if ($flow['stage1_unlocked']): ?>
<a href="Dashboard_applicationReview.php" class="rounded-xl border-2 <?= ($stage === 1) ? 'border-[#E05A4F] bg-white ring-2 ring-[#FFE1DD]' : 'border-emerald-500 bg-white' ?> p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition flex flex-col justify-between group">
<div class="flex flex-col gap-3">
<div class="flex items-center justify-between">
<span class="text-[10px] font-bold <?= ($stage === 1) ? 'text-[#E05A4F] bg-[#FFE1DD]' : 'text-emerald-700 bg-emerald-50' ?> px-2 py-0.5 rounded-full uppercase tracking-wider">
<?= ($stage === 1) ? 'STAGE 01 • ACTIVE IN REVIEW' : 'STAGE 01 • COMPLETED' ?>
</span>
<span class="material-symbols-outlined <?= ($stage === 1) ? 'text-[#E05A4F]' : 'text-emerald-600' ?> text-[18px] group-hover:translate-x-1 transition-transform">
<?= ($stage === 1) ? 'arrow_forward' : 'check_circle' ?>
</span>
</div>
<div class="w-9 h-9 rounded-full <?= ($stage === 1) ? 'bg-[#FFE1DD] text-[#E05A4F]' : 'bg-[#E8F5E9] text-emerald-600' ?> flex items-center justify-center">
<span class="material-symbols-outlined text-[20px]">assignment_turned_in</span>
</div>
<div>
<h4 class="font-display font-bold text-xs text-neutral-900 group-hover:text-[#E05A4F] transition-colors">Application Sent &amp; Review</h4>
<p class="text-xs text-neutral-500 leading-relaxed mt-1">
Track document verification, shelter staff triage, and background clearances in real time with timestamped status logs.
</p>
</div>
</div>
<div class="mt-4 pt-3 border-t border-neutral-100 flex items-center justify-between text-[11px]">
<div class="w-20 bg-neutral-100 h-1 rounded-full overflow-hidden">
<div class="<?= ($stage === 1) ? 'bg-[#E05A4F] w-1/2' : 'bg-emerald-500 w-full' ?> h-full"></div>
</div>
<span class="flex items-center gap-1 font-bold <?= ($stage === 1) ? 'text-[#E05A4F]' : 'text-emerald-600' ?>">
<?= ($stage === 1) ? 'Open Review Hub →' : 'Completed ✓' ?>
</span>
</div>
</a>
<?php else: ?>
<div class="rounded-xl border border-[#EAE5E3] bg-[#FCF9F8] p-5 shadow-xs relative flex flex-col justify-between opacity-70 select-none">
<div class="flex flex-col gap-3">
<div class="flex items-center justify-between">
<span class="text-[10px] font-bold text-neutral-400 uppercase tracking-wider">STAGE 01 PREVIEW</span>
<span class="material-symbols-outlined text-neutral-400 text-[18px]">lock</span>
</div>
<div class="w-9 h-9 rounded-full bg-neutral-100 text-neutral-400 flex items-center justify-center">
<span class="material-symbols-outlined text-[20px]">assignment_turned_in</span>
</div>
<div>
<h4 class="font-display font-bold text-xs text-neutral-600">Application Sent &amp; Review</h4>
<p class="text-xs text-neutral-400 leading-relaxed mt-1">
Track document verification, shelter staff triage, and background clearances in real time with timestamped status logs.
</p>
</div>
</div>
<div class="mt-4 pt-3 border-t border-neutral-100 flex items-center justify-between text-[11px] text-neutral-400">
<div class="w-20 bg-neutral-100 h-1 rounded-full overflow-hidden">
<div class="bg-neutral-300 w-0 h-full"></div>
</div>
<span class="flex items-center gap-1 font-medium"><span class="material-symbols-outlined text-[13px]">lock</span> Locked (Submit Form)</span>
</div>
</div>
<?php endif; ?>
<!-- Stage 2 -->
<?php if ($flow['stage2_unlocked']): ?>
<a href="Dashboard_Meet&Greet.php" class="rounded-xl border-2 <?= ($stage === 2) ? 'border-amber-500 bg-white ring-2 ring-amber-100' : 'border-emerald-500 bg-white' ?> p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition flex flex-col justify-between group">
<div class="flex flex-col gap-3">
<div class="flex items-center justify-between">
<span class="text-[10px] font-bold <?= ($stage === 2) ? 'text-amber-800 bg-[#F7E9D7]' : 'text-emerald-700 bg-emerald-50' ?> px-2 py-0.5 rounded-full uppercase tracking-wider">
<?= ($stage === 2) ? 'STAGE 02 • SCHEDULED' : 'STAGE 02 • COMPLETED' ?>
</span>
<span class="material-symbols-outlined <?= ($stage === 2) ? 'text-amber-600' : 'text-emerald-600' ?> text-[18px] group-hover:translate-x-1 transition-transform">
<?= ($stage === 2) ? 'arrow_forward' : 'check_circle' ?>
</span>
</div>
<div class="w-9 h-9 rounded-full <?= ($stage === 2) ? 'bg-[#F7E9D7] text-neutral-800' : 'bg-[#E8F5E9] text-emerald-600' ?> flex items-center justify-center">
<span class="material-symbols-outlined text-[20px]">video_call</span>
</div>
<div>
<h4 class="font-display font-bold text-xs text-neutral-900 group-hover:text-amber-600 transition-colors">Virtual Meet &amp; Greet</h4>
<p class="text-xs text-neutral-500 leading-relaxed mt-1">
View interview availability slots, lock counselor dates, and launch video room links directly from your dashboard hub.
</p>
</div>
</div>
<div class="mt-4 pt-3 border-t border-neutral-100 flex items-center justify-between text-[11px]">
<div class="w-20 bg-neutral-100 h-1 rounded-full overflow-hidden">
<div class="<?= ($stage === 2) ? 'bg-amber-500 w-2/3' : 'bg-emerald-500 w-full' ?> h-full"></div>
</div>
<span class="flex items-center gap-1 font-bold <?= ($stage === 2) ? 'text-amber-700' : 'text-emerald-600' ?>">
<?= ($stage === 2) ? 'Open Meet & Greet Hub →' : 'Completed ✓' ?>
</span>
</div>
</a>
<?php else: ?>
<div class="rounded-xl border border-[#EAE5E3] bg-[#FCF9F8] p-5 shadow-xs relative flex flex-col justify-between opacity-70 select-none">
<div class="flex flex-col gap-3">
<div class="flex items-center justify-between">
<span class="text-[10px] font-bold text-neutral-400 uppercase tracking-wider">STAGE 02 PREVIEW</span>
<span class="material-symbols-outlined text-neutral-400 text-[18px]">lock</span>
</div>
<div class="w-9 h-9 rounded-full bg-neutral-100 text-neutral-400 flex items-center justify-center">
<span class="material-symbols-outlined text-[20px]">video_call</span>
</div>
<div>
<h4 class="font-display font-bold text-xs text-neutral-600">Virtual Meet &amp; Greet</h4>
<p class="text-xs text-neutral-400 leading-relaxed mt-1">
View interview availability slots, lock counselor dates, and launch video room links directly from your dashboard hub.
</p>
</div>
</div>
<div class="mt-4 pt-3 border-t border-neutral-100 flex items-center justify-between text-[11px] text-neutral-400">
<div class="w-20 bg-neutral-100 h-1 rounded-full overflow-hidden">
<div class="bg-neutral-300 w-0 h-full"></div>
</div>
<span class="flex items-center gap-1 font-medium"><span class="material-symbols-outlined text-[13px]">lock</span> Locked</span>
</div>
</div>
<?php endif; ?>
<!-- Stage 3 -->
<?php if ($flow['stage3_unlocked']): ?>
<?php if ($decision === 'rejected'): ?>
<a href="Dashboard_Rejected.php" class="rounded-xl border-2 border-rose-500 bg-white ring-2 ring-rose-100 p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition flex flex-col justify-between group">
<div class="flex flex-col gap-3">
<div class="flex items-center justify-between">
<span class="text-[10px] font-bold text-rose-700 bg-rose-100 px-2 py-0.5 rounded-full uppercase tracking-wider">
STAGE 03 • DECISION NOTICE
</span>
<span class="material-symbols-outlined text-rose-600 text-[18px] group-hover:translate-x-1 transition-transform">
arrow_forward
</span>
</div>
<div class="w-9 h-9 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center">
<span class="material-symbols-outlined text-[20px]">cancel</span>
</div>
<div>
<h4 class="font-display font-bold text-xs text-neutral-900 group-hover:text-rose-600 transition-colors">Home Match &amp; Handover</h4>
<p class="text-xs text-neutral-500 leading-relaxed mt-1">
Application review concluded. View shelter feedback and explore alternative matching rescues.
</p>
</div>
</div>
<div class="mt-4 pt-3 border-t border-neutral-100 flex items-center justify-between text-[11px]">
<div class="w-20 bg-neutral-100 h-1 rounded-full overflow-hidden">
<div class="bg-rose-500 w-full h-full"></div>
</div>
<span class="flex items-center gap-1 font-bold text-rose-600">
View Decision Notice →
</span>
</div>
</a>
<?php else: ?>
<a href="Dashboard_successfulApplication.php" class="rounded-xl border-2 border-emerald-500 bg-white ring-2 ring-emerald-100 p-5 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition flex flex-col justify-between group">
<div class="flex flex-col gap-3">
<div class="flex items-center justify-between">
<span class="text-[10px] font-bold text-emerald-800 bg-[#E8F5E9] px-2 py-0.5 rounded-full uppercase tracking-wider">
STAGE 03 • APPROVED BY ADMIN
</span>
<span class="material-symbols-outlined text-emerald-600 text-[18px] group-hover:translate-x-1 transition-transform">
arrow_forward
</span>
</div>
<div class="w-9 h-9 rounded-full bg-[#E8F5E9] text-emerald-700 flex items-center justify-center">
<span class="material-symbols-outlined text-[20px]">celebration</span>
</div>
<div>
<h4 class="font-display font-bold text-xs text-neutral-900 group-hover:text-emerald-600 transition-colors">Home Match &amp; Handover</h4>
<p class="text-xs text-neutral-500 leading-relaxed mt-1">
Review digital contract signing, settle medical fees, and schedule safe facility pickup or shelter handover.
</p>
</div>
</div>
<div class="mt-4 pt-3 border-t border-neutral-100 flex items-center justify-between text-[11px]">
<div class="w-20 bg-neutral-100 h-1 rounded-full overflow-hidden">
<div class="bg-emerald-500 w-full h-full"></div>
</div>
<span class="flex items-center gap-1 font-bold text-emerald-600">
Finalize Adoption →
</span>
</div>
</a>
<?php endif; ?>
<?php else: ?>
<div class="rounded-xl border border-[#EAE5E3] bg-[#FCF9F8] p-5 shadow-xs relative flex flex-col justify-between opacity-70 select-none">
<div class="flex flex-col gap-3">
<div class="flex items-center justify-between">
<span class="text-[10px] font-bold text-neutral-400 uppercase tracking-wider">STAGE 03 PREVIEW</span>
<span class="material-symbols-outlined text-neutral-400 text-[18px]">lock</span>
</div>
<div class="w-9 h-9 rounded-full bg-neutral-100 text-neutral-400 flex items-center justify-center">
<span class="material-symbols-outlined text-[20px]">home_pin</span>
</div>
<div>
<h4 class="font-display font-bold text-xs text-neutral-600">Home Match &amp; Handover</h4>
<p class="text-xs text-neutral-400 leading-relaxed mt-1">
Review digital contract signing, settle medical fees, and schedule safe facility pickup or shelter handover.
</p>
</div>
</div>
<div class="mt-4 pt-3 border-t border-neutral-100 flex items-center justify-between text-[11px] text-neutral-400">
<div class="w-20 bg-neutral-100 h-1 rounded-full overflow-hidden">
<div class="bg-neutral-300 w-0 h-full"></div>
</div>
<span class="flex items-center gap-1 font-medium"><span class="material-symbols-outlined text-[13px]">lock</span> Locked</span>
</div>
</div>
<?php endif; ?>
</div>
</div>
<!-- Fast-Track Placement Section -->
<div class="flex flex-col gap-3 mt-2">
<div class="flex items-center justify-between">
<div>
<span class="text-[10px] font-bold text-[#E05A4F] uppercase tracking-wider block">FAST-TRACK PLACEMENT</span>
<h3 class="font-display font-bold text-base text-neutral-900">Popular Rescue Pets Ready for You</h3>
</div>
<a class="text-xs font-bold text-[#E05A4F] hover:text-[#cf4f44] transition-colors flex items-center gap-0.5" href="Html/Browse_page.html">
<span class="">Explore All Pets</span>
<span class="material-symbols-outlined text-[16px]">chevron_right</span>
</a>
</div>
<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
<!-- Pet 1: Bella -->
<div class="bg-white rounded-2xl border border-[#EAE5E3] p-4 shadow-sm hover:shadow-md transition flex flex-col justify-between">
<div class="flex flex-col gap-3">
<div class="relative w-full h-44 rounded-xl overflow-hidden bg-neutral-100">
<img src="photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg" alt="Bella" class="w-full h-full object-cover" loading="lazy" decoding="async">
<span class="absolute top-2.5 right-2.5 bg-white/90 backdrop-blur-xs p-1.5 rounded-full text-[#E05A4F] shadow-sm flex items-center justify-center">
<span class="material-symbols-outlined filled text-[16px]">favorite</span>
</span>
<span class="absolute bottom-2.5 left-2.5 bg-neutral-900/70 backdrop-blur-xs text-white text-[10px] font-medium px-2 py-0.5 rounded-full">
                    Brooklyn Shelter
                  </span>
</div>
<div class="flex items-center justify-between">
<div>
<h4 class="font-display font-bold text-sm text-neutral-900">Bella</h4>
<p class="text-[11px] text-neutral-500">Golden Retriever Mix • 2 yrs</p>
</div>
<span class="bg-[#E8F5E9] text-emerald-800 font-bold text-[10px] px-2 py-0.5 rounded-full">Ready</span>
</div>
<div class="flex flex-wrap gap-1">
<span class="bg-neutral-100 text-neutral-600 text-[10px] font-medium px-2 py-0.5 rounded-md">Good with Kids</span>
<span class="bg-neutral-100 text-neutral-600 text-[10px] font-medium px-2 py-0.5 rounded-md">Vaccinated</span>
</div>
</div>
<div class="grid grid-cols-2 gap-2 mt-4 pt-3 border-t border-neutral-100">
<a class="inline-flex items-center justify-center text-xs font-semibold py-2 px-3 rounded-xl bg-neutral-100 hover:bg-neutral-200 text-neutral-800 transition" href="Pet_details.php?pet=Bella">
                  View Profile
                </a>
<a class="inline-flex items-center justify-center text-xs font-bold py-2 px-3 rounded-xl bg-[#E05A4F] hover:bg-[#cf4f44] text-white shadow-xs transition" href="Html/Adoption_process.html">
                  Apply Now
                </a>
</div>
</div>
<!-- Pet 2: Marley -->
<div class="bg-white rounded-2xl border border-[#EAE5E3] p-4 shadow-sm hover:shadow-md transition flex flex-col justify-between">
<div class="flex flex-col gap-3">
<div class="relative w-full h-44 rounded-xl overflow-hidden bg-neutral-100">
<img src="photos/BROWSE%20PAGE/MARLEY.jpg" alt="Marley" class="w-full h-full object-cover" loading="lazy" decoding="async">
<span class="absolute top-2.5 right-2.5 bg-white/90 backdrop-blur-xs p-1.5 rounded-full text-neutral-400 hover:text-[#E05A4F] shadow-sm flex items-center justify-center transition">
<span class="material-symbols-outlined text-[16px]">favorite</span>
</span>
<span class="absolute bottom-2.5 left-2.5 bg-neutral-900/70 backdrop-blur-xs text-white text-[10px] font-medium px-2 py-0.5 rounded-full">
                    Manhattan Care Hub
                  </span>
</div>
<div class="flex items-center justify-between">
<div>
<h4 class="font-display font-bold text-sm text-neutral-900">Marley</h4>
<p class="text-[11px] text-neutral-500">Domestic Short Hair • 1 yr</p>
</div>
<span class="bg-[#E8F5E9] text-emerald-800 font-bold text-[10px] px-2 py-0.5 rounded-full">Ready</span>
</div>
<div class="flex flex-wrap gap-1">
<span class="bg-neutral-100 text-neutral-600 text-[10px] font-medium px-2 py-0.5 rounded-md">Litter Box Trained</span>
<span class="bg-neutral-100 text-neutral-600 text-[10px] font-medium px-2 py-0.5 rounded-md">Calm Temper</span>
</div>
</div>
<div class="grid grid-cols-2 gap-2 mt-4 pt-3 border-t border-neutral-100">
<a class="inline-flex items-center justify-center text-xs font-semibold py-2 px-3 rounded-xl bg-neutral-100 hover:bg-neutral-200 text-neutral-800 transition" href="Pet_details.php?pet=Marley">
                  View Profile
                </a>
<a class="inline-flex items-center justify-center text-xs font-bold py-2 px-3 rounded-xl bg-[#E05A4F] hover:bg-[#cf4f44] text-white shadow-xs transition" href="Html/Adoption_process.html">
                  Apply Now
                </a>
</div>
</div>
<!-- Pet 3: Polly -->
<div class="bg-white rounded-2xl border border-[#EAE5E3] p-4 shadow-sm hover:shadow-md transition flex flex-col justify-between">
<div class="flex flex-col gap-3">
<div class="relative w-full h-44 rounded-xl overflow-hidden bg-neutral-100">
<img src="photos/images/Cats/Calico - Tortoiseshell/Polly/calico-kitten-mosaic.jpg" alt="Polly" class="w-full h-full object-cover" loading="lazy" decoding="async">
<span class="absolute top-2.5 right-2.5 bg-white/90 backdrop-blur-xs p-1.5 rounded-full text-neutral-400 hover:text-[#E05A4F] shadow-sm flex items-center justify-center transition">
<span class="material-symbols-outlined text-[16px]">favorite</span>
</span>
<span class="absolute bottom-2.5 left-2.5 bg-neutral-900/70 backdrop-blur-xs text-white text-[10px] font-medium px-2 py-0.5 rounded-full">
                    Queens Foster Net
                  </span>
</div>
<div class="flex items-center justify-between">
<div>
<h4 class="font-display font-bold text-sm text-neutral-900">Polly</h4>
<p class="text-[11px] text-neutral-500">Border Collie Mix • 6 mos</p>
</div>
<span class="bg-[#FFE1DD] text-[#E05A4F] font-bold text-[10px] px-2 py-0.5 rounded-full">Fast-Track</span>
</div>
<div class="flex flex-wrap gap-1">
<span class="bg-neutral-100 text-neutral-600 text-[10px] font-medium px-2 py-0.5 rounded-md">High Energy</span>
<span class="bg-neutral-100 text-neutral-600 text-[10px] font-medium px-2 py-0.5 rounded-md">Microchipped</span>
</div>
</div>
<div class="grid grid-cols-2 gap-2 mt-4 pt-3 border-t border-neutral-100">
<a class="inline-flex items-center justify-center text-xs font-semibold py-2 px-3 rounded-xl bg-neutral-100 hover:bg-neutral-200 text-neutral-800 transition" href="Pet_details.php?pet=Polly">
                  View Profile
                </a>
<a class="inline-flex items-center justify-center text-xs font-bold py-2 px-3 rounded-xl bg-[#E05A4F] hover:bg-[#cf4f44] text-white shadow-xs transition" href="Html/Adoption_process.html">
                  Apply Now
                </a>
</div>
</div>
</div>
</div>
</section>
</div>
</main>
<!-- END: MainContentArea -->
<div id="footer-placeholder"></div>
<script src="Js/Components.js"></script>








</body></html>

