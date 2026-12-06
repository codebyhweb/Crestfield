<?php
require_once __DIR__ . '/../core/functions.php';

if (isset($_SESSION['admin_id'])) {
    redirect('/manage/dashboard');
} else {
    redirect('/manage/login');
}
?>
