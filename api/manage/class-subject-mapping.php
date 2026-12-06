<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['staff_id']) && !isset($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$db = new Database();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $class_id = $_GET['class_id'] ?? null;
    if (!$class_id) {
        echo json_encode(['success' => false, 'message' => 'Missing class_id']);
        exit();
    }

    // Fetch all subjects and check if they are assigned to this class
    $db->query("SELECT s.id, s.subject_name, s.subject_code, s.category, s.subject_type,
                (SELECT COUNT(*) FROM class_subjects cs WHERE cs.class_id = :cid AND cs.subject_id = s.id) as assigned
                FROM subjects s 
                ORDER BY s.subject_name ASC");
    $db->bind(':cid', $class_id);
    $subjects = $db->resultSet();

    echo json_encode(['success' => true, 'subjects' => $subjects]);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF is enforced globally for state-changing requests; the JS shim adds
    // the X-CSRF-Token header, so a failure here is a forged request.
    if (function_exists('security_csrf_valid') && !security_csrf_valid()) {
        http_response_code(419);
        echo json_encode(['success' => false, 'message' => 'Session expired. Reload the page and retry.']);
        exit();
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $class_id = $input['class_id'] ?? null;
    $subject_id = $input['subject_id'] ?? null;
    $assigned = $input['assigned'] ?? false;

    if (!$class_id || !$subject_id) {
        echo json_encode(['success' => false, 'message' => 'Incomplete data']);
        exit();
    }

    /*
     * Un-mapping a subject from a class is refused once REAL marks exist for it.
     * `class_subjects` is the curriculum link; removing it while results exist
     * makes the subject vanish from score sheets and report cards even though
     * the learner was graded on it.
     *
     * Publishing creates zero-score placeholder rows, so only `total_score > 0`
     * counts — otherwise a subject nobody was graded on could never be removed.
     */
    if (!$assigned) {
        $db->query("SELECT COUNT(*) AS c FROM results
                    WHERE class_id = :cid AND subject_id = :sid AND total_score > 0");
        $db->bind(':cid', $class_id);
        $db->bind(':sid', $subject_id);
        $graded = (int) ($db->single()->c ?? 0);
        if ($graded > 0) {
            echo json_encode([
                'success' => false,
                'message' => "Cannot unmap: {$graded} recorded result(s) with marks exist for this class and subject.",
            ]);
            exit();
        }

        /*
         * Only a teacher attached to THIS CLASS + THIS SUBJECT can block the unmap.
         *
         * The old query filtered on `subject_id` alone, so a teacher taking the
         * same subject in a DIFFERENT class blocked the removal — and since no
         * row exists for this class, the office could not find "the teacher" to
         * detach. The pairing for this class is now removed automatically; only
         * a genuine pairing in this class is reported.
         */
        $db->query("SELECT COUNT(*) AS c FROM staff_class_subjects
                    WHERE class_id = :cid AND subject_id = :sid");
        $db->bind(':cid', $class_id);
        $db->bind(':sid', $subject_id);
        $staffed = (int) ($db->single()->c ?? 0);

        if ($staffed === 0) {
            // No teacher is attached to this class/subject — clear any stale
            // pairing anyway (defensive) and let the unmap proceed.
            $db->query("DELETE FROM staff_class_subjects WHERE class_id = :cid AND subject_id = :sid");
            $db->bind(':cid', $class_id);
            $db->bind(':sid', $subject_id);
            try { $db->execute(); } catch (Throwable $e) { /* table absent */ }
        } else {
            echo json_encode([
                'success' => false,
                'message' => "Cannot unmap: {$staffed} teacher(s) are attached to this subject in this class. Remove them under Teachers & Staff → Assign Academics first.",
            ]);
            exit();
        }
    }

    if ($assigned) {
        // Assign subject to class
        $db->query("INSERT IGNORE INTO class_subjects (class_id, subject_id) VALUES (:cid, :sid)");
    } else {
        // Remove assignment
        $db->query("DELETE FROM class_subjects WHERE class_id = :cid AND subject_id = :sid");
    }

    $db->bind(':cid', $class_id);
    $db->bind(':sid', $subject_id);
    
    if ($db->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database operation failed']);
    }
    exit();
}
