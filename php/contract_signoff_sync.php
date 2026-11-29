<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/../database/db.php';

$role = strtolower(trim((string)($_GET['role'] ?? 'adopter')));

if ($role === 'admin') {
    $sessionIdentity = trim((string)($_SESSION['admin_email'] ?? $_SESSION['admin_raw_login'] ?? $_SESSION['admin_username'] ?? ''));
    $verifiedStaff = null;
    if (!empty($_SESSION['admin_logged_in']) && $sessionIdentity !== '') {
        if (function_exists('db_get_verified_staff_by_identifier')) {
            $verifiedStaff = db_get_verified_staff_by_identifier($sessionIdentity);
        } elseif (function_exists('db_get_staff_by_identifier')) {
            $cand = db_get_staff_by_identifier($sessionIdentity);
            if ($cand && strtolower(trim((string)($cand['status'] ?? ''))) === 'active') {
                $verifiedStaff = $cand;
            }
        }
    }
    if (!$verifiedStaff && function_exists('db_try_auto_login_remembered_admin')) {
        $verifiedStaff = db_try_auto_login_remembered_admin();
    }
    if (!$verifiedStaff) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Admin authentication required.']);
        exit;
    }

    $appIdOrRef = trim((string)($_GET['app_id'] ?? ($_GET['app'] ?? '')));
    if ($appIdOrRef === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Missing app_id parameter.']);
        exit;
    }
    $app = db_get_application(is_numeric($appIdOrRef) ? (int)$appIdOrRef : $appIdOrRef);
    if (!$app) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Application not found.']);
        exit;
    }

    $sig = db_get_adopter_signature($app);
    $isSigned = !empty($sig) && !empty($sig['signature']);
    $signoffReq = db_get_signoff_request($app);
    $payInfo = function_exists('db_get_payment_settlement') ? db_get_payment_settlement($app) : null;

    echo json_encode([
        'ok' => true,
        'app_id' => (int)$app['id'],
        'reference_id' => (string)($app['reference_id'] ?? ''),
        'applicant_name' => (string)($app['applicant_name'] ?? 'Adopter'),
        'pet_name' => (string)($app['pet_name'] ?? 'Pet'),
        'status' => strtolower(trim((string)($app['status'] ?? ''))),
        'status_label' => (string)($app['status_label'] ?? ''),
        'is_contract_signed' => $isSigned,
        'signature_meta' => $isSigned ? [
            'name' => (string)($sig['name'] ?? ''),
            'type' => (string)($sig['type'] ?? ''),
            'signed_at' => (string)($sig['signed_at'] ?? ''),
            'hash' => (string)($sig['hash'] ?? ''),
            'contract_doc_id' => (string)($sig['contract_doc_id'] ?? ''),
        ] : null,
        'signoff_request' => $signoffReq,
        'payment_settlement' => $payInfo,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// Default: adopter role
if (empty($_SESSION['loggedInUser']) && function_exists('db_try_auto_login_remembered_user')) {
    db_try_auto_login_remembered_user();
}
$loggedInUser = trim((string)($_SESSION['loggedInUser'] ?? ''));
if ($loggedInUser === '') {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Adopter login required.']);
    exit;
}

$userApps = db_get_user_applications($loggedInUser, false);
$requestedRef = trim((string)($_GET['app'] ?? ($_SESSION['selected_app_ref'] ?? '')));
$userApp = null;
if ($requestedRef !== '' && !empty($userApps)) {
    foreach ($userApps as $cand) {
        if (strcasecmp((string)($cand['reference_id'] ?? ''), $requestedRef) === 0
            || (string)($cand['id'] ?? '') === $requestedRef) {
            $userApp = $cand;
            break;
        }
    }
}
if (!$userApp && !empty($userApps)) {
    // Prefer any app with an active sign-off popup request first
    foreach ($userApps as $cand) {
        $reqCheck = db_get_signoff_request($cand);
        if (!empty($reqCheck['active'])) {
            $userApp = $cand;
            break;
        }
    }
    if (!$userApp) {
        $userApp = $userApps[0];
    }
}

if (!$userApp) {
    echo json_encode(['ok' => true, 'has_app' => false]);
    exit;
}

$mapped = db_map_application_to_user_milestone($userApp);
$stage = (int)($mapped['stage'] ?? 0);
$decision = (string)($mapped['decision'] ?? 'pending');
$appRef = (string)($userApp['reference_id'] ?? '');
$isSigned = db_is_contract_signed($userApp);
$signoffReq = db_get_signoff_request($userApp);
$payInfo = function_exists('db_get_payment_settlement') ? db_get_payment_settlement($userApp) : null;
$stage3Unlocked = ($stage >= 3 && $decision === 'approved');
$step3Url = 'Dashboard_successfulApplication.php?app=' . rawurlencode($appRef);

echo json_encode([
    'ok' => true,
    'has_app' => true,
    'app_id' => (int)$userApp['id'],
    'reference_id' => $appRef,
    'pet_name' => (string)($userApp['pet_name'] ?? 'Companion Pet'),
    'status' => strtolower(trim((string)($userApp['status'] ?? ''))),
    'status_label' => (string)($userApp['status_label'] ?? ''),
    'stage' => $stage,
    'decision' => $decision,
    'stage3_unlocked' => $stage3Unlocked,
    'is_contract_signed' => $isSigned,
    'signoff_request' => $signoffReq,
    'payment_settlement' => $payInfo,
    'step3_url' => $step3Url,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
