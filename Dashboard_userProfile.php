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
<!-- BEGIN: Sticky MainHeader -->
<header class="sticky top-0 z-50 bg-white border-b border-[#EAE5E3]">
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
<!-- Brand Logo -->
<div class="flex items-center flex-shrink-0">
<a aria-label="Adoptly Home" class="flex items-center gap-1 group" href="#home">
<span class="text-2xl font-black font-display tracking-tight text-[#E05A4F] flex items-center">
            AD<svg class="w-6 h-6 text-[#E05A4F] inline-block -mt-1 mx-0.5" fill="currentColor" viewBox="0 0 24 24"><circle cx="7" cy="8" r="2.2"></circle><circle cx="17" cy="8" r="2.2"></circle><circle cx="11.5" cy="5" r="2.2"></circle><circle cx="4.5" cy="12.5" r="1.8"></circle><path d="M7 16.5c0-2.5 2.5-4.5 5-4.5s5 2 5 4.5c0 2-2 3.5-5 3.5s-5-1.5-5-3.5z"></path></svg>PTLY
          </span>
</a>
</div>
<!-- Center Navigation Links -->
<nav class="hidden md:flex flex-1 items-center justify-center gap-8 text-sm font-medium text-neutral-600">
<a class="hover:text-[#E05A4F] transition-colors" href="#browse">Browse Pets</a>
<a class="hover:text-[#E05A4F] transition-colors" href="#adoption-process">Adoption Process</a>
<a class="hover:text-[#E05A4F] transition-colors" href="#donate">Donate</a>
<a class="hover:text-[#E05A4F] transition-colors" href="#about">About</a>
</nav>
<!-- Right Actions: Wishlist, Notification & Adopter Profile -->
<div class="flex items-center gap-4 flex-shrink-0">
<!-- Favorites Badge -->
<button aria-label="Favorites list" class="relative p-2 text-neutral-600 hover:text-[#E05A4F] rounded-full hover:bg-neutral-100 transition-colors" type="button">
<svg class="w-5 h-5 fill-none stroke-current stroke-2" viewBox="0 0 24 24">
<path d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>
<span class="absolute -top-0.5 -right-0.5 bg-neutral-900 text-white text-[10px] font-bold w-4 h-4 rounded-full flex items-center justify-center border-2 border-white">0</span>
</button>
<!-- Notification Bell -->
<button aria-label="Notifications" class="relative p-2 text-neutral-600 hover:text-[#E05A4F] rounded-full hover:bg-neutral-100 transition-colors" type="button">
<svg class="w-5 h-5 fill-none stroke-current stroke-2" viewBox="0 0 24 24">
<path d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>
<span class="absolute top-1.5 right-1.5 w-2 h-2 bg-[#E05A4F] rounded-full ring-2 ring-white"></span>
</button>
<!-- Verified Adopter Profile Pill -->
<div class="flex items-center gap-2.5 pl-2 py-1 pr-3 rounded-full border border-[#EAE5E3] bg-white hover:border-neutral-400 transition-all cursor-pointer shadow-sm">
<div class="w-8 h-8 rounded-full bg-[#F7E9D7] text-[#665D4F] font-bold flex items-center justify-center text-xs">SJ</div>
<div class="hidden sm:flex flex-col text-left">
<span class="font-bold text-neutral-900 leading-tight text-xs">Sarah Jenkins</span>
<span class="text-neutral-500 font-medium flex items-center gap-1 text-[10px] mt-0.5">
<span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>Verified Adopter
            </span>
</div>
<svg class="w-3.5 h-3.5 text-neutral-400 ml-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
<path d="M19 9l-7 7-7-7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
</div>
</div>
</div>
</header>
<!-- END: Sticky MainHeader -->
<!-- BEGIN: BreadcrumbNavigation -->
<div class="border-b border-[#EAE5E3] bg-white/60 backdrop-blur-xs">
<nav aria-label="Breadcrumb" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5 w-full">
<ol class="flex items-center space-x-2 text-xs text-neutral-500 font-medium">
<li class=""><a class="hover:text-[#E05A4F] transition-colors" href="#home">Home</a></li>
<li class=""><span class="text-neutral-300">/</span></li>
<li class=""><a class="hover:text-[#E05A4F] transition-colors" href="#dashboard">Dashboard</a></li>
<li class=""><span class="text-neutral-300">/</span></li>
<li class=""><a class="hover:text-[#E05A4F] transition-colors" href="#account-settings">Account Settings</a></li>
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
<div class="w-10 h-10 rounded-full bg-[#F7E9D7] flex items-center justify-center text-neutral-800 font-bold text-sm">
              SJ
            </div>
<div class="flex flex-col min-w-0">
<span class="font-bold text-neutral-900 text-sm truncate">Sarah Jenkins</span>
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
<a class="flex items-center justify-between px-3 py-2 rounded-xl text-neutral-700 hover:bg-[#FCF9F8] transition-all text-xs font-medium" href="#personal-info">
<span class="truncate">Applicant's Personal Information</span>
<span class="w-4 h-4 rounded-full bg-[#E8F5E9] text-emerald-600 flex items-center justify-center text-[10px] font-bold flex-shrink-0">✓</span>
</a>
<!-- Adoption Information -->
<a class="flex items-center justify-between px-3 py-2 rounded-xl text-neutral-700 hover:bg-[#FCF9F8] transition-all text-xs font-medium" href="#adoption-info">
<span class="truncate">Adoption Information</span>
<span class="w-4 h-4 rounded-full bg-[#E8F5E9] text-emerald-600 flex items-center justify-center text-[10px] font-bold flex-shrink-0">✓</span>
</a>
<!-- Household Information -->
<a class="flex items-center justify-between px-3 py-2 rounded-xl text-neutral-700 hover:bg-[#FCF9F8] transition-all text-xs font-medium" href="#household">
<span class="truncate">Household Information</span>
<span class="w-4 h-4 rounded-full bg-[#E8F5E9] text-emerald-600 flex items-center justify-center text-[10px] font-bold flex-shrink-0">✓</span>
</a>
<!-- Security -->
<a class="flex items-center justify-between px-3 py-2 rounded-xl text-neutral-700 hover:bg-[#FCF9F8] transition-all text-xs font-medium" href="#security">
<span class="truncate">Security</span>
<span class="w-4 h-4 rounded-full bg-[#E8F5E9] text-emerald-600 flex items-center justify-center text-[10px] font-bold flex-shrink-0">✓</span>
</a>
<!-- Requirements & Eligibility -->
<a class="flex items-center justify-between px-3 py-2 rounded-xl text-neutral-700 hover:bg-[#FCF9F8] transition-all text-xs font-medium" href="#requirements">
<span class="truncate">Requirements &amp; Eligibility</span>
<span class="w-4 h-4 rounded-full bg-[#E8F5E9] text-emerald-600 flex items-center justify-center text-[10px] font-bold flex-shrink-0">✓</span>
</a>
<!-- Dashboard (Active) -->
<a class="flex items-center justify-between px-3.5 py-2.5 rounded-xl bg-[#E05A4F] text-white font-semibold text-xs shadow-sm transition-all" href="#dashboard">
<div class="flex items-center gap-2">
<span class="w-1.5 h-1.5 rounded-full bg-white"></span>
<span class="">Dashboard</span>
</div>
<span class="material-symbols-outlined text-white text-[16px]">chevron_right</span>
</a>
<div class="my-1.5 border-t border-[#EAE5E3]"></div>
<!-- Sign Out -->
<a class="flex items-center gap-2 px-3 py-2 rounded-xl text-red-600 hover:bg-red-50/70 transition-all text-xs font-medium" href="#signout">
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
<span class="w-2 h-2 rounded-full bg-neutral-400"></span>


</div>
</div>
<!-- Informative Notice Banner -->
<div class="rounded-xl bg-amber-50/80 border border-amber-200/90 p-4 text-xs text-amber-900 flex items-start space-x-3 shadow-xs">
<span class="material-symbols-outlined filled text-amber-600 text-[20px] flex-shrink-0 mt-0.5">lightbulb</span>
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 w-full">
<p class="leading-relaxed text-amber-950">
<strong class="font-bold text-amber-900">Notice:</strong> This dashboard is designed specifically to display and track your live adoption application progress. You need to apply to adopt a pet first before any tracking features, timeline updates, or status details will appear here.
            </p>
<a class="flex-shrink-0 font-bold text-[#E05A4F] hover:text-[#cf4f44] transition-colors flex items-center gap-1 text-xs whitespace-nowrap" href="#how-to-apply">
<span class="">Learn how to apply</span>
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
            You haven't applied to adopt a pet yet. Ready to start your journey? Browse our adoptable animals, submit your application, and return here anytime to monitor your application progress, scheduled interviews, and final approval!
          </p>
<div class="flex flex-col sm:flex-row items-center justify-center gap-3">
<a class="px-6 py-2.5 rounded-full bg-[#E05A4F] hover:bg-[#cf4f44] text-white font-bold text-xs shadow-sm transition inline-flex items-center space-x-2" href="#browse-pets">
<span class="material-symbols-outlined text-[16px]">pets</span>
<span class="">Browse Available Pets</span>
</a>
<a class="px-5 py-2.5 rounded-full bg-neutral-100 hover:bg-neutral-200 text-neutral-800 font-bold text-xs transition inline-flex items-center space-x-1.5" href="#how-adoption-works">
<span class="material-symbols-outlined text-[16px]">menu_book</span>
<span class="">View How Adoption Works</span>
</a>
<a class="px-4 py-2.5 rounded-full border border-[#EAE5E3] hover:border-neutral-400 bg-white text-[#E05A4F] font-bold text-xs transition inline-flex items-center space-x-1.5" href="#favorites">
<span class="material-symbols-outlined filled text-[15px]">favorite</span>
<span class="">Check Saved Pets (4)</span>
</a>
</div>
</div>
<!-- 3-Step Unlock Preview Grid -->
<div class="flex flex-col gap-3">
<div class="flex flex-col">
<h3 class="font-display font-bold text-sm text-neutral-800">What Unlocks on This Dashboard Once You Apply</h3>
<p class="text-xs text-neutral-500">Our automated milestone pipeline keeps you informed at each adoption stage with clear review actions.</p>
</div>
<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
<!-- Stage 1 -->
<div class="rounded-xl border border-[#EAE5E3] bg-white p-5 shadow-sm relative flex flex-col justify-between hover:shadow-md transition">
<div class="flex flex-col gap-3">
<div class="flex items-center justify-between">
<span class="text-[10px] font-bold text-neutral-400 uppercase tracking-wider">STAGE 01 PREVIEW</span>
<span class="material-symbols-outlined text-neutral-400 text-[18px]">lock</span>
</div>
<div class="w-9 h-9 rounded-full bg-[#FFE1DD] text-[#E05A4F] flex items-center justify-center">
<span class="material-symbols-outlined text-[20px]">assignment_turned_in</span>
</div>
<h4 class="font-display font-bold text-xs text-neutral-900">Application Sent &amp; Review</h4>
<p class="text-xs text-neutral-500 leading-relaxed">
                  Track document verification, shelter staff triage, and background clearances in real time with timestamped status logs.
                </p>
</div>
<div class="mt-4 pt-3 border-t border-neutral-100 flex items-center justify-between text-[11px] text-neutral-400">
<div class="w-20 bg-neutral-100 h-1 rounded-full overflow-hidden">
<div class="bg-neutral-300 w-1/3 h-full"></div>
</div>
<span class="flex items-center gap-1 font-medium"><span class="material-symbols-outlined text-[13px]">lock</span> Locked</span>
</div>
</div>
<!-- Stage 2 -->
<div class="rounded-xl border border-[#EAE5E3] bg-white p-5 shadow-sm relative flex flex-col justify-between hover:shadow-md transition">
<div class="flex flex-col gap-3">
<div class="flex items-center justify-between">
<span class="text-[10px] font-bold text-neutral-400 uppercase tracking-wider">STAGE 02 PREVIEW</span>
<span class="material-symbols-outlined text-neutral-400 text-[18px]">lock</span>
</div>
<div class="w-9 h-9 rounded-full bg-[#F7E9D7] text-neutral-800 flex items-center justify-center">
<span class="material-symbols-outlined text-[20px]">video_call</span>
</div>
<h4 class="font-display font-bold text-xs text-neutral-900">Virtual Meet &amp; Greet</h4>
<p class="text-xs text-neutral-500 leading-relaxed">
                  View interview availability slots, lock counselor dates, and launch video room links directly from your dashboard hub.
                </p>
</div>
<div class="mt-4 pt-3 border-t border-neutral-100 flex items-center justify-between text-[11px] text-neutral-400">
<div class="w-20 bg-neutral-100 h-1 rounded-full overflow-hidden">
<div class="bg-neutral-300 w-0 h-full"></div>
</div>
<span class="flex items-center gap-1 font-medium"><span class="material-symbols-outlined text-[13px]">lock</span> Locked</span>
</div>
</div>
<!-- Stage 3 -->
<div class="rounded-xl border border-[#EAE5E3] bg-white p-5 shadow-sm relative flex flex-col justify-between hover:shadow-md transition">
<div class="flex flex-col gap-3">
<div class="flex items-center justify-between">
<span class="text-[10px] font-bold text-neutral-400 uppercase tracking-wider">STAGE 03 PREVIEW</span>
<span class="material-symbols-outlined text-neutral-400 text-[18px]">lock</span>
</div>
<div class="w-9 h-9 rounded-full bg-[#E8F5E9] text-emerald-700 flex items-center justify-center">
<span class="material-symbols-outlined text-[20px]">home_pin</span>
</div>
<h4 class="font-display font-bold text-xs text-neutral-900">Home Match &amp; Handover</h4>
<p class="text-xs text-neutral-500 leading-relaxed">
                  Review digital contract signing, settle medical fees, and schedule safe facility pickup or shelter handover.
                </p>
</div>
<div class="mt-4 pt-3 border-t border-neutral-100 flex items-center justify-between text-[11px] text-neutral-400">
<div class="w-20 bg-neutral-100 h-1 rounded-full overflow-hidden">
<div class="bg-neutral-300 w-0 h-full"></div>
</div>
<span class="flex items-center gap-1 font-medium"><span class="material-symbols-outlined text-[13px]">lock</span> Locked</span>
</div>
</div>
</div>
</div>
<!-- Fast-Track Placement Section -->
<div class="flex flex-col gap-3 mt-2">
<div class="flex items-center justify-between">
<div>
<span class="text-[10px] font-bold text-[#E05A4F] uppercase tracking-wider block">FAST-TRACK PLACEMENT</span>
<h3 class="font-display font-bold text-base text-neutral-900">Popular Rescue Pets Ready for You</h3>
</div>
<a class="text-xs font-bold text-[#E05A4F] hover:text-[#cf4f44] transition-colors flex items-center gap-0.5" href="#browse-all">
<span class="">Explore All Pets</span>
<span class="material-symbols-outlined text-[16px]">chevron_right</span>
</a>
</div>
<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
<!-- Pet 1: Bella -->
<div class="bg-white rounded-2xl border border-[#EAE5E3] p-4 shadow-sm hover:shadow-md transition flex flex-col justify-between">
<div class="flex flex-col gap-3">
<div class="relative w-full h-44 rounded-xl overflow-hidden bg-neutral-100">
<div class="w-full h-full bg-neutral-100 border border-[#EAE5E3] flex flex-col items-center justify-center text-neutral-400 gap-1"><span class="material-symbols-outlined text-[24px]">photo_camera</span><span class="text-[11px] font-medium text-neutral-500">[Pet Photo - Bella]</span></div>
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
<a class="inline-flex items-center justify-center text-xs font-semibold py-2 px-3 rounded-xl bg-neutral-100 hover:bg-neutral-200 text-neutral-800 transition" href="#pet-bella">
                  View Profile
                </a>
<a class="inline-flex items-center justify-center text-xs font-bold py-2 px-3 rounded-xl bg-[#E05A4F] hover:bg-[#cf4f44] text-white shadow-xs transition" href="#apply-bella">
                  Apply Now
                </a>
</div>
</div>
<!-- Pet 2: Marley -->
<div class="bg-white rounded-2xl border border-[#EAE5E3] p-4 shadow-sm hover:shadow-md transition flex flex-col justify-between">
<div class="flex flex-col gap-3">
<div class="relative w-full h-44 rounded-xl overflow-hidden bg-neutral-100">
<div class="w-full h-full bg-neutral-100 border border-[#EAE5E3] flex flex-col items-center justify-center text-neutral-400 gap-1"><span class="material-symbols-outlined text-[24px]">photo_camera</span><span class="text-[11px] font-medium text-neutral-500">[Pet Photo - Marley]</span></div>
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
<a class="inline-flex items-center justify-center text-xs font-semibold py-2 px-3 rounded-xl bg-neutral-100 hover:bg-neutral-200 text-neutral-800 transition" href="#pet-marley">
                  View Profile
                </a>
<a class="inline-flex items-center justify-center text-xs font-bold py-2 px-3 rounded-xl bg-[#E05A4F] hover:bg-[#cf4f44] text-white shadow-xs transition" href="#apply-marley">
                  Apply Now
                </a>
</div>
</div>
<!-- Pet 3: Polly -->
<div class="bg-white rounded-2xl border border-[#EAE5E3] p-4 shadow-sm hover:shadow-md transition flex flex-col justify-between">
<div class="flex flex-col gap-3">
<div class="relative w-full h-44 rounded-xl overflow-hidden bg-neutral-100">
<div class="w-full h-full bg-neutral-100 border border-[#EAE5E3] flex flex-col items-center justify-center text-neutral-400 gap-1"><span class="material-symbols-outlined text-[24px]">photo_camera</span><span class="text-[11px] font-medium text-neutral-500">[Pet Photo - Polly]</span></div>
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
<a class="inline-flex items-center justify-center text-xs font-semibold py-2 px-3 rounded-xl bg-neutral-100 hover:bg-neutral-200 text-neutral-800 transition" href="#pet-polly">
                  View Profile
                </a>
<a class="inline-flex items-center justify-center text-xs font-bold py-2 px-3 rounded-xl bg-[#E05A4F] hover:bg-[#cf4f44] text-white shadow-xs transition" href="#apply-polly">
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
<!-- BEGIN: Global Dark Footer -->
<footer class="bg-[#1F1F1F] text-white pt-16 pb-8 mt-auto" data-purpose="global-footer">
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
<div class="grid grid-cols-1 md:grid-cols-12 gap-10 pb-12 border-b border-neutral-800">
<!-- Left Brand & Mission -->
<div class="md:col-span-5 space-y-4">
<div class="flex items-center gap-1">
<span class="text-2xl font-black font-display text-[#E05A4F] tracking-tight">AD🐾PTLY</span>
</div>
<p class="text-xs text-neutral-400 max-w-sm leading-relaxed">
            Helping rescue pets find safe, loving homes and lifelong companionship. Partnered with certified no-kill shelters nationwide.
          </p>
<!-- Social Icons -->
<div class="flex items-center gap-2.5 pt-2">
<a aria-label="Facebook" class="w-8 h-8 rounded-full bg-neutral-800 hover:bg-[#E05A4F] text-neutral-300 hover:text-white flex items-center justify-center text-xs font-bold transition-colors" href="#facebook">f</a>
<a aria-label="Twitter" class="w-8 h-8 rounded-full bg-neutral-800 hover:bg-[#E05A4F] text-neutral-300 hover:text-white flex items-center justify-center text-xs font-bold transition-colors" href="#twitter">t</a>
<a aria-label="Instagram" class="w-8 h-8 rounded-full bg-neutral-800 hover:bg-[#E05A4F] text-neutral-300 hover:text-white flex items-center justify-center text-xs font-bold transition-colors" href="#instagram">in</a>
<a aria-label="LinkedIn" class="w-8 h-8 rounded-full bg-neutral-800 hover:bg-[#E05A4F] text-neutral-300 hover:text-white flex items-center justify-center text-xs font-bold transition-colors" href="#linkedin">li</a>
<a aria-label="YouTube" class="w-8 h-8 rounded-full bg-neutral-800 hover:bg-[#E05A4F] text-neutral-300 hover:text-white flex items-center justify-center text-xs font-bold transition-colors" href="#youtube">yt</a>
</div>
</div>
<!-- Links: Browse -->
<div class="md:col-span-2 space-y-3">
<p class="text-[11px] font-bold uppercase tracking-wider text-neutral-200">Browse</p>
<ul class="space-y-2 text-xs text-neutral-400">
<li class=""><a class="hover:text-[#E05A4F] transition-colors" href="#browse-pets">Browse Pets</a></li>
<li class=""><a class="hover:text-[#E05A4F] transition-colors" href="#adoption-process">Adoption Process</a></li>
<li class=""><a class="hover:text-[#E05A4F] transition-colors" href="#success-stories">Success Stories</a></li>
<li class=""><a class="hover:text-[#E05A4F] transition-colors" href="#about-us">About Us</a></li>
</ul>
</div>
<!-- Links: Resources -->
<div class="md:col-span-2 space-y-3">
<p class="text-[11px] font-bold uppercase tracking-wider text-neutral-200">Resources</p>
<ul class="space-y-2 text-xs text-neutral-400">
<li class=""><a class="hover:text-[#E05A4F] transition-colors" href="#faq">FAQ</a></li>
<li class=""><a class="hover:text-[#E05A4F] transition-colors" href="#pet-care-tips">Pet Care Tips</a></li>
<li class=""></li>
<li class=""></li>
</ul>
</div>
<!-- Links: Contact -->
<div class="md:col-span-3 space-y-3">
<p class="text-[11px] font-bold uppercase tracking-wider text-neutral-200">Contact</p>
<ul class="space-y-2 text-xs text-neutral-400">
<li class=""><a class="hover:text-[#E05A4F] transition-colors" href="mailto:helloadoptly@gmail.com">helloadoptly@gmail.com</a></li>
<li class=""><a class="hover:text-[#E05A4F] transition-colors" href="tel:+1234567890">+1 (234) 567-890</a></li>
<li class=""><span class="text-neutral-400">New York, USA</span></li>
</ul>
</div>
</div>
<!-- Bottom Bar -->
<div class="pt-6 flex flex-col sm:flex-row items-center justify-between text-xs text-neutral-500 gap-4">
<p class="">© 2026 Adoptly. All rights reserved.</p>
<div class="flex items-center gap-4">
<a class="hover:text-neutral-300 transition-colors" href="#privacy">Privacy Policy</a>
<span class="text-neutral-700">|</span>
<a class="hover:text-neutral-300 transition-colors" href="#terms">Terms of Service</a>
</div>
</div>
</div>
</footer>
<!-- END: Global Dark Footer -->








</body></html>

