const appRoot = new URL("../", document.currentScript.src);
const appPath = (path) => new URL(path, appRoot).href;
const escapeHTML = (value) => String(value).replace(/[&<>"']/g, (character) => ({
  "&": "&amp;",
  "<": "&lt;",
  ">": "&gt;",
  '"': "&quot;",
  "'": "&#39;"
}[character]));

const navbarHTML = (headerPlaceholder) => `
  <header class="w-full bg-white border-b border-gray-100 sticky top-0 z-50 shadow-sm">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 h-20 flex items-center justify-between">
      <a class="group relative flex items-center" href="${appPath(headerPlaceholder.dataset.loggedIn === "true" ? "Welcome_page.php" : "Html/index.html")}" aria-label="Adoptly home" title="Back to Home">
        <img src="${appPath("photos/logoNav.png")}" alt="Adoptly Logo" class="h-10 w-auto">
        <span aria-hidden="true" class="pointer-events-none absolute left-1/2 top-full z-50 mt-2 -translate-x-1/2 whitespace-nowrap rounded-md bg-gray-900 px-2.5 py-1.5 text-xs font-medium text-white opacity-0 shadow-sm transition-opacity duration-200 group-hover:opacity-100 group-focus-visible:opacity-100">Back to Home</span>
      </a>
      <nav class="hidden h-full items-center gap-8 text-sm font-medium text-gray-600 md:flex" aria-label="Main navigation">
        <a class="relative flex h-full items-center hover:text-[#E05A4F] transition-colors after:content-[''] after:absolute after:left-1/2 after:bottom-0 after:-translate-x-1/2 after:w-0 after:h-0.5 after:bg-current after:transition-all after:duration-300 hover:after:w-full" href="${appPath("Html/Browse_page.html")}">Browse pets</a>
        <a class="relative flex h-full items-center hover:text-[#E05A4F] transition-colors after:content-[''] after:absolute after:left-1/2 after:bottom-0 after:-translate-x-1/2 after:w-0 after:h-0.5 after:bg-current after:transition-all after:duration-300 hover:after:w-full" href="${appPath("Html/Adoption_process.html")}">Adoption Process</a>
        <a class="relative flex h-full items-center hover:text-[#E05A4F] transition-colors after:content-[''] after:absolute after:left-1/2 after:bottom-0 after:-translate-x-1/2 after:w-0 after:h-0.5 after:bg-current after:transition-all after:duration-300 hover:after:w-full" href="${appPath("Html/donation.html")}">Donate</a>
        <a class="relative flex h-full items-center hover:text-[#E05A4F] transition-colors after:content-[''] after:absolute after:left-1/2 after:bottom-0 after:-translate-x-1/2 after:w-0 after:h-0.5 after:bg-current after:transition-all after:duration-300 hover:after:w-full" href="${appPath("Html/about_us.html")}">About</a>
      </nav>
      <div class="flex h-full shrink-0 items-center gap-4">
        <a href="${appPath("Html/heart.html")}" class="flex h-10 w-10 shrink-0 items-center justify-center self-center rounded-full bg-[#FFE1DD] text-[#E05A4F] shadow-sm transition-colors hover:bg-[#E05A4F] hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#E05A4F] focus-visible:ring-offset-2" aria-label="View Saved Pets">
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" width="20" height="20">
            <path d="M11.645 20.91l-.007-.003-.022-.012a15.247 15.247 0 01-.383-.218 25.18 25.18 0 01-4.244-3.17C4.688 15.36 2.25 12.174 2.25 8.25 2.25 5.322 4.714 3 7.688 3A5.5 5.5 0 0112 5.052 5.5 5.5 0 0116.313 3c2.973 0 5.437 2.322 5.437 5.25 0 3.925-2.438 7.111-4.739 9.256a25.175 25.175 0 01-4.244 3.17 15.247 15.247 0 01-.383.219l-.022.012-.007.004-.003.001a.752.752 0 01-.704 0l-.003-.001z" />
          </svg>
        </a>
        ${headerPlaceholder.dataset.loggedIn === "true" ? `
        <a href="${appPath("Resume_profile.php")}" class="flex h-10 shrink-0 items-center gap-2.5 border-l border-gray-200 pl-4 text-left" aria-label="Adopter profile: ${escapeHTML(headerPlaceholder.dataset.userName)}">
          <span class="flex h-10 w-10 items-center justify-center overflow-hidden rounded-full border border-[#F8B7B0] bg-[#FFE1DD] text-sm font-bold text-[#E05A4F]">${headerPlaceholder.dataset.userPhoto ? `<img class="h-full w-full object-cover" src="${appPath(escapeHTML(headerPlaceholder.dataset.userPhoto))}" alt="${escapeHTML(headerPlaceholder.dataset.userName)} profile photo">` : escapeHTML(headerPlaceholder.dataset.userInitials || "NA")}</span>
          <span class="hidden sm:flex flex-col text-xs">
            <strong class="font-semibold text-gray-900">${escapeHTML(headerPlaceholder.dataset.userName)}</strong>
            <small class="text-gray-500">${escapeHTML(headerPlaceholder.dataset.userRole || "New Adopter")}</small>
          </span>
          <span aria-hidden="true" class="text-gray-400">⌄</span>
        </a>
        ` : `
        <a class="inline-flex h-10 items-center text-sm font-semibold text-gray-700 hover:text-[#E05A4F] transition-colors hidden sm:inline-flex" href="${appPath("Html/log_in.html")}">Login</a>
        <a class="inline-flex h-10 items-center px-5 rounded-full text-xs font-bold bg-[#E05A4F] text-white hover:bg-red-500 shadow-sm transition" href="${appPath("Html/sign_in.html")}">Sign in</a>
        `}
      </div>
    </div>
  </header>
`;

const footerHTML = `
  <footer class="bg-[#181818] text-gray-300 pt-16 pb-8 border-t border-gray-800">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
      <div class="grid grid-cols-1 md:grid-cols-12 gap-10 pb-12 border-b border-gray-800">
        <div class="md:col-span-4 space-y-4">
          <div class="flex items-center space-x-2">
            <img src="${appPath("photos/adoptly logo.png")}" alt="Adoptly Logo" class="h-10 w-auto">
          </div>
          <p class="text-xs text-gray-400 max-w-xs leading-relaxed">
            Helping rescue pets find safe, loving homes and lifelong companionship.
          </p>
          <div class="pt-2">
            <a class="text-xs text-gray-300 hover:text-white transition" href="mailto:helloadoptly@gmail.com">Contact Adoptly</a>
          </div>
        </div>
        <div class="hidden md:block md:col-span-1"></div>
        <div class="md:col-span-2 space-y-3">
          <h4 class="text-sm font-bold text-white tracking-wide">Browse</h4>
          <ul class="space-y-2 text-xs text-gray-400">
            <li><a class="hover:text-white transition" href="${appPath("Html/Browse_page.html")}">Browse Pets</a></li>
            <li><a class="hover:text-white transition" href="${appPath("Html/Adoption_process.html")}">Adoption Process</a></li>
            <li><a class="hover:text-white transition" href="${appPath("Html/donation.html")}">Donate</a></li>
            <li><a class="hover:text-white transition" href="${appPath("Html/about_us.html")}">About Us</a></li>
          </ul>
        </div>
        <div class="md:col-span-2 space-y-3">
          <h4 class="text-sm font-bold text-white tracking-wide">Resources</h4>
          <ul class="space-y-2 text-xs text-gray-400">
            <li><a class="hover:text-white transition" href="${appPath("Html/Adoption_process.html")}#faq">FAQ</a></li>
            <li><a class="hover:text-white transition" href="${appPath("Html/heart.html")}">Saved Pets</a></li>
          </ul>
        </div>
        <div class="md:col-span-3 space-y-3">
          <h4 class="text-sm font-bold text-white tracking-wide">Contact</h4>
          <ul class="space-y-2 text-xs text-gray-400">
            <li><a class="hover:text-white transition" href="mailto:helloadoptly@gmail.com">helloadoptly@gmail.com</a></li>
            <li><a class="hover:text-white transition" href="tel:+1234567890">+1 (234) 567-890</a></li>
            <li>New York, USA</li>
          </ul>
        </div>
      </div>
      <div class="pt-8 flex flex-col sm:flex-row items-center justify-between text-xs text-gray-500">
        <p>&copy; 2026 Adoptly. All rights reserved.</p>
        <span class="mt-3 sm:mt-0">Adoptly animal adoption services</span>
      </div>
    </div>
  </footer>
`;

// Inject the components into the DOM when the page loads
document.addEventListener("DOMContentLoaded", () => {
  const headerPlaceholder = document.getElementById("navbar-placeholder");
  const footerPlaceholder = document.getElementById("footer-placeholder");

  if (headerPlaceholder) {
    fetch(appPath("php/session_nav.php"), { credentials: "same-origin", cache: "no-store" })
      .then((response) => {
        if (!response.ok) throw new Error("Could not load sign-in status for the shared navigation.");
        return response.json();
      })
      .then((account) => {
        headerPlaceholder.dataset.loggedIn = account.loggedIn ? "true" : "false";
        headerPlaceholder.dataset.userName = account.loggedIn ? account.name : "";
        headerPlaceholder.dataset.userInitials = account.initials || "NA";
        headerPlaceholder.dataset.userPhoto = account.photo || "";
        headerPlaceholder.dataset.userRole = account.role || "New Adopter";
        headerPlaceholder.innerHTML = navbarHTML(headerPlaceholder);
      })
      .catch((error) => {
        console.error(error);
        headerPlaceholder.dataset.loggedIn = "false";
        headerPlaceholder.dataset.userName = "";
        headerPlaceholder.innerHTML = navbarHTML(headerPlaceholder);
      });
  }

  if (footerPlaceholder) {
    footerPlaceholder.innerHTML = footerHTML;
  }
});