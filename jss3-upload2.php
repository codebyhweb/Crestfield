<?php
/**
 * jss3-upload2.php - JSS 3: Agricultural Science, Security Education,
 * English Language, Social and Citizenship Studies, French, Basic Technology.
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
    // Agricultural Science
    ['Agricultural Science','OGW/2016/0167',10,10,10,58],
    ['Agricultural Science','OGW/2016/0168',10,10,8,27],
    ['Agricultural Science','OGW/2016/0169',10,10,10,60],
    ['Agricultural Science','OGW/2016/0170',10,9,9,59],
    ['Agricultural Science','OGW/2016/0171',8,10,7,48],
    ['Agricultural Science','OGW/2016/0172',10,10,8,59],
    ['Agricultural Science','OGW/2016/0173',9,8,9,60],
    ['Agricultural Science','OGW/2016/0174',10,10,10,31],
    ['Agricultural Science','OGW/2016/0175',10,10,8,55],
    ['Agricultural Science','OGW/2016/0176',7,9,8,25],
    ['Agricultural Science','OGW/2016/0177',10,10,10,52],
    ['Agricultural Science','OGW/2016/0178',10,10,8,48],
    ['Agricultural Science','OGW/2016/0180',7,10,8,49],
    ['Agricultural Science','OGW/2016/0179',8,10,8,35],
    ['Agricultural Science','OGW/2016/0181',10,10,10,61],
    ['Agricultural Science','OGW/2016/0182',10,10,10,37],
    ['Agricultural Science','OGW/2016/0183',7,10,0,32],
    ['Agricultural Science','OGW/2016/0184',9,10,0,33],
    ['Agricultural Science','OGW/2016/0185',9,10,9,59],
    ['Agricultural Science','OGW/2016/0186',8,10,9,48],
    ['Agricultural Science','OGW/2016/0187',10,10,8,55],
    ['Agricultural Science','OGW/2016/0188',10,10,10,59],

    // Security Education
    ['Security Education','OGW/2016/0167',10,10,10,66],
    ['Security Education','OGW/2016/0168',10,10,10,63],
    ['Security Education','OGW/2016/0169',10,10,10,67],
    ['Security Education','OGW/2016/0170',9,10,8,61],
    ['Security Education','OGW/2016/0171',10,10,7,60],
    ['Security Education','OGW/2016/0172',10,10,10,65],
    ['Security Education','OGW/2016/0173',10,9,8,67],
    ['Security Education','OGW/2016/0174',10,10,10,68],
    ['Security Education','OGW/2016/0175',10,10,9,67],
    ['Security Education','OGW/2016/0176',10,10,8,60],
    ['Security Education','OGW/2016/0177',10,10,10,62],
    ['Security Education','OGW/2016/0178',10,10,10,60],
    ['Security Education','OGW/2016/0180',10,10,10,66],
    ['Security Education','OGW/2016/0179',10,10,10,59],
    ['Security Education','OGW/2016/0181',10,10,10,68],
    ['Security Education','OGW/2016/0182',10,10,10,42],
    ['Security Education','OGW/2016/0183',10,10,8,60],
    ['Security Education','OGW/2016/0184',8,10,10,64],
    ['Security Education','OGW/2016/0185',10,10,10,66],
    ['Security Education','OGW/2016/0186',10,10,10,59],
    ['Security Education','OGW/2016/0187',10,10,8,66],
    ['Security Education','OGW/2016/0188',10,10,10,61],

    // English Language
    ['English Language','OGW/2016/0167',4,8,10,44],
    ['English Language','OGW/2016/0168',4,8,10,42],
    ['English Language','OGW/2016/0169',8,10,10,55],
    ['English Language','OGW/2016/0170',4,4,10,50],
    ['English Language','OGW/2016/0171',6,5,5,36],
    ['English Language','OGW/2016/0172',7,7,10,46],
    ['English Language','OGW/2016/0173',5,7,5,41],
    ['English Language','OGW/2016/0174',8,8,10,54],
    ['English Language','OGW/2016/0175',8,8,10,58],
    ['English Language','OGW/2016/0176',5,4,5,26],
    ['English Language','OGW/2016/0177',7,8,10,47],
    ['English Language','OGW/2016/0178',5,7,5,43],
    ['English Language','OGW/2016/0180',8,8,10,39],
    ['English Language','OGW/2016/0179',7,7,5,46],
    ['English Language','OGW/2016/0181',8,8,10,57],
    ['English Language','OGW/2016/0182',3,8,10,29],
    ['English Language','OGW/2016/0183',7,6,5,32],
    ['English Language','OGW/2016/0184',4,4,10,38],
    ['English Language','OGW/2016/0185',7,7,10,50],
    ['English Language','OGW/2016/0186',4,5,10,48],
    ['English Language','OGW/2016/0187',7,10,5,47],
    ['English Language','OGW/2016/0188',7,7,10,44],

    // Social and Citizenship Studies
    ['Social and Citizenship Studies','OGW/2016/0167',8,8,9,37],
    ['Social and Citizenship Studies','OGW/2016/0168',8,8,7,27],
    ['Social and Citizenship Studies','OGW/2016/0169',9,9,10,46],
    ['Social and Citizenship Studies','OGW/2016/0170',6,6,10,43],
    ['Social and Citizenship Studies','OGW/2016/0171',7,8,9,31],
    ['Social and Citizenship Studies','OGW/2016/0172',9,9,10,44],
    ['Social and Citizenship Studies','OGW/2016/0173',5,5,5,35],
    ['Social and Citizenship Studies','OGW/2016/0174',9,9,10,28],
    ['Social and Citizenship Studies','OGW/2016/0175',9,9,10,49],
    ['Social and Citizenship Studies','OGW/2016/0176',6,6,7,25],
    ['Social and Citizenship Studies','OGW/2016/0177',8,8,10,31],
    ['Social and Citizenship Studies','OGW/2016/0178',8,7,6,37],
    ['Social and Citizenship Studies','OGW/2016/0180',6,7,8,30],
    ['Social and Citizenship Studies','OGW/2016/0179',5,5,6,31],
    ['Social and Citizenship Studies','OGW/2016/0181',9,9,10,42],
    ['Social and Citizenship Studies','OGW/2016/0182',8,8,7,22],
    ['Social and Citizenship Studies','OGW/2016/0183',8,8,10,25],
    ['Social and Citizenship Studies','OGW/2016/0185',7,9,10,38],
    ['Social and Citizenship Studies','OGW/2016/0186',7,7,10,47],
    ['Social and Citizenship Studies','OGW/2016/0187',10,10,10,43],
    ['Social and Citizenship Studies','OGW/2016/0188',8,8,10,34],
    ['Social and Citizenship Studies','OGW/2016/0189',9,10,10,37],

    // French
    ['French','OGW/2016/0173',8,8,10,61],
    ['French','OGW/2016/0191',6,6,8,21],
    ['French','OGW/2016/0168',10,10,8,18],
    ['French','OGW/2016/0177',10,10,7,37],
    ['French','OGW/2016/0189',10,10,8,59],
    ['French','OGW/2016/0180',8,8,8,33],
    ['French','OGW/2016/0167',10,10,9,58],
    ['French','OGW/2016/0171',7,7,8,16],
    ['French','OGW/2016/0193',6,6,8,20],
    ['French','OGW/2016/0174',10,10,9,52],
    ['French','OGW/2016/0186',7,7,9,44],
    ['French','OGW/2016/0183',6,6,8,20],
    ['French','OGW/2016/0176',10,10,7,20],
    ['French','OGW/2016/0170',8,8,8,40],
    ['French','OGW/2016/0172',9,9,8,62],
    ['French','OGW/2016/0194',8,8,10,61],
    ['French','OGW/2016/0182',10,10,8,33],
    ['French','OGW/2016/0190',8,8,10,61],
    ['French','OGW/2016/0184',6,6,9,50],
    ['French','OGW/2016/0181',10,10,9,60],
    ['French','OGW/2016/0188',8,8,8,47],
    ['French','OGW/2016/0178',5,5,8,39],

    // Basic Technology
    ['Basic Technology','OGW/2016/0167',5,5,8,35],
    ['Basic Technology','OGW/2016/0168',5,6,8,28],
    ['Basic Technology','OGW/2016/0169',5,6,9,40],
    ['Basic Technology','OGW/2016/0170',6,7,9,44],
    ['Basic Technology','OGW/2016/0171',6,6,8,35],
    ['Basic Technology','OGW/2016/0172',7,6,9,31],
    ['Basic Technology','OGW/2016/0173',5,6,9,35],
    ['Basic Technology','OGW/2016/0175',6,6,8,38],
    ['Basic Technology','OGW/2016/0176',6,5,8,22],
    ['Basic Technology','OGW/2016/0177',5,7,9,32],
    ['Basic Technology','OGW/2016/0178',6,5,8,27],
    ['Basic Technology','OGW/2016/0179',5,6,9,32],
    ['Basic Technology','OGW/2016/0180',5,6,9,33],
    ['Basic Technology','OGW/2016/0181',7,5,10,37],
    ['Basic Technology','OGW/2016/0182',6,5,8,31],
    ['Basic Technology','OGW/2016/0183',6,6,8,27],
    ['Basic Technology','OGW/2016/0184',6,6,8,24],
    ['Basic Technology','OGW/2016/0185',6,5,9,41],
    ['Basic Technology','OGW/2016/0186',6,6,8,31],
    ['Basic Technology','OGW/2016/0187',7,5,9,35],
    ['Basic Technology','OGW/2016/0188',6,6,9,39],
    ['Basic Technology','OGW/2016/0189',7,5,10,46],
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

echo "JSS3 batch 2 | " . ($apply ? 'APPLY' : 'DRY RUN') . " | class $classId\n\n";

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
