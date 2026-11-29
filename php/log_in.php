<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once dirname(__DIR__) . '/database/db.php';
require_once dirname(__DIR__) . '/adoption_flow.php';

$popupType = '';
$popupTitle = '';
$popupMessage = '';
$showTwoFactorModal = false;
$twoFactorError = '';
$passwordResetModalState = null;
$prefillLoginEmail = '';

// Capture target pet if redirected from adoption attempt
if (!empty($_GET['pet'])) {
    $petParam = trim((string)$_GET['pet']);
    $_SESSION['target_pet'] = $petParam;
    $_SESSION['after_login_redirect'] = 'Adoption_process_form.php?pet=' . rawurlencode($petParam);
}

// Auto-restore remembered adopter session on normal GET (not after explicit logout/deletion)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_SESSION['loggedInUser']) && ($_GET['logged_out'] ?? '') !== '1' && ($_GET['account_deleted'] ?? '') !== '1') {
    db_try_auto_login_remembered_user();
}

// Display notice if redirected because adoption requires authentication or account was suspended
if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_SESSION['loggedInUser'])) {
    if (($_GET['msg'] ?? '') === 'account_suspended') {
        $popupType = 'error';
        $popupTitle = 'Account Suspended';
        $popupMessage = !empty($_SESSION['login_required_notice'])
            ? (string)$_SESSION['login_required_notice']
            : 'Your Adoptly account is currently suspended or blacklisted. Please contact shelter administration.';
        unset($_SESSION['login_required_notice']);
    } elseif (($_GET['msg'] ?? '') === 'login_required' || !empty($_SESSION['login_required_notice'])) {
        $popupType = 'info';
        $popupTitle = 'Sign In or Log In Required';
        $popupMessage = !empty($_SESSION['login_required_notice'])
            ? (string)$_SESSION['login_required_notice']
            : 'You must log in or sign in to your Adoptly account first before adopting a pet.';
        unset($_SESSION['login_required_notice']);
    } elseif (($_GET['account_deleted'] ?? '') === '1') {
        $popupType = 'success';
        $popupTitle = 'Account Deleted';
        $popupMessage = 'Your Adoptly account and associated non-finalized records have been permanently deleted.';
    } elseif (($_GET['logged_out'] ?? '') === '1') {
        $popupType = 'info';
        $popupTitle = 'Logged Out';
        $popupMessage = 'You have been logged out.';
    }
}

// Helper to validate safe internal redirect paths only
$safeRedirect = static function (string $target): string {
    $target = ltrim(trim($target), '/');
    if ($target === '' || str_contains($target, '://') || str_starts_with($target, '//') || str_contains($target, '..')) {
        return '../Welcome_page.php';
    }
    return '../' . $target;
};

// Helper to complete adopter login once credentials (and optional 2FA) pass
$completeAdopterLogin = static function (string $email, string $storedHash, int $passwordStrength, bool $rememberMe) use ($safeRedirect): void {
    db_restore_user_session($email);
    $_SESSION['account_password_hash'] = $storedHash;
    $_SESSION['account_password_strength'] = $passwordStrength;
    $_SESSION['profile_complete'] = (adoption_flow_percent('profile') === 100);

    if ($rememberMe) {
        db_set_remember_user_cookie($email, 30);
    } else {
        db_clear_remember_user_cookie($email);
    }

    if (!empty($_SESSION['after_login_redirect'])) {
        $dest = $safeRedirect((string)$_SESSION['after_login_redirect']);
        unset($_SESSION['after_login_redirect']);
        header('Location: ' . $dest);
        exit;
    }

    $flow = get_adoption_milestone_state();
    if ($flow['is_submitted']) {
        if ($flow['stage'] >= 3) {
            $dest = ($flow['decision'] === 'rejected') ? '../Dashboard_Rejected.php' : '../Dashboard_successfulApplication.php';
        } elseif ($flow['stage'] === 2) {
            $dest = '../Dashboard_MeetAndGreet.php';
        } else {
            $dest = '../Dashboard_applicationReview.php';
        }
    } else {
        $dest = '../Resume_profile.php';
    }

    header('Location: ' . $dest);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = trim((string)($_POST['action'] ?? ''));

    if ($postAction === 'cancel_2fa') {
        unset($_SESSION['pending_2fa']);
        header('Location: log_in.php');
        exit;
    }

    if ($postAction === 'request_password_reset') {
        $resetEmail = strtolower(trim((string)($_POST['reset_email'] ?? '')));
        $resetReason = trim((string)($_POST['reset_reason'] ?? ''));
        $res = db_create_password_reset_request($resetEmail, $resetReason);
        $passwordResetModalState = [
            'tab' => !empty($res['ok']) ? 'verify' : 'request',
            'email' => $resetEmail,
            'ok' => !empty($res['ok']),
            'message' => (string)($res['message'] ?? ''),
        ];
    } elseif ($postAction === 'complete_password_reset') {
        $resetEmail = strtolower(trim((string)($_POST['reset_email'] ?? '')));
        $resetCode = trim((string)($_POST['reset_code'] ?? ''));
        $newPass = (string)($_POST['new_password'] ?? '');
        $confirmPass = (string)($_POST['confirm_password'] ?? '');

        if ($newPass !== $confirmPass) {
            $passwordResetModalState = [
                'tab' => 'verify',
                'email' => $resetEmail,
                'ok' => false,
                'message' => 'New password and confirmation do not match. Please re-enter them.',
            ];
        } else {
            $res = db_complete_password_reset_with_code($resetEmail, $resetCode, $newPass);
            if (!empty($res['ok'])) {
                $popupType = 'success';
                $popupTitle = 'Password Reset Complete';
                $popupMessage = (string)$res['message'];
                $prefillLoginEmail = $resetEmail;
            } else {
                $passwordResetModalState = [
                    'tab' => 'verify',
                    'email' => $resetEmail,
                    'ok' => false,
                    'message' => (string)($res['message'] ?? 'Unable to reset password.'),
                ];
            }
        }
    } elseif ($postAction === 'verify_2fa') {
        $pending = is_array($_SESSION['pending_2fa'] ?? null) ? $_SESSION['pending_2fa'] : null;
        $submittedCode = trim((string)($_POST['two_factor_code'] ?? ''));
        if (!$pending || empty($pending['email']) || time() > (int)($pending['expires'] ?? 0)) {
            unset($_SESSION['pending_2fa']);
            $popupType = 'error';
            $popupTitle = 'Verification Expired';
            $popupMessage = 'Your 2FA verification code expired. Please log in again.';
        } else {
            $expectedCode = (string)($pending['code'] ?? '');
            $digitsOnly = preg_replace('/\D+/', '', $submittedCode) ?? '';
            $matchedOtp = ($expectedCode !== '' && $digitsOnly !== '' && hash_equals($expectedCode, $digitsOnly));
            $matchedBackup = !$matchedOtp && db_consume_user_2fa_backup_code((string)$pending['email'], $submittedCode);

            if ($matchedOtp || $matchedBackup) {
                $email2fa = (string)$pending['email'];
                $hash2fa = (string)($pending['password_hash'] ?? '');
                $strength2fa = (int)($pending['password_strength'] ?? 80);
                $remember2fa = !empty($pending['remember_me']);
                unset($_SESSION['pending_2fa']);
                $completeAdopterLogin($email2fa, $hash2fa, $strength2fa, $remember2fa);
            } else {
                $showTwoFactorModal = true;
                $twoFactorError = 'Invalid 6-digit code or backup code. Please try again.';
            }
        }
    } else {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $rememberMe = !empty($_POST['remember_me']);

        if ($email === '') {
            $popupType = 'error';
            $popupTitle = 'Log In Error';
            $popupMessage = 'Please enter your email address.';
        } elseif ($password === '') {
            $popupType = 'error';
            $popupTitle = 'Log In Error';
            $popupMessage = 'Please enter your password.';
        } else {
            $user = db_get_user($email);
            if (!$user) {
                $popupType = 'error';
                $popupTitle = 'Account Not Found';
                $popupMessage = 'Please sign up for Adoptly first, then log in with the same account.';
            } else {
                // Strictly verify password against stored database hash
                $storedHash = (string)($user['password_hash'] ?? '');
                $passwordOk = ($storedHash !== '') && password_verify($password, $storedHash);

                if ($storedHash === '') {
                    $popupType = 'error';
                    $popupTitle = 'Password Setup Required';
                    $popupMessage = 'This account does not have a password set yet. Please create a password via Sign Up or reset it in Security settings.';
                } elseif (!$passwordOk) {
                    $popupType = 'error';
                    $popupTitle = 'Incorrect Password';
                    $popupMessage = 'The password you entered is incorrect. Please try again.';
                } else {
                    $susp = db_is_user_suspended($email);
                    if (!empty($susp['blocked'])) {
                        db_clear_remember_user_cookie($email);
                        db_clear_user_session_keys();
                        $popupType = 'error';
                        $popupTitle = ($susp['status'] === 'Banned') ? 'Account Blacklisted' : 'Account Suspended';
                        $popupMessage = (string)$susp['message'];
                    } else {
                        $pwStrength = adoption_flow_password_strength($password);
                        $twoFactor = db_get_user_2fa_settings($email);
                        if (!empty($twoFactor['enabled'])) {
                            $_SESSION['pending_2fa'] = [
                                'email' => $email,
                                'password_hash' => $storedHash,
                                'password_strength' => $pwStrength,
                                'remember_me' => $rememberMe,
                                'code' => sprintf('%06d', random_int(0, 999999)),
                                'expires' => time() + 300,
                            ];
                            $showTwoFactorModal = true;
                        } else {
                            $completeAdopterLogin($email, $storedHash, $pwStrength, $rememberMe);
                        }
                    }
                }
            }
        }
    }
} elseif (!empty($_SESSION['loggedInUser']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    db_enforce_active_user_session('log_in.php');
    // If user was heading to adopt a pet, resume immediately
    if (!empty($_SESSION['after_login_redirect'])) {
        $dest = $safeRedirect((string)$_SESSION['after_login_redirect']);
        unset($_SESSION['after_login_redirect']);
        header('Location: ' . $dest);
        exit;
    }

    // Already logged in, check their progress
    $flow = get_adoption_milestone_state();
    if ($flow['is_submitted']) {
        if ($flow['stage'] >= 3) {
            $dest = ($flow['decision'] === 'rejected') ? '../Dashboard_Rejected.php' : '../Dashboard_successfulApplication.php';
        } elseif ($flow['stage'] === 2) {
            $dest = '../Dashboard_MeetAndGreet.php';
        } else {
            $dest = '../Dashboard_applicationReview.php';
        }
    } else {
        $dest = '../Resume_profile.php';
    }
    header('Location: ' . $dest);
    exit;
}

include __DIR__ . '/../Html/log_in.html';
?>

<?php if ($showTwoFactorModal && !empty($_SESSION['pending_2fa'])): ?>
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      openTwoFactorPrompt(
        <?= json_encode((string)($_SESSION['pending_2fa']['email'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        <?= json_encode((string)($_SESSION['pending_2fa']['code'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        <?= json_encode($twoFactorError, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
      );
    });
  </script>
<?php elseif (is_array($passwordResetModalState)): ?>
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      openPasswordResetModal(<?= json_encode($passwordResetModalState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    });
  </script>
<?php elseif (!empty($popupType)): ?>
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      <?php if ($prefillLoginEmail !== ''): ?>
      var emField = document.getElementById('email');
      if (emField) { emField.value = <?= json_encode($prefillLoginEmail, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>; handleEmailInput(); }
      <?php endif; ?>
      showPopup(
        <?= json_encode($popupType, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        <?= json_encode($popupTitle, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        <?= json_encode($popupMessage, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
      );
    });
  </script>
<?php endif; ?>
