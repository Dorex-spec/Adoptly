const appRoot = new URL("../", document.currentScript.src);
const appPath = (path) => new URL(path, appRoot).href;

// Ensure unified lazy loading engine is active on all pages using Components.js
if (!window.AdoptlyLazy) {
  const lazyScript = document.createElement("script");
  lazyScript.src = appPath("Js/lazy-load.js");
  lazyScript.async = true;
  document.head ? document.head.appendChild(lazyScript) : document.documentElement.appendChild(lazyScript);
}

const escapeHTML = (value) => String(value).replace(/[&<>"']/g, (character) => ({
  "&": "&amp;",
  "<": "&lt;",
  ">": "&gt;",
  '"': "&quot;",
  "'": "&#39;"
}[character]));

function computeClientInitials(name) {
  if (!name || !name.trim()) return "NA";
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length >= 2) {
    return (parts[0][0] + parts[1][0]).toUpperCase();
  }
  if (parts.length === 1) {
    return parts[0].slice(0, 2).toUpperCase();
  }
  return "NA";
}

const navbarHTML = (headerPlaceholder) => {
  const rawInitials = headerPlaceholder.dataset.userInitials;
  const name = headerPlaceholder.dataset.userName || "New Adopter";
  const initials = (rawInitials && rawInitials !== "NA" && rawInitials.trim() !== "")
    ? rawInitials
    : computeClientInitials(name);
  const role = headerPlaceholder.dataset.userRole || "New Adopter";
  const isLoggedIn = headerPlaceholder.dataset.loggedIn === "true";
  const userPhoto = (headerPlaceholder.dataset.userPhoto || "").trim();
  const hasPhoto = userPhoto !== "";

  return `
  <header class="w-full bg-white border-b border-gray-100 sticky top-0 z-50 shadow-sm">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
      <a class="group relative flex items-center gap-2" href="${appPath("Html/index.html")}" aria-label="Adoptly home" title="Back to Home">
        <img src="${appPath("photos/logoNav.png")}" alt="Adoptly Logo" class="h-10 w-auto" loading="eager" decoding="async">
        <span aria-hidden="true" class="pointer-events-none absolute left-1/2 top-full z-50 mt-2 -translate-x-1/2 whitespace-nowrap rounded-md bg-gray-900 px-2.5 py-1.5 text-xs font-medium text-white opacity-0 shadow-sm transition-opacity duration-200 group-hover:opacity-100 group-focus-visible:opacity-100">Back to Home</span>
      </a>
      <nav class="hidden h-full items-center gap-8 text-sm font-medium text-gray-600 md:flex" aria-label="Main navigation">
        <a class="relative flex h-full items-center hover:text-[#E05A4F] transition-colors after:content-[''] after:absolute after:left-1/2 after:bottom-0 after:-translate-x-1/2 after:w-0 after:h-0.5 after:bg-current after:transition-all after:duration-300 hover:after:w-full" href="${appPath("Html/Browse_page.html")}">Browse pets</a>
        <a class="relative flex h-full items-center hover:text-[#E05A4F] transition-colors after:content-[''] after:absolute after:left-1/2 after:bottom-0 after:-translate-x-1/2 after:w-0 after:h-0.5 after:bg-current after:transition-all after:duration-300 hover:after:w-full" href="${appPath("Html/Adoption_process.html")}">Adoption Process</a>
        <a class="relative flex h-full items-center hover:text-[#E05A4F] transition-colors after:content-[''] after:absolute after:left-1/2 after:bottom-0 after:-translate-x-1/2 after:w-0 after:h-0.5 after:bg-current after:transition-all after:duration-300 hover:after:w-full" href="${appPath("Html/donation.html")}">Donate</a>
        <a class="relative flex h-full items-center hover:text-[#E05A4F] transition-colors after:content-[''] after:absolute after:left-1/2 after:bottom-0 after:-translate-x-1/2 after:w-0 after:h-0.5 after:bg-current after:transition-all after:duration-300 hover:after:w-full" href="${appPath("Html/about_us.html")}">About</a>
      </nav>
      <div class="flex h-full shrink-0 items-center gap-3 sm:gap-4">
        <a href="${appPath("Html/heart.html")}" class="flex h-10 w-10 shrink-0 items-center justify-center self-center rounded-full bg-[#FFE1DD] text-[#E05A4F] shadow-sm transition-colors hover:bg-[#E05A4F] hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#E05A4F] focus-visible:ring-offset-2" aria-label="View Saved Pets">
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" width="20" height="20">
            <path d="M11.645 20.91l-.007-.003-.022-.012a15.247 15.247 0 01-.383-.218 25.18 25.18 0 01-4.244-3.17C4.688 15.36 2.25 12.174 2.25 8.25 2.25 5.322 4.714 3 7.688 3A5.5 5.5 0 0112 5.052 5.5 5.5 0 0116.313 3c2.973 0 5.437 2.322 5.437 5.25 0 3.925-2.438 7.111-4.739 9.256a25.175 25.175 0 01-4.244 3.17 15.247 15.247 0 01-.383.219l-.022.012-.007.004-.003.001a.752.752 0 01-.704 0l-.003-.001z" />
          </svg>
        </a>
        ${isLoggedIn ? `
        <div class="relative flex items-center" id="adoptly-user-menu-wrap">
          <button type="button" id="adoptly-user-menu-btn" aria-expanded="false" aria-controls="adoptly-user-menu" class="user-pill flex items-center gap-2.5 pl-1.5 pr-3.5 py-1.5 rounded-full border border-[#EAE5E3] bg-white hover:border-[#E05A4F] transition-all shadow-sm text-left group cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#E05A4F] focus-visible:ring-offset-2" aria-label="Account menu for ${escapeHTML(name)}">
            <span id="hdr-avatar" class="avatar ${hasPhoto ? "has-photo " : ""}flex h-9 w-9 items-center justify-center overflow-hidden rounded-full border border-[#F8B7B0] bg-[#FFE1DD] text-xs font-bold text-[#E05A4F] flex-shrink-0">${hasPhoto ? `<img class="h-full w-full object-cover" src="${escapeHTML(appPath(userPhoto))}" alt="${escapeHTML(name)} profile photo" loading="lazy" decoding="async">` : escapeHTML(initials)}</span>
            <span class="user-pill__text hidden sm:flex flex-col text-left">
              <strong id="hdr-name" class="font-bold text-gray-900 leading-tight text-xs group-hover:text-[#E05A4F] transition-colors">${escapeHTML(name)}</strong>
              <small class="text-gray-500 font-medium text-[11px] leading-tight mt-0.5">${escapeHTML(role)}</small>
            </span>
            <svg id="adoptly-user-menu-caret" class="w-3.5 h-3.5 text-gray-400 group-hover:text-[#E05A4F] transition-transform duration-150 shrink-0 ml-0.5 hidden sm:inline-block" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
              <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
            </svg>
          </button>
          <div id="adoptly-user-menu" popover="auto" aria-label="Account navigation" class="adoptly-user-popover w-56 rounded-2xl border border-[#EAE5E3] bg-white p-1.5 shadow-xl text-sm text-gray-700">
            <div class="px-3 py-2 border-b border-gray-100 mb-1">
              <p class="text-xs font-bold text-gray-900 truncate">${escapeHTML(name)}</p>
              <p class="text-[11px] text-gray-500 truncate">${escapeHTML(role)}</p>
            </div>
            <a class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-semibold text-gray-700 hover:bg-[#FFF5F4] hover:text-[#E05A4F] transition-colors" href="${appPath("Resume_profile.php")}">
              <span>My Profile</span>
              <span aria-hidden="true" class="text-gray-400">&rarr;</span>
            </a>
            <a class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-semibold text-gray-700 hover:bg-[#FFF5F4] hover:text-[#E05A4F] transition-colors" href="${appPath("Dashboard_userProfile.php")}">
              <span>Adopter Dashboard</span>
              <span aria-hidden="true" class="text-gray-400">&rarr;</span>
            </a>
            <a class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-semibold text-gray-700 hover:bg-[#FFF5F4] hover:text-[#E05A4F] transition-colors" href="${appPath("Html/heart.html")}">
              <span>Saved Pets</span>
              <span aria-hidden="true" class="text-gray-400">&rarr;</span>
            </a>
            <hr class="my-1.5 border-gray-100" />
            <a class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold text-red-600 hover:bg-red-50 transition-colors" href="${appPath("php/sign_out.php")}">
              <span>Log out</span>
              <span aria-hidden="true">&rarr;</span>
            </a>
          </div>
        </div>
        ` : `
        <a class="hidden sm:inline-flex h-10 items-center text-sm font-semibold text-gray-700 hover:text-[#E05A4F] transition-colors" href="${appPath("php/log_in.php")}">Login</a>
        <a class="inline-flex h-10 items-center px-4 sm:px-5 rounded-full text-xs font-bold bg-[#E05A4F] text-white hover:bg-red-500 shadow-sm transition" href="${appPath("php/sign_in.php")}">Sign up</a>
        `}
        <button type="button" id="adoptly-mobile-menu-btn" class="md:hidden inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-gray-200 bg-white text-gray-700 hover:border-[#E05A4F] hover:text-[#E05A4F] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#E05A4F]" aria-label="Toggle navigation menu" aria-expanded="false" aria-controls="adoptly-mobile-menu">
          <svg id="adoptly-mobile-icon-open" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
          </svg>
          <svg id="adoptly-mobile-icon-close" class="hidden h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
          </svg>
        </button>
      </div>
    </div>
    <div id="adoptly-mobile-menu" class="hidden md:hidden border-t border-gray-100 bg-white shadow-lg">
      <nav class="max-w-7xl mx-auto px-4 py-4 flex flex-col gap-1 text-sm font-medium text-gray-700" aria-label="Mobile navigation">
        <a class="px-3 py-2.5 rounded-xl hover:bg-[#FFF5F4] hover:text-[#E05A4F] transition-colors" href="${appPath("Html/Browse_page.html")}">Browse pets</a>
        <a class="px-3 py-2.5 rounded-xl hover:bg-[#FFF5F4] hover:text-[#E05A4F] transition-colors" href="${appPath("Html/Adoption_process.html")}">Adoption Process</a>
        <a class="px-3 py-2.5 rounded-xl hover:bg-[#FFF5F4] hover:text-[#E05A4F] transition-colors" href="${appPath("Html/donation.html")}">Donate</a>
        <a class="px-3 py-2.5 rounded-xl hover:bg-[#FFF5F4] hover:text-[#E05A4F] transition-colors" href="${appPath("Html/about_us.html")}">About</a>
        <div class="my-2 border-t border-gray-100"></div>
        ${isLoggedIn ? `
        <a class="px-3 py-2.5 rounded-xl hover:bg-[#FFF5F4] hover:text-[#E05A4F] transition-colors flex items-center justify-between" href="${appPath("Resume_profile.php")}">
          <span>My Profile (${escapeHTML(name)})</span>
          <span class="text-xs text-gray-400">&rarr;</span>
        </a>
        <a class="px-3 py-2.5 rounded-xl hover:bg-[#FFF5F4] hover:text-[#E05A4F] transition-colors" href="${appPath("Dashboard_userProfile.php")}">Adopter Dashboard</a>
        <a class="px-3 py-2.5 rounded-xl hover:bg-[#FFF5F4] hover:text-[#E05A4F] transition-colors" href="${appPath("Html/heart.html")}">Saved Pets</a>
        <a class="px-3 py-2.5 rounded-xl text-red-600 hover:bg-red-50 font-semibold transition-colors" href="${appPath("php/sign_out.php")}">Log out</a>
        ` : `
        <div class="flex items-center gap-2.5 pt-1">
          <a class="flex-1 text-center py-2.5 px-4 rounded-xl border border-gray-200 text-sm font-semibold text-gray-700 hover:border-[#E05A4F] hover:text-[#E05A4F] transition-colors" href="${appPath("php/log_in.php")}">Login</a>
          <a class="flex-1 text-center py-2.5 px-4 rounded-xl bg-[#E05A4F] text-white text-sm font-bold hover:bg-red-500 shadow-sm transition-colors" href="${appPath("php/sign_in.php")}">Sign up</a>
        </div>
        `}
      </nav>
    </div>
  </header>
`;
};

const footerHTML = `
  <footer class="bg-[#181818] text-gray-300 pt-16 pb-8 border-t border-gray-800" data-purpose="global-footer">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      <div class="grid grid-cols-1 md:grid-cols-12 gap-10 pb-12 border-b border-gray-800">
        <div class="md:col-span-4 space-y-4">
          <div class="flex items-center space-x-2">
            <a href="${appPath("Html/index.html")}"><img src="${appPath("photos/adoptly logo.png")}" alt="Adoptly Logo" class="h-9 w-auto object-contain" loading="lazy" decoding="async"></a>
          </div>
          <p class="text-xs text-gray-400 max-w-xs leading-relaxed">
            Helping rescue pets find safe, loving homes and lifelong companionship. Partnered with certified animal shelters across the Philippines.
          </p>
          <!-- Social Media Channels (Offline-Safe Directory Modal) -->
          <div class="flex items-center gap-2.5 pt-2">
            <button type="button" data-adoptly-social="facebook" class="w-8 h-8 rounded-full bg-[#262626] hover:bg-[#E05A4F] text-gray-300 hover:text-white flex items-center justify-center transition-colors shadow-xs cursor-pointer" title="Adoptly on Facebook" aria-label="View Adoptly Facebook channel">
              <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24" aria-hidden="true"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
            </button>
            <button type="button" data-adoptly-social="x" class="w-8 h-8 rounded-full bg-[#262626] hover:bg-[#E05A4F] text-gray-300 hover:text-white flex items-center justify-center transition-colors shadow-xs cursor-pointer" title="Adoptly on X (Twitter)" aria-label="View Adoptly X channel">
              <svg class="w-3.5 h-3.5 fill-current" viewBox="0 0 24 24" aria-hidden="true"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
            </button>
            <button type="button" data-adoptly-social="instagram" class="w-8 h-8 rounded-full bg-[#262626] hover:bg-[#E05A4F] text-gray-300 hover:text-white flex items-center justify-center transition-colors shadow-xs cursor-pointer" title="Adoptly on Instagram" aria-label="View Adoptly Instagram channel">
              <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>
            </button>
            <button type="button" data-adoptly-social="linkedin" class="w-8 h-8 rounded-full bg-[#262626] hover:bg-[#E05A4F] text-gray-300 hover:text-white flex items-center justify-center transition-colors shadow-xs cursor-pointer" title="Adoptly on LinkedIn" aria-label="View Adoptly LinkedIn channel">
              <svg class="w-3.5 h-3.5 fill-current" viewBox="0 0 24 24" aria-hidden="true"><path d="M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.79-1.75-1.764s.784-1.764 1.75-1.764 1.75.79 1.75 1.764-.783 1.764-1.75 1.764zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z"/></svg>
            </button>
            <button type="button" data-adoptly-social="youtube" class="w-8 h-8 rounded-full bg-[#262626] hover:bg-[#E05A4F] text-gray-300 hover:text-white flex items-center justify-center transition-colors shadow-xs cursor-pointer" title="Adoptly on YouTube" aria-label="View Adoptly YouTube channel">
              <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24" aria-hidden="true"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>
            </button>
          </div>
        </div>
        <div class="hidden md:block md:col-span-1"></div>
        <div class="md:col-span-2 space-y-3">
          <h4 class="text-sm font-bold text-white tracking-wide uppercase">Browse</h4>
          <ul class="space-y-2 text-xs text-gray-400">
            <li><a class="hover:text-white transition" href="${appPath("Html/Browse_page.html")}">Browse Pets</a></li>
            <li><a class="hover:text-white transition" href="${appPath("Html/Adoption_process.html")}">Adoption Process</a></li>
            <li><a class="hover:text-white transition" href="${appPath("Html/donation.html")}">Donate</a></li>
            <li><a class="hover:text-white transition" href="${appPath("Html/about_us.html")}">About Us</a></li>
          </ul>
        </div>
        <div class="md:col-span-2 space-y-3">
          <h4 class="text-sm font-bold text-white tracking-wide uppercase">Resources</h4>
          <ul class="space-y-2 text-xs text-gray-400">
            <li><a class="hover:text-white transition" href="${appPath("Html/Adoption_process.html")}#faq">FAQ</a></li>
          </ul>
        </div>
        <div class="md:col-span-3 space-y-3">
          <h4 class="text-sm font-bold text-white tracking-wide uppercase">Contact</h4>
          <ul class="space-y-2 text-xs text-gray-400">
            <li><a class="hover:text-[#E05A4F] transition-colors" href="mailto:support@adoptly.ph">support@adoptly.ph</a></li>
            <li><a class="hover:text-[#E05A4F] transition-colors" href="tel:+639175550199">+63 917 555 0199</a></li>
            <li>Hours: 9am - 6pm PHT</li>
            <li>Quezon City, Metro Manila, Philippines</li>
          </ul>
        </div>
      </div>
      <div class="pt-8 flex flex-col sm:flex-row items-center justify-between text-xs text-gray-500">
        <p>&copy; 2026 Adoptly Pet Adoption Organization. All rights reserved.</p>
        <div class="flex items-center gap-4 mt-3 sm:mt-0">
          <a class="hover:text-gray-300 transition" href="${appPath("Html/Privacy.html")}">Privacy Policy</a>
          <span>|</span>
          <a class="hover:text-gray-300 transition" href="${appPath("Html/Term_of_Service.html")}">Terms of Service</a>
        </div>
      </div>
    </div>
  </footer>
`;

let adoptlyActiveAdoption = null;
let adoptlySessionLoaded = false;

function ensureAdoptlySharedStyles() {
  if (document.getElementById("adoptly-shared-ui-styles")) return;
  const style = document.createElement("style");
  style.id = "adoptly-shared-ui-styles";
  style.textContent = `
    html {
      color-scheme: light;
      --adoptly-scroll-thumb: rgba(217, 101, 82, 0.34);
      --adoptly-scroll-track: transparent;
      scrollbar-width: thin;
      scrollbar-color: var(--adoptly-scroll-thumb) var(--adoptly-scroll-track);
    }
    @supports not (scrollbar-color: auto) {
      html {
        scrollbar-width: auto;
      }
      html::-webkit-scrollbar {
        width: 8px;
        height: 8px;
      }
      html::-webkit-scrollbar-track {
        background: var(--adoptly-scroll-track);
      }
      html::-webkit-scrollbar-thumb {
        background: var(--adoptly-scroll-thumb);
        border-radius: 9999px;
      }
      html::-webkit-scrollbar-thumb:hover {
        background: rgba(217, 101, 82, 0.58);
      }
    }
    dialog.adoptly-modal {
      margin: auto;
      padding: 0;
      border: 0;
      background: transparent;
      max-width: min(92vw, 480px);
      width: 100%;
      overflow: visible;
    }
    dialog.adoptly-modal:modal {
      overscroll-behavior: contain;
    }
    dialog.adoptly-modal::backdrop {
      overflow: hidden;
      overscroll-behavior: contain;
      background: rgba(17, 24, 39, 0.58);
      backdrop-filter: blur(4px);
    }
    .adoptly-user-popover {
      margin: 0;
      padding: 0.375rem;
      inset: auto;
      z-index: 60;
    }
    @supports (position-area: block-end) {
      #adoptly-user-menu[popover] {
        position-area: block-end span-inline-start;
        position-try-fallbacks: flip-block, flip-inline, flip-block flip-inline;
        margin-top: 8px;
      }
    }
    @supports not (position-area: block-end) {
      #adoptly-user-menu[popover] {
        position: fixed;
        inset: auto;
        margin: 0;
      }
    }
    .adoptly-user-popover.is-fallback-hidden {
      display: none !important;
    }
  `;
  document.head.appendChild(style);
}

function attachDialogBackdropFallback(dialog) {
  if (!dialog || ("closedBy" in HTMLDialogElement.prototype)) return;
  const outside = (e) => {
    const r = dialog.getBoundingClientRect();
    return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
  };
  let pressedOutside = false;
  dialog.addEventListener("pointerdown", (e) => { pressedOutside = outside(e); });
  dialog.addEventListener("pointerup", (e) => {
    if (pressedOutside && outside(e)) dialog.close();
  });
}

function copyTextWithFallback(text) {
  if (navigator.clipboard && window.isSecureContext) {
    return navigator.clipboard.writeText(text).then(() => true).catch(() => false);
  }
  try {
    const ta = document.createElement("textarea");
    ta.value = text;
    ta.style.cssText = "position:fixed;left:-9999px;top:0;opacity:0;";
    document.body.appendChild(ta);
    ta.select();
    const ok = document.execCommand("copy");
    ta.remove();
    return Promise.resolve(ok);
  } catch (e) {
    return Promise.resolve(false);
  }
}

const ADOPTLY_SOCIAL_CHANNELS = [
  {
    key: "facebook",
    name: "Facebook",
    handle: "fb.com/AdoptlyPhilippines",
    copyValue: "https://fb.com/AdoptlyPhilippines",
    summary: "Daily rescue intakes, adoption drives, and Quezon City shelter announcements."
  },
  {
    key: "x",
    name: "X (Twitter)",
    handle: "@adoptly_ph",
    copyValue: "@adoptly_ph",
    summary: "Real-time shelter alerts, urgent foster calls, and event reminders."
  },
  {
    key: "instagram",
    name: "Instagram",
    handle: "@adoptly_2026",
    copyValue: "@adoptly_2026",
    summary: "Adoption Day spotlights, pet portraits, and happy forever-home stories."
  },
  {
    key: "linkedin",
    name: "LinkedIn",
    handle: "linkedin.com/company/adoptly-ph",
    copyValue: "https://linkedin.com/company/adoptly-ph",
    summary: "Partner shelter collaborations, veterinary volunteers, and animal welfare initiatives."
  },
  {
    key: "youtube",
    name: "YouTube",
    handle: "youtube.com/@adoptly_2026",
    copyValue: "https://youtube.com/@adoptly_2026",
    summary: "Pet care walkthroughs, shelter tours, and meet-and-greet preparation guides."
  }
];

function openAdoptlySocialModal(selectedKey) {
  ensureAdoptlySharedStyles();
  const existing = document.getElementById("adoptly-social-dialog");
  if (existing) existing.remove();

  const dialog = document.createElement("dialog");
  dialog.id = "adoptly-social-dialog";
  dialog.className = "adoptly-modal";
  dialog.setAttribute("closedby", "any");
  dialog.setAttribute("aria-labelledby", "adoptly-social-title");

  const rowsHtml = ADOPTLY_SOCIAL_CHANNELS.map((ch) => {
    const isSelected = ch.key === selectedKey;
    return `
      <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 14px;border-radius:14px;border:1px solid ${isSelected ? "#E05A4F" : "#EAE5E3"};background:${isSelected ? "#FFF5F4" : "#FAF8F7"};">
        <div style="min-width:0;text-align:left;">
          <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
            <strong style="font-size:13px;color:#1F1F1F;">${escapeHTML(ch.name)}</strong>
            ${isSelected ? `<span style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;padding:2px 8px;border-radius:9999px;background:#FFE1DD;color:#E05A4F;">Selected</span>` : ""}
          </div>
          <div style="font-size:12px;font-weight:600;color:#E05A4F;margin-top:2px;word-break:break-all;">${escapeHTML(ch.handle)}</div>
          <p style="margin:3px 0 0;font-size:11px;color:#6B7280;line-height:1.45;">${escapeHTML(ch.summary)}</p>
        </div>
        <button type="button" data-copy-social="${escapeHTML(ch.copyValue)}" style="flex-shrink:0;padding:7px 12px;border-radius:9999px;border:1px solid #EAE5E3;background:#FFFFFF;color:#1F1F1F;font-size:11px;font-weight:700;cursor:pointer;white-space:nowrap;">Copy</button>
      </div>
    `;
  }).join("");

  dialog.innerHTML = `
    <div style="background:#FFFFFF;border:1px solid #EAE5E3;border-radius:24px;padding:24px;box-shadow:0 24px 60px rgba(31,31,31,0.24);font-family:'Poppins',system-ui,-apple-system,sans-serif;color:#1F1F1F;">
      <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:14px;">
        <div style="text-align:left;">
          <span style="display:inline-block;padding:3px 10px;border-radius:9999px;background:#FFE1DD;color:#E05A4F;font-size:10px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;margin-bottom:6px;">Offline Directory</span>
          <h1 id="adoptly-social-title" style="margin:0;font-size:20px;font-weight:800;line-height:1.25;color:#1F1F1F;">Connect with Adoptly Philippines</h1>
          <p style="margin:4px 0 0;font-size:12px;color:#6B7280;line-height:1.5;">Official community handles &amp; direct shelter desk contacts (accessible offline).</p>
        </div>
        <form method="dialog" style="margin:0;">
          <button type="submit" aria-label="Close social channels dialog" style="width:32px;height:32px;border-radius:9999px;border:1px solid #EAE5E3;background:#FFFFFF;color:#4B5563;font-size:15px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;">&times;</button>
        </form>
      </div>
      <div style="display:flex;flex-direction:column;gap:8px;max-height:52vh;overflow-y:auto;padding-right:2px;">
        ${rowsHtml}
      </div>
      <div style="margin-top:14px;padding-top:12px;border-top:1px solid #F1ECEA;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;font-size:11px;color:#4B5563;">
        <div>Direct desk: <strong style="color:#1F1F1F;">support@adoptly.ph</strong> &bull; <strong style="color:#1F1F1F;">+63 917 555 0199</strong></div>
        <a href="${appPath("Html/Adoption_process.html")}#next-steps" style="font-weight:700;color:#E05A4F;text-decoration:none;">Message Support &rarr;</a>
      </div>
    </div>
  `;

  dialog.addEventListener("click", (e) => {
    const copyBtn = e.target instanceof Element ? e.target.closest("[data-copy-social]") : null;
    if (!copyBtn) return;
    const val = copyBtn.getAttribute("data-copy-social") || "";
    copyTextWithFallback(val).then((ok) => {
      const orig = copyBtn.textContent;
      copyBtn.textContent = ok ? "Copied!" : val;
      copyBtn.style.background = "#E05A4F";
      copyBtn.style.color = "#FFFFFF";
      copyBtn.style.borderColor = "#E05A4F";
      setTimeout(() => {
        copyBtn.textContent = orig;
        copyBtn.style.background = "#FFFFFF";
        copyBtn.style.color = "#1F1F1F";
        copyBtn.style.borderColor = "#EAE5E3";
      }, 1800);
    });
  });
  dialog.addEventListener("close", () => {
    dialog.returnValue = "";
    dialog.remove();
  });
  attachDialogBackdropFallback(dialog);
  document.body.appendChild(dialog);
  dialog.showModal();
}

window.openAdoptlySocialModal = openAdoptlySocialModal;

function showActiveAdoptionModal(info) {
  ensureAdoptlySharedStyles();
  const existing = document.getElementById("adoptly-active-adoption-modal");
  if (existing) existing.remove();

  const petName = info && info.petName ? info.petName : "";
  const statusLabel = info && info.statusLabel ? info.statusLabel : "Under Review";
  const refId = info && info.referenceId ? info.referenceId : "";
  const dashboardHref = appPath((info && info.dashboardUrl) ? info.dashboardUrl : "Dashboard_userProfile.php");

  const dialog = document.createElement("dialog");
  dialog.id = "adoptly-active-adoption-modal";
  dialog.className = "adoptly-modal";
  dialog.setAttribute("closedby", "any");
  dialog.setAttribute("aria-labelledby", "adoptly-modal-title");

  const summaryBits = [];
  if (petName) summaryBits.push(`Pet: <strong>${escapeHTML(petName)}</strong>`);
  if (refId) summaryBits.push(`Ref: <strong>${escapeHTML(refId)}</strong>`);
  summaryBits.push(`Status: <strong style="color:#E05A4F;">${escapeHTML(statusLabel)}</strong>`);

  dialog.innerHTML = `
    <div style="width:100%;max-width:440px;margin:0 auto;background:#FFFFFF;border:1px solid #EAE5E3;border-radius:24px;padding:30px 28px;box-shadow:0 24px 60px rgba(31,31,31,0.24);text-align:center;position:relative;color:#1F1F1F;font-family:'Poppins',system-ui,-apple-system,sans-serif;">
      <div style="width:58px;height:58px;margin:0 auto 14px;border-radius:9999px;background:#FFE1DD;color:#E05A4F;display:flex;align-items:center;justify-content:center;box-shadow:inset 0 2px 6px rgba(224,90,79,0.12);">
        <svg viewBox="0 0 24 24" width="28" height="28" fill="currentColor" aria-hidden="true">
          <circle cx="5.5" cy="8.5" r="2.1"></circle>
          <circle cx="18.5" cy="8.5" r="2.1"></circle>
          <circle cx="9.5" cy="4.8" r="2.1"></circle>
          <circle cx="14.5" cy="4.8" r="2.1"></circle>
          <path d="M5.8 14.2c0-3.3 2.8-5.7 6.2-5.7s6.2 2.4 6.2 5.7c0 2.4-1.9 4.3-6.2 4.3s-6.2-1.9-6.2-4.3z"></path>
        </svg>
      </div>
      <span style="display:inline-block;padding:4px 12px;border-radius:9999px;background:#FDF2F0;color:#E05A4F;border:1px solid #F6D2CF;font-size:10px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;margin-bottom:10px;">Active Adoption In Progress</span>
      <h1 id="adoptly-modal-title" style="margin:0 0 8px;font-size:21px;font-weight:800;line-height:1.25;color:#1F1F1F;">You Already Made an Adoption</h1>
      <p style="margin:0 0 16px;font-size:13px;line-height:1.65;color:#4B5563;">
        ${petName
          ? `You already submitted an adoption application for <strong style="color:#1F1F1F;">${escapeHTML(petName)}</strong>. While your current form is still under process, you cannot start another adoption until it has been accepted or rejected.`
          : "You already have an adoption application currently under review. You cannot submit another adoption form until your current application has been accepted or rejected."}
      </p>
      <div style="background:#FDF6F5;border:1px solid #F6D2CF;border-radius:14px;padding:10px 14px;font-size:12px;color:#374151;line-height:1.6;margin-bottom:20px;">
        ${summaryBits.join(" &bull; ")}
      </div>
      <form method="dialog" style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin:0;">
        <a href="${dashboardHref}" style="flex:1;min-width:165px;display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:11px 18px;border-radius:9999px;background:#E05A4F;color:#FFFFFF;font-size:13px;font-weight:700;text-decoration:none;box-shadow:0 6px 16px rgba(224,90,79,0.28);">View My Application &rarr;</a>
        <button type="submit" value="close" id="adoptly-modal-close" autofocus style="padding:11px 20px;border-radius:9999px;background:#FFFFFF;color:#374151;border:1px solid #D1D5DB;font-size:13px;font-weight:600;cursor:pointer;">Close</button>
      </form>
    </div>
  `;

  dialog.addEventListener("close", () => {
    dialog.returnValue = "";
    dialog.remove();
  });
  attachDialogBackdropFallback(dialog);
  document.body.appendChild(dialog);
  dialog.showModal();
}

window.showAdoptlyActiveAdoptionModal = showActiveAdoptionModal;

const adoptlySessionPromise = fetch(appPath("php/session_nav.php"), { credentials: "same-origin", cache: "no-store" })
  .then((response) => {
    if (!response.ok) throw new Error("Could not load sign-in status for the shared navigation.");
    return response.json();
  })
  .then((account) => {
    adoptlyActiveAdoption = account && account.hasActiveAdoption ? account.activeAdoption : null;
    adoptlySessionLoaded = true;
    syncAccountFavoritesFromNav(account);
    return account;
  })
  .catch((error) => {
    console.error(error);
    adoptlyActiveAdoption = null;
    adoptlySessionLoaded = true;
    return { loggedIn: false, hasActiveAdoption: false, activeAdoption: null };
  });

function clearAccountFavoriteCache() {
  try {
    window.localStorage.removeItem("adoptly:favorites:owner");
    window.localStorage.removeItem("adoptly:favorites:guest");
    window.localStorage.removeItem("adoptly:favorites");
  } catch (e) {}
}

if (typeof window !== "undefined" && window.location && window.location.search.indexOf("logged_out=1") !== -1) {
  clearAccountFavoriteCache();
}

function syncAccountFavoritesFromNav(account) {
  if (window.AdoptlyFavorites && typeof window.AdoptlyFavorites.syncWithAccount === "function") {
    return;
  }
  try {
    const FAV_KEY = "adoptly:favorites";
    const GUEST_KEY = "adoptly:favorites:guest";
    const OWNER_KEY = "adoptly:favorites:owner";
    const prevOwner = window.localStorage.getItem(OWNER_KEY) || "";
    const guestList = JSON.parse(window.localStorage.getItem(GUEST_KEY) || "[]");

    if (account && account.loggedIn && account.userHash) {
      if (Array.isArray(guestList) && guestList.length > 0) {
        fetch(appPath("php/public_actions.php"), {
          method: "POST",
          credentials: "same-origin",
          cache: "no-store",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({
            action: "claim_guest_favorites",
            favorites: guestList.map((p) => (p && p.name ? p.name : "")).filter(Boolean)
          })
        })
          .then((res) => (res.ok ? res.json() : null))
          .then((data) => {
            if (data && data.ok && Array.isArray(data.favorites)) {
              let existingFavs = [];
              try {
                const parsed = JSON.parse(window.localStorage.getItem(FAV_KEY) || "[]");
                if (Array.isArray(parsed)) existingFavs = parsed;
              } catch (_) {}
              const byKey = {};
              [guestList, existingFavs].forEach((pool) => {
                (pool || []).forEach((item) => {
                  const k = item && item.name ? String(item.name).trim().toLowerCase() : "";
                  if (k && (!byKey[k] || (!byKey[k].img && item.img))) {
                    byKey[k] = item;
                  }
                });
              });
              const mergedFavs = data.favorites
                .map((rawName) => {
                  const name = typeof rawName === "string" ? rawName.trim() : (rawName && rawName.name ? String(rawName.name).trim() : "");
                  if (!name) return null;
                  const match = byKey[name.toLowerCase()];
                  return match ? Object.assign({}, match, { name }) : { name, savedAt: Date.now() };
                })
                .filter(Boolean);
              window.localStorage.setItem(FAV_KEY, JSON.stringify(mergedFavs));
              window.dispatchEvent(new CustomEvent("adoptly:favorites-changed", { detail: { favorites: mergedFavs } }));
              document.dispatchEvent(new CustomEvent("adoptly:favorites-changed", { detail: { favorites: mergedFavs } }));
            }
            window.localStorage.removeItem(GUEST_KEY);
            window.localStorage.setItem(OWNER_KEY, account.userHash);
          })
          .catch(() => {});
      } else if (prevOwner !== account.userHash) {
        if (prevOwner !== "") {
          window.localStorage.removeItem(FAV_KEY);
        }
        window.localStorage.setItem(OWNER_KEY, account.userHash);
      }
    } else if (prevOwner !== "") {
      window.localStorage.removeItem(OWNER_KEY);
      window.localStorage.removeItem(GUEST_KEY);
      window.localStorage.removeItem(FAV_KEY);
    }
  } catch (e) {}
}

// Prevent navigating to the adoption application form if user already has an active unresolved application
document.addEventListener("click", (event) => {
  const link = event.target instanceof Element ? event.target.closest("a[href]") : null;
  if (!link) return;
  const rawHref = link.getAttribute("href") || "";
  if (!/(?:Adoption_process_form|Adoption_application_form)\.php/i.test(rawHref)) return;

  if (adoptlySessionLoaded) {
    if (adoptlyActiveAdoption) {
      event.preventDefault();
      event.stopPropagation();
      showActiveAdoptionModal(adoptlyActiveAdoption);
    }
  } else {
    event.preventDefault();
    event.stopPropagation();
    adoptlySessionPromise.then(() => {
      if (adoptlyActiveAdoption) {
        showActiveAdoptionModal(adoptlyActiveAdoption);
      } else {
        window.location.href = link.href;
      }
    });
  }
}, true);

// Inject the components into the DOM when the page loads
document.addEventListener("DOMContentLoaded", () => {
  ensureAdoptlySharedStyles();
  const headerPlaceholder = document.getElementById("navbar-placeholder");
  const footerPlaceholder = document.getElementById("footer-placeholder");

  if (headerPlaceholder) {
    adoptlySessionPromise.then((account) => {
      headerPlaceholder.dataset.loggedIn = account.loggedIn ? "true" : "false";
      headerPlaceholder.dataset.userName = account.loggedIn ? account.name : "";
      headerPlaceholder.dataset.userInitials = account.initials || "NA";
      headerPlaceholder.dataset.userPhoto = account.photo || "";
      headerPlaceholder.dataset.userRole = account.role || "New Adopter";
      headerPlaceholder.innerHTML = navbarHTML(headerPlaceholder);

      // Desktop account popover navigation menu
      const userMenuBtn = document.getElementById("adoptly-user-menu-btn");
      const userMenu = document.getElementById("adoptly-user-menu");
      const userMenuCaret = document.getElementById("adoptly-user-menu-caret");
      if (userMenuBtn && userMenu) {
        const supportsPopover = Object.hasOwn(HTMLElement.prototype, "popover");
        const supportsAnchor = typeof CSS !== "undefined" && CSS.supports && CSS.supports("position-area: block-end");

        const positionFallbackMenu = () => {
          const rect = userMenuBtn.getBoundingClientRect();
          const menuW = userMenu.offsetWidth || 224;
          const left = Math.max(12, Math.min(window.innerWidth - menuW - 12, rect.right - menuW));
          const top = Math.min(window.innerHeight - 16, rect.bottom + 8);
          userMenu.style.left = `${left}px`;
          userMenu.style.top = `${top}px`;
        };

        const syncUserMenuUI = (isOpen) => {
          userMenuBtn.setAttribute("aria-expanded", String(isOpen));
          if (userMenuCaret) {
            userMenuCaret.style.transform = isOpen ? "rotate(180deg)" : "";
          }
        };

        if (supportsPopover) {
          userMenuBtn.addEventListener("click", (e) => {
            e.stopPropagation();
            if (userMenu.matches(":popover-open")) {
              userMenu.hidePopover();
            } else {
              try {
                userMenu.showPopover({ source: userMenuBtn });
              } catch (_) {
                userMenu.showPopover();
              }
            }
          });
          userMenu.addEventListener("toggle", (e) => {
            const isOpen = e.newState === "open";
            syncUserMenuUI(isOpen);
            if (isOpen && !supportsAnchor) {
              positionFallbackMenu();
            }
          });
          window.addEventListener("resize", () => {
            if (!supportsAnchor && userMenu.matches(":popover-open")) {
              positionFallbackMenu();
            }
          });
        } else {
          userMenu.removeAttribute("popover");
          userMenu.classList.add("is-fallback-hidden");
          userMenu.style.position = "fixed";
          const setFallbackOpen = (open) => {
            userMenu.classList.toggle("is-fallback-hidden", !open);
            syncUserMenuUI(open);
            if (open) positionFallbackMenu();
          };
          userMenuBtn.addEventListener("click", (e) => {
            e.stopPropagation();
            setFallbackOpen(userMenu.classList.contains("is-fallback-hidden"));
          });
          document.addEventListener("click", (e) => {
            if (!userMenu.classList.contains("is-fallback-hidden") && e.target instanceof Element && !userMenu.contains(e.target) && !userMenuBtn.contains(e.target)) {
              setFallbackOpen(false);
            }
          });
          document.addEventListener("keydown", (e) => {
            if (e.key === "Escape" && !userMenu.classList.contains("is-fallback-hidden")) {
              setFallbackOpen(false);
              userMenuBtn.focus();
            }
          });
        }
      }

      const mobileBtn = document.getElementById("adoptly-mobile-menu-btn");
      const mobileMenu = document.getElementById("adoptly-mobile-menu");
      const iconOpen = document.getElementById("adoptly-mobile-icon-open");
      const iconClose = document.getElementById("adoptly-mobile-icon-close");
      if (mobileBtn && mobileMenu) {
        const setMenuOpen = (open) => {
          mobileMenu.classList.toggle("hidden", !open);
          mobileBtn.setAttribute("aria-expanded", String(open));
          if (iconOpen) iconOpen.classList.toggle("hidden", open);
          if (iconClose) iconClose.classList.toggle("hidden", !open);
        };
        mobileBtn.addEventListener("click", (e) => {
          e.stopPropagation();
          setMenuOpen(mobileMenu.classList.contains("hidden"));
        });
        mobileMenu.addEventListener("click", (e) => {
          if (e.target instanceof Element && e.target.closest("a[href]")) {
            setMenuOpen(false);
          }
        });
        document.addEventListener("click", (e) => {
          if (!mobileMenu.classList.contains("hidden") && e.target instanceof Element && !headerPlaceholder.contains(e.target)) {
            setMenuOpen(false);
          }
        });
        document.addEventListener("keydown", (e) => {
          if (e.key === "Escape" && !mobileMenu.classList.contains("hidden")) {
            setMenuOpen(false);
          }
        });
      }
    });
  }

  if (footerPlaceholder) {
    footerPlaceholder.innerHTML = footerHTML;
    footerPlaceholder.addEventListener("click", (e) => {
      const btn = e.target instanceof Element ? e.target.closest("[data-adoptly-social]") : null;
      if (!btn) return;
      openAdoptlySocialModal(btn.getAttribute("data-adoptly-social") || "facebook");
    });
  }
});
