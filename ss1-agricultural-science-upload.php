<?php
/**
 * ss1-agricultural-science-upload.php - SS 1 First Term: Agricultural Science.
 * The sheet has CA TOTAL and TOTAL columns - both are SKIPPED.
 * Only 1st CA, 2nd CA, 3rd CA and Exam are taken;
 * total = ca1+ca2+ca3+exam (system).
 *
 *   /ss1-agricultural-science-upload          dry run
 *   /ss1-agricultural-science-upload?apply=1  write
 *   /ss1-agricultural-science-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 1'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Agricultural Science';

// [adm, ca1, ca2, ca3, exam]  -- sheet CA TOTAL and TOTAL columns ignored
$data = [
    ['OGW/2015/0195', 8, 9,10, 63], // 1  Abii Fabian
    ['OGW/2015/0196', 7, 6, 8, 55], // 2  Afolabi Champion
    ['OGW/2015/0197', 5, 6, 6, 26], // 3  Ambrose Delight
    ['OGW/2015/0198', 7, 8, 8, 53], // 4  Ajah Victory
    ['OGW/2015/0199', 7, 6, 8, 45], // 5  Ayegbeni Mirabel
    ['OGW/2015/0200', 8, 8, 8, 46], // 6  Chijindu Excel
    ['OGW/2015/0201',10, 6, 7, 50], // 7  Daniel Sandra
    ['OGW/2015/0202',10, 8, 9, 66], // 8  Ebohon Shilonite
    ['OGW/2015/0203', 9, 7, 6, 35], // 9  Festus Elvis
    ['OGW/2015/0204', 7, 6, 7, 32], // 10 Festus Kelvin
    ['OGW/2015/0205', 6, 7, 9, 35], // 11 Ekumbe Chelsea
    ['OGW/2015/0206',10,10, 7, 50], // 12 Isaac Faith
    ['OGW/2015/0207', 7, 8, 8, 54], // 13 Luke Patience
    ['OGW/2015/0208',10, 9,10, 67], // 14 Ofoegbu Jason
    ['OGW/2015/0209', 7, 8, 7, 48], // 15 Ogun Rachael
    ['OGW/2015/0210',10, 9, 8, 63], // 16 Okpe Emmanuel
    ['OGW/2015/0211',10, 9, 8, 57], // 17 Olamide Jegede
    ['OGW/2015/0212', 8, 8, 7, 46], // 18 Ozemede Abdulhalim
    ['OGW/2015/0213', 9,10, 9, 65], // 19 Usenedem Emilia
    ['OGW/2015/0214', 8, 7, 6, 15], // 20 Ifeanyi Blessing
    ['OGW/2015/0220', 6, 7, 7, 34], // 21 Felix David
    ['OGW/2015/0215', 8, 8, 8, 42], // 22 Ukume David
    ['OGW/2015/0216', 7, 8, 9, 48], // 23 Ugbochukwu Kamsi
    ['OGW/2015/0217', 8, 8, 8, 27], // 24 Sunny God'swill
    ['OGW/2015/0218', 6, 7,10, 59], // 25 Udeh Divine
    ['OGW/2015/0219', 8, 7, 8, 32], // 26 Ezeigbo Divine
    ['OGW/2015/0221', 9, 8, 8, 52], // 27 Mba Joy
    ['OGW/2015/0222',10, 8, 9, 63], // 28 Shaagee Jacob
    ['OGW/2015/0223', 6, 7, 8, 23], // 29 Paul Solomon
    ['OGW/2015/0224', 6, 6, 7, 21], // 30 Yerukwanu Zuwerath
    ['OGW/2015/0225', 5, 7, 8, 25], // 31 Christopher Esther
    ['OGW/2015/0228', 9, 8, 9, 59], // 32 Ozemede Priscilla
    ['OGW/2015/0227', 7, 8, 8, 43], // 33 Ogbodo Daniel
    ['OGW/2015/0226',10, 8, 9, 60], // 34 Odiniya Blessing
    ['OGW/2015/0229',10, 8, 8, 41], // 35 Samuel Jessica
    ['OGW/2015/0230', 6, 5, 7, 31], // 36 Olade Bright
    ['OGW/2015/0231',10, 6, 8, 43], // 37 Oldrunfemi Solomon
    ['OGW/2015/0232', 9, 6, 7, 49], // 38 Otong Testimony
    ['OGW/2015/0233', 8, 9, 8, 62], // 39 Isek Courage Francis
    ['OGW/2015/0234', 8, 9, 7, 57], // 40 Oseh Blessing
    ['OGW/2015/0235', 7, 9, 8, 43], // 41 Nwachukwu Chika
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
        printf("%-14s %-22s CA %s+%s+%s Ex %s = %s %s %s\n",$r['adm'],$r['first_name'].' '.$r['last_name'],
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
