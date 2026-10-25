<!DOCTYPE html><html lang="en"><head>
<meta charset="utf-8">
<meta content="width=device-width, initial-scale=1.0" name="viewport">
<title>Adoptly - Browse Pets</title>
<!-- Google Fonts: Poppins & Inter -->
<link href="https://fonts.googleapis.com" rel="preconnect">
<link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&amp;display=swap" rel="stylesheet">
<!-- FontAwesome for UI Icons -->
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<!-- Tailwind CSS v3 -->
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            brand: {
              DEFAULT: '#D96552',
              hover: '#c55644',
              light: '#FAECE9',
              dark: '#27292D',
              muted: '#7A7D84'
            },
            page: '#FAF5F3'
          },
          fontFamily: {
            sans: ['Poppins', 'sans-serif'],
          }
        }
      }
    }
  </script>
<style data-purpose="custom-styling">
    body {
      background-color: #FAF5F3;
      font-family: 'Poppins', sans-serif;
      color: #333333;
    }
    .custom-select {
      background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%23D96552' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e");
      background-position: right 0.75rem center;
      background-repeat: no-repeat;
      background-size: 1.25em 1.25em;
      padding-right: 2.5rem;
      appearance: none;
    }
  </style>
</head>
<body class="min-h-screen flex flex-col antialiased selection:bg-rose-100 selection:text-brand">
<!-- BEGIN: NavigationBar -->
<header class="w-full bg-[#FAF5F3] border-b border-[#F0E6E3] sticky top-0 z-50">
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
<!-- Adoptly Brand Logo -->
<a class="flex items-center gap-1 text-2xl font-bold tracking-tight text-brand" href="#">
<span class="">AD</span>
<span class="inline-flex items-center justify-center relative">
<i class="fa-solid fa-paw text-brand text-xl"></i>
</span>
<span class="">PTLY</span>
</a>
<!-- Primary Navigation Links -->
<nav class="hidden md:flex items-center space-x-8 text-sm font-medium">
<a class="text-brand font-semibold transition-colors" href="#">Browse pets</a>
<a class="text-gray-600 hover:text-brand transition-colors" href="#">adoption process</a>
<a class="text-gray-600 hover:text-brand transition-colors" href="#">Donate</a>

<a class="text-gray-600 hover:text-brand transition-colors" href="#">About</a>
</nav>
<!-- Account / Action Controls -->
<div class="flex items-center space-x-6">
<button aria-label="Favorites" class="text-brand hover:opacity-80 transition-opacity">
<i class="fa-solid fa-heart text-xl"></i>
</button>
<a class="text-sm font-medium text-brand hover:underline" href="#">Login</a>
<a class="px-6 py-2 rounded-full bg-brand text-white text-sm font-medium hover:bg-brand-hover transition-colors shadow-sm" href="#">
          Sign in
        </a>
</div>
</div>
</header>
<!-- END: NavigationBar -->
<!-- BEGIN: MainContent -->
<main class="flex-grow max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full">
<!-- Breadcrumb Navigation -->
<nav class="text-xs text-gray-500 mb-6 flex items-center gap-2">
<a class="hover:underline text-gray-600 font-medium" href="#">Home</a>
<i class="fa-solid fa-chevron-right text-[10px] text-gray-400"></i>
<span class="text-brand font-medium">Browse Pets</span>
</nav>
<!-- Page Title & Subtitle -->
<section class="mb-8">
<h1 class="text-3xl sm:text-4xl font-bold text-[#2A2B2E] tracking-tight">Find Your Perfect Companion</h1>
<p class="mt-2 text-gray-500 text-sm sm:text-base">Browse adoptable pets from trusted shelters and rescue organizations.</p>
</section>
<!-- Content Split Layout -->
<div class="flex flex-col lg:flex-row items-start gap-8">
<!-- BEGIN: FilterSidebar -->
<aside class="w-full lg:w-[310px] flex-shrink-0">
<div class="bg-white rounded-3xl p-6 shadow-sm border border-[#F3EBE7]">
<div class="mb-5">
<h2 class="text-xl font-bold text-brand tracking-tight">Filter Results</h2>
<p class="text-xs text-gray-500 mt-0.5 font-normal">Find your perfect match</p>
</div>
<!-- Filter Form Controls -->
<form class="space-y-4" onsubmit="event.preventDefault();">
<!-- Pet Type Dropdown -->
<div>
<label class="block text-xs font-medium text-gray-700 mb-1.5">Pet Type</label>
<select class="custom-select w-full rounded-2xl border-gray-200 text-xs py-3 px-4 focus:ring-1 focus:ring-brand focus:border-brand bg-white text-gray-700 shadow-sm">
<option selected="">All Animals</option>
<option>Dogs</option>
<option>Cats</option>
<option>Rabbits</option>
<option>Birds</option>
</select>
</div>
<!-- Breed Dropdown -->
<div>
<label class="block text-xs font-medium text-gray-700 mb-1.5">breed</label>
<select class="custom-select w-full rounded-2xl border-gray-200 text-xs py-3 px-4 focus:ring-1 focus:ring-brand focus:border-brand bg-white text-gray-700 shadow-sm">
<option selected="">Any Breed</option>
<option>Domestic Short Hair</option>
<option>Husky</option>
<option>American</option>
</select>
</div>
<!-- Location Input -->
<div>
<label class="block text-xs font-medium text-gray-700 mb-1.5">Location</label>
<input class="w-full rounded-2xl border-gray-200 text-xs py-3 px-4 focus:ring-1 focus:ring-brand focus:border-brand placeholder-gray-400 shadow-sm" placeholder="Enter City" type="text">
</div>
<!-- Expandable Filter Categories -->
<div class="pt-2 space-y-3">
<!-- Age Filter -->
<div class="flex items-center justify-between border border-gray-200 rounded-2xl px-4 py-3 cursor-pointer hover:border-brand transition-colors bg-white">
<div class="flex items-center gap-3">
<i class="fa-solid fa-cake-candles text-brand text-sm w-4"></i>
<span class="text-xs font-medium text-gray-700">Age</span>
</div>
<i class="fa-solid fa-chevron-down text-brand text-xs"></i>
</div>
<!-- Size Filter -->
<div class="flex items-center justify-between border border-gray-200 rounded-2xl px-4 py-3 cursor-pointer hover:border-brand transition-colors bg-white">
<div class="flex items-center gap-3">
<i class="fa-solid fa-ruler-combined text-brand text-sm w-4"></i>
<span class="text-xs font-medium text-gray-700">Size</span>
</div>
<i class="fa-solid fa-chevron-down text-brand text-xs"></i>
</div>
<!-- Gender Filter -->
<div class="flex items-center justify-between border border-gray-200 rounded-2xl px-4 py-3 cursor-pointer hover:border-brand transition-colors bg-white">
<div class="flex items-center gap-3">
<i class="fa-solid fa-venus text-brand text-sm w-4"></i>
<span class="text-xs font-medium text-gray-700">Gender</span>
</div>
<i class="fa-solid fa-chevron-down text-brand text-xs"></i>
</div>
<!-- Color Filter -->
<div class="flex items-center justify-between border border-gray-200 rounded-2xl px-4 py-3 cursor-pointer hover:border-brand transition-colors bg-white">
<div class="flex items-center gap-3">
<i class="fa-solid fa-palette text-brand text-sm w-4"></i>
<span class="text-xs font-medium text-gray-700">color</span>
</div>
<i class="fa-solid fa-chevron-down text-brand text-xs"></i>
</div>
<!-- Good With Filter -->
<div class="flex items-center justify-between border border-gray-200 rounded-2xl px-4 py-3 cursor-pointer hover:border-brand transition-colors bg-white">
<div class="flex items-center gap-3">
<i class="fa-solid fa-tags text-brand text-sm w-4"></i>
<span class="text-xs font-medium text-gray-700">Good With</span>
</div>
<i class="fa-solid fa-chevron-down text-brand text-xs"></i>
</div>
<!-- Shelter Filter -->
<div class="flex items-center justify-between border border-gray-200 rounded-2xl px-4 py-3 cursor-pointer hover:border-brand transition-colors bg-white">
<div class="flex items-center gap-3">
<i class="fa-solid fa-house text-brand text-sm w-4"></i>
<span class="text-xs font-medium text-gray-700">Shelter</span>
</div>
<i class="fa-solid fa-chevron-down text-brand text-xs"></i>
</div>
</div>
</form>
</div>
</aside>
<!-- END: FilterSidebar -->
<!-- BEGIN: ListingSection -->
<section class="flex-1 w-full">
<!-- Search and Sort Top Controls -->
<div class="flex flex-col sm:flex-row items-center justify-between gap-4 mb-6">
<div class="flex items-center w-full sm:max-w-md gap-2">
<div class="relative flex-1">
<input class="w-full rounded-2xl border-gray-200 bg-white text-xs py-3 px-4 focus:ring-1 focus:ring-brand focus:border-brand placeholder-gray-400 shadow-sm" placeholder="Search by name or keyword..." type="text">
</div>
<button aria-label="Search" class="bg-brand text-white w-10 h-10 rounded-xl flex items-center justify-center hover:bg-brand-hover transition-colors flex-shrink-0 shadow-sm">
<i class="fa-solid fa-magnifying-glass text-sm"></i>
</button>
</div>
<div class="flex items-center gap-2 self-end sm:self-center cursor-pointer text-xs font-medium text-gray-600">
<span class="">Sorted by</span>
<i class="fa-solid fa-chevron-down text-brand text-[10px]"></i>
</div>
</div>
<!-- Pets Grid (3 columns) -->
<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
<!-- Card 1: Bella -->
<article class="bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
<div class="relative h-56 w-full overflow-hidden">
<div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
<div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
<h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Bella</h3>
<button aria-label="Favorite Bella" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
<i class="fa-regular fa-heart text-sm"></i>
</button>
</div>
<div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
<div class="space-y-2 border-b border-gray-100 pb-3">
<div class="flex items-center gap-2">
<i class="fa-solid fa-location-dot text-brand w-3.5"></i>
<span class="">Austin, TX</span>
</div>
<div class="flex items-center gap-2">
<i class="fa-solid fa-paw text-brand w-3.5"></i>
<span class="">Domestic Short HairMix</span>
</div>
<div class="flex items-center gap-4">
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
<span class="">Kitten</span>
</div>
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-venus text-brand w-3.5"></i>
<span class="">Female</span>
</div>
</div>
</div>
<div class="flex items-center gap-2 pt-1">
<button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
<button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
<i class="fa-solid fa-info-circle text-xs"></i>
<span class="">More About Me</span>
</button>
</div>
</div>
</article>
<!-- Card 2: Polly -->
<article class="bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
<div class="relative h-56 w-full overflow-hidden">
<div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
<div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
<h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Polly</h3>
<button aria-label="Favorite Polly" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
<i class="fa-regular fa-heart text-sm"></i>
</button>
</div>
<div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
<div class="space-y-2 border-b border-gray-100 pb-3">
<div class="flex items-center gap-2">
<i class="fa-solid fa-location-dot text-brand w-3.5"></i>
<span class="">Sedalia, MO</span>
</div>
<div class="flex items-center gap-2">
<i class="fa-solid fa-paw text-brand w-3.5"></i>
<span class="">Domestic Short Hair</span>
</div>
<div class="flex items-center gap-4">
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
<span class="">Kitten</span>
</div>
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-venus text-brand w-3.5"></i>
<span class="">Female</span>
</div>
</div>
</div>
<div class="flex items-center gap-2 pt-1">
<button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
<button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
<i class="fa-solid fa-info-circle text-xs"></i>
<span class="">More About Me</span>
</button>
</div>
</div>
</article>
<!-- Card 3: Marley -->
<article class="bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
<div class="relative h-56 w-full overflow-hidden">
<div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
<div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
<h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Marley</h3>
<button aria-label="Favorite Marley" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
<i class="fa-regular fa-heart text-sm"></i>
</button>
</div>
<div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
<div class="space-y-2 border-b border-gray-100 pb-3">
<div class="flex items-center gap-2">
<i class="fa-solid fa-location-dot text-brand w-3.5"></i>
<span class="">Green Ridge, MO</span>
</div>
<div class="flex items-center gap-2">
<i class="fa-solid fa-paw text-brand w-3.5"></i>
<span class="">Catahoula Leopard Dog &amp; Boxer</span>
</div>
<div class="flex items-center gap-4">
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
<span class="">(3-8 years)</span>
</div>
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-venus text-brand w-3.5"></i>
<span class="">Female</span>
</div>
</div>
</div>
<div class="flex items-center gap-2 pt-1">
<button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
<button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
<i class="fa-solid fa-info-circle text-xs"></i>
<span class="">More About Me</span>
</button>
</div>
</div>
</article>
<!-- Card 4: Casper -->
<article class="bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
<div class="relative h-56 w-full overflow-hidden">
<div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
<div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
<h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Casper</h3>
<button aria-label="Favorite Casper" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
<i class="fa-regular fa-heart text-sm"></i>
</button>
</div>
<div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
<div class="space-y-2 border-b border-gray-100 pb-3">
<div class="flex items-center gap-2">
<i class="fa-solid fa-location-dot text-brand w-3.5"></i>
<span class="">Warrensburg, MO</span>
</div>
<div class="flex items-center gap-2">
<i class="fa-solid fa-paw text-brand w-3.5"></i>
<span class="">American</span>
</div>
<div class="flex items-center gap-4">
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
<span class="">Adult</span>
</div>
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-mars text-brand w-3.5"></i>
<span class="">Male</span>
</div>
</div>
</div>
<div class="flex items-center gap-2 pt-1">
<button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
<button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
<i class="fa-solid fa-info-circle text-xs"></i>
<span class="">More About Me</span>
</button>
</div>
</div>
</article>
<!-- Card 5: Maleficent -->
<article class="bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
<div class="relative h-56 w-full overflow-hidden">
<div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
<div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
<h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Maleficent</h3>
<button aria-label="Favorite Maleficent" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
<i class="fa-regular fa-heart text-sm"></i>
</button>
</div>
<div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
<div class="space-y-2 border-b border-gray-100 pb-3">
<div class="flex items-center gap-2">
<i class="fa-solid fa-location-dot text-brand w-3.5"></i>
<span class="">Warrensburg, MO</span>
</div>
<div class="flex items-center gap-2">
<i class="fa-solid fa-paw text-brand w-3.5"></i>
<span class="">Husky</span>
</div>
<div class="flex items-center gap-4">
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
<span class="">Adult</span>
</div>
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-venus text-brand w-3.5"></i>
<span class="">Female</span>
</div>
</div>
</div>
<div class="flex items-center gap-2 pt-1">
<button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
<button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
<i class="fa-solid fa-info-circle text-xs"></i>
<span class="">More About Me</span>
</button>
</div>
</div>
</article>
<!-- Card 6: Bailey -->
<article class="bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
<div class="relative h-56 w-full overflow-hidden">
<div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
<div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
<h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Bailey</h3>
<button aria-label="Favorite Bailey" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
<i class="fa-regular fa-heart text-sm"></i>
</button>
</div>
<div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
<div class="space-y-2 border-b border-gray-100 pb-3">
<div class="flex items-center gap-2">
<i class="fa-solid fa-location-dot text-brand w-3.5"></i>
<span class="">Warrensburg, MO</span>
</div>
<div class="flex items-center gap-2">
<i class="fa-solid fa-paw text-brand w-3.5"></i>
<span class="">Domestic Long Hair</span>
</div>
<div class="flex items-center gap-4">
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
<span class="">(3-8 years)</span>
</div>
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-venus text-brand w-3.5"></i>
<span class="">Female</span>
</div>
</div>
</div>
<div class="flex items-center gap-2 pt-1">
<button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
<button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
<i class="fa-solid fa-info-circle text-xs"></i>
<span class="">More About Me</span>
</button>
</div>
</div>
</article>
<!-- Card 7: Lemon -->
<article class="bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
<div class="relative h-56 w-full overflow-hidden">
<div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
<div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
<h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Lemon</h3>
<button aria-label="Favorite Lemon" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
<i class="fa-regular fa-heart text-sm"></i>
</button>
</div>
<div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
<div class="space-y-2 border-b border-gray-100 pb-3">
<div class="flex items-center gap-2">
<i class="fa-solid fa-location-dot text-brand w-3.5"></i>
<span class="">Grandview, MO</span>
</div>
<div class="flex items-center gap-2">
<i class="fa-solid fa-feather text-brand w-3.5"></i>
<span class="">Lovebird</span>
</div>
<div class="flex items-center gap-4">
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
<span class="">Adult</span>
</div>
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-mars text-brand w-3.5"></i>
<span class="">Male</span>
</div>
</div>
</div>
<div class="flex items-center gap-2 pt-1">
<button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
<button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
<i class="fa-solid fa-info-circle text-xs"></i>
<span class="">More About Me</span>
</button>
</div>
</div>
</article>
<!-- Card 8: Danny -->
<article class="bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
<div class="relative h-56 w-full overflow-hidden">
<div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
<div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
<h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Danny</h3>
<button aria-label="Favorite Danny" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
<i class="fa-regular fa-heart text-sm"></i>
</button>
</div>
<div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
<div class="space-y-2 border-b border-gray-100 pb-3">
<div class="flex items-center gap-2">
<i class="fa-solid fa-location-dot text-brand w-3.5"></i>
<span class="">Lee's Summit, MO</span>
</div>
<div class="flex items-center gap-2">
<i class="fa-solid fa-paw text-brand w-3.5"></i>
<span class="">American</span>
</div>
<div class="flex items-center gap-4">
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
<span class="">Young</span>
</div>
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-mars text-brand w-3.5"></i>
<span class="">Male</span>
</div>
</div>
</div>
<div class="flex items-center gap-2 pt-1">
<button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
<button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
<i class="fa-solid fa-info-circle text-xs"></i>
<span class="">More About Me</span>
</button>
</div>
</div>
</article>
<!-- Card 9: Mary Kate -->
<article class="bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
<div class="relative h-56 w-full overflow-hidden">
<div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
<div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
<h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Mary Kate</h3>
<button aria-label="Favorite Mary Kate" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
<i class="fa-regular fa-heart text-sm"></i>
</button>
</div>
<div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
<div class="space-y-2 border-b border-gray-100 pb-3">
<div class="flex items-center gap-2">
<i class="fa-solid fa-location-dot text-brand w-3.5"></i>
<span class="">Warrensburg, MO</span>
</div>
<div class="flex items-center gap-2">
<i class="fa-solid fa-paw text-brand w-3.5"></i>
<span class="">Mixed Breed</span>
</div>
<div class="flex items-center gap-4">
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
<span class="">Puppy</span>
</div>
<div class="flex items-center gap-1.5">
<i class="fa-solid fa-venus text-brand w-3.5"></i>
<span class="">Female</span>
</div>
</div>
</div>
<div class="flex items-center gap-2 pt-1">
<button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
<button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
<i class="fa-solid fa-info-circle text-xs"></i>
<span class="">More About Me</span>
</button>
</div>
</div>
</article>
</div>
<!-- BEGIN: Pagination -->
<div class="mt-12 flex items-center justify-center gap-2 text-sm font-medium text-gray-600">
<button aria-label="Previous Page" class="w-9 h-9 flex items-center justify-center rounded-full border border-gray-200 bg-white hover:border-brand hover:text-brand transition-colors">
<i class="fa-solid fa-chevron-left text-xs"></i>
</button>
<button class="w-9 h-9 flex items-center justify-center rounded-full bg-brand text-white shadow-sm font-semibold">
            1
          </button>
<button class="w-9 h-9 flex items-center justify-center rounded-full border border-gray-200 bg-white hover:border-brand hover:text-brand transition-colors">
            2
          </button>
<button class="w-9 h-9 flex items-center justify-center rounded-full border border-gray-200 bg-white hover:border-brand hover:text-brand transition-colors">
            3
          </button>
<span class="px-1 text-gray-400">...</span>
<button class="w-9 h-9 flex items-center justify-center rounded-full border border-gray-200 bg-white hover:border-brand hover:text-brand transition-colors">
            12
          </button>
<button aria-label="Next Page" class="w-9 h-9 flex items-center justify-center rounded-full border border-gray-200 bg-white hover:border-brand hover:text-brand transition-colors">
<i class="fa-solid fa-chevron-right text-xs"></i>
</button>
</div>
<!-- END: Pagination -->
</section>
<!-- END: ListingSection -->
</div>
</main>
<!-- END: MainContent -->
<!-- BEGIN: MainFooter -->
<footer class="bg-[#23262A] text-[#9A9EA6] mt-20 relative overflow-hidden">
<!-- Watermark Pet Icons -->
<i class="fa-solid fa-paw absolute -top-8 left-64 text-white/[0.03] text-9xl pointer-events-none select-none"></i>
<i class="fa-solid fa-paw absolute top-4 right-10 text-white/[0.03] text-[180px] pointer-events-none select-none"></i>
<i class="fa-solid fa-cat absolute -bottom-6 left-12 text-white/[0.03] text-8xl pointer-events-none select-none"></i>
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-14 pb-10 relative z-10">
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-10">
<!-- Brand Info & Socials -->
<div class="lg:col-span-2 space-y-4">
<a class="flex items-center gap-1 text-2xl font-bold tracking-tight text-brand" href="#">
<span class="">AD</span>
<span class="inline-flex items-center justify-center">
<i class="fa-solid fa-paw text-brand text-xl"></i>
</span>
<span class="">PTLY</span>
</a>
<p class="text-xs text-gray-400 max-w-sm leading-relaxed">
            Helping rescue pets find safe, loving homes and lifelong companionship.
          </p>
<div class="flex items-center gap-3 pt-2">
<a aria-label="Facebook" class="w-8 h-8 rounded bg-[#35393F] text-gray-300 flex items-center justify-center hover:bg-brand hover:text-white transition-colors" href="#">
<i class="fa-brands fa-facebook-f text-xs"></i>
</a>
<a aria-label="Twitter" class="w-8 h-8 rounded bg-[#35393F] text-gray-300 flex items-center justify-center hover:bg-brand hover:text-white transition-colors" href="#">
<i class="fa-brands fa-twitter text-xs"></i>
</a>
<a aria-label="Instagram" class="w-8 h-8 rounded bg-[#35393F] text-gray-300 flex items-center justify-center hover:bg-brand hover:text-white transition-colors" href="#">
<i class="fa-brands fa-instagram text-xs"></i>
</a>
<a aria-label="LinkedIn" class="w-8 h-8 rounded bg-[#35393F] text-gray-300 flex items-center justify-center hover:bg-brand hover:text-white transition-colors" href="#">
<i class="fa-brands fa-linkedin-in text-xs"></i>
</a>
<a aria-label="YouTube" class="w-8 h-8 rounded bg-[#35393F] text-gray-300 flex items-center justify-center hover:bg-brand hover:text-white transition-colors" href="#">
<i class="fa-brands fa-youtube text-xs"></i>
</a>
</div>
</div>
<!-- Column 1: Browse -->
<div class="space-y-3">
<h4 class="text-sm font-semibold text-white tracking-wide">Browse</h4>
<ul class="space-y-2 text-xs">
<li class=""><a class="hover:text-brand transition-colors" href="#">Browse Pets</a></li>
<li class=""><a class="hover:text-brand transition-colors" href="#">Adoption Process</a></li>
<li class=""><a class="hover:text-brand transition-colors" href="#">Success Stories</a></li>
<li class=""><a class="hover:text-brand transition-colors" href="#">About Us</a></li>
</ul>
</div>
<!-- Column 2: Resources -->
<div class="space-y-3">
<h4 class="text-sm font-semibold text-white tracking-wide">Resources</h4>
<ul class="space-y-2 text-xs">
<li class=""><a class="hover:text-brand transition-colors" href="#">FAQ</a></li>
<li class=""><a class="hover:text-brand transition-colors" href="#">Pet Care Tips</a></li>
<li class=""><a class="hover:text-brand transition-colors" href="#">Volunteer</a></li>
<li class=""><a class="hover:text-brand transition-colors" href="#">Support Center</a></li>
</ul>
</div>
<!-- Column 3: Contact -->
<div class="space-y-3">
<h4 class="text-sm font-semibold text-white tracking-wide">Contact</h4>
<ul class="space-y-2 text-xs text-gray-400">
<li class="">helloadoptly@gmail.com</li>
<li class="">+1 (234) 567-890</li>
<li class="">New York, USA</li>
</ul>
</div>
</div>
<!-- Footer Sub-bar -->
<div class="border-t border-gray-700/60 mt-12 pt-6 flex flex-col sm:flex-row items-center justify-center text-[11px] text-gray-400 gap-2">
<p class="">© 2026 Adoptly. All rights reserved.</p>
<span class="hidden sm:inline">|</span>
<div class="flex gap-4">
<a class="hover:text-white transition-colors" href="#">Privacy Policy</a>
<a class="hover:text-white transition-colors" href="#">Terms of Service</a>
</div>
</div>
</div>
</footer>
<!-- END: MainFooter -->    




</body></html>

