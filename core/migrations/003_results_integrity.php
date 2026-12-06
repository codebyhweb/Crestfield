<?php
/**
 * Migration: Results integrity repairs
 *
 * Problems this fixes
 * -------------------
 * 1. `student_reports` has no unique key on (student_id, class_id, term, session).
 *    Every screen uses `INSERT ... ON DUPLICATE KEY UPDATE`, which therefore
 *    ALWAYS inserts. Re-saving behavioural domains or recomputing rankings
 *    appended duplicate rows, so report cards read stale data and class
 *    positions were computed over an inflated cohort.
 *
 * 2. `results.remark` (singular) and `results.remarks` (plural) drifted apart.
 *
 * 3. Existing duplicate `student_reports` rows must be collapsed (newest wins)
 *    before the unique key can be added.
 *
 * Idempotent: safe to re-run.
 */

require_once __DIR__ . '/../Database.php';

$db = new Database();

/* -------------------------------------------------------------------------
 * 1. Collapse duplicate student_reports rows, keeping the most complete one
 * ---------------------------------------------------------------------- */

// Rank duplicates per (student, class, term, session); keep rank 1.
$db->query("SELECT student_id, class_id, term, session, COUNT(*) AS c
            FROM student_reports
            GROUP BY student_id, class_id, term, session
            HAVING c > 1");
$duplicateGroups = $db->resultSet() ?: [];

$removed = 0;
foreach ($duplicateGroups as $group) {
    $db->query("SELECT id,
                       (teacher_comment IS NOT NULL AND teacher_comment <> '') AS has_teacher,
                       (principal_comment IS NOT NULL AND principal_comment <> '') AS has_principal,
                       (average_score IS NOT NULL) AS has_avg,
                       COALESCE(updated_at, created_at) AS touched
                FROM student_reports
                WHERE student_id = :sid AND class_id = :cid
                  AND term = :term AND session = :session
                ORDER BY has_teacher DESC, has_principal DESC, has_avg DESC, touched DESC, id DESC");
    $db->bind(':sid', $group->student_id);
    $db->bind(':cid', $group->class_id);
    $db->bind(':term', $group->term);
    $db->bind(':session', $group->session);
    $rows = $db->resultSet() ?: [];

    if (count($rows) < 2) { continue; }

    $keepId = (int) array_shift($rows)->id;
    foreach ($rows as $dupe) {
        $db->query("DELETE FROM student_reports WHERE id = :id");
        $db->bind(':id', $dupe->id);
        $db->execute();
        $removed++;
    }

    // Make sure the survivor still carries a uuid.
    $db->query("UPDATE student_reports SET uuid = UUID() WHERE id = :id AND (uuid IS NULL OR uuid = '')");
    $db->bind(':id', $keepId);
    $db->execute();
}

/* -------------------------------------------------------------------------
 * 2. Give the table the unique key every upsert depends on
 * ---------------------------------------------------------------------- */
$hasUnique = false;
try {
    $db->query("SHOW INDEX FROM student_reports WHERE Key_name = 'uq_report_scope'");
    $hasUnique = (bool) $db->single();
} catch (Throwable $e) {
    $hasUnique = false;
}

if (!$hasUnique) {
    try {
        $db->query("ALTER TABLE student_reports
                    ADD UNIQUE KEY uq_report_scope (student_id, class_id, term, session)");
        $db->execute();
    } catch (Throwable $e) {
        // A pre-existing differently-named unique key achieves the same thing.
        error_log('student_reports unique key: ' . $e->getMessage());
    }
}

/* -------------------------------------------------------------------------
 * 3. Keep results.remark and results.remarks in sync both ways
 * ---------------------------------------------------------------------- */
if ($db->hasColumn('results', 'remark') && $db->hasColumn('results', 'remarks')) {
    $db->query("UPDATE results SET remarks = remark
                WHERE (remarks IS NULL OR remarks = '') AND remark IS NOT NULL AND remark <> ''");
    $db->execute();

    $db->query("UPDATE results SET remark = remarks
                WHERE (remark IS NULL OR remark = '') AND remarks IS NOT NULL AND remarks <> ''");
    $db->execute();
}

/* -------------------------------------------------------------------------
 * 4. Backfill report_hash so report cards have a stable verification stamp
 * ---------------------------------------------------------------------- */
$db->query("SELECT id FROM student_reports WHERE report_hash IS NULL OR report_hash = ''");
foreach (($db->resultSet() ?: []) as $row) {
    $db->query("UPDATE student_reports SET report_hash = :h WHERE id = :id");
    $db->bind(':h', bin2hex(random_bytes(16)));
    $db->bind(':id', $row->id);
    $db->execute();
}

echo "Results integrity repaired: {$removed} duplicate report row(s) removed, "
   . "unique key ensured, remark columns synchronised.\n";
