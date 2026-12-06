<?php
require_once __DIR__ . '/../../core/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (isset($_SESSION['staff_id'])) {
    logActivity('Staff', $_SESSION['staff_id'], 'Logged out');
}

$_SESSION = [];
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}
session_start();
setFlashAndReload('You have been signed out.', 'success', '/staff/auth/login');

