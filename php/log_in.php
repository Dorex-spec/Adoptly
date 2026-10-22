<?php
session_start();
require_once dirname(__DIR__) . '/database/db.php';
require_once dirname(__DIR__) . '/adoption_flow.php';

$popupType = '';
$popupTitle = '';
$popupMessage = '';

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
