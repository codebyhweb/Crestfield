<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }
if(!isset($_SESSION['parent_id'])) { header("Location: ../auth/login"); exit(); }

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $db = new Database();
    $pid = $_SESSION['parent_id'];
    $rid = $_POST['receiver_id'];
    $msg = $_POST['message'];

    if($rid == 'admin') {
        // Find an admin staff id or handle differently
        $db->query("SELECT s.id FROM staff s 
                    LEFT JOIN staff_employment se ON s.id = se.staff_id 
                    WHERE se.role = 'Admin' LIMIT 1");
        $admin = $db->single();
        $rid = $admin->id ?? 1;
    }

    $db->query("INSERT INTO messages (uuid, sender_id, sender_type, receiver_id, receiver_type, message) 
                VALUES (:uuid, :sid, 'Parent', :rid, 'Staff', :msg)");
    $db->bind(':uuid', app_uuid());
    $db->bind(':sid', $pid);
    $db->bind(':rid', $rid);
    $db->bind(':msg', $msg);
    
    if($db->execute()) {
        setFlashAndReload('Message sent successfully.', 'success', 'messages');
    } else {
        setFlashAndReload('Failed to send message. Please try again.', 'error', 'messages');
    }
} else {
    header("Location: messages");
}
exit();
?>
