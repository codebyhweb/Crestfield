<?php
/**
 * jss2-ai-upload.php — one-off import of the JSS 2 "AI Digital Tech"
 * handwritten mark sheet into `results`.
 *
 *   /jss2-ai-upload                          dry run — creates/writes NOTHING
 *   /jss2-ai-upload?apply=1                  create subject, map to JSS 2, insert marks
 *
 * Access is keyed exactly like migrate.php / staff-setup.php:
 *   /jss2-ai-upload?key=<MIGRATE_KEY>
 *
 * WHY A ROOT FILE
 * ---------------
 * `/core/*` is blocked by BOTH `.htaccess` and `router.php`, so a job that
 * touches the database can only be reached from the web root (same reason
 * `migrate.php` and `staff-setup.php` live here).
 *
 * SAFETY
 * ------
 * - `MIGRATE_KEY` from `.env`, constant-time compare. No key set -> disabled.
 * - DRY RUN by default. Nothing is written until `apply=1`.
 * - Idempotent: the subject is found-or-created by name, the class mapping is
 *   INSERT-only-if-missing, and every mark row is looked up before insert.
 *   Re-running this file changes nothing.
 * - Learners are matched by ADMISSION NUMBER first (stable across databases),
 *   then by name, always scoped to JSS 2. A learner that cannot be resolved is
 *   reported and the whole run aborts BEFORE writing anything.
 * - Marks blank on the sheet are never converted into zero rows.
 * - Rows are written as `Submitted`, i.e. NOT visible to parents or learners
 *   until published from the scoresheet.
 *
 * REMOVE THIS FILE once the marks are imported.
 */

require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$GLOBALS['JSU_LOG'] = [];
$log = static function (string $line = '', string $tone = 'normal') {
    $GLOBALS['JSU_LOG'][] = [$line, $tone];
};

$render = static function (string $title, bool $ok = true) use (&$log) {
    echo "<!doctype html><html><head><meta charset=\"utf-8\"><title>" . htmlspecialchars($title) . "</title>";
    echo '<style>body{font:14px/1.55 ui-monospace,Menlo,Consolas,monospace;background:#f6f7f9;margin:0;padding:32px;}'
       . '.card{max-width:900px;margin:0 auto;background:#fff;border:1px solid #e3e7ec;border-radius:10px;overflow:hidden;}'
       . '.bar{padding:14px 20px;background:' . ($ok ? '#0b6b3a' : '#9a1c1c') . ';color:#fff;font-weight:700;}'
       . '.body{padding:20px;}pre{margin:0;white-space:pre-wrap;word-break:break-word;}'
       . '.err{color:#9a1c1c;font-weight:700}.ok{color:#0b6b3a;font-weight:700}.dim{color:#7b8794}'
       . '.hint{margin-top:18px;padding:12px 14px;background:#fffbe6;border:1px solid #f0e0a0;border-radius:8px;font-size:13px;}'
       . '</style></head><body><div class="card"><div class="bar">' . htmlspecialchars($title) . '</div><div class="body"><pre>';
    foreach ($GLOBALS['JSU_LOG'] as [$line, $tone]) {
        $cls = $tone === 'error' ? 'err' : ($tone === 'ok' ? 'ok' : ($tone === 'dim' ? 'dim' : ''));
        echo $cls ? '<span class="' . $cls . '">' . htmlspecialchars($line) . '</span>' . "\n" : htmlspecialchars($line) . "\n";
    }
    echo '</pre></div></div></body></html>';
};

/* ------------------------------------------------------------------ */
/* Guard                                                              */
/* ------------------------------------------------------------------ */
$expected = (string) env('MIGRATE_KEY', '');
$supplied = (string) ($_GET['key'] ?? '');

if ($expected === '') {
    http_response_code(403);
    $log('403 - this import is DISABLED because MIGRATE_KEY is empty in .env.');
    $log('Set MIGRATE_KEY (the same value migrate.php uses), then retry with ?key=<value>.', 'dim');
    $render('Disabled');
    exit;
}
if (!hash_equals($expected, $supplied)) {
    http_response_code(403);
    $log('403 Forbidden - wrong or missing ?key=.');
    $render('Forbidden', false);
    exit;
}

$apply = isset($_GET['apply']) && (string) $_GET['apply'] === '1';

/*
 * ?verify=1 — READ-ONLY. Reports what is actually stored for this subject so
 * the import can be checked from the outside without an admin login.
 */
if (isset($_GET['verify']) && (string) $_GET['verify'] === '1') {
    $SUBJECT = 'AI Digital Tech';
    $CLASS   = 'JSS 2';
    $TERM    = 'First Term';
    $SESSION = '2026/2027';

    $db  = new Database();
    $pdo = $db->pdo();

    $cid = $pdo->prepare("SELECT id FROM classes WHERE class_name = ? ORDER BY id LIMIT 1");
    $cid->execute([$CLASS]);
    $classId = (int) ($cid->fetchColumn() ?: 0);

    $sid = $pdo->prepare("SELECT id FROM subjects WHERE subject_name = ? LIMIT 1");
    $sid->execute([$SUBJECT]);
    $subjectId = (int) ($sid->fetchColumn() ?: 0);

    $log('VERIFY (read-only)  |  ' . $CLASS . '  |  ' . $SUBJECT . '  |  ' . $TERM . ' ' . $SESSION);
    $log('Class id: ' . $classId . '   Subject id: ' . $subjectId);
    $log();

    if (!$classId || !$subjectId) {
        $log('Subject or class not found - nothing was imported.', 'error');
        $render('Verify', false);
        exit;
    }

    $q = $pdo->prepare(
        "SELECT r.id, r.student_id, s.student_id AS adm, s.first_name, s.last_name,
                r.ca1, r.ca2, r.ca3, r.exam, r.total_score, r.grade, r.status
           FROM results r
           JOIN students s ON s.id = r.student_id
          WHERE r.class_id = ? AND r.subject_id = ? AND r.term = ? AND r.session = ?
       ORDER BY s.student_id"
    );
    $q->execute([$classId, $subjectId, $TERM, $SESSION]);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);

    $sum = 0.0;
    foreach ($rows as $r) {
        $sum += (float) $r['total_score'];
        $computed = (float) $r['ca1'] + (float) $r['ca2'] + (float) $r['ca3'] + (float) $r['exam'];
        $flag = abs($computed - (float) $r['total_score']) > 0.01 ? '  <-- TOTAL MISMATCH' : '';
        $log(sprintf('  #%-4d %-13s %-22s CA %4.1f+%4.1f+%4.1f  Exam %5.1f = %5.1f  %-2s  %-9s%s',
            $r['student_id'], $r['adm'], $r['first_name'] . ' ' . $r['last_name'],
            $r['ca1'], $r['ca2'], $r['ca3'], $r['exam'], $r['total_score'],
            $r['grade'], $r['status'], $flag), $flag ? 'error' : 'normal');
    }

    $log();
    $log('Stored rows : ' . count($rows), 'ok');
    $log('Sum of totals: ' . $sum);
    $log('Mean         : ' . (count($rows) ? round($sum / count($rows), 1) : 0));

    $dup = $pdo->prepare(
        "SELECT COUNT(*) FROM (SELECT student_id FROM results
            WHERE class_id = ? AND subject_id = ? AND term = ? AND session = ?
            GROUP BY student_id HAVING COUNT(*) > 1) d"
    );
    $dup->execute([$classId, $subjectId, $TERM, $SESSION]);
    $log('Duplicate learners: ' . $dup->fetchColumn(), (int) $dup->fetchColumn() ? 'error' : 'ok');

    $render('Verify');
    exit;
}

/* ------------------------------------------------------------------ */
/* The sheet                                                          */
/* ------------------------------------------------------------------ */
$SUBJECT  = 'AI Digital Tech';
$CODE     = 'AIDT';
$CLASS    = 'JSS 2';
$TERM     = 'First Term';
$SESSION  = '2026/2027';

/*
 * [admission number, first name, last name, CA1, CA2, Exam]
 * A null score triple means the row was left blank on the sheet.
 *
 * total_score and grade are RECOMPUTED here, never copied from the sheet: the
 * sheet's own TOTAL column is wrong on several rows (e.g. S/N 11 is written 55
 * but 5 + 8 + 7 + 35 = 48).
 */
$rows = [
    ['OGW/2017/0138', 'Memunat',   'Abdulrahman',   7,  8, 42],
    ['OGW/2017/0139', 'Praise',    'Abel',          5,  8, 27],
    ['OGW/2017/0140', 'Bliss',     'Achuja',        5,  7, 30],
    ['OGW/2017/0141', 'Gbemisola', 'Agboola',       5,  8, 53],
    ['OGW/2017/0142', 'Destiny',   'Agim',          7,  8, 29],
    ['OGW/2017/0143', 'Salvation', 'Agogo',      null, null, null],
    ['OGW/2017/0144', 'Amatullah', 'Aliyu',         7,  5, 40],
    ['OGW/2017/0145', 'Precious',  'Awosika',    null, null, null],
    ['OGW/2017/0163', 'Sarah',     'Angwe',      null, null, null],
    ['OGW/2017/0146', 'Usha',      'Benjamin',      5,  7, 37],
    ['OGW/2017/0147', 'Nathan',    'Chiemeka',      5,  8, 35],
    ['OGW/2017/0148', 'Praise',    'Dantani',       7,  8, 52],
    ['OGW/2017/0149', 'Victory',   'Dauda',         5,  7, 44],
    ['OGW/2017/0150', 'Sozo',      'Ebohon',        5,  8, 27],
    ['OGW/2017/0151', 'Esther',    'Gbadamosi',     8,  5, 24],
    ['OGW/2017/0152', 'Frank',     'Godwin',     null, null, null],
    ['OGW/2017/0165', 'Godwin',    'Lawrence',      7,  8, 19],
    ['OGW/2017/0153', 'Victor',    'Mba',           7,  8, 33],
    ['OGW/2017/0154', 'Emmanuel',  'Mfo',           7,  8, 30],
    ['OGW/2017/0164', 'Ehud',      'Nyinonyo',      7,  8, 24],
    ['OGW/2017/0156', 'Marvelous', 'Okpe',          7,  8, 38],
    ['OGW/2017/0157', 'Emmanuel',  'Oladipo',       7,  8, 41],
    ['OGW/2017/0158', 'Perpetual', 'Patrick',       7,  8, 25],
    ['OGW/2017/0159', 'Glory',     'Samson',     null, null, null],
    ['OGW/2017/0160', 'Tosam',     'Samson',        8,  7, 46],
    ['OGW/2017/0161', 'Adaora',    'Ugele',         7,  5, 39],
    ['OGW/2017/0166', 'Favour',    'Unande',        8,  7, 51],
    ['OGW/2017/0162', 'Blessing',  'Zuamo',         7,  8, 38],
    ['OGW/2017/0155', 'Abdulgafar','Mudi',       null, null, null],
];

/* ------------------------------------------------------------------ */
/* Grade scale (mirrors AssessmentScheme::gradeFor)                   */
/* ------------------------------------------------------------------ */
$gradeFor = static function (float $t): array {
    if ($t >= 70) return ['A', 'Distinction'];
    if ($t >= 60) return ['B', 'Very Good'];
    if ($t >= 50) return ['C', 'Credit'];
    if ($t >= 40) return ['D', 'Pass'];
    return ['F', 'Fail'];
};

$log('JSS 2  |  ' . $SUBJECT . '  |  ' . $TERM . ' ' . $SESSION);
$log('Mode: ' . ($apply ? 'APPLY - writes to the database' : 'DRY RUN - writes nothing'), $apply ? 'error' : 'ok');
$log();

$db  = new Database();
$pdo = $db->pdo();

/* ------------------------------------------------------------------ */
/* 1. The class                                                       */
/* ------------------------------------------------------------------ */
$cls = $pdo->prepare("SELECT id, test_max, exam_max FROM classes WHERE class_name = ? ORDER BY id LIMIT 1");
$cls->execute([$CLASS]);
$classRow = $cls->fetch(PDO::FETCH_ASSOC);

if (!$classRow) {
    $log('STOP: no class named ' . $CLASS . ' in this database.', 'error');
    $render('Stopped', false);
    exit;
}
$classId = (int) $classRow['id'];
$log('Class: ' . $CLASS . ' (id ' . $classId . ')');
$log('Ceiling: tests ' . ($classRow['test_max'] ?? '?') . ' / exam ' . ($classRow['exam_max'] ?? '?'));

/* ------------------------------------------------------------------ */
/* 2. The subject: find or create, then map to the class              */
/* ------------------------------------------------------------------ */
$find = $pdo->prepare("SELECT id FROM subjects WHERE subject_name = ? LIMIT 1");
$find->execute([$SUBJECT]);
$subjectId = (int) ($find->fetchColumn() ?: 0);

if ($subjectId === 0) {
    $log('Subject: ' . $SUBJECT . ' does NOT exist -> ' . ($apply ? 'will be created' : 'would be created'));
    if ($apply) {
        $pdo->prepare(
            "INSERT INTO subjects (uuid, subject_name, subject_code, category, subject_type,
                                   pass_mark, max_score, include_in_gpa, is_practical)
             VALUES (?, ?, ?, 'Core', 'General', 40, 100, 1, 0)"
        )->execute([bin2hex(random_bytes(18)), $SUBJECT, $CODE]);
        $subjectId = (int) $pdo->lastInsertId();
        $log('          created with id ' . $subjectId, 'ok');
    }
} else {
    $log('Subject: ' . $SUBJECT . ' exists (id ' . $subjectId . ')');
}

if ($apply && $subjectId > 0) {
    $map = $pdo->prepare("SELECT COUNT(*) FROM class_subjects WHERE class_id = ? AND subject_id = ?");
    $map->execute([$classId, $subjectId]);
    if ((int) $map->fetchColumn() === 0) {
        $pdo->prepare("INSERT INTO class_subjects (class_id, subject_id) VALUES (?, ?)")
            ->execute([$classId, $subjectId]);
        $log('          mapped to ' . $CLASS, 'ok');
    } else {
        $log('          already mapped to ' . $CLASS);
    }
} else {
    $log('          mapping: would be ensured', 'dim');
}

/* ------------------------------------------------------------------ */
/* 3. Resolve every row to one learner of this class                  */
/* ------------------------------------------------------------------ */
$norm  = static fn($s) => strtolower(preg_replace('/[^a-z]/i', '', (string) $s));
$admit = static fn($s) => strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $s));

$rost = $pdo->prepare(
    "SELECT s.id, s.student_id, s.first_name, s.last_name
       FROM students s
       JOIN student_academic sa ON sa.student_id = s.id
      WHERE sa.class_id = ?
   ORDER BY s.id"
);
$rost->execute([$classId]);
$roster = $rost->fetchAll(PDO::FETCH_ASSOC);

if (!$roster) {
    $log('');
    $log('STOP: no learners found in ' . $CLASS . '. Nothing written.', 'error');
    $render('Stopped', false);
    exit;
}
$log('Roster: ' . count($roster) . ' learner(s) in ' . $CLASS);

$byAdmit = [];
$byName  = [];
foreach ($roster as $r) {
    $byAdmit[$admit($r['student_id'])][] = $r;
    $byName[$norm($r['first_name'])][]   = $r;
}

$log();
$log('------------------------------------------------------------', 'dim');
$log('Row-by-row resolution');
$log('------------------------------------------------------------', 'dim');

$resolved = [];
$used     = [];
$problems = [];

foreach ($rows as $i => [$adm, $first, $last, $ca1, $ca2, $exam]) {
    $sn = $i + 1;
    $cands = array_values(array_filter($byAdmit[$admit($adm)] ?? [], static fn($r) => !isset($used[$r['id']])));

    if (!$cands) {
        $cands = array_values(array_filter($byName[$norm($first)] ?? [], static fn($r) => !isset($used[$r['id']])));
        if (count($cands) > 1) {
            $cands = array_values(array_filter($cands, static fn($r) => $norm($r['last_name']) === $norm($last)));
        }
    }

    if (count($cands) !== 1) {
        $problems[] = sprintf('S/N %2d %-22s -> %d match(es) in %s', $sn, "$first $last", count($cands), $CLASS);
        continue;
    }

    $learner = $cands[0];
    $resolved[$sn] = $learner;
    $used[$learner['id']] = true;

    $blank = ($ca1 === null && $ca2 === null && $exam === null);

    $name = $learner['first_name'] . ' ' . $learner['last_name'];

    if ($blank) {
        $log(sprintf('  S/N %2d  #%-4d %-13s %-22s  [blank on sheet - skipped]',
            $sn, $learner['id'], $learner['student_id'], $name), 'dim');
    } else {
        $total = (int) $ca1 + (int) $ca2 + (int) $exam;
        [$g] = $gradeFor((float) $total);
        $log(sprintf('  S/N %2d  #%-4d %-13s %-22s  CA %2d + %2d, Exam %2d -> %3d  %s',
            $sn, $learner['id'], $learner['student_id'], $name, $ca1, $ca2, $exam, $total, $g));
    }
}

if ($problems) {
    $log();
    $log('STOP - these sheet rows could not be matched to exactly one learner in ' . $CLASS . ':', 'error');
    foreach ($problems as $p) { $log('  - ' . $p, 'error'); }
    $log();
    $log('Nothing was written. Check that these learners are enrolled in ' . $CLASS, 'dim');
    $log('(Manage -> Students, or the class roster) and re-run.', 'dim');
    $render('Stopped', false);
    exit;
}

$log();
$log('All ' . count($rows) . ' sheet rows resolved.', 'ok');

/* ------------------------------------------------------------------ */
/* 4. Write                                                           */
/* ------------------------------------------------------------------ */
$inserted = 0; $updated = 0; $skipped = 0;
$chk = $pdo->prepare(
    "SELECT id FROM results WHERE student_id = ? AND subject_id = ? AND term = ? AND session = ? LIMIT 1"
);

if ($apply && $subjectId > 0) {
    $pdo->beginTransaction();
}

try {
    foreach ($rows as $i => [, , , $ca1, $ca2, $exam]) {
        $sn = $i + 1;

        if ($ca1 === null && $ca2 === null && $exam === null) {
            $skipped++;
            continue;
        }

        $learner = $resolved[$sn];
        $sid     = (int) $learner['id'];
        $a = (float) $ca1; $b = (float) $ca2; $e = (float) $exam;
        $total = round($a + $b + $e, 2);

        if ($a > 20 || $b > 20 || $e > 60) {
            throw new RuntimeException("S/N $sn has a mark above the class ceiling");
        }

        [$grade, $remarks] = $gradeFor($total);

        if (!$apply) { $inserted++; continue; }

        $chk->execute([$sid, $subjectId, $TERM, $SESSION]);
        $existing = $chk->fetchColumn();

        if ($existing) {
            $pdo->prepare(
                "UPDATE results
                    SET class_id = ?, ca1 = ?, ca2 = ?, ca3 = 0, exam = ?, total_score = ?, grade = ?, remarks = ?,
                        status = CASE WHEN status = 'Approved' THEN 'Approved' ELSE 'Submitted' END,
                        updated_at = NOW()
                  WHERE id = ?"
            )->execute([$classId, $a, $b, $e, $total, $grade, $remarks, $existing]);
            $updated++;
        } else {
            $pdo->prepare(
                "INSERT INTO results
                    (uuid, student_id, subject_id, class_id, term, session, result_type,
                     ca1, ca2, ca3, exam, total_score, grade, remarks,
                     status, is_locked, is_published, added_by, approved_by)
                 VALUES (?, ?, ?, ?, ?, ?, 'Normal', ?, ?, 0, ?, ?, ?, ?, 'Submitted', 0, 0, NULL, NULL)"
            )->execute([
                bin2hex(random_bytes(18)), $sid, $subjectId, $classId, $TERM, $SESSION,
                $a, $b, $e, $total, $grade, $remarks,
            ]);
            $inserted++;
        }
    }

    if ($apply && $pdo->inTransaction()) { $pdo->commit(); }
} catch (Throwable $ex) {
    if ($apply && $pdo->inTransaction()) { $pdo->rollBack(); }
    $log();
    $log('ROLLED BACK - nothing was saved.', 'error');
    $log('Reason: ' . $ex->getMessage(), 'error');
    $render('Failed', false);
    exit;
}

$log();
$log('------------------------------------------------------------', 'dim');
if ($apply) {
    $log('DONE. inserted=' . $inserted . '  updated=' . $updated . '  skipped(blank)=' . $skipped, 'ok');
    $log();
    $log('All rows are status Submitted - publish them from the JSS 2', 'dim');
    $log('scoresheet when you are ready for families to see them.', 'dim');
} else {
    $log('DRY RUN COMPLETE. ' . $inserted . ' mark row(s) would be written, ' . $skipped . ' blank row(s) skipped.', 'ok');
    $log('Nothing was changed. Re-open with &apply=1 to save.', 'dim');
}
$log('------------------------------------------------------------', 'dim');
$log();
$log('Delete jss2-ai-upload.php once the marks are in.', 'dim');
$render($apply ? 'Import complete' : 'Dry run complete');
