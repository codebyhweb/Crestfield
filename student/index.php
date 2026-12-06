<?php
require_once '../core/functions.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (isset($_SESSION['student_id'])) {
    header("Location: /student/dashboard");
} else {
    header("Location: /student/auth/login");
}
exit();
