<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once dirname(__DIR__) . '/database/db.php';
db_clear_remember_user_cookie((string)($_SESSION['loggedInUser'] ?? ''));
db_clear_user_session_keys();

header('Location: ../php/log_in.php?logged_out=1');
exit;
