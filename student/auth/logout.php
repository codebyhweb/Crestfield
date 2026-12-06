<?php
require_once __DIR__ . '/../../core/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (isset($_SESSION['student_id'])) {
    logActivity('Student', $_SESSION['student_id'], 'Logged out');
}

$_SESSION = [];
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}
session_start();
setFlashAndReload('You have been signed out.', 'success', '/student/auth/login');

