<?php
declare(strict_types=1);

if (!function_exists('e')) {
    function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }
}
require_once __DIR__ . '/adoption_flow.php';

$navLinks = [
    ['label' => 'Browse Pets',      'href' => 'Html/Browse_page.html', 'active' => false],
    ['label' => 'Adoption Process', 'href' => 'Html/Adoption_process.html', 'active' => false],
    ['label' => 'Donate',           'href' => 'Html/donation.html', 'active' => false],
    ['label' => 'About',            'href' => 'Html/about_us.html', 'active' => false],
];

// No dummy applicant data: every field starts empty.
$user = [
    'first' => '', 'last' => '', 'initials' => '',
    'role' => 'New Adopter',
    'email' => '', 'phone' => '', 'address' => '',
    'city' => '', 'state' => '', 'zip' => '',
    'coName' => '', 'coPhone' => '',
];
if (session_status() === PHP_SESSION_NONE) { session_start(); }
$loggedEmailForProfile = strtolower(trim((string)($_SESSION['loggedInUser'] ?? '')));
$savedProfile = isset($_SESSION['adopter_profile']) && is_array($_SESSION['adopter_profile'])
    ? $_SESSION['adopter_profile']
    : [];
if ($savedProfile === [] && $loggedEmailForProfile !== '') {
    require_once __DIR__ . '/database/db.php';
    if (function_exists('db_get_user_profile_data')) {
        $dbProfileData = db_get_user_profile_data($loggedEmailForProfile);
        if (is_array($dbProfileData) && $dbProfileData !== []) {
            $savedProfile = $dbProfileData;
            $_SESSION['adopter_profile'] = $savedProfile;
        }
    }
}
$fullName = trim((string)($_SESSION['full_name'] ?? ''));
if ($fullName !== '') {
    $nameParts = preg_split('/\s+/', $fullName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $user['first'] = array_shift($nameParts) ?? '';
    $user['last'] = implode(' ', $nameParts);
}
$user['email'] = (string)($_SESSION['loggedInUser'] ?? '');
$profileMap = [
    'first' => 'first_name', 'last' => 'last_name', 'email' => 'email', 'phone' => 'phone',
    'address' => 'address', 'city' => 'city', 'state' => 'state', 'zip' => 'zip',
    'coName' => 'co_name', 'coPhone' => 'co_phone',
];
foreach ($profileMap as $userKey => $profileKey) {
    if (isset($savedProfile[$profileKey])) {
        $user[$userKey] = trim((string)$savedProfile[$profileKey]);
    }
}
if ($loggedEmailForProfile !== '') {
    $user['email'] = (string)$_SESSION['loggedInUser'];
}
$user['initials'] = compute_user_initials($user['first'], $user['last'], $fullName);

$user['preferences'] = array_values(array_filter(
    array_map('intval', (array)($savedProfile['preferences'] ?? [])),
    static fn (int $preference): bool => in_array($preference, [0, 1], true)
));
$user['photo'] = trim((string)($_SESSION['profile_photo'] ?? '')); // saved photo path, '' if none
if ($user['photo'] === '' && !empty($savedProfile['photo']) && is_string($savedProfile['photo'])) {
    $user['photo'] = trim($savedProfile['photo']);
    $_SESSION['profile_photo'] = $user['photo'];
}
$verified = false; // set true only after real identity verification

// Optional: account.php can set $profileOld (the POST data) and $profileErrors
// before including this file, so the page re-renders with values + red fields.
if (!empty($profileOld) && is_array($profileOld)) {
    $map = ['first' => 'first_name', 'last' => 'last_name', 'email' => 'email', 'phone' => 'phone',
            'address' => 'address', 'city' => 'city', 'state' => 'state', 'zip' => 'zip',
            'coName' => 'co_name', 'coPhone' => 'co_phone'];
    foreach ($map as $uk => $fk) { $user[$uk] = trim((string)($profileOld[$fk] ?? '')); }
    if ($loggedEmailForProfile !== '') {
        $user['email'] = (string)$_SESSION['loggedInUser'];
    }
    $user['initials'] = compute_user_initials($user['first'], $user['last'], $fullName);
    $user['preferences'] = array_values(array_filter(
        array_map('intval', (array)($profileOld['pref'] ?? [])),
        static fn (int $preference): bool => in_array($preference, [0, 1], true)
    ));
}
$errors = (isset($profileErrors) && is_array($profileErrors)) ? $profileErrors : [];

$states = [
    '' => 'Select state / region',
    'NCR' => 'National Capital Region (NCR)',
    'CAR' => 'Cordillera Administrative Region (CAR)',
    'R1' => 'Ilocos Region (Region I)',
    'R2' => 'Cagayan Valley (Region II)',
    'R3' => 'Central Luzon (Region III)',
    'R4A' => 'CALABARZON (Region IV-A)',
    'R4B' => 'MIMAROPA (Region IV-B)',
    'R5' => 'Bicol Region (Region V)',
    'R6' => 'Western Visayas (Region VI)',
    'R7' => 'Central Visayas (Region VII)',
    'R8' => 'Eastern Visayas (Region VIII)',
    'R9' => 'Zamboanga Peninsula (Region IX)',
    'R10' => 'Northern Mindanao (Region X)',
    'R11' => 'Davao Region (Region XI)',
    'R12' => 'SOCCSKSARGEN (Region XII)',
    'R13' => 'Caraga (Region XIII)',
    'BARMM' => 'Bangsamoro (BARMM)',
];

// Required form fields (name => label). Co-applicant fields are optional.
$required = [
    'first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email address',
    'phone' => 'Phone number', 'address' => 'Street address', 'city' => 'City',
    'state' => 'State / region', 'zip' => 'ZIP / postal code',
];

/** Server-side validation. Call this before saving. Returns [field => message]. */
function profile_validate(array $in, array $required, array $states): array
{
    $errors = [];
    foreach ($required as $k => $_) {
        if (trim((string)($in[$k] ?? '')) === '') { $errors[$k] = 'This field is required.'; }
    }
    if (!isset($errors['email']) && !filter_var(trim((string)$in['email']), FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if (!isset($errors['phone']) && preg_match_all('/\d/', (string)$in['phone']) < 7) {
        $errors['phone'] = 'Enter a valid phone number.';
    }
    if (!isset($errors['state']) && !isset($states[(string)$in['state']])) {
        $errors['state'] = 'Select a valid state / region.';
    }
    return $errors;
}

/** Saves the uploaded profile photo after validation passes.
 *  Returns [relativePath|null, errorMessage|null]; [null, null] means no photo was sent. */
function profile_save_photo(array $f, string $dir = __DIR__ . '/uploads/profile'): array
{
    if (!isset($f['error'])) {
        return [null, null];
    }
    if (is_array($f['error'])) {
        return [null, 'Photo upload failed. Try again.'];
    }
    $err = (int)$f['error'];
    if ($err === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if ($err !== UPLOAD_ERR_OK) {
        return [null, 'Photo upload failed. Try again.'];
    }
    if (!isset($f['size']) || is_array($f['size']) || (int)$f['size'] <= 0 || (int)$f['size'] > 5 * 1024 * 1024) {
        return [null, 'Photo must be 5 MB or smaller.'];
    }
    if (!isset($f['tmp_name']) || !is_string($f['tmp_name']) || $f['tmp_name'] === '' || !is_uploaded_file($f['tmp_name'])) {
        return [null, 'Photo upload failed. Try again.'];
    }

    $mime = '';
    if (class_exists('finfo')) {
        $detected = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if (is_string($detected)) {
            $mime = $detected;
        }
    } elseif (function_exists('mime_content_type')) {
        $detected = @mime_content_type($f['tmp_name']);
        if (is_string($detected)) {
            $mime = $detected;
        }
    } elseif (function_exists('getimagesize')) {
        $imgInfo = @getimagesize($f['tmp_name']);
        if (is_array($imgInfo) && isset($imgInfo['mime']) && is_string($imgInfo['mime'])) {
            $mime = $imgInfo['mime'];
        }
    }

    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? null;
    if ($ext === null) {
        return [null, 'Photo must be a JPG, PNG, WEBP or GIF image.'];
    }

    $targetDir = rtrim($dir, "/\\");
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
        return [null, 'Could not save the photo.'];
    }
    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $targetDir . '/' . $name)) {
        return [null, 'Could not save the photo.'];
    }

    $baseNorm = rtrim(str_replace('\\', '/', __DIR__), '/') . '/';
    $dirNorm = rtrim(str_replace('\\', '/', $targetDir), '/') . '/';
    $relDir = str_starts_with($dirNorm, $baseNorm)
        ? substr($dirNorm, strlen($baseNorm))
        : 'uploads/profile/';

    return [$relDir . $name, null];
}

function field_class(array $errors, string $k): string { return isset($errors[$k]) ? ' has-error' : ''; }
function field_error(array $errors, string $k): string
{
    $m = $errors[$k] ?? '';
    return '<p class="field__error" id="err-' . e($k) . '"' . ($m === '' ? ' hidden' : '') . '>' . e($m) . '</p>';
}

$sidebar = [
    ['label' => "Applicant's Personal Information", 'href' => 'Resume_profile.php', 'active' => true],
    ['label' => 'Adoption Information',   'href' => 'php/Adoption_information.php', 'active' => false],
    ['label' => 'Household Information',  'href' => 'Household.php', 'active' => false],
    ['label' => 'Security',               'href' => 'Security.php', 'active' => false],
    ['label' => 'Other Document Requirements', 'href' => 'php/requirements.php', 'active' => false],
];

$notifPrefs = [
    'Instant SMS for shelter interview requests',
    'Email digest of new matching rescue companions',
];

$footerCols = [
    'Quick Links' => [
        ['Browse Pets', 'Html/Browse_page.html'],
        ['Adoption Process', 'Html/Adoption_process.html'],
        ['Success Stories', 'Html/donation.html'],
        ['About Us', 'Html/about_us.html'],
    ],
    'Resources'   => [
        ['FAQ', 'Html/Adoption_process.html#faq'],
    ],
];
