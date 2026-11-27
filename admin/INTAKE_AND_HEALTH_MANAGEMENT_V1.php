<?php 
header('Content-Type: text/html; charset=UTF-8'); 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/admin_helpers.php';
admin_require_login();
admin_require_permission('medical_records', 'Intake & Health Management');

$intakeAdmin = get_logged_in_admin_profile();
$intakeMsg = '';
$intakeErr = '';
$requestedPetParam = trim((string)($_GET['pet'] ?? ''));
if (!empty($_GET['new'])) {
    unset($_SESSION['intake_draft']);
}

$intakeTypeLabels = [
    'stray' => 'Stray / Animal Control Pick-up',
    'surrender' => 'Owner Surrender',
    'transfer' => 'Rescue Partner Transfer',
    'shelter-birth' => 'Born in Shelter / Foster Care',
];
$healthStatusMap = [
    'excellent' => 'Excellent - Cleared for immediate rehoming',
    'good' => 'Good - Minor Observation',
    'fair' => 'Fair - Under Evaluation',
    'medical-hold' => 'Medical Hold - Immediate Care Required',
];

$loadedPetRow = null;
if ($requestedPetParam !== '') {
    $loadedPetRow = db_get_pet_listing($requestedPetParam);
    if (!$loadedPetRow) {
        if (!defined('ADOPTLY_PET_DATA_ONLY')) {
            define('ADOPTLY_PET_DATA_ONLY', true);
        }
        require_once dirname(__DIR__) . '/php/Browse_page.php';
        if (isset($morePets) && is_array($morePets)) {
            foreach ($morePets as $mp) {
                if (strcasecmp(trim((string)($mp['name'] ?? '')), $requestedPetParam) === 0) {
                    $loadedPetRow = [
                        'id' => 0,
                        'name' => $mp['name'],
                        'type' => $mp['type'] ?? 'Cat',
                        'breed' => $mp['breed'] ?? '',
                        'age' => $mp['age'] ?? 'Adult (3 - 7 yrs)',
                        'gender' => $mp['gender'] ?? 'Female',
                        'fee' => '₱1,500.00',
                        'photo' => !empty($mp['img']) ? ('photos/' . ltrim(preg_replace('/^(?:\.\.\/)*photos\//', '', (string)$mp['img']), '/')) : '',
                        'status' => 'available',
                    ];
                    break;
                }
            }
        }
    }
}

$postedForm = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $postedForm = $_POST;
    $formMode = trim((string)($_POST['intake_action'] ?? 'finalize'));
    $petName = trim((string)($_POST['pet_name'] ?? ''));
    $originalName = trim((string)($_POST['original_name'] ?? ''));
    $petId = (int)($_POST['pet_id'] ?? 0);
    $speciesRaw = strtolower(trim((string)($_POST['species'] ?? 'cats')));
    if (str_contains($speciesRaw, 'dog')) {
        $species = 'Dog';
    } elseif (str_contains($speciesRaw, 'rabbit')) {
        $species = 'Rabbit';
    } elseif (str_contains($speciesRaw, 'bird')) {
        $species = 'Bird';
    } elseif (str_contains($speciesRaw, 'hamster')) {
        $species = 'Hamster';
    } elseif (str_contains($speciesRaw, 'small') || str_contains($speciesRaw, 'other')) {
        $species = 'Other';
    } else {
        $species = 'Cat';
    }
    $breed = trim((string)($_POST['breed'] ?? ''));
    $gender = ucfirst(strtolower(trim((string)($_POST['gender'] ?? 'Female'))));
    $ageStage = trim((string)($_POST['age_group'] ?? 'Kitten (< 1 yr)'));
    $weightVal = trim((string)($_POST['weight_val'] ?? ''));
    $feeRaw = preg_replace('/[^0-9.]/', '', (string)($_POST['adoption_fee'] ?? '1500.00'));
    $feeNum = $feeRaw !== '' ? (float)$feeRaw : 1500.00;
    $feeDisplay = db_format_peso($feeNum);
    $status = strtolower(trim((string)($_POST['catalog_status'] ?? 'available')));
    $notes = trim((string)($_POST['intake_notes'] ?? ''));
    $clinicalNotes = trim((string)($_POST['clinical_notes'] ?? ''));
    $housing = trim((string)($_POST['housing_location'] ?? ''));
    $intakeDate = trim((string)($_POST['intake_date'] ?? date('Y-m-d')));
    $intakeTypeKey = trim((string)($_POST['intake_type'] ?? 'surrender'));
    $intakeTypeLabel = $intakeTypeLabels[$intakeTypeKey] ?? 'Owner Surrender';
    $surrenderRef = trim((string)($_POST['surrender_ref'] ?? ('SUR-' . date('Y') . '-' . strtoupper(substr(md5(uniqid('', true)), 0, 4)) . '-PH')));
    $distinguishingMarks = trim((string)($_POST['distinguishing_marks'] ?? ''));
    $microchipId = trim((string)($_POST['microchip_id'] ?? ''));
    $spayedKey = trim((string)($_POST['spayed_status'] ?? 'No'));
    $healthKey = strtolower(trim((string)($_POST['health_status'] ?? 'excellent')));
    $vaxCore = !empty($_POST['vax_core']);
    $fivFelv = !empty($_POST['fiv_felv']);
    $vaxRabies = !empty($_POST['vax_rabies']);
    $dewormed = !empty($_POST['dewormed']);
    $publishImmediate = !empty($_POST['publish_immediately']);
    $quarantineBay = trim((string)($_POST['quarantine_bay'] ?? ''));
    $clinicalRecheck = !empty($_POST['clinical_recheck']) ? 1 : 0;

    // Preserve existing uploaded medical certificates + process newly uploaded files
    $existingCerts = [];
    if (!empty($_POST['existing_medical_certs_json'])) {
        $decCerts = json_decode((string)$_POST['existing_medical_certs_json'], true);
        if (is_array($decCerts)) {
            foreach ($decCerts as $cRow) {
                if (is_array($cRow) && !empty($cRow['name']) && !empty($cRow['path'])) {
                    $existingCerts[] = [
                        'name' => (string)$cRow['name'],
                        'path' => (string)$cRow['path'],
                        'size' => (string)($cRow['size'] ?? ''),
                        'uploaded_at' => (string)($cRow['uploaded_at'] ?? date('Y-m-d H:i:s')),
                        'uploaded_by' => (string)($cRow['uploaded_by'] ?? (get_current_admin_name() ?: 'Shelter Vet')),
                    ];
                }
            }
        }
    }
    $uploadedCertCount = 0;
    if (!empty($_FILES['medical_certificates']) && is_array($_FILES['medical_certificates']['name'] ?? null)) {
        $certUploadDir = dirname(__DIR__) . '/uploads/medical';
        if (!is_dir($certUploadDir)) {
            @mkdir($certUploadDir, 0775, true);
        }
        $allowedCertExts = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
        $fileCount = count($_FILES['medical_certificates']['name']);
        for ($i = 0; $i < $fileCount; $i++) {
            $errCode = (int)($_FILES['medical_certificates']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($errCode === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($errCode !== UPLOAD_ERR_OK) {
                $intakeErr = 'One or more medical files could not be uploaded (error code ' . $errCode . ').';
                continue;
            }
            $origCertName = basename((string)($_FILES['medical_certificates']['name'][$i] ?? ''));
            $certExt = strtolower(pathinfo($origCertName, PATHINFO_EXTENSION));
            $certSize = (int)($_FILES['medical_certificates']['size'][$i] ?? 0);
            $certTmp = (string)($_FILES['medical_certificates']['tmp_name'][$i] ?? '');
            if (!in_array($certExt, $allowedCertExts, true) || $certSize <= 0 || $certSize > 15 * 1024 * 1024) {
                $intakeErr = 'Medical attachments must be PDF, JPG, PNG, or WEBP up to 15 MB each.';
                continue;
            }
            $safeCertSlug = preg_replace('/[^A-Za-z0-9._-]/', '_', $origCertName);
            $destCertName = 'med_' . date('YmdHis') . '_' . substr(md5(uniqid('', true) . $i), 0, 6) . '_' . $safeCertSlug;
            $destCertAbs = $certUploadDir . '/' . $destCertName;
            if (is_uploaded_file($certTmp) && @move_uploaded_file($certTmp, $destCertAbs)) {
                $kb = max(1, (int)round($certSize / 1024));
                $existingCerts[] = [
                    'name' => $origCertName,
                    'path' => 'uploads/medical/' . $destCertName,
                    'size' => $kb >= 1024 ? (number_format($kb / 1024, 1) . ' MB') : ($kb . ' KB'),
                    'uploaded_at' => date('Y-m-d H:i:s'),
                    'uploaded_by' => get_current_admin_name() ?: 'Shelter Vet',
                ];
                $uploadedCertCount++;
            }
        }
    }
    $postedForm['existing_medical_certs_json'] = json_encode($existingCerts, JSON_UNESCAPED_SLASHES);

    if ($formMode === 'assign_quarantine' || $formMode === 'flag_recheck') {
        if ($formMode === 'assign_quarantine') {
            $bayInput = trim((string)($_POST['modal_quarantine_bay'] ?? $quarantineBay));
            $bayProto = trim((string)($_POST['modal_quarantine_protocol'] ?? '14-Day Standard Quarantine'));
            $bayReason = trim((string)($_POST['modal_quarantine_reason'] ?? ''));
            if ($bayInput !== '') {
                $quarantineBay = $bayInput;
                $housing = 'Quarantine Bay - ' . $bayInput;
                $postedForm['housing_location'] = $housing;
                $postedForm['quarantine_bay'] = $quarantineBay;
                $healthKey = 'medical-hold';
                $postedForm['health_status'] = 'medical-hold';
                $noteStamp = '[' . date('Y-m-d H:i') . ' PHT] Assigned to Quarantine Bay ' . $bayInput . ' (' . $bayProto . ')' . ($bayReason !== '' ? (': ' . $bayReason) : '');
                $clinicalNotes = trim($clinicalNotes !== '' ? ($clinicalNotes . "\n" . $noteStamp) : $noteStamp);
                $postedForm['clinical_notes'] = $clinicalNotes;
            }
        } else {
            $recheckWindow = trim((string)($_POST['modal_recheck_window'] ?? '48-Hour Veterinary Re-Exam'));
            $recheckReason = trim((string)($_POST['modal_recheck_reason'] ?? ''));
            $clearFlag = !empty($_POST['modal_clear_recheck']);
            $clinicalRecheck = $clearFlag ? 0 : 1;
            $postedForm['clinical_recheck'] = $clinicalRecheck;
            if (!$clearFlag) {
                $healthKey = 'medical-hold';
                $postedForm['health_status'] = 'medical-hold';
                $noteStamp = '[' . date('Y-m-d H:i') . ' PHT] Flagged for Clinical Re-Check (' . $recheckWindow . ')' . ($recheckReason !== '' ? (': ' . $recheckReason) : '');
                $clinicalNotes = trim($clinicalNotes !== '' ? ($clinicalNotes . "\n" . $noteStamp) : $noteStamp);
                $postedForm['clinical_notes'] = $clinicalNotes;
            }
        }

        // Persist immediately to DB if this pet already exists or has a valid pet name; also update draft
        $savedWorkflowDb = false;
        if ($petName !== '') {
            $existingPetForWf = ($petId > 0 || $originalName !== '')
                ? db_get_pet_listing($originalName !== '' ? $originalName : $petName)
                : db_get_pet_listing($petName);
            if ($existingPetForWf) {
                $wfSize = $weightVal !== ''
                    ? ($weightVal . ' kg' . ($housing !== '' ? (' (' . $housing . ')') : ''))
                    : ($housing !== '' ? ('Medium (' . $housing . ')') : ($existingPetForWf['size'] ?? 'Medium'));
                $savedWorkflowDb = db_save_pet_listing([
                    'id' => (int)$existingPetForWf['id'],
                    'name' => (string)$existingPetForWf['name'],
                    'size' => $wfSize,
                    'health_status' => $healthStatusMap[$healthKey] ?? 'Medical Hold - Immediate Care Required',
                    'quarantine_bay' => $quarantineBay,
                    'clinical_recheck' => $clinicalRecheck,
                    'medical_notes' => $clinicalNotes,
                    'medical_certificates' => $existingCerts,
                ]);
                if ($savedWorkflowDb && function_exists('db_log_staff_audit')) {
                    db_log_staff_audit(
                        $formMode === 'assign_quarantine' ? 'quarantine_assigned' : 'clinical_recheck_updated',
                        (string)$existingPetForWf['name'],
                        $formMode === 'assign_quarantine'
                            ? ('Assigned ' . $existingPetForWf['name'] . ' to Quarantine Bay ' . $quarantineBay)
                            : ($clinicalRecheck ? ('Flagged ' . $existingPetForWf['name'] . ' for veterinary clinical re-check') : ('Cleared clinical re-check flag for ' . $existingPetForWf['name']))
                    );
                }
            }
        }
        $_SESSION['intake_draft'] = $postedForm;
        if ($formMode === 'assign_quarantine') {
            $intakeMsg = 'Quarantine Bay "' . $quarantineBay . '" assigned' . ($savedWorkflowDb ? ' and saved directly to the pet clinical record.' : ' to this intake session (finalize intake to publish to database).');
        } else {
            $intakeMsg = $clinicalRecheck
                ? ('Animal flagged for clinical re-examination (Health Classification set to Medical Hold)' . ($savedWorkflowDb ? ' and saved to the pet database record.' : ' in this intake session.'))
                : ('Clinical re-check flag cleared' . ($savedWorkflowDb ? ' in the pet database record.' : '.'));
        }
    } elseif ($formMode === 'draft') {
        $_SESSION['intake_draft'] = $postedForm;
        $intakeMsg = 'Clinical examination draft saved for ' . ($petName !== '' ? $petName : 'new intake')
            . ($uploadedCertCount > 0 ? (' (' . $uploadedCertCount . ' medical attachment' . ($uploadedCertCount === 1 ? '' : 's') . ' uploaded).') : '.');
    } elseif ($petName === '') {
        $_SESSION['intake_draft'] = $postedForm;
        $intakeErr = 'Assigned Pet Name is required to finalize intake.';
    } else {
        if (!$publishImmediate) {
            $finalStatus = 'draft';
        } elseif ($status === 'pending-screen' || $status === 'pending') {
            $finalStatus = 'pending';
        } elseif ($status === 'foster-home' || $status === 'foster') {
            $finalStatus = 'foster';
        } else {
            $finalStatus = 'available';
        }

        // Compute real clinical fields from submitted inputs
        if ($vaxCore && $vaxRabies && $dewormed) {
            $vaccinatedText = 'Up to date (Fully Core)';
        } elseif ($vaxCore || $vaxRabies || $dewormed || $fivFelv) {
            $vaccinatedText = 'Partial / Booster Required';
        } else {
            $vaccinatedText = 'Pending Intake Check';
        }

        $healthStatusText = $healthStatusMap[$healthKey] ?? 'Excellent - Cleared for immediate rehoming';

        if (strcasecmp($spayedKey, 'Yes') === 0) {
            $spayedText = 'Yes (Surgical record verified)';
        } elseif (stripos($spayedKey, 'Sched') !== false) {
            $spayedText = 'Scheduled (Clinic appointment pending)';
        } else {
            $spayedText = 'No (Intact)';
        }

        $microchippedText = $microchipId !== '' ? 'Yes (RFID scan confirmed)' : 'Pending RFID Implant';
        $trustBadgesJson = json_encode([
            'vaccinated' => ($vaxCore && $vaxRabies) ? 1 : 0,
            'fiv_felv' => $fivFelv ? 1 : 0,
            'verified_shelter' => 1,
        ]);

        // Preserve existing pet photo if editing; avoid stamping Bella's cat photo onto a brand new unrelated pet
        $existingRecord = ($petId > 0 || $originalName !== '')
            ? (db_get_pet_listing($originalName !== '' ? $originalName : $petName) ?: $loadedPetRow)
            : db_get_pet_listing($petName);
        $photo = trim((string)($existingRecord['photo'] ?? ''));
        if ($photo === '' && strcasecmp($petName, 'Bella') === 0) {
            $photo = db_resolve_pet_photo('Bella', false);
        } elseif ($photo === '') {
            $resolvedCandidate = db_resolve_pet_photo($petName, false);
            if (stripos($resolvedCandidate, '/Bella/') === false) {
                $photo = $resolvedCandidate;
            }
        }

        $bioText = trim(implode("\n\n", array_filter([
            $notes,
            $clinicalNotes,
            $intakeDate !== '' ? ('Intake Date: ' . $intakeDate) : '',
            $surrenderRef !== '' ? ('Intake Reference: ' . $surrenderRef) : '',
        ])));

        $sizeStr = $weightVal !== ''
            ? ($weightVal . ' kg' . ($housing !== '' ? (' (' . $housing . ')') : ''))
            : ($housing !== '' ? ('Medium (' . $housing . ')') : 'Medium');

        $saved = db_save_pet_listing([
            'id' => $petId,
            'original_name' => $originalName,
            'name' => $petName,
            'type' => $species,
            'breed' => $breed !== '' ? $breed : 'Mixed Breed',
            'age' => $ageStage,
            'age_details' => '',
            'gender' => $gender,
            'fee' => $feeDisplay,
            'location' => 'Quezon City, Metro Manila - Central Shelter Branch PH-8812',
            'coat' => $distinguishingMarks !== '' ? substr($distinguishingMarks, 0, 95) : 'Short Coat',
            'size' => $sizeStr,
            'spayed' => $spayedText,
            'microchipped' => $microchippedText,
            'microchip_id' => $microchipId,
            'vaccinated' => $vaccinatedText,
            'health_status' => $healthStatusText,
            'quarantine_bay' => $quarantineBay,
            'clinical_recheck' => $clinicalRecheck,
            'medical_certificates' => $existingCerts,
            'tagline' => $notes !== '' ? $notes : ($petName . ' recently completed shelter intake and clinical evaluation.'),
            'bio' => $bioText,
            'traits' => !empty($existingRecord['traits']) ? (string)$existingRecord['traits'] : 'Affectionate, Clinic Cleared, Gentle',
            'trust_badges' => $trustBadgesJson,
            'photo' => $photo,
            'status' => $finalStatus,
            'intake_type' => $intakeTypeLabel . ($surrenderRef !== '' ? (' (' . $surrenderRef . ')') : ''),
            'medical_notes' => $clinicalNotes,
        ]);
        if ($saved) {
            unset($_SESSION['intake_draft']);
            if (!headers_sent()) {
                header('Location: ADD_PET_LISTING.php?edit_pet=' . rawurlencode($petName) . '&intake_saved=1');
                exit;
            }
            $intakeMsg = 'Intake dossier finalized and synchronized for ' . $petName . '.';
        } else {
            $intakeErr = 'Failed to save intake record to pet listings.';
        }
    }
}

// Hydrate form state: POST -> ?pet= DB record -> saved session draft -> clean blank new-intake form
$draft = ($postedForm === null && $requestedPetParam === '' && !empty($_SESSION['intake_draft']) && is_array($_SESSION['intake_draft']))
    ? $_SESSION['intake_draft']
    : null;
$srcPostOrDraft = $postedForm ?? $draft;

$defaultSurrenderRef = 'SUR-' . date('Y') . '-' . strtoupper(substr(md5(uniqid('', true)), 0, 4)) . '-PH';
$valPetId = 0;
$valOriginalName = '';
$valPetName = '';
$valSpecies = 'cats';
$valBreed = '';
$valGender = 'female';
$valAgeGroup = 'Kitten (< 1 yr)';
$valWeight = '';
$valMarks = '';
$valIntakeDate = date('Y-m-d');
$valIntakeType = 'surrender';
$valHousing = '';
$valSurrenderRef = $defaultSurrenderRef;
$valIntakeNotes = '';
$valMicrochip = '';
$valSpayed = 'No';
$valHealthStatus = 'excellent';
$valVaxCore = false;
$valFivFelv = false;
$valVaxRabies = false;
$valDewormed = false;
$valClinicalNotes = '';
$valPublishImmediate = true;
$valCatalogStatus = 'available';
$valAdoptionFee = '1500.00';
$valPreviewPhoto = '';
$valQuarantineBay = '';
$valClinicalRecheck = 0;
$valMedicalCerts = [];

if ($srcPostOrDraft !== null) {
    $valPetId = (int)($srcPostOrDraft['pet_id'] ?? 0);
    $valOriginalName = trim((string)($srcPostOrDraft['original_name'] ?? ''));
    $valPetName = trim((string)($srcPostOrDraft['pet_name'] ?? ''));
    $valSpecies = strtolower(trim((string)($srcPostOrDraft['species'] ?? 'cats')));
    $valBreed = trim((string)($srcPostOrDraft['breed'] ?? ''));
    $valGender = strtolower(trim((string)($srcPostOrDraft['gender'] ?? 'female')));
    $valAgeGroup = trim((string)($srcPostOrDraft['age_group'] ?? 'Kitten (< 1 yr)'));
    $valWeight = trim((string)($srcPostOrDraft['weight_val'] ?? ''));
    $valMarks = trim((string)($srcPostOrDraft['distinguishing_marks'] ?? ''));
    $valIntakeDate = trim((string)($srcPostOrDraft['intake_date'] ?? date('Y-m-d'))) ?: date('Y-m-d');
    $valIntakeType = trim((string)($srcPostOrDraft['intake_type'] ?? 'surrender'));
    $valHousing = trim((string)($srcPostOrDraft['housing_location'] ?? ''));
    $valSurrenderRef = trim((string)($srcPostOrDraft['surrender_ref'] ?? $defaultSurrenderRef)) ?: $defaultSurrenderRef;
    $valIntakeNotes = trim((string)($srcPostOrDraft['intake_notes'] ?? ''));
    $valMicrochip = trim((string)($srcPostOrDraft['microchip_id'] ?? ''));
    $valSpayed = trim((string)($srcPostOrDraft['spayed_status'] ?? 'No'));
    $valHealthStatus = strtolower(trim((string)($srcPostOrDraft['health_status'] ?? 'excellent')));
    $valVaxCore = !empty($srcPostOrDraft['vax_core']);
    $valFivFelv = !empty($srcPostOrDraft['fiv_felv']);
    $valVaxRabies = !empty($srcPostOrDraft['vax_rabies']);
    $valDewormed = !empty($srcPostOrDraft['dewormed']);
    $valClinicalNotes = trim((string)($srcPostOrDraft['clinical_notes'] ?? ''));
    $valPublishImmediate = !empty($srcPostOrDraft['publish_immediately']);
    $valCatalogStatus = trim((string)($srcPostOrDraft['catalog_status'] ?? 'available'));
    $valAdoptionFee = trim((string)($srcPostOrDraft['adoption_fee'] ?? '1500.00'));
    $valQuarantineBay = trim((string)($srcPostOrDraft['quarantine_bay'] ?? ''));
    $valClinicalRecheck = !empty($srcPostOrDraft['clinical_recheck']) ? 1 : 0;
    if (!empty($srcPostOrDraft['existing_medical_certs_json'])) {
        $decDraftCerts = json_decode((string)$srcPostOrDraft['existing_medical_certs_json'], true);
        if (is_array($decDraftCerts)) {
            $valMedicalCerts = $decDraftCerts;
        }
    }
    if ($loadedPetRow && !empty($loadedPetRow['photo'])) {
        $valPreviewPhoto = '../' . ltrim(preg_replace('/^(?:\.\.\/)+/', '', (string)$loadedPetRow['photo']), '/');
    }
} elseif ($loadedPetRow !== null) {
    $valPetId = (int)($loadedPetRow['id'] ?? 0);
    $valPetName = trim((string)($loadedPetRow['name'] ?? $requestedPetParam));
    $valOriginalName = $valPetName;
    $tLow = strtolower(trim((string)($loadedPetRow['type'] ?? 'cat')));
    $valSpecies = str_contains($tLow, 'dog') ? 'dogs'
        : (str_contains($tLow, 'rabbit') ? 'rabbit'
        : (str_contains($tLow, 'bird') ? 'bird'
        : (str_contains($tLow, 'hamster') ? 'hamster'
        : (str_contains($tLow, 'cat') ? 'cats' : 'small-animals'))));
    $valBreed = trim((string)($loadedPetRow['breed'] ?? ''));
    $valGender = strtolower(trim((string)($loadedPetRow['gender'] ?? 'female'))) === 'male' ? 'male' : 'female';
    $ageRaw = strtolower(trim((string)($loadedPetRow['age'] ?? '')));
    if (str_contains($ageRaw, 'kitten') || str_contains($ageRaw, 'puppy') || str_contains($ageRaw, '<1') || str_contains($ageRaw, '< 1')) {
        $valAgeGroup = 'Kitten (< 1 yr)';
    } elseif (str_contains($ageRaw, 'young')) {
        $valAgeGroup = 'Young Adult (1 - 3 yrs)';
    } elseif (str_contains($ageRaw, 'senior') || str_contains($ageRaw, 'old') || str_contains($ageRaw, '7+') || str_contains($ageRaw, '8+')) {
        $valAgeGroup = 'Senior (7+ yrs)';
    } else {
        $valAgeGroup = 'Adult (3 - 7 yrs)';
    }
    $sizeStr = (string)($loadedPetRow['size'] ?? '');
    if (preg_match('/([0-9]+(?:\.[0-9]+)?)\s*kg/i', $sizeStr, $wm)) {
        $valWeight = $wm[1];
    }
    if (preg_match('/\(([^)]+)\)/', $sizeStr, $hm) && stripos($hm[1], 'kg') === false) {
        $valHousing = trim($hm[1]);
    }
    $valMarks = trim((string)($loadedPetRow['coat'] ?? ''));
    $valIntakeNotes = trim((string)($loadedPetRow['tagline'] ?? ''));
    $valMicrochip = trim((string)($loadedPetRow['microchip_id'] ?? ''));
    $spRaw = strtolower(trim((string)($loadedPetRow['spayed'] ?? '')));
    $valSpayed = str_starts_with($spRaw, 'yes') ? 'Yes' : (str_contains($spRaw, 'sched') ? 'Scheduled' : 'No');
    $hsRaw = strtolower(trim((string)($loadedPetRow['health_status'] ?? '')));
    if (str_contains($hsRaw, 'hold')) $valHealthStatus = 'medical-hold';
    elseif (str_contains($hsRaw, 'fair') || str_contains($hsRaw, 'evaluation')) $valHealthStatus = 'fair';
    elseif (str_contains($hsRaw, 'good') || str_contains($hsRaw, 'observation')) $valHealthStatus = 'good';
    else $valHealthStatus = 'excellent';

    $vaxRaw = strtolower(trim((string)($loadedPetRow['vaccinated'] ?? '')));
    $tbDec = !empty($loadedPetRow['trust_badges']) ? json_decode((string)$loadedPetRow['trust_badges'], true) : [];
    $isFullyVax = (str_contains($vaxRaw, 'up to date') || str_contains($vaxRaw, 'fully')) && !str_contains($vaxRaw, 'partial') && !str_contains($vaxRaw, 'pending');
    $valVaxCore = $isFullyVax || !empty($tbDec['vaccinated']);
    $valVaxRabies = $isFullyVax || !empty($tbDec['vaccinated']);
    $valFivFelv = !empty($tbDec['fiv_felv']);
    $valDewormed = $isFullyVax;

    $valClinicalNotes = trim((string)($loadedPetRow['medical_notes'] ?? ''));
    $rawIntakeType = trim((string)($loadedPetRow['intake_type'] ?? ''));
    if (stripos($rawIntakeType, 'stray') !== false) $valIntakeType = 'stray';
    elseif (stripos($rawIntakeType, 'transfer') !== false) $valIntakeType = 'transfer';
    elseif (stripos($rawIntakeType, 'birth') !== false || stripos($rawIntakeType, 'born') !== false) $valIntakeType = 'shelter-birth';
    else $valIntakeType = 'surrender';
    if (preg_match('/(SUR-[A-Z0-9-]+)/i', $rawIntakeType, $sm)) {
        $valSurrenderRef = strtoupper($sm[1]);
    }
    $stRow = strtolower(trim((string)($loadedPetRow['status'] ?? 'available')));
    $valPublishImmediate = ($stRow !== 'draft');
    $valCatalogStatus = ($stRow === 'pending') ? 'pending-screen' : (($stRow === 'foster') ? 'foster-home' : 'available');
    $valAdoptionFee = preg_replace('/[^0-9.]/', '', (string)($loadedPetRow['fee'] ?? '1500.00')) ?: '1500.00';
    $valQuarantineBay = trim((string)($loadedPetRow['quarantine_bay'] ?? ''));
    $valClinicalRecheck = !empty($loadedPetRow['clinical_recheck']) ? 1 : 0;
    if (!empty($loadedPetRow['medical_certificates'])) {
        $decRowCerts = json_decode((string)$loadedPetRow['medical_certificates'], true);
        if (is_array($decRowCerts)) {
            $valMedicalCerts = $decRowCerts;
        }
    }
    $rawPhotoRow = trim((string)($loadedPetRow['photo'] ?? ''));
    if ($rawPhotoRow !== '') {
        $valPreviewPhoto = '../' . ltrim(preg_replace('/^(?:\.\.\/)+/', '', str_replace('\\', '/', $rawPhotoRow)), '/');
    } elseif ($valPetName !== '') {
        $cand = get_admin_pet_image($valPetName);
        if (strcasecmp($valPetName, 'Bella') === 0 || stripos($cand, '/Bella/') === false) {
            $valPreviewPhoto = $cand;
        }
    }
}

$intakePlaceholderImg = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 400 240'%3E%3Crect width='400' height='240' fill='%23EEF2F7'/%3E%3Ccircle cx='200' cy='96' r='30' fill='%23E05A4F' opacity='0.18'/%3E%3Ctext x='200' y='105' font-family='sans-serif' font-size='24' text-anchor='middle' fill='%23E05A4F'%3E%F0%9F%90%BE%3C/text%3E%3Ctext x='200' y='156' font-family='sans-serif' font-size='13' font-weight='600' text-anchor='middle' fill='%23555555'%3ENew Shelter Intake Dossier%3C/text%3E%3C/svg%3E";
$valPreviewImgSrc = $valPreviewPhoto !== '' ? $valPreviewPhoto : $intakePlaceholderImg;
$valChecksPassed = ($valVaxCore ? 1 : 0) + ($valFivFelv ? 1 : 0) + ($valVaxRabies ? 1 : 0) + ($valDewormed ? 1 : 0);
$intakeAlertBadgeCount = function_exists('get_admin_alert_badge_count') ? get_admin_alert_badge_count() : 0;
$intakeCanOpenStaff = admin_can_access_page('STAFF_ACCESS_AND_ROLE_PERMISSION.php');
$intakeProfileHref = $intakeCanOpenStaff ? 'STAFF_ACCESS_AND_ROLE_PERMISSION.php' : 'v1_dashboard.php#my-access';
$certSlug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $valPetName !== '' ? $valPetName : 'new-intake'));
?>
<!DOCTYPE html><html lang="en" style=""><head><meta charset="utf-8"><meta content="width=device-width, initial-scale=1.0" name="viewport"><link href="../assets/vendor/fonts/fonts.css" rel="stylesheet"><link href="../assets/vendor/fonts/material-symbols.css" rel="stylesheet"><style>@layer base{html,body{margin:0;padding:0;}body{overscroll-behavior:none;}main>:first-child{margin-top:0!important;}main>:last-child{margin-bottom:0!important;}}::-webkit-scrollbar{display:none;}</style><script src="../assets/vendor/tailwindcss.js"></script><script id="tailwind-config">tailwind.config = {
    darkMode: "class",
    theme: {
      extend: {
        "colors": {
          "outline-variant": "#dfbfbb",
          "surface-variant": "#d3e4fe",
          "primary-container": "#c94940",
          "on-primary-container": "#fffbff",
          "secondary-fixed": "#d5e3fd",
          "on-background": "#0b1c30",
          "on-tertiary-fixed": "#001d31",
          "on-primary": "#ffffff",
          "tertiary-fixed-dim": "#93ccff",
          "surface-container-highest": "#d3e4fe",
          "primary-fixed": "#ffdad6",
          "background": "#f8f9ff",
          "on-secondary-fixed": "#0d1c2f",
          "secondary": "#515f74",
          "on-tertiary-fixed-variant": "#004b73",
          "on-error-container": "#93000a",
          "on-secondary-container": "#57657b",
          "on-surface-variant": "#58413e",
          "on-tertiary-container": "#fdfcff",
          "on-error": "#ffffff",
          "on-surface": "#0b1c30",
          "error": "#ba1a1a",
          "surface-container": "#e5eeff",
          "on-primary-fixed": "#410002",
          "primary": "#a8312a",
          "inverse-primary": "#ffb4ab",
          "surface-container-low": "#eff4ff",
          "surface-bright": "#f8f9ff",
          "on-secondary": "#ffffff",
          "inverse-on-surface": "#eaf1ff",
          "surface": "#f8f9ff",
          "primary-fixed-dim": "#ffb4ab",
          "secondary-container": "#d5e3fd",
          "on-secondary-fixed-variant": "#3a485c",
          "tertiary-fixed": "#cce5ff",
          "outline": "#8c716d",
          "on-primary-fixed-variant": "#8a1b18",
          "surface-container-high": "#dce9ff",
          "tertiary-container": "#007bb9",
          "surface-dim": "#cbdbf5",
          "on-tertiary": "#ffffff",
          "surface-tint": "#ab342c",
          "surface-container-lowest": "#ffffff",
          "tertiary": "#006194",
          "inverse-surface": "#213145",
          "error-container": "#ffdad6",
          "secondary-fixed-dim": "#b9c7e0"
        },
        "borderRadius": {
          "DEFAULT": "0.125rem",
          "lg": "0.25rem",
          "xl": "0.5rem",
          "full": "0.75rem"
        },
        "spacing": {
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
        "fontFamily": {
          "code-num": [
            "JetBrains Mono"
          ],
          "body-md": [
            "Hanken Grotesk"
          ],
          "headline-lg": [
            "Hanken Grotesk"
          ],
          "headline-md": [
            "Hanken Grotesk"
          ],
          "body-lg": [
            "Hanken Grotesk"
          ],
          "headline-lg-mobile": [
            "Hanken Grotesk"
          ],
          "body-sm": [
            "Hanken Grotesk"
          ],
          "label-sm": [
            "Hanken Grotesk"
          ],
          "headline-xl": [
            "Hanken Grotesk"
          ],
          "headline-sm": [
            "Hanken Grotesk"
          ],
          "label-md": [
            "Hanken Grotesk"
          ]
        },
        "fontSize": {
          "code-num": [
            "12px",
            {
              "lineHeight": "16px",
              "fontWeight": "500"
            }
          ],
          "body-md": [
            "14px",
            {
              "lineHeight": "20px",
              "fontWeight": "400"
            }
          ],
          "headline-lg": [
            "24px",
            {
              "lineHeight": "32px",
              "letterSpacing": "-0.015em",
              "fontWeight": "600"
            }
          ],
          "headline-md": [
            "18px",
            {
              "lineHeight": "24px",
              "letterSpacing": "-0.01em",
              "fontWeight": "600"
            }
          ],
          "body-lg": [
            "16px",
            {
              "lineHeight": "24px",
              "fontWeight": "400"
            }
          ],
          "headline-lg-mobile": [
            "20px",
            {
              "lineHeight": "28px",
              "letterSpacing": "-0.01em",
              "fontWeight": "600"
            }
          ],
          "body-sm": [
            "13px",
            {
              "lineHeight": "18px",
              "fontWeight": "400"
            }
          ],
          "label-sm": [
            "11px",
            {
              "lineHeight": "14px",
              "letterSpacing": "0.04em",
              "fontWeight": "600"
            }
          ],
          "headline-xl": [
            "32px",
            {
              "lineHeight": "40px",
              "letterSpacing": "-0.02em",
              "fontWeight": "700"
            }
          ],
          "headline-sm": [
            "15px",
            {
              "lineHeight": "20px",
              "fontWeight": "600"
            }
          ],
          "label-md": [
            "12px",
            {
              "lineHeight": "16px",
              "letterSpacing": "0.02em",
              "fontWeight": "600"
            }
          ]
        }
      },
    },
  }</script><style>body, h1, h2, h3, h4, h5, h6, p, span, div, label, input, select, textarea, button, a { font-family: 'Poppins', sans-serif; } .material-symbols-outlined, .material-icons { font-family: 'Material Symbols Outlined' !important; } .bg-background { background-color: #F2F2F2 !important; } .bg-surface-container-lowest { background-color: #FFFFFF !important; } .bg-surface, .bg-surface-container-low, .bg-surface-container { background-color: #FAFAFA !important; } .border-outline-variant\/20, .border-outline-variant\/30, .border-outline-variant\/40, .border-outline-variant\/50, .border-outline-variant\/60 { border-color: #E5E5E5 !important; } .text-on-surface { color: #1F1F1F !important; } .text-secondary { color: #666666 !important; } .text-primary { color: #E05A4F !important; } .bg-primary, .bg-primary-container, .peer-checked\:bg-primary { background-color: #E05A4F !important; } .bg-primary:hover, .hover\:bg-primary-container:hover { background-color: #CB4E44 !important; } .bg-primary-fixed, .bg-primary-fixed\/20 { background-color: #FFE1DD !important; } .text-on-primary-fixed { color: #9A2C23 !important; } .text-on-primary, .text-on-primary-container { color: #FFFFFF !important; } .focus\:border-primary:focus { border-color: #E05A4F !important; } .focus\:ring-primary:focus { --tw-ring-color: #E05A4F !important; } .bg-\[\#10b981\] { background-color: #4CAF50 !important; } .bg-\[\#d1fae5\] { background-color: #E8F5E9 !important; } .text-\[\#065f46\] { color: #2E7D32 !important; } .text-error, .hover\:text-error:hover { color: #E53935 !important; }</style></head><body class="bg-background font-body-md text-body-md text-on-surface antialiased w-full" style="font-family: Poppins, sans-serif !important; background-color: rgb(242, 242, 242) !important; color: rgb(31, 31, 31) !important;"><?php require __DIR__ . '/admin_sidebar.php'; ?><div class="pl-64 w-full min-w-0"><header class="fixed top-0 left-64 right-0 h-14 bg-surface-container-lowest border-b border-outline-variant/30 z-40 px-gutter-desktop flex items-center justify-between"><div class="flex items-center gap-space-sm">
          <span class="font-label-sm text-label-sm text-secondary uppercase font-semibold">Admin Portal</span>
          <span class="material-symbols-outlined text-[14px] text-secondary">chevron_right</span>
          <a href="PET_LISTING_V1.php" class="font-label-sm text-label-sm text-secondary uppercase font-semibold hover:text-primary">Pet Management</a>
          <span class="material-symbols-outlined text-[14px] text-secondary">chevron_right</span>
          <span class="font-label-sm text-label-sm text-primary font-bold">Intake &amp; Health</span>
        </div><div class="flex items-center gap-space-lg"><form action="ADOPTION_REVIEW_V1.php" method="GET" class="relative flex items-center"><span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">search</span><input name="search" class="w-80 h-[34px] pl-9 pr-12 rounded bg-surface border border-outline-variant/40 font-body-sm text-body-sm text-on-surface placeholder:text-secondary focus:outline-none focus:border-primary" placeholder="Search pets, applications, users..." type="text"><div class="absolute right-2.5 px-1 py-0.2 rounded border border-outline-variant/40 bg-surface-container font-code-num text-[10px] text-secondary select-none">⌘K</div></form><div class="flex items-center gap-space-xs"><button onclick="window.location.href='alert_notif.php'" class="relative p-1.5 rounded hover:bg-surface-container-high text-on-surface-variant transition-colors" title="Notifications" type="button"><span class="material-symbols-outlined text-[20px]">notifications</span><?php if ($intakeAlertBadgeCount > 0): ?><span class="absolute top-1 right-1 w-4 h-4 bg-primary text-on-primary font-code-num text-[10px] font-bold rounded-full flex items-center justify-center leading-none"><?= (int)$intakeAlertBadgeCount ?></span><?php endif; ?></button><button onclick="window.location.href='alert_notif.php'" class="p-1.5 rounded hover:bg-surface-container-high text-on-surface-variant transition-colors" title="Help &amp; Support" type="button"><span class="material-symbols-outlined text-[20px]">help</span></button></div><div class="h-6 w-px bg-outline-variant/30"></div><div onclick="window.location.href='<?= htmlspecialchars($intakeProfileHref, ENT_QUOTES, 'UTF-8') ?>'" class="flex items-center gap-space-sm pl-space-xs cursor-pointer select-none" title="<?= $intakeCanOpenStaff ? 'Staff Access Settings' : 'Active Staff Profile' ?>"><div class="w-8 h-8 rounded-full bg-primary flex items-center justify-center"><span class="material-symbols-outlined text-on-primary text-[18px]">person</span></div><div class="flex flex-col"><span class="font-label-md text-label-md text-on-surface font-semibold leading-tight"><?= htmlspecialchars(get_current_admin_name()) ?></span><span class="font-label-sm text-label-sm text-secondary leading-tight"><?= htmlspecialchars(get_current_admin_role()) ?></span></div><span class="material-symbols-outlined text-[16px] text-secondary">arrow_drop_down</span></div></div></header><main class="w-full pt-14 px-gutter-desktop pb-margin-desktop bg-background min-h-screen"><div class="flex flex-col w-full max-w-[1600px]" style="margin-left: auto; margin-right: auto;">
<!-- Interactive Script for Dynamic Catalog Toggle & Form Controls -->
<script>
    function togglePublishCatalog(checkbox) {
      const banner = document.getElementById('catalog-sync-indicator');
      const feeInput = document.getElementById('adoption-fee-container');
      if (!banner || !feeInput) return;
      if (checkbox.checked) {
        banner.classList.remove('opacity-50');
        feeInput.classList.remove('opacity-50', 'pointer-events-none');
      } else {
        banner.classList.add('opacity-50');
        feeInput.classList.add('opacity-50', 'pointer-events-none');
      }
    }
  </script>
<!-- Workspace Sub-Header & Primary Operational Action Bar -->
<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-space-md pb-space-lg mb-space-md border-b border-outline-variant/30">
<div class="flex flex-col gap-1">
<div class="flex items-center gap-space-sm">
<span class="px-2 py-0.5 rounded bg-primary-fixed text-on-primary-fixed font-code-num text-[11px] font-semibold tracking-wide uppercase">Operational Intake</span>
<span class="px-2.5 py-0.5 rounded bg-surface-container-high text-secondary font-code-num text-[11px] font-medium tracking-tight">Batch: IN-2026-MED-0418</span>
<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-surface-container text-tertiary font-label-sm text-label-sm font-semibold">
<span class="w-1.5 h-1.5 rounded-full bg-tertiary animate-pulse"></span>
          Active Intake Session
        </span>
</div>
<h1 class="font-headline-lg text-headline-lg text-on-surface font-bold tracking-tight">Intake &amp; Health Management</h1>
<p class="font-body-sm text-body-sm text-secondary max-w-3xl">
        Log newly arrived rescue animals, document clinical examinations, verify rabies &amp; vaccination clearance, and initiate synchronized public adoption catalog workflows.
      </p>
</div>
<!-- Actions Toolbar -->
<div class="flex items-center flex-wrap gap-space-xs sm:gap-space-sm">
<button onclick="window.print()" class="inline-flex items-center gap-1.5 h-9 px-3 rounded bg-surface-container-lowest border border-outline-variant/50 text-secondary hover:text-on-surface hover:bg-surface-container-low transition-colors font-label-md text-label-md" type="button">
<span class="material-symbols-outlined text-[17px]">picture_as_pdf</span>
<span class="">Export Medical PDF</span>
</button>
<button onclick="submitIntakeForm('draft')" class="inline-flex items-center gap-1.5 h-9 px-3 rounded bg-surface-container-lowest border border-outline-variant/50 text-secondary hover:text-on-surface hover:bg-surface-container-low transition-colors font-label-md text-label-md" type="button">
<span class="material-symbols-outlined text-[17px]">save</span>
<span class="">Save Clinical Draft</span>
</button>
<button onclick="submitIntakeForm('finalize')" class="inline-flex items-center gap-1.5 h-9 px-4 rounded bg-primary text-on-primary font-label-md text-label-md font-semibold hover:bg-primary-container active:scale-[0.99] transition-all shadow-sm" type="button">
<span class="material-symbols-outlined text-[18px]">verified</span>
<span class="">Complete Intake &amp; Log Animal</span>
</button>
</div>
</div>
<?php if ($intakeMsg !== ''): ?>
<div class="mb-4 p-3 rounded-lg bg-[#d1fae5] text-[#065f46] text-xs font-semibold border border-[#10b981]/30"><?= htmlspecialchars($intakeMsg) ?></div>
<?php elseif ($intakeErr !== ''): ?>
<div class="mb-4 p-3 rounded-lg bg-red-50 text-red-700 text-xs font-semibold border border-red-200"><?= htmlspecialchars($intakeErr) ?></div>
<?php endif; ?>
<script>function submitIntakeForm(mode){ var f=document.getElementById('intakeActionField'); if(f) f.value=mode; document.getElementById('intakeForm').submit(); }</script>
<!-- Main 2-Column Responsive Workspace Grid -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-gutter-desktop items-start">
<!-- LEFT COLUMN: 4 Comprehensive Intake Form Modules (~68% width -> col-span-8) -->
<form id="intakeForm" method="POST" enctype="multipart/form-data" action="INTAKE_AND_HEALTH_MANAGEMENT_V1.php<?= $requestedPetParam !== '' ? ('?pet=' . urlencode($requestedPetParam)) : '' ?>" class="lg:col-span-8 flex flex-col gap-space-lg">
<input type="hidden" name="intake_action" id="intakeActionField" value="finalize">
<input type="hidden" name="original_name" value="<?= htmlspecialchars($valOriginalName, ENT_QUOTES, 'UTF-8') ?>">
<input type="hidden" name="pet_id" value="<?= (int)$valPetId ?>">
<input type="hidden" name="quarantine_bay" id="quarantineBayField" value="<?= htmlspecialchars($valQuarantineBay, ENT_QUOTES, 'UTF-8') ?>">
<input type="hidden" name="clinical_recheck" id="clinicalRecheckField" value="<?= (int)$valClinicalRecheck ?>">
<input type="hidden" name="existing_medical_certs_json" id="existingMedicalCertsField" value="<?= htmlspecialchars(json_encode($valMedicalCerts, JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>">
<!-- FORM MODULE 1: RESCUE & INTAKE PROTOCOL -->
<section class="bg-surface-container-lowest rounded-xl border border-outline-variant/40 overflow-hidden shadow-sm">
<div class="px-space-lg py-space-sm bg-surface-container-low border-b border-outline-variant/30 flex items-center justify-between">
<div class="flex items-center gap-space-sm">
<span class="w-6 h-6 rounded bg-primary text-on-primary font-code-num text-[11px] font-bold flex items-center justify-center">01</span>
<h2 class="font-headline-sm text-headline-sm text-on-surface uppercase tracking-wide">Rescue &amp; Intake Protocol</h2>
</div>
<span class="font-code-num text-code-num text-secondary">Step 1 of 4</span>
</div>
<div class="p-space-lg grid grid-cols-1 md:grid-cols-2 gap-space-md">
<!-- Intake Date -->
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold flex items-center justify-between" for="intake-date">
<span class="">Intake Date <span class="text-primary">*</span></span>
<span class="font-code-num text-[10px] text-outline lowercase">Defaults to today</span>
</label>
<div class="relative flex items-center">
<span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">calendar_today</span>
<input class="w-full h-[34px] pl-9 pr-3 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary font-code-num" id="intake-date" name="intake_date" type="date" value="<?= htmlspecialchars($valIntakeDate, ENT_QUOTES, 'UTF-8') ?>">
</div>
</div>
<!-- Intake Type -->
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold" for="intake-type">
              Intake Type <span class="text-primary">*</span>
</label>
<div class="relative flex items-center">
<span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">swap_horizontal_circle</span>
<select class="w-full h-[34px] pl-9 pr-8 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary appearance-none" id="intake-type" name="intake_type">
<option value="stray" <?= $valIntakeType === 'stray' ? 'selected' : '' ?>>Stray / Animal Control Pick-up</option>
<option value="surrender" <?= $valIntakeType === 'surrender' ? 'selected' : '' ?>>Owner Surrender</option>
<option value="transfer" <?= $valIntakeType === 'transfer' ? 'selected' : '' ?>>Rescue Partner Transfer</option>
<option value="shelter-birth" <?= $valIntakeType === 'shelter-birth' ? 'selected' : '' ?>>Born in Shelter / Foster Care</option>
</select>
<span class="material-symbols-outlined absolute right-2 text-[18px] text-secondary pointer-events-none">expand_more</span>
</div>
</div>
<!-- Kennel / Housing Location -->
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold flex items-center justify-between" for="housing-location">
<span class="">Housing / Kennel Location <span class="text-primary">*</span></span>
<span class="text-tertiary font-label-sm text-[10px] font-semibold">Available Bay</span>
</label>
<div class="relative flex items-center">
<span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">meeting_room</span>
<input class="w-full h-[34px] pl-9 pr-3 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary font-code-num" id="housing-location" name="housing_location" placeholder="e.g. Cat Ward - C12" type="text" value="<?= htmlspecialchars($valHousing, ENT_QUOTES, 'UTF-8') ?>">
</div>
</div>
<!-- Surrender ID / Source Reference -->
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold" for="surrender-reference">
              Surrender Dossier ID
            </label>
<div class="relative flex items-center">
<span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">badge</span>
<input class="w-full h-[34px] pl-9 pr-3 rounded bg-surface border border-outline-variant/50 font-code-num text-body-sm text-on-surface focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary" id="surrender-reference" name="surrender_ref" type="text" value="<?= htmlspecialchars($valSurrenderRef, ENT_QUOTES, 'UTF-8') ?>">
</div>
</div>
<!-- Custody & Surrender Notes -->
<div class="md:col-span-2 flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold" for="intake-notes">
              Custody &amp; Behavioral Intake Notes
            </label>
<textarea class="w-full p-2.5 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary" id="intake-notes" name="intake_notes" placeholder="Document surrender background, temperament upon arrival, handling notes..." rows="2"><?= htmlspecialchars($valIntakeNotes, ENT_QUOTES, 'UTF-8') ?></textarea>
</div>
</div>
</section>
<!-- FORM MODULE 2: ANIMAL IDENTIFICATION & SPECS -->
<section class="bg-surface-container-lowest rounded-xl border border-outline-variant/40 overflow-hidden shadow-sm">
<div class="px-space-lg py-space-sm bg-surface-container-low border-b border-outline-variant/30 flex items-center justify-between">
<div class="flex items-center gap-space-sm">
<span class="w-6 h-6 rounded bg-primary text-on-primary font-code-num text-[11px] font-bold flex items-center justify-center">02</span>
<h2 class="font-headline-sm text-headline-sm text-on-surface uppercase tracking-wide">Animal Identification &amp; Specs</h2>
</div>
<span class="font-code-num text-code-num text-secondary">Step 2 of 4</span>
</div>
<div class="p-space-lg grid grid-cols-1 md:grid-cols-3 gap-space-md">
<!-- Pet Name -->
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold" for="pet-name">
              Assigned Pet Name <span class="text-primary">*</span>
</label>
<div class="relative flex items-center">
<span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">pets</span>
<input class="w-full h-[34px] pl-9 pr-3 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface font-semibold focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary" id="pet-name" name="pet_name" placeholder="e.g. Mochi" type="text" value="<?= htmlspecialchars($valPetName, ENT_QUOTES, 'UTF-8') ?>" required>
</div>
</div>
<!-- Species -->
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold" for="species-select">
              Species <span class="text-primary">*</span>
</label>
<div class="relative flex items-center">
<select class="w-full h-[34px] px-3 pr-8 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary appearance-none" id="species-select" name="species">
<option value="cats" <?= $valSpecies === 'cats' ? 'selected' : '' ?>>Cats (Feline)</option>
<option value="dogs" <?= $valSpecies === 'dogs' ? 'selected' : '' ?>>Dogs (Canine)</option>
<option value="rabbit" <?= $valSpecies === 'rabbit' ? 'selected' : '' ?>>Rabbits</option>
<option value="bird" <?= $valSpecies === 'bird' ? 'selected' : '' ?>>Birds</option>
<option value="hamster" <?= $valSpecies === 'hamster' ? 'selected' : '' ?>>Hamsters</option>
<option value="small-animals" <?= $valSpecies === 'small-animals' ? 'selected' : '' ?>>Small Animals / Exotic</option>
</select>
<span class="material-symbols-outlined absolute right-2 text-[18px] text-secondary pointer-events-none">expand_more</span>
</div>
</div>
<!-- Breed -->
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold" for="pet-breed">
              Primary Breed / Mix <span class="text-primary">*</span>
</label>
<input class="w-full h-[34px] px-3 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary" id="pet-breed" name="breed" placeholder="e.g. Puspin / Aspin" type="text" value="<?= htmlspecialchars($valBreed, ENT_QUOTES, 'UTF-8') ?>">
</div>
<!-- Gender Segmented Control -->
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold">
              Gender <span class="text-primary">*</span>
</label>
<div class="grid grid-cols-2 h-[34px] p-0.5 bg-surface-container-low rounded border border-outline-variant/40">
<label id="gender-lbl-female" class="flex items-center justify-center gap-1 rounded cursor-pointer font-label-md text-label-md <?= $valGender !== 'male' ? 'font-semibold bg-surface-container-lowest text-primary shadow-xs' : 'text-secondary hover:text-on-surface' ?>">
<input <?= $valGender !== 'male' ? 'checked' : '' ?> class="hidden" name="gender" type="radio" value="female" onchange="updateIntakeGenderUi()">
<span class="material-symbols-outlined text-[15px]">female</span>
<span class="">Female</span>
</label>
<label id="gender-lbl-male" class="flex items-center justify-center gap-1 rounded cursor-pointer font-label-md text-label-md <?= $valGender === 'male' ? 'font-semibold bg-surface-container-lowest text-primary shadow-xs' : 'text-secondary hover:text-on-surface' ?>">
<input <?= $valGender === 'male' ? 'checked' : '' ?> class="hidden" name="gender" type="radio" value="male" onchange="updateIntakeGenderUi()">
<span class="material-symbols-outlined text-[15px]">male</span>
<span class="">Male</span>
</label>
</div>
</div>
<!-- Age Classification -->
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold" for="age-group">
              Age Stage <span class="text-primary">*</span>
</label>
<div class="relative flex items-center">
<select class="w-full h-[34px] px-3 pr-8 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary appearance-none" id="age-group" name="age_group">
<option value="Kitten (< 1 yr)" <?= $valAgeGroup === 'Kitten (< 1 yr)' ? 'selected' : '' ?>>Juvenile / Kitten / Puppy (&lt; 1 yr)</option>
<option value="Young Adult (1 - 3 yrs)" <?= $valAgeGroup === 'Young Adult (1 - 3 yrs)' ? 'selected' : '' ?>>Young Adult (1 - 3 yrs)</option>
<option value="Adult (3 - 7 yrs)" <?= $valAgeGroup === 'Adult (3 - 7 yrs)' ? 'selected' : '' ?>>Adult (3 - 7 yrs)</option>
<option value="Senior (7+ yrs)" <?= $valAgeGroup === 'Senior (7+ yrs)' ? 'selected' : '' ?>>Senior (7+ yrs)</option>
</select>
<span class="material-symbols-outlined absolute right-2 text-[18px] text-secondary pointer-events-none">expand_more</span>
</div>
</div>
<!-- Weight & Unit -->
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold" for="weight-val">
              Current Weight <span class="text-primary">*</span>
</label>
<div class="flex items-center">
<input class="w-2/3 h-[34px] px-3 rounded-l bg-surface border border-r-0 border-outline-variant/50 font-code-num text-body-sm text-on-surface focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary" id="weight-val" name="weight_val" placeholder="e.g. 4.1" type="text" value="<?= htmlspecialchars($valWeight, ENT_QUOTES, 'UTF-8') ?>">
<span class="w-1/3 h-[34px] px-2 flex items-center justify-center rounded-r bg-surface-container-high border border-outline-variant/50 font-code-num text-[11px] text-secondary font-medium">kg</span>
</div>
</div>
<!-- Distinguishing Physical Marks -->
<div class="md:col-span-3 flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold" for="distinguishing-marks">
              Distinguishing Physical Characteristics / Coat Patterns
            </label>
<input class="w-full h-[34px] px-3 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary" id="distinguishing-marks" name="distinguishing_marks" placeholder="e.g. Short coat, white bib, tipped left ear, distinctive markings..." type="text" value="<?= htmlspecialchars($valMarks, ENT_QUOTES, 'UTF-8') ?>">
</div>
</div>
</section>
<!-- FORM MODULE 3: CLINICAL VERIFICATIONS & VET LOGS -->
<section class="bg-surface-container-lowest rounded-xl border border-outline-variant/40 overflow-hidden shadow-sm">
<div class="px-space-lg py-space-sm bg-surface-container-low border-b border-outline-variant/30 flex items-center justify-between">
<div class="flex items-center gap-space-sm">
<span class="w-6 h-6 rounded bg-primary text-on-primary font-code-num text-[11px] font-bold flex items-center justify-center">03</span>
<h2 class="font-headline-sm text-headline-sm text-on-surface uppercase tracking-wide">Clinical Verifications &amp; Vet Logs</h2>
</div>
<span class="font-code-num text-code-num text-secondary">Step 3 of 4</span>
</div>
<div class="p-space-lg flex flex-col gap-space-md">
<!-- Top Row: RFID Microchip, Spay Status, Health Level -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-space-md">
<!-- Microchip ID -->
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold flex items-center justify-between" for="microchip-id">
<span class="">Microchip RFID ID <span class="text-primary">*</span></span>
<span class="material-symbols-outlined text-[14px] text-[#065f46]">check_circle</span>
</label>
<div class="relative flex items-center">
<span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">contactless</span>
<input class="w-full h-[34px] pl-9 pr-3 rounded bg-surface border border-outline-variant/50 font-code-num text-body-sm text-on-surface font-semibold focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary" id="microchip-id" name="microchip_id" placeholder="e.g. #MC-985141002348" type="text" value="<?= htmlspecialchars($valMicrochip, ENT_QUOTES, 'UTF-8') ?>">
</div>
</div>
<!-- Spayed / Neutered Segmented Pill -->
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold">
                Spayed / Neutered <span class="text-primary">*</span>
</label>
<input type="hidden" id="spayed-status" name="spayed_status" value="<?= htmlspecialchars($valSpayed, ENT_QUOTES, 'UTF-8') ?>">
<div class="grid grid-cols-3 h-[34px] p-0.5 bg-surface-container-low rounded border border-outline-variant/40">
<button id="spay-btn-Yes" onclick="setSpayedStatus('Yes')" class="spay-toggle-btn flex items-center justify-center rounded font-label-sm text-label-sm <?= $valSpayed === 'Yes' ? 'font-bold bg-surface-container-lowest text-primary shadow-xs' : 'text-secondary hover:text-on-surface' ?>" type="button">
                  Yes
                </button>
<button id="spay-btn-No" onclick="setSpayedStatus('No')" class="spay-toggle-btn flex items-center justify-center rounded font-label-sm text-label-sm <?= $valSpayed === 'No' ? 'font-bold bg-surface-container-lowest text-primary shadow-xs' : 'text-secondary hover:text-on-surface' ?>" type="button">
                  No
                </button>
<button id="spay-btn-Scheduled" onclick="setSpayedStatus('Scheduled')" class="spay-toggle-btn flex items-center justify-center rounded font-label-sm text-label-sm <?= $valSpayed === 'Scheduled' ? 'font-bold bg-surface-container-lowest text-primary shadow-xs' : 'text-secondary hover:text-on-surface' ?>" type="button">
                  Sched.
                </button>
</div>
</div>
<!-- Health Status Level -->
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold flex items-center justify-between" for="health-status">
<span class="">Health Classification</span>
<span id="health-status-dot" class="w-2 h-2 rounded-full <?= $valHealthStatus === 'medical-hold' ? 'bg-error' : ($valHealthStatus === 'fair' || $valHealthStatus === 'good' ? 'bg-amber-500' : 'bg-[#10b981]') ?>"></span>
</label>
<div class="relative flex items-center">
<select class="w-full h-[34px] px-3 pr-8 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface font-semibold focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary appearance-none" id="health-status" name="health_status">
<option value="excellent" <?= $valHealthStatus === 'excellent' ? 'selected' : '' ?>>Excellent (Cleared for Adoption)</option>
<option value="good" <?= $valHealthStatus === 'good' ? 'selected' : '' ?>>Good (Minor Observation)</option>
<option value="fair" <?= $valHealthStatus === 'fair' ? 'selected' : '' ?>>Fair (Under Evaluation)</option>
<option value="medical-hold" <?= $valHealthStatus === 'medical-hold' ? 'selected' : '' ?>>Medical Hold (Immediate Care)</option>
</select>
<span class="material-symbols-outlined absolute right-2 text-[18px] text-secondary pointer-events-none">expand_more</span>
</div>
</div>
</div>
<!-- Vaccination & Diagnostic Checklist Grid -->
<div class="flex flex-col gap-2 pt-space-xs">
<div class="flex items-center justify-between border-b border-outline-variant/30 pb-1">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Mandatory Intake Immunizations &amp; Panels</span>
<span id="checklist-passed-label" class="font-code-num text-[11px] <?= $valChecksPassed === 4 ? 'text-[#065f46]' : 'text-amber-700' ?> font-semibold"><?= $valChecksPassed ?> of 4 Passed Protocols</span>
</div>
<div class="grid grid-cols-1 sm:grid-cols-2 gap-space-sm pt-1">
<!-- Item 1 -->
<label class="flex items-start gap-space-sm p-2.5 rounded border border-outline-variant/40 bg-surface-container-low/50 hover:bg-surface-container-low cursor-pointer transition-colors">
<input id="chk-vax-core" name="vax_core" value="1" <?= $valVaxCore ? 'checked' : '' ?> class="intake-vax-chk mt-0.5 w-4 h-4 rounded text-primary accent-primary cursor-pointer" type="checkbox">
<div class="flex flex-col">
<span class="font-headline-sm text-body-sm font-semibold text-on-surface">Fully Vaccinated (Core Panel Verified)</span>
<span class="font-code-num text-[11px] text-secondary">FVRCP / DHPP Core Lot • Vet Verified</span>
</div>
</label>
<!-- Item 2 -->
<label class="flex items-start gap-space-sm p-2.5 rounded border border-outline-variant/40 bg-surface-container-low/50 hover:bg-surface-container-low cursor-pointer transition-colors">
<input id="chk-fiv-felv" name="fiv_felv" value="1" <?= $valFivFelv ? 'checked' : '' ?> class="intake-vax-chk mt-0.5 w-4 h-4 rounded text-primary accent-primary cursor-pointer" type="checkbox">
<div class="flex flex-col">
<span class="font-headline-sm text-body-sm font-semibold text-on-surface">Negative Diagnostic Panel (FIV/FeLV / HW)</span>
<span class="font-code-num text-[11px] text-secondary">ELISA SNAP Combo clean • 15 min read</span>
</div>
</label>
<!-- Item 3 -->
<label class="flex items-start gap-space-sm p-2.5 rounded border border-outline-variant/40 bg-surface-container-low/50 hover:bg-surface-container-low cursor-pointer transition-colors">
<input id="chk-vax-rabies" name="vax_rabies" value="1" <?= $valVaxRabies ? 'checked' : '' ?> class="intake-vax-chk mt-0.5 w-4 h-4 rounded text-primary accent-primary cursor-pointer" type="checkbox">
<div class="flex flex-col">
<span class="font-headline-sm text-body-sm font-semibold text-on-surface">Rabies Shot Complete (1-Year Certificate)</span>
<span class="font-code-num text-[11px] text-secondary">Tag #PH-RAB-8802 • Dr. Elena Santos, DVM</span>
</div>
</label>
<!-- Item 4 -->
<label class="flex items-start gap-space-sm p-2.5 rounded border border-outline-variant/40 bg-surface-container-low/50 hover:bg-surface-container-low cursor-pointer transition-colors">
<input id="chk-dewormed" name="dewormed" value="1" <?= $valDewormed ? 'checked' : '' ?> class="intake-vax-chk mt-0.5 w-4 h-4 rounded text-primary accent-primary cursor-pointer" type="checkbox">
<div class="flex flex-col">
<span class="font-headline-sm text-body-sm font-semibold text-on-surface">Dewormed &amp; Ectoparasite Cleared</span>
<span class="font-code-num text-[11px] text-secondary">Broad-spectrum dewormer &amp; flea/tick protocol</span>
</div>
</label>
</div>
</div>
<!-- Medical & Special Care Notes -->
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold" for="clinical-notes">
              Clinical Observations &amp; Nutritional Directives
            </label>
<textarea class="w-full p-2.5 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary" id="clinical-notes" name="clinical_notes" placeholder="Enter physical exam observations, dental grade, dietary notes, or medication schedules..." rows="3"><?= htmlspecialchars($valClinicalNotes, ENT_QUOTES, 'UTF-8') ?></textarea>
</div>
<!-- Medical Document File Upload Dropzone -->
<div class="flex flex-col gap-2">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold" for="medicalCertFileInput">
              Veterinary Documentation &amp; Laboratory Reports
            </label>
<input type="file" id="medicalCertFileInput" name="medical_certificates[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp" class="sr-only"/>
<!-- Saved Attached Medical Certificates List -->
<div id="savedMedicalCertsList" class="flex flex-col gap-2">
<?php if (empty($valMedicalCerts)): ?>
<div id="defaultVetCertPlaceholder" class="flex items-center justify-between p-2.5 rounded bg-surface-container-low border border-outline-variant/40">
<div class="flex items-center gap-space-sm min-w-0">
<span class="material-symbols-outlined text-primary text-[22px]">description</span>
<div class="flex flex-col min-w-0">
<span id="vet-cert-filename" class="font-label-md text-label-md font-bold text-on-surface truncate"><?= htmlspecialchars($certSlug) ?>-veterinary-clearance-cert.pdf</span>
<span class="font-code-num text-[11px] text-secondary">Default Shelter Intake Certificate Template • Upload signed PDFs/photos below</span>
</div>
</div>
<span class="px-2 py-0.5 rounded bg-surface-container text-secondary font-code-num text-[10px] font-bold shrink-0">TEMPLATE</span>
</div>
<?php else: ?>
<?php foreach ($valMedicalCerts as $cIdx => $certItem): ?>
<div class="saved-cert-pill flex items-center justify-between p-2.5 rounded bg-surface-container-low border border-outline-variant/40" data-cert-index="<?= (int)$cIdx ?>">
<div class="flex items-center gap-space-sm min-w-0">
<span class="material-symbols-outlined text-primary text-[22px]">description</span>
<div class="flex flex-col min-w-0">
<a href="../<?= htmlspecialchars(ltrim((string)($certItem['path'] ?? ''), '/'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="font-label-md text-label-md font-bold text-on-surface hover:text-primary truncate underline"><?= htmlspecialchars((string)($certItem['name'] ?? 'certificate')) ?></a>
<span class="font-code-num text-[11px] text-secondary"><?= htmlspecialchars((string)($certItem['size'] ?? 'Saved')) ?> • Uploaded by <?= htmlspecialchars((string)($certItem['uploaded_by'] ?? 'Shelter Vet')) ?></span>
</div>
</div>
<div class="flex items-center gap-space-xs shrink-0">
<span class="px-2 py-0.5 rounded bg-[#d1fae5] text-[#065f46] font-code-num text-[10px] font-bold">UPLOADED</span>
<button type="button" data-remove-saved-cert="<?= (int)$cIdx ?>" class="p-1 hover:bg-surface-container-high rounded text-secondary hover:text-error transition-colors cursor-pointer" aria-label="Remove uploaded medical certificate" title="Remove attachment">
<span class="material-symbols-outlined text-[16px]">close</span>
</button>
</div>
</div>
<?php endforeach; ?>
<?php endif; ?>
</div>
<!-- Newly Selected Files (Pending Upload on Save/Finalize) -->
<div id="pendingCertFilesList" class="hidden flex-col gap-1.5"></div>
<!-- Interactive Dropzone Area -->
<label id="medicalCertDropzone" for="medicalCertFileInput" class="border border-dashed border-outline-variant/60 rounded-lg p-space-md flex flex-col sm:flex-row items-center justify-between gap-space-sm bg-surface-container-lowest hover:bg-surface hover:border-primary/60 transition-colors cursor-pointer">
<div class="flex items-center gap-space-sm">
<div class="w-8 h-8 rounded-full bg-surface-container flex items-center justify-center text-secondary">
<span class="material-symbols-outlined text-[20px]">upload_file</span>
</div>
<div class="flex flex-col">
<span class="font-label-md text-label-md font-semibold text-on-surface">Upload supplementary medical certificates, vaccine cards, or lab tests</span>
<span class="font-code-num text-[10px] text-secondary">Supports PDF, JPG, PNG, WEBP up to 15MB each — saved on Draft or Finalize</span>
</div>
</div>
<span class="h-7 px-2.5 rounded bg-surface-container-high hover:bg-surface-container text-on-surface font-label-sm text-label-sm font-semibold transition-colors inline-flex items-center gap-1 shrink-0">
<span class="material-symbols-outlined text-[14px]">add</span>
<span>Attach Files</span>
</span>
</label>
</div>
</div>
</section>
<!-- FORM MODULE 4: TRANSITION TO PUBLIC LISTING -->
<section class="bg-surface-container-lowest rounded-xl border border-primary/30 overflow-hidden shadow-sm ring-1 ring-primary/20">
<div class="px-space-lg py-space-sm bg-primary-fixed/20 border-b border-primary/20 flex items-center justify-between">
<div class="flex items-center gap-space-sm">
<span class="w-6 h-6 rounded bg-primary text-on-primary font-code-num text-[11px] font-bold flex items-center justify-center">04</span>
<h2 class="font-headline-sm text-headline-sm text-primary uppercase tracking-wide">Transition to Public Listing</h2>
</div>
<span class="px-2 py-0.5 rounded bg-primary text-on-primary font-label-sm text-label-sm font-semibold uppercase tracking-wider">Sync Pipeline</span>
</div>
<div class="p-space-lg flex flex-col gap-space-md">
<!-- Explanatory banner -->
<div class="flex items-start gap-space-sm p-space-sm bg-surface-container-low rounded border border-outline-variant/30">
<span class="material-symbols-outlined text-tertiary text-[20px] mt-0.5">sync_alt</span>
<div class="flex flex-col">
<span class="font-label-md text-label-md font-semibold text-on-surface">Seamless Catalog Integration</span>
<p class="font-body-sm text-body-sm text-secondary leading-snug">
                Bridge verified internal clinical records directly to the public Adoptly catalog without duplicate data entry. Listing retains full audit trails.
              </p>
</div>
</div>
<!-- Main Switch -->
<div class="flex items-center justify-between p-space-sm rounded bg-surface border border-outline-variant/40">
<div class="flex flex-col">
<span class="font-headline-sm text-body-md font-bold text-on-surface">Publish Immediately to Pet Listings</span>
<span class="font-body-sm text-body-sm text-secondary">Instantly creates an active public profile upon completing this intake batch.</span>
</div>
<label class="relative inline-flex items-center cursor-pointer">
<input <?= $valPublishImmediate ? 'checked' : '' ?> class="sr-only peer" id="toggle-catalog-switch" name="publish_immediately" value="1" onchange="togglePublishCatalog(this)" type="checkbox">
<div class="w-11 h-6 bg-surface-container-high peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-primary"></div>
</label>
</div>
<!-- Synchronized Details Grid -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-space-md transition-opacity <?= $valPublishImmediate ? '' : 'opacity-50' ?>" id="catalog-sync-indicator">
<!-- Target Listing Status -->
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold" for="catalog-status">
                Initial Public Catalog Status
              </label>
<div class="relative flex items-center">
<select class="w-full h-[34px] px-3 pr-8 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface font-semibold focus:outline-none focus:border-primary appearance-none" id="catalog-status" name="catalog_status">
<option value="available" <?= $valCatalogStatus === 'available' ? 'selected' : '' ?>>Available for Adoption (Standard)</option>
<option value="pending-screen" <?= $valCatalogStatus === 'pending-screen' ? 'selected' : '' ?>>Pending Screening / Foster-to-Adopt</option>
<option value="foster-home" <?= $valCatalogStatus === 'foster-home' ? 'selected' : '' ?>>In Foster Care (Virtual Meet First)</option>
</select>
<span class="material-symbols-outlined absolute right-2 text-[18px] text-secondary pointer-events-none">expand_more</span>
</div>
</div>
<!-- Adoption Fee Pre-filled -->
<div class="flex flex-col gap-1 transition-opacity <?= $valPublishImmediate ? '' : 'opacity-50 pointer-events-none' ?>" id="adoption-fee-container">
<label class="font-label-sm text-label-sm text-secondary uppercase font-semibold flex items-center justify-between" for="adoption-fee">
<span class="">Suggested Public Adoption Fee</span>
<span class="font-code-num text-[10px] text-secondary">Standard Shelter Rate</span>
</label>
<div class="relative flex items-center">
<span class="absolute left-3 font-code-num text-body-sm text-secondary font-semibold">₱</span>
<input class="w-full h-[34px] pl-8 pr-3 rounded bg-surface border border-outline-variant/50 font-code-num text-body-sm text-on-surface font-bold focus:outline-none focus:border-primary" id="adoption-fee" name="adoption_fee" type="text" value="<?= htmlspecialchars($valAdoptionFee, ENT_QUOTES, 'UTF-8') ?>">
</div>
</div>
</div>
</div>
</section>
<!-- Bottom Submission Controls (Sticky on mobile, clean footer inline on desktop) -->
<div class="p-space-md bg-surface-container-low rounded-xl border border-outline-variant/30 flex flex-col sm:flex-row items-center justify-between gap-space-md">
<div class="flex items-center gap-space-sm text-secondary">
<span class="material-symbols-outlined text-[20px] text-tertiary">info</span>
<span class="font-body-sm text-body-sm">All clinical entries are digitally logged under Admin ID: <strong class="text-on-surface font-code-num"><?= htmlspecialchars((string)($intakeAdmin['id'] ?? '#STF-0001')) ?></strong></span>
</div>
<div class="flex items-center gap-space-sm w-full sm:w-auto">
<a href="INTAKE_AND_HEALTH_MANAGEMENT_V1.php?new=1" class="w-full sm:w-auto h-9 px-4 rounded bg-surface-container-lowest border border-outline-variant/50 text-secondary hover:text-on-surface font-label-md text-label-md font-semibold transition-colors inline-flex items-center justify-center">
            Reset Form
          </a>
<button class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 h-9 px-5 rounded bg-primary text-on-primary font-label-md text-label-md font-bold hover:bg-primary-container active:scale-[0.99] transition-all shadow-sm" type="submit">
<span class="material-symbols-outlined text-[18px]">done_all</span>
<span class="">Finalize Intake</span>
</button>
</div>
</div>
</form>
<!-- RIGHT COLUMN: Clinical Inspector & Audit Dossier (~32% width -> col-span-4) -->
<div class="lg:col-span-4 flex flex-col gap-space-md sticky top-16">
<!-- Live Animal Dossier Preview Card -->
<div class="bg-surface-container-lowest rounded-xl border border-outline-variant/40 overflow-hidden shadow-sm">
<div class="px-space-md py-2.5 bg-surface-container-low border-b border-outline-variant/30 flex items-center justify-between">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Live Intake Dossier</span>
<span id="preview-dossier-id" class="font-code-num text-[11px] text-tertiary font-bold"><?= htmlspecialchars($valSurrenderRef, ENT_QUOTES, 'UTF-8') ?></span>
</div>
<div class="p-space-md flex flex-col gap-space-md">
<!-- Pet Photo Profile -->
<div class="relative w-full h-48 bg-surface-container rounded-lg overflow-hidden flex items-center justify-center border border-outline-variant/30">
<img id="preview-pet-photo" src="<?= htmlspecialchars($valPreviewImgSrc, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($valPetName ?: 'New Intake') ?>" class="w-full h-full object-cover" loading="lazy" decoding="async" onerror="this.src=<?= htmlspecialchars(json_encode($intakePlaceholderImg), ENT_QUOTES, 'UTF-8') ?>"/>
<!-- Quick badge on top of photo -->
<span id="preview-ward-badge" class="absolute top-2 left-2 px-2 py-0.5 rounded bg-surface-container-lowest/95 border border-outline-variant/30 font-code-num text-[11px] font-bold text-on-surface shadow-xs">
              <?= htmlspecialchars($valHousing !== '' ? $valHousing : 'Bay Unassigned', ENT_QUOTES, 'UTF-8') ?>
            </span>
</div>
<!-- Pet Identity Summary -->
<div class="flex items-start justify-between gap-2">
<div class="flex flex-col min-w-0">
<h3 id="preview-pet-name" class="font-headline-md text-headline-md text-on-surface font-bold truncate"><?= htmlspecialchars($valPetName !== '' ? $valPetName : 'New Intake Pet', ENT_QUOTES, 'UTF-8') ?></h3>
<span id="preview-breed-gender" class="font-body-sm text-body-sm text-secondary truncate"><?= htmlspecialchars(($valBreed !== '' ? $valBreed : 'Breed Pending') . ' • ' . ucfirst($valGender), ENT_QUOTES, 'UTF-8') ?></span>
</div>
<span id="preview-health-badge" class="shrink-0 px-2 py-1 rounded bg-[#d1fae5] text-[#065f46] font-code-num text-[11px] font-bold flex items-center gap-1">
<span id="preview-health-dot" class="w-1.5 h-1.5 rounded-full bg-[#10b981]"></span>
<span id="preview-health-text">Cleared</span>
            </span>
</div>
<!-- Spec Tags Cluster -->
<div class="flex flex-wrap gap-1.5">
<span id="preview-species-age" class="px-2 py-0.5 rounded bg-surface-container text-on-surface-variant font-code-num text-[11px]"><?= htmlspecialchars(ucfirst($valSpecies) . ' • ' . $valAgeGroup, ENT_QUOTES, 'UTF-8') ?></span>
<span id="preview-weight" class="px-2 py-0.5 rounded bg-surface-container text-on-surface-variant font-code-num text-[11px]"><?= htmlspecialchars($valWeight !== '' ? ($valWeight . ' kg') : 'Weight pending', ENT_QUOTES, 'UTF-8') ?></span>
<span id="preview-spayed" class="px-2 py-0.5 rounded bg-surface-container text-on-surface-variant font-code-num text-[11px]">Spayed: <?= htmlspecialchars($valSpayed, ENT_QUOTES, 'UTF-8') ?></span>
<span id="preview-microchip" class="px-2 py-0.5 rounded bg-surface-container text-on-surface-variant font-code-num text-[11px]"><?= $valMicrochip !== '' ? 'Microchipped' : 'No RFID' ?></span>
</div>
<!-- Health Score Progress Bar -->
<div class="flex flex-col gap-1 pt-1 border-t border-outline-variant/30">
<div class="flex items-center justify-between">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold">Clinical Intake Clearance</span>
<span id="preview-checks-count" class="font-code-num text-code-num font-bold text-[#065f46]"><?= $valChecksPassed ?> / 4 Checks</span>
</div>
<div class="w-full h-2 rounded bg-surface-container overflow-hidden flex">
<div id="preview-checks-bar" class="h-full bg-[#10b981] rounded transition-all" style="width: <?= ($valChecksPassed * 25) ?>%;"></div>
</div>
</div>
</div>
</div>
<!-- Veterinary Audit Trail Card -->
<div class="bg-surface-container-lowest rounded-xl border border-outline-variant/40 overflow-hidden shadow-sm">
<div class="px-space-md py-2.5 bg-surface-container-low border-b border-outline-variant/30 flex items-center justify-between">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Clinical Audit Trail</span>
<span class="material-symbols-outlined text-[18px] text-secondary">verified_user</span>
</div>
<div class="p-space-md flex flex-col gap-space-sm divide-y divide-outline-variant/20">
<div class="flex items-center justify-between pt-1 first:pt-0">
<span class="font-label-sm text-label-sm text-secondary uppercase">Attending Vet</span>
<span class="font-body-sm text-body-sm text-on-surface font-semibold">Dr. Elena Santos, DVM</span>
</div>
<div class="flex items-center justify-between pt-2">
<span class="font-label-sm text-label-sm text-secondary uppercase">License No.</span>
<span class="font-code-num text-code-num text-secondary">PRC-VET-44910</span>
</div>
<div class="flex items-center justify-between pt-2">
<span class="font-label-sm text-label-sm text-secondary uppercase">Intake Timestamp</span>
<span class="font-code-num text-code-num text-on-surface font-semibold"><?= date('Y-m-d • H:i') ?> PHT</span>
</div>
<div class="flex items-center justify-between pt-2">
<span class="font-label-sm text-label-sm text-secondary uppercase">Quarantine Protocol</span>
<span id="preview-quarantine-status" class="font-label-sm text-label-sm text-[#065f46] font-bold flex items-center gap-1">
<span class="material-symbols-outlined text-[15px]">check</span>
              Not Required (Cleared)
            </span>
</div>
<div class="flex items-center justify-between pt-2">
<span class="font-label-sm text-label-sm text-secondary uppercase">Next Booster Due</span>
<span class="font-code-num text-code-num text-tertiary font-bold"><?= date('Y-m-d', strtotime('+1 year')) ?> (Annual)</span>
</div>
</div>
</div>
<!-- Quick Section Anchor Navigator -->
<div class="bg-surface-container-lowest rounded-xl border border-outline-variant/40 p-space-md shadow-sm">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider block mb-2">Jump to Section</span>
<div class="grid grid-cols-2 gap-1.5">
<a class="px-2.5 py-1.5 rounded bg-surface hover:bg-surface-container text-on-surface-variant font-label-sm text-label-sm flex items-center gap-1.5 transition-colors" href="#intake-date">
<span class="font-code-num text-primary font-bold">01</span>
<span class="">Intake Info</span>
</a>
<a class="px-2.5 py-1.5 rounded bg-surface hover:bg-surface-container text-on-surface-variant font-label-sm text-label-sm flex items-center gap-1.5 transition-colors" href="#pet-name">
<span class="font-code-num text-primary font-bold">02</span>
<span class="">Identity Specs</span>
</a>
<a class="px-2.5 py-1.5 rounded bg-surface hover:bg-surface-container text-on-surface-variant font-label-sm text-label-sm flex items-center gap-1.5 transition-colors" href="#microchip-id">
<span class="font-code-num text-primary font-bold">03</span>
<span class="">Medical Logs</span>
</a>
<a class="px-2.5 py-1.5 rounded bg-surface hover:bg-surface-container text-on-surface-variant font-label-sm text-label-sm flex items-center gap-1.5 transition-colors" href="#toggle-catalog-switch">
<span class="font-code-num text-primary font-bold">04</span>
<span class="">Public Catalog</span>
</a>
</div>
</div>
<!-- Fast Action Cage Management Bar -->
<div class="bg-surface-container-lowest rounded-xl border border-outline-variant/40 p-space-md shadow-sm flex flex-col gap-2">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Facility Workflows</span>
<button onclick="window.print()" class="w-full inline-flex items-center justify-between h-9 px-3 rounded bg-surface border border-outline-variant/40 text-on-surface hover:bg-surface-container transition-colors font-label-md text-label-md" type="button">
<span class="flex items-center gap-2">
<span class="material-symbols-outlined text-[17px] text-secondary">print</span>
<span class="">Print Cage Card / Kennel Tag</span>
</span>
<span id="preview-cage-tag" class="font-code-num text-[11px] text-secondary"><?= htmlspecialchars($valHousing !== '' ? $valHousing : 'TBD', ENT_QUOTES, 'UTF-8') ?></span>
</button>
<button id="openQuarantineDialogBtn" onclick="openIntakeWorkflowDialog('quarantineBayDialog')" class="w-full inline-flex items-center justify-between h-9 px-3 rounded bg-surface border border-outline-variant/40 text-on-surface hover:bg-surface-container transition-colors font-label-md text-label-md cursor-pointer" type="button">
<span class="flex items-center gap-2">
<span class="material-symbols-outlined text-[17px] text-secondary">sync_problem</span>
<span>Assign Quarantine Bay</span>
</span>
<span id="quarantineBtnBadge" class="font-code-num text-[11px] <?= $valQuarantineBay !== '' ? 'text-primary font-bold' : 'text-secondary' ?>"><?= $valQuarantineBay !== '' ? htmlspecialchars($valQuarantineBay) : '›' ?></span>
</button>
<button id="openRecheckDialogBtn" onclick="openIntakeWorkflowDialog('clinicalRecheckDialog')" class="w-full inline-flex items-center justify-between h-9 px-3 rounded bg-surface border <?= $valClinicalRecheck ? 'border-primary/50 bg-primary-fixed/40' : 'border-outline-variant/40' ?> text-primary hover:bg-surface-container transition-colors font-label-md text-label-md cursor-pointer" type="button">
<span class="flex items-center gap-2">
<span class="material-symbols-outlined text-[17px] text-primary">flag</span>
<span><?= $valClinicalRecheck ? 'Clinical Re-Check Flagged' : 'Flag for Clinical Re-Check' ?></span>
</span>
<span class="material-symbols-outlined text-[16px] text-primary">chevron_right</span>
</button>
</div>
</div>
</div>
</div></main></div>
<script>
function updateIntakeGenderUi() {
  const femaleRadio = document.querySelector('input[name="gender"][value="female"]');
  const lblFemale = document.getElementById('gender-lbl-female');
  const lblMale = document.getElementById('gender-lbl-male');
  const activeCls = 'flex items-center justify-center gap-1 rounded cursor-pointer font-label-md text-label-md font-semibold bg-surface-container-lowest text-primary shadow-xs';
  const idleCls = 'flex items-center justify-center gap-1 rounded cursor-pointer font-label-md text-label-md text-secondary hover:text-on-surface';
  if (femaleRadio && femaleRadio.checked) {
    if (lblFemale) lblFemale.className = activeCls;
    if (lblMale) lblMale.className = idleCls;
  } else {
    if (lblMale) lblMale.className = activeCls;
    if (lblFemale) lblFemale.className = idleCls;
  }
  syncIntakePreview();
}

function setSpayedStatus(val) {
  const hidden = document.getElementById('spayed-status');
  if (hidden) hidden.value = val;
  const activeCls = 'spay-toggle-btn flex items-center justify-center rounded font-label-sm text-label-sm font-bold bg-surface-container-lowest text-primary shadow-xs';
  const idleCls = 'spay-toggle-btn flex items-center justify-center rounded font-label-sm text-label-sm text-secondary hover:text-on-surface';
  ['Yes', 'No', 'Scheduled'].forEach(opt => {
    const btn = document.getElementById('spay-btn-' + opt);
    if (btn) btn.className = (opt === val) ? activeCls : idleCls;
  });
  syncIntakePreview();
}

function syncIntakePreview() {
  const name = document.getElementById('pet-name')?.value?.trim() || 'New Intake Pet';
  const breed = document.getElementById('pet-breed')?.value?.trim() || 'Breed Pending';
  const genderRadio = document.querySelector('input[name="gender"]:checked');
  const gender = genderRadio ? (genderRadio.value.charAt(0).toUpperCase() + genderRadio.value.slice(1)) : 'Female';
  const speciesSel = document.getElementById('species-select');
  const speciesLabelMap = { cats: 'Feline', dogs: 'Canine', rabbit: 'Rabbit', bird: 'Bird', hamster: 'Hamster', 'small-animals': 'Small Pet' };
  const speciesLabel = speciesLabelMap[speciesSel?.value || 'cats'] || 'Pet';
  const ageVal = document.getElementById('age-group')?.value || 'Adult';
  const weightVal = document.getElementById('weight-val')?.value?.trim() || '';
  const housing = document.getElementById('housing-location')?.value?.trim() || 'Bay Unassigned';
  const surrenderRef = document.getElementById('surrender-reference')?.value?.trim() || 'SUR-PENDING';
  const spayed = document.getElementById('spayed-status')?.value || 'No';
  const microchip = document.getElementById('microchip-id')?.value?.trim() || '';
  const healthVal = document.getElementById('health-status')?.value || 'excellent';

  const checkedCount = document.querySelectorAll('.intake-vax-chk:checked').length;

  const elName = document.getElementById('preview-pet-name');
  if (elName) elName.textContent = name;
  const elBreedGender = document.getElementById('preview-breed-gender');
  if (elBreedGender) elBreedGender.textContent = breed + ' • ' + gender;
  const elWard = document.getElementById('preview-ward-badge');
  if (elWard) elWard.textContent = housing;
  const elCageTag = document.getElementById('preview-cage-tag');
  if (elCageTag) elCageTag.textContent = housing === 'Bay Unassigned' ? 'TBD' : housing;
  const elDossier = document.getElementById('preview-dossier-id');
  if (elDossier) elDossier.textContent = surrenderRef;
  const elSpeciesAge = document.getElementById('preview-species-age');
  if (elSpeciesAge) elSpeciesAge.textContent = speciesLabel + ' • ' + ageVal;
  const elWeight = document.getElementById('preview-weight');
  if (elWeight) elWeight.textContent = weightVal !== '' ? (weightVal + ' kg') : 'Weight pending';
  const elSpayed = document.getElementById('preview-spayed');
  if (elSpayed) elSpayed.textContent = 'Spayed: ' + spayed;
  const elMc = document.getElementById('preview-microchip');
  if (elMc) elMc.textContent = microchip !== '' ? 'Microchipped' : 'No RFID';

  const elCert = document.getElementById('vet-cert-filename');
  if (elCert) {
    const slug = name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'new-intake';
    elCert.textContent = slug + '-veterinary-clearance-cert.pdf';
  }

  const elChecks = document.getElementById('preview-checks-count');
  const elBar = document.getElementById('preview-checks-bar');
  const elChecklistTop = document.getElementById('checklist-passed-label');
  if (elChecks) elChecks.textContent = checkedCount + ' / 4 Checks';
  if (elBar) {
    elBar.style.width = (checkedCount * 25) + '%';
    elBar.className = 'h-full rounded transition-all ' + (checkedCount === 4 ? 'bg-[#10b981]' : (checkedCount >= 2 ? 'bg-amber-500' : 'bg-error'));
  }
  if (elChecklistTop) {
    elChecklistTop.textContent = checkedCount + ' of 4 Passed Protocols';
    elChecklistTop.className = 'font-code-num text-[11px] font-semibold ' + (checkedCount === 4 ? 'text-[#065f46]' : 'text-amber-700');
  }

  const badgeEl = document.getElementById('preview-health-badge');
  const badgeDot = document.getElementById('preview-health-dot');
  const badgeTxt = document.getElementById('preview-health-text');
  const healthDotForm = document.getElementById('health-status-dot');
  const quarEl = document.getElementById('preview-quarantine-status');

  if (healthVal === 'medical-hold') {
    if (badgeEl) badgeEl.className = 'shrink-0 px-2 py-1 rounded bg-red-100 text-red-800 font-code-num text-[11px] font-bold flex items-center gap-1';
    if (badgeDot) badgeDot.className = 'w-1.5 h-1.5 rounded-full bg-red-600';
    if (badgeTxt) badgeTxt.textContent = 'Medical Hold';
    if (healthDotForm) healthDotForm.className = 'w-2 h-2 rounded-full bg-red-600';
    if (quarEl) {
      quarEl.className = 'font-label-sm text-label-sm text-red-700 font-bold flex items-center gap-1';
      quarEl.innerHTML = '<span class="material-symbols-outlined text-[15px]">warning</span> Required (Medical Hold)';
    }
  } else if (healthVal === 'fair' || healthVal === 'good') {
    if (badgeEl) badgeEl.className = 'shrink-0 px-2 py-1 rounded bg-amber-100 text-amber-800 font-code-num text-[11px] font-bold flex items-center gap-1';
    if (badgeDot) badgeDot.className = 'w-1.5 h-1.5 rounded-full bg-amber-500';
    if (badgeTxt) badgeTxt.textContent = healthVal === 'fair' ? 'Under Eval' : 'Observation';
    if (healthDotForm) healthDotForm.className = 'w-2 h-2 rounded-full bg-amber-500';
    if (quarEl) {
      quarEl.className = 'font-label-sm text-label-sm text-amber-700 font-bold flex items-center gap-1';
      quarEl.innerHTML = '<span class="material-symbols-outlined text-[15px]">visibility</span> Observation Bay';
    }
  } else {
    if (badgeEl) badgeEl.className = 'shrink-0 px-2 py-1 rounded bg-[#d1fae5] text-[#065f46] font-code-num text-[11px] font-bold flex items-center gap-1';
    if (badgeDot) badgeDot.className = 'w-1.5 h-1.5 rounded-full bg-[#10b981]';
    if (badgeTxt) badgeTxt.textContent = checkedCount === 4 ? '100% Cleared' : 'Cleared';
    if (healthDotForm) healthDotForm.className = 'w-2 h-2 rounded-full bg-[#10b981]';
    if (quarEl) {
      quarEl.className = 'font-label-sm text-label-sm text-[#065f46] font-bold flex items-center gap-1';
      quarEl.innerHTML = '<span class="material-symbols-outlined text-[15px]">check</span> Not Required (Cleared)';
    }
  }
}

document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('intakeForm');
  if (form) {
    form.addEventListener('input', syncIntakePreview);
    form.addEventListener('change', syncIntakePreview);
  }
  syncIntakePreview();
  initMedicalCertUploader();
  initIntakeWorkflowDialogs();
});

function openIntakeWorkflowDialog(dialogId) {
  const dlg = document.getElementById(dialogId);
  if (!dlg) return;
  if (typeof dlg.showModal === 'function') dlg.showModal();
  else dlg.setAttribute('open', '');
}

function closeIntakeWorkflowDialog(dialogId) {
  const dlg = document.getElementById(dialogId);
  if (!dlg) return;
  if (typeof dlg.close === 'function') dlg.close();
  else dlg.removeAttribute('open');
}

function submitIntakeWorkflowAction(mode, extraFields) {
  const form = document.getElementById('intakeForm');
  const actField = document.getElementById('intakeActionField');
  if (!form || !actField) return;
  actField.value = mode;
  Object.entries(extraFields || {}).forEach(([k, v]) => {
    let inp = form.querySelector(`input[name="${k}"]`);
    if (!inp) {
      inp = document.createElement('input');
      inp.type = 'hidden';
      inp.name = k;
      form.appendChild(inp);
    }
    inp.value = v;
  });
  form.submit();
}

function initIntakeWorkflowDialogs() {
  ['quarantineBayDialog', 'clinicalRecheckDialog'].forEach(id => {
    const dlg = document.getElementById(id);
    if (!dlg) return;
    if (!('closedBy' in HTMLDialogElement.prototype)) {
      const isOut = (e) => {
        const r = dlg.getBoundingClientRect();
        return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
      };
      let pressedOut = false;
      dlg.addEventListener('pointerdown', e => { pressedOut = isOut(e); });
      dlg.addEventListener('pointerup', e => { if (pressedOut && isOut(e)) closeIntakeWorkflowDialog(id); pressedOut = false; });
    }
  });

  document.getElementById('confirmQuarantineBtn')?.addEventListener('click', () => {
    const baySel = document.getElementById('modalQuarantineBaySelect')?.value || 'Q-02';
    const customBay = document.getElementById('modalQuarantineCustomBay')?.value?.trim() || '';
    const finalBay = customBay || baySel;
    const proto = document.getElementById('modalQuarantineProtocol')?.value || '14-Day Standard Quarantine';
    const reason = document.getElementById('modalQuarantineReason')?.value?.trim() || '';
    submitIntakeWorkflowAction('assign_quarantine', {
      modal_quarantine_bay: finalBay,
      modal_quarantine_protocol: proto,
      modal_quarantine_reason: reason
    });
  });

  document.getElementById('confirmRecheckBtn')?.addEventListener('click', () => {
    const win = document.getElementById('modalRecheckWindow')?.value || '48-Hour Veterinary Re-Exam';
    const reason = document.getElementById('modalRecheckReason')?.value?.trim() || '';
    submitIntakeWorkflowAction('flag_recheck', {
      modal_recheck_window: win,
      modal_recheck_reason: reason,
      modal_clear_recheck: ''
    });
  });

  document.getElementById('clearRecheckBtn')?.addEventListener('click', () => {
    submitIntakeWorkflowAction('flag_recheck', {
      modal_clear_recheck: '1'
    });
  });
}

function initMedicalCertUploader() {
  const fileInput = document.getElementById('medicalCertFileInput');
  const pendingWrap = document.getElementById('pendingCertFilesList');
  const savedList = document.getElementById('savedMedicalCertsList');
  const existingJsonField = document.getElementById('existingMedicalCertsField');
  const dropzone = document.getElementById('medicalCertDropzone');

  const renderPendingFiles = (fileList) => {
    if (!pendingWrap) return;
    const files = Array.from(fileList || []);
    pendingWrap.innerHTML = '';
    if (!files.length) {
      pendingWrap.classList.add('hidden');
      pendingWrap.classList.remove('flex');
      return;
    }
    pendingWrap.classList.remove('hidden');
    pendingWrap.classList.add('flex');
    files.forEach(f => {
      const kb = Math.max(1, Math.round(f.size / 1024));
      const sizeStr = kb >= 1024 ? ((kb / 1024).toFixed(1) + ' MB') : (kb + ' KB');
      const row = document.createElement('div');
      row.className = 'flex items-center justify-between p-2 rounded bg-amber-50 border border-amber-200 text-xs';
      const left = document.createElement('span');
      left.className = 'font-semibold text-amber-900 truncate';
      left.textContent = '📎 ' + f.name + ' (' + sizeStr + ')';
      const tag = document.createElement('span');
      tag.className = 'font-mono text-[10px] font-bold text-amber-800 shrink-0 ml-2';
      tag.textContent = 'READY TO UPLOAD';
      row.append(left, tag);
      pendingWrap.appendChild(row);
    });
  };

  if (fileInput) {
    fileInput.addEventListener('change', () => renderPendingFiles(fileInput.files));
  }

  if (dropzone && fileInput) {
    ['dragenter', 'dragover'].forEach(ev => {
      dropzone.addEventListener(ev, e => {
        e.preventDefault();
        dropzone.classList.add('border-primary', 'bg-primary-fixed/20');
      });
    });
    ['dragleave', 'drop'].forEach(ev => {
      dropzone.addEventListener(ev, e => {
        e.preventDefault();
        dropzone.classList.remove('border-primary', 'bg-primary-fixed/20');
      });
    });
    dropzone.addEventListener('drop', e => {
      if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
        try {
          const dt = new DataTransfer();
          Array.from(e.dataTransfer.files).forEach(f => dt.items.add(f));
          fileInput.files = dt.files;
        } catch (_) {}
        renderPendingFiles(e.dataTransfer.files);
      }
    });
  }

  if (savedList && existingJsonField) {
    savedList.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-remove-saved-cert]');
      if (!btn) return;
      const idx = parseInt(btn.getAttribute('data-remove-saved-cert') || '-1', 10);
      try {
        const list = JSON.parse(existingJsonField.value || '[]');
        if (Array.isArray(list) && idx >= 0 && idx < list.length) {
          list.splice(idx, 1);
          existingJsonField.value = JSON.stringify(list);
          btn.closest('.saved-cert-pill')?.remove();
        }
      } catch (_) {}
    });
  }
}
</script>
<style>
  dialog:modal { overscroll-behavior: contain; }
  dialog::backdrop { background-color: rgba(15, 23, 42, 0.55); backdrop-filter: blur(2px); overflow: hidden; overscroll-behavior: contain; }
</style>

<!-- Assign Quarantine Bay Dialog -->
<dialog id="quarantineBayDialog" closedby="any" aria-labelledby="quarantineDialogTitle" class="p-0 rounded-2xl border border-outline-variant shadow-2xl w-[92vw] max-w-md bg-white text-on-surface m-auto overflow-hidden">
  <div class="bg-[#1F1F1F] text-white px-5 py-3.5 flex items-center justify-between gap-3">
    <div>
      <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">FACILITY ISOLATION PROTOCOL</span>
      <h1 id="quarantineDialogTitle" class="text-sm font-bold text-white">Assign Quarantine Bay</h1>
    </div>
    <button type="button" onclick="closeIntakeWorkflowDialog('quarantineBayDialog')" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-sm font-bold cursor-pointer" aria-label="Close quarantine dialog">✕</button>
  </div>
  <div class="p-5 space-y-3.5 text-xs">
    <div>
      <label for="modalQuarantineBaySelect" class="block text-[11px] font-bold uppercase text-secondary mb-1">Select Quarantine Bay</label>
      <select id="modalQuarantineBaySelect" autofocus class="w-full h-9 px-3 rounded-lg border border-outline-variant bg-surface text-xs font-semibold">
        <option value="Q-01" <?= $valQuarantineBay === 'Q-01' ? 'selected' : '' ?>>Bay Q-01 — Feline Isolation Wing</option>
        <option value="Q-02" <?= ($valQuarantineBay === '' || $valQuarantineBay === 'Q-02') ? 'selected' : '' ?>>Bay Q-02 — General Intake Quarantine</option>
        <option value="Q-03" <?= $valQuarantineBay === 'Q-03' ? 'selected' : '' ?>>Bay Q-03 — Canine Observation Kennel</option>
        <option value="Q-04" <?= $valQuarantineBay === 'Q-04' ? 'selected' : '' ?>>Bay Q-04 — Infectious Screening Ward</option>
        <option value="ISO-A" <?= $valQuarantineBay === 'ISO-A' ? 'selected' : '' ?>>ISO-A — High-Caution Veterinary Bay</option>
      </select>
    </div>
    <div>
      <label for="modalQuarantineCustomBay" class="block text-[11px] font-bold uppercase text-secondary mb-1">Or Custom Bay Code (Optional)</label>
      <input id="modalQuarantineCustomBay" type="text" maxlength="40" placeholder="e.g. Q-08 or Annex-ISO" class="w-full h-9 px-3 rounded-lg border border-outline-variant bg-surface text-xs"/>
    </div>
    <div>
      <label for="modalQuarantineProtocol" class="block text-[11px] font-bold uppercase text-secondary mb-1">Isolation Duration Protocol</label>
      <select id="modalQuarantineProtocol" class="w-full h-9 px-3 rounded-lg border border-outline-variant bg-surface text-xs font-semibold">
        <option value="48-Hr Observation">48-Hour Intake Observation</option>
        <option value="7-Day Isolation">7-Day Veterinary Isolation</option>
        <option value="14-Day Standard Quarantine" selected>14-Day Standard Quarantine</option>
      </select>
    </div>
    <div>
      <label for="modalQuarantineReason" class="block text-[11px] font-bold uppercase text-secondary mb-1">Clinical Notes / Reason</label>
      <textarea id="modalQuarantineReason" rows="2" placeholder="Optional symptoms, exposure history, or vet directive..." class="w-full p-2.5 rounded-lg border border-outline-variant bg-surface text-xs"></textarea>
    </div>
    <div class="flex items-center justify-end gap-2 pt-2 border-t border-outline-variant">
      <button type="button" onclick="closeIntakeWorkflowDialog('quarantineBayDialog')" class="px-3.5 py-2 rounded-lg border border-outline-variant bg-white hover:bg-surface text-xs font-semibold text-secondary cursor-pointer">Cancel</button>
      <button type="button" id="confirmQuarantineBtn" class="px-4 py-2 rounded-lg bg-primary hover:bg-primary-container text-white text-xs font-bold shadow-xs cursor-pointer">Assign &amp; Save Bay</button>
    </div>
  </div>
</dialog>

<!-- Flag for Clinical Re-Check Dialog -->
<dialog id="clinicalRecheckDialog" closedby="any" aria-labelledby="recheckDialogTitle" class="p-0 rounded-2xl border border-outline-variant shadow-2xl w-[92vw] max-w-md bg-white text-on-surface m-auto overflow-hidden">
  <div class="bg-[#1F1F1F] text-white px-5 py-3.5 flex items-center justify-between gap-3">
    <div>
      <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">VETERINARY FOLLOW-UP HOLD</span>
      <h1 id="recheckDialogTitle" class="text-sm font-bold text-white">Flag for Clinical Re-Check</h1>
    </div>
    <button type="button" onclick="closeIntakeWorkflowDialog('clinicalRecheckDialog')" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-sm font-bold cursor-pointer" aria-label="Close clinical re-check dialog">✕</button>
  </div>
  <div class="p-5 space-y-3.5 text-xs">
    <p class="text-secondary leading-relaxed">Flagging sets the animal's health classification to <strong class="text-primary">Medical Hold</strong>, appends a timestamped veterinary follow-up entry, and saves the clinical flag to this dossier.</p>
    <div>
      <label for="modalRecheckWindow" class="block text-[11px] font-bold uppercase text-secondary mb-1">Re-Examination Schedule</label>
      <select id="modalRecheckWindow" autofocus class="w-full h-9 px-3 rounded-lg border border-outline-variant bg-surface text-xs font-semibold">
        <option value="24-Hour Urgent Re-Exam">24-Hour Urgent Re-Examination</option>
        <option value="48-Hour Veterinary Re-Exam" selected>48-Hour Veterinary Re-Examination</option>
        <option value="7-Day Lab & Booster Review">7-Day Lab &amp; Booster Review</option>
      </select>
    </div>
    <div>
      <label for="modalRecheckReason" class="block text-[11px] font-bold uppercase text-secondary mb-1">Veterinary Observation / Reason</label>
      <textarea id="modalRecheckReason" rows="3" placeholder="e.g. Mild upper respiratory congestion, awaiting CBC lab results, post-spay suture check..." class="w-full p-2.5 rounded-lg border border-outline-variant bg-surface text-xs"></textarea>
    </div>
    <div class="flex items-center justify-between gap-2 pt-2 border-t border-outline-variant">
      <?php if ($valClinicalRecheck): ?>
      <button type="button" id="clearRecheckBtn" class="px-3 py-2 rounded-lg border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold cursor-pointer">Clear Re-Check Flag</button>
      <?php else: ?>
      <span></span>
      <?php endif; ?>
      <div class="flex items-center gap-2">
        <button type="button" onclick="closeIntakeWorkflowDialog('clinicalRecheckDialog')" class="px-3.5 py-2 rounded-lg border border-outline-variant bg-white hover:bg-surface text-xs font-semibold text-secondary cursor-pointer">Cancel</button>
        <button type="button" id="confirmRecheckBtn" class="px-4 py-2 rounded-lg bg-primary hover:bg-primary-container text-white text-xs font-bold shadow-xs cursor-pointer">Flag &amp; Save Hold</button>
      </div>
    </div>
  </div>
</dialog>
</body></html>
