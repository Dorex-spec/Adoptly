<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once dirname(__DIR__) . '/adoption_flow.php';
require_once dirname(__DIR__) . '/database/db.php';

$popupType = '';
$popupTitle = '';
$popupMessage = '';

// Capture target pet if redirected from adoption attempt
if (!empty($_GET['pet'])) {
    $petParam = trim((string)$_GET['pet']);
    $_SESSION['target_pet'] = $petParam;
    if (empty($_SESSION['after_login_redirect'])) {
        $_SESSION['after_login_redirect'] = 'Adoption_process_form.php?pet=' . rawurlencode($petParam);
    }
}

// Display notice if redirected because adoption requires an account
if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_SESSION['loggedInUser'])) {
    if (($_GET['msg'] ?? '') === 'login_required' || !empty($_SESSION['login_required_notice'])) {
        $popupType = 'info';
        $popupTitle = 'Account Required to Adopt';
        $popupMessage = !empty($_SESSION['login_required_notice'])
            ? (string)$_SESSION['login_required_notice']
            : 'Please sign in or register your account before beginning the adoption process.';
        unset($_SESSION['login_required_notice']);
    }
}

if (!empty($_SESSION['loggedInUser'])) {
    $popupType = 'error';
    $popupTitle = 'Already Signed In';
    $popupMessage = 'You are already signed in to an Adoptly account.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $fullName = isset($_POST['full_name']) ? trim($_POST['full_name']) : '';
    $password = (string)($_POST['password'] ?? '');

    if ($fullName === '') {
        $popupType = 'error';
        $popupTitle = 'Sign Up Error';
        $popupMessage = 'Please enter your full name.';
    } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $popupType = 'error';
        $popupTitle = 'Sign Up Error';
        $popupMessage = 'Please enter a valid email address.';
    } elseif ($password === '' || strlen($password) < 6) {
        $popupType = 'error';
        $popupTitle = 'Sign Up Error';
        $popupMessage = 'Please enter a password of at least 6 characters.';
    } else {
        $normalizedEmail = strtolower($email);
        $existingUser = db_get_user($normalizedEmail);
        $susp = db_is_user_suspended($normalizedEmail);
        if (!empty($susp['blocked'])) {
            $popupType = 'error';
            $popupTitle = ($susp['status'] === 'Banned') ? 'Account Blacklisted' : 'Account Suspended';
            $popupMessage = (string)$susp['message'];
        } elseif ($existingUser) {
            $popupType = 'error';
            $popupTitle = 'Account Already Exists';
            $popupMessage = 'An account with this email already exists. Please log in instead.';
        } else {
            if ($fullName === '') {
                $fullName = ucwords(str_replace(['.', '_', '-'], ' ', explode('@', $normalizedEmail)[0]));
            }
            $_SESSION['loggedInUser'] = $normalizedEmail;
            $_SESSION['full_name'] = $fullName;
            $_SESSION['profile_complete'] = false;

            // Save account with email, full name, and password hash into SQL database
            db_save_user($normalizedEmail, $fullName, $password);

            // Restore any existing application or profile data for this user
            db_restore_user_session($normalizedEmail);

            $_SESSION['account_password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            $_SESSION['account_password_strength'] = adoption_flow_password_strength($password);

            if (!empty($_POST['remember_me'])) {
                db_set_remember_user_cookie($normalizedEmail, 30);
            } else {
                db_clear_remember_user_cookie($normalizedEmail);
            }

            if (!empty($_SESSION['after_login_redirect'])) {
                $target = ltrim(trim((string)$_SESSION['after_login_redirect']), '/');
                $dest = ($target !== '' && !str_contains($target, '://') && !str_starts_with($target, '//') && !str_contains($target, '..'))
                    ? '../' . $target
                    : '../Welcome_page.php';
                unset($_SESSION['after_login_redirect']);
                header('Location: ' . $dest);
                exit;
            }

            header('Location: ../Welcome_page.php');
            exit;
        }
    }
}

// Load View
include __DIR__ . '/../Html/sign_in.html';
?>

<?php if (!empty($popupType)): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            showPopup(
                <?= json_encode($popupType, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                <?= json_encode($popupTitle, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                <?= json_encode($popupMessage, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
            );
        });
    </script>
<?php endif; ?>
