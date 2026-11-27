<?php 
declare(strict_types=1);
header('Content-Type: text/html; charset=UTF-8'); 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/admin_helpers.php';
admin_require_login();
admin_require_permission('medical_records', 'Add / Edit Pet Listing');

$successMsg = '';
$errorMsg = '';

// Check which pet is being viewed/edited (support both ?edit_pet= and ?pet=; treat "new" as a blank creation form)
$editPetParam = trim((string)($_GET['edit_pet'] ?? ($_GET['pet'] ?? '')));
$isNewPet = (strtolower($editPetParam) === 'new');
$targetPetName = $isNewPet ? '' : ($editPetParam !== '' ? $editPetParam : 'Bella');

$savedParam = strtolower(trim((string)($_GET['saved'] ?? '')));
if ($savedParam !== '' && !$isNewPet) {
    if ($savedParam === 'draft') {
        $successMsg = 'Draft saved for "' . $targetPetName . '" (internal draft only — hidden from public pages until published).';
    } else {
        $successMsg = 'Pet listing for "' . $targetPetName . '" is now LIVE (' . ucfirst($savedParam) . ') and synchronized with the public directory!';
    }
} elseif (!empty($_GET['intake_saved']) && !$isNewPet) {
    $successMsg = 'Intake dossier for "' . $targetPetName . '" finalized and synced with public listings!';
}

// Helper function to resolve default dossier data by pet name & species
if (!function_exists('get_default_pet_dossier')) {
    function get_default_pet_dossier(string $name): array {
        if (!defined('ADOPTLY_PET_DATA_ONLY')) {
            define('ADOPTLY_PET_DATA_ONLY', true);
        }
        require_once dirname(__DIR__) . '/php/Browse_page.php';
        global $morePets;

        $matched = null;
        if (isset($morePets) && is_array($morePets)) {
            foreach ($morePets as $p) {
                if (strcasecmp(trim($p['name'] ?? ''), $name) === 0) {
                    $matched = $p;
                    break;
                }
            }
        }

        $type = $matched['type'] ?? 'Cat';
        $breed = $matched['breed'] ?? 'Domestic Short Hair Mix';
        $age = $matched['age'] ?? 'Adult';
        $gender = $matched['gender'] ?? 'Female';
        $location = db_normalize_ph_location($matched['location'] ?? 'Quezon City, Metro Manila') . ' - Central Shelter Branch PH-8812';
        $imgClean = !empty($matched['img']) ? ltrim(preg_replace('/^(?:\.\.\/)*photos\//', '', $matched['img']), '/') : '';
        $photoPath = $imgClean ? 'photos/' . $imgClean : 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg';

        // Species & Pet Specific Default Traits
        $lowerType = strtolower($type);
        $defaultTraits = 'Loyal, Playful, Friendly, Affectionate, Smart, Eager'; // Dogs default
        if ($lowerType === 'cat') {
            $defaultTraits = 'Playful, Affectionate, Curious, Gentle, Calm, Social';
        } elseif ($lowerType === 'rabbit') {
            $defaultTraits = 'Gentle, Quiet, Curious, Affectionate, Calm, Sweet';
        } elseif ($lowerType === 'bird') {
            $defaultTraits = 'Melodic, Social, Curious, Smart, Affectionate, Alert';
        } elseif ($lowerType === 'hamster') {
            $defaultTraits = 'Curious, Active, Gentle, Quiet, Playful, Adorable';
        }

        // Curated overrides
        if (strcasecmp($name, 'Bella') === 0) {
            $defaultTraits = 'Playful, Affectionate, Curious, Gentle, Calm, Social';
        } elseif (strcasecmp($name, 'Marley') === 0) {
            $defaultTraits = 'Affectionate, Playful, Loyal, Friendly, Gentle, Smart';
        } elseif (strcasecmp($name, 'Bobs') === 0) {
            $defaultTraits = 'Gentle, Calm, Curious, Quiet, Clean, Loving';
        } elseif (strcasecmp($name, 'Latte') === 0) {
            $defaultTraits = 'Melodic, Social, Curious, Smart, Affectionate, Alert';
        }

        return [
            'name' => $name,
            'type' => $type,
            'breed' => $breed,
            'age' => $age,
            'age_details' => $age,
            'gender' => $gender,
            'fee' => db_format_peso($matched['fee'] ?? 1500),
            'location' => $location,
            'coat' => 'Short Coat',
            'size' => (in_array($lowerType, ['cat', 'rabbit', 'bird', 'hamster'], true)) ? 'Small (2.5-4.5 kg)' : 'Medium (15-20 kg)',
            'house_trained' => 'Yes (Certified)',
            'spayed' => 'Yes (Surgical record verified)',
            'microchipped' => 'Yes (RFID scan confirmed)',
            'microchip_id' => '#MC-' . strtoupper(substr(md5($name), 0, 10)),
            'vaccinated' => 'Up to date (Fully Core)',
            'health_status' => 'Excellent - Cleared for immediate rehoming',
            'tagline' => 'Friendly, curious, and looking for a loving home. ' . $name . ' is ready to meet their forever family!',
            'bio' => $name . ' is a wonderful ' . strtolower($type) . ' awaiting adoption. Friendly, well-socialized, and in great health, ready to bring endless joy to your household.',
            'traits' => $defaultTraits,
            'trust_badges' => '{"vaccinated":1,"fiv_felv":1,"verified_shelter":1}',
            'photo' => $photoPath,
            'status' => 'available',
        ];
    }
}

// Handle POST dossier publication / saving
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $resolveOrSeedAjaxPet = static function (string $petName, string $originalName = ''): ?array {
        $cleanName = trim($petName);
        if ($cleanName === '' || strtolower($cleanName) === 'new') {
            return null;
        }
        $existing = null;
        $origClean = trim($originalName);
        if ($origClean !== '' && strtolower($origClean) !== 'new') {
            $existing = db_get_pet_listing($origClean);
        }
        if (!$existing) {
            $existing = db_get_pet_listing($cleanName);
        }
        if (!$existing) {
            // Auto-seed catalog pet into pet_listings so AJAX edits persist to MySQL immediately
            $seeded = get_default_pet_dossier($cleanName);
            $postedType = trim((string)($_POST['type'] ?? ''));
            $postedBreed = trim((string)($_POST['breed'] ?? ''));
            if ($postedType !== '') {
                $seeded['type'] = $postedType;
            }
            if ($postedBreed !== '') {
                $seeded['breed'] = $postedBreed;
            }
            if (db_save_pet_listing($seeded)) {
                $existing = db_get_pet_listing($cleanName) ?: $seeded;
            } else {
                $existing = $seeded;
            }
        }
        return $existing;
    };

    // Check if media upload requested
    if (isset($_POST['ajax_action']) && $_POST['ajax_action'] === 'upload_media') {
        header('Content-Type: application/json; charset=UTF-8');
        $petName = trim((string)($_POST['pet_name'] ?? ''));
        $originalName = trim((string)($_POST['original_name'] ?? ''));
        $isTemporaryName = ($petName === '' || strtolower($petName) === 'new');
        $target = trim((string)($_POST['target'] ?? 'slot'));
        $slotIndex = max(0, min(3, (int)($_POST['slot_index'] ?? 0)));

        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'error' => 'File upload error code: ' . ($_FILES['file']['error'] ?? 'missing')]);
            exit;
        }

        $f = $_FILES['file'];
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            echo json_encode(['success' => false, 'error' => 'Invalid image format. Allowed: JPG, PNG, WEBP, GIF']);
            exit;
        }

        $uploadDir = dirname(__DIR__) . '/uploads/application-photos';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $safePet = $isTemporaryName ? 'pending' : (preg_replace('/[^a-zA-Z0-9_-]/', '_', strtolower($petName)) ?: 'pet');
        $uniqueName = 'pet_' . $safePet . '_' . time() . '_' . substr(md5(uniqid('', true)), 0, 6) . '.' . $ext;
        $destPath = $uploadDir . '/' . $uniqueName;
        $relPath = 'uploads/application-photos/' . $uniqueName;

        if (!move_uploaded_file($f['tmp_name'], $destPath)) {
            echo json_encode(['success' => false, 'error' => 'Failed to move uploaded file']);
            exit;
        }

        $existing = $isTemporaryName ? null : $resolveOrSeedAjaxPet($petName, $originalName);

        if ($target === 'hero') {
            $saved = true;
            if ($existing) {
                $existing['photo'] = $relPath;
                $saved = db_save_pet_listing($existing);
            }
            echo json_encode(['success' => (bool)$saved, 'target' => 'hero', 'photo' => $relPath, 'pet' => $petName, 'deferred' => !$existing]);
            exit;
        } else {
            if ($existing) {
                $currentGallery = db_get_pet_gallery_photos((string)($existing['name'] ?? $petName), $existing);
                $placedIdx = ($slotIndex < count($currentGallery)) ? $slotIndex : min(3, count($currentGallery));
                $currentGallery[$placedIdx] = $relPath;
                $currentGallery = array_slice(array_values($currentGallery), 0, 4);
                $existing['gallery_photos'] = json_encode($currentGallery);
                $saved = db_save_pet_listing($existing);
                echo json_encode([
                    'success' => (bool)$saved,
                    'target' => 'slot',
                    'slot_index' => $placedIdx,
                    'photo' => $relPath,
                    'gallery' => $currentGallery,
                    'pet' => $petName
                ]);
                exit;
            }
            echo json_encode([
                'success' => true,
                'target' => 'slot',
                'slot_index' => $slotIndex,
                'photo' => $relPath,
                'deferred' => true,
                'pet' => $petName
            ]);
            exit;
        }
    }

    // Check if gallery save requested
    if (isset($_POST['ajax_action']) && $_POST['ajax_action'] === 'save_gallery') {
        header('Content-Type: application/json; charset=UTF-8');
        $petName = trim((string)($_POST['pet_name'] ?? ''));
        $originalName = trim((string)($_POST['original_name'] ?? ''));
        $galleryJson = trim((string)($_POST['gallery_photos'] ?? '[]'));
        if ($petName === '' || strtolower($petName) === 'new') {
            echo json_encode(['success' => true, 'deferred' => true, 'gallery' => json_decode($galleryJson, true)]);
            exit;
        }

        $existing = $resolveOrSeedAjaxPet($petName, $originalName);
        if (!$existing) {
            echo json_encode(['success' => false, 'error' => 'Could not resolve pet record']);
            exit;
        }
        $existing['gallery_photos'] = $galleryJson;
        $saved = db_save_pet_listing($existing);
        echo json_encode(['success' => (bool)$saved, 'pet' => $petName, 'gallery' => json_decode($galleryJson, true)]);
        exit;
    }

    if (isset($_POST['ajax_action']) && $_POST['ajax_action'] === 'save_badges') {
        header('Content-Type: application/json; charset=UTF-8');
        $petName = trim((string)($_POST['pet_name'] ?? ''));
        $originalName = trim((string)($_POST['original_name'] ?? ''));
        $badgesJson = trim((string)($_POST['trust_badges'] ?? ''));
        if ($petName === '' || strtolower($petName) === 'new') {
            echo json_encode(['success' => true, 'deferred' => true]);
            exit;
        }

        $existing = $resolveOrSeedAjaxPet($petName, $originalName);
        if (!$existing) {
            echo json_encode(['success' => false, 'error' => 'Could not resolve pet record']);
            exit;
        }
        $prevBadges = !empty($existing['trust_badges']) ? json_decode((string)$existing['trust_badges'], true) : [];
        $newBadges = json_decode($badgesJson, true);
        if (is_array($prevBadges) && is_array($newBadges) && !isset($newBadges['suitability_notes']) && isset($prevBadges['suitability_notes'])) {
            $newBadges['suitability_notes'] = $prevBadges['suitability_notes'];
            $badgesJson = json_encode($newBadges, JSON_UNESCAPED_UNICODE);
        }
        $existing['trust_badges'] = $badgesJson;
        $saved = db_save_pet_listing($existing);
        echo json_encode(['success' => (bool)$saved, 'pet' => $petName, 'trust_badges' => $badgesJson]);
        exit;
    }

    if (isset($_POST['ajax_action']) && $_POST['ajax_action'] === 'save_traits') {
        header('Content-Type: application/json; charset=UTF-8');
        $petName = trim((string)($_POST['pet_name'] ?? ''));
        $originalName = trim((string)($_POST['original_name'] ?? ''));
        $traits = trim((string)($_POST['traits'] ?? ''));
        if ($petName === '' || strtolower($petName) === 'new') {
            echo json_encode(['success' => true, 'deferred' => true, 'traits' => $traits]);
            exit;
        }

        $existing = $resolveOrSeedAjaxPet($petName, $originalName);
        if (!$existing) {
            echo json_encode(['success' => false, 'error' => 'Could not resolve pet record']);
            exit;
        }
        $existing['traits'] = $traits;
        $saved = db_save_pet_listing($existing);
        echo json_encode(['success' => (bool)$saved, 'pet' => $petName, 'traits' => $traits]);
        exit;
    }
    $petName = trim((string)($_POST['pet_name'] ?? ''));
    if ($petName === '' || strtolower($petName) === 'new') {
        $errorMsg = 'Please provide a valid pet name (cannot be empty or "new").';
    } else {
        $action = strtolower(trim((string)($_POST['form_action'] ?? 'publish')));
        $postedStatus = strtolower(trim((string)($_POST['status'] ?? 'available')));
        if ($action === 'draft') {
            $status = 'draft';
        } else {
            // Clicking "Publish Pet Listing" must never leave the pet hidden in draft status
            $status = ($postedStatus === '' || $postedStatus === 'draft') ? 'available' : $postedStatus;
        }
        
        $feeRaw = trim((string)($_POST['fee'] ?? '1500.00'));
        $feeFormatted = db_format_peso($feeRaw !== '' ? $feeRaw : 1500);
        $originalName = trim((string)($_POST['original_name'] ?? ''));
        $petId = (int)($_POST['pet_id'] ?? 0);
        $medicalNotes = trim((string)($_POST['medical_notes'] ?? ''));
        $suitabilityNotes = trim((string)($_POST['suitability_notes'] ?? ''));
        $trustBadgesPayload = [
            'vaccinated' => isset($_POST['badge_vaccinated']) ? 1 : 0,
            'fiv_felv' => isset($_POST['badge_fiv_felv']) ? 1 : 0,
            'verified_shelter' => isset($_POST['badge_verified_shelter']) ? 1 : 0,
        ];
        if ($suitabilityNotes !== '') {
            $trustBadgesPayload['suitability_notes'] = $suitabilityNotes;
        }
        
        $data = [
            'id' => $petId,
            'original_name' => $originalName,
            'name' => $petName,
            'type' => trim((string)($_POST['type'] ?? 'Cat')),
            'breed' => trim((string)($_POST['breed'] ?? 'Domestic Short Hair Mix')),
            'age' => trim((string)($_POST['age'] ?? 'Kitten (<1 yr)')),
            'age_details' => trim((string)($_POST['age_details'] ?? '6 months')),
            'gender' => trim((string)($_POST['gender'] ?? 'Female')),
            'fee' => $feeFormatted,
            'location' => db_normalize_ph_location(trim((string)($_POST['location'] ?? 'Quezon City, Metro Manila - Central Shelter Branch PH-8812'))),
            'coat' => trim((string)($_POST['coat'] ?? 'Short Coat')),
            'color' => strtolower(trim((string)($_POST['color'] ?? 'mixed'))) ?: 'mixed',
            'size' => trim((string)($_POST['size'] ?? 'Medium (4 kg)')),
            'good_with' => isset($_POST['good_with']) && is_array($_POST['good_with']) ? $_POST['good_with'] : [],
            'house_trained' => trim((string)($_POST['house_trained'] ?? 'Yes (Litterbox certified)')),
            'spayed' => trim((string)($_POST['spayed'] ?? 'Yes (Surgical record verified)')),
            'microchipped' => trim((string)($_POST['microchipped'] ?? 'Yes (RFID scan confirmed)')),
            'microchip_id' => trim((string)($_POST['microchip_id'] ?? '#MC-985141002384192')),
            'vaccinated' => trim((string)($_POST['vaccinated'] ?? 'Up to date (Fully Core)')),
            'health_status' => trim((string)($_POST['health_status'] ?? 'Excellent - Cleared for immediate rehoming')),
            'tagline' => trim((string)($_POST['tagline'] ?? '')),
            'bio' => trim((string)($_POST['bio'] ?? '')),
            'traits' => trim((string)($_POST['traits'] ?? 'Playful, Affectionate, Curious, Gentle, Calm, Social')),
            'trust_badges' => json_encode($trustBadgesPayload, JSON_UNESCAPED_UNICODE),
            'gallery_photos' => trim((string)($_POST['gallery_photos'] ?? '[]')),
            'photo' => trim((string)($_POST['photo'] ?? '')),
            'medical_notes' => $medicalNotes,
            'status' => $status,
        ];
        
        $saved = db_save_pet_listing($data);
        if ($saved) {
            if (!headers_sent()) {
                header('Location: ADD_PET_LISTING.php?edit_pet=' . rawurlencode($petName) . '&saved=' . rawurlencode($status));
                exit;
            }
            $isNewPet = false;
            $targetPetName = $petName;
            $successMsg = ($status === 'draft')
                ? 'Draft saved for "' . $petName . '" (internal draft only — hidden from public pages until published).'
                : 'Pet listing for "' . $petName . '" is now LIVE (' . ucfirst($status) . ') and synchronized with public directory!';
        } else {
            $errorMsg = 'Could not save pet listing to database.';
        }
    }
}

// Ensure default listings are seeded if bella requested
$dossier = (!$isNewPet && $targetPetName !== '') ? db_get_pet_listing($targetPetName) : null;
if (!$isNewPet && !$dossier && strcasecmp($targetPetName, 'Bella') === 0) {
    try {
        $pdo = db_get_connection();
        db_ensure_default_pet_listings($pdo);
        $dossier = db_get_pet_listing('Bella');
    } catch (Throwable $e) {}
}

// If pet not yet customized in database, pre-fill with species-accurate defaults from public catalog
if (!$isNewPet && !$dossier && $targetPetName !== '') {
    $dossier = get_default_pet_dossier($targetPetName);
}

// Build unified pet list for Pet Selector dropdown
$allPetOptions = [];
$dbListings = db_get_all_pet_listings();
foreach ($dbListings as $dbl) {
    $n = trim((string)($dbl['name'] ?? ''));
    if ($n !== '') {
        $allPetOptions[strtolower($n)] = [
            'name' => $n,
            'type' => $dbl['type'] ?? 'Pet',
            'source' => 'Customized in Database'
        ];
    }
}
if (!defined('ADOPTLY_PET_DATA_ONLY')) {
    define('ADOPTLY_PET_DATA_ONLY', true);
}
require_once dirname(__DIR__) . '/php/Browse_page.php';
if (isset($morePets) && is_array($morePets)) {
    foreach ($morePets as $p) {
        $n = trim((string)($p['name'] ?? ''));
        if ($n !== '' && !isset($allPetOptions[strtolower($n)])) {
            $allPetOptions[strtolower($n)] = [
                'name' => $n,
                'type' => $p['type'] ?? 'Pet',
                'source' => 'Shelter Catalog'
            ];
        }
    }
}
uasort($allPetOptions, fn($a, $b) => strcasecmp($a['name'], $b['name']));

// Defaults for existing dossier or blank new pet
$blankPetPlaceholder = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 400 300'%3E%3Crect width='400' height='300' fill='%23F4EFEA'/%3E%3Ccircle cx='200' cy='125' r='34' fill='%23E05A4F' opacity='0.18'/%3E%3Ctext x='200' y='133' font-family='sans-serif' font-size='26' text-anchor='middle' fill='%23E05A4F'%3E%F0%9F%90%BE%3C/text%3E%3Ctext x='200' y='188' font-family='sans-serif' font-size='14' font-weight='600' text-anchor='middle' fill='%23666666'%3EUpload Pet Hero Photo%3C/text%3E%3C/svg%3E";
if ($isNewPet) {
    $curPetId = 0;
    $curOriginalName = '';
    $curName = '';
    $curType = 'Cat';
    $curBreed = '';
    $curAge = 'Adult (3-8 yrs)';
    $curAgeDetails = '';
    $curGender = 'Female';
    $curFee = db_format_peso(1500);
    $curFeeNum = '1500.00';
    $curStatus = 'available';
    $curLocation = 'Quezon City, Metro Manila - Central Shelter Branch PH-8812';
    $curCoat = 'Short Coat';
    $curColor = 'mixed';
    $curSize = 'Medium (4 kg)';
    $curGoodWith = ['cat', 'dog', 'children'];
    $curHouseTrained = 'Yes';
    $curSpayed = 'Yes';
    $curMicrochipped = 'Yes';
    $curMicrochipId = '#MC-' . strtoupper(substr(md5((string)microtime(true)), 0, 10));
    $curVaccinated = 'Up to date (Fully Core)';
    $curHealthStatus = 'Excellent - Cleared for immediate rehoming';
    $curTagline = '';
    $curBio = '';
    $curTraits = 'Playful, Affectionate, Curious, Gentle';
    $curMedicalNotes = '';
    $curPhoto = '';
    $curGallery = [];
} else {
    $curPetId = (int)($dossier['id'] ?? 0);
    $curName = $dossier['name'] ?? ($targetPetName ?: 'Bella');
    $curOriginalName = $curName;
    $curType = $dossier['type'] ?? 'Cat';
    $curBreed = $dossier['breed'] ?? 'Domestic Short Hair Mix';
    $curAge = $dossier['age'] ?? 'Kitten (<1 yr)';
    $curAgeDetails = $dossier['age_details'] ?? '6 months';
    $curGender = $dossier['gender'] ?? 'Female';
    $curFee = db_format_peso($dossier['fee'] ?? 1500);
    $curFeeNum = preg_replace('/[^0-9.]/', '', $curFee) ?: '1500.00';
    $curStatus = $dossier['status'] ?? 'available';
    $curLocation = db_normalize_ph_location($dossier['location'] ?? 'Quezon City, Metro Manila - Central Shelter Branch PH-8812');
    $curCoat = $dossier['coat'] ?? 'Short Coat';
    $catalogSeedMatch = null;
    if (isset($morePets) && is_array($morePets)) {
        foreach ($morePets as $mpItem) {
            if (strcasecmp((string)($mpItem['name'] ?? ''), (string)$curName) === 0) {
                $catalogSeedMatch = $mpItem;
                break;
            }
        }
    }
    $curColor = strtolower(trim((string)($dossier['color'] ?? ($catalogSeedMatch['color'] ?? 'mixed')))) ?: 'mixed';
    $curSize = $dossier['size'] ?? 'Medium (4 kg)';
    $rawGoodWithVal = $dossier['good_with'] ?? ($dossier['goodWith'] ?? ($catalogSeedMatch['goodWith'] ?? ['cat', 'dog']));
    if (is_array($rawGoodWithVal)) {
        $curGoodWith = array_values(array_unique(array_filter(array_map(static fn($x) => strtolower(trim((string)$x)), $rawGoodWithVal))));
    } else {
        $curGoodWith = array_values(array_unique(array_filter(array_map(static fn($x) => strtolower(trim((string)$x)), preg_split('/[,|]/', (string)$rawGoodWithVal) ?: []))));
    }
    $curHouseTrained = $dossier['house_trained'] ?? 'Yes (Litterbox certified)';
    $curSpayed = $dossier['spayed'] ?? 'Yes (Surgical record verified)';
    $curMicrochipped = $dossier['microchipped'] ?? 'Yes (RFID scan confirmed)';
    $curMicrochipId = $dossier['microchip_id'] ?? '#MC-985141002384192';
    $curVaccinated = $dossier['vaccinated'] ?? 'Up to date (Fully Core)';
    $curHealthStatus = $dossier['health_status'] ?? 'Excellent - Cleared for immediate rehoming';
    $curTagline = $dossier['tagline'] ?? '';
    $curBio = $dossier['bio'] ?? '';
    $curTraits = $dossier['traits'] ?? 'Playful, Affectionate, Curious, Gentle, Calm, Social';
    $curMedicalNotes = (string)($dossier['medical_notes'] ?? '');
    $curPhoto = !empty($dossier['photo']) ? (string)$dossier['photo'] : db_resolve_pet_photo($curName, false);
    $curGallery = db_get_pet_gallery_photos($curName, $dossier);
}

// Compute mutually exclusive age option key so "Young Adult" never matches both Young and Adult
$curAgeLow = strtolower($curAge);
if (str_contains($curAgeLow, 'puppy')) {
    $selectedAgeKey = 'Puppy (<1 yr)';
} elseif (str_contains($curAgeLow, 'kitten') || str_contains($curAgeLow, '<1') || str_contains($curAgeLow, '< 1')) {
    $selectedAgeKey = 'Kitten (<1 yr)';
} elseif (str_contains($curAgeLow, 'young')) {
    $selectedAgeKey = 'Young (1-3 yrs)';
} elseif (str_contains($curAgeLow, 'senior') || str_contains($curAgeLow, 'old') || str_contains($curAgeLow, '7+') || str_contains($curAgeLow, '8+')) {
    $selectedAgeKey = 'Senior (8+ yrs)';
} else {
    $selectedAgeKey = 'Adult (3-8 yrs)';
}

// Helper to format admin relative image paths
if (!function_exists('resolve_admin_img_src')) {
    function resolve_admin_img_src(string $path): string {
        $clean = trim($path);
        if ($clean === '' || str_starts_with($clean, 'http') || str_starts_with($clean, 'data:')) {
            return $clean;
        }
        return str_starts_with($clean, '../') ? $clean : '../' . ltrim($clean, '/');
    }
}

$heroPreviewSrc = $curPhoto !== '' ? resolve_admin_img_src($curPhoto) : $blankPetPlaceholder;

// Compute hero photo file info
$heroFsPath = $curPhoto !== '' ? (dirname(__DIR__) . '/' . ltrim(preg_replace('/^(?:\.\.\/)+/', '', $curPhoto), '/')) : '';
$heroBasename = $curPhoto !== '' ? (basename($curPhoto) ?: 'hero-portrait.jpg') : 'No photo uploaded yet';
$heroSizeFormatted = $curPhoto !== '' ? '2.4 MB' : '—';
$heroDimFormatted = $curPhoto !== '' ? '1920 × 1280px' : 'Upload JPG/PNG';
if ($heroFsPath !== '' && is_file($heroFsPath)) {
    $sz = filesize($heroFsPath);
    $heroSizeFormatted = ($sz >= 1048576) ? number_format($sz / 1048576, 1) . ' MB' : number_format($sz / 1024, 0) . ' KB';
    $dims = @getimagesize($heroFsPath);
    if ($dims) {
        $heroDimFormatted = $dims[0] . ' × ' . $dims[1] . 'px';
    }
}

// Health Verifications & Trust Badges state
$rawTrustBadges = $dossier['trust_badges'] ?? null;
if (!empty($rawTrustBadges)) {
    $decodedBadges = is_array($rawTrustBadges) ? $rawTrustBadges : json_decode((string)$rawTrustBadges, true);
    $trustBadges = is_array($decodedBadges) ? $decodedBadges : [];
} else {
    $trustBadges = ['vaccinated' => 1, 'fiv_felv' => 1, 'verified_shelter' => 1];
}
$badgeVaccinated = !empty($trustBadges['vaccinated']);
$badgeFivFelv = !empty($trustBadges['fiv_felv']);
$badgeVerifiedShelter = !empty($trustBadges['verified_shelter']);
$curSuitabilityNotes = $isNewPet ? '' : trim((string)($trustBadges['suitability_notes'] ?? ''));
$addPetAlertBadgeCount = function_exists('get_admin_alert_badge_count') ? get_admin_alert_badge_count() : 0;
$addPetCanOpenStaff = admin_can_access_page('STAFF_ACCESS_AND_ROLE_PERMISSION.php');
$addPetProfileHref = $addPetCanOpenStaff ? 'STAFF_ACCESS_AND_ROLE_PERMISSION.php' : 'v1_dashboard.php#my-access';
?>
<!DOCTYPE html>

<html lang="en"><head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Adoptly Admin Portal - Add New Pet</title>
<link href="../assets/vendor/fonts/fonts.css" rel="stylesheet"/>
<link href="../assets/vendor/fonts/material-symbols.css" rel="stylesheet"/>
<script src="../assets/vendor/tailwindcss.js"></script>
<script id="tailwind-config">
    tailwind.config = {
      darkMode: "class",
      theme: {
        extend: {
          colors: {
            "outline-variant": "#E5E5E5",
            "surface-variant": "#F7E9D7",
            "primary-container": "#d44f44",
            "on-primary-container": "#FFFFFF",
            "secondary-fixed": "#F7E9D7",
            "on-background": "#1F1F1F",
            "on-tertiary-fixed": "#1F1F1F",
            "on-primary": "#ffffff",
            "tertiary-fixed-dim": "#F7E9D7",
            "surface-container-highest": "#EAEAEA",
            "primary-fixed": "#FFE1DD",
            "background": "#F2F2F2",
            "on-secondary-fixed": "#1F1F1F",
            "secondary": "#666666",
            "on-tertiary-fixed-variant": "#666666",
            "on-error-container": "#FFFFFF",
            "on-secondary-container": "#1F1F1F",
            "on-surface-variant": "#666666",
            "on-tertiary-container": "#1F1F1F",
            "on-error": "#ffffff",
            "on-surface": "#1F1F1F",
            "error": "#E53935",
            "surface-container": "#F2F2F2",
            "on-primary-fixed": "#1F1F1F",
            "primary": "#E05A4F",
            "inverse-primary": "#FFE1DD",
            "surface-container-low": "#FAFAFA",
            "surface-bright": "#FFFFFF",
            "on-secondary": "#ffffff",
            "inverse-on-surface": "#F2F2F2",
            "surface": "#FFFFFF",
            "primary-fixed-dim": "#FFE1DD",
            "secondary-container": "#FFE1DD",
            "on-secondary-fixed-variant": "#666666",
            "tertiary-fixed": "#F7E9D7",
            "outline": "#D1D1D1",
            "on-primary-fixed-variant": "#E05A4F",
            "surface-container-high": "#ECECEC",
            "tertiary-container": "#F7E9D7",
            "surface-dim": "#E5E5E5",
            "on-tertiary": "#1F1F1F",
            "surface-tint": "#E05A4F",
            "surface-container-lowest": "#FFFFFF",
            "tertiary": "#666666",
            "inverse-surface": "#1F1F1F",
            "error-container": "#E53935",
            "secondary-fixed-dim": "#F7E9D7"
          },
          borderRadius: {
            "DEFAULT": "0.25rem",
            "lg": "0.375rem",
            "xl": "0.5rem",
            "full": "9999px"
          },
          spacing: {
            "margin": "1rem",
            "space-lg": "1rem",
            "space-xs": "0.25rem",
            "margin-desktop": "2rem",
            "space-sm": "0.5rem",
            "space-xl": "1.5rem",
            "space-md": "0.75rem",
            "gutter-desktop": "1.5rem",
            "gutter": "1rem"
          },
          fontFamily: {
            "sans": ["Poppins", "sans-serif"],
            "code-num": ["JetBrains Mono", "monospace"],
            "body-md": ["Poppins", "sans-serif"],
            "headline-lg": ["Poppins", "sans-serif"],
            "headline-md": ["Poppins", "sans-serif"],
            "body-lg": ["Poppins", "sans-serif"],
            "headline-lg-mobile": ["Poppins", "sans-serif"],
            "body-sm": ["Poppins", "sans-serif"],
            "label-sm": ["Poppins", "sans-serif"],
            "headline-xl": ["Poppins", "sans-serif"],
            "headline-sm": ["Poppins", "sans-serif"],
            "label-md": ["Poppins", "sans-serif"]
          },
          fontSize: {
            "code-num": ["12px", { lineHeight: "16px", fontWeight: "500" }],
            "body-md": ["14px", { lineHeight: "20px", fontWeight: "400" }],
            "headline-lg": ["24px", { lineHeight: "32px", letterSpacing: "-0.015em", fontWeight: "600" }],
            "headline-md": ["18px", { lineHeight: "24px", letterSpacing: "-0.01em", fontWeight: "600" }],
            "body-lg": ["16px", { lineHeight: "24px", fontWeight: "400" }],
            "headline-lg-mobile": ["20px", { lineHeight: "28px", letterSpacing: "-0.01em", fontWeight: "600" }],
            "body-sm": ["13px", { lineHeight: "18px", fontWeight: "400" }],
            "label-sm": ["11px", { lineHeight: "14px", letterSpacing: "0.04em", fontWeight: "600" }],
            "headline-xl": ["30px", { lineHeight: "38px", letterSpacing: "-0.02em", fontWeight: "700" }],
            "headline-sm": ["15px", { lineHeight: "20px", fontWeight: "600" }],
            "label-md": ["12px", { lineHeight: "16px", letterSpacing: "0.02em", fontWeight: "600" }]
          }
        }
      }
    };
  </script>
<style>
    html, body {
      margin: 0;
      padding: 0;
      font-family: 'Poppins', sans-serif;
      background-color: #F2F2F2;
      color: #1F1F1F;
      opacity: 1 !important;
      visibility: visible !important;
    }
    dialog:modal {
      overscroll-behavior: contain;
    }
    dialog::backdrop {
      background-color: rgba(15, 23, 42, 0.58);
      backdrop-filter: blur(2px);
      overflow: hidden;
      overscroll-behavior: contain;
    }
    #bioFormatToolbar button {
      min-inline-size: 26px;
      min-block-size: 26px;
    }
    #bioFormatToolbar button[aria-pressed="true"] {
      background-color: #FFE1DD;
      color: #E05A4F;
      box-shadow: inset 0 0 0 1px #E05A4F;
    }
    #bioFormatToolbar button:focus-visible {
      outline: 2px solid #E05A4F;
      outline-offset: 2px;
    }
    .material-symbols-outlined {
      font-family: 'Material Symbols Outlined' !important;
      font-weight: normal;
      font-style: normal;
      font-size: 24px;
      line-height: 1;
      letter-spacing: normal;
      text-transform: none;
      display: inline-block;
      white-space: nowrap;
      word-wrap: normal;
      direction: ltr;
      -webkit-font-feature-settings: 'liga';
      -webkit-font-smoothing: antialiased;
    }
    ::-webkit-scrollbar {
      display: none;
    }
  </style>
</head>
<body class="bg-background font-body-md text-body-md text-on-surface antialiased w-full min-h-screen">
<!-- Persistent Left Sidebar Navigation -->
<?php require __DIR__ . '/admin_sidebar.php'; ?>
<!-- Main Content Wrap -->
<div class="pl-64 w-full min-w-0">
<!-- Top Header -->
<header class="fixed top-0 left-64 right-0 h-14 bg-surface-container-lowest border-b border-outline-variant z-40 px-gutter-desktop flex items-center justify-between">
<div class="flex items-center gap-space-sm">
<span class="font-label-sm text-label-sm text-secondary uppercase font-semibold">Admin Portal</span>
<span class="material-symbols-outlined text-[14px] text-secondary">chevron_right</span>
<span class="font-label-sm text-label-sm text-on-surface font-bold">Add / Edit Pet Listing</span>
</div>
<div class="flex items-center gap-space-lg">
<form action="ADOPTION_REVIEW_V1.php" method="GET" class="relative flex items-center">
<span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">search</span>
<input name="search" class="w-80 h-[34px] pl-9 pr-12 rounded bg-surface border border-outline-variant font-body-sm text-body-sm text-on-surface placeholder:text-secondary focus:outline-none focus:border-primary" placeholder="Search pets, applications, users..." type="text"/>
<div class="absolute right-2.5 px-1 py-0.2 rounded border border-outline-variant bg-surface-container-low font-code-num text-[10px] text-secondary select-none">⌘K</div>
</form>
<div class="flex items-center gap-space-xs">
<button onclick="window.location.href='alert_notif.php'" class="relative p-1.5 rounded hover:bg-surface-container-low text-secondary transition-colors" title="Notifications" type="button">
<span class="material-symbols-outlined text-[20px]">notifications</span>
<?php if ($addPetAlertBadgeCount > 0): ?>
<span class="absolute top-1 right-1 w-4 h-4 bg-error text-on-error font-code-num text-[10px] font-bold rounded-full flex items-center justify-center leading-none"><?= (int)$addPetAlertBadgeCount ?></span>
<?php endif; ?>
</button>
<button onclick="window.location.href='alert_notif.php'" class="p-1.5 rounded hover:bg-surface-container-low text-secondary transition-colors" title="Help &amp; Support" type="button">
<span class="material-symbols-outlined text-[20px]">help</span>
</button>
</div>
<div class="h-6 w-px bg-outline-variant"></div>
<div onclick="window.location.href='<?= htmlspecialchars($addPetProfileHref, ENT_QUOTES, 'UTF-8') ?>'" class="flex items-center gap-space-sm pl-space-xs cursor-pointer select-none" title="<?= $addPetCanOpenStaff ? 'Staff Access Settings' : 'Active Staff Profile' ?>">
<div class="w-8 h-8 rounded-full bg-primary flex items-center justify-center">
<span class="material-symbols-outlined text-on-primary text-[18px]">person</span>
</div>
<div class="flex flex-col">
<span class="font-label-md text-label-md text-on-surface font-semibold leading-tight"><?= htmlspecialchars(get_current_admin_name()) ?></span>
<span class="font-label-sm text-label-sm text-secondary leading-tight"><?= htmlspecialchars(get_current_admin_role()) ?></span>
</div>
<span class="material-symbols-outlined text-[16px] text-secondary">arrow_drop_down</span>
</div>
</div>
</header>
<!-- Main Content Area -->
<main class="w-full pt-14 px-gutter-desktop pb-margin-desktop bg-background min-h-screen">
<div class="flex flex-col w-full max-w-7xl mx-auto">
<!-- Top Command & Action Bar -->
<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-space-md pb-space-lg pt-4">
<div class="flex flex-col gap-1">
<div class="flex items-center gap-space-xs font-label-sm text-label-sm text-secondary">
<a href="v1_dashboard.php" class="hover:text-primary transition-colors">Admin Portal</a>
<span class="material-symbols-outlined text-[14px]">chevron_right</span>
<a href="PET_LISTING_V1.php" class="hover:text-primary transition-colors">Pet Management</a>
<span class="material-symbols-outlined text-[14px]">chevron_right</span>
<a href="PET_LISTING_V1.php" class="hover:text-primary transition-colors">Pet Listings</a>
<span class="material-symbols-outlined text-[14px]">chevron_right</span>
<span class="text-primary font-bold">Add New Pet</span>
</div>
<h1 class="font-headline-xl text-headline-xl text-on-surface tracking-tight font-bold">Add New Pet / Dossier &amp; Listing</h1>
<p class="font-body-sm text-body-sm text-secondary max-w-2xl">
              Register intake records, configure public listing parameters, upload clinical badges, and publish to the live adoption directory.
            </p>
<div class="mt-2.5 flex flex-wrap items-center gap-2.5">
  <div class="inline-flex items-center gap-2 bg-surface-container-lowest border border-outline-variant px-3 py-1.5 rounded-lg shadow-2xs">
    <span class="material-symbols-outlined text-[18px] text-primary">pets</span>
    <label for="pet_selector" class="font-label-sm text-label-sm font-semibold text-secondary whitespace-nowrap">Editing Pet:</label>
    <select id="pet_selector" onchange="window.location.href='ADD_PET_LISTING.php?edit_pet=' + encodeURIComponent(this.value)" class="bg-transparent font-label-md text-label-md font-bold text-on-surface focus:outline-none cursor-pointer pr-2">
      <?php if ($isNewPet): ?>
        <option value="new" selected>— New Blank Pet Dossier —</option>
      <?php endif; ?>
      <?php foreach ($allPetOptions as $opt): ?>
        <option value="<?= htmlspecialchars($opt['name']) ?>" <?= (!$isNewPet && strcasecmp($curName, $opt['name']) === 0) ? 'selected' : '' ?>>
          <?= htmlspecialchars($opt['name']) ?> (<?= htmlspecialchars($opt['type']) ?>) - <?= $opt['source'] ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <a href="ADD_PET_LISTING.php?edit_pet=new" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-label-sm text-label-sm font-semibold bg-surface-container-low hover:bg-surface-container border border-outline-variant text-secondary hover:text-on-surface transition-colors shadow-2xs" title="Create a brand new blank pet listing">
    <span class="material-symbols-outlined text-[16px]">add_circle</span>
    <span>New Blank Pet</span>
  </a>
</div>
</div>
<div class="flex items-center gap-space-sm self-start lg:self-center">
<button type="submit" name="form_action" value="draft" form="petListingForm" class="h-[34px] px-3.5 rounded bg-surface-container-lowest border border-outline-variant text-secondary hover:text-on-surface hover:bg-surface-container-low font-label-md text-label-md flex items-center gap-1.5 transition-colors shadow-xs" title="Save Pet Dossier as Internal Draft">
<span class="material-symbols-outlined text-[18px]">save</span>
<span>Save as Draft</span>
</button>
<a id="top_preview_profile_link" href="../Pet_details.php?pet=<?= rawurlencode($curName) ?>" target="_blank" class="h-[34px] px-3.5 rounded bg-surface-container-lowest border border-outline-variant text-secondary hover:text-on-surface hover:bg-surface-container-low font-label-md text-label-md flex items-center gap-1.5 transition-colors shadow-xs" title="Preview Live Public Profile">
<span class="material-symbols-outlined text-[18px]">open_in_new</span>
<span>Preview Public Profile</span>
</a>
<button type="submit" name="form_action" value="publish" form="petListingForm" class="h-[34px] px-4 rounded bg-primary hover:bg-[#d44f44] text-on-primary font-label-md text-label-md flex items-center gap-1.5 transition-colors shadow-xs font-semibold" title="Publish and Synchronize with Live Pet Details">
<span class="material-symbols-outlined text-[18px]">check_circle</span>
<span>Publish Pet Listing</span>
</button>
</div>
</div>
<?php if ($successMsg !== ''): ?>
<div class="mb-4 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-xs">
  <div class="flex items-center gap-2.5">
    <span class="material-symbols-outlined text-[22px] text-emerald-600">check_circle</span>
    <span class="font-body-sm text-[13px] font-semibold"><?= htmlspecialchars($successMsg) ?></span>
  </div>
  <div class="flex items-center gap-2 flex-wrap">
    <?php if (strtolower((string)$curStatus) !== 'draft'): ?>
    <a href="../Html/Browse_page.html" target="_blank" class="px-3 py-1.5 rounded bg-white border border-emerald-300 text-emerald-800 hover:bg-emerald-100 font-label-sm text-[12px] font-medium transition-colors flex items-center gap-1">
      <span>View on Browse Pets</span>
      <span class="material-symbols-outlined text-[14px]">storefront</span>
    </a>
    <?php endif; ?>
    <a href="../Pet_details.php?pet=<?= rawurlencode($curName) ?>" target="_blank" class="px-3 py-1.5 rounded bg-emerald-600 hover:bg-emerald-700 text-white font-label-sm text-[12px] font-medium transition-colors flex items-center gap-1 shadow-xs">
      <span>View Public Profile</span>
      <span class="material-symbols-outlined text-[14px]">open_in_new</span>
    </a>
    <a href="PET_LISTING_V1.php" class="px-3 py-1.5 rounded bg-white border border-emerald-300 text-emerald-800 hover:bg-emerald-100 font-label-sm text-[12px] font-medium transition-colors">
      Back to Pet Listings
    </a>
  </div>
</div>
<?php elseif ($errorMsg !== ''): ?>
<div class="mb-4 p-4 rounded-xl bg-red-50 border border-red-200 text-red-900 flex items-center gap-2.5 shadow-xs">
  <span class="material-symbols-outlined text-[22px] text-red-600">error</span>
  <span class="font-body-sm text-[13px] font-semibold"><?= htmlspecialchars($errorMsg) ?></span>
</div>
<?php endif; ?>
<!-- Operational Intake Banner -->
<div class="bg-surface-container-lowest border border-outline-variant p-space-md rounded-xl mb-space-lg flex flex-col md:flex-row items-start md:items-center justify-between gap-space-md shadow-xs">
<div class="flex items-center gap-space-md">
<div class="w-9 h-9 rounded bg-secondary-container flex items-center justify-center text-primary">
<span class="material-symbols-outlined text-[20px]">inventory</span>
</div>
<div class="flex flex-col">
<div class="flex items-center gap-space-xs">
<span class="font-headline-sm text-headline-sm text-on-surface font-semibold">Intake Batch: IN-2024-CAT-0941</span>
<span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-[#F7E9D7] text-[#1F1F1F]">In Progress</span>
</div>
<span class="font-code-num text-code-num text-secondary">Assigned Operator: Quezon City Animal Shelter (Lic: PH-QC-8812)</span>
</div>
</div>
<div class="flex items-center gap-space-lg text-secondary font-label-sm text-label-sm">
<div class="flex items-center gap-1.5">
<span class="material-symbols-outlined text-[16px] text-secondary">schedule</span>
<span>Intake Stamp: <?= date('H:i') ?> PHT</span>
</div>
<div class="flex items-center gap-1.5">
<span class="material-symbols-outlined text-[16px] text-primary">security</span>
<span>Audit Lock: Active</span>
</div>
</div>
</div>
<!-- Main 12-Column Responsive Form & Workspace Layout -->
<form id="petListingForm" method="POST" action="ADD_PET_LISTING.php?edit_pet=<?= rawurlencode($isNewPet ? 'new' : $curName) ?>">
<input type="hidden" name="original_name" id="field_original_name" value="<?= htmlspecialchars($curOriginalName, ENT_QUOTES, 'UTF-8') ?>"/>
<input type="hidden" name="pet_id" id="field_pet_id" value="<?= (int)$curPetId ?>"/>
<div class="grid grid-cols-1 xl:grid-cols-12 gap-gutter-desktop items-start">
<!-- Left 8-Column Form Dossier Modules Stack -->
<div class="xl:col-span-8 flex flex-col gap-space-lg">
<!-- MODULE 1: Basic Information & Classification -->
<section class="bg-surface-container-lowest border border-outline-variant p-space-xl rounded-xl shadow-xs flex flex-col gap-space-lg" id="section-basic-info">
<div class="flex items-center justify-between">
<div class="flex items-center gap-space-sm">
<span class="font-code-num text-code-num text-primary font-bold bg-primary-fixed px-2 py-0.5 rounded">01</span>
<h2 class="font-headline-md text-headline-md text-on-surface font-bold">Basic Information &amp; Classification</h2>
</div>
<span class="font-label-sm text-label-sm text-secondary uppercase font-semibold tracking-wider">Required Fields</span>
</div>
<div class="grid grid-cols-1 md:grid-cols-2 gap-space-md">
<!-- Pet Name -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface font-medium flex items-center justify-between">
<span>Pet Name <span class="text-primary">*</span></span>
<span class="text-secondary font-label-sm text-label-sm">Display Title</span>
</label>
<input name="pet_name" id="field_pet_name" class="h-[34px] px-2.5 rounded bg-surface-container-low border border-outline-variant font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:bg-surface-container-lowest transition-colors" placeholder="e.g. Bella" type="text" value="<?= htmlspecialchars($curName) ?>" required/>
</div>
<!-- Category / Species -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface font-medium">Category / Species <span class="text-primary">*</span></label>
<select name="type" id="field_type" class="h-[34px] px-2.5 rounded bg-surface-container-low border border-outline-variant font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:bg-surface-container-lowest transition-colors cursor-pointer">
<option value="Cat" <?= (strcasecmp($curType, 'Cat') === 0 || strcasecmp($curType, 'cats') === 0) ? 'selected' : '' ?>>Cats &amp; Felines</option>
<option value="Dog" <?= (strcasecmp($curType, 'Dog') === 0 || strcasecmp($curType, 'dogs') === 0) ? 'selected' : '' ?>>Dogs &amp; Canines</option>
<option value="Rabbit" <?= (strcasecmp($curType, 'Rabbit') === 0 || strcasecmp($curType, 'rabbits') === 0) ? 'selected' : '' ?>>Rabbits</option>
<option value="Bird" <?= (strcasecmp($curType, 'Bird') === 0 || strcasecmp($curType, 'birds') === 0) ? 'selected' : '' ?>>Birds</option>
<option value="Hamster" <?= (strcasecmp($curType, 'Hamster') === 0 || strcasecmp($curType, 'hamsters') === 0) ? 'selected' : '' ?>>Hamsters</option>
<option value="Other" <?= (!in_array(strtolower($curType), ['cat', 'cats', 'dog', 'dogs', 'rabbit', 'rabbits', 'bird', 'birds', 'hamster', 'hamsters'], true)) ? 'selected' : '' ?>>Small Animals &amp; Other</option>
</select>
</div>
<!-- Adoption Fee -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface font-medium flex items-center justify-between">
<span>Adoption Fee <span class="text-primary">*</span></span>
<span class="text-secondary font-code-num text-code-num">Standard Tier</span>
</label>
<div class="relative flex items-center">
<span class="absolute left-3 font-code-num text-code-num text-secondary font-semibold">₱</span>
<input name="fee" id="field_fee" class="w-full h-[34px] pl-8 pr-2.5 rounded bg-surface-container-low border border-outline-variant font-code-num text-body-sm text-on-surface focus:outline-none focus:border-primary focus:bg-surface-container-lowest transition-colors" step="0.01" type="number" value="<?= htmlspecialchars($curFeeNum) ?>"/>
</div>
</div>
<!-- Listing Status -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface font-medium">Listing Status <span class="text-primary">*</span></label>
<select name="status" id="field_status" class="h-[34px] px-2.5 rounded bg-surface-container-low border border-outline-variant font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:bg-surface-container-lowest transition-colors cursor-pointer">
<option value="available" <?= $curStatus === 'available' ? 'selected' : '' ?>>Available for Adoption</option>
<option value="pending" <?= $curStatus === 'pending' ? 'selected' : '' ?>>Pending Application Screening</option>
<option value="draft" <?= $curStatus === 'draft' ? 'selected' : '' ?>>Internal Draft Only</option>
<option value="foster" <?= $curStatus === 'foster' ? 'selected' : '' ?>>Foster Placement</option>
<option value="adopted" <?= $curStatus === 'adopted' ? 'selected' : '' ?>>Adopted (Archived)</option>
</select>
</div>
<!-- Location / Shelter Branch -->
<div class="md:col-span-2 flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface font-medium">Location / Shelter Branch Facility <span class="text-primary">*</span></label>
<div class="relative flex items-center">
<span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">location_on</span>
<input name="location" id="field_location" class="w-full h-[34px] pl-9 pr-2.5 rounded bg-surface-container-low border border-outline-variant font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:bg-surface-container-lowest transition-colors" type="text" value="<?= htmlspecialchars($curLocation) ?>"/>
</div>
</div>
<!-- Summary Tagline -->
<div class="md:col-span-2 flex flex-col gap-1.5">
<div class="flex items-center justify-between">
<label class="font-label-md text-label-md text-on-surface font-medium">Public Summary Tagline <span class="text-primary">*</span></label>
<span class="font-code-num text-code-num text-secondary">Dossier Highlights</span>
</div>
<textarea name="tagline" id="field_tagline" class="p-2.5 rounded bg-surface-container-low border border-outline-variant font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:bg-surface-container-lowest transition-colors resize-none" rows="2"><?= htmlspecialchars($curTagline) ?></textarea>
</div>
</div>
</section>
<!-- MODULE 2: Quick Facts & Clinical Specifications -->
<section class="bg-surface-container-lowest border border-outline-variant p-space-xl rounded-xl shadow-xs flex flex-col gap-space-lg" id="section-quick-facts">
<div class="flex items-center justify-between">
<div class="flex items-center gap-space-sm">
<span class="font-code-num text-code-num text-primary font-bold bg-primary-fixed px-2 py-0.5 rounded">02</span>
<h2 class="font-headline-md text-headline-md text-on-surface font-bold">Quick Facts &amp; Clinical Specifications</h2>
</div>
<span class="font-label-sm text-label-sm text-secondary uppercase font-semibold tracking-wider">Physical Profile</span>
</div>
<div class="grid grid-cols-1 md:grid-cols-3 gap-space-md">
<!-- Breed -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface font-medium">Primary Breed <span class="text-primary">*</span></label>
<input name="breed" id="field_breed" class="h-[34px] px-2.5 rounded bg-surface-container-low border border-outline-variant font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:bg-surface-container-lowest transition-colors" type="text" value="<?= htmlspecialchars($curBreed) ?>"/>
</div>
<!-- Age Group -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface font-medium">Age Stage &amp; Details <span class="text-primary">*</span></label>
<div class="grid grid-cols-2 gap-1.5">
<select name="age" id="field_age" class="h-[34px] px-2 rounded bg-surface-container-low border border-outline-variant font-body-sm text-body-sm text-on-surface focus:outline-none">
<option value="Kitten (<1 yr)" <?= $selectedAgeKey === 'Kitten (<1 yr)' ? 'selected' : '' ?>>Kitten (&lt;1 yr)</option>
<option value="Puppy (<1 yr)" <?= $selectedAgeKey === 'Puppy (<1 yr)' ? 'selected' : '' ?>>Puppy (&lt;1 yr)</option>
<option value="Young (1-3 yrs)" <?= $selectedAgeKey === 'Young (1-3 yrs)' ? 'selected' : '' ?>>Young (1-3 yrs)</option>
<option value="Adult (3-8 yrs)" <?= $selectedAgeKey === 'Adult (3-8 yrs)' ? 'selected' : '' ?>>Adult (3-8 yrs)</option>
<option value="Senior (8+ yrs)" <?= $selectedAgeKey === 'Senior (8+ yrs)' ? 'selected' : '' ?>>Senior (8+ yrs)</option>
</select>
<input name="age_details" id="field_age_details" class="h-[34px] px-2.5 rounded bg-surface-container-low border border-outline-variant font-body-sm text-body-sm text-on-surface focus:outline-none" type="text" value="<?= htmlspecialchars($curAgeDetails) ?>"/>
</div>
</div>
<!-- Gender -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface font-medium">Gender <span class="text-primary">*</span></label>
<div class="h-[34px] flex items-center bg-surface-container-low border border-outline-variant rounded p-1">
<label id="lbl_gender_female" class="flex-1 flex items-center justify-center gap-1.5 h-full rounded cursor-pointer <?= strcasecmp($curGender, 'Female') === 0 ? 'bg-surface-container-lowest border border-outline-variant shadow-xs text-on-surface' : 'text-secondary hover:text-on-surface' ?> font-label-sm text-label-sm font-semibold">
<input name="gender" type="radio" value="Female" class="hidden" <?= strcasecmp($curGender, 'Female') === 0 ? 'checked' : '' ?> onchange="updateGenderUi()"/>
<span class="material-symbols-outlined text-[16px] text-primary">female</span>
<span>Female</span>
</label>
<label id="lbl_gender_male" class="flex-1 flex items-center justify-center gap-1.5 h-full rounded cursor-pointer <?= strcasecmp($curGender, 'Male') === 0 ? 'bg-surface-container-lowest border border-outline-variant shadow-xs text-on-surface' : 'text-secondary hover:text-on-surface' ?> font-label-sm text-label-sm font-semibold">
<input name="gender" type="radio" value="Male" class="hidden" <?= strcasecmp($curGender, 'Male') === 0 ? 'checked' : '' ?> onchange="updateGenderUi()"/>
<span class="material-symbols-outlined text-[16px] text-blue-600">male</span>
<span>Male</span>
</label>
</div>
</div>
<!-- Coat Length -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface font-medium">Coat Length</label>
<select name="coat" id="field_coat" class="h-[34px] px-2.5 rounded bg-surface-container-low border border-outline-variant font-body-sm text-body-sm text-on-surface focus:outline-none">
<option value="Short Coat" <?= (strcasecmp($curCoat, 'Short Coat') === 0 || str_contains(strtolower($curCoat), 'short')) ? 'selected' : '' ?>>Short Coat</option>
<option value="Medium Coat" <?= str_contains(strtolower($curCoat), 'medium') ? 'selected' : '' ?>>Medium Coat</option>
<option value="Long &amp; Fluffy" <?= str_contains(strtolower($curCoat), 'long') ? 'selected' : '' ?>>Long &amp; Fluffy</option>
<option value="Hairless" <?= str_contains(strtolower($curCoat), 'hairless') ? 'selected' : '' ?>>Hairless</option>
</select>
</div>
<!-- Size / Weight -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface font-medium">Size &amp; Body Weight</label>
<input name="size" id="field_size" class="h-[34px] px-2.5 rounded bg-surface-container-low border border-outline-variant font-body-sm text-body-sm text-on-surface focus:outline-none" type="text" value="<?= htmlspecialchars($curSize) ?>"/>
</div>
<!-- Vaccination Status -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface font-medium" for="field_vaccinated">Vaccination Status</label>
<select name="vaccinated" id="field_vaccinated" class="h-[34px] px-2.5 rounded bg-surface-container-low border border-outline-variant font-body-sm text-body-sm text-on-surface focus:outline-none">
<option value="Up to date (Fully Core)" <?= (str_contains(strtolower($curVaccinated), 'core') || str_contains(strtolower($curVaccinated), 'up to date')) ? 'selected' : '' ?>>Up to date (Fully Core)</option>
<option value="Partial / Booster Required" <?= (str_contains(strtolower($curVaccinated), 'partial') || str_contains(strtolower($curVaccinated), 'booster')) ? 'selected' : '' ?>>Partial / Booster Required</option>
<option value="Pending Intake Check" <?= str_contains(strtolower($curVaccinated), 'pending') ? 'selected' : '' ?>>Pending Intake Check</option>
</select>
</div>
<!-- Primary Color (DB Column: pet_listings.color) -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface font-medium" for="field_color">Coat / Primary Color</label>
<select name="color" id="field_color" class="h-[34px] px-2.5 rounded bg-surface-container-low border border-outline-variant font-body-sm text-body-sm text-on-surface focus:outline-none">
<?php
$colorChoices = [
    'mixed' => 'Mixed / Multi-color',
    'black' => 'Black',
    'white' => 'White',
    'brown' => 'Brown / Chocolate',
    'orange' => 'Orange / Ginger',
    'gray' => 'Gray / Silver',
    'cream' => 'Cream / Tan / Gold',
];
foreach ($colorChoices as $cVal => $cLabel):
?>
<option value="<?= htmlspecialchars($cVal) ?>" <?= $curColor === $cVal ? 'selected' : '' ?>><?= htmlspecialchars($cLabel) ?></option>
<?php endforeach; ?>
</select>
</div>
<!-- Good With Compatibility (DB Column: pet_listings.good_with) -->
<div class="md:col-span-2 flex flex-col gap-1.5">
<span class="font-label-md text-label-md text-on-surface font-medium">Good With (Public Browse Filter)</span>
<div class="flex flex-wrap gap-2 pt-0.5">
<?php
$goodWithOptions = [
    'children' => 'Children',
    'dog' => 'Other Dogs',
    'cat' => 'Other Cats',
    'rabbit' => 'Rabbits',
    'bird' => 'Birds',
    'small_pets' => 'Small Pets',
];
foreach ($goodWithOptions as $gwKey => $gwLabel):
    $gwChecked = in_array($gwKey, $curGoodWith, true);
?>
<label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border border-outline-variant bg-surface-container-low hover:border-primary/60 text-xs font-medium text-on-surface cursor-pointer select-none">
  <input type="checkbox" name="good_with[]" value="<?= htmlspecialchars($gwKey) ?>" <?= $gwChecked ? 'checked' : '' ?> class="w-3.5 h-3.5 rounded accent-primary cursor-pointer"/>
  <span><?= htmlspecialchars($gwLabel) ?></span>
</label>
<?php endforeach; ?>
</div>
</div>
</div>
<!-- Care Toggles Grid -->
<div class="bg-surface-container-low border border-outline-variant p-space-md rounded-lg flex flex-col gap-space-md">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Operational Medical Toggles &amp; Microchip Registry</span>
<div class="grid grid-cols-1 md:grid-cols-3 gap-space-md">
<!-- House Trained Toggle -->
<div onclick="toggleCareSwitch('house_trained')" class="flex items-center justify-between p-space-sm bg-surface-container-lowest border border-outline-variant rounded cursor-pointer select-none">
<div class="flex flex-col">
<span class="font-label-md text-label-md text-on-surface font-semibold">House Trained</span>
<span class="font-label-sm text-label-sm text-secondary" id="desc_house_trained"><?= htmlspecialchars($curHouseTrained) ?></span>
</div>
<input type="hidden" name="house_trained" id="field_house_trained" value="<?= htmlspecialchars($curHouseTrained) ?>"/>
<div id="switch_house_trained" class="w-10 h-5 rounded-full <?= (stripos($curHouseTrained, 'yes') !== false || stripos($curHouseTrained, 'on') !== false) ? 'bg-primary justify-end' : 'bg-gray-300 justify-start' ?> flex items-center p-0.5 transition-all">
<div class="w-4 h-4 rounded-full bg-on-primary shadow-sm"></div>
</div>
</div>
<!-- Spayed / Neutered Toggle -->
<div onclick="toggleCareSwitch('spayed')" class="flex items-center justify-between p-space-sm bg-surface-container-lowest border border-outline-variant rounded cursor-pointer select-none">
<div class="flex flex-col">
<span class="font-label-md text-label-md text-on-surface font-semibold">Spayed / Neutered</span>
<span class="font-label-sm text-label-sm text-secondary" id="desc_spayed"><?= htmlspecialchars($curSpayed) ?></span>
</div>
<input type="hidden" name="spayed" id="field_spayed" value="<?= htmlspecialchars($curSpayed) ?>"/>
<div id="switch_spayed" class="w-10 h-5 rounded-full <?= (stripos($curSpayed, 'yes') !== false || stripos($curSpayed, 'on') !== false) ? 'bg-primary justify-end' : 'bg-gray-300 justify-start' ?> flex items-center p-0.5 transition-all">
<div class="w-4 h-4 rounded-full bg-on-primary shadow-sm"></div>
</div>
</div>
<!-- Microchipped Toggle -->
<div onclick="toggleCareSwitch('microchipped')" class="flex items-center justify-between p-space-sm bg-surface-container-lowest border border-outline-variant rounded cursor-pointer select-none">
<div class="flex flex-col">
<span class="font-label-md text-label-md text-on-surface font-semibold">Microchipped</span>
<span class="font-label-sm text-label-sm text-secondary" id="desc_microchipped"><?= htmlspecialchars($curMicrochipped) ?></span>
</div>
<input type="hidden" name="microchipped" id="field_microchipped" value="<?= htmlspecialchars($curMicrochipped) ?>"/>
<div id="switch_microchipped" class="w-10 h-5 rounded-full <?= (stripos($curMicrochipped, 'yes') !== false || stripos($curMicrochipped, 'on') !== false) ? 'bg-primary justify-end' : 'bg-gray-300 justify-start' ?> flex items-center p-0.5 transition-all">
<div class="w-4 h-4 rounded-full bg-on-primary shadow-sm"></div>
</div>
</div>
</div>
<div class="grid grid-cols-1 md:grid-cols-2 gap-space-md pt-space-xs">
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary font-medium">Microchip ID (ISO 11784/11785)</label>
<input name="microchip_id" id="field_microchip_id" class="h-[34px] px-2.5 rounded bg-surface-container-lowest border border-outline-variant font-code-num text-code-num text-on-surface focus:outline-none" type="text" value="<?= htmlspecialchars($curMicrochipId) ?>"/>
</div>
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary font-medium">General Health Status Tag</label>
<input name="health_status" id="field_health_status" class="h-[34px] px-2.5 rounded bg-surface-container-lowest border border-outline-variant font-body-sm text-body-sm text-on-surface focus:outline-none" type="text" value="<?= htmlspecialchars($curHealthStatus) ?>"/>
</div>
</div>
</div>
</section>
<!-- MODULE 3: Health Verifications & Trust Badges -->
<section class="bg-surface-container-lowest border border-outline-variant p-space-xl rounded-xl shadow-xs flex flex-col gap-space-lg" id="section-health-badges">
<div class="flex items-center justify-between">
<div class="flex items-center gap-space-sm">
<span class="font-code-num text-code-num text-primary font-bold bg-primary-fixed px-2 py-0.5 rounded">03</span>
<h2 class="font-headline-md text-headline-md text-on-surface font-bold">Health Verifications &amp; Trust Badges</h2>
</div>
<div class="flex items-center gap-2">
  <span id="badge_status_msg" class="font-label-sm text-[12px] text-emerald-600 font-semibold hidden"></span>
  <span class="font-label-sm text-label-sm text-secondary uppercase font-semibold tracking-wider">Public Trust Protocol</span>
</div>
</div>
<!-- Verification Checklist -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-space-md">
<label class="p-space-md rounded bg-surface-container-low border border-outline-variant hover:border-primary/50 hover:bg-surface-container transition-colors flex flex-col gap-space-xs cursor-pointer select-none">
<div class="flex items-center gap-2">
<input name="badge_vaccinated" id="badge_vaccinated" value="1" class="w-4 h-4 rounded accent-primary cursor-pointer" type="checkbox" <?= $badgeVaccinated ? 'checked' : '' ?> onchange="onBadgeToggle()"/>
<span class="font-label-md text-label-md font-semibold text-on-surface">Fully Vaccinated</span>
</div>
<p class="font-body-sm text-body-sm text-secondary">Core FVRCP and Rabies certificates uploaded &amp; stamped by vet team.</p>
</label>
<label class="p-space-md rounded bg-surface-container-low border border-outline-variant hover:border-primary/50 hover:bg-surface-container transition-colors flex flex-col gap-space-xs cursor-pointer select-none">
<div class="flex items-center gap-2">
<input name="badge_fiv_felv" id="badge_fiv_felv" value="1" class="w-4 h-4 rounded accent-primary cursor-pointer" type="checkbox" <?= $badgeFivFelv ? 'checked' : '' ?> onchange="onBadgeToggle()"/>
<span class="font-label-md text-label-md font-semibold text-on-surface">Negative for FIV/FeLV</span>
</div>
<p class="font-body-sm text-body-sm text-secondary">Triple-antigen ELISA test confirmed negative on intake panel.</p>
</label>
<label class="p-space-md rounded bg-surface-container-low border border-outline-variant hover:border-primary/50 hover:bg-surface-container transition-colors flex flex-col gap-space-xs cursor-pointer select-none">
<div class="flex items-center gap-2">
<input name="badge_verified_shelter" id="badge_verified_shelter" value="1" class="w-4 h-4 rounded accent-primary cursor-pointer" type="checkbox" <?= $badgeVerifiedShelter ? 'checked' : '' ?> onchange="onBadgeToggle()"/>
<span class="font-label-md text-label-md font-semibold text-on-surface">Verified Shelter Profile</span>
</div>
<p class="font-body-sm text-body-sm text-secondary">Directly linked to Adoptly Philippines registered shelter partner credentials.</p>
</label>
</div>
<!-- Medical Notes -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface font-medium" for="field_medical_notes">Internal Clinical &amp; Intake Notes</label>
<textarea name="medical_notes" id="field_medical_notes" placeholder="Document dental checks, deworming dates, medications, or special veterinary observations..." class="p-2.5 rounded bg-surface-container-low border border-outline-variant font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:bg-surface-container-lowest transition-colors" rows="3"><?= htmlspecialchars($curMedicalNotes, ENT_QUOTES, 'UTF-8') ?></textarea>
</div>
</section>
<!-- MODULE 4: Personality Traits & Narrative Bio -->
<section class="bg-surface-container-lowest border border-outline-variant p-space-xl rounded-xl shadow-xs flex flex-col gap-space-lg" id="section-bio-personality">
<div class="flex items-center justify-between">
<div class="flex items-center gap-space-sm">
<span class="font-code-num text-code-num text-primary font-bold bg-primary-fixed px-2 py-0.5 rounded">04</span>
<h2 class="font-headline-md text-headline-md text-on-surface font-bold">Personality Traits &amp; Narrative Bio</h2>
</div>
<span class="font-label-sm text-label-sm text-secondary uppercase font-semibold tracking-wider">Adopter Engagement</span>
</div>
<!-- Tag Selection -->
<div class="flex flex-col gap-3">
  <div class="flex items-center justify-between">
    <label class="font-label-md text-label-md text-on-surface font-medium">Personality Descriptor Chips</label>
    <div class="flex items-center gap-2">
      <span id="trait_status_badge" class="font-label-sm text-[12px] text-emerald-600 font-semibold hidden"></span>
      <button type="button" onclick="saveTraitsAsync()" class="text-[12px] text-primary hover:underline font-semibold flex items-center gap-1 cursor-pointer transition-colors" title="Instantly save trait changes for this pet">
        <span class="material-symbols-outlined text-[15px]">sync</span>
        <span>Quick Save Traits</span>
      </button>
    </div>
  </div>

  <!-- Hidden form input storing comma-separated traits -->
  <input type="hidden" name="traits" id="field_traits" value="<?= htmlspecialchars($curTraits) ?>"/>

  <!-- Active Selected Chips Container -->
  <div class="flex flex-col gap-1.5">
    <div class="flex items-center justify-between text-secondary font-label-sm text-[11px] uppercase tracking-wider font-semibold">
      <span>Active Selected Traits (Click &times; to remove):</span>
      <span id="active_traits_count" class="font-code-num text-primary font-bold">0 active</span>
    </div>
    <div id="active_traits_container" class="flex flex-wrap items-center gap-2 min-h-[38px] p-2 rounded-lg bg-surface-container-low/50 border border-outline-variant">
      <!-- Injected by JavaScript -->
    </div>
  </div>

  <!-- Available Unselected Chips -->
  <div class="flex flex-col gap-1.5">
    <span class="text-secondary font-label-sm text-[11px] uppercase tracking-wider font-semibold">Available Suggestions (Click + to add):</span>
    <div id="available_traits_container" class="flex flex-wrap items-center gap-2">
      <!-- Injected by JavaScript -->
    </div>
  </div>

  <!-- Custom Trait Input & Button -->
  <div class="flex items-center gap-2 pt-1">
    <div class="relative flex items-center flex-1 max-w-xs">
      <span class="material-symbols-outlined absolute left-2.5 text-[16px] text-secondary">label</span>
      <input type="text" id="custom_trait_input" placeholder="Type custom trait and press Enter..." class="h-[32px] pl-8 pr-2.5 w-full rounded bg-surface-container-low border border-outline-variant font-body-sm text-xs text-on-surface focus:outline-none focus:border-primary focus:bg-surface-container-lowest transition-colors" onkeydown="if(event.key==='Enter'){event.preventDefault();addCustomTrait();}">
    </div>
    <button type="button" onclick="addCustomTrait()" class="h-[32px] px-3.5 rounded bg-surface-container-lowest border border-outline-variant hover:border-primary text-secondary hover:text-primary font-label-sm text-xs font-semibold flex items-center gap-1 transition-colors shadow-2xs cursor-pointer">
      <span class="material-symbols-outlined text-[15px]">add</span>
      <span>Add Trait</span>
    </button>
  </div>
</div>
<!-- Rich Text Bio Editor -->
<div class="flex flex-col gap-1.5">
<div class="flex items-center justify-between gap-2">
  <label class="font-label-md text-label-md text-on-surface font-medium" for="field_bio">Meet <span id="label_bio_name"><?= htmlspecialchars($curName) ?></span> (Detailed Dossier Story)</label>
  <span id="bioToolbarStatus" role="status" class="font-label-sm text-[11px] text-emerald-700 font-semibold"></span>
</div>
<div class="rounded border border-outline-variant bg-surface-container-low overflow-hidden">
<!-- Accessible Formatting Toolbar -->
<div id="bioFormatToolbar" role="toolbar" focusgroup="toolbar wrap" aria-label="Bio formatting" aria-controls="field_bio" class="min-h-9 px-3 py-1 bg-surface-container-lowest border-b border-outline-variant flex flex-wrap items-center justify-between gap-2 text-secondary">
<div class="flex flex-wrap items-center gap-1">
  <div role="group" aria-label="Text style" class="flex items-center gap-0.5">
    <button data-bio-cmd="bold" aria-label="Bold" title="Bold (**text**)" class="p-1 rounded hover:bg-surface-container-low hover:text-on-surface transition-colors flex items-center justify-center cursor-pointer" type="button"><span class="material-symbols-outlined text-[16px]" aria-hidden="true">format_bold</span></button>
    <button data-bio-cmd="italic" aria-label="Italic" title="Italic (*text*)" class="p-1 rounded hover:bg-surface-container-low hover:text-on-surface transition-colors flex items-center justify-center cursor-pointer" type="button"><span class="material-symbols-outlined text-[16px]" aria-hidden="true">format_italic</span></button>
    <button data-bio-cmd="underline" aria-label="Underline" title="Underline (__text__)" class="p-1 rounded hover:bg-surface-container-low hover:text-on-surface transition-colors flex items-center justify-center cursor-pointer" type="button"><span class="material-symbols-outlined text-[16px]" aria-hidden="true">format_underlined</span></button>
  </div>
  <span role="separator" aria-orientation="vertical" class="h-4 border-l border-outline-variant mx-1"></span>
  <div role="group" aria-label="Lists and quote" class="flex items-center gap-0.5">
    <button data-bio-cmd="ul" aria-label="Bulleted list" title="Bulleted list" class="p-1 rounded hover:bg-surface-container-low hover:text-on-surface transition-colors flex items-center justify-center cursor-pointer" type="button"><span class="material-symbols-outlined text-[16px]" aria-hidden="true">format_list_bulleted</span></button>
    <button data-bio-cmd="ol" aria-label="Numbered list" title="Numbered list" class="p-1 rounded hover:bg-surface-container-low hover:text-on-surface transition-colors flex items-center justify-center cursor-pointer" type="button"><span class="material-symbols-outlined text-[16px]" aria-hidden="true">format_list_numbered</span></button>
    <button data-bio-cmd="quote" aria-label="Blockquote" title="Blockquote (> text)" class="p-1 rounded hover:bg-surface-container-low hover:text-on-surface transition-colors flex items-center justify-center cursor-pointer" type="button"><span class="material-symbols-outlined text-[16px]" aria-hidden="true">format_quote</span></button>
  </div>
  <span role="separator" aria-orientation="vertical" class="h-4 border-l border-outline-variant mx-1"></span>
  <div role="group" aria-label="Insert link" class="flex items-center gap-0.5">
    <button data-bio-cmd="link" aria-label="Insert link" title="Insert link ([label](url))" class="p-1 rounded hover:bg-surface-container-low hover:text-on-surface transition-colors flex items-center justify-center cursor-pointer" type="button"><span class="material-symbols-outlined text-[16px]" aria-hidden="true">link</span></button>
  </div>
</div>
<button id="toggleBioPreviewBtn" type="button" aria-pressed="false" class="px-2 py-1 rounded text-[11px] font-semibold border border-outline-variant hover:border-primary text-secondary hover:text-primary transition-colors cursor-pointer">
  Preview Formatting
</button>
</div>
<!-- Text area content -->
<textarea name="bio" id="field_bio" class="w-full p-3 bg-surface-container-low font-body-sm text-body-sm text-on-surface focus:outline-none focus:bg-surface-container-lowest transition-colors leading-relaxed" rows="5"><?= htmlspecialchars($curBio) ?></textarea>
<div id="bioFormattedPreview" class="hidden p-3.5 bg-white border-t border-outline-variant text-sm text-on-surface leading-relaxed space-y-2"></div>
</div>
</div>
<!-- Suitability & Lifestyle Matching -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface font-medium" for="field_suitability_notes">Ideal Home &amp; Adopter Suitability</label>
<textarea name="suitability_notes" id="field_suitability_notes" placeholder="Describe ideal household setup, compatibility with children or other pets, and daily care needs..." class="p-2.5 rounded bg-surface-container-low border border-outline-variant font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:bg-surface-container-lowest transition-colors" rows="2"><?= htmlspecialchars($curSuitabilityNotes, ENT_QUOTES, 'UTF-8') ?></textarea>
</div>
</section>
<!-- MODULE 5: Media Assets & Gallery Management -->
<section class="bg-surface-container-lowest border border-outline-variant p-space-xl rounded-xl shadow-xs flex flex-col gap-space-lg" id="section-media">
<div class="flex items-center justify-between">
<div class="flex items-center gap-space-sm">
<span class="font-code-num text-code-num text-primary font-bold bg-primary-fixed px-2 py-0.5 rounded">05</span>
<h2 class="font-headline-md text-headline-md text-on-surface font-bold">Media Assets &amp; Gallery Management</h2>
</div>
<span class="font-label-sm text-label-sm text-secondary uppercase font-semibold tracking-wider">High Resolution Media</span>
</div>

<!-- Hidden File Inputs for Interactive Uploads -->
<input type="file" id="heroPhotoInput" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" onchange="handleHeroUpload(this)"/>
<input type="file" id="slotPhotoInput" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" onchange="handleSlotUpload(this)"/>
<input type="hidden" name="photo" id="field_photo" value="<?= htmlspecialchars($curPhoto) ?>"/>
<input type="hidden" name="gallery_photos" id="field_gallery_photos" value="<?= htmlspecialchars(json_encode($curGallery)) ?>"/>

<!-- Featured Main Image Uploader -->
<div class="flex flex-col gap-2">
  <div class="flex items-center justify-between">
    <label class="font-label-md text-label-md text-on-surface font-semibold">Featured Main Hero Image (Catalog Card Cover)</label>
    <span id="hero_upload_status" class="font-label-sm text-[12px] text-emerald-600 font-semibold hidden"></span>
  </div>
  <div class="bg-surface-container-low border border-outline-variant p-space-md rounded-lg flex flex-col md:flex-row items-center gap-space-md">
    <div class="w-32 h-32 rounded-lg overflow-hidden shrink-0 shadow-xs relative group bg-[#EAEAEA] border border-outline-variant">
      <img id="hero_image_display" src="<?= htmlspecialchars($heroPreviewSrc, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($curName ?: 'New Pet') ?> Hero" class="w-full h-full object-cover transition-transform group-hover:scale-105" loading="lazy" decoding="async" onerror="this.src=<?= htmlspecialchars(json_encode($blankPetPlaceholder), ENT_QUOTES, 'UTF-8') ?>"/>
      <div class="absolute inset-0 bg-[#1F1F1F]/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
        <button type="button" onclick="document.getElementById('heroPhotoInput').click()" class="text-white hover:text-primary transition-colors flex items-center gap-1 text-xs font-semibold">
          <span class="material-symbols-outlined text-[22px]">edit</span>
        </button>
      </div>
    </div>
    <div class="flex flex-col gap-1 flex-1">
      <div class="flex flex-wrap items-center gap-2">
        <span id="hero_filename" class="font-body-md text-body-md font-semibold text-on-surface"><?= htmlspecialchars($heroBasename) ?></span>
        <span id="hero_filesize" class="px-2 py-0.5 rounded text-[10px] font-bold bg-[#FFE1DD] text-primary font-code-num"><?= $heroSizeFormatted ?></span>
        <span id="hero_dimensions" class="px-2 py-0.5 rounded text-[10px] font-bold bg-[#F7E9D7] text-[#1F1F1F] font-code-num"><?= $heroDimFormatted ?></span>
      </div>
      <p class="font-body-sm text-body-sm text-secondary">
        This image serves as the primary preview thumbnail across the marketplace, shelter catalog, and social cards.
      </p>
      <div class="flex items-center gap-space-sm pt-2">
        <button onclick="document.getElementById('heroPhotoInput').click()" class="h-8 px-3 rounded bg-surface-container-lowest border border-outline-variant hover:bg-surface-container-low hover:border-primary text-on-surface font-label-sm text-label-sm flex items-center gap-1.5 transition-colors shadow-xs cursor-pointer" type="button">
          <span class="material-symbols-outlined text-[16px] text-primary">autorenew</span>
          <span>Replace Photo</span>
        </button>
        <button id="openCropFrameBtn" onclick="openCropFrameDialog()" class="h-8 px-3 rounded bg-surface-container-lowest border border-outline-variant hover:bg-surface-container-low hover:border-primary text-on-surface font-label-sm text-label-sm flex items-center gap-1.5 transition-colors shadow-xs cursor-pointer" type="button">
          <span class="material-symbols-outlined text-[16px] text-primary">crop</span>
          <span>Crop &amp; Frame</span>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Gallery Thumbnails (Up to 4 Extra Photos) -->
<div class="flex flex-col gap-2">
  <div class="flex items-center justify-between">
    <label class="font-label-md text-label-md text-on-surface font-semibold">Additional Dossier Media (<span id="gallery_count_label"><?= count($curGallery) ?></span> of 4 slots filled)</label>
    <div class="flex items-center gap-2">
      <span id="gallery_status_msg" class="font-label-sm text-[12px] text-emerald-600 font-semibold hidden"></span>
      <span class="font-label-sm text-label-sm text-secondary">JPG, PNG or WEBP up to 5MB</span>
    </div>
  </div>
  <div id="gallery_slots_container" class="grid grid-cols-2 sm:grid-cols-4 gap-space-md">
    <!-- Rendered dynamically by JavaScript -->
  </div>
</div>
</section>
</div>
<!-- Right 4-Column Sticky Utility Panel -->
<div class="xl:col-span-4 flex flex-col gap-space-lg sticky top-16">
<!-- Real-Time Catalog Card Preview -->
<div class="bg-surface-container-lowest border border-outline-variant p-space-lg rounded-xl shadow-xs flex flex-col gap-space-md">
<div class="flex items-center justify-between">
<div class="flex items-center gap-1.5">
<span class="material-symbols-outlined text-[18px] text-primary">preview</span>
<span class="font-headline-sm text-headline-sm text-on-surface font-bold">Live Search Card Preview</span>
</div>
<span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-[#F7E9D7] text-[#1F1F1F]">Real-time</span>
</div>
<!-- The Catalog Mini Card Component -->
<div class="rounded-xl overflow-hidden bg-surface-container-lowest border border-outline-variant shadow-xs flex flex-col">
<!-- Card Image Preview -->
<div class="relative aspect-4/3 w-full bg-[#EAEAEA] overflow-hidden">
<img id="card_preview_img" src="<?= htmlspecialchars($heroPreviewSrc, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($curName ?: 'New Pet') ?> Preview" class="w-full h-full object-cover" loading="lazy" decoding="async" onerror="this.src=<?= htmlspecialchars(json_encode($blankPetPlaceholder), ENT_QUOTES, 'UTF-8') ?>"/>
<div class="absolute top-3 left-3 flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-[#1F1F1F]/80 text-on-primary backdrop-blur-xs font-label-sm text-label-sm font-semibold">
<div class="w-2 h-2 rounded-full bg-[#4CAF50]"></div>
<span id="card_preview_status"><?= ucfirst($curStatus) ?></span>
</div>
<div class="absolute top-3 right-3 w-8 h-8 rounded-full bg-[#1F1F1F]/70 text-on-primary flex items-center justify-center">
<span class="material-symbols-outlined text-[18px]">favorite</span>
</div>
<div id="card_preview_fee" class="absolute bottom-3 right-3 px-2.5 py-1 rounded bg-primary text-on-primary font-code-num text-code-num font-bold">
    ₱<?= htmlspecialchars($curFeeNum) ?>
  </div>
</div>
<!-- Card Content Body -->
<div class="p-space-md flex flex-col gap-2">
<div class="flex items-baseline justify-between">
<span id="card_preview_name" class="font-headline-md text-headline-md font-bold text-on-surface"><?= htmlspecialchars($curName) ?></span>
<span id="card_preview_age" class="font-code-num text-code-num text-secondary"><?= htmlspecialchars($curAge) ?></span>
</div>
<div class="flex items-center gap-1 text-secondary font-body-sm text-body-sm">
<span class="material-symbols-outlined text-[16px] text-primary">pets</span>
<span id="card_preview_breed_gender"><?= htmlspecialchars($curBreed . ' • ' . $curGender) ?></span>
</div>
<div class="flex items-center gap-1 text-secondary font-label-sm text-label-sm">
<span class="material-symbols-outlined text-[14px]">location_on</span>
<span id="card_preview_loc"><?= htmlspecialchars($curLocation) ?></span>
</div>
<!-- Chips in preview -->
<div id="card_preview_traits" class="flex flex-wrap items-center gap-1.5 pt-1">
  <!-- Dynamic preview tags synced by JavaScript -->
</div>
<div class="pt-2 border-t border-outline-variant flex items-center justify-between text-secondary font-label-sm text-label-sm">
<div class="flex items-center gap-1">
<span class="material-symbols-outlined text-[14px] text-primary">verified_user</span>
<span>Verified Shelter</span>
</div>
<a id="card_preview_link" href="../Pet_details.php?pet=<?= rawurlencode($curName) ?>" target="_blank" class="text-primary font-semibold hover:underline">View Public Profile →</a>
</div>
</div>
</div>
</div>
<!-- Dossier Readiness Score Gauge -->
<div class="bg-surface-container-lowest border border-outline-variant p-space-lg rounded-xl shadow-xs flex flex-col gap-space-sm">
<div class="flex items-center justify-between">
<span class="font-headline-sm text-headline-sm text-on-surface font-bold">Dossier Completion</span>
<span class="font-code-num text-code-num font-bold text-primary">95%</span>
</div>
<div class="w-full h-2 rounded-full bg-[#FFE1DD] overflow-hidden">
<div class="h-full bg-primary rounded-full" style="width: 95%;"></div>
</div>
<div class="flex flex-col gap-1.5 pt-space-xs text-secondary font-label-sm text-label-sm">
<div class="flex items-center justify-between">
<div class="flex items-center gap-1.5">
<span class="material-symbols-outlined text-[16px] text-primary">check_circle</span>
<span>Basic Identity &amp; Fee</span>
</div>
<span class="font-code-num text-[11px]">100%</span>
</div>
<div class="flex items-center justify-between">
<div class="flex items-center gap-1.5">
<span class="material-symbols-outlined text-[16px] text-primary">check_circle</span>
<span>Clinical Specifications</span>
</div>
<span class="font-code-num text-[11px]">100%</span>
</div>
<div class="flex items-center justify-between">
<div class="flex items-center gap-1.5">
<span class="material-symbols-outlined text-[16px] text-primary">check_circle</span>
<span>Vaccine Badges Stamped</span>
</div>
<span class="font-code-num text-[11px]" id="preview_badges_pct">100%</span>
</div>
<div class="flex items-center justify-between">
<div class="flex items-center gap-1.5">
<span class="material-symbols-outlined text-[16px] text-[#4CAF50]">radio_button_partial</span>
<span>Media Assets Gallery</span>
</div>
<span id="dossier_gallery_count" class="font-code-num text-[11px]"><?= count($curGallery) ?> / 4 Photos</span>
</div>
</div>
</div>
<!-- Form Navigation Quick-Jump Index -->
<div class="bg-surface-container-lowest border border-outline-variant p-space-lg rounded-xl shadow-xs flex flex-col gap-space-md">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Quick Navigation</span>
<div class="flex flex-col gap-1">
<a class="flex items-center justify-between px-2.5 py-1.5 rounded text-on-surface hover:bg-surface-container-low font-label-md text-label-md transition-colors" href="#section-basic-info">
<div class="flex items-center gap-2">
<span class="font-code-num text-code-num text-primary font-semibold">01</span>
<span>Basic Information</span>
</div>
<span class="material-symbols-outlined text-[16px] text-secondary">arrow_forward</span>
</a>
<a class="flex items-center justify-between px-2.5 py-1.5 rounded text-on-surface hover:bg-surface-container-low font-label-md text-label-md transition-colors" href="#section-quick-facts">
<div class="flex items-center gap-2">
<span class="font-code-num text-code-num text-primary font-semibold">02</span>
<span>Quick Facts &amp; Clinical Specs</span>
</div>
<span class="material-symbols-outlined text-[16px] text-secondary">arrow_forward</span>
</a>
<a class="flex items-center justify-between px-2.5 py-1.5 rounded text-on-surface hover:bg-surface-container-low font-label-md text-label-md transition-colors" href="#section-health-badges">
<div class="flex items-center gap-2">
<span class="font-code-num text-code-num text-primary font-semibold">03</span>
<span>Health Badges &amp; Clinical Notes</span>
</div>
<span class="material-symbols-outlined text-[16px] text-secondary">arrow_forward</span>
</a>
<a class="flex items-center justify-between px-2.5 py-1.5 rounded text-on-surface hover:bg-surface-container-low font-label-md text-label-md transition-colors" href="#section-bio-personality">
<div class="flex items-center gap-2">
<span class="font-code-num text-code-num text-primary font-semibold">04</span>
<span>Personality &amp; Bio Content</span>
</div>
<span class="material-symbols-outlined text-[16px] text-secondary">arrow_forward</span>
</a>
<a class="flex items-center justify-between px-2.5 py-1.5 rounded text-on-surface hover:bg-surface-container-low font-label-md text-label-md transition-colors" href="#section-media">
<div class="flex items-center gap-2">
<span class="font-code-num text-code-num text-primary font-semibold">05</span>
<span>Media &amp; Photo Assets</span>
</div>
<span class="material-symbols-outlined text-[16px] text-secondary">arrow_forward</span>
</a>
</div>
</div>
<!-- Regulatory / Shelter Queue Warning -->
<div class="bg-surface-container-lowest border border-outline-variant p-space-md rounded-xl flex flex-col gap-2">
<div class="flex items-center gap-1.5 text-primary">
<span class="material-symbols-outlined text-[18px]">info</span>
<span class="font-label-md text-label-md font-bold">Adoption Protocol Notice</span>
</div>
<p class="font-body-sm text-body-sm text-secondary leading-relaxed">
                Publishing this dossier instantly opens public inquiries. Verified applications will sync into the 
                <a class="text-primary underline font-semibold" href="ADOPTION_REVIEW_V1.php">Applications Review</a> queue for coordinator screening.
              </p>
</div>
</div>
</div>
</form>
</div>
</main>
</div>
<script>
function updateGenderUi() {
  const femaleRadio = document.querySelector('input[name="gender"][value="Female"]');
  const lblFemale = document.getElementById('lbl_gender_female');
  const lblMale = document.getElementById('lbl_gender_male');
  if (femaleRadio && femaleRadio.checked) {
    if (lblFemale) lblFemale.className = 'flex-1 flex items-center justify-center gap-1.5 h-full rounded cursor-pointer bg-surface-container-lowest border border-outline-variant shadow-xs text-on-surface font-label-sm text-label-sm font-semibold';
    if (lblMale) lblMale.className = 'flex-1 flex items-center justify-center gap-1.5 h-full rounded cursor-pointer text-secondary hover:text-on-surface font-label-sm text-label-sm font-semibold';
  } else {
    if (lblMale) lblMale.className = 'flex-1 flex items-center justify-center gap-1.5 h-full rounded cursor-pointer bg-surface-container-lowest border border-outline-variant shadow-xs text-on-surface font-label-sm text-label-sm font-semibold';
    if (lblFemale) lblFemale.className = 'flex-1 flex items-center justify-center gap-1.5 h-full rounded cursor-pointer text-secondary hover:text-on-surface font-label-sm text-label-sm font-semibold';
  }
  syncPreview();
}

function toggleCareSwitch(type) {
  const input = document.getElementById('field_' + type);
  const sw = document.getElementById('switch_' + type);
  const desc = document.getElementById('desc_' + type);
  if (!input || !sw) return;

  const currentVal = input.value;
  const isOn = currentVal.toLowerCase().includes('yes') || currentVal.toLowerCase().includes('on');

  if (isOn) {
    input.value = 'No';
    sw.className = 'w-10 h-5 rounded-full bg-gray-300 justify-start flex items-center p-0.5 transition-all';
    if (desc) desc.textContent = 'Not certified / pending';
  } else {
    if (type === 'house_trained') input.value = 'Yes (Litterbox certified)';
    else if (type === 'spayed') input.value = 'Yes (Surgical record verified)';
    else if (type === 'microchipped') input.value = 'Yes (RFID scan confirmed)';
    sw.className = 'w-10 h-5 rounded-full bg-primary justify-end flex items-center p-0.5 transition-all';
    if (desc) desc.textContent = input.value;
  }
}

// Personality Descriptor Chips Interactive State Management
let currentTraits = [];
const defaultTraitPool = [
  'Playful', 'Affectionate', 'Curious', 'Gentle', 'Calm', 'Social',
  'Energetic', 'Independent', 'Vocal', 'Loyal', 'Friendly', 'Smart',
  'Quiet', 'Loving', 'Alert', 'Brave', 'Cuddly', 'Protective',
  'Trainable', 'Docile', 'Sweet', 'Eager', 'Clean', 'Active', 'Melodic'
];

function initTraitChips() {
  const hiddenInput = document.getElementById('field_traits');
  const initialStr = hiddenInput ? hiddenInput.value : '';
  if (initialStr.trim() !== '') {
    currentTraits = initialStr.split(',')
      .map(t => t.trim())
      .filter(t => t.length > 0);
  } else {
    currentTraits = [];
  }
  renderTraitChips();
}

function escapeHtml(str) {
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

const INITIAL_PET_NAME = <?= json_encode($curName, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const INITIAL_ORIGINAL_NAME = <?= json_encode($curOriginalName, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const BLANK_PET_PLACEHOLDER = <?= json_encode($blankPetPlaceholder, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function getCurrentAjaxPetName() {
  const val = document.getElementById('field_pet_name')?.value?.trim() || '';
  return val !== '' ? val : INITIAL_PET_NAME;
}

function getCurrentOriginalPetName() {
  return document.getElementById('field_original_name')?.value?.trim() || INITIAL_ORIGINAL_NAME;
}

function renderTraitChips() {
  const activeContainer = document.getElementById('active_traits_container');
  const availableContainer = document.getElementById('available_traits_container');
  const hiddenInput = document.getElementById('field_traits');
  const activeCountEl = document.getElementById('active_traits_count');

  if (!activeContainer || !availableContainer) return;

  // Update hidden input
  if (hiddenInput) {
    hiddenInput.value = currentTraits.join(', ');
  }

  // Update active count
  if (activeCountEl) {
    activeCountEl.textContent = currentTraits.length + (currentTraits.length === 1 ? ' active trait' : ' active traits');
  }

  // Render Active Selected Chips
  if (currentTraits.length === 0) {
    activeContainer.innerHTML = '<span class="text-xs text-secondary italic">No active traits selected. Click any suggested trait below or add a custom one.</span>';
  } else {
    activeContainer.innerHTML = currentTraits.map(trait => {
      const safeTrait = escapeHtml(trait);
      return `
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded bg-[#FFE1DD] text-primary font-label-md text-label-md font-medium shadow-2xs group transition-all">
          <span>${safeTrait}</span>
          <button type="button" data-remove-trait="${safeTrait}" class="material-symbols-outlined text-[14px] text-primary/70 hover:text-[#ba1a1a] cursor-pointer transition-colors" title="Remove ${safeTrait}">close</button>
        </span>
      `;
    }).join('');
  }

  // Render Available Unselected Suggestions
  const availablePool = defaultTraitPool.filter(trait => {
    return !currentTraits.some(t => t.toLowerCase() === trait.toLowerCase());
  });

  if (availablePool.length === 0) {
    availableContainer.innerHTML = '<span class="text-xs text-secondary italic">All library suggestions are currently active!</span>';
  } else {
    availableContainer.innerHTML = availablePool.map(trait => {
      const safeTrait = escapeHtml(trait);
      return `
        <button type="button" data-add-trait="${safeTrait}" class="inline-flex items-center gap-1 px-3 py-1 rounded bg-surface-container-low border border-outline-variant text-secondary hover:text-on-surface hover:bg-surface-container font-label-md text-label-md transition-colors cursor-pointer" title="Add ${safeTrait}">
          <span class="material-symbols-outlined text-[14px]">add</span>
          <span>${safeTrait}</span>
        </button>
      `;
    }).join('');
  }

  // Synchronize Preview Card Chips
  syncPreviewTraits();
}

function addTraitChip(trait) {
  const clean = trait.trim();
  if (clean === '') return;
  if (!currentTraits.some(t => t.toLowerCase() === clean.toLowerCase())) {
    currentTraits.push(clean);
    renderTraitChips();
  }
}

function removeTraitChip(trait) {
  currentTraits = currentTraits.filter(t => t.toLowerCase() !== trait.toLowerCase());
  renderTraitChips();
}

function addCustomTrait() {
  const input = document.getElementById('custom_trait_input');
  if (!input) return;
  const raw = input.value.trim();
  if (raw === '') return;

  // Capitalize first letter of each word
  const formatted = raw.split(/\s+/)
    .map(w => w.charAt(0).toUpperCase() + w.slice(1))
    .join(' ');

  addTraitChip(formatted);
  input.value = '';
}

function syncPreviewTraits() {
  const previewContainer = document.getElementById('card_preview_traits');
  if (!previewContainer) return;

  if (currentTraits.length === 0) {
    previewContainer.innerHTML = '<span class="text-[11px] text-secondary italic">No traits assigned</span>';
    return;
  }

  const top = currentTraits.slice(0, 2);
  const remaining = currentTraits.length - 2;

  let html = top.map(t => {
    return `<span class="px-2 py-0.5 rounded text-[11px] font-medium bg-[#FFE1DD] text-primary">${escapeHtml(t)}</span>`;
  }).join('');

  if (remaining > 0) {
    html += `<span class="px-2 py-0.5 rounded text-[11px] font-medium bg-surface-container-low border border-outline-variant text-secondary">+${remaining} more</span>`;
  }

  previewContainer.innerHTML = html;
}

function saveTraitsAsync() {
  const petName = getCurrentAjaxPetName();
  const traits = document.getElementById('field_traits')?.value || '';
  const badge = document.getElementById('trait_status_badge');

  if (badge) {
    badge.textContent = 'Saving...';
    badge.className = 'font-label-sm text-[12px] text-secondary font-medium';
    badge.classList.remove('hidden');
  }

  const formData = new FormData();
  formData.append('ajax_action', 'save_traits');
  formData.append('pet_name', petName);
  formData.append('original_name', getCurrentOriginalPetName());
  formData.append('type', document.getElementById('field_type')?.value || '');
  formData.append('breed', document.getElementById('field_breed')?.value || '');
  formData.append('traits', traits);

  fetch('ADD_PET_LISTING.php', {
    method: 'POST',
    body: formData
  })
  .then(res => res.json())
  .then(data => {
    if (badge) {
      if (data.success) {
        badge.textContent = data.deferred ? '✓ Ready to save on Publish' : ('✓ Saved for ' + (data.pet || petName));
        badge.className = 'font-label-sm text-[12px] text-emerald-600 font-bold';
        setTimeout(() => { badge.classList.add('hidden'); }, 3500);
      } else {
        badge.textContent = 'Save failed: ' + (data.error || 'Server error');
        badge.className = 'font-label-sm text-[12px] text-red-600 font-bold';
      }
    }
  })
  .catch(err => {
    if (badge) {
      badge.textContent = 'Sync error';
      badge.className = 'font-label-sm text-[12px] text-red-600 font-bold';
    }
  });
}

let currentGallery = <?= json_encode($curGallery, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
let targetUploadSlot = 0;

function renderGallerySlots() {
  const container = document.getElementById('gallery_slots_container');
  const countLabel = document.getElementById('gallery_count_label');
  const dossierCountLabel = document.getElementById('dossier_gallery_count');
  const hiddenInput = document.getElementById('field_gallery_photos');

  if (!container) return;

  if (hiddenInput) {
    hiddenInput.value = JSON.stringify(currentGallery);
  }
  if (countLabel) {
    countLabel.textContent = currentGallery.length;
  }
  if (dossierCountLabel) {
    dossierCountLabel.textContent = currentGallery.length + ' / 4 Photos';
  }

  let html = '';
  for (let i = 0; i < 4; i++) {
    const photo = currentGallery[i];
    if (photo && photo.trim() !== '') {
      const cleanPhoto = photo.trim();
      const imgSrc = (cleanPhoto.startsWith('../') || cleanPhoto.startsWith('http') || cleanPhoto.startsWith('data:')) ? cleanPhoto : '../' + cleanPhoto.replace(/^\/+/, '');
      html += `
        <div class="relative group rounded-lg overflow-hidden aspect-square bg-[#EAEAEA] border border-outline-variant shadow-xs">
          <img src="${escapeHtml(imgSrc)}" alt="Photo ${i + 1}" class="w-full h-full object-cover transition-transform group-hover:scale-105" loading="lazy" decoding="async" onerror="this.src=BLANK_PET_PLACEHOLDER"/>
          <button type="button" onclick="removeGallerySlot(${i})" class="absolute top-1.5 right-1.5 w-6 h-6 rounded-full bg-[#1F1F1F]/70 hover:bg-error text-on-primary flex items-center justify-center transition-colors cursor-pointer shadow-xs" title="Remove Photo ${i + 1}">
            <span class="material-symbols-outlined text-[14px]">close</span>
          </button>
          <div class="absolute bottom-1 left-1 px-1.5 py-0.5 rounded bg-[#1F1F1F]/60 text-on-primary font-code-num text-[10px]">Photo ${i + 1}</div>
        </div>
      `;
    } else {
      html += `
        <div onclick="triggerSlotUpload(${i})" class="rounded-lg aspect-square bg-surface-container-low border border-dashed border-outline hover:border-primary hover:bg-surface-container-lowest transition-all flex flex-col items-center justify-center gap-1.5 p-3 text-center cursor-pointer group shadow-2xs">
          <span class="material-symbols-outlined text-[24px] text-primary group-hover:scale-110 transition-transform">add_photo_alternate</span>
          <span class="font-label-sm text-label-sm font-semibold text-on-surface">Add Photo</span>
          <span class="font-code-num text-[10px] text-secondary">Slot ${i + 1} of 4</span>
        </div>
      `;
    }
  }
  container.innerHTML = html;
}

function triggerSlotUpload(slotIndex) {
  targetUploadSlot = slotIndex;
  const fileInput = document.getElementById('slotPhotoInput');
  if (fileInput) {
    fileInput.value = '';
    fileInput.click();
  }
}

function handleSlotUpload(input) {
  if (!input.files || !input.files[0]) return;
  const file = input.files[0];
  const petName = getCurrentAjaxPetName();
  const statusEl = document.getElementById('gallery_status_msg');

  if (statusEl) {
    statusEl.textContent = 'Uploading...';
    statusEl.classList.remove('hidden');
    statusEl.className = 'font-label-sm text-[12px] text-secondary font-medium';
  }

  const fd = new FormData();
  fd.append('ajax_action', 'upload_media');
  fd.append('target', 'slot');
  fd.append('slot_index', targetUploadSlot);
  fd.append('pet_name', petName);
  fd.append('original_name', getCurrentOriginalPetName());
  fd.append('type', document.getElementById('field_type')?.value || '');
  fd.append('breed', document.getElementById('field_breed')?.value || '');
  fd.append('file', file);

  fetch('ADD_PET_LISTING.php', {
    method: 'POST',
    body: fd
  })
  .then(r => r.json())
  .then(data => {
    if (data.success && (data.gallery || data.photo)) {
      let placedIdx = targetUploadSlot;
      if (Array.isArray(data.gallery)) {
        currentGallery = data.gallery.slice(0, 4);
        placedIdx = typeof data.slot_index === 'number' ? data.slot_index : Math.max(0, currentGallery.length - 1);
      } else if (data.photo) {
        if (targetUploadSlot < currentGallery.length) {
          currentGallery[targetUploadSlot] = data.photo;
          placedIdx = targetUploadSlot;
        } else {
          placedIdx = Math.min(3, currentGallery.length);
          currentGallery[placedIdx] = data.photo;
        }
        currentGallery = currentGallery.slice(0, 4);
      }
      renderGallerySlots();
      if (statusEl) {
        statusEl.textContent = '✓ Photo added to Slot ' + (placedIdx + 1);
        statusEl.className = 'font-label-sm text-[12px] text-emerald-600 font-semibold';
        setTimeout(() => { statusEl.classList.add('hidden'); }, 3500);
      }
    } else {
      if (statusEl) {
        statusEl.textContent = 'Upload failed: ' + (data.error || 'Server error');
        statusEl.className = 'font-label-sm text-[12px] text-red-600 font-semibold';
      }
    }
  })
  .catch(err => {
    if (statusEl) {
      statusEl.textContent = 'Upload error';
      statusEl.className = 'font-label-sm text-[12px] text-red-600 font-semibold';
    }
  })
  .finally(() => {
    input.value = '';
  });
}

function removeGallerySlot(slotIndex) {
  if (slotIndex < 0 || slotIndex >= currentGallery.length) return;
  const petName = getCurrentAjaxPetName();
  const statusEl = document.getElementById('gallery_status_msg');

  currentGallery.splice(slotIndex, 1);
  renderGallerySlots();

  const fd = new FormData();
  fd.append('ajax_action', 'save_gallery');
  fd.append('pet_name', petName);
  fd.append('original_name', getCurrentOriginalPetName());
  fd.append('type', document.getElementById('field_type')?.value || '');
  fd.append('breed', document.getElementById('field_breed')?.value || '');
  fd.append('gallery_photos', JSON.stringify(currentGallery));

  fetch('ADD_PET_LISTING.php', {
    method: 'POST',
    body: fd
  })
  .then(r => r.json())
  .then(data => {
    if (statusEl) {
      statusEl.textContent = '✓ Photo removed from gallery';
      statusEl.className = 'font-label-sm text-[12px] text-emerald-600 font-semibold';
      statusEl.classList.remove('hidden');
      setTimeout(() => { statusEl.classList.add('hidden'); }, 3000);
    }
  })
  .catch(() => {});
}

function handleHeroUpload(input) {
  if (!input.files || !input.files[0]) return;
  const file = input.files[0];
  const petName = getCurrentAjaxPetName();
  const statusEl = document.getElementById('hero_upload_status');

  if (statusEl) {
    statusEl.textContent = 'Uploading...';
    statusEl.classList.remove('hidden');
    statusEl.className = 'font-label-sm text-[12px] text-secondary font-medium';
  }

  const fd = new FormData();
  fd.append('ajax_action', 'upload_media');
  fd.append('target', 'hero');
  fd.append('pet_name', petName);
  fd.append('original_name', getCurrentOriginalPetName());
  fd.append('type', document.getElementById('field_type')?.value || '');
  fd.append('breed', document.getElementById('field_breed')?.value || '');
  fd.append('file', file);

  fetch('ADD_PET_LISTING.php', {
    method: 'POST',
    body: fd
  })
  .then(r => r.json())
  .then(data => {
    if (data.success && data.photo) {
      const relPhoto = data.photo;
      const adminPhotoSrc = (relPhoto.startsWith('../') || relPhoto.startsWith('http')) ? relPhoto : '../' + relPhoto;
      const heroImg = document.getElementById('hero_image_display');
      if (heroImg) heroImg.src = adminPhotoSrc;

      const previewHeroImg = document.getElementById('card_preview_img');
      if (previewHeroImg) previewHeroImg.src = adminPhotoSrc;

      const fieldPhoto = document.getElementById('field_photo');
      if (fieldPhoto) fieldPhoto.value = relPhoto;

      const heroFn = document.getElementById('hero_filename');
      if (heroFn) heroFn.textContent = file.name;

      const heroSz = document.getElementById('hero_filesize');
      if (heroSz) heroSz.textContent = (file.size > 1048576) ? (file.size / 1048576).toFixed(1) + ' MB' : (file.size / 1024).toFixed(0) + ' KB';

      const heroDim = document.getElementById('hero_dimensions');
      if (heroDim) {
        const probeImg = new Image();
        probeImg.onload = function() {
          if (probeImg.naturalWidth && probeImg.naturalHeight) {
            heroDim.textContent = probeImg.naturalWidth + ' × ' + probeImg.naturalHeight + 'px';
          }
        };
        probeImg.src = adminPhotoSrc;
      }

      if (statusEl) {
        statusEl.textContent = data.deferred ? '✓ Hero image staged (click Publish to save)' : '✓ Hero image replaced';
        statusEl.className = 'font-label-sm text-[12px] text-emerald-600 font-semibold';
        setTimeout(() => { statusEl.classList.add('hidden'); }, 3000);
      }
    } else {
      if (statusEl) {
        statusEl.textContent = 'Upload failed: ' + (data.error || 'Server error');
        statusEl.className = 'font-label-sm text-[12px] text-red-600 font-semibold';
      }
    }
  })
  .catch(() => {
    if (statusEl) {
      statusEl.textContent = 'Upload error';
      statusEl.className = 'font-label-sm text-[12px] text-red-600 font-semibold';
    }
  })
  .finally(() => {
    input.value = '';
  });
}

function onBadgeToggle() {
  const vac = document.getElementById('badge_vaccinated')?.checked ? 1 : 0;
  const fiv = document.getElementById('badge_fiv_felv')?.checked ? 1 : 0;
  const she = document.getElementById('badge_verified_shelter')?.checked ? 1 : 0;
  const total = vac + fiv + she;
  const pct = Math.round((total / 3) * 100);

  const pctEl = document.getElementById('preview_badges_pct');
  if (pctEl) pctEl.textContent = pct + '%';

  const petName = getCurrentAjaxPetName();
  const suitNotes = document.getElementById('field_suitability_notes')?.value?.trim() || '';
  const badgesPayload = {
    vaccinated: vac,
    fiv_felv: fiv,
    verified_shelter: she
  };
  if (suitNotes !== '') {
    badgesPayload.suitability_notes = suitNotes;
  }
  const badgesJson = JSON.stringify(badgesPayload);

  const statusMsg = document.getElementById('badge_status_msg');
  if (statusMsg) {
    statusMsg.textContent = 'Saving...';
    statusMsg.classList.remove('hidden');
    statusMsg.className = 'font-label-sm text-[12px] text-secondary font-medium';
  }

  const fd = new FormData();
  fd.append('ajax_action', 'save_badges');
  fd.append('pet_name', petName);
  fd.append('original_name', getCurrentOriginalPetName());
  fd.append('type', document.getElementById('field_type')?.value || '');
  fd.append('breed', document.getElementById('field_breed')?.value || '');
  fd.append('trust_badges', badgesJson);

  fetch('ADD_PET_LISTING.php', {
    method: 'POST',
    body: fd
  })
  .then(r => r.json())
  .then(data => {
    if (statusMsg) {
      if (data.success) {
        statusMsg.textContent = data.deferred ? '✓ Badges ready to save on Publish' : '✓ Trust badges updated';
        statusMsg.className = 'font-label-sm text-[12px] text-emerald-600 font-semibold';
        setTimeout(() => { statusMsg.classList.add('hidden'); }, 3000);
      } else {
        statusMsg.textContent = 'Update failed';
        statusMsg.className = 'font-label-sm text-[12px] text-red-600 font-semibold';
      }
    }
  })
  .catch(() => {
    if (statusMsg) {
      statusMsg.textContent = 'Sync error';
      statusMsg.className = 'font-label-sm text-[12px] text-red-600 font-semibold';
    }
  });
}

function syncPreview() {
  const nameRaw = document.getElementById('field_pet_name')?.value?.trim() || '';
  const name = nameRaw || 'Pet';
  const age = document.getElementById('field_age')?.value || '';
  const breed = document.getElementById('field_breed')?.value || '';
  const feeRaw = document.getElementById('field_fee')?.value;
  const feeNum = (feeRaw !== undefined && String(feeRaw).trim() !== '') ? parseFloat(feeRaw) : 1500;
  const safeFeeNum = isNaN(feeNum) ? 1500 : feeNum;
  const feeFormatted = safeFeeNum.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const loc = document.getElementById('field_location')?.value || '';
  const status = document.getElementById('field_status')?.value || 'available';
  const genderRadio = document.querySelector('input[name="gender"]:checked');
  const gender = genderRadio ? genderRadio.value : 'Female';

  const previewName = document.getElementById('card_preview_name');
  if (previewName) previewName.textContent = name;

  const bioLabel = document.getElementById('label_bio_name');
  if (bioLabel) bioLabel.textContent = name;

  const previewAge = document.getElementById('card_preview_age');
  if (previewAge) previewAge.textContent = age;

  const previewBreedGender = document.getElementById('card_preview_breed_gender');
  if (previewBreedGender) previewBreedGender.textContent = (breed ? breed : 'Mixed') + ' • ' + gender;

  const previewFee = document.getElementById('card_preview_fee');
  if (previewFee) previewFee.textContent = '₱' + feeFormatted;

  const previewLoc = document.getElementById('card_preview_loc');
  if (previewLoc) previewLoc.textContent = loc;

  const previewStatus = document.getElementById('card_preview_status');
  if (previewStatus) previewStatus.textContent = status.charAt(0).toUpperCase() + status.slice(1);

  const profileHref = '../Pet_details.php?pet=' + encodeURIComponent(nameRaw || name);
  const previewLink = document.getElementById('card_preview_link');
  if (previewLink) previewLink.href = profileHref;

  const topPreviewLink = document.getElementById('top_preview_profile_link');
  if (topPreviewLink) topPreviewLink.href = profileHref;
}

document.addEventListener('DOMContentLoaded', () => {
  initTraitChips();
  renderGallerySlots();

  const activeTraitsEl = document.getElementById('active_traits_container');
  if (activeTraitsEl) {
    activeTraitsEl.addEventListener('click', (ev) => {
      const btn = ev.target.closest('[data-remove-trait]');
      if (btn) {
        removeTraitChip(btn.getAttribute('data-remove-trait') || '');
      }
    });
  }
  const availTraitsEl = document.getElementById('available_traits_container');
  if (availTraitsEl) {
    availTraitsEl.addEventListener('click', (ev) => {
      const btn = ev.target.closest('[data-add-trait]');
      if (btn) {
        addTraitChip(btn.getAttribute('data-add-trait') || '');
      }
    });
  }

  const initVac = document.getElementById('badge_vaccinated')?.checked ? 1 : 0;
  const initFiv = document.getElementById('badge_fiv_felv')?.checked ? 1 : 0;
  const initShe = document.getElementById('badge_verified_shelter')?.checked ? 1 : 0;
  const initPctEl = document.getElementById('preview_badges_pct');
  if (initPctEl) initPctEl.textContent = Math.round(((initVac + initFiv + initShe) / 3) * 100) + '%';
  ['field_pet_name', 'field_age', 'field_breed', 'field_fee', 'field_location', 'field_status'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
      el.addEventListener('input', syncPreview);
      el.addEventListener('change', syncPreview);
    }
  });
  syncPreview();
  initBioFormattingToolbar();
  initCropFrameDialog();
});

// ---- Rich-Text Bio Formatting Toolbar (with focusgroup fallback) ----
function renderBioMarkdownHtml(raw) {
  const esc = String(raw || '')
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  const lines = esc.split(/\r?\n/);
  const out = [];
  let inUl = false, inOl = false;
  const closeLists = () => {
    if (inUl) { out.push('</ul>'); inUl = false; }
    if (inOl) { out.push('</ol>'); inOl = false; }
  };
  const inlineFmt = (s) => s
    .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
    .replace(/__(.+?)__/g, '<u>$1</u>')
    .replace(/\*(.+?)\*/g, '<em>$1</em>')
    .replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener" class="text-primary underline">$1</a>');

  lines.forEach(line => {
    const t = line.trim();
    if (/^[-*]\s+/.test(t)) {
      if (inOl) { out.push('</ol>'); inOl = false; }
      if (!inUl) { out.push('<ul class="list-disc pl-5 space-y-1">'); inUl = true; }
      out.push('<li>' + inlineFmt(t.replace(/^[-*]\s+/, '')) + '</li>');
    } else if (/^\d+\.\s+/.test(t)) {
      if (inUl) { out.push('</ul>'); inUl = false; }
      if (!inOl) { out.push('<ol class="list-decimal pl-5 space-y-1">'); inOl = true; }
      out.push('<li>' + inlineFmt(t.replace(/^\d+\.\s+/, '')) + '</li>');
    } else if (/^&gt;\s?/.test(t)) {
      closeLists();
      out.push('<blockquote class="border-l-2 border-primary pl-3 italic text-secondary">' + inlineFmt(t.replace(/^&gt;\s?/, '')) + '</blockquote>');
    } else if (t === '') {
      closeLists();
    } else {
      closeLists();
      out.push('<p>' + inlineFmt(t) + '</p>');
    }
  });
  closeLists();
  return out.join('') || '<p class="text-secondary italic">Bio preview will appear here as you type...</p>';
}

function initBioFormattingToolbar() {
  const bar = document.getElementById('bioFormatToolbar');
  const ta = document.getElementById('field_bio');
  const preview = document.getElementById('bioFormattedPreview');
  const toggleBtn = document.getElementById('toggleBioPreviewBtn');
  const statusEl = document.getElementById('bioToolbarStatus');
  if (!bar || !ta) return;

  const announce = (msg) => {
    if (!statusEl) return;
    statusEl.textContent = msg;
    clearTimeout(statusEl._t);
    statusEl._t = setTimeout(() => { statusEl.textContent = ''; }, 2000);
  };

  const applyBioCommand = (cmd) => {
    const start = ta.selectionStart ?? ta.value.length;
    const end = ta.selectionEnd ?? ta.value.length;
    const sel = ta.value.slice(start, end);
    let replacement = sel;
    let cursorOffset = 0;

    if (cmd === 'bold') {
      replacement = '**' + (sel || 'bold text') + '**';
      cursorOffset = sel ? replacement.length : 2;
    } else if (cmd === 'italic') {
      replacement = '*' + (sel || 'italic text') + '*';
      cursorOffset = sel ? replacement.length : 1;
    } else if (cmd === 'underline') {
      replacement = '__' + (sel || 'underlined text') + '__';
      cursorOffset = sel ? replacement.length : 2;
    } else if (cmd === 'ul') {
      const lines = (sel || 'Highlight point').split(/\r?\n/);
      replacement = lines.map(l => '- ' + l.replace(/^[-*]\s+/, '')).join('\n');
      cursorOffset = replacement.length;
    } else if (cmd === 'ol') {
      const lines = (sel || 'First step').split(/\r?\n/);
      replacement = lines.map((l, idx) => (idx + 1) + '. ' + l.replace(/^\d+\.\s+/, '')).join('\n');
      cursorOffset = replacement.length;
    } else if (cmd === 'quote') {
      const lines = (sel || 'Shelter counselor note').split(/\r?\n/);
      replacement = lines.map(l => '> ' + l.replace(/^>\s?/, '')).join('\n');
      cursorOffset = replacement.length;
    } else if (cmd === 'link') {
      const url = window.prompt('Enter destination URL (e.g. https://adoptly.ph):', 'https://');
      if (!url || !url.trim()) return;
      const cleanUrl = url.trim();
      replacement = '[' + (sel || 'Learn more') + '](' + cleanUrl + ')';
      cursorOffset = replacement.length;
    }

    ta.setRangeText(replacement, start, end, 'end');
    ta.focus();
    if (!sel && (cmd === 'bold' || cmd === 'italic' || cmd === 'underline')) {
      ta.setSelectionRange(start + cursorOffset, start + replacement.length - cursorOffset);
    }
    if (preview && !preview.classList.contains('hidden')) {
      preview.innerHTML = renderBioMarkdownHtml(ta.value);
    }
    announce('Applied ' + cmd + ' formatting');
  };

  bar.querySelectorAll('button[data-bio-cmd]').forEach(btn => {
    btn.addEventListener('click', () => applyBioCommand(btn.getAttribute('data-bio-cmd')));
  });

  if (toggleBtn && preview) {
    toggleBtn.addEventListener('click', () => {
      const next = toggleBtn.getAttribute('aria-pressed') !== 'true';
      toggleBtn.setAttribute('aria-pressed', next ? 'true' : 'false');
      preview.classList.toggle('hidden', !next);
      if (next) preview.innerHTML = renderBioMarkdownHtml(ta.value);
    });
    ta.addEventListener('input', () => {
      if (!preview.classList.contains('hidden')) {
        preview.innerHTML = renderBioMarkdownHtml(ta.value);
      }
    });
  }

  // Fallback roving tabindex for browsers without native focusgroup support
  if (!('focusGroup' in HTMLElement.prototype)) {
    const items = Array.from(bar.querySelectorAll('button'));
    items.forEach((b, i) => { b.tabIndex = i === 0 ? 0 : -1; });
    bar.addEventListener('focusin', (ev) => {
      if (items.includes(ev.target)) {
        items.forEach(b => { b.tabIndex = b === ev.target ? 0 : -1; });
      }
    });
    bar.addEventListener('keydown', (ev) => {
      const idx = items.indexOf(document.activeElement);
      if (idx === -1) return;
      const rtl = getComputedStyle(bar).direction === 'rtl';
      let nextIdx = -1;
      if (ev.key === 'ArrowRight') nextIdx = (idx + (rtl ? -1 : 1) + items.length) % items.length;
      else if (ev.key === 'ArrowLeft') nextIdx = (idx + (rtl ? 1 : -1) + items.length) % items.length;
      else if (ev.key === 'Home') nextIdx = 0;
      else if (ev.key === 'End') nextIdx = items.length - 1;
      if (nextIdx !== -1) {
        ev.preventDefault();
        items[nextIdx].focus();
      }
    });
  }
}

// ---- Interactive Canvas Crop & Frame Hero Photo Modal ----
let cropSourceImg = null;
function openCropFrameDialog() {
  const dlg = document.getElementById('cropFrameDialog');
  const heroImg = document.getElementById('hero_image_display');
  const statusEl = document.getElementById('cropFrameStatus');
  if (!dlg || !heroImg) return;
  if (statusEl) statusEl.textContent = '';

  const img = new Image();
  img.crossOrigin = 'anonymous';
  img.onload = () => {
    cropSourceImg = img;
    drawCropCanvas();
  };
  img.onerror = () => {
    cropSourceImg = null;
    if (statusEl) statusEl.textContent = 'Upload a hero image first to crop and frame.';
  };
  img.src = heroImg.src;

  if (typeof dlg.showModal === 'function') dlg.showModal();
  else dlg.setAttribute('open', '');
}

function drawCropCanvas() {
  const canvas = document.getElementById('cropPreviewCanvas');
  if (!canvas || !cropSourceImg) return;
  const aspectVal = document.getElementById('cropAspectSelect')?.value || '4:3';
  const zoom = parseFloat(document.getElementById('cropZoomRange')?.value || '100') / 100;
  const focusX = parseFloat(document.getElementById('cropFocusXRange')?.value || '50') / 100;
  const focusY = parseFloat(document.getElementById('cropFocusYRange')?.value || '50') / 100;

  const dims = aspectVal === '1:1' ? [600, 600] : (aspectVal === '16:9' ? [640, 360] : [640, 480]);
  canvas.width = dims[0];
  canvas.height = dims[1];

  const ctx = canvas.getContext('2d');
  ctx.fillStyle = '#F4EFEA';
  ctx.fillRect(0, 0, canvas.width, canvas.height);

  const iw = cropSourceImg.naturalWidth || cropSourceImg.width;
  const ih = cropSourceImg.naturalHeight || cropSourceImg.height;
  const baseScale = Math.max(canvas.width / iw, canvas.height / ih);
  const drawW = iw * baseScale * zoom;
  const drawH = ih * baseScale * zoom;
  const dx = (canvas.width - drawW) * focusX;
  const dy = (canvas.height - drawH) * focusY;

  ctx.drawImage(cropSourceImg, dx, dy, drawW, drawH);

  // Update readout badges
  const zLbl = document.getElementById('cropZoomReadout');
  const xLbl = document.getElementById('cropXReadout');
  const yLbl = document.getElementById('cropYReadout');
  if (zLbl) zLbl.textContent = Math.round(zoom * 100) + '%';
  if (xLbl) xLbl.textContent = Math.round(focusX * 100) + '%';
  if (yLbl) yLbl.textContent = Math.round(focusY * 100) + '%';
}

function initCropFrameDialog() {
  const dlg = document.getElementById('cropFrameDialog');
  if (!dlg) return;

  ['cropAspectSelect', 'cropZoomRange', 'cropFocusXRange', 'cropFocusYRange'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
      el.addEventListener('input', drawCropCanvas);
      el.addEventListener('change', drawCropCanvas);
    }
  });

  document.getElementById('cropPresetCenter')?.addEventListener('click', () => {
    document.getElementById('cropZoomRange').value = 100;
    document.getElementById('cropFocusXRange').value = 50;
    document.getElementById('cropFocusYRange').value = 50;
    drawCropCanvas();
  });
  document.getElementById('cropPresetFace')?.addEventListener('click', () => {
    document.getElementById('cropZoomRange').value = 125;
    document.getElementById('cropFocusXRange').value = 50;
    document.getElementById('cropFocusYRange').value = 22;
    drawCropCanvas();
  });

  const closeDlg = () => {
    if (typeof dlg.close === 'function') dlg.close();
    else dlg.removeAttribute('open');
  };
  document.getElementById('closeCropFrameBtn')?.addEventListener('click', closeDlg);
  document.getElementById('cancelCropFrameBtn')?.addEventListener('click', closeDlg);

  // Light-dismiss fallback when <dialog closedby="any"> is unsupported
  if (!('closedBy' in HTMLDialogElement.prototype)) {
    const isOut = (e) => {
      const r = dlg.getBoundingClientRect();
      return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
    };
    let downOut = false;
    dlg.addEventListener('pointerdown', e => { downOut = isOut(e); });
    dlg.addEventListener('pointerup', e => { if (downOut && isOut(e)) closeDlg(); downOut = false; });
  }

  document.getElementById('applyCropFrameBtn')?.addEventListener('click', () => {
    const canvas = document.getElementById('cropPreviewCanvas');
    const statusEl = document.getElementById('cropFrameStatus');
    const applyBtn = document.getElementById('applyCropFrameBtn');
    if (!canvas || !cropSourceImg) {
      if (statusEl) statusEl.textContent = 'No image loaded to crop.';
      return;
    }
    if (applyBtn) applyBtn.disabled = true;
    if (statusEl) statusEl.textContent = 'Saving cropped hero image...';

    canvas.toBlob((blob) => {
      if (!blob) {
        if (applyBtn) applyBtn.disabled = false;
        if (statusEl) statusEl.textContent = 'Could not generate cropped image.';
        return;
      }
      const fd = new FormData();
      fd.append('ajax_action', 'upload_media');
      fd.append('target', 'hero');
      fd.append('pet_name', document.getElementById('field_pet_name')?.value?.trim() || 'new');
      fd.append('original_name', getCurrentOriginalPetName());
      fd.append('file', blob, 'hero_cropped.jpg');

      fetch('ADD_PET_LISTING.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
          if (data.success && data.photo) {
            const rel = data.photo;
            const srcUrl = '../' + rel.replace(/^(\.\.\/)+/, '') + '?t=' + Date.now();
            const fieldPhoto = document.getElementById('field_photo');
            if (fieldPhoto) fieldPhoto.value = rel;
            const heroDisp = document.getElementById('hero_image_display');
            if (heroDisp) heroDisp.src = srcUrl;
            const cardPrev = document.getElementById('card_preview_img');
            if (cardPrev) cardPrev.src = srcUrl;
            const dimEl = document.getElementById('hero_dimensions');
            if (dimEl) dimEl.textContent = canvas.width + ' × ' + canvas.height + 'px';
            const heroStatus = document.getElementById('hero_upload_status');
            if (heroStatus) {
              heroStatus.textContent = data.deferred ? '✓ Cropped image ready (Publish to save)' : '✓ Cropped hero image saved';
              heroStatus.classList.remove('hidden');
            }
            closeDlg();
          } else {
            if (statusEl) statusEl.textContent = data.error || 'Failed to upload cropped photo.';
          }
        })
        .catch(() => {
          if (statusEl) statusEl.textContent = 'Network error while saving crop.';
        })
        .finally(() => {
          if (applyBtn) applyBtn.disabled = false;
        });
    }, 'image/jpeg', 0.92);
  });
}
</script>

<!-- Crop & Frame Hero Photo Modal -->
<dialog id="cropFrameDialog" closedby="any" aria-labelledby="cropFrameTitle" class="p-0 rounded-2xl border border-outline-variant shadow-2xl w-[92vw] max-w-xl bg-white text-on-surface m-auto overflow-hidden">
  <div class="bg-[#1F1F1F] text-white px-5 py-3.5 flex items-center justify-between gap-3">
    <div>
      <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">HERO MEDIA FRAMING</span>
      <h1 id="cropFrameTitle" class="text-sm font-bold text-white">Crop &amp; Frame Hero Cover Image</h1>
    </div>
    <button type="button" id="closeCropFrameBtn" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-sm font-bold cursor-pointer" aria-label="Close crop dialog">✕</button>
  </div>
  <div class="p-5 space-y-4">
    <div class="rounded-xl overflow-hidden border border-outline-variant bg-[#F4EFEA] flex items-center justify-center max-h-[300px]">
      <canvas id="cropPreviewCanvas" width="640" height="480" class="max-w-full max-h-[296px] h-auto w-auto block"></canvas>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
      <div class="flex flex-col gap-1">
        <label for="cropAspectSelect" class="font-semibold text-secondary">Frame Aspect Ratio</label>
        <select id="cropAspectSelect" class="h-8 px-2.5 rounded border border-outline-variant bg-surface-container-low text-xs font-semibold">
          <option value="4:3" selected>4:3 Catalog Card (Recommended)</option>
          <option value="1:1">1:1 Square Thumbnail</option>
          <option value="16:9">16:9 Wide Banner</option>
        </select>
      </div>
      <div class="flex flex-col gap-1">
        <label class="font-semibold text-secondary">Quick Framing Presets</label>
        <div class="flex items-center gap-2">
          <button type="button" id="cropPresetCenter" class="flex-1 h-8 px-2.5 rounded border border-outline-variant bg-white hover:bg-surface-container-low text-[11px] font-semibold cursor-pointer">Center / Reset</button>
          <button type="button" id="cropPresetFace" class="flex-1 h-8 px-2.5 rounded border border-outline-variant bg-white hover:bg-surface-container-low text-[11px] font-semibold cursor-pointer">Focus Face (Top)</button>
        </div>
      </div>
    </div>
    <div class="space-y-2.5 text-xs bg-surface-container-low p-3 rounded-lg border border-outline-variant">
      <div class="flex items-center gap-3">
        <label for="cropZoomRange" class="w-24 font-semibold text-secondary">Zoom</label>
        <input id="cropZoomRange" type="range" min="100" max="220" value="100" class="flex-1 accent-primary cursor-pointer"/>
        <span id="cropZoomReadout" class="w-10 text-right font-mono font-bold">100%</span>
      </div>
      <div class="flex items-center gap-3">
        <label for="cropFocusXRange" class="w-24 font-semibold text-secondary">Pan Horizontal</label>
        <input id="cropFocusXRange" type="range" min="0" max="100" value="50" class="flex-1 accent-primary cursor-pointer"/>
        <span id="cropXReadout" class="w-10 text-right font-mono font-bold">50%</span>
      </div>
      <div class="flex items-center gap-3">
        <label for="cropFocusYRange" class="w-24 font-semibold text-secondary">Pan Vertical</label>
        <input id="cropFocusYRange" type="range" min="0" max="100" value="50" class="flex-1 accent-primary cursor-pointer"/>
        <span id="cropYReadout" class="w-10 text-right font-mono font-bold">50%</span>
      </div>
    </div>
    <p id="cropFrameStatus" role="status" class="text-xs font-semibold text-primary min-h-[16px]"></p>
    <div class="flex items-center justify-end gap-2 pt-2 border-t border-outline-variant">
      <button type="button" id="cancelCropFrameBtn" class="px-4 py-2 rounded-lg border border-outline-variant bg-white hover:bg-surface-container-low text-xs font-semibold text-secondary cursor-pointer">Cancel</button>
      <button type="button" id="applyCropFrameBtn" autofocus class="px-4 py-2 rounded-lg bg-primary hover:bg-primary-container text-white text-xs font-bold shadow-xs cursor-pointer">Apply &amp; Save Cropped Photo</button>
    </div>
  </div>
</dialog>
</body></html>
