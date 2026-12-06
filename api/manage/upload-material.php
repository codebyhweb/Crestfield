<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method.']);
    exit;
}

// confirmAdminLogin() but for API
if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized access.']);
    exit;
}

$db = new Database();

$uuid = $_POST['material_uuid'] ?? null;
$title = $_POST['title'];
$subjectId = $_POST['subject_id'];
$classId = $_POST['class_id'];
$type = $_POST['material_type'];
$instructions = $_POST['instructions'];
$dueDate = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
$maxScore = $_POST['max_score'] ?? 10;

// Handle File Upload
$filename = $_POST['existing_file'] ?? null;
if (isset($_FILES['content_file']) && $_FILES['content_file']['error'] == 0) {
    $ext = pathinfo($_FILES['content_file']['name'], PATHINFO_EXTENSION);
    $filename = "MAT_" . uniqid() . "." . $ext;
    if (!is_dir("../../uploads/materials/")) {
        mkdir("../../uploads/materials/", 0777, true);
    }
    move_uploaded_file($_FILES['content_file']['tmp_name'], "../../uploads/materials/" . $filename);
}

if ($uuid) {
    // Update
    $db->query("UPDATE academic_materials SET title = :title, subject_id = :sid, class_id = :cid, material_type = :type, 
                instructions = :inst, file_path = :file, due_date = :due, max_score = :max WHERE uuid = :uuid");
    $db->bind(':uuid', $uuid);
} else {
    // Insert
    $db->query("INSERT INTO academic_materials (uuid, title, subject_id, class_id, term, session, material_type, instructions, file_path, due_date, max_score, uploaded_by) 
                VALUES (UUID(), :title, :sid, :cid, :term, :sess, :type, :inst, :file, :due, :max, :ub)");
    $db->bind(':term', activeTerm());
    $db->bind(':sess', activeSession());
    $db->bind(':ub', $_SESSION['admin_id']);
}

$db->bind(':title', $title);
$db->bind(':sid', $subjectId);
$db->bind(':cid', $classId);
$db->bind(':type', $type);
$db->bind(':inst', $instructions);
$db->bind(':file', $filename);
$db->bind(':due', $dueDate);
$db->bind(':max', $maxScore);

if ($db->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'error' => 'Database execution failed.']);
}
