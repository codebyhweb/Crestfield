<?php
/**
 * jss3-upload1.php - JSS 3 First Term: Mathematics, CRS, Home Economics,
 * History, Business Studies, Basic Science.
 * CA = ca1+ca2+ca3; total = sum; book TOTAL ignored.
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';

header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply = isset($_GET['apply']) && $_GET['apply'] === '1';
$CLASS = 'JSS 3'; $TERM = 'First Term'; $SESSION = '2026/2027';

// [subject, adm, ca1, ca2, ca3, exam]
$data = [
    // Mathematics
    ['Mathematics','OGW/2016/0167',10,10,10,44],
    ['Mathematics','OGW/2016/0168',10,10,10,43],
    ['Mathematics','OGW/2016/0169',10,10,10,35],
    ['Mathematics','OGW/2016/0170',8,10,10,33],
    ['Mathematics','OGW/2016/0171',10,10,10,41],
    ['Mathematics','OGW/2016/0172',10,9,10,36],
    ['Mathematics','OGW/2016/0173',6,2,10,50],
    ['Mathematics','OGW/2016/0174',10,10,10,47],
    ['Mathematics','OGW/2016/0175',10,10,10,39],
    ['Mathematics','OGW/2016/0176',8,2,9,17],
    ['Mathematics','OGW/2016/0177',10,10,10,47],
    ['Mathematics','OGW/2016/0178',10,10,7,28],
    ['Mathematics','OGW/2016/0179',5,10,10,29],
    ['Mathematics','OGW/2016/0180',10,10,10,42],
    ['Mathematics','OGW/2016/0181',10,10,10,43],
    ['Mathematics','OGW/2016/0182',10,10,10,29],
    ['Mathematics','OGW/2016/0183',10,10,10,20],
    ['Mathematics','OGW/2016/0184',8,6,10,25],
    ['Mathematics','OGW/2016/0185',10,10,10,50],
    ['Mathematics','OGW/2016/0186',5,10,10,23],
    ['Mathematics','OGW/2016/0187',10,10,7,29],
    ['Mathematics','OGW/2016/0189',10,10,10,52],

    // Christian Religious Studies
    ['Christian Religious Studies','OGW/2016/0169',5,6,10,43],
    ['Christian Religious Studies','OGW/2016/0170',6,7,10,45],
    ['Christian Religious Studies','OGW/2016/0171',8,7,10,20],
    ['Christian Religious Studies','OGW/2016/0172',7,6,10,40],
    ['Christian Religious Studies','OGW/2016/0173',8,10,10,41],
    ['Christian Religious Studies','OGW/2016/0174',7,8,10,47],
    ['Christian Religious Studies','OGW/2016/0175',7,9,10,41],
    ['Christian Religious Studies','OGW/2016/0176',7,9,10,19],
    ['Christian Religious Studies','OGW/2016/0177',6,8,10,29],
    ['Christian Religious Studies','OGW/2016/0178',7,8,10,24],
    ['Christian Religious Studies','OGW/2016/0179',8,9,10,45],
    ['Christian Religious Studies','OGW/2016/0180',7,6,10,27],
    ['Christian Religious Studies','OGW/2016/0181',9,10,10,50],
    ['Christian Religious Studies','OGW/2016/0185',9,10,10,43],
    ['Christian Religious Studies','OGW/2016/0186',8,9,10,41],
    ['Christian Religious Studies','OGW/2016/0189',8,9,10,42],
    ['Christian Religious Studies','OGW/2016/0188',7,8,10,39],

    // Home Economics
    ['Home Economics','OGW/2016/0167',8,10,10,54],
    ['Home Economics','OGW/2016/0168',8,10,10,22],
    ['Home Economics','OGW/2016/0169',10,10,10,69],
    ['Home Economics','OGW/2016/0170',8,10,10,50],
    ['Home Economics','OGW/2016/0171',7,10,10,34],
    ['Home Economics','OGW/2016/0172',10,10,10,65],
    ['Home Economics','OGW/2016/0173',7,5,9,48],
    ['Home Economics','OGW/2016/0174',10,10,10,66],
    ['Home Economics','OGW/2016/0175',9,10,10,59],
    ['Home Economics','OGW/2016/0176',6,5,5,28],
    ['Home Economics','OGW/2016/0177',10,10,10,45],
    ['Home Economics','OGW/2016/0179',7,10,10,48],
    ['Home Economics','OGW/2016/0180',7,10,10,48],
    ['Home Economics','OGW/2016/0182',7,10,10,52],
    ['Home Economics','OGW/2016/0183',7,10,10,25],
    ['Home Economics','OGW/2016/0184',6,10,9,59],
    ['Home Economics','OGW/2016/0185',10,6,10,57],
    ['Home Economics','OGW/2016/0186',7,10,10,47],
    ['Home Economics','OGW/2016/0187',10,10,10,66],
    ['Home Economics','OGW/2016/0189',10,10,10,67],

    // History
    ['History','OGW/2016/0167',10,10,10,28],
    ['History','OGW/2016/0168',10,10,10,28],
    ['History','OGW/2016/0169',10,10,10,55],
    ['History','OGW/2016/0170',10,8,10,40],
    ['History','OGW/2016/0171',8,10,10,41],
    ['History','OGW/2016/0172',10,10,10,49],
    ['History','OGW/2016/0173',6,5,8,42],
    ['History','OGW/2016/0174',10,10,10,84],
    ['History','OGW/2016/0175',10,6,10,51],
    ['History','OGW/2016/0176',5,5,4,28],
    ['History','OGW/2016/0177',10,10,10,44],
    ['History','OGW/2016/0194',10,10,10,63],
    ['History','OGW/2016/0178',10,5,10,25],
    ['History','OGW/2016/0180',10,10,10,28],
    ['History','OGW/2016/0179',10,10,10,31],
    ['History','OGW/2016/0181',10,6,10,54],
    ['History','OGW/2016/0183',10,6,10,45],
    ['History','OGW/2016/0184',6,6,10,29],
    ['History','OGW/2016/0185',5,6,10,41],
    ['History','OGW/2016/0186',10,4,10,39],
    ['History','OGW/2016/0187',10,6,10,63],
    ['History','OGW/2016/0188',6,6,10,50],

    // Business Studies
    ['Business Studies','OGW/2016/0167',8,8,10,57],
    ['Business Studies','OGW/2016/0168',8,8,10,68],
    ['Business Studies','OGW/2016/0170',6,6,10,41],
    ['Business Studies','OGW/2016/0171',7,7,10,32],
    ['Business Studies','OGW/2016/0172',9,9,10,57],
    ['Business Studies','OGW/2016/0173',6,7,10,57],
    ['Business Studies','OGW/2016/0174',8,8,10,69],
    ['Business Studies','OGW/2016/0175',9,9,10,57],
    ['Business Studies','OGW/2016/0176',6,6,8,20],
    ['Business Studies','OGW/2016/0177',7,7,10,58],
    ['Business Studies','OGW/2016/0178',8,8,10,53],
    ['Business Studies','OGW/2016/0179',7,7,10,52],
    ['Business Studies','OGW/2016/0180',7,7,10,59],
    ['Business Studies','OGW/2016/0181',9,9,10,67],
    ['Business Studies','OGW/2016/0182',8,8,10,43],
    ['Business Studies','OGW/2016/0183',7,7,10,45],
    ['Business Studies','OGW/2016/0184',7,7,10,25],
    ['Business Studies','OGW/2016/0185',9,9,10,68],
    ['Business Studies','OGW/2016/0186',7,7,10,52],
    ['Business Studies','OGW/2016/0187',9,9,10,69],
    ['Business Studies','OGW/2016/0188',8,8,10,54],
    ['Business Studies','OGW/2016/0169',10,10,10,69],

    // Basic Science
    ['Basic Science','OGW/2016/0167',10,10,9,57],
    ['Basic Science','OGW/2016/0168',10,10,10,51],
    ['Basic Science','OGW/2016/0169',10,10,10,57],
    ['Basic Science','OGW/2016/0170',7,9,10,61],
    ['Basic Science','OGW/2016/0171',8,10,8,55],
    ['Basic Science','OGW/2016/0172',10,10,10,58],
    ['Basic Science','OGW/2016/0173',10,10,7,56],
    ['Basic Science','OGW/2016/0174',10,10,10,55],
    ['Basic Science','OGW/2016/0175',10,10,10,53],
    ['Basic Science','OGW/2016/0176',8,9,9,35],
    ['Basic Science','OGW/2016/0177',10,10,9,55],
    ['Basic Science','OGW/2016/0178',10,10,8,56],
    ['Basic Science','OGW/2016/0180',10,10,10,50],
    ['Basic Science','OGW/2016/0179',8,10,7,52],
    ['Basic Science','OGW/2016/0181',10,10,10,62],
    ['Basic Science','OGW/2016/0182',10,10,8,40],
    ['Basic Science','OGW/2016/0183',9,9,7,43],
    ['Basic Science','OGW/2016/0184',10,9,9,54],
    ['Basic Science','OGW/2016/0185',10,10,10,62],
    ['Basic Science','OGW/2016/0186',10,9,9,40],
    ['Basic Science','OGW/2016/0187',10,10,8,52],
    ['Basic Science','OGW/2016/0188',10,9,10,58],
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

echo "JSS3 batch 1 | " . ($apply ? 'APPLY' : 'DRY RUN') . " | class $classId\n\n";

$findSub = $pdo->prepare("SELECT id FROM subjects WHERE subject_name=? LIMIT 1");
$getStu  = $pdo->prepare("SELECT s.id FROM students s JOIN student_academic sa ON sa.student_id=s.id
                          WHERE sa.class_id=? AND s.student_id=? LIMIT 1");
$chk     = $pdo->prepare("SELECT id FROM results WHERE student_id=? AND subject_id=? AND term=? AND session=? LIMIT 1");
$map     = $pdo->prepare("SELECT COUNT(*) FROM class_subjects WHERE class_id=? AND subject_id=?");

$ins=0; $upd=0; $skip=0; $err=0;
if ($apply) { $pdo->beginTransaction(); }

try {
    foreach ($data as [$subj,$adm,$c1,$c2,$c3,$ex]) {
        $findSub->execute([$subj]);
        $subjectId = (int) ($findSub->fetchColumn() ?: 0);
        if (!$subjectId) { echo "  MISSING SUBJECT: $subj\n"; $err++; continue; }

        $getStu->execute([$classId,$adm]);
        $sid = (int) ($getStu->fetchColumn() ?: 0);
        if (!$sid) { echo "  NOT IN CLASS: $adm ($subj)\n"; $err++; continue; }

        if ($c1+$c2+$c3+$ex === 0) { echo "  blank: $subj $adm\n"; $skip++; continue; }

        $total = $c1+$c2+$c3+$ex;
        [$g,$rem] = $gradeFor((float)$total);

        if ($apply) {
            // ensure the subject is part of the class curriculum
            $map->execute([$classId,$subjectId]);
            if ((int)$map->fetchColumn() === 0) {
                $pdo->prepare("INSERT INTO class_subjects (class_id,subject_id) VALUES (?,?)")
                    ->execute([$classId,$subjectId]);
                echo "  mapped $subj to JSS 3\n";
            }

            $chk->execute([$sid,$subjectId,$TERM,$SESSION]);
            $rid = $chk->fetchColumn();
            if ($rid) {
                $pdo->prepare("UPDATE results SET class_id=?,ca1=?,ca2=?,ca3=?,exam=?,total_score=?,grade=?,remarks=?,
                               status=CASE WHEN status='Approved' THEN 'Approved' ELSE 'Submitted' END,updated_at=NOW()
                               WHERE id=?")
                    ->execute([$classId,$c1,$c2,$c3,$ex,$total,$g,$rem,$rid]);
                $upd++;
            } else {
                $pdo->prepare("INSERT INTO results
                    (uuid,student_id,subject_id,class_id,term,session,result_type,ca1,ca2,ca3,exam,total_score,grade,remarks,
                     status,is_locked,is_published,added_by,approved_by)
                    VALUES (?,?,?,?,?,?,'Normal',?,?,?,?,?,?,?,'Submitted',0,0,NULL,NULL)")
                    ->execute([bin2hex(random_bytes(18)),$sid,$subjectId,$classId,$TERM,$SESSION,$c1,$c2,$c3,$ex,$total,$g,$rem]);
                $ins++;
            }
        } else { $ins++; }
    }
    if ($apply) { $pdo->commit(); }
} catch (Throwable $e) {
    if ($apply && $pdo->inTransaction()) { $pdo->rollBack(); }
    echo "ROLLED BACK: " . $e->getMessage() . "\n"; exit;
}

echo "\n" . ($apply ? 'DONE' : 'DRY RUN') . ": inserted=$ins updated=$upd blank=$skip errors=$err\n";
