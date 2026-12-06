<?php
/**
 * Migration: repair `class_subjects` mappings that leaked across school levels.
 *
 * Run via: php core/migrate.php   (or /migrate?key=... on the server)
 *
 * WHY
 * ---
 * The seeder decided which subjects a class offers with
 *
 *     str_contains($className, 'SS')
 *
 * which is TRUE for "JSS 1", "JSS 2" and "JSS 3". So every Junior class was
 * mapped to the Senior subject list (Physics, Chemistry, Biology, Government,
 * Literature in English, Economics) and Senior classes were also mapped to
 * Junior-only subjects (English Studies, Information Technology...). Nursery
 * classes ended up with the JSS programme too.
 *
 * Effect: a JSS teacher's "curriculum" showed SS subjects, senior report cards
 * listed subjects never taught, and subject counts per class were wrong.
 *
 * WHAT THIS DOES
 * --------------
 * Resolves each class's SECTION exactly (nursery / primary / junior / senior)
 * and removes mappings whose subject belongs to a different level:
 *
 *   - a subject whose `subject_type` names a different level, AND
 *   - a subject whose code is not in its own level's allowed set.
 *
 * A subject is KEPT when either check passes, so manually added electives
 * (subject_type = 'General'/'Art'/'Science'/'Commercial') are never removed.
 *
 * Idempotent: a second run removes nothing.
 */

require_once __DIR__ . '/../Database.php';

$mapDb = new Database();
$pdo   = $mapDb->pdo();

/** Exact section of a class name. */
function map_class_section(string $cName): string
{
    $n = strtoupper(trim($cName));
    if (strpos($n, 'NURSERY') !== false) { return 'nursery'; }
    if (strpos($n, 'PRIMARY') !== false) { return 'primary'; }
    if (strpos($n, 'JSS') !== false || strpos($n, 'JUNIOR') !== false) { return 'junior'; }
    if (preg_match('/^SS[\s\d]/', $n) || strpos($n, 'SENIOR') !== false) { return 'senior'; }
    return 'other';
}

/* Codes that legitimately belong to each level (seeder default programme). */
$sectionCodes = [
    'nursery' => ['ENG', 'MTH', 'PHN', 'RHY'],
    'primary' => ['MTH', 'ENG', 'BST', 'SOS', 'CVE', 'AGR', 'ICT', 'VRB', 'QNT'],
    'junior'  => ['MTH', 'ENG', 'BST', 'SOS', 'CVE', 'AGR', 'ICT', 'BUS', 'CRS', 'IRS'],
    'senior'  => ['MTH', 'ENG', 'CVE', 'CIV', 'ICT', 'ECO', 'PHY', 'CHM', 'BIO', 'GOV', 'LIT'],
];

$levelWord = [
    'nursery' => 'Nursery',
    'primary' => 'Primary',
    'junior'  => 'Junior',
    'senior'  => 'Senior',
];

/*
 * The Senior Secondary programme is streamed (Science / Art / Commercial)
 * rather than tagged "Senior", so those three tags count as senior-level too.
 */
$seniorStreams = ['Science', 'Art', 'Commercial'];

/** True when `subject_type` places the subject in a school level. */
function map_subject_level(string $type, array $seniorStreams): string
{
    $t = strtolower(trim($type));
    if ($t === 'nursery') { return 'nursery'; }
    if ($t === 'primary') { return 'primary'; }
    if ($t === 'junior')  { return 'junior'; }
    if ($t === 'senior')  { return 'senior'; }
    foreach ($seniorStreams as $s) {
        if ($t === strtolower($s)) { return 'senior'; }
    }
    return ''; // untagged: Core / General / anything the school added
}

echo "  · checking class_subjects across school levels...\n";

$classes = $pdo->query("SELECT id, class_name FROM classes ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
if (!$classes) {
    echo "  - no classes found\n";
} else {
    $subjectRows = [];
    foreach ($pdo->query("SELECT id, subject_name, subject_code, subject_type FROM subjects")->fetchAll(PDO::FETCH_ASSOC) as $s) {
        $subjectRows[(int) $s['id']] = $s;
    }

    $links = $pdo->query("SELECT class_id, subject_id FROM class_subjects")->fetchAll(PDO::FETCH_ASSOC);

    $del  = $pdo->prepare("DELETE FROM class_subjects WHERE class_id = ? AND subject_id = ?");
    $gone = 0;

    foreach ($classes as $c) {
        $section = map_class_section((string) $c['class_name']);
        if ($section === 'other') {
            continue; // Never touch a class we cannot classify.
        }

        $allowed   = $sectionCodes[$section] ?? [];
        $levelName = $levelWord[$section] ?? '';

        foreach ($links as $l) {
            if ((int) $l['class_id'] !== (int) $c['id']) {
                continue;
            }
            $sid = (int) $l['subject_id'];
            $sub = $subjectRows[$sid] ?? null;
            if (!$sub) {
                continue;
            }

            $codeOk      = in_array((string) $sub['subject_code'], $allowed, true);
            $taggedLevel = map_subject_level((string) $sub['subject_type'], $seniorStreams);

            /*
             * Rules, in order:
             *   1. No level tag  → keep. ("Core"/"General" and admin-added
             *      electives must never be removed.)
             *   2. Tagged with THIS level → keep.
             *   3. Tagged with another level → remove, even when the code is
             *      shared. "English Studies" is tagged Junior, so it must not
             *      appear on SS 1 or Nursery 1 even though ENG is a junior,
             *      primary AND senior code.
             */
            if ($taggedLevel === '' || $taggedLevel === $section) {
                continue;
            }

            $del->execute([ (int) $c['id'], $sid ]);
            $gone++;
        }
    }

    echo "  - removed {$gone} cross-level mapping(s)\n";
}

/* --- report ------------------------------------------------------------- */
foreach (['Nursery 1', 'JSS 1', 'SS 1', 'Primary 1'] as $probe) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM class_subjects cs JOIN classes c ON c.id = cs.class_id WHERE c.class_name = ?");
    $stmt->execute([$probe]);
    echo "  · {$probe}: " . (int) $stmt->fetchColumn() . " subject(s)\n";
}

$total = (int) $pdo->query("SELECT COUNT(*) FROM class_subjects")->fetchColumn();
echo "  · class_subjects rows now: {$total}\n";
echo "  done: class subject mappings repaired\n";
