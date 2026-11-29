<?php
/**
 * Shared Adopter Progress Tracker & Application Review Controller + View.
 * Used by both Dashboard_userProfile.php and Dashboard_applicationReview.php.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . '/database/db.php';
require_once dirname(__DIR__) . '/adoption_flow.php';
if (!defined('ADOPTLY_PET_DATA_ONLY')) {
    define('ADOPTLY_PET_DATA_ONLY', true);
}
require_once __DIR__ . '/Browse_page.php';

/**
 * HTML-escape helper.
 */
function adoptly_h(mixed $val): string
{
    return htmlspecialchars((string)($val ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Current script name for self-referencing links and PRG redirects.
 */
function adoptly_tracker_self_script(string $mode): string
{
    $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($script === 'Dashboard_applicationReview.php' || $script === 'Dashboard_userProfile.php') {
        return $script;
    }
    return $mode === 'review' ? 'Dashboard_applicationReview.php' : 'Dashboard_userProfile.php';
}

/**
 * Redirect back to tracker using Post/Redirect/Get.
 */
function adoptly_tracker_redirect(string $script, string $appRef = '', string $hash = ''): never
{
    $url = $script;
    if ($appRef !== '') {
        $url .= '?app=' . rawurlencode($appRef);
    }
    if ($hash !== '') {
        $url .= '#' . ltrim($hash, '#');
    }
    header('Location: ' . $url);
    exit;
}

/**
 * Canonical 4-slot document verification schema.
 */
function adoptly_tracker_doc_catalog(): array
{
    return [
        'gov_id' => [
            'code' => 'DOC-01',
            'title' => 'Government-Issued Photo ID',
            'empty_desc' => "Upload PhilSys National ID, Passport, UMID, Postal ID, or Driver's License.",
            'action_missing' => 'Upload ID',
            'action_present' => 'View File',
        ],
        'home_proof' => [
            'code' => 'DOC-02',
            'title' => 'Proof of Address / Lease Agreement',
            'empty_desc' => 'Upload landlord pet consent, HOA clearance, or Barangay/utility proof of residence.',
            'action_missing' => 'Action Required',
            'action_present' => 'View File',
        ],
        'home_photos' => [
            'code' => 'DOC-03',
            'title' => 'Photos of Living Environment & Secure Yard',
            'empty_desc' => 'Submit interior living space, sleeping area, and perimeter gate/fence photos.',
            'action_missing' => 'Upload Photos',
            'action_present' => 'Inspect',
        ],
        'vet_ref' => [
            'code' => 'DOC-04',
            'title' => 'Veterinary Reference / Prior Pet Records',
            'empty_desc' => 'Upload past clinic records, vaccination booklet, or a barangay/character reference.',
            'action_missing' => 'Upload Record',
            'action_present' => 'View File',
        ],
    ];
}

/**
 * Normalize a relative pet asset path so it resolves cleanly from root-level pages.
 */
function adoptly_tracker_normalize_asset(string $rawPath, string $petName, string $breed = '', string $type = ''): string
{
    $rootDir = dirname(__DIR__);
    $clean = trim(str_replace('\\', '/', $rawPath));
    $clean = preg_replace('/^(?:\.\.\/)+/', '', ltrim($clean, '/'));

    if ($clean !== '') {
        $segments = array_values(array_filter(explode('/', $clean), static fn($s) => $s !== '' && $s !== '..'));
        $joined = implode('/', $segments);
        if ($joined !== '' && is_file($rootDir . '/' . $joined)) {
            return implode('/', array_map('rawurlencode', $segments));
        }
        if (str_starts_with($joined, 'images/') && is_file($rootDir . '/photos/' . $joined)) {
            $pSegments = array_merge(['photos'], $segments);
            return implode('/', array_map('rawurlencode', $pSegments));
        }
    }

    if (function_exists('browse_normalize_asset_path')) {
        $resolved = browse_normalize_asset_path($clean, $petName, $breed, $type, '');
        if ($resolved !== '') {
            return $resolved;
        }
    }

    $fallback = (string)db_resolve_pet_photo($petName, false, $breed, $type);
    $fallback = preg_replace('/^(?:\.\.\/)+/', '', ltrim(str_replace('\\', '/', $fallback), '/'));
    $fSegments = array_values(array_filter(explode('/', $fallback), static fn($s) => $s !== '' && $s !== '..'));
    return !empty($fSegments)
        ? implode('/', array_map('rawurlencode', $fSegments))
        : 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg';
}

/**
 * Compute human-readable elapsed time since application update.
 */
function adoptly_tracker_time_ago(array $app): string
{
    $rawDate = trim((string)($app['updated_at'] ?? ($app['created_at'] ?? '')));
    if ($rawDate !== '') {
        $ts = strtotime($rawDate);
        if ($ts !== false) {
            return db_human_time_ago(max(0, time() - $ts));
        }
    }
    $sla = trim((string)($app['sla_badge'] ?? ''));
    return $sla !== '' ? $sla : 'Just now';
}

/**
 * Find the matching application row owned by the logged-in user.
 */
function adoptly_tracker_find_owned_app(array $userApps, string $refOrId): ?array
{
    $needle = strtolower(trim($refOrId));
    if ($needle === '') {
        return null;
    }
    foreach ($userApps as $app) {
        if (strtolower(trim((string)($app['reference_id'] ?? ''))) === $needle || (string)($app['id'] ?? '') === $refOrId) {
            return $app;
        }
    }
    return null;
}

/**
 * Stream an uploaded adopter document inline or as attachment after strict ownership & path checks.
 */
function adoptly_tracker_handle_document_stream(array $userApps): void
{
    if (($_GET['action'] ?? '') !== 'view_document') {
        return;
    }

    $appRef = trim((string)($_GET['app'] ?? ''));
    $docSlot = trim((string)($_GET['doc'] ?? ''));
    $idx = max(0, (int)($_GET['idx'] ?? 0));
    $download = !empty($_GET['download']);

    $catalog = adoptly_tracker_doc_catalog();
    if (!isset($catalog[$docSlot])) {
        http_response_code(400);
        exit('Invalid document slot.');
    }

    $app = adoptly_tracker_find_owned_app($userApps, $appRef);
    if (!$app) {
        http_response_code(403);
        exit('Unauthorized document request.');
    }

    $files = db_get_application_uploaded_photos($app, $docSlot);
    $item = $files[$idx] ?? ($files[0] ?? null);
    if (!is_array($item)) {
        http_response_code(404);
        exit('Document not found.');
    }

    $rawPath = trim((string)($item['path'] ?? ($item['url'] ?? '')));
    $cleanPath = preg_replace('/^(?:\.\.\/)+/', '', ltrim(str_replace('\\', '/', $rawPath), '/'));
    $rootDir = realpath(dirname(__DIR__));
    $targetPath = $rootDir && $cleanPath !== '' ? realpath($rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanPath)) : false;

    $allowedRoots = array_filter([
        $rootDir ? realpath($rootDir . DIRECTORY_SEPARATOR . 'uploads') : false,
        $rootDir ? realpath($rootDir . DIRECTORY_SEPARATOR . 'photos') : false,
    ]);

    $insideAllowed = false;
    if ($targetPath && is_file($targetPath)) {
        foreach ($allowedRoots as $allowedRoot) {
            if (str_starts_with(strtolower($targetPath), strtolower($allowedRoot . DIRECTORY_SEPARATOR))) {
                $insideAllowed = true;
                break;
            }
        }
    }

    if (!$insideAllowed) {
        http_response_code(404);
        exit('Requested document file is unavailable.');
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string)finfo_file($finfo, $targetPath) : 'application/octet-stream';
    if ($finfo) {
        finfo_close($finfo);
    }

    $safeMimes = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    if (!in_array($mime, $safeMimes, true)) {
        $mime = 'application/octet-stream';
    }

    $displayName = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string)($item['name'] ?? basename($targetPath)));
    $disposition = ($download || $mime === 'application/octet-stream') ? 'attachment' : 'inline';

    header('Content-Type: ' . $mime);
    header('Content-Disposition: ' . $disposition . '; filename="' . $displayName . '"');
    header('Content-Length: ' . filesize($targetPath));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=300');
    readfile($targetPath);
    exit;
}

/**
 * Handle POST form submissions: upload_document, save_doc_draft, withdraw_application, mark_notifications_read.
 */
function adoptly_tracker_handle_post(string $loggedInUser, array $userApps, string $selfScript, ?array $fallbackApp = null): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }

    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $getRef = trim((string)($_GET['app'] ?? ($_SESSION['selected_app_ref'] ?? '')));
        $_SESSION['dashboard_flash'] = [
            'type' => 'error',
            'text' => 'The uploaded file exceeded the server upload size limit. Please choose a smaller PDF or image file (max 15 MB).',
        ];
        adoptly_tracker_redirect($selfScript, $getRef, 'upload-doc-section');
    }

    $formAction = trim((string)($_POST['form_action'] ?? ''));
    $postAppRef = trim((string)($_POST['app_ref'] ?? ''));
    $matchedApp = adoptly_tracker_find_owned_app($userApps, $postAppRef);

    if ($formAction === 'mark_notifications_read') {
        db_save_user_profile_section($loggedInUser, 'notification_read_at', date('Y-m-d H:i:s'));
        $_SESSION['dashboard_flash'] = ['type' => 'success', 'text' => 'All notifications marked as read.'];
        $activeRef = (string)($matchedApp['reference_id'] ?? ($fallbackApp['reference_id'] ?? ''));
        adoptly_tracker_redirect($selfScript, $activeRef);
    }

    // Require an exact owned application match for mutating actions — never silently fall back to another application.
    if ($postAppRef === '' || !$matchedApp) {
        $_SESSION['dashboard_flash'] = ['type' => 'error', 'text' => 'The selected application could not be verified or is no longer active. Please refresh and try again.'];
        adoptly_tracker_redirect($selfScript);
    }

    $targetApp = $matchedApp;
    $activeRef = (string)$targetApp['reference_id'];
    $targetStatusLow = strtolower(trim((string)($targetApp['status'] ?? '')));
    if (in_array($targetStatusLow, ['rejected', 'finalized', 'adopted', 'completed', 'withdrawn'], true)) {
        $_SESSION['dashboard_flash'] = ['type' => 'error', 'text' => 'This application is closed and can no longer be modified.'];
        adoptly_tracker_redirect($selfScript, $activeRef);
    }

    if ($formAction === 'withdraw_application') {
        $ok = db_withdraw_application((string)$targetApp['reference_id'], $loggedInUser);
        $_SESSION['dashboard_flash'] = $ok
            ? ['type' => 'info', 'text' => 'Application ' . $targetApp['reference_id'] . ' for ' . $targetApp['pet_name'] . ' has been withdrawn.']
            : ['type' => 'error', 'text' => 'Unable to withdraw this application right now.'];
        adoptly_tracker_redirect($selfScript);
    }

    if ($formAction === 'save_doc_draft') {
        $docCatalog = adoptly_tracker_doc_catalog();
        $docKey = trim((string)($_POST['doc_key'] ?? 'home_proof'));
        if (!isset($docCatalog[$docKey])) {
            $docKey = 'home_proof';
        }
        $note = trim((string)($_POST['draft_note'] ?? ''));
        $ok = db_save_document_draft((string)$targetApp['reference_id'], $loggedInUser, [
            'doc_key' => $docKey,
            'classification' => $docCatalog[$docKey]['title'],
            'note' => mb_substr($note, 0, 400),
        ]);
        $_SESSION['dashboard_flash'] = $ok
            ? ['type' => 'info', 'text' => 'Saved document selection draft (' . $docCatalog[$docKey]['code'] . ': ' . $docCatalog[$docKey]['title'] . ').']
            : ['type' => 'error', 'text' => 'Could not save document draft.'];
        adoptly_tracker_redirect($selfScript, $activeRef, 'upload-doc-section');
    }

    if ($formAction === 'upload_document') {
        $docCatalog = adoptly_tracker_doc_catalog();
        $docKey = trim((string)($_POST['doc_key'] ?? 'home_proof'));
        if (!isset($docCatalog[$docKey])) {
            $_SESSION['dashboard_flash'] = ['type' => 'error', 'text' => 'Invalid document classification selected.'];
            adoptly_tracker_redirect($selfScript, $activeRef, 'upload-doc-section');
        }

        if (empty($_FILES['document_file']) || !isset($_FILES['document_file']['error'])) {
            $_SESSION['dashboard_flash'] = ['type' => 'error', 'text' => 'Please choose a PDF, JPG, PNG, or WEBP file to upload.'];
            adoptly_tracker_redirect($selfScript, $activeRef, 'upload-doc-section');
        }

        $file = $_FILES['document_file'];
        if ((int)$file['error'] !== UPLOAD_ERR_OK) {
            $msg = (int)$file['error'] === UPLOAD_ERR_NO_FILE
                ? 'No file was selected. Choose a document file before uploading.'
                : 'File upload failed (error code ' . (int)$file['error'] . '). Maximum size is 15 MB.';
            $_SESSION['dashboard_flash'] = ['type' => 'error', 'text' => $msg];
            adoptly_tracker_redirect($selfScript, $activeRef, 'upload-doc-section');
        }

        $maxBytes = 15 * 1024 * 1024;
        if ((int)$file['size'] <= 0 || (int)$file['size'] > $maxBytes) {
            $_SESSION['dashboard_flash'] = ['type' => 'error', 'text' => 'File must be between 1 byte and 15 MB.'];
            adoptly_tracker_redirect($selfScript, $activeRef, 'upload-doc-section');
        }

        $tmpName = (string)$file['tmp_name'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string)finfo_file($finfo, $tmpName) : '';
        if ($finfo) {
            finfo_close($finfo);
        }

        $mimeExtMap = [
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        if (!isset($mimeExtMap[$mime])) {
            $_SESSION['dashboard_flash'] = ['type' => 'error', 'text' => 'Unsupported file type. Please upload PDF, JPG, PNG, or WEBP only.'];
            adoptly_tracker_redirect($selfScript, $activeRef, 'upload-doc-section');
        }

        $rootDir = dirname(__DIR__);
        $ownerHash = hash('sha256', strtolower(trim($loggedInUser)));
        $targetDir = $rootDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'adoption-documents' . DIRECTORY_SEPARATOR . $ownerHash;
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }

        $uploadsRoot = $rootDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'adoption-documents';
        $htaccessPath = $uploadsRoot . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($htaccessPath)) {
            @file_put_contents($htaccessPath, "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
        }

        $ext = $mimeExtMap[$mime];
        $safeBase = $docKey . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destFsPath = $targetDir . DIRECTORY_SEPARATOR . $safeBase;
        if (!move_uploaded_file($tmpName, $destFsPath)) {
            $_SESSION['dashboard_flash'] = ['type' => 'error', 'text' => 'Could not store uploaded document on disk.'];
            adoptly_tracker_redirect($selfScript, $activeRef, 'upload-doc-section');
        }

        $relPath = 'uploads/adoption-documents/' . $ownerHash . '/' . $safeBase;
        $origName = basename((string)($file['name'] ?? $safeBase));
        $result = db_save_application_document((string)$targetApp['reference_id'], $loggedInUser, $docKey, [
            'name' => $origName,
            'path' => $relPath,
            'url' => $relPath,
            'mime' => $mime,
            'size' => (int)$file['size'],
            'uploaded_at' => date('Y-m-d H:i:s'),
        ]);

        $_SESSION['dashboard_flash'] = !empty($result['success'])
            ? ['type' => 'success', 'text' => $docCatalog[$docKey]['title'] . ' (' . $origName . ') uploaded for review.']
            : ['type' => 'error', 'text' => (string)($result['error'] ?? 'Could not save uploaded document.')];
        adoptly_tracker_redirect($selfScript, $activeRef, 'document-verification-center');
    }
}

/**
 * Resolve complete Pet Profile Summary data by merging application row, pet_listings DB row, and Browse catalog.
 */
function adoptly_tracker_resolve_pet_profile(array $app, array $catalogByName, array $mappedMilestone): array
{
    $petName = trim((string)($app['pet_name'] ?? 'Companion Pet'));
    $key = strtolower($petName);
    $listing = db_get_pet_listing($petName);
    $catalog = $catalogByName[$key] ?? [];

    $type = trim((string)($listing['type'] ?? ($catalog['type'] ?? ($app['pet_type'] ?? 'Companion'))));
    $breed = trim((string)($listing['breed'] ?? ($catalog['breed'] ?? ($app['pet_breed'] ?? 'Mixed Breed'))));
    $age = trim((string)($listing['age'] ?? ($catalog['age'] ?? 'Adult')));
    if (!empty($listing['age_details'])) {
        $age = trim((string)$listing['age_details']);
    }
    $gender = trim((string)($listing['gender'] ?? ($catalog['gender'] ?? 'Verified')));
    $petCode = trim((string)($app['pet_id'] ?? ''));
    if ($petCode === '' && !empty($listing['id'])) {
        $petCode = '#PET-' . str_pad((string)$listing['id'], 4, '0', STR_PAD_LEFT);
    } elseif ($petCode === '') {
        $petCode = (string)($app['reference_id'] ?? '#ADOPT');
    }

    $rawFee = trim((string)($listing['fee'] ?? ''));
    if ($rawFee === '') {
        $fee = '₱1,500.00';
    } else {
        $fee = db_format_peso($rawFee);
    }

    $rawShelter = trim((string)($app['shelter_location'] ?? ($listing['location'] ?? ($catalog['location'] ?? 'Quezon City Shelter'))));
    $shelterFacility = db_normalize_ph_location($rawShelter);

    $candidatePhoto = trim((string)($catalog['img'] ?? ($listing['photo'] ?? ($app['pet_photo'] ?? ''))));
    if ($candidatePhoto === '') {
        $candidatePhoto = (string)($app['pet_photo'] ?? '');
    }
    $photo = adoptly_tracker_normalize_asset($candidatePhoto, $petName, $breed, $type);

    $stage = (int)($mappedMilestone['stage'] ?? 1);
    $decision = (string)($mappedMilestone['decision'] ?? 'pending');
    $rawStatus = strtolower(trim((string)($app['status'] ?? '')));
    $isFinalized = in_array($rawStatus, ['finalized', 'adopted', 'completed'], true);
    $photoBadge = 'Available for Meet & Greet';
    $photoBadgeDot = 'bg-emerald-400';
    if ($decision === 'approved' && $isFinalized) {
        $photoBadge = 'Adoption Finalized';
        $photoBadgeDot = 'bg-emerald-400';
    } elseif ($decision === 'approved') {
        $photoBadge = 'Approved • Ready for Adoption';
        $photoBadgeDot = 'bg-emerald-400';
    } elseif ($decision === 'rejected') {
        $photoBadge = 'Application Closed';
        $photoBadgeDot = 'bg-red-400';
    } elseif ($stage >= 3) {
        $photoBadge = 'Final Handover Stage';
        $photoBadgeDot = 'bg-emerald-400';
    } elseif ($stage === 2) {
        $photoBadge = 'Meet & Greet Unlocked';
        $photoBadgeDot = 'bg-amber-400';
    }

    $medicalChecks = [];
    if ($listing) {
        $spayedText = trim((string)($listing['spayed'] ?? 'Yes'));
        $vaxText = trim((string)($listing['vaccinated'] ?? 'Up to date'));
        $chipText = trim((string)($listing['microchipped'] ?? 'Yes'));
        $healthText = trim((string)($listing['health_status'] ?? 'Shelter Vet Cleared'));
        $medicalChecks[] = (stripos($type, 'cat') !== false || stripos($type, 'dog') !== false ? 'Spayed / Neutered (Kapon): ' : 'Reproductive Alteration: ') . $spayedText;
        $medicalChecks[] = 'Vaccination Status: ' . $vaxText;
        $medicalChecks[] = 'Microchip ID: ' . $chipText;
        $medicalChecks[] = 'Intake Screening: ' . $healthText;
    } else {
        $medicalChecks = [
            'Spayed / Neutered (Kapon Clearance Verified)',
            'Core Vaccines & Anti-Rabies Up to Date',
            'Microchip Registered (RFID Scan Confirmed)',
            'Preventative Tick, Flea & Deworming Care',
            '30-Day Philippine Shelter Health Guarantee',
        ];
    }

    return [
        'name' => $petName,
        'type' => $type,
        'breed' => $breed,
        'age' => $age,
        'gender' => $gender,
        'age_sex' => trim($age . ' • ' . $gender, ' •'),
        'pet_code' => $petCode,
        'fee' => $fee,
        'shelter' => $shelterFacility,
        'photo' => $photo,
        'badge_text' => $photoBadge,
        'badge_dot' => $photoBadgeDot,
        'medical_checks' => $medicalChecks,
    ];
}

/**
 * Format dynamic questionnaire answers from form_data + application columns + user profile.
 */
function adoptly_tracker_format_questionnaire(array $app, array $profileData): array
{
    $form = [];
    if (!empty($app['form_data'])) {
        $decoded = json_decode((string)$app['form_data'], true);
        if (is_array($decoded)) {
            $form = $decoded;
        }
    }

    $adoptProfile = is_array($profileData['adoption_information'] ?? null) ? $profileData['adoption_information'] : [];
    $houseProfile = is_array($profileData['household_information'] ?? null) ? $profileData['household_information'] : [];

    $applicantName = trim((string)($form['full_name'] ?? ($app['applicant_name'] ?? ($profileData['full_name'] ?? 'Adopter'))));
    $applicantEmail = trim((string)($form['email'] ?? ($app['email'] ?? ($app['user_email'] ?? ''))));
    $primaryApplicant = $applicantEmail !== '' ? ($applicantName . ' (' . $applicantEmail . ')') : $applicantName;

    $countMap = [
        '1' => '1 Occupant (Solo Adopter)',
        '2' => '2 Occupants',
        '3' => '3 Occupants',
        '4' => '4 Occupants',
        '5+' => '5+ Occupants',
        '2-3' => '2–3 Occupants',
        '4-5' => '4–5 Occupants',
        '6+' => '6+ Occupants',
    ];
    $houseAdults = (int)($houseProfile['adults'] ?? 0);
    $houseChildren = (int)($houseProfile['children'] ?? 0);
    $houseSeniors = (int)($houseProfile['seniors'] ?? 0);
    $houseTotal = $houseAdults + $houseChildren + $houseSeniors;
    $houseBreakdownParts = [];
    if ($houseAdults > 0) {
        $houseBreakdownParts[] = $houseAdults . ' ' . ($houseAdults === 1 ? 'adult' : 'adults');
    }
    if ($houseChildren > 0) {
        $houseBreakdownParts[] = $houseChildren . ' ' . ($houseChildren === 1 ? 'child' : 'children');
    }
    if ($houseSeniors > 0) {
        $houseBreakdownParts[] = $houseSeniors . ' ' . ($houseSeniors === 1 ? 'senior' : 'seniors');
    }
    $houseTotalLabel = $houseTotal > 0
        ? ($houseTotal . ($houseTotal === 1 ? ' Occupant' : ' Occupants') . (!empty($houseBreakdownParts) ? ' (' . implode(', ', $houseBreakdownParts) . ')' : ''))
        : '';

    $rawCount = trim((string)($form['household_count'] ?? ($form['household_members'] ?? ($adoptProfile['occupants_count'] ?? ''))));
    if ($rawCount !== '') {
        $countLabel = $countMap[$rawCount] ?? $rawCount;
        if ($houseTotal > 0 && !empty($houseBreakdownParts)) {
            $countLabel .= ' (' . implode(', ', $houseBreakdownParts) . ')';
        }
    } elseif ($houseTotalLabel !== '') {
        $countLabel = $houseTotalLabel;
    } else {
        $legacyCount = trim((string)($houseProfile['residents'] ?? ''));
        $countLabel = $countMap[$legacyCount] ?? $legacyCount;
    }

    $peopleDesc = trim((string)($form['household_people'] ?? ($adoptProfile['occupants_details'] ?? ($houseProfile['household_details'] ?? ($app['household_info'] ?? '')))));
    $childrenAges = trim((string)($houseProfile['children_ages'] ?? ''));
    if ($peopleDesc === '' && $childrenAges !== '') {
        $peopleDesc = 'Children ages: ' . $childrenAges;
    }
    if ($countLabel !== '' && $peopleDesc !== '' && strcasecmp($countLabel, $peopleDesc) !== 0 && $peopleDesc !== $applicantName && $peopleDesc !== $applicantEmail) {
        $householdComp = $countLabel . ' — ' . $peopleDesc;
    } elseif ($countLabel !== '') {
        $householdComp = $countLabel;
    } elseif ($peopleDesc !== '' && $peopleDesc !== $applicantEmail) {
        $householdComp = $peopleDesc;
    } else {
        $householdComp = 'Verified Household Profile (' . ($app['phone'] ?: 'Philippine Resident') . ')';
    }

    $resTypeMap = [
        'house' => 'Single-Family House',
        'single_family' => 'Single-Family House',
        'condo' => 'Condominium / Apartment',
        'apartment' => 'Apartment / Condominium',
        'townhouse' => 'Townhouse / Duplex',
        'subdivision' => 'Subdivision Residence',
        'compound' => 'Family Compound',
        'rural' => 'Rural / Farm Property',
        'mobile' => 'Mobile / Modular Home',
        'other' => 'Other Residence',
    ];
    $tenancyMap = [
        'own' => 'Owned',
        'owned' => 'Owned',
        'rent' => 'Rented / Leased',
        'rented' => 'Rented / Leased',
        'family' => 'Family-Owned Residence',
        'military' => 'Military Housing',
        'other' => 'Other Tenancy',
    ];
    $rawResType = strtolower(trim((string)($form['residence_type'] ?? ($houseProfile['residence_type'] ?? ($houseProfile['housing_type'] ?? '')))));
    $rawTenancy = strtolower(trim((string)($form['residence'] ?? ($houseProfile['residence_ownership'] ?? ($houseProfile['ownership'] ?? '')))));
    $resParts = [];
    if ($rawResType !== '') {
        $resParts[] = $resTypeMap[$rawResType] ?? ucfirst(str_replace('_', ' ', $rawResType));
    }
    if ($rawTenancy !== '') {
        $resParts[] = '(' . ($tenancyMap[$rawTenancy] ?? ucfirst(str_replace('_', ' ', $rawTenancy))) . ')';
    }
    $outdoor = !empty($form['outdoor_space']) ? $form['outdoor_space'] : ($houseProfile['property_features'] ?? []);
    if (is_array($outdoor) && !empty($outdoor)) {
        $outdoorText = implode(', ', array_map(static fn($v) => ucfirst(str_replace('_', ' ', (string)$v)), $outdoor));
        $resParts[] = '• ' . $outdoorText;
    }
    $residenceSummary = trim(implode(' ', $resParts));
    if ($residenceSummary === '') {
        $loc = trim((string)($form['address'] ?? ($app['location'] ?? '')));
        $residenceSummary = $loc !== '' ? db_normalize_ph_location($loc) : 'Quezon City, Metro Manila (Verified Residence)';
    }

    $expMap = [
        'first' => 'First-time adopter (eager & committed)',
        'first_time' => 'First-time primary adopter',
        'family_pets' => 'Grew up with family pets',
        'experienced' => 'Experienced pet guardian',
        'lifelong' => 'Yes, lifelong companion pet owner',
        'none' => 'First-time pet caregiver',
    ];
    $rawCare = strtolower(trim((string)($form['care_experience'] ?? ($app['care_experience'] ?? ($adoptProfile['experience_level'] ?? ($adoptProfile['experience'] ?? ''))))));
    $rawPrior = strtolower(trim((string)($form['prior_experience'] ?? '')));
    $expText = $expMap[$rawCare] ?? ($expMap[$rawPrior] ?? ($rawCare !== '' ? ucfirst(str_replace('_', ' ', $rawCare)) : ($app['care_experience'] ?: 'Evaluated during screening')));
    $currentAnimals = $form['current_animals'] ?? [];
    if (is_array($currentAnimals) && !empty($currentAnimals) && !in_array('none', $currentAnimals, true)) {
        $expText .= ' • Current pets: ' . implode(', ', array_map('ucfirst', $currentAnimals));
    } else {
        $petCountParts = [];
        if ((int)($houseProfile['dogs'] ?? 0) > 0) {
            $dCnt = (int)$houseProfile['dogs'];
            $petCountParts[] = $dCnt . ' ' . ($dCnt === 1 ? 'dog' : 'dogs');
        }
        if ((int)($houseProfile['cats'] ?? 0) > 0) {
            $cCnt = (int)$houseProfile['cats'];
            $petCountParts[] = $cCnt . ' ' . ($cCnt === 1 ? 'cat' : 'cats');
        }
        if (!empty($houseProfile['additional_pets']) && is_array($houseProfile['additional_pets'])) {
            foreach ($houseProfile['additional_pets'] as $ap) {
                if (is_array($ap) && (int)($ap['count'] ?? 0) > 0) {
                    $petCountParts[] = (int)$ap['count'] . ' ' . strtolower((string)($ap['type'] ?? 'other'));
                }
            }
        }
        if (!empty($petCountParts)) {
            $expText .= ' • Current pets: ' . implode(', ', $petCountParts);
        }
    }

    $reason = trim((string)($form['reason'] ?? ($adoptProfile['adoption_reason'] ?? ($adoptProfile['motivation'] ?? ''))));
    if ($reason === '') {
        $noteFallback = trim((string)($app['notes'] ?? ''));
        $reason = $noteFallback !== ''
            ? $noteFallback
            : 'Looking to provide a safe, affectionate indoor home through verified Philippine shelter adoption.';
    }

    $submittedRaw = trim((string)($app['created_at'] ?? ''));
    $submittedFormatted = $submittedRaw !== '' && strtotime($submittedRaw) !== false
        ? date('M d, Y', strtotime($submittedRaw))
        : date('M d, Y');

    return [
        'primary_applicant' => $primaryApplicant,
        'household_composition' => $householdComp,
        'residence_tenancy' => $residenceSummary,
        'animal_experience' => $expText,
        'reason' => $reason,
        'submitted_date' => $submittedFormatted,
        'ref' => (string)($app['reference_id'] ?? '#AD-PENDING'),
        'doc_draft' => is_array($form['doc_draft'] ?? null) ? $form['doc_draft'] : [],
    ];
}

/**
 * Build live 4-slot document verification statuses & counts for an active application.
 */
function adoptly_tracker_build_documents(array $app, string $selfScript): array
{
    $catalog = adoptly_tracker_doc_catalog();
    $reviewedMap = db_get_application_reviewed_documents((int)($app['id'] ?? 0));
    $applicantName = trim((string)($app['applicant_name'] ?? 'Adopter'));
    $appRef = (string)($app['reference_id'] ?? '');

    $rows = [];
    $submittedCount = 0;
    $verifiedCount = 0;
    $rejectedCount = 0;
    $firstMissingKey = null;

    foreach ($catalog as $slotKey => $meta) {
        $files = db_get_application_uploaded_photos($app, $slotKey);
        $hasFile = !empty($files);
        $review = $reviewedMap[$slotKey] ?? [];
        $reviewStatus = strtolower(trim((string)($review['status'] ?? '')));

        if ($hasFile) {
            $submittedCount++;
        }

        if ($reviewStatus === 'rejected') {
            $state = 'rejected';
            $rejectedCount++;
            if ($firstMissingKey === null) {
                $firstMissingKey = $slotKey;
            }
        } elseif ($hasFile && $reviewStatus === 'verified') {
            $state = 'verified';
            $verifiedCount++;
        } elseif ($hasFile) {
            $state = 'submitted';
        } else {
            $state = $slotKey === 'home_proof' ? 'action_required' : 'missing';
            if ($firstMissingKey === null) {
                $firstMissingKey = $slotKey;
            }
        }

        $subtext = $meta['empty_desc'];
        if ($hasFile) {
            $firstFile = $files[0];
            $fName = (string)($firstFile['name'] ?? 'document');
            $upDate = !empty($firstFile['uploaded_at']) && strtotime((string)$firstFile['uploaded_at']) !== false
                ? date('M d, Y', strtotime((string)$firstFile['uploaded_at']))
                : 'On file';
            if ($slotKey === 'home_photos') {
                $cnt = count($files);
                $subtext = $cnt . ' living space photo' . ($cnt === 1 ? '' : 's') . ' uploaded • ' . ($reviewStatus === 'verified' ? 'Verified by shelter' : 'Pending shelter inspection');
            } elseif ($reviewStatus === 'verified') {
                $subtext = $fName . ' • ' . $applicantName . ' (Verified ' . $upDate . ')';
            } elseif ($reviewStatus === 'rejected') {
                $reasonNote = trim((string)($review['note'] ?? 'Please re-upload a clearer document.'));
                $subtext = 'Needs re-upload: ' . $reasonNote;
            } else {
                $subtext = $fName . ' uploaded (' . $upDate . ') • Pending verification';
            }
        } elseif ($reviewStatus === 'rejected' && !empty($review['note'])) {
            $subtext = 'Needs re-upload: ' . trim((string)$review['note']);
        }

        $previewItems = [];
        foreach ($files as $idx => $f) {
            $fNameItem = (string)($f['name'] ?? basename((string)($f['path'] ?? 'file')));
            $fMimeItem = (string)($f['mime'] ?? '');
            $fPathItem = (string)($f['path'] ?? '');
            $fIsPdf = !empty($f['is_pdf'])
                || strcasecmp($fMimeItem, 'application/pdf') === 0
                || str_ends_with(strtolower($fPathItem), '.pdf')
                || str_ends_with(strtolower($fNameItem), '.pdf');
            $previewItems[] = [
                'name' => $fNameItem,
                'mime' => $fMimeItem,
                'is_pdf' => $fIsPdf,
                'size' => (int)($f['size_bytes'] ?? (is_numeric($f['size'] ?? null) ? (int)$f['size'] : 0)),
                'uploaded_at' => (string)($f['uploaded_at'] ?? ''),
                'view_url' => $selfScript . '?action=view_document&app=' . rawurlencode($appRef) . '&doc=' . rawurlencode($slotKey) . '&idx=' . $idx,
            ];
        }

        $rows[$slotKey] = [
            'key' => $slotKey,
            'code' => $meta['code'],
            'title' => $meta['title'],
            'state' => $state,
            'has_file' => $hasFile,
            'file_count' => count($files),
            'review_status' => $reviewStatus,
            'subtext' => $subtext,
            'action_label' => $hasFile ? $meta['action_present'] : $meta['action_missing'],
            'files' => $previewItems,
        ];
    }

    $pendingCount = max(0, 4 - $submittedCount);
    if ($firstMissingKey === null) {
        $firstMissingKey = 'home_proof';
    }

    return [
        'rows' => $rows,
        'submitted_count' => $submittedCount,
        'verified_count' => $verifiedCount,
        'pending_count' => $pendingCount,
        'rejected_count' => $rejectedCount,
        'first_missing_key' => $firstMissingKey,
    ];
}

/**
 * Build real user notifications derived from application statuses and document reviews.
 */
function adoptly_tracker_build_notifications(array $userApps, array $profileData, string $selfScript): array
{
    $readAt = strtotime((string)($profileData['notification_read_at'] ?? '')) ?: 0;
    $items = [];

    foreach ($userApps as $app) {
        $ref = (string)($app['reference_id'] ?? '');
        $pet = (string)($app['pet_name'] ?? 'Pet');
        $mapped = db_map_application_to_user_milestone($app);
        $stage = (int)$mapped['stage'];
        $decision = (string)$mapped['decision'];
        $ts = strtotime((string)($app['updated_at'] ?? ($app['created_at'] ?? ''))) ?: time();
        $isUnread = $ts > $readAt;

        $rawStatus = strtolower(trim((string)($app['status'] ?? '')));
        $isFinalized = in_array($rawStatus, ['finalized', 'adopted', 'completed'], true);
        $isContractPending = ($rawStatus === 'contract_pending' && !db_is_contract_signed($app));

        if ($decision === 'approved') {
            $items[] = [
                'title' => $isFinalized
                    ? ($pet . ' (' . $ref . ') Adoption Finalized')
                    : ($isContractPending
                        ? ($pet . ' (' . $ref . ') Contract Ready to Sign')
                        : ($pet . ' (' . $ref . ') Ready for Adoption')),
                'body' => $isFinalized
                    ? ('Congratulations! Shelter administrators finalized your adoption for ' . $pet . '.')
                    : ($isContractPending
                        ? ('Meet & Greet passed! Step 3 is unlocked — review and sign your digital adoption contract for ' . $pet . '.')
                        : ('Congratulations! Your application for ' . $pet . ' is approved — sign your contract and settle the adoption fee.')),
                'time' => adoptly_tracker_time_ago($app),
                'tone' => 'emerald',
                'href' => 'Dashboard_successfulApplication.php?app=' . rawurlencode($ref) . ($isContractPending ? '#step-contract' : ''),
                'unread' => $isUnread,
            ];
        } elseif ($decision === 'rejected') {
            $rejData = function_exists('db_get_application_rejection_data')
                ? db_get_application_rejection_data($app)
                : [];
            $rejAuthor = trim((string)($rejData['admin_name'] ?? ''));
            $rejPos = trim((string)($rejData['admin_position'] ?? ''));
            $notifBody = ($rejAuthor !== '' && !empty($rejData['has_custom_note']))
                ? 'Personalized note from ' . $rejAuthor . ($rejPos !== '' ? ' (' . $rejPos . ')' : '') . ' is ready.'
                : 'A shelter review notice from our verified admin team is ready.';
            $items[] = [
                'title' => $pet . ' (' . $ref . ') Review Update',
                'body' => $notifBody,
                'time' => adoptly_tracker_time_ago($app),
                'tone' => 'red',
                'href' => 'Dashboard_Rejected.php?app=' . rawurlencode($ref),
                'unread' => $isUnread,
            ];
        } elseif ($stage >= 2) {
            $slot = trim((string)($app['interview_slot'] ?? 'Ready for Scheduling'));
            $items[] = [
                'title' => 'Meet & Greet Unlocked for ' . $pet,
                'body' => 'Session window (' . $slot . ') is open in your Meet & Greet console.',
                'time' => adoptly_tracker_time_ago($app),
                'tone' => 'amber',
                'href' => 'Dashboard_MeetAndGreet.php?app=' . rawurlencode($ref),
                'unread' => $isUnread,
            ];
        } else {
            $missingDocs = 0;
            foreach (['gov_id', 'home_proof', 'home_photos', 'vet_ref'] as $slotKey) {
                if (empty(db_get_application_uploaded_photos($app, $slotKey))) {
                    $missingDocs++;
                }
            }
            $items[] = [
                'title' => $missingDocs > 0 ? ($missingDocs . ' Verification Docs Needed — ' . $pet) : ('Application in Screening — ' . $pet),
                'body' => $missingDocs > 0
                    ? 'Upload missing verification files for ' . $ref . ' to keep shelter screening moving.'
                    : 'All 4 documents submitted for ' . $ref . '. Shelter team is reviewing.',
                'time' => adoptly_tracker_time_ago($app),
                'tone' => $missingDocs > 0 ? 'red' : 'blue',
                'href' => $selfScript . '?app=' . rawurlencode($ref),
                'unread' => $isUnread,
            ];
        }
    }

    $unreadCount = 0;
    foreach ($items as $it) {
        if (!empty($it['unread'])) {
            $unreadCount++;
        }
    }

    return [
        'items' => $items,
        'unread_count' => $unreadCount,
    ];
}

/**
 * Assemble complete view model for rendering Dashboard_userProfile or Dashboard_applicationReview.
 */
function adoptly_tracker_build_view_model(string $mode, string $loggedInUser, array $userApps): array
{
    $selfScript = adoptly_tracker_self_script($mode);
    $profileData = db_get_user_profile_data($loggedInUser);

    $requestedRef = trim((string)($_GET['app'] ?? ($_SESSION['selected_app_ref'] ?? ($_SESSION['current_app_ref'] ?? ''))));
    $activeApp = adoptly_tracker_find_owned_app($userApps, $requestedRef);
    if (!$activeApp && !empty($userApps)) {
        $activeApp = $userApps[0];
    }

    $backupApp = null;
    $extraApps = [];
    if ($activeApp) {
        $_SESSION['selected_app_ref'] = (string)$activeApp['reference_id'];
        $_SESSION['current_app_ref'] = (string)$activeApp['reference_id'];
        $_SESSION['target_pet'] = (string)$activeApp['pet_name'];
        $mappedActive = db_map_application_to_user_milestone($activeApp);
        $_SESSION['adoption_milestone_stage'] = (int)$mappedActive['stage'];
        $_SESSION['adoption_decision'] = (string)$mappedActive['decision'];
        $_SESSION['adoption_submitted'] = true;

        foreach ($userApps as $cand) {
            if ((int)$cand['id'] === (int)$activeApp['id']) {
                continue;
            }
            if ($backupApp === null) {
                $backupApp = $cand;
            } else {
                $extraApps[] = $cand;
            }
        }
    }

    $rawCatalog = browse_get_merged_pets_catalog([
        'include_drafts' => true,
        'resolve_paths' => true,
        'asset_prefix' => '',
    ]);
    $catalogByName = [];
    foreach ($rawCatalog as $item) {
        $k = strtolower(trim((string)($item['name'] ?? '')));
        if ($k !== '') {
            $catalogByName[$k] = $item;
        }
    }

    $navSteps = [
        ['label' => 'Personal Information', 'href' => 'Resume_profile.php', 'done' => adoption_flow_is_complete('profile'), 'icon' => 'person'],
        ['label' => 'Adoption Information', 'href' => 'php/Adoption_information.php', 'done' => adoption_flow_is_complete('adoption'), 'icon' => 'description'],
        ['label' => 'Household Information', 'href' => 'Household.php', 'done' => adoption_flow_is_complete('household'), 'icon' => 'home'],
        ['label' => 'Security', 'href' => 'Security.php', 'done' => adoption_flow_is_complete('security'), 'icon' => 'shield'],
        ['label' => 'Requirements & Eligibility', 'href' => 'php/requirements.php', 'done' => adoption_flow_is_complete('requirements'), 'icon' => 'fact_check'],
    ];

    $notifications = adoptly_tracker_build_notifications($userApps, $profileData, $selfScript);

    $flash = $_SESSION['dashboard_flash'] ?? null;
    unset($_SESSION['dashboard_flash']);

    if (!$activeApp) {
        return [
            'mode' => $mode,
            'self_script' => $selfScript,
            'has_app' => false,
            'nav_steps' => $navSteps,
            'notifications' => $notifications,
            'flash' => $flash,
            'all_apps' => $userApps,
            'withdrawn_apps' => db_get_user_applications($loggedInUser, true),
        ];
    }

    $mapped = db_map_application_to_user_milestone($activeApp);
    $stage = (int)$mapped['stage'];
    $decision = (string)$mapped['decision'];
    $rawStatus = strtolower(trim((string)($activeApp['status'] ?? '')));
    $isFinalized = in_array($rawStatus, ['finalized', 'adopted', 'completed'], true);
    $isClosed = ($decision === 'rejected') || $isFinalized;

    $hasUnresolvedActiveApp = false;
    foreach ($userApps as $uApp) {
        $uSt = strtolower(trim((string)($uApp['status'] ?? '')));
        if (!in_array($uSt, ['rejected', 'withdrawn', 'finalized', 'adopted', 'completed'], true)) {
            $hasUnresolvedActiveApp = true;
            break;
        }
    }

    $rejection = ($decision === 'rejected' && function_exists('db_get_application_rejection_data'))
        ? db_get_application_rejection_data($activeApp)
        : null;
    $docs = adoptly_tracker_build_documents($activeApp, $selfScript);
    $pet = adoptly_tracker_resolve_pet_profile($activeApp, $catalogByName, $mapped);
    $questionnaire = adoptly_tracker_format_questionnaire($activeApp, $profileData);

    // Stage-1 and overall completion percentage aligned with real doc submissions + milestone progress.
    $docPct = (int)round(($docs['submitted_count'] / 4) * 100);
    if ($decision === 'approved' && $isFinalized) {
        $overallPct = 100;
        $stage1Pct = 100;
        $targetFooterLeft = 'Adoption Finalized';
    } elseif ($decision === 'approved') {
        $overallPct = 90;
        $stage1Pct = 100;
        $targetFooterLeft = 'Ready for Adoption';
    } elseif ($decision === 'rejected') {
        $overallPct = 100;
        $stage1Pct = 100;
        $targetFooterLeft = 'Decision Concluded';
    } elseif ($stage >= 3) {
        $overallPct = 90;
        $stage1Pct = 100;
        $targetFooterLeft = 'Final Handover Review';
    } elseif ($stage === 2) {
        $overallPct = 65 + (int)round(($docs['submitted_count'] / 4) * 20);
        $stage1Pct = 100;
        $targetFooterLeft = 'Meet & Greet Unlocked';
    } else {
        $stage1Pct = max(25, (int)round(25 + ($docs['submitted_count'] / 4) * 75));
        $overallPct = $stage1Pct;
        $targetFooterLeft = $docs['submitted_count'] >= 4 ? 'Identity & Docs Submitted' : 'Identity & Form Submitted';
    }

    // Deadline display in Asia/Manila (PHT).
    $baseTs = strtotime((string)($activeApp['updated_at'] ?? ($activeApp['created_at'] ?? ''))) ?: time();
    $deadlinePht = date('M d, h:i A', $baseTs + 48 * 3600) . ' PHT';

    $firstMissingTitle = $docs['rows'][$docs['first_missing_key']]['title'] ?? 'Supporting Verification Document';
    $defaultDocKey = (string)($questionnaire['doc_draft']['doc_key'] ?? '');
    if ($defaultDocKey === '' || !isset($docs['rows'][$defaultDocKey])) {
        $defaultDocKey = (string)$docs['first_missing_key'];
    }

    // Format backup app metadata if present.
    $backupSummary = null;
    if ($backupApp) {
        $bMapped = db_map_application_to_user_milestone($backupApp);
        $bRawStatus = strtolower(trim((string)($backupApp['status'] ?? '')));
        $bIsFinalized = in_array($bRawStatus, ['finalized', 'adopted', 'completed'], true);
        $bCatalog = $catalogByName[strtolower(trim((string)$backupApp['pet_name']))] ?? [];
        $bListing = db_get_pet_listing((string)$backupApp['pet_name']);
        $bBreed = trim((string)($bListing['breed'] ?? ($bCatalog['breed'] ?? ($backupApp['pet_breed'] ?? 'Companion Breed'))));
        $bAge = trim((string)($bListing['age'] ?? ($bCatalog['age'] ?? 'Adult')));
        $bStageLabel = match (true) {
            $bMapped['decision'] === 'approved' && $bIsFinalized => 'Stage: Adoption Finalized',
            $bMapped['decision'] === 'approved' => 'Stage: Ready for Adoption',
            $bMapped['decision'] === 'rejected' => 'Stage: Closed',
            (int)$bMapped['stage'] >= 2 => 'Stage: Meet & Greet Ready',
            default => 'Stage: Preliminary Review',
        };
        $backupSummary = [
            'ref' => (string)$backupApp['reference_id'],
            'pet_name' => (string)$backupApp['pet_name'],
            'subtitle' => $bBreed . ' • ' . $bAge,
            'stage_label' => $bStageLabel,
            'switch_href' => $selfScript . '?app=' . rawurlencode((string)$backupApp['reference_id']),
        ];
    }

    $extraLinks = [];
    foreach ($extraApps as $ea) {
        $extraLinks[] = [
            'ref' => (string)$ea['reference_id'],
            'pet_name' => (string)$ea['pet_name'],
            'href' => $selfScript . '?app=' . rawurlencode((string)$ea['reference_id']),
        ];
    }

    return [
        'mode' => $mode,
        'self_script' => $selfScript,
        'has_app' => true,
        'nav_steps' => $navSteps,
        'notifications' => $notifications,
        'flash' => $flash,
        'app' => $activeApp,
        'app_ref' => (string)$activeApp['reference_id'],
        'stage' => $stage,
        'decision' => $decision,
        'is_finalized' => $isFinalized,
        'is_closed' => $isClosed,
        'has_unresolved_active_app' => $hasUnresolvedActiveApp,
        'stage_padded' => str_pad((string)$stage, 2, '0', STR_PAD_LEFT),
        'overall_pct' => $overallPct,
        'stage1_pct' => $stage1Pct,
        'doc_pct' => $docPct,
        'target_footer_left' => $targetFooterLeft,
        'deadline_pht' => $deadlinePht,
        'time_ago' => adoptly_tracker_time_ago($activeApp),
        'first_missing_title' => $firstMissingTitle,
        'default_doc_key' => $defaultDocKey,
        'docs' => $docs,
        'pet' => $pet,
        'questionnaire' => $questionnaire,
        'rejection' => $rejection,
        'backup' => $backupSummary,
        'extra_apps' => $extraLinks,
        'all_apps_count' => count($userApps),
    ];
}

/**
 * Render the complete Adopter Progress Tracker HTML page.
 */
function adoptly_render_user_dashboard(string $mode = 'dashboard'): void
{
    if (empty($_SESSION['loggedInUser']) && function_exists('db_try_auto_login_remembered_user')) {
        db_try_auto_login_remembered_user();
    }
    $loggedInUser = trim((string)($_SESSION['loggedInUser'] ?? ''));
    if ($loggedInUser === '') {
        $targetSelf = adoptly_tracker_self_script($mode);
        $qs = !empty($_SERVER['QUERY_STRING']) ? ('?' . $_SERVER['QUERY_STRING']) : '';
        $_SESSION['after_login_redirect'] = $targetSelf . $qs;
        $_SESSION['login_required_notice'] = 'Please log in or sign in to your Adoptly account to view your adoption dashboard.';
        header('Location: php/log_in.php?msg=login_required');
        exit;
    }

    db_enforce_active_user_session('php/log_in.php');
    db_restore_user_session($loggedInUser);
    $selfScript = adoptly_tracker_self_script($mode);
    $userApps = db_get_user_applications($loggedInUser, false);

    if (($_GET['action'] ?? '') === 'view_document') {
        adoptly_tracker_handle_document_stream($userApps);
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $requestedRef = trim((string)($_GET['app'] ?? ($_SESSION['selected_app_ref'] ?? '')));
        $fallbackApp = adoptly_tracker_find_owned_app($userApps, $requestedRef);
        adoptly_tracker_handle_post($loggedInUser, $userApps, $selfScript, $fallbackApp);
    }

    if ($mode === 'review' && empty($userApps)) {
        header('Location: Dashboard_userProfile.php');
        exit;
    }

    $vm = adoptly_tracker_build_view_model($mode, $loggedInUser, $userApps);
    adoptly_tracker_output_template($vm);
}

/**
 * Output the Tailwind/HTML template matching the Adoptly Progress Tracker mockup.
 */
function adoptly_tracker_output_template(array $vm): void
{
    $selfScript = (string)$vm['self_script'];
    $hasApp = !empty($vm['has_app']);
    $flash = $vm['flash'] ?? null;
    $notifications = $vm['notifications'];
    $unreadCount = (int)$notifications['unread_count'];
    $navSteps = $vm['nav_steps'];

    $pageTitle = $vm['mode'] === 'review'
        ? 'Application Review & Documents — Adoptly PH'
        : 'Adoption Progress Tracker — Adoptly PH';

    ?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= adoptly_h($pageTitle) ?></title>
  <link href="assets/vendor/fonts/fonts.css" rel="stylesheet">
  <link href="assets/vendor/fonts/material-symbols.css" rel="stylesheet">
  <script src="assets/vendor/tailwindcss.js"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            coral: {
              50: '#fff1f0',
              100: '#ffe0dd',
              500: '#dc4c3f',
              600: '#c53b2e',
            }
          },
          fontFamily: {
            sans: ['"Plus Jakarta Sans"', 'system-ui', 'sans-serif'],
            display: ['Poppins', '"Plus Jakarta Sans"', 'sans-serif'],
          }
        }
      }
    };
  </script>
  <style>
    body {
      font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
      background-color: #f8f9fb;
      color: #0f172a;
    }
    .material-symbols-outlined {
      font-variation-settings: 'FILL' 0, 'wght' 450, 'GRAD' 0, 'opsz' 20;
    }
  </style>
</head>
<body class="min-h-screen flex flex-col bg-[#f8f9fb] text-slate-900 antialiased">

  <div id="navbar-placeholder"></div>

  <main class="flex-1 w-full max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 pt-6 pb-16">
    <!-- Breadcrumb -->
    <nav aria-label="Breadcrumb" class="mb-5 flex flex-wrap items-center gap-2 text-xs text-slate-400 font-medium">
      <a href="Welcome_page.php" class="hover:text-[#dc4c3f] transition-colors">Home</a>
      <span>/</span>
      <a href="Dashboard_userProfile.php" class="hover:text-[#dc4c3f] transition-colors">Dashboard</a>
      <span>/</span>
      <span class="font-semibold text-slate-800"><?= $vm['mode'] === 'review' ? 'Application Review' : 'Adoption Progress Tracker' ?></span>
    </nav>

    <!-- Page Header Row -->
    <section class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6 mb-7">
      <div class="max-w-2xl">
        <div class="inline-flex items-center gap-2 rounded-full border border-red-200 bg-red-50/70 px-3 py-1 text-[10px] font-bold tracking-[0.08em] text-[#dc4c3f] uppercase">
          <span class="w-1.5 h-1.5 rounded-full bg-[#dc4c3f]"></span>
          <span>Adopter Profile Center • Application Status</span>
        </div>
        <h1 class="mt-2.5 font-display text-2xl sm:text-[32px] leading-tight font-extrabold tracking-tight text-slate-900">
          Adoption Progress Tracker
        </h1>
        <p class="mt-2 text-sm text-slate-500 leading-relaxed">
          Track real-time progress for your active adoption applications, review next milestones, and submit required verification documents to keep reviews moving smoothly.
        </p>
      </div>

      <!-- Active Target Pet Summary Card -->
      <aside class="w-full lg:w-[320px] shrink-0 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <?php if ($hasApp): ?>
          <?php
            $cardDecision = (string)($vm['decision'] ?? 'pending');
            $cardFinalized = !empty($vm['is_finalized']);
            $cardIsRejected = ($cardDecision === 'rejected');
            $cardIsApproved = ($cardDecision === 'approved');
          ?>
          <div class="flex items-center justify-between gap-2">
            <span class="text-[10px] font-bold tracking-[0.08em] text-slate-400 uppercase">Active Target Pet</span>
            <span class="rounded-full <?= $cardIsRejected ? 'bg-red-600' : ($cardIsApproved ? 'bg-emerald-600' : 'bg-slate-900') ?> px-2.5 py-0.5 text-[10px] font-bold text-white uppercase tracking-wider">
              <?= $cardIsRejected ? 'Closed' : ($cardFinalized ? 'Finalized' : ('Stage ' . adoptly_h($vm['stage_padded']))) ?>
            </span>
          </div>
          <div class="mt-2 flex items-baseline justify-between gap-3">
            <div class="text-sm font-extrabold text-slate-900 truncate">
              <?= adoptly_h($vm['pet']['name']) ?> (<?= adoptly_h($vm['app_ref']) ?>)
            </div>
            <?php if ($cardIsRejected): ?>
              <div class="text-xs font-bold text-red-600 shrink-0">Closed</div>
            <?php elseif ($cardFinalized): ?>
              <div class="text-xs font-bold text-emerald-600 shrink-0">100% Complete</div>
            <?php else: ?>
              <div class="text-xs font-bold <?= $cardIsApproved ? 'text-emerald-600' : 'text-[#dc4c3f]' ?> shrink-0">
                <?= (int)$vm['overall_pct'] ?>% Complete
              </div>
            <?php endif; ?>
          </div>
          <div class="mt-2.5 h-1.5 w-full rounded-full bg-slate-100 overflow-hidden">
            <div class="h-full rounded-full <?= $cardIsRejected ? 'bg-slate-400' : ($cardIsApproved ? 'bg-emerald-500' : 'bg-[#dc4c3f]') ?> transition-all duration-300" style="width: <?= (int)$vm['overall_pct'] ?>%;"></div>
          </div>
          <div class="mt-2.5 flex items-center justify-between gap-2 text-[11px]">
            <span class="font-medium text-slate-500 truncate"><?= adoptly_h($vm['target_footer_left']) ?></span>
            <?php if ($cardIsRejected): ?>
              <a href="Dashboard_Rejected.php?app=<?= rawurlencode($vm['app_ref']) ?>" class="font-bold text-[#dc4c3f] hover:underline shrink-0">
                View Notice →
              </a>
            <?php elseif ($cardFinalized): ?>
              <a href="Dashboard_successfulApplication.php?app=<?= rawurlencode($vm['app_ref']) ?>" class="font-bold text-emerald-600 hover:underline shrink-0">
                View Certificate →
              </a>
            <?php elseif ($cardIsApproved): ?>
              <a href="Dashboard_successfulApplication.php?app=<?= rawurlencode($vm['app_ref']) ?>" class="font-bold text-emerald-600 hover:underline shrink-0">
                Finalize Now →
              </a>
            <?php elseif ((int)$vm['docs']['pending_count'] > 0): ?>
              <span class="font-bold text-amber-600 shrink-0">
                <?= (int)$vm['docs']['pending_count'] ?> <?= (int)$vm['docs']['pending_count'] === 1 ? 'Doc Pending' : 'Docs Pending' ?>
              </span>
            <?php else: ?>
              <span class="font-bold text-emerald-600 shrink-0">All Docs Submitted</span>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="flex items-center justify-between gap-2">
            <span class="text-[10px] font-bold tracking-[0.08em] text-slate-400 uppercase">Active Target Pet</span>
            <span class="rounded-full bg-slate-200 px-2.5 py-0.5 text-[10px] font-bold text-slate-700 uppercase tracking-wider">Stage 00</span>
          </div>
          <div class="mt-2 flex items-baseline justify-between gap-3">
            <div class="text-sm font-bold text-slate-800">No Active Application</div>
            <div class="text-xs font-bold text-slate-400">0% Complete</div>
          </div>
          <div class="mt-2.5 h-1.5 w-full rounded-full bg-slate-100 overflow-hidden">
            <div class="h-full rounded-full bg-slate-300" style="width: 0%;"></div>
          </div>
          <div class="mt-2.5 flex items-center justify-between text-[11px]">
            <span class="text-slate-500">Ready to apply</span>
            <a href="Adoption_process_form.php" class="font-bold text-[#dc4c3f] hover:underline">Start Application →</a>
          </div>
        <?php endif; ?>
      </aside>
    </section>

    <?php if (is_array($flash) && !empty($flash['text'])): ?>
      <?php
      $flashStyles = match ($flash['type'] ?? 'info') {
          'success' => 'border-emerald-200 bg-emerald-50 text-emerald-900',
          'error' => 'border-red-200 bg-red-50 text-red-900',
          default => 'border-slate-200 bg-white text-slate-800',
      };
      ?>
      <div class="mb-5 flex items-center justify-between gap-3 rounded-xl border px-4 py-3 text-xs font-semibold shadow-sm <?= $flashStyles ?>" role="status">
        <span><?= adoptly_h($flash['text']) ?></span>
        <button type="button" onclick="this.parentElement.remove()" class="text-slate-400 hover:text-slate-700" aria-label="Dismiss message">✕</button>
      </div>
    <?php endif; ?>

    <!-- Main 2-Column Workspace Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

      <!-- Left Sidebar -->
      <aside class="lg:col-span-3 space-y-5">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <div class="px-3 pt-1 pb-2 text-[10px] font-bold tracking-[0.08em] text-slate-400 uppercase">
            Navigation Menu
          </div>

          <nav class="space-y-1" aria-label="Adopter profile navigation">
            <?php foreach ($navSteps as $step): ?>
              <a href="<?= adoptly_h($step['href']) ?>"
                 class="flex items-center justify-between rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">
                <span class="flex items-center gap-2.5 truncate">
                  <span class="material-symbols-outlined text-[18px] text-slate-400"><?= adoptly_h($step['icon']) ?></span>
                  <span class="truncate"><?= adoptly_h($step['label']) ?></span>
                </span>
                <?php if (!empty($step['done'])): ?>
                  <span class="text-emerald-600 text-xs font-bold shrink-0" title="Completed">✓</span>
                <?php endif; ?>
              </a>
            <?php endforeach; ?>
          </nav>

          <div class="my-3 border-t border-slate-100"></div>

          <div class="space-y-1">
            <a href="Dashboard_userProfile.php"
               class="flex items-center justify-between rounded-xl bg-[#dc4c3f] px-3.5 py-2.5 text-xs font-bold text-white shadow-sm shadow-red-500/20">
              <span class="flex items-center gap-2.5">
                <span class="material-symbols-outlined text-[18px]">grid_view</span>
                <span>Dashboard</span>
              </span>
              <span class="w-1.5 h-1.5 rounded-full bg-white"></span>
            </a>

            <button type="button" id="openNotificationsBtn"
                    class="w-full flex items-center justify-between rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors">
              <span class="flex items-center gap-2.5">
                <span class="material-symbols-outlined text-[18px] text-slate-400">notifications</span>
                <span>Notifications</span>
              </span>
              <?php if ($unreadCount > 0): ?>
                <span class="w-5 h-5 rounded-full bg-slate-900 text-white text-[10px] font-bold flex items-center justify-center">
                  <?= $unreadCount ?>
                </span>
              <?php else: ?>
                <span class="w-5 h-5 rounded-full bg-slate-100 text-slate-500 text-[10px] font-bold flex items-center justify-center">
                  <?= count($notifications['items']) ?>
                </span>
              <?php endif; ?>
            </button>

            <a href="php/sign_out.php"
               class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-600 hover:bg-red-50 hover:text-[#dc4c3f] transition-colors">
              <span class="material-symbols-outlined text-[18px] text-slate-400">logout</span>
              <span>Sign Out</span>
            </a>
          </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
          <div class="flex items-start gap-2.5">
            <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-red-200 bg-red-50 text-[11px] font-extrabold text-[#dc4c3f]">!</span>
            <div>
              <h2 class="text-xs font-bold text-slate-900">Why Shelters Ask This</h2>
              <p class="mt-1.5 text-[11px] text-slate-500 leading-relaxed">
                Shelters verify lease compliance and living spaces prior to meet-and-greets to prevent adoption returns and ensure safety compliance across certified Philippine rescue networks.
              </p>
            </div>
          </div>
        </div>
      </aside>

      <!-- Right Main Content -->
      <div class="lg:col-span-9 space-y-5">
        <?php if (!$hasApp): ?>
          <!-- Empty State (no active application yet) -->
          <section class="rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-red-50 text-[#dc4c3f]">
              <span class="material-symbols-outlined text-[24px]">pets</span>
            </div>
            <h2 class="mt-4 font-display text-xl font-bold text-slate-900">No Active Adoption Applications Yet</h2>
            <p class="mx-auto mt-2 max-w-lg text-sm text-slate-500 leading-relaxed">
              Submit an application for one of our rescue pets in Quezon City, Cebu, Davao, or Bulacan shelters to unlock real-time milestone tracking and document verification here.
            </p>
            <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
              <a href="Html/Browse_page.html"
                 class="rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-50 transition-colors">
                Browse Available Pets
              </a>
              <a href="Adoption_process_form.php"
                 class="rounded-xl bg-[#dc4c3f] hover:bg-[#c53b2e] px-5 py-2.5 text-xs font-bold text-white shadow-sm transition-colors">
                Start Adoption Application →
              </a>
            </div>
          </section>
        <?php else: ?>
          <?php
          $docs = $vm['docs'];
          $pet = $vm['pet'];
          $q = $vm['questionnaire'];
          $stage = (int)$vm['stage'];
          $decision = (string)$vm['decision'];
          $isFinalized = !empty($vm['is_finalized']);
          $isClosed = !empty($vm['is_closed']);
          $hasUnresolvedActiveApp = !empty($vm['has_unresolved_active_app']);
          $pendingDocs = (int)$docs['pending_count'];
          $rejectedDocs = (int)$docs['rejected_count'];
          ?>

          <!-- 1. Urgency / Stage Status Banner -->
          <?php if ($decision === 'approved'): ?>
            <section class="rounded-2xl border border-emerald-200 border-l-4 border-l-emerald-500 bg-emerald-50/50 p-4 sm:p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
              <div>
                <div class="flex flex-wrap items-center gap-2">
                  <span class="rounded-md bg-emerald-600 px-2 py-0.5 text-[10px] font-bold tracking-wider text-white uppercase">
                    <?= $isFinalized ? 'Adoption Finalized' : 'Ready for Adoption' ?>
                  </span>
                  <span class="text-xs font-semibold text-slate-600">Application <?= adoptly_h($vm['app_ref']) ?></span>
                </div>
                <p class="mt-2 text-base font-bold text-slate-900">
                  <?php if ($isFinalized): ?>
                    Congratulations! Your adoption for <?= adoptly_h($pet['name']) ?> is finalized.
                  <?php else: ?>
                    Congratulations! You're approved to adopt <?= adoptly_h($pet['name']) ?> — sign your contract &amp; settle the fee.
                  <?php endif; ?>
                </p>
                <p class="mt-1 text-xs text-slate-600 flex items-center gap-1.5">
                  <span class="material-symbols-outlined text-[15px] text-emerald-600">verified</span>
                  <span>
                    <?= $isFinalized
                        ? 'View your signed handover certificate, microchip registration, and pickup guide.'
                        : 'Complete your digital adoption contract and adoption fee settlement to schedule shelter pickup.' ?>
                  </span>
                </p>
              </div>
              <a href="Dashboard_successfulApplication.php?app=<?= rawurlencode($vm['app_ref']) ?>"
                 class="inline-flex items-center justify-center rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white shadow-sm whitespace-nowrap transition-colors">
                <?= $isFinalized ? 'View Final Certificate →' : 'Sign Contract &amp; Settle Fee →' ?>
              </a>
            </section>
          <?php elseif ($decision === 'rejected'):
            $rej = is_array($vm['rejection'] ?? null) ? $vm['rejection'] : [];
            $rejName = trim((string)($rej['admin_name'] ?? 'Marco Reyes')) ?: 'Marco Reyes';
            $rejPos = trim((string)($rej['admin_position'] ?? 'Adoption Coordinator')) ?: 'Adoption Coordinator';
            $rejHub = trim((string)($rej['admin_hub'] ?? 'Quezon City Shelter Hub'));
            $rejInitials = trim((string)($rej['admin_initials'] ?? 'MR')) ?: 'MR';
            $rejCat = trim((string)($rej['reason_category'] ?? 'Pet Compatibility'));
            $rejHeadline = trim((string)($rej['headline'] ?? ''));
            $rejNote = trim((string)($rej['note'] ?? ''));
          ?>
            <section class="rounded-2xl border border-red-200 border-l-4 border-l-[#dc4c3f] bg-red-50/40 p-4 sm:p-5 space-y-4">
              <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div>
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-md bg-[#dc4c3f] px-2 py-0.5 text-[10px] font-bold tracking-wider text-white uppercase">Decision Notice</span>
                    <span class="text-xs font-semibold text-slate-600">Application <?= adoptly_h($vm['app_ref']) ?></span>
                    <?php if ($rejCat !== ''): ?>
                      <span class="rounded-md bg-white border border-red-200 px-2 py-0.5 text-[10px] font-semibold text-[#dc4c3f]"><?= adoptly_h($rejCat) ?></span>
                    <?php endif; ?>
                  </div>
                  <p class="mt-2 text-base font-bold text-slate-900">
                    <?= $rejHeadline !== '' ? adoptly_h($rejHeadline) : 'Shelter committee review concluded for ' . adoptly_h($pet['name']) . '.' ?>
                  </p>
                </div>
                <a href="Dashboard_Rejected.php?app=<?= rawurlencode($vm['app_ref']) ?>"
                   class="inline-flex items-center justify-center rounded-xl bg-[#dc4c3f] hover:bg-[#c53b2e] px-4 py-2.5 text-xs font-bold text-white shadow-sm whitespace-nowrap transition-colors">
                  Open Full Decision Notice →
                </a>
              </div>

              <div class="rounded-xl bg-white border border-red-100 p-4 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-full bg-slate-900 text-white text-[11px] font-bold flex items-center justify-center shrink-0">
                      <?= adoptly_h($rejInitials) ?>
                    </div>
                    <div>
                      <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-xs font-bold text-slate-900"><?= adoptly_h($rejName) ?></span>
                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
                          <span class="material-symbols-outlined text-[12px]">verified</span>
                          Verified Admin
                        </span>
                      </div>
                      <p class="text-[11px] text-slate-500 font-medium">
                        <?= adoptly_h($rejPos) ?><?= $rejHub !== '' ? ' • ' . adoptly_h($rejHub) : '' ?>
                      </p>
                    </div>
                  </div>
                  <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Personalized Admin Note</span>
                </div>
                <blockquote class="border-l-2 border-[#dc4c3f] pl-3.5 py-0.5 text-xs text-slate-700 leading-relaxed italic">
                  “<?= nl2br(adoptly_h($rejNote)) ?>”
                </blockquote>
              </div>
            </section>
          <?php elseif ($pendingDocs > 0 || $rejectedDocs > 0): ?>
            <section class="rounded-2xl border border-red-200 border-l-4 border-l-[#dc4c3f] bg-red-50/40 p-4 sm:p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
              <div>
                <div class="flex flex-wrap items-center gap-2.5">
                  <span class="rounded-md bg-[#dc4c3f] px-2 py-0.5 text-[10px] font-bold tracking-wider text-white uppercase">
                    <?= $rejectedDocs > 0 ? 'Action Required • Re-Upload Document' : 'Action Required • Missing Documents' ?>
                  </span>
                  <span class="text-xs font-semibold text-slate-500">Priority: Queue #1</span>
                </div>
                <p class="mt-2 text-base font-bold text-slate-900">
                  Upload your <?= adoptly_h($vm['first_missing_title']) ?> to proceed with <?= adoptly_h($pet['name']) ?>'s application review.
                </p>
                <p class="mt-1.5 flex items-center gap-1.5 text-xs text-slate-500">
                  <span class="material-symbols-outlined text-[15px] text-[#dc4c3f]">schedule</span>
                  <span>Shelter review pauses in <strong class="font-semibold text-slate-700">48 hours</strong> if documents remain pending. Current slot expires <?= adoptly_h($vm['deadline_pht']) ?>.</span>
                </p>
              </div>
              <button type="button" id="resolveUploadBtn"
                      data-target-doc="<?= adoptly_h($docs['first_missing_key']) ?>"
                      class="inline-flex items-center justify-center rounded-xl bg-[#dc4c3f] hover:bg-[#c53b2e] px-4 py-2.5 text-xs font-bold text-white shadow-sm whitespace-nowrap transition-colors shrink-0">
                Resolve &amp; Upload Now ↓
              </button>
            </section>
          <?php else: ?>
            <section class="rounded-2xl border border-emerald-200 border-l-4 border-l-emerald-500 bg-emerald-50/40 p-4 sm:p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
              <div>
                <div class="flex flex-wrap items-center gap-2">
                  <span class="rounded-md bg-emerald-600 px-2 py-0.5 text-[10px] font-bold tracking-wider text-white uppercase">
                    Documents Complete • 4 of 4 Submitted
                  </span>
                  <span class="text-xs font-semibold text-slate-500">Priority: Active Queue</span>
                </div>
                <p class="mt-2 text-base font-bold text-slate-900">
                  All required documents for <?= adoptly_h($pet['name']) ?> are submitted and queued for shelter processing.
                </p>
                <p class="mt-1 text-xs text-slate-600">
                  <?= $stage >= 2 ? 'Your Meet & Greet console is unlocked and ready for coordination.' : 'Shelter coordinators will unlock your Meet & Greet schedule upon verification.' ?>
                </p>
              </div>
              <?php if ($stage >= 2): ?>
                <a href="Dashboard_MeetAndGreet.php?app=<?= rawurlencode($vm['app_ref']) ?>"
                   class="inline-flex items-center justify-center rounded-xl bg-slate-900 hover:bg-slate-800 px-4 py-2.5 text-xs font-bold text-white shadow-sm whitespace-nowrap transition-colors shrink-0">
                  Open Meet &amp; Greet →
                </a>
              <?php else: ?>
                <a href="#document-verification-center"
                   class="inline-flex items-center justify-center rounded-xl bg-slate-900 hover:bg-slate-800 px-4 py-2.5 text-xs font-bold text-white shadow-sm whitespace-nowrap transition-colors shrink-0">
                  Review Uploaded Files ↓
                </a>
              <?php endif; ?>
            </section>
          <?php endif; ?>

          <!-- 2. Active & Backup Application Selector Cards -->
          <section class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <!-- Active Application Card -->
            <div class="rounded-2xl border-2 <?= $decision === 'approved' ? 'border-emerald-500' : ($decision === 'rejected' ? 'border-slate-300' : 'border-[#dc4c3f]') ?> bg-white p-4 shadow-sm flex flex-col justify-between">
              <div>
                <div class="flex items-center justify-between gap-2">
                  <span class="inline-flex items-center gap-1.5 rounded-md <?= $decision === 'approved' ? 'bg-emerald-50 text-emerald-700' : ($decision === 'rejected' ? 'bg-slate-100 text-slate-600' : 'bg-red-50 text-[#dc4c3f]') ?> px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider">
                    <span class="w-1.5 h-1.5 rounded-full <?= $decision === 'approved' ? 'bg-emerald-500' : ($decision === 'rejected' ? 'bg-slate-400' : 'bg-[#dc4c3f]') ?>"></span>
                    <span><?= $isClosed ? 'Closed' : 'Active' ?> • <?= adoptly_h((string)($vm['app']['status_label'] ?: 'In Review')) ?></span>
                  </span>
                  <span class="text-[11px] font-bold text-slate-400">STAGE <?= adoptly_h($vm['stage_padded']) ?> / 03</span>
                </div>
                <h2 class="mt-2.5 font-display text-base font-extrabold text-slate-900">
                  <?= adoptly_h($pet['name']) ?> <?= adoptly_h($vm['app_ref']) ?>
                </h2>
                <p class="mt-0.5 text-xs text-slate-500">
                  <?= adoptly_h($pet['breed']) ?> • <?= adoptly_h($pet['age_sex']) ?>
                </p>
              </div>
              <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                <?php if ($decision === 'rejected'): ?>
                  <span class="font-bold text-red-600">• Decision Concluded</span>
                <?php elseif ($decision === 'approved' && $isFinalized): ?>
                  <span class="font-bold text-emerald-600">• Adoption Finalized</span>
                <?php elseif ($decision === 'approved'): ?>
                  <span class="font-bold text-emerald-600">• Approved — Ready for Handover</span>
                <?php elseif ($pendingDocs > 0): ?>
                  <span class="font-bold text-[#dc4c3f]">
                    • Action Required (<?= $pendingDocs ?> <?= $pendingDocs === 1 ? 'Doc' : 'Docs' ?>)
                  </span>
                <?php else: ?>
                  <span class="font-bold text-emerald-600">• Documents Verified / Submitted</span>
                <?php endif; ?>
                <span class="text-slate-400">Updated <?= adoptly_h($vm['time_ago']) ?></span>
              </div>
            </div>

            <!-- Secondary Application / 1-Active-App Policy Card -->
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm flex flex-col justify-between">
              <?php if (!empty($vm['backup'])): ?>
                <?php $b = $vm['backup']; ?>
                <div>
                  <div class="flex items-center justify-between gap-2">
                    <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                      Previous / Secondary Record
                    </span>
                    <a href="<?= adoptly_h($b['switch_href']) ?>"
                       class="text-xs font-bold text-slate-600 hover:text-[#dc4c3f] transition-colors">
                      Switch View →
                    </a>
                  </div>
                  <h2 class="mt-2.5 font-display text-base font-extrabold text-slate-900">
                    <?= adoptly_h($b['pet_name']) ?> <?= adoptly_h($b['ref']) ?>
                  </h2>
                  <p class="mt-0.5 text-xs text-slate-500"><?= adoptly_h($b['subtitle']) ?></p>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-400">
                  <span><?= adoptly_h($b['stage_label']) ?></span>
                  <span>Viewable Anytime</span>
                </div>
              <?php elseif ($hasUnresolvedActiveApp): ?>
                <div>
                  <div class="flex items-center justify-between gap-2">
                    <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-slate-600">
                      Application Policy
                    </span>
                    <a href="Html/Browse_page.html"
                       class="text-xs font-bold text-slate-600 hover:text-[#dc4c3f] transition-colors">
                      Browse Pets →
                    </a>
                  </div>
                  <h2 class="mt-2.5 font-display text-base font-bold text-slate-800">
                    Active Application in Progress
                  </h2>
                  <p class="mt-0.5 text-xs text-slate-500">
                    Adoptly processes 1 active application at a time so shelter counselors can prioritize your review. You can apply for a new pet once your current application is finalized, closed, or withdrawn.
                  </p>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-400">
                  <span class="font-semibold text-slate-600">1 active application at a time</span>
                  <span>Single-Queue Rule</span>
                </div>
              <?php else: ?>
                <div>
                  <div class="flex items-center justify-between gap-2">
                    <span class="rounded-md bg-emerald-50 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-emerald-700">
                      Eligible to Apply
                    </span>
                    <a href="Html/Browse_page.html"
                       class="text-xs font-bold text-slate-600 hover:text-[#dc4c3f] transition-colors">
                      Browse Pets →
                    </a>
                  </div>
                  <h2 class="mt-2.5 font-display text-base font-bold text-slate-800">
                    Ready for a New Companion?
                  </h2>
                  <p class="mt-0.5 text-xs text-slate-500">
                    All previous applications have concluded. Your verified adopter profile is ready to apply for another rescued pet.
                  </p>
                </div>
                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-400">
                  <span>Profile Verified</span>
                  <a href="Adoption_process_form.php" class="font-bold text-[#dc4c3f] hover:underline">Apply for a New Pet →</a>
                </div>
              <?php endif; ?>
            </div>
          </section>

          <?php if (!empty($vm['extra_apps'])): ?>
            <div class="flex flex-wrap items-center gap-2 px-1 text-[11px] text-slate-500">
              <span class="font-semibold text-slate-600">Other submitted applications:</span>
              <?php foreach ($vm['extra_apps'] as $ea): ?>
                <a href="<?= adoptly_h($ea['href']) ?>"
                   class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-white px-3 py-1 font-semibold text-slate-700 hover:border-[#dc4c3f] hover:text-[#dc4c3f] transition-colors">
                  <span><?= adoptly_h($ea['pet_name']) ?></span>
                  <span class="text-slate-400"><?= adoptly_h($ea['ref']) ?></span>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <!-- 3. Application Milestones Card -->
          <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-4 border-b border-slate-100">
              <div>
                <h2 class="font-display text-base font-bold text-slate-900">Application Milestones</h2>
                <p class="text-xs text-slate-500">Adoption Pipeline: Standard Canine, Feline &amp; Companion Screening Protocol</p>
              </div>
              <span class="inline-flex items-center self-start sm:self-auto rounded-lg bg-slate-100 px-3 py-1.5 text-[11px] font-mono font-semibold text-slate-600">
                Ref: <?= adoptly_h($vm['app_ref']) ?>
              </span>
            </div>

            <div class="mt-4 grid grid-cols-1 md:grid-cols-3 gap-3.5">
              <!-- Step 1 -->
              <?php $s1Complete = $stage >= 2 || $decision === 'approved' || $decision === 'rejected'; ?>
              <div class="rounded-xl p-4 flex flex-col justify-between <?= $s1Complete ? 'border border-emerald-200 bg-emerald-50/25' : 'border border-[#dc4c3f] bg-red-50/20' ?>">
                <div>
                  <div class="flex items-center justify-between gap-2">
                    <span class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-extrabold text-white <?= $s1Complete ? 'bg-emerald-500' : 'bg-[#dc4c3f]' ?>">
                      <?= $s1Complete ? '✓' : '1' ?>
                    </span>
                    <span class="text-[10px] font-bold uppercase tracking-wider <?= $s1Complete ? 'text-emerald-600' : 'text-[#dc4c3f]' ?>">
                      <?= $s1Complete ? 'Completed' : 'Current Stage' ?>
                    </span>
                  </div>
                  <h3 class="mt-3 text-xs font-extrabold tracking-wide text-slate-900 uppercase">Application Submitted</h3>
                  <p class="mt-1.5 text-[11px] text-slate-500 leading-relaxed">
                    Document collection, identity check, and shelter criteria assessment.
                  </p>
                </div>
                <div class="mt-4 pt-3 border-t <?= $s1Complete ? 'border-emerald-100' : 'border-red-100' ?>">
                  <div class="flex items-center justify-between text-[11px] font-semibold">
                    <span class="text-slate-600">Stage Progress</span>
                    <span class="<?= $s1Complete ? 'text-emerald-600' : 'text-[#dc4c3f]' ?>"><?= (int)$vm['stage1_pct'] ?>%</span>
                  </div>
                  <div class="mt-1.5 h-1.5 w-full rounded-full bg-slate-200/70 overflow-hidden">
                    <div class="h-full rounded-full <?= $s1Complete ? 'bg-emerald-500' : 'bg-[#dc4c3f]' ?>" style="width: <?= (int)$vm['stage1_pct'] ?>%;"></div>
                  </div>
                </div>
              </div>

              <!-- Step 2 -->
              <?php if ($decision === 'rejected'): ?>
                <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-4 flex flex-col justify-between">
                  <div>
                    <div class="flex items-center justify-between gap-2">
                      <span class="flex h-6 w-6 items-center justify-center rounded-full bg-slate-300 text-xs font-bold text-slate-600">—</span>
                      <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Concluded</span>
                    </div>
                    <h3 class="mt-3 text-xs font-extrabold tracking-wide text-slate-700 uppercase">Meet &amp; Greet Session</h3>
                    <p class="mt-1.5 text-[11px] text-slate-500 leading-relaxed">
                      In-person interaction at <?= adoptly_h($pet['shelter']) ?> or virtual consultation.
                    </p>
                  </div>
                  <div class="mt-4 pt-3 border-t border-slate-200/70 text-[11px] font-medium text-slate-500">
                    Closed following shelter decision
                  </div>
                </div>
              <?php elseif ($stage < 2): ?>
                <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50/60 p-4 flex flex-col justify-between">
                  <div>
                    <div class="flex items-center justify-between gap-2">
                      <span class="flex h-6 w-6 items-center justify-center rounded-full bg-slate-200 text-xs font-bold text-slate-500">2</span>
                      <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Locked</span>
                    </div>
                    <h3 class="mt-3 text-xs font-extrabold tracking-wide text-slate-700 uppercase">Meet &amp; Greet Session</h3>
                    <p class="mt-1.5 text-[11px] text-slate-500 leading-relaxed">
                      In-person interaction at <?= adoptly_h($pet['shelter']) ?> or virtual consultation.
                    </p>
                  </div>
                  <div class="mt-4 pt-3 border-t border-slate-200/70 text-[11px] font-medium text-slate-400">
                    Unlocks after Stage 1 approval
                  </div>
                </div>
              <?php else: ?>
                <?php $s2Complete = ($stage >= 3 || $decision === 'approved'); ?>
                <a href="Dashboard_MeetAndGreet.php?app=<?= rawurlencode($vm['app_ref']) ?><?= $s2Complete ? '&amp;view=history' : '' ?>"
                   class="group rounded-xl p-4 flex flex-col justify-between transition-colors <?= $s2Complete ? 'border border-emerald-200 bg-emerald-50/25 hover:border-emerald-300' : 'border border-[#dc4c3f] bg-red-50/20 hover:bg-red-50/40' ?>">
                  <div>
                    <div class="flex items-center justify-between gap-2">
                      <span class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-extrabold text-white <?= $s2Complete ? 'bg-emerald-500' : 'bg-[#dc4c3f]' ?>">
                        <?= $s2Complete ? '✓' : '2' ?>
                      </span>
                      <span class="text-[10px] font-bold uppercase tracking-wider <?= $s2Complete ? 'text-emerald-600' : 'text-[#dc4c3f]' ?>">
                        <?= $s2Complete ? 'Completed' : 'Current Stage' ?>
                      </span>
                    </div>
                    <h3 class="mt-3 text-xs font-extrabold tracking-wide text-slate-900 uppercase">Meet &amp; Greet Session</h3>
                    <p class="mt-1.5 text-[11px] text-slate-500 leading-relaxed">
                      In-person interaction at <?= adoptly_h($pet['shelter']) ?> or virtual consultation.
                    </p>
                  </div>
                  <div class="mt-4 pt-3 border-t <?= $s2Complete ? 'border-emerald-100' : 'border-red-100' ?> text-[11px] font-bold <?= $s2Complete ? 'text-emerald-700' : 'text-[#dc4c3f]' ?>">
                    Open Meet &amp; Greet Console →
                  </div>
                </a>
              <?php endif; ?>

              <!-- Step 3 -->
              <?php if ($decision === 'rejected'):
                $stepRej = is_array($vm['rejection'] ?? null) ? $vm['rejection'] : [];
                $stepRejName = trim((string)($stepRej['admin_name'] ?? 'Marco Reyes')) ?: 'Marco Reyes';
                $stepRejPos = trim((string)($stepRej['admin_position'] ?? 'Adoption Coordinator')) ?: 'Adoption Coordinator';
              ?>
                <a href="Dashboard_Rejected.php?app=<?= rawurlencode($vm['app_ref']) ?>"
                   class="rounded-xl border border-red-200 bg-red-50/30 p-4 flex flex-col justify-between hover:border-[#dc4c3f] transition-colors">
                  <div>
                    <div class="flex items-center justify-between gap-2">
                      <span class="flex h-6 w-6 items-center justify-center rounded-full bg-[#dc4c3f] text-xs font-bold text-white">!</span>
                      <span class="inline-flex items-center gap-0.5 text-[10px] font-bold uppercase tracking-wider text-emerald-700 bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 rounded">Verified Admin Note</span>
                    </div>
                    <h3 class="mt-3 text-xs font-extrabold tracking-wide text-slate-900 uppercase">Application Closed</h3>
                    <p class="mt-1 text-[11px] font-semibold text-slate-700">
                      <?= adoptly_h($stepRejName) ?> <span class="text-slate-400 font-normal">• <?= adoptly_h($stepRejPos) ?></span>
                    </p>
                    <p class="mt-1 text-[11px] text-slate-500 leading-relaxed line-clamp-2">
                      <?= adoptly_h((string)($stepRej['note'] ?? "View the shelter's feedback note and matched alternative companions.")) ?>
                    </p>
                  </div>
                  <div class="mt-4 pt-3 border-t border-red-100 text-[11px] font-bold text-[#dc4c3f]">
                    View Decision Notice →
                  </div>
                </a>
              <?php elseif ($decision === 'approved'): ?>
                <a href="Dashboard_successfulApplication.php?app=<?= rawurlencode($vm['app_ref']) ?>"
                   class="rounded-xl p-4 flex flex-col justify-between transition-colors <?= $isFinalized ? 'border border-emerald-200 bg-emerald-50/25 hover:border-emerald-300' : 'border border-[#dc4c3f] bg-red-50/20 hover:bg-red-50/40' ?>">
                  <div>
                    <div class="flex items-center justify-between gap-2">
                      <span class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-extrabold text-white <?= $isFinalized ? 'bg-emerald-500' : 'bg-[#dc4c3f]' ?>">
                        <?= $isFinalized ? '✓' : '3' ?>
                      </span>
                      <span class="text-[10px] font-bold uppercase tracking-wider <?= $isFinalized ? 'text-emerald-600' : 'text-[#dc4c3f]' ?>">
                        <?= $isFinalized ? 'Finalized' : 'Approved • Action Needed' ?>
                      </span>
                    </div>
                    <h3 class="mt-3 text-xs font-extrabold tracking-wide text-slate-900 uppercase">
                      <?= $isFinalized ? 'Adoption Finalized' : 'Ready for Adoption' ?>
                    </h3>
                    <p class="mt-1.5 text-[11px] text-slate-500 leading-relaxed">
                      <?= $isFinalized
                          ? 'Signed adoption contract, microchip record, and custody certificate archived.'
                          : 'Contract signing, adoption fee settlement, medical handover, and pickup.' ?>
                    </p>
                  </div>
                  <div class="mt-4 pt-3 border-t <?= $isFinalized ? 'border-emerald-100 text-emerald-700' : 'border-red-100 text-[#dc4c3f]' ?> text-[11px] font-bold">
                    <?= $isFinalized ? 'View Final Certificate →' : 'Sign Contract &amp; Settle Fee →' ?>
                  </div>
                </a>
              <?php else: ?>
                <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50/60 p-4 flex flex-col justify-between">
                  <div>
                    <div class="flex items-center justify-between gap-2">
                      <span class="flex h-6 w-6 items-center justify-center rounded-full bg-slate-200 text-xs font-bold text-slate-500">3</span>
                      <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Final Step</span>
                    </div>
                    <h3 class="mt-3 text-xs font-extrabold tracking-wide text-slate-700 uppercase">Ready for Adoption</h3>
                    <p class="mt-1.5 text-[11px] text-slate-500 leading-relaxed">
                      Contract signing, medical handover, microchip registration, and pickup.
                    </p>
                  </div>
                  <div class="mt-4 pt-3 border-t border-slate-200/70 text-[11px] font-medium text-slate-400">
                    Pending previous milestones
                  </div>
                </div>
              <?php endif; ?>
            </div>
          </section>

          <!-- 4. Lower 2-Column Split Inside Main Area -->
          <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">

            <!-- Left Stack: Document Verification Center + Upload Form -->
            <div class="xl:col-span-7 space-y-5">

              <!-- Document Verification Center -->
              <section id="document-verification-center" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <h2 class="text-xs font-extrabold tracking-wider uppercase text-slate-900">Document Verification Center</h2>
                    <p class="mt-0.5 text-[11px] text-slate-400">Adopter identity and housing clearance records</p>
                  </div>
                  <span class="rounded-full px-3 py-1 text-[11px] font-bold <?= (int)$docs['submitted_count'] >= 4 ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-700' ?>">
                    <?= (int)$docs['submitted_count'] ?> of 4 Submitted
                  </span>
                </div>

                <div class="mt-4 space-y-3">
                  <?php foreach ($docs['rows'] as $row): ?>
                    <?php
                    $isUrgentRow = !$isClosed && ($row['state'] === 'action_required' || $row['state'] === 'rejected');
                    $rowBoxClass = $isUrgentRow
                        ? 'border-2 border-[#dc4c3f] bg-red-50/25'
                        : 'border border-slate-200 bg-white';
                    ?>
                    <div class="rounded-xl p-3.5 transition-colors <?= $rowBoxClass ?>">
                      <div class="flex items-start justify-between gap-3">
                        <div class="flex items-start gap-3 min-w-0">
                          <?php if ($row['state'] === 'verified'): ?>
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-emerald-50 text-emerald-600">
                              <span class="material-symbols-outlined text-[16px]">check</span>
                            </span>
                          <?php elseif ($row['state'] === 'submitted'): ?>
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-amber-50 text-amber-600">
                              <span class="material-symbols-outlined text-[16px]">schedule</span>
                            </span>
                          <?php elseif ($isUrgentRow): ?>
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-red-100 text-xs font-extrabold text-[#dc4c3f]">!</span>
                          <?php else: ?>
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-slate-100 text-slate-500">
                              <span class="material-symbols-outlined text-[16px]">upload_file</span>
                            </span>
                          <?php endif; ?>

                          <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                              <h3 class="text-xs font-bold text-slate-900"><?= adoptly_h($row['title']) ?></h3>
                              <?php if ($isUrgentRow): ?>
                                <span class="rounded bg-red-100 px-1.5 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-[#dc4c3f]">
                                  <?= $row['state'] === 'rejected' ? 'Re-Upload' : 'Required' ?>
                                </span>
                              <?php elseif ($row['state'] === 'verified'): ?>
                                <span class="rounded bg-emerald-50 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wider text-emerald-700">
                                  Verified
                                </span>
                              <?php endif; ?>
                            </div>
                            <p class="mt-1 text-[11px] text-slate-500 leading-relaxed break-words">
                              <?= adoptly_h($row['subtext']) ?>
                            </p>
                          </div>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                          <?php if (!empty($row['files'])): ?>
                            <button type="button"
                                    class="doc-preview-trigger text-xs font-semibold text-slate-600 hover:text-slate-900 underline underline-offset-2 whitespace-nowrap"
                                    data-doc-title="<?= adoptly_h($row['title']) ?>"
                                    data-doc-code="<?= adoptly_h($row['code']) ?>"
                                    data-files="<?= adoptly_h(json_encode($row['files'], JSON_UNESCAPED_SLASHES)) ?>">
                              <?= adoptly_h($row['action_label']) ?>
                            </button>
                            <?php if ($row['state'] === 'rejected' && !$isClosed): ?>
                              <button type="button"
                                      class="doc-select-upload-trigger text-xs font-bold text-[#dc4c3f] hover:underline whitespace-nowrap"
                                      data-doc-key="<?= adoptly_h($row['key']) ?>">
                                Re-Upload
                              </button>
                            <?php endif; ?>
                          <?php elseif ($isClosed): ?>
                            <span class="text-[11px] font-semibold text-slate-400 whitespace-nowrap">Archived</span>
                          <?php else: ?>
                            <button type="button"
                                    class="doc-select-upload-trigger text-xs font-bold <?= $isUrgentRow ? 'text-[#dc4c3f]' : 'text-slate-600 hover:text-[#dc4c3f]' ?> whitespace-nowrap"
                                    data-doc-key="<?= adoptly_h($row['key']) ?>">
                              <?= adoptly_h($row['action_label']) ?>
                            </button>
                          <?php endif; ?>
                        </div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </section>

              <!-- Upload Outstanding Document Card -->
              <section id="upload-doc-section" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <?php if ($isClosed): ?>
                  <div class="flex items-start gap-3">
                    <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500">
                      <span class="material-symbols-outlined text-[18px]">lock</span>
                    </span>
                    <div>
                      <h2 class="text-xs font-extrabold tracking-wider uppercase text-slate-900">Document Submissions Locked</h2>
                      <p class="mt-1 text-xs text-slate-500 leading-relaxed">
                        <?= $decision === 'rejected'
                            ? 'This application has concluded. Previously submitted files remain viewable above for your records.'
                            : 'This adoption has been finalized. Document uploads are permanently archived with your custody dossier.' ?>
                      </p>
                    </div>
                  </div>
                <?php else: ?>
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <h2 class="text-xs font-extrabold tracking-wider uppercase text-slate-900">Upload Outstanding Document</h2>
                    <p class="mt-0.5 text-[11px] text-slate-400">Attach verification file for immediate shelter staff processing</p>
                  </div>
                  <span id="uploadSlotBadge" class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-semibold text-slate-500">
                    <?= adoptly_h($docs['rows'][$vm['default_doc_key']]['code'] ?? 'DOC-02') ?>
                    <?= !empty($docs['rows'][$vm['default_doc_key']]['has_file']) ? 'Update' : 'Pending' ?>
                  </span>
                </div>

                <form method="POST" action="<?= adoptly_h($selfScript) ?>?app=<?= rawurlencode($vm['app_ref']) ?>" enctype="multipart/form-data" class="mt-4" id="documentUploadForm">
                  <input type="hidden" name="app_ref" value="<?= adoptly_h($vm['app_ref']) ?>">

                  <label for="docClassificationSelect" class="block text-[10px] font-bold tracking-[0.08em] text-slate-400 uppercase">
                    Document Classification
                  </label>
                  <select name="doc_key" id="docClassificationSelect"
                          class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-semibold text-slate-800 focus:border-[#dc4c3f] focus:ring-[#dc4c3f]">
                    <?php foreach ($docs['rows'] as $slotKey => $row): ?>
                      <option value="<?= adoptly_h($slotKey) ?>"
                              data-code="<?= adoptly_h($row['code']) ?>"
                              data-status="<?= !empty($row['has_file']) ? 'Update' : 'Pending' ?>"
                              <?= $vm['default_doc_key'] === $slotKey ? 'selected' : '' ?>>
                        <?= adoptly_h($row['title']) ?> (<?= adoptly_h($row['code']) ?>)
                      </option>
                    <?php endforeach; ?>
                  </select>

                  <!-- Interactive Drag & Drop Zone -->
                  <div id="docDropzone"
                       tabindex="0"
                       role="button"
                       aria-label="Browse or drop document file"
                       class="mt-3.5 rounded-2xl border-2 border-dashed border-slate-300 bg-slate-50/70 px-4 py-7 text-center cursor-pointer hover:border-[#dc4c3f] hover:bg-red-50/20 transition-colors">
                    <input type="file" name="document_file" id="docFileInput" accept=".pdf,.jpg,.jpeg,.png,.webp" class="sr-only">
                    <div class="mx-auto flex h-10 w-10 items-center justify-center rounded-full bg-white border border-slate-200 text-slate-500 shadow-sm">
                      <span class="material-symbols-outlined text-[20px]">cloud_upload</span>
                    </div>
                    <p class="mt-3 text-xs font-bold text-slate-800">Click to browse files or drag and drop here</p>
                    <p class="mt-1 text-[11px] text-slate-400">Accepted formats: PDF, JPG, PNG, WEBP (Max file size: 15 MB)</p>
                    <p class="mt-2 inline-flex items-center gap-1 text-[10px] font-semibold text-slate-400">
                      <span class="material-symbols-outlined text-[13px] text-amber-500">lock</span>
                      <span>256-bit SSL encrypted shelter storage</span>
                    </p>
                  </div>

                  <!-- Selected / Draft File Bar -->
                  <div id="selectedFileBar" class="mt-3 hidden items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs">
                    <div class="flex items-center gap-2.5 min-w-0">
                      <span class="material-symbols-outlined text-[18px] text-slate-500">description</span>
                      <span id="selectedFileName" class="font-semibold text-slate-800 truncate"></span>
                      <span id="selectedFileSize" class="text-[11px] text-slate-400 shrink-0"></span>
                    </div>
                    <button type="button" id="clearSelectedFileBtn" class="text-slate-400 hover:text-[#dc4c3f] font-bold px-1" title="Clear file">✕</button>
                  </div>

                  <?php if (!empty($q['doc_draft']['saved_at'])): ?>
                    <p class="mt-2 text-[11px] text-slate-400">
                      Draft saved for <strong class="text-slate-600"><?= adoptly_h($q['doc_draft']['classification'] ?: $q['doc_draft']['doc_key']) ?></strong>
                      on <?= adoptly_h(date('M d, h:i A', strtotime((string)$q['doc_draft']['saved_at']))) ?>.
                    </p>
                  <?php endif; ?>

                  <div class="mt-4 flex flex-wrap items-center justify-end gap-2.5">
                    <button type="submit" id="saveDocDraftBtn" name="form_action" value="save_doc_draft"
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 transition-colors">
                      Save Draft
                    </button>
                    <button type="submit" name="form_action" value="upload_document"
                            class="rounded-xl bg-[#dc4c3f] hover:bg-[#c53b2e] px-5 py-2.5 text-xs font-bold text-white shadow-sm transition-colors">
                      Upload Selected Document
                    </button>
                  </div>
                </form>
                <?php endif; ?>
              </section>

            </div>

            <!-- Right Stack: Pet Profile Summary + My Submitted Questionnaire + Withdraw -->
            <div class="xl:col-span-5 space-y-5">

              <!-- Pet Profile Summary Card -->
              <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between gap-2">
                  <h2 class="text-xs font-extrabold tracking-wider uppercase text-slate-900">Pet Profile Summary</h2>
                  <span class="font-mono text-[11px] font-semibold text-slate-400"><?= adoptly_h($pet['pet_code']) ?></span>
                </div>

                <div class="relative mt-3 overflow-hidden rounded-xl bg-slate-100 aspect-[4/3]">
                  <img src="<?= adoptly_h($pet['photo']) ?>"
                       alt="<?= adoptly_h($pet['name']) ?>"
                       class="h-full w-full object-cover"
                       onerror="this.onerror=null;this.src='photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg';">
                  <div class="absolute bottom-2.5 left-2.5 inline-flex items-center gap-1.5 rounded-full bg-slate-900/80 backdrop-blur-sm px-2.5 py-1 text-[11px] font-semibold text-white">
                    <span class="w-1.5 h-1.5 rounded-full <?= adoptly_h($pet['badge_dot']) ?>"></span>
                    <span><?= adoptly_h($pet['badge_text']) ?></span>
                  </div>
                </div>

                <div class="mt-4 grid grid-cols-2 gap-3.5">
                  <div>
                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Name</div>
                    <div class="mt-0.5 text-xs font-bold text-slate-900"><?= adoptly_h($pet['name']) ?></div>
                  </div>
                  <div>
                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Species / Breed</div>
                    <div class="mt-0.5 text-xs font-bold text-slate-900"><?= adoptly_h($pet['breed']) ?></div>
                  </div>
                  <div>
                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Age / Sex</div>
                    <div class="mt-0.5 text-xs font-bold text-slate-900"><?= adoptly_h($pet['age_sex']) ?></div>
                  </div>
                  <div>
                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Adoption Fee</div>
                    <div class="mt-0.5 text-xs font-bold text-slate-900"><?= adoptly_h($pet['fee']) ?></div>
                  </div>
                </div>

                <div class="mt-4 pt-3.5 border-t border-slate-100">
                  <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2.5">
                    Included Medical &amp; Intake Services
                  </div>
                  <ul class="space-y-1.5">
                    <?php foreach ($pet['medical_checks'] as $check): ?>
                      <li class="flex items-start gap-2 text-[11px] text-slate-600">
                        <span class="text-emerald-600 font-bold leading-4">✓</span>
                        <span><?= adoptly_h($check) ?></span>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                </div>

                <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2 text-xs">
                  <span class="text-slate-400 font-medium">Shelter Facility</span>
                  <span class="font-bold text-slate-800 text-right"><?= adoptly_h($pet['shelter']) ?></span>
                </div>
              </section>

              <!-- My Submitted Questionnaire Card -->
              <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between gap-2">
                  <h2 class="text-xs font-extrabold tracking-wider uppercase text-slate-900">My Submitted Questionnaire</h2>
                  <span class="text-[11px] font-medium text-slate-400">Locked / Read-Only</span>
                </div>

                <dl class="mt-4 space-y-3">
                  <div>
                    <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Primary Applicant</dt>
                    <dd class="mt-0.5 text-xs font-semibold text-slate-900 break-words"><?= adoptly_h($q['primary_applicant']) ?></dd>
                  </div>
                  <div>
                    <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Household Composition</dt>
                    <dd class="mt-0.5 text-xs font-semibold text-slate-900 break-words"><?= adoptly_h($q['household_composition']) ?></dd>
                  </div>
                  <div>
                    <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Residence &amp; Tenancy</dt>
                    <dd class="mt-0.5 text-xs font-semibold text-slate-900 break-words"><?= adoptly_h($q['residence_tenancy']) ?></dd>
                  </div>
                  <div>
                    <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Animal Experience</dt>
                    <dd class="mt-0.5 text-xs font-semibold text-slate-900 break-words"><?= adoptly_h($q['animal_experience']) ?></dd>
                  </div>
                  <div>
                    <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Reason for Adopting</dt>
                    <dd class="mt-1.5 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-[11px] italic text-slate-600 leading-relaxed break-words">
                      “<?= adoptly_h($q['reason']) ?>”
                    </dd>
                  </div>
                </dl>

                <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-400">
                  <span>Submitted: <?= adoptly_h($q['submitted_date']) ?></span>
                  <span class="font-mono">Ref: <?= adoptly_h($q['ref']) ?></span>
                </div>
              </section>

              <!-- Withdraw Application Card -->
              <?php if (!$isClosed): ?>
                <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <h2 class="text-xs font-bold text-slate-900">Need to change plans?</h2>
                    <p class="mt-0.5 text-[11px] text-slate-400">You may withdraw your request at any time.</p>
                  </div>
                  <button type="button" id="openWithdrawModalBtn"
                          class="rounded-xl border border-red-200 bg-red-50/40 hover:bg-[#dc4c3f] hover:text-white px-3.5 py-2 text-xs font-bold text-[#dc4c3f] transition-colors">
                    Withdraw Application <?= adoptly_h($vm['app_ref']) ?>
                  </button>
                </section>
              <?php else: ?>
                <section class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <h2 class="text-xs font-bold text-slate-900">
                      <?= $decision === 'rejected' ? 'Application Closed' : 'Adoption Record Archived' ?>
                    </h2>
                    <p class="mt-0.5 text-[11px] text-slate-500">
                      <?= $decision === 'rejected'
                          ? 'This application has concluded. Ready to meet another companion?'
                          : 'This custody record is permanently finalized and cannot be withdrawn.' ?>
                    </p>
                  </div>
                  <?php if ($decision === 'rejected' && !$hasUnresolvedActiveApp): ?>
                    <a href="Html/Browse_page.html"
                       class="rounded-xl bg-[#dc4c3f] hover:bg-[#c53b2e] px-3.5 py-2 text-xs font-bold text-white transition-colors">
                      Browse Available Pets →
                    </a>
                  <?php elseif ($isFinalized): ?>
                    <a href="Dashboard_successfulApplication.php?app=<?= rawurlencode($vm['app_ref']) ?>"
                       class="rounded-xl bg-emerald-600 hover:bg-emerald-700 px-3.5 py-2 text-xs font-bold text-white transition-colors">
                      View Certificate →
                    </a>
                  <?php endif; ?>
                </section>
              <?php endif; ?>

            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </main>

  <div id="footer-placeholder"></div>

  <!-- Document Preview Modal -->
  <div id="docPreviewModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4 backdrop-blur-sm" aria-hidden="true">
    <div class="w-full max-w-2xl rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden">
      <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-slate-100">
        <div>
          <span id="previewModalCode" class="text-[10px] font-bold uppercase tracking-wider text-[#dc4c3f]"></span>
          <h3 id="previewModalTitle" class="text-sm font-bold text-slate-900">Document Preview</h3>
        </div>
        <button type="button" data-close-modal="docPreviewModal" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700">✕</button>
      </div>
      <div id="previewModalBody" class="p-5 max-h-[75vh] overflow-y-auto space-y-4"></div>
    </div>
  </div>

  <!-- Notifications Modal -->
  <div id="notificationsModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4 backdrop-blur-sm" aria-hidden="true">
    <div class="w-full max-w-lg rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden">
      <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-slate-100">
        <div>
          <h3 class="text-sm font-bold text-slate-900">Shelter Notifications</h3>
          <p class="text-[11px] text-slate-400">Live updates across your Philippine shelter applications</p>
        </div>
        <button type="button" data-close-modal="notificationsModal" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700">✕</button>
      </div>
      <div class="p-5 max-h-[65vh] overflow-y-auto space-y-3">
        <?php if (empty($notifications['items'])): ?>
          <p class="text-xs text-slate-500 text-center py-6">No application notifications yet.</p>
        <?php else: ?>
          <?php foreach ($notifications['items'] as $n): ?>
            <a href="<?= adoptly_h($n['href']) ?>"
               class="block rounded-xl border <?= !empty($n['unread']) ? 'border-red-200 bg-red-50/30' : 'border-slate-200 bg-white' ?> p-3.5 hover:border-[#dc4c3f] transition-colors">
              <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-bold text-slate-900"><?= adoptly_h($n['title']) ?></span>
                <span class="text-[10px] font-medium text-slate-400 shrink-0"><?= adoptly_h($n['time']) ?></span>
              </div>
              <p class="mt-1 text-[11px] text-slate-600"><?= adoptly_h($n['body']) ?></p>
            </a>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
      <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50 flex items-center justify-end gap-2">
        <form method="POST" action="<?= adoptly_h($selfScript) ?><?= $hasApp ? '?app=' . rawurlencode($vm['app_ref']) : '' ?>">
          <input type="hidden" name="form_action" value="mark_notifications_read">
          <input type="hidden" name="app_ref" value="<?= adoptly_h($vm['app_ref'] ?? '') ?>">
          <button type="submit" class="rounded-xl bg-slate-900 hover:bg-slate-800 px-4 py-2 text-xs font-bold text-white transition-colors">
            Mark All Read
          </button>
        </form>
      </div>
    </div>
  </div>

  <?php if ($hasApp && empty($vm['is_closed'])): ?>
    <!-- Withdraw Confirmation Modal -->
    <div id="withdrawModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4 backdrop-blur-sm" aria-hidden="true">
      <div class="w-full max-w-md rounded-2xl bg-white shadow-2xl border border-slate-200 p-6">
        <div class="flex items-center gap-3">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-red-100 text-[#dc4c3f] font-extrabold">!</span>
          <div>
            <h3 class="text-sm font-extrabold text-slate-900">Withdraw Application <?= adoptly_h($vm['app_ref']) ?>?</h3>
            <p class="text-[11px] text-slate-500">Pet: <?= adoptly_h($vm['pet']['name']) ?> • <?= adoptly_h($vm['pet']['shelter']) ?></p>
          </div>
        </div>
        <p class="mt-4 text-xs text-slate-600 leading-relaxed">
          Withdrawing releases your reservation slot so another verified adopter can meet <?= adoptly_h($vm['pet']['name']) ?>. You can submit a new application anytime from Browse Pets.
        </p>
        <div class="mt-5 flex items-center justify-end gap-2.5">
          <button type="button" data-close-modal="withdrawModal"
                  class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50">
            Keep Application
          </button>
          <form method="POST" action="<?= adoptly_h($selfScript) ?>?app=<?= rawurlencode($vm['app_ref']) ?>">
            <input type="hidden" name="form_action" value="withdraw_application">
            <input type="hidden" name="app_ref" value="<?= adoptly_h($vm['app_ref']) ?>">
            <button type="submit"
                    class="rounded-xl bg-[#dc4c3f] hover:bg-[#c53b2e] px-4 py-2 text-xs font-bold text-white shadow-sm">
              Yes, Withdraw Application
            </button>
          </form>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <script src="Js/Components.js"></script>
  <script>
    (function () {
      function openModal(id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.classList.remove('hidden');
        el.classList.add('flex');
        el.setAttribute('aria-hidden', 'false');
      }
      function closeModal(id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.classList.add('hidden');
        el.classList.remove('flex');
        el.setAttribute('aria-hidden', 'true');
        if (id === 'notificationsModal' && window.location.hash === '#notifications' && history.replaceState) {
          history.replaceState(null, '', window.location.pathname + window.location.search);
        } else if (id === 'withdrawModal' && window.location.hash === '#withdraw' && history.replaceState) {
          history.replaceState(null, '', window.location.pathname + window.location.search);
        }
      }

      function handleDeepLinkHash() {
        if (window.location.hash === '#notifications') {
          openModal('notificationsModal');
        } else if (window.location.hash === '#withdraw' && document.getElementById('withdrawModal')) {
          openModal('withdrawModal');
        }
      }
      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', handleDeepLinkHash);
      } else {
        handleDeepLinkHash();
      }
      window.addEventListener('hashchange', handleDeepLinkHash);

      document.querySelectorAll('[data-close-modal]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          closeModal(btn.getAttribute('data-close-modal'));
        });
      });
      ['docPreviewModal', 'notificationsModal', 'withdrawModal'].forEach(function (id) {
        const modal = document.getElementById(id);
        if (!modal) return;
        modal.addEventListener('click', function (e) {
          if (e.target === modal) closeModal(id);
        });
      });

      const notifBtn = document.getElementById('openNotificationsBtn');
      if (notifBtn) {
        notifBtn.addEventListener('click', function () {
          openModal('notificationsModal');
        });
      }

      const withdrawBtn = document.getElementById('openWithdrawModalBtn');
      if (withdrawBtn) {
        withdrawBtn.addEventListener('click', function () {
          openModal('withdrawModal');
        });
      }

      const docSelect = document.getElementById('docClassificationSelect');
      const slotBadge = document.getElementById('uploadSlotBadge');
      const uploadSection = document.getElementById('upload-doc-section');
      const uploadForm = document.getElementById('documentUploadForm');
      const saveDraftBtn = document.getElementById('saveDocDraftBtn');
      const fileInput = document.getElementById('docFileInput');
      const dropzone = document.getElementById('docDropzone');
      const fileBar = document.getElementById('selectedFileBar');
      const fileNameEl = document.getElementById('selectedFileName');
      const fileSizeEl = document.getElementById('selectedFileSize');
      const clearBtn = document.getElementById('clearSelectedFileBtn');

      function updateSlotBadge() {
        if (!docSelect || !slotBadge) return;
        const opt = docSelect.options[docSelect.selectedIndex];
        if (!opt) return;
        slotBadge.textContent = (opt.dataset.code || 'DOC') + ' ' + (opt.dataset.status || 'Pending');
      }
      if (docSelect) {
        docSelect.addEventListener('change', updateSlotBadge);
      }

      function focusUploadForSlot(docKey) {
        if (docSelect && docKey) {
          docSelect.value = docKey;
          updateSlotBadge();
        }
        if (uploadSection) {
          uploadSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        setTimeout(function () {
          if (docSelect) docSelect.focus();
        }, 350);
      }

      const resolveBtn = document.getElementById('resolveUploadBtn');
      if (resolveBtn) {
        resolveBtn.addEventListener('click', function () {
          focusUploadForSlot(resolveBtn.getAttribute('data-target-doc'));
        });
      }
      document.querySelectorAll('.doc-select-upload-trigger').forEach(function (btn) {
        btn.addEventListener('click', function () {
          focusUploadForSlot(btn.getAttribute('data-doc-key'));
        });
      });

      function renderSelectedFile(file) {
        if (!fileBar || !fileNameEl || !fileSizeEl) return;
        if (!file) {
          fileBar.classList.add('hidden');
          fileBar.classList.remove('flex');
          fileNameEl.textContent = '';
          fileSizeEl.textContent = '';
          return;
        }
        const kb = file.size / 1024;
        const sizeLabel = kb >= 1024 ? (kb / 1024).toFixed(2) + ' MB' : Math.max(1, Math.round(kb)) + ' KB';
        fileNameEl.textContent = file.name;
        fileSizeEl.textContent = '(' + sizeLabel + ')';
        fileBar.classList.remove('hidden');
        fileBar.classList.add('flex');
      }

      if (saveDraftBtn && fileInput) {
        saveDraftBtn.addEventListener('click', function () {
          fileInput.value = '';
          renderSelectedFile(null);
        });
      }
      if (uploadForm && fileInput) {
        uploadForm.addEventListener('submit', function (e) {
          if (e.submitter && e.submitter.value === 'save_doc_draft') {
            fileInput.value = '';
            renderSelectedFile(null);
          }
        });
      }

      if (dropzone && fileInput) {
        dropzone.addEventListener('click', function () {
          fileInput.click();
        });
        dropzone.addEventListener('keydown', function (e) {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            fileInput.click();
          }
        });
        fileInput.addEventListener('change', function () {
          renderSelectedFile(fileInput.files && fileInput.files[0] ? fileInput.files[0] : null);
        });
        ['dragenter', 'dragover'].forEach(function (evt) {
          dropzone.addEventListener(evt, function (e) {
            e.preventDefault();
            dropzone.classList.add('border-[#dc4c3f]', 'bg-red-50/30');
          });
        });
        ['dragleave', 'drop'].forEach(function (evt) {
          dropzone.addEventListener(evt, function (e) {
            e.preventDefault();
            dropzone.classList.remove('border-[#dc4c3f]', 'bg-red-50/30');
          });
        });
        dropzone.addEventListener('drop', function (e) {
          const dt = e.dataTransfer;
          if (!dt || !dt.files || !dt.files.length) return;
          const singleFile = dt.files[0];
          if (typeof DataTransfer === 'function') {
            const transfer = new DataTransfer();
            transfer.items.add(singleFile);
            fileInput.files = transfer.files;
          } else {
            fileInput.files = dt.files;
          }
          renderSelectedFile(singleFile);
        });
      }

      if (clearBtn && fileInput) {
        clearBtn.addEventListener('click', function () {
          fileInput.value = '';
          renderSelectedFile(null);
        });
      }

      document.querySelectorAll('.doc-preview-trigger').forEach(function (btn) {
        btn.addEventListener('click', function () {
          const title = btn.getAttribute('data-doc-title') || 'Document Preview';
          const code = btn.getAttribute('data-doc-code') || '';
          let files = [];
          try {
            files = JSON.parse(btn.getAttribute('data-files') || '[]');
          } catch (err) {
            files = [];
          }
          const codeEl = document.getElementById('previewModalCode');
          const titleEl = document.getElementById('previewModalTitle');
          const bodyEl = document.getElementById('previewModalBody');
          if (!bodyEl) return;
          if (codeEl) codeEl.textContent = code;
          if (titleEl) titleEl.textContent = title;
          bodyEl.innerHTML = '';

          if (!files.length) {
            bodyEl.innerHTML = '<p class="text-xs text-slate-500">No file available to preview.</p>';
          } else {
            files.forEach(function (f) {
              const card = document.createElement('div');
              card.className = 'rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-2.5';

              const top = document.createElement('div');
              top.className = 'flex items-center justify-between gap-2 text-xs';
              const label = document.createElement('span');
              label.className = 'font-bold text-slate-800 truncate';
              label.textContent = f.name || 'document';
              top.appendChild(label);

              const viewUrl = typeof f.view_url === 'string' ? f.view_url.trim() : '';
              if (viewUrl) {
                const dl = document.createElement('a');
                dl.href = viewUrl + (viewUrl.indexOf('?') !== -1 ? '&download=1' : '?download=1');
                dl.className = 'text-[#dc4c3f] font-bold hover:underline shrink-0';
                dl.textContent = 'Download ↓';
                top.appendChild(dl);
              }
              card.appendChild(top);

              const isPdf = Boolean(f.is_pdf)
                || (f.mime || '').toLowerCase().indexOf('pdf') !== -1
                || (f.name || '').toLowerCase().endsWith('.pdf');
              if (!viewUrl) {
                const fallbackNote = document.createElement('p');
                fallbackNote.className = 'text-xs text-slate-500';
                fallbackNote.textContent = 'Preview link unavailable for this attachment.';
                card.appendChild(fallbackNote);
              } else if (isPdf) {
                const frame = document.createElement('iframe');
                frame.src = viewUrl;
                frame.className = 'w-full h-80 rounded-lg border border-slate-200 bg-white';
                frame.title = f.name || 'PDF Preview';
                card.appendChild(frame);
              } else {
                const img = document.createElement('img');
                img.src = viewUrl;
                img.alt = f.name || 'Uploaded image';
                img.className = 'w-full max-h-80 object-contain rounded-lg border border-slate-200 bg-white';
                card.appendChild(img);
              }

              bodyEl.appendChild(card);
            });
          }

          openModal('docPreviewModal');
        });
      });

      // Live poll for remote Admin Tablet Sign-off dispatch so the adopter gets the popup even from Overview
      const trackerAppRef = <?= json_encode((string)($vm['app_ref'] ?? '')) ?>;
      let trackerSignoffRedirecting = false;
      if (trackerAppRef) {
        setInterval(async function () {
          if (trackerSignoffRedirecting || document.hidden) return;
          try {
            const res = await fetch('php/contract_signoff_sync.php?role=adopter&app=' + encodeURIComponent(trackerAppRef), { cache: 'no-store' });
            if (!res.ok) return;
            const data = await res.json();
            if (data && data.ok && data.signoff_request && data.signoff_request.active && !data.is_contract_signed) {
              trackerSignoffRedirecting = true;
              const dest = (data.step3_url || ('Dashboard_successfulApplication.php?app=' + encodeURIComponent(trackerAppRef))) + '&signoff=1';
              window.location.href = dest;
            }
          } catch (e) {}
        }, 3000);
      }
    })();
  </script>
</body>
</html>
<?php
}
