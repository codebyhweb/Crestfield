<?php
require_once __DIR__ . '/../core/functions.php';

if (isset($_SESSION['admin_id'])) {
    logActivity('admin', $_SESSION['admin_id'], 'Logged out');
    
    // Unset all session variables
    $_SESSION = array();

    // Destroy the session
    session_destroy();
}

// Redirect to login page
header("Location: /manage/login");
exit();
?>
