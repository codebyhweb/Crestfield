<?php
require_once '../core/functions.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (isset($_SESSION['parent_id'])) {
    header("Location: /parent/dashboard");
} else {
    header("Location: /parent/auth/login");
}
exit();
