<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$email = trim((string)($_SESSION['loggedInUser'] ?? ''));
$fullName = trim((string)($_SESSION['full_name'] ?? ''));
$profilePhoto = (string)($_SESSION['profile_photo'] ?? '');
$photoPath = __DIR__ . '/../' . str_replace('/', DIRECTORY_SEPARATOR, $profilePhoto);
if ($profilePhoto === '' || !str_starts_with($profilePhoto, 'uploads/profile/') || !is_file($photoPath)) {
    $profilePhoto = '';
}

$nameParts = preg_split('/\s+/', $fullName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
$initials = '';
foreach (array_slice($nameParts, 0, 2) as $part) {
    $initials .= strtoupper(substr($part, 0, 1));
}

echo json_encode([
    'loggedIn' => $email !== '',
    'name' => $fullName !== '' ? $fullName : $email,
    'initials' => $initials !== '' ? $initials : 'NA',
    'photo' => $profilePhoto,
    'role' => 'New Adopter',
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
