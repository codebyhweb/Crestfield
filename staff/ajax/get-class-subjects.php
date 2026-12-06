<?php
/**
 * Subjects the signed-in teacher may grade in a chosen class.
 *
 * GET /staff/ajax/get-class-subjects.php?class_id=14
 *
 * Returns JSON: [{ id, subject_name }, ...]
 *
 * WHAT THIS RETURNS AND WHY
 * -------------------------
 * A teacher teaches specific subjects in specific classes, so the answer is
 * exactly the per-class assignment for the signed-in teacher
 * (`staff_class_subjects`), filtered to subjects that class actually offers.
 *
 *   SS 1 → Mathematics
 *   SS 2 → Biology, Physics
 *   SS 3 → Physics, Chemistry
 *
 * Choosing SS 3 therefore returns Physics + Chemistry only — never the whole
 * curriculum and never a subject from another class. An unassigned class, an
 * unauthenticated request, or a teacher with no pairs all return [].
 *
 * There is deliberately NO fallback to "all subjects in the school" — that
 * used to let any teacher post marks for the entire school.
 */

require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';

header('Content-Type: application/json');

if (empty($_SESSION['staff_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$staff_id = (int) $_SESSION['staff_id'];
$class_id = (int) ($_GET['class_id'] ?? 0);
$class_name = trim((string) ($_GET['class_name'] ?? ''));
$arm        = trim((string) ($_GET['arm'] ?? ''));

if ($class_id <= 0 && $class_name === '') {
    echo json_encode([]);
    exit;
}

$db = new Database();

/* Resolve a class NAME to an id when the caller passed a name. */
if ($class_id <= 0) {
    try {
        if ($arm !== '') {
            $db->query("SELECT id FROM classes WHERE class_name = :c AND arm = :a LIMIT 1");
            $db->bind(':c', $class_name);
            $db->bind(':a', $arm);
        } else {
            $db->query("SELECT id FROM classes WHERE class_name = :c ORDER BY id ASC LIMIT 1");
            $db->bind(':c', $class_name);
        }
        $row      = $db->single();
        $class_id = $row ? (int) $row->id : 0;
    } catch (Throwable $e) {
        $class_id = 0;
    }
}

if ($class_id <= 0) {
    echo json_encode([]);
    exit;
}

/*
 * Only classes the teacher actually has an assignment in. `staffSubjectsForClass`
 * already returns [] for a class the teacher does not teach, but checking the
 * class list first keeps the intent explicit and cheap.
 */
$allowed = false;
foreach (staffTeachingClasses($db, $staff_id) as $c) {
    if ((int) $c->id === $class_id) {
        $allowed = true;
        break;
    }
}
if (!$allowed) {
    echo json_encode([]);
    exit;
}

$subjects = staffSubjectsForClass($db, $staff_id, $class_id);

$out = [];
foreach ($subjects as $s) {
    $out[] = [
        'id'           => (int) $s->id,
        'subject_name' => (string) $s->subject_name,
    ];
}

echo json_encode($out);
