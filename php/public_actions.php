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
        'subject' => $subject,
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

if ($action === 'get_favorites') {
    $userEmail = trim((string)($_SESSION['loggedInUser'] ?? ''));
    if ($userEmail === '') {
        public_json_response([
            'ok' => true,
            'loggedIn' => false,
            'favorites' => [],
        ]);
    }

    $profileData = db_get_user_profile_data($userEmail);
    $favorites = $profileData['favorites'] ?? [];
    if (!is_array($favorites)) {
        $favorites = [];
    }
    $favorites = array_values(array_unique(array_filter(array_map('strval', $favorites), static fn($v) => $v !== '')));

    public_json_response([
        'ok' => true,
        'loggedIn' => true,
        'favorites' => $favorites,
    ]);
}

if ($action === 'toggle_favorite' || $action === 'sync_favorites') {
    $userEmail = trim((string)($_SESSION['loggedInUser'] ?? ''));
    if ($userEmail === '') {
        public_json_response([
            'ok' => true,
            'loggedIn' => false,
            'favorites' => [],
        ]);
    }

    $profileData = db_get_user_profile_data($userEmail);
    $favorites = $profileData['favorites'] ?? [];
    if (!is_array($favorites)) {
        $favorites = [];
    }
    $favorites = array_values(array_unique(array_filter(array_map('strval', $favorites), static fn($v) => $v !== '')));

    if ($action === 'sync_favorites' && isset($input['favorites']) && is_array($input['favorites'])) {
        $clientFavorites = array_map('strval', $input['favorites']);
        $favorites = array_values(array_unique(array_filter(array_merge($favorites, $clientFavorites), static fn($v) => $v !== '')));
        db_save_user_profile_section($userEmail, 'favorites', $favorites);
    } else {
        $petId = trim((string)($input['pet_id'] ?? $input['id'] ?? ''));
        if ($petId === '') {
            public_json_response([
                'ok' => false,
                'message' => 'Missing pet identifier.',
            ], 422);
        }
        $existingIdx = array_search($petId, $favorites, true);
        if ($existingIdx !== false) {
            unset($favorites[$existingIdx]);
            $favorites = array_values($favorites);
        } else {
            $favorites[] = $petId;
        }
        db_save_user_profile_section($userEmail, 'favorites', $favorites);
    }

    public_json_response([
        'ok' => true,
        'loggedIn' => true,
        'favorites' => $favorites,
    ]);
}

public_json_response([
    'ok' => false,
    'message' => 'Unsupported action.',
], 400);
