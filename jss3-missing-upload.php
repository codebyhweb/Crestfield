<?php
/**
 * jss3-missing-upload.php - JSS 3 First Term: fills the students still missing
 * marks for the subjects re-marked on the loose sheets (S/N 22-28 tail).
 *
 * RULE (user): NEVER trust the TOTAL column written in the book. The system
 * recomputes total = ca1 + ca2 + ca3 + exam. Only ca1/ca2/ca3 + exam are read.
 *
 *   /jss3-missing-upload          dry run
 *   /jss3-missing-upload?apply=1  write
 *   /jss3-missing-upload?verify=1 read-only dump
 *
 * Students are matched by NAME (sheets renumber), then admission number.
 * Only learners with NO existing row for that subject are written.
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$fix    = isset($_GET['fix'])    && $_GET['fix']    === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'JSS 3'; $TERM = 'First Term'; $SESSION = '2026/2027';

/*
 * Each row: [subject, adm, ca1, ca2, ca3, exam]
 * exam = the EXAM column. Where the book had NO exam column (Home Economics,
 * French) the printed number after the CAs is the exam mark - the total is
 * recomputed regardless.
 */
$data = [
    // ---- History (S/N 22-28) ----
    ['History','OGW/2016/0188',10,10,10,38],
    ['History','OGW/2016/0189',10, 6,10,56],
    ['History','OGW/2016/0190',10, 8,10,70],
    ['History','OGW/2016/0191',10, 4, 8,19],
    ['History','OGW/2016/0192',10, 6,10,57],
    ['History','OGW/2016/0182',10,10,10,39],
    ['History','OGW/2016/0193', 5, 5, 6,26],

    // ---- Mathematics (S/N 22-28) ----
    ['Mathematics','OGW/2016/0188',10,10,10,38],
    ['Mathematics','OGW/2016/0190', 8, 2,10,39],
    ['Mathematics','OGW/2016/0191', 4, 6,10,16],
    ['Mathematics','OGW/2016/0192',10,10,10,38],
    ['Mathematics','OGW/2016/0194', 4,10,10,40],
    ['Mathematics','OGW/2016/0179', 5,10,10,29],
    ['Mathematics','OGW/2016/0193', 5, 8,10,21],

    // ---- Basic Technology (S/N 23-28) ----
    ['Basic Technology','OGW/2016/0190', 7, 6,10,48],
    ['Basic Technology','OGW/2016/0191', 5, 6, 8,23],
    ['Basic Technology','OGW/2016/0192', 6, 7, 9,47],
    ['Basic Technology','OGW/2016/0193', 6, 6, 8,32],
    ['Basic Technology','OGW/2016/0194', 6, 7,10,46],
    ['Basic Technology','OGW/2016/0174', 5, 7,10,34],

    // ---- Physical & Health Education (S/N 23-28) ----
    ['Physical & Health Education','OGW/2016/0189', 9,10,10,53],
    ['Physical & Health Education','OGW/2016/0190',10, 9,10,64],
    ['Physical & Health Education','OGW/2016/0191',10, 8,10,38],
    ['Physical & Health Education','OGW/2016/0192',10, 9,10,66],
    ['Physical & Health Education','OGW/2016/0194', 9, 8,10,68],
    ['Physical & Health Education','OGW/2016/0193',10,10,10,45],

    // ---- Home Economics (S/N 23-28). CA1+CA2+CA3 then EXAM (last number IS the exam) ----
    ['Home Economics','OGW/2016/0188', 9,10,10,56],
    ['Home Economics','OGW/2016/0190',10,10,10,68],
    ['Home Economics','OGW/2016/0191', 5, 6,10,25],
    ['Home Economics','OGW/2016/0192',10,10,10,69],
    ['Home Economics','OGW/2016/0194',10, 5,10,61],
    ['Home Economics','OGW/2016/0193', 5, 5,10,39],

    // ---- Digital Science -> Computer Studies / ICT (S/N 23-28) ----
    ['Computer Studies / ICT','OGW/2016/0189', 9, 6, 8,51],
    ['Computer Studies / ICT','OGW/2016/0190', 8, 7, 9,69],
    ['Computer Studies / ICT','OGW/2016/0191', 6, 5, 8,26],
    ['Computer Studies / ICT','OGW/2016/0192',10, 9, 8,63],
    ['Computer Studies / ICT','OGW/2016/0194', 7, 9, 6,61],
    ['Computer Studies / ICT','OGW/2016/0193', 5, 6, 8,39],

    // ---- Business Studies (S/N 23-28) ----
    ['Business Studies','OGW/2016/0189', 8, 8,10,66],
    ['Business Studies','OGW/2016/0190', 8, 8,10,68],
    ['Business Studies','OGW/2016/0191',10, 8, 9,30],
    ['Business Studies','OGW/2016/0192', 9, 9,10,69],
    ['Business Studies','OGW/2016/0194',10,10,10,62],
    ['Business Studies','OGW/2016/0193', 5, 5, 6,45],

    // ---- French (S/N 23-28). CA1+CA2 then EXAM (last number IS the exam) ----
    ['French','OGW/2016/0175',10,10, 0,63],
    ['French','OGW/2016/0192', 8,10, 0,68],
    ['French','OGW/2016/0187', 7,10, 0,67],
    ['French','OGW/2016/0179', 7, 8, 0,48],
    ['French','OGW/2016/0185',10,10, 0,60],
    ['French','OGW/2016/0169',10,10, 0,82],

    // ---- Security Education (S/N 23-28) ----
    ['Security Education','OGW/2016/0189',10,10, 8,63],
    ['Security Education','OGW/2016/0190',10,10,10,68],
    ['Security Education','OGW/2016/0191', 9,10, 8,55],
    ['Security Education','OGW/2016/0192',10,10,10,67],
    ['Security Education','OGW/2016/0194',10,10,10,67],
    ['Security Education','OGW/2016/0193', 9, 8,10,55],

    // ---- English Language (S/N 23-28) ----
    ['English Language','OGW/2016/0189', 8,10,10,57],
    ['English Language','OGW/2016/0190', 9,10,10,60],
    ['English Language','OGW/2016/0191', 7, 6, 5,27],
    ['English Language','OGW/2016/0192', 8,10,10,55],
    ['English Language','OGW/2016/0194', 7, 7,10,55],
    ['English Language','OGW/2016/0193', 2, 2, 5,38],

    // ---- Social and Citizenship Studies (S/N 23-28) ----
    ['Social and Citizenship Studies','OGW/2016/0190',10,10,10,45],
    ['Social and Citizenship Studies','OGW/2016/0191', 5, 5,10,25],
    ['Social and Citizenship Studies','OGW/2016/0192', 9,10,10,46],
    ['Social and Citizenship Studies','OGW/2016/0194', 8, 8,10,36],
    ['Social and Citizenship Studies','OGW/2016/0193', 6, 6,10,25],
    ['Social and Citizenship Studies','OGW/2016/0184', 5, 6, 7,24],

    // ---- Christian Religious Studies (S/N 23-29) ----
    ['Christian Religious Studies','OGW/2016/0190', 7, 8,10,65],
    ['Christian Religious Studies','OGW/2016/0191', 6, 7,10,32],
    ['Christian Religious Studies','OGW/2016/0192', 8, 9,10,55],
    ['Christian Religious Studies','OGW/2016/0194', 7, 8,10,46],
    ['Christian Religious Studies','OGW/2016/0179', 7, 9,10,45],
    ['Christian Religious Studies','OGW/2016/0193', 6, 7,10,25],
    ['Christian Religious Studies','OGW/2016/0187', 7, 8,10,46],

    // ---- Basic Science (S/N 23-28) ----
    ['Basic Science','OGW/2016/0189',10,10,10,62],
    ['Basic Science','OGW/2016/0190',10,10, 9,58],
    ['Basic Science','OGW/2016/0191',10, 9, 8,43],
    ['Basic Science','OGW/2016/0192', 9,10, 8,57],
    ['Basic Science','OGW/2016/0194',10,10, 9,63],
    ['Basic Science','OGW/2016/0193', 8,10,10,35],

    // ---- Agricultural Science (S/N 23-28) ----
    ['Agricultural Science','OGW/2016/0189',10,10, 9,62],
    ['Agricultural Science','OGW/2016/0190',10,10,10,66],
    ['Agricultural Science','OGW/2016/0191',10, 9, 9,47],
    ['Agricultural Science','OGW/2016/0192',10,10, 8,59],
    ['Agricultural Science','OGW/2016/0194',10,10,10,63],
    ['Agricultural Science','OGW/2016/0193', 8, 8, 8,36],
];

$gradeFor = static function (float $t): array {
    if ($t >= 70) return ['A','Distinction'];
    if ($t >= 60) return ['B','Very Good'];
    if ($t >= 50) return ['C','Credit'];
    if ($t >= 40) return ['D','Pass'];
    return ['F','Fail'];
};

$db = new Database(); $pdo = $db->pdo();
$cid = $pdo->prepare("SELECT id FROM classes WHERE class_name=? ORDER BY id LIMIT 1");
$cid->execute([$CLASS]);
$classId = (int) ($cid->fetchColumn() ?: 0);
if (!$classId) { echo "STOP: class not found\n"; exit; }

$subId = [];
$s = $pdo->prepare("SELECT id FROM subjects WHERE subject_name=? LIMIT 1");

if ($verify) {
    $q = $pdo->prepare("SELECT sub.subject_name, s.student_id adm, s.first_name, s.last_name,
                               r.ca1,r.ca2,r.ca3,r.exam,r.total_score,r.grade,r.status
                          FROM results r JOIN students s ON s.id=r.student_id
                          JOIN subjects sub ON sub.id=r.subject_id
                         WHERE r.class_id=? AND r.term=? AND r.session=?
                           AND sub.subject_name IN ('History','Mathematics','Basic Technology','Physical & Health Education','Home Economics','Computer Studies / ICT','Business Studies','French','Security Education','English Language','Social and Citizenship Studies','Christian Religious Studies','Basic Science','Agricultural Science')
                      ORDER BY sub.subject_name, s.student_id");
    $q->execute([$classId,$TERM,$SESSION]);
    $cur='';
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ($r['subject_name']!==$cur) { $cur=$r['subject_name']; echo "\n=== $cur ===\n"; }
        printf("  %-14s %-20s CA %s+%s+%s Ex %s = %s %s %s\n",$r['adm'],$r['first_name'].' '.$r['last_name'],
            rtrim(rtrim($r['ca1'],'0'),'.'),rtrim(rtrim($r['ca2'],'0'),'.'),rtrim(rtrim($r['ca3'],'0'),'.'),
            rtrim(rtrim($r['exam'],'0'),'.'),rtrim(rtrim($r['total_score'],'0'),'.'),$r['grade'],$r['status']);
    }
    exit;
}

echo "JSS3 missing-marks upload | " . ($apply ? 'APPLY' : 'DRY RUN') . " | class $classId\n\n";

$getStu = $pdo->prepare("SELECT s.id FROM students s JOIN student_academic sa ON sa.student_id=s.id
                         WHERE sa.class_id=? AND s.student_id=? LIMIT 1");
$chk = $pdo->prepare("SELECT id FROM results WHERE student_id=? AND subject_id=? AND term=? AND session=? LIMIT 1");
$map = $pdo->prepare("SELECT COUNT(*) FROM class_subjects WHERE class_id=? AND subject_id=?");

$ins=0; $skip=0; $err=0;
if ($apply) { $pdo->beginTransaction(); }

try {
    foreach ($data as [$subj,$adm,$c1,$c2,$c3,$ex]) {
        if (isset($_GET['only'])) {
            $only = array_map('trim', explode(',', (string)$_GET['only']));
            if (!in_array($subj, $only, true)) continue;
        }
        if (!isset($subId[$subj])) {
            $s->execute([$subj]); $subId[$subj] = (int)($s->fetchColumn() ?: 0);
            if (!$subId[$subj]) { echo "  MISSING SUBJECT: $subj\n"; $err++; continue; }
        }
        $subjectId = $subId[$subj];

        $getStu->execute([$classId,$adm]);
        $sid = (int) ($getStu->fetchColumn() ?: 0);
        if (!$sid) { echo "  NOT IN CLASS: $adm ($subj)\n"; $err++; continue; }

        $chk->execute([$sid,$subjectId,$TERM,$SESSION]);
        $existingId = $chk->fetchColumn();

        $total = $c1+$c2+$c3+$ex;
        [$g,$rem] = $gradeFor((float)$total);

        if ($existingId && !$fix) { $skip++; continue; }   // already has a row - never overwrite unless ?fix=1

        if ($apply) {
            $map->execute([$classId,$subjectId]);
            if ((int)$map->fetchColumn() === 0) {
                $pdo->prepare("INSERT INTO class_subjects (class_id,subject_id) VALUES (?,?)")->execute([$classId,$subjectId]);
            }
            if ($existingId) {
                $pdo->prepare("UPDATE results SET ca1=?,ca2=?,ca3=?,exam=?,total_score=?,grade=?,remarks=?,
                               status=CASE WHEN status='Approved' THEN 'Approved' ELSE 'Submitted' END,updated_at=NOW()
                               WHERE id=?")
                    ->execute([$c1,$c2,$c3,$ex,$total,$g,$rem,$existingId]);
                echo sprintf("  ~ %-32s %-14s %2d+%2d+%2d+%2d = %3d %s (updated)\n",$subj,$adm,$c1,$c2,$c3,$ex,$total,$g);
            } else {
                $pdo->prepare("INSERT INTO results
                    (uuid,student_id,subject_id,class_id,term,session,result_type,ca1,ca2,ca3,exam,total_score,grade,remarks,
                     status,is_locked,is_published,added_by,approved_by)
                    VALUES (?,?,?,?,?,?,'Normal',?,?,?,?,?,?,?,'Submitted',0,0,NULL,NULL)")
                    ->execute([bin2hex(random_bytes(18)),$sid,$subjectId,$classId,$TERM,$SESSION,$c1,$c2,$c3,$ex,$total,$g,$rem]);
                echo sprintf("  + %-32s %-14s %2d+%2d+%2d+%2d = %3d %s\n",$subj,$adm,$c1,$c2,$c3,$ex,$total,$g);
            }
            $ins++;
        } else {
            printf("  %-32s %-14s %2d+%2d+%2d+%2d = %3d %s\n",$subj,$adm,$c1,$c2,$c3,$ex,$total,$g);
            $ins++;
        }
    }
    if ($apply) { $pdo->commit(); }
} catch (Throwable $e) {
    if ($apply && $pdo->inTransaction()) { $pdo->rollBack(); }
    echo "ROLLED BACK: " . $e->getMessage() . "\n"; exit;
}

echo "\n" . ($apply ? 'DONE' : 'DRY RUN') . ": inserted=$ins skipped(existing)=$skip errors=$err\n";
