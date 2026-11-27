<?php
/**
 * Adoptly Public Actions Endpoint
 * Handles newsletter signups, Data Privacy Act (RA 10173) inquiries,
 * and authenticated wishlist/favorites synchronization.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../database/db.php';

/**
 * Emit a JSON response and terminate execution.
 */
function public_json_response(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$rawBody = file_get_contents('php://input');
$jsonInput = [];
if (is_string($rawBody) && trim($rawBody) !== '') {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) {
        $jsonInput = $decoded;
    }
}

$input = array_merge($_GET, $_POST, $jsonInput);
$action = trim((string)($input['action'] ?? ''));

if ($action === 'newsletter') {
    $email = strtolower(trim((string)($input['email'] ?? '')));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        public_json_response([
            'ok' => false,
            'message' => 'Please enter a valid email address.',
        ], 422);
    }

    $saved = db_save_newsletter_subscriber($email);
    if (!$saved) {
        public_json_response([
            'ok' => false,
            'message' => 'Unable to save your subscription right now. Please try again.',
        ], 500);
    }

    public_json_response([
        'ok' => true,
        'message' => 'Salamat! You are now subscribed to Adoptly Philippines updates.',
    ]);
}

if ($action === 'privacy_inquiry') {
    $name = trim((string)($input['name'] ?? $input['full_name'] ?? ''));
    $email = strtolower(trim((string)($input['email'] ?? '')));
    $subject = trim((string)($input['subject'] ?? $input['inquiry_type'] ?? 'RA 10173 Data Privacy Inquiry'));
    $message = trim((string)($input['message'] ?? $input['details'] ?? ''));

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        public_json_response([
            'ok' => false,
            'message' => 'Please provide a valid email address so our Data Protection Officer can reply.',
        ], 422);
    }
    if ($message === '') {
        public_json_response([
            'ok' => false,
            'message' => 'Please enter details for your privacy request or inquiry.',
        ], 422);
    }

    $inquiryId = db_save_privacy_inquiry([
        'name' => $name !== '' ? $name : 'Adoptly Visitor',
        'email' => $email,
        'request_type' => $subject,
        'message' => $message,
    ]);

    if ($inquiryId <= 0) {
        public_json_response([
            'ok' => false,
            'message' => 'Unable to submit your inquiry at the moment. Please try again later.',
        ], 500);
    }

    public_json_response([
        'ok' => true,
        'id' => $inquiryId,
        'message' => 'Your RA 10173 privacy inquiry (#' . $inquiryId . ') has been received by our Quezon City DPO team.',
    ]);
}

/**
 * Normalize favorite pet identifiers (accepting name strings or snapshot objects) deduplicated case-insensitively.
 */
function public_clean_favorite_names(array $items): array
{
    $seen = [];
    $clean = [];
    foreach ($items as $item) {
        $name = is_array($item) ? (string)($item['name'] ?? '') : (string)$item;
        $name = trim($name);
        $key = strtolower($name);
        if ($name === '' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $clean[] = $name;
    }
    return $clean;
}

if ($action === 'get_favorites') {
    $userEmail = strtolower(trim((string)($_SESSION['loggedInUser'] ?? '')));
    if ($userEmail === '') {
        public_json_response([
            'ok' => true,
            'loggedIn' => false,
            'userHash' => '',
            'favorites' => [],
        ]);
    }

    $profileData = db_get_user_profile_data($userEmail);
    $favorites = public_clean_favorite_names(is_array($profileData['favorites'] ?? null) ? $profileData['favorites'] : []);
    $_SESSION['favorites'] = $favorites;

    public_json_response([
        'ok' => true,
        'loggedIn' => true,
        'userHash' => hash('sha256', $userEmail),
        'favorites' => $favorites,
    ]);
}

if ($action === 'toggle_favorite' || $action === 'sync_favorites' || $action === 'claim_guest_favorites') {
    $userEmail = strtolower(trim((string)($_SESSION['loggedInUser'] ?? '')));
    if ($userEmail === '') {
        public_json_response([
            'ok' => true,
            'loggedIn' => false,
            'userHash' => '',
            'favorites' => [],
        ]);
    }

    $accountHash = hash('sha256', $userEmail);
    $profileData = db_get_user_profile_data($userEmail);
    $favorites = public_clean_favorite_names(is_array($profileData['favorites'] ?? null) ? $profileData['favorites'] : []);

    if ($action === 'claim_guest_favorites' || $action === 'sync_favorites') {
        if ($action === 'sync_favorites' && (!isset($input['favorites']) || !is_array($input['favorites']))) {
            public_json_response([
                'ok' => false,
                'message' => 'Favorites list must be provided as an array.',
            ], 422);
        }
        $clientFavorites = public_clean_favorite_names(is_array($input['favorites'] ?? null) ? $input['favorites'] : []);
        $mode = ($action === 'claim_guest_favorites') ? 'merge' : strtolower(trim((string)($input['mode'] ?? 'merge')));
        $favorites = ($mode === 'replace')
            ? $clientFavorites
            : public_clean_favorite_names(array_merge($favorites, $clientFavorites));
        $_SESSION['favorites'] = $favorites;
        db_save_user_profile_section($userEmail, 'favorites', $favorites);
    } else {
        $petId = trim((string)($input['pet_id'] ?? $input['id'] ?? ''));
        if ($petId === '') {
            public_json_response([
                'ok' => false,
                'message' => 'Missing pet identifier.',
            ], 422);
        }
        $existingIdx = null;
        foreach ($favorites as $idx => $favName) {
            if (strcasecmp($favName, $petId) === 0) {
                $existingIdx = $idx;
                break;
            }
        }
        if ($existingIdx !== null) {
            unset($favorites[$existingIdx]);
            $favorites = array_values($favorites);
        } else {
            $favorites[] = $petId;
        }
        $_SESSION['favorites'] = $favorites;
        db_save_user_profile_section($userEmail, 'favorites', $favorites);
    }

    public_json_response([
        'ok' => true,
        'loggedIn' => true,
        'userHash' => $accountHash,
        'favorites' => $favorites,
    ]);
}

public_json_response([
    'ok' => false,
    'message' => 'Unsupported action.',
], 400);
