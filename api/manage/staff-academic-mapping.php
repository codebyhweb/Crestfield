<?php
/**
 * Per-class subject assignment API.
 *
 * GET  /api/manage/staff-academic-mapping.php?staff_id=4
 *      → { success, classes:[{id,name,arm,display_name,assigned}],
 *          pairs:{ "<class_id>": [subject_id, ...] },
 *          subjects:[{id,name,assigned}] }
 *
 * POST /api/manage/staff-academic-mapping.php
 *      { staff_id, type:'pair', class_id, subject_id, assigned:true|false }
 *      or the legacy { staff_id, type:'class'|'subject', value, assigned }
 *
 * WHY
 * ---
 * Classes and subjects are not independent lists: a teacher teaches a specific
 * SUBJECT in a specific CLASS ("SS 3 → Physics, Chemistry"). `staff_academic`
 * cannot express that, so the mapping now lives in `staff_class_subjects`
 * (staff_id + class_id + subject_id).
 *
 * The legacy `staff_academic.classes_assigned` / `subjects_assigned` lists are
 * still written alongside the pairs, so screens that have not been converted
 * yet keep working and nothing is lost on an older install.
 */

require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$db = new Database();

/* --------------------------------------------------------------------- */
/* GET — current state                                                   */
/* --------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $staff_id = (int) ($_GET['staff_id'] ?? 0);
    if ($staff_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Missing staff_id']);
        exit();
    }

    /* All classes. */
    $db->query("SELECT id, class_name, arm FROM classes ORDER BY id ASC");
    $allClasses = $db->resultSet() ?: [];

    /* All subjects. */
    $db->query("SELECT id, subject_name FROM subjects ORDER BY subject_name ASC");
    $allSubjects = $db->resultSet() ?: [];

    /* Current pairs for this teacher. */
    $pairs      = [];
    $pairedIds  = [];
    try {
        $db->query("SELECT class_id, subject_id FROM staff_class_subjects WHERE staff_id = :sid");
        $db->bind(':sid', $staff_id);
        foreach (($db->resultSet() ?: []) as $row) {
            $cid = (int) $row->class_id;
            $pairs[$cid][] = (int) $row->subject_id;
            $pairedIds[(int) $row->subject_id] = true;
        }
    } catch (Throwable $e) {
        $pairs = [];
    }

    /*
     * Legacy fallback: a teacher who has never been re-saved has no pair rows.
     * Report their old lists so the UI starts from the real state instead of
     * showing everything unticked.
     */
    $legacyClasses  = [];
    $legacySubjects = [];
    if (!$pairs) {
        $db->query("SELECT classes_assigned, subjects_assigned FROM staff_academic WHERE staff_id = :sid");
        $db->bind(':sid', $staff_id);
        $academic = $db->single();
        if ($academic) {
            $legacyClasses  = array_filter(array_map('trim', explode(',', (string) $academic->classes_assigned)), 'strlen');
            $legacySubjects = array_filter(array_map('trim', explode(',', (string) $academic->subjects_assigned)), 'strlen');
        }
    }

    $classes = [];
    foreach ($allClasses as $c) {
        $arm         = trim((string) ($c->arm ?? ''));
        $displayName = $arm !== '' ? trim($c->class_name . ' ' . $arm) : (string) $c->class_name;
        $isAssigned  = isset($pairs[(int) $c->id])
            || in_array((string) $c->class_name, $legacyClasses, true)
            || in_array($displayName, $legacyClasses, true)
            || in_array(ltrim((string) ($c->class_name ?? '') . ' ' . $arm), $legacyClasses, true);

        $classes[] = [
            'id'           => (int) $c->id,
            'name'         => (string) $c->class_name,
            'arm'          => $arm,
            'display_name' => $displayName,
            'assigned'     => $isAssigned,
        ];
    }

    $subjects = [];
    foreach ($allSubjects as $s) {
        $subjects[] = [
            'id'       => (int) $s->id,
            'name'     => (string) $s->subject_name,
            'assigned' => isset($pairedIds[(int) $s->id])
                || in_array((string) $s->subject_name, $legacySubjects, true),
        ];
    }

    echo json_encode([
        'success'  => true,
        'classes'  => $classes,
        'pairs'    => (object) $pairs,
        'subjects' => $subjects,
    ]);
    exit();
}

/* --------------------------------------------------------------------- */
/* POST — change one assignment                                          */
/* --------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input    = json_decode(file_get_contents('php://input'), true) ?: [];
    $staff_id = (int) ($input['staff_id'] ?? 0);
    $type     = (string) ($input['type'] ?? '');
    $assigned = (bool) ($input['assigned'] ?? false);

    if ($staff_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Incomplete data']);
        exit();
    }

    /* ---- New shape: one class+subject pair ---- */
    if ($type === 'pair') {
        $class_id   = (int) ($input['class_id'] ?? 0);
        $subject_id = (int) ($input['subject_id'] ?? 0);

        if ($class_id <= 0 || $subject_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Incomplete data']);
            exit();
        }

        try {
            if ($assigned) {
                /* Refuse a subject the class does not actually offer. */
                $db->query("SELECT 1 FROM class_subjects WHERE class_id = :cid AND subject_id = :sub LIMIT 1");
                $db->bind(':cid', $class_id);
                $db->bind(':sub', $subject_id);
                if (!$db->single()) {
                    echo json_encode([
                        'success' => false,
                        'message' => 'That subject is not part of this class curriculum.',
                    ]);
                    exit();
                }

                $db->query("INSERT IGNORE INTO staff_class_subjects (staff_id, class_id, subject_id)
                            VALUES (:sid, :cid, :sub)");
                $db->bind(':sid', $staff_id);
                $db->bind(':cid', $class_id);
                $db->bind(':sub', $subject_id);
                $db->execute();
            } else {
                /*
                 * Un-assigning a teacher is refused once that teacher has already
                 * recorded marks for the pair — otherwise the results exist with
                 * nobody accountable for them until they are reassigned.
                 */
                $db->query("SELECT COUNT(*) AS c FROM results
                            WHERE class_id = :cid AND subject_id = :sub AND added_by = :sid");
                $db->bind(':cid', $class_id);
                $db->bind(':sub', $subject_id);
                $db->bind(':sid', $staff_id);
                $graded = (int) ($db->single()->c ?? 0);
                if ($graded > 0) {
                    echo json_encode([
                        'success' => false,
                        'message' => "Cannot unassign: {$graded} result(s) were entered by this teacher.",
                    ]);
                    exit();
                }

                $db->query("DELETE FROM staff_class_subjects
                            WHERE staff_id = :sid AND class_id = :cid AND subject_id = :sub");
                $db->bind(':sid', $staff_id);
                $db->bind(':cid', $class_id);
                $db->bind(':sub', $subject_id);
                $db->execute();
            }
        } catch (Throwable $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            exit();
        }

        staffSyncLegacyLists($db, $staff_id);

        echo json_encode(['success' => true]);
        exit();
    }

    /* ---- Legacy shapes kept so old URLs keep working ---- */
    $value = trim((string) ($input['value'] ?? ''));
    if ($value === '') {
        echo json_encode(['success' => false, 'message' => 'Incomplete data']);
        exit();
    }

    $db->query("SELECT classes_assigned, subjects_assigned FROM staff_academic WHERE staff_id = :sid");
    $db->bind(':sid', $staff_id);
    $academic = $db->single();

    $classList  = $academic ? array_filter(array_map('trim', explode(',', (string) $academic->classes_assigned)), 'strlen') : [];
    $subjectList = $academic ? array_filter(array_map('trim', explode(',', (string) $academic->subjects_assigned)), 'strlen') : [];

    if ($type === 'class') {
        if ($assigned && !in_array($value, $classList, true)) {
            $classList[] = $value;
        } elseif (!$assigned) {
            $classList = array_diff($classList, [$value]);
        }
    } elseif ($type === 'subject') {
        if ($assigned && !in_array($value, $subjectList, true)) {
            $subjectList[] = $value;
        } elseif (!$assigned) {
            $subjectList = array_diff($subjectList, [$value]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Unknown assignment type']);
        exit();
    }

    $db->query("INSERT INTO staff_academic (staff_id, subjects_assigned, classes_assigned)
                VALUES (:sid, :subj, :cls)
                ON DUPLICATE KEY UPDATE subjects_assigned = VALUES(subjects_assigned),
                                        classes_assigned  = VALUES(classes_assigned)");
    $db->bind(':sid', $staff_id);
    $db->bind(':subj', implode(', ', $subjectList));
    $db->bind(':cls', implode(', ', $classList));
    $ok = $db->execute();

    echo json_encode($ok
        ? ['success' => true]
        : ['success' => false, 'message' => 'Database operation failed']);
    exit();
}

echo json_encode(['success' => false, 'message' => 'Unsupported method']);
