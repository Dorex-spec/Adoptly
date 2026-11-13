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
db_restore_user_session($loggedInUser);

$userApp = ($loggedInUser !== '') ? db_get_user_application($loggedInUser) : null;
$appRef = $userApp['reference_id'] ?? ($_SESSION['current_app_ref'] ?? ('#APP-' . strtoupper(substr(md5(($loggedInUser ?: 'SARAH') . 'app'), 0, 4))));
$_SESSION['current_app_ref'] = $appRef;
$_SESSION['adoption_submitted'] = true;
if (empty($_SESSION['adoption_milestone_stage']) || (int)$_SESSION['adoption_milestone_stage'] < 2) {
    $_SESSION['adoption_milestone_stage'] = 2;
}

$adopter = $_SESSION['adopter_profile'] ?? ($_SESSION['adopter_profile_draft'] ?? []);
$ans = $_SESSION['adoptly']['answers'] ?? [];

$petTarget = trim((string)($userApp['pet_name'] ?? ($ans['target_pet'] ?? ($_SESSION['target_pet'] ?? 'Bella')))) ?: 'Bella';
$_SESSION['target_pet'] = $petTarget;

$applicantName = trim((string)($_SESSION['full_name'] ?? ($userApp['applicant_name'] ?? ($ans['full_name'] ?? ''))));
if ($applicantName === '') {
    $applicantName = trim(($adopter['first_name'] ?? '') . ' ' . ($adopter['last_name'] ?? ''));
}
if ($applicantName === '') {
    $applicantName = $loggedInUser ?: 'Sarah Jenkins';
}

// Sync application into database under schedule_interviews ONLY if not already finalized in records
$existingApp = db_get_application($appRef);
if (!$existingApp || (($existingApp['tab_category'] ?? '') !== 'record_adoptions' && (int)($existingApp['stage'] ?? 1) < 4)) {
    db_update_application_stage($appRef, 'schedule_interviews', 2, 'interview_scheduled', 'Interview Scheduled');
}

// Handle advance to Stage 3 / decision
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'complete_meet_and_greet') {
        $_SESSION['adoption_submitted'] = true;
        $_SESSION['adoption_milestone_stage'] = 3;
        if (empty($_SESSION['adoption_decision'])) {
            $_SESSION['adoption_decision'] = 'approved';
        }
        $dest = ($_SESSION['adoption_decision'] === 'rejected') ? 'Dashboard_Rejected.php' : 'Dashboard_successfulApplication.php';
        if ($_SESSION['adoption_decision'] === 'rejected') {
            db_update_application_stage($appRef, 'record_adoptions', 3, 'rejected', 'Application Rejected');
        } else {
            db_update_application_stage($appRef, 'record_adoptions', 3, 'approved', 'Adopted / Finalized');
        }
        header('Location: ' . $dest);
        exit;
    }
}

$flow = get_adoption_milestone_state();
$stage = $flow['stage'];
$decision = $flow['decision'];
?>
<!DOCTYPE html>

<html lang="en"><head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Adoptly - Adoption Progress Tracker — Meet &amp; Greet Hub</title>
<!-- Google Font: Poppins -->
<link href="https://fonts.googleapis.com" rel="preconnect"/>
<link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect"/>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&amp;display=swap" rel="stylesheet"/>
<!-- Tailwind CSS v3 with Plugins -->
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<script data-purpose="tailwind-config">
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            sans: ['Poppins', 'sans-serif'],
          },
          colors: {
            brand: {
              mainBg: '#F2F2F2',
              coral: '#E05A4F',
              coralHover: '#cd4f45',
              dark: '#1F1F1F',
              softCoral: '#FFE1DD',
              warmBeige: '#F7E9D7',
              success: '#4CAF50',
            }
          }
        }
      }
    };
  </script>
<style data-purpose="global-resets">
    body {
      font-family: 'Poppins', sans-serif;
      background-color: #F2F2F2;
      color: #1F1F1F;
      -webkit-font-smoothing: antialiased;
    }
    .custom-scroll::-webkit-scrollbar {
      width: 6px;
    }
    .custom-scroll::-webkit-scrollbar-thumb {
      background-color: #e5e7eb;
      border-radius: 9999px;
    }
  </style>
</head>
<body class="min-h-screen flex flex-col bg-[#F2F2F2] text-[#1F1F1F]">
<div id="navbar-placeholder"></div>
<!-- BEGIN: MainContent -->
<main class="flex-grow max-w-[1440px] mx-auto w-full px-6 py-6 space-y-6">
<!-- Breadcrumbs Navigation -->
<nav aria-label="Breadcrumb" class="flex items-center text-xs text-gray-500 font-medium space-x-2">
<a class="hover:text-gray-900" href="Welcome_page.php">Home</a>
<span>/</span>
<a class="hover:text-gray-900" href="Dashboard_userProfile.php">Dashboard</a>
<span>/</span>
<a class="hover:text-gray-900" href="Resume_profile.php">Account Settings</a>
<span>/</span>
<span class="text-gray-900 font-bold">Adoption Information</span>
</nav>
<!-- Page Header & Top Pet Summary Card -->
<section class="flex flex-col md:flex-row md:items-center justify-between gap-4">
<div class="space-y-1.5">
<div class="flex items-center gap-2">
<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-[#1F1F1F] text-white uppercase tracking-wider">
            • ADOPTER PROFILE CENTER • STAGE 02
          </span>
<span class="text-xs font-semibold text-gray-500">REF: #AD-8492</span>
</div>
<h1 class="text-2xl lg:text-3xl font-extrabold text-[#1F1F1F] tracking-tight">
          Adoption Progress Tracker — Meet &amp; Greet Hub
        </h1>
<p class="text-xs md:text-sm text-gray-600 max-w-3xl">
          Manage your upcoming virtual consultation with Austin Animal Center, select authorized shelter interview slots, and review the mandatory preparation checklist.
        </p>
</div>
<!-- Top Right Pet Summary Box -->
<div class="bg-white border border-gray-200 rounded-xl p-3 flex items-center space-x-3 shadow-sm min-w-[270px] self-start md:self-auto">
<div class="relative w-12 h-12 rounded-lg overflow-hidden bg-gray-100 flex-shrink-0">
<img alt="Bella cat preview" class="w-full h-full object-cover object-top" loading="lazy" decoding="async" src="https://lh3.googleusercontent.com/aida-public/AB6AXuDYXGnayWyDmh_HbX4SSWwS3Exde-7btfRio5BUo_gKgunCP-7Qh5xb5sP03ziNUdSUMnqs3jMrEiBqBj3IHhkHjiuSbxyK6wNHfJAV0uS8F-irAV10Gm9gIPbpK32LWnQorTcUUKuz-GdKpQAQE-c_7YKi1NBCvX3AMmPx7GLqP44L8Eo8jXWLcSjyeO2i6TLdZQs109qpfQyiC-Lou0nWYLIP8CbvcwJTmQU3Pk8PTDqoz2V8eVJ1Yj9IE1yqSC6Dsw"/>
<span class="absolute bottom-0 right-0 bg-[#1F1F1F] text-white text-[9px] font-bold px-1 rounded-tl">CAT</span>
</div>
<div class="text-xs">
<div class="flex items-center space-x-1.5">
<span class="font-bold text-gray-900">Bella (#A8492)</span>
<span class="text-[10px] font-semibold text-gray-500 bg-gray-100 px-1 rounded">STAGE 02</span>
</div>
<div class="text-gray-600 font-medium text-[11px] mt-0.5">Meet &amp; Greet Scheduled</div>
<div class="text-[11px] text-[#E05A4F] font-semibold flex items-center gap-1 mt-0.5">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
            14 Oct 2026, 2:30 PM CST
          </div>
</div>
</div>
</section>
<!-- Confirmed Notification Banner (Dark Surface Card) -->
<section class="bg-[#1F1F1F] text-white rounded-xl p-6 shadow-md" data-purpose="notification-banner">
<div class="flex flex-col md:flex-row items-start md:items-center justify-between pb-3 border-b border-gray-800 text-xs">
<div class="flex items-center gap-2">
<span class="w-2.5 h-2.5 rounded-full bg-[#4CAF50] inline-block animate-pulse"></span>
<span class="font-bold tracking-wider uppercase text-gray-300 text-[11px]">APPLICATION APPROVED • MEET &amp; GREET SCHEDULED</span>
</div>
<div class="text-gray-400 text-[11px] mt-2 md:mt-0 font-medium">
          Sync Status: Updated Today, 08:30 AM CST
        </div>
</div>
<div class="mt-4 flex flex-col lg:flex-row items-start lg:items-center justify-between gap-5">
<div class="space-y-1.5 max-w-3xl">
<h2 class="text-base md:text-lg font-bold text-white">
            Confirmed: Virtual Video Meet &amp; Greet with Bella is scheduled for tomorrow at 2:30 PM CST via Zoom / Google Meet.
          </h2>
<p class="text-xs md:text-sm text-gray-300">
            Need to adjust? You can reschedule or shift time slots up to 24 hours in advance without losing your adoption queue priority.
          </p>
</div>
<div class="flex flex-wrap items-center gap-3 w-full lg:w-auto">
<button class="flex-1 lg:flex-none px-4 py-2.5 rounded-lg border border-gray-700 bg-transparent hover:bg-gray-800 text-white text-xs font-semibold transition-colors" type="button">
            Modify Schedule
          </button>
<button class="flex-1 lg:flex-none px-5 py-2.5 rounded-lg bg-[#E05A4F] hover:bg-[#cd4f45] text-white text-xs font-bold flex items-center justify-center gap-2 shadow-sm transition-colors" type="button">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
            Join Video Call
          </button>
</div>
</div>
</section>
<!-- Sequential Pipeline Workflow Steps -->
<section class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm" data-purpose="pipeline-workflow">
<div class="flex flex-col sm:flex-row sm:items-center justify-between border-b border-gray-100 pb-3 mb-4 gap-2">
<div class="flex items-center gap-2">
<span class="text-xs font-extrabold tracking-wider uppercase text-gray-900">SEQUENTIAL PIPELINE WORKFLOW</span>
<span class="text-[11px] font-semibold text-gray-500 bg-gray-100 px-2 py-0.5 rounded">Phase 2 of 3</span>
</div>
<div class="text-xs font-semibold text-gray-500">
          Estimated Release: Oct 18, 2026
        </div>
</div>
<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
<!-- Step 1: Application Submitted (Completed) -->
<div class="border border-gray-200 rounded-lg p-4 bg-gray-50 flex flex-col justify-between">
<div>
<div class="flex items-center justify-between mb-2">
<span class="text-[11px] font-bold text-gray-500">STEP 01</span>
<span class="text-[10px] font-bold text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded flex items-center gap-1">
<svg class="w-3 h-3 stroke-current" fill="none" stroke-width="3" viewbox="0 0 24 24">
<path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>
                COMPLETED
              </span>
</div>
<h3 class="text-sm font-bold text-gray-900">1. Application Submitted</h3>
<p class="text-xs text-gray-600 mt-1">Verified Oct 12 • Background check &amp; residential clearance approved.</p>
</div>
<div class="flex items-center justify-between mt-4 pt-3 border-t border-gray-200 text-xs">
<span class="font-semibold text-gray-700">Score: <strong class="text-gray-900">98/100</strong></span>
<a class="font-bold text-[#E05A4F] hover:underline flex items-center gap-1" href="Dashboard_applicationReview.php">
              Review Dossier →
            </a>
</div>
</div>
<!-- Step 2: Meet & Greet Session (Active) -->
<div class="border-2 border-[#E05A4F] rounded-lg p-4 bg-white relative shadow-sm flex flex-col justify-between">
<div class="absolute -top-3 right-4 bg-[#E05A4F] text-white text-[9px] font-bold tracking-wider px-2 py-0.5 rounded uppercase">
            CURRENT STAGE
          </div>
<div>
<div class="flex items-center justify-between mb-2">
<span class="text-[11px] font-bold text-[#E05A4F]">STEP 02</span>
<span class="text-[10px] font-bold text-[#E05A4F] bg-[#FFE1DD] px-2 py-0.5 rounded flex items-center gap-1">
<span class="w-1.5 h-1.5 rounded-full bg-[#E05A4F]"></span> ACTIVE
              </span>
</div>
<h3 class="text-sm font-bold text-gray-900">2. Meet &amp; Greet Session</h3>
<p class="text-xs text-gray-600 mt-1">Video consultation with Austin Animal Center counselor. Scheduled for Oct 14.</p>
</div>
<div class="flex items-center justify-between mt-4 pt-3 border-t border-gray-100 text-xs">
<span class="font-bold text-[#E05A4F]">Slot: Tomorrow, 2:30 PM</span>
<span class="text-[11px] font-semibold text-gray-600 bg-gray-100 px-2 py-0.5 rounded">Room #9034</span>
</div>
</div>
<!-- Step 3: Ready for Adoption (Locked or Unlocked) -->
<?php if ($stage >= 3): ?>
<a href="<?= ($decision === 'rejected') ? 'Dashboard_Rejected.php' : 'Dashboard_successfulApplication.php' ?>" class="border-2 <?= ($decision === 'rejected') ? 'border-rose-500 bg-rose-50/50 hover:bg-rose-50' : 'border-emerald-500 bg-emerald-50/50 hover:bg-emerald-50' ?> rounded-lg p-4 flex flex-col justify-between transition group shadow-xs">
<div>
<div class="flex items-center justify-between mb-2">
<span class="text-[11px] font-bold <?= ($decision === 'rejected') ? 'text-rose-700' : 'text-emerald-700' ?>">STEP 03</span>
<span class="text-[10px] font-bold <?= ($decision === 'rejected') ? 'text-rose-700 bg-rose-100' : 'text-emerald-700 bg-emerald-100' ?> px-2 py-0.5 rounded flex items-center gap-1">
<?= ($decision === 'rejected') ? 'DECISION NOTICE' : 'APPROVED' ?>
</span>
</div>
<h3 class="text-sm font-bold text-gray-900">3. Ready for Adoption</h3>
<p class="text-xs text-gray-600 mt-1">Review digital contract signing, medical handover, and custody release.</p>
</div>
<div class="flex items-center justify-between mt-4 pt-3 border-t border-gray-200 text-xs font-bold <?= ($decision === 'rejected') ? 'text-rose-600' : 'text-emerald-600' ?>">
<span><?= ($decision === 'rejected') ? 'View Decision Notice →' : 'Finalize Adoption →' ?></span>
</div>
</a>
<?php else: ?>
<div class="border border-dashed border-gray-300 rounded-lg p-4 bg-gray-50/70 flex flex-col justify-between opacity-80">
<div>
<div class="flex items-center justify-between mb-2">
<span class="text-[11px] font-bold text-gray-400">STEP 03</span>
<span class="text-[10px] font-bold text-gray-500 bg-gray-200 px-2 py-0.5 rounded flex items-center gap-1">
<svg class="w-3 h-3" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
                LOCKED
              </span>
</div>
<h3 class="text-sm font-bold text-gray-500">3. Ready for Adoption</h3>
<p class="text-xs text-gray-500 mt-1">Final step: Contract signing, adoption fee settlement, and shelter pickup release.</p>
</div>
<div class="flex items-center justify-between mt-4 pt-3 border-t border-gray-200 text-xs text-gray-500 font-medium">
<span>Prereq: Stage 02 Sign-off</span>
<span>Pending</span>
</div>
</div>
<?php endif; ?>
</div>
<!-- Operational Stage Advance Action Box -->
<div class="mt-4 p-4 bg-white rounded-xl border border-gray-200 shadow-xs flex flex-col sm:flex-row items-center justify-between gap-4">
<div class="text-xs text-gray-700">
<strong class="font-bold text-gray-900">Virtual Meet &amp; Greet Progression:</strong>
<?php if ($stage < 3): ?>
Once your virtual consultation with counselor Sarah Jenkins is completed, mark this consultation done to unlock Stage 03 (Home Match &amp; Handover).
<?php else: ?>
Meet &amp; Greet completed! Stage 03 is unlocked.
<?php endif; ?>
</div>
<?php if ($stage < 3): ?>
<form method="post" class="flex-shrink-0">
<input type="hidden" name="action" value="complete_meet_and_greet">
<button type="submit" class="px-5 py-2.5 bg-[#E05A4F] hover:bg-[#cd4f45] text-white font-bold text-xs rounded-lg shadow-sm transition flex items-center gap-1.5 cursor-pointer">
<span>Complete Consultation &amp; Advance to Stage 03</span>
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M9 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</button>
</form>
<?php else: ?>
<a href="<?= ($decision === 'rejected') ? 'Dashboard_Rejected.php' : 'Dashboard_successfulApplication.php' ?>" class="px-5 py-2.5 <?= ($decision === 'rejected') ? 'bg-rose-600 hover:bg-rose-700' : 'bg-emerald-600 hover:bg-emerald-700' ?> text-white font-bold text-xs rounded-lg shadow-sm transition flex items-center gap-1.5 flex-shrink-0">
<span><?= ($decision === 'rejected') ? 'Open Stage 03 Decision Notice' : 'Proceed to Stage 03 Handover' ?></span>
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M9 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</a>
<?php endif; ?>
</div>
</section>
<!-- Main Grid: Left Sidebar + Center Columns -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
<!-- Left Sidebar: Account Navigation -->
<aside class="lg:col-span-3 space-y-5" data-purpose="account-sidebar">
<div class="bg-white border border-gray-200 rounded-xl p-4 shadow-sm">
<div class="text-[11px] font-bold uppercase tracking-wider text-gray-400 px-3 pb-2 border-b border-gray-100">
            NAVIGATION MENU
          </div>
<nav class="mt-3 space-y-1">
<a class="flex items-center justify-between px-3 py-2.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 rounded-lg group transition-colors" href="Resume_profile.php">
<div class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Personal Information</span>
</div>
<span class="w-4 h-4 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center text-[10px]">✓</span>
</a>
<a class="flex items-center justify-between px-3 py-2.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 rounded-lg group transition-colors" href="Resume_profile.php">
<div class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Adoption Information</span>
</div>
<span class="w-4 h-4 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center text-[10px]">✓</span>
</a>
<a class="flex items-center justify-between px-3 py-2.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 rounded-lg group transition-colors" href="Resume_profile.php">
<div class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Household Information</span>
</div>
<span class="w-4 h-4 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center text-[10px]">✓</span>
</a>
<a class="flex items-center justify-between px-3 py-2.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 rounded-lg group transition-colors" href="Resume_profile.php">
<div class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Security</span>
</div>
<svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M9 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
</a>
<a class="flex items-center justify-between px-3 py-2.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 rounded-lg group transition-colors" href="Resume_profile.php">
<div class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Requirements &amp; Eligibility</span>
</div>
<span class="w-4 h-4 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center text-[10px]">✓</span>
</a>
<!-- Active Dashboard Pill -->
<a class="flex items-center justify-between px-3 py-2.5 text-xs font-bold bg-[#E05A4F] text-white rounded-lg shadow-sm" href="Dashboard_userProfile.php">
<div class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Dashboard</span>
</div>
<span class="w-2 h-2 rounded-full bg-white"></span>
</a>
<a class="flex items-center justify-between px-3 py-2.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 rounded-lg group transition-colors" href="Resume_profile.php">
<div class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Notifications</span>
</div>
<span class="bg-gray-200 text-gray-700 text-[10px] font-bold px-1.5 py-0.5 rounded-full">2</span>
</a>
<div class="pt-2 border-t border-gray-100">
<a class="flex items-center gap-2.5 px-3 py-2.5 text-xs font-semibold text-gray-600 hover:text-red-600 rounded-lg transition-colors" href="#">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Sign Out</span>
</a>
</div>
</nav>
</div>
<!-- Info Card: Why Shelters Ask This -->
<div class="bg-white border border-gray-200 rounded-xl p-4 shadow-sm" data-purpose="shelter-info-box">
<div class="flex items-start space-x-2.5">
<svg class="w-4 h-4 text-gray-500 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<div>
<h4 class="text-xs font-bold text-gray-900">Why Shelters Ask This</h4>
<p class="text-[11px] text-gray-600 leading-relaxed mt-1">
                Shelters verify lease compliance and living spaces prior to meet-and-greets to prevent adoption returns and ensure safety compliance across certified rescue networks.
              </p>
</div>
</div>
</div>
</aside>
<!-- Center & Right Split Column: 9 Cols total in lg -->
<div class="lg:col-span-9 grid grid-cols-1 md:grid-cols-12 gap-6 items-start">
<!-- Left/Center Inner Column: Dossier & Shelter Windows (6 cols) -->
<div class="md:col-span-6 space-y-6">
<!-- Card A: Confirmed Appointment Dossier -->
<section class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm" data-purpose="confirmed-dossier-card">
<div class="flex items-center justify-between pb-3 border-b border-gray-100">
<div class="flex items-center space-x-2">
<svg class="w-4 h-4 text-gray-700" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<h3 class="text-xs font-bold text-gray-900 tracking-wide uppercase">CONFIRMED APPOINTMENT DOSSIER</h3>
</div>
<span class="text-[11px] font-semibold text-gray-500">Ref #MGT-9034</span>
</div>
<!-- 2x2 Details Grid -->
<div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 my-4">
<div class="bg-gray-50 rounded-lg p-3 border border-gray-100">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">DATE &amp; TIME WINDOW</span>
<span class="text-xs font-bold text-gray-900 block mt-0.5">Tomorrow, Oct 14, 2026</span>
<span class="text-[11px] text-gray-600 block">2:30 PM - 3:15 PM CST (45 min)</span>
</div>
<div class="bg-gray-50 rounded-lg p-3 border border-gray-100">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">PLATFORM / ROOM LINK</span>
<span class="text-xs font-bold text-gray-900 block mt-0.5 flex items-center gap-1">
                  Secure Video Room
                  <svg class="w-3 h-3 text-gray-500" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
</span>
<span class="text-[11px] text-gray-600 truncate block">meet.adoptly.org/r/mgt-9034</span>
</div>
<div class="bg-gray-50 rounded-lg p-3 border border-gray-100">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">ASSIGNED COUNSELOR</span>
<span class="text-xs font-bold text-gray-900 block mt-0.5">Sarah Jenkins</span>
<span class="text-[11px] text-gray-600 block">Senior Intake Specialist, Austin</span>
</div>
<div class="bg-gray-50 rounded-lg p-3 border border-gray-100">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">SESSION OBJECTIVE</span>
<span class="text-xs font-bold text-gray-900 block mt-0.5">Feline Habituation Review</span>
<span class="text-[11px] text-gray-600 block">Behavioral Match &amp; Home Compatibility</span>
</div>
</div>
<!-- Action Buttons -->
<div class="space-y-2 pt-2">
<div class="flex flex-col sm:flex-row gap-2">
<button class="flex-1 py-2 px-3 border border-gray-300 rounded-lg text-xs font-bold text-gray-800 hover:bg-gray-50 flex items-center justify-center gap-1.5 transition-colors" type="button">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
                  Add to Calendar (.ics / Google)
                </button>
<button class="flex-1 py-2 px-3 border border-gray-300 rounded-lg text-xs font-bold text-gray-800 hover:bg-gray-50 flex items-center justify-center gap-1.5 transition-colors" type="button">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
                  Reschedule Session
                </button>
</div>
<div class="text-center pt-1">
<a class="text-[11px] font-semibold text-gray-500 hover:text-red-600 transition-colors" href="#">
                  Cancel Appointment
                </a>
</div>
</div>
</section>
<!-- Card B: Authorized Shelter Windows -->
<section class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm" data-purpose="shelter-windows-card">
<div class="flex items-center justify-between pb-3 border-b border-gray-100">
<div class="flex items-center space-x-2">
<svg class="w-4 h-4 text-gray-700" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<h3 class="text-xs font-bold text-gray-900 tracking-wide uppercase">AUTHORIZED SHELTER WINDOWS</h3>
</div>
<span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded">Direct Shelter Sync</span>
</div>
<!-- Month / Range Selector -->
<div class="flex items-center justify-between my-3 px-2 py-1.5 bg-gray-50 rounded-lg border border-gray-200">
<button aria-label="Previous month" class="text-gray-500 hover:text-gray-900" type="button">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M15 19l-7-7 7-7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
</button>
<span class="text-xs font-bold text-gray-800 tracking-wider">
                OCTOBER 2026 — SHELTER AVAILABILITIES
              </span>
<button aria-label="Next month" class="text-gray-500 hover:text-gray-900" type="button">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M9 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
</button>
</div>
<!-- 3 Day Columns Grid -->
<div class="grid grid-cols-3 gap-2 text-center my-3">
<!-- Day 1: Oct 14 -->
<div class="border border-gray-200 rounded-lg p-2 bg-gray-50/50">
<div class="text-[10px] font-bold text-gray-400 uppercase">TUE</div>
<div class="text-xs font-extrabold text-gray-900 mb-2">Oct 14</div>
<div class="space-y-1.5">
<button class="w-full py-1.5 px-1 bg-[#E05A4F] text-white text-[11px] font-bold rounded shadow-xs flex items-center justify-center gap-1" type="button">
                    2:30 PM <span class="text-[9px] bg-white/20 px-1 rounded uppercase">ACTIVE</span>
</button>
<button class="w-full py-1.5 px-1 bg-white border border-gray-200 text-gray-700 hover:border-gray-400 text-[11px] font-medium rounded transition-colors" type="button">
                    4:00 PM
                  </button>
</div>
</div>
<!-- Day 2: Oct 15 -->
<div class="border border-gray-200 rounded-lg p-2 bg-gray-50/50">
<div class="text-[10px] font-bold text-gray-400 uppercase">WED</div>
<div class="text-xs font-extrabold text-gray-900 mb-2">Oct 15</div>
<div class="space-y-1.5">
<button class="w-full py-1.5 px-1 bg-white border border-gray-200 text-gray-700 hover:border-gray-400 text-[11px] font-medium rounded transition-colors" type="button">
                    10:30 AM
                  </button>
<button class="w-full py-1.5 px-1 bg-white border border-gray-200 text-gray-700 hover:border-gray-400 text-[11px] font-medium rounded transition-colors" type="button">
                    1:00 PM
                  </button>
<button class="w-full py-1.5 px-1 bg-white border border-gray-200 text-gray-700 hover:border-gray-400 text-[11px] font-medium rounded transition-colors" type="button">
                    3:30 PM
                  </button>
</div>
</div>
<!-- Day 3: Oct 16 -->
<div class="border border-gray-200 rounded-lg p-2 bg-gray-50/50">
<div class="text-[10px] font-bold text-gray-400 uppercase">THU</div>
<div class="text-xs font-extrabold text-gray-900 mb-2">Oct 16</div>
<div class="space-y-1.5">
<button class="w-full py-1.5 px-1 bg-white border border-gray-200 text-gray-700 hover:border-gray-400 text-[11px] font-medium rounded transition-colors" type="button">
                    11:00 AM
                  </button>
<button class="w-full py-1.5 px-1 bg-white border border-gray-200 text-gray-700 hover:border-gray-400 text-[11px] font-medium rounded transition-colors" type="button">
                    2:00 PM
                  </button>
</div>
</div>
</div>
<!-- Footer note & Confirm button -->
<div class="pt-3 border-t border-gray-100 flex flex-col sm:flex-row items-center justify-between gap-3">
<span class="text-[11px] text-gray-500 text-center sm:text-left">
                Free rescheduling up to 24 hours before your session.
              </span>
<button class="w-full sm:w-auto px-4 py-2 border border-gray-800 text-gray-900 hover:bg-gray-900 hover:text-white rounded-lg text-xs font-bold transition-all" type="button">
                Confirm New Time Slot
              </button>
</div>
</section>
</div>
<!-- Right Inner Column: Pet Snapshot & Checklist (6 cols) -->
<div class="md:col-span-6 space-y-6">
<!-- Card C: Pet Snapshot Dossier -->
<section class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm" data-purpose="pet-snapshot-card">
<div class="flex items-center justify-between pb-3 border-b border-gray-100">
<div class="flex items-center space-x-2">
<svg class="w-4 h-4 text-gray-700" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<h3 class="text-xs font-bold text-gray-900 tracking-wide uppercase">PET SNAPSHOT DOSSIER</h3>
</div>
<span class="text-[11px] font-semibold text-gray-500">Animal-ID #A8492</span>
</div>
<!-- Cat Photo Showcase -->
<div class="relative rounded-lg overflow-hidden my-3 border border-gray-200">
<img alt="Bella the Cat" class="w-full h-48 object-cover object-center" loading="lazy" decoding="async" src="https://lh3.googleusercontent.com/aida-public/AB6AXuDYXGnayWyDmh_HbX4SSWwS3Exde-7btfRio5BUo_gKgunCP-7Qh5xb5sP03ziNUdSUMnqs3jMrEiBqBj3IHhkHjiuSbxyK6wNHfJAV0uS8F-irAV10Gm9gIPbpK32LWnQorTcUUKuz-GdKpQAQE-c_7YKi1NBCvX3AMmPx7GLqP44L8Eo8jXWLcSjyeO2i6TLdZQs109qpfQyiC-Lou0nWYLIP8CbvcwJTmQU3Pk8PTDqoz2V8eVJ1Yj9IE1yqSC6Dsw"/>
<div class="absolute bottom-2 left-2 bg-[#1F1F1F]/90 text-white text-[10px] font-bold px-2 py-0.5 rounded tracking-wide backdrop-blur-xs">
                BELLA • FEMALE (SPAYED)
              </div>
</div>
<!-- Stats 2-column Pills -->
<div class="grid grid-cols-2 gap-3 mb-3">
<div class="bg-gray-50 border border-gray-100 p-2.5 rounded-lg">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">BREED PROFILE</span>
<span class="text-xs font-bold text-gray-900 block mt-0.5">Domestic Short Hair Mix</span>
</div>
<div class="bg-gray-50 border border-gray-100 p-2.5 rounded-lg">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">AGE / WEIGHT</span>
<span class="text-xs font-bold text-gray-900 block mt-0.5">6 Months • 5.2 lbs</span>
</div>
</div>
<!-- Behavior & Disposition Note -->
<div class="bg-gray-50 rounded-lg p-3 border border-gray-100 mb-4 text-xs">
<span class="font-bold text-gray-900 block mb-1">Behavior &amp; Disposition Note:</span>
<p class="text-gray-600 leading-relaxed text-[11px]">
                Gentle, affectionate, and highly curious. Responds exceptionally well to feather wand toys. Has lived harmoniously with other foster cats in temporary housing.
              </p>
</div>
<!-- 45-Minute Session Agenda -->
<div>
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block mb-2">45-MINUTE SESSION AGENDA</span>
<ol class="space-y-2 text-xs">
<li class="flex items-start gap-2.5">
<span class="w-5 h-5 rounded-full bg-gray-200 text-gray-700 text-[10px] font-bold flex items-center justify-center flex-shrink-0 mt-0.5">1</span>
<p class="text-gray-700">
<strong class="text-gray-900 font-semibold">10 min:</strong> Identity &amp; living environment verification
                  </p>
</li>
<li class="flex items-start gap-2.5">
<span class="w-5 h-5 rounded-full bg-gray-200 text-gray-700 text-[10px] font-bold flex items-center justify-center flex-shrink-0 mt-0.5">2</span>
<p class="text-gray-700">
<strong class="text-gray-900 font-semibold">20 min:</strong> Live camera introduction with Bella &amp; interaction test
                  </p>
</li>
<li class="flex items-start gap-2.5">
<span class="w-5 h-5 rounded-full bg-gray-200 text-gray-700 text-[10px] font-bold flex items-center justify-center flex-shrink-0 mt-0.5">3</span>
<p class="text-gray-700">
<strong class="text-gray-900 font-semibold">15 min:</strong> Q&amp;A regarding diet, vaccination schedule, and transition
                  </p>
</li>
</ol>
</div>
</section>
<!-- Card D: Preparation Checklist -->
<section class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm" data-purpose="preparation-checklist-card">
<div class="flex items-center justify-between pb-3 border-b border-gray-100">
<div class="flex items-center space-x-2">
<svg class="w-4 h-4 text-gray-700" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<h3 class="text-xs font-bold text-gray-900 tracking-wide uppercase">PREPARATION CHECKLIST</h3>
</div>
<span class="text-[10px] font-bold text-gray-600 bg-gray-100 px-2 py-0.5 rounded">2 of 3 Completed</span>
</div>
<!-- Checklist Items -->
<div class="space-y-3 my-4">
<!-- Item 1 (Checked) -->
<div class="p-3 rounded-lg border border-gray-200 bg-gray-50 flex items-start gap-3">
<input checked="" class="mt-0.5 rounded text-gray-900 focus:ring-0 w-4 h-4 cursor-default" readonly="" type="checkbox"/>
<div>
<h4 class="text-xs font-bold text-gray-900 leading-tight">High-speed internet &amp; working camera tested</h4>
<p class="text-[11px] text-gray-600 mt-0.5">Audio/video hardware benchmarked via browser check.</p>
</div>
</div>
<!-- Item 2 (Checked) -->
<div class="p-3 rounded-lg border border-gray-200 bg-gray-50 flex items-start gap-3">
<input checked="" class="mt-0.5 rounded text-gray-900 focus:ring-0 w-4 h-4 cursor-default" readonly="" type="checkbox"/>
<div>
<h4 class="text-xs font-bold text-gray-900 leading-tight">Quiet, well-lit room selected for video call</h4>
<p class="text-[11px] text-gray-600 mt-0.5">Ensure good lighting so the animal's behavior is clear.</p>
</div>
</div>
<!-- Item 3 (Unchecked) -->
<div class="p-3 rounded-lg border-2 border-gray-800 bg-white flex items-start gap-3">
<input class="mt-0.5 rounded text-gray-900 focus:ring-0 w-4 h-4 cursor-pointer" type="checkbox"/>
<div>
<h4 class="text-xs font-bold text-gray-900 leading-tight">Resident Pets Introduction setup ready</h4>
<p class="text-[11px] text-gray-600 mt-0.5">Have your resident pets nearby for a brief video greeting if comfortable.</p>
</div>
</div>
</div>
<!-- Coordinator Direct Hotline Footer -->
<div class="pt-3 border-t border-gray-100 flex items-center justify-between">
<div>
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">COORDINATOR DIRECT HOTLINE</span>
<span class="text-xs font-bold text-gray-900 block mt-0.5">(512) 978-8500</span>
</div>
<button class="px-3 py-1.5 border border-gray-300 hover:border-gray-900 text-xs font-bold text-gray-800 rounded-lg transition-colors" type="button">
                Call Shelter
              </button>
</div>
</section>
<!-- Need to adjust plans footer box -->
<div class="bg-white border border-gray-200 rounded-xl p-4 shadow-sm text-xs flex flex-col sm:flex-row items-center justify-between gap-2">
<div>
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">NEED TO ADJUST YOUR PLANS?</span>
<a class="font-bold text-gray-800 hover:text-[#E05A4F] transition-colors mt-0.5 inline-block" href="#">
                Request Counselor Callback
              </a>
</div>
<a class="text-[11px] font-semibold text-gray-500 hover:text-red-600 transition-colors" href="#">
              Withdraw Application #AD-8492
            </a>
</div>
</div>
</div>
</div>
</main>
<!-- END: MainContent -->
<div id="footer-placeholder"></div>
<script src="Js/Components.js"></script>
</body></html>

