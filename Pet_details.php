<?php
declare(strict_types=1);

if (!defined('ADOPTLY_PET_DATA_ONLY')) {
    define('ADOPTLY_PET_DATA_ONLY', true);
}
require __DIR__ . '/php/Browse_page.php';

$requestedName = trim((string)($_GET['pet'] ?? ''));
$pet = null;
foreach ($morePets as $candidate) {
    if ($requestedName !== '' && strcasecmp($candidate['name'], $requestedName) === 0) {
        $pet = $candidate;
        break;
    }
}

$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$resolvePetImage = static function (array $record): string {
    $relativePath = str_replace('\\', '/', ltrim((string)($record['img'] ?? ''), '/'));
    $pathParts = explode('/', $relativePath);
    if ($relativePath === '' || in_array('..', $pathParts, true)) {
        return '';
    }

    $imageFile = __DIR__ . DIRECTORY_SEPARATOR . 'photos' . DIRECTORY_SEPARATOR
        . implode(DIRECTORY_SEPARATOR, $pathParts);
    if (!is_file($imageFile)) {
        return '';
    }

    return 'photos/' . implode('/', array_map('rawurlencode', $pathParts));
};
$petName = is_array($pet) ? (string)$pet['name'] : '';
$petType = is_array($pet) ? (string)$pet['type'] : '';
$petImage = is_array($pet) ? $resolvePetImage($pet) : '';

$recommendations = [];
if (is_array($pet)) {
    $similarPets = [];
    foreach ($morePets as $index => $candidate) {
        if (strcasecmp((string)$candidate['name'], $petName) === 0
            || strcasecmp((string)$candidate['type'], $petType) !== 0) {
            continue;
        }

        $similarity = 0;
        $similarity += strcasecmp((string)$candidate['breed'], (string)$pet['breed']) === 0 ? 4 : 0;
        $similarity += strcasecmp((string)$candidate['age'], (string)$pet['age']) === 0 ? 2 : 0;
        $similarity += strcasecmp((string)$candidate['location'], (string)$pet['location']) === 0 ? 1 : 0;
        $similarPets[] = ['pet' => $candidate, 'score' => $similarity, 'index' => $index];
    }

    usort(
        $similarPets,
        static fn(array $left, array $right): int =>
            ($right['score'] <=> $left['score']) ?: ($left['index'] <=> $right['index'])
    );
    $recommendations = array_map(
        static fn(array $match): array => $match['pet'],
        array_slice($similarPets, 0, 4)
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $petName !== '' ? 'Adoptly - ' . $escape($petName) : 'Pet not found - Adoptly' ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
  <script>
    tailwind.config = { theme: { extend: {
      fontFamily: { sans: ['Poppins', 'sans-serif'] },
      colors: { brand: { primary: '#d35f4f', hover: '#be4e3f', subtle: '#faebe8' } }
    } } };
  </script>
  <style>
    body { font-family: Poppins, sans-serif; background: #fdfaf8; color: #333; }
  </style>
</head>
<body class="min-h-screen flex flex-col antialiased">
  <div id="navbar-placeholder"></div>

  <main class="max-w-7xl mx-auto w-full flex-grow px-4 sm:px-6 py-8">
    <?php if (!is_array($pet)): ?>
      <section class="mx-auto max-w-xl rounded-2xl border border-gray-200 bg-white p-8 text-center shadow-sm">
        <h1 class="text-2xl font-bold text-gray-900">Pet not found</h1>
        <p class="mt-3 text-sm text-gray-600">Choose a pet from the current Browse Pets listings to see its profile.</p>
        <a class="mt-6 inline-flex rounded-full bg-brand-primary px-6 py-3 text-sm font-semibold text-white hover:bg-brand-hover" href="Html/Browse_page.html">Browse available pets</a>
      </section>
    <?php else: ?>
      <nav aria-label="Breadcrumb" class="mb-6 flex items-center gap-2 text-xs font-medium text-gray-500">
        <a class="hover:text-brand-primary" href="Html/index.html">Home</a>
        <span aria-hidden="true">&gt;</span>
        <a class="hover:text-brand-primary" href="Html/Browse_page.html">Browse Pets</a>
        <span aria-hidden="true">&gt;</span>
        <span><?= $escape($petType) ?></span>
        <span aria-hidden="true">&gt;</span>
        <span aria-current="page" class="font-semibold text-brand-primary"><?= $escape($petName) ?></span>
      </nav>

      <div class="grid grid-cols-1 items-start gap-8 lg:grid-cols-12">
        <section class="space-y-6 lg:col-span-8">
          <div class="relative aspect-[16/10] overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm sm:aspect-[16/9]">
            <?php if ($petImage !== ''): ?>
              <img class="h-full w-full object-cover" src="<?= $escape($petImage) ?>" alt="<?= $escape($petName) ?>" loading="lazy" decoding="async">
            <?php else: ?>
              <div class="flex h-full flex-col items-center justify-center gap-3 bg-[#f3f4f6] text-gray-400">
                <span class="text-6xl" aria-hidden="true">🐾</span>
                <span class="text-sm">Photo unavailable</span>
              </div>
            <?php endif; ?>
            <span class="absolute bottom-4 left-4 rounded-full bg-black/60 px-4 py-2 text-sm font-semibold text-white"><?= $escape($petName) ?></span>
          </div>

          <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm" aria-labelledby="about-pet">
            <p class="text-xs font-bold uppercase tracking-widest text-brand-primary"><?= $escape($petType) ?> profile</p>
            <h2 id="about-pet" class="mt-2 text-2xl font-bold text-gray-900">More about <?= $escape($petName) ?></h2>
            <p class="mt-3 text-sm leading-7 text-gray-600">
              <?= $escape($petName) ?> is a <?= $escape(strtolower((string)$pet['age'])) ?> <?= $escape(strtolower((string)$pet['breed'])) ?> listed for adoption in <?= $escape((string)$pet['location']) ?>. Contact the shelter to learn more about <?= $escape($petName) ?>'s personality, health, and adoption requirements.
            </p>
          </section>
        </section>

        <aside class="space-y-5 lg:col-span-4">
          <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <span class="inline-block rounded bg-emerald-600 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider text-white">Available</span>
            <h1 class="mt-3 text-3xl font-extrabold text-gray-900"><?= $escape($petName) ?></h1>
            <p class="mt-2 flex items-center gap-2 text-sm text-gray-600">
              <span aria-hidden="true">📍</span><?= $escape((string)$pet['location']) ?>
            </p>
            <dl class="mt-6 space-y-4 border-t border-gray-100 pt-5 text-sm">
              <div class="flex justify-between gap-4">
                <dt class="text-gray-500">Type</dt><dd class="text-right font-semibold text-gray-800"><?= $escape($petType) ?></dd>
              </div>
              <div class="flex justify-between gap-4">
                <dt class="text-gray-500">Breed</dt><dd class="text-right font-semibold text-gray-800"><?= $escape((string)$pet['breed']) ?></dd>
              </div>
              <div class="flex justify-between gap-4">
                <dt class="text-gray-500">Age</dt><dd class="text-right font-semibold text-gray-800"><?= $escape((string)$pet['age']) ?></dd>
              </div>
              <div class="flex justify-between gap-4">
                <dt class="text-gray-500">Gender</dt><dd class="text-right font-semibold text-gray-800"><?= $escape((string)$pet['gender']) ?></dd>
              </div>
            </dl>
            <a class="mt-6 flex w-full justify-center rounded-xl bg-brand-primary px-5 py-3 text-sm font-bold text-white shadow transition-colors hover:bg-brand-hover" href="Html/Adoption_process.html">Start adoption process</a>
          </section>

          <a class="block rounded-2xl border border-gray-200 bg-white p-5 text-center text-sm font-semibold text-brand-primary shadow-sm hover:bg-brand-subtle" href="Html/Browse_page.html">← Back to all pets</a>
        </aside>
      </div>

      <?php if ($recommendations !== []): ?>
        <section class="mt-12" aria-labelledby="similar-pets">
          <h2 id="similar-pets" class="mb-5 text-xl font-bold text-gray-900">You may also like</h2>
          <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
            <?php foreach ($recommendations as $recommended):
                $recommendedImage = $resolvePetImage($recommended);
            ?>
              <article class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                <a class="block" href="Pet_details.php?pet=<?= rawurlencode((string)$recommended['name']) ?>">
                  <div class="h-44 bg-[#f3f4f6]">
                    <?php if ($recommendedImage !== ''): ?>
                      <img class="h-full w-full object-cover" src="<?= $escape($recommendedImage) ?>" alt="<?= $escape((string)$recommended['name']) ?>" loading="lazy" decoding="async">
                    <?php else: ?>
                      <div class="flex h-full items-center justify-center text-4xl text-gray-400" aria-label="Photo unavailable">🐾</div>
                    <?php endif; ?>
                  </div>
                  <div class="space-y-1 p-4">
                    <h3 class="font-bold text-gray-900"><?= $escape((string)$recommended['name']) ?></h3>
                    <p class="text-xs text-gray-500"><?= $escape((string)$recommended['breed']) ?> · <?= $escape((string)$recommended['age']) ?></p>
                    <p class="text-xs text-gray-500"><?= $escape((string)$recommended['location']) ?></p>
                    <span class="mt-2 inline-block text-xs font-semibold text-brand-primary">More about <?= $escape((string)$recommended['name']) ?> →</span>
                  </div>
                </a>
              </article>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>
    <?php endif; ?>
  </main>

  <div id="footer-placeholder"></div>
  <script src="Js/Components.js"></script>
</body>
</html>
