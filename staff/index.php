<?php
require_once '../core/functions.php';

if (isset($_SESSION['staff_id'])) {
 header("Location: /staff/dashboard");
} else {
 header("Location: /staff/auth/login");
}
exit();
