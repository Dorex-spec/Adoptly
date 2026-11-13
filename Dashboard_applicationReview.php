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
if (empty($_SESSION['adoption_milestone_stage']) || (int)$_SESSION['adoption_milestone_stage'] < 1) {
    $_SESSION['adoption_milestone_stage'] = 1;
}

$adopter = $_SESSION['adopter_profile'] ?? ($_SESSION['adopter_profile_draft'] ?? []);
$ans = $_SESSION['adoptly']['answers'] ?? [];

$petTarget = trim((string)($userApp['pet_name'] ?? ($ans['target_pet'] ?? ($_SESSION['target_pet'] ?? 'Bella')))) ?: 'Bella';
$_SESSION['target_pet'] = $petTarget;
$petImg = db_resolve_pet_photo($petTarget, false);

$applicantName = trim((string)($_SESSION['full_name'] ?? ($userApp['applicant_name'] ?? ($ans['full_name'] ?? ''))));
if ($applicantName === '') {
    $applicantName = trim(($adopter['first_name'] ?? '') . ' ' . ($adopter['last_name'] ?? ''));
}
if ($applicantName === '') {
    $applicantName = $loggedInUser ?: 'Sarah Jenkins';
}

$applicantEmail = $loggedInUser ?: trim((string)($userApp['email'] ?? ($ans['email'] ?? 'sarah.j@example.com')));
$applicantPhone = trim((string)($adopter['phone'] ?? ($userApp['phone'] ?? ($ans['phone'] ?? '+1 (512) 555-0199'))));
$applicantLocation = trim((string)($adopter['address'] ?? ($userApp['location'] ?? ($ans['address'] ?? 'Austin, TX'))));

// Save/update applicant record in database
if ($loggedInUser !== '') {
    db_save_or_update_application([
        'reference_id' => $appRef,
        'user_email' => $loggedInUser,
        'applicant_name' => $applicantName,
        'email' => $applicantEmail,
        'phone' => $applicantPhone,
        'location' => $applicantLocation,
        'pet_name' => $petTarget,
        'pet_type' => ucfirst(trim((string)($ans['intent'] ?? ($userApp['pet_type'] ?? 'Cat')))),
        'pet_breed' => 'Domestic Short Hair • 6 mos kitten',
        'pet_id' => '#A8492',
        'pet_photo' => $petImg,
        'shelter_location' => 'Austin Animal Center',
        'tab_category' => 'verify_documents',
        'stage' => max(1, (int)($_SESSION['adoption_milestone_stage'] ?? 1)),
        'status' => 'verify_docs',
        'status_label' => 'Docs in Review',
        'reviewer' => 'Sarah K.',
        'documents_status' => '3 of 4 Submitted',
        'interview_slot' => 'Tomorrow, 2:30 PM CST',
        'form_data' => json_encode($ans),
    ]);
}

// Handle advance action
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'advance_to_meet') {
        $_SESSION['adoption_submitted'] = true;
        $_SESSION['adoption_milestone_stage'] = 2;
        $existingApp = db_get_application($appRef);
        if (!$existingApp || (($existingApp['tab_category'] ?? '') !== 'record_adoptions' && (int)($existingApp['stage'] ?? 1) < 4)) {
            db_update_application_stage($appRef, 'schedule_interviews', 2, 'interview_scheduled', 'Interview Scheduled');
        }
        header('Location: Dashboard_Meet&Greet.php');
        exit;
    }
}

$flow = get_adoption_milestone_state();
$stage = $flow['stage'];
?>
<!DOCTYPE html><html lang="en" style=""><head>
<meta charset="utf-8">
<meta content="width=device-width, initial-scale=1.0" name="viewport">
<title>Adoption Progress Tracker - Overview &amp; Document Center - Adoptly</title>
<!-- Tailwind CSS CDN with forms and container queries plugins -->
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<script data-purpose="tailwind-config">
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            brand: {
              50: '#fff5f3',
              100: '#ffe6e1',
              500: '#ea580c',
              600: '#dc2626',
              primary: '#e14d34',
              dark: '#111827',
              muted: '#6b7280',
              accent: '#f97316'
            }
          },
          fontFamily: {
            sans: ['Inter', 'system-ui', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'Roboto', 'sans-serif'],
          }
        }
      }
    }
  </script>
<link href="https://fonts.googleapis.com" rel="preconnect">
<link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&amp;display=swap" rel="stylesheet"><link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
<style data-purpose="custom-typography">
    body {
      font-family: 'Inter', system-ui, -apple-system, sans-serif;
      -webkit-font-smoothing: antialiased;
      background-color: #f9fafb;
    }
  </style>
</head>
<body class="bg-[#f8f9fa] text-slate-800 text-[13px] leading-normal min-h-screen flex flex-col justify-between" style="background-color: rgb(242, 242, 242); color: rgb(31, 31, 31); font-family: Poppins, sans-serif;">
<div id="navbar-placeholder"></div>
<!-- BEGIN: MainContent -->
<main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 w-full flex-grow">
<!-- Breadcrumbs Navigation -->
<nav class="text-xs text-slate-500 mb-4 font-normal flex items-center space-x-2">
<a class="hover:text-slate-800" href="Welcome_page.php">Home</a>
<span class="">/</span>
<a class="hover:text-slate-800" href="Dashboard_userProfile.php">Dashboard</a>
<span class="">/</span>
<a class="hover:text-slate-800" href="Resume_profile.php">Account Settings</a>
<span class="">/</span>
<span class="text-slate-900 font-semibold">Adoption Information</span>
</nav>
<!-- Top Headline & Current Pet Summary Card -->
<div class="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-6">
<div>
<div class="inline-flex items-center gap-1.5 text-[10px] uppercase tracking-wider font-bold text-red-600 mb-1">
<span class="w-1.5 h-1.5 rounded-full bg-red-600"></span> ADOPTER PROFILE CENTER • APPLICATION STATUS
        </div>
<h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Adoption Progress Tracker</h1>
<p class="text-xs text-slate-500 mt-1 max-w-xl">
          Track real-time progress for your active adoption applications, review next milestones, and submit required verification documents to keep reviews moving smoothly.
        </p>
</div>
<!-- Active Target Pet Status Pill Card -->
<div class="bg-white border border-slate-200 rounded-lg p-3.5 shadow-sm min-w-[280px]">
<div class="flex items-center justify-between text-xs mb-1">
<span class="text-[10px] uppercase font-bold text-slate-500 tracking-wider">Active Target Pet</span>
<span class="bg-slate-900 text-white text-[10px] font-bold px-1.5 py-0.5 rounded">STAGE 01</span>
</div>
<div class="flex items-baseline justify-between">
<span class="font-extrabold text-slate-900 text-sm">Bella (#A8492)</span>
<span class="text-xs font-extrabold text-slate-900">75% <span class="font-normal text-slate-500 text-[11px]">Complete</span></span>
</div>
<div class="w-full bg-slate-100 rounded-full h-1.5 mt-2 overflow-hidden">
<div class="bg-red-500 h-1.5 rounded-full" style="width: 75%"></div>
</div>
<div class="flex justify-between text-[10px] text-slate-400 mt-1.5 font-medium">
<span class="">Identity &amp; Form Approved</span>
<span class="text-red-500 font-semibold">1 Doc Pending</span>
</div>
</div>
</div>
<!-- Main Grid Layout -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
<!-- BEGIN: LeftSidebar -->
<aside class="lg:col-span-3 space-y-5" data-purpose="adopter-sidebar">
<!-- Sidebar Navigation List -->
<div class="bg-white border border-slate-200 rounded-xl p-3 shadow-sm">
<div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 px-3 py-2">
            Navigation Menu
          </div>
<nav class="space-y-1">
<a class="flex items-center justify-between px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 rounded-lg group" href="#">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
                Personal Information
              </span>
<svg class="w-3.5 h-3.5 text-emerald-500" fill="currentColor" viewBox="0 0 20 20"><path clip-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" fill-rule="evenodd"></path></svg>
</a>
<a class="flex items-center justify-between px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 rounded-lg group" href="#">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
                Adoption Information
              </span>
<svg class="w-3.5 h-3.5 text-emerald-500" fill="currentColor" viewBox="0 0 20 20"><path clip-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" fill-rule="evenodd"></path></svg>
</a>
<a class="flex items-center justify-between px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 rounded-lg group" href="#">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
                Household Information
              </span>
<svg class="w-3.5 h-3.5 text-emerald-500" fill="currentColor" viewBox="0 0 20 20"><path clip-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" fill-rule="evenodd"></path></svg>
</a>
<a class="flex items-center justify-between px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 rounded-lg group" href="#">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
                Security
              </span>
</a>
<a class="flex items-center justify-between px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 rounded-lg group" href="#">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
                Requirements &amp; Eligibility
              </span>
<svg class="w-3.5 h-3.5 text-emerald-500" fill="currentColor" viewBox="0 0 20 20"><path clip-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" fill-rule="evenodd"></path></svg>
</a>
<div class="pt-2"></div>
<a class="flex items-center justify-between px-3 py-2 text-xs font-bold text-white bg-[#dc4c3f] rounded-lg shadow-sm" href="#">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
                Dashboard
              </span>
<span class="w-2 h-2 rounded-full bg-white"></span>
</a>
<a class="flex items-center justify-between px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 rounded-lg group" href="#">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
                Notifications
              </span>
<span class="w-5 h-5 rounded-full bg-slate-900 text-white text-[10px] font-bold flex items-center justify-center">2</span>
</a>
<a class="flex items-center justify-between px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 rounded-lg group" href="#">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
                Sign Out
              </span>
</a>
</nav>
</div>
<!-- Explainer Card: Why Shelters Ask This -->
<div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm text-xs leading-relaxed">
<div class="flex items-start gap-2.5 mb-2">
<div class="w-5 h-5 rounded-full bg-slate-100 border border-slate-300 text-slate-600 flex items-center justify-center font-bold text-xs shrink-0">
              !
            </div>
<h4 class="font-bold text-slate-900 leading-tight">Why Shelters Ask This</h4>
</div>
<p class="text-slate-500 text-[11px]">
            Shelters verify lease compliance and living spaces prior to meet-and-greets to prevent adoption returns and ensure safety compliance across certified rescue networks.
          </p>
</div>
</aside>
<!-- END: LeftSidebar -->
<!-- BEGIN: CenterSection -->
<section class="lg:col-span-6 space-y-6" data-purpose="application-main">
<!-- Urgency Alert Banner -->
<div class="bg-white border border-red-200 rounded-xl p-4 shadow-sm border-l-4 border-l-red-500">
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
<div>
<div class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-wider mb-1">
<span class="text-red-600 font-extrabold">ACTION REQUIRED</span>
<span class="text-slate-300">•</span>
<span class="text-red-500">MISSING DOCUMENTS</span>
<span class="text-slate-400 text-[10px]">Priority: Queue 01</span>
</div>
<h3 class="text-xs sm:text-sm font-bold text-slate-900 leading-tight">
                Upload your Landlord Approval or Proof of Lease to proceed with Bella's application review.
              </h3>
<div class="flex items-center gap-1.5 text-[11px] text-slate-500 mt-1">
<svg class="w-3.5 h-3.5 text-red-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
<span class="">Shelter review pauses in <span class="font-bold text-slate-700">48 hours</span> if documents remain pending. Current slot expires Oct 15, 09:42 EST.</span>
</div>
</div>
<button class="shrink-0 bg-[#dc4c3f] hover:bg-[#c93f33] text-white text-xs font-bold py-2.5 px-4 rounded-lg flex items-center justify-center gap-1.5 shadow-sm transition-all whitespace-nowrap">
<span class="">Resolve &amp; Upload Now</span>
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M19 14l-7 7m0 0l-7-7m7 7V3" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</button>
</div>
</div>
<!-- Multiple Applications Selector Card -->
<div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
<div class="grid grid-cols-1 gap-4">
<!-- Active Option -->
<div class="w-full border-2 border-red-500 rounded-lg p-4 bg-red-50/20"><div class="flex items-center justify-between text-[10px] font-bold mb-1.5"><span class="bg-red-500 text-white px-2 py-0.5 rounded font-bold">ACTIVE • IN REVIEW</span><span class="text-slate-400 font-medium">STAGE 01 / 03</span></div><div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-1"><div class="font-extrabold text-slate-900 text-sm sm:text-base">Bella #A8492</div><div class="text-[11px] text-slate-500">Domestic Short Hair • 6 mos kitten</div></div><div class="mt-3 pt-2.5 border-t border-red-200/60 flex items-center justify-between text-[10px]"><span class="text-red-600 font-bold flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-red-600 inline-block"></span> Action Required (1 Doc)</span><span class="text-slate-400">Updated 3h ago</span></div></div>
<!-- Standby Pet Option -->

</div>
</div>
<!-- Application Milestones 3-Step Card -->
<div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm">
<div class="flex items-center justify-between mb-4">
<h3 class="font-extrabold text-slate-900 text-sm">Application Milestones</h3>
<span class="text-[10px] text-slate-400 font-mono">Ref: TX-AAC-2026-8492</span>
</div>
<div class="text-[11px] text-slate-500 -mt-3 mb-4">Adoption Pipeline: Standard Canine &amp; Feline Screening Protocol</div>
<div class="grid grid-cols-1 md:grid-cols-3 gap-3">
<!-- Step 1: Active or Completed -->
<div class="w-full border-2 <?= ($stage === 1) ? 'border-red-500 bg-red-50/20' : 'border-emerald-500 bg-emerald-50/20' ?> rounded-lg p-4">
<div class="flex items-center justify-between text-[10px] font-bold mb-1.5">
<span class="<?= ($stage === 1) ? 'bg-red-500' : 'bg-emerald-600' ?> text-white px-2 py-0.5 rounded font-bold">
<?= ($stage === 1) ? 'ACTIVE • IN REVIEW' : 'STAGE 01 COMPLETED ✓' ?>
</span>
<span class="text-slate-400 font-medium">STAGE 01 / 03</span>
</div>
<div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-1">
<div class="font-extrabold text-slate-900 text-sm sm:text-base">Bella #A8492</div>
<div class="text-[11px] text-slate-500">Domestic Short Hair • 6 mos kitten</div>
</div>
<div class="mt-3 pt-2.5 border-t <?= ($stage === 1) ? 'border-red-200/60' : 'border-emerald-200/60' ?> flex items-center justify-between text-[10px]">
<span class="<?= ($stage === 1) ? 'text-red-600' : 'text-emerald-700' ?> font-bold flex items-center gap-1.5">
<span class="w-1.5 h-1.5 rounded-full <?= ($stage === 1) ? 'bg-red-600' : 'bg-emerald-600' ?> inline-block"></span>
<?= ($stage === 1) ? 'Clearance in progress' : 'All background checks cleared' ?>
</span>
<span class="text-slate-400">Verified</span>
</div>
</div>
<!-- Step 2: Locked or Unlocked -->
<?php if ($stage >= 2): ?>
<a href="Dashboard_Meet&Greet.php" class="border-2 border-amber-500 rounded-lg p-3.5 bg-amber-50/30 hover:bg-amber-50 transition block group shadow-xs">
<div class="flex items-center justify-between mb-2">
<div class="w-5 h-5 rounded-full bg-amber-500 text-white text-[11px] font-bold flex items-center justify-center">2</div>
<span class="text-[9px] font-bold text-amber-700 bg-amber-100 px-1.5 py-0.5 rounded uppercase tracking-wider">UNLOCKED</span>
</div>
<div class="font-bold text-xs text-slate-800 leading-tight group-hover:text-amber-700">MEET &amp; GREET SESSION</div>
<p class="text-[10px] text-slate-500 mt-1 leading-normal">
Virtual consultation hub ready. Select counseling schedule.
</p>
<div class="mt-4 text-[10px] text-amber-700 font-bold flex items-center gap-1">
Open Meet &amp; Greet Hub →
</div>
</a>
<?php else: ?>
<div class="border border-dashed border-slate-300 rounded-lg p-3.5 bg-slate-50/50">
<div class="flex items-center justify-between mb-2">
<div class="w-5 h-5 rounded-full bg-slate-200 text-slate-600 text-[11px] font-bold flex items-center justify-center">2</div>
<span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider">LOCKED</span>
</div>
<div class="font-bold text-xs text-slate-800 leading-tight">MEET &amp; GREET SESSION</div>
<p class="text-[10px] text-slate-500 mt-1 leading-normal">
In-person interaction at Austin Center or virtual consultation.
</p>
<div class="mt-5 text-[9px] text-slate-400 font-medium">
Unlocks after Stage 1 approval
</div>
</div>
<?php endif; ?>
<!-- Step 3: Locked or Unlocked Final Step -->
<?php if ($stage >= 3): ?>
<a href="<?= ($flow['decision'] === 'rejected') ? 'Dashboard_Rejected.php' : 'Dashboard_successfulApplication.php' ?>" class="border-2 <?= ($flow['decision'] === 'rejected') ? 'border-rose-500 bg-rose-50/30 hover:bg-rose-50' : 'border-emerald-500 bg-emerald-50/30 hover:bg-emerald-50' ?> rounded-lg p-3.5 transition block group shadow-xs">
<div class="flex items-center justify-between mb-2">
<div class="w-5 h-5 rounded-full <?= ($flow['decision'] === 'rejected') ? 'bg-rose-500' : 'bg-emerald-500' ?> text-white text-[11px] font-bold flex items-center justify-center">3</div>
<span class="text-[9px] font-bold <?= ($flow['decision'] === 'rejected') ? 'text-rose-700 bg-rose-100' : 'text-emerald-700 bg-emerald-100' ?> px-1.5 py-0.5 rounded uppercase tracking-wider">
<?= ($flow['decision'] === 'rejected') ? 'DECISION NOTICE' : 'APPROVED' ?>
</span>
</div>
<div class="font-bold text-xs text-slate-800 leading-tight">READY FOR ADOPTION</div>
<p class="text-[10px] text-slate-500 mt-1 leading-normal">
Contract signing, medical handover, microchip registration, and pickup.
</p>
<div class="mt-4 text-[10px] <?= ($flow['decision'] === 'rejected') ? 'text-rose-700' : 'text-emerald-700' ?> font-bold flex items-center gap-1">
<?= ($flow['decision'] === 'rejected') ? 'View Decision Notice →' : 'Finalize Adoption →' ?>
</div>
</a>
<?php else: ?>
<div class="border border-dashed border-slate-300 rounded-lg p-3.5 bg-slate-50/50">
<div class="flex items-center justify-between mb-2">
<div class="w-5 h-5 rounded-full bg-slate-200 text-slate-600 text-[11px] font-bold flex items-center justify-center">3</div>
<span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider">FINAL STEP</span>
</div>
<div class="font-bold text-xs text-slate-800 leading-tight">READY FOR ADOPTION</div>
<p class="text-[10px] text-slate-500 mt-1 leading-normal">
Contract signing, medical handover, microchip registration, and pickup.
</p>
<div class="mt-5 text-[9px] text-slate-400 font-medium">
Pending previous milestones
</div>
</div>
<?php endif; ?>
</div>
<!-- Operational Stage Advance Action Box -->
<div class="mt-4 p-3.5 bg-slate-50 rounded-xl border border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-3">
<div class="text-xs text-slate-700">
<strong class="font-bold text-slate-900">Milestone Action:</strong>
<?php if ($stage < 2): ?>
Stage 01 is currently active. Once intake review &amp; residential checks complete, unlock Stage 02.
<?php else: ?>
Stage 01 completed! Virtual Meet &amp; Greet is active.
<?php endif; ?>
</div>
<?php if ($stage < 2): ?>
<form method="post" class="flex-shrink-0">
<input type="hidden" name="action" value="advance_to_meet">
<button type="submit" class="px-4 py-2 bg-[#e14d34] hover:bg-[#dc2626] text-white font-bold text-xs rounded-lg shadow-sm transition flex items-center gap-1.5 cursor-pointer">
<span>Staff Approval: Advance to Meet &amp; Greet</span>
<span class="material-symbols-outlined text-[16px]">arrow_forward</span>
</button>
</form>
<?php else: ?>
<a href="Dashboard_Meet&Greet.php" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs rounded-lg shadow-sm transition flex items-center gap-1.5 flex-shrink-0">
<span>Go to Virtual Meet &amp; Greet Hub</span>
<span class="material-symbols-outlined text-[16px]">arrow_forward</span>
</a>
<?php endif; ?>
</div>
</div>
</div>
<!-- Document Verification Center -->
<div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm" data-purpose="document-center">
<div class="flex items-center justify-between mb-1">
<h3 class="font-extrabold text-slate-900 text-sm">DOCUMENT VERIFICATION CENTER</h3>
<span class="text-[10px] font-bold bg-slate-100 text-slate-600 px-2 py-0.5 rounded border border-slate-200">
              3 of 4 Submitted
            </span>
</div>
<p class="text-xs text-slate-500 mb-4">Adopter identity and housing clearance records</p>
<div class="space-y-2.5">
<!-- Row 1: Photo ID (Approved) -->
<div class="flex items-center justify-between p-3 border border-slate-200 rounded-lg bg-white">
<div class="flex items-center gap-3">
<div class="w-6 h-6 rounded-md bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0 border border-emerald-200">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</div>
<div>
<div class="font-bold text-xs text-slate-800">Government-Issued Photo ID</div>
<div class="text-[10px] text-slate-400">TX Driver License • <?= htmlspecialchars($applicantName) ?> (Verified)</div>
</div>
</div>
<a class="text-xs font-semibold text-slate-600 hover:text-slate-900 hover:underline" href="#">View PDF</a>
</div>
<!-- Row 2: Proof of Address (Action Required) -->
<div class="flex items-center justify-between p-3 border-2 border-red-300 rounded-lg bg-red-50/20">
<div class="flex items-start gap-3">
<div class="w-6 h-6 rounded-md bg-red-500 text-white flex items-center justify-center shrink-0 mt-0.5">
<span class="font-bold text-xs">!</span>
</div>
<div>
<div class="flex items-center gap-2">
<span class="font-bold text-xs text-slate-900">Proof of Address / Lease Agreement</span>
<span class="text-[9px] font-bold bg-red-500 text-white px-1.5 py-0.2 rounded uppercase">REQUIRED</span>
</div>
<div class="text-[10px] text-slate-500 mt-0.5 max-w-sm">
                    Lease policy must verify that domestic felines are allowed.
                  </div>
</div>
</div>
<span class="text-xs font-bold text-red-600 shrink-0">Action Required</span>
</div>
<!-- Row 3: Photos of Living Environment -->
<div class="flex items-center justify-between p-3 border border-slate-200 rounded-lg bg-white">
<div class="flex items-center gap-3">
<div class="w-6 h-6 rounded-md bg-amber-50 text-amber-600 flex items-center justify-center shrink-0 border border-amber-200">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</div>
<div>
<div class="font-bold text-xs text-slate-800">Photos of Living Environment &amp; Secure Yard</div>
<div class="text-[10px] text-slate-400">3 interior photos uploaded • Pending shelter inspection</div>
</div>
</div>
<a class="text-xs font-semibold text-slate-600 hover:text-slate-900 hover:underline" href="#">Inspect</a>
</div>
<!-- Row 4: Veterinary Reference -->
<div class="flex items-center justify-between p-3 border border-slate-200 rounded-lg bg-white">
<div class="flex items-center gap-3">
<div class="w-6 h-6 rounded-md bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0 border border-emerald-200">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</div>
<div>
<div class="font-bold text-xs text-slate-800">Veterinary Reference / Prior Pet Records</div>
<div class="text-[10px] text-slate-400">Dr. Miller Animal Clinic (Austin, TX) • Verified good standing</div>
</div>
</div>
<a class="text-xs font-semibold text-slate-600 hover:text-slate-900 hover:underline" href="#">View PDF</a>
</div>
</div>
</div>
<!-- Upload Outstanding Document Form Section -->
<div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm" data-purpose="upload-form">
<div class="flex items-center justify-between mb-1">
<h3 class="font-extrabold text-slate-900 text-sm">UPLOAD OUTSTANDING DOCUMENT</h3>
<span class="text-[10px] font-mono text-slate-400 uppercase">DOC-02 Pending</span>
</div>
<p class="text-xs text-slate-500 mb-4">Attach verification file for immediate shelter staff processing</p>
<form action="#" class="space-y-4" method="POST" onsubmit="event.preventDefault();">
<div>
<label class="block text-[10px] font-bold uppercase tracking-wider text-slate-700 mb-1.5">
                DOCUMENT CLASSIFICATION
              </label>
<select class="w-full text-xs font-medium border-slate-300 rounded-lg focus:ring-red-500 focus:border-red-500 bg-white py-2 px-3">
<option selected="">Proof of Address / Lease Agreement (DOC-02)</option>
<option>Landlord Pet Addendum Form</option>
<option>Utility Bill Statement</option>
<option>Other Supporting Documentation</option>
</select>
</div>
<!-- Drag and drop zone -->
<div class="border-2 border-dashed border-slate-300 rounded-xl p-6 text-center hover:bg-slate-50 cursor-pointer transition-colors bg-[#fafafa]">
<div class="w-10 h-10 mx-auto mb-2 text-slate-400 flex items-center justify-center rounded-full bg-slate-100">
<svg class="w-5 h-5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</div>
<div class="text-xs font-bold text-slate-800">
                Click to browse files or drag and drop here
              </div>
<div class="text-[11px] text-slate-400 mt-0.5">
                Accepted formats: PDF, JPG, PNG (Max file size: 15 MB)
              </div>
<div class="flex items-center justify-center gap-1 text-[10px] text-slate-400 mt-2 font-medium">
<svg class="w-3 h-3 text-slate-400" fill="currentColor" viewBox="0 0 20 20"><path clip-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" fill-rule="evenodd"></path></svg>
<span class="">256-bit SSL encrypted shelter storage</span>
</div>
</div>
<!-- Uploaded File Item Preview -->
<div class="flex items-center justify-between p-2.5 bg-slate-50 border border-slate-200 rounded-lg text-xs">
<div class="flex items-center gap-2">
<svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
<span class="font-semibold text-slate-800 font-mono text-[11px]">Landlord_Pet_Approval_Jenkins_Signed.pdf</span>
<span class="text-slate-400 text-[10px]">(2.4 MB)</span>
</div>
<button class="text-slate-400 hover:text-slate-600" type="button">
<svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path d="M6 10a2 2 0 11-4 0 2 2 0 014 0zM12 10a2 2 0 11-4 0 2 2 0 014 0zM16 12a2 2 0 100-4 2 2 0 000 4z"></path></svg>
</button>
</div>
<!-- Form Action Buttons -->
<div class="flex items-center justify-end gap-3 pt-2">
<button class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-900 border border-slate-300 rounded-lg bg-white" type="button">
                Save Draft
              </button>
<button class="px-5 py-2 text-xs font-bold text-white bg-[#dc4c3f] hover:bg-[#c93f33] rounded-lg shadow-sm transition-colors" type="submit">
                Upload Selected Document
              </button>
</div>
</form>
</div>
</section>
<!-- END: CenterSection -->
<!-- BEGIN: RightColumn -->
<aside class="lg:col-span-3 space-y-5" data-purpose="pet-and-application-sidebar">
<!-- Target Pet Profile Summary Card -->
<div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm" data-purpose="pet-profile-card">
<div class="flex items-center justify-between mb-3">
<h4 class="text-[11px] font-bold uppercase tracking-wider text-slate-800">PET PROFILE SUMMARY</h4>
<span class="text-[10px] text-slate-400 font-mono">#A8492</span>
</div>
<!-- Pet Photo with Status Tag -->
<div class="relative rounded-lg overflow-hidden mb-3 aspect-[4/3] bg-slate-100 border border-slate-200">

<span class="absolute bottom-2 left-2 bg-slate-900/80 backdrop-blur-sm text-white text-[10px] font-medium px-2 py-0.5 rounded-full flex items-center gap-1.5">
<span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span> Available for Meet &amp; Greet
            </span>
</div>
<!-- Pet Details Grid -->
<div class="grid grid-cols-2 gap-2 text-left mb-3">
<div class="bg-slate-50 p-2.5 rounded-lg border border-slate-100">
<div class="text-[9px] uppercase font-bold text-slate-400">NAME</div>
<div class="font-extrabold text-xs text-slate-900">Bella</div>
</div>
<div class="bg-slate-50 p-2.5 rounded-lg border border-slate-100">
<div class="text-[9px] uppercase font-bold text-slate-400">SPECIES / BREED</div>
<div class="font-extrabold text-xs text-slate-900 truncate">Domestic Short Hair</div>
</div>
<div class="bg-slate-50 p-2.5 rounded-lg border border-slate-100">
<div class="text-[9px] uppercase font-bold text-slate-400">AGE / SEX</div>
<div class="font-bold text-xs text-slate-900">Kitten (6 mos) • Female</div>
</div>
<div class="bg-slate-50 p-2.5 rounded-lg border border-slate-100">
<div class="text-[9px] uppercase font-bold text-slate-400">ADOPTION FEE</div>
<div class="font-bold text-xs text-slate-900">$150.00 USD</div>
</div>
</div>
<!-- Included Medical & Intake Services -->
<div class="border-t border-slate-100 pt-3">
<div class="text-[10px] font-bold uppercase tracking-wider text-slate-600 mb-2">
              INCLUDED MEDICAL &amp; INTAKE SERVICES
            </div>
<ul class="text-[11px] text-slate-600 space-y-1.5">
<li class="flex items-center gap-1.5">
<svg class="w-3.5 h-3.5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
<span class="">Spayed &amp; Neutered</span>
</li>
<li class="flex items-center gap-1.5">
<svg class="w-3.5 h-3.5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
<span class="">Core FVRCP &amp; Rabies Vaccinated</span>
</li>
<li class="flex items-center gap-1.5">
<svg class="w-3.5 h-3.5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
<span class="">24PetWatch Microchipped</span>
</li>
<li class="flex items-center gap-1.5">
<svg class="w-3.5 h-3.5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
<span class="">Preventative Flea &amp; Tick Treatment</span>
</li>
<li class="flex items-center gap-1.5">
<svg class="w-3.5 h-3.5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
<span class="">30-Day Shelter Health Guarantee</span>
</li>
</ul>
</div>
<div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
<span class="text-slate-400 text-[11px]">Shelter Facility</span>
<span class="font-bold text-slate-900">Austin Animal Center</span>
</div>
</div>
<!-- My Submitted Questionnaire Summary -->
<div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm" data-purpose="questionnaire-card">
<div class="flex items-center justify-between mb-3">
<h4 class="text-[11px] font-bold uppercase tracking-wider text-slate-800">MY SUBMITTED QUESTIONNAIRE</h4>
<span class="text-[10px] text-slate-400">Locked / Read-Only</span>
</div>
<div class="space-y-3 text-xs">
<div>
<div class="text-[10px] uppercase font-medium text-slate-400">PRIMARY APPLICANT</div>
<div class="font-bold text-slate-800"><?= htmlspecialchars($applicantName) ?> (<?= htmlspecialchars($applicantEmail) ?>)</div>
</div>
<div>
<div class="text-[10px] uppercase font-medium text-slate-400">HOUSEHOLD COMPOSITION</div>
<div class="font-bold text-slate-800">3 Occupants (2 adults, 1 child age 7)</div>
</div>
<div>
<div class="text-[10px] uppercase font-medium text-slate-400">RESIDENCE &amp; TENANCY</div>
<div class="font-bold text-slate-800">Single Family Home with 6ft fenced yard (Rented)</div>
</div>
<div>
<div class="text-[10px] uppercase font-medium text-slate-400">ANIMAL EXPERIENCE</div>
<div class="font-bold text-slate-800">Yes, experienced cat &amp; dog owner</div>
</div>
<div>
<div class="text-[10px] uppercase font-medium text-slate-400">REASON FOR ADOPTING</div>
<blockquote class="bg-slate-50 p-2.5 rounded-lg border border-slate-100 text-[11px] text-slate-600 italic">
                “Looking for an affectionate indoor companion to join our quiet family home.”
              </blockquote>
</div>
</div>
<div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-[10px] text-slate-400">
<span class="">Submitted: <?= date('M d, Y') ?></span>
<span class="font-mono">Ref: <?= htmlspecialchars($appRef) ?></span>
</div>
</div>
<!-- Need to Change Plans / Cancel Application -->
<div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
<div class="flex items-center justify-between">
<div>
<div class="font-bold text-xs text-slate-800">Need to change plans?</div>
<div class="text-[11px] text-slate-400">You may withdraw your request at any time.</div>
</div>
<button class="text-xs font-semibold text-red-600 hover:text-red-700 border border-red-200 hover:border-red-300 bg-red-50/50 px-2.5 py-1.5 rounded-lg whitespace-nowrap">
              Withdraw Application #AD-8492
            </button>
</div>
</div>
</aside>
<!-- END: RightColumn -->
</div>
</main>
<!-- END: MainContent -->
<div id="footer-placeholder"></div>
<script src="Js/Components.js"></script>






</body></html>

