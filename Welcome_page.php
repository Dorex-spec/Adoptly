<?php
$pageTitle = 'Adoptly - Welcome Page';
if (session_status() === PHP_SESSION_NONE) {
  session_start();
}
require_once __DIR__ . '/adoption_flow.php';
require_once __DIR__ . '/database/db.php';
if (!defined('ADOPTLY_PET_DATA_ONLY')) {
  define('ADOPTLY_PET_DATA_ONLY', true);
}
require_once __DIR__ . '/php/Browse_page.php';

if (empty($_SESSION['loggedInUser']) && function_exists('db_try_auto_login_remembered_user')) {
  db_try_auto_login_remembered_user();
}
$loggedInUser = trim((string)($_SESSION['loggedInUser'] ?? ''));
if ($loggedInUser !== '') {
  $susp = db_is_user_suspended($loggedInUser);
  if (!empty($susp['blocked'])) {
    db_clear_user_session_keys();
    $loggedInUser = '';
  } else {
    db_restore_user_session($loggedInUser);
  }
}

$profileStrength = adoption_flow_overall_percent();
$completedProfileStages = count(array_filter(
  ['profile', 'adoption', 'household', 'security', 'requirements'],
  static fn(string $step): bool => adoption_flow_percent($step) === 100
));
$fullName = trim((string)($_SESSION['full_name'] ?? ''));
$isLoggedIn = $loggedInUser !== '';
$displayName = $fullName !== '' ? $fullName : 'New Adopter';
$savedProfile = $_SESSION['adopter_profile'] ?? ($_SESSION['adopter_profile_draft'] ?? []);
$firstName = trim((string)($savedProfile['first_name'] ?? ''));
$lastName = trim((string)($savedProfile['last_name'] ?? ''));
$initials = compute_user_initials($firstName, $lastName, $fullName);
$escapedDisplayName = htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8');
$profilePhoto = (string)($_SESSION['profile_photo'] ?? '');
if ($profilePhoto !== '' && !is_file(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $profilePhoto))) {
  $profilePhoto = '';
}
$escapedProfilePhoto = htmlspecialchars($profilePhoto, ENT_QUOTES, 'UTF-8');

/**
 * Format age, color, size, and status using the same rules as Html/Browse_page.html.
 */
function welcome_format_pet_card(array $pet, string $speciesLabel): array
{
  // Mirrors explicit display overrides in Html/Browse_page.html
  static $ageMonthsMap = [
    'Bella' => 8, 'Polly' => 4, 'Ellie' => 7, 'Kitty' => 3, 'Nala' => 24, 'Cookie' => 3,
    'Mary' => 4, 'Snow' => 4, 'Pixie' => 8, 'Chase' => 24, 'Winter' => 6, 'Coco' => 7,
    'Oreo' => 6, 'Bambi' => 9, 'Pennu' => 12, 'Ruby' => 10, 'Nolla' => 8, 'Matcha' => 12,
    'Mochi' => 2, 'Sesame' => 6, 'Gizmo' => 4, 'Olive' => 10, 'Marley' => 12, 'Pearl' => 36,
    'Luna' => 24, 'Shadow' => 24, 'Misty' => 12, 'Cinnamon' => 36, 'Lucy' => 48, 'Minnie' => 6,
    'Toffee' => 36, 'Yenyen' => 48, 'Vinz' => 24, 'Jen' => 24, 'Nightmare' => 24, 'Bobs' => 12,
    'Mango' => 6, 'Louie' => 24, 'Marshal' => 10, 'Merry' => 9, 'Mebo' => 24, 'Nona' => 8,
    'Tater' => 7, 'Kiwi' => 4, 'Pebble' => 4, 'Cleo' => 60, 'Ginger' => 10, 'Mimi' => 60,
    'Solar' => 24, 'Orange' => 36, 'Des' => 36, 'Lily' => 6, 'Kiki' => 10, 'Acorn' => 3,
    'Ferscia' => 12,
  ];
  static $colorMap = [
    'Casper' => 'White', 'Ellie' => 'Black & Tan', 'Kitty' => 'Tabby & White', 'Latte' => 'White',
    'Ducky' => 'Green', 'Chai' => 'Green & Orange', 'Abby' => 'Green & Yellow', 'Peanut' => 'Golden',
    'Mochi' => 'Gray', 'Biscuit' => 'Golden', 'Sophie' => 'Gray & White', 'Danny' => 'Black & White',
    'Des' => 'Calico', 'Shadow' => 'Black', 'Nala' => 'Golden', 'Lily' => 'Tabby & White',
  ];
  static $sizeMap = [
    'Bella' => 'Medium', 'Polly' => 'Small', 'Chase' => 'Large', 'Nala' => 'Large', 'Des' => 'Large',
    'Pearl' => 'Large', 'Shadow' => 'Large', 'Cookie' => 'Small', 'Cinnamon' => 'Large', 'Snow' => 'Small',
    'Minnie' => 'Small', 'Yenyen' => 'Large', 'Orange' => 'Large', 'Jen' => 'Large', 'Willow' => 'Large',
  ];

  $fromDb = !empty($pet['from_db']);
  $name = trim((string)($pet['name'] ?? 'Adoptly Pet'));
  $rawAge = trim((string)($pet['age'] ?? ''));
  $months = ($fromDb && $rawAge !== '') ? null : ($ageMonthsMap[$name] ?? null);
  if ($months === null && $rawAge !== '' && !preg_match('/<|under\b|\d+(?:\.\d+)?\s*(?:-|–|to)\s*\d+/i', $rawAge)) {
    if (preg_match('/(\d+(?:\.\d+)?)\s*(?:years?|\byrs?\b)/i', $rawAge, $ym) || preg_match('/(\d+(?:\.\d+)?)\s*(?:months?|\bmos?\b)/i', $rawAge, $mm)) {
      $yVal = isset($ym[1]) ? (float)$ym[1] : 0.0;
      $mVal = (preg_match('/(\d+(?:\.\d+)?)\s*(?:months?|\bmos?\b)/i', $rawAge, $mm2)) ? (float)$mm2[1] : 0.0;
      $months = max(0, (int)round($yVal * 12 + $mVal));
    }
  }
  if ($months === null) {
    $lowerAge = strtolower($rawAge);
    if (preg_match('/\b(baby|kitten|puppy)\b/', $lowerAge)) $months = 6;
    elseif (preg_match('/\byoung\b/', $lowerAge)) $months = 24;
    elseif (preg_match('/\badult\b/', $lowerAge)) $months = 48;
    elseif (preg_match('/\b(senior|old)\b/', $lowerAge)) $months = 108;
  }

  if ($months === null) {
    $ageLabel = $rawAge !== '' ? $rawAge : 'Adult';
  } elseif ($months < 12) {
    $ageLabel = $months . ' months old';
  } else {
    $yrs = intdiv($months, 12);
    $rem = $months % 12;
    $ageLabel = $yrs . ($yrs === 1 ? ' yr' : ' yrs') . ($rem > 0 ? " {$rem} months" : '') . ' old';
  }

  $rawColor = trim((string)($pet['color'] ?? ''));
  $colorLabel = ($fromDb && $rawColor !== '' && strcasecmp($rawColor, 'mixed') !== 0)
    ? str_replace('|', '/', $rawColor)
    : (($rawColor !== '' && !preg_match('/^(mixed|brown|black|white)$/i', $rawColor))
      ? str_replace('|', '/', $rawColor)
      : ($colorMap[$name] ?? ($rawColor !== '' ? ucfirst($rawColor) : 'Mixed')));

  $dbSize = trim((string)($pet['size'] ?? ''));
  $rawSize = ($fromDb && $dbSize !== '') ? $dbSize : (string)($sizeMap[$name] ?? ($dbSize !== '' ? $dbSize : 'medium'));
  $sizeLabel = preg_match('/^(small|medium|large)\b/i', trim($rawSize), $sm) ? ucfirst(strtolower($sm[1])) : ucfirst($rawSize);

  return [
    'name' => $name,
    'type' => trim((string)($pet['type'] ?? 'Companion')),
    'species_label' => $speciesLabel,
    'img' => (string)($pet['img'] ?? ''),
    'location' => trim((string)($pet['location'] ?? 'Metro Manila')),
    'breed' => trim((string)($pet['breed'] ?? 'Mixed Breed')),
    'age' => $ageLabel,
    'gender' => trim((string)($pet['gender'] ?? 'Female')),
    'color' => $colorLabel,
    'size' => $sizeLabel,
    'status' => strtolower(trim((string)($pet['status'] ?? 'available'))) ?: 'available',
  ];
}

/**
 * Select one featured Browse_page.html pet per requested species (Parrot/Bird, Dog, Cat, Rabbit, Hamster).
 */
function welcome_select_featured_species_pets(array $catalogPets): array
{
  $speciesSpecs = [
    'Bird' => ['label' => 'Parrot • Bird', 'prefer_breeds' => ['cockatiel', 'conure', 'lovebird', 'budg', 'parrot']],
    'Dog' => ['label' => 'Dog', 'prefer_breeds' => []],
    'Cat' => ['label' => 'Cat', 'prefer_breeds' => []],
    'Rabbit' => ['label' => 'Rabbit', 'prefer_breeds' => []],
    'Hamster' => ['label' => 'Hamster', 'prefer_breeds' => []],
  ];

  $selected = [];
  foreach ($speciesSpecs as $typeKey => $spec) {
    $candidates = array_values(array_filter(
      $catalogPets,
      static fn(array $p): bool => strcasecmp((string)($p['type'] ?? ''), $typeKey) === 0
    ));
    if (empty($candidates)) {
      continue;
    }
    $chosen = null;
    foreach ([true, false] as $requireAvailable) {
      foreach ($candidates as $cand) {
        $isAvailable = strtolower((string)($cand['status'] ?? 'available')) !== 'adopted';
        if ($requireAvailable && !$isAvailable) {
          continue;
        }
        if (!empty($spec['prefer_breeds'])) {
          $breedLower = strtolower((string)($cand['breed'] ?? ''));
          $matchesPreferred = false;
          foreach ($spec['prefer_breeds'] as $kw) {
            if (str_contains($breedLower, $kw)) {
              $matchesPreferred = true;
              break;
            }
          }
          if (!$matchesPreferred) {
            continue;
          }
        }
        $chosen = $cand;
        break 2;
      }
    }
    if ($chosen === null) {
      $chosen = $candidates[0];
    }
    $selected[] = welcome_format_pet_card($chosen, $spec['label']);
  }
  return $selected;
}

$catalogPets = function_exists('browse_get_merged_pets_catalog')
  ? browse_get_merged_pets_catalog(['include_drafts' => false, 'resolve_paths' => true, 'asset_prefix' => ''])
  : [];
$totalBrowsePets = count($catalogPets);
$featuredPets = welcome_select_featured_species_pets($catalogPets);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title><?= htmlspecialchars($pageTitle) ?></title>
<!-- Google Fonts: Poppins & Plus Jakarta Sans -->
<link href="assets/vendor/fonts/fonts.css" rel="stylesheet"/>
<!-- Tailwind CSS v3 -->
<script src="assets/vendor/tailwindcss.js"></script>
<script>
  tailwind.config = {
    theme: {
      extend: {
        fontFamily: {
          sans: ['Poppins', 'Plus Jakarta Sans', 'sans-serif'],
        },
        colors: {
          brand: {
            coral: '#E05A4F',
            'coral-hover': '#cf493e',
            'coral-light': '#FFE1DD',
            'coral-soft': '#FFF5F2',
            beige: '#F7E9D7',
            offwhite: '#FCF9F8',
            cardbg: '#FAFAFA',
            dark: '#181818',
            darker: '#141414',
            muted: '#737373',
            border: '#EAE5E3',
          }
        }
      }
    }
  }
</script>
<!-- Custom CSS -->
<link rel="stylesheet" href="Css/style3.css"/>
</head>
<body class="min-h-screen flex flex-col justify-between">

<div id="navbar-placeholder"
  data-user-name="<?= $escapedDisplayName ?>"
  data-user-initials="<?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?>"
  data-user-photo="<?= $escapedProfilePhoto ?>"
  data-user-role="New Adopter"></div>

<!-- BEGIN: MainContent -->
<main class="w-full max-w-[1440px] mx-auto px-8 py-10 space-y-12">

<!-- Welcome Hero -->
<section class="bg-[#FFF8F6] border border-[#F2E5E0] rounded-3xl p-8 md:p-12 shadow-sm relative overflow-hidden">
<div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-[#FFEAE6] border border-[#FCD6D0] text-brand-coral text-xs font-semibold tracking-wider uppercase mb-5">
<span class="w-2 h-2 rounded-full bg-brand-coral"></span>
WELCOME TO THE ADOPTLY FAMILY • YOUR JOURNEY BEGINS
</div>
<h1 class="text-3xl sm:text-4xl md:text-[42px] font-bold text-gray-900 leading-tight mb-4 flex items-center flex-wrap gap-3">
<span>Welcome to the Adoptly Family, <?= $escapedDisplayName ?>!</span>
<span class="inline-flex items-center text-brand-coral text-3xl">🐾</span>
</h1>
<p class="text-base sm:text-lg text-gray-600 max-w-3xl leading-relaxed mb-6">
We're so excited to help you find your new best friend. Your personalized dashboard will keep your favorite animals, application progress, and shelter communications all organized in one safe place.
</p>
<div class="inline-flex items-center gap-3 bg-white px-5 py-3 rounded-xl border border-[#EFE5E2] shadow-xs text-sm text-gray-700">
<span class="text-lg">💡</span>
<span>
<strong class="font-semibold text-gray-900">Pro-tip:</strong> Completing your Adopter Profile today reduces shelter review time by up to <span class="text-brand-coral font-bold">70%</span>.
</span>
</div>
</section>

<!-- Adoption Readiness -->
<section class="space-y-6">
<div class="flex flex-col sm:flex-row sm:items-end justify-between border-b border-gray-200/80 pb-4">
<div>
<h2 class="text-2xl font-bold text-gray-900">Your Adoption Readiness</h2>
<p class="text-sm text-gray-500 mt-1">Step-by-step guidance to prepare you for your first pet match</p>
</div>
<div class="text-xs font-semibold text-brand-coral uppercase tracking-wider mt-2 sm:mt-0"><?= $profileStrength === 100 ? 'PROFILE SETUP COMPLETE' : $completedProfileStages . ' OF 5 STAGES COMPLETE' ?></div>
</div>
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">

<!-- Card 1 -->
<article class="bg-white rounded-2xl p-6 border-2 border-brand-coral/40 shadow-sm flex flex-col justify-between relative overflow-hidden">
<div class="absolute top-0 right-0 bg-brand-coral text-white text-[10px] font-bold px-3 py-1 rounded-bl-lg uppercase tracking-wide">Recommended First Step</div>
<div>
<div class="w-12 h-12 rounded-xl bg-brand-coral-light flex items-center justify-center text-brand-coral mb-5">
<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</div>
<h3 class="text-lg font-bold text-gray-900 mb-1">Complete Adopter Profile</h3>
<p class="text-xs text-gray-500 mb-4 leading-relaxed">Track your progress from personal information through document requirements.</p>
<div class="space-y-1.5 mb-6">
<div class="flex justify-between text-xs font-semibold"><span class="text-gray-600">Profile Strength</span><span class="text-brand-coral"><?= $profileStrength ?>%</span></div>
<div class="w-full bg-gray-100 rounded-full h-2 overflow-hidden" role="progressbar" aria-label="Overall adopter profile progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $profileStrength ?>"><div class="bg-brand-coral h-2 rounded-full" style="width: <?= $profileStrength ?>%"></div></div>
</div>
</div>
<a class="w-full py-2.5 px-4 bg-brand-coral hover:bg-brand-coral-hover text-white text-center font-medium rounded-xl text-sm transition-colors flex items-center justify-center gap-1.5 shadow-sm" href="Resume_profile.php"><span>Resume Profile</span><span>→</span></a>
</article>

<!-- Card 2 -->
<article class="bg-white rounded-2xl p-6 border border-brand-border shadow-sm flex flex-col justify-between hover:border-gray-300 transition-all">
<div>
<div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center mb-5">
<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</div>
<h3 class="text-lg font-bold text-gray-900 mb-1">Browse Available Pets</h3>
<p class="text-xs text-gray-500 mb-4 leading-relaxed">Explore <?= $totalBrowsePets > 0 ? number_format($totalBrowsePets) : '90+' ?> verified rescue dogs, cats, parrots, rabbits, and hamsters waiting for a loving home.</p>
<div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-amber-50/80 border border-amber-200/50 text-[11px] font-medium text-amber-700 mb-6"><span>⚡ Verified Shelters</span></div>
</div>
<a class="w-full py-2.5 px-4 bg-white hover:bg-gray-50 text-gray-800 border border-gray-200 text-center font-medium rounded-xl text-sm transition-colors flex items-center justify-center gap-1.5" href="Html/Browse_page.html"><span>Start Exploring</span><span>→</span></a>
</article>

<!-- Card 3 -->
<article class="bg-white rounded-2xl p-6 border border-brand-border shadow-sm flex flex-col justify-between hover:border-gray-300 transition-all">
<div>
<div class="w-12 h-12 rounded-xl bg-rose-50 text-rose-500 flex items-center justify-center mb-5">
<svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"></path></svg>
</div>
<h3 class="text-lg font-bold text-gray-900 mb-1">Your Saved Wishlist</h3>
<p class="text-xs text-gray-500 mb-4 leading-relaxed">Bookmark pets you love to receive real-time application queues and availability alerts.</p>
<div id="welcomeSavedWishlistBadge" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-gray-100 text-[11px] font-medium text-gray-600 mb-6"><span>0 animals saved yet</span></div>
</div>
<a class="w-full py-2.5 px-4 bg-white hover:bg-gray-50 text-gray-800 border border-gray-200 text-center font-medium rounded-xl text-sm transition-colors flex items-center justify-center gap-1.5" href="Html/heart.html"><span>View Saved Pets</span><span>→</span></a>
</article>

<!-- Card 4 -->
<article class="bg-white rounded-2xl p-6 border border-brand-border shadow-sm flex flex-col justify-between hover:border-gray-300 transition-all">
<div>
<div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center mb-5">
<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</div>
<h3 class="text-lg font-bold text-gray-900 mb-1">Explore Adoption Process</h3>
<p class="text-xs text-gray-500 mb-4 leading-relaxed">Learn the step-by-step roadmap from application screening to bringing your pet home.</p>
<div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-blue-50 text-[11px] font-medium text-blue-600 mb-6"><span>📑 7 Simple Steps</span></div>
</div>
<a class="w-full py-2.5 px-4 bg-white hover:bg-gray-50 text-gray-800 border border-gray-200 text-center font-medium rounded-xl text-sm transition-colors flex items-center justify-center gap-1.5" href="Html/Adoption_process.html"><span>Explore Adoption Process</span><span>→</span></a>
</article>

</div>
</section>

<!-- Recommended Pets (Synced with Browse_page.html across 5 pet species) -->
<section class="space-y-6 pt-4">
<div class="flex flex-col sm:flex-row sm:items-end justify-between border-b border-gray-200/80 pb-4">
<div>
<h2 class="text-2xl font-bold text-gray-900">Pets Looking for a Loving Home</h2>
<p class="text-sm text-gray-500 mt-1">Featured companions across every species from verified shelters across the Philippines</p>
</div>
<a class="text-sm font-semibold text-brand-coral hover:underline flex items-center gap-1 mt-2 sm:mt-0" href="Html/Browse_page.html"><span>View All <?= $totalBrowsePets > 0 ? number_format($totalBrowsePets) : '' ?> Pets</span><span>→</span></a>
</div>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-6">

<?php foreach ($featuredPets as $pet):
  $isAdopted = $pet['status'] === 'adopted';
  $isPending = $pet['status'] === 'pending';
  $genderIcon = strcasecmp($pet['gender'], 'Male') === 0 ? '♂' : '♀';
  $petUrlName = rawurlencode($pet['name']);
?>
<article class="bg-white rounded-2xl border border-brand-border overflow-hidden shadow-sm flex flex-col justify-between hover:shadow-md transition-shadow">
<div>
<div class="relative w-full h-56 wireframe-box border-b border-gray-200 flex flex-col items-center justify-center <?= $pet['img'] !== '' ? 'has-image' : '' ?>">
  <?php if ($pet['img'] !== ''): ?>
    <img src="<?= htmlspecialchars($pet['img'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($pet['name'], ENT_QUOTES, 'UTF-8') ?>"
         class="pet-img absolute inset-0 w-full h-full object-cover" loading="lazy" decoding="async">
  <?php else: ?>
    <div class="img-marker z-10 px-3 py-2 rounded-lg text-center">
      <span class="text-[11px] font-bold block"><?= htmlspecialchars($pet['name'], ENT_QUOTES, 'UTF-8') ?></span>
      <span class="text-[10px] block opacity-80"><?= htmlspecialchars($pet['species_label'], ENT_QUOTES, 'UTF-8') ?></span>
    </div>
  <?php endif; ?>

  <span class="absolute top-3 left-3 px-2.5 py-1 rounded-full bg-white/95 backdrop-blur-xs text-[11px] font-bold text-gray-800 shadow-xs z-10 border border-gray-100">
    <?= htmlspecialchars($pet['species_label'], ENT_QUOTES, 'UTF-8') ?>
  </span>

  <button aria-label="Add to favorites"
          data-welcome-fav="<?= htmlspecialchars($pet['name'], ENT_QUOTES, 'UTF-8') ?>"
          data-pet-type="<?= htmlspecialchars($pet['type'], ENT_QUOTES, 'UTF-8') ?>"
          data-pet-breed="<?= htmlspecialchars($pet['breed'], ENT_QUOTES, 'UTF-8') ?>"
          data-pet-img="<?= htmlspecialchars($pet['img'], ENT_QUOTES, 'UTF-8') ?>"
          data-pet-location="<?= htmlspecialchars($pet['location'], ENT_QUOTES, 'UTF-8') ?>"
          data-pet-age="<?= htmlspecialchars($pet['age'], ENT_QUOTES, 'UTF-8') ?>"
          data-pet-gender="<?= htmlspecialchars($pet['gender'], ENT_QUOTES, 'UTF-8') ?>"
          data-pet-size="<?= htmlspecialchars($pet['size'], ENT_QUOTES, 'UTF-8') ?>"
          data-pet-color="<?= htmlspecialchars($pet['color'], ENT_QUOTES, 'UTF-8') ?>"
          data-pet-status="<?= htmlspecialchars($pet['status'], ENT_QUOTES, 'UTF-8') ?>"
          class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white shadow flex items-center justify-center text-gray-400 hover:text-brand-coral transition-colors z-10"
          type="button">
    <svg class="w-4 h-4 stroke-current fill-none stroke-2" viewBox="0 0 24 24"><path d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
  </button>
</div>

<div class="p-5 space-y-3">
<div class="flex items-center justify-between text-xs gap-2">
  <?php if ($isAdopted): ?>
    <span class="inline-flex items-center gap-1.5 text-gray-700 bg-gray-100 border border-gray-200 px-2 py-0.5 rounded-full font-medium"><span class="w-1.5 h-1.5 rounded-full bg-gray-500"></span>Adopted</span>
  <?php elseif ($isPending): ?>
    <span class="inline-flex items-center gap-1.5 text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-full font-medium"><span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>Pending Adoption</span>
  <?php else: ?>
    <span class="inline-flex items-center gap-1.5 text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-full font-medium"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>Available</span>
  <?php endif; ?>
  <span class="text-[10px] font-semibold uppercase tracking-wide px-2 py-0.5 rounded-full bg-[#FAF5F3] text-gray-500 border border-[#EAE2DD]"><?= htmlspecialchars($pet['size'], ENT_QUOTES, 'UTF-8') ?></span>
</div>
<div>
  <h3 class="text-xl font-bold text-gray-900"><?= htmlspecialchars($pet['name'], ENT_QUOTES, 'UTF-8') ?></h3>
  <p class="text-xs text-gray-500 font-medium"><?= htmlspecialchars($pet['breed'], ENT_QUOTES, 'UTF-8') ?></p>
</div>
<div class="flex items-center flex-wrap gap-x-3 gap-y-1 text-xs text-gray-600 pt-1 border-t border-gray-100">
  <span class="flex items-center gap-1">🎂 <?= htmlspecialchars($pet['age'], ENT_QUOTES, 'UTF-8') ?></span>
  <span class="flex items-center gap-1"><?= $genderIcon ?> <?= htmlspecialchars($pet['gender'], ENT_QUOTES, 'UTF-8') ?></span>
  <span class="flex items-center gap-1 text-gray-500">🎨 <?= htmlspecialchars($pet['color'], ENT_QUOTES, 'UTF-8') ?></span>
</div>
<div class="text-[11px] text-gray-500 flex items-center gap-1.5">
  <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path><path d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
  <span><?= htmlspecialchars($pet['location'], ENT_QUOTES, 'UTF-8') ?></span>
</div>
</div>
</div>
<div class="p-5 pt-0 space-y-2">
<?php if ($isAdopted): ?>
  <span class="w-full py-2.5 bg-gray-300 text-gray-600 rounded-xl text-xs font-semibold flex items-center justify-center cursor-not-allowed">Adopted</span>
<?php else: ?>
  <a href="Adoption_process_form.php?pet=<?= $petUrlName ?>" class="w-full py-2.5 bg-brand-coral hover:bg-brand-coral-hover text-white rounded-xl text-xs font-semibold transition-colors flex items-center justify-center gap-1 shadow-xs"><span>❤️</span><span>Adopt Me</span></a>
<?php endif; ?>
<a href="Pet_details.php?pet=<?= $petUrlName ?>" class="w-full py-2 bg-white hover:bg-gray-50 text-gray-700 border border-gray-200 rounded-xl text-xs font-medium transition-colors block text-center">More About Me</a>
</div>
</article>
<?php endforeach; ?>

</div>
</section>

</main>
<!-- END: MainContent -->

<!-- BEGIN: GlobalFooter -->
<div id="footer-placeholder"></div>
<script src="Js/favorites.js"></script>
<script src="Js/Components.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var badge = document.getElementById('welcomeSavedWishlistBadge');
  function refreshWishlistUI() {
    if (!window.AdoptlyFavorites) return;
    var list = window.AdoptlyFavorites.getAll();
    if (badge) {
      var span = badge.querySelector('span');
      if (span) {
        span.textContent = list.length === 0
          ? '0 animals saved yet'
          : list.length + (list.length === 1 ? ' animal saved' : ' animals saved');
      }
    }
    document.querySelectorAll('article button[aria-label="Add to favorites"]').forEach(function (btn) {
      var card = btn.closest('article');
      var h3 = card ? card.querySelector('h3') : null;
      var petName = (btn.dataset.welcomeFav || (h3 ? h3.textContent : '')).trim();
      var svg = btn.querySelector('svg');
      if (!svg || !petName) return;
      var fav = window.AdoptlyFavorites.has(petName);
      svg.classList.toggle('fill-current', fav);
      svg.classList.toggle('fill-none', !fav);
      btn.classList.toggle('text-brand-coral', fav);
      btn.classList.toggle('text-gray-400', !fav);
      btn.setAttribute('aria-pressed', String(fav));
    });
  }
  document.querySelectorAll('article button[aria-label="Add to favorites"]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!window.AdoptlyFavorites) return;
      var card = btn.closest('article');
      var h3 = card ? card.querySelector('h3') : null;
      var img = card ? card.querySelector('img') : null;
      var breedP = card ? card.querySelector('p.text-xs.text-gray-500') : null;
      var name = (btn.dataset.welcomeFav || (h3 ? h3.textContent : '')).trim();
      if (!name) return;
      window.AdoptlyFavorites.toggle({
        name: name,
        type: btn.dataset.petType || '',
        img: btn.dataset.petImg || (img ? img.getAttribute('src') : ''),
        location: btn.dataset.petLocation || '',
        breed: btn.dataset.petBreed || (breedP ? breedP.textContent.trim() : ''),
        age: btn.dataset.petAge || '',
        gender: btn.dataset.petGender || '',
        size: btn.dataset.petSize || '',
        color: btn.dataset.petColor || '',
        status: btn.dataset.petStatus || 'available'
      });
      refreshWishlistUI();
    });
  });
  refreshWishlistUI();
  if (window.AdoptlyFavorites) {
    window.AdoptlyFavorites.onChange(refreshWishlistUI);
  }
});
</script>
<!-- END: GlobalFooter -->
</body>
</html>
