<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!defined('ADOPTLY_PET_DATA_ONLY')) {
    define('ADOPTLY_PET_DATA_ONLY', true);
}
require __DIR__ . '/php/Browse_page.php';
require_once __DIR__ . '/adoption_flow.php';
require_once __DIR__ . '/database/db.php';

// Restore user application and milestone state from database if logged in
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

// Current adoption milestone state
$flow = get_adoption_milestone_state();
$isSubmitted = $flow['is_submitted'];
$milestoneStage = $flow['stage'];
$adminDecision = $flow['decision'];

// Get user profile details for navbar initials
$adopter = $_SESSION['adopter_profile_draft'] ?? ($_SESSION['adopter_profile'] ?? []);
$firstName = trim((string)($adopter['first_name'] ?? ''));
$lastName = trim((string)($adopter['last_name'] ?? ''));
$userName = trim((string)($_SESSION['full_name'] ?? ''));
if ($userName === '' && ($firstName !== '' || $lastName !== '')) {
    $userName = trim($firstName . ' ' . $lastName);
}
if ($userName === '') {
    $userName = trim((string)($_SESSION['adoptly']['answers']['full_name'] ?? ''));
}
if ($userName === '') {
    $userName = trim((string)($_SESSION['loggedInUser'] ?? 'New Adopter'));
}
$userInitials = compute_user_initials($firstName, $lastName, $userName);

// Resolve requested pet from unified Browse + DB catalog (drafts visible only to logged-in admins)
$mergedCatalogPets = function_exists('browse_get_merged_pets_catalog')
    ? browse_get_merged_pets_catalog([
        'include_drafts' => !empty($_SESSION['admin_logged_in']),
        'resolve_paths' => false,
    ])
    : ($morePets ?? []);

$requestedName = trim((string)($_GET['pet'] ?? ''));
$pet = null;
if ($requestedName !== '') {
    foreach ($mergedCatalogPets as $candidate) {
        if (strcasecmp((string)($candidate['name'] ?? ''), $requestedName) === 0) {
            $pet = $candidate;
            break;
        }
    }
}
// Default to first available pet if no specific pet query is given
if ($pet === null && $requestedName === '' && !empty($mergedCatalogPets)) {
    foreach ($mergedCatalogPets as $candidate) {
        $candStatus = strtolower(trim((string)($candidate['status'] ?? 'available')));
        if (!in_array($candStatus, ['adopted', 'draft'], true)) {
            $pet = $candidate;
            break;
        }
    }
    if ($pet === null) {
        $pet = $mergedCatalogPets[0];
    }
}
$petStatus = is_array($pet) ? (strtolower(trim((string)($pet['status'] ?? 'available'))) ?: 'available') : 'available';
$isPetAdopted = ($petStatus === 'adopted');
$isPetDraft = ($petStatus === 'draft');
$isPetPending = ($petStatus === 'pending');

$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$resolvePetImage = static function (array $record): string {
    if (function_exists('browse_normalize_asset_path')) {
        return browse_normalize_asset_path(
            (string)($record['img'] ?? ''),
            (string)($record['name'] ?? ''),
            (string)($record['breed'] ?? ''),
            (string)($record['type'] ?? ''),
            ''
        );
    }
    $rawImg = (string)($record['img'] ?? '');
    $relativePath = str_replace('\\', '/', ltrim($rawImg, '/'));
    $relativePath = preg_replace('/^(?:\.\.\/)*photos\//', '', $relativePath);
    $pathParts = explode('/', $relativePath);

    if ($relativePath !== '' && !in_array('..', $pathParts, true)) {
        $imageFile = __DIR__ . DIRECTORY_SEPARATOR . 'photos' . DIRECTORY_SEPARATOR
            . implode(DIRECTORY_SEPARATOR, $pathParts);
        if (is_file($imageFile)) {
            return 'photos/' . implode('/', array_map('rawurlencode', $pathParts));
        }
    }

    $name = (string)($record['name'] ?? '');
    if ($name !== '' && function_exists('db_resolve_pet_photo')) {
        $resolved = db_resolve_pet_photo($name, false);
        if ($resolved !== '') {
            return $resolved;
        }
    }

    return 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg';
};

$petName = is_array($pet) ? (string)$pet['name'] : '';
$petType = is_array($pet) ? (string)$pet['type'] : '';
$petBreed = is_array($pet) ? (string)$pet['breed'] : '';
$petAge = is_array($pet) ? (string)$pet['age'] : '';
$petLifeStage = is_array($pet) ? (string)($pet['lifeStage'] ?? '') : '';
$petSize = is_array($pet) ? ucfirst(strtolower(trim((string)($pet['size'] ?? '')))) : '';
$petColor = is_array($pet) ? ucfirst(strtolower(trim((string)($pet['color'] ?? '')))) : '';
$petGender = is_array($pet) ? (string)$pet['gender'] : 'Female';
$petLocation = is_array($pet) ? (string)$pet['location'] : 'Quezon City, Metro Manila';
$petImage = is_array($pet) ? $resolvePetImage($pet) : '';

// Check whether current user has submitted an application for this specific pet
$userDbApp = ($loggedInUser !== '') ? db_get_user_application($loggedInUser) : null;
$sessionTargetPet = trim((string)($_SESSION['adoptly']['answers']['target_pet'] ?? ($_SESSION['target_pet'] ?? '')));

$hasAppliedForThisPet = false;
$existingApplicationUrl = 'Dashboard_applicationReview.php';
if ($isSubmitted) {
    if ($userDbApp && !empty($userDbApp['pet_name'])) {
        $hasAppliedForThisPet = (strcasecmp((string)$userDbApp['pet_name'], $petName) === 0);
    } elseif ($sessionTargetPet !== '') {
        $hasAppliedForThisPet = (strcasecmp($sessionTargetPet, $petName) === 0);
    } else {
        // Fallback: If user submitted an application but target pet wasn't strictly filtered, treat as applied
        $hasAppliedForThisPet = true;
    }
    if ($hasAppliedForThisPet) {
        $appRefParam = !empty($userDbApp['reference_id']) ? ('?app=' . rawurlencode((string)$userDbApp['reference_id'])) : '';
        $mappedApp = $userDbApp ? db_map_application_to_user_milestone($userDbApp) : ['stage' => $milestoneStage, 'decision' => ($milestoneDecision ?? 'pending')];
        $mStage = (int)($mappedApp['stage'] ?? 1);
        $mDecision = (string)($mappedApp['decision'] ?? 'pending');
        if ($mDecision === 'rejected') {
            $existingApplicationUrl = 'Dashboard_Rejected.php' . $appRefParam;
        } elseif ($mStage >= 3) {
            $existingApplicationUrl = 'Dashboard_successfulApplication.php' . $appRefParam;
        } elseif ($mStage === 2) {
            $existingApplicationUrl = 'Dashboard_MeetAndGreet.php' . $appRefParam;
        } else {
            $existingApplicationUrl = 'Dashboard_applicationReview.php' . $appRefParam;
        }
    }
}

// Generate rich, tailored profile details for any pet
if (!function_exists('get_detailed_pet_profile')) {
function get_detailed_pet_profile(array $pet): array {
    $name = (string)($pet['name'] ?? 'Pet');
    $type = (string)($pet['type'] ?? 'Dog');
    $breed = (string)($pet['breed'] ?? 'Mixed Breed');
    $age = (string)($pet['age'] ?? 'Adult');
    $gender = (string)($pet['gender'] ?? 'Female');
    $location = (string)($pet['location'] ?? 'Quezon City, Metro Manila');
    $lowerType = strtolower($type);

    $curated = [
        'Bella' => [
            'quote' => "Friendly, curious, and always ready for a cuddle. Bella is a gentle soul searching for a sunbeam to nap in and a family to love.",
            'coat' => 'Short Coat',
            'house_trained' => 'Yes (Litterbox certified)',
            'size' => 'Medium (4 kg)',
            'spayed' => 'Yes (Surgical record verified)',
            'microchipped' => 'Yes (RFID scan confirmed)',
            'vaccinated' => 'Up to date (Fully Core)',
            'health_status' => 'Excellent - Cleared for immediate rehoming',
            'traits' => ['Playful', 'Affectionate', 'Curious', 'Gentle', 'Calm', 'Social'],
            'bio' => [
                "Bella is a ray of sunshine in cat form. She arrived at our rescue a few months ago after her previous owner had to relocate abroad, and she hasn't stopped stealing hearts since. She is a true social butterfly who loves to be in the same room as her humans, supervising daily chores or snoozing quietly on a sunny rug nearby.",
                "Her morning routine consists of gentle head-butts and soft purrs to remind you that it's breakfast time, followed by an enthusiastic play session with her favorite feather wand. She is surprisingly athletic yet balanced with a calm demeanor, loving to survey her kingdom before settling into a warm lap.",
                "What makes Bella truly special is her intuitive nature. She seems to know when someone is having a rough day and will quietly sit beside them, offering her comforting presence without being demanding. She is house-trained, well-behaved, and completely ready to find her forever home."
            ],
            'compat' => [
                'apartment' => ['label' => 'Apartment', 'status' => '✓ Perfect', 'color' => 'text-emerald-600'],
                'children' => ['label' => 'Children', 'status' => '✓ Great', 'color' => 'text-emerald-600'],
                'dogs' => ['label' => 'Other Dogs', 'status' => 'ⓘ Calm Dogs OK', 'color' => 'text-emerald-600'],
                'cats' => ['label' => 'Other Cats', 'status' => '✓ Friendly', 'color' => 'text-emerald-600'],
                'first_timer' => ['label' => 'First-Timer', 'status' => '✓ Ideal', 'color' => 'text-emerald-600'],
                'energy' => ['label' => 'Energy Level', 'status' => '🔄 Moderate', 'color' => 'text-gray-700'],
            ]
        ],
        'Marley' => [
            'quote' => "Playful, charming, and wonderfully loyal. Marley is an affectionate companion who loves cuddles, short walks, and being right by your side.",
            'coat' => 'Short Smooth Coat',
            'house_trained' => 'Yes (House Trained)',
            'size' => 'Small (8 kg)',
            'spayed' => 'Yes',
            'microchipped' => 'Yes',
            'vaccinated' => 'Up to date',
            'health_status' => 'Excellent',
            'traits' => ['Affectionate', 'Playful', 'Loyal', 'Friendly', 'Gentle', 'Smart'],
            'bio' => [
                "Marley is a joyful and charming French Bulldog mix with big expressive eyes and an irresistible personality. He came into our rescue program and quickly stole the hearts of all our shelter staff.",
                "He adores short walks in the neighborhood, chewing on his favorite squeaky toys, and curling up right beside you on the sofa. He is quiet, well-behaved indoors, and loves meeting new friendly people.",
                "Marley gets along well with respectful humans and other calm dogs. He is patient, healthy, up to date on all vaccinations, and eager to find his forever family."
            ],
            'compat' => [
                'apartment' => ['label' => 'Apartment', 'status' => '✓ Perfect', 'color' => 'text-emerald-600'],
                'children' => ['label' => 'Children', 'status' => '✓ Great', 'color' => 'text-emerald-600'],
                'dogs' => ['label' => 'Other Dogs', 'status' => '✓ Friendly', 'color' => 'text-emerald-600'],
                'cats' => ['label' => 'Other Cats', 'status' => 'ⓘ Calm Cats OK', 'color' => 'text-emerald-600'],
                'first_timer' => ['label' => 'First-Timer', 'status' => '✓ Ideal', 'color' => 'text-emerald-600'],
                'energy' => ['label' => 'Energy Level', 'status' => '🔄 Moderate', 'color' => 'text-gray-700'],
            ]
        ],
        'Bobs' => [
            'quote' => "Gentle, inquisitive, and delightfully soft. Bobs enjoys peaceful indoor playtime, nibbling fresh timothy hay, and relaxing in cozy corners.",
            'coat' => 'Californian Mix Coat',
            'house_trained' => 'Yes (Litter Box Trained)',
            'size' => 'Large',
            'spayed' => 'Yes',
            'microchipped' => 'Yes',
            'vaccinated' => 'Up to date',
            'health_status' => 'Excellent',
            'traits' => ['Gentle', 'Calm', 'Curious', 'Quiet', 'Clean', 'Loving'],
            'bio' => [
                "Bobs is a handsome, calm rabbit looking for an indoor home where he can safely hop around and explore. He was rescued as part of a gentle rescue intake and has flourished under foster care.",
                "His daily schedule includes grazing on fresh green hay, enjoying crunchy leafy vegetables, and doing occasional happy 'binkies' when he receives his favorite treats. He is gentle to handle and enjoys gentle forehead strokes.",
                "Bobs is completely litter-box trained and thrives in a quiet, loving household. He makes a wonderful, peaceful companion for apartment living or a relaxed family environment."
            ],
            'compat' => [
                'apartment' => ['label' => 'Apartment', 'status' => '✓ Perfect', 'color' => 'text-emerald-600'],
                'children' => ['label' => 'Children', 'status' => '✓ Gentle with older kids', 'color' => 'text-emerald-600'],
                'dogs' => ['label' => 'Other Dogs', 'status' => 'ⓘ Supervised / Separate', 'color' => 'text-amber-700'],
                'cats' => ['label' => 'Other Cats', 'status' => 'ⓘ Supervised / Separate', 'color' => 'text-amber-700'],
                'first_timer' => ['label' => 'First-Timer', 'status' => '✓ Ideal', 'color' => 'text-emerald-600'],
                'energy' => ['label' => 'Energy Level', 'status' => '🛋️ Calm', 'color' => 'text-gray-700'],
            ]
        ],
        'Latte' => [
            'quote' => "Vibrant, cheerful, and full of musical whistle tunes. Latte loves perched companionship, learning new sounds, and spreading cheerful melodies.",
            'coat' => 'Healthy Plumage',
            'house_trained' => 'Yes (Perch Trained)',
            'size' => 'Compact (90 grams)',
            'spayed' => 'N/A (Avian)',
            'microchipped' => 'Leg Band Registered',
            'vaccinated' => 'Avian Health Cleared',
            'health_status' => 'Excellent',
            'traits' => ['Melodic', 'Social', 'Curious', 'Smart', 'Affectionate', 'Alert'],
            'bio' => [
                "Latte is an intelligent and delightful Cockatiel with an expressive crest and a friendly personality. He loves whistling cheery tunes in the morning and stepping up onto your finger for treats.",
                "He thrives when given out-of-cage supervised time to explore gym perches, interact with foraging puzzles, and observe daily household activities. He is social and enjoys being in the main living space.",
                "Latte has been well cared for, receives a balanced diet of seeds, pellets, and fresh greens, and will bring endless charm and music into your home."
            ],
            'compat' => [
                'apartment' => ['label' => 'Apartment', 'status' => '✓ Perfect', 'color' => 'text-emerald-600'],
                'children' => ['label' => 'Children', 'status' => '✓ Great', 'color' => 'text-emerald-600'],
                'dogs' => ['label' => 'Other Dogs', 'status' => 'ⓘ Secure Enclosure', 'color' => 'text-amber-700'],
                'cats' => ['label' => 'Other Cats', 'status' => 'ⓘ Secure Enclosure', 'color' => 'text-amber-700'],
                'first_timer' => ['label' => 'First-Timer', 'status' => '✓ Ideal', 'color' => 'text-emerald-600'],
                'energy' => ['label' => 'Energy Level', 'status' => '🔄 Bright & Cheerful', 'color' => 'text-gray-700'],
            ]
        ]
    ];

    $curatedGenderDefaults = [
        'Bella' => 'Female',
        'Marley' => 'Male',
        'Bobs' => 'Male',
        'Latte' => 'Male',
    ];
    if (isset($curated[$name])) {
        $entry = $curated[$name];
        $expectedGender = $curatedGenderDefaults[$name] ?? 'Female';
        if (strcasecmp($gender, $expectedGender) !== 0 && !empty($entry['bio']) && is_array($entry['bio'])) {
            $toMale = (strcasecmp($gender, 'Male') === 0);
            $entry['bio'] = array_map(static function (string $para) use ($toMale): string {
                if ($toMale) {
                    return preg_replace(
                        ['/\bShe\b/', '/\bshe\b/', '/\bHer\b/', '/\bher\b/'],
                        ['He', 'he', 'His', 'his'],
                        $para
                    ) ?? $para;
                }
                return preg_replace(
                    ['/\bHe\b/', '/\bhe\b/', '/\bHis\b/', '/\bhis\b/', '/\bhandsome\b/'],
                    ['She', 'she', 'Her', 'her', 'lovely'],
                    $para
                ) ?? $para;
            }, $entry['bio']);
        }
        return $entry;
    }

    // Dynamic generation by species
    if ($lowerType === 'cat') {
        return [
            'quote' => "Affectionate, observant, and full of grace. $name is looking for a warm sunny lap and a peaceful home to thrive in.",
            'coat' => str_contains(strtolower($breed), 'long') ? 'Long' : 'Short',
            'house_trained' => 'Yes (Litter Trained)',
            'size' => 'Medium (3.5-4.5 kg)',
            'spayed' => 'Yes',
            'microchipped' => 'Yes',
            'vaccinated' => 'Up to date',
            'health_status' => 'Excellent',
            'traits' => ['Affectionate', 'Curious', 'Gentle', 'Playful', 'Calm', 'Sweet'],
            'bio' => [
                "$name is a gentle, sweet feline looking for a cozy environment filled with love and warmth. They arrived in our rescue program with a friendly personality and quickly adapted to foster care.",
                "Daily habits include morning stretches by the window, interactive play sessions with string and ball toys, and settling down near humans for afternoon purrs.",
                "$name is litter-trained, fully vaccinated, and ready to become a devoted lifelong family member."
            ],
            'compat' => [
                'apartment' => ['label' => 'Apartment', 'status' => '✓ Perfect', 'color' => 'text-emerald-600'],
                'children' => ['label' => 'Children', 'status' => '✓ Great', 'color' => 'text-emerald-600'],
                'dogs' => ['label' => 'Other Dogs', 'status' => 'ⓘ Selective', 'color' => 'text-amber-700'],
                'cats' => ['label' => 'Other Cats', 'status' => '✓ Friendly', 'color' => 'text-emerald-600'],
                'first_timer' => ['label' => 'First-Timer', 'status' => '✓ Ideal', 'color' => 'text-emerald-600'],
                'energy' => ['label' => 'Energy Level', 'status' => '🔄 Moderate', 'color' => 'text-gray-700'],
            ]
        ];
    } elseif ($lowerType === 'rabbit') {
        return [
            'quote' => "Gentle, inquisitive, and sweet-natured. $name loves crunchy greens, cozy corners, and gentle strokes.",
            'coat' => 'Soft Fur',
            'house_trained' => 'Yes (Litter Box Trained)',
            'size' => 'Small (1.5-2.5 kg)',
            'spayed' => 'Yes',
            'microchipped' => 'Yes',
            'vaccinated' => 'Up to date',
            'health_status' => 'Excellent',
            'traits' => ['Gentle', 'Quiet', 'Curious', 'Affectionate', 'Calm', 'Sweet'],
            'bio' => [
                "$name is a calm and delightful rabbit looking for a safe indoor home where they can hop and explore under supervision.",
                "Their favorite activities include munching fresh timothy hay, exploring cardboard hideaways, and enjoying gentle head scratches from caring handlers.",
                "$name is well-mannered, litter-trained, and will bring a tranquil, loving presence into any home."
            ],
            'compat' => [
                'apartment' => ['label' => 'Apartment', 'status' => '✓ Perfect', 'color' => 'text-emerald-600'],
                'children' => ['label' => 'Children', 'status' => '✓ Gentle with older kids', 'color' => 'text-emerald-600'],
                'dogs' => ['label' => 'Other Dogs', 'status' => 'ⓘ Supervised / Separate', 'color' => 'text-amber-700'],
                'cats' => ['label' => 'Other Cats', 'status' => 'ⓘ Supervised / Separate', 'color' => 'text-amber-700'],
                'first_timer' => ['label' => 'First-Timer', 'status' => '✓ Ideal', 'color' => 'text-emerald-600'],
                'energy' => ['label' => 'Energy Level', 'status' => '🛋️ Calm', 'color' => 'text-gray-700'],
            ]
        ];
    } elseif ($lowerType === 'bird') {
        return [
            'quote' => "Cheerful, social, and melodic. $name loves whistling tunes and keeping you company throughout the day.",
            'coat' => 'Healthy Plumage',
            'house_trained' => 'Yes (Perch Trained)',
            'size' => 'Compact (100-250g)',
            'spayed' => 'N/A (Avian)',
            'microchipped' => 'Leg Band Registered',
            'vaccinated' => 'Avian Vet Checked',
            'health_status' => 'Excellent',
            'traits' => ['Melodic', 'Social', 'Curious', 'Smart', 'Affectionate', 'Alert'],
            'bio' => [
                "$name is an active, curious avian friend with an expressive personality and a cheerful voice.",
                "They enjoy out-of-cage supervised flight time, perching nearby while you work, and exploring foraging toys and seeds.",
                "$name has been thoroughly health-checked by avian specialists and is ready to brighten up your household."
            ],
            'compat' => [
                'apartment' => ['label' => 'Apartment', 'status' => '✓ Perfect', 'color' => 'text-emerald-600'],
                'children' => ['label' => 'Children', 'status' => '✓ Great', 'color' => 'text-emerald-600'],
                'dogs' => ['label' => 'Other Dogs', 'status' => 'ⓘ Secure Enclosure', 'color' => 'text-amber-700'],
                'cats' => ['label' => 'Other Cats', 'status' => 'ⓘ Secure Enclosure', 'color' => 'text-amber-700'],
                'first_timer' => ['label' => 'First-Timer', 'status' => '✓ Ideal', 'color' => 'text-emerald-600'],
                'energy' => ['label' => 'Energy Level', 'status' => '🔄 Bright & Active', 'color' => 'text-gray-700'],
            ]
        ];
    } elseif ($lowerType === 'hamster') {
        return [
            'quote' => "Gentle, active, and endlessly adorable. $name loves running on wheels, foraging for seeds, and burrowing in soft bedding.",
            'coat' => 'Dense Soft Fur',
            'house_trained' => 'Yes (Cage & Bedding Trained)',
            'size' => 'Small Pocket Companion',
            'spayed' => 'N/A (Small Mammal)',
            'microchipped' => 'Shelter ID Tagged',
            'vaccinated' => 'Small Mammal Vet Cleared',
            'health_status' => 'Excellent - Healthy & Active',
            'traits' => ['Curious', 'Active', 'Gentle', 'Quiet', 'Playful', 'Adorable'],
            'bio' => [
                "$name is an alert, sweet-natured hamster looking for a caring guardian who appreciates small pocket companions.",
                "Their favorite activities include nighttime wheel running, storing sunflower seeds in their cheek pouches, and crafting cozy nests.",
                "$name has been thoroughly health-checked by veterinary staff and is ready to bring joy and gentle curiosity to your home."
            ],
            'compat' => [
                'apartment' => ['label' => 'Apartment', 'status' => '✓ Perfect', 'color' => 'text-emerald-600'],
                'children' => ['label' => 'Children', 'status' => '✓ With Supervision', 'color' => 'text-emerald-600'],
                'dogs' => ['label' => 'Other Dogs', 'status' => 'ⓘ Secure Habitat', 'color' => 'text-amber-700'],
                'cats' => ['label' => 'Other Cats', 'status' => 'ⓘ Secure Habitat', 'color' => 'text-amber-700'],
                'first_timer' => ['label' => 'First-Timer', 'status' => '✓ Ideal', 'color' => 'text-emerald-600'],
                'energy' => ['label' => 'Energy Level', 'status' => '🌙 Evening Active', 'color' => 'text-gray-700'],
            ]
        ];
    } else {
        // Dog profile
        return [
            'quote' => "Loyal, playful, and bursting with affection. $name is eager to find a forever home filled with companionship and adventures.",
            'coat' => 'Medium Coat',
            'house_trained' => 'Yes',
            'size' => 'Medium (13-18 kg)',
            'spayed' => 'Yes',
            'microchipped' => 'Yes',
            'vaccinated' => 'Up to date',
            'health_status' => 'Excellent',
            'traits' => ['Loyal', 'Playful', 'Friendly', 'Affectionate', 'Smart', 'Eager'],
            'bio' => [
                "$name is a wonderful canine companion with a loving heart and an enthusiastic disposition toward everyone they meet.",
                "Daily routines include brisk walks around the neighborhood, fetching favorite ball toys, and settling down beside their family in the evenings.",
                "$name is house-trained, responds well to positive training, and is eager to become a devoted family member."
            ],
            'compat' => [
                'apartment' => ['label' => 'Apartment', 'status' => '✓ Great with daily walks', 'color' => 'text-emerald-600'],
                'children' => ['label' => 'Children', 'status' => '✓ Great', 'color' => 'text-emerald-600'],
                'dogs' => ['label' => 'Other Dogs', 'status' => '✓ Pack Friendly', 'color' => 'text-emerald-600'],
                'cats' => ['label' => 'Other Cats', 'status' => 'ⓘ Selective / Cat-tested', 'color' => 'text-amber-700'],
                'first_timer' => ['label' => 'First-Timer', 'status' => '✓ Ideal', 'color' => 'text-emerald-600'],
                'energy' => ['label' => 'Energy Level', 'status' => '⚡ Active & Fun', 'color' => 'text-gray-700'],
            ]
        ];
    }
}
}

$profile = is_array($pet) ? get_detailed_pet_profile($pet) : [];
if ($petSize !== '' && in_array($petSize, ['Small', 'Medium', 'Large'], true)) {
    $profile['size'] = $petSize;
}
if ($petLifeStage === '' && $petAge !== '') {
    $ageLower = strtolower($petAge);
    if (in_array($ageLower, ['puppy', 'kitten', 'baby', 'juvenile', 'baby / juvenile'], true)) {
        $petLifeStage = 'Baby / Juvenile';
    } elseif ($ageLower === 'young') {
        $petLifeStage = 'Young';
    } elseif ($ageLower === 'adult') {
        $petLifeStage = 'Adult';
    } elseif ($ageLower === 'senior') {
        $petLifeStage = 'Senior';
    } else {
        $petLifeStage = $petAge;
    }
}
if ($petColor === '') {
    $petColor = 'Mixed';
}

// Synchronize specifications directly with Admin pet listing dossier in database
$rawFee = is_array($pet) ? ($pet['adoption_fee'] ?? null) : null;
$petFee = ($rawFee !== null && $rawFee !== '' && function_exists('db_format_peso')) ? db_format_peso($rawFee) : '₱1,500';
$dbListing = null;
if ($petName !== '') {
    $dbListing = db_get_pet_listing($petName);
    if ($dbListing !== null) {
        if (!empty($dbListing['breed'])) {
            $petBreed = (string)$dbListing['breed'];
        }
        if (!empty($dbListing['type'])) {
            $petType = (string)$dbListing['type'];
        }
        if (!empty($dbListing['age'])) {
            $ageDisplay = (string)$dbListing['age'];
            if (!empty($dbListing['age_details'])) {
                $ageDisplay .= ' (' . trim((string)$dbListing['age_details']) . ')';
            }
            $petAge = $ageDisplay;
        }
        if (!empty($dbListing['gender'])) {
            $prevGender = $petGender;
            $petGender = (string)$dbListing['gender'];
            if (is_array($pet) && strcasecmp($prevGender, $petGender) !== 0 && empty($dbListing['bio'])) {
                $pet['gender'] = $petGender;
                $profile = get_detailed_pet_profile($pet);
            }
        }
        if (!empty($dbListing['location'])) {
            $petLocation = (string)$dbListing['location'];
        }
        if (!empty($dbListing['coat'])) {
            $profile['coat'] = (string)$dbListing['coat'];
        }
        if (!empty($dbListing['color'])) {
            $petColor = ucfirst(strtolower(trim((string)$dbListing['color'])));
        }
        if (!empty($dbListing['size'])) {
            $dbSizeVal = trim((string)$dbListing['size']);
            $profile['size'] = in_array(strtolower($dbSizeVal), ['small', 'medium', 'large'], true)
                ? ucfirst(strtolower($dbSizeVal))
                : $dbSizeVal;
        }
        if (!empty($dbListing['house_trained'])) {
            $profile['house_trained'] = (string)$dbListing['house_trained'];
        }
        if (!empty($dbListing['spayed'])) {
            $profile['spayed'] = (string)$dbListing['spayed'];
        }
        if (!empty($dbListing['microchipped'])) {
            $profile['microchipped'] = (string)$dbListing['microchipped'];
        }
        if (!empty($dbListing['microchip_id'])) {
            $profile['microchip_id'] = (string)$dbListing['microchip_id'];
        }
        if (!empty($dbListing['vaccinated'])) {
            $profile['vaccinated'] = (string)$dbListing['vaccinated'];
        }
        if (!empty($dbListing['health_status'])) {
            $profile['health_status'] = (string)$dbListing['health_status'];
        }
        if (!empty($dbListing['tagline'])) {
            $profile['quote'] = (string)$dbListing['tagline'];
        }
        if (!empty($dbListing['bio'])) {
            $bioBlocks = array_filter(array_map('trim', explode("\n\n", str_replace("\r", "", (string)$dbListing['bio']))));
            if (!empty($bioBlocks)) {
                $profile['bio'] = array_values($bioBlocks);
            }
        }
        if (!empty($dbListing['traits'])) {
            $traitsList = array_filter(array_map('trim', explode(',', (string)$dbListing['traits'])));
            if (!empty($traitsList)) {
                $profile['traits'] = array_values($traitsList);
            }
        }
        if (isset($dbListing['trust_badges']) && $dbListing['trust_badges'] !== null && $dbListing['trust_badges'] !== '') {
            $rawBadges = $dbListing['trust_badges'];
            $decodedBadges = is_array($rawBadges) ? $rawBadges : json_decode((string)$rawBadges, true);
            if (is_array($decodedBadges)) {
                $profile['trust_badges'] = $decodedBadges;
            }
        }
        if (!empty($dbListing['fee'])) {
            $dbFeeRaw = trim((string)$dbListing['fee']);
            $petFee = function_exists('db_format_peso')
                ? db_format_peso($dbFeeRaw)
                : (str_starts_with($dbFeeRaw, '₱') ? $dbFeeRaw : '₱' . ltrim($dbFeeRaw, '$'));
        }
        if (!empty($dbListing['photo']) && is_file(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dbListing['photo']))) {
            $petImage = $dbListing['photo'];
        }
    }
}

$encodeAssetUrl = static function (string $path): string {
    $trimmed = trim(str_replace('\\', '/', $path));
    if ($trimmed === '' || preg_match('/^(?:https?:|data:)/i', $trimmed)) {
        return $trimmed;
    }
    $clean = preg_replace('/^(?:\.\.\/)+/', '', ltrim($trimmed, '/'));
    $segments = array_values(array_filter(explode('/', $clean), static fn(string $seg): bool => $seg !== '' && $seg !== '..'));
    return implode('/', array_map(static fn(string $seg): string => rawurlencode(rawurldecode($seg)), $segments));
};

// Gather 4 gallery images using unified database & folder resolver
$galleryImages = array_map($encodeAssetUrl, db_get_pet_gallery_photos($petName, $dbListing));
$petImage = $encodeAssetUrl($petImage);
if (empty($galleryImages) && $petImage !== '') {
    $galleryImages[] = $petImage;
}

// Keep main hero photo synchronized with database listing or first gallery item
if (!empty($dbListing['photo']) && is_file(__DIR__ . '/' . ltrim(preg_replace('/^(?:\.\.\/)+/', '', $dbListing['photo']), '/'))) {
    $petImage = $encodeAssetUrl((string)$dbListing['photo']);
} elseif (!empty($galleryImages)) {
    $petImage = $galleryImages[0];
}

// Only include photos from this pet's dedicated folder or single profile image. Never mix photos of other pets.

// 4 Similar recommendation pets (excluding adopted and draft listings)
$recommendations = [];
if (is_array($pet)) {
    $similarPets = [];
    foreach ($mergedCatalogPets as $index => $candidate) {
        $candName = trim((string)($candidate['name'] ?? ''));
        $candStatus = strtolower(trim((string)($candidate['status'] ?? 'available')));
        if ($candName === '' || strcasecmp($candName, $petName) === 0 || in_array($candStatus, ['adopted', 'draft'], true)) {
            continue;
        }
        $similarity = 0;
        if (strcasecmp((string)($candidate['type'] ?? ''), $petType) === 0) {
            $similarity += 10;
        }
        if (strcasecmp((string)($candidate['breed'] ?? ''), (string)($pet['breed'] ?? '')) === 0) {
            $similarity += 4;
        }
        if (strcasecmp((string)($candidate['age'] ?? ''), (string)($pet['age'] ?? '')) === 0) {
            $similarity += 2;
        }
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
  <link href="assets/vendor/fonts/fonts.css" rel="stylesheet">
  <script src="assets/vendor/tailwindcss.js"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            sans: ['Poppins', 'sans-serif'],
          },
          colors: {
            brand: {
              primary: '#d35f4f',
              hover: '#be4e3f',
              subtle: '#faebe8',
              surface: '#fffaf8',
              cardbg: '#fcfbfa',
              footer: '#27292d',
              dark: '#1e2024'
            }
          }
        }
      }
    };
  </script>
  <style>
    body {
      font-family: 'Poppins', sans-serif;
      background-color: #fdfaf8;
      color: #333333;
    }
    .wireframe-box {
      background-color: #f1f3f5;
      position: relative;
      overflow: hidden;
    }
  </style>
</head>
<body class="min-h-screen flex flex-col antialiased selection:bg-brand-primary selection:text-white">

  <!-- Global Shared Navbar with dynamic User Initials -->
  <div id="navbar-placeholder" data-user-name="<?= $escape($userName) ?>" data-user-initials="<?= $escape($userInitials) ?>"></div>

  <?php if (!is_array($pet)): ?>
    <main class="max-w-7xl mx-auto w-full flex-grow px-4 sm:px-6 py-16">
      <section class="mx-auto max-w-xl rounded-2xl border border-gray-200 bg-white p-10 text-center shadow-sm">
        <div class="w-16 h-16 mx-auto rounded-full bg-brand-subtle text-brand-primary flex items-center justify-center text-3xl mb-4">🐾</div>
        <h1 class="text-2xl font-bold text-gray-900">Pet Profile Not Found</h1>
        <p class="mt-3 text-sm text-gray-600">The pet you requested could not be located in our active shelter directory. Explore our browse section to discover other wonderful animals ready for adoption.</p>
        <div class="mt-6 flex flex-wrap justify-center gap-3">
          <a class="inline-flex rounded-full bg-brand-primary px-6 py-3 text-sm font-semibold text-white hover:bg-brand-hover shadow transition" href="Html/Browse_page.html">Browse Available Pets</a>
          <a class="inline-flex rounded-full border border-gray-200 bg-white px-5 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition" href="Html/index.html">Back to Home</a>
        </div>
      </section>
    </main>
  <?php else: ?>

    <!-- Breadcrumb Navigation -->
    <nav aria-label="Breadcrumb" class="max-w-7xl mx-auto px-4 sm:px-6 py-4 w-full">
      <ol class="flex items-center space-x-2 text-xs text-gray-500 font-medium flex-wrap">
        <li><a class="hover:text-brand-primary" href="Html/index.html">Home</a></li>
        <li><span class="text-gray-400">&gt;</span></li>
        <li><a class="hover:text-brand-primary" href="Html/Browse_page.html">Browse Pets</a></li>
        <li><span class="text-gray-400">&gt;</span></li>
        <li><a class="hover:text-brand-primary" href="Html/Browse_page.html?type=<?= rawurlencode($petType) ?>"><?= $escape($petType) ?>s</a></li>
        <li><span class="text-gray-400">&gt;</span></li>
        <li aria-current="page" class="text-brand-primary font-semibold"><?= $escape($petName) ?></li>
      </ol>
    </nav>

    <!-- Main Content Container -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 pb-20 w-full flex-grow">

      <!-- TOP DETAIL GRID: Hero Gallery (Left) + Primary Adoption Action Card (Right) -->
      <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start mb-10">

        <!-- Left Column: Gallery & Extended Bio Details -->
        <section class="lg:col-span-8 space-y-6">

          <!-- Main Hero Image Box -->
          <div class="w-full aspect-[16/10] sm:aspect-[16/9] rounded-2xl border border-gray-200 shadow-sm relative overflow-hidden bg-gray-100 flex items-center justify-center">
            <?php if ($petImage !== ''): ?>
              <img id="main-pet-image" class="w-full h-full object-cover transition duration-300" src="<?= $escape($petImage) ?>" alt="<?= $escape($petName) ?>" loading="lazy" decoding="async">
            <?php else: ?>
              <div class="flex h-full flex-col items-center justify-center gap-3 text-gray-400">
                <span class="text-6xl" aria-hidden="true">🐾</span>
                <span class="text-sm font-medium">Photo of <?= $escape($petName) ?></span>
              </div>
            <?php endif; ?>

            <!-- Overlay Controls: Favorite & Share -->
            <div class="absolute top-4 right-4 flex space-x-2.5 z-20">
              <button id="btn-favorite" type="button" data-action="toggle-favorite" data-fav-pet="<?= $escape($petName) ?>" class="w-9 h-9 rounded-full bg-white/90 hover:bg-white text-brand-primary flex items-center justify-center shadow-md transition-transform active:scale-95" title="Save to favorites" aria-label="Save <?= $escape($petName) ?> to favorites">
                <svg id="icon-fav-heart" class="w-5 h-5 stroke-current stroke-2 fill-none" viewBox="0 0 24 24">
                  <path d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"></path>
                </svg>
              </button>
              <button type="button" data-action="share-pet" data-share-pet="<?= $escape($petName) ?>" class="w-9 h-9 rounded-full bg-white/90 hover:bg-white text-gray-700 flex items-center justify-center shadow-md transition-transform active:scale-95" title="Share profile" aria-label="Share <?= $escape($petName) ?> profile">
                <svg class="w-4 h-4 fill-none stroke-current stroke-2" viewBox="0 0 24 24">
                  <circle cx="18" cy="5" r="3"></circle>
                  <circle cx="6" cy="12" r="3"></circle>
                  <circle cx="18" cy="19" r="3"></circle>
                  <line x1="8.59" x2="15.42" y1="13.51" y2="17.49"></line>
                  <line x1="15.41" x2="8.59" y1="6.51" y2="10.49"></line>
                </svg>
              </button>
            </div>
            <div id="share-toast" class="hidden absolute top-16 right-4 z-30 bg-gray-900 text-white text-xs px-3 py-1.5 rounded-lg shadow-lg">Link copied!</div>
          </div>

          <!-- 4 Gallery Thumbnail Row -->
          <div class="grid grid-cols-4 gap-3.5 sm:gap-4">
            <?php foreach ($galleryImages as $idx => $gImg): ?>
              <div data-action="select-photo" data-photo-src="<?= $escape($gImg) ?>" class="gallery-thumb aspect-square rounded-xl <?= ($gImg === $petImage || ($petImage === '' && $idx === 0)) ? 'border-2 border-brand-primary' : 'border border-gray-200 opacity-85 hover:opacity-100' ?> overflow-hidden relative flex items-center justify-center cursor-pointer shadow-sm transition-all bg-gray-50">
                <img src="<?= $escape($gImg) ?>" alt="Thumbnail <?= $idx + 1 ?>" class="w-full h-full object-cover" loading="lazy" decoding="async">
              </div>
            <?php endforeach; ?>
            <?php for ($i = count($galleryImages); $i < 4; $i++): ?>
              <div class="wireframe-box aspect-square rounded-xl border border-gray-200 overflow-hidden relative flex items-center justify-center opacity-60 bg-gray-50/50">
                <span class="text-xs text-gray-400">🐾</span>
              </div>
            <?php endfor; ?>
          </div>

          <!-- Pet Identification & Quote Block -->
          <div class="pt-3">
            <!-- Shelter Verification Pill -->
            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 text-xs font-semibold mb-2">
              <svg class="w-3.5 h-3.5 fill-current" viewBox="0 0 20 20">
                <path clip-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" fill-rule="evenodd"></path>
              </svg>
              Verified Shelter
            </div>
            <div class="flex items-baseline gap-3">
              <h1 class="text-3xl sm:text-4xl font-extrabold text-gray-900 tracking-tight"><?= $escape($petName) ?></h1>
              <span class="text-sm font-medium text-gray-600 flex items-center gap-1">
                <svg class="w-3.5 h-3.5 text-gray-400" fill="currentColor" viewBox="0 0 24 24">
                  <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"></path>
                </svg>
                • <?= $escape($petLocation) ?>
              </span>
            </div>
            <p class="mt-3 text-sm text-gray-600 italic leading-relaxed font-normal">
              "<?= $escape($profile['quote'] ?? 'A wonderful companion waiting to meet you.') ?>"
            </p>
          </div>

          <hr class="border-gray-200 my-6">

          <!-- Quick Facts Matrix Section -->
          <section aria-labelledby="quick-facts-heading">
            <h2 class="text-base font-bold text-gray-900 mb-4" id="quick-facts-heading">Quick Facts</h2>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-y-4 gap-x-6 text-xs">
              <div>
                <span class="uppercase tracking-wider text-gray-400 font-semibold block text-[10px] mb-0.5">BREED</span>
                <p class="font-bold text-gray-800"><?= $escape($petBreed) ?></p>
              </div>
              <div>
                <span class="uppercase tracking-wider text-gray-400 font-semibold block text-[10px] mb-0.5">AGE</span>
                <p class="font-bold text-gray-800"><?= $escape($petAge) ?></p>
              </div>
              <div>
                <span class="uppercase tracking-wider text-gray-400 font-semibold block text-[10px] mb-0.5">LIFE STAGE</span>
                <p class="font-bold text-gray-800"><?= $escape($petLifeStage) ?></p>
              </div>
              <div>
                <span class="uppercase tracking-wider text-gray-400 font-semibold block text-[10px] mb-0.5">GENDER</span>
                <p class="font-bold text-gray-800"><?= $escape($petGender) ?></p>
              </div>
              <div>
                <span class="uppercase tracking-wider text-gray-400 font-semibold block text-[10px] mb-0.5">SIZE</span>
                <p class="font-bold text-gray-800"><?= $escape($profile['size'] ?? ($petSize !== '' ? $petSize : 'Medium')) ?></p>
              </div>
              <div>
                <span class="uppercase tracking-wider text-gray-400 font-semibold block text-[10px] mb-0.5">COLOR</span>
                <p class="font-bold text-gray-800"><?= $escape($petColor) ?></p>
              </div>
              <div>
                <span class="uppercase tracking-wider text-gray-400 font-semibold block text-[10px] mb-0.5">COAT / PLUMAGE</span>
                <p class="font-bold text-gray-800"><?= $escape($profile['coat'] ?? 'Medium') ?></p>
              </div>
              <div>
                <span class="uppercase tracking-wider text-gray-400 font-semibold block text-[10px] mb-0.5">HOUSE TRAINED</span>
                <p class="font-bold text-gray-800"><?= $escape($profile['house_trained'] ?? 'Yes') ?></p>
              </div>
              <div>
                <span class="uppercase tracking-wider text-gray-400 font-semibold block text-[10px] mb-0.5">SPAYED / NEUTERED</span>
                <p class="font-bold text-gray-800"><?= $escape($profile['spayed'] ?? 'Yes') ?></p>
              </div>
              <div>
                <span class="uppercase tracking-wider text-gray-400 font-semibold block text-[10px] mb-0.5">MICROCHIPPED</span>
                <p class="font-bold text-gray-800"><?= $escape($profile['microchipped'] ?? 'Yes') ?><?= !empty($profile['microchip_id']) ? ' <span class="text-[10px] text-gray-400 font-mono block font-normal">' . $escape($profile['microchip_id']) . '</span>' : '' ?></p>
              </div>
              <div>
                <span class="uppercase tracking-wider text-gray-400 font-semibold block text-[10px] mb-0.5">VACCINATED</span>
                <p class="font-bold text-gray-800"><?= $escape($profile['vaccinated'] ?? 'Up to date') ?></p>
              </div>
              <div>
                <span class="uppercase tracking-wider text-gray-400 font-semibold block text-[10px] mb-0.5">HEALTH STATUS</span>
                <p class="font-bold text-gray-800"><?= $escape($profile['health_status'] ?? 'Excellent') ?></p>
              </div>
            </div>
          </section>

        </section>

        <!-- Right Column: Sidebar (Action Card + Shelter Info + Testimonial) -->
        <aside class="lg:col-span-4 space-y-6">

          <!-- Primary Adoption Action Card -->
          <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-sm">
            <div class="flex items-start justify-between mb-4">
              <div>
                <?php if ($isPetAdopted): ?>
                  <span class="inline-block px-2.5 py-0.5 rounded text-[11px] font-bold bg-gray-600 text-white tracking-wider uppercase mb-1">
                    ADOPTED
                  </span>
                <?php elseif ($isPetDraft): ?>
                  <span class="inline-block px-2.5 py-0.5 rounded text-[11px] font-bold bg-amber-600 text-white tracking-wider uppercase mb-1">
                    UNAVAILABLE
                  </span>
                <?php elseif ($isPetPending): ?>
                  <span class="inline-block px-2.5 py-0.5 rounded text-[11px] font-bold bg-amber-500 text-white tracking-wider uppercase mb-1">
                    PENDING ADOPTION
                  </span>
                <?php else: ?>
                  <span class="inline-block px-2.5 py-0.5 rounded text-[11px] font-bold bg-emerald-600 text-white tracking-wider uppercase mb-1">
                    AVAILABLE
                  </span>
                <?php endif; ?>
                <h2 class="text-2xl font-black text-gray-900"><?= $escape($petName) ?></h2>
              </div>
              <div class="text-right">
                <span class="text-[11px] font-medium text-gray-500 block">Adoption Fee</span>
                <span class="text-2xl font-extrabold text-brand-primary"><?= $escape($petFee) ?></span>
              </div>
            </div>

            <!-- CTA Buttons -->
            <div class="space-y-2.5 mt-5">
              <?php if ($isPetAdopted || $isPetDraft): ?>
                <span class="block w-full py-3 rounded-xl bg-gray-300 text-gray-600 text-center font-bold text-sm tracking-wide cursor-not-allowed">
                  <?= $isPetAdopted ? 'Already Adopted' : 'Currently Unavailable' ?>
                </span>
              <?php else: ?>
                <a href="<?= $hasAppliedForThisPet ? $escape($existingApplicationUrl) : ('Adoption_application_form.php?pet=' . rawurlencode($petName)) ?>" class="block w-full py-3 rounded-xl bg-brand-primary text-white text-center font-bold text-sm tracking-wide hover:bg-brand-hover shadow transition-colors">
                  <?= $hasAppliedForThisPet ? 'Track Your Application →' : 'Start Application' ?>
                </a>
              <?php endif; ?>
              <a href="mailto:helloadoptly@gmail.com?subject=Inquiry%20regarding%20<?= rawurlencode($petName) ?>%20(Ref:%20Adoptly)" class="block w-full py-2.5 rounded-xl bg-brand-subtle text-brand-primary text-center font-bold text-sm tracking-wide hover:bg-[#f6ded9] transition-colors">
                Contact Shelter
              </a>
            </div>

            <!-- Highlight Checklist -->
            <?php
            $pTrust = $profile['trust_badges'] ?? ['vaccinated' => 1, 'fiv_felv' => 1, 'verified_shelter' => 1];
            $badgesChecklist = [
                [
                    'label' => 'Fully Vaccinated',
                    'checked' => !empty($pTrust['vaccinated']),
                ],
                [
                    'label' => 'Negative for FIV/FeLV & Heartworm',
                    'checked' => !empty($pTrust['fiv_felv']),
                ],
                [
                    'label' => 'Verified Shelter Profile',
                    'checked' => !empty($pTrust['verified_shelter']),
                ],
            ];
            ?>
            <div class="mt-6 bg-[#fff6f4] rounded-xl p-4 space-y-2 text-xs font-medium text-gray-700">
              <?php foreach ($badgesChecklist as $bc): ?>
                <?php if ($bc['checked']): ?>
                  <div class="flex items-center gap-2 text-gray-700">
                    <svg class="w-4 h-4 text-emerald-600 flex-shrink-0 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round"></path>
                    </svg>
                    <span><?= htmlspecialchars($bc['label']) ?></span>
                  </div>
                <?php else: ?>
                  <div class="flex items-center gap-2 text-red-500 font-semibold">
                    <svg class="w-4 h-4 text-red-500 flex-shrink-0 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2"></circle>
                      <path d="M15 9l-6 6m0-6l6 6" stroke-linecap="round" stroke-linejoin="round"></path>
                    </svg>
                    <span class="text-red-500"><?= htmlspecialchars($bc['label']) ?></span>
                  </div>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>

            <hr class="border-gray-100 my-5">

            <!-- The Caretakers Section -->
            <div>
              <h3 class="text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-3">THE CARETAKERS</h3>
              <div class="flex items-center space-x-3 mb-2.5">
                <div class="w-11 h-11 rounded-full bg-brand-subtle text-brand-primary border border-[#f5dbd3] flex-shrink-0 flex items-center justify-center font-bold text-base">
                  🐾
                </div>
                <div>
                  <div class="flex items-center gap-1.5">
                    <h4 class="font-bold text-sm text-gray-900"><?= $escape($petLocation) ?> Animal Rescue</h4>
                    <svg class="w-3.5 h-3.5 text-emerald-600 fill-current" viewBox="0 0 20 20">
                      <path clip-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" fill-rule="evenodd"></path>
                    </svg>
                  </div>
                  <p class="text-[11px] text-gray-500 font-medium"><?= $escape($petLocation) ?> • 500+ Adoptions</p>
                </div>
              </div>
              <p class="text-[11px] text-gray-500 leading-normal">
                A non-profit rescue sanctuary dedicated to pairing loving families with healthy companions. Our rescues are nurtured in foster homes, not cages.
              </p>
            </div>
          </div>

          <!-- Recent Success Testimonial Card -->
          <div class="bg-[#fcefe9] rounded-2xl p-5 border border-[#f5dbd3]">
            <div class="flex items-center gap-1 text-brand-primary mb-1">
              <span class="text-xl font-serif font-bold">“</span>
              <span class="text-xs font-bold uppercase tracking-wider text-brand-primary">Recent Success</span>
            </div>
            <p class="text-xs italic text-gray-700 leading-relaxed mb-3">
              "We found our soulmate through Adoptly! The application and milestone tracker kept us informed every single step of the way."
            </p>
            <div class="flex items-center space-x-2.5">
              <div class="w-8 h-8 rounded-full bg-white border border-[#f5dbd3] text-brand-primary flex-shrink-0 flex items-center justify-center font-bold text-xs">
                SM
              </div>
              <div>
                <h5 class="text-[11px] font-bold text-gray-800 leading-tight">The Miller Family</h5>
                <span class="text-[10px] text-gray-500">Adopted 'Max' recently</span>
              </div>
            </div>
          </div>

        </aside>

      </div>

      <!-- IN-DEPTH BIOGRAPHY SECTION -->
      <section class="max-w-3xl space-y-4 mb-12">
        <h2 class="text-base font-bold text-gray-900">Meet <?= $escape($petName) ?></h2>
        <!-- Trait Tags -->
        <div class="flex flex-wrap gap-2 pt-1 pb-2">
          <?php foreach (($profile['traits'] ?? ['Playful', 'Affectionate', 'Curious', 'Gentle', 'Calm', 'Social']) as $trait): ?>
            <span class="px-3 py-1 rounded-full bg-brand-subtle text-brand-primary text-xs font-semibold"><?= $escape($trait) ?></span>
          <?php endforeach; ?>
        </div>
        <!-- Narrative Text -->
        <div class="space-y-3.5 text-xs sm:text-sm text-gray-600 leading-relaxed font-normal">
          <?php foreach (($profile['bio'] ?? []) as $paragraph): ?>
            <p><?= $escape($paragraph) ?></p>
          <?php endforeach; ?>
        </div>
      </section>

      <!-- COMPATIBILITY GRID -->
      <section class="mb-12">
        <h2 class="text-sm font-bold text-gray-900 mb-4">Is <?= $escape($petName) ?> Right For You?</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3.5 max-w-4xl">
          <!-- Apartment -->
          <div class="bg-white rounded-xl border border-gray-200 p-3.5 flex items-center space-x-3">
            <div class="w-9 h-9 rounded-lg bg-gray-50 flex items-center justify-center text-gray-600">
              <svg class="w-5 h-5 stroke-current fill-none stroke-2" viewBox="0 0 24 24">
                <path d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
              </svg>
            </div>
            <div>
              <span class="text-xs font-bold text-gray-800 block">Apartment</span>
              <span class="text-[11px] font-semibold <?= $profile['compat']['apartment']['color'] ?? 'text-emerald-600' ?>">
                <?= $escape($profile['compat']['apartment']['status'] ?? '✓ Perfect') ?>
              </span>
            </div>
          </div>

          <!-- Children -->
          <div class="bg-white rounded-xl border border-gray-200 p-3.5 flex items-center space-x-3">
            <div class="w-9 h-9 rounded-lg bg-gray-50 flex items-center justify-center text-gray-600">
              <svg class="w-5 h-5 stroke-current fill-none stroke-2" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="10"></circle>
                <path d="M8 14s1.5 2 4 2 4-2 4-2"></path>
                <line x1="9" x2="9.01" y1="9" y2="9"></line>
                <line x1="15" x2="15.01" y1="9" y2="9"></line>
              </svg>
            </div>
            <div>
              <span class="text-xs font-bold text-gray-800 block">Children</span>
              <span class="text-[11px] font-semibold <?= $profile['compat']['children']['color'] ?? 'text-emerald-600' ?>">
                <?= $escape($profile['compat']['children']['status'] ?? '✓ Great') ?>
              </span>
            </div>
          </div>

          <!-- Other Dogs -->
          <div class="bg-white rounded-xl border border-gray-200 p-3.5 flex items-center space-x-3">
            <div class="w-9 h-9 rounded-lg bg-gray-50 flex items-center justify-center text-gray-600">
              <svg class="w-5 h-5 fill-current" viewBox="0 0 24 24">
                <circle cx="6" cy="8" r="2"></circle>
                <circle cx="18" cy="8" r="2"></circle>
                <circle cx="10" cy="5" r="1.8"></circle>
                <circle cx="14" cy="5" r="1.8"></circle>
                <path d="M12 11c-3 0-5 1.5-5 4 0 2 1.8 3.5 5 3.5s5-1.5 5-3.5c0-2.5-2-4-5-4z"></path>
              </svg>
            </div>
            <div>
              <span class="text-xs font-bold text-gray-800 block">Other Dogs</span>
              <span class="text-[11px] font-semibold <?= $profile['compat']['dogs']['color'] ?? 'text-amber-700' ?>">
                <?= $escape($profile['compat']['dogs']['status'] ?? 'ⓘ Selective') ?>
              </span>
            </div>
          </div>

          <!-- Other Cats -->
          <div class="bg-white rounded-xl border border-gray-200 p-3.5 flex items-center space-x-3">
            <div class="w-9 h-9 rounded-lg bg-gray-50 flex items-center justify-center text-gray-600">
              <svg class="w-5 h-5 stroke-current fill-none stroke-2" viewBox="0 0 24 24">
                <path d="M12 2l3 5h6v6l-4 4v5H7v-5l-4-4V7h6l3-5z"></path>
              </svg>
            </div>
            <div>
              <span class="text-xs font-bold text-gray-800 block">Other Cats</span>
              <span class="text-[11px] font-semibold <?= $profile['compat']['cats']['color'] ?? 'text-emerald-600' ?>">
                <?= $escape($profile['compat']['cats']['status'] ?? '✓ Friendly') ?>
              </span>
            </div>
          </div>

          <!-- First-Timer -->
          <div class="bg-white rounded-xl border border-gray-200 p-3.5 flex items-center space-x-3">
            <div class="w-9 h-9 rounded-lg bg-gray-50 flex items-center justify-center text-gray-600">
              <svg class="w-5 h-5 stroke-current fill-none stroke-2" viewBox="0 0 24 24">
                <path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"></path>
                <circle cx="9" cy="7" r="4"></circle>
                <line x1="19" x2="19" y1="8" y2="14"></line>
                <line x1="22" x2="16" y1="11" y2="11"></line>
              </svg>
            </div>
            <div>
              <span class="text-xs font-bold text-gray-800 block">First-Timer</span>
              <span class="text-[11px] font-semibold <?= $profile['compat']['first_timer']['color'] ?? 'text-emerald-600' ?>">
                <?= $escape($profile['compat']['first_timer']['status'] ?? '✓ Ideal') ?>
              </span>
            </div>
          </div>

          <!-- Energy Level -->
          <div class="bg-white rounded-xl border border-gray-200 p-3.5 flex items-center space-x-3">
            <div class="w-9 h-9 rounded-lg bg-gray-50 flex items-center justify-center text-gray-600">
              <svg class="w-5 h-5 stroke-current fill-none stroke-2" viewBox="0 0 24 24">
                <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
              </svg>
            </div>
            <div>
              <span class="text-xs font-bold text-gray-800 block">Energy Level</span>
              <span class="text-[11px] font-semibold text-gray-700">
                <?= $escape($profile['compat']['energy']['status'] ?? '🔄 Moderate') ?>
              </span>
            </div>
          </div>
        </div>
      </section>

      <!-- YOUR JOURNEY TO PET (Pic 3 Wireframe Integration) -->
      <!-- Connects Step 1 to Adoption Form, and Steps 2 to 5 to Dashboard_userProfile.php -->
      <section class="mb-12 max-w-4xl bg-[#fdf2ee] rounded-2xl p-6 sm:p-8 border border-[#f9dfd5]">
        <div class="flex flex-col sm:flex-row items-center justify-between mb-8 gap-2">
          <h3 class="text-center sm:text-left text-sm font-bold text-gray-800 tracking-wide">
            Your Journey to <?= $escape($petName) ?>
          </h3>
          <span class="text-[11px] font-semibold text-brand-primary bg-white px-3 py-1 rounded-full shadow-xs border border-[#f5dbd3]">
            <?php if ($isPetAdopted): ?>
              Already Adopted &bull; Applications Closed
            <?php elseif ($isPetDraft): ?>
              Listing Currently Unavailable
            <?php elseif (!$hasAppliedForThisPet): ?>
              Step 1 Needed: Submit Adoption Form
            <?php elseif ($milestoneStage === 1): ?>
              Stage 1 Active: Application Under Review
            <?php elseif ($milestoneStage === 2): ?>
              Stage 2 Active: Virtual Meet &amp; Greet
            <?php elseif ($adminDecision === 'rejected'): ?>
              Stage 3 Decision: Application Rejected (View Notes)
            <?php else: ?>
              Stage 3 Decision: Approved &amp; Handover Ready!
            <?php endif; ?>
          </span>
        </div>

        <!-- Step items container -->
        <div class="relative flex flex-col sm:flex-row items-center justify-between gap-6 sm:gap-2">
          <!-- Connecting Line for Desktop -->
          <div class="hidden sm:block absolute top-5 left-8 right-8 h-0.5 bg-[#f0cbc1] z-0"></div>

          <!-- Step 1: Apply (Submit online form) -->
          <!-- Connects first if the person has applied in the adoption process form for this pet -->
          <?php if ($isPetAdopted || $isPetDraft): ?>
            <div class="flex flex-col items-center text-center relative z-10 opacity-65 cursor-not-allowed" aria-disabled="true" title="<?= $isPetAdopted ? 'Already adopted' : 'Currently unavailable' ?>">
              <div class="w-10 h-10 rounded-full bg-gray-300 text-gray-600 font-bold text-xs flex items-center justify-center mb-2 ring-4 ring-[#fdf2ee] shadow-sm">
                1
              </div>
              <span class="text-xs font-bold text-gray-500"><?= $isPetAdopted ? 'Adopted' : 'Unavailable' ?></span>
              <span class="text-[10px] text-gray-500">Applications closed</span>
            </div>
          <?php else: ?>
            <a href="<?= $hasAppliedForThisPet ? $escape($existingApplicationUrl) : ('Adoption_application_form.php?pet=' . rawurlencode($petName)) ?>" class="group flex flex-col items-center text-center relative z-10 transition-transform hover:scale-105" title="<?= $hasAppliedForThisPet ? ('Track your submitted adoption application for ' . $escape($petName)) : ('Click to fill adoption application for ' . $escape($petName)) ?>">
              <?php if ($hasAppliedForThisPet): ?>
                <div class="w-10 h-10 rounded-full bg-emerald-600 text-white font-bold text-xs flex items-center justify-center mb-2 ring-4 ring-[#fdf2ee] shadow-sm">
                  ✓
                </div>
                <span class="text-xs font-bold text-emerald-800 group-hover:underline">Applied</span>
                <span class="text-[10px] text-emerald-600 font-medium">Form submitted</span>
              <?php else: ?>
                <div class="w-10 h-10 rounded-full bg-brand-primary text-white font-bold text-xs flex items-center justify-center mb-2 ring-4 ring-[#fdf2ee] shadow-sm animate-pulse">
                  1
                </div>
                <span class="text-xs font-bold text-brand-primary group-hover:underline">Apply</span>
                <span class="text-[10px] text-gray-600">Submit online form</span>
              <?php endif; ?>
            </a>
          <?php endif; ?>

          <!-- Step 2: Review (24-48 hr process) -> Connects to Dashboard_userProfile.php -->
          <a href="Dashboard_userProfile.php" class="group flex flex-col items-center text-center relative z-10 transition-transform hover:scale-105" title="View live review status on your Adopter Dashboard">
            <?php if ($hasAppliedForThisPet && $milestoneStage === 1): ?>
              <div class="w-10 h-10 rounded-full bg-brand-primary text-white font-bold text-xs flex items-center justify-center mb-2 ring-4 ring-[#fdf2ee] shadow-sm animate-pulse">
                2
              </div>
              <span class="text-xs font-bold text-brand-primary group-hover:underline">Review</span>
              <span class="text-[10px] text-brand-primary font-medium">In staff screening</span>
            <?php elseif ($hasAppliedForThisPet && $milestoneStage > 1): ?>
              <div class="w-10 h-10 rounded-full bg-emerald-600 text-white font-bold text-xs flex items-center justify-center mb-2 ring-4 ring-[#fdf2ee] shadow-sm">
                ✓
              </div>
              <span class="text-xs font-bold text-emerald-800 group-hover:underline">Reviewed</span>
              <span class="text-[10px] text-emerald-600 font-medium">Staff approved</span>
            <?php else: ?>
              <div class="w-10 h-10 rounded-full bg-white border border-gray-300 text-gray-700 font-bold text-xs flex items-center justify-center mb-2 ring-4 ring-[#fdf2ee]">
                2
              </div>
              <span class="text-xs font-bold text-gray-800 group-hover:text-brand-primary">Review</span>
              <span class="text-[10px] text-gray-500">24-48 hr process</span>
            <?php endif; ?>
          </a>

          <!-- Step 3: Meet (Virtual or in-person) -> Connects to Dashboard_userProfile.php -->
          <a href="Dashboard_userProfile.php" class="group flex flex-col items-center text-center relative z-10 transition-transform hover:scale-105" title="View scheduled Meet &amp; Greet interview details">
            <?php if ($hasAppliedForThisPet && $milestoneStage === 2): ?>
              <div class="w-10 h-10 rounded-full bg-amber-500 text-white font-bold text-xs flex items-center justify-center mb-2 ring-4 ring-[#fdf2ee] shadow-sm animate-pulse">
                3
              </div>
              <span class="text-xs font-bold text-amber-700 group-hover:underline">Meet</span>
              <span class="text-[10px] text-amber-700 font-medium">Interview active</span>
            <?php elseif ($hasAppliedForThisPet && $milestoneStage > 2): ?>
              <div class="w-10 h-10 rounded-full bg-emerald-600 text-white font-bold text-xs flex items-center justify-center mb-2 ring-4 ring-[#fdf2ee] shadow-sm">
                ✓
              </div>
              <span class="text-xs font-bold text-emerald-800 group-hover:underline">Met</span>
              <span class="text-[10px] text-emerald-600 font-medium">Interview complete</span>
            <?php else: ?>
              <div class="w-10 h-10 rounded-full bg-white border border-gray-300 text-gray-700 font-bold text-xs flex items-center justify-center mb-2 ring-4 ring-[#fdf2ee]">
                3
              </div>
              <span class="text-xs font-bold text-gray-800 group-hover:text-brand-primary">Meet</span>
              <span class="text-[10px] text-gray-500">Virtual or in-person</span>
            <?php endif; ?>
          </a>

          <!-- Step 4: Approve (Admin Decision) -> Connects to Dashboard_userProfile.php -->
          <a href="Dashboard_userProfile.php" class="group flex flex-col items-center text-center relative z-10 transition-transform hover:scale-105" title="Check admin acceptance or rejection decision">
            <?php if ($hasAppliedForThisPet && $milestoneStage >= 3): ?>
              <?php if ($adminDecision === 'rejected'): ?>
                <div class="w-10 h-10 rounded-full bg-rose-600 text-white font-bold text-xs flex items-center justify-center mb-2 ring-4 ring-[#fdf2ee] shadow-sm">
                  ✕
                </div>
                <span class="text-xs font-bold text-rose-700 group-hover:underline">Rejected</span>
                <span class="text-[10px] text-rose-600 font-medium">See admin notes</span>
              <?php else: ?>
                <div class="w-10 h-10 rounded-full bg-emerald-600 text-white font-bold text-xs flex items-center justify-center mb-2 ring-4 ring-[#fdf2ee] shadow-sm">
                  ✓
                </div>
                <span class="text-xs font-bold text-emerald-800 group-hover:underline">Approved</span>
                <span class="text-[10px] text-emerald-600 font-medium">Admin approved!</span>
              <?php endif; ?>
            <?php else: ?>
              <div class="w-10 h-10 rounded-full bg-white border border-gray-300 text-gray-700 font-bold text-xs flex items-center justify-center mb-2 ring-4 ring-[#fdf2ee]">
                4
              </div>
              <span class="text-xs font-bold text-gray-800 group-hover:text-brand-primary">Approve</span>
              <span class="text-[10px] text-gray-500">Home check &amp; admin status</span>
            <?php endif; ?>
          </a>

          <!-- Step 5: Forever (Bring Pet home!) -> Connects to Dashboard_userProfile.php -->
          <a href="Dashboard_userProfile.php" class="group flex flex-col items-center text-center relative z-10 transition-transform hover:scale-105" title="Finalize contract and welcome your pet home">
            <?php if ($hasAppliedForThisPet && $milestoneStage >= 3 && $adminDecision === 'approved'): ?>
              <div class="w-10 h-10 rounded-full bg-brand-primary text-white font-bold text-xs flex items-center justify-center mb-2 ring-4 ring-[#fdf2ee] shadow-sm animate-bounce">
                5
              </div>
              <span class="text-xs font-bold text-brand-primary group-hover:underline">Forever</span>
              <span class="text-[10px] text-brand-primary font-medium">Ready for pickup!</span>
            <?php else: ?>
              <div class="w-10 h-10 rounded-full bg-white border border-gray-300 text-gray-700 font-bold text-xs flex items-center justify-center mb-2 ring-4 ring-[#fdf2ee]">
                5
              </div>
              <span class="text-xs font-bold text-gray-800 group-hover:text-brand-primary">Forever</span>
              <span class="text-[10px] text-gray-500">Bring <?= $escape($petName) ?> home!</span>
            <?php endif; ?>
          </a>
        </div>

        <!-- Helpful Live Status Caption -->
        <div class="mt-6 pt-4 border-t border-[#f0cbc1]/60 flex flex-col sm:flex-row items-center justify-between text-xs text-gray-600 gap-2">
          <?php if ($isPetAdopted || $isPetDraft): ?>
            <p>
              <strong><?= $escape($petName) ?></strong> is <?= $isPetAdopted ? 'already adopted and no longer accepting applications' : 'currently unavailable for adoption applications' ?>. Explore other companions waiting for a loving home.
            </p>
            <a href="Html/Browse_page.html" class="font-bold text-brand-primary hover:underline whitespace-nowrap flex items-center gap-1">
              Browse Available Pets &rarr;
            </a>
          <?php elseif ($hasAppliedForThisPet): ?>
            <p>
              Your application for <strong><?= $escape($petName) ?></strong> is being tracked live. Admin decision status:
              <?php if ($milestoneStage < 3): ?>
                <span class="font-bold text-brand-primary">Pending Staff Review &amp; Interview</span>
              <?php elseif ($adminDecision === 'rejected'): ?>
                <span class="font-bold text-rose-600">Application Rejected</span> (Check notes &amp; alternatives)
              <?php else: ?>
                <span class="font-bold text-emerald-600">Application Approved!</span> (Proceed to final handover)
              <?php endif; ?>
            </p>
            <a href="Dashboard_userProfile.php" class="font-bold text-brand-primary hover:underline whitespace-nowrap flex items-center gap-1">
              Go to Adopter Dashboard &rarr;
            </a>
          <?php else: ?>
            <p>
              Click <strong>Step 1</strong> to apply for <?= $escape($petName) ?>. After submission, monitor Steps 2 to 5 directly in your <strong>Adopter Dashboard</strong> to track whether admins accept or reject your application.
            </p>
            <a href="Adoption_application_form.php?pet=<?= rawurlencode($petName) ?>" class="font-bold text-brand-primary hover:underline whitespace-nowrap flex items-center gap-1">
              Start Step 1 Now &rarr;
            </a>
          <?php endif; ?>
        </div>
      </section>

      <!-- INCLUSIONS CARD (Pic 3 Wireframe) -->
      <section class="max-w-4xl rounded-2xl border border-[#f5d9d2] bg-white overflow-hidden mb-12 shadow-sm">
        <div class="bg-[#fcefe9] px-6 py-3.5 border-b border-[#f5d9d2] flex items-center gap-2 text-brand-primary">
          <svg class="w-4 h-4 stroke-current fill-none stroke-2" viewBox="0 0 24 24">
            <circle cx="12" cy="12" r="10"></circle>
            <line x1="12" x2="12" y1="16" y2="12"></line>
            <line x1="12" x2="12.01" y1="8" y2="8"></line>
          </svg>
          <h3 class="text-xs font-bold text-gray-800">What's included in the <?= $escape($petFee) ?> fee?</h3>
        </div>
        <div class="p-6 grid grid-cols-1 sm:grid-cols-2 gap-y-3.5 gap-x-8 text-xs font-medium text-gray-700">
          <div class="flex items-center gap-2.5">
            <svg class="w-4 h-4 text-emerald-600 flex-shrink-0 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round"></path>
            </svg>
            <span>All Core Vaccinations</span>
          </div>
          <div class="flex items-center gap-2.5">
            <svg class="w-4 h-4 text-emerald-600 flex-shrink-0 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round"></path>
            </svg>
            <span>Microchip Registration</span>
          </div>
          <div class="flex items-center gap-2.5">
            <svg class="w-4 h-4 text-emerald-600 flex-shrink-0 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round"></path>
            </svg>
            <span>Spay / Neuter Surgery</span>
          </div>
          <div class="flex items-center gap-2.5">
            <svg class="w-4 h-4 text-emerald-600 flex-shrink-0 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round"></path>
            </svg>
            <span>De-worming &amp; Flea Treatment</span>
          </div>
          <div class="flex items-center gap-2.5">
            <svg class="w-4 h-4 text-emerald-600 flex-shrink-0 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round"></path>
            </svg>
            <span>Comprehensive Health Exam</span>
          </div>
          <div class="flex items-center gap-2.5">
            <svg class="w-4 h-4 text-emerald-600 flex-shrink-0 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round"></path>
            </svg>
            <span>Starter Bag &amp; Care Guides</span>
          </div>
        </div>
      </section>

      <!-- COMMON QUESTIONS FAQ ACCORDION (Pic 4 Wireframe Integration) -->
      <!-- Explains the exact procedure and what happens based on the pet files -->
      <section class="max-w-4xl mb-14" aria-labelledby="faq-heading">
        <h2 id="faq-heading" class="text-center text-sm font-bold text-gray-900 mb-6">Common Questions</h2>
        <div class="space-y-3">

          <!-- FAQ Item 1: How do I meet Pet? -->
          <div class="faq-card bg-[#fcefe9] rounded-2xl border border-[#f5dbd3] p-5 transition-all">
            <button onclick="toggleFaq(this)" class="w-full flex items-center justify-between text-left cursor-pointer focus:outline-none" aria-expanded="true">
              <h3 class="text-xs font-bold text-gray-900">How do I meet <?= $escape($petName) ?>?</h3>
              <svg class="faq-icon w-4 h-4 text-gray-600 transform transition-transform rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path d="M19 9l-7 7-7-7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
              </svg>
            </button>
            <div class="faq-body mt-3 text-xs text-gray-600 leading-relaxed font-normal">
              <?php if ($isPetAdopted || $isPetDraft): ?>
                <?= $escape($petName) ?> is currently <?= $isPetAdopted ? 'already adopted' : 'unavailable for applications' ?>. To meet another companion, complete Step 1 of our adoption journey on any available pet listed in <a href="Html/Browse_page.html" class="text-brand-primary font-semibold underline">Browse Pets</a>.
              <?php else: ?>
                First, complete Step 1 of your journey by submitting the <a href="Adoption_application_form.php?pet=<?= rawurlencode($petName) ?>" class="text-brand-primary font-semibold underline">Adoption Application Form</a> for <?= $escape($petName) ?>. Once our shelter committee reviews your household details, we will arrange a live video consultation or an in-person meeting at our partner facility in <?= $escape($petLocation) ?>. This allows you to interact with <?= $escape($petName) ?> in a calm, stress-free environment tailored to their comfort.
              <?php endif; ?>
            </div>
          </div>

          <!-- FAQ Item 2: Can I adopt if I have other pets? -->
          <div class="faq-card bg-[#fcefe9] rounded-2xl border border-[#f5dbd3] p-5 transition-all">
            <button onclick="toggleFaq(this)" class="w-full flex items-center justify-between text-left cursor-pointer focus:outline-none" aria-expanded="false">
              <h3 class="text-xs font-bold text-gray-900">Can I adopt if I have other pets in my home?</h3>
              <svg class="faq-icon w-4 h-4 text-gray-600 transform transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path d="M19 9l-7 7-7-7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
              </svg>
            </button>
            <div class="faq-body mt-3 text-xs text-gray-600 leading-relaxed font-normal hidden">
              Yes! Based on <?= $escape($petName) ?>'s behavioral evaluation, compatibility is rated as <strong><?= $escape($profile['compat']['dogs']['status'] ?? 'Selective') ?></strong> with other dogs and <strong><?= $escape($profile['compat']['cats']['status'] ?? 'Friendly') ?></strong> with other cats. During Step 3 (Meet &amp; Greet), our rescue coordinators provide step-by-step introduction guidelines—including scent swapping and controlled meetings—to make sure everyone in your household bonds harmoniously.
            </div>
          </div>

          <!-- FAQ Item 3: How long does application review take? -->
          <div class="faq-card bg-[#fcefe9] rounded-2xl border border-[#f5dbd3] p-5 transition-all">
            <button onclick="toggleFaq(this)" class="w-full flex items-center justify-between text-left cursor-pointer focus:outline-none" aria-expanded="false">
              <h3 class="text-xs font-bold text-gray-900">How long does the application review procedure take?</h3>
              <svg class="faq-icon w-4 h-4 text-gray-600 transform transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path d="M19 9l-7 7-7-7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
              </svg>
            </button>
            <div class="faq-body mt-3 text-xs text-gray-600 leading-relaxed font-normal hidden">
              Our shelter review committee processes applications within <strong>24 to 48 hours</strong> (Step 2: Review). You can monitor every step of this review in real-time on your <a href="Dashboard_userProfile.php" class="text-brand-primary font-semibold underline">Adopter Dashboard</a>. If any supporting information or housing documentation is needed, our staff will contact you promptly.
            </div>
          </div>

          <!-- FAQ Item 4: How do I know if admins accepted or rejected? -->
          <div class="faq-card bg-[#fcefe9] rounded-2xl border border-[#f5dbd3] p-5 transition-all">
            <button onclick="toggleFaq(this)" class="w-full flex items-center justify-between text-left cursor-pointer focus:outline-none" aria-expanded="false">
              <h3 class="text-xs font-bold text-gray-900">How do I know if the shelter admins accepted or rejected my application?</h3>
              <svg class="faq-icon w-4 h-4 text-gray-600 transform transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path d="M19 9l-7 7-7-7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
              </svg>
            </button>
            <div class="faq-body mt-3 text-xs text-gray-600 leading-relaxed font-normal hidden">
              Your live application status updates automatically on your <a href="Dashboard_userProfile.php" class="text-brand-primary font-semibold underline">Adopter Dashboard</a>:
              <ul class="list-disc ml-5 mt-2 space-y-1.5">
                <li><strong>If Accepted:</strong> Step 4 highlights green with an approval notification, unlocking the adoption contract signing, handover scheduling, and final welcome preparations.</li>
                <li><strong>If Rejected:</strong> The shelter admins provide transparent notes explaining the decision (such as high energy needs or housing policy requirements). You can immediately click <a href="Html/Browse_page.html" class="text-brand-primary font-semibold underline">Browse Compatible Pets</a> to find a better match or update your profile details.</li>
              </ul>
            </div>
          </div>

          <!-- FAQ Item 5: Procedure after final approval -->
          <div class="faq-card bg-[#fcefe9] rounded-2xl border border-[#f5dbd3] p-5 transition-all">
            <button onclick="toggleFaq(this)" class="w-full flex items-center justify-between text-left cursor-pointer focus:outline-none" aria-expanded="false">
              <h3 class="text-xs font-bold text-gray-900">What is the procedure once my adoption is approved?</h3>
              <svg class="faq-icon w-4 h-4 text-gray-600 transform transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path d="M19 9l-7 7-7-7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
              </svg>
            </button>
            <div class="faq-body mt-3 text-xs text-gray-600 leading-relaxed font-normal hidden">
              Upon admin approval, you complete the digital adoption contract, cover the <?= $escape($petFee) ?> adoption fee (which fully covers <?= $escape($petName) ?>'s vaccinations, microchip registration, and medical clearance), and schedule your handover pickup or home delivery. You will also receive an Adoptly Starter Kit and care guide to ensure a smooth homecoming.
            </div>
          </div>

        </div>
      </section>

      <!-- RECOMMENDATIONS SECTION ("You May Also Fall In Love With") -->
      <?php if (!empty($recommendations)): ?>
        <section aria-labelledby="recommendations-heading">
          <div class="flex items-center justify-between mb-6">
            <h2 id="recommendations-heading" class="text-sm font-bold text-gray-900">You May Also Fall In Love With</h2>
            <a class="text-xs font-bold text-brand-primary hover:underline flex items-center gap-1" href="Html/Browse_page.html?type=<?= rawurlencode($petType) ?>">
              View All <?= $escape($petType) ?>s &rarr;
            </a>
          </div>

          <!-- 4 Card Recommendations Grid -->
          <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-5">
            <?php foreach ($recommendations as $rec):
                $recImage = $resolvePetImage($rec);
                $recName = (string)($rec['name'] ?? '');
            ?>
              <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-sm flex flex-col hover:shadow-md transition">
                <!-- Image Container with Heart Button -->
                <div class="w-full aspect-[4/3] bg-gray-100 relative overflow-hidden flex items-center justify-center">
                  <?php if ($recImage !== ''): ?>
                    <img src="<?= $escape($recImage) ?>" alt="<?= $escape($recName) ?>" class="w-full h-full object-cover" loading="lazy" decoding="async">
                  <?php else: ?>
                    <div class="text-3xl text-gray-400">🐾</div>
                  <?php endif; ?>
                  <button type="button" data-action="toggle-favorite" data-fav-pet="<?= $escape($recName) ?>" data-pet-json="<?= $escape(json_encode([
                      'name' => $recName,
                      'type' => (string)($rec['type'] ?? ''),
                      'img' => $recImage,
                      'location' => (string)($rec['location'] ?? ''),
                      'breed' => (string)($rec['breed'] ?? ''),
                      'age' => (string)($rec['age'] ?? ''),
                      'gender' => (string)($rec['gender'] ?? ''),
                      'size' => (string)($rec['size'] ?? ''),
                      'color' => (string)($rec['color'] ?? ''),
                      'status' => (string)($rec['status'] ?? 'available'),
                  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>" aria-label="Favorite <?= $escape($recName) ?>" class="absolute top-2.5 right-2.5 w-7 h-7 rounded-full bg-white/90 hover:bg-white text-brand-primary flex items-center justify-center shadow">
                    <svg class="w-3.5 h-3.5 stroke-current stroke-2 fill-none" viewBox="0 0 24 24">
                      <path d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"></path>
                    </svg>
                  </button>
                  <div class="absolute bottom-2 left-3 text-white font-black text-lg drop-shadow-md">
                    <?= $escape($recName) ?>
                  </div>
                </div>

                <!-- Card Info Body -->
                <div class="p-3.5 space-y-2 flex-grow flex flex-col justify-between text-[11px] text-gray-500">
                  <div class="space-y-1">
                    <div class="flex items-center gap-1">
                      <span>📍</span>
                      <span class="truncate"><?= $escape((string)($rec['location'] ?? '')) ?></span>
                    </div>
                    <div class="flex items-center gap-1">
                      <span>🐾</span>
                      <span class="truncate"><?= $escape((string)($rec['breed'] ?? '')) ?></span>
                    </div>
                    <div class="flex items-center gap-3 pt-1 text-gray-600 font-medium">
                      <span>🎂 <?= $escape((string)($rec['age'] ?? '')) ?></span>
                      <span><?= ((string)($rec['gender'] ?? '')) === 'Male' ? '♂ Male' : '♀ Female' ?></span>
                    </div>
                  </div>

                  <!-- Card Buttons -->
                  <div class="pt-2 flex items-center gap-1.5">
                    <a href="Adoption_application_form.php?pet=<?= rawurlencode($recName) ?>" class="flex-1 py-1.5 rounded-lg bg-brand-primary text-white text-[10px] font-bold hover:bg-brand-hover text-center transition">
                      Adopt Me
                    </a>
                    <a href="Pet_details.php?pet=<?= rawurlencode($recName) ?>" class="flex-1 py-1.5 rounded-lg border border-gray-200 text-brand-primary text-[10px] font-bold hover:bg-gray-50 text-center transition flex items-center justify-center gap-0.5">
                      More About Me
                    </a>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>

    </main>
  <?php endif; ?>

  <!-- Global Shared Footer -->
  <div id="footer-placeholder"></div>

  <!-- Shared Favorites & Global Components Scripts -->
  <script src="Js/favorites.js"></script>
  <script src="Js/Components.js"></script>

  <!-- Interactive Controls: Gallery Photo Switcher, Accordion Toggle, Favorites & Share -->
  <script>
    // Gallery Switcher
    function setMainPhoto(imgSrc, element) {
      const mainImg = document.getElementById('main-pet-image');
      if (mainImg) {
        mainImg.src = imgSrc;
      }
      document.querySelectorAll('.gallery-thumb').forEach(el => {
        el.classList.remove('border-2', 'border-brand-primary');
        el.classList.add('border', 'border-gray-200', 'opacity-85');
      });
      if (element) {
        element.classList.remove('border-gray-200', 'opacity-85');
        element.classList.add('border-2', 'border-brand-primary');
      }
    }

    // FAQ Accordion Toggle
    function toggleFaq(button) {
      const card = button.closest('.faq-card');
      const body = card.querySelector('.faq-body');
      const icon = card.querySelector('.faq-icon');
      const isExpanded = button.getAttribute('aria-expanded') === 'true';

      if (isExpanded) {
        body.classList.add('hidden');
        icon.classList.remove('rotate-180');
        button.setAttribute('aria-expanded', 'false');
      } else {
        body.classList.remove('hidden');
        icon.classList.add('rotate-180');
        button.setAttribute('aria-expanded', 'true');
      }
    }

    // Unified Favorite Pet Toggle (uses window.AdoptlyFavorites on adoptly:favorites)
    const MAIN_PET_SNAPSHOT = <?= json_encode([
        'name' => $petName,
        'type' => $petType,
        'img' => $petImage,
        'location' => $petLocation,
        'breed' => $petBreed,
        'age' => $petAge,
        'gender' => $petGender,
        'size' => (string)($profile['size'] ?? ($petSize !== '' ? $petSize : 'Medium')),
        'color' => $petColor,
        'status' => (string)($pet['status'] ?? 'available'),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    function syncDetailHeartButtons() {
      const favs = window.AdoptlyFavorites || null;
      const mainIcon = document.getElementById('icon-fav-heart');
      if (mainIcon && favs) {
        const isMainFav = favs.has(MAIN_PET_SNAPSHOT.name);
        mainIcon.classList.toggle('fill-current', isMainFav);
        mainIcon.classList.toggle('fill-none', !isMainFav);
      }
      document.querySelectorAll('[data-fav-pet]').forEach(btn => {
        const pName = btn.getAttribute('data-fav-pet') || '';
        const svg = btn.querySelector('svg');
        if (svg && favs) {
          const isFav = favs.has(pName);
          svg.classList.toggle('fill-current', isFav);
          svg.classList.toggle('fill-none', !isFav);
        }
      });
    }

    function toggleFavoritePet(petName, triggerBtn) {
      let snapshot = null;
      if (triggerBtn && triggerBtn.dataset && triggerBtn.dataset.petJson) {
        try {
          snapshot = JSON.parse(triggerBtn.dataset.petJson);
        } catch (e) {}
      } else if (petName && petName.toLowerCase() === String(MAIN_PET_SNAPSHOT.name || '').toLowerCase()) {
        snapshot = MAIN_PET_SNAPSHOT;
      }
      if (!snapshot) {
        snapshot = { name: petName || MAIN_PET_SNAPSHOT.name };
      }

      if (window.AdoptlyFavorites) {
        window.AdoptlyFavorites.toggle(snapshot);
        syncDetailHeartButtons();
      } else {
        const svg = triggerBtn ? triggerBtn.querySelector('svg') : document.getElementById('icon-fav-heart');
        if (svg) {
          const isFilled = svg.classList.contains('fill-current');
          svg.classList.toggle('fill-current', !isFilled);
          svg.classList.toggle('fill-none', isFilled);
        }
      }
    }

    document.addEventListener('click', (event) => {
      if (!(event.target instanceof Element)) return;
      const actionEl = event.target.closest('[data-action]');
      if (!actionEl) return;
      const action = actionEl.dataset.action;
      if (action === 'toggle-favorite') {
        toggleFavoritePet(actionEl.dataset.favPet || '', actionEl);
      } else if (action === 'share-pet') {
        sharePetProfile(actionEl.dataset.sharePet || '');
      } else if (action === 'select-photo') {
        setMainPhoto(actionEl.dataset.photoSrc || '', actionEl);
      }
    });

    document.addEventListener('DOMContentLoaded', () => {
      syncDetailHeartButtons();
      if (window.AdoptlyFavorites) {
        window.AdoptlyFavorites.onChange(syncDetailHeartButtons);
      }
    });

    // Share Profile Link
    function sharePetProfile(petName) {
      const url = window.location.href;
      if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        navigator.clipboard.writeText(url).then(() => {
          showShareToast();
        }).catch(() => {
          window.prompt('Copy this pet profile link:', url);
        });
      } else {
        window.prompt('Copy this pet profile link:', url);
      }
    }

    function showShareToast() {
      const toast = document.getElementById('share-toast');
      if (toast) {
        toast.classList.remove('hidden');
        setTimeout(() => toast.classList.add('hidden'), 2500);
      }
    }
  </script>
</body>
</html>
