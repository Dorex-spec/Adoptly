<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['loggedInUser'])) {
    $_SESSION['after_login_redirect'] = 'Resume_profile.php';
    $_SESSION['login_required_notice'] = 'Please log in or sign in to your Adoptly account first to access your adopter profile.';
    header('Location: php/log_in.php?msg=login_required');
    exit;
}

require_once __DIR__ . '/database/db.php';
db_enforce_active_user_session('php/log_in.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: Resume_profile.php');
    exit;
}

$accountEmail = strtolower(trim((string)$_SESSION['loggedInUser']));
$profileOld = $_POST;
$profileOld['email'] = $accountEmail;
$profileErrors = [];
require_once __DIR__ . '/profile_data.php';

$profileErrors = profile_validate($profileOld, $required, $states);
$profileFields = [
    'first_name', 'last_name', 'email', 'phone', 'address', 'city', 'state', 'zip',
    'co_name', 'co_phone',
];
$profileDraft = [];
foreach ($profileFields as $field) {
    $profileDraft[$field] = trim((string)($profileOld[$field] ?? ''));
}
$profileDraft['email'] = $accountEmail;
$profileDraft['preferences'] = array_values(array_intersect(
    ['0', '1'],
    array_map('strval', (array)($_POST['pref'] ?? []))
));
$photoPath = null;

if ($profileErrors === []) {
    [$photoPath, $photoError] = profile_save_photo(
        is_array($_FILES['photo'] ?? null) ? $_FILES['photo'] : [],
        __DIR__ . '/uploads/profile'
    );
    if ($photoError !== null) {
        $profileErrors['photo'] = $photoError;
    }
}

if ($profileErrors !== []) {
    // Keep failed submission strictly transient via $profileOld; never leave draft in session to poison readiness/nav
    unset($_SESSION['adopter_profile_draft']);
    $errors = $profileErrors;
    require __DIR__ . '/Resume_profile.php';
    exit;
}

$profile = $profileDraft;
if ($photoPath !== null) {
    $profile['photo'] = $photoPath;
    $_SESSION['profile_photo'] = $photoPath;
} elseif (!empty($_SESSION['profile_photo'])) {
    $profile['photo'] = $_SESSION['profile_photo'];
}

$_SESSION['adopter_profile'] = $profile;
unset($_SESSION['adopter_profile_draft']);
$_SESSION['profile_complete'] = true;
$_SESSION['full_name'] = trim($profile['first_name'] . ' ' . $profile['last_name']);

// Keep user full name, profile, and uploaded photo synchronized in database under the logged-in account
db_save_user($accountEmail, $_SESSION['full_name'], '', $profile);
db_sync_current_session_to_database();

$_SESSION['profile_saved'] = true;
$destination = isset($_POST['continue']) ? 'php/Adoption_information.php' : 'Resume_profile.php';
header('Location: ' . $destination);
exit;
