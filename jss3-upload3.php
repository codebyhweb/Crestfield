<?php
/**
 * jss3-upload3.php - JSS 3: Digital Science (= Computer Studies / ICT),
 * Physical & Health Education, Islamic Religious Studies (small sheet).
 * CA = ca1+ca2+ca3; total = sum.
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';

header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply = isset($_GET['apply']) && $_GET['apply'] === '1';
$CLASS = 'JSS 3'; $TERM = 'First Term'; $SESSION = '2026/2027';

// [subject, adm, ca1, ca2, ca3]  (exam blank on these sheets)
$data = [
    // Digital Science -> Computer Studies / ICT
    ['Computer Studies / ICT','OGW/2016/0167',9,8,10],
    ['Computer Studies / ICT','OGW/2016/0168',8,7,10],
    ['Computer Studies / ICT','OGW/2016/0169',10,8,10],
    ['Computer Studies / ICT','OGW/2016/0170',8,6,7],
    ['Computer Studies / ICT','OGW/2016/0171',6,7,7],
    ['Computer Studies / ICT','OGW/2016/0172',10,8,8],
    ['Computer Studies / ICT','OGW/2016/0173',9,8,10],
    ['Computer Studies / ICT','OGW/2016/0175',7,8,9],
    ['Computer Studies / ICT','OGW/2016/0174',10,8,9],
    ['Computer Studies / ICT','OGW/2016/0176',6,7,7],
    ['Computer Studies / ICT','OGW/2016/0177',7,8,8],
    ['Computer Studies / ICT','OGW/2016/0178',7,7,8],
    ['Computer Studies / ICT','OGW/2016/0180',8,9,9],
    ['Computer Studies / ICT','OGW/2016/0179',7,9,8],
    ['Computer Studies / ICT','OGW/2016/0181',10,9,8],
    ['Computer Studies / ICT','OGW/2016/0182',7,10,9],
    ['Computer Studies / ICT','OGW/2016/0183',8,10,9],
    ['Computer Studies / ICT','OGW/2016/0184',6,7,9],
    ['Computer Studies / ICT','OGW/2016/0185',10,7,8],
    ['Computer Studies / ICT','OGW/2016/0186',9,7,9],
    ['Computer Studies / ICT','OGW/2016/0187',7,8,10],
    ['Computer Studies / ICT','OGW/2016/0188',6,10,8],

    // Physical & Health Education
    ['Physical & Health Education','OGW/2016/0167',10,8,10],
    ['Physical & Health Education','OGW/2016/0168',10,8,10],
    ['Physical & Health Education','OGW/2016/0169',8,8,10],
    ['Physical & Health Education','OGW/2016/0170',6,8,10],
    ['Physical & Health Education','OGW/2016/0171',8,7,10],
    ['Physical & Health Education','OGW/2016/0172',7,8,10],
    ['Physical & Health Education','OGW/2016/0173',6,5,10],
    ['Physical & Health Education','OGW/2016/0174',10,6,10],
    ['Physical & Health Education','OGW/2016/0175',6,8,10],
    ['Physical & Health Education','OGW/2016/0176',8,8,10],
    ['Physical & Health Education','OGW/2016/0177',7,8,10],
    ['Physical & Health Education','OGW/2016/0178',6,8,10],
    ['Physical & Health Education','OGW/2016/0180',7,8,10],
    ['Physical & Health Education','OGW/2016/0179',6,8,10],
    ['Physical & Health Education','OGW/2016/0181',8,10,10],
    ['Physical & Health Education','OGW/2016/0182',9,9,10],
    ['Physical & Health Education','OGW/2016/0183',8,9,10],
    ['Physical & Health Education','OGW/2016/0184',5,6,6],
    ['Physical & Health Education','OGW/2016/0185',8,10,10],
    ['Physical & Health Education','OGW/2016/0186',4,9,10],
    ['Physical & Health Education','OGW/2016/0187',7,10,10],
    ['Physical & Health Education','OGW/2016/0188',10,10,10],

    // Islamic Religious Studies (small sheet)
    ['Islamic Religious Studies','OGW/2016/0184',5,8,5],
    ['Islamic Religious Studies','OGW/2016/0182',10,8,10],
    ['Islamic Religious Studies','OGW/2016/0183',10,10,10],
    ['Islamic Religious Studies','OGW/2016/0167',10,10,10],
    ['Islamic Religious Studies','OGW/2016/0168',10,8,10],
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

echo "JSS3 batch 3 | " . ($apply ? 'APPLY' : 'DRY RUN') . " | class $classId\n\n";

$findSub = $pdo->prepare("SELECT id FROM subjects WHERE subject_name=? LIMIT 1");
$getStu  = $pdo->prepare("SELECT s.id FROM students s JOIN student_academic sa ON sa.student_id=s.id
                          WHERE sa.class_id=? AND s.student_id=? LIMIT 1");
$chk     = $pdo->prepare("SELECT id FROM results WHERE student_id=? AND subject_id=? AND term=? AND session=? LIMIT 1");
$map     = $pdo->prepare("SELECT COUNT(*) FROM class_subjects WHERE class_id=? AND subject_id=?");

$ins=0; $upd=0; $skip=0; $err=0;
if ($apply) { $pdo->beginTransaction(); }

try {
    foreach ($data as [$subj,$adm,$c1,$c2,$c3]) {
        $ex = 0;
        $findSub->execute([$subj]);
        $subjectId = (int) ($findSub->fetchColumn() ?: 0);
        if (!$subjectId) { echo "  MISSING SUBJECT: $subj\n"; $err++; continue; }

        $getStu->execute([$classId,$adm]);
        $sid = (int) ($getStu->fetchColumn() ?: 0);
        if (!$sid) { echo "  NOT IN CLASS: $adm ($subj)\n"; $err++; continue; }

        if ($c1+$c2+$c3 === 0) { echo "  blank: $subj $adm\n"; $skip++; continue; }

        $total = $c1+$c2+$c3+$ex;
        [$g,$rem] = $gradeFor((float)$total);

        if ($apply) {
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
