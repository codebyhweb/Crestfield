<?php
/**
 * Migration: per-level assessment structure (Nursery / Primary / Junior / Senior).
 *
 * Run via: /migrate?key=...   (or php core/migrate.php)
 *
 * WHY
 * ---
 * `classes.ca_count, ca1_max, ca2_max, ca3_max, exam_max` hard-code a maximum of
 * THREE continuous assessments plus one exam, and every class has to be edited
 * one by one. The school wants a flexible structure per LEVEL:
 *
 *   Nursery  → 2 tests + 1 exam, e.g. 20 / 20 / 60
 *   Primary  → 3 tests + 1 exam, e.g. 10 / 10 / 10 / 20 (scaled)
 *   Junior   → 2 tests + 2 exams, e.g. 20 / 20 / 30 / 30
 *   Senior   → 3 tests + 1 exam …
 *
 * WHAT THIS DOES
 * --------------
 *   1. Creates `assessment_levels` — one row per level, holding the test count,
 *      the exam count and JSON arrays of the max scores for each.
 *   2. Adds `classes.assessment_level` so a class is locked to its level's
 *      structure (a Nursery class can never be edited with Senior settings).
 *   3. Seeds sensible defaults for the four levels from the current
 *      20 / 20 / 60 (2 CA + 1 exam) layout so nothing breaks on day one.
 *
 * The legacy ca_count/caN_max/exam_max columns are left intact so existing
 * scoresheets keep working; the new structure is what you edit in the UI.
 *
 * Idempotent: CREATE TABLE IF NOT EXISTS, ADD COLUMN IF absent, INSERT only.
 */

require_once __DIR__ . '/../Database.php';

$levelDb = new Database();
$pdo = $levelDb->pdo();

$pdo->exec("
CREATE TABLE IF NOT EXISTS `assessment_levels` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `level_key` VARCHAR(40) NOT NULL,
    `label` VARCHAR(80) NOT NULL,
    `class_section` VARCHAR(50) NOT NULL,
    `test_count` INT NOT NULL DEFAULT 2,
    `exam_count` INT NOT NULL DEFAULT 1,
    `test_max` VARCHAR(255) NOT NULL DEFAULT '[20,20]',
    `exam_max` VARCHAR(255) NOT NULL DEFAULT '[60]',
    `pass_mark` DECIMAL(5,2) NOT NULL DEFAULT 40.00,
    `free_result_check` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_level_key` (`level_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
");

// Add classes.assessment_level when missing (MySQL 5.7 / 8 compatible check).
$hasCol = false;
foreach ($pdo->query("SHOW COLUMNS FROM `classes`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
    if (strcasecmp($c['Field'], 'assessment_level') === 0) { $hasCol = true; break; }
}
if (!$hasCol) {
    $pdo->exec("ALTER TABLE `classes` ADD COLUMN `assessment_level` VARCHAR(40) NULL DEFAULT NULL");
}

// `free_result_check` may be missing on a table created by an earlier run.
$hasFree = false;
foreach ($pdo->query("SHOW COLUMNS FROM `assessment_levels`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
    if (strcasecmp($c['Field'], 'free_result_check') === 0) { $hasFree = true; break; }
}
if (!$hasFree) {
    $pdo->exec("ALTER TABLE `assessment_levels` ADD COLUMN `free_result_check` TINYINT(1) NOT NULL DEFAULT 0");
}

$defaults = [
    ['nursery', 'Nursery', 'Nursery', 2, 1, '[20,20]', '[60]', 40],
    ['primary', 'Primary', 'Primary', 2, 1, '[20,20]', '[60]', 40],
    ['junior',  'Junior Secondary', 'Junior', 2, 1, '[20,20]', '[60]', 40],
    ['senior',  'Senior Secondary', 'Senior', 2, 1, '[20,20]', '[60]', 40],
];

$stmt = $pdo->prepare("INSERT INTO `assessment_levels`
        (`level_key`, `label`, `class_section`, `test_count`, `exam_count`, `test_max`, `exam_max`, `pass_mark`)
        VALUES (:k, :l, :s, :tc, :ec, :tm, :em, :pm)
        ON DUPLICATE KEY UPDATE `label` = `label`");
foreach ($defaults as [$k, $l, $s, $tc, $ec, $tm, $em, $pm]) {
    $stmt->execute([
        ':k' => $k, ':l' => $l, ':s' => $s,
        ':tc' => $tc, ':ec' => $ec, ':tm' => $tm, ':em' => $em, ':pm' => $pm,
    ]);
}

// Backfill each class's assessment_level from its section, so nothing is blank.
// NOTE: sections are stored as "Junior Secondary" / "Senior Secondary", so the
// match is a substring test, not an equality test.
$map = [
    'Nursery' => 'nursery',
    'Primary' => 'primary',
    'Junior'  => 'junior',
    'Senior'  => 'senior',
];
$classes = $pdo->query("SELECT id, section FROM `classes` WHERE assessment_level IS NULL OR assessment_level = ''")
               ->fetchAll(PDO::FETCH_ASSOC);
$upd = $pdo->prepare("UPDATE `classes` SET assessment_level = :lvl WHERE id = :id");
foreach ($classes as $row) {
    $sec = (string) $row['section'];
    $key = null;
    foreach ($map as $needle => $lvl) {
        if (stripos($sec, $needle) !== false) { $key = $lvl; break; }
    }
    if ($key === null) { continue; }   // unknown section left blank for manual set
    $upd->execute([':lvl' => $key, ':id' => $row['id']]);
}
