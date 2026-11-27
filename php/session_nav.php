<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../adoption_flow.php';
require_once __DIR__ . '/../database/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (empty($_SESSION['loggedInUser']) && function_exists('db_try_auto_login_remembered_user')) {
    db_try_auto_login_remembered_user();
}

$email = trim((string)($_SESSION['loggedInUser'] ?? ''));
if ($email !== '' && !empty(db_is_user_suspended($email)['blocked'])) {
    db_clear_remember_user_cookie($email);
    db_clear_user_session_keys();
    $email = '';
}
$fullName = trim((string)($_SESSION['full_name'] ?? ''));

$savedProfile = isset($_SESSION['adopter_profile']) && is_array($_SESSION['adopter_profile'])
    ? $_SESSION['adopter_profile']
    : [];
$profileDraft = isset($_SESSION['adopter_profile_draft']) && is_array($_SESSION['adopter_profile_draft'])
    ? $_SESSION['adopter_profile_draft']
    : [];
$mergedProfile = array_merge($savedProfile, $profileDraft);

$firstName = trim((string)($mergedProfile['first_name'] ?? ''));
$lastName = trim((string)($mergedProfile['last_name'] ?? ''));

if ($fullName === '' && ($firstName !== '' || $lastName !== '')) {
    $fullName = trim($firstName . ' ' . $lastName);
}

$profilePhoto = (string)($_SESSION['profile_photo'] ?? '');
$photoPath = __DIR__ . '/../' . str_replace('/', DIRECTORY_SEPARATOR, $profilePhoto);
if ($profilePhoto === '' || !str_starts_with($profilePhoto, 'uploads/profile/') || !is_file($photoPath)) {
    $profilePhoto = '';
}

// Compute initials according to the rule:
// 1. First 2 letters in first and second name (e.g. "Mariel Jasmine" -> "MJ")
// 2. If no second name, first letter of first name + first letter of last name (e.g. "Sean Matienzo" -> "SM")
// 3. Fallback to first 2 letters of single name
$initials = compute_user_initials($firstName, $lastName, $fullName);

$isLoggedIn = ($email !== '');
$activeApp = ($email !== '') ? adoption_get_blocking_active_application($email) : null;
$adoptionCategory = ($email !== '' && function_exists('adoption_get_preferred_category'))
    ? adoption_get_preferred_category()
    : '';

echo json_encode([
    'loggedIn' => $isLoggedIn,
    'userHash' => $email !== '' ? hash('sha256', strtolower($email)) : '',
    'name' => $fullName !== '' ? $fullName : ($email !== '' ? $email : 'New Adopter'),
    'initials' => $initials !== '' ? $initials : 'NA',
    'photo' => $profilePhoto,
    'role' => 'New Adopter',
    'adoptionCategory' => $adoptionCategory,
    'hasActiveAdoption' => $activeApp !== null,
    'activeAdoption' => $activeApp ? [
        'petName' => (string)($activeApp['pet_name'] ?? ''),
        'statusLabel' => (string)($activeApp['status_label'] ?? 'Under Review'),
        'referenceId' => (string)($activeApp['reference_id'] ?? ''),
        'dashboardUrl' => 'Dashboard_userProfile.php',
    ] : null,
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
