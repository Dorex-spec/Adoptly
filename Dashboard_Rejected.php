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
$_SESSION['adoption_milestone_stage'] = 3;
$_SESSION['adoption_decision'] = 'rejected';

$ans = $_SESSION['adoptly']['answers'] ?? [];
$petTarget = trim((string)($userApp['pet_name'] ?? ($ans['target_pet'] ?? ($_SESSION['target_pet'] ?? 'Bella')))) ?: 'Bella';
$_SESSION['target_pet'] = $petTarget;

// Sync application in database as Rejected
db_update_application_stage($appRef, 'record_adoptions', 3, 'rejected', 'Application Rejected');
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="utf-8">
<meta content="width=device-width, initial-scale=1.0" name="viewport">
<title>Application Decision Notice - Adoptly</title>
<!-- Tailwind CSS v3 with Plugins -->
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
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
<link href="https://fonts.googleapis.com" rel="preconnect">
<link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&amp;display=swap" rel="stylesheet"><link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&amp;display=swap" rel="stylesheet">
<style data-purpose="custom-utilities">
    body {
      font-family: 'Inter', system-ui, -apple-system, sans-serif;
      background-color: #f8fafc;
      color: #1e293b;
    }
    .custom-border-dashed {
      border: 1px dashed #cbd5e1;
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
<a class="hover:text-slate-800 transition-colors" href="#">Application Status</a>
<span class="">/</span>
<span class="text-slate-900 font-semibold">Outcome Review</span>
</nav>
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
<span class="text-xs text-slate-500 font-medium">Updated Today, 11:30 AM CST</span>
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
<button class="inline-flex items-center px-4 py-2 text-xs font-semibold border border-slate-200 rounded-xl bg-white hover:bg-slate-50 text-slate-700 shadow-sm transition">
<svg class="w-4 h-4 mr-2 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
            Print Record
          </button>
<button class="inline-flex items-center px-4 py-2 text-xs font-semibold border border-slate-200 rounded-xl bg-white hover:bg-slate-50 text-slate-700 shadow-sm transition">
<svg class="w-4 h-4 mr-2 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
            Adoption Policy FAQ
          </button>
<button class="inline-flex items-center px-4 py-2 text-xs font-semibold rounded-xl bg-slate-900 hover:bg-slate-800 text-white shadow-sm transition">
<span class="">Request Clarification</span>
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
<strong class="text-slate-900">Intake Committee Decision:</strong> Bella is not a safe match for homes with toddlers. <span class="font-semibold text-slate-800">Your account remains in good standing &amp; fully verified</span> to match with family-compatible pets immediately.
          </div>
</div>
<div class="text-slate-500 font-medium whitespace-nowrap text-right">
          Austin Animal Center Intake Committee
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
<a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition" href="#">
<div class="flex items-center space-x-2.5">
<span class="text-emerald-500 font-bold">✓</span>
<span class="">Personal Information</span>
</div>
</a>
<a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition" href="#">
<div class="flex items-center space-x-2.5">
<span class="text-emerald-500 font-bold">✓</span>
<span class="">Adoption Information</span>
</div>
</a>
<a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition" href="#">
<div class="flex items-center space-x-2.5">
<span class="text-emerald-500 font-bold">✓</span>
<span class="">Household Information</span>
</div>
</a>
<a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition" href="#">
<div class="flex items-center space-x-2.5">
<span class="text-emerald-500 font-bold">✓</span>
<span class="">Security</span>
</div>
</a>
<a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-medium text-slate-700 hover:bg-slate-50 transition" href="#">
<div class="flex items-center space-x-2.5">
<span class="text-emerald-500 font-bold">✓</span>
<span class="">Requirements &amp; Eligibility</span>
</div>
</a>
<div class="pt-2 border-t border-slate-100 space-y-1">
<a class="flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold bg-slate-900 text-white shadow-sm transition" href="Dashboard_userProfile.php">
<div class="flex items-center space-x-2.5">
<svg class="w-4 h-4 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span class="">Dashboard</span>
</div>
<span class="w-2 h-2 rounded-full bg-brand"></span>
</a>
<a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-50 transition" href="#">
<div class="flex items-center space-x-2.5">
<svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span class="">Notifications</span>
</div>
<span class="w-5 h-5 rounded-full bg-slate-900 text-white font-bold text-[10px] flex items-center justify-center">2</span>
</a>
<a class="flex items-center space-x-2.5 px-3 py-2.5 rounded-xl text-xs font-medium text-slate-500 hover:text-slate-800 hover:bg-slate-50 transition" href="#">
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
<main class="lg:col-span-5 space-y-6">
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
<p class="text-[10px] text-slate-400 leading-snug">Oct 12, 2026 • Screening verified by coordinators.</p>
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
<p class="text-[10px] text-slate-400 leading-snug">Oct 13, 2026 • Environment &amp; questionnaire assessed.</p>
</div>
<!-- Stage 03 -->
<div class="bg-white border-2 border-red-300 rounded-xl p-3.5 space-y-1.5 shadow-sm">
<div class="flex items-center justify-between">
<span class="text-[10px] font-bold text-slate-400">03 / STAGE</span>
<span class="inline-flex items-center text-[10px] font-semibold text-white bg-red-500 px-1.5 py-0.5 rounded">
                  ✕ Not Approved
                </span>
</div>
<div class="font-bold text-xs text-slate-900">Application Rejected</div>
<p class="text-[10px] text-slate-500 leading-snug">Specific pet mismatch • Alternative paths unlocked.</p>
</div>
</div>
</div>
<!-- Decision Notes Card -->
<div class="bg-white border border-slate-200 rounded-2xl p-6 shadow-sm space-y-6">
<div class="flex items-start justify-between border-b border-slate-100 pb-4">
<div>
<h2 class="font-bold text-slate-900 text-lg">Application Decision Notes</h2>
<p class="text-xs text-slate-400 font-medium">Formal screening findings logged by Austin Animal Center intake staff</p>
</div>
<span class="text-[10px] font-mono font-semibold bg-slate-100 text-slate-600 px-2 py-1 rounded">
              AUDIT #DEC-3091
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
                Pet Compatibility
              </span>
</div>
<p class="text-sm font-bold text-slate-900 leading-snug">
              “This specific pet requires a quiet home without young children or high-activity noise due to severe rescue anxiety triggers.”
            </p>
<p class="text-xs text-slate-500 leading-relaxed">
              Based on Section 3 (Household Information), your application indicates active children under age 6 frequently present in the common areas. Bella exhibits acute stress behaviours and fear-retreat around toddler movements, requiring a serene adult-only residence for safe decompression.
            </p>
</div>
<!-- Evaluation Rubric & Findings -->
<div class="space-y-3">
<div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
              Evaluation Rubric &amp; Findings
            </div>
<!-- Rubric 1: Pet & Household Compatibility (Criteria Unmet) -->
<div class="border border-red-200 bg-red-50/20 rounded-xl p-4 flex items-start space-x-3.5">
<div class="w-6 h-6 rounded-md bg-red-100 text-red-600 flex items-center justify-center font-bold text-xs flex-shrink-0 mt-0.5">
                !
              </div>
<div class="flex-grow space-y-1">
<div class="flex items-center justify-between">
<span class="text-xs font-bold text-slate-900">Pet &amp; Household Compatibility</span>
<span class="text-[10px] font-bold text-red-600 uppercase tracking-wide">Criteria Unmet</span>
</div>
<p class="text-xs text-slate-500 leading-snug">
                  Bella's veterinary behavioural dossier flags child-triggered trauma; applicant household has regular toddler presence.
                </p>
</div>
</div>
<!-- Rubric 2: Residence & Yard Security (Fully Approved) -->
<div class="border border-emerald-200 bg-emerald-50/20 rounded-xl p-4 flex items-start space-x-3.5">
<div class="w-6 h-6 rounded-md bg-emerald-100 text-emerald-600 flex items-center justify-center font-bold text-xs flex-shrink-0 mt-0.5">
                ✓
              </div>
<div class="flex-grow space-y-1">
<div class="flex items-center justify-between">
<span class="text-xs font-bold text-slate-900">Residence &amp; Yard Security</span>
<span class="text-[10px] font-bold text-emerald-600 uppercase tracking-wide">Fully Approved</span>
</div>
<p class="text-xs text-slate-500 leading-snug">
                  Townhouse enclosure and indoor photos verified safe and compliant under Adoptly standards.
                </p>
</div>
</div>
<!-- Rubric 3: Veterinary Care Commitment (Fully Approved) -->
<div class="border border-emerald-200 bg-emerald-50/20 rounded-xl p-4 flex items-start space-x-3.5">
<div class="w-6 h-6 rounded-md bg-emerald-100 text-emerald-600 flex items-center justify-center font-bold text-xs flex-shrink-0 mt-0.5">
                ✓
              </div>
<div class="flex-grow space-y-1">
<div class="flex items-center justify-between">
<span class="text-xs font-bold text-slate-900">Veterinary Care Commitment</span>
<span class="text-[10px] font-bold text-emerald-600 uppercase tracking-wide">Fully Approved</span>
</div>
<p class="text-xs text-slate-500 leading-snug">
                  Veterinary clinic partner and spay/neuter compliance history verified in good standing.
                </p>
</div>
</div>
</div>
<!-- Counselor Note Quote Block -->
<div class="pt-4 border-t border-slate-100 space-y-3">
<div class="flex items-center space-x-3">
<div class="w-7 h-7 rounded-full bg-slate-200 text-slate-700 font-bold text-[10px] flex items-center justify-center">
                MR
              </div>
<div>
<div class="text-xs font-bold text-slate-900 leading-tight">Personalized Counselor Note</div>
<div class="text-[10px] text-slate-400 font-medium">Mike Rodriguez • Senior Adoption Screener, Austin Animal Center</div>
</div>
</div>
<div class="border-l-2 border-slate-900 pl-4 py-1 italic text-xs text-slate-600 leading-relaxed">
              “Sarah, thank you so much for your thorough application and your evident love for shelter animals. While Bella is unfortunately not the right fit due to her specific fear responses around young children, your home environment, yard setup, and veterinary care records are truly wonderful. We would love to help you find a resilient, child-friendly cat or dog who will flourish in your active, loving household. Please see our curated recommendations below!”
            </div>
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
                  Explore available pets pre-filtered for your approved home setup (<strong class="text-slate-700">Good with Kids, Apartment/Townhouse friendly</strong>).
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
                  Keep your application dossier active. Upload updated landlord letters, revised preferences, or supplemental references.
                </p>
</div>
<a href="Adoption_application_form.php" class="w-full inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-xs font-semibold border border-slate-200 hover:bg-slate-50 text-slate-700 shadow-sm transition">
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
<span class="">Believe there is an error in your household data or child ages?</span>
</div>
<a class="font-semibold text-slate-900 hover:text-brand underline inline-flex items-center" href="#">
<span class="">Appeal or Clarify Decision with Shelter Team</span>
<svg class="w-3.5 h-3.5 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M14 5l7 7m0 0l-7 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
</a>
</div>
</div>
</main>
<!-- RIGHT COLUMN: Pet Snapshot, Requirements & Fast-Track (col-span-4) -->
<aside class="lg:col-span-4 space-y-6">
<!-- Target Pet Snapshot Card -->
<div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm space-y-5">
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Target Pet Snapshot</span>
<span class="text-[11px] font-mono font-semibold text-slate-500">#P-8812</span>
</div>
<h3 class="text-base font-bold text-slate-900 -mt-2">Application Subject</h3>
<!-- Pet Info Row with Wireframe/Photo Placeholder -->
<div class="flex items-center space-x-4">
<div class="w-20 h-20 bg-slate-100 border border-slate-200 rounded-xl flex items-center justify-center relative overflow-hidden flex-shrink-0">
<img src="photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg" alt="Bella" class="w-full h-full object-cover" loading="lazy" decoding="async"/>
</div>
<div class="space-y-1">
<div class="flex items-center space-x-2">
<span class="text-lg font-bold text-slate-900 leading-tight">Bella</span>
<span class="text-xs text-slate-500 font-medium">Female (Spayed)</span>
</div>
<div class="text-xs text-slate-600 font-medium">Domestic Short Hair Mix</div>
<div class="text-[11px] text-slate-400">Austin Animal Center • Bay #C-04</div>
</div>
</div>
<!-- Pet Status Badge -->
<div class="flex items-center justify-center space-x-2 py-2 px-3 bg-slate-50 rounded-xl text-xs font-semibold text-slate-600 border border-slate-100">
<span class="w-2 h-2 rounded-full bg-slate-400"></span>
<span class="">Returned to Available Pool</span>
</div>
<!-- Specific Pet Requirements -->
<div class="space-y-3 pt-2 border-t border-slate-100">
<div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
              Specific Pet Requirements
            </div>
<div class="grid grid-cols-2 gap-2 text-xs">
<div class="bg-slate-50 border border-slate-100 p-2.5 rounded-xl">
<div class="text-[10px] text-slate-400 font-medium">Children Compatibility</div>
<div class="font-bold text-slate-800 text-xs mt-0.5">Adults Only (16+)</div>
</div>
<div class="bg-slate-50 border border-slate-100 p-2.5 rounded-xl">
<div class="text-[10px] text-slate-400 font-medium">Energy &amp; Noise Level</div>
<div class="font-bold text-slate-800 text-xs mt-0.5">Low / Very Quiet</div>
</div>
<div class="bg-slate-50 border border-slate-100 p-2.5 rounded-xl">
<div class="text-[10px] text-slate-400 font-medium">Other Animal Comfort</div>
<div class="font-bold text-slate-800 text-xs mt-0.5">Solo Pet Preferred</div>
</div>
<div class="bg-slate-50 border border-slate-100 p-2.5 rounded-xl">
<div class="text-[10px] text-slate-400 font-medium">Living Layout</div>
<div class="font-bold text-slate-800 text-xs mt-0.5">Indoor Free Roam</div>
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
<div class="text-[11px] text-slate-400 font-medium">(512) 978-0500 • Ext. 104</div>
</div>
</div>
<button class="px-3 py-1.5 text-xs font-semibold rounded-lg border border-slate-200 hover:bg-slate-50 text-slate-700">
              Call
            </button>
</div>
</div>
<!-- Fast-Track Matching: Pre-Approved Fits -->
<div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm space-y-4">
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Fast-Track Matching</span>
<a class="text-xs font-semibold text-slate-800 hover:text-brand" href="#">View All</a>
</div>
<h3 class="text-sm font-bold text-slate-900 -mt-2">Pre-Approved Fits for Your Home</h3>
<!-- Candidate Pet 1: Polly -->
<div class="border border-slate-200 rounded-xl p-3 flex items-center justify-between gap-3 hover:border-slate-300 transition">
<div class="flex items-center space-x-3">
<div class="w-12 h-12 bg-slate-100 border border-slate-200 rounded-lg flex items-center justify-center relative overflow-hidden flex-shrink-0">
<img src="photos/images/Cats/Calico - Tortoiseshell/Polly/calico-kitten-mosaic.jpg" alt="Polly" class="w-full h-full object-cover" loading="lazy" decoding="async"/>
</div>
<div class="space-y-1">
<div class="text-xs font-bold text-slate-900">Polly</div>
<div class="text-[11px] text-slate-500 leading-tight">Domestic Short Hair • Young Kitten</div>
<div class="inline-flex items-center text-[10px] text-brand font-medium bg-red-50/70 px-1.5 py-0.5 rounded">
                  ★ Loves kids &amp; playful
                </div>
</div>
</div>
<a href="Adoption_application_form.php?pet=Polly" class="px-3 py-1.5 bg-brand hover:bg-brand-hover text-white text-xs font-bold rounded-lg shadow-sm transition inline-flex items-center">
              Apply
            </a>
</div>
<!-- Candidate Pet 2: Bailey -->
<div class="border border-slate-200 rounded-xl p-3 flex items-center justify-between gap-3 hover:border-slate-300 transition">
<div class="flex items-center space-x-3">
<div class="w-12 h-12 bg-slate-100 border border-slate-200 rounded-lg flex items-center justify-center relative overflow-hidden flex-shrink-0">
<img src="photos/BROWSE PAGE/BAILEY.jpg" alt="Bailey" class="w-full h-full object-cover" loading="lazy" decoding="async" onerror="this.src='photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg'"/>
</div>
<div class="space-y-1">
<div class="text-xs font-bold text-slate-900">Bailey</div>
<div class="text-[11px] text-slate-500 leading-tight">Domestic Long Hair • Adult (3 yrs)</div>
<div class="inline-flex items-center text-[10px] text-brand font-medium bg-red-50/70 px-1.5 py-0.5 rounded">
                  ★ Gentle family companion
                </div>
</div>
</div>
<a href="Adoption_application_form.php?pet=Bailey" class="px-3 py-1.5 bg-brand hover:bg-brand-hover text-white text-xs font-bold rounded-lg shadow-sm transition inline-flex items-center">
              Apply
            </a>
</div>
</div>
</aside>
</div>
</main>
<!-- END: PageContent -->
<div id="footer-placeholder"></div>
<script src="Js/Components.js"></script>


</body></html>

