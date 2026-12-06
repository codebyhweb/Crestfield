<?php
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';

header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply = isset($_GET['apply']) && $_GET['apply'] === '1';

$CLASS   = 'JSS 2';
$TERM    = 'First Term';
$SESSION = '2026/2027';

$data = [
    ['Business Studies', 'OGW/2017/0157', 'Emmanuel',  'Oladipo', 6, 8, 10, 60],
    ['Business Studies', 'OGW/2017/0158', 'Perpetual', 'Patrick', 6, 8, 10, 54],
    ['Business Studies', 'OGW/2017/0159', 'Glory',     'Samson',  4, 10, 10, 47],
    ['Business Studies', 'OGW/2017/0160', 'Tosam',     'Samson',  6, 8, 10, 63],
    ['Business Studies', 'OGW/2017/0161', 'Adaora',    'Ugele',   6, 8, 8,  62],
    ['Business Studies', 'OGW/2017/0166', 'Favour',    'Unande',  8, 8, 10, 68],
    ['Business Studies', 'OGW/2017/0162', 'Blessing',  'Zuamo',   6, 8, 10, 58],

    ['Home Economics', 'OGW/2017/0157', 'Emmanuel',  'Oladipo', 5, 8, 10, 60],
    ['Home Economics', 'OGW/2017/0158', 'Perpetual', 'Patrick', 6, 8, 10, 53],
    ['Home Economics', 'OGW/2017/0159', 'Glory',     'Samson',  6, 9, 10, 58],
    ['Home Economics', 'OGW/2017/0160', 'Tosam',     'Samson',  7, 9, 10, 68],
    ['Home Economics', 'OGW/2017/0161', 'Adaora',    'Ugele',   7, 9, 10, 57],
    ['Home Economics', 'OGW/2017/0166', 'Favour',    'Unande',  6, 8, 10, 59],
    ['Home Economics', 'OGW/2017/0162', 'Blessing',  'Zuamo',   6, 8, 10, 59],

    ['Mathematics', 'OGW/2017/0160', 'Tosam',    'Samson',   8, 9, 10, 61],
    ['Mathematics', 'OGW/2017/0161', 'Adaora',   'Ugele',    8, 9, 10, 55],
    ['Mathematics', 'OGW/2017/0162', 'Blessing', 'Zuamo',    7, 7, 10, 21],
    ['Mathematics', 'OGW/2017/0163', 'Sarah',    'Angwe',    9, 8, 10, 11],
    ['Mathematics', 'OGW/2017/0164', 'Ehud',     'Nyinonyo', 6, 5, 10, 14],
    ['Mathematics', 'OGW/2017/0165', 'Godwin',   'Lawrence', 7, 8, 10, 30],
    ['Mathematics', 'OGW/2017/0166', 'Favour',   'Unande',   5, 7, 10, 27],

    ['Christian Religious Studies', 'OGW/2017/0160', 'Tosam',    'Samson',   8, 9, 10, 62],
    ['Christian Religious Studies', 'OGW/2017/0161', 'Adaora',   'Ugele',    9, 9, 10, 65],
    ['Christian Religious Studies', 'OGW/2017/0162', 'Blessing', 'Zuamo',    6, 8, 10, 59],
    ['Christian Religious Studies', 'OGW/2017/0163', 'Sarah',    'Angwe',    5, 7, 10, 43],
    ['Christian Religious Studies', 'OGW/2017/0164', 'Ehud',     'Nyinonyo', 6, 7, 10, 45],
    ['Christian Religious Studies', 'OGW/2017/0165', 'Godwin',   'Lawrence', 7, 8, 10, 58],
    ['Christian Religious Studies', 'OGW/2017/0166', 'Favour',   'Unande',   6, 7, 10, 42],
];

$gradeFor = static function (float $t): array {
    if ($t >= 70) return ['A', 'Distinction'];
    if ($t >= 60) return ['B', 'Very Good'];
    if ($t >= 50) return ['C', 'Credit'];
    if ($t >= 40) return ['D', 'Pass'];
    return ['F', 'Fail'];
};

$pdo = (new Database())->pdo();

$q = $pdo->prepare("SELECT id FROM classes WHERE class_name = ? ORDER BY id LIMIT 1");
$q->execute([$CLASS]);
$classId = (int) ($q->fetchColumn() ?: 0);
if (!$classId) { echo "NO CLASS $CLASS\n"; exit; }

echo ($apply ? "APPLYING" : "DRY RUN") . " - $CLASS $TERM $SESSION (class $classId)\n\n";

$findSub = $pdo->prepare("SELECT id FROM subjects WHERE subject_name = ? LIMIT 1");
$findStu = $pdo->prepare("SELECT s.id FROM students s JOIN student_academic sa ON sa.student_id=s.id
                          WHERE sa.class_id=? AND s.student_id=? LIMIT 1");
$chk     = $pdo->prepare("SELECT id FROM results WHERE student_id=? AND subject_id=? AND term=? AND session=? LIMIT 1");

$ins = 0; $upd = 0; $err = 0;

if ($apply) { $pdo->beginTransaction(); }

foreach ($data as [$subj, $adm, $fn, $ln, $c1, $c2, $c3, $ex]) {
    $findSub->execute([$subj]);
    $subjectId = (int) ($findSub->fetchColumn() ?: 0);
    if (!$subjectId) { echo "  NO SUBJECT: $subj\n"; $err++; continue; }

    $findStu->execute([$classId, $adm]);
    $sid = (int) ($findStu->fetchColumn() ?: 0);
    if (!$sid) { echo "  NOT IN CLASS: $adm $fn $ln\n"; $err++; continue; }

    $total = $c1 + $c2 + $c3 + $ex;
    [$g, $rem] = $gradeFor((float) $total);

    echo sprintf("  %-28s %-20s %2d+%2d+%2d+%2d = %3d %s\n", $subj, "$fn $ln", $c1, $c2, $c3, $ex, $total, $g);

    if (!$apply) { $ins++; continue; }

    $chk->execute([$sid, $subjectId, $TERM, $SESSION]);
    $rid = $chk->fetchColumn();

    if ($rid) {
        $pdo->prepare("UPDATE results SET class_id=?,ca1=?,ca2=?,ca3=?,exam=?,total_score=?,grade=?,remarks=?,
                       status=CASE WHEN status='Approved' THEN 'Approved' ELSE 'Submitted' END,updated_at=NOW()
                       WHERE id=?")->execute([$classId, $c1, $c2, $c3, $ex, $total, $g, $rem, $rid]);
        $upd++;
    } else {
        $pdo->prepare("INSERT INTO results
            (uuid,student_id,subject_id,class_id,term,session,result_type,ca1,ca2,ca3,exam,total_score,grade,remarks,
             status,is_locked,is_published,added_by,approved_by)
            VALUES (?,?,?,?,?,?,'Normal',?,?,?,?,?,?,?,'Submitted',0,0,NULL,NULL)")
            ->execute([bin2hex(random_bytes(18)), $sid, $subjectId, $classId, $TERM, $SESSION,
                       $c1, $c2, $c3, $ex, $total, $g, $rem]);
        $ins++;
    }
}

if ($apply) { $pdo->commit(); }

echo "\n" . ($apply ? 'DONE' : 'DRY RUN') . ": inserted=$ins updated=$upd errors=$err\n";
