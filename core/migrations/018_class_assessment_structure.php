<?php
/**
 * Migration 018 — per-class assessment structure.
 *
 * The school used to configure scoring per LEVEL (Nursery / Primary / Junior /
 * Senior) through `assessment_levels`. That meant every class in a section was
 * forced to share one shape, so a school that wanted "Primary 1 = 2 tests"
 * and "Primary 5 = 3 tests" could not.
 *
 * Now every class owns its own structure, stored directly on `classes`:
 *
 *   test_count, exam_count   how many CA tests / exam papers
 *   test_max, exam_max       JSON arrays of the maximum mark for each
 *   pass_mark                promotion threshold
 *   free_result_check        1 = this class views results with no card
 *
 * `assessment_levels` stays in place (nothing is dropped) purely so an
 * unmigrated install cannot fatal — the resolver prefers the class columns and
 * only falls back to the level row when a class has never been configured.
 *
 * Idempotent: safe to run repeatedly.
 */

if (!isset($pdo) || !($pdo instanceof PDO)) {
    if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $pdo = $GLOBALS['pdo'];
    } else {
        echo "No PDO available.<br>";
        return;
    }
}

$columns = [];
foreach ($pdo->query("SHOW COLUMNS FROM `classes`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
    $columns[strtolower((string) $c['Field'])] = $c;
}

$add = [
    'test_count'        => "ALTER TABLE `classes` ADD COLUMN `test_count` TINYINT NOT NULL DEFAULT 2",
    'exam_count'        => "ALTER TABLE `classes` ADD COLUMN `exam_count` TINYINT NOT NULL DEFAULT 1",
    'test_max'          => "ALTER TABLE `classes` ADD COLUMN `test_max` VARCHAR(255) NULL DEFAULT NULL",
    'pass_mark'         => "ALTER TABLE `classes` ADD COLUMN `pass_mark` DECIMAL(5,2) NOT NULL DEFAULT 40.00",
    'free_result_check' => "ALTER TABLE `classes` ADD COLUMN `free_result_check` TINYINT(1) NOT NULL DEFAULT 0",
    'assessment_set_by' => "ALTER TABLE `classes` ADD COLUMN `assessment_set_by` VARCHAR(40) NULL DEFAULT NULL",
    'assessment_set_at' => "ALTER TABLE `classes` ADD COLUMN `assessment_set_at` DATETIME NULL DEFAULT NULL",
];

foreach ($add as $col => $sql) {
    if (isset($columns[$col])) { continue; }
    try {
        $pdo->exec($sql);
        echo "Added classes.{$col}.<br>";
    } catch (Throwable $e) {
        echo "Could not add classes.{$col}: " . htmlspecialchars($e->getMessage()) . "<br>";
    }
}

/*
 * `classes.exam_max` ALREADY EXISTS as a legacy DECIMAL(5,2) (single exam
 * ceiling). It has to become VARCHAR so it can hold the JSON array of every
 * exam's ceiling, otherwise the seed below fails with
 * "Incorrect decimal value: '[60]' for column 'exam_max'".
 */
if (!isset($columns['exam_max'])) {
    try {
        $pdo->exec("ALTER TABLE `classes` ADD COLUMN `exam_max` VARCHAR(255) NULL DEFAULT NULL");
        echo "Added classes.exam_max.<br>";
    } catch (Throwable $e) {
        echo "Could not add classes.exam_max: " . htmlspecialchars($e->getMessage()) . "<br>";
    }
} else {
    $type = strtolower((string) ($columns['exam_max']['Type'] ?? ''));
    if (str_starts_with($type, 'decimal') || str_starts_with($type, 'int')) {
        try {
            $pdo->exec("ALTER TABLE `classes` MODIFY COLUMN `exam_max` VARCHAR(255) NULL DEFAULT NULL");
            echo "Widened classes.exam_max ({$type} → varchar).<br>";
        } catch (Throwable $e) {
            echo "Could not widen classes.exam_max: " . htmlspecialchars($e->getMessage()) . "<br>";
        }
    }
}

/*
 * Seed every class from the level row it currently points at, so the school
 * keeps the shape it already had instead of silently resetting to 2+1.
 */
try {
    $levels = [];
    foreach ($pdo->query("SELECT * FROM `assessment_levels`")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $levels[(string) $r['level_key']] = $r;
    }

    $defaults = [
        'nursery' => ['tests' => [20, 20], 'exams' => [60], 'pass' => 40],
        'primary' => ['tests' => [20, 20], 'exams' => [60], 'pass' => 40],
        'junior'  => ['tests' => [20, 20], 'exams' => [60], 'pass' => 40],
        'senior'  => ['tests' => [20, 20], 'exams' => [60], 'pass' => 40],
    ];

    $update = $pdo->prepare("UPDATE `classes`
        SET test_count = ?, exam_count = ?, test_max = ?, exam_max = ?, pass_mark = ?, free_result_check = ?
        WHERE id = ? AND test_max IS NULL");

    $seeded = 0;
    foreach ($pdo->query("SELECT id, assessment_level, section, ca_count,
                                 ca1_max, ca2_max, ca3_max, exam_max
                          FROM `classes`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $key = trim((string) ($c['assessment_level'] ?? ''));
        if ($key === '') {
            $sec = strtolower((string) ($c['section'] ?? ''));
            $key = str_contains($sec, 'nursery') ? 'nursery'
                 : (str_contains($sec, 'junior') ? 'junior'
                 : (str_contains($sec, 'senior') ? 'senior' : 'primary'));
        }

        $lv   = $levels[$key] ?? null;
        $fall = $defaults[$key] ?? $defaults['primary'];

        $tests = $lv ? (json_decode((string) $lv['test_max'], true) ?: $fall['tests']) : $fall['tests'];
        $exams = $lv ? (json_decode((string) $lv['exam_max'], true) ?: $fall['exams']) : $fall['exams'];

        /*
         * Prefer whatever this class ALREADY had. The legacy per-class columns
         * (ca_count / ca1_max / ca2_max / ca3_max / exam_max) are the school's
         * real configuration on an older install, so they win over the level row.
         */
        $legacyCount = (int) ($c['ca_count'] ?? 0);
        $legacyTests = [];
        if ($legacyCount > 0 && $legacyCount <= 3) {
            for ($i = 1; $i <= $legacyCount; $i++) {
                $v = (float) ($c['ca' . $i . '_max'] ?? 0);
                if ($v > 0) { $legacyTests[] = $v; }
            }
        }
        $legacyExam = (float) ($c['exam_max'] ?? 0);

        if (count($legacyTests) === max(1, $legacyCount) && $legacyExam > 0) {
            $sum = array_sum($legacyTests) + $legacyExam;
            if (abs($sum - 100) <= 0.01) {
                $tests = $legacyTests;
                $exams = [$legacyExam];
            }
        }

        $update->execute([
            max(0, (int) ($lv['test_count'] ?? count($tests))),
            max(1, (int) ($lv['exam_count'] ?? count($exams))),
            json_encode(array_map('floatval', $tests)),
            json_encode(array_map('floatval', $exams)),
            (float) ($lv['pass_mark'] ?? $fall['pass']),
            (int) ($lv['free_result_check'] ?? 0) === 1 ? 1 : 0,
            (int) $c['id'],
        ]);
        $seeded += $update->rowCount();
    }
    echo "Seeded assessment structure for {$seeded} class(es).<br>";
} catch (Throwable $e) {
    echo "Seeding skipped: " . htmlspecialchars($e->getMessage()) . "<br>";
}

echo "Per-class assessment structure ready.<br>";
