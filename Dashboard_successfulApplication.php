<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/adoption_flow.php';
require_once __DIR__ . '/database/db.php';

// Restore user data from database if logged in (or via Remember Me cookie)
if (empty($_SESSION['loggedInUser']) && function_exists('db_try_auto_login_remembered_user')) {
    db_try_auto_login_remembered_user();
}
$loggedInUser = trim((string)($_SESSION['loggedInUser'] ?? ''));
if ($loggedInUser === '') {
    $qs = !empty($_SERVER['QUERY_STRING']) ? ('?' . $_SERVER['QUERY_STRING']) : '';
    $_SESSION['after_login_redirect'] = 'Dashboard_successfulApplication.php' . $qs;
    $_SESSION['login_required_notice'] = 'Please log in or sign in to your Adoptly account to view your application status.';
    header('Location: php/log_in.php?msg=login_required');
    exit;
}
db_enforce_active_user_session('php/log_in.php');
db_restore_user_session($loggedInUser);

$userApps = db_get_user_applications($loggedInUser, false);
$isPostRequest = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST');
$postOverflow = $isPostRequest && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;

$explicitPostRef = $isPostRequest ? trim((string)($_POST['app_ref'] ?? '')) : '';
$requestedRef = $explicitPostRef !== ''
    ? $explicitPostRef
    : trim((string)($_GET['app'] ?? ($_SESSION['selected_app_ref'] ?? '')));

$userApp = null;
if ($requestedRef !== '' && !empty($userApps)) {
    foreach ($userApps as $candApp) {
        if (strcasecmp((string)($candApp['reference_id'] ?? ''), $requestedRef) === 0
            || (string)($candApp['id'] ?? '') === $requestedRef) {
            $userApp = $candApp;
            break;
        }
    }
}
if (!$userApp && $explicitPostRef !== '') {
    $_SESSION['dashboard_flash'] = ['type' => 'error', 'text' => 'Selected application could not be verified. Please refresh and try again.'];
    header('Location: Dashboard_userProfile.php');
    exit;
}
if (!$userApp && !empty($userApps)) {
    foreach ($userApps as $candApp) {
        $candMapped = db_map_application_to_user_milestone($candApp);
        if ((int)($candMapped['stage'] ?? 0) >= 3 && ($candMapped['decision'] ?? '') === 'approved') {
            $userApp = $candApp;
            break;
        }
    }
    if (!$userApp) {
        $userApp = $userApps[0];
    }
}

if (!$userApp) {
    header('Location: Dashboard_userProfile.php');
    exit;
}

$mapped = db_map_application_to_user_milestone($userApp);
$stage = (int)($mapped['stage'] ?? 0);
$decision = (string)($mapped['decision'] ?? 'pending');
$appRef = (string)($userApp['reference_id'] ?? '');
$appQuery = '?app=' . rawurlencode($appRef);

if ($decision === 'rejected') {
    header('Location: Dashboard_Rejected.php' . $appQuery);
    exit;
}
if ($stage < 3 || $decision !== 'approved') {
    header('Location: Dashboard_userProfile.php' . $appQuery);
    exit;
}

$_SESSION['selected_app_ref'] = $appRef;
$_SESSION['current_app_ref'] = $appRef;
$appStatusLow = strtolower(trim((string)($userApp['status'] ?? 'approved')));
$isFinalized = in_array($appStatusLow, ['finalized', 'adopted', 'completed'], true);
$isContractPendingStatus = ($appStatusLow === 'contract_pending');
$activeSignoffReq = function_exists('db_get_signoff_request')
    ? db_get_signoff_request($userApp)
    : ['active' => false, 'token' => '', 'requested_at' => '', 'requested_by' => 'Shelter Administrator', 'contract_num' => '#AC-0000'];

$adopter = $_SESSION['adopter_profile'] ?? ($_SESSION['adopter_profile_draft'] ?? []);
$ans = $_SESSION['adoptly']['answers'] ?? [];

$petTarget = trim((string)($userApp['pet_name'] ?? ($ans['target_pet'] ?? ($_SESSION['target_pet'] ?? 'Bella')))) ?: 'Bella';
$_SESSION['target_pet'] = $petTarget;

$applicantName = trim((string)($_SESSION['full_name'] ?? ($userApp['applicant_name'] ?? ($ans['full_name'] ?? ''))));
if ($applicantName === '') {
    $applicantName = trim(($adopter['first_name'] ?? '') . ' ' . ($adopter['last_name'] ?? ''));
}
if ($applicantName === '') {
    $applicantName = $loggedInUser ?: 'Adoptly Adopter';
}
$firstName = trim(explode(' ', $applicantName)[0]) ?: 'Adopter';
$shelterRaw = trim((string)($userApp['shelter_location'] ?? ''));
$shelterLocationDisplay = function_exists('db_normalize_ph_location')
    ? db_normalize_ph_location($shelterRaw ?: 'Quezon City Animal Shelter')
    : (($shelterRaw === '' || stripos($shelterRaw, 'austin') !== false) ? 'Quezon City Animal Shelter' : $shelterRaw);

$formDataDecoded = [];
if (!empty($userApp['form_data'])) {
    $tmpDecoded = json_decode((string)$userApp['form_data'], true);
    if (is_array($tmpDecoded)) {
        $formDataDecoded = $tmpDecoded;
    }
}
$petListing = db_get_pet_listing($petTarget);
$rawPetPhoto = db_resolve_pet_photo($petTarget, false);
$rawPetPhoto = preg_replace('/^(?:\.\.\/)+/', '', ltrim(str_replace('\\', '/', (string)$rawPetPhoto), '/'));
$petPhotoParts = array_values(array_filter(explode('/', $rawPetPhoto), static fn($s) => $s !== '' && $s !== '..'));
$petPhotoUrl = !empty($petPhotoParts)
    ? implode('/', array_map(static fn(string $seg): string => rawurlencode(rawurldecode($seg)), $petPhotoParts))
    : 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg';
$fallbackPetPhoto = 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg';

$rawFeeDigits = is_array($petListing) ? preg_replace('/[^0-9.]/', '', (string)($petListing['fee'] ?? '')) : '';
$feeAmountNum = ($rawFeeDigits !== '' && is_numeric($rawFeeDigits)) ? (float)$rawFeeDigits : 1500.0;
$feeFormatted = '₱' . number_format($feeAmountNum, 2);

// Itemized fee breakdown that always sums accurately to $feeAmountNum
$isFeeWaived = ($feeAmountNum <= 0.0);
if ($isFeeWaived) {
    $baseFeeAmt = 0.0;
    $rabiesChipAmt = 0.0;
    $carePackAmt = 0.0;
} elseif ($feeAmountNum < 300.0) {
    $baseFeeAmt = 0.0;
    $rabiesChipAmt = round($feeAmountNum * 0.67, 2);
    $carePackAmt = round($feeAmountNum - $rabiesChipAmt, 2);
} else {
    $rabiesChipAmt = 200.0;
    $carePackAmt = 100.0;
    $baseFeeAmt = round($feeAmountNum - 300.0, 2);
}

// Scoped strictly to this application's form_data (never read unscoped $_SESSION['payment_settlement'])
$paymentInfo = function_exists('db_get_payment_settlement')
    ? db_get_payment_settlement($userApp)
    : ['submitted' => false, 'verification_status' => 'none', 'is_verified' => false, 'is_rejected' => false, 'is_pending' => false];
$hasSubmittedPayment = !empty($paymentInfo['submitted']);
$isPaymentVerified = !empty($paymentInfo['is_verified']);
$isPaymentRejected = !empty($paymentInfo['is_rejected']);
$isPaymentPending = !empty($paymentInfo['is_pending']);
$paymentRecord = $hasSubmittedPayment ? $paymentInfo : null;
$paymentSuccessMsg = $_SESSION['payment_saved_success'] ?? '';
unset($_SESSION['payment_saved_success']);
$paymentErrorMsg = '';

// Check existing signature status strictly for this resolved application
$existingSig = db_get_adopter_signature($userApp);
$isContractSigned = !empty($existingSig) && !empty($existingSig['signature']);
$autoOpenSignoffPopup = !$isContractSigned && (
    !empty($activeSignoffReq['active'])
    || (isset($_GET['signoff']) && (string)$_GET['signoff'] === '1')
);

$signatureSuccessMsg = $_SESSION['contract_signed_success'] ?? '';
unset($_SESSION['contract_signed_success']);
$signatureErrorMsg = '';

$logisticsSuccessMsg = $_SESSION['logistics_saved_success'] ?? '';
unset($_SESSION['logistics_saved_success']);
$logisticsErrorMsg = '';

$pickupHubs = [
    'qc_primary' => [
        'key' => 'qc_primary',
        'name' => 'Primary Shelter Intake Hub (Quezon City Animal Shelter)',
        'short_name' => 'Quezon City Animal Shelter',
        'tab_label' => 'QC Primary Hub',
        'bay' => 'East Bay Intake Gate',
        'distance_tag' => 'Primary Hub',
        'address' => '114 Katipunan Ave, Project 4, Quezon City 1109',
        'hours' => 'Mon–Sun 10:00 AM – 6:00 PM',
        'access_note' => 'East Bay Intake Gate • Visitor Stalls 1–8',
        'hotline' => '+63 (2) 8912-4567',
        'hotline_tel' => '+63289124567',
        'landmarks' => '350 m south of LRT-2 Katipunan Station; across Blue Ridge Gate 1',
        'parking' => 'Free 2-hour adopter parking at Visitor Stalls 1–8 via East Bay Gate',
    ],
    'north_annex' => [
        'key' => 'north_annex',
        'name' => 'North Manila Partner Foster Center (Adoptly North Annex)',
        'short_name' => 'Adoptly North Annex (Mindanao Ave)',
        'tab_label' => 'North Annex',
        'bay' => 'Annex Desk Suite 110',
        'distance_tag' => '14 km',
        'address' => '45 Mindanao Ave, Brgy. Bahay Toro, Quezon City 1106',
        'hours' => 'Tue–Sat 11:00 AM – 5:00 PM',
        'access_note' => 'Annex Desk Suite 110 • Ground Floor Lobby',
        'hotline' => '+63 (2) 8924-1180',
        'hotline_tel' => '+63289241180',
        'landmarks' => 'Near Congressional Ave intersection; 5 mins from SM North / TriNoma',
        'parking' => 'Dedicated handover drop-off lane and Level B1 visitor parking',
    ],
    'makati_curbside' => [
        'key' => 'makati_curbside',
        'name' => 'Makati Curbside Handover Station (Metro South Hub)',
        'short_name' => 'Metro South Hub (Makati)',
        'tab_label' => 'Makati Curbside',
        'bay' => 'Curbside Express Bay',
        'distance_tag' => '9 km',
        'address' => '88 Paseo de Roxas, Makati City, Metro Manila 1226',
        'hours' => 'Mon–Fri 9:00 AM – 4:00 PM',
        'access_note' => 'Curbside Express Bay • South Arcade Drive-Up',
        'hotline' => '+63 (2) 8815-3409',
        'hotline_tel' => '+63288153409',
        'landmarks' => 'Beside Ayala Triangle Gardens; South Arcade drive-up via Villar St.',
        'parking' => '15-minute Curbside Express Bay directly outside the handover desk',
    ],
];

if ($postOverflow) {
    $paymentErrorMsg = 'Uploaded receipt exceeded the server upload size limit. Please choose a smaller image or PDF (max 10 MB).';
} elseif ($isPostRequest && isset($_POST['action']) && $_POST['action'] === 'sign_contract') {
    $isAjaxSign = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || !empty($_POST['ajax']);
    $respondSignError = static function (string $msg) use ($isAjaxSign, &$signatureErrorMsg): void {
        if ($isAjaxSign) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['success' => false, 'message' => $msg]);
            exit;
        }
        $signatureErrorMsg = $msg;
    };

    if ($isContractSigned) {
        $respondSignError('This adoption contract has already been signed and cryptographically locked. Existing signatures cannot be overwritten.');
    } else {
        $legalName = trim((string)($_POST['legal_name'] ?? $applicantName));
        $sigData = trim((string)($_POST['signature_data'] ?? ''));
        $sigTypeRaw = strtolower(trim((string)($_POST['signature_type'] ?? 'draw')));
        $sigType = in_array($sigTypeRaw, ['photo_transfer', 'draw', 'type'], true) ? $sigTypeRaw : 'draw';
        $legalConsent = !empty($_POST['legal_consent']);

        if (!$legalConsent) {
            $respondSignError('Please verify and agree to the legal terms before executing the contract.');
        } elseif ($legalName === '') {
            $respondSignError('Please enter your full legal signatory name.');
        } elseif ($sigData === '' || !str_starts_with($sigData, 'data:image/')) {
            $respondSignError('Please capture a signature photo, draw, or type your electronic signature before submitting.');
        } else {
            $saved = db_save_adopter_signature($userApp, [
                'name' => $legalName,
                'signature' => $sigData,
                'type' => $sigType,
                'signed_at' => date('Y-m-d H:i:s'),
                'ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
            ]);
            if ($saved) {
                // Keep contract_pending status (labeled Signed) so Admin sees VERIFIED & SIGNED in Adoption Contracts
                // and can click "Proceed to Ready for Adoption"; preserve approved/finalized if already promoted.
                if (!$isFinalized && $appStatusLow === 'contract_pending') {
                    db_update_application_stage($appRef, 'schedule_interviews', 3, 'contract_pending', 'Contract Signed — Pending Shelter Release', null, true);
                } elseif (!$isFinalized && $appStatusLow !== 'approved') {
                    db_update_application_stage($appRef, 'record_adoptions', 4, 'approved', 'Ready for Adoption');
                }
                $methodLabel = match ($sigType) {
                    'photo_transfer' => 'handwritten photo signature',
                    'type' => 'typed digital signature',
                    default => 'drawn digital signature',
                };
                $okMsg = 'Adoption Contract signed via ' . $methodLabel . ' and synced to the shelter ledger!';
                if ($isAjaxSign) {
                    header('Content-Type: application/json; charset=UTF-8');
                    echo json_encode([
                        'success' => true,
                        'message' => $okMsg,
                        'redirect_url' => 'Dashboard_successfulApplication.php' . $appQuery . '&signed=1#step-contract',
                    ]);
                    exit;
                }
                $_SESSION['contract_signed_success'] = $okMsg;
                header('Location: Dashboard_successfulApplication.php' . $appQuery . '&signed=1#step-contract');
                exit;
            } else {
                $respondSignError('Could not save signature. Please try again.');
            }
        }
    }
} elseif ($isPostRequest && isset($_POST['action']) && $_POST['action'] === 'submit_payment') {
    $paymentChannel = trim((string)($_POST['payment_channel'] ?? 'GCash (0917-882-9402)'));
    $referenceNumber = trim((string)($_POST['reference_number'] ?? ''));
    $uploadErr = (int)($_FILES['payment_proof']['error'] ?? UPLOAD_ERR_NO_FILE);
    $hasNewFile = !empty($_FILES['payment_proof']['name']) && $uploadErr !== UPLOAD_ERR_NO_FILE;

    if ($referenceNumber === '') {
        $paymentErrorMsg = 'Please enter your transaction or reference number.';
    } elseif (!$hasNewFile && !$hasSubmittedPayment) {
        $paymentErrorMsg = 'Please upload your payment screenshot or receipt before submitting proof of settlement.';
    } else {
        $proofName = $hasSubmittedPayment ? (string)($paymentRecord['proof_name'] ?? '') : '';
        $proofSizeLabel = $hasSubmittedPayment ? (string)($paymentRecord['proof_size'] ?? '') : '';
        $proofPath = $hasSubmittedPayment ? (string)($paymentRecord['proof_path'] ?? '') : '';

        if ($hasNewFile) {
            if ($uploadErr !== UPLOAD_ERR_OK) {
                $paymentErrorMsg = 'Receipt upload failed (error code ' . $uploadErr . '). Please choose a smaller image or PDF.';
            } else {
                $origName = basename((string)$_FILES['payment_proof']['name']);
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf'];
                $fileSize = (int)($_FILES['payment_proof']['size'] ?? 0);
                if (!in_array($ext, $allowedExts, true)) {
                    $paymentErrorMsg = 'Invalid file format. Please upload a JPG, PNG, WEBP, GIF, or PDF receipt.';
                } elseif ($fileSize <= 0 || $fileSize > 10 * 1024 * 1024) {
                    $paymentErrorMsg = 'Receipt file must be between 1 byte and 10 MB.';
                } else {
                    $uploadDir = __DIR__ . '/uploads/payments';
                    if (!is_dir($uploadDir)) {
                        @mkdir($uploadDir, 0775, true);
                    }
                    $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $origName);
                    try {
                        $randSuffix = bin2hex(random_bytes(4));
                    } catch (Throwable $e) {
                        $randSuffix = substr(md5((string)microtime(true)), 0, 8);
                    }
                    $destName = date('YmdHis') . '_' . $randSuffix . '_' . $safeName;
                    $destAbsPath = $uploadDir . '/' . $destName;
                    $tmpName = (string)($_FILES['payment_proof']['tmp_name'] ?? '');
                    if (is_uploaded_file($tmpName) && @move_uploaded_file($tmpName, $destAbsPath)) {
                        $proofName = $origName;
                        $proofPath = 'uploads/payments/' . $destName;
                        $sizeKb = max(1, (int)round($fileSize / 1024));
                        $proofSizeLabel = $sizeKb >= 1024 ? number_format($sizeKb / 1024, 1) . ' MB' : $sizeKb . ' KB';
                    } else {
                        $paymentErrorMsg = 'Could not store uploaded payment receipt on the server. Please try again.';
                    }
                }
            }
        }

        if ($isPaymentVerified) {
            $paymentErrorMsg = 'This payment settlement has already been verified and approved by shelter staff and cannot be altered.';
        } elseif ($paymentErrorMsg === '' && $proofPath !== '') {
            $paymentPayload = [
                'channel' => $paymentChannel,
                'reference_number' => $referenceNumber,
                'amount' => $feeFormatted . ' PHP',
                'proof_name' => $proofName,
                'proof_size' => $proofSizeLabel,
                'proof_path' => $proofPath,
                'submitted_at' => date('Y-m-d H:i:s'),
                'status' => 'Submitted for Verification',
                'verification_status' => 'pending',
                'verified_by' => '',
                'verified_at' => '',
                'admin_note' => '',
            ];
            $formDataDecoded['payment_settlement'] = $paymentPayload;
            $pdo = db_get_connection();
            $stmtPay = $pdo->prepare("UPDATE adoption_applications SET form_data = :fd, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
            $stmtPay->execute([
                ':fd' => json_encode($formDataDecoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                ':id' => (int)$userApp['id'],
            ]);
            $_SESSION['payment_saved_success'] = 'Proof of settlement saved (Ref: ' . $referenceNumber . '). Shelter staff will verify within 1–2 working hours.';
            header('Location: Dashboard_successfulApplication.php' . $appQuery . '&paid=1#step-payment');
            exit;
        }
    }
} elseif ($isPostRequest && isset($_POST['action']) && $_POST['action'] === 'save_pickup_logistics') {
    $chosenHubKey = trim((string)($_POST['pickup_hub'] ?? 'qc_primary'));
    if (!isset($pickupHubs[$chosenHubKey])) {
        $chosenHubKey = 'qc_primary';
    }
    $chosenHub = $pickupHubs[$chosenHubKey];
    $chkCarrier = !empty($_POST['check_carrier']);
    $chkPhotoId = !empty($_POST['check_photo_id']);
    $chkBoardingQr = !empty($_POST['check_boarding_qr']);
    $readyCount = (int)$chkCarrier + (int)$chkPhotoId + (int)$chkBoardingQr;

    $formDataDecoded['pickup_logistics'] = [
        'hub_key' => $chosenHubKey,
        'hub_name' => $chosenHub['name'],
        'short_name' => $chosenHub['short_name'],
        'bay' => $chosenHub['bay'],
        'address' => $chosenHub['address'],
        'hours' => $chosenHub['hours'],
        'checklist' => [
            'carrier' => $chkCarrier,
            'photo_id' => $chkPhotoId,
            'boarding_qr' => $chkBoardingQr,
        ],
        'updated_at' => date('Y-m-d H:i:s'),
    ];
    $formDataDecoded['pickup_slot'] = $chosenHub['short_name'] . ' — ' . $chosenHub['bay'];

    $pdo = db_get_connection();
    $stmtLog = $pdo->prepare("UPDATE adoption_applications SET form_data = :fd, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    $okLog = $stmtLog->execute([
        ':fd' => json_encode($formDataDecoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ':id' => (int)$userApp['id'],
    ]);

    if ($okLog) {
        $_SESSION['logistics_saved_success'] = 'Pickup station saved (' . $chosenHub['short_name'] . ') • Handover checklist: ' . $readyCount . ' of 3 items ready.';
        header('Location: Dashboard_successfulApplication.php' . $appQuery . '&logistics=1#step-logistics');
        exit;
    }
    $logisticsErrorMsg = 'Could not save pickup preferences right now. Please try again.';
} elseif ($isPostRequest && isset($_POST['action']) && $_POST['action'] === 'request_callback') {
    $cbPhone = trim((string)($_POST['callback_phone'] ?? ''));
    $cbWindow = trim((string)($_POST['callback_window'] ?? 'Afternoon (1:00 PM – 4:00 PM PHT)'));
    $cbNote = trim((string)($_POST['callback_note'] ?? ''));
    if ($cbPhone === '') {
        $_SESSION['callback_saved_error'] = 'Please enter a reachable phone number for your handover counselor callback.';
        header('Location: Dashboard_successfulApplication.php' . $appQuery . '#assistance-bar');
        exit;
    }
    $cbList = is_array($formDataDecoded['callback_requests'] ?? null) ? $formDataDecoded['callback_requests'] : [];
    $ticketCode = 'CB-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $appRef), -4) ?: '8842') . '-' . (count($cbList) + 1);
    $cbList[] = [
        'ticket' => $ticketCode,
        'stage' => 'Approval & Pickup Handover',
        'phone' => mb_substr($cbPhone, 0, 40),
        'window' => mb_substr($cbWindow, 0, 80),
        'note' => mb_substr($cbNote, 0, 400),
        'status' => 'Requested',
        'created_at' => date('Y-m-d H:i:s'),
    ];
    $formDataDecoded['callback_requests'] = $cbList;
    $pdo = db_get_connection();
    $stmtCb = $pdo->prepare("UPDATE adoption_applications SET form_data = :fd, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    $okCb = $stmtCb->execute([
        ':fd' => json_encode($formDataDecoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ':id' => (int)$userApp['id'],
    ]);
    if ($okCb) {
        $_SESSION['callback_saved_success'] = 'Handover callback request (' . $ticketCode . ') submitted for ' . $cbPhone . ' (' . $cbWindow . ').';
    } else {
        $_SESSION['callback_saved_error'] = 'Unable to log your callback request right now. Please try again.';
    }
    header('Location: Dashboard_successfulApplication.php' . $appQuery . '#assistance-bar');
    exit;
}

$callbackSuccessMsg = (string)($_SESSION['callback_saved_success'] ?? '');
$callbackErrorMsg = (string)($_SESSION['callback_saved_error'] ?? '');
unset($_SESSION['callback_saved_success'], $_SESSION['callback_saved_error']);
$handoverCallbacks = is_array($formDataDecoded['callback_requests'] ?? null) ? array_reverse($formDataDecoded['callback_requests']) : [];
$handoverPhoneDefault = trim((string)($userApp['phone'] ?? ''));

$rawHandoverSlot = trim((string)($userApp['interview_slot'] ?? ''));
$estHandoverLabel = ($rawHandoverSlot !== '' && strcasecmp($rawHandoverSlot, 'Not Scheduled') !== 0)
    ? str_ireplace(['CST', 'EST'], 'PHT', $rawHandoverSlot)
    : (!empty($userApp['created_at']) ? date('M d, Y', strtotime((string)$userApp['created_at'] . ' + 3 days')) : 'Pending Schedule');
$petBreedLabel = trim((string)($petListing['breed'] ?? ($userApp['pet_breed'] ?? ($userApp['pet_type'] ?? 'Companion Pet'))));
$microchipDisplay = (is_array($petListing) && !empty($petListing['microchip_id'])) ? (string)$petListing['microchip_id'] : 'Pending Assignment';
$vaccRaw = is_array($petListing) ? trim((string)($petListing['vaccinated'] ?? '')) : '';
$healthRaw = is_array($petListing) ? trim((string)($petListing['health_status'] ?? '')) : '';
$spayedRaw = is_array($petListing) ? trim((string)($petListing['spayed'] ?? '')) : '';
$isMedicallyCleared = is_array($petListing)
    && $vaccRaw !== ''
    && !preg_match('/^(no|none|pending|0|incomplete|overdue)/i', $vaccRaw)
    && stripos($healthRaw, 'hold') === false
    && stripos($healthRaw, 'pending') === false;
$sexStatusLabel = is_array($petListing)
    ? (trim((string)($petListing['gender'] ?? 'Unknown')) . ' • ' . (($spayedRaw !== '' && !preg_match('/^(no|none|pending|0|intact)/i', $spayedRaw)) ? 'Spayed/Neutered' : 'Intact / Pending'))
    : 'Pending Shelter Record';
$ageWeightLabel = is_array($petListing)
    ? (trim((string)(!empty($petListing['age_details']) ? $petListing['age_details'] : ($petListing['age'] ?? 'TBD'))) . ' • ' . trim((string)($petListing['breed'] ?? 'Verified Pet')))
    : $petBreedLabel;
$healthDisplayLabel = is_array($petListing)
    ? (($healthRaw !== '' ? $healthRaw : 'Cleared') . ($isMedicallyCleared ? ' • Vaccinated' : ''))
    : 'Pending Veterinary Clearance';

// Live Contract Doc ID, Reviewer, Dates, Sidebar Checkmarks & Notification Count
$refShortCode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $appRef), -4) ?: '8842');
$sigDocId = trim((string)($existingSig['contract_doc_id'] ?? '')) ?: ('PH-ADT-' . date('Y') . '-CTR-' . $refShortCode);

$verifiedReviewerMeta = function_exists('db_resolve_verified_staff_meta')
    ? db_resolve_verified_staff_meta((string)($userApp['reviewer'] ?? ''))
    : ['name' => 'Marco Reyes', 'position' => 'Adoption Coordinator', 'hub' => 'Quezon City Shelter Hub'];
$reviewerName = (string)($verifiedReviewerMeta['name'] ?? 'Marco Reyes');
$reviewerRole = (string)($verifiedReviewerMeta['position'] ?? 'Adoption Coordinator');

$createdTs = !empty($userApp['created_at']) ? strtotime((string)$userApp['created_at']) : false;
$updatedTs = !empty($userApp['updated_at']) ? strtotime((string)$userApp['updated_at']) : false;
$submittedDateLabel = $createdTs !== false ? date('M j, Y', $createdTs) : date('M j, Y');
$meetGreetDateLabel = $updatedTs !== false ? date('M j, Y', $updatedTs) : $submittedDateLabel;

$bothStepsSubmitted = $isContractSigned && $hasSubmittedPayment;

// Resolve saved Section 3 Pickup Location & Handover Checklist state from DB
$savedLogistics = is_array($formDataDecoded['pickup_logistics'] ?? null) ? $formDataDecoded['pickup_logistics'] : [];
$hasSavedLogistics = !empty($savedLogistics['updated_at']);
$selectedHubKey = trim((string)($savedLogistics['hub_key'] ?? 'qc_primary'));
if (!isset($pickupHubs[$selectedHubKey])) {
    $selectedHubKey = 'qc_primary';
}
$selectedHub = $pickupHubs[$selectedHubKey];
$savedChecklist = is_array($savedLogistics['checklist'] ?? null) ? $savedLogistics['checklist'] : [];
$checkCarrier = $hasSavedLogistics ? !empty($savedChecklist['carrier']) : false;
$checkPhotoId = $hasSavedLogistics ? !empty($savedChecklist['photo_id']) : false;
$checkBoardingQr = $hasSavedLogistics ? !empty($savedChecklist['boarding_qr']) : false;
$checklistReadyCount = (int)$checkCarrier + (int)$checkPhotoId + (int)$checkBoardingQr;
$logisticsUpdatedTs = $hasSavedLogistics ? strtotime((string)$savedLogistics['updated_at']) : false;
$logisticsUpdatedLabel = $logisticsUpdatedTs !== false ? ('Saved ' . date('M j, Y • g:i A', $logisticsUpdatedTs) . ' PHT') : '';

// Species-aware Welcome Home Digital Kit metadata & generator
$petSpecies = trim((string)($petListing['type'] ?? ($userApp['pet_type'] ?? 'Companion')));
$petSpeciesLow = strtolower($petSpecies);
$petAgeDisplay = is_array($petListing)
    ? trim((string)(!empty($petListing['age_details']) ? $petListing['age_details'] : ($petListing['age'] ?? 'Adult')))
    : 'Adult';
$petSizeDisplay = is_array($petListing) ? trim((string)($petListing['size'] ?? 'Standard Size')) : 'Standard Size';
$petCoatDisplay = is_array($petListing) ? trim((string)($petListing['coat'] ?? 'Standard Coat')) : 'Standard Coat';
$vetVoucherCode = 'QCAS-VET-' . date('Y') . '-' . $refShortCode;

$nutritionSubtitle = match (true) {
    str_contains($petSpeciesLow, 'cat') || str_contains($petSpeciesLow, 'feline') => 'Feline Complete Chicken & Salmon Plan',
    str_contains($petSpeciesLow, 'dog') || str_contains($petSpeciesLow, 'canine') => 'Canine Complete Chicken & Rice Plan',
    str_contains($petSpeciesLow, 'rabbit') || str_contains($petSpeciesLow, 'bunny') => 'Timothy Hay & High-Fiber Pellet Plan',
    str_contains($petSpeciesLow, 'bird') || str_contains($petSpeciesLow, 'parrot') => 'Avian Pellet & Fresh Forage Plan',
    str_contains($petSpeciesLow, 'hamster') || str_contains($petSpeciesLow, 'guinea') => 'Small-Pet Pellet & Fresh Greens Plan',
    default => 'Shelter-Approved Starter Diet Plan',
};

// Handle Section 4 Welcome Home Digital Kit & Certified Adoption Contract printable/downloadable document endpoint
$requestedKit = strtolower(trim((string)($_GET['kit'] ?? '')));
if (in_array($requestedKit, ['contract', 'medical', 'microchip', 'guide', 'nutrition'], true)) {
    $isDownloadKit = isset($_GET['download']) && (string)$_GET['download'] === '1';
    $safePetSlug = preg_replace('/[^A-Za-z0-9_-]+/', '_', $petTarget) ?: 'Pet';
    $safeRefSlug = preg_replace('/[^A-Za-z0-9_-]+/', '', $appRef) ?: 'APP';
    $docGeneratedAt = date('F j, Y • g:i A') . ' PHT';

    $isCat = str_contains($petSpeciesLow, 'cat') || str_contains($petSpeciesLow, 'feline');
    $isDog = str_contains($petSpeciesLow, 'dog') || str_contains($petSpeciesLow, 'canine');
    $isRabbit = str_contains($petSpeciesLow, 'rabbit') || str_contains($petSpeciesLow, 'bunny');
    $isBird = str_contains($petSpeciesLow, 'bird') || str_contains($petSpeciesLow, 'parrot');

    $kitTitle = '';
    $kitCode = '';
    $kitFilename = '';
    $kitBodyHtml = '';

    if ($requestedKit === 'contract') {
        $kitTitle = 'Certified Adoption Contract & Bill of Custody';
        $kitCode = $sigDocId;
        $kitFilename = "Adoptly_Adoption_Contract_{$safePetSlug}_{$safeRefSlug}.html";
        $sigLegalName = trim((string)($existingSig['name'] ?? $applicantName)) ?: $applicantName;
        $sigTimeStr = !empty($existingSig['signed_at'])
            ? (date('M d, Y • g:i A', strtotime((string)$existingSig['signed_at'])) . ' PHT')
            : ($docGeneratedAt);
        $sigIpStr = trim((string)($existingSig['ip'] ?? '127.0.0.1'));
        $sigHashFull = trim((string)($existingSig['hash'] ?? ''));
        $sigHashShort = $sigHashFull !== '' ? ('#' . substr($sigHashFull, 0, 18) . '...') : 'Pending Execution';
        $sigStampCode = $sigHashFull !== '' ? strtoupper(substr($sigHashFull, 0, 8)) : $refShortCode;
        $sigImgHtml = (!empty($existingSig['signature']) && str_starts_with((string)$existingSig['signature'], 'data:image'))
            ? '<img src="' . htmlspecialchars((string)$existingSig['signature']) . '" alt="Adopter Recorded Signature" style="max-height:58px;max-width:230px;object-fit:contain;display:block;margin:0 auto;" />'
            : '<div style="font-family:Georgia,serif;font-style:italic;font-size:22px;font-weight:700;color:#111827;">' . htmlspecialchars($sigLegalName) . '</div>';
        $adopterBadgeText = $isContractSigned ? 'VERIFIED ADOPTER SIGNATORY' : 'AWAITING ADOPTER SIGNATURE';
        $shelterStampCode = strtoupper(substr(md5($shelterLocationDisplay), 0, 4));
        $shelterHashShort = '#' . substr(md5($appRef . '|' . $shelterLocationDisplay), 0, 14) . '...';

        $kitBodyHtml = '
          <div class="grid-2 avoid-break">
            <div class="card compact">
              <h3>Contracting Parties</h3>
              <dl class="kv">
                <div><dt>Issuing Shelter</dt><dd>' . htmlspecialchars($shelterLocationDisplay) . '</dd></div>
                <div><dt>Shelter Officer</dt><dd>' . htmlspecialchars($reviewerName) . ' (' . htmlspecialchars($reviewerRole) . ')</dd></div>
                <div><dt>Legal Adopter</dt><dd><strong>' . htmlspecialchars($sigLegalName) . '</strong></dd></div>
                <div><dt>Application Ref</dt><dd class="mono">' . htmlspecialchars($appRef) . '</dd></div>
              </dl>
            </div>
            <div class="card compact">
              <h3>Companion Identification</h3>
              <dl class="kv">
                <div><dt>Companion Name</dt><dd><strong>' . htmlspecialchars($petTarget) . '</strong></dd></div>
                <div><dt>Species &amp; Breed</dt><dd>' . htmlspecialchars($petSpecies . ' • ' . $petBreedLabel) . '</dd></div>
                <div><dt>Age &amp; Status</dt><dd>' . htmlspecialchars($petAgeDisplay . ' • ' . $sexStatusLabel) . '</dd></div>
                <div><dt>Microchip / Fee</dt><dd class="mono">' . htmlspecialchars($microchipDisplay) . ' • ' . htmlspecialchars($feeFormatted) . '</dd></div>
              </dl>
            </div>
          </div>

          <div class="covenant-grid avoid-break">
            <div class="covenant-item"><strong>NON-TRANSFERABLE</strong><span>Custody cannot be rehomed without written shelter authorization.</span></div>
            <div class="covenant-item"><strong>HUMANE STANDARD</strong><span>Commitment to indoor boarding, nourishment, and routine vet care.</span></div>
            <div class="covenant-item"><strong>SPAY / NEUTER</strong><span>Completed and certified by ' . htmlspecialchars($shelterLocationDisplay) . '.</span></div>
            <div class="covenant-item"><strong>RETURN GRACE POLICY</strong><span>Guaranteed shelter intake acceptance at any time without penalty.</span></div>
          </div>

          <div class="card compact avoid-break" style="border-left:4px solid #E05A4F;">
            <h3>Master Rescue Agreement &amp; Legal Custody Clauses</h3>
            <p class="legal-p"><strong>1. Parties &amp; Transfer:</strong> Executed between <strong>' . htmlspecialchars($shelterLocationDisplay) . '</strong> ("Shelter") and <strong>' . htmlspecialchars($sigLegalName) . '</strong> ("Adopter") for permanent humane custody of <strong>' . htmlspecialchars($petTarget) . '</strong> (Microchip: ' . htmlspecialchars($microchipDisplay) . ').</p>
            <p class="legal-p"><strong>2. Standard of Care:</strong> Adopter agrees to provide proper nutrition, safe shelter, prompt veterinary treatment, annual vaccinations, and full compliance with RA 8485 (Philippine Animal Welfare Act) and local pet licensing ordinances. Shelter reserves reclamation rights if gross neglect or abuse is formally documented.</p>
            <p class="legal-p" style="margin-bottom:0;"><strong>3. Liability &amp; Electronic Execution:</strong> Adopter assumes full legal and financial responsibility upon physical handover. Electronic signatures captured on the Adoptly Immutable Ledger carry full legal binding effect under Republic Act No. 8792 (PH E-Commerce Act).</p>
          </div>

          <div class="grid-2 avoid-break">
            <div class="card compact">
              <div class="sig-head">
                <div>
                  <div class="sig-kicker">AUTHORIZED SHELTER SIGNATORY</div>
                  <div class="sig-name">' . htmlspecialchars($reviewerName) . '</div>
                </div>
                <span class="pill ok">✓ VERIFIED</span>
              </div>
              <div class="sig-box">
                <svg width="200" height="44" viewBox="0 0 240 50" fill="none" stroke="#475569" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:block;margin:0 auto;">
                  <path d="M10 32 C 30 10, 45 42, 60 20 C 70 5, 80 40, 95 18 C 110 5, 125 35, 140 22 C 160 8, 175 40, 195 24 C 210 12, 225 30, 235 20"></path>
                  <path d="M40 38 L 180 38" stroke-dasharray="4 2"></path>
                </svg>
                <div class="sig-stamp">STAMP #PH-VET-' . htmlspecialchars($shelterStampCode) . '</div>
              </div>
              <div class="sig-meta">
                <span>Role: ' . htmlspecialchars($reviewerRole) . '</span>
                <span class="mono">' . htmlspecialchars($shelterHashShort) . '</span>
              </div>
            </div>

            <div class="card compact" style="background:#f0fdf4;border-color:#86efac;">
              <div class="sig-head">
                <div>
                  <div class="sig-kicker">ADOPTER SIGNATORY</div>
                  <div class="sig-name">' . htmlspecialchars($sigLegalName) . '</div>
                </div>
                <span class="pill ok">✓ ' . htmlspecialchars($adopterBadgeText) . '</span>
              </div>
              <div class="sig-box" style="border-color:#bbf7d0;">
                ' . $sigImgHtml . '
                <div class="sig-stamp">STAMP #ESIGN-' . htmlspecialchars($sigStampCode) . '</div>
              </div>
              <div class="sig-meta">
                <span>Signed: ' . htmlspecialchars($sigTimeStr) . ' • IP: ' . htmlspecialchars($sigIpStr) . '</span>
                <span class="mono" style="color:#047857;font-weight:700;">' . htmlspecialchars($sigHashShort) . '</span>
              </div>
            </div>
          </div>';
    } elseif ($requestedKit === 'medical') {
        $kitTitle = 'Certified Medical & Vaccination Dossier';
        $kitCode = 'QCAS-MED-' . date('Y') . '-' . $refShortCode;
        $kitFilename = "Adoptly_Medical_Dossier_{$safePetSlug}_{$safeRefSlug}.html";
        $coreVaccineLabel = $isCat
            ? 'Core Feline 4-in-1 (FVRCP — Rhinotracheitis, Calicivirus, Panleukopenia)'
            : ($isDog
                ? 'Core Canine 5-in-1 (DHPPiL — Distemper, Hepatitis, Parvo, Parainfluenza)'
                : 'Species-Specific Shelter Wellness & Preventive Screening');
        $rabiesLabel = ($isCat || $isDog) ? 'Anti-Rabies Immunization (1-Year Shield)' : 'Parasite & Quarantine Clearance Check';
        $vaxStatusBadge = $isMedicallyCleared ? 'VERIFIED / UP TO DATE' : 'SHELTER SCHEDULED';
        $kitBodyHtml = '
          <div class="grid-2">
            <div class="card">
              <h3>Patient Identification</h3>
              <dl class="kv">
                <div><dt>Pet Name</dt><dd>' . htmlspecialchars($petTarget) . '</dd></div>
                <div><dt>Species / Breed</dt><dd>' . htmlspecialchars($petSpecies . ' — ' . $petBreedLabel) . '</dd></div>
                <div><dt>Age / Size</dt><dd>' . htmlspecialchars($petAgeDisplay . ' • ' . $petSizeDisplay) . '</dd></div>
                <div><dt>Sex &amp; Sterilization</dt><dd>' . htmlspecialchars($sexStatusLabel) . '</dd></div>
                <div><dt>Microchip / RFID</dt><dd class="mono">' . htmlspecialchars($microchipDisplay) . '</dd></div>
              </dl>
            </div>
            <div class="card">
              <h3>Adoption &amp; Clearance Record</h3>
              <dl class="kv">
                <div><dt>Application Ref</dt><dd class="mono">' . htmlspecialchars($appRef) . '</dd></div>
                <div><dt>Adopter</dt><dd>' . htmlspecialchars($applicantName) . '</dd></div>
                <div><dt>Shelter Hub</dt><dd>' . htmlspecialchars($shelterLocationDisplay) . '</dd></div>
                <div><dt>Health Clearance</dt><dd><span class="pill ok">' . htmlspecialchars($healthDisplayLabel) . '</span></dd></div>
                <div><dt>Assigned Coordinator</dt><dd>' . htmlspecialchars($reviewerName . ' (' . $reviewerRole . ')') . '</dd></div>
              </dl>
            </div>
          </div>
          <div class="card">
            <h3>Immunization &amp; Preventive Care Log</h3>
            <table>
              <thead><tr><th>Procedure / Vaccine</th><th>Status</th><th>Shelter Clinical Notes</th></tr></thead>
              <tbody>
                <tr><td><strong>' . htmlspecialchars($coreVaccineLabel) . '</strong></td><td><span class="pill ok">' . htmlspecialchars($vaxStatusBadge) . '</span></td><td>' . htmlspecialchars($vaccRaw !== '' ? $vaccRaw : 'Administered per Adoptly intake protocol') . '</td></tr>
                <tr><td><strong>' . htmlspecialchars($rabiesLabel) . '</strong></td><td><span class="pill ok">' . htmlspecialchars($vaxStatusBadge) . '</span></td><td>Cleared by shelter veterinary team prior to release</td></tr>
                <tr><td><strong>Internal Deworming &amp; Flea/Tick Preventative</strong></td><td><span class="pill ok">COMPLETED</span></td><td>Broad-spectrum shelter dose recorded; next monthly preventative due 30 days post-pickup</td></tr>
                <tr><td><strong>Spay / Neuter Verification</strong></td><td><span class="pill">' . htmlspecialchars($spayedRaw !== '' ? $spayedRaw : 'Recorded on file') . '</span></td><td>Surgical recovery confirmed; ready for transition to adoptive home</td></tr>
              </tbody>
            </table>
          </div>
          <div class="highlight-box">
            <div>
              <strong>14-Day Free Partner Vet Wellness Voucher</strong>
              <p>Present this voucher code at any Adoptly partner veterinary clinic in Metro Manila within 14 days of pickup for a complimentary post-adoption physical exam.</p>
            </div>
            <div class="voucher-code">' . htmlspecialchars($vetVoucherCode) . '</div>
          </div>';
    } elseif ($requestedKit === 'microchip') {
        $kitTitle = 'Microchip & Ownership Registry Certificate';
        $kitCode = 'CHIP-REG-' . date('Y') . '-' . $refShortCode;
        $kitFilename = "Adoptly_Microchip_Certificate_{$safePetSlug}_{$safeRefSlug}.html";
        $chipNote = stripos($microchipDisplay, 'pending') !== false
            ? 'Final RFID microchip scan will be linked to your guardian profile at the handover bay.'
            : 'ISO 11784/11785 15-digit RFID transponder scanned and verified active by shelter intake.';
        $kitBodyHtml = '
          <div class="cert-frame">
            <div class="cert-kicker">ADOPTLY NATIONAL COMPANION REGISTRY • PHILIPPINES</div>
            <h2>Certificate of Microchip &amp; Guardian Transfer</h2>
            <p class="cert-sub">This certifies that the companion animal identified below is registered under the Adoptly Verified Shelter Network and assigned for custody transfer upon contract and fee completion.</p>
            <div class="chip-banner">
              <span>REGISTERED RFID / MICROCHIP ID</span>
              <strong>' . htmlspecialchars($microchipDisplay) . '</strong>
            </div>
            <p class="muted center">' . htmlspecialchars($chipNote) . '</p>
            <div class="grid-2" style="margin-top:18px;">
              <div class="card">
                <h3>Registered Companion</h3>
                <dl class="kv">
                  <div><dt>Name</dt><dd>' . htmlspecialchars($petTarget) . '</dd></div>
                  <div><dt>Species &amp; Breed</dt><dd>' . htmlspecialchars($petSpecies . ' • ' . $petBreedLabel) . '</dd></div>
                  <div><dt>Sex / Status</dt><dd>' . htmlspecialchars($sexStatusLabel) . '</dd></div>
                  <div><dt>Coat / Size</dt><dd>' . htmlspecialchars($petCoatDisplay . ' • ' . $petSizeDisplay) . '</dd></div>
                </dl>
              </div>
              <div class="card">
                <h3>Registered Primary Guardian</h3>
                <dl class="kv">
                  <div><dt>Guardian Name</dt><dd>' . htmlspecialchars($applicantName) . '</dd></div>
                  <div><dt>Registered Email</dt><dd>' . htmlspecialchars($loggedInUser) . '</dd></div>
                  <div><dt>Application Ref</dt><dd class="mono">' . htmlspecialchars($appRef) . '</dd></div>
                  <div><dt>Contract Doc ID</dt><dd class="mono">' . htmlspecialchars($sigDocId) . '</dd></div>
                  <div><dt>Pickup Station</dt><dd>' . htmlspecialchars($selectedHub['short_name']) . '</dd></div>
                </dl>
              </div>
            </div>
            <div class="card" style="margin-top:14px;">
              <h3>Lost-Pet Recovery &amp; Verification Instructions</h3>
              <ul class="bullet-list">
                <li>Keep your phone number and residential address up to date in your Adoptly Account Profile so any scanning veterinary clinic can reach you immediately.</li>
                <li>If ' . htmlspecialchars($petTarget) . ' ever goes missing, call the 24/7 Adoptly Care &amp; Recovery Helpline at <strong>+63 917 555 0199</strong> and quote Chip ID <strong class="mono">' . htmlspecialchars($microchipDisplay) . '</strong>.</li>
                <li>Bring a printed or digital copy of this certificate during shelter handover for final RFID wand verification.</li>
              </ul>
            </div>
          </div>';
    } elseif ($requestedKit === 'guide') {
        $kitTitle = 'The 3-3-3 Decompression & Transition Guide';
        $kitCode = 'CARE-333-' . $refShortCode;
        $kitFilename = "Adoptly_333_Guide_{$safePetSlug}_{$safeRefSlug}.html";
        $day3Tips = $isCat
            ? ['Set up a quiet single "safe room" with litter box, fresh water, hiding box, and scratching post.', 'Let ' . $petTarget . ' come to you on their own terms—avoid forcing cuddles or lifting during Day 1–3.', 'Keep resident pets behind closed doors initially so scent exchange happens gently under the doorway.']
            : ($isDog
                ? ['Establish a calm decompression corner with a crate/bed, water bowl, and minimal visitors.', 'Keep walks short and predictable on a secure harness/leash while ' . $petTarget . ' learns neighborhood sounds.', 'Start consistent potty breaks and quiet praise right away without overwhelming training drills.']
                : ['Place ' . $petTarget . '\'s enclosure in a draft-free, low-noise area away from loud appliances or sudden traffic.', 'Allow 48–72 hours of quiet acclimation before extended handling so stress hormones drop naturally.', 'Keep shelter bedding scent inside the habitat during the first few days for familiarity.']);
        $week3Tips = $isCat
            ? ['Gradually open one new room at a time once ' . $petTarget . ' eats, grooms, and uses the litter box confidently.', 'Build predictable feeding and interactive wand-play times morning and evening.', 'Begin supervised visual introductions with resident pets using baby gates or cracked doors.']
            : ($isDog
                ? ['Introduce steady meal, walk, and rest schedules so ' . $petTarget . ' knows what to expect every day.', 'Begin positive-reinforcement basic cues (name recall, sit, stay) in 5-minute sessions.', 'Monitor energy levels and gradually introduce safe enrichment toys or puzzle feeders.']
                : ['Expand supervised enrichment time and gentle hand-feeding treats to build positive trust.', 'Watch appetite, droppings, and grooming habits daily to establish your pet\'s normal baseline.', 'Book your complimentary 14-day vet checkup using code ' . $vetVoucherCode . '.']);
        $month3Tips = [
            $petTarget . ' now recognizes your household as home and shows their full, relaxed personality.',
            'Continue consistent enrichment, gentle positive reinforcement, and annual preventive vet checkups.',
            'Keep Adoptly\'s 24/7 Care Helpline (+63 917 555 0199) saved whenever you need post-adoption behavioral advice.',
        ];
        $renderList = static function (array $items): string {
            $out = '<ul class="bullet-list">';
            foreach ($items as $it) {
                $out .= '<li>' . htmlspecialchars($it) . '</li>';
            }
            return $out . '</ul>';
        };
        $kitBodyHtml = '
          <p class="intro-text">Prepared for <strong>' . htmlspecialchars($applicantName) . '</strong> welcoming <strong>' . htmlspecialchars($petTarget) . '</strong> (' . htmlspecialchars($petSpecies . ' • ' . $petBreedLabel) . '). Every newly adopted companion adjusts at their own pace—use the 3-3-3 rule as a compassionate roadmap.</p>
          <div class="phase-grid">
            <div class="card phase-card">
              <div class="phase-badge">PHASE 1 • FIRST 3 DAYS</div>
              <h3>Decompress &amp; Feel Safe</h3>
              <p class="muted">Your new pet may feel overwhelmed, shy, or extra sleepy as shelter stress fades.</p>
              ' . $renderList($day3Tips) . '
            </div>
            <div class="card phase-card">
              <div class="phase-badge">PHASE 2 • FIRST 3 WEEKS</div>
              <h3>Learn the Routine</h3>
              <p class="muted">Confidence builds as feeding times, household rhythms, and house rules become familiar.</p>
              ' . $renderList($week3Tips) . '
            </div>
            <div class="card phase-card">
              <div class="phase-badge">PHASE 3 • FIRST 3 MONTHS</div>
              <h3>True Bond &amp; Home Trust</h3>
              <p class="muted">Deep emotional security forms and your companion settles fully into family life.</p>
              ' . $renderList($month3Tips) . '
            </div>
          </div>
          <div class="highlight-box">
            <div>
              <strong>Post-Adoption Support Included</strong>
              <p>If ' . htmlspecialchars($petTarget) . ' shows prolonged appetite loss (&gt;48 hrs) or adjustment anxiety, contact our shelter behavior counselors anytime.</p>
            </div>
            <div class="voucher-code">+63 917 555 0199</div>
          </div>';
    } else {
        $kitTitle = 'Starter Nutrition & Diet Transition Schedule';
        $kitCode = 'NUTR-PLAN-' . $refShortCode;
        $kitFilename = "Adoptly_Nutrition_Schedule_{$safePetSlug}_{$safeRefSlug}.html";
        if ($isCat) {
            $mealAm = '1/3 cup dry feline kibble + 1–2 tbsp wet food (7:30 AM)';
            $mealPm = '1/3 cup dry feline kibble + 1–2 tbsp wet food (6:30 PM)';
            $hydrationNote = 'Keep fresh filtered water in a wide ceramic/stainless bowl away from the litter box; wet food boosts daily hydration.';
            $avoidFoods = 'Onions, garlic, chocolate, grapes/raisins, caffeine, lilies (highly toxic to cats), cow\'s milk, cooked bones, xylitol.';
        } elseif ($isDog) {
            $mealAm = '1/2 to 1 cup complete canine kibble scaled to body weight (7:30 AM)';
            $mealPm = '1/2 to 1 cup complete canine kibble scaled to body weight (6:00 PM)';
            $hydrationNote = 'Provide unlimited clean water throughout the day, especially after walks or warm Manila afternoons.';
            $avoidFoods = 'Chocolate, grapes/raisins, onions, garlic, xylitol (sugar-free gum), macadamia nuts, alcohol, cooked poultry bones.';
        } elseif ($isRabbit) {
            $mealAm = 'Unlimited Timothy Hay + 1/4 cup high-fiber rabbit pellets + leafy greens (8:00 AM)';
            $mealPm = 'Fresh hay refill + 1 cup rabbit-safe dark leafy greens (romaine, cilantro, bok choy) (6:00 PM)';
            $hydrationNote = 'Provide fresh water in a heavy ceramic bowl (preferred over bottles) refreshed twice daily.';
            $avoidFoods = 'Iceberg lettuce, chocolate, onions, garlic, avocado, bread/pasta, high-sugar fruits in excess.';
        } elseif ($isBird) {
            $mealAm = '2 tbsp formulated avian pellets + finely chopped fresh vegetables (7:30 AM)';
            $mealPm = 'Remove perishable veggies after 3 hrs; refresh pellets & limited seed treat (5:00 PM)';
            $hydrationNote = 'Change drinking and bathing water at least twice daily; wash bowls with mild hot water.';
            $avoidFoods = 'Avocado (highly toxic), chocolate, caffeine, alcohol, onions, garlic, apple seeds, salty/fried human foods.';
        } else {
            $mealAm = 'Measured species-appropriate starter pellets + small fresh safe produce portion (8:00 AM)';
            $mealPm = 'Evening pellet refresh & enrichment foraging portion (6:00 PM)';
            $hydrationNote = 'Ensure clean, room-temperature drinking water is checked and refreshed daily.';
            $avoidFoods = 'Chocolate, caffeine, onions, garlic, avocado, sugary/salty processed snacks, and unwashed produce.';
        }
        $kitBodyHtml = '
          <div class="card">
            <h3>Recommended Starter Formula for ' . htmlspecialchars($petTarget) . '</h3>
            <dl class="kv">
              <div><dt>Assigned Plan</dt><dd><strong>' . htmlspecialchars($nutritionSubtitle) . '</strong></dd></div>
              <div><dt>Pet Profile</dt><dd>' . htmlspecialchars($petSpecies . ' • ' . $petBreedLabel . ' • ' . $petAgeDisplay) . '</dd></div>
              <div><dt>Morning Feeding</dt><dd>' . htmlspecialchars($mealAm) . '</dd></div>
              <div><dt>Evening Feeding</dt><dd>' . htmlspecialchars($mealPm) . '</dd></div>
              <div><dt>Hydration Guidance</dt><dd>' . htmlspecialchars($hydrationNote) . '</dd></div>
            </dl>
          </div>
          <div class="card">
            <h3>7-Day Gentle Food Transition Chart</h3>
            <p class="muted" style="margin-bottom:10px;">Switching foods abruptly can cause tummy upset. Blend your shelter starter pack gradually if transitioning to a new brand:</p>
            <table>
              <thead><tr><th>Transition Days</th><th>Current Shelter Food</th><th>New Home Food</th><th>Observation Checklist</th></tr></thead>
              <tbody>
                <tr><td><strong>Days 1 – 2</strong></td><td>75%</td><td>25%</td><td>Confirm normal appetite &amp; steady hydration</td></tr>
                <tr><td><strong>Days 3 – 4</strong></td><td>50%</td><td>50%</td><td>Check stool consistency and energy levels</td></tr>
                <tr><td><strong>Days 5 – 6</strong></td><td>25%</td><td>75%</td><td>Maintain consistent feeding times &amp; calm eating spot</td></tr>
                <tr><td><strong>Day 7+</strong></td><td>0%</td><td>100%</td><td>Full transition complete — adjust portions with your vet if needed</td></tr>
              </tbody>
            </table>
          </div>
          <div class="warn-box">
            <strong>Foods to Strictly Avoid (' . htmlspecialchars($petSpecies) . ' Safety):</strong>
            <p>' . htmlspecialchars($avoidFoods) . '</p>
          </div>';
    }

    $downloadActionUrl = 'Dashboard_successfulApplication.php' . $appQuery . '&kit=' . rawurlencode($requestedKit) . '&download=1';
    $standaloneHtml = '<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>' . htmlspecialchars($kitTitle . ' — ' . $petTarget . ' | Adoptly') . '</title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; padding: 28px 18px 48px; background: #f4f5f7; color: #1f2937; font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; line-height: 1.5; }
  .toolbar { max-width: 840px; margin: 0 auto 16px; display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
  .toolbar-actions { display: flex; gap: 8px; flex-wrap: wrap; }
  .btn { display: inline-flex; align-items: center; gap: 6px; padding: 9px 14px; border-radius: 10px; font-size: 13px; font-weight: 700; text-decoration: none; cursor: pointer; border: 1px solid #d1d5db; background: #fff; color: #1f2937; }
  .btn-primary { background: #E05A4F; border-color: #E05A4F; color: #fff; }
  .btn:hover { opacity: 0.92; }
  .sheet { max-width: 840px; margin: 0 auto; background: #fff; border: 1px solid #e5e7eb; border-radius: 18px; overflow: hidden; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06); }
  .sheet-head { background: #1F1F1F; color: #fff; padding: 24px 28px; display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
  .brand-tag { display: inline-block; background: #E05A4F; color: #fff; font-size: 10px; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; padding: 3px 8px; border-radius: 999px; margin-bottom: 8px; }
  .sheet-head h1 { margin: 0; font-size: 22px; line-height: 1.25; }
  .sheet-head p { margin: 4px 0 0; font-size: 12px; color: #d1d5db; }
  .doc-meta { text-align: right; font-size: 11px; color: #cbd5e1; }
  .doc-meta strong { display: block; color: #fff; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; margin-bottom: 2px; }
  .sheet-body { padding: 26px 28px; display: flex; flex-direction: column; gap: 16px; }
  .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; }
  .phase-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; }
  .card { border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; background: #fafafa; }
  .card h3 { margin: 0 0 10px; font-size: 13px; text-transform: uppercase; letter-spacing: 0.05em; color: #111827; }
  .kv { margin: 0; display: flex; flex-direction: column; gap: 7px; }
  .kv > div { display: flex; justify-content: space-between; gap: 10px; font-size: 12.5px; border-bottom: 1px dashed #e5e7eb; padding-bottom: 5px; }
  .kv > div:last-child { border-bottom: none; padding-bottom: 0; }
  .kv dt { color: #6b7280; }
  .kv dd { margin: 0; font-weight: 600; color: #111827; text-align: right; }
  .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
  .pill { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 10.5px; font-weight: 700; background: #e5e7eb; color: #374151; }
  .pill.ok { background: #dcfce7; color: #166534; }
  table { width: 100%; border-collapse: collapse; font-size: 12.5px; background: #fff; border-radius: 8px; overflow: hidden; }
  th, td { text-align: left; padding: 9px 10px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
  th { background: #f3f4f6; font-size: 11px; text-transform: uppercase; letter-spacing: 0.04em; color: #4b5563; }
  .highlight-box { display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap; border: 1.5px solid #E05A4F; background: #FFF5F4; border-radius: 12px; padding: 16px 18px; }
  .highlight-box p { margin: 4px 0 0; font-size: 12px; color: #4b5563; }
  .voucher-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 15px; font-weight: 800; background: #1F1F1F; color: #fff; padding: 8px 14px; border-radius: 8px; white-space: nowrap; }
  .cert-frame { border: 2px double #cbd5e1; border-radius: 14px; padding: 22px; background: #fff; }
  .cert-kicker { text-align: center; font-size: 11px; font-weight: 800; letter-spacing: 0.12em; color: #E05A4F; }
  .cert-frame h2 { text-align: center; margin: 6px 0; font-size: 20px; color: #111827; }
  .cert-sub { text-align: center; font-size: 12.5px; color: #4b5563; max-width: 620px; margin: 0 auto 16px; }
  .chip-banner { text-align: center; background: #1F1F1F; color: #fff; padding: 14px; border-radius: 10px; max-width: 420px; margin: 0 auto 8px; }
  .chip-banner span { display: block; font-size: 10px; letter-spacing: 0.1em; color: #9ca3af; }
  .chip-banner strong { display: block; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 18px; margin-top: 3px; letter-spacing: 0.04em; }
  .phase-badge { display: inline-block; font-size: 10px; font-weight: 800; color: #E05A4F; background: #FFE1DD; padding: 3px 8px; border-radius: 999px; margin-bottom: 8px; }
  .bullet-list { margin: 8px 0 0; padding-left: 18px; font-size: 12.5px; color: #374151; }
  .bullet-list li { margin-bottom: 6px; }
  .intro-text { margin: 0; font-size: 13px; color: #374151; }
  .muted { font-size: 12px; color: #6b7280; margin: 0; }
  .center { text-align: center; }
  .warn-box { border: 1px solid #fecaca; background: #fef2f2; color: #991b1b; border-radius: 12px; padding: 14px 16px; font-size: 12.5px; }
  .warn-box p { margin: 4px 0 0; }
  .card.compact { padding: 12px 14px; }
  .card.compact h3 { margin: 0 0 7px; font-size: 11.5px; }
  .card.compact .kv { gap: 5px; }
  .card.compact .kv > div { font-size: 11.5px; padding-bottom: 4px; }
  .covenant-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
  .covenant-item { border: 1px solid #e5e7eb; background: #fafafa; border-radius: 9px; padding: 9px 10px; }
  .covenant-item strong { display: block; font-size: 9.5px; letter-spacing: 0.05em; color: #E05A4F; margin-bottom: 3px; }
  .covenant-item span { display: block; font-size: 10.5px; color: #4b5563; line-height: 1.35; }
  .legal-p { margin: 0 0 7px; font-size: 11.5px; line-height: 1.48; color: #374151; }
  .sig-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
  .sig-kicker { font-size: 9.5px; font-weight: 800; letter-spacing: 0.06em; color: #6b7280; text-transform: uppercase; }
  .sig-name { font-size: 13px; font-weight: 700; color: #111827; margin-top: 2px; }
  .sig-box { background: #fff; border: 1px solid #e5e7eb; border-radius: 9px; padding: 10px; min-height: 76px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px; }
  .sig-stamp { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 9px; color: #9ca3af; letter-spacing: 0.05em; text-transform: uppercase; }
  .sig-meta { margin-top: 7px; display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap; font-size: 10px; color: #4b5563; }
  .avoid-break { break-inside: avoid; page-break-inside: avoid; }
  .sheet-foot { border-top: 1px solid #e5e7eb; padding: 12px 24px; background: #f9fafb; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 10px; font-size: 10.5px; color: #6b7280; break-inside: avoid; page-break-inside: avoid; }
  @page { size: A4 portrait; margin: 10mm; }
  @media print {
    html, body { background: #fff !important; padding: 0 !important; margin: 0 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .toolbar { display: none !important; }
    .sheet { border: 1px solid #e5e7eb; box-shadow: none; border-radius: 10px; max-width: 100%; overflow: visible; }
    .sheet-head { padding: 16px 20px; }
    .sheet-head h1 { font-size: 18px; }
    .sheet-body { padding: 14px 18px; gap: 11px; }
    .card, .highlight-box, .warn-box, .cert-frame, .avoid-break, tr { break-inside: avoid; page-break-inside: avoid; }
    .grid-2 { grid-template-columns: 1fr 1fr !important; gap: 10px; }
    .covenant-grid { grid-template-columns: repeat(4, 1fr) !important; gap: 7px; }
  }
</style>
</head>
<body>
  <div class="toolbar">
    <span style="font-size:12px;font-weight:700;color:#4b5563;">' . ($requestedKit === 'contract' ? 'Adoptly Certified Legal Contract • 1-Page Print &amp; Offline Ready' : 'Adoptly Welcome Home Digital Kit • Offline Ready') . '</span>
    <div class="toolbar-actions">
      <button type="button" class="btn btn-primary" onclick="window.print()">Print / Save as PDF</button>
      ' . (!$isDownloadKit ? '<a class="btn" href="' . htmlspecialchars($downloadActionUrl) . '">Download Copy (.html)</a>' : '') . '
    </div>
  </div>
  <article class="sheet">
    <header class="sheet-head">
      <div>
        <span class="brand-tag">' . ($requestedKit === 'contract' ? 'Adoptly Certified Legal Document' : 'Adoptly Welcome Home Digital Kit') . '</span>
        <h1>' . htmlspecialchars($kitTitle) . '</h1>
        <p>Prepared for ' . htmlspecialchars($applicantName) . ' • Companion: ' . htmlspecialchars($petTarget) . ' (' . htmlspecialchars($petSpecies) . ')</p>
      </div>
      <div class="doc-meta">
        <strong>' . htmlspecialchars($kitCode) . '</strong>
        <div>Ref: ' . htmlspecialchars($appRef) . '</div>
        <div>Generated: ' . htmlspecialchars($docGeneratedAt) . '</div>
      </div>
    </header>
    <div class="sheet-body">' . $kitBodyHtml . '</div>
    <footer class="sheet-foot">
      <span>' . htmlspecialchars($shelterLocationDisplay) . ' • Coordinator: ' . htmlspecialchars($reviewerName) . '</span>
      <span>24/7 Care Helpline: +63 917 555 0199 • Handover Window: ' . htmlspecialchars($estHandoverLabel) . '</span>
    </footer>
  </article>
</body>
</html>';

    header('Content-Type: text/html; charset=UTF-8');
    if ($isDownloadKit) {
        header('Content-Disposition: attachment; filename="' . $kitFilename . '"');
    }
    echo $standaloneHtml;
    exit;
}

$profileData = db_get_user_profile_data($loggedInUser);
$notifReadAt = strtotime((string)($profileData['notification_read_at'] ?? '')) ?: 0;
$unreadNotifCount = 0;
foreach ($userApps as $uApp) {
    $uTs = strtotime((string)($uApp['updated_at'] ?? ($uApp['created_at'] ?? ''))) ?: 0;
    if ($uTs > $notifReadAt) {
        $unreadNotifCount++;
    }
}
$notifBadgeCount = $unreadNotifCount > 0 ? $unreadNotifCount : count($userApps);

$stepProfileDone = adoption_flow_is_complete('profile');
$stepAdoptionDone = adoption_flow_is_complete('adoption');
$stepHouseholdDone = adoption_flow_is_complete('household');
$stepSecurityDone = adoption_flow_is_complete('security');
$stepRequirementsDone = adoption_flow_is_complete('requirements');

?>
<!DOCTYPE html><html class="scroll-smooth" lang="en"><head>
<meta charset="utf-8">
<meta content="width=device-width, initial-scale=1.0" name="viewport">
<title>Adoptly - Adoption Finalization &amp; Custody Settlement</title>
<!-- Google Fonts: Poppins -->
<link href="assets/vendor/fonts/fonts.css" rel="stylesheet">
<!-- Tailwind CSS CDN with plugins -->
<script src="assets/vendor/tailwindcss.js"></script>
<!-- Tailwind Configuration -->
<script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            brand: {
              coral: '#E05A4F',
              'coral-hover': '#CC4B40',
              'coral-light': '#FFE1DD',
              'coral-soft': '#FFF5F4',
              beige: '#F7E9D7',
              dark: '#1F1F1F',
              gray: '#F2F2F2',
              card: '#FFFFFF',
              green: '#4CAF50',
              'green-light': '#E8F5E9'
            }
          },
          fontFamily: {
            poppins: ['Poppins', 'sans-serif'],
          },
          boxShadow: {
            'subtle': '0 2px 10px rgba(0, 0, 0, 0.04)',
            'elevated': '0 8px 25px -4px rgba(224, 90, 79, 0.12), 0 4px 10px -2px rgba(0, 0, 0, 0.03)'
          }
        }
      }
    }
  </script>
<style data-purpose="typography">
    body {
      font-family: 'Poppins', sans-serif;
      background-color: #F4F5F7;
      color: #1F1F1F;
      -webkit-font-smoothing: antialiased;
    }
  </style>
<style data-purpose="scrollbar">
    /* Subtle custom scrollbar for legal terms container */
    .custom-scroll::-webkit-scrollbar {
      width: 5px;
    }
    .custom-scroll::-webkit-scrollbar-track {
      background: #F1F1F1;
      border-radius: 8px;
    }
    .custom-scroll::-webkit-scrollbar-thumb {
      background: #D4D4D8;
      border-radius: 8px;
    }
    .custom-scroll::-webkit-scrollbar-thumb:hover {
      background: #A1A1AA;
    }
    dialog:modal {
      overscroll-behavior: contain;
    }
    dialog::backdrop {
      background-color: rgba(15, 23, 42, 0.55);
      backdrop-filter: blur(2px);
      overflow: hidden;
      overscroll-behavior: contain;
    }
    .copy-status {
      opacity: 0;
      transition: opacity 0.15s ease;
    }
    .copy-status[data-visible="true"] {
      opacity: 1;
    }
    #copyHubAddressBtn .icon-check {
      display: none;
    }
    #copyHubAddressBtn[data-copied] .icon-copy {
      display: none;
    }
    #copyHubAddressBtn[data-copied] .icon-check {
      display: inline-block;
    }
    #printableContractSheet {
      display: none;
    }
    @page {
      size: A4 portrait;
      margin: 10mm;
    }
    @media print {
      html, body {
        background: #ffffff !important;
        margin: 0 !important;
        padding: 0 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
      }
      /* Mode A: Clean 1-Sheet Certified Adoption Contract Only */
      body.print-contract-only > *:not(#printableContractSheet) {
        display: none !important;
      }
      body.print-contract-only #printableContractSheet {
        display: block !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
      }
      /* Mode B: Full Dashboard Print — Part-by-Part Pagination (Zero Mid-Card Cuts) */
      #navbar-placeholder,
      #footer-placeholder,
      [data-purpose="breadcrumbs"],
      [data-purpose="user-navigation-menu"],
      dialog,
      #liveSignoffCalloutBar,
      .no-print {
        display: none !important;
      }
      main {
        max-width: 100% !important;
        width: 100% !important;
        padding: 0 !important;
        margin: 0 !important;
      }
      [data-purpose="adoption-steps-workflow"] {
        grid-column: 1 / -1 !important;
        width: 100% !important;
      }
      main section,
      [data-purpose="pipeline-workflow"],
      [data-purpose="pipeline-workflow"] .grid > div,
      [data-purpose="approval-hero"],
      #step-contract,
      #step-contract .rounded-2xl,
      #step-contract .rounded-xl,
      #step-payment,
      #step-payment .grid > div,
      #step-logistics,
      #step-kit,
      #step-kit .grid > div,
      .print-keep-together {
        break-inside: avoid !important;
        page-break-inside: avoid !important;
      }
      [data-purpose="pipeline-workflow"] .grid {
        grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
        gap: 10px !important;
      }
      #step-contract .max-h-56 {
        max-height: none !important;
        overflow: visible !important;
      }
    }
  </style>
</head>
<body class="bg-[#F4F5F7] text-[#1F1F1F] min-h-screen flex flex-col antialiased">
<div id="navbar-placeholder"></div>
<!-- BEGIN: BreadcrumbNavigation -->
<section class="max-w-7xl mx-auto w-full px-4 sm:px-6 lg:px-8 pt-6 pb-2" data-purpose="breadcrumbs">
<nav class="flex text-xs font-medium text-gray-500 space-x-2">
<a class="hover:text-brand-dark transition-colors" href="Welcome_page.php">Home</a>
<span class="">/</span>
<a class="hover:text-brand-dark transition-colors" href="Dashboard_userProfile.php<?= htmlspecialchars($appQuery) ?>">Dashboard</a>
<span class="">/</span>
<span class="text-brand-dark font-semibold">Final Approval &amp; Custody Settlement</span>
</nav>
</section>
<!-- END: BreadcrumbNavigation -->
<!-- BEGIN: MainContent -->
<main class="max-w-7xl mx-auto w-full px-4 sm:px-6 lg:px-8 py-4 flex-grow space-y-6">
<!-- BEGIN: HeroApprovalCard -->
<section class="bg-white rounded-2xl border border-gray-200 p-6 md:p-8 shadow-subtle relative overflow-hidden" data-purpose="approval-hero">
<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
<!-- Left Hero Text & Badges -->
<div class="max-w-3xl space-y-4">
<!-- Status Badge Row -->
<div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
<span class="<?= $isFinalized ? 'bg-brand-green' : 'bg-brand-coral' ?> text-white px-3 py-1 rounded-full flex items-center gap-1.5">
<span class="w-1.5 h-1.5 rounded-full bg-white <?= $isFinalized ? '' : 'animate-pulse' ?>"></span>
              <?= $isFinalized ? 'STAGE 03 • ADOPTION FINALIZED' : ($isContractPendingStatus ? 'STAGE 03 • CONTRACT SIGNING' : 'STAGE 03 • FINAL APPROVAL') ?>
            </span>
<span class="border border-brand-green bg-brand-green-light text-brand-green px-3 py-1 rounded-full flex items-center gap-1">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
<path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>
              <?= $isFinalized ? 'CUSTODY TRANSFERRED' : ($isContractPendingStatus ? 'MEET & GREET PASSED' : 'OFFICIALLY APPROVED') ?>
            </span>
<?php if ($isFinalized): ?>
<span class="bg-emerald-100 text-emerald-800 px-3 py-1 rounded-full">
              All Steps Complete
            </span>
<?php elseif ($bothStepsSubmitted): ?>
<span class="bg-emerald-100 text-emerald-800 px-3 py-1 rounded-full">
              Contract &amp; Proof Submitted • Awaiting Handover
            </span>
<?php elseif ($isContractSigned): ?>
<span class="bg-amber-100 text-amber-800 px-3 py-1 rounded-full">
              1 Step Remaining: Fee Settlement
            </span>
<?php elseif ($hasSubmittedPayment): ?>
<span class="bg-amber-100 text-amber-800 px-3 py-1 rounded-full">
              1 Step Remaining: Sign Contract
            </span>
<?php else: ?>
<span class="bg-brand-coral-light text-brand-coral px-3 py-1 rounded-full">
              Action Required Today
            </span>
<?php endif; ?>
</div>
<!-- Hero Heading -->
<h1 class="text-2xl sm:text-3xl md:text-4xl font-bold text-brand-dark tracking-tight leading-tight">
            <?php if ($isFinalized): ?>
              Congratulations, <?= htmlspecialchars($firstName) ?>! Your Adoption of <span class="text-brand-coral underline decoration-brand-coral/30 underline-offset-4"><?= htmlspecialchars($petTarget) ?></span> is Finalized!
            <?php else: ?>
              Congratulations, <?= htmlspecialchars($firstName) ?>! You're Approved to Adopt <span class="text-brand-coral underline decoration-brand-coral/30 underline-offset-4"><?= htmlspecialchars($petTarget) ?>!</span>
            <?php endif; ?>
</h1>
<!-- Hero Subtext -->
<p class="text-gray-600 text-sm md:text-base leading-relaxed">
            <?php if ($isFinalized): ?>
              Your adoption contract and custody transfer for <?= htmlspecialchars($petTarget) ?> have been finalized by <?= htmlspecialchars($shelterLocationDisplay) ?>. Keep your certified dossier and digital welcome kit below for your records.
            <?php elseif ($bothStepsSubmitted): ?>
              Your digital adoption contract and payment proof are recorded on the shelter ledger. Shelter officers at <?= htmlspecialchars($shelterLocationDisplay) ?> are completing final handover verification.
            <?php else: ?>
              Your Meet &amp; Greet was confirmed as an ideal mutual match. Execute your digital contract and finalize the shelter fee settlement below to unlock <?= htmlspecialchars($petTarget) ?>'s certified medical dossier and schedule fast-track handover pickup.
            <?php endif; ?>
          </p>
</div>
<!-- Right Pet Mini Card -->
<div class="w-full lg:w-80 bg-stone-50 border border-gray-200 rounded-xl p-3.5 flex items-center gap-4 shrink-0 shadow-sm hover:border-brand-coral/40 transition-colors">
<div class="relative w-20 h-20 rounded-lg overflow-hidden bg-gray-200 shrink-0 border border-gray-100">
<img alt="<?= htmlspecialchars($petTarget) ?>" class="w-full h-full object-cover" loading="lazy" decoding="async" src="<?= htmlspecialchars($petPhotoUrl) ?>" onerror="this.onerror=null;this.src='<?= htmlspecialchars($fallbackPetPhoto) ?>';">
<span class="absolute bottom-1 right-1 bg-black/60 text-white text-[9px] font-bold px-1 rounded uppercase">Photo</span>
</div>
<div class="flex-1 min-w-0">
<div class="flex items-center justify-between">
<h2 class="text-sm font-bold text-brand-dark truncate"><?= htmlspecialchars($petTarget) ?> <span class="text-xs font-normal text-brand-coral ml-1"><?= htmlspecialchars($appRef) ?></span></h2>
<svg class="w-4 h-4 text-brand-green shrink-0" fill="currentColor" viewBox="0 0 20 20">
<path clip-rule="evenodd" d="M6.267 3.455a3.066 3.066 0 001.745-.723 3.066 3.066 0 013.976 0 3.066 3.066 0 001.745.723 3.066 3.066 0 012.812 2.812c.051.643.304 1.254.723 1.745a3.066 3.066 0 010 3.976 3.066 3.066 0 00-.723 1.745 3.066 3.066 0 01-2.812 2.812 3.066 3.066 0 00-1.745.723 3.066 3.066 0 01-3.976 0 3.066 3.066 0 00-1.745-.723 3.066 3.066 0 01-2.812-2.812 3.066 3.066 0 00-.723-1.745 3.066 3.066 0 010-3.976 3.066 3.066 0 00.723-1.745 3.066 3.066 0 012.812-2.812zm7.44 5.252a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" fill-rule="evenodd"></path>
</svg>
</div>
<p class="text-[11px] font-semibold <?= ($isFinalized || $bothStepsSubmitted) ? 'text-brand-green' : 'text-brand-coral' ?> mt-0.5 flex items-center">
<span class="w-1.5 h-1.5 rounded-full <?= ($isFinalized || $bothStepsSubmitted) ? 'bg-brand-green' : 'bg-brand-coral' ?> mr-1"></span> <?= $isFinalized ? 'Stage 03 • Adoption Finalized' : ($bothStepsSubmitted ? 'Stage 03 • Pending Handover' : 'Stage 03 • Ready for Departure') ?>
            </p>
<p class="text-[11px] text-gray-500 mt-1">Est. Handover: <strong class="text-brand-dark"><?= htmlspecialchars($estHandoverLabel) ?></strong></p>
</div>
</div>
</div>
</section>
<!-- END: HeroApprovalCard -->
<!-- BEGIN: PipelineProgressTracker -->
<section class="bg-white rounded-2xl border border-gray-200 p-6 shadow-subtle space-y-4" data-purpose="pipeline-workflow">
<div class="flex flex-col sm:flex-row sm:items-center justify-between pb-2 border-b border-gray-100 gap-2">
<div class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">
          SEQUENTIAL PIPELINE WORKFLOW — <span class="text-brand-dark font-bold">Application Progress Tracker</span>
</div>
<div class="text-xs font-semibold text-gray-600 flex items-center gap-1.5 bg-gray-50 px-3 py-1 rounded-md border border-gray-200">
<svg class="w-4 h-4 text-brand-coral" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
<path d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>
          Target Handover: <span class="text-brand-dark font-bold"><?= htmlspecialchars($estHandoverLabel) ?></span>
</div>
</div>
<!-- 3 Workflow Steps Grid -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
<!-- Step 1 (Completed) -->
<div class="bg-stone-50 border border-gray-200 rounded-xl p-4 flex flex-col justify-between hover:bg-stone-100 transition-colors">
<div>
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold text-gray-500 uppercase">STEP 01</span>
<span class="text-[10px] font-bold text-brand-green bg-brand-green-light border border-brand-green/30 px-2 py-0.5 rounded-full flex items-center gap-1">
<svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                COMPLETED
              </span>
</div>
<h3 class="text-sm font-bold text-brand-dark mt-2">1. Application Submitted</h3>
<p class="text-xs text-gray-500 mt-0.5">Submitted <?= htmlspecialchars($submittedDateLabel) ?> • Screening Cleared</p>
</div>
<div class="mt-4 pt-2 border-t border-gray-200">
<a class="text-xs font-semibold text-brand-coral hover:text-brand-coral-hover inline-flex items-center gap-1" href="Dashboard_applicationReview.php<?= htmlspecialchars($appQuery) ?>">
              Review Dossier →
            </a>
</div>
</div>
<!-- Step 2 (Completed) -->
<div class="bg-stone-50 border border-gray-200 rounded-xl p-4 flex flex-col justify-between hover:bg-stone-100 transition-colors">
<div>
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold text-gray-500 uppercase">STEP 02</span>
<span class="text-[10px] font-bold text-brand-green bg-brand-green-light border border-brand-green/30 px-2 py-0.5 rounded-full flex items-center gap-1">
<svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                COMPLETED
              </span>
</div>
<h3 class="text-sm font-bold text-brand-dark mt-2">2. Meet &amp; Greet Session</h3>
<p class="text-xs text-gray-500 mt-0.5">Completed <?= htmlspecialchars($meetGreetDateLabel) ?> • Temperament Certified</p>
</div>
<div class="mt-4 pt-2 border-t border-gray-200">
<a class="text-xs font-semibold text-gray-600 hover:text-brand-coral transition-colors" href="Dashboard_MeetAndGreet.php<?= htmlspecialchars($appQuery) ?>&amp;view=history">Ref <?= htmlspecialchars($appRef) ?> Sign-off →</a>
</div>
</div>
<!-- Step 3 (Current Stage / Submitted / Finalized) -->
<div class="bg-brand-dark text-white rounded-xl p-4 flex flex-col justify-between shadow-elevated border-2 <?= ($isFinalized || $bothStepsSubmitted) ? 'border-brand-green' : 'border-brand-coral' ?> relative overflow-hidden">
<div class="absolute -right-6 -bottom-6 w-24 h-24 <?= ($isFinalized || $bothStepsSubmitted) ? 'bg-brand-green/10' : 'bg-brand-coral/10' ?> rounded-full blur-xl pointer-events-none"></div>
<div>
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">STEP 03</span>
<?php if ($isFinalized): ?>
<span class="text-[10px] font-bold bg-brand-green text-white px-2 py-0.5 rounded-full flex items-center gap-1">
                ✓ FINALIZED
              </span>
<?php elseif ($bothStepsSubmitted): ?>
<span class="text-[10px] font-bold bg-brand-green text-white px-2 py-0.5 rounded-full flex items-center gap-1">
                ✓ SUBMITTED
              </span>
<?php else: ?>
<span class="text-[10px] font-bold bg-brand-coral text-white px-2 py-0.5 rounded-full flex items-center gap-1">
<span class="w-1.5 h-1.5 rounded-full bg-white animate-ping"></span>
                CURRENT STAGE
              </span>
<?php endif; ?>
</div>
<h3 class="text-sm font-bold text-white mt-2">3. <?= $isFinalized ? 'Adoption Finalized' : 'Ready for Adoption' ?></h3>
<p class="text-xs text-gray-300 mt-0.5">Digital agreement execution &amp; fee settlement</p>
</div>
<?php if ($isFinalized): ?>
<div class="mt-4 pt-2 border-t border-gray-800 flex items-center text-xs font-bold text-emerald-400 gap-1.5">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
            Custody Transfer Complete
          </div>
<?php elseif ($bothStepsSubmitted): ?>
<div class="mt-4 pt-2 border-t border-gray-800 flex items-center text-xs font-bold text-emerald-400 gap-1.5">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
            Submitted • Pending Shelter Handover
          </div>
<?php elseif ($isContractSigned): ?>
<div class="mt-4 pt-2 border-t border-gray-800 flex items-center text-xs font-bold text-amber-400 gap-1.5">
            Next Step: Submit Fee Settlement
          </div>
<?php elseif ($hasSubmittedPayment): ?>
<div class="mt-4 pt-2 border-t border-gray-800 flex items-center text-xs font-bold text-amber-400 gap-1.5">
            Next Step: Sign Adoption Contract
          </div>
<?php else: ?>
<div class="mt-4 pt-2 border-t border-gray-800 flex items-center text-xs font-bold text-brand-coral gap-1.5">
<svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
<path clip-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" fill-rule="evenodd"></path>
</svg>
            Action Required Today
          </div>
<?php endif; ?>
</div>
</div>
</section>
<!-- END: PipelineProgressTracker -->
<!-- BEGIN: TwoColumnLayout -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
<!-- BEGIN: LeftSidebar -->
<aside class="lg:col-span-3 space-y-4" data-purpose="user-navigation-menu">
<div class="bg-white rounded-2xl border border-gray-200 p-3 shadow-subtle">
<div class="px-3 pt-2 pb-3 border-b border-gray-100">
<h4 class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Navigation Menu</h4>
</div>
<nav class="mt-2 space-y-1 text-xs font-medium">
<!-- Personal Info -->
<a class="flex items-center justify-between px-3 py-2.5 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors" href="Resume_profile.php">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Personal Information
              </span>
<?php if ($stepProfileDone): ?>
<svg class="w-4 h-4 text-brand-green" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
<?php else: ?>
<span class="text-xs text-gray-400">&gt;</span>
<?php endif; ?>
</a>
<!-- Adoption Info -->
<a class="flex items-center justify-between px-3 py-2.5 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors" href="php/Adoption_information.php">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Adoption Information
              </span>
<?php if ($stepAdoptionDone): ?>
<svg class="w-4 h-4 text-brand-green" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
<?php else: ?>
<span class="text-xs text-gray-400">&gt;</span>
<?php endif; ?>
</a>
<!-- Household Info -->
<a class="flex items-center justify-between px-3 py-2.5 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors" href="Household.php">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Household Information
              </span>
<?php if ($stepHouseholdDone): ?>
<svg class="w-4 h-4 text-brand-green" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
<?php else: ?>
<span class="text-xs text-gray-400">&gt;</span>
<?php endif; ?>
</a>
<!-- Security -->
<a class="flex items-center justify-between px-3 py-2.5 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors" href="Security.php">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Security
              </span>
<?php if ($stepSecurityDone): ?>
<svg class="w-4 h-4 text-brand-green" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
<?php else: ?>
<span class="text-xs text-gray-400">&gt;</span>
<?php endif; ?>
</a>
<!-- Requirements & Eligibility -->
<a class="flex items-center justify-between px-3 py-2.5 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors" href="php/requirements.php">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Requirements &amp; Eligibility
              </span>
<?php if ($stepRequirementsDone): ?>
<svg class="w-4 h-4 text-brand-green" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
<?php else: ?>
<span class="text-xs text-gray-400">&gt;</span>
<?php endif; ?>
</a>
<!-- Active Dashboard -->
<a class="flex items-center justify-between px-3 py-2.5 rounded-lg bg-brand-coral text-white font-semibold shadow-sm" href="Dashboard_userProfile.php<?= htmlspecialchars($appQuery) ?>">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Dashboard
              </span>
<span class="w-2 h-2 rounded-full bg-white"></span>
</a>
<!-- Notifications -->
<a class="flex items-center justify-between px-3 py-2.5 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors" href="Dashboard_userProfile.php<?= htmlspecialchars($appQuery) ?>#notifications">
<span class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Notifications
              </span>
<span class="<?= $unreadNotifCount > 0 ? 'bg-slate-900 text-white' : 'bg-gray-100 text-gray-700' ?> font-bold px-2 py-0.5 rounded-full text-[10px]"><?= (int)$notifBadgeCount ?></span>
</a>
<!-- Sign Out -->
<div class="pt-2 border-t border-gray-100 mt-2">
<a class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-gray-500 hover:text-brand-coral hover:bg-stone-50 transition-colors" href="php/sign_out.php">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                Sign Out
              </a>
</div>
</nav>
</div>
<!-- Info / Compliance Callout -->
<div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-subtle space-y-2 text-xs">
<div class="flex items-center gap-2 text-brand-coral font-bold">
<svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
<path d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>
<span class="">Why Shelters Ask This</span>
</div>
<p class="text-gray-500 leading-relaxed text-[11px]">
            Shelters verify lease compliance and living spaces prior to meet-and-greets to prevent adoption returns and ensure safety compliance across certified rescue networks.
          </p>
</div>
</aside>
<!-- END: LeftSidebar -->
<!-- BEGIN: RightMainActions -->
<div class="lg:col-span-9 space-y-8" data-purpose="adoption-steps-workflow">
<!-- ==============================================
             SECTION 1: Digital Adoption Contract
             ============================================== -->
<!-- BEGIN: Section1Contract -->
<section class="bg-white rounded-2xl border border-gray-200 p-6 md:p-8 shadow-subtle space-y-6" id="step-contract">
<!-- Header and Badges -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between pb-4 border-b border-gray-100 gap-3">
<div>
<div class="flex items-center gap-2">
<h2 class="text-lg md:text-xl font-bold text-brand-dark">1. Digital Adoption Contract &amp; Legal Custody Agreement</h2>
<?php if ($isContractSigned): ?>
  <span class="bg-brand-green text-white text-[10px] font-bold px-2.5 py-0.5 rounded-full tracking-wider uppercase flex items-center gap-1">
    <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
    CONTRACT SIGNED &amp; EXECUTED
  </span>
<?php else: ?>
  <span class="bg-brand-coral text-white text-[10px] font-bold px-2.5 py-0.5 rounded-full tracking-wider uppercase">ACTION REQUIRED</span>
<?php endif; ?>
</div>
<p class="text-xs text-gray-500 mt-1">Binding legal transfer of responsibility under municipal animal protection ordinance.</p>
</div>
<div class="text-xs font-mono text-gray-500 bg-gray-50 border border-gray-200 px-3 py-1 rounded-md shrink-0">
  Doc ID: <span class="font-bold text-brand-dark"><?= htmlspecialchars($sigDocId) ?></span>
</div>
</div>

<?php if (!empty($signatureSuccessMsg)): ?>
  <div class="bg-emerald-50 border border-emerald-300 text-emerald-800 rounded-xl p-4 flex items-center gap-3 text-xs font-semibold">
    <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
    <span><?= htmlspecialchars($signatureSuccessMsg) ?></span>
  </div>
<?php endif; ?>

<?php if (!empty($signatureErrorMsg)): ?>
  <div class="bg-red-50 border border-red-200 text-red-600 rounded-xl p-4 flex items-center gap-3 text-xs font-semibold">
    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
    <span><?= htmlspecialchars($signatureErrorMsg) ?></span>
  </div>
<?php endif; ?>

<!-- 4 Policy Summary Badges -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
<div class="bg-stone-50 border border-gray-200 p-3 rounded-xl space-y-1">
<span class="text-[10px] font-bold text-brand-coral tracking-wide uppercase">NON-TRANSFERABLE</span>
<p class="text-gray-600 text-[11px] leading-tight">Custody cannot be rehomed without shelter authorization.</p>
</div>
<div class="bg-stone-50 border border-gray-200 p-3 rounded-xl space-y-1">
<span class="text-[10px] font-bold text-brand-coral tracking-wide uppercase">HUMANE STANDARD</span>
<p class="text-gray-600 text-[11px] leading-tight">Commitment to indoor boarding &amp; regular vet care.</p>
</div>
<div class="bg-stone-50 border border-gray-200 p-3 rounded-xl space-y-1">
<span class="text-[10px] font-bold text-brand-coral tracking-wide uppercase">SPAY/NEUTER</span>
<p class="text-gray-600 text-[11px] leading-tight">Completed and certified by <?= htmlspecialchars($shelterLocationDisplay) ?>.</p>
</div>
<div class="bg-stone-50 border border-gray-200 p-3 rounded-xl space-y-1">
<span class="text-[10px] font-bold text-brand-coral tracking-wide uppercase">RETURN GRACE POLICY</span>
<p class="text-gray-600 text-[11px] leading-tight">Guaranteed shelter intake acceptance at any time.</p>
</div>
</div>

<!-- Master Rescue Agreement Legal Text Box -->
<div class="bg-stone-50 border border-gray-200 rounded-xl p-4 md:p-5 font-mono text-xs text-gray-700 space-y-3 custom-scroll max-h-56 overflow-y-auto border-l-4 border-l-brand-coral">
<div class="flex items-center justify-between text-[11px] text-gray-400 font-sans pb-2 border-b border-gray-200">
<span class="font-bold tracking-wider uppercase">MASTER RESCUE AGREEMENT &amp; BILL OF CUSTODY (<?= htmlspecialchars($sigDocId) ?>)</span>
<span class="text-[10px] font-mono">SHA-256: <?= !empty($existingSig['hash']) ? htmlspecialchars(substr((string)$existingSig['hash'], 0, 16)) . '...' : 'Pending Execution' ?></span>
</div>
<p class="leading-relaxed">
<strong class="text-brand-dark font-semibold">PARTIES:</strong> This Agreement is executed between <span class="underline decoration-dotted font-medium"><?= htmlspecialchars($shelterLocationDisplay) ?></span> (hereafter "Shelter") and <span class="underline decoration-dotted font-medium"><?= htmlspecialchars($applicantName) ?></span> (Ref <?= htmlspecialchars($appRef) ?>, hereafter "Adopter").
</p>
<p class="leading-relaxed">
<strong class="text-brand-dark font-semibold">IDENTIFICATION:</strong> Companion named <strong class="text-brand-dark"><?= htmlspecialchars($petTarget) ?></strong>. Profile: <?= htmlspecialchars($ageWeightLabel) ?>, Microchip ID: <span class="font-bold text-brand-dark"><?= htmlspecialchars($microchipDisplay) ?></span>.
</p>
<p class="leading-relaxed">
<strong class="text-brand-dark font-semibold">TERMS:</strong> Adopter agrees to provide proper nourishment, humane shelter, medical treatment, and annual vaccination. Adopter confirms compliance with local leash, containment, and licensing laws. The Shelter holds rights of reclamation if gross negligence or abuse is formally reported.
</p>
</div>

<?php if ($isContractSigned): ?>
  <!-- Signed Certificate Verification Display -->
  <div class="bg-[#f0fdf4] border-2 border-emerald-400 rounded-2xl p-5 sm:p-6 space-y-5 print-keep-together">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-3.5 border-b border-emerald-200 gap-3">
      <div class="flex items-center gap-3">
        <div class="w-9 h-9 rounded-full bg-emerald-600 text-white flex items-center justify-center font-bold shrink-0">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
        </div>
        <div>
          <h4 class="text-sm font-bold text-gray-900">Cryptographically Signed &amp; Legally Executed</h4>
          <p class="text-[11px] text-gray-600 mt-0.5">Recorded on Adoptly Immutable Ledger &bull; RA 8792 (PH E-Commerce Act) Compliant</p>
        </div>
      </div>
      <span class="text-[11px] font-mono font-bold text-emerald-800 bg-emerald-100 px-3 py-1 rounded-md border border-emerald-300 shrink-0 self-start sm:self-center">
        VERIFIED ADOPTER SIGNATORY
      </span>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5 items-center">
      <!-- Signature Stamp Display -->
      <div class="bg-white rounded-xl border border-emerald-200 p-5 flex flex-col items-center justify-center min-h-[132px] shadow-xs">
        <span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-2.5">RECORDED DIGITAL SIGNATURE</span>
        <?php if (!empty($existingSig['signature']) && str_starts_with($existingSig['signature'], 'data:image')): ?>
          <img src="<?= htmlspecialchars($existingSig['signature']) ?>" class="max-h-16 max-w-[260px] object-contain" alt="Adopter Electronic Signature" />
        <?php else: ?>
          <span class="font-serif italic text-2xl font-bold text-gray-800"><?= htmlspecialchars($existingSig['name'] ?? $applicantName) ?></span>
        <?php endif; ?>
        <span class="text-[9px] font-mono text-gray-400 mt-2.5 uppercase">STAMP #ESIGN-<?= substr($existingSig['hash'] ?? '000000', 0, 8) ?></span>
      </div>

      <!-- Metadata Details -->
      <div class="space-y-2.5 text-xs font-mono">
        <div class="flex justify-between gap-3 py-1.5 border-b border-emerald-100">
          <span class="text-gray-500 font-sans">Legal Signatory:</span>
          <span class="font-bold text-gray-900 text-right"><?= htmlspecialchars($existingSig['name'] ?? $applicantName) ?></span>
        </div>
        <div class="flex justify-between gap-3 py-1.5 border-b border-emerald-100">
          <span class="text-gray-500 font-sans">Execution Timestamp:</span>
          <span class="font-bold text-gray-900 text-right"><?= date('M d, Y • g:i A', strtotime($existingSig['signed_at'] ?? 'now')) ?> PHT</span>
        </div>
        <div class="flex justify-between gap-3 py-1.5 border-b border-emerald-100">
          <span class="text-gray-500 font-sans">IP Address:</span>
          <span class="font-bold text-gray-900 text-right"><?= htmlspecialchars($existingSig['ip'] ?? '127.0.0.1') ?></span>
        </div>
        <div class="flex justify-between gap-3 py-1.5">
          <span class="text-gray-500 font-sans">SHA-256 Ledger Hash:</span>
          <span class="font-bold text-emerald-700 truncate max-w-[180px]" title="<?= htmlspecialchars($existingSig['hash'] ?? '') ?>">#<?= substr($existingSig['hash'] ?? '', 0, 16) ?>...</span>
        </div>
      </div>
    </div>

    <div class="pt-4 mt-1 flex flex-col sm:flex-row sm:items-center justify-between text-xs text-gray-600 gap-3.5 border-t border-emerald-200/80">
      <div class="flex items-center gap-2 text-emerald-800 font-medium leading-snug">
        <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
        <span>Contract recorded on shelter ledger. Shelter officers can now proceed to handover.</span>
      </div>
      <button id="openContractPrintDownloadBtn" type="button" class="no-print px-4 py-2 bg-white border border-emerald-300 hover:border-brand-coral hover:text-brand-coral rounded-xl text-gray-800 font-bold inline-flex items-center justify-center gap-2 self-start sm:self-auto shadow-xs transition-colors cursor-pointer whitespace-nowrap shrink-0">
        <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
        <span>Print / Download Contract</span>
      </button>
    </div>
  </div>
<?php else: ?>
  <!-- Live Sign-Off Callout Banner (Photo Transfer or Digital Sign Popup) -->
  <div id="liveSignoffCalloutBar" class="rounded-xl border <?= !empty($activeSignoffReq['active']) ? 'border-emerald-300 bg-emerald-50/80' : 'border-brand-coral/30 bg-brand-coral-soft' ?> p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
    <div class="flex items-start gap-3">
      <span class="mt-0.5 w-2.5 h-2.5 rounded-full <?= !empty($activeSignoffReq['active']) ? 'bg-emerald-500 animate-ping' : 'bg-brand-coral' ?> shrink-0"></span>
      <div class="text-xs">
        <div class="font-bold text-brand-dark">
          <?= !empty($activeSignoffReq['active'])
              ? ('Live Sign-Off Request from ' . htmlspecialchars((string)$activeSignoffReq['requested_by']) . ' (' . htmlspecialchars((string)$activeSignoffReq['contract_num']) . ')')
              : 'Sign Faster: Photo Signature Transfer or Digital E-Sign' ?>
        </div>
        <p class="text-[11px] text-gray-600 mt-0.5">
          Take a picture of your handwritten signature on paper to automatically extract &amp; transfer it onto the contract text line, or sign digitally.
        </p>
      </div>
    </div>
    <button type="button" id="openAdopterSignoffPopupBtn" class="px-4 py-2 rounded-lg bg-brand-coral hover:bg-brand-coral-hover text-white text-xs font-bold shadow-sm transition-colors shrink-0 inline-flex items-center justify-center gap-1.5 cursor-pointer">
      <span>📷</span>
      <span>Open Sign-Off Popup</span>
    </button>
  </div>

  <!-- Interactive Signature Form -->
  <form class="space-y-4 pt-2" id="contractSignForm" method="POST" action="Dashboard_successfulApplication.php<?= htmlspecialchars($appQuery) ?>#step-contract">
    <input type="hidden" name="action" value="sign_contract">
    <input type="hidden" name="app_ref" value="<?= htmlspecialchars($appRef) ?>">
    <input type="hidden" name="signature_data" id="signatureDataInput" value="">
    <input type="hidden" name="signature_type" id="signatureTypeInput" value="draw">

    <!-- Signature Mode Switcher (Photo Transfer, Draw, or Type) -->
    <div>
      <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
        <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500">
          ADOPTER ELECTRONIC SIGNATURE
        </label>
        <div class="inline-flex rounded-lg border border-gray-200 bg-stone-50 p-0.5 text-xs">
          <button type="button" id="tabPhotoTriggerBtn" onclick="openAdopterSignoffDialog('photo')" class="px-3 py-1 font-semibold rounded-md text-gray-600 hover:text-brand-coral cursor-pointer">
            📷 Photo Transfer
          </button>
          <button type="button" id="tabDrawBtn" onclick="switchSignatureTab('draw')" class="px-3 py-1 font-semibold rounded-md bg-white text-brand-coral shadow-xs cursor-pointer">
            ✍️ Draw Signature
          </button>
          <button type="button" id="tabTypeBtn" onclick="switchSignatureTab('type')" class="px-3 py-1 font-semibold rounded-md text-gray-600 hover:text-brand-dark cursor-pointer">
            ⌨️ Type Name
          </button>
        </div>
      </div>

      <!-- Draw Signature Canvas Tab -->
      <div id="drawSignatureTab" class="space-y-2">
        <div class="relative bg-white border-2 border-dashed border-gray-300 hover:border-brand-coral/60 transition-colors rounded-xl overflow-hidden p-1">
          <canvas id="signatureCanvas" class="w-full h-36 bg-white cursor-crosshair touch-none block" style="touch-action: none;"></canvas>
          <div class="absolute bottom-2 left-3 pointer-events-none text-[10px] text-gray-400 flex items-center gap-1 font-mono">
            <svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
            Draw signature inside box above
          </div>
          <button type="button" onclick="clearSignatureCanvas()" class="absolute top-2 right-2 px-2.5 py-1 text-[11px] font-semibold bg-stone-100 hover:bg-stone-200 text-gray-600 rounded-md transition-colors flex items-center gap-1 cursor-pointer">
            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" stroke-linecap="round" stroke-linejoin="round"></path></svg>
            Clear
          </button>
        </div>
        <p class="text-[11px] text-gray-400">Use your mouse, fingertip, or stylus to draw your official signature inside the box above.</p>
      </div>

      <!-- Type Signature Tab -->
      <div id="typeSignatureTab" class="hidden space-y-2">
        <div class="bg-white border-2 border-gray-300 rounded-xl p-4 flex flex-col items-center justify-center min-h-[144px]">
          <span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-1">SIGNATURE PREVIEW</span>
          <div id="typeSignaturePreview" class="text-3xl sm:text-4xl italic text-brand-dark font-serif tracking-wide py-2 min-h-[52px] flex items-center justify-center border-b border-gray-200 w-full text-center">
            <?= htmlspecialchars($applicantName) ?>
          </div>
          <span class="text-[9px] font-mono text-gray-400 mt-1">E-SIGN SCRIPT RENDERING</span>
        </div>
      </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div>
        <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1.5" for="legalName">
          FULL LEGAL NAME (SIGNATORY)
        </label>
        <input class="w-full text-xs font-semibold rounded-lg border-gray-300 focus:border-brand-coral focus:ring focus:ring-brand-coral/20 px-3.5 py-2.5" id="legalName" name="legal_name" type="text" value="<?= htmlspecialchars($applicantName) ?>" oninput="updateTypePreview(this.value)" required>
      </div>
      <div>
        <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1.5" for="timestamp">
          EXECUTION TIMESTAMP (AUTO-GENERATED)
        </label>
        <input class="w-full text-xs font-medium bg-gray-50 text-gray-600 rounded-lg border-gray-200 px-3.5 py-2.5 cursor-not-allowed font-mono" id="timestamp" readonly="" type="text" value="<?= date('M d, Y • g:i A T') ?>">
      </div>
    </div>

    <!-- Agreement Checkbox -->
    <div class="flex items-start gap-2.5 pt-1">
      <input checked="" class="mt-0.5 h-4 w-4 rounded border-gray-300 text-brand-coral focus:ring-brand-coral" id="legalConsent" name="legal_consent" value="1" type="checkbox" required>
      <label class="text-xs text-gray-600 font-medium leading-snug cursor-pointer" for="legalConsent">
        I hereby declare under penalty of perjury that I am at least 18 years of age, the legal adopter named above, and agree to all terms stated within the Adoptly Master Adoption Agreement.
      </label>
    </div>

    <!-- Action CTA Button -->
    <div class="flex flex-col sm:flex-row items-center justify-between pt-2 gap-3 border-t border-gray-100">
      <div class="text-[11px] text-gray-400 font-mono flex items-center gap-1.5">
        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
        256-Bit SSL Encrypted &bull; Legally Binding (RA 8792)
      </div>
      <button class="w-full sm:w-auto px-6 py-2.5 bg-brand-coral hover:bg-brand-coral-hover text-white text-xs font-bold rounded-lg shadow-sm transition-all duration-150 flex items-center justify-center gap-2 cursor-pointer" type="submit" id="submitSignBtn">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
        Sign &amp; Execute Contract
      </button>
    </div>
  </form>
<?php endif; ?>
</section>
<!-- END: Section1Contract -->
<!-- ==============================================
             SECTION 2: External Payment & Settlement
             ============================================== -->
<!-- BEGIN: Section2Payment -->
<section class="bg-white rounded-2xl border border-gray-200 p-6 md:p-8 shadow-subtle space-y-6" id="step-payment">
<!-- Header and Badges -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between pb-4 border-b border-gray-100 gap-3">
<div>
<div class="flex items-center gap-2 flex-wrap">
<h2 class="text-lg md:text-xl font-bold text-brand-dark">2. Adoption Fee Settlement via External Payment</h2>
<?php if ($isPaymentVerified): ?>
  <span class="bg-brand-green text-white text-[10px] font-bold px-2.5 py-0.5 rounded-full tracking-wider uppercase inline-flex items-center gap-1">
    <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
    VERIFIED &amp; APPROVED
  </span>
<?php elseif ($isPaymentRejected): ?>
  <span class="bg-red-600 text-white text-[10px] font-bold px-2.5 py-0.5 rounded-full tracking-wider uppercase">RE-UPLOAD REQUIRED</span>
<?php elseif ($isPaymentPending): ?>
  <span class="bg-amber-500 text-white text-[10px] font-bold px-2.5 py-0.5 rounded-full tracking-wider uppercase">PENDING VERIFICATION</span>
<?php endif; ?>
</div>
<p class="text-xs text-gray-500 mt-1">Pay securely through approved payment channels and submit reference proof.</p>
</div>
<div class="bg-stone-50 border border-gray-200 px-4 py-1.5 rounded-lg text-right shrink-0">
<div class="text-[10px] uppercase font-bold text-gray-400">Total Fee Due</div>
<div class="text-lg font-bold text-brand-dark tracking-tight leading-none mt-0.5"><?= htmlspecialchars($feeFormatted) ?> <span class="text-xs font-semibold text-gray-500">PHP</span></div>
</div>
</div>
<!-- Payment Columns Grid -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">
<!-- Left Sub-column: Itemized Ledger Breakdown & Channels -->
<div class="space-y-4">
<div class="bg-stone-50 border border-gray-200 rounded-xl p-4 space-y-2.5">
<div class="text-[11px] font-bold uppercase tracking-wider text-gray-500 border-b border-gray-200 pb-2">
                  ITEMIZED LEDGER BREAKDOWN
                </div>
<div class="flex justify-between text-xs text-gray-600">
<span class="">Base Adoption Fee (Shelter)</span>
<span class="font-semibold text-brand-dark"><?= $isFeeWaived ? 'Waived / ₱0.00' : ('₱' . number_format($baseFeeAmt, 2)) ?></span>
</div>
<div class="flex justify-between text-xs text-gray-600">
<span class="">Municipal Rabies &amp; Microchip Registry</span>
<span class="font-semibold text-brand-dark"><?= $isFeeWaived ? 'Waived / ₱0.00' : ('₱' . number_format($rabiesChipAmt, 2)) ?></span>
</div>
<div class="flex justify-between text-xs text-gray-600">
<span class="">Shelter Care &amp; Preventative Pack</span>
<span class="font-semibold text-brand-dark"><?= $isFeeWaived ? 'Waived / ₱0.00' : ('₱' . number_format($carePackAmt, 2)) ?></span>
</div>
<div class="flex justify-between text-xs font-bold text-brand-dark pt-2 border-t border-gray-200">
<span class="">Total Fee Due</span>
<span class="text-brand-coral text-sm"><?= $isFeeWaived ? 'Waived (₱0.00)' : htmlspecialchars($feeFormatted) ?></span>
</div>
</div>
<!-- Channel Selection Tabs -->
<?php
$activeChannelStr = (string)($paymentRecord['channel'] ?? 'GCash (0917-882-9402)');
$isBdoChannel = stripos($activeChannelStr, 'BDO') !== false;
$isMayaChannel = stripos($activeChannelStr, 'Maya') !== false;
$destAccountDisplay = $isBdoChannel ? 'BDO-7721-0048-91' : '0917-882-9402';
$destChannelSuffix = $isBdoChannel ? 'BDO Corporate Account' : ($isMayaChannel ? 'Maya Verified Merchant' : 'GCash Verified Merchant');
$destLabelDisplay = $shelterLocationDisplay . ' Operations (' . $destChannelSuffix . ')';
?>
<div class="space-y-2">
<label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500">SELECT PAYMENT CHANNEL</label>
<div class="grid grid-cols-3 gap-2" id="paymentChannelTabs">
<button onclick="selectPaymentChannel(this, 'GCash (0917-882-9402)')" data-channel="GCash (0917-882-9402)" class="pay-channel-btn py-2 text-xs rounded-lg flex items-center justify-center gap-1 <?= !$isMayaChannel && !$isBdoChannel ? 'font-bold border-2 border-brand-coral bg-brand-coral-soft text-brand-coral shadow-sm' : 'font-medium border border-gray-200 bg-white text-gray-600 hover:bg-gray-50' ?>" type="button">
                    GCash
                  </button>
<button onclick="selectPaymentChannel(this, 'Maya (0917-882-9402)')" data-channel="Maya (0917-882-9402)" class="pay-channel-btn py-2 text-xs rounded-lg flex items-center justify-center <?= $isMayaChannel ? 'font-bold border-2 border-brand-coral bg-brand-coral-soft text-brand-coral shadow-sm' : 'font-medium border border-gray-200 bg-white text-gray-600 hover:bg-gray-50' ?>" type="button">
                    Maya
                  </button>
<button onclick="selectPaymentChannel(this, 'BDO (Acc #7721-0048-91)')" data-channel="BDO (Acc #7721-0048-91)" class="pay-channel-btn py-2 text-xs rounded-lg flex items-center justify-center <?= $isBdoChannel ? 'font-bold border-2 border-brand-coral bg-brand-coral-soft text-brand-coral shadow-sm' : 'font-medium border border-gray-200 bg-white text-gray-600 hover:bg-gray-50' ?>" type="button">
                    BDO
                  </button>
</div>
</div>
<!-- Account Destination Callout -->
<div class="bg-gray-50 border border-gray-200 rounded-xl p-3 flex items-center gap-3">
<div class="w-12 h-12 bg-white border border-gray-300 rounded flex items-center justify-center text-gray-400 shrink-0">
<!-- QR Code placeholder icon -->
<svg class="w-8 h-8 text-brand-dark" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
<path d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>
</div>
<div class="text-xs">
<div class="text-[10px] font-bold text-gray-500 uppercase">ACCOUNT DESTINATION</div>
<div id="channelDestAccount" class="font-bold text-brand-dark font-mono"><?= htmlspecialchars($destAccountDisplay) ?></div>
<div id="channelDestLabel" data-shelter="<?= htmlspecialchars($shelterLocationDisplay) ?>" class="text-[11px] text-gray-500"><?= htmlspecialchars($destLabelDisplay) ?></div>
</div>
</div>
</div>
<!-- Right Sub-column: Verified Receipt Certificate OR Submission Form -->
<?php if ($isPaymentVerified): ?>
<div class="bg-[#f0fdf4] border-2 border-emerald-400 rounded-2xl p-5 space-y-4">
  <div class="flex items-start justify-between gap-3 pb-3 border-b border-emerald-200">
    <div class="flex items-center gap-2.5">
      <div class="w-8 h-8 rounded-full bg-emerald-600 text-white flex items-center justify-center shrink-0">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
      </div>
      <div>
        <h3 class="text-sm font-bold text-gray-900">Payment Verified &amp; Approved</h3>
        <p class="text-[11px] text-emerald-800">Confirmed by <?= htmlspecialchars((string)($paymentRecord['verified_by'] ?: 'Shelter Finance Desk')) ?><?= !empty($paymentRecord['verified_at']) ? (' • ' . htmlspecialchars(date('M d, Y g:i A', strtotime((string)$paymentRecord['verified_at']))) . ' PHT') : '' ?></p>
      </div>
    </div>
    <span class="px-2.5 py-1 rounded-md bg-emerald-100 border border-emerald-300 text-emerald-800 font-mono text-[10px] font-bold uppercase shrink-0">CLEARED</span>
  </div>

  <div class="bg-white rounded-xl border border-emerald-200 p-4 space-y-2 text-xs">
    <div class="flex justify-between gap-2 py-1 border-b border-emerald-100">
      <span class="text-gray-500">Payment Channel:</span>
      <span class="font-bold text-brand-dark text-right"><?= htmlspecialchars((string)($paymentRecord['channel'] ?? 'GCash')) ?></span>
    </div>
    <div class="flex justify-between gap-2 py-1 border-b border-emerald-100">
      <span class="text-gray-500">Transaction Ref No.:</span>
      <span class="font-mono font-bold text-emerald-700 text-right">#<?= htmlspecialchars((string)($paymentRecord['reference_number'] ?? '')) ?></span>
    </div>
    <div class="flex justify-between gap-2 py-1 border-b border-emerald-100">
      <span class="text-gray-500">Settlement Amount:</span>
      <span class="font-bold text-brand-dark text-right"><?= htmlspecialchars((string)($paymentRecord['amount'] ?: $feeFormatted)) ?></span>
    </div>
    <div class="flex justify-between items-center gap-2 pt-1">
      <span class="text-gray-500">Verified Receipt:</span>
      <a href="<?= htmlspecialchars((string)($paymentRecord['proof_path'] ?? '#')) ?>" target="_blank" rel="noopener noreferrer" class="font-bold text-emerald-700 underline hover:text-emerald-900 truncate max-w-[200px]">
        <?= htmlspecialchars((string)($paymentRecord['proof_name'] ?? 'View Receipt')) ?> ↗
      </a>
    </div>
  </div>

  <div class="rounded-xl bg-emerald-100/70 border border-emerald-200 p-3 text-[11px] text-emerald-900 leading-relaxed flex items-start gap-2">
    <svg class="w-4 h-4 text-emerald-700 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
    <div>
      <strong>Unlocked &amp; Ready for Handover:</strong>
      <?= htmlspecialchars((string)($paymentRecord['admin_note'] ?: 'Your pickup QR boarding pass and Welcome Home Digital Kit below are now unlocked.')) ?>
    </div>
  </div>
</div>
<?php else: ?>
<form id="paymentSettlementForm" class="space-y-4" method="POST" action="Dashboard_successfulApplication.php<?= htmlspecialchars($appQuery) ?>#step-payment" enctype="multipart/form-data">
<input type="hidden" name="action" value="submit_payment">
<input type="hidden" name="app_ref" value="<?= htmlspecialchars($appRef) ?>">
<input type="hidden" id="hasExistingPaymentFlag" value="<?= $hasSubmittedPayment ? '1' : '0' ?>">
<?php if ($isPaymentRejected): ?>
<div class="p-3.5 bg-red-50 border border-red-200 rounded-xl text-red-800 text-[11px] space-y-1">
  <div class="font-bold flex items-center gap-1.5"><span>⚠️</span> Action Required — Please Re-upload Payment Receipt</div>
  <p class="leading-snug"><?= htmlspecialchars((string)($paymentRecord['admin_note'] ?: 'Shelter finance desk could not verify the previous receipt. Please check your reference number and upload a clearer copy.')) ?></p>
  <?php if (!empty($paymentRecord['verified_by'])): ?>
    <div class="text-[10px] text-red-600 font-mono">Reviewed by <?= htmlspecialchars((string)$paymentRecord['verified_by']) ?></div>
  <?php endif; ?>
</div>
<?php elseif ($paymentSuccessMsg !== ''): ?>
<div class="p-3 bg-emerald-50 border border-emerald-200 rounded-lg text-emerald-800 text-[11px] font-semibold"><?= htmlspecialchars($paymentSuccessMsg) ?></div>
<?php elseif ($paymentErrorMsg !== ''): ?>
<div class="p-3 bg-red-50 border border-red-200 rounded-lg text-red-700 text-[11px] font-semibold"><?= htmlspecialchars($paymentErrorMsg) ?></div>
<?php endif; ?>
<div>
<label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1.5" for="chosenChannel">
                  PAYMENT CHANNEL CHOSEN
                </label>
<input class="w-full text-xs font-semibold bg-gray-50 rounded-lg border-gray-200 text-gray-700 px-3.5 py-2.5" id="chosenChannel" name="payment_channel" readonly="" type="text" value="<?= htmlspecialchars($activeChannelStr) ?>">
</div>
<div>
<label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1.5" for="referenceNumber">
                  TRANSACTION / REFERENCE NO.
                </label>
<input class="w-full text-xs font-semibold rounded-lg border-gray-300 focus:border-brand-coral focus:ring focus:ring-brand-coral/20 px-3.5 py-2.5 font-mono" id="referenceNumber" name="reference_number" required="" type="text" placeholder="Enter transaction reference number (e.g. MP-98402194820)" value="<?= htmlspecialchars($hasSubmittedPayment ? (string)($paymentRecord['reference_number'] ?? '') : '') ?>">
</div>
<!-- Upload Proof Box -->
<div>
<label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1.5" for="paymentProofInput">
                  PROOF OF PAYMENT (SCREENSHOT / RECEIPT)
                </label>
<label id="paymentProofDropzone" for="paymentProofInput" class="<?= $hasSubmittedPayment ? 'border border-brand-green/40 bg-brand-green-light/40 hover:bg-brand-green-light/60' : 'border border-dashed border-gray-300 bg-gray-50 hover:bg-stone-100 hover:border-brand-coral/50' ?> rounded-xl p-3 flex items-center justify-between cursor-pointer transition-colors">
<input type="file" name="payment_proof" id="paymentProofInput" accept="image/*,.pdf" class="sr-only" onchange="handlePaymentProofSelected(this)">
<div class="flex items-center space-x-3 overflow-hidden">
<div id="paymentProofIconBox" class="w-8 h-8 rounded <?= $hasSubmittedPayment ? 'bg-brand-green text-white' : 'bg-gray-200 text-gray-500' ?> flex items-center justify-center shrink-0">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
<path d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>
</div>
<div class="truncate text-xs">
<div id="paymentProofLabel" class="font-bold <?= $hasSubmittedPayment ? 'text-brand-dark font-mono' : 'text-gray-700' ?> truncate"><?= htmlspecialchars($hasSubmittedPayment ? (string)($paymentRecord['proof_name'] ?? '') : 'No receipt image uploaded yet') ?></div>
<div id="paymentProofMeta" class="text-[10px] text-gray-500"><?= htmlspecialchars($hasSubmittedPayment ? ((string)($paymentRecord['proof_size'] ?? 'Uploaded') . ' • ' . (string)($paymentRecord['status'] ?? 'Submitted for Verification')) : 'Upload PNG, JPG, or PDF screenshot (required before submitting)') ?></div>
</div>
</div>
<span id="paymentProofActionBadge" class="text-[11px] font-semibold text-brand-coral px-2 py-1 rounded hover:bg-white shrink-0"><?= $hasSubmittedPayment ? 'Replace' : 'Choose File' ?></span>
</label>
<?php if ($hasSubmittedPayment && !empty($paymentRecord['proof_path'])): ?>
<div class="mt-2 flex items-center justify-between text-[11px] text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-1.5">
<span class="font-medium">Receipt saved on shelter ledger</span>
<a href="<?= htmlspecialchars((string)$paymentRecord['proof_path']) ?>" target="_blank" rel="noopener noreferrer" class="font-bold underline hover:text-emerald-900">View Uploaded Receipt ↗</a>
</div>
<?php endif; ?>
</div>
<!-- Shelter Note -->
<div class="bg-stone-50 border border-gray-200 rounded-lg p-3 text-[11px] text-gray-500 leading-relaxed">
<strong class="text-brand-dark font-medium">Shelter Note:</strong> Verified within 1-2 working hours. Once verified, your pickup QR boarding pass and Welcome Home Digital Kit will unlock automatically.
              </div>
<!-- CTA Button -->
<button class="w-full py-3 bg-brand-coral hover:bg-brand-coral-hover text-white text-xs font-bold rounded-lg shadow-sm transition-all duration-150 flex items-center justify-center gap-2 cursor-pointer" type="submit">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                <?= $hasSubmittedPayment ? ('Update Proof of Settlement (' . htmlspecialchars($feeFormatted) . ')') : ('Submit Proof of Settlement (' . htmlspecialchars($feeFormatted) . ')') ?>
              </button>
</form>
<?php endif; ?>
</div>
</section>
<!-- END: Section2Payment -->
<!-- ==============================================
             SECTION 3: Logistics & Facility Pickup
             ============================================== -->
<!-- BEGIN: Section3Logistics -->
<section class="bg-white rounded-2xl border border-gray-200 p-6 md:p-8 shadow-subtle space-y-6" id="step-logistics">
<!-- Header and Badges -->
<div class="pb-4 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
<div>
<h2 class="text-lg md:text-xl font-bold text-brand-dark">3. Logistics &amp; Facility Pickup — Handover Appointment</h2>
<p class="text-xs text-gray-500 mt-1">Review scheduled bay access and select your preferred authorized pickup station.</p>
</div>
<?php if ($hasSavedLogistics): ?>
<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-[11px] font-bold shrink-0 self-start sm:self-auto">
  ✓ <?= htmlspecialchars($logisticsUpdatedLabel) ?>
</span>
<?php else: ?>
<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-amber-50 border border-amber-200 text-amber-800 text-[11px] font-bold shrink-0 self-start sm:self-auto">
  Preferences Not Yet Saved
</span>
<?php endif; ?>
</div>
<?php if ($logisticsSuccessMsg !== ''): ?>
<div class="p-3 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-xs font-semibold flex items-center justify-between gap-2" role="status">
  <span><?= htmlspecialchars($logisticsSuccessMsg) ?></span>
  <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-900 px-1" aria-label="Dismiss notification">✕</button>
</div>
<?php elseif ($logisticsErrorMsg !== ''): ?>
<div class="p-3 bg-red-50 border border-red-200 rounded-xl text-red-700 text-xs font-semibold flex items-center justify-between gap-2" role="alert">
  <span><?= htmlspecialchars($logisticsErrorMsg) ?></span>
  <button type="button" onclick="this.parentElement.remove()" class="text-red-500 hover:text-red-800 px-1" aria-label="Dismiss error">✕</button>
</div>
<?php endif; ?>
<!-- 3-Column Logistics Info Grid -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-3">
<div class="bg-stone-50 border border-gray-200 rounded-xl p-3.5">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block mb-1">HANDOVER WINDOW</span>
<div class="text-xs font-bold text-brand-dark"><?= htmlspecialchars($estHandoverLabel) ?></div>
<div class="text-[11px] text-gray-500">10:00 AM – 6:00 PM PHT (Shelter Hours)</div>
</div>
<div class="bg-stone-50 border border-gray-200 rounded-xl p-3.5">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block mb-1">ASSIGNED SHELTER OFFICER</span>
<div class="text-xs font-bold text-brand-dark"><?= htmlspecialchars($reviewerName) ?></div>
<div class="text-[11px] text-gray-500"><?= htmlspecialchars($reviewerRole) ?></div>
</div>
<div class="bg-stone-50 border border-gray-200 rounded-xl p-3.5">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block mb-1">SELECTED PICKUP BAY</span>
<div id="logisticsBayTitle" class="text-xs font-bold text-brand-dark"><?= htmlspecialchars($selectedHub['bay']) ?></div>
<div id="logisticsHubSubtitle" class="text-[11px] text-gray-500"><?= htmlspecialchars($selectedHub['short_name']) ?></div>
</div>
</div>
<form method="POST" action="Dashboard_successfulApplication.php<?= htmlspecialchars($appQuery) ?>#step-logistics" id="pickupLogisticsForm" class="space-y-5">
<input type="hidden" name="action" value="save_pickup_logistics"/>
<input type="hidden" name="app_ref" value="<?= htmlspecialchars($appRef) ?>"/>
<!-- Pickup Station Radio Options -->
<div class="space-y-3">
<span class="block text-[11px] font-bold uppercase tracking-wider text-gray-500">CHOOSE AUTHORIZED PICKUP LOCATION</span>
<?php foreach ($pickupHubs as $hubKey => $hub):
  $isHubSelected = ($hubKey === $selectedHubKey);
?>
<label class="pickup-hub-card block <?= $isHubSelected ? 'border-2 border-brand-coral bg-brand-coral-soft/50' : 'border border-gray-200 bg-white hover:bg-stone-50' ?> rounded-xl p-4 relative cursor-pointer transition-colors" data-hub-card="<?= htmlspecialchars($hubKey) ?>">
<div class="flex items-start justify-between gap-2">
<div class="flex items-start space-x-3">
<input <?= $isHubSelected ? 'checked' : '' ?> class="pickup-hub-radio mt-1 h-4 w-4 text-brand-coral focus:ring-brand-coral border-gray-300 cursor-pointer" name="pickup_hub" value="<?= htmlspecialchars($hubKey) ?>" type="radio"/>
<div class="space-y-1">
<div class="flex items-center gap-2 flex-wrap">
<span class="text-xs font-bold text-brand-dark"><?= htmlspecialchars($hub['name']) ?></span>
<span class="hub-status-pill <?= $isHubSelected ? 'bg-brand-coral text-white text-[9px] font-bold px-2 py-0.5 rounded uppercase' : 'bg-gray-100 text-gray-600 text-[10px] font-semibold px-2 py-0.5 rounded' ?>" data-default-tag="<?= htmlspecialchars($hub['distance_tag']) ?>"><?= htmlspecialchars($isHubSelected ? 'SELECTED HUB' : $hub['distance_tag']) ?></span>
</div>
<p class="text-xs text-gray-600"><?= htmlspecialchars($hub['address']) ?></p>
<p class="text-[11px] text-gray-500">Hours: <?= htmlspecialchars($hub['hours']) ?> • <?= htmlspecialchars($hub['access_note']) ?></p>
</div>
</div>
<button type="button" data-hub-map="<?= htmlspecialchars($hubKey) ?>" class="hub-map-trigger text-xs font-semibold <?= $isHubSelected ? 'text-brand-coral' : 'text-gray-500 hover:text-brand-coral' ?> hover:underline inline-flex items-center gap-1 shrink-0 ml-2 px-2 py-1 rounded-lg hover:bg-white/80 transition-colors cursor-pointer">
  🗺 Facility Map
</button>
</div>
</label>
<?php endforeach; ?>
</div>
<!-- Mandatory Handover Checklist -->
<div class="bg-stone-50 border border-gray-200 rounded-xl p-4 space-y-3">
<div class="flex items-center justify-between gap-2">
<span class="text-[10px] font-bold uppercase tracking-wider text-gray-500 block">MANDATORY HANDOVER CHECKLIST</span>
<span id="handoverChecklistBadge" class="text-[10px] font-bold px-2 py-0.5 rounded <?= $checklistReadyCount === 3 ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-200 text-gray-700' ?>"><?= (int)$checklistReadyCount ?> of 3 Ready</span>
</div>
<div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
<label class="flex items-center space-x-2 text-xs font-medium text-gray-700 cursor-pointer">
<input name="check_carrier" value="1" <?= $checkCarrier ? 'checked' : '' ?> class="handover-check-input h-4 w-4 rounded border-gray-300 text-brand-coral focus:ring-brand-coral cursor-pointer" type="checkbox"/>
<span>Bring Pet Carrier / Travel Crate</span>
</label>
<label class="flex items-center space-x-2 text-xs font-medium text-gray-700 cursor-pointer">
<input name="check_photo_id" value="1" <?= $checkPhotoId ? 'checked' : '' ?> class="handover-check-input h-4 w-4 rounded border-gray-300 text-brand-coral focus:ring-brand-coral cursor-pointer" type="checkbox"/>
<span>Government Photo ID (<?= htmlspecialchars($applicantName) ?>)</span>
</label>
<label class="flex items-center space-x-2 text-xs font-medium text-gray-700 cursor-pointer">
<input name="check_boarding_qr" value="1" <?= $checkBoardingQr ? 'checked' : '' ?> class="handover-check-input h-4 w-4 rounded border-gray-300 text-brand-coral focus:ring-brand-coral cursor-pointer" type="checkbox"/>
<span>Digital Boarding QR Pass on Phone</span>
</label>
</div>
</div>
<!-- Save Logistics Preferences Button -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1">
<span class="text-[11px] text-gray-500">Your selected pickup station and checklist readiness are saved directly to your adoption record.</span>
<button type="submit" class="px-5 py-2.5 bg-brand-dark hover:bg-black text-white text-xs font-bold rounded-lg shadow-sm transition-colors inline-flex items-center justify-center gap-2 shrink-0 cursor-pointer">
  <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
  Save Pickup Preferences &amp; Checklist
</button>
</div>
</form>
</section>
<!-- END: Section3Logistics -->
<!-- ==============================================
             SECTION 4: Pet Dossier & Post-Adoption Resources
             ============================================== -->
<!-- BEGIN: Section4Dossier -->
<section class="bg-white rounded-2xl border border-gray-200 p-6 md:p-8 shadow-subtle space-y-6" id="step-dossier">
<!-- Header and Badges -->
<div class="pb-4 border-b border-gray-100">
<h2 class="text-lg md:text-xl font-bold text-brand-dark">4. Pet Dossier &amp; Post-Adoption Resources</h2>
<p class="text-xs text-gray-500 mt-1">Review medical documents, registration, and transition guidelines for <?= htmlspecialchars($petTarget) ?>.</p>
</div>
<!-- Content Grid: Left Dossier / Right Digital Kit -->
<div class="grid grid-cols-1 md:grid-cols-12 gap-6 items-start">
<!-- Left Pet Detail Box (5 cols) -->
<div class="md:col-span-5 bg-stone-50 border border-gray-200 rounded-xl p-4 space-y-3">
<div class="relative w-full aspect-video rounded-lg overflow-hidden bg-gray-200 border border-gray-200">
<img alt="<?= htmlspecialchars($petTarget) ?>" class="w-full h-full object-cover" loading="lazy" decoding="async" src="<?= htmlspecialchars($petPhotoUrl) ?>" onerror="this.onerror=null;this.src='<?= htmlspecialchars($fallbackPetPhoto) ?>';">
<div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
<div class="absolute bottom-2 left-2 text-[10px] text-white font-mono bg-black/50 px-2 py-0.5 rounded backdrop-blur-sm">
                  <?= htmlspecialchars($petTarget) ?> • <?= htmlspecialchars($petBreedLabel) ?>
                </div>
</div>
<div class="flex items-center justify-between pt-1">
<div>
<h3 class="text-base font-bold text-brand-dark"><?= htmlspecialchars($petTarget) ?></h3>
<p class="text-[11px] font-mono text-gray-500">Chip: <?= htmlspecialchars($microchipDisplay) ?></p>
</div>
<span class="<?= ($isMedicallyCleared && $isContractSigned && $hasSubmittedPayment) ? 'bg-brand-green text-white' : 'bg-brand-dark text-white' ?> text-[10px] font-bold px-2 py-0.5 rounded uppercase tracking-wider"><?= ($isMedicallyCleared && $isContractSigned && $hasSubmittedPayment) ? 'READY' : 'DOSSIER' ?></span>
</div>
<!-- Metadata List -->
<div class="pt-2 border-t border-gray-200 space-y-1.5 text-xs">
<div class="flex justify-between">
<span class="text-gray-500">Sex / Status:</span>
<span class="font-semibold text-brand-dark"><?= htmlspecialchars($sexStatusLabel) ?></span>
</div>
<div class="flex justify-between">
<span class="text-gray-500">Age / Breed:</span>
<span class="font-semibold text-brand-dark"><?= htmlspecialchars($ageWeightLabel) ?></span>
</div>
<div class="flex justify-between">
<span class="text-gray-500">Location:</span>
<span class="font-semibold text-brand-dark"><?= htmlspecialchars($shelterLocationDisplay) ?></span>
</div>
<div class="flex justify-between">
<span class="text-gray-500">Health:</span>
<span class="font-semibold <?= $isMedicallyCleared ? 'text-brand-green' : 'text-amber-600' ?>"><?= htmlspecialchars($healthDisplayLabel) ?></span>
</div>
</div>
</div>
<!-- Right Welcome Home Digital Kit (7 cols) -->
<div class="md:col-span-7 space-y-3">
<span class="text-[11px] font-bold uppercase tracking-wider text-gray-500 block">WELCOME HOME DIGITAL KIT</span>
<!-- 4 Resource Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
<!-- Resource 1 -->
<div class="border border-gray-200 rounded-xl p-3 bg-white hover:border-brand-coral/50 transition-colors flex items-start justify-between gap-2">
<a href="Dashboard_successfulApplication.php<?= htmlspecialchars($appQuery) ?>&amp;kit=medical" target="_blank" rel="noopener" class="space-y-0.5 flex-1 group">
<div class="flex items-center gap-1.5 text-xs font-bold text-brand-dark group-hover:text-brand-coral transition-colors">
<svg class="w-4 h-4 text-brand-coral shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
<span>Certified Medical Dossier</span>
</div>
<p class="text-[10px] text-gray-500 pl-5.5">Printable Record • Vaccines &amp; Deworm</p>
</a>
<a href="Dashboard_successfulApplication.php<?= htmlspecialchars($appQuery) ?>&amp;kit=medical&amp;download=1" class="text-gray-400 hover:text-brand-coral p-1.5 rounded-lg hover:bg-brand-coral-soft transition-colors shrink-0" title="Download Certified Medical Dossier" aria-label="Download Certified Medical Dossier">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" stroke-linecap="round" stroke-linejoin="round"></path></svg>
</a>
</div>
<!-- Resource 2 -->
<div class="border border-gray-200 rounded-xl p-3 bg-white hover:border-brand-coral/50 transition-colors flex items-start justify-between gap-2">
<a href="Dashboard_successfulApplication.php<?= htmlspecialchars($appQuery) ?>&amp;kit=microchip" target="_blank" rel="noopener" class="space-y-0.5 flex-1 group">
<div class="flex items-center gap-1.5 text-xs font-bold text-brand-dark group-hover:text-brand-coral transition-colors">
<svg class="w-4 h-4 text-brand-coral shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
<span>Microchip Registry Certificate</span>
</div>
<p class="text-[10px] text-gray-500 pl-5.5">Adoptly National RFID Registry</p>
</a>
<a href="Dashboard_successfulApplication.php<?= htmlspecialchars($appQuery) ?>&amp;kit=microchip&amp;download=1" class="text-gray-400 hover:text-brand-coral p-1.5 rounded-lg hover:bg-brand-coral-soft transition-colors shrink-0" title="Download Microchip Registry Certificate" aria-label="Download Microchip Registry Certificate">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" stroke-linecap="round" stroke-linejoin="round"></path></svg>
</a>
</div>
<!-- Resource 3 -->
<div class="border border-gray-200 rounded-xl p-3 bg-white hover:border-brand-coral/50 transition-colors flex items-start justify-between gap-2">
<a href="Dashboard_successfulApplication.php<?= htmlspecialchars($appQuery) ?>&amp;kit=guide" target="_blank" rel="noopener" class="space-y-0.5 flex-1 group">
<div class="flex items-center gap-1.5 text-xs font-bold text-brand-dark group-hover:text-brand-coral transition-colors">
<svg class="w-4 h-4 text-brand-coral shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" stroke-linecap="round" stroke-linejoin="round"></path></svg>
<span>The 3-3-3 Decompression Guide</span>
</div>
<p class="text-[10px] text-gray-500 pl-5.5">3 Days, 3 Weeks, 3 Months Protocol</p>
</a>
<a href="Dashboard_successfulApplication.php<?= htmlspecialchars($appQuery) ?>&amp;kit=guide&amp;download=1" class="text-gray-400 hover:text-brand-coral p-1.5 rounded-lg hover:bg-brand-coral-soft transition-colors shrink-0" title="Download 3-3-3 Decompression Guide" aria-label="Download 3-3-3 Decompression Guide">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" stroke-linecap="round" stroke-linejoin="round"></path></svg>
</a>
</div>
<!-- Resource 4 -->
<div class="border border-gray-200 rounded-xl p-3 bg-white hover:border-brand-coral/50 transition-colors flex items-start justify-between gap-2">
<a href="Dashboard_successfulApplication.php<?= htmlspecialchars($appQuery) ?>&amp;kit=nutrition" target="_blank" rel="noopener" class="space-y-0.5 flex-1 group">
<div class="flex items-center gap-1.5 text-xs font-bold text-brand-dark group-hover:text-brand-coral transition-colors">
<svg class="w-4 h-4 text-brand-coral shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
<span>Starter Nutrition Schedule</span>
</div>
<p class="text-[10px] text-gray-500 pl-5.5"><?= htmlspecialchars($nutritionSubtitle) ?></p>
</a>
<a href="Dashboard_successfulApplication.php<?= htmlspecialchars($appQuery) ?>&amp;kit=nutrition&amp;download=1" class="text-gray-400 hover:text-brand-coral p-1.5 rounded-lg hover:bg-brand-coral-soft transition-colors shrink-0" title="Download Starter Nutrition Schedule" aria-label="Download Starter Nutrition Schedule">
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" stroke-linecap="round" stroke-linejoin="round"></path></svg>
</a>
</div>
</div>
<!-- Bottom Badges Grid -->
<div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
<div class="bg-stone-50 border border-gray-200 rounded-lg p-2.5 text-center">
<span class="text-[9px] font-bold text-gray-400 uppercase tracking-wider block">CONTINUOUS CARE SAFEGUARDS</span>
<div class="text-xs font-bold text-brand-dark mt-0.5">24/7 Care Helpline: <span class="text-brand-coral">+63 917 555 0199</span></div>
</div>
<div class="bg-stone-50 border border-gray-200 rounded-lg p-2.5 text-center">
<span class="text-[9px] font-bold text-gray-400 uppercase tracking-wider block">14-DAY FREE VET VOUCHER CODE</span>
<div class="text-xs font-bold text-brand-dark font-mono mt-0.5">QCAS-VET-<?= date('Y') ?>-<?= htmlspecialchars($refShortCode) ?></div>
</div>
</div>
</div>
</div>
</section>
<!-- END: Section4Dossier -->
<!-- BEGIN: AssistanceBar -->
<div id="assistance-bar" class="bg-white rounded-xl border border-gray-200 p-4 shadow-subtle text-xs space-y-3">
<?php if ($callbackSuccessMsg !== ''): ?>
<div class="px-3.5 py-2.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 font-semibold">
  ✓ <?= htmlspecialchars($callbackSuccessMsg) ?>
</div>
<?php elseif ($callbackErrorMsg !== ''): ?>
<div class="px-3.5 py-2.5 rounded-lg bg-red-50 border border-red-200 text-red-700 font-semibold">
  <?= htmlspecialchars($callbackErrorMsg) ?>
</div>
<?php endif; ?>
<div class="flex flex-col sm:flex-row items-center justify-between gap-3">
<span class="text-gray-600 font-medium text-center sm:text-left">Need to adjust plans or reschedule pickup?</span>
<div class="flex items-center space-x-4">
<button type="button" id="openHandoverCallbackBtn" class="font-bold text-brand-coral hover:underline inline-flex items-center gap-1 cursor-pointer">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
              Request Counselor Callback
            </button>
<span class="text-gray-300">|</span>
<a class="text-gray-400 hover:text-red-600 transition-colors" href="Dashboard_userProfile.php<?= htmlspecialchars($appQuery) ?>">Back to Profile Dashboard</a>
</div>
</div>
<?php if (!empty($handoverCallbacks)): ?>
<div class="pt-3 border-t border-gray-100 space-y-1.5">
  <span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">LOGGED COUNSELOR CALLBACKS (<?= count($handoverCallbacks) ?>)</span>
  <?php foreach (array_slice($handoverCallbacks, 0, 3) as $hcb): ?>
  <div class="bg-stone-50 border border-gray-200/80 rounded-lg px-3 py-2 flex flex-wrap items-center justify-between gap-2">
    <div>
      <span class="font-bold text-brand-dark font-mono"><?= htmlspecialchars((string)($hcb['ticket'] ?? 'CB')) ?></span>
      <span class="text-gray-600">• <?= htmlspecialchars((string)($hcb['phone'] ?? '')) ?> (<?= htmlspecialchars((string)($hcb['window'] ?? '')) ?>)</span>
      <?php if (!empty($hcb['note'])): ?><p class="text-[11px] text-gray-500 mt-0.5">"<?= htmlspecialchars((string)$hcb['note']) ?>"</p><?php endif; ?>
    </div>
    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 uppercase"><?= htmlspecialchars((string)($hcb['status'] ?? 'Requested')) ?></span>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
</div>
<!-- END: AssistanceBar -->
</div>
<!-- END: RightMainActions -->
</div>
<!-- END: TwoColumnLayout -->
<!-- Offline Shelter Facility Map & Directions Modal -->
<dialog id="facilityMapDialog" closedby="any" aria-labelledby="facilityMapTitle" class="p-0 rounded-2xl border border-gray-200 shadow-2xl w-[94vw] max-w-2xl bg-white text-brand-dark m-auto overflow-hidden">
  <div class="bg-brand-dark text-white px-6 py-4 flex items-center justify-between gap-4">
    <div>
      <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">OFFLINE FACILITY MAP &amp; PICKUP DIRECTIONS</span>
      <h1 id="facilityMapTitle" class="text-base font-bold text-white leading-snug"><?= htmlspecialchars($selectedHub['name']) ?></h1>
    </div>
    <button type="button" id="closeFacilityMapBtn" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-sm font-bold transition cursor-pointer" aria-label="Close facility map dialog">✕</button>
  </div>
  <div class="p-6 space-y-4">
    <!-- Hub Switcher Tabs -->
    <div class="flex flex-wrap gap-2">
      <?php foreach ($pickupHubs as $hKey => $hMeta): ?>
      <button type="button" data-map-tab="<?= htmlspecialchars($hKey) ?>" class="map-hub-tab px-3 py-1.5 rounded-lg text-xs font-bold border transition cursor-pointer <?= $hKey === $selectedHubKey ? 'bg-brand-coral text-white border-brand-coral' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50' ?>">
        <?= htmlspecialchars($hMeta['tab_label']) ?>
      </button>
      <?php endforeach; ?>
    </div>
    <!-- Offline Inline SVG Street Schematic Map -->
    <div id="facilityMapSvgWrap" class="rounded-xl overflow-hidden border border-gray-200 bg-stone-50"></div>
    <!-- Address & Copy Control -->
    <div class="bg-stone-50 border border-gray-200 rounded-xl p-4 space-y-3">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-gray-200">
        <div>
          <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">STREET ADDRESS</span>
          <span id="hubMapAddressValue" class="text-xs font-bold text-brand-dark block mt-0.5"><?= htmlspecialchars($selectedHub['address']) ?></span>
        </div>
        <div class="inline-flex items-center gap-2 shrink-0">
          <button type="button" id="copyHubAddressBtn" command="--copy" commandfor="hubMapAddressValue" class="min-w-[24px] min-h-[24px] px-3 py-1.5 rounded-lg border border-gray-300 bg-white hover:border-brand-dark text-xs font-bold text-brand-dark inline-flex items-center gap-1.5 transition cursor-pointer">
            <svg class="icon-copy w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
            <svg class="icon-check w-3.5 h-3.5 text-emerald-600" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path></svg>
            <span>Copy Address</span>
          </button>
          <span id="hubMapCopyStatus" class="copy-status text-[11px] font-bold text-emerald-700" role="status"></span>
        </div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
        <div>
          <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">OPERATING HOURS &amp; BAY</span>
          <span id="hubMapHoursValue" class="font-semibold text-gray-800 block mt-0.5"><?= htmlspecialchars($selectedHub['hours'] . ' • ' . $selectedHub['bay']) ?></span>
        </div>
        <div>
          <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">HUB DIRECT HOTLINE</span>
          <a id="hubMapHotlineLink" href="tel:<?= htmlspecialchars($selectedHub['hotline_tel']) ?>" class="font-bold text-brand-coral hover:underline block mt-0.5"><?= htmlspecialchars($selectedHub['hotline']) ?></a>
        </div>
        <div>
          <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">NEARBY LANDMARKS</span>
          <span id="hubMapLandmarksValue" class="text-gray-700 block mt-0.5"><?= htmlspecialchars($selectedHub['landmarks']) ?></span>
        </div>
        <div>
          <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">PARKING &amp; EXPRESS ACCESS</span>
          <span id="hubMapParkingValue" class="text-gray-700 block mt-0.5"><?= htmlspecialchars($selectedHub['parking']) ?></span>
        </div>
      </div>
    </div>
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1">
      <button type="button" id="downloadHubDirectionsBtn" class="text-[11px] font-bold text-brand-coral hover:underline inline-flex items-center gap-1 cursor-pointer">
        ↓ Save Offline Pickup Directions (.html)
      </button>
      <div class="flex items-center justify-end gap-2">
        <button type="button" id="cancelFacilityMapBtn" class="px-4 py-2 rounded-lg border border-gray-200 bg-white hover:bg-gray-50 text-xs font-semibold text-gray-700 transition cursor-pointer">Close</button>
        <button type="button" id="selectHubFromMapBtn" autofocus class="px-4 py-2 rounded-lg bg-brand-coral hover:bg-brand-coral-hover text-xs font-bold text-white shadow-sm transition cursor-pointer">Select This Pickup Hub</button>
      </div>
    </div>
  </div>
</dialog>

<!-- Handover Counselor Callback Request Modal -->
<dialog id="handoverCallbackDialog" closedby="any" aria-labelledby="handoverCallbackTitle" class="p-0 rounded-2xl border border-gray-200 shadow-2xl w-[94vw] max-w-lg bg-white text-brand-dark m-auto overflow-hidden">
  <div class="bg-brand-dark text-white px-6 py-4 flex items-center justify-between gap-4">
    <div>
      <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">HANDOVER COORDINATION DESK</span>
      <h1 id="handoverCallbackTitle" class="text-base font-bold text-white leading-snug">Request Counselor Callback</h1>
    </div>
    <form method="dialog" class="m-0">
      <button type="submit" aria-label="Close callback request dialog" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-sm font-bold transition cursor-pointer">✕</button>
    </form>
  </div>
  <form method="POST" action="Dashboard_successfulApplication.php<?= htmlspecialchars($appQuery) ?>" class="p-6 space-y-4 text-xs">
    <input type="hidden" name="action" value="request_callback">
    <p class="text-gray-600 leading-relaxed">
      Need to adjust your pickup window, hub selection, or settlement details for <strong><?= htmlspecialchars($petTarget) ?></strong>? Our coordinator <strong><?= htmlspecialchars($reviewerName) ?></strong> will call you back.
    </p>
    <div>
      <label for="handoverCbPhone" class="block text-[11px] font-bold uppercase tracking-wider text-gray-600 mb-1">Reachable Phone Number *</label>
      <input id="handoverCbPhone" name="callback_phone" type="tel" required autofocus value="<?= htmlspecialchars($handoverPhoneDefault) ?>" placeholder="+63 917 555 0199" class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-brand-coral/30 focus:border-brand-coral">
    </div>
    <div>
      <label for="handoverCbWindow" class="block text-[11px] font-bold uppercase tracking-wider text-gray-600 mb-1">Preferred Callback Window</label>
      <select id="handoverCbWindow" name="callback_window" class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-brand-coral/30 focus:border-brand-coral">
        <option value="Morning (9:00 AM – 12:00 PM PHT)">Morning (9:00 AM – 12:00 PM PHT)</option>
        <option value="Afternoon (1:00 PM – 4:00 PM PHT)" selected>Afternoon (1:00 PM – 4:00 PM PHT)</option>
        <option value="Late Afternoon (4:00 PM – 6:00 PM PHT)">Late Afternoon (4:00 PM – 6:00 PM PHT)</option>
      </select>
    </div>
    <div>
      <label for="handoverCbNote" class="block text-[11px] font-bold uppercase tracking-wider text-gray-600 mb-1">Message / Pickup Adjustment Note (Optional)</label>
      <textarea id="handoverCbNote" name="callback_note" rows="3" placeholder="e.g. Requesting Saturday morning pickup or clarification on adoption fee..." class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-brand-coral/30 focus:border-brand-coral resize-y"></textarea>
    </div>
    <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
      <button type="button" id="cancelHandoverCallbackBtn" class="px-4 py-2 rounded-lg border border-gray-200 bg-white hover:bg-gray-50 text-xs font-semibold text-gray-700 transition cursor-pointer">Cancel</button>
      <button type="submit" class="px-4 py-2 rounded-lg bg-brand-coral hover:bg-brand-coral-hover text-xs font-bold text-white shadow-sm transition cursor-pointer">Submit Callback Request</button>
    </div>
  </form>
</dialog>

<!-- Live Remote & Photo-to-Contract Adopter Sign-Off Popup -->
<dialog id="adopterSignoffDialog" closedby="closerequest" aria-labelledby="adopterSignoffTitle" class="p-0 rounded-2xl border border-gray-200 shadow-2xl w-[95vw] max-w-2xl bg-white text-brand-dark m-auto overflow-hidden">
  <div class="bg-brand-dark text-white px-6 py-4 flex items-center justify-between gap-4">
    <div>
      <div class="flex items-center gap-2">
        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
        <span id="popupSignoffEyebrow" class="text-[10px] font-bold uppercase tracking-wider text-emerald-300">
          <?= !empty($activeSignoffReq['active'])
              ? ('LIVE SHELTER SIGN-OFF REQUEST • ' . htmlspecialchars((string)$activeSignoffReq['contract_num']))
              : ('DIGITAL CONTRACT SIGN-OFF • ' . htmlspecialchars($sigDocId)) ?>
        </span>
      </div>
      <h1 id="adopterSignoffTitle" class="text-base sm:text-lg font-bold text-white leading-snug mt-0.5">
        Sign Adoption Contract for <?= htmlspecialchars($petTarget) ?>
      </h1>
      <p id="popupSignoffSubtitle" class="text-[11px] text-gray-300 mt-0.5">
        <?= !empty($activeSignoffReq['active'])
            ? ('Requested by ' . htmlspecialchars((string)$activeSignoffReq['requested_by']) . ' — choose Photo Signature Transfer or Digital E-Sign below.')
            : 'Take a photo of your signature on paper to transfer it cleanly onto the contract, or sign digitally.' ?>
      </p>
    </div>
    <form method="dialog" class="m-0 shrink-0">
      <button type="submit" aria-label="Close contract sign-off popup" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-sm font-bold transition cursor-pointer">✕</button>
    </form>
  </div>

  <div class="p-5 sm:p-6 space-y-4 max-h-[82vh] overflow-y-auto custom-scroll text-xs">
    <!-- Primary 2-Mode Choice Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
      <button type="button" id="popupModePhotoBtn" autofocus onclick="setPopupSignMode('photo')" class="text-left p-3 rounded-xl border-2 border-brand-coral bg-brand-coral-soft transition-all cursor-pointer">
        <div class="flex items-center justify-between">
          <span class="font-bold text-brand-dark text-xs flex items-center gap-1.5"><span>📷</span> Take Photo &amp; Transfer</span>
          <span class="text-[9px] font-bold uppercase px-1.5 py-0.5 rounded bg-brand-coral text-white">Paper → Text</span>
        </div>
        <p class="text-[11px] text-gray-600 mt-1 leading-snug">Snap or upload a photo of your handwritten signature — paper background is removed automatically and transferred onto the contract line.</p>
      </button>
      <button type="button" id="popupModeDigitalBtn" onclick="setPopupSignMode('digital')" class="text-left p-3 rounded-xl border-2 border-gray-200 bg-white hover:border-gray-300 transition-all cursor-pointer">
        <div class="flex items-center justify-between">
          <span class="font-bold text-brand-dark text-xs flex items-center gap-1.5"><span>✍️</span> Do It Digital</span>
          <span class="text-[9px] font-bold uppercase px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">Draw / Type</span>
        </div>
        <p class="text-[11px] text-gray-600 mt-1 leading-snug">Draw directly using your finger, mouse, or stylus — or generate a typed RA 8792 electronic script signature.</p>
      </button>
    </div>

    <!-- Ink Color Selector (shared across Photo Transfer & Digital Draw) -->
    <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded-lg bg-stone-50 border border-gray-200">
      <span class="text-[11px] font-bold uppercase tracking-wider text-gray-500">Signature Ink Style</span>
      <div class="flex items-center gap-2">
        <button type="button" data-popup-ink="#1F1F1F" onclick="setPopupInkColor('#1F1F1F', this)" class="popup-ink-btn inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-white border-2 border-brand-coral text-gray-900 cursor-pointer">
          <span class="w-2.5 h-2.5 rounded-full bg-[#1F1F1F]"></span> Black Ink
        </button>
        <button type="button" data-popup-ink="#1E3A8A" onclick="setPopupInkColor('#1E3A8A', this)" class="popup-ink-btn inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-white border border-gray-200 text-gray-600 cursor-pointer">
          <span class="w-2.5 h-2.5 rounded-full bg-[#1E3A8A]"></span> Blue Ink
        </button>
        <button type="button" data-popup-ink="#a8312a" onclick="setPopupInkColor('#a8312a', this)" class="popup-ink-btn inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-white border border-gray-200 text-gray-600 cursor-pointer">
          <span class="w-2.5 h-2.5 rounded-full bg-[#a8312a]"></span> Crimson Seal
        </button>
      </div>
    </div>

    <!-- OPTION A: PHOTO CAPTURE & AUTO-TRANSFER TO CONTRACT TEXT -->
    <div id="popupPhotoPane" class="space-y-3">
      <!-- Capture Source Controls -->
      <div class="flex flex-wrap items-center gap-2">
        <button type="button" id="popupStartCameraBtn" class="px-3.5 py-2 rounded-lg bg-brand-dark hover:bg-black text-white text-xs font-bold inline-flex items-center gap-1.5 shadow-xs cursor-pointer">
          <span>📸</span> <span id="popupStartCameraLabel">Use Live Camera</span>
        </button>
        <label class="px-3.5 py-2 rounded-lg bg-white border border-gray-300 hover:border-brand-coral text-brand-dark text-xs font-bold inline-flex items-center gap-1.5 shadow-xs cursor-pointer">
          <span>🖼️</span>
          <span>Take / Upload Photo</span>
          <input type="file" id="popupPhotoFileInput" accept="image/*" capture="environment" class="sr-only">
        </label>
        <button type="button" id="popupRetakePhotoBtn" class="hidden px-3 py-2 rounded-lg bg-stone-100 hover:bg-stone-200 text-gray-700 text-xs font-semibold cursor-pointer">
          Retake / Clear
        </button>
      </div>

      <!-- Live Camera Viewport (Hidden until camera started) -->
      <div id="popupCameraBox" class="hidden relative rounded-xl overflow-hidden bg-gray-950 border border-gray-800">
        <video id="popupCameraVideo" autoplay playsinline muted class="w-full max-h-60 object-cover block"></video>
        <!-- Signature Framing Guide Overlay -->
        <div class="pointer-events-none absolute inset-0 flex items-center justify-center p-6">
          <div class="w-full max-w-md h-28 border-2 border-dashed border-white/90 rounded-xl shadow-[0_0_0_9999px_rgba(0,0,0,0.38)] flex items-end justify-center pb-1.5">
            <span class="text-[10px] font-bold uppercase tracking-wider text-white bg-black/60 px-2 py-0.5 rounded">Center written signature inside box</span>
          </div>
        </div>
        <div class="p-3 bg-gray-900 flex items-center justify-between gap-2">
          <span class="text-[11px] text-gray-300">Sign darkly on plain white paper, then tap Capture.</span>
          <div class="flex items-center gap-2">
            <button type="button" id="popupStopCameraBtn" class="px-3 py-1.5 rounded-lg bg-gray-700 hover:bg-gray-600 text-white text-xs font-semibold cursor-pointer">Stop</button>
            <button type="button" id="popupCaptureFrameBtn" class="px-4 py-1.5 rounded-lg bg-brand-coral hover:bg-brand-coral-hover text-white text-xs font-bold shadow-sm cursor-pointer">Capture Signature</button>
          </div>
        </div>
      </div>

      <p id="popupCameraHint" class="text-[11px] text-gray-500">
        Tip: Write your signature clearly with dark pen on white paper. We automatically strip the paper background and transfer only your clean ink onto the contract signature line below.
      </p>

      <!-- Cleanliness / Threshold Slider (shown once a photo is captured/uploaded) -->
      <div id="popupPhotoControls" class="hidden rounded-xl border border-gray-200 bg-stone-50 p-3 space-y-2">
        <div class="flex items-center justify-between gap-2 text-[11px]">
          <label for="popupThresholdSlider" class="font-bold text-gray-700">Ink Transfer Cleanliness (Remove Paper Background)</label>
          <span id="popupThresholdValue" class="font-mono font-bold text-brand-coral">Balanced (30)</span>
        </div>
        <input id="popupThresholdSlider" type="range" min="12" max="72" value="30" class="w-full accent-[#E05A4F] cursor-pointer">
        <div class="flex justify-between text-[10px] text-gray-400">
          <span>← Capture fainter strokes</span>
          <span>Remove darker shadows →</span>
        </div>
      </div>

      <!-- Live "Transferred onto Contract Text Line" Preview -->
      <div class="rounded-xl border-2 border-dashed border-gray-300 bg-white p-4 space-y-2">
        <div class="flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-gray-400">
          <span>LIVE CONTRACT SIGNATURE TRANSFER PREVIEW</span>
          <span id="popupPhotoExtractStatus" class="font-mono text-amber-600">Awaiting Photo</span>
        </div>
        <div class="rounded-lg bg-[#fffdfb] border border-stone-200 p-4 font-serif text-center space-y-1">
          <p class="text-[11px] font-sans text-gray-500 text-left leading-relaxed">
            <strong>IN WITNESS WHEREOF,</strong> the undersigned Adopter hereby accepts full legal custody of <strong><?= htmlspecialchars($petTarget) ?></strong> under the Adoptly Master Rescue Agreement (<?= htmlspecialchars($sigDocId) ?>):
          </p>
          <div class="min-h-[92px] flex items-center justify-center relative pt-2">
            <canvas id="popupExtractedCanvas" width="520" height="150" class="hidden max-h-[88px] max-w-full object-contain"></canvas>
            <span id="popupExtractedPlaceholder" class="text-xs font-sans text-gray-400 italic">Your extracted handwritten signature will transfer here automatically</span>
          </div>
          <div class="border-t-2 border-gray-800 max-w-xs mx-auto pt-1">
            <div id="popupContractLineName" class="text-xs font-sans font-bold text-brand-dark uppercase tracking-wide"><?= htmlspecialchars($applicantName) ?></div>
            <div class="text-[10px] font-sans text-gray-500">Adopter Signatory &bull; <?= date('M d, Y') ?> PHT</div>
          </div>
        </div>
      </div>
    </div>

    <!-- OPTION B: DIGITAL SIGNATURE (DRAW OR TYPE) -->
    <div id="popupDigitalPane" class="hidden space-y-3">
      <div class="inline-flex rounded-lg border border-gray-200 bg-stone-50 p-0.5 text-xs">
        <button type="button" id="popupSubDrawBtn" onclick="setPopupDigitalSub('draw')" class="px-3 py-1 font-semibold rounded-md bg-white text-brand-coral shadow-xs cursor-pointer">
          ✍️ Draw on Pad
        </button>
        <button type="button" id="popupSubTypeBtn" onclick="setPopupDigitalSub('type')" class="px-3 py-1 font-semibold rounded-md text-gray-600 hover:text-brand-dark cursor-pointer">
          ⌨️ Type Script
        </button>
      </div>

      <div id="popupDigitalDrawBox" class="space-y-1.5">
        <div class="relative bg-white border-2 border-dashed border-gray-300 hover:border-brand-coral/60 rounded-xl overflow-hidden p-1">
          <canvas id="popupDrawCanvas" class="w-full h-36 bg-white cursor-crosshair touch-none block" style="touch-action: none;"></canvas>
          <button type="button" onclick="clearPopupDrawCanvas()" class="absolute top-2 right-2 px-2.5 py-1 text-[11px] font-semibold bg-stone-100 hover:bg-stone-200 text-gray-600 rounded-md cursor-pointer">Clear</button>
          <span class="pointer-events-none absolute bottom-2 left-3 text-[10px] text-gray-400 font-mono">Draw your digital signature above</span>
        </div>
      </div>

      <div id="popupDigitalTypeBox" class="hidden">
        <div class="bg-[#fffdfb] border-2 border-gray-300 rounded-xl p-5 text-center space-y-1">
          <span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">DIGITAL E-SIGN SCRIPT PREVIEW</span>
          <div id="popupTypedPreview" class="text-3xl sm:text-4xl italic font-serif tracking-wide py-2 min-h-[54px] flex items-center justify-center border-b border-gray-300 text-brand-dark">
            <?= htmlspecialchars($applicantName) ?>
          </div>
          <span class="text-[10px] font-mono text-gray-400">Rendered onto Contract Document Line</span>
        </div>
      </div>
    </div>

    <!-- Signatory Legal Name & Consent -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
      <div>
        <label for="popupLegalName" class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">Full Legal Signatory Name *</label>
        <input id="popupLegalName" type="text" value="<?= htmlspecialchars($applicantName) ?>" required class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs font-semibold focus:outline-none focus:border-brand-coral focus:ring-2 focus:ring-brand-coral/20">
      </div>
      <div>
        <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">Legal Compliance Standard</label>
        <div class="w-full px-3 py-2 rounded-lg bg-stone-50 border border-gray-200 text-[11px] font-mono text-gray-600">
          RA 8792 (PH E-Commerce Act) &bull; SHA-256
        </div>
      </div>
    </div>

    <label class="flex items-start gap-2.5 cursor-pointer">
      <input type="checkbox" id="popupLegalConsent" checked class="mt-0.5 h-4 w-4 rounded border-gray-300 text-brand-coral focus:ring-brand-coral">
      <span class="text-[11px] text-gray-600 leading-snug">
        I confirm I am at least 18 years old, the legal adopter named above, and agree to bind this signature to the Adoptly Master Adoption Agreement for <strong><?= htmlspecialchars($petTarget) ?></strong>.
      </span>
    </label>

    <div id="popupSignFeedback" class="hidden rounded-lg p-3 text-xs font-semibold"></div>

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-3 border-t border-gray-100">
      <span class="text-[10px] font-mono text-gray-400">Syncs immediately to Shelter Admin Contracts</span>
      <div class="flex items-center justify-end gap-2">
        <button type="button" id="popupSignCancelBtn" class="px-4 py-2 rounded-lg border border-gray-200 bg-white hover:bg-gray-50 text-xs font-semibold text-gray-700 cursor-pointer">Cancel</button>
        <button type="button" id="popupSignSubmitBtn" class="px-5 py-2.5 rounded-lg bg-brand-coral hover:bg-brand-coral-hover text-white text-xs font-bold shadow-sm inline-flex items-center gap-1.5 cursor-pointer">
          <span>✓</span>
          <span id="popupSignSubmitLabel">Transfer &amp; Execute Contract</span>
        </button>
      </div>
    </div>
  </div>
</dialog>

<!-- Print or Download Contract Choice Dialog -->
<dialog id="contractPrintDownloadDialog" closedby="any" aria-labelledby="contractPrintDownloadTitle" class="p-0 rounded-2xl border border-gray-200 shadow-2xl w-[94vw] max-w-lg bg-white text-brand-dark m-auto overflow-hidden">
  <div class="bg-brand-dark text-white px-6 py-4 flex items-center justify-between gap-4">
    <div>
      <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-300 block">CERTIFIED ADOPTION CONTRACT &bull; <?= htmlspecialchars($sigDocId) ?></span>
      <h1 id="contractPrintDownloadTitle" class="text-base font-bold text-white leading-snug mt-0.5">Download or Print Contract Copy</h1>
    </div>
    <form method="dialog" class="m-0 shrink-0">
      <button type="submit" aria-label="Close print or download dialog" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-sm font-bold transition cursor-pointer">✕</button>
    </form>
  </div>

  <div class="p-6 space-y-4 text-xs">
    <p class="text-gray-600 leading-relaxed">
      Choose how you would like to save your signed Adoption Contract for <strong><?= htmlspecialchars($petTarget) ?></strong>. Both options include your recorded signature and are formatted cleanly onto <strong>1 single sheet of paper</strong> without mid-page cuts.
    </p>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
      <!-- Option 1: Download Offline Copy -->
      <a id="downloadContractCopyLink" href="Dashboard_successfulApplication.php<?= htmlspecialchars($appQuery) ?>&amp;kit=contract&amp;download=1" class="group rounded-xl border-2 border-gray-200 hover:border-brand-coral hover:bg-brand-coral-soft/60 p-4 flex flex-col justify-between gap-3 transition-all text-left">
        <div class="space-y-1.5">
          <div class="w-9 h-9 rounded-lg bg-stone-100 group-hover:bg-brand-coral group-hover:text-white text-brand-dark flex items-center justify-center transition-colors">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" stroke-linecap="round" stroke-linejoin="round"></path></svg>
          </div>
          <div class="font-bold text-sm text-brand-dark">Download Copy</div>
          <p class="text-[11px] text-gray-500 leading-snug">Save an offline Certified Contract file (.html) with your embedded signature to keep or print anytime.</p>
        </div>
        <span class="text-[11px] font-bold text-brand-coral inline-flex items-center gap-1">Download Now ↓</span>
      </a>

      <!-- Option 2: Print / Save as PDF (1-Page Clean Sheet) -->
      <button type="button" id="confirmPrintContractBtn" autofocus class="group rounded-xl border-2 border-emerald-500 bg-emerald-50/40 hover:bg-emerald-50 p-4 flex flex-col justify-between gap-3 transition-all text-left cursor-pointer">
        <div class="space-y-1.5">
          <div class="w-9 h-9 rounded-lg bg-emerald-600 text-white flex items-center justify-center">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" stroke-linecap="round" stroke-linejoin="round"></path></svg>
          </div>
          <div class="font-bold text-sm text-brand-dark">Print / Save as PDF</div>
          <p class="text-[11px] text-gray-600 leading-snug">Open print preview formatted to fit cleanly onto <strong>1 uncut sheet</strong> (no sidebar or dashboard clutter).</p>
        </div>
        <span class="text-[11px] font-bold text-emerald-700 inline-flex items-center gap-1">Open Print Preview →</span>
      </button>
    </div>

    <div class="pt-3 border-t border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-[11px]">
      <button type="button" id="confirmPrintFullDossierBtn" class="text-gray-500 hover:text-brand-coral font-semibold underline decoration-dotted text-left cursor-pointer">
        Or print full handover checklist (paginated part-by-part)
      </button>
      <button type="button" id="cancelContractPrintBtn" class="px-3.5 py-1.5 rounded-lg border border-gray-200 bg-white hover:bg-gray-50 text-gray-700 font-semibold cursor-pointer self-end sm:self-auto">Cancel</button>
    </div>
  </div>
</dialog>
</main>
<!-- END: MainContent -->
<div id="footer-placeholder"></div>

<!-- Dedicated Single-Sheet Printable Certified Adoption Contract (Hidden on Screen, Isolated When Printing) -->
<article id="printableContractSheet" aria-hidden="true">
  <?php
    $pSigName = trim((string)($existingSig['name'] ?? $applicantName)) ?: $applicantName;
    $pSigTime = !empty($existingSig['signed_at']) ? (date('M d, Y • g:i A', strtotime((string)$existingSig['signed_at'])) . ' PHT') : (date('M d, Y • g:i A') . ' PHT');
    $pSigIp = trim((string)($existingSig['ip'] ?? '127.0.0.1'));
    $pSigHash = trim((string)($existingSig['hash'] ?? ''));
    $pSigHashShort = $pSigHash !== '' ? ('#' . substr($pSigHash, 0, 18) . '...') : 'Pending Execution';
    $pSigStamp = $pSigHash !== '' ? strtoupper(substr($pSigHash, 0, 8)) : $refShortCode;
    $pShelterStamp = strtoupper(substr(md5($shelterLocationDisplay), 0, 4));
    $pShelterHash = '#' . substr(md5($appRef . '|' . $shelterLocationDisplay), 0, 14) . '...';
  ?>
  <div style="border:1px solid #d1d5db;border-radius:12px;overflow:hidden;background:#ffffff;font-family:'Poppins',system-ui,sans-serif;color:#1F1F1F;">
    <!-- Header Band -->
    <div style="background:#1F1F1F;color:#ffffff;padding:16px 20px;display:flex;justify-content:space-between;align-items:flex-start;gap:16px;break-inside:avoid;page-break-inside:avoid;">
      <div>
        <div style="display:inline-block;background:#E05A4F;color:#ffffff;font-size:9px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;padding:2px 8px;border-radius:999px;margin-bottom:5px;">ADOPTLY CERTIFIED LEGAL DOCUMENT</div>
        <h1 style="margin:0;font-size:17px;font-weight:700;line-height:1.25;">Master Adoption Contract &amp; Bill of Custody</h1>
        <div style="font-size:11px;color:#d1d5db;margin-top:2px;">Binding transfer of humane companion custody &bull; RA 8792 &amp; RA 8485 Compliant</div>
      </div>
      <div style="text-align:right;font-family:ui-monospace,monospace;font-size:10px;color:#cbd5e1;line-height:1.45;">
        <div style="color:#ffffff;font-weight:700;font-size:11px;"><?= htmlspecialchars($sigDocId) ?></div>
        <div>Ref: <?= htmlspecialchars($appRef) ?></div>
        <div>Issued: <?= htmlspecialchars(date('M d, Y')) ?></div>
      </div>
    </div>

    <!-- Body -->
    <div style="padding:14px 18px;display:flex;flex-direction:column;gap:11px;">
      <!-- Parties & Pet Grid -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;break-inside:avoid;page-break-inside:avoid;">
        <div style="border:1px solid #e5e7eb;border-radius:10px;padding:10px 12px;background:#fafafa;">
          <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:0.05em;color:#111827;margin-bottom:6px;">Contracting Parties</div>
          <div style="font-size:11px;display:flex;flex-direction:column;gap:4px;">
            <div style="display:flex;justify-content:space-between;gap:8px;border-bottom:1px dashed #e5e7eb;padding-bottom:3px;"><span style="color:#6b7280;">Issuing Shelter</span><strong style="text-align:right;"><?= htmlspecialchars($shelterLocationDisplay) ?></strong></div>
            <div style="display:flex;justify-content:space-between;gap:8px;border-bottom:1px dashed #e5e7eb;padding-bottom:3px;"><span style="color:#6b7280;">Coordinator</span><strong style="text-align:right;"><?= htmlspecialchars($reviewerName) ?></strong></div>
            <div style="display:flex;justify-content:space-between;gap:8px;border-bottom:1px dashed #e5e7eb;padding-bottom:3px;"><span style="color:#6b7280;">Legal Adopter</span><strong style="text-align:right;"><?= htmlspecialchars($pSigName) ?></strong></div>
            <div style="display:flex;justify-content:space-between;gap:8px;"><span style="color:#6b7280;">Application ID</span><strong style="font-family:ui-monospace,monospace;text-align:right;"><?= htmlspecialchars($appRef) ?></strong></div>
          </div>
        </div>

        <div style="border:1px solid #e5e7eb;border-radius:10px;padding:10px 12px;background:#fafafa;">
          <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:0.05em;color:#111827;margin-bottom:6px;">Companion Identification</div>
          <div style="font-size:11px;display:flex;flex-direction:column;gap:4px;">
            <div style="display:flex;justify-content:space-between;gap:8px;border-bottom:1px dashed #e5e7eb;padding-bottom:3px;"><span style="color:#6b7280;">Companion Name</span><strong style="text-align:right;"><?= htmlspecialchars($petTarget) ?></strong></div>
            <div style="display:flex;justify-content:space-between;gap:8px;border-bottom:1px dashed #e5e7eb;padding-bottom:3px;"><span style="color:#6b7280;">Species &amp; Breed</span><strong style="text-align:right;"><?= htmlspecialchars($petSpecies . ' • ' . $petBreedLabel) ?></strong></div>
            <div style="display:flex;justify-content:space-between;gap:8px;border-bottom:1px dashed #e5e7eb;padding-bottom:3px;"><span style="color:#6b7280;">Profile</span><strong style="text-align:right;"><?= htmlspecialchars($ageWeightLabel) ?></strong></div>
            <div style="display:flex;justify-content:space-between;gap:8px;"><span style="color:#6b7280;">Microchip / Fee</span><strong style="font-family:ui-monospace,monospace;text-align:right;"><?= htmlspecialchars($microchipDisplay) ?> &bull; <?= htmlspecialchars($feeFormatted) ?></strong></div>
          </div>
        </div>
      </div>

      <!-- 4 Covenants -->
      <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:7px;break-inside:avoid;page-break-inside:avoid;">
        <div style="border:1px solid #e5e7eb;border-radius:8px;padding:8px 9px;background:#fafafa;">
          <div style="font-size:9px;font-weight:700;color:#E05A4F;letter-spacing:0.04em;margin-bottom:2px;">NON-TRANSFERABLE</div>
          <div style="font-size:10px;color:#4b5563;line-height:1.3;">Cannot be rehomed without shelter approval.</div>
        </div>
        <div style="border:1px solid #e5e7eb;border-radius:8px;padding:8px 9px;background:#fafafa;">
          <div style="font-size:9px;font-weight:700;color:#E05A4F;letter-spacing:0.04em;margin-bottom:2px;">HUMANE STANDARD</div>
          <div style="font-size:10px;color:#4b5563;line-height:1.3;">Indoor boarding, nutrition &amp; routine vet care.</div>
        </div>
        <div style="border:1px solid #e5e7eb;border-radius:8px;padding:8px 9px;background:#fafafa;">
          <div style="font-size:9px;font-weight:700;color:#E05A4F;letter-spacing:0.04em;margin-bottom:2px;">SPAY / NEUTER</div>
          <div style="font-size:10px;color:#4b5563;line-height:1.3;">Certified by <?= htmlspecialchars($shelterLocationDisplay) ?>.</div>
        </div>
        <div style="border:1px solid #e5e7eb;border-radius:8px;padding:8px 9px;background:#fafafa;">
          <div style="font-size:9px;font-weight:700;color:#E05A4F;letter-spacing:0.04em;margin-bottom:2px;">RETURN GRACE</div>
          <div style="font-size:10px;color:#4b5563;line-height:1.3;">Guaranteed shelter intake return anytime.</div>
        </div>
      </div>

      <!-- Verbatim Clauses -->
      <div style="border:1px solid #e5e7eb;border-left:4px solid #E05A4F;border-radius:10px;padding:11px 14px;background:#fafafa;break-inside:avoid;page-break-inside:avoid;">
        <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:0.05em;color:#111827;margin-bottom:6px;">Master Rescue Agreement &amp; Legal Custody Clauses</div>
        <p style="margin:0 0 6px;font-size:10.5px;line-height:1.48;color:#374151;"><strong>1. Parties &amp; Identification:</strong> This Agreement is executed between <strong><?= htmlspecialchars($shelterLocationDisplay) ?></strong> ("Shelter") and <strong><?= htmlspecialchars($pSigName) ?></strong> ("Adopter", Ref <?= htmlspecialchars($appRef) ?>) governing permanent humane adoption of <strong><?= htmlspecialchars($petTarget) ?></strong> (Microchip ID: <?= htmlspecialchars($microchipDisplay) ?>).</p>
        <p style="margin:0 0 6px;font-size:10.5px;line-height:1.48;color:#374151;"><strong>2. Humane Care &amp; Reclamation:</strong> Adopter commits to provide proper nourishment, humane indoor shelter, prompt medical treatment, annual vaccinations, and full compliance with RA 8485 (Philippine Animal Welfare Act) and local leash/licensing ordinances. The Shelter retains reclamation rights if gross negligence or abuse is formally reported.</p>
        <p style="margin:0;font-size:10.5px;line-height:1.48;color:#374151;"><strong>3. Legal Liability &amp; Electronic Execution:</strong> Adopter assumes full legal and financial responsibility for the companion upon handover. Electronic or transferred handwritten signatures captured on the Adoptly Ledger are legally binding under Republic Act No. 8792 (PH E-Commerce Act).</p>
      </div>

      <!-- Dual Cryptographic Signatures -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;break-inside:avoid;page-break-inside:avoid;">
        <div style="border:1px solid #e5e7eb;border-radius:10px;padding:11px 12px;background:#fafafa;">
          <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:6px;margin-bottom:7px;">
            <div>
              <div style="font-size:9px;font-weight:700;color:#6b7280;text-transform:uppercase;">Authorized Shelter Signatory</div>
              <div style="font-size:12px;font-weight:700;color:#111827;"><?= htmlspecialchars($reviewerName) ?></div>
              <div style="font-size:9.5px;color:#6b7280;"><?= htmlspecialchars($reviewerRole) ?></div>
            </div>
            <span style="background:#dcfce7;color:#166534;font-size:9px;font-weight:700;padding:2px 7px;border-radius:999px;font-family:ui-monospace,monospace;">✓ VERIFIED</span>
          </div>
          <div style="background:#ffffff;border:1px solid #e5e7eb;border-radius:8px;padding:8px;min-height:68px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;">
            <svg width="180" height="40" viewBox="0 0 240 50" fill="none" stroke="#475569" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M10 32 C 30 10, 45 42, 60 20 C 70 5, 80 40, 95 18 C 110 5, 125 35, 140 22 C 160 8, 175 40, 195 24 C 210 12, 225 30, 235 20"></path>
              <path d="M40 38 L 180 38" stroke-dasharray="4 2"></path>
            </svg>
            <div style="font-size:8.5px;font-family:ui-monospace,monospace;color:#9ca3af;">STAMP #PH-VET-<?= htmlspecialchars($pShelterStamp) ?></div>
          </div>
          <div style="margin-top:6px;font-size:9.5px;color:#4b5563;font-family:ui-monospace,monospace;display:flex;justify-content:space-between;gap:6px;">
            <span><?= htmlspecialchars($shelterLocationDisplay) ?></span>
            <span><?= htmlspecialchars($pShelterHash) ?></span>
          </div>
        </div>

        <div style="border:1.5px solid #86efac;border-radius:10px;padding:11px 12px;background:#f0fdf4;">
          <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:6px;margin-bottom:7px;">
            <div>
              <div style="font-size:9px;font-weight:700;color:#065f46;text-transform:uppercase;">Adopter Signatory</div>
              <div style="font-size:12px;font-weight:700;color:#111827;"><?= htmlspecialchars($pSigName) ?></div>
              <div style="font-size:9.5px;color:#4b5563;"><?= htmlspecialchars($loggedInUser) ?></div>
            </div>
            <span style="background:#dcfce7;color:#166534;font-size:9px;font-weight:700;padding:2px 7px;border-radius:999px;font-family:ui-monospace,monospace;">✓ <?= $isContractSigned ? 'EXECUTED' : 'PENDING' ?></span>
          </div>
          <div style="background:#ffffff;border:1px solid #bbf7d0;border-radius:8px;padding:8px;min-height:68px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;">
            <?php if (!empty($existingSig['signature']) && str_starts_with((string)$existingSig['signature'], 'data:image')): ?>
              <img src="<?= htmlspecialchars((string)$existingSig['signature']) ?>" alt="Adopter Recorded Signature" style="max-height:50px;max-width:210px;object-fit:contain;display:block;" />
            <?php else: ?>
              <span style="font-family:Georgia,serif;font-style:italic;font-size:20px;font-weight:700;color:#1F1F1F;"><?= htmlspecialchars($pSigName) ?></span>
            <?php endif; ?>
            <div style="font-size:8.5px;font-family:ui-monospace,monospace;color:#9ca3af;">STAMP #ESIGN-<?= htmlspecialchars($pSigStamp) ?></div>
          </div>
          <div style="margin-top:6px;font-size:9.5px;color:#065f46;font-family:ui-monospace,monospace;display:flex;justify-content:space-between;gap:6px;flex-wrap:wrap;">
            <span><?= htmlspecialchars($pSigTime) ?> &bull; IP <?= htmlspecialchars($pSigIp) ?></span>
            <strong><?= htmlspecialchars($pSigHashShort) ?></strong>
          </div>
        </div>
      </div>
    </div>

    <!-- Footer -->
    <div style="border-top:1px solid #e5e7eb;background:#f9fafb;padding:9px 18px;display:flex;justify-content:space-between;align-items:center;gap:10px;font-size:9.5px;color:#6b7280;break-inside:avoid;page-break-inside:avoid;">
      <span>Adoptly Philippines Animal Welfare Ledger &bull; <?= htmlspecialchars($shelterLocationDisplay) ?></span>
      <span style="font-family:ui-monospace,monospace;">RA 8792 &amp; RA 8485 Certified Copy</span>
    </div>
  </div>
</article>
<script src="Js/Components.js"></script>


<script>
(function() {
  let currentSigMode = 'draw';
  let hasDrawnOnCanvas = false;
  let lastCanvasWidth = 0;

  window.switchSignatureTab = function(mode) {
    currentSigMode = mode;
    const sigTypeInput = document.getElementById('signatureTypeInput');
    if (sigTypeInput) sigTypeInput.value = mode;

    const drawTab = document.getElementById('drawSignatureTab');
    const typeTab = document.getElementById('typeSignatureTab');
    const tabDrawBtn = document.getElementById('tabDrawBtn');
    const tabTypeBtn = document.getElementById('tabTypeBtn');

    if (mode === 'draw') {
      if (drawTab) drawTab.classList.remove('hidden');
      if (typeTab) typeTab.classList.add('hidden');
      if (tabDrawBtn) tabDrawBtn.className = 'px-3 py-1 font-semibold rounded-md bg-white text-brand-coral shadow-xs';
      if (tabTypeBtn) tabTypeBtn.className = 'px-3 py-1 font-semibold rounded-md text-gray-600 hover:text-brand-dark';
      resizeSignCanvas(false);
    } else {
      if (drawTab) drawTab.classList.add('hidden');
      if (typeTab) typeTab.classList.remove('hidden');
      if (tabTypeBtn) tabTypeBtn.className = 'px-3 py-1 font-semibold rounded-md bg-white text-brand-coral shadow-xs';
      if (tabDrawBtn) tabDrawBtn.className = 'px-3 py-1 font-semibold rounded-md text-gray-600 hover:text-brand-dark';
      const legalNameInput = document.getElementById('legalName');
      if (legalNameInput) updateTypePreview(legalNameInput.value);
    }
  };

  window.updateTypePreview = function(val) {
    const preview = document.getElementById('typeSignaturePreview');
    if (preview) {
      preview.textContent = val.trim() || 'Your Signature';
    }
  };

  const signCanvas = document.getElementById('signatureCanvas');
  let signCtx = null;
  let isPainting = false;

  window.resizeSignCanvas = function(force) {
    if (!signCanvas) return;
    const rect = signCanvas.getBoundingClientRect();
    if (rect.width <= 0 || rect.height <= 0) return;

    const roundedWidth = Math.round(rect.width);
    // Ignore height-only mobile viewport resizes (e.g. browser address bar showing/hiding)
    if (!force && lastCanvasWidth > 0 && Math.abs(roundedWidth - lastCanvasWidth) < 2) {
      return;
    }

    // Preserve existing drawn bitmap across width resizes
    let snapshot = null;
    if (hasDrawnOnCanvas && signCanvas.width > 0 && signCanvas.height > 0) {
      snapshot = document.createElement('canvas');
      snapshot.width = signCanvas.width;
      snapshot.height = signCanvas.height;
      const snapCtx = snapshot.getContext('2d');
      if (snapCtx) {
        snapCtx.drawImage(signCanvas, 0, 0);
      }
    }

    const dpr = window.devicePixelRatio || 1;
    signCanvas.width = rect.width * dpr;
    signCanvas.height = rect.height * dpr;
    signCtx = signCanvas.getContext('2d');
    signCtx.scale(dpr, dpr);
    signCtx.lineWidth = 2.5;
    signCtx.lineCap = 'round';
    signCtx.lineJoin = 'round';
    signCtx.strokeStyle = '#1F1F1F';

    if (snapshot) {
      signCtx.drawImage(snapshot, 0, 0, rect.width, rect.height);
    }
    lastCanvasWidth = roundedWidth;
  };

  window.clearSignatureCanvas = function() {
    if (!signCanvas || !signCtx) return;
    signCtx.save();
    signCtx.setTransform(1, 0, 0, 1, 0, 0);
    signCtx.clearRect(0, 0, signCanvas.width, signCanvas.height);
    signCtx.restore();
    hasDrawnOnCanvas = false;
  };

  if (signCanvas) {
    setTimeout(function() { resizeSignCanvas(true); }, 200);
    window.addEventListener('resize', function() { resizeSignCanvas(false); });

    function getCanvasCoords(e) {
      const rect = signCanvas.getBoundingClientRect();
      const cx = (e.touches && e.touches.length > 0) ? e.touches[0].clientX : e.clientX;
      const cy = (e.touches && e.touches.length > 0) ? e.touches[0].clientY : e.clientY;
      return {
        x: cx - rect.left,
        y: cy - rect.top
      };
    }

    function startPaint(e) {
      isPainting = true;
      hasDrawnOnCanvas = true;
      const pos = getCanvasCoords(e);
      if (signCtx) {
        signCtx.beginPath();
        signCtx.moveTo(pos.x, pos.y);
      }
      if (e.cancelable && e.type.startsWith('touch')) e.preventDefault();
    }

    function paint(e) {
      if (!isPainting || !signCtx) return;
      const pos = getCanvasCoords(e);
      signCtx.lineTo(pos.x, pos.y);
      signCtx.stroke();
      if (e.cancelable && e.type.startsWith('touch')) e.preventDefault();
    }

    function endPaint() {
      if (isPainting && signCtx) {
        signCtx.closePath();
        isPainting = false;
      }
    }

    signCanvas.addEventListener('mousedown', startPaint);
    signCanvas.addEventListener('mousemove', paint);
    signCanvas.addEventListener('mouseup', endPaint);
    signCanvas.addEventListener('mouseleave', endPaint);

    signCanvas.addEventListener('touchstart', startPaint, { passive: false });
    signCanvas.addEventListener('touchmove', paint, { passive: false });
    signCanvas.addEventListener('touchend', endPaint);
  }

  const signForm = document.getElementById('contractSignForm');
  if (signForm) {
    signForm.addEventListener('submit', function(e) {
      const dataInput = document.getElementById('signatureDataInput');
      const legalNameInput = document.getElementById('legalName');
      const legalName = legalNameInput ? legalNameInput.value.trim() : '';

      if (!legalName) {
        alert('Please enter your full legal name.');
        e.preventDefault();
        return;
      }

      if (currentSigMode === 'draw') {
        if (!hasDrawnOnCanvas) {
          alert('Please draw your signature inside the box before executing.');
          e.preventDefault();
          return;
        }
        dataInput.value = signCanvas.toDataURL('image/png');
      } else {
        const offCanvas = document.createElement('canvas');
        offCanvas.width = 400;
        offCanvas.height = 100;
        const offCtx = offCanvas.getContext('2d');
        offCtx.font = "italic 38px 'Brush Script MT', 'Dancing Script', cursive, serif";
        offCtx.fillStyle = '#1F1F1F';
        offCtx.textBaseline = 'middle';
        offCtx.textAlign = 'center';
        offCtx.fillText(legalName, 200, 50);
        dataInput.value = offCanvas.toDataURL('image/png');
      }
    });
  }
  const paymentForm = document.getElementById('paymentSettlementForm');
  if (paymentForm) {
    paymentForm.addEventListener('submit', function(e) {
      const refInput = document.getElementById('referenceNumber');
      const fileInput = document.getElementById('paymentProofInput');
      const hasExisting = document.getElementById('hasExistingPaymentFlag')?.value === '1';
      if (refInput && !refInput.value.trim()) {
        alert('Please enter your payment transaction or reference number.');
        refInput.focus();
        e.preventDefault();
        return;
      }
      if (!hasExisting && (!fileInput || !fileInput.files || fileInput.files.length === 0)) {
        alert('Please upload your payment receipt screenshot or PDF before submitting proof of settlement.');
        const dz = document.getElementById('paymentProofDropzone');
        if (dz) dz.scrollIntoView({ behavior: 'smooth', block: 'center' });
        e.preventDefault();
      }
    });
  }
})();

function selectPaymentChannel(btnEl, channelName) {
  const chosenInput = document.getElementById('chosenChannel');
  if (chosenInput) chosenInput.value = channelName;
  document.querySelectorAll('.pay-channel-btn').forEach(function(btn) {
    btn.className = 'pay-channel-btn py-2 text-xs font-medium rounded-lg border border-gray-200 bg-white text-gray-600 hover:bg-gray-50 flex items-center justify-center';
  });
  if (btnEl) {
    btnEl.className = 'pay-channel-btn py-2 text-xs font-bold rounded-lg border-2 border-brand-coral bg-brand-coral-soft text-brand-coral flex items-center justify-center gap-1 shadow-sm';
  }
  const isBdo = channelName.indexOf('BDO') !== -1;
  const isMaya = channelName.indexOf('Maya') !== -1;
  const destAcc = document.getElementById('channelDestAccount');
  if (destAcc) {
    destAcc.textContent = isBdo ? 'BDO-7721-0048-91' : '0917-882-9402';
  }
  const destLbl = document.getElementById('channelDestLabel');
  if (destLbl) {
    const shelterName = destLbl.getAttribute('data-shelter') || 'Quezon City Animal Shelter';
    const suffix = isBdo ? 'BDO Corporate Account' : (isMaya ? 'Maya Verified Merchant' : 'GCash Verified Merchant');
    destLbl.textContent = shelterName + ' Operations (' + suffix + ')';
  }
}

function handlePaymentProofSelected(inputEl) {
  if (!inputEl || !inputEl.files || !inputEl.files[0]) return;
  const file = inputEl.files[0];
  const lbl = document.getElementById('paymentProofLabel');
  const meta = document.getElementById('paymentProofMeta');
  const dz = document.getElementById('paymentProofDropzone');
  const iconBox = document.getElementById('paymentProofIconBox');
  const badge = document.getElementById('paymentProofActionBadge');
  const sizeKb = Math.max(1, Math.round(file.size / 1024));
  const sizeLabel = sizeKb >= 1024 ? (sizeKb / 1024).toFixed(1) + ' MB' : sizeKb + ' KB';

  if (lbl) {
    lbl.textContent = file.name;
    lbl.className = 'font-bold text-brand-dark font-mono truncate';
  }
  if (meta) meta.textContent = sizeLabel + ' • Ready to submit';
  if (dz) dz.className = 'border border-brand-green/40 bg-brand-green-light/40 hover:bg-brand-green-light/60 rounded-xl p-3 flex items-center justify-between cursor-pointer transition-colors';
  if (iconBox) iconBox.className = 'w-8 h-8 rounded bg-brand-green text-white flex items-center justify-center shrink-0';
  if (badge) badge.textContent = 'Replace';
}

(function() {
  const pickupHubsData = <?= json_encode($pickupHubs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
  const hubRadios = Array.from(document.querySelectorAll('.pickup-hub-radio'));
  const hubCards = Array.from(document.querySelectorAll('.pickup-hub-card'));
  const bayTitleEl = document.getElementById('logisticsBayTitle');
  const hubSubEl = document.getElementById('logisticsHubSubtitle');

  function syncPickupHubStyles(selectedKey) {
    hubCards.forEach(function(card) {
      const key = card.getAttribute('data-hub-card');
      const isSelected = key === selectedKey;
      card.className = 'pickup-hub-card block rounded-xl p-4 relative cursor-pointer transition-colors ' +
        (isSelected ? 'border-2 border-brand-coral bg-brand-coral-soft/50' : 'border border-gray-200 bg-white hover:bg-stone-50');
      const pill = card.querySelector('.hub-status-pill');
      if (pill) {
        pill.textContent = isSelected ? 'SELECTED HUB' : (pill.getAttribute('data-default-tag') || '');
        pill.className = 'hub-status-pill ' + (isSelected
          ? 'bg-brand-coral text-white text-[9px] font-bold px-2 py-0.5 rounded uppercase'
          : 'bg-gray-100 text-gray-600 text-[10px] font-semibold px-2 py-0.5 rounded');
      }
      const mapBtn = card.querySelector('.hub-map-trigger');
      if (mapBtn) {
        mapBtn.className = 'hub-map-trigger text-xs font-semibold hover:underline inline-flex items-center gap-1 shrink-0 ml-2 px-2 py-1 rounded-lg hover:bg-white/80 transition-colors cursor-pointer ' +
          (isSelected ? 'text-brand-coral' : 'text-gray-500 hover:text-brand-coral');
      }
    });
    const meta = pickupHubsData[selectedKey];
    if (meta) {
      if (bayTitleEl) bayTitleEl.textContent = meta.bay;
      if (hubSubEl) hubSubEl.textContent = meta.short_name;
    }
  }

  hubRadios.forEach(function(radio) {
    radio.addEventListener('change', function() {
      if (radio.checked) {
        syncPickupHubStyles(radio.value);
      }
    });
  });

  // Live Mandatory Handover Checklist counter
  const handoverChecks = Array.from(document.querySelectorAll('.handover-check-input'));
  const handoverBadge = document.getElementById('handoverChecklistBadge');
  function syncHandoverBadge() {
    const done = handoverChecks.filter(function(inp) { return inp.checked; }).length;
    if (handoverBadge) {
      handoverBadge.textContent = done + ' of ' + handoverChecks.length + ' Ready';
      handoverBadge.className = 'text-[10px] font-bold px-2 py-0.5 rounded ' +
        (done === handoverChecks.length ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-200 text-gray-700');
    }
  }
  handoverChecks.forEach(function(inp) {
    inp.addEventListener('change', syncHandoverBadge);
  });

  // Offline Facility Map Modal & Custom Inline SVG Schematics
  const mapDialog = document.getElementById('facilityMapDialog');
  const mapTitleEl = document.getElementById('facilityMapTitle');
  const mapSvgWrap = document.getElementById('facilityMapSvgWrap');
  const mapAddrEl = document.getElementById('hubMapAddressValue');
  const mapHoursEl = document.getElementById('hubMapHoursValue');
  const mapHotlineEl = document.getElementById('hubMapHotlineLink');
  const mapLandmarksEl = document.getElementById('hubMapLandmarksValue');
  const mapParkingEl = document.getElementById('hubMapParkingValue');
  const downloadHubDirBtn = document.getElementById('downloadHubDirectionsBtn');
  const mapTabs = Array.from(document.querySelectorAll('.map-hub-tab'));
  const closeMapBtn = document.getElementById('closeFacilityMapBtn');
  const cancelMapBtn = document.getElementById('cancelFacilityMapBtn');
  const selectHubBtn = document.getElementById('selectHubFromMapBtn');
  let activeMapHubKey = <?= json_encode($selectedHubKey) ?>;

  function buildHubMapSvg(hubKey) {
    const schematics = {
      qc_primary: {
        mainRoad: 'KATIPUNAN AVE (C-5)',
        crossRoad: 'AURORA BLVD / LRT-2',
        sideStreet: 'EAST BAY ACCESS RD',
        landmark1: 'LRT-2 Katipunan Stn',
        landmark2: 'Blue Ridge Gate 1',
        pinLabel: 'Adoptly QC Shelter',
        bayLabel: 'East Bay Gate • Stalls 1–8'
      },
      north_annex: {
        mainRoad: 'MINDANAO AVE',
        crossRoad: 'CONGRESSIONAL AVE',
        sideStreet: 'BAHAY TORO LOOP',
        landmark1: 'Congressional Junction',
        landmark2: 'TriNoma / SM North (5m)',
        pinLabel: 'Adoptly North Annex',
        bayLabel: 'Annex Suite 110 • B1 Park'
      },
      makati_curbside: {
        mainRoad: 'PASEO DE ROXAS',
        crossRoad: 'AYALA AVENUE',
        sideStreet: 'VILLAR ST. DRIVE-UP',
        landmark1: 'Ayala Triangle Gardens',
        landmark2: 'Salcedo Park Zone',
        pinLabel: 'Metro South Hub',
        bayLabel: 'Curbside Express Bay'
      }
    };
    const cfg = schematics[hubKey] || schematics.qc_primary;
    return (
      '<svg viewBox="0 0 640 240" class="w-full h-auto block" role="img" aria-label="Offline street schematic map for ' + cfg.pinLabel + '">' +
        '<rect width="640" height="240" fill="#eef2f6"/>' +
        '<rect x="28" y="24" width="170" height="72" rx="10" fill="#dcfce7" stroke="#86efac" stroke-width="1.5"/>' +
        '<text x="113" y="56" text-anchor="middle" font-size="11" font-weight="700" fill="#166534">' + cfg.landmark1 + '</text>' +
        '<text x="113" y="74" text-anchor="middle" font-size="9.5" fill="#15803d">Major Landmark</text>' +
        '<rect x="445" y="142" width="168" height="72" rx="10" fill="#e2e8f0" stroke="#cbd5e1" stroke-width="1.5"/>' +
        '<text x="529" y="176" text-anchor="middle" font-size="11" font-weight="700" fill="#334155">' + cfg.landmark2 + '</text>' +
        '<text x="529" y="193" text-anchor="middle" font-size="9.5" fill="#64748b">Reference Zone</text>' +
        '<path d="M0 120 H640" stroke="#ffffff" stroke-width="26"/>' +
        '<path d="M0 120 H640" stroke="#cbd5e1" stroke-width="2" stroke-dasharray="10 8"/>' +
        '<path d="M270 0 V240" stroke="#ffffff" stroke-width="30"/>' +
        '<path d="M270 0 V240" stroke="#94a3b8" stroke-width="2" stroke-dasharray="10 8"/>' +
        '<path d="M270 120 H415 V72" fill="none" stroke="#E05A4F" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" stroke-dasharray="6 5"/>' +
        '<text x="270" y="228" text-anchor="middle" font-size="10" font-weight="800" fill="#334155" letter-spacing="0.8">' + cfg.mainRoad + '</text>' +
        '<text x="115" y="124" text-anchor="middle" font-size="9.5" font-weight="800" fill="#475569" letter-spacing="0.6">' + cfg.crossRoad + '</text>' +
        '<text x="415" y="138" text-anchor="middle" font-size="9" font-weight="700" fill="#E05A4F">' + cfg.sideStreet + '</text>' +
        '<rect x="330" y="22" width="215" height="62" rx="12" fill="#1F1F1F"/>' +
        '<circle cx="356" cy="53" r="14" fill="#E05A4F"/>' +
        '<path d="M356 44c-3.8 0-7 3-7 6.8 0 5 7 11.2 7 11.2s7-6.2 7-11.2c0-3.8-3.2-6.8-7-6.8zm0 9.2a2.4 2.4 0 110-4.8 2.4 2.4 0 010 4.8z" fill="#ffffff"/>' +
        '<text x="379" y="48" font-size="12" font-weight="800" fill="#ffffff">' + cfg.pinLabel + '</text>' +
        '<text x="379" y="66" font-size="10" font-weight="600" fill="#fda4af">' + cfg.bayLabel + '</text>' +
        '<g transform="translate(585,32)">' +
          '<circle cx="0" cy="0" r="18" fill="#ffffff" stroke="#cbd5e1" stroke-width="1.5"/>' +
          '<text x="0" y="-4" text-anchor="middle" font-size="10" font-weight="800" fill="#1F1F1F">N</text>' +
          '<path d="M0 -13 L4 -4 L0 -6 L-4 -4 Z" fill="#E05A4F"/>' +
        '</g>' +
      '</svg>'
    );
  }

  function renderFacilityMap(hubKey) {
    const meta = pickupHubsData[hubKey] || pickupHubsData.qc_primary;
    activeMapHubKey = meta.key;
    if (mapTitleEl) mapTitleEl.textContent = meta.name;
    if (mapSvgWrap) mapSvgWrap.innerHTML = buildHubMapSvg(meta.key);
    if (mapAddrEl) mapAddrEl.textContent = meta.address;
    if (mapHoursEl) mapHoursEl.textContent = meta.hours + ' • ' + meta.bay;
    if (mapHotlineEl) {
      mapHotlineEl.textContent = meta.hotline;
      mapHotlineEl.setAttribute('href', 'tel:' + meta.hotline_tel);
    }
    if (mapLandmarksEl) mapLandmarksEl.textContent = meta.landmarks;
    if (mapParkingEl) mapParkingEl.textContent = meta.parking;

    mapTabs.forEach(function(tab) {
      const isCurrent = tab.getAttribute('data-map-tab') === meta.key;
      tab.className = 'map-hub-tab px-3 py-1.5 rounded-lg text-xs font-bold border transition cursor-pointer ' +
        (isCurrent ? 'bg-brand-coral text-white border-brand-coral' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50');
    });
  }

  function openFacilityMapModal(hubKey) {
    if (!mapDialog) return;
    renderFacilityMap(hubKey);
    if (typeof mapDialog.showModal === 'function') {
      mapDialog.showModal();
    } else {
      mapDialog.setAttribute('open', '');
    }
  }

  function closeFacilityMapModal() {
    if (!mapDialog) return;
    if (typeof mapDialog.close === 'function') {
      mapDialog.close();
    } else {
      mapDialog.removeAttribute('open');
    }
  }

  document.querySelectorAll('.hub-map-trigger').forEach(function(btn) {
    btn.addEventListener('click', function(e) {
      e.preventDefault();
      e.stopPropagation();
      openFacilityMapModal(btn.getAttribute('data-hub-map') || 'qc_primary');
    });
  });

  mapTabs.forEach(function(tab) {
    tab.addEventListener('click', function() {
      renderFacilityMap(tab.getAttribute('data-map-tab') || 'qc_primary');
    });
  });

  if (closeMapBtn) closeMapBtn.addEventListener('click', closeFacilityMapModal);
  if (cancelMapBtn) cancelMapBtn.addEventListener('click', closeFacilityMapModal);
  if (downloadHubDirBtn) {
    downloadHubDirBtn.addEventListener('click', function() {
      const meta = pickupHubsData[activeMapHubKey] || pickupHubsData.qc_primary;
      const svgMarkup = buildHubMapSvg(meta.key);
      const safeName = String(meta.tab_label || 'Hub').replace(/[^A-Za-z0-9]+/g, '-');
      const slipHtml = '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Adoptly Pickup Directions - ' + meta.name + '</title>' +
        '<style>body{font-family:system-ui,-apple-system,sans-serif;max-width:740px;margin:28px auto;padding:0 18px;color:#1F1F1F;line-height:1.6;}h1{color:#E05A4F;margin:0 0 6px;font-size:22px;}table{width:100%;border-collapse:collapse;margin-top:16px;}td{padding:10px 12px;border:1px solid #e5e7eb;font-size:13px;}td:first-child{font-weight:700;width:32%;background:#fafaf9;}</style></head><body>' +
        '<h1>Adoptly Offline Pickup Directions</h1><p style="margin:0 0 14px;font-size:13px;color:#525252;">' + meta.name + ' • Ref ' + <?= json_encode($appRef) ?> + '</p>' +
        '<div style="border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;">' + svgMarkup + '</div>' +
        '<table><tr><td>Street Address</td><td>' + meta.address + '</td></tr><tr><td>Hours &amp; Bay</td><td>' + meta.hours + ' • ' + meta.bay + '</td></tr><tr><td>Hotline</td><td>' + meta.hotline + '</td></tr><tr><td>Landmarks</td><td>' + meta.landmarks + '</td></tr><tr><td>Parking</td><td>' + meta.parking + '</td></tr></table>' +
        '</body></html>';
      const blob = new Blob([slipHtml], { type: 'text/html;charset=utf-8' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = 'Adoptly-Pickup-Directions-' + safeName + '.html';
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(function() { URL.revokeObjectURL(url); }, 1500);
    });
  }
  if (selectHubBtn) {
    selectHubBtn.addEventListener('click', function() {
      const radioToSelect = hubRadios.find(function(r) { return r.value === activeMapHubKey; });
      if (radioToSelect) {
        radioToSelect.checked = true;
        syncPickupHubStyles(activeMapHubKey);
      }
      closeFacilityMapModal();
    });
  }

  if (mapDialog) {
    mapDialog.addEventListener('close', function() { mapDialog.returnValue = ''; });
  }
  // Handover Counselor Callback Dialog
  const handoverCbDialog = document.getElementById('handoverCallbackDialog');
  const openHandoverCbBtn = document.getElementById('openHandoverCallbackBtn');
  const cancelHandoverCbBtn = document.getElementById('cancelHandoverCallbackBtn');
  if (openHandoverCbBtn && handoverCbDialog) {
    openHandoverCbBtn.addEventListener('click', function() {
      if (!handoverCbDialog.open) handoverCbDialog.showModal();
    });
  }
  if (cancelHandoverCbBtn && handoverCbDialog) {
    cancelHandoverCbBtn.addEventListener('click', function() { handoverCbDialog.close(); });
  }
  if (handoverCbDialog) {
    handoverCbDialog.addEventListener('close', function() { handoverCbDialog.returnValue = ''; });
    if (!('closedBy' in HTMLDialogElement.prototype)) {
      const outsideCb = function(e) {
        const r = handoverCbDialog.getBoundingClientRect();
        return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
      };
      let cbDownOutside = false;
      handoverCbDialog.addEventListener('pointerdown', function(e) { cbDownOutside = outsideCb(e); });
      handoverCbDialog.addEventListener('pointerup', function(e) {
        if (cbDownOutside && outsideCb(e)) handoverCbDialog.close();
        cbDownOutside = false;
      });
    }
  }

  // Fallback for browsers without native <dialog closedby="any"> light-dismiss
  if (mapDialog && !('closedBy' in HTMLDialogElement.prototype)) {
    const isOutsideDialog = function(e) {
      const r = mapDialog.getBoundingClientRect();
      return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
    };
    let pressedOutsideDialog = false;
    mapDialog.addEventListener('pointerdown', function(e) {
      pressedOutsideDialog = isOutsideDialog(e);
    });
    mapDialog.addEventListener('pointerup', function(e) {
      if (pressedOutsideDialog && isOutsideDialog(e)) {
        closeFacilityMapModal();
      }
      pressedOutsideDialog = false;
    });
  }

  // Accessible Copy Address button using Invoker Commands (--copy) with CommandEvent fallback + legacyCopy fallback
  const copyTimers = new WeakMap();
  let lastCopyAnnouncement = '';

  function legacyCopyText(text) {
    const prevFocus = document.activeElement;
    const field = Object.assign(document.createElement('textarea'), { value: text });
    field.setAttribute('readonly', '');
    field.style.cssText = 'position:fixed;inset-block-start:0;opacity:0';
    document.body.append(field);
    field.select();
    try {
      return document.execCommand('copy');
    } finally {
      field.remove();
      if (prevFocus && typeof prevFocus.focus === 'function') {
        prevFocus.focus({ preventScroll: true });
      }
    }
  }

  function reportCopyStatus(button, ok) {
    const statusEl = button ? button.nextElementSibling : null;
    if (!statusEl) return;
    clearTimeout(copyTimers.get(button));
    button.removeAttribute('data-copied');
    button.removeAttribute('data-failed');
    let msg = ok ? 'Copied' : 'Copy failed';
    if (msg === lastCopyAnnouncement) msg += '\u00A0';
    lastCopyAnnouncement = msg;
    statusEl.textContent = '';
    statusEl.className = 'copy-status text-[11px] font-bold ' + (ok ? 'text-emerald-700' : 'text-red-600');
    button.setAttribute(ok ? 'data-copied' : 'data-failed', '');
    statusEl.setAttribute('data-visible', 'true');
    requestAnimationFrame(function() {
      statusEl.textContent = msg;
    });
    copyTimers.set(button, setTimeout(function() {
      button.removeAttribute('data-copied');
      button.removeAttribute('data-failed');
      statusEl.removeAttribute('data-visible');
      statusEl.textContent = '';
    }, 2200));
  }

  async function runCopyCommand(button, target) {
    if (!target) return;
    const text = target.matches('input, textarea') ? target.value : target.innerText.trim();
    if (!text) return;
    try {
      if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        await navigator.clipboard.writeText(text);
      } else if (!legacyCopyText(text)) {
        throw new Error('Copy failed');
      }
      reportCopyStatus(button, true);
    } catch (err) {
      if (legacyCopyText(text)) {
        reportCopyStatus(button, true);
      } else {
        reportCopyStatus(button, false);
      }
    }
  }

  if ('CommandEvent' in window) {
    document.addEventListener('command', function(event) {
      if (event.command === '--copy') {
        runCopyCommand(event.source, event.target);
      }
    }, true);
  } else {
    document.addEventListener('click', function(event) {
      if (event.defaultPrevented) return;
      const btn = event.target.closest('button[command="--copy"]');
      if (!btn) return;
      const target = document.getElementById(btn.getAttribute('commandfor') || '');
      if (target) runCopyCommand(btn, target);
    });
  }
})();
</script>

<script>
(function() {
  const isSignedInitially = <?= $isContractSigned ? 'true' : 'false' ?>;
  const autoOpenInitial = <?= $autoOpenSignoffPopup ? 'true' : 'false' ?>;
  const initialSignoffToken = <?= json_encode((string)($activeSignoffReq['token'] ?? '')) ?>;
  const appRefForSignoff = <?= json_encode($appRef) ?>;
  const signPostUrl = <?= json_encode('Dashboard_successfulApplication.php' . $appQuery) ?>;

  const dlg = document.getElementById('adopterSignoffDialog');
  const openBtn = document.getElementById('openAdopterSignoffPopupBtn');
  const cancelBtn = document.getElementById('popupSignCancelBtn');
  const submitBtn = document.getElementById('popupSignSubmitBtn');
  const submitLabel = document.getElementById('popupSignSubmitLabel');
  const feedbackEl = document.getElementById('popupSignFeedback');

  const photoPane = document.getElementById('popupPhotoPane');
  const digitalPane = document.getElementById('popupDigitalPane');
  const modePhotoBtn = document.getElementById('popupModePhotoBtn');
  const modeDigitalBtn = document.getElementById('popupModeDigitalBtn');
  const subDrawBtn = document.getElementById('popupSubDrawBtn');
  const subTypeBtn = document.getElementById('popupSubTypeBtn');
  const drawBox = document.getElementById('popupDigitalDrawBox');
  const typeBox = document.getElementById('popupDigitalTypeBox');

  const startCamBtn = document.getElementById('popupStartCameraBtn');
  const startCamLabel = document.getElementById('popupStartCameraLabel');
  const stopCamBtn = document.getElementById('popupStopCameraBtn');
  const captureBtn = document.getElementById('popupCaptureFrameBtn');
  const retakeBtn = document.getElementById('popupRetakePhotoBtn');
  const fileInput = document.getElementById('popupPhotoFileInput');
  const camBox = document.getElementById('popupCameraBox');
  const camVideo = document.getElementById('popupCameraVideo');
  const camHint = document.getElementById('popupCameraHint');

  const photoControls = document.getElementById('popupPhotoControls');
  const thresholdSlider = document.getElementById('popupThresholdSlider');
  const thresholdValue = document.getElementById('popupThresholdValue');
  const extractStatus = document.getElementById('popupPhotoExtractStatus');
  const extractedCanvas = document.getElementById('popupExtractedCanvas');
  const extractedPlaceholder = document.getElementById('popupExtractedPlaceholder');

  const legalNameInput = document.getElementById('popupLegalName');
  const contractLineName = document.getElementById('popupContractLineName');
  const typedPreview = document.getElementById('popupTypedPreview');
  const consentCheckbox = document.getElementById('popupLegalConsent');

  const drawCanvas = document.getElementById('popupDrawCanvas');
  let drawCtx = null;
  let drawInitialized = false;
  let isPopupDrawing = false;
  let hasPopupDrawn = false;

  let popupMode = 'photo'; // 'photo' | 'digital'
  let popupDigitalSub = 'draw'; // 'draw' | 'type'
  let popupInkHex = '#1F1F1F';
  let popupCamStream = null;
  let rawPhotoCanvas = null;
  let extractedPhotoDataUrl = '';
  let lastHandledSignoffToken = autoOpenInitial ? initialSignoffToken : '';

  function showPopupFeedback(msg, isError) {
    if (!feedbackEl) return;
    feedbackEl.textContent = msg;
    feedbackEl.className = 'rounded-lg p-3 text-xs font-semibold ' + (isError
      ? 'bg-red-50 border border-red-200 text-red-700'
      : 'bg-emerald-50 border border-emerald-200 text-emerald-800');
    feedbackEl.classList.remove('hidden');
  }

  function hidePopupFeedback() {
    if (feedbackEl) feedbackEl.classList.add('hidden');
  }

  function parseHexRgb(hex) {
    const clean = String(hex || '#1F1F1F').replace('#', '');
    const num = parseInt(clean.length === 3 ? clean.replace(/(.)/g, '$1$1') : clean, 16) || 0x1f1f1f;
    return { r: (num >> 16) & 255, g: (num >> 8) & 255, b: num & 255 };
  }

  function stopPopupCamera() {
    if (popupCamStream) {
      popupCamStream.getTracks().forEach(function(t) { t.stop(); });
      popupCamStream = null;
    }
    if (camVideo) camVideo.srcObject = null;
    if (camBox) camBox.classList.add('hidden');
    if (startCamLabel) startCamLabel.textContent = 'Use Live Camera';
  }

  async function startPopupCamera() {
    hidePopupFeedback();
    if (popupCamStream) {
      stopPopupCamera();
      return;
    }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      showPopupFeedback('Live camera is unavailable in this browser. Tap "Take / Upload Photo" to snap or pick a photo of your signature.', true);
      return;
    }
    try {
      try {
        popupCamStream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 } },
          audio: false
        });
      } catch (e1) {
        popupCamStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
      }
      if (camVideo) camVideo.srcObject = popupCamStream;
      if (camBox) camBox.classList.remove('hidden');
      if (startCamLabel) startCamLabel.textContent = 'Close Camera';
      if (camHint) camHint.textContent = 'Hold your handwritten signature centered inside the dashed frame, then tap "Capture Signature".';
    } catch (err) {
      showPopupFeedback('Camera access was declined or no webcam was found. Use "Take / Upload Photo" to select or take a signature picture instead.', true);
    }
  }

  /**
   * Adaptive local-illumination ink extraction:
   * Removes white/gray/shadowed paper background completely to transparent PNG
   * and transfers crisp recolored ink strokes tightly centered onto the contract line.
   */
  function extractSignatureFromRawPhoto() {
    if (!rawPhotoCanvas || !extractedCanvas) return;
    const sw = rawPhotoCanvas.width;
    const sh = rawPhotoCanvas.height;
    if (sw < 10 || sh < 10) return;

    const srcCtx = rawPhotoCanvas.getContext('2d', { willReadFrequently: true });
    const srcImg = srcCtx.getImageData(0, 0, sw, sh);
    const srcData = srcImg.data;

    // Estimate uneven paper lighting via fast low-res illumination map
    const bgSmall = document.createElement('canvas');
    bgSmall.width = 24;
    bgSmall.height = 16;
    const bgSmallCtx = bgSmall.getContext('2d');
    bgSmallCtx.drawImage(rawPhotoCanvas, 0, 0, 24, 16);

    const bgFull = document.createElement('canvas');
    bgFull.width = sw;
    bgFull.height = sh;
    const bgFullCtx = bgFull.getContext('2d', { willReadFrequently: true });
    bgFullCtx.imageSmoothingEnabled = true;
    bgFullCtx.drawImage(bgSmall, 0, 0, sw, sh);
    const bgData = bgFullCtx.getImageData(0, 0, sw, sh).data;

    const delta = thresholdSlider ? Number(thresholdSlider.value) || 30 : 30;
    if (thresholdValue) {
      const label = delta <= 22 ? 'Sensitive' : (delta >= 46 ? 'High Clean' : 'Balanced');
      thresholdValue.textContent = label + ' (' + delta + ')';
    }

    const ink = parseHexRgb(popupInkHex);
    const workCanvas = document.createElement('canvas');
    workCanvas.width = sw;
    workCanvas.height = sh;
    const workCtx = workCanvas.getContext('2d');
    const outImg = workCtx.createImageData(sw, sh);
    const outData = outImg.data;

    const marginX = Math.floor(sw * 0.02);
    const marginY = Math.floor(sh * 0.02);
    let minX = sw, minY = sh, maxX = 0, maxY = 0;
    let inkPixels = 0;

    for (let y = 0; y < sh; y++) {
      const inInnerY = (y >= marginY && y < sh - marginY);
      for (let x = 0; x < sw; x++) {
        const idx = (y * sw + x) * 4;
        const pLum = 0.299 * srcData[idx] + 0.587 * srcData[idx + 1] + 0.114 * srcData[idx + 2];
        const bLum = 0.299 * bgData[idx] + 0.587 * bgData[idx + 1] + 0.114 * bgData[idx + 2];
        // Also compare against global white paper assumption for very large dark strokes
        const refLum = Math.max(bLum, 165);
        const diff = refLum - pLum;

        if (diff > delta * 0.65) {
          const strength = Math.min(1, (diff - delta * 0.65) / Math.max(12, delta * 0.75));
          const alpha = Math.round(strength * 255);
          outData[idx] = ink.r;
          outData[idx + 1] = ink.g;
          outData[idx + 2] = ink.b;
          outData[idx + 3] = alpha;
          if (alpha > 95 && inInnerY && x >= marginX && x < sw - marginX) {
            inkPixels++;
            if (x < minX) minX = x;
            if (y < minY) minY = y;
            if (x > maxX) maxX = x;
            if (y > maxY) maxY = y;
          }
        } else {
          outData[idx + 3] = 0;
        }
      }
    }
    workCtx.putImageData(outImg, 0, 0);

    const outW = 520;
    const outH = 150;
    extractedCanvas.width = outW;
    extractedCanvas.height = outH;
    const exCtx = extractedCanvas.getContext('2d');
    exCtx.clearRect(0, 0, outW, outH);

    if (inkPixels < 20 || maxX <= minX || maxY <= minY) {
      extractedPhotoDataUrl = '';
      extractedCanvas.classList.add('hidden');
      if (extractedPlaceholder) {
        extractedPlaceholder.classList.remove('hidden');
        extractedPlaceholder.textContent = 'Signature ink too faint — move slider left or retake with darker pen on plain paper.';
      }
      if (extractStatus) {
        extractStatus.textContent = 'Adjust Slider / Retake';
        extractStatus.className = 'font-mono text-amber-600';
      }
      return;
    }

    const pad = 10;
    const cropX = Math.max(0, minX - pad);
    const cropY = Math.max(0, minY - pad);
    const cropW = Math.min(sw - cropX, (maxX - minX) + pad * 2);
    const cropH = Math.min(sh - cropY, (maxY - minY) + pad * 2);

    const scale = Math.min((outW - 28) / cropW, (outH - 22) / cropH);
    const drawW = Math.max(1, Math.round(cropW * scale));
    const drawH = Math.max(1, Math.round(cropH * scale));
    const dx = Math.round((outW - drawW) / 2);
    const dy = Math.round((outH - drawH) / 2);

    exCtx.imageSmoothingEnabled = true;
    exCtx.drawImage(workCanvas, cropX, cropY, cropW, cropH, dx, dy, drawW, drawH);

    extractedPhotoDataUrl = extractedCanvas.toDataURL('image/png');
    extractedCanvas.classList.remove('hidden');
    if (extractedPlaceholder) extractedPlaceholder.classList.add('hidden');
    if (photoControls) photoControls.classList.remove('hidden');
    if (retakeBtn) retakeBtn.classList.remove('hidden');
    if (extractStatus) {
      extractStatus.textContent = '✓ Extracted & Ready to Transfer';
      extractStatus.className = 'font-mono text-emerald-700 font-bold';
    }
  }

  function loadSourceIntoRawCanvas(imgSource, sx, sy, sw, sh) {
    const maxW = 760;
    const scale = sw > maxW ? (maxW / sw) : 1;
    const tw = Math.max(1, Math.round(sw * scale));
    const th = Math.max(1, Math.round(sh * scale));
    rawPhotoCanvas = document.createElement('canvas');
    rawPhotoCanvas.width = tw;
    rawPhotoCanvas.height = th;
    const rCtx = rawPhotoCanvas.getContext('2d');
    rCtx.fillStyle = '#ffffff';
    rCtx.fillRect(0, 0, tw, th);
    rCtx.drawImage(imgSource, sx, sy, sw, sh, 0, 0, tw, th);
    extractSignatureFromRawPhoto();
  }

  function clearCapturedPhoto() {
    rawPhotoCanvas = null;
    extractedPhotoDataUrl = '';
    if (fileInput) fileInput.value = '';
    if (extractedCanvas) extractedCanvas.classList.add('hidden');
    if (extractedPlaceholder) {
      extractedPlaceholder.classList.remove('hidden');
      extractedPlaceholder.textContent = 'Your extracted handwritten signature will transfer here automatically';
    }
    if (photoControls) photoControls.classList.add('hidden');
    if (retakeBtn) retakeBtn.classList.add('hidden');
    if (extractStatus) {
      extractStatus.textContent = 'Awaiting Photo';
      extractStatus.className = 'font-mono text-amber-600';
    }
  }

  function initPopupDrawCanvas() {
    if (!drawCanvas) return;
    const rect = drawCanvas.getBoundingClientRect();
    if (rect.width <= 0 || rect.height <= 0) return;
    const dpr = window.devicePixelRatio || 1;
    let snap = null;
    if (hasPopupDrawn && drawCanvas.width > 0 && drawCanvas.height > 0) {
      snap = document.createElement('canvas');
      snap.width = drawCanvas.width;
      snap.height = drawCanvas.height;
      snap.getContext('2d').drawImage(drawCanvas, 0, 0);
    }
    drawCanvas.width = Math.round(rect.width * dpr);
    drawCanvas.height = Math.round(rect.height * dpr);
    drawCtx = drawCanvas.getContext('2d');
    drawCtx.setTransform(dpr, 0, 0, dpr, 0, 0);
    drawCtx.lineWidth = 2.6;
    drawCtx.lineCap = 'round';
    drawCtx.lineJoin = 'round';
    drawCtx.strokeStyle = popupInkHex;
    if (snap) drawCtx.drawImage(snap, 0, 0, rect.width, rect.height);

    if (drawInitialized) return;
    drawInitialized = true;

    function pt(e) {
      const r = drawCanvas.getBoundingClientRect();
      return { x: e.clientX - r.left, y: e.clientY - r.top };
    }
    drawCanvas.addEventListener('pointerdown', function(e) {
      if (!drawCtx) return;
      isPopupDrawing = true;
      hasPopupDrawn = true;
      drawCtx.strokeStyle = popupInkHex;
      if (drawCanvas.setPointerCapture) {
        try { drawCanvas.setPointerCapture(e.pointerId); } catch (err) {}
      }
      const p = pt(e);
      drawCtx.beginPath();
      drawCtx.moveTo(p.x, p.y);
    });
    drawCanvas.addEventListener('pointermove', function(e) {
      if (!isPopupDrawing || !drawCtx) return;
      const p = pt(e);
      drawCtx.lineTo(p.x, p.y);
      drawCtx.stroke();
    });
    function endDraw() {
      if (isPopupDrawing && drawCtx) {
        drawCtx.closePath();
        isPopupDrawing = false;
      }
    }
    drawCanvas.addEventListener('pointerup', endDraw);
    drawCanvas.addEventListener('pointercancel', endDraw);
  }

  window.clearPopupDrawCanvas = function() {
    if (!drawCanvas || !drawCtx) return;
    drawCtx.save();
    drawCtx.setTransform(1, 0, 0, 1, 0, 0);
    drawCtx.clearRect(0, 0, drawCanvas.width, drawCanvas.height);
    drawCtx.restore();
    hasPopupDrawn = false;
  };

  window.setPopupInkColor = function(hex, btnEl) {
    popupInkHex = hex || '#1F1F1F';
    document.querySelectorAll('.popup-ink-btn').forEach(function(b) {
      b.className = 'popup-ink-btn inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-white border border-gray-200 text-gray-600 cursor-pointer';
    });
    if (btnEl) {
      btnEl.className = 'popup-ink-btn inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-white border-2 border-brand-coral text-gray-900 cursor-pointer';
    }
    if (drawCtx) drawCtx.strokeStyle = popupInkHex;
    if (typedPreview) typedPreview.style.color = popupInkHex;
    if (rawPhotoCanvas) extractSignatureFromRawPhoto();
  };

  window.setPopupSignMode = function(mode) {
    popupMode = (mode === 'digital') ? 'digital' : 'photo';
    hidePopupFeedback();
    if (popupMode === 'photo') {
      if (photoPane) photoPane.classList.remove('hidden');
      if (digitalPane) digitalPane.classList.add('hidden');
      if (modePhotoBtn) modePhotoBtn.className = 'text-left p-3 rounded-xl border-2 border-brand-coral bg-brand-coral-soft transition-all cursor-pointer';
      if (modeDigitalBtn) modeDigitalBtn.className = 'text-left p-3 rounded-xl border-2 border-gray-200 bg-white hover:border-gray-300 transition-all cursor-pointer';
      if (submitLabel) submitLabel.textContent = 'Transfer & Execute Contract';
    } else {
      stopPopupCamera();
      if (photoPane) photoPane.classList.add('hidden');
      if (digitalPane) digitalPane.classList.remove('hidden');
      if (modeDigitalBtn) modeDigitalBtn.className = 'text-left p-3 rounded-xl border-2 border-brand-coral bg-brand-coral-soft transition-all cursor-pointer';
      if (modePhotoBtn) modePhotoBtn.className = 'text-left p-3 rounded-xl border-2 border-gray-200 bg-white hover:border-gray-300 transition-all cursor-pointer';
      if (submitLabel) submitLabel.textContent = 'Sign & Execute Contract';
      setTimeout(initPopupDrawCanvas, 60);
    }
  };

  window.setPopupDigitalSub = function(sub) {
    popupDigitalSub = (sub === 'type') ? 'type' : 'draw';
    if (popupDigitalSub === 'draw') {
      if (drawBox) drawBox.classList.remove('hidden');
      if (typeBox) typeBox.classList.add('hidden');
      if (subDrawBtn) subDrawBtn.className = 'px-3 py-1 font-semibold rounded-md bg-white text-brand-coral shadow-xs cursor-pointer';
      if (subTypeBtn) subTypeBtn.className = 'px-3 py-1 font-semibold rounded-md text-gray-600 hover:text-brand-dark cursor-pointer';
      setTimeout(initPopupDrawCanvas, 40);
    } else {
      if (drawBox) drawBox.classList.add('hidden');
      if (typeBox) typeBox.classList.remove('hidden');
      if (subTypeBtn) subTypeBtn.className = 'px-3 py-1 font-semibold rounded-md bg-white text-brand-coral shadow-xs cursor-pointer';
      if (subDrawBtn) subDrawBtn.className = 'px-3 py-1 font-semibold rounded-md text-gray-600 hover:text-brand-dark cursor-pointer';
      if (typedPreview && legalNameInput) {
        typedPreview.textContent = legalNameInput.value.trim() || 'Your Signature';
        typedPreview.style.color = popupInkHex;
      }
    }
  };

  window.openAdopterSignoffDialog = function(initialMode, meta) {
    if (!dlg || isSignedInitially) return;
    if (meta && meta.requested_by) {
      const eye = document.getElementById('popupSignoffEyebrow');
      const sub = document.getElementById('popupSignoffSubtitle');
      if (eye) eye.textContent = 'LIVE SHELTER SIGN-OFF REQUEST • ' + (meta.contract_num || 'CONTRACT');
      if (sub) sub.textContent = 'Requested by ' + meta.requested_by + ' — take a picture of your signature to transfer it onto the contract, or sign digitally.';
    }
    setPopupSignMode(initialMode === 'digital' ? 'digital' : 'photo');
    if (!dlg.open) {
      dlg.showModal();
    }
    if (popupMode === 'digital') {
      setTimeout(initPopupDrawCanvas, 80);
    }
  };

  if (openBtn) {
    openBtn.addEventListener('click', function() {
      window.openAdopterSignoffDialog('photo');
    });
  }
  if (cancelBtn && dlg) {
    cancelBtn.addEventListener('click', function() {
      dlg.close('cancel');
    });
  }
  if (dlg) {
    dlg.addEventListener('close', function() {
      stopPopupCamera();
      dlg.returnValue = '';
    });
  }
  if (startCamBtn) startCamBtn.addEventListener('click', startPopupCamera);
  if (stopCamBtn) stopCamBtn.addEventListener('click', stopPopupCamera);
  if (retakeBtn) retakeBtn.addEventListener('click', clearCapturedPhoto);

  if (captureBtn && camVideo) {
    captureBtn.addEventListener('click', function() {
      const vw = camVideo.videoWidth || 0;
      const vh = camVideo.videoHeight || 0;
      if (vw < 10 || vh < 10) {
        showPopupFeedback('Camera is still warming up — wait a second and tap Capture again.', true);
        return;
      }
      // Crop centered region matching the framing guide overlay
      const cw = Math.round(vw * 0.82);
      const ch = Math.round(vh * 0.56);
      const cx = Math.round((vw - cw) / 2);
      const cy = Math.round((vh - ch) / 2);
      loadSourceIntoRawCanvas(camVideo, cx, cy, cw, ch);
      stopPopupCamera();
    });
  }

  if (fileInput) {
    fileInput.addEventListener('change', function() {
      const file = fileInput.files && fileInput.files[0];
      if (!file) return;
      hidePopupFeedback();
      stopPopupCamera();
      const reader = new FileReader();
      reader.onload = function(ev) {
        const img = new Image();
        img.onload = function() {
          loadSourceIntoRawCanvas(img, 0, 0, img.naturalWidth, img.naturalHeight);
        };
        img.onerror = function() {
          showPopupFeedback('Could not read that image file. Please try a JPG or PNG photo of your signature.', true);
        };
        img.src = ev.target.result;
      };
      reader.readAsDataURL(file);
    });
  }

  if (thresholdSlider) {
    thresholdSlider.addEventListener('input', function() {
      if (rawPhotoCanvas) extractSignatureFromRawPhoto();
    });
  }

  if (legalNameInput) {
    legalNameInput.addEventListener('input', function() {
      const val = legalNameInput.value.trim() || 'Adopter Signatory';
      if (contractLineName) contractLineName.textContent = val;
      if (typedPreview) typedPreview.textContent = val;
    });
  }

  if (submitBtn) {
    submitBtn.addEventListener('click', async function() {
      hidePopupFeedback();
      const legalName = legalNameInput ? legalNameInput.value.trim() : '';
      if (!legalName) {
        showPopupFeedback('Please enter your full legal signatory name.', true);
        if (legalNameInput) legalNameInput.focus();
        return;
      }
      if (!consentCheckbox || !consentCheckbox.checked) {
        showPopupFeedback('Please check the RA 8792 legal consent box before executing.', true);
        return;
      }

      let finalDataUrl = '';
      let finalSigType = 'photo_transfer';

      if (popupMode === 'photo') {
        if (!extractedPhotoDataUrl) {
          showPopupFeedback('Please capture or upload a photo of your handwritten signature first (or switch to "Do It Digital").', true);
          return;
        }
        finalDataUrl = extractedPhotoDataUrl;
        finalSigType = 'photo_transfer';
      } else if (popupDigitalSub === 'draw') {
        if (!hasPopupDrawn || !drawCanvas) {
          showPopupFeedback('Please draw your signature inside the digital pad first.', true);
          return;
        }
        finalDataUrl = drawCanvas.toDataURL('image/png');
        finalSigType = 'draw';
      } else {
        const off = document.createElement('canvas');
        off.width = 520;
        off.height = 140;
        const offCtx = off.getContext('2d');
        offCtx.font = "italic 44px 'Brush Script MT', 'Segoe Script', Georgia, serif";
        offCtx.fillStyle = popupInkHex;
        offCtx.textBaseline = 'middle';
        offCtx.textAlign = 'center';
        offCtx.fillText(legalName, 260, 72);
        finalDataUrl = off.toDataURL('image/png');
        finalSigType = 'type';
      }

      submitBtn.disabled = true;
      const origLabel = submitLabel ? submitLabel.textContent : 'Execute Contract';
      if (submitLabel) submitLabel.textContent = 'Sealing Signature...';

      try {
        const fd = new FormData();
        fd.append('action', 'sign_contract');
        fd.append('ajax', '1');
        fd.append('app_ref', appRefForSignoff);
        fd.append('legal_name', legalName);
        fd.append('signature_data', finalDataUrl);
        fd.append('signature_type', finalSigType);
        fd.append('legal_consent', '1');

        const res = await fetch(signPostUrl, {
          method: 'POST',
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          body: fd
        });
        const data = await res.json();
        if (data && data.success) {
          showPopupFeedback(data.message || 'Contract signed and synced to shelter ledger!', false);
          setTimeout(function() {
            stopPopupCamera();
            window.location.href = data.redirect_url || (signPostUrl + '&signed=1#step-contract');
          }, 550);
        } else {
          showPopupFeedback((data && data.message) ? data.message : 'Unable to save signature. Please try again.', true);
          submitBtn.disabled = false;
          if (submitLabel) submitLabel.textContent = origLabel;
        }
      } catch (err) {
        showPopupFeedback('Network error while submitting signature. Please try again.', true);
        submitBtn.disabled = false;
        if (submitLabel) submitLabel.textContent = origLabel;
      }
    });
  }

  // Auto-open sign-off popup immediately when Admin triggered Tablet Sign-off
  if (autoOpenInitial && !isSignedInitially) {
    setTimeout(function() {
      window.openAdopterSignoffDialog('photo');
    }, 180);
  }

  // Live 2.5s poll on Step 3 while unsigned:
  // 1) Instantly pop open dialog whenever Admin clicks "Tablet Sign-off" or "Resend Popup"
  // 2) Auto-reload if Admin captured an on-site signature directly on their tablet
  if (!isSignedInitially && appRefForSignoff) {
    let reloadingAfterSign = false;
    setInterval(async function() {
      if (reloadingAfterSign || document.hidden) return;
      try {
        const res = await fetch('php/contract_signoff_sync.php?role=adopter&app=' + encodeURIComponent(appRefForSignoff), { cache: 'no-store' });
        if (!res.ok) return;
        const data = await res.json();
        if (!data || !data.ok || !data.has_app) return;
        if (data.is_contract_signed) {
          reloadingAfterSign = true;
          stopPopupCamera();
          window.location.href = signPostUrl + '&signed=1#step-contract';
          return;
        }
        const req = data.signoff_request;
        if (req && req.active && req.token && req.token !== lastHandledSignoffToken) {
          lastHandledSignoffToken = req.token;
          window.openAdopterSignoffDialog('photo', req);
        }
      } catch (e) {}
    }, 2500);
  }

  // Live 3s poll while payment receipt is submitted & awaiting admin verification
  // Auto-refreshes to #step-payment the instant Admin clicks "Verify & Approve" or "Reject"
  const isPaymentPendingInitial = <?= ($hasSubmittedPayment && $isPaymentPending) ? 'true' : 'false' ?>;
  if (isPaymentPendingInitial && appRefForSignoff) {
    let reloadingPaymentStatus = false;
    setInterval(async function() {
      if (reloadingPaymentStatus || document.hidden) return;
      try {
        const res = await fetch('php/contract_signoff_sync.php?role=adopter&app=' + encodeURIComponent(appRefForSignoff), { cache: 'no-store' });
        if (!res.ok) return;
        const data = await res.json();
        const ps = data && data.payment_settlement ? data.payment_settlement : null;
        if (ps && (ps.is_verified || ps.is_rejected)) {
          reloadingPaymentStatus = true;
          const sep = signPostUrl.indexOf('?') !== -1 ? '&' : '?';
          window.location.href = signPostUrl + sep + 'payment_updated=' + Date.now() + '#step-payment';
        }
      } catch (e) {}
    }, 3000);
  }

  // Print or Download Contract Choice Dialog + Clean Single-Sheet Print Mode
  const printChoiceDlg = document.getElementById('contractPrintDownloadDialog');
  const openPrintChoiceBtn = document.getElementById('openContractPrintDownloadBtn');
  const cancelPrintChoiceBtn = document.getElementById('cancelContractPrintBtn');
  const confirmPrintContractBtn = document.getElementById('confirmPrintContractBtn');
  const confirmPrintFullDossierBtn = document.getElementById('confirmPrintFullDossierBtn');
  const downloadCopyLink = document.getElementById('downloadContractCopyLink');

  function clearContractOnlyPrintMode() {
    document.body.classList.remove('print-contract-only');
  }
  window.addEventListener('afterprint', clearContractOnlyPrintMode);

  if (openPrintChoiceBtn && printChoiceDlg) {
    openPrintChoiceBtn.addEventListener('click', function() {
      if (!printChoiceDlg.open) printChoiceDlg.showModal();
    });
  }
  if (cancelPrintChoiceBtn && printChoiceDlg) {
    cancelPrintChoiceBtn.addEventListener('click', function() {
      printChoiceDlg.close('cancel');
    });
  }
  if (downloadCopyLink && printChoiceDlg) {
    downloadCopyLink.addEventListener('click', function() {
      setTimeout(function() {
        if (printChoiceDlg.open) printChoiceDlg.close('download');
      }, 150);
    });
  }
  if (confirmPrintContractBtn && printChoiceDlg) {
    confirmPrintContractBtn.addEventListener('click', function() {
      printChoiceDlg.close('print_contract');
      document.body.classList.add('print-contract-only');
      setTimeout(function() {
        window.print();
        setTimeout(clearContractOnlyPrintMode, 800);
      }, 60);
    });
  }
  if (confirmPrintFullDossierBtn && printChoiceDlg) {
    confirmPrintFullDossierBtn.addEventListener('click', function() {
      printChoiceDlg.close('print_full');
      document.body.classList.remove('print-contract-only');
      setTimeout(function() {
        window.print();
      }, 60);
    });
  }
  if (printChoiceDlg) {
    printChoiceDlg.addEventListener('close', function() {
      printChoiceDlg.returnValue = '';
    });
    // Fallback light-dismiss where <dialog closedby="any"> is not natively supported
    if (!('closedBy' in HTMLDialogElement.prototype)) {
      let pressedOutside = false;
      const isOutside = function(e) {
        const r = printChoiceDlg.getBoundingClientRect();
        return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
      };
      printChoiceDlg.addEventListener('pointerdown', function(e) { pressedOutside = isOutside(e); });
      printChoiceDlg.addEventListener('pointerup', function(e) { if (pressedOutside && isOutside(e)) printChoiceDlg.close(); });
    }
  }
})();
</script>
</body></html>

