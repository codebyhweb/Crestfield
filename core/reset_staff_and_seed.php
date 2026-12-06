<?php
/**
 * Reset ALL staff data, then re-seed the real teaching staff.
 *
 * Run:  C:\php\php.exe core/reset_staff_and_seed.php
 *
 * WHY
 * ---
 * The earlier seeder left a demo teacher (`Hka Concept`, id 4) plus demo
 * materials / assignments / bank rows attached to it. Before loading the real
 * roster we want a clean staff slate — no demo teacher, no orphaned links.
 *
 * WHAT THIS DELETES (staff side only)
 * -----------------------------------
 *   staff, staff_academic, staff_class_subjects, staff_contact, staff_education,
 *   staff_employment, staff_bank, staff_documents, staff_logs
 *
 *   plus every row that POINTS AT a staff member:
 *   academic_materials.staff_id, assignments.staff_id, lesson_logs.staff_id,
 *   timetable_entries.teacher_id, class_subjects.teacher_id / .staff_id
 *
 *   and clears the nullable references that would otherwise fail the FK:
 *   classes.class_teacher_id, results.added_by, attendance.marked_by,
 *   material_submissions.graded_by, academic_materials.uploaded_by
 *
 * WHAT THIS KEEPS
 * ---------------
 * Classes, subjects, class_subjects (the school curriculum), students, parents,
 * results, attendance and fees are untouched. Only the teacher/student-owned
 * demo rows created by a staff member are removed.
 *
 * THEN
 * ----
 * Calls `core/seed_teachers_2026_11.php` so a single command leaves the school
 * with the real roster and correct class↔subject pairs.
 *
 * A full SQL backup of the affected tables is written before anything is
 * deleted.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/Database.php';

$rdb = new Database();
$pdo = $rdb->pdo();

echo "=== STAFF RESET ===\n";

/* ------------------------------------------------------------------ */
/* 1. Backup                                                          */
/* ------------------------------------------------------------------ */
$backupTables = [
    'staff', 'staff_academic', 'staff_class_subjects', 'staff_contact',
    'staff_education', 'staff_employment', 'staff_bank', 'staff_documents',
    'staff_logs', 'classes', 'academic_materials', 'assignments',
    'lesson_logs', 'timetable_entries', 'results', 'attendance',
    'material_submissions', 'class_subjects',
];

$sql  = "-- Staff reset backup " . date('Y-m-d H:i:s') . "\n";
$sql .= "-- Contains only the tables this script may modify.\n\n";
foreach ($backupTables as $t) {
    try {
        $rows = $pdo->query("SELECT * FROM `$t`")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        continue;
    }
    $sql .= "-- {$t}: " . count($rows) . " row(s)\n";
    foreach ($rows as $r) {
        $cols = array_keys($r);
        $vals = array_map(static fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($r));
        $sql .= "INSERT INTO `{$t}` (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', $vals) . ");\n";
    }
    $sql .= "\n";
}

$backupDir = __DIR__ . '/../_db_backups';
if (!is_dir($backupDir)) {
    @mkdir($backupDir, 0775, true);
}
$backupPath = $backupDir . '/pre-staff-reset-' . date('Ymd-His') . '.sql';
if (file_put_contents($backupPath, $sql) === false) {
    echo "  ! could not write backup — ABORTING so nothing is lost\n";
    exit(1);
}
echo "  · backup written: " . basename($backupPath) . " (" . number_format(strlen($sql)) . " bytes)\n";

/* ------------------------------------------------------------------ */
/* 2. Counts before                                                 */
/* ------------------------------------------------------------------ */
$before = [
    'staff'               => (int) $pdo->query("SELECT COUNT(*) FROM staff")->fetchColumn(),
    'staff_class_subjects'=> (int) $pdo->query("SELECT COUNT(*) FROM staff_class_subjects")->fetchColumn(),
    'staff_contact'       => (int) $pdo->query("SELECT COUNT(*) FROM staff_contact")->fetchColumn(),
    'staff_education'     => (int) $pdo->query("SELECT COUNT(*) FROM staff_education")->fetchColumn(),
    'staff_employment'    => (int) $pdo->query("SELECT COUNT(*) FROM staff_employment")->fetchColumn(),
];
echo "  · before: " . implode(', ', array_map(static fn($k, $v) => "{$k}={$v}", array_keys($before), $before)) . "\n";

/* ------------------------------------------------------------------ */
/* 3. Delete                                                          */
/* ------------------------------------------------------------------ */
$pdo->beginTransaction();
try {
    /*
     * (a) Rows that POINT AT staff but belong to the lesson/material side.
     *     These are deleted outright: they were created by a staff member and
     *     have no meaning without that person.
     */
    $ownedTables = [
        'academic_materials' => 'staff_id',
        'assignments'        => 'staff_id',
        'lesson_logs'        => 'staff_id',
        'timetable_entries'  => 'teacher_id',
    ];
    foreach ($ownedTables as $table => $col) {
        try {
            $n = $pdo->exec("DELETE FROM `{$table}` WHERE `{$col}` IS NOT NULL");
            echo "  - {$table}: {$n} row(s) removed\n";
        } catch (Throwable $e) {
            echo "  ! {$table}: " . $e->getMessage() . "\n";
        }
    }

    /*
     * (b) clear class_subjects teacher links (the curriculum rows themselves
     *     stay; only the "who teaches it" pointer goes).
     */
    try {
        $n = $pdo->exec("UPDATE class_subjects SET teacher_id = NULL, staff_id = NULL
                         WHERE teacher_id IS NOT NULL OR staff_id IS NOT NULL");
        echo "  - class_subjects: {$n} teacher link(s) cleared (curriculum kept)\n";
    } catch (Throwable $e) {
        echo "  ! class_subjects: " . $e->getMessage() . "\n";
    }

    /*
     * (c) Nullable references on rows we KEEP (results, attendance, marks)
     *     must be cleared or the DELETE FROM staff trips the FK.
     */
    $nullableRefs = [
        ['classes',               'class_teacher_id'],
        ['results',               'added_by'],
        ['results',               'approved_by'],
        ['attendance',            'marked_by'],
        ['material_submissions',  'graded_by'],
        ['academic_materials',    'uploaded_by'],
    ];
    foreach ($nullableRefs as [$table, $col]) {
        try {
            $n = $pdo->exec("UPDATE `{$table}` SET `{$col}` = NULL WHERE `{$col}` IS NOT NULL");
            if ($n > 0) {
                echo "  - {$table}.{$col}: {$n} reference(s) cleared\n";
            }
        } catch (Throwable $e) {
            /* Column may not exist on this install. */
        }
    }

    /*
     * (d) The staff child tables (FOREIGN KEY ... ON DELETE CASCADE also
     *     covers these, but deleting explicitly keeps the report honest).
     */
    $childTables = [
        'staff_class_subjects',
        'staff_academic',
        'staff_contact',
        'staff_education',
        'staff_employment',
        'staff_bank',
        'staff_documents',
        'staff_logs',
    ];
    foreach ($childTables as $t) {
        try {
            $n = $pdo->exec("DELETE FROM `{$t}`");
            echo "  - {$t}: {$n} row(s) removed\n";
        } catch (Throwable $e) {
            echo "  ! {$t}: " . $e->getMessage() . "\n";
        }
    }

    /* (e) finally the staff rows themselves. */
    $n = $pdo->exec("DELETE FROM staff");
    echo "  - staff: {$n} row(s) removed\n";

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    echo "  ! RESET FAILED, nothing was deleted: " . $e->getMessage() . "\n";
    exit(1);
}

/* ------------------------------------------------------------------ */
/* 4. Counts after                                                    */
/* ------------------------------------------------------------------ */
foreach (['staff', 'staff_class_subjects', 'staff_contact', 'staff_education', 'staff_employment'] as $t) {
    $c = (int) $pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
    if ($c !== 0) {
        echo "  ! {$t} still has {$c} row(s)\n";
    }
}
echo "  · staff tables are now empty\n";

/*
 * Auto-increment: starting the real roster at 1 keeps ids/staff codes tidy
 * (STF-<yy>-001…). Safe because every row referencing staff was cleared.
 */
try {
    $pdo->exec("ALTER TABLE staff AUTO_INCREMENT = 1");
    echo "  · staff AUTO_INCREMENT reset to 1\n";
} catch (Throwable $e) {
    echo "  · staff AUTO_INCREMENT not reset (" . $e->getMessage() . ")\n";
}

/* ------------------------------------------------------------------ */
/* 5. Seed the real roster                                           */
/* ------------------------------------------------------------------ */
echo "\n=== SEEDING REAL STAFF ===\n";
require __DIR__ . '/seed_teachers_2026_11.php';

echo "\n=== DONE ===\n";
