<?php
declare(strict_types=1);
require_once __DIR__ . '/adoption_flow.php';
adoption_flow_guard('security');
require_once __DIR__ . '/profile_data.php';

$loggedEmail = strtolower(trim((string)($_SESSION['loggedInUser'] ?? '')));

// Load existing security_settings from DB/session so sub-actions preserve all fields
$existingSecuritySettings = is_array($_SESSION['security_settings'] ?? null) ? $_SESSION['security_settings'] : [];
if ($loggedEmail !== '' && function_exists('db_get_user_profile_data')) {
    $dbProfSec = db_get_user_profile_data($loggedEmail);
    if (!empty($dbProfSec['security_settings']) && is_array($dbProfSec['security_settings'])) {
        $existingSecuritySettings = array_merge($existingSecuritySettings, $dbProfSec['security_settings']);
    }
}

$verifyCurrentUserPassword = static function (string $plainPassword) use ($loggedEmail): bool {
    if ($plainPassword === '') {
        return false;
    }
    $hash = '';
    if ($loggedEmail !== '' && function_exists('db_get_user')) {
        $freshUser = db_get_user($loggedEmail);
        if (is_array($freshUser) && !empty($freshUser['password_hash'])) {
            $hash = (string)$freshUser['password_hash'];
        }
    }
    if ($hash === '') {
        $hash = (string)($_SESSION['account_password_hash'] ?? '');
    }
    return $hash !== '' && password_verify($plainPassword, $hash);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['security_action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $secAction = trim((string)($_POST['security_action'] ?? ''));

    if ($secAction === 'send_backup_code') {
        $backupEmail = strtolower(trim((string)($_POST['backup_email'] ?? '')));
        if ($backupEmail === '' || !filter_var($backupEmail, FILTER_VALIDATE_EMAIL)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Please enter a valid backup email address.']);
            exit;
        }
        $code = sprintf('%06d', random_int(0, 999999));
        $_SESSION['backup_email_pending'] = [
            'email' => $backupEmail,
            'code' => $code,
            'expires' => time() + 900,
        ];
        $updatedSec = $existingSecuritySettings;
        $updatedSec['backup_email'] = $backupEmail;
        $updatedSec['backup_email_verified'] = false;
        $updatedSec['backup_email_verified_at'] = '';
        $updatedSec['updated_at'] = date('c');
        $_SESSION['security_settings'] = $updatedSec;
        if ($loggedEmail !== '' && function_exists('db_save_user_profile_section')) {
            db_save_user_profile_section($loggedEmail, 'security_settings', $updatedSec);
        }
        echo json_encode([
            'ok' => true,
            'email' => $backupEmail,
            'demo_code' => $code,
            'message' => '6-digit verification code generated (valid for 15 minutes).',
        ]);
        exit;
    }

    if ($secAction === 'verify_backup_code') {
        $submittedCode = preg_replace('/\D+/', '', trim((string)($_POST['code'] ?? ''))) ?? '';
        $submittedEmail = strtolower(trim((string)($_POST['backup_email'] ?? '')));
        $pending = is_array($_SESSION['backup_email_pending'] ?? null) ? $_SESSION['backup_email_pending'] : null;

        if (!$pending || empty($pending['code']) || time() > (int)($pending['expires'] ?? 0)) {
            unset($_SESSION['backup_email_pending']);
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Verification code expired. Please request a new code.']);
            exit;
        }
        if ($submittedEmail !== '' && $submittedEmail !== (string)($pending['email'] ?? '')) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Backup email changed since the code was sent. Please request a new code.']);
            exit;
        }
        if ($submittedCode === '' || !hash_equals((string)$pending['code'], $submittedCode)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Incorrect 6-digit verification code. Please check and try again.']);
            exit;
        }

        $verifiedAt = date('M d, Y g:i A') . ' PHT';
        $updatedSec = $existingSecuritySettings;
        $updatedSec['backup_email'] = (string)$pending['email'];
        $updatedSec['backup_email_verified'] = true;
        $updatedSec['backup_email_verified_at'] = $verifiedAt;
        $updatedSec['updated_at'] = date('c');
        $_SESSION['security_settings'] = $updatedSec;
        unset($_SESSION['backup_email_pending']);
        if ($loggedEmail !== '' && function_exists('db_save_user_profile_section')) {
            db_save_user_profile_section($loggedEmail, 'security_settings', $updatedSec);
        }
        echo json_encode([
            'ok' => true,
            'verified' => true,
            'email' => $updatedSec['backup_email'],
            'verified_at' => $verifiedAt,
        ]);
        exit;
    }

    if ($secAction === 'enable_2fa') {
        $method = trim((string)($_POST['method'] ?? 'code'));
        if (!in_array($method, ['code', 'app'], true)) {
            $method = 'code';
        }
        $gen = db_generate_2fa_backup_codes(8);
        $enabledAt = date('M d, Y g:i A') . ' PHT';
        $updatedSec = $existingSecuritySettings;
        $updatedSec['two_factor'] = [
            'enabled' => true,
            'method' => $method,
            'enabled_at' => $enabledAt,
            'backup_codes' => $gen['stored'],
        ];
        $updatedSec['updated_at'] = date('c');
        $_SESSION['security_settings'] = $updatedSec;
        if ($loggedEmail !== '' && function_exists('db_save_user_profile_section')) {
            db_save_user_profile_section($loggedEmail, 'security_settings', $updatedSec);
        }
        echo json_encode([
            'ok' => true,
            'enabled' => true,
            'method' => $method,
            'enabled_at' => $enabledAt,
            'plain_codes' => $gen['plain'],
            'remaining_codes' => count($gen['plain']),
        ]);
        exit;
    }

    if ($secAction === 'regenerate_2fa_codes') {
        $cur2fa = is_array($existingSecuritySettings['two_factor'] ?? null) ? $existingSecuritySettings['two_factor'] : [];
        if (empty($cur2fa['enabled'])) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Enable Two-Factor Authentication first before regenerating backup codes.']);
            exit;
        }
        $gen = db_generate_2fa_backup_codes(8);
        $updatedSec = $existingSecuritySettings;
        $updatedSec['two_factor']['backup_codes'] = $gen['stored'];
        $updatedSec['two_factor']['regenerated_at'] = date('M d, Y g:i A') . ' PHT';
        $updatedSec['updated_at'] = date('c');
        $_SESSION['security_settings'] = $updatedSec;
        if ($loggedEmail !== '' && function_exists('db_save_user_profile_section')) {
            db_save_user_profile_section($loggedEmail, 'security_settings', $updatedSec);
        }
        echo json_encode([
            'ok' => true,
            'plain_codes' => $gen['plain'],
            'remaining_codes' => count($gen['plain']),
        ]);
        exit;
    }

    if ($secAction === 'disable_2fa') {
        $pw = (string)($_POST['current_password'] ?? '');
        if (!$verifyCurrentUserPassword($pw)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Incorrect current password. Please verify your password to disable 2FA.']);
            exit;
        }
        $updatedSec = $existingSecuritySettings;
        $updatedSec['two_factor'] = [
            'enabled' => false,
            'method' => 'code',
            'enabled_at' => '',
            'backup_codes' => [],
        ];
        $updatedSec['updated_at'] = date('c');
        $_SESSION['security_settings'] = $updatedSec;
        if ($loggedEmail !== '' && function_exists('db_save_user_profile_section')) {
            db_save_user_profile_section($loggedEmail, 'security_settings', $updatedSec);
        }
        echo json_encode(['ok' => true, 'enabled' => false]);
        exit;
    }

    if ($secAction === 'delete_account') {
        $pw = (string)($_POST['current_password'] ?? '');
        $confirmText = strtoupper(trim((string)($_POST['confirm_text'] ?? '')));
        if ($confirmText !== 'DELETE') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Please type DELETE in capital letters to confirm account deletion.']);
            exit;
        }
        if (!$verifyCurrentUserPassword($pw)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Incorrect current password. Account deletion cancelled.']);
            exit;
        }
        $del = function_exists('db_delete_user_account')
            ? db_delete_user_account($loggedEmail)
            : ['ok' => false, 'error' => 'Account deletion service unavailable.'];
        if (empty($del['ok'])) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => (string)($del['error'] ?? 'Unable to delete your account at this time.')]);
            exit;
        }
        if (function_exists('db_clear_remember_user_cookie')) {
            db_clear_remember_user_cookie($loggedEmail);
        }
        if (function_exists('db_clear_user_session_keys')) {
            db_clear_user_session_keys();
        }
        echo json_encode(['ok' => true, 'redirect' => 'php/log_in.php?account_deleted=1']);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unsupported security action.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['security_complete'])) {
    $backupEmail = strtolower(trim((string)($_POST['backup_email'] ?? '')));
    if ($backupEmail !== '' && !filter_var($backupEmail, FILTER_VALIDATE_EMAIL)) {
        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Enter a valid backup email address or leave it blank.']);
        exit;
    }

    $currentPassword = (string)($_POST['current_password'] ?? '');
    $newPassword = (string)($_POST['new_password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');
    $passwordChangeRequested = $currentPassword !== '' || $newPassword !== '' || $confirmPassword !== '';

    $currentStrength = isset($_SESSION['account_password_strength'])
        ? max(0, min(100, (int)$_SESSION['account_password_strength']))
        : max(0, min(100, (int)($existingSecuritySettings['password_strength'] ?? 0)));

    if ($passwordChangeRequested) {
        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'To change your password, enter your current password, a new password, and confirm the new password.']);
            exit;
        }

        // Verify current password against fresh database hash first, falling back to session only if DB is empty
        $passwordHash = '';
        if ($loggedEmail !== '' && function_exists('db_get_user')) {
            $freshUser = db_get_user($loggedEmail);
            if (is_array($freshUser) && !empty($freshUser['password_hash'])) {
                $passwordHash = (string)$freshUser['password_hash'];
            }
        }
        if ($passwordHash === '') {
            $passwordHash = (string)($_SESSION['account_password_hash'] ?? '');
        }

        if ($passwordHash === '' || !password_verify($currentPassword, $passwordHash)) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'The current password could not be verified. Check your current password or sign in again before changing it.']);
            exit;
        }
        if ($newPassword !== $confirmPassword) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'The new password and confirmation do not match.']);
            exit;
        }

        $passwordStrength = adoption_flow_password_strength($newPassword);
        if ($passwordStrength !== 100) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'The new password must meet all four strength requirements.']);
            exit;
        }
        if (password_verify($newPassword, $passwordHash)) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Your new password must be different from your current password.']);
            exit;
        }

        if ($loggedEmail === '' || !function_exists('db_update_user_password') || !db_update_user_password($loggedEmail, $newPassword)) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Could not update your password in the database. Please try again.']);
            exit;
        }
        $updatedUser = function_exists('db_get_user') ? db_get_user($loggedEmail) : null;
        $_SESSION['account_password_hash'] = (is_array($updatedUser) && !empty($updatedUser['password_hash']))
            ? (string)$updatedUser['password_hash']
            : password_hash($newPassword, PASSWORD_DEFAULT);
        $_SESSION['account_password_strength'] = $passwordStrength;
        $currentStrength = $passwordStrength;
    }

    $prevBackupEmail = strtolower(trim((string)($existingSecuritySettings['backup_email'] ?? '')));
    $keepVerified = ($backupEmail !== '' && $backupEmail === $prevBackupEmail && !empty($existingSecuritySettings['backup_email_verified']));

    $_SESSION['security_settings'] = array_merge($existingSecuritySettings, [
        'complete' => true,
        'backup_email' => $backupEmail,
        'backup_email_verified' => $keepVerified,
        'backup_email_verified_at' => $keepVerified ? (string)($existingSecuritySettings['backup_email_verified_at'] ?? '') : '',
        'password_strength' => $currentStrength,
        'updated_at' => date('c'),
    ]);
    if ($loggedEmail !== '' && function_exists('db_save_user_profile_section')) {
        db_save_user_profile_section($loggedEmail, 'security_settings', $_SESSION['security_settings']);
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['saved' => true, 'password_strength' => $currentStrength]);
    exit;
}

$securitySettings = $existingSecuritySettings;
if ($securitySettings !== []) {
    $_SESSION['security_settings'] = $securitySettings;
}
if (!isset($_SESSION['account_password_strength']) && isset($securitySettings['password_strength'])) {
    $_SESSION['account_password_strength'] = max(0, min(100, (int)$securitySettings['password_strength']));
}
$backupEmailVal = trim((string)($securitySettings['backup_email'] ?? ''));
$backupEmailVerified = ($backupEmailVal !== '' && !empty($securitySettings['backup_email_verified']));
$backupEmailVerifiedAt = (string)($securitySettings['backup_email_verified_at'] ?? '');
$twoFactorState = function_exists('db_get_user_2fa_settings')
    ? db_get_user_2fa_settings($loggedEmail)
    : ['enabled' => false, 'method' => 'code', 'enabled_at' => '', 'backup_codes' => [], 'remaining_codes' => 0];
$twoFactorEnabled = !empty($twoFactorState['enabled']);
$twoFactorRemaining = (int)($twoFactorState['remaining_codes'] ?? 0);
$twoFactorEnabledAt = (string)($twoFactorState['enabled_at'] ?? '');
$twoFactorCodesList = is_array($twoFactorState['backup_codes'] ?? null) ? $twoFactorState['backup_codes'] : [];
$securityPercent = adoption_flow_percent('security');
$securityPasswordKnown = isset($_SESSION['account_password_strength']) || isset($securitySettings['password_strength']);
$stepProfileDone = adoption_flow_is_complete('profile');
$stepAdoptionDone = adoption_flow_is_complete('adoption');
$stepHouseholdDone = adoption_flow_is_complete('household');
$stepSecurityDone = adoption_flow_is_complete('security');
$stepRequirementsDone = adoption_flow_is_complete('requirements');
$fullName = trim($user['first'] . ' ' . $user['last']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">

    <title>Adoptly - Security Settings</title>

    <!-- Google Fonts -->

    <link href="assets/vendor/fonts/fonts.css"
        rel="stylesheet">

    <!-- Tailwind CSS -->
    <script src="assets/vendor/tailwindcss.js"></script>

    <script>
        tailwind.config = {
            theme: {
                extend: {

                    fontFamily: {
                        sans: ['Poppins', 'sans-serif'],
                    },

                    colors: {

                        coral: {
                            50: '#FFF5F4',
                            100: '#FFE1DD',
                            200: '#FFC5BF',
                            500: '#E05A4F',
                            600: '#CF4C41',
                            700: '#B8382E',
                        },

                        surface: '#FCF9F8',
                        charcoal: '#1F1F1F',
                        warmBorder: '#EAE5E3',
                        warmGray: '#8A8583',

                    }
                }
            }
        }
    </script>


    <!-- Custom Styles -->
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #FCF9F8;
            color: #2D2D2D;
            -webkit-font-smoothing: antialiased;
        }


        .input-focus-coral:focus {
            border-color: #E05A4F;
            box-shadow: 0 0 0 2px rgba(224, 90, 79, 0.15);
            outline: none;
        }


        .success-message {
            animation: fadeIn 0.3s ease-in-out;
        }

        :root {
            --coral: #E05A4F;
        }

        /* Heart button (same as Adoption Process) */
        .fav {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border: 0;
            border-radius: 50%;
            background: #FFE1DD;
            color: var(--coral);
            cursor: pointer;
            transition: all .2s ease;
        }

        .fav:hover {
            background: var(--coral);
            color: #fff;
        }


        @keyframes fadeIn {

            from {
                opacity: 0;
                transform: translateY(-5px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }

        }
    </style>

</head>


<body class="min-h-screen flex flex-col bg-[#FCF9F8] text-[#2D2D2D]">


    <div id="navbar-placeholder"
        data-user-name="<?= e($fullName !== '' ? $fullName : 'New Applicant') ?>"
        data-user-initials="<?= e($user['initials'] !== '' ? $user['initials'] : 'NA') ?>"
        data-user-photo="<?= e($user['photo']) ?>"
        data-user-role="<?= e($user['role']) ?>"></div>


    <!-- =========================================================
     MAIN CONTENT
     ========================================================= -->

    <main class="flex-grow max-w-7xl mx-auto w-full px-4 sm:px-6 lg:px-8 py-8">

        <?php if (($_GET['blocked'] ?? '') === '1'): ?>
            <div role="alert" class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">Complete your household information before continuing to security settings.</div>
        <?php elseif (($_GET['unlocked'] ?? '') === '1'): ?>
            <div role="status" class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-700">Household Information is complete. Security Settings are now unlocked.</div>
        <?php endif; ?>

        <!-- BEGIN: BreadcrumbNavigation -->
        <nav aria-label="Breadcrumb" class="flex items-center text-xs text-[#71717A] mb-5 font-medium">
            <ol class="inline-flex items-center space-x-1.5">
                <li>
                    <a class="hover:text-[#E05A4F] transition-colors" href="Welcome_page.php">Home</a>
                </li>
                <li class="flex items-center">
                    <span class="text-gray-300 mx-1">/</span>
                    <a class="hover:text-[#E05A4F] transition-colors" href="Dashboard_userProfile.php">Dashboard</a>
                </li>
                <li class="flex items-center">
                    <span class="text-gray-300 mx-1">/</span>
                    <a class="hover:text-[#E05A4F] transition-colors" href="Resume_profile.php">Account Settings</a>
                </li>
                <li aria-current="page" class="flex items-center">
                    <span class="text-gray-300 mx-1">/</span>
                    <span class="text-[#1F1F1F] font-semibold">Security</span>
                </li>
            </ol>
        </nav>
        <!-- END: BreadcrumbNavigation -->

        <!-- PAGE BANNER -->

        <section class="bg-white rounded-2xl border border-warmBorder p-6 md:p-8 mb-8 shadow-sm">

            <div class="flex flex-col md:flex-row md:items-center justify-between gap-6">


                <div class="space-y-2 max-w-2xl">

                    <div
                        class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-coral-50 border border-coral-200 text-coral-600 text-xs font-semibold uppercase tracking-wider">

                        <span class="w-2 h-2 rounded-full bg-coral-500"></span>

                        ADOPTER PROFILE CENTER • ACCOUNT INTEGRITY & PROTECTION

                    </div>


                    <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 tracking-tight">
                        Security Settings
                    </h1>


                    <p class="text-sm text-gray-600 leading-relaxed">
                        Your password strength is based on the password used when you signed in. Changing it here is optional.
                    </p>

                </div>


                <!-- Security Card -->

                <div class="flex-shrink-0 bg-[#F2FAF6] border border-emerald-200/80 rounded-xl p-4 sm:min-w-[290px]">

                    <div class="flex items-start gap-3">

                        <div class="p-2 rounded-lg bg-emerald-100 text-emerald-700">

                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">

                                <path
                                    d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"
                                    stroke-linecap="round" stroke-linejoin="round"></path>

                            </svg>

                        </div>


                        <div class="flex-1">

                            <div class="flex items-center justify-between gap-2">

                                <span class="text-xs font-semibold text-gray-800">
                                    Account Security
                                </span>

                                <span class="text-xs font-bold text-emerald-700">
                                    <?= $securityPercent ?>% Password Strength
                                </span>

                            </div>


                            <div class="w-full bg-emerald-200 h-2 rounded-full mt-2 overflow-hidden" role="progressbar" aria-label="Signed-in password strength" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $securityPercent ?>">

                                <div class="bg-emerald-500 h-full rounded-full" style="width:<?= $securityPercent ?>%;"></div>

                            </div>


                            <p class="text-[11px] text-gray-500 mt-1.5">
                                <?= $securityPasswordKnown ? 'Based on the password used when you signed in.' : 'Password strength is unavailable. Sign in again to check it.' ?>
                            </p>

                        </div>

                    </div>

                </div>

            </div>

        </section>


        <!-- TWO COLUMN -->

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">


            <!-- =====================================================
             SIDEBAR
             ===================================================== -->

            <aside class="lg:col-span-4 space-y-6">


                <!-- Navigation -->

                <nav aria-label="Profile Progress" class="bg-white rounded-2xl border border-warmBorder p-5 shadow-sm">

                    <p class="text-xs font-bold text-gray-400 tracking-wider uppercase mb-4 px-2">
                        Navigation Menu
                    </p>


                    <ul class="space-y-1.5 text-sm font-medium">


                        <!-- Personal Information -->

                        <li>

                            <a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-gray-700 hover:bg-gray-50 transition-colors"
                                href="Resume_profile.php">

                                <div class="flex items-center gap-3">

                                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor"
                                        stroke-width="1.8" viewBox="0 0 24 24">

                                        <path
                                            d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"
                                            stroke-linecap="round" stroke-linejoin="round"></path>

                                    </svg>

                                    <span>
                                        Applicant's Personal Information
                                    </span>

                                </div>


                                <?php if ($stepProfileDone): ?>
                                <span
                                    class="w-5 h-5 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs font-bold">
                                    ✓
                                </span>
                                <?php else: ?>
                                <span class="text-gray-400 text-sm font-semibold">›</span>
                                <?php endif; ?>

                            </a>

                        </li>


                        <!-- Adoption Information -->

                        <li>

                            <a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-gray-700 hover:bg-gray-50 transition-colors"
                                href="php/Adoption_information.php">

                                <div class="flex items-center gap-3">

                                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor"
                                        stroke-width="1.8" viewBox="0 0 24 24">

                                        <path
                                            d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12z"
                                            stroke-linecap="round" stroke-linejoin="round"></path>

                                    </svg>

                                    <span>
                                        Adoption Information
                                    </span>

                                </div>


                                <?php if ($stepAdoptionDone): ?>
                                <span
                                    class="w-5 h-5 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs font-bold">
                                    ✓
                                </span>
                                <?php else: ?>
                                <span class="text-gray-400 text-sm font-semibold">›</span>
                                <?php endif; ?>

                            </a>

                        </li>


                        <!-- Household -->

                        <li>

                            <a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-gray-700 hover:bg-gray-50 transition-colors"
                                href="Household.php">

                                <div class="flex items-center gap-3">

                                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor"
                                        stroke-width="1.8" viewBox="0 0 24 24">

                                        <path
                                            d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25"
                                            stroke-linecap="round" stroke-linejoin="round"></path>

                                    </svg>

                                    <span>
                                        Household Information
                                    </span>

                                </div>


                                <?php if ($stepHouseholdDone): ?>
                                <span
                                    class="w-5 h-5 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs font-bold">
                                    ✓
                                </span>
                                <?php else: ?>
                                <span class="text-gray-400 text-sm font-semibold">›</span>
                                <?php endif; ?>

                            </a>

                        </li>


                        <!-- Security -->

                        <li>

                            <div
                                class="flex items-center justify-between px-3 py-2.5 rounded-xl bg-coral-100 text-coral-700 font-semibold">

                                <div class="flex items-center gap-3">

                                    <svg class="w-4 h-4 text-coral-600" fill="none" stroke="currentColor"
                                        stroke-width="2" viewBox="0 0 24 24">

                                        <path
                                            d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"
                                            stroke-linecap="round" stroke-linejoin="round"></path>

                                    </svg>

                                    <span>
                                        Security
                                    </span>

                                </div>


                                <?php if ($stepSecurityDone): ?>
                                <span
                                    class="w-5 h-5 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs font-bold">
                                    ✓
                                </span>
                                <?php else: ?>
                                <span class="w-2.5 h-2.5 rounded-full bg-coral-500"></span>
                                <?php endif; ?>

                            </div>

                        </li>


                        <!-- Documents -->

                        <li>

                            <a class="flex items-center justify-between px-3 py-2.5 rounded-xl text-gray-700 hover:bg-gray-50 transition-colors"
                                href="php/requirements.php">

                                <div class="flex items-center gap-3">

                                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor"
                                        stroke-width="1.8" viewBox="0 0 24 24">

                                        <path
                                            d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"
                                            stroke-linecap="round" stroke-linejoin="round"></path>

                                    </svg>

                                    <span>
                                        Other Document Requirements
                                    </span>

                                </div>


                                <?php if ($stepRequirementsDone): ?>
                                <span
                                    class="w-5 h-5 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs font-bold">
                                    ✓
                                </span>
                                <?php else: ?>
                                <span class="text-gray-400 text-sm font-semibold">
                                    ›
                                </span>
                                <?php endif; ?>

                            </a>

                        </li>

                    </ul>


                    <div class="border-t border-warmBorder my-4"></div>


                    <!-- Secondary Actions -->

                    <div class="space-y-1 text-sm font-medium">

                        <a class="flex items-center gap-3 px-3 py-2 text-gray-600 hover:text-gray-900 rounded-lg hover:bg-gray-50 transition-colors"
                            href="Dashboard_userProfile.php">

                            <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">

                                <path
                                    d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"
                                    stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>

                            </svg>

                            Dashboard

                        </a>


                        <a class="flex items-center gap-3 px-3 py-2 text-gray-600 hover:text-coral-600 rounded-lg hover:bg-coral-50 transition-colors"
                            href="php/sign_out.php">

                            <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">

                                <path
                                    d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"
                                    stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>

                            </svg>

                            Sign Out

                        </a>

                    </div>

                </nav>


                <!-- Support Card -->

                <div class="bg-coral-50/70 border border-coral-200/60 rounded-2xl p-5">

                    <div class="flex items-start gap-3.5">

                        <div
                            class="w-8 h-8 rounded-lg bg-coral-500 text-white flex-shrink-0 flex items-center justify-center">

                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">

                                <path
                                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"
                                    stroke-linecap="round" stroke-linejoin="round"></path>

                            </svg>

                        </div>


                        <div class="space-y-1">

                            <h2 class="text-sm font-bold text-gray-900">
                                Why Account Security Matters
                            </h2>

                            <p class="text-xs text-gray-600 leading-relaxed">
                                Verified applicant records, residential
                                addresses, and confidential shelter notes
                                are stored here, requiring multi-layered
                                protection.
                            </p>

                        </div>

                    </div>

                </div>

            </aside>


            <!-- =====================================================
             MAIN SECURITY FORM
             ===================================================== -->

            <section class="lg:col-span-8">


                <form id="securityForm" method="post" action="Security.php"
                    class="bg-white rounded-2xl border border-warmBorder p-6 sm:p-8 shadow-sm space-y-8">
                    <input type="hidden" name="security_complete" value="1">


                    <!-- FORM HEADER -->

                    <div class="border-b border-warmBorder pb-5">

                        <div class="flex flex-wrap items-center justify-between gap-2">

                            <div class="flex items-center gap-2">

                                <h2 class="text-lg sm:text-xl font-bold text-gray-900">
                                    Security Settings
                                </h2>


                                <span
                                    class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    Step 4 of 5
                                </span>

                            </div>


                            <span class="text-xs text-gray-400 font-medium">
                                Password changes are optional
                            </span>

                        </div>


                        <p class="text-xs sm:text-sm text-gray-500 mt-1">
                        Your strength score reflects the password used when you signed in. Change it below only if you want to.
                        </p>

                    </div>


                    <!-- =================================================
                     CHANGE PASSWORD
                     ================================================= -->

                    <div class="rounded-xl border border-warmBorder p-5 sm:p-6 bg-[#FCF9F8]/50 space-y-5">


                        <div class="flex items-center justify-between border-b border-warmBorder/70 pb-3">

                            <div>

                                <h3 class="text-sm font-bold text-gray-900 uppercase tracking-wider">
                                    Change Password
                                </h3>

                                <p class="text-xs text-gray-500 mt-0.5">
                                    Password changes are optional. Leave the fields blank to keep your current password.
                                </p>

                            </div>


                            <span class="text-[11px] font-medium text-gray-400">
                                Step 1 of 2
                            </span>

                        </div>


                        <!-- Current Password -->

                        <div class="space-y-1.5">

                            <label class="block text-xs font-semibold text-gray-700" for="current-password">
                                Current Password
                            </label>


                            <div class="relative">

                                <input
                                    class="w-full rounded-xl border border-warmBorder bg-white text-sm py-2.5 px-3.5 pr-10 text-gray-800 input-focus-coral font-medium"
                                    id="current-password" name="current_password" type="password" autocomplete="current-password" placeholder="Enter current password (only if changing it)">


                                <button aria-label="Toggle Current Password Visibility"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-gray-400 hover:text-gray-600"
                                    type="button" data-toggle="current-password">

                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2"
                                        viewBox="0 0 24 24">

                                        <path
                                            d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"
                                            stroke-linecap="round" stroke-linejoin="round"></path>

                                        <path d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" stroke-linecap="round"
                                            stroke-linejoin="round"></path>

                                    </svg>

                                </button>

                            </div>

                            <p class="text-xs text-gray-500">
                                Forgot your password?
                                <a class="font-semibold text-coral-600 hover:underline" href="mailto:support@adoptly.ph?subject=Password%20recovery">Contact support</a>.
                                Self-service password reset is currently postponed.
                            </p>

                        </div>


                        <!-- New Password -->

                        <div class="space-y-1.5">

                            <label class="block text-xs font-semibold text-gray-700" for="new-password">
                                New Password <span class="font-normal text-gray-400">(optional)</span>
                            </label>


                            <div class="relative">

                                <input
                                    class="w-full rounded-xl border border-warmBorder bg-white text-sm py-2.5 px-3.5 pr-10 text-gray-800 input-focus-coral font-medium"
                                    id="new-password" name="new_password" type="password" autocomplete="new-password" placeholder="Enter new password">


                                <button aria-label="Toggle New Password Visibility"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-gray-400 hover:text-gray-600"
                                    type="button" data-toggle="new-password">

                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2"
                                        viewBox="0 0 24 24">

                                        <path
                                            d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"
                                            stroke-linecap="round" stroke-linejoin="round"></path>

                                        <path d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" stroke-linecap="round"
                                            stroke-linejoin="round"></path>

                                    </svg>

                                </button>

                            </div>

                        </div>


                        <!-- Password Strength -->

                        <div class="p-3.5 rounded-xl bg-white border border-warmBorder space-y-2.5">

                            <div class="flex items-center justify-between text-xs">

                                <span class="font-semibold text-gray-700">
                                    Password Strength
                                </span>

                                <span id="strengthText" class="font-bold text-gray-400">
                                    Enter password
                                </span>

                            </div>


                            <div class="grid grid-cols-4 gap-1.5 h-1.5">

                                <div id="strengthBar1" class="bg-gray-200 rounded-full transition-all"></div>

                                <div id="strengthBar2" class="bg-gray-200 rounded-full transition-all"></div>

                                <div id="strengthBar3" class="bg-gray-200 rounded-full transition-all"></div>

                                <div id="strengthBar4" class="bg-gray-200 rounded-full transition-all"></div>

                            </div>


                            <!-- Requirements -->

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1 text-xs">

                                <div id="req-length" class="flex items-center gap-1.5 text-gray-400">
                                    <span>○</span>
                                    <span>At least 8 characters</span>
                                </div>


                                <div id="req-letters" class="flex items-center gap-1.5 text-gray-400">
                                    <span>○</span>
                                    <span>Uppercase & lowercase letters</span>
                                </div>


                                <div id="req-number" class="flex items-center gap-1.5 text-gray-400">
                                    <span>○</span>
                                    <span>At least one number</span>
                                </div>


                                <div id="req-special" class="flex items-center gap-1.5 text-gray-400">
                                    <span>○</span>
                                    <span>At least one special symbol</span>
                                </div>

                            </div>

                        </div>


                        <!-- Confirm Password -->

                        <div class="space-y-1.5">

                            <div class="flex items-center justify-between">

                                <label class="block text-xs font-semibold text-gray-700" for="confirm-password">
                                    Confirm New Password <span class="font-normal text-gray-400">(optional)</span>
                                </label>


                                <span id="match-status"
                                    class="inline-flex items-center gap-1 text-[11px] font-semibold text-gray-400">
                                    Enter password
                                </span>

                            </div>


                            <div class="relative">

                                <input
                                    class="w-full rounded-xl border border-warmBorder bg-white text-sm py-2.5 px-3.5 pr-10 text-gray-800 input-focus-coral font-medium"
                                    id="confirm-password" name="confirm_password" type="password" autocomplete="new-password" placeholder="Confirm new password">


                                <button aria-label="Toggle Confirm Password Visibility"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-gray-400 hover:text-gray-600"
                                    type="button" data-toggle="confirm-password">

                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2"
                                        viewBox="0 0 24 24">

                                        <path
                                            d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"
                                            stroke-linecap="round" stroke-linejoin="round"></path>

                                        <path d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" stroke-linecap="round"
                                            stroke-linejoin="round"></path>

                                    </svg>

                                </button>

                            </div>

                        </div>

                    </div>


                    <!-- =================================================
                     ACCOUNT RECOVERY
                     ================================================= -->

                    <div class="rounded-xl border border-warmBorder p-5 sm:p-6 bg-white space-y-4">

                        <div>
                            <h3 class="text-sm font-bold text-gray-900 uppercase tracking-wider">
                                Account Recovery
                            </h3>
                            <p class="text-xs text-gray-500 mt-0.5">
                                Add and verify a backup email address using a 6-digit confirmation code to keep your account recoverable.
                            </p>
                        </div>

                        <div class="space-y-3">
                            <label class="block text-xs font-semibold text-gray-700" for="backup-email">
                                Backup Email Address <span class="font-normal text-gray-400">(optional)</span>
                            </label>

                            <div class="flex flex-col sm:flex-row gap-3">
                                <div class="relative flex-1">
                                    <input
                                        class="w-full rounded-xl border border-warmBorder bg-surface text-sm py-2.5 px-3.5 text-gray-800 input-focus-coral font-medium"
                                        id="backup-email" name="backup_email" type="email" placeholder="Enter backup email" value="<?= e($backupEmailVal) ?>">
                                </div>

                                <div class="flex items-center gap-2">
                                    <span id="verificationStatus"
                                        class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold <?= $backupEmailVerified ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200' ?>">
                                        <?= $backupEmailVerified ? 'Verified ✓' : 'Unverified' ?>
                                    </span>

                                    <button id="sendVerificationBtn"
                                        class="px-3 py-2 text-xs font-semibold text-coral-600 hover:text-coral-700 bg-coral-50 hover:bg-coral-100 rounded-xl transition-colors whitespace-nowrap"
                                        type="button">
                                        <?= $backupEmailVerified ? 'Re-verify email' : 'Send verification code' ?>
                                    </button>
                                </div>
                            </div>

                            <!-- Inline Offline Verification Code Panel -->
                            <div id="backupVerifyPanel" class="hidden rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-emerald-900">
                                    <span class="font-semibold">Local XAMPP Verification Code (valid 15 min):</span>
                                    <code id="backupDemoCode" class="px-2.5 py-1 rounded-lg bg-white border border-emerald-200 font-mono text-sm font-bold tracking-widest text-emerald-700"></code>
                                </div>
                                <div class="flex flex-col sm:flex-row gap-2.5">
                                    <input id="backupCodeInput" type="text" maxlength="6" inputmode="numeric" placeholder="Enter 6-digit code"
                                        class="flex-1 rounded-xl border border-emerald-300 bg-white text-sm py-2 px-3.5 text-gray-800 font-mono font-semibold tracking-widest focus:outline-none focus:border-emerald-500">
                                    <button id="confirmBackupCodeBtn" type="button"
                                        class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors whitespace-nowrap">
                                        Verify Email ✓
                                    </button>
                                </div>
                            </div>

                            <p id="verificationMessage" class="text-[11px] <?= $backupEmailVerified ? 'text-emerald-700 font-medium' : 'text-gray-400' ?>">
                                <?php if ($backupEmailVerified): ?>
                                    Backup email <?= e($backupEmailVal) ?> verified<?= $backupEmailVerifiedAt !== '' ? ' on ' . e($backupEmailVerifiedAt) : '' ?>.
                                <?php else: ?>
                                    Click "Send verification code" to generate a 6-digit verification code and confirm your recovery email.
                                <?php endif; ?>
                            </p>
                        </div>

                    </div>


                    <!-- =================================================
                     TWO FACTOR AUTHENTICATION
                     ================================================= -->

                    <div class="rounded-xl border border-warmBorder p-5 sm:p-6 bg-surface space-y-4">

                        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                            <div class="flex items-start gap-3">
                                <div id="twoFactorIconWrap" class="p-2.5 rounded-xl flex-shrink-0 mt-0.5 <?= $twoFactorEnabled ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-200 text-gray-600' ?>">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z" stroke-linecap="round" stroke-linejoin="round"></path>
                                    </svg>
                                </div>

                                <div>
                                    <div class="flex items-center gap-2">
                                        <h3 class="text-sm font-bold text-gray-900">
                                            Two-Factor Authentication (2FA)
                                        </h3>
                                        <span id="twoFactorStatusBadge"
                                            class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold <?= $twoFactorEnabled ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-200 text-gray-700' ?>">
                                            <?= $twoFactorEnabled ? 'Active' : 'Not Enabled' ?>
                                        </span>
                                    </div>

                                    <p id="twoFactorStatusSummary" class="text-xs text-gray-600 mt-0.5">
                                        <?php if ($twoFactorEnabled): ?>
                                            6-digit login verification active<?= $twoFactorEnabledAt !== '' ? ' since ' . e($twoFactorEnabledAt) : '' ?> • <strong id="twoFactorRemainingText"><?= $twoFactorRemaining ?></strong> of 8 backup codes remaining.
                                        <?php else: ?>
                                            Add an extra 6-digit verification code step + 8 single-use backup codes whenever you log in.
                                        <?php endif; ?>
                                    </p>
                                </div>
                            </div>

                            <button id="toggle2faManagerBtn" type="button"
                                class="text-xs font-semibold text-coral-600 hover:text-coral-700 hover:underline whitespace-nowrap">
                                Manage 2FA &amp; Backup Codes →
                            </button>
                        </div>

                        <!-- Collapsible 2FA Management Panel -->
                        <div id="twoFactorManagerPanel" class="hidden pt-4 border-t border-warmBorder space-y-4">
                            <!-- Disabled State View -->
                            <div id="twoFactorDisabledView" class="<?= $twoFactorEnabled ? 'hidden' : '' ?> space-y-3">
                                <p class="text-xs text-gray-600 leading-relaxed">
                                    When enabled, every login will require a 6-digit verification code (displayed in-app on local XAMPP) or one of your 8 downloadable single-use backup codes.
                                </p>
                                <button id="enable2faBtn" type="button"
                                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors">
                                    <span>Enable 2FA &amp; Generate 8 Backup Codes</span>
                                </button>
                            </div>

                            <!-- Enabled State View -->
                            <div id="twoFactorEnabledView" class="<?= $twoFactorEnabled ? '' : 'hidden' ?> space-y-4">
                                <!-- Newly Generated Plaintext Codes Box -->
                                <div id="freshBackupCodesBox" class="hidden rounded-xl border border-emerald-200 bg-white p-4 space-y-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <h4 class="text-xs font-bold text-emerald-800 uppercase tracking-wider">Save Your Single-Use Backup Codes</h4>
                                            <p class="text-[11px] text-gray-500">Store these codes somewhere safe. Each code can be used once to log in.</p>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <button id="copyBackupCodesBtn" type="button" class="px-3 py-1.5 rounded-lg border border-warmBorder text-xs font-semibold text-gray-700 hover:bg-surface">Copy All</button>
                                            <button id="downloadBackupCodesBtn" type="button" class="px-3 py-1.5 rounded-lg bg-charcoal text-white text-xs font-semibold hover:bg-black">Download .txt</button>
                                        </div>
                                    </div>
                                    <div id="freshBackupCodesGrid" class="grid grid-cols-2 sm:grid-cols-4 gap-2 font-mono text-xs font-bold text-gray-800"></div>
                                </div>

                                <!-- Existing Backup Code Status Summary -->
                                <div id="storedBackupCodesSummary" class="rounded-xl border border-warmBorder bg-white p-4 space-y-2">
                                    <div class="flex items-center justify-between text-xs">
                                        <span class="font-semibold text-gray-700">Backup Codes Status</span>
                                        <span id="storedCodesCountBadge" class="font-bold text-emerald-700"><?= $twoFactorRemaining ?> / <?= max(8, count($twoFactorCodesList)) ?> available</span>
                                    </div>
                                    <div id="storedBackupCodesHints" class="grid grid-cols-2 sm:grid-cols-4 gap-2 font-mono text-[11px]">
                                        <?php foreach ($twoFactorCodesList as $bc): ?>
                                            <?php $isUsed = !empty($bc['used']); ?>
                                            <div class="px-2.5 py-1.5 rounded-lg border <?= $isUsed ? 'bg-gray-100 border-gray-200 text-gray-400 line-through' : 'bg-surface border-warmBorder text-gray-700' ?>">
                                                <?= e((string)($bc['hint'] ?? 'ADPT-••••-••••')) ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                                    <button id="regenerate2faBtn" type="button"
                                        class="px-3.5 py-2 rounded-xl border border-warmBorder bg-white hover:bg-gray-50 text-xs font-semibold text-gray-700 transition-colors">
                                        Regenerate Backup Codes
                                    </button>

                                    <div class="flex flex-wrap items-center gap-2">
                                        <input id="disable2faPassword" type="password" placeholder="Current password to disable"
                                            class="rounded-xl border border-warmBorder bg-white text-xs py-2 px-3 text-gray-800 focus:outline-none focus:border-red-400">
                                        <button id="disable2faBtn" type="button"
                                            class="px-3.5 py-2 rounded-xl bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 text-xs font-semibold transition-colors">
                                            Disable 2FA
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>


                    <!-- =================================================
                     DANGER ZONE: DELETE ACCOUNT
                     ================================================= -->

                    <div class="rounded-xl border border-red-200 p-5 sm:p-6 bg-red-50/40 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                        <div class="space-y-1">
                            <h3 class="text-sm font-bold text-red-800 uppercase tracking-wider">
                                Delete My Account
                            </h3>
                            <p class="text-xs text-red-700/80 max-w-xl">
                                Permanently remove your Adoptly profile and any non-finalized adoption applications. Accounts with approved or finalized adoption contracts are protected to preserve custody records.
                            </p>
                        </div>
                        <button id="openDeleteAccountModalBtn" type="button"
                            class="px-4 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-semibold shadow-sm transition-colors whitespace-nowrap">
                            Delete My Account
                        </button>
                    </div>


                    <!-- =================================================
                     BOTTOM ACTIONS
                     ================================================= -->

                    <div
                        class="pt-6 border-t border-warmBorder flex flex-col sm:flex-row items-center justify-between gap-4">


                        <div class="flex items-center gap-2 text-xs text-gray-500">

                            <svg class="w-4 h-4 text-emerald-600 flex-shrink-0" fill="none" stroke="currentColor"
                                stroke-width="2" viewBox="0 0 24 24">

                                <path
                                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"
                                    stroke-linecap="round" stroke-linejoin="round"></path>

                            </svg>


                            <span>
                                Passwords are stored using secure one-way hashing in your local Adoptly database.
                            </span>

                        </div>


                        <div class="flex items-center gap-4 w-full sm:w-auto justify-end">

                            <a id="cancelButton"
                                class="text-xs sm:text-sm font-semibold text-gray-500 hover:text-gray-800 px-3 py-2 transition-colors"
                                href="Household.php">
                                Cancel
                            </a>


                            <button
                                class="inline-flex items-center justify-center gap-2 bg-coral-500 hover:bg-coral-600 text-white font-medium text-xs sm:text-sm px-6 py-3 rounded-xl shadow-sm transition-transform active:scale-95"
                                type="submit">

                                <span>
                                    Save &amp; Update Security Settings
                                </span>

                                <span class="text-base font-normal">
                                    →
                                </span>

                            </button>

                        </div>

                    </div>

                </form>

            </section>

        </div>

    </main>

    <!-- Delete Account Confirmation Modal -->
    <div id="deleteAccountModal" class="hidden fixed inset-0 z-50 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl border border-warmBorder shadow-2xl max-w-md w-full p-6 space-y-4">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-base font-bold text-red-700">Delete Your Adoptly Account?</h3>
                    <p class="text-xs text-gray-500 mt-1">This action cannot be undone. Enter your password and type <strong>DELETE</strong> below to confirm.</p>
                </div>
                <button id="closeDeleteModalBtn" type="button" class="text-gray-400 hover:text-gray-700 text-lg leading-none">&times;</button>
            </div>
            <p id="deleteAccountError" class="hidden text-xs font-semibold text-red-600 bg-red-50 border border-red-200 rounded-xl px-3 py-2"></p>
            <div class="space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1" for="deleteAccountPassword">Current Password</label>
                    <input id="deleteAccountPassword" type="password" autocomplete="current-password" placeholder="Enter your current password"
                        class="w-full rounded-xl border border-warmBorder bg-surface text-sm py-2.5 px-3.5 text-gray-800 focus:outline-none focus:border-red-400">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1" for="deleteAccountConfirmText">Type DELETE to confirm</label>
                    <input id="deleteAccountConfirmText" type="text" placeholder="DELETE"
                        class="w-full rounded-xl border border-warmBorder bg-surface text-sm py-2.5 px-3.5 text-gray-800 font-mono uppercase focus:outline-none focus:border-red-400">
                </div>
            </div>
            <div class="flex items-center justify-end gap-3 pt-2">
                <button id="cancelDeleteModalBtn" type="button" class="px-4 py-2 rounded-xl border border-warmBorder text-xs font-semibold text-gray-600 hover:bg-gray-50">Cancel</button>
                <button id="confirmDeleteAccountBtn" type="button" class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-semibold">Permanently Delete Account</button>
            </div>
        </div>
    </div>

    <div id="footer-placeholder"></div>
    <script src="Js/Components.js"></script>

    <!-- =========================================================
     JAVASCRIPT – fully functional
     ========================================================= -->

    <script>

        /* =========================================================
           PASSWORD VISIBILITY TOGGLE (with icon swap)
           ========================================================= */

        const eyeOpen = `
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
  <path d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" stroke-linecap="round" stroke-linejoin="round"></path>
  <path d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>`;

        const eyeClosed = `
<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
  <path d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>`;

        document.querySelectorAll('[data-toggle]').forEach(function (button) {
            button.addEventListener('click', function () {
                const inputId = button.getAttribute('data-toggle');
                const input = document.getElementById(inputId);
                if (!input) return;

                if (input.type === 'password') {
                    input.type = 'text';
                    button.innerHTML = eyeClosed;
                } else {
                    input.type = 'password';
                    button.innerHTML = eyeOpen;
                }
            });
        });



        /* =========================================================
           ELEMENTS
           ========================================================= */

        const currentPassword = document.getElementById('current-password');
        const newPassword = document.getElementById('new-password');
        const confirmPassword = document.getElementById('confirm-password');
        const matchStatus = document.getElementById('match-status');
        const strengthText = document.getElementById('strengthText');
        const backupEmail = document.getElementById('backup-email');
        const sendVerificationBtn = document.getElementById('sendVerificationBtn');
        const verificationStatus = document.getElementById('verificationStatus');
        const verificationMessage = document.getElementById('verificationMessage');
        const securityForm = document.getElementById('securityForm');



        /* =========================================================
           PASSWORD STRENGTH
           ========================================================= */

        function checkPassword(password) {
            return {
                length: password.length >= 8,
                letters: /[A-Z]/.test(password) && /[a-z]/.test(password),
                number: /[0-9]/.test(password),
                special: /[^A-Za-z0-9]/.test(password)
            };
        }

        function getStrength(password) {
            const checks = checkPassword(password);
            let score = 0;
            if (checks.length) score++;
            if (checks.letters) score++;
            if (checks.number) score++;
            if (checks.special) score++;
            return { score, checks };
        }



        /* =========================================================
           REQUIREMENT DISPLAY
           ========================================================= */

        function updateRequirement(element, valid, text) {
            if (!element) return;

            if (valid) {
                element.className = 'flex items-center gap-1.5 text-emerald-700';
                element.innerHTML = `
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                <path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path>
            </svg>
            <span>${text}</span>`;
            } else {
                element.className = 'flex items-center gap-1.5 text-gray-400';
                element.innerHTML = `<span class="text-sm">○</span><span>${text}</span>`;
            }
        }



        /* =========================================================
           UPDATE PASSWORD STRENGTH UI
           ========================================================= */

        function updatePasswordStrength() {
            if (!newPassword) return;

            const result = getStrength(newPassword.value);
            const bars = [
                document.getElementById('strengthBar1'),
                document.getElementById('strengthBar2'),
                document.getElementById('strengthBar3'),
                document.getElementById('strengthBar4')
            ];

            // Reset
            bars.forEach(bar => {
                if (bar) bar.className = 'bg-gray-200 rounded-full transition-all';
            });

            let barClass = 'bg-gray-200';
            if (result.score === 1) barClass = 'bg-red-500';
            else if (result.score === 2) barClass = 'bg-orange-500';
            else if (result.score === 3) barClass = 'bg-yellow-500';
            else if (result.score === 4) barClass = 'bg-emerald-500';

            for (let i = 0; i < result.score; i++) {
                if (bars[i]) bars[i].className = barClass + ' rounded-full transition-all';
            }

            // Text
            if (!newPassword.value) {
                strengthText.textContent = 'Enter password';
                strengthText.className = 'font-bold text-gray-400';
            } else if (result.score === 4) {
                strengthText.textContent = 'Strong (4 of 4)';
                strengthText.className = 'font-bold text-emerald-600';
            } else if (result.score === 3) {
                strengthText.textContent = 'Good (3 of 4)';
                strengthText.className = 'font-bold text-yellow-600';
            } else if (result.score === 2) {
                strengthText.textContent = 'Fair (2 of 4)';
                strengthText.className = 'font-bold text-orange-600';
            } else {
                strengthText.textContent = 'Weak (1 of 4)';
                strengthText.className = 'font-bold text-red-600';
            }

            // Requirements checklist
            updateRequirement(document.getElementById('req-length'), result.checks.length, 'At least 8 characters');
            updateRequirement(document.getElementById('req-letters'), result.checks.letters, 'Uppercase & lowercase letters');
            updateRequirement(document.getElementById('req-number'), result.checks.number, 'At least one number');
            updateRequirement(document.getElementById('req-special'), result.checks.special, 'At least one special symbol');
        }



        /* =========================================================
           PASSWORD MATCH
           ========================================================= */

        function updatePasswordMatch() {
            if (!newPassword || !confirmPassword || !matchStatus) return;

            if (!confirmPassword.value) {
                matchStatus.textContent = 'Enter password';
                matchStatus.className = 'inline-flex items-center gap-1 text-[11px] font-semibold text-gray-400';
                confirmPassword.classList.remove('border-emerald-300', 'border-red-300', 'ring-1', 'ring-emerald-200');
                return;
            }

            if (newPassword.value === confirmPassword.value) {
                matchStatus.innerHTML = `
            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                <path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path>
            </svg>
            Passwords match`;
                matchStatus.className = 'inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700';
                confirmPassword.classList.remove('border-red-300');
                confirmPassword.classList.add('border-emerald-300', 'ring-1', 'ring-emerald-200');
            } else {
                matchStatus.innerHTML = `
            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                <path d="M6 6l12 12M18 6L6 18" stroke-linecap="round"></path>
            </svg>
            Passwords do not match`;
                matchStatus.className = 'inline-flex items-center gap-1 text-[11px] font-semibold text-red-600';
                confirmPassword.classList.remove('border-emerald-300', 'ring-1', 'ring-emerald-200');
                confirmPassword.classList.add('border-red-300');
            }
        }



        /* =========================================================
           LIVE INPUT LISTENERS
           ========================================================= */

        if (newPassword) {
            newPassword.addEventListener('input', updatePasswordStrength);
            newPassword.addEventListener('input', updatePasswordMatch);
        }
        if (confirmPassword) {
            confirmPassword.addEventListener('input', updatePasswordMatch);
        }



        /* =========================================================
           EMAIL VALIDATION & BACKEND SECURITY ACTIONS HELPER
           ========================================================= */

        function isValidEmail(email) {
            return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
        }

        async function postSecurityAction(params) {
            const response = await fetch('Security.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'Accept': 'application/json'
                },
                body: new URLSearchParams(params)
            });
            if (response.redirected && response.url) {
                window.location.href = response.url;
                return null;
            }
            const ct = response.headers.get('content-type') || '';
            if (!ct.includes('application/json')) {
                throw new Error('Your session may have expired. Please refresh and sign in again.');
            }
            const data = await response.json();
            if (!response.ok || data.ok === false) {
                throw new Error(data.error || 'Action failed. Please try again.');
            }
            return data;
        }

        /* =========================================================
           ACCOUNT RECOVERY – DB-BACKED 6-DIGIT VERIFICATION
           ========================================================= */

        let verifiedBackupEmail = <?= json_encode($backupEmailVerified ? strtolower($backupEmailVal) : '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const backupVerifyPanel = document.getElementById('backupVerifyPanel');
        const backupDemoCode = document.getElementById('backupDemoCode');
        const backupCodeInput = document.getElementById('backupCodeInput');
        const confirmBackupCodeBtn = document.getElementById('confirmBackupCodeBtn');

        if (backupEmail) {
            backupEmail.addEventListener('input', function () {
                const cur = backupEmail.value.trim().toLowerCase();
                if (verifiedBackupEmail && cur === verifiedBackupEmail) {
                    verificationStatus.textContent = 'Verified ✓';
                    verificationStatus.className = 'inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200';
                    sendVerificationBtn.textContent = 'Re-verify email';
                } else {
                    verificationStatus.textContent = 'Unverified';
                    verificationStatus.className = 'inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200';
                    sendVerificationBtn.textContent = 'Send verification code';
                }
            });
        }

        if (sendVerificationBtn) {
            sendVerificationBtn.addEventListener('click', async function () {
                if (!backupEmail) return;
                const email = backupEmail.value.trim();
                if (!email || !isValidEmail(email)) {
                    alert('Please enter a valid backup email address.');
                    backupEmail.focus();
                    return;
                }
                sendVerificationBtn.disabled = true;
                sendVerificationBtn.textContent = 'Generating...';
                try {
                    const data = await postSecurityAction({
                        security_action: 'send_backup_code',
                        backup_email: email
                    });
                    if (!data) return;
                    verifiedBackupEmail = '';
                    verificationStatus.textContent = 'Code Sent';
                    verificationStatus.className = 'inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-blue-50 text-blue-700 border border-blue-200';
                    verificationMessage.textContent = 'Enter the 6-digit code shown above to confirm ' + data.email + '.';
                    verificationMessage.className = 'text-[11px] text-blue-700 font-medium';
                    if (backupDemoCode) backupDemoCode.textContent = data.demo_code || '';
                    if (backupVerifyPanel) backupVerifyPanel.classList.remove('hidden');
                    if (backupCodeInput) {
                        backupCodeInput.value = '';
                        backupCodeInput.focus();
                    }
                    sendVerificationBtn.textContent = 'Resend code';
                } catch (err) {
                    alert(err.message);
                    sendVerificationBtn.textContent = 'Send verification code';
                } finally {
                    sendVerificationBtn.disabled = false;
                }
            });
        }

        if (confirmBackupCodeBtn) {
            confirmBackupCodeBtn.addEventListener('click', async function () {
                const email = backupEmail ? backupEmail.value.trim() : '';
                const code = backupCodeInput ? backupCodeInput.value.trim() : '';
                if (!code) {
                    alert('Please enter the 6-digit verification code.');
                    if (backupCodeInput) backupCodeInput.focus();
                    return;
                }
                confirmBackupCodeBtn.disabled = true;
                confirmBackupCodeBtn.textContent = 'Verifying...';
                try {
                    const data = await postSecurityAction({
                        security_action: 'verify_backup_code',
                        backup_email: email,
                        code: code
                    });
                    if (!data) return;
                    verifiedBackupEmail = (data.email || email).toLowerCase();
                    verificationStatus.textContent = 'Verified ✓';
                    verificationStatus.className = 'inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200';
                    verificationMessage.textContent = 'Backup email ' + data.email + ' verified on ' + (data.verified_at || 'just now') + '.';
                    verificationMessage.className = 'text-[11px] text-emerald-700 font-medium';
                    if (backupVerifyPanel) backupVerifyPanel.classList.add('hidden');
                    if (sendVerificationBtn) sendVerificationBtn.textContent = 'Re-verify email';
                } catch (err) {
                    alert(err.message);
                } finally {
                    confirmBackupCodeBtn.disabled = false;
                    confirmBackupCodeBtn.textContent = 'Verify Email ✓';
                }
            });
        }

        /* =========================================================
           TWO-FACTOR AUTHENTICATION (2FA) & BACKUP CODES
           ========================================================= */

        let latestPlainBackupCodes = [];
        const toggle2faManagerBtn = document.getElementById('toggle2faManagerBtn');
        const twoFactorManagerPanel = document.getElementById('twoFactorManagerPanel');
        const twoFactorDisabledView = document.getElementById('twoFactorDisabledView');
        const twoFactorEnabledView = document.getElementById('twoFactorEnabledView');
        const twoFactorStatusBadge = document.getElementById('twoFactorStatusBadge');
        const twoFactorIconWrap = document.getElementById('twoFactorIconWrap');
        const twoFactorStatusSummary = document.getElementById('twoFactorStatusSummary');
        const enable2faBtn = document.getElementById('enable2faBtn');
        const regenerate2faBtn = document.getElementById('regenerate2faBtn');
        const disable2faBtn = document.getElementById('disable2faBtn');
        const disable2faPassword = document.getElementById('disable2faPassword');
        const freshBackupCodesBox = document.getElementById('freshBackupCodesBox');
        const freshBackupCodesGrid = document.getElementById('freshBackupCodesGrid');
        const storedCodesCountBadge = document.getElementById('storedCodesCountBadge');
        const storedBackupCodesHints = document.getElementById('storedBackupCodesHints');
        const copyBackupCodesBtn = document.getElementById('copyBackupCodesBtn');
        const downloadBackupCodesBtn = document.getElementById('downloadBackupCodesBtn');

        function renderFreshBackupCodes(codes) {
            latestPlainBackupCodes = Array.isArray(codes) ? codes : [];
            if (!freshBackupCodesBox || !freshBackupCodesGrid) return;
            freshBackupCodesGrid.innerHTML = '';
            latestPlainBackupCodes.forEach(function (c) {
                const cell = document.createElement('div');
                cell.className = 'px-2.5 py-2 rounded-lg bg-emerald-50 border border-emerald-200 text-center text-emerald-900 select-all';
                cell.textContent = c;
                freshBackupCodesGrid.appendChild(cell);
            });
            freshBackupCodesBox.classList.toggle('hidden', latestPlainBackupCodes.length === 0);
            if (storedBackupCodesHints && latestPlainBackupCodes.length > 0) {
                storedBackupCodesHints.innerHTML = '';
                latestPlainBackupCodes.forEach(function (c) {
                    const parts = c.split('-');
                    const hint = 'ADPT-••••-' + (parts[2] || '••••');
                    const el = document.createElement('div');
                    el.className = 'px-2.5 py-1.5 rounded-lg border bg-surface border-warmBorder text-gray-700';
                    el.textContent = hint;
                    storedBackupCodesHints.appendChild(el);
                });
            }
            if (storedCodesCountBadge) {
                storedCodesCountBadge.textContent = latestPlainBackupCodes.length + ' / ' + latestPlainBackupCodes.length + ' available';
            }
        }

        function set2faUiEnabled(enabled, enabledAt, remainingCount) {
            if (twoFactorDisabledView) twoFactorDisabledView.classList.toggle('hidden', enabled);
            if (twoFactorEnabledView) twoFactorEnabledView.classList.toggle('hidden', !enabled);
            if (twoFactorStatusBadge) {
                twoFactorStatusBadge.textContent = enabled ? 'Active' : 'Not Enabled';
                twoFactorStatusBadge.className = enabled
                    ? 'inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800'
                    : 'inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-gray-200 text-gray-700';
            }
            if (twoFactorIconWrap) {
                twoFactorIconWrap.className = enabled
                    ? 'p-2.5 rounded-xl flex-shrink-0 mt-0.5 bg-emerald-100 text-emerald-700'
                    : 'p-2.5 rounded-xl flex-shrink-0 mt-0.5 bg-gray-200 text-gray-600';
            }
            if (twoFactorStatusSummary) {
                twoFactorStatusSummary.textContent = enabled
                    ? ('6-digit login verification active' + (enabledAt ? ' since ' + enabledAt : '') + ' • ' + remainingCount + ' of 8 backup codes remaining.')
                    : 'Add an extra 6-digit verification code step + 8 single-use backup codes whenever you log in.';
            }
        }

        if (toggle2faManagerBtn && twoFactorManagerPanel) {
            toggle2faManagerBtn.addEventListener('click', function () {
                twoFactorManagerPanel.classList.toggle('hidden');
            });
        }

        if (enable2faBtn) {
            enable2faBtn.addEventListener('click', async function () {
                enable2faBtn.disabled = true;
                try {
                    const data = await postSecurityAction({ security_action: 'enable_2fa', method: 'code' });
                    if (!data) return;
                    set2faUiEnabled(true, data.enabled_at || '', data.remaining_codes || 8);
                    renderFreshBackupCodes(data.plain_codes || []);
                } catch (err) {
                    alert(err.message);
                } finally {
                    enable2faBtn.disabled = false;
                }
            });
        }

        if (regenerate2faBtn) {
            regenerate2faBtn.addEventListener('click', async function () {
                if (!confirm('Generate 8 new backup codes? Your previous unused backup codes will stop working.')) return;
                regenerate2faBtn.disabled = true;
                try {
                    const data = await postSecurityAction({ security_action: 'regenerate_2fa_codes' });
                    if (!data) return;
                    renderFreshBackupCodes(data.plain_codes || []);
                    set2faUiEnabled(true, '', data.remaining_codes || 8);
                } catch (err) {
                    alert(err.message);
                } finally {
                    regenerate2faBtn.disabled = false;
                }
            });
        }

        if (disable2faBtn) {
            disable2faBtn.addEventListener('click', async function () {
                const pw = disable2faPassword ? disable2faPassword.value : '';
                if (!pw) {
                    alert('Enter your current password to disable 2FA.');
                    if (disable2faPassword) disable2faPassword.focus();
                    return;
                }
                disable2faBtn.disabled = true;
                try {
                    const data = await postSecurityAction({ security_action: 'disable_2fa', current_password: pw });
                    if (!data) return;
                    if (disable2faPassword) disable2faPassword.value = '';
                    renderFreshBackupCodes([]);
                    set2faUiEnabled(false, '', 0);
                } catch (err) {
                    alert(err.message);
                } finally {
                    disable2faBtn.disabled = false;
                }
            });
        }

        if (copyBackupCodesBtn) {
            copyBackupCodesBtn.addEventListener('click', async function () {
                if (!latestPlainBackupCodes.length) return;
                const text = latestPlainBackupCodes.join('\n');
                try {
                    await navigator.clipboard.writeText(text);
                    copyBackupCodesBtn.textContent = 'Copied ✓';
                    setTimeout(function () { copyBackupCodesBtn.textContent = 'Copy All'; }, 1800);
                } catch (e) {
                    prompt('Copy your Adoptly 2FA backup codes:', text);
                }
            });
        }

        if (downloadBackupCodesBtn) {
            downloadBackupCodesBtn.addEventListener('click', function () {
                if (!latestPlainBackupCodes.length) return;
                const content = 'Adoptly Two-Factor Authentication Backup Codes\nAccount: '
                    + <?= json_encode($loggedEmail, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
                    + '\nGenerated: ' + new Date().toLocaleString()
                    + '\nEach code can be used once:\n\n'
                    + latestPlainBackupCodes.join('\n') + '\n';
                const blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = 'adoptly-2fa-backup-codes.txt';
                document.body.appendChild(a);
                a.click();
                a.remove();
                URL.revokeObjectURL(url);
            });
        }

        /* =========================================================
           DELETE MY ACCOUNT MODAL
           ========================================================= */

        const deleteAccountModal = document.getElementById('deleteAccountModal');
        const openDeleteAccountModalBtn = document.getElementById('openDeleteAccountModalBtn');
        const closeDeleteModalBtn = document.getElementById('closeDeleteModalBtn');
        const cancelDeleteModalBtn = document.getElementById('cancelDeleteModalBtn');
        const confirmDeleteAccountBtn = document.getElementById('confirmDeleteAccountBtn');
        const deleteAccountPassword = document.getElementById('deleteAccountPassword');
        const deleteAccountConfirmText = document.getElementById('deleteAccountConfirmText');
        const deleteAccountError = document.getElementById('deleteAccountError');

        function setDeleteModalOpen(open) {
            if (!deleteAccountModal) return;
            deleteAccountModal.classList.toggle('hidden', !open);
            if (deleteAccountError) {
                deleteAccountError.classList.add('hidden');
                deleteAccountError.textContent = '';
            }
            if (open) {
                if (deleteAccountPassword) deleteAccountPassword.value = '';
                if (deleteAccountConfirmText) deleteAccountConfirmText.value = '';
                if (deleteAccountPassword) deleteAccountPassword.focus();
            }
        }

        if (openDeleteAccountModalBtn) openDeleteAccountModalBtn.addEventListener('click', function () { setDeleteModalOpen(true); });
        if (closeDeleteModalBtn) closeDeleteModalBtn.addEventListener('click', function () { setDeleteModalOpen(false); });
        if (cancelDeleteModalBtn) cancelDeleteModalBtn.addEventListener('click', function () { setDeleteModalOpen(false); });

        if (confirmDeleteAccountBtn) {
            confirmDeleteAccountBtn.addEventListener('click', async function () {
                const pw = deleteAccountPassword ? deleteAccountPassword.value : '';
                const txt = deleteAccountConfirmText ? deleteAccountConfirmText.value.trim().toUpperCase() : '';
                if (deleteAccountError) deleteAccountError.classList.add('hidden');
                if (!pw) {
                    if (deleteAccountError) { deleteAccountError.textContent = 'Please enter your current password.'; deleteAccountError.classList.remove('hidden'); }
                    return;
                }
                if (txt !== 'DELETE') {
                    if (deleteAccountError) { deleteAccountError.textContent = 'Please type DELETE in capital letters to confirm.'; deleteAccountError.classList.remove('hidden'); }
                    return;
                }
                confirmDeleteAccountBtn.disabled = true;
                confirmDeleteAccountBtn.textContent = 'Deleting...';
                try {
                    const data = await postSecurityAction({
                        security_action: 'delete_account',
                        current_password: pw,
                        confirm_text: txt
                    });
                    if (data && data.redirect) {
                        window.location.href = data.redirect;
                    }
                } catch (err) {
                    if (deleteAccountError) {
                        deleteAccountError.textContent = err.message;
                        deleteAccountError.classList.remove('hidden');
                    }
                } finally {
                    confirmDeleteAccountBtn.disabled = false;
                    confirmDeleteAccountBtn.textContent = 'Permanently Delete Account';
                }
            });
        }



        /* =========================================================
           FORM SUBMIT – UPDATE SECURITY SETTINGS
           ========================================================= */

        if (securityForm) {
            securityForm.addEventListener('submit', async function (event) {
                event.preventDefault();

                const current = currentPassword.value;
                const newPass = newPassword.value;
                const confirmPass = confirmPassword.value;
                const recoveryEmail = backupEmail.value.trim();
                const passwordChangeRequested = Boolean(current || newPass || confirmPass);

                if (passwordChangeRequested) {
                    if (!current || !newPass || !confirmPass) {
                        alert('To change your password, enter your current password, a new password, and confirm the new password.');
                        (!current ? currentPassword : !newPass ? newPassword : confirmPassword).focus();
                        return;
                    }

                    const strength = getStrength(newPass);
                    if (strength.score !== 4) {
                        alert('Please complete all password requirements.');
                        newPassword.focus();
                        return;
                    }

                    if (newPass !== confirmPass) {
                        alert('New password and confirmation password do not match.');
                        confirmPassword.focus();
                        return;
                    }

                    if (current === newPass) {
                        alert('Your new password must be different from your current password.');
                        return;
                    }
                }

                if (recoveryEmail && !isValidEmail(recoveryEmail)) {
                    alert('Enter a valid backup email address to continue.');
                    backupEmail.focus();
                    return;
                }

                try {
                    const response = await fetch('Security.php', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                            'Accept': 'application/json'
                        },
                        body: new URLSearchParams({
                            security_complete: '1',
                            backup_email: recoveryEmail,
                            current_password: current,
                            new_password: newPass,
                            confirm_password: confirmPass
                        })
                    });
                    if (response.redirected && response.url) {
                        window.location.href = response.url;
                        return;
                    }
                    const contentType = response.headers.get('content-type') || '';
                    if (!contentType.includes('application/json')) {
                        if (response.status === 401 || response.status === 403) {
                            window.location.href = 'php/log_in.php?msg=login_required';
                            return;
                        }
                        throw new Error('Your session may have expired. Please refresh and sign in again.');
                    }
                    const result = await response.json();
                    if (!response.ok) throw new Error(result.error || 'Could not save security settings.');
                } catch (error) {
                    alert(error.message || 'Could not save security settings. Please try again.');
                    return;
                }

                // Clear password fields
                currentPassword.value = '';
                newPassword.value = '';
                confirmPassword.value = '';
                updatePasswordStrength();
                updatePasswordMatch();
                window.location.href = 'php/requirements.php';
            });
        }



        /* =========================================================
           INITIAL DISPLAY
           ========================================================= */

        updatePasswordStrength();
        updatePasswordMatch();

    </script>

</body>

</html>