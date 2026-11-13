<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once dirname(__DIR__) . '/database/db.php';
require_once dirname(__DIR__) . '/adoption_flow.php';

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

// Display notice if redirected because adoption requires authentication
if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_SESSION['loggedInUser'])) {
    if (($_GET['msg'] ?? '') === 'login_required' || !empty($_SESSION['login_required_notice'])) {
        $popupType = 'info';
        $popupTitle = 'Sign In or Log In Required';
        $popupMessage = !empty($_SESSION['login_required_notice'])
            ? (string)$_SESSION['login_required_notice']
            : 'You must log in or sign in to your Adoptly account first before adopting a pet.';
        unset($_SESSION['login_required_notice']);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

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
            $popupMessage = 'Please sign in to Adoptly first, then log in with the same account.';
        } else {
            // Verify password against database
            $storedHash = (string)($user['password_hash'] ?? '');
            $passwordOk = false;

            if ($storedHash !== '') {
                $passwordOk = password_verify($password, $storedHash);
            } else {
                // If legacy account without password hash, initialize hash
                $passwordOk = true;
                $newHash = password_hash($password, PASSWORD_DEFAULT);
                $pdo = db_get_connection();
                $pdo->prepare("UPDATE users SET password_hash = :hash WHERE email = :email")->execute([
                    ':hash' => $newHash,
                    ':email' => $email,
                ]);
                $storedHash = $newHash;
            }

            if (!$passwordOk) {
                $popupType = 'error';
                $popupTitle = 'Incorrect Password';
                $popupMessage = 'The password you entered is incorrect. Please try again.';
            } else {
                // Restore entire user account, profile, and adoption progress from SQL database
                db_restore_user_session($email);

                $_SESSION['account_password_hash'] = $storedHash;
                $_SESSION['account_password_strength'] = adoption_flow_password_strength($password);

                // If user was heading to adopt a pet or specific page, resume immediately
                if (!empty($_SESSION['after_login_redirect'])) {
                    $dest = '../' . ltrim((string)$_SESSION['after_login_redirect'], '/');
                    unset($_SESSION['after_login_redirect']);
                    header('Location: ' . $dest);
                    exit;
                }

                // Determine redirect based on their saved milestone progress
                $flow = get_adoption_milestone_state();
                if ($flow['is_submitted']) {
                    if ($flow['stage'] >= 3) {
                        $dest = ($flow['decision'] === 'rejected') ? '../Dashboard_Rejected.php' : '../Dashboard_successfulApplication.php';
                    } elseif ($flow['stage'] === 2) {
                        $dest = '../Dashboard_Meet&Greet.php';
                    } else {
                        $dest = '../Dashboard_applicationReview.php';
                    }
                } else {
                    $dest = '../Resume_profile.php';
                }

                header('Location: ' . $dest);
                exit;
            }
        }
    }
} elseif (!empty($_SESSION['loggedInUser']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    // If user was heading to adopt a pet, resume immediately
    if (!empty($_SESSION['after_login_redirect'])) {
        $dest = '../' . ltrim((string)$_SESSION['after_login_redirect'], '/');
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
            $dest = '../Dashboard_Meet&Greet.php';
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

<?php if (!empty($popupType)): ?>
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      showPopup(
        <?= json_encode($popupType) ?>,
        <?= json_encode($popupTitle) ?>,
        <?= json_encode($popupMessage) ?>
      );
    });
  </script>
<?php endif; ?>
