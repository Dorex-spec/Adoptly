<?php
session_start();
require_once dirname(__DIR__) . '/adoption_flow.php';
require_once dirname(__DIR__) . '/database/db.php';

$popupType = '';
$popupTitle = '';
$popupMessage = '';

if (!empty($_SESSION['loggedInUser'])) {
    $popupType = 'error';
    $popupTitle = 'Already Signed In';
    $popupMessage = 'The user has already been signed in.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $fullName = isset($_POST['full_name']) ? trim($_POST['full_name']) : '';
    $password = (string)($_POST['password'] ?? '');

    if (empty($email) || !str_ends_with(strtolower($email), '@gmail.com')) {
        $popupType = 'error';
        $popupTitle = 'Sign In Error';
        $popupMessage = 'Invalid account. You must use an @gmail.com address.';
    } elseif (empty($password)) {
        $popupType = 'error';
        $popupTitle = 'Sign In Error';
        $popupMessage = 'Please enter a password for your account.';
    } elseif (isset($_POST['full_name']) && $fullName === '') {
        $popupType = 'error';
        $popupTitle = 'Sign In Error';
        $popupMessage = 'Please enter your full name.';
    } else {
        $normalizedEmail = strtolower($email);
        $_SESSION['loggedInUser'] = $normalizedEmail;
        $_SESSION['full_name'] = $fullName;

        // Save account with email, full name, and password hash into SQL database
        db_save_user($normalizedEmail, $fullName ?: $normalizedEmail, $password);

        // Restore any existing application or profile data for this user
        db_restore_user_session($normalizedEmail);

        if ($password !== '') {
            $_SESSION['account_password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            $_SESSION['account_password_strength'] = adoption_flow_password_strength($password);
        }

        header('Location: ../Welcome_page.php');
        exit;
    }
}

// Load View
include __DIR__ . '/../Html/sign_in.html';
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
