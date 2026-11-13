browse_page.php
100%
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta content="width=device-width, initial-scale=1.0" name="viewport">
<title>Adoptly - Browse Pets</title>
<link href="https://fonts.googleapis.com" rel="preconnect">
<link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<script>
tailwind.config = {
  theme: {
    extend: {
      colors: {
        brand: { DEFAULT: '#D96552', hover: '#c55644', light: '#FAECE9', dark: '#27292D', muted: '#7A7D84' },
        page: '#FAF5F3'
      },
      fontFamily: { sans: ['Poppins', 'sans-serif'] }
    }
  }
}
</script>
<style>
body { background-color: #FAF5F3; font-family: 'Poppins', sans-serif; color: #333333; }
.custom-select {
  background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%23D96552' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e");
  background-position: right 0.75rem center;
  background-repeat: no-repeat;
  background-size: 1.25em 1.25em;
  padding-right: 2.5rem;
  appearance: none;
}
.chevron {
  transition: transform 0.2s ease;
}
.rotate-180 {
  transform: rotate(180deg);
}
/* Heart button (same as Donation page) */
.fav { 
  width: 36px; 
  height: 36px; 
  border: 0; 
  border-radius: 50%; 
  background: #FFE1DD; 
  color: #E05A4F; 
  font-size: 16px; 
  cursor: pointer; 
  transition: .2s; 
}
.fav:hover { 
  background: #E05A4F; 
  color: #fff; 
}
</style>
</head>
<body class="min-h-screen flex flex-col antialiased selection:bg-rose-100 selection:text-brand">

<!-- NavigationBar -->
<div id="navbar-placeholder"></div>

<main class="flex-grow max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full">
  <nav class="text-xs text-gray-500 mb-6 flex items-center gap-2">
    <a class="hover:underline text-gray-600 font-medium" href="index.php">Home</a>
    <i class="fa-solid fa-chevron-right text-[10px] text-gray-400"></i>
    <span class="text-brand font-medium">Browse Pets</span>
  </nav>

  <section class="mb-8">
    <h1 class="text-3xl sm:text-4xl font-bold text-[#2A2B2E] tracking-tight">Find Your Perfect Companion</h1>
    <p class="mt-2 text-gray-500 text-sm sm:text-base">Browse adoptable pets from trusted shelters and rescue organizations.</p>
  </section>

  <div class="flex flex-col lg:flex-row items-start gap-8">
    <!-- Filter Sidebar -->
    <aside class="w-full lg:w-[310px] flex-shrink-0 lg:sticky lg:top-4 lg:max-h-[calc(100vh-2rem)] lg:overflow-y-auto">
      <div class="bg-white rounded-3xl p-6 shadow-sm border border-[#F3EBE7]">
        <div class="mb-5">
          <h2 class="text-xl font-bold text-brand tracking-tight">Filter Results</h2>
          <p class="text-xs text-gray-500 mt-0.5 font-normal">Find your perfect match</p>
        </div>

        <form class="space-y-4" onsubmit="event.preventDefault();">
          <!-- Pet Type -->
          <div>
            <label class="block text-xs font-medium text-gray-700 mb-1.5">Pet Type</label>
            <select id="filterType" class="custom-select w-full rounded-2xl border-gray-200 text-xs py-3 px-4 focus:ring-1 focus:ring-brand focus:border-brand bg-white text-gray-700 shadow-sm">
              <option value="All" selected>All Animals</option>
              <option value="Dog">Dogs</option>
              <option value="Cat">Cats</option>
              <option value="Rabbit">Rabbits</option>
              <option value="Bird">Birds</option>
            </select>
          </div>

          <!-- Breed -->
          <div>
            <label class="block text-xs font-medium text-gray-700 mb-1.5">Breed</label>
            <select id="filterBreed" class="custom-select w-full rounded-2xl border-gray-200 text-xs py-3 px-4 focus:ring-1 focus:ring-brand focus:border-brand bg-white text-gray-700 shadow-sm">
              <option value="All" selected>Any Breed</option>
            </select>
          </div>

          <!-- Location -->
          <div>
            <label class="block text-xs font-medium text-gray-700 mb-1.5">Location</label>
            <input id="filterLocation" class="w-full rounded-2xl border-gray-200 text-xs py-3 px-4 focus:ring-1 focus:ring-brand focus:border-brand placeholder-gray-400 shadow-sm" placeholder="Enter City" type="text">
          </div>

          <!-- Expandable Filters (now connected to pets) -->
          <div class="pt-2 space-y-3">
            <!-- Age -->
            <div class="filter-group">
              <div class="filter-header flex items-center justify-between border border-gray-200 rounded-2xl px-4 py-3 cursor-pointer hover:border-brand transition-colors bg-white">
                <div class="flex items-center gap-3">
                  <i class="fa-solid fa-cake-candles text-brand text-sm w-4"></i>
                  <span class="text-xs font-medium text-gray-700">Age</span>
                </div>
                <i class="fa-solid fa-chevron-down text-brand text-xs chevron"></i>
              </div>
              <div class="filter-content hidden mt-2 pl-2 space-y-2 text-xs text-gray-600">
                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="ageFilter" class="age-filter rounded-full text-brand" value="baby"> Baby</label>
                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="ageFilter" class="age-filter rounded-full text-brand" value="kitten"> Kitten</label>
                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="ageFilter" class="age-filter rounded-full text-brand" value="puppy"> Puppy</label>
                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="ageFilter" class="age-filter rounded-full text-brand" value="young"> Young</label>
                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="ageFilter" class="age-filter rounded-full text-brand" value="adult"> Adult</label>
                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="ageFilter" class="age-filter rounded-full text-brand" value="senior"> Senior</label>
            
              </div>
            </div>

            <!-- Size -->
            <div class="filter-group">
              <div class="filter-header flex items-center justify-between border border-gray-200 rounded-2xl px-4 py-3 cursor-pointer hover:border-brand transition-colors bg-white">
                <div class="flex items-center gap-3">
                  <i class="fa-solid fa-ruler-combined text-brand text-sm w-4"></i>
                  <span class="text-xs font-medium text-gray-700">Size</span>
                </div>
                <i class="fa-solid fa-chevron-down text-brand text-xs chevron"></i>
              </div>
              <div class="filter-content hidden mt-2 pl-2 space-y-2 text-xs text-gray-600">
                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="sizeFilter" class="size-filter rounded-full text-brand" value="small"> Small</label>
                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="sizeFilter" class="size-filter rounded-full text-brand" value="medium"> Medium</label>
                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="sizeFilter" class="size-filter rounded-full text-brand" value="large"> Large</label>
              </div>
            </div>

            <!-- Gender -->
            <div class="filter-group">
              <div class="filter-header flex items-center justify-between border border-gray-200 rounded-2xl px-4 py-3 cursor-pointer hover:border-brand transition-colors bg-white">
                <div class="flex items-center gap-3">
                  <i class="fa-solid fa-venus text-brand text-sm w-4"></i>
                  <span class="text-xs font-medium text-gray-700">Gender</span>
                </div>
                <i class="fa-solid fa-chevron-down text-brand text-xs chevron"></i>
              </div>
              <div class="filter-content hidden mt-2 pl-2 space-y-2 text-xs text-gray-600">
                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="genderFilter" class="gender-filter rounded-full text-brand" value="male"> Male</label>
                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="genderFilter" class="gender-filter rounded-full text-brand" value="female"> Female</label>
              </div>
            </div>

            <!-- Color -->
            <div class="filter-group">
              <div class="filter-header flex items-center justify-between border border-gray-200 rounded-2xl px-4 py-3 cursor-pointer hover:border-brand transition-colors bg-white">
                <div class="flex items-center gap-3">
                  <i class="fa-solid fa-palette text-brand text-sm w-4"></i>
                  <span class="text-xs font-medium text-gray-700">Color</span>
                </div>
                <i class="fa-solid fa-chevron-down text-brand text-xs chevron"></i>
              </div>
              <div class="filter-content hidden mt-2 pl-2 space-y-2 text-xs text-gray-600">
                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="colorFilter" class="color-filter rounded-full text-brand" value="black"> Black</label>
                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="colorFilter" class="color-filter rounded-full text-brand" value="white"> White</label>
                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="colorFilter" class="color-filter rounded-full text-brand" value="brown"> Brown</label>
                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="colorFilter" class="color-filter rounded-full text-brand" value="mixed"> Mixed</label>
              </div>
            </div>

           <!-- Good With -->
<div class="filter-group">
  <div class="filter-header flex items-center justify-between border border-gray-200 rounded-2xl px-4 py-3 cursor-pointer hover:border-brand transition-colors bg-white">
    <div class="flex items-center gap-3">
      <i class="fa-solid fa-tags text-brand text-sm w-4"></i>
      <span class="text-xs font-medium text-gray-700">Good With</span>
    </div>
    <i class="fa-solid fa-chevron-down text-brand text-xs chevron"></i>
  </div>
  <div class="filter-content hidden mt-2 pl-2 space-y-2 text-xs text-gray-600">
    <label class="flex items-center gap-2 cursor-pointer">
      <input type="radio" name="goodWithFilter" class="goodwith-filter rounded-full text-brand" value="all" checked> All
    </label>
    <label class="flex items-center gap-2 cursor-pointer">
      <input type="radio" name="goodWithFilter" class="goodwith-filter rounded-full text-brand" value="dog"> Dogs
    </label>
    <label class="flex items-center gap-2 cursor-pointer">
      <input type="radio" name="goodWithFilter" class="goodwith-filter rounded-full text-brand" value="cat"> Cats
    </label>
    <label class="flex items-center gap-2 cursor-pointer">
      <input type="radio" name="goodWithFilter" class="goodwith-filter rounded-full text-brand" value="bird"> Birds
    </label>
    <label class="flex items-center gap-2 cursor-pointer">
      <input type="radio" name="goodWithFilter" class="goodwith-filter rounded-full text-brand" value="rabbit"> Rabbits
    </label>
  </div>
</div>

    </aside>

    <!-- Listing Section -->
    <section class="flex-1 w-full">
      <div class="flex flex-col sm:flex-row items-center justify-between gap-4 mb-6">
        <div class="flex items-center w-full sm:max-w-md gap-2">
          <div class="relative flex-1">
            <input id="petSearchInput" class="w-full rounded-2xl border-gray-200 bg-white text-xs py-3 px-4 focus:ring-1 focus:ring-brand focus:border-brand placeholder-gray-400 shadow-sm" placeholder="Search by name or keyword..." type="text">
          </div>
          <button aria-label="Search" class="bg-brand text-white w-10 h-10 rounded-xl flex items-center justify-center hover:bg-brand-hover transition-colors flex-shrink-0 shadow-sm">
            <i class="fa-solid fa-magnifying-glass text-sm"></i>
          </button>
        </div>

        <!-- Sorted by -->
        <div class="relative self-end sm:self-center">
          <div id="sortHeader" class="flex items-center gap-2 cursor-pointer text-xs font-medium text-gray-600 hover:text-brand transition-colors">
            <span>Sorted by</span>
            <i id="sortChevron" class="fa-solid fa-chevron-down text-brand text-[10px] transition-transform"></i>
          </div>
          <div id="sortDropdown" class="hidden absolute right-0 mt-2 w-44 bg-white border border-gray-200 rounded-xl shadow-lg py-2 z-20 text-xs">
            <button class="sort-option w-full text-left px-4 py-2 hover:bg-brand-light hover:text-brand transition-colors" data-sort="newest">Newest</button>
            <button class="sort-option w-full text-left px-4 py-2 hover:bg-brand-light hover:text-brand transition-colors" data-sort="oldest">Oldest</button>
            <button class="sort-option w-full text-left px-4 py-2 hover:bg-brand-light hover:text-brand transition-colors" data-sort="name-asc">Name A-Z</button>
            <button class="sort-option w-full text-left px-4 py-2 hover:bg-brand-light hover:text-brand transition-colors" data-sort="name-desc">Name Z-A</button>
          </div>
        </div>

        </div>

      <div id="noResultsMsg" class="hidden py-12 text-center text-gray-500 text-sm" role="status" aria-live="polite">
        No available pets.
      </div>

      <div id="petsGrid" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
        <!-- All your original pet cards stay here exactly the same -->
        <!-- Card 1: Bella -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg" alt="Bella" class="w-full h-full object-cover">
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
                <span class="location-text">Austin, TX</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short HairMix</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Kitten</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
			<a href="php/Pet_details.php" class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</a>
              <a href="php/Pet_details.php" class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
  <i class="fa-solid fa-info-circle text-xs"></i>
  <span>More About Me</span>
</a>
            </div>
          </div>
        </article>

        <!-- Card 2: Polly -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Calico - Tortoiseshell/Polly/calico-kitten-mosaic.jpg" alt="Polly" class="w-full h-full object-cover">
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
                <span class="location-text">Sedalia, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Kitten</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 3: Marley -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Marley (2).jpg" alt="Marley" class="w-full h-full object-cover">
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
                <span class="location-text">Green Ridge, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Catahoula Leopard Dog & Boxer</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 4: Casper -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/casper.jpg" alt="Casper" class="w-full h-full object-cover">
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
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 5: Maleficent -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/maleficent.jpg" alt="Maleficent" class="w-full h-full object-cover">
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
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Husky</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 6: Pearl -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Domestic Long Hair/Pearl/domestic-longhair-v0-dxp2wyouyg9g1.jpg" alt="Pearl" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Pearl</h3>
            <button aria-label="Favorite Pearl" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Long Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 7: Lemon -->
        <article data-type="Bird" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/lemon.jpg" alt="Lemon" class="w-full h-full object-cover">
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
                <span class="location-text">Grandview, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-feather text-brand w-3.5"></i>
                <span class="breed-text">Lovebird</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 8: Danny -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/danny.jpg" alt="Danny" class="w-full h-full object-cover">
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
                <span class="location-text">Lee's Summit, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Young</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 9: Ellie -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Dogs/Aspin/Ellie/aspin-breed-v0-bgr9yitmad1d1.jpg" alt="Ellie" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Ellie</h3>
            <button aria-label="Favorite Ellie" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Mixed Breed</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Puppy</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>
		
		  <!-- Card 1: Kitty -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Puspin/Kitty/2ed5a3da-39ea-4575-bd74-2943d4910b76.jpg" alt="Kitty" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Kitty</h3>
            <button aria-label="Favorite Kity" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Austin, TX</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short HairMix</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Kitten</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 2: Des -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Calico - Tortoiseshell/Des/male-calico-cat-hero.jpg" alt="Des" class="w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Des</h3>
            <button aria-label="Favorite Des" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Sedalia, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Old</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 3: Luna -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/luna.jpg" alt="Luna" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Luna</h3>
            <button aria-label="Favorite Luna" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Green Ridge, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Catahoula Leopard Dog & Boxer</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 4: Cotton -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/cotton.jpg" alt="Cotton" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Cotton</h3>
            <button aria-label="Favorite Cotton" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 5: Sophie -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Sophie.jpg" alt="Sophie" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Sophie</h3>
            <button aria-label="Favorite Sophie" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Husky</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 6: Shadow -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Domestic Long Hair/Shadow/my-black-domestic-long-hair-cat-is-getting-large-wondering-v0-6hw1h1te4plf1.jpg" alt="Shadow" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Shadow</h3>
            <button aria-label="Favorite Shadow" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Long Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 7: Binx -->
        <article data-type="Bird" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Binx.jpg" alt="Binx" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Binx</h3>
            <button aria-label="Favorite Binx" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Grandview, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-feather text-brand w-3.5"></i>
                <span class="breed-text">Lovebird</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 8: Onyx -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Onyx.jpg" alt="Onyx" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Onyx</h3>
            <button aria-label="Favorite Onyx" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Lee's Summit, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Young</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 9: Nala -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Dogs/Aspin/Nala/ipagmayabang-ko-lang-ang-magkapatid-na-aspin-ko-ampopogi-eh-v0-1887fi15g7jf1.jpg" alt="Nala" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Nala</h3>
            <button aria-label="Favorite Nala" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Mixed Breed</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Puppy</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>
		
      <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Puspin/Lily/9c5827aa-a1ea-4286-8a98-cb716b9b9160.jpg" alt="Lily" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Lily</h3>
            <button aria-label="Favorite Lily" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Austin, TX</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short HairMix</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(2-4 Years Old)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 2: Cookie -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Calico - Tortoiseshell/Cookie/calico-kitten-sitting-on-blue-rug.jpg" alt="Cookie" class="w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Cookie</h3>
            <button aria-label="Favorite Cookie" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Sedalia, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Kitten</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 3: Misty -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Misty.jpg" alt="Misty" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Misty</h3>
            <button aria-label="Favorite Misty" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Green Ridge, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Catahoula Leopard Dog & Boxer</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 4: Flopsy -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/flopsy.jpg" alt="Flopsy" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Flopsy</h3>
            <button aria-label="Favorite Flopsy" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 5: Fluffy -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Fluffy.jpg" alt="Fluffy" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Fluffy</h3>
            <button aria-label="Favorite Fluffy" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Husky</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 6: Cinnamon -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Domestic Long Hair/Cinnamon/80bcc2074967c77551143d1189c4aafd.jpg" alt="Cinnamon" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Cinnamon</h3>
            <button aria-label="Favorite Cinnamon" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Long Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 7: Benny -->
        <article data-type="Bird" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Benny.jpg" alt="Benny" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Benny</h3>
            <button aria-label="Favorite Benny" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Grandview, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-feather text-brand w-3.5"></i>
                <span class="breed-text">Lovebird</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 8: Toby -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Toby.jpg" alt="Toby" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Toby</h3>
            <button aria-label="Favorite Toby" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Lee's Summit, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Young</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 9: Mary -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Dogs/Aspin/Mary/103118815_3251143828270612_7380936319192119132_n.jpg" alt="Mary" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Mary</h3>
            <button aria-label="Favorite Mary" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Mixed Breed</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Puppy</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>
		
		  <!-- Card 1: Snow -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Siamese Mix/Snow/0jkuy2asmb6b1.jpg" alt="Snow" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Snow</h3>
            <button aria-label="Favorite Snow" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Austin, TX</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short HairMix</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Kitten</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 2: Kiki -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Siamese Mix/Kiki/is-she-siamese-or-mixed-breed-v0-0k10xmuzu8id1.jpg" alt="Kiki" class="w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Kiki</h3>
            <button aria-label="Favorite Kiki" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Sedalia, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(2-3 Years Old)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 3: Lucy -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/lucy.jpg" alt="Lucy" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Lucy</h3>
            <button aria-label="Favorite Lucy" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Green Ridge, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Catahoula Leopard Dog & Boxer</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 4: Bunbun -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Bunbun.jpg" alt="Bunbun" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Bunbun</h3>
            <button aria-label="Favorite Bunbun" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 5: Zoey -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Zoey.jpg" alt="Zoey" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Zoey</h3>
            <button aria-label="Favorite Zoey" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Husky</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 6: Minnie -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Domestic Long Hair/Minnie/maine-coon-or-domestic-longhair-first-two-pics-are-him-at-6-v0-ambnkfwxfjv91.jpg" alt="Minnie" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Minnie</h3>
            <button aria-label="Favorite Minnie" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Long Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 7: Rio -->
        <article data-type="Bird" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Rio.jpg" alt="Rio" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Rio</h3>
            <button aria-label="Favorite Rio" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Grandview, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-feather text-brand w-3.5"></i>
                <span class="breed-text">Lovebird</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 8: Nibbles -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Nibbles.jpg" alt="Nibbles" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Nibbles</h3>
            <button aria-label="Favorite Nibbles" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Lee's Summit, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Young</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 9: Pixie -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Dogs/Aspin/Pixie/he-knows-hes-handsome-v0-aigbh09b2hph1.jpg" alt="Pixie" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Pixie</h3>
            <button aria-label="Favorite Pixie" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Mixed Breed</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Puppy</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>
		
		 <!-- Card 1: Sam -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Puspin/Sam/help-wanted-missing-black-puspin-cat-in-pasig-city-v0-a79de5gy12wh1.jpg" alt="Sam" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Sam</h3>
            <button aria-label="Favorite Sam" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Austin, TX</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short HairMix</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>young</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 2: Yenyen -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Persian - Persian Mix/Yinyin/hi-im-almost-a-new-persian-owner-were-on-a-trial-run-to-see-v0-1pr0of7widw81.jpg" alt="Yenyen" class="w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Yenyen</h3>
            <button aria-label="Favorite Yenyen" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Sedalia, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic long Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Old</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 3: Toffee -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Toffee.jpg" alt="Toffee" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Toffee</h3>
            <button aria-label="Favorite Toffee" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Green Ridge, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Catahoula Leopard Dog & Boxer</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 4: Pico -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Pico.jpg" alt="Pico" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Pico</h3>
            <button aria-label="Favorite Pico" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 5: Molly -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Molly.jpg" alt="Molly" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Molly</h3>
            <button aria-label="Favorite Molly" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Husky</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 6: Cleo -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Domestic Long Hair/Cleo/images (3).jpg" alt="Cleo" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Cleo</h3>
            <button aria-label="Favorite Cleo" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Long Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 7: Rocky -->
        <article data-type="Bird" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Rocky.jpg" alt="Rocky" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Rocky</h3>
            <button aria-label="Favorite Rocky" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Grandview, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-feather text-brand w-3.5"></i>
                <span class="breed-text">Lovebird</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 8: Pip -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Pip.jpg" alt="Pip" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Pip</h3>
            <button aria-label="Favorite Pip" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Lee's Summit, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Young</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 9: Chase -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Dogs/Aspin/Chase/ang-hirap-nila-kuhanan-ng-picture-v0-bg3yxzly2ulh1.jpg" alt="Chase" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Chase</h3>
            <button aria-label="Favorite Chase" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Mixed Breed</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Puppy</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>
		
		 <!-- Card 1: Stefan -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Siamese Mix/Stefan/can-cats-look-like-this-without-having-siamese-in-their-v0-ajdau9jhtjbd1.jpg" alt="Stefan" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Stefan</h3>
            <button aria-label="Favorite Stefan" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Austin, TX</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short HairMix</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>4 Years Old</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 2: Zyn -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Siamese Mix/Zyn/is-my-kitten-siamese-mixed-v0-uwcql4a5jvle1.jpg" alt="Zyn" class="w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Zyn</h3>
            <button aria-label="Favorite Zyn" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Sedalia, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic No Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>3 Years Old</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 3: Ginger -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Ginger.jpg" alt="Ginger" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Ginger</h3>
            <button aria-label="Favorite Ginger" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Green Ridge, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Catahoula Leopard Dog & Boxer</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 4: Dusty -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Dusty.jpg" alt="Dusty" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Dusty</h3>
            <button aria-label="Favorite Dusty" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 5: Ferscia -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Ferscia.jpg" alt="Ferscia" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Ferscia</h3>
            <button aria-label="Favorite Ferscia" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Husky</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 6: Mimi -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Persian - Persian Mix/Mimi/why-is-my-white-persian-slowly-getting-dark-gray-fur-we-v0-n4r154c4eita1.jpg" alt="Mimi" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Mimi</h3>
            <button aria-label="Favorite Mimi" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Long Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 7: Robin -->
        <article data-type="Bird" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/robin.jpg" alt="Robin" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Robin</h3>
            <button aria-label="Favorite Robin" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Grandview, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-feather text-brand w-3.5"></i>
                <span class="breed-text">Lovebird</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 8: Pumpkin -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/pumpkin.jpg" alt="Pumpkin" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Pumpkin</h3>
            <button aria-label="Favorite Pumpkin" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Lee's Summit, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Young</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 9: Winter -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/winter.jpg" alt="Winter" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Winter</h3>
            <button aria-label="Favorite Winter" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Mixed Breed</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Puppy</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>
		
		 <!-- Card 1: Fery -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Persian - Persian Mix/Fery/just-wanted-to-share-our-persian-xs-v0-ra1tc3s637rd1.jpg" alt="Fery" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Fery</h3>
            <button aria-label="Favorite Fery" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Austin, TX</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short HairMix</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>2 Years Old</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 2: Vinz -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Siamese Mix/Vinz/can-my-cat-be-a-half-siamese-she-looks-like-a-full-siamese-v0-2rznundapd1d1.jpg" alt="Vinz" class="w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Vinz</h3>
            <button aria-label="Favorite Vinz" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Sedalia, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(1-4 Years Old)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 3: Marley -->
        

        <!-- Card 4: Chestnut -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/chestnut.jpg" alt="Chestnut" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Chestnut</h3>
            <button aria-label="Favorite Chestnut" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
</article>


        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Persian - Persian Mix/Solar/ju7t3fboq43f1.jpg" alt="Solar" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Solar</h3>
            <button aria-label="Favorite Solar" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Long Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 7: Bluby -->
        <article data-type="Bird" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/bluby.jpg" alt="Bluby" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Bluby</h3>
            <button aria-label="Favorite Bluby" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Grandview, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-feather text-brand w-3.5"></i>
                <span class="breed-text">Lovebird</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 8: Kaki -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Kaki.jpg" alt="Kaki" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Kaki</h3>
            <button aria-label="Favorite Kaki" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Lee's Summit, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Young</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 9: Mary Kate -->
        
		
		 <!-- Card 1: Owi -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Puspin/Owi/lost-my-first-puspin-cat-today-v0-5ky958mha7og1.jpg" alt="Owi" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Owi</h3>
            <button aria-label="Favorite Owi" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Austin, TX</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>1 Year Old</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 2: Jen -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Calico - Tortoiseshell/Jen/calico-cats-profile-554694-hero-c7ba9806ce1f4fb1b4d4edc2fd820a0d.jpg" alt="Jen" class="w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Jen</h3>
            <button aria-label="Favorite Jen" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Sedalia, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(4-7 Years Old)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 3: Nightmare -->
        <article data-type="Dog" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/nightmare.jpg" alt="Nightmare" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Nightmare</h3>
            <button aria-label="Favorite Nightmare" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Green Ridge, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Catahoula Leopard Dog & Boxer</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 Years Old)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 4: Makmak -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/makmak.jpg" alt="Makmak" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Makmak</h3>
            <button aria-label="Favorite Makmak" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 5: Maleficent -->
        

        <!-- Card 6: Orange -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Persian - Persian Mix/Orange/is-this-beautiful-boy-a-persian-v0-503ne22skq1c1.jpg" alt="Orange" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Orange</h3>
            <button aria-label="Favorite Orange" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Long Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 7: Sun -->
        <article data-type="Bird" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/sun.jpg" alt="Sun" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Sun</h3>
            <button aria-label="Favorite Sun" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Grandview, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-feather text-brand w-3.5"></i>
                <span class="breed-text">Lovebird</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 8: Ash -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/ash.jpg" alt="Ash" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Ash</h3>
            <button aria-label="Favorite Ash" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Lee's Summit, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Young</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 9: Mary Kate -->
        
		
		 <!-- Card 1: Stella -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/Cats/Calico - Tortoiseshell/Stella/calico-cat-breed-guide-400029.jpg" alt="Stella" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Stella</h3>
            <button aria-label="Favorite Stella" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Austin, TX</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short HairMix</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>5 Years Old</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 2: Kain -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/kain.jpg" alt="Kain" class="w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Kain</h3>
            <button aria-label="Favorite Kain" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Sedalia, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Kitten</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 3: Marley -->
        

        <!-- Card 4: Jeje -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Jeje.jpg" alt="Jeje" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Jeje</h3>
            <button aria-label="Favorite Jeje" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 5: Maleficent -->
        

        <!-- Card 6: Talia -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/talia.jpg" alt="Talia" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Talia</h3>
            <button aria-label="Favorite Talia" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Long Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 7: Sky -->
        <article data-type="Bird" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/sky.jpg" alt="Sky" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Sky</h3>
            <button aria-label="Favorite Sky" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Grandview, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-feather text-brand w-3.5"></i>
                <span class="breed-text">Lovebird</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 8: Lucky -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/lucky.jpg" alt="Lucky" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Lucky</h3>
            <button aria-label="Favorite Lucky" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Lee's Summit, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Young</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 9: Mary Kate -->
        
		
		 <!-- Card 1: Browny -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/browny.jpg" alt="Browny" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Browny</h3>
            <button aria-label="Favorite Browny" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Austin, TX</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short HairMix</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>2 Year Old</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 2: haily -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/Haily.jpg" alt="Haily" class="w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Haily</h3>
            <button aria-label="Favorite Haily" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Sedalia, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(1-6 Years Old)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 3: Marley -->
        

        <!-- Card 4: Waffles -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/waffles.jpg" alt="Waffles" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Waffles</h3>
            <button aria-label="Favorite Waffles" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 5: Maleficent -->
        

        <!-- Card 6: Tuby -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/tuby.jpg" alt="Tuby" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Tuby</h3>
            <button aria-label="Favorite Tuby" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Long Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 7: Babi -->
        <article data-type="Bird" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/babi.jpg" alt="Babi" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Babi</h3>
            <button aria-label="Favorite Babi" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Grandview, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-feather text-brand w-3.5"></i>
                <span class="breed-text">Lovebird</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 8: Hani -->
        <article data-type="Rabbit" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/hani.jpg" alt="Hani" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Hani</h3>
            <button aria-label="Favorite Hani" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Lee's Summit, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Young</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 9: Mary Kate -->
        
		
		 <!-- Card 1: Dim -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/dim.jpg" alt="Dim" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Dim</h3>
            <button aria-label="Favorite Dim" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Austin, TX</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short HairMix</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(1-4 Years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 2: Alex -->
        <article data-type="Cat" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/alex.jpg" alt="Alex" class="w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Alex</h3>
            <button aria-label="Favorite Alex" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Sedalia, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Kitten</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 3: Marley -->
       

        <!-- Card 4: Velvet -->
       <article data-type="Bird" data-size= "Large" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/velvet.jpg" alt="Velvet" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Velvet</h3>
            <button aria-label="Favorite Velvet" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 5: Maleficent -->
        

        <!-- Card 6: Zaza -->
        <article data-type="Cat" data-size="Meduim" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/zaza.jpg" alt="Zaza" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Zaza</h3>
            <button aria-label="Favorite Zaza" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Long Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 7: bell -->
        <article data-type="Bird" data-size= "Small" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/bell.jpg" alt="Bell" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Bell</h3>
            <button aria-label="Favorite Bell" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Grandview, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-feather text-brand w-3.5"></i>
                <span class="breed-text">Lovebird</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 8: Moby -->
        <article data-type="Rabbit" data-size= "Small" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/moby.jpg" alt="Moby" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Moby</h3>
            <button aria-label="Favorite Moby" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Lee's Summit, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Young</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 9: Mary Kate -->
        
		
		 <!-- Card 1: Mely -->
        <article data-type="Cat" data-size= "Meduim" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/mely.jpg" alt="Mely" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Mely</h3>
            <button aria-label="Favorite Mely" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Austin, TX</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Kitten</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 2: Alexis -->
        <article data-type="Cat" data-size= "Meduim" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/alexis.jpg" alt="Alexis" class="w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Alexis</h3>
            <button aria-label="Favorite Alexis" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Sedalia, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Short Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(5-8 Years Old)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 3: Marley -->
        

        <!-- Card 4: Sevis -->
        <article data-type="Rabbit" data-size= "Small" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/sevi.jpg" alt="Sevi" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Sevi</h3>
            <button aria-label="Favorite Sevi" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 5: Maleficent -->
        

        <!-- Card 6: Bean -->
        <article data-type="Cat" data-size= "Medium"  class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/bean.jpg" alt="Bean" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Bean</h3>
            <button aria-label="Favorite Bean" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Warrensburg, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">Domestic Long Hair</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>(3-8 years)</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-venus text-brand w-3.5"></i>
                  <span>Female</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 7: Sansan -->
        <article data-type="Bird" data-size= "Large" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/sansan.jpg" alt="Sansan" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Sansan</h3>
            <button aria-label="Favorite Sansan" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Grandview, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-feather text-brand w-3.5"></i>
                <span class="breed-text">Lovebird</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Adult</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 8: Panpan -->
        <article data-type="Rabbit" data-size= "Small"  class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="images/pet/panpan.jpg" alt="Panpan" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide">Panpan</h3>
            <button aria-label="Favorite Panpan" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text">Lee's Summit, MO</span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text">American</span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span>Young</span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-mars text-brand w-3.5"></i>
                  <span>Male</span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <button class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</button>
              <button class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </button>
            </div>
          </div>
        </article>

        <!-- Card 9: Mary Kate -->
        
        <!-- ===== Pages 13-51 =====
             Isang row = isang pet. Palitan ang 3rd na value (image path) para malagyan ng larawan.
             Format: [name, type, image, location, breed, age, gender] -->
<?php
$morePets = [
    ['Coco', 'Dog', 'images/pet/coco.jpg', 'Baguio', 'Beagle', 'Puppy', 'Female'],
    ['Daisy', 'Dog', 'images/pet/daisy.jpg', 'Cebu City', 'Beagle', 'Adult', 'Female'],
    ['Oreo', 'Dog', 'images/pet/oreo.jpg', 'Manila', 'Beagle', 'Puppy', 'Female'],
    ['Willow', 'Dog', 'images/pet/willow.jpg', 'Cagayan de Oro', 'Beagle', 'Adult', 'Female'],
    ['Bambi', 'Dog', 'images/pet/bambi.jpg', 'Baguio', 'Beagle', 'Puppy', 'Female'],
    ['Momo', 'Dog', 'images/pet/Momo.jpg', 'Cebu City', 'Beagle', 'Adult', 'Female'],
    ['Nuggets', 'Dog', 'images/pet/Nugget.jpg', 'Manila', 'Beagle', 'Puppy', 'Female'],
    ['Tofu', 'Dog', 'images/pet/Tofu.jpg', 'Cagayan de Oro', 'Beagle', 'Adult', 'Female'],
    ['Waffle', 'Dog', 'images/pet/waffle.jpg', 'Baguio', 'Beagle', 'Puppy', 'Female'],
    ['Patch', 'Dog', 'images/pet/patch.jpg', 'Cebu City', 'Beagle', 'Adult', 'Female'],
    ['Sprout', 'Dog', 'images/pet/sprout.jpg', 'Manila', 'Beagle', 'Puppy', 'Female'],
    ['Tinker', 'Dog', 'images/pet/tinker.jpg', 'Cagayan de Oro', 'Beagle', 'Adult', 'Female'],
    ['Poppy', 'Dog', 'images/pet/Poppy.jpg', 'Baguio', 'Beagle', 'Puppy', 'Female'],
    ['Twinkle', 'Dog', 'images/pet/Twinkle.jpg', 'Cebu City', 'Beagle', 'Adult', 'Female'],
    ['Chippy', 'Dog', 'images/pet/Chippy.jpg', 'Manila', 'Beagle', 'Puppy', 'Female'],
    ['Sunny', 'Dog', 'images/pet/Sunny.jpg', 'Cagayan de Oro', 'Beagle', 'Adult', 'Female'],
    ['Clover', 'Dog', 'images/pet/Clover.jpg', 'Baguio', 'Beagle', 'Puppy', 'Female'],
    ['Bobs', 'Rabbit', 'images/pet/bob.jpg', 'Quezon City', 'Local/Native Mix', 'Senior', 'Male'],
    ['Pennu', 'Rabbit', 'images/pet/pennu.jpg', 'Cebu City', 'Netherland Dwarf', 'Baby', 'Female'],
    ['Nakba', 'Rabbit', 'images/pet/nakba.jpg', 'Davao City', 'Holland Lop', 'Young', 'Male'],
    ['Jasper', 'Rabbit', 'images/pet/jasper.jpg', 'Baguio', 'Mini Rex', 'Adult', 'Female'],
    ['Mango', 'Rabbit', 'images/pet/mango.jpg', 'Iloilo City', 'Lionhead', 'Senior', 'Male'],
    ['Ruby', 'Rabbit', 'images/pet/ruby.jpg', 'Cagayan de Oro', 'Local/Native Mix', 'Baby', 'Female'],
    ['Pipe', 'Rabbit', 'images/pet/pipe.jpg', 'Bacolod', 'Netherland Dwarf', 'Young', 'Male'],
    ['Cinna', 'Rabbit', 'images/pet/cinna.jpg', 'Manila', 'Holland Lop', 'Adult', 'Female'],
    ['Louie', 'Rabbit', 'images/pet/louie.jpg', 'Quezon City', 'Mini Rex', 'Senior', 'Male'],
    ['Olive', 'Rabbit', 'images/pet/olive.jpg', 'Cebu City', 'Lionhead', 'Baby', 'Female'],
    ['Polca', 'Rabbit', 'images/pet/polca.jpg', 'Davao City', 'Local/Native Mix', 'Young', 'Male'],
    ['Bubble', 'Rabbit', 'images/pet/bubble.jpg', 'Baguio', 'Netherland Dwarf', 'Adult', 'Female'],
    ['Marshal', 'Rabbit', 'images/pet/marshal.jpg', 'Iloilo City', 'Holland Lop', 'Senior', 'Male'],
    ['Latte', 'Bird', 'images/pet/Latte.jpg', 'Manila', 'Cockatiel', 'Young', 'Male'],
    ['Chai', 'Bird', 'images/pet/chai.jpg', 'Quezon City', 'Lovebirds', 'Adult', 'Female'],
    ['Merry', 'Bird', 'images/pet/Merry.jpg', 'Cebu City', 'Finch', 'Senior', 'Male'],
    ['CrumbleBean', 'Bird', 'images/pet/crumble.jpg', 'Davao City', 'African Gray', 'Baby', 'Female'],
    ['Ducky', 'Bird', 'images/pet/ducky.jpg', 'Baguio', 'Conure', 'Young', 'Male'],
    ['Abby', 'Bird', 'images/pet/abby.jpg', 'Iloilo City', 'Budgerigar', 'Adult', 'Female'],
    ['Mebo', 'Bird', 'images/pet/Mebo.jpg', 'Cagayan de Oro', 'Cockatiel', 'Senior', 'Male'],
    ['Nolla', 'Bird', 'images/pet/nolla.jpg', 'Bacolod', 'Lovebirds', 'Baby', 'Female'],
    ['Oliver', 'Bird', 'images/pet/oliver.jpg', 'Manila', 'Finch', 'Young', 'Male'],
    ['Cola', 'Bird', 'images/pet/cola.jpg', 'Quezon City', 'African Gray', 'Adult', 'Female'],
    ['Nona', 'Bird', 'images/pet/nona.jpg', 'Cebu City', 'Conure', 'Senior', 'Male'],
    ['Matcha', 'Bird', 'images/pet/matcha.jpg', 'Davao City', 'Budgerigar', 'Baby', 'Female'],
    ['Sonny', 'Bird', 'images/pet/Sonny.jpg', 'Baguio', 'Cockatiel', 'Young', 'Male'],
    ['Dada', 'Bird', 'images/pet/Dada.jpg', 'Iloilo City', 'Lovebirds', 'Adult', 'Female'],
    ['Chichi', 'Bird', 'images/pet/chichi.jpg', 'Cagayan de Oro', 'Finch', 'Senior', 'Male'],
    ['Wally', 'Bird', 'images/pet/wally.jpg', 'Bacolod', 'African Gray', 'Baby', 'Female'],
    ['Nana', 'Bird', 'images/pet/nana.jpg', 'Manila', 'Conure', 'Young', 'Male'],
    ['Water', 'Bird', 'images/pet/water.jpg', 'Quezon City', 'Budgerigar', 'Adult', 'Female'],
    ['Puti', 'Bird', 'images/pet/puti.jpg', 'Cebu City', 'Cockatiel', 'Senior', 'Male'],
    ['Max', 'Bird', 'images/pet/max.jpg', 'Davao City', 'Lovebirds', 'Baby', 'Female'],
    ['Shine', 'Bird', 'images/pet/shine.jpg', 'Baguio', 'Finch', 'Young', 'Male'],
    ['Shimmer', 'Bird', 'images/pet/shimmer.jpg', 'Iloilo City', 'African Gray', 'Adult', 'Female'],
    ['Zuma', 'Bird', 'images/pet/zuma.jpg', 'Cagayan de Oro', 'Conure', 'Senior', 'Male'],
];
foreach ($morePets as [$name, $type, $img, $location, $breed, $age, $gender]):
    $gIcon = $gender === 'Female' ? 'fa-venus' : 'fa-mars';
?>
        <article data-type="<?= htmlspecialchars($type) ?>" data-image-path="<?= htmlspecialchars($img) ?>" data-generated="true" class="pet-card bg-white rounded-3xl overflow-hidden shadow-sm border border-[#F3EBE7] flex flex-col">
          <div class="relative h-56 w-full overflow-hidden">
            <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($name) ?>" class="w-full h-full object-cover">
            <div class="w-full h-full bg-[#f3f4f6] flex items-center justify-center text-gray-300"><i class="fa-solid fa-paw text-5xl opacity-40"></i></div>
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
            <h3 class="absolute bottom-3 left-4 text-xl font-bold text-white tracking-wide"><?= htmlspecialchars($name) ?></h3>
            <button aria-label="Favorite <?= htmlspecialchars($name) ?>" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/80 backdrop-blur-sm flex items-center justify-center text-brand hover:bg-white transition-all shadow-sm">
              <i class="fa-regular fa-heart text-sm"></i>
            </button>
          </div>
          <div class="p-4 flex-1 flex flex-col justify-between text-xs text-gray-600 space-y-3">
            <div class="space-y-2 border-b border-gray-100 pb-3">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-location-dot text-brand w-3.5"></i>
                <span class="location-text"><?= htmlspecialchars($location) ?></span>
              </div>
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paw text-brand w-3.5"></i>
                <span class="breed-text"><?= htmlspecialchars($breed) ?></span>
              </div>
              <div class="flex items-center gap-4">
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid fa-cake-candles text-brand w-3.5"></i>
                  <span><?= htmlspecialchars($age) ?></span>
                </div>
                <div class="flex items-center gap-1.5">
                  <i class="fa-solid <?= $gIcon ?> text-brand w-3.5"></i>
                  <span><?= htmlspecialchars($gender) ?></span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <a href="php/Pet_details.php" class="flex-1 bg-brand text-white font-medium py-2 px-3 rounded-full hover:bg-brand-hover transition-colors shadow-sm text-center">Adopt Me</a>
              <a href="php/Pet_details.php" class="flex items-center justify-center gap-1.5 px-3 py-2 text-brand font-medium hover:bg-brand-light rounded-full transition-colors">
                <i class="fa-solid fa-info-circle text-xs"></i>
                <span>More About Me</span>
              </a>
            </div>
          </div>
        </article>
<?php endforeach; ?>
      </div>

      <div class="mt-12 flex items-center justify-center gap-2 text-sm font-medium text-gray-600 flex-wrap">
        <button aria-label="Previous Page" class="w-9 h-9 flex items-center justify-center rounded-full border border-gray-200 bg-white hover:border-brand hover:text-brand transition-colors">
          <i class="fa-solid fa-chevron-left text-xs"></i>
        </button>
        <div id="pageNumbers" class="flex items-center justify-center gap-2 flex-wrap"></div>
        <button aria-label="Next Page" class="w-9 h-9 flex items-center justify-center rounded-full border border-gray-200 bg-white hover:border-brand hover:text-brand transition-colors">
          <i class="fa-solid fa-chevron-right text-xs"></i>
        </button>
      </div>
</main>

<!-- FOOTER -->
<div id="footer-placeholder"></div>
<script src="Js/Components.js"></script>

<?php
$availablePetImagePaths = [];
$petImageDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'images';
if (is_dir($petImageDirectory)) {
    $imageFiles = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($petImageDirectory, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($imageFiles as $imageFile) {
        if (!$imageFile->isFile() || !in_array(strtolower($imageFile->getExtension()), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)) {
            continue;
        }

        $availablePetImagePaths[] = str_replace(
            DIRECTORY_SEPARATOR,
            '/',
            substr($imageFile->getPathname(), strlen(__DIR__) + 1)
        );
    }
}
?>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const searchInput = document.getElementById('petSearchInput');
  const filterType = document.getElementById('filterType');
  const filterBreed = document.getElementById('filterBreed');
  const filterLocation = document.getElementById('filterLocation');
  const petsGrid = document.getElementById('petsGrid');
  const availablePetImagePaths = new Set(
    <?= json_encode($availablePetImagePaths, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>
      .map(imagePath => new URL(imagePath, document.baseURI).pathname.toLowerCase())
  );
  const maxPetsPerType = 36;
  const breedCatalog = {
    Dog: ['Beagle', 'Catahoula Leopard Dog & Boxer', 'Golden Retriever', 'Husky', 'Labrador Retriever', 'Mixed Breed'],
    Cat: ['Persian', 'Siamese', 'British Shorthair', 'Ginger', 'American Shorthair'],
    Rabbit: ['Holland Lop', 'Mini Rex', 'Lionhead', 'Local/Native Mix', 'Netherland Dwarf'],
    Bird: ['Budgerigar', 'Cockatiel', 'Lovebirds', 'Finch', 'African Gray', 'Conure']
  };
  const allExistingCards = Array.from(petsGrid.querySelectorAll('.pet-card'));
  const cardsByType = new Map();
  allExistingCards.forEach(card => {
    const type = card.getAttribute('data-type') || '';
    if (!cardsByType.has(type)) cardsByType.set(type, []);
    cardsByType.get(type).push(card);
  });

  const retainedCards = new Set();
  cardsByType.forEach(cards => {
    const imageCards = cards.filter(card => {
      const image = card.querySelector('img');
      if (!image) return false;
      return availablePetImagePaths.has(
        new URL(image.getAttribute('src'), document.baseURI).pathname.toLowerCase()
      );
    });
    imageCards.forEach(card => retainedCards.add(card));

    const remainingSlots = Math.max(0, maxPetsPerType - imageCards.length);
    cards.filter(card => !imageCards.includes(card))
      .slice(0, remainingSlots)
      .forEach(card => retainedCards.add(card));
  });

  allExistingCards.forEach(card => {
    if (!retainedCards.has(card)) card.remove();
  });
  const existingCards = allExistingCards.filter(card => retainedCards.has(card));
  const existingCounts = { Dog: 0, Cat: 0, Rabbit: 0, Bird: 0 };

  existingCards.forEach(card => {
    const type = card.getAttribute('data-type');
    const breeds = breedCatalog[type];
    if (!breeds) return;

    const breedElement = card.querySelector('.breed-text');
    if (type !== 'Dog' && breedElement) {
      breedElement.textContent = breeds[existingCounts[type] % breeds.length];
    }
    existingCounts[type] += 1;
  });

  const petNames = [
    'Luna', 'Milo', 'Nala', 'Oliver', 'Coco', 'Leo', 'Daisy', 'Charlie', 'Mochi', 'Bella',
    'Teddy', 'Lily', 'Oreo', 'Max', 'Poppy', 'Simba', 'Misty', 'Peanut', 'Willow', 'Finn',
    'Rosie', 'Biscuit', 'Cleo', 'Archie', 'Maple', 'Kiwi', 'Hazel', 'Rocky', 'Penny', 'Sunny',
    'Jasper', 'Mango', 'Ruby', 'Pip', 'Cinnamon', 'Blue', 'Olive', 'Scout', 'Bubbles', 'Clover',
    'Benny', 'Dottie', 'Marshmallow', 'Toby', 'Ginger', 'Muffin', 'Ziggy', 'Pearl', 'Waffles', 'Frankie',
    'Panda', 'Tofu', 'Rex', 'Mabel', 'Patches', 'Nico', 'Socks', 'Peaches', 'Indie', 'Bowie',
    'Sprout', 'Minnie', 'Remy', 'Pudding', 'Kiki', 'Ash', 'Tinker', 'Chai', 'Merry', 'Pico',
    'Crumble', 'Ducky'
  ];
  const petNameSuffixes = [
    'Mae', 'Skye', 'Belle', 'Bean', 'Blue', 'Moon', 'Joy', 'June', 'Rose', 'Star',
    'Dawn', 'Grace', 'Hope', 'Rain', 'Snow', 'Sunny', 'Fern', 'Sage', 'Pearl', 'Cloud',
    'Wren', 'Clover', 'Pip', 'Love'
  ];
  const usedPetNames = new Set();
  let petNameIndex = 0;

  function nextUniquePetName() {
    const combinationCount = petNames.length * petNameSuffixes.length;
    for (let attempts = 0; attempts < combinationCount; attempts += 1) {
      const index = petNameIndex;
      petNameIndex = (petNameIndex + 1) % combinationCount;
      const firstName = petNames[index % petNames.length];
      const suffix = petNameSuffixes[Math.floor(index / petNames.length)];
      const name = `${firstName}${suffix}`;
      const normalizedName = name.toLowerCase();

      if (!usedPetNames.has(normalizedName)) {
        usedPetNames.add(normalizedName);
        return name;
      }
    }

    throw new Error('Unable to generate a unique pet name.');
  }

  existingCards.filter(card => card.dataset.generated === 'true').forEach(card => {
    const heading = card.querySelector('h3');
    if (heading) usedPetNames.add(heading.textContent.trim().toLowerCase());
  });

  existingCards.filter(card => card.dataset.generated !== 'true').forEach(card => {
    const heading = card.querySelector('h3');
    if (!heading) return;

    const name = heading.textContent.trim().split(/\s+/)[0];
    const normalizedName = name.toLowerCase();
    heading.textContent = name;
    if (usedPetNames.has(normalizedName)) {
      const uniqueName = nextUniquePetName();
      heading.textContent = uniqueName;
      card.querySelector('button[aria-label^="Favorite"]')?.setAttribute('aria-label', `Favorite ${uniqueName}`);
    } else {
      usedPetNames.add(normalizedName);
    }
  });

  const petIcons = { Dog: 'fa-dog', Cat: 'fa-cat', Bird: 'fa-dove' };

  function speciesIconMarkup(type, classes) {
    if (type === 'Rabbit') {
      return `<svg class="${classes}" viewBox="0 0 64 64" fill="currentColor" aria-hidden="true" style="width:1em;height:1em">
        <ellipse cx="23" cy="16" rx="6" ry="17" transform="rotate(-12 23 16)"></ellipse>
        <ellipse cx="39" cy="15" rx="6" ry="18" transform="rotate(9 39 15)"></ellipse>
        <ellipse cx="33" cy="41" rx="19" ry="15"></ellipse>
        <circle cx="50" cy="34" r="10"></circle>
        <circle cx="56" cy="26" r="2" fill="#FAF5F3"></circle>
        <circle cx="15" cy="39" r="6"></circle>
        <ellipse cx="41" cy="52" rx="9" ry="5"></ellipse>
      </svg>`;
    }

    return `<i class="fa-solid ${petIcons[type] || 'fa-paw'} ${classes}" aria-hidden="true"></i>`;
  }

  function initializePetImageSlot(card) {
    const imageContainer = card.querySelector('.relative.h-56');
    if (!imageContainer) return;

    const heading = card.querySelector('h3');
    const image = imageContainer.querySelector('img');
    const imagePath = card.dataset.imagePath || image?.getAttribute('src') ||
      `images/pets/${(heading?.textContent || 'pet').toLowerCase().replace(/[^a-z0-9]/g, '')}.jpg`;
    card.dataset.imagePath = imagePath;

    const fallback = imageContainer.querySelector('.pet-image-fallback') ||
      imageContainer.querySelector('div.w-full.h-full');
    if (image && fallback) {
      image.alt = heading?.textContent.trim() || 'Pet';
      image.addEventListener('load', () => {
        image.classList.remove('hidden');
        fallback.classList.add('hidden');
      });
      image.addEventListener('error', () => {
        image.classList.add('hidden');
        fallback.classList.remove('hidden');
      });

      if (image.complete) {
        if (image.naturalWidth > 0) {
          image.classList.remove('hidden');
          fallback?.classList.add('hidden');
        }
        else {
          image.classList.add('hidden');
          fallback.classList.remove('hidden');
        }
      }
    }

  }

  const petCards = Array.from(petsGrid.querySelectorAll('.pet-card'));
  petCards.forEach(card => {
    initializePetImageSlot(card);
    const type = card.dataset.type;
    const breedLabel = card.querySelector('.breed-text');
    const breedIcon = breedLabel?.previousElementSibling;
    if (breedIcon) {
      breedIcon.outerHTML = speciesIconMarkup(type, 'text-brand w-3.5');
    }

    const placeholderIcon = card.querySelector('.relative.h-56 i.fa-paw');
    if (placeholderIcon) {
      placeholderIcon.outerHTML = speciesIconMarkup(type, 'text-5xl text-gray-300 opacity-40');
    }
  });

  const sizeLabels = {
    small: 'Small',
    medium: 'Medium',
    large: 'Large'
  };
  const colorLabels = {
    black: 'Black',
    white: 'White',
    brown: 'Brown',
    tan: 'Tan',
    gray: 'Gray',
    'blue-gray': 'Blue-gray',
    cream: 'Cream',
    red: 'Red',
    orange: 'Orange',
    blue: 'Blue',
    golden: 'Golden',
    yellow: 'Yellow',
    chocolate: 'Chocolate',
    brindle: 'Brindle',
    sable: 'Sable',
    tricolor: 'Tricolor',
    'blue-merle': 'Blue merle',
    'seal-point': 'Seal point',
    'blue-point': 'Blue point',
    'lilac-point': 'Lilac point',
    tabby: 'Tabby',
    calico: 'Calico',
    tortoiseshell: 'Tortoiseshell',
    agouti: 'Agouti',
    'broken-pattern': 'Broken pattern',
    'multi-color': 'Multicolor',
    green: 'Green'
  };
  const petAppearanceProfiles = {
    'Catahoula Leopard Dog & Boxer': {
      adultSize: 'large',
      colors: ['blue-merle', 'brindle', 'black', 'brown']
    },
    Husky: { adultSize: 'large', colors: ['black', 'white', 'gray', 'red', 'sable'] },
    'Mixed Breed': {
      adultSize: 'medium',
      colors: ['black', 'white', 'brown', 'tan', 'gray', 'cream', 'red', 'brindle', 'multi-color']
    },
    Beagle: { adultSize: 'medium', colors: ['tricolor', 'tan', 'white', 'red'] },
    'Golden Retriever': { adultSize: 'large', colors: ['golden', 'cream'] },
    'Labrador Retriever': { adultSize: 'large', colors: ['black', 'yellow', 'chocolate'] },
    Persian: { adultSize: 'medium', colors: ['white', 'black', 'blue-gray', 'cream', 'red', 'chocolate'] },
    Siamese: { adultSize: 'medium', colors: ['seal-point', 'blue-point', 'chocolate', 'lilac-point'] },
    'British Shorthair': { adultSize: 'medium', colors: ['blue-gray', 'black', 'white', 'cream', 'red', 'chocolate'] },
    Ginger: { adultSize: 'medium', colors: ['orange', 'red', 'cream', 'white'] },
    'American Shorthair': {
      adultSize: 'medium',
      colors: ['black', 'white', 'gray', 'brown', 'orange', 'tabby', 'calico', 'tortoiseshell']
    },
    'Holland Lop': {
      adultSize: 'small',
      colors: ['white', 'black', 'brown', 'gray', 'cream', 'agouti', 'broken-pattern']
    },
    'Mini Rex': {
      adultSize: 'small',
      colors: ['white', 'black', 'brown', 'gray', 'blue-gray', 'cream', 'broken-pattern']
    },
    Lionhead: {
      adultSize: 'small',
      colors: ['white', 'black', 'brown', 'gray', 'orange', 'cream', 'broken-pattern']
    },
    'Local/Native Mix': {
      adultSize: 'medium',
      colors: ['white', 'black', 'brown', 'gray', 'tan', 'agouti', 'broken-pattern']
    },
    'Netherland Dwarf': {
      adultSize: 'small',
      colors: ['white', 'black', 'brown', 'gray', 'orange', 'agouti', 'broken-pattern']
    },
    Budgerigar: { adultSize: 'small', colors: ['green', 'blue', 'yellow', 'white'] },
    Cockatiel: { adultSize: 'medium', colors: ['gray', 'yellow', 'white'] },
    Lovebirds: { adultSize: 'small', colors: ['green', 'blue', 'yellow', 'orange'] },
    Finch: { adultSize: 'small', colors: ['brown', 'orange', 'red', 'white'] },
    'African Gray': { adultSize: 'large', colors: ['gray', 'red'] },
    Conure: { adultSize: 'medium', colors: ['green', 'yellow', 'orange', 'red', 'blue'] }
  };
  const sizeOrder = ['small', 'medium', 'large'];
  const growingAges = new Set(['baby', 'kitten', 'puppy', 'young']);

  function estimatePetSize(profile, age) {
    const adultSizeIndex = sizeOrder.indexOf(profile.adultSize);
    if (adultSizeIndex === -1) {
      throw new Error(`Invalid adult size in pet appearance profile: ${profile.adultSize}`);
    }

    const ageAdjustment = growingAges.has(age) ? 1 : 0;
    return sizeOrder[Math.max(0, adultSizeIndex - ageAdjustment)];
  }

  const companionTypes = ['dog', 'cat', 'bird', 'rabbit'];
  const companionLabels = { dog: 'Dogs', cat: 'Cats', bird: 'Birds', rabbit: 'Rabbits' };
  const ageLabels = {
    baby: 'Baby',
    kitten: 'Kitten',
    puppy: 'Puppy',
    young: 'Young',
    adult: 'Adult',
    senior: 'Senior'
  };
  const advancedOptionGroups = [
    {
      className: 'age-filter',
      name: 'ageFilter',
      options: [['all', 'All'], ...Object.entries(ageLabels)]
    },
    {
      className: 'size-filter',
      name: 'sizeFilter',
      options: [['all', 'All'], ...Object.entries(sizeLabels)]
    },
    {
      className: 'gender-filter',
      name: 'genderFilter',
      options: [['all', 'All'], ['male', 'Male'], ['female', 'Female']]
    },
    {
      className: 'color-filter',
      name: 'colorFilter',
      options: [['all', 'All'], ...Object.entries(colorLabels)]
    }
  ];

  const breedAppearanceCounts = new Map();
  let beagleGenderCount = 0;
  petCards.forEach((card, index) => {
    const ageText = card.querySelector('.fa-cake-candles')?.parentElement.querySelector('span')?.textContent.trim().toLowerCase() || '';
    const age = ageText.includes('kitten') ? 'kitten'
      : ageText.includes('puppy') ? 'puppy'
      : ageText.includes('baby') ? 'baby'
      : ageText.includes('young') ? 'young'
      : ageText.includes('senior') ? 'senior'
      : 'adult';
    card.dataset.age = age;

    const ageLabel = card.querySelector('.fa-cake-candles')?.parentElement.querySelector('span');
    if (ageLabel) ageLabel.textContent = ageLabels[age];

    const genderRow = card.querySelector('.fa-venus, .fa-mars')?.parentElement;
    const genderLabel = genderRow?.querySelector('span')?.textContent.trim().toLowerCase();
    let gender = genderLabel === 'male' || genderLabel === 'female'
      ? genderLabel
      : (index % 2 === 0 ? 'female' : 'male');
    if (card.querySelector('.breed-text')?.textContent.trim() === 'Beagle') {
      gender = beagleGenderCount % 2 === 0 ? 'male' : 'female';
      beagleGenderCount += 1;
      const genderIcon = genderRow?.querySelector('i');
      genderIcon?.classList.toggle('fa-mars', gender === 'male');
      genderIcon?.classList.toggle('fa-venus', gender === 'female');
      const genderText = genderRow?.querySelector('span');
      if (genderText) genderText.textContent = gender[0].toUpperCase() + gender.slice(1);
    }
    card.dataset.gender = gender;

    const breed = card.querySelector('.breed-text')?.textContent.trim() || '';
    const profile = petAppearanceProfiles[breed];
    if (!profile) throw new Error(`Missing size and color profile for breed: ${breed}`);
    const breedOccurrence = breedAppearanceCounts.get(breed) || 0;
    breedAppearanceCounts.set(breed, breedOccurrence + 1);
    const size = estimatePetSize(profile, age);
    card.dataset.size = size;

    const color = profile.colors[breedOccurrence % profile.colors.length];
    card.dataset.color = color;

    const firstCompanion = companionTypes[(index + 1) % companionTypes.length];
    const secondCompanion = companionTypes[(index + 2) % companionTypes.length];
    const goodWith = [firstCompanion, secondCompanion];
    card.dataset.goodWith = goodWith.join(',');

    const details = card.querySelector('.space-y-2.border-b');
    if (details) {
      const metadata = document.createElement('div');
      metadata.className = 'grid grid-cols-2 gap-x-2 gap-y-1 pt-1 text-[10px] text-gray-500';
      metadata.innerHTML = `
        <span>Est. size: ${sizeLabels[size]}</span>
        <span>Color: ${colorLabels[color]}</span>
        <span class="col-span-2">Good with: ${goodWith.map(type => companionLabels[type]).join(', ')}</span>`;
      details.appendChild(metadata);
    }
  });

  const noResultsMsg = document.getElementById('noResultsMsg');
  const pageNumbers = document.getElementById('pageNumbers');

  const prevBtn = document.querySelector('[aria-label="Previous Page"]');
  const nextBtn = document.querySelector('[aria-label="Next Page"]');

  const originalOrder = [...petCards];
  let currentPage = 1;
  const itemsPerPage = 9;

  function updateBreedOptions() {
    if (!filterBreed) return;

    const selectedType = filterType ? filterType.value.toLowerCase() : 'all';
    const breeds = [...new Set(petCards
      .filter(card => selectedType === 'all' ||
        (card.getAttribute('data-type') || '').toLowerCase() === selectedType)
      .map(card => {
        const breedElement = card.querySelector('.breed-text');
        return breedElement ? breedElement.textContent.trim() : '';
      })
      .filter(Boolean))]
      .sort((a, b) => a.localeCompare(b));
    const previousBreed = filterBreed.value;

    filterBreed.replaceChildren(new Option('Any Breed', 'All'));
    breeds.forEach(breed => filterBreed.add(new Option(breed, breed)));
    filterBreed.value = breeds.includes(previousBreed) ? previousBreed : 'All';
  }

  function updateAdvancedFilterOptions() {
    const selectedType = filterType ? filterType.value.toLowerCase() : 'all';
    const selectedBreed = filterBreed ? filterBreed.value.toLowerCase() : 'all';
    const matchingCards = petCards.filter(card =>
      (selectedType === 'all' || (card.dataset.type || '').toLowerCase() === selectedType) &&
      (selectedBreed === 'all' || card.querySelector('.breed-text')?.textContent.trim().toLowerCase() === selectedBreed)
    );

    advancedOptionGroups.forEach(({ className, name, options }) => {
      const currentInput = document.querySelector(`.${className}:checked`);
      const previousValue = currentInput ? currentInput.value : '';
      const availableValues = new Set(matchingCards.map(card => card.dataset[className.replace('-filter', '')]).filter(Boolean));
      const container = document.querySelector(`.${className}`)?.closest('.filter-content');
      if (!container) return;

      const availableOptions = options.filter(([value]) => value === 'all' || availableValues.has(value));
      container.replaceChildren(...availableOptions.map(([value, labelText]) => {
        const label = document.createElement('label');
        label.className = 'flex items-center gap-2 cursor-pointer';

        const input = document.createElement('input');
        input.type = 'radio';
        input.name = name;
        input.className = `${className} rounded-full text-brand`;
        input.value = value;
        input.checked = value === previousValue;

        label.append(input, document.createTextNode(` ${labelText}`));
        return label;
      }));
    });
  }

  // ========== MAIN FILTER ==========
   // ========== MAIN FILTER ==========
  function filterPets() {
    const query = searchInput ? searchInput.value.toLowerCase().trim() : '';
    const selectedType = filterType ? filterType.value.toLowerCase() : 'all';
    const selectedBreed = filterBreed ? filterBreed.value.toLowerCase() : 'all';
    const locationQuery = filterLocation ? filterLocation.value.toLowerCase().trim() : '';

    // Advanced filters
    const selectedAge = document.querySelector('.age-filter:checked')?.value || '';
    const selectedGender = document.querySelector('.gender-filter:checked')?.value || '';
    const selectedSize = document.querySelector('.size-filter:checked')?.value || '';
    const selectedColor = document.querySelector('.color-filter:checked')?.value || '';
    const selectedGoodWith = document.querySelector('.goodwith-filter:checked')?.value || '';
    const selectedShelters = Array.from(document.querySelectorAll('.shelter-filter:checked')).map(cb => cb.value);

    petCards.forEach(card => {
      const fullText = card.textContent.toLowerCase();
      const petType = (card.getAttribute('data-type') || '').toLowerCase();
      const breedElement = card.querySelector('.breed-text');
      const petBreed = breedElement ? breedElement.textContent.trim().toLowerCase() : '';
      const locationElement = card.querySelector('.location-text');
      const petLocation = locationElement ? locationElement.textContent.toLowerCase() : '';

      // Basic filters
      const matchesSearch = !query || fullText.includes(query);
      const matchesType = selectedType === 'all' || petType === selectedType;
      const matchesBreed = selectedBreed === 'all' || petBreed === selectedBreed;
      const matchesLocation = !locationQuery || petLocation.includes(locationQuery);

      const matchesAge = !selectedAge || selectedAge === 'all' || card.dataset.age === selectedAge;
      const matchesGender = !selectedGender || selectedGender === 'all' || card.dataset.gender === selectedGender;
      const matchesSize = !selectedSize || selectedSize === 'all' || card.dataset.size === selectedSize;
      const matchesColor = !selectedColor || selectedColor === 'all' || card.dataset.color === selectedColor;
      const matchesGoodWith = !selectedGoodWith || selectedGoodWith === 'all' ||
        (card.dataset.goodWith || '').split(',').includes(selectedGoodWith);


      // Shelter filter
      let matchesShelter = true;
      if (selectedShelters.length > 0) {
        matchesShelter = selectedShelters.some(s => fullText.includes(s));
      }

      // Final decision
      const isVisible = matchesSearch && matchesType && matchesBreed && matchesLocation &&
                        matchesAge && matchesGender && matchesSize && matchesColor &&
                        matchesGoodWith && matchesShelter;

      card.dataset.visible = isVisible ? 'true' : 'false';
    });

    currentPage = 1;
    showPage(currentPage);
  }

  if (searchInput) searchInput.addEventListener('input', filterPets);
  if (filterType) {
    filterType.addEventListener('change', () => {
      updateBreedOptions();
      updateAdvancedFilterOptions();
      filterPets();
    });
  }
  if (filterBreed) {
    filterBreed.addEventListener('change', () => {
      updateAdvancedFilterOptions();
      filterPets();
    });
  }
  if (filterLocation) filterLocation.addEventListener('input', filterPets);

  // Advanced filter options are delegated because pet-type changes rebuild some choices.
  document.addEventListener('change', event => {
    if (event.target.matches('.age-filter, .size-filter, .gender-filter, .color-filter, .goodwith-filter, .shelter-filter')) {
      filterPets();
    }
  });

  // ========== EXPANDABLE FILTERS ==========
  document.querySelectorAll('.filter-header').forEach(header => {
    header.addEventListener('click', () => {
      const content = header.nextElementSibling;
      const chevron = header.querySelector('.chevron');
      content.classList.toggle('hidden');
      chevron.classList.toggle('rotate-180');
    });
  });

  // ========== SORT ==========
  const sortHeader = document.getElementById('sortHeader');
  const sortDropdown = document.getElementById('sortDropdown');
  const sortChevron = document.getElementById('sortChevron');

  function sortPets(type) {
    let sorted = [...petCards];

    if (type === 'newest') {
      sorted = [...originalOrder];
    } else if (type === 'oldest') {
      sorted = [...originalOrder].reverse();
    } else if (type === 'name-asc') {
      sorted.sort((a, b) => {
        const nameA = a.querySelector('h3').textContent.trim().toLowerCase();
        const nameB = b.querySelector('h3').textContent.trim().toLowerCase();
        return nameA.localeCompare(nameB);
      });
    } else if (type === 'name-desc') {
      sorted.sort((a, b) => {
        const nameA = a.querySelector('h3').textContent.trim().toLowerCase();
        const nameB = b.querySelector('h3').textContent.trim().toLowerCase();
        return nameB.localeCompare(nameA);
      });
    }

    sorted.forEach(card => petsGrid.appendChild(card));
    currentPage = 1;
    showPage(currentPage);
  }

  if (sortHeader) {
    sortHeader.addEventListener('click', (e) => {
      e.stopPropagation();
      sortDropdown.classList.toggle('hidden');
      sortChevron.classList.toggle('rotate-180');
    });
  }

  document.addEventListener('click', () => {
    if (sortDropdown && !sortDropdown.classList.contains('hidden')) {
      sortDropdown.classList.add('hidden');
      sortChevron.classList.remove('rotate-180');
    }
  });

  document.querySelectorAll('.sort-option').forEach(option => {
    option.addEventListener('click', () => {
      const sortType = option.getAttribute('data-sort');
      const text = option.textContent;
      sortHeader.querySelector('span').textContent = `Sorted by: ${text}`;
      sortPets(sortType);
      sortDropdown.classList.add('hidden');
      sortChevron.classList.remove('rotate-180');
    });
  });

// ========== PAGINATION ==========
  function showPage(page) {
    const visibleCards = petCards.filter(card => card.dataset.visible !== 'false');
    const totalPages = Math.ceil(visibleCards.length / itemsPerPage) || 1;
    currentPage = Math.min(Math.max(page, 1), totalPages);

    pageNumbers.replaceChildren();
    const pageItems = [];
    if (totalPages <= 7) {
      for (let pageNumber = 1; pageNumber <= totalPages; pageNumber += 1) {
        pageItems.push(pageNumber);
      }
    } else if (currentPage <= 4) {
      pageItems.push(1, 2, 3, 4, 5, 'ellipsis', totalPages - 1, totalPages);
    } else if (currentPage >= totalPages - 3) {
      pageItems.push(1, 2, 'ellipsis');
      for (let pageNumber = totalPages - 4; pageNumber <= totalPages; pageNumber += 1) {
        pageItems.push(pageNumber);
      }
    } else {
      pageItems.push(1, 'ellipsis', currentPage - 1, currentPage, currentPage + 1, 'ellipsis', totalPages - 1, totalPages);
    }

    pageItems.forEach(pageItem => {
      if (pageItem === 'ellipsis') {
        const ellipsis = document.createElement('span');
        ellipsis.className = 'w-9 h-9 flex items-center justify-center text-gray-500';
        ellipsis.textContent = '…';
        ellipsis.setAttribute('aria-hidden', 'true');
        pageNumbers.appendChild(ellipsis);
        return;
      }

      const pageNumber = pageItem;
      const button = document.createElement('button');
      button.type = 'button';
      button.className = pageNumber === currentPage
        ? 'page-btn w-9 h-9 flex items-center justify-center rounded-full bg-brand text-white shadow-sm font-semibold'
        : 'page-btn w-9 h-9 flex items-center justify-center rounded-full border border-gray-200 bg-white hover:border-brand hover:text-brand transition-colors';
      button.textContent = pageNumber;
      button.setAttribute('aria-label', `Page ${pageNumber}`);
      if (pageNumber === currentPage) button.setAttribute('aria-current', 'page');
      button.addEventListener('click', () => showPage(pageNumber));
      pageNumbers.appendChild(button);
    });

    // Hide all cards first
    petCards.forEach(card => card.classList.add('hidden'));

    // Show only the cards for the current page
    const start = (currentPage - 1) * itemsPerPage;
    const end = start + itemsPerPage;

    visibleCards.slice(start, end).forEach(card => {
      card.classList.remove('hidden');
    });

    // Show/hide "No results" message
    if (noResultsMsg) {
      noResultsMsg.classList.toggle('hidden', visibleCards.length > 0);
    }

    prevBtn.disabled = currentPage === 1;
    nextBtn.disabled = currentPage === totalPages;
  }

  // Previous button
  if (prevBtn) {
    prevBtn.addEventListener('click', () => {
      if (currentPage > 1) showPage(currentPage - 1);
    });
  }

  // Next button
  if (nextBtn) {
    nextBtn.addEventListener('click', () => {
      const visibleCards = petCards.filter(card => card.dataset.visible !== 'false');
      const totalPages = Math.ceil(visibleCards.length / itemsPerPage) || 1;
      if (currentPage < totalPages) showPage(currentPage + 1);
    });
  }

  // Initialize
  updateBreedOptions();
  updateAdvancedFilterOptions();
  petCards.forEach(card => card.dataset.visible = 'true');
  showPage(1);
});

// Make heart icons clickable, including cards added by the listing generator.
document.addEventListener('click', event => {
  if (!(event.target instanceof Element)) return;
  const button = event.target.closest('.pet-card button[aria-label^="Favorite"]');
  if (!button) return;

  event.preventDefault();
  event.stopPropagation();
  const icon = button.querySelector('i');
  const isFavorite = icon.classList.toggle('fa-solid');
  icon.classList.toggle('fa-regular', !isFavorite);
  icon.style.color = isFavorite ? '#D96552' : '';
});
</script>
</body>
</html>