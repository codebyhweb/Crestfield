<?php
/**
 * ss1-physics-upload.php - SS 1 First Term: Physics.
 * The sheet has CA TOTAL and TOTAL columns - both are SKIPPED.
 * Only 1st CA, 2nd CA, 3rd CA and Exam are taken;
 * total = ca1+ca2+ca3+exam (system). 3rd CA is a flat 10 on this sheet.
 *
 *   /ss1-physics-upload          dry run
 *   /ss1-physics-upload?apply=1  write
 *   /ss1-physics-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 1'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Physics';

// [adm, ca1, ca2, ca3, exam]  -- sheet CA TOTAL and TOTAL columns ignored
$data = [
    ['OGW/2015/0195', 7, 8,10, 25], // 1  Abii Fabian
    ['OGW/2015/0196', 8, 7,10, 25], // 2  Afolabi Champion
    ['OGW/2015/0197', 6, 6,10, 18], // 3  Ambrose Delight
    ['OGW/2015/0198', 8, 8,10, 25], // 4  Ajah Victory
    ['OGW/2015/0199', 6, 8,10, 22], // 5  Ayegbeni Mirabel
    ['OGW/2015/0200', 7, 7,10, 28], // 6  Chijindu Excel
    ['OGW/2015/0201', 7, 8,10, 28], // 7  Daniel Sandra
    ['OGW/2015/0202', 8, 7,10, 29], // 8  Ebohon Shilonite
    ['OGW/2015/0203', 8, 7,10, 12], // 9  Festus Elvis
    ['OGW/2015/0204', 8, 6,10, 16], // 10 Festus Kelvin
    ['OGW/2015/0205', 7, 6,10, 28], // 11 Ekumbe Chelsea
    ['OGW/2015/0206', 8, 7,10, 25], // 12 Isaac Faith
    ['OGW/2015/0207', 8, 8,10, 24], // 13 Luke Patience
    ['OGW/2015/0208', 7, 6,10, 34], // 14 Ofoegbu Jason
    ['OGW/2015/0209', 7, 7,10, 27], // 15 Ogun Rachael
    ['OGW/2015/0210', 7, 8,10, 28], // 16 Okpe Emmanuel
    ['OGW/2015/0211', 8, 7,10, 38], // 17 Olamide Jegede
    ['OGW/2015/0212', 7, 5,10, 21], // 18 Ozemede Abdulhalim
    ['OGW/2015/0213', 7, 8,10, 17], // 19 Usenedem Emilia
    ['OGW/2015/0214', 7, 7,10, 11], // 20 Ifeanyi Blessing
    ['OGW/2015/0220', 7, 7,10, 16], // 21 Felix David
    ['OGW/2015/0215', 7, 6,10, 29], // 22 Ukume David
    ['OGW/2015/0216', 7, 7,10, 24], // 23 Ugbochukwu Kamsi
    ['OGW/2015/0217', 7, 8,10, 16], // 24 Sunny God'swill
    ['OGW/2015/0218', 6, 7,10, 23], // 25 Udeh Divine
    ['OGW/2015/0219', 7, 6,10, 21], // 26 Ezeigbo Divine
    ['OGW/2015/0221', 5, 7,10, 24], // 27 Mba Joy
    ['OGW/2015/0222', 8, 8,10, 20], // 28 Shaagee Jacob
    ['OGW/2015/0223', 7, 7,10, 16], // 29 Paul Solomon
    ['OGW/2015/0224', 6, 6,10, 18], // 30 Yerukwanu Zuwerath
    ['OGW/2015/0225', 7, 8,10, 16], // 31 Christopher Esther
    ['OGW/2015/0228', 7, 7,10, 16], // 32 Ozemede Priscilla
    ['OGW/2015/0227', 6, 7,10, 21], // 33 Ogbodo Daniel
    ['OGW/2015/0226', 7, 6,10, 31], // 34 Odiniya Blessing
    ['OGW/2015/0229', 7, 6,10, 21], // 35 Samuel Jessica
    ['OGW/2015/0230', 6, 6,10, 18], // 36 Olade Bright
    ['OGW/2015/0231', 7, 6,10, 18], // 37 Oldrunfemi Solomon
    ['OGW/2015/0232', 8, 8,10, 24], // 38 Otong Testimony
    ['OGW/2015/0233', 7, 7,10, 31], // 39 Isek Courage Francis
    ['OGW/2015/0234', 7, 8,10, 25], // 40 Oseh Blessing
    ['OGW/2015/0235', 7, 8,10, 26], // 41 Nwachukwu Chika
    ['OGW/2015/0236', null,null,null,null], // 42 Ageba Tahav Bernard (blank)
];

$gradeFor = static function (float $t): array {
    if ($t >= 70) return ['A','Distinction'];
    if ($t >= 60) return ['B','Very Good'];
    if ($t >= 50) return ['C','Credit'];
    if ($t >= 40) return ['D','Pass'];
    return ['F','Fail'];
};

$db = new Database(); $pdo = $db->pdo();
$cid = $pdo->prepare("SELECT id FROM classes WHERE class_name=? ORDER BY id LIMIT 1"); $cid->execute([$CLASS]);
$classId = (int)($cid->fetchColumn() ?: 0);
if (!$classId) { echo "STOP: class not found\n"; exit; }
$findSub = $pdo->prepare("SELECT id, subject_name FROM subjects WHERE subject_name=? LIMIT 1");
$findSub->execute([$SUBJECT]);
$row = $findSub->fetch(PDO::FETCH_ASSOC);
$subjectId = $row ? (int)$row['id'] : 0;
if (!$subjectId) { echo "STOP: subject '$SUBJECT' not found\n"; exit; }

if ($verify) {
    $q=$pdo->prepare("SELECT s.student_id adm,s.first_name,s.last_name,r.ca1,r.ca2,r.ca3,r.exam,r.total_score,r.grade,r.status
                        FROM results r JOIN students s ON s.id=r.student_id
                       WHERE r.class_id=? AND r.subject_id=? AND r.term=? AND r.session=? ORDER BY s.student_id");
    $q->execute([$classId,$subjectId,$TERM,$SESSION]); $rows=$q->fetchAll(PDO::FETCH_ASSOC); $sum=0;
    foreach($rows as $r){$sum+=(float)$r['total_score'];
        printf("%-14s %-24s CA %s+%s+%s Ex %s = %s %s %s\n",$r['adm'],$r['first_name'].' '.$r['last_name'],
            rtrim(rtrim($r['ca1'],'0'),'.'),rtrim(rtrim($r['ca2'],'0'),'.'),rtrim(rtrim($r['ca3'],'0'),'.'),
            rtrim(rtrim($r['exam'],'0'),'.'),rtrim(rtrim($r['total_score'],'0'),'.'),$r['grade'],$r['status']);}
    echo "\nsubject=$SUBJECT (id $subjectId) rows=".count($rows)." mean=".(count($rows)?round($sum/count($rows),1):0)."\n"; exit;
}

echo "SS1 $SUBJECT (id $subjectId) | ".($apply?'APPLY':'DRY RUN')." | class $classId\n\n";

$getStu=$pdo->prepare("SELECT s.id FROM students s JOIN student_academic sa ON sa.student_id=s.id WHERE sa.class_id=? AND s.student_id=? LIMIT 1");
$chk=$pdo->prepare("SELECT id FROM results WHERE student_id=? AND subject_id=? AND term=? AND session=? LIMIT 1");
$map=$pdo->prepare("SELECT COUNT(*) FROM class_subjects WHERE class_id=? AND subject_id=?");

$ins=0;$upd=0;$skip=0;$err=0;
if ($apply){$pdo->beginTransaction();}
try {
    if ($apply){
        $map->execute([$classId,$subjectId]);
        if((int)$map->fetchColumn()===0){$pdo->prepare("INSERT INTO class_subjects (class_id,subject_id) VALUES (?,?)")->execute([$classId,$subjectId]);echo "  mapped $SUBJECT to $CLASS\n";}
    }
    foreach ($data as [$adm,$c1,$c2,$c3,$ex]) {
        $getStu->execute([$classId,$adm]); $sid=(int)($getStu->fetchColumn() ?: 0);
        if(!$sid){echo "  NOT IN CLASS: $adm\n";$err++;continue;}
        if($c1===null && $ex===null){echo "  blank: $adm\n";$skip++;continue;}
        $total=$c1+$c2+$c3+$ex; [$g,$rem]=$gradeFor((float)$total);
        if($apply){
            $chk->execute([$sid,$subjectId,$TERM,$SESSION]); $rid=$chk->fetchColumn();
            if($rid){
                $pdo->prepare("UPDATE results SET class_id=?,ca1=?,ca2=?,ca3=?,exam=?,total_score=?,grade=?,remarks=?,
                               status=CASE WHEN status='Approved' THEN 'Approved' ELSE 'Submitted' END,updated_at=NOW() WHERE id=?")
                    ->execute([$classId,$c1,$c2,$c3,$ex,$total,$g,$rem,$rid]); $upd++;
            } else {
                $pdo->prepare("INSERT INTO results (uuid,student_id,subject_id,class_id,term,session,result_type,ca1,ca2,ca3,exam,total_score,grade,remarks,status,is_locked,is_published,added_by,approved_by)
                    VALUES (?,?,?,?,?,?,'Normal',?,?,?,?,?,?,?,'Submitted',0,0,NULL,NULL)")
                    ->execute([bin2hex(random_bytes(18)),$sid,$subjectId,$classId,$TERM,$SESSION,$c1,$c2,$c3,$ex,$total,$g,$rem]); $ins++;
            }
        } else { printf("  %-14s %2d+%2d+%2d+%2d = %3d %s\n",$adm,$c1,$c2,$c3,$ex,$total,$g); $ins++; }
    }
    if($apply){$pdo->commit();}
} catch(Throwable $e){ if($apply&&$pdo->inTransaction()){$pdo->rollBack();} echo "ROLLED BACK: ".$e->getMessage()."\n"; exit; }
echo "\n".($apply?'DONE':'DRY RUN').": inserted=$ins updated=$upd blank=$skip errors=$err\n";
