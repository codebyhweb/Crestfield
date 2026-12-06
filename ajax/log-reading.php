<?php 
require_once '../core/functions.php';
require_once '../core/Database.php';

// Mock Log Reading AJAX
if(isset($_GET['id'])) {
    $db = new Database();
    $id = $_GET['id'];
    $userId = $_SESSION['student_id'] ?? $_SESSION['admin_id'] ?? 1; // Default for demo
    $userType = $_GET['type'] ?? 'Student';
    
    $db->query("INSERT INTO announcement_engagement (announcement_id, user_id, user_type) 
                VALUES (:aid, :uid, :ut)
                ON DUPLICATE KEY UPDATE viewed_at = NOW()");
    $db->bind(':aid', $id);
    $db->bind(':uid', $userId);
    $db->bind(':ut', $userType);
    $db->execute();
}
?>
