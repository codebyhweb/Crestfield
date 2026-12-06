<?php
/**
 * Migration: per-class subject assignments for teachers.
 *
 * Run via: php core/migrate.php   (or /migrate?key=... on the server)
 *
 * WHY
 * ---
 * `staff_academic` stores two independent comma lists:
 *
 *     classes_assigned  = "SS 1, SS 2, SS 3"
 *     subjects_assigned = "Physics, Chemistry, Biology, Mathematics"
 *
 * There is no way to say WHICH subject is taught in WHICH class. Every screen
 * therefore assumed a full cross-product: a teacher assigned 3 classes and 12
 * subjects appeared to teach all 12 subjects in all 3 classes. The real
 * requirement is pairs:
 *
 *     SS 1 → Mathematics
 *     SS 2 → Biology, Physics
 *     SS 3 → Physics, Chemistry
 *
 * WHAT THIS DOES
 * --------------
 *   1. Creates `staff_class_subjects(staff_id, class_id, subject_id)` with a
 *      unique key on the triple — the single source of truth for "this teacher
 *      teaches this subject in this class".
 *   2. Backfills it from the legacy lists so no existing assignment is lost.
 *      The backfill is deliberately the INTERSECTION of each class's
 *      `class_subjects` curriculum with the teacher's assigned subjects: it
 *      never invents a subject the class does not offer.
 *   3. Leaves `staff_academic` untouched (still read by other screens), so this
 *      migration is additive and safe.
 *
 * Idempotent: re-running creates nothing new and inserts no duplicates.
 */

require_once __DIR__ . '/../Database.php';

$pairDb = new Database();
$pdo    = $pairDb->pdo();

echo "  · creating staff_class_subjects...\n";

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS `staff_class_subjects` (
        `id` INT NOT NULL AUTO_INCREMENT,
        `staff_id` INT NOT NULL,
        `class_id` INT NOT NULL,
        `subject_id` INT NOT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_staff_class_subject` (`staff_id`, `class_id`, `subject_id`),
        KEY `idx_scs_class` (`class_id`),
        KEY `idx_scs_subject` (`subject_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
);

/* ------------------------------------------------------------------ */
/* Backfill from the legacy comma lists                                */
/* ------------------------------------------------------------------ */

/** Same normalisation the application uses (staffSubjectKey). */
function pair_norm(string $value): string
{
    $v = strtolower(trim($value));
    $v = str_replace(['&', ' and '], 'and', $v);
    $v = preg_replace('/[^a-z0-9]+/', ' ', $v);
    return trim(preg_replace('/\s+/', ' ', $v));
}

/** Split "A, B, C" into trimmed non-empty values. */
function pair_split(?string $csv): array
{
    return array_values(array_filter(array_map('trim', explode(',', (string) $csv)), 'strlen'));
}

echo "  · backfilling from staff_academic...\n";

$classes = [];
foreach ($pdo->query("SELECT id, class_name, arm FROM classes")->fetchAll(PDO::FETCH_ASSOC) as $c) {
    $classes[] = $c;
}

$subjects = [];
foreach ($pdo->query("SELECT id, subject_name, subject_code FROM subjects")->fetchAll(PDO::FETCH_ASSOC) as $s) {
    $subjects[(int) $s['id']] = $s;
}

/* class_id => [subject_id => true] — the class's own curriculum. */
$classCurriculum = [];
foreach ($pdo->query("SELECT class_id, subject_id FROM class_subjects")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $classCurriculum[(int) $r['class_id']][(int) $r['subject_id']] = true;
}

$insert = $pdo->prepare(
    "INSERT IGNORE INTO staff_class_subjects (staff_id, class_id, subject_id) VALUES (?, ?, ?)"
);

$staffRows = $pdo->query("SELECT staff_id, classes_assigned, subjects_assigned FROM staff_academic")
    ->fetchAll(PDO::FETCH_ASSOC);

$created = 0;
$skippedNoPair = 0;

foreach ($staffRows as $row) {
    $staffId  = (int) $row['staff_id'];
    $classCsv = pair_split($row['classes_assigned']);
    $subjCsv  = pair_split($row['subjects_assigned']);

    if (!$classCsv || !$subjCsv) {
        continue;
    }

    /* Resolve the assigned class names to ids (name, then name+arm). */
    $classIds = [];
    foreach ($classCsv as $name) {
        $want = pair_norm($name);
        foreach ($classes as $c) {
            $plain = pair_norm((string) $c['class_name']);
            $armed = pair_norm(trim($c['class_name'] . ' ' . (string) ($c['arm'] ?? '')));
            if ($want === $plain || $want === $armed) {
                $classIds[(int) $c['id']] = true;
            }
        }
    }

    /* Resolve the assigned subject names/codes to ids. */
    $subjectIds = [];
    foreach ($subjCsv as $name) {
        $want = pair_norm($name);
        foreach ($subjects as $id => $s) {
            if ($want === pair_norm((string) $s['subject_name'])
                || $want === pair_norm((string) ($s['subject_code'] ?? ''))) {
                $subjectIds[$id] = true;
            }
        }
    }

    if (!$classIds || !$subjectIds) {
        $skippedNoPair++;
        continue;
    }

    foreach (array_keys($classIds) as $classId) {
        $curriculum = $classCurriculum[$classId] ?? [];

        /*
         * Backfill the INTERSECTION only. If the class has no curriculum rows
         * at all we fall back to the full subject list, because otherwise a
         * school with unmapped classes would lose every assignment.
         */
        $targets = [];
        if ($curriculum) {
            foreach (array_keys($subjectIds) as $subjectId) {
                if (isset($curriculum[$subjectId])) {
                    $targets[] = $subjectId;
                }
            }
        } else {
            $targets = array_keys($subjectIds);
        }

        foreach ($targets as $subjectId) {
            $insert->execute([$staffId, $classId, $subjectId]);
            if ($insert->rowCount() > 0) {
                $created++;
            }
        }
    }
}

echo "  · legacy assignment rows with unreadable class/subject: {$skippedNoPair}\n";
echo "  · new class+subject pair(s) created: {$created}\n";

$total = (int) $pdo->query("SELECT COUNT(*) FROM staff_class_subjects")->fetchColumn();
echo "  · staff_class_subjects rows now: {$total}\n";
echo "  done: per-class subject assignments ready\n";
