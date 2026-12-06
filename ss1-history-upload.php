<?php
/**
 * ss1-history-upload.php - SS 1 First Term: History.
 * Sheet: 1st CA, 2nd CA, 3rd CA, exam. total = ca1+ca2+ca3+exam (system).
 *
 *   /ss1-history-upload          dry run
 *   /ss1-history-upload?apply=1  write
 *   /ss1-history-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 1'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'History';

// [adm, ca1, ca2, ca3, exam]
$data = [
    ['OGW/2015/0195', 5, 5, 5, 40], // 1  Abii Fabian
    ['OGW/2015/0196', 6, 6,10, 45], // 2  Afolabi Champion
    ['OGW/2015/0197', 5, 5,10, 21], // 3  Ambrose Delight
    ['OGW/2015/0198', 6, 6,10, 51], // 4  Ajah Victory
    ['OGW/2015/0199', 6, 6,10, 56], // 5  Ayegbeni Mirabel
    ['OGW/2015/0200', 5, 5, 5, 43], // 6  Chijindu Excel
    ['OGW/2015/0201', 5, 5,10, 46], // 7  Daniel Sandra
    ['OGW/2015/0202', 8, 8,10, 62], // 8  Ebohon Shilonite
    ['OGW/2015/0203', 5, 5,10, 39], // 9  Festus Elvis
    ['OGW/2015/0204', 5, 5,10, 37], // 10 Festus Kelvin
    ['OGW/2015/0205', 5, 5, 5, 50], // 11 Ekumbe Chelsea
    ['OGW/2015/0206', 8, 8,10, 37], // 12 Isaac Faith
    ['OGW/2015/0207', 6, 6,10, 47], // 13 Luke Patience
    ['OGW/2015/0208', 7, 7,10, 68], // 14 Ofoegbu Jason
    ['OGW/2015/0209', 7, 7,10, 48], // 15 Ogun Rachael
    ['OGW/2015/0210', 7, 7,10, 50], // 16 Okpe Emmanuel
    ['OGW/2015/0211', 8, 8,10, 67], // 17 Olamide Jegede
    ['OGW/2015/0212', 6, 6,10, 44], // 18 Ozemede Abdulhali
    ['OGW/2015/0213', 7, 7,10, 47], // 19 Usenedem Emilia
    ['OGW/2015/0214', 5, 7, 8, 18], // 20 Ifeanyi Blessing
    ['OGW/2015/0220', 5, 5, 5, 28], // 21 Felix David
    ['OGW/2015/0215', 5, 5, 5, 39], // 22 Ukume David
    ['OGW/2015/0216', 6, 6,10, 36], // 23 Ugbochukwu Kamsi
    ['OGW/2015/0217', 6, 6,10, 28], // 24 Sunny God'swill
    ['OGW/2015/0218', 7, 7,10, 28], // 25 Udeh Divine
    ['OGW/2015/0219', 5, 5, 5, 25], // 26 Ezeigbo Divine
    ['OGW/2015/0221', 8, 8,10, 45], // 27 Mba Joy
    ['OGW/2015/0222', 7, 6,10, 39], // 28 Shaagee Jacob
    ['OGW/2015/0223', 6, 3, 7, 17], // 29 Paul Solomon
    ['OGW/2015/0224', 6, 8, 9, 17], // 30 Yerukwanu Zuwerath
    ['OGW/2015/0225', 5, 5, 5, 26], // 31 Christopher Esther
    ['OGW/2015/0228', 6, 6,10, 51], // 32 Ozemede Priscilla
    ['OGW/2015/0227', 6, 6,10, 37], // 33 Ogbodo Daniel
    ['OGW/2015/0226', 7, 7,10, 60], // 34 Odiniya Blessing
    ['OGW/2015/0229', 5, 5, 5, 28], // 35 Samuel Jessica
    ['OGW/2015/0230', 5, 5, 5, 34], // 36 Olade Bright
    ['OGW/2015/0231', 5, 5, 5, 29], // 37 Oldrunfemi Solomon
    ['OGW/2015/0232', 8, 8,10, 34], // 38 Otong Testimony
    ['OGW/2015/0233', 7, 7,10, 59], // 39 Isek Courage F
    ['OGW/2015/0234', 5, 5, 5, 51], // 40 Oseh Blessing
    ['OGW/2015/0235', 5, 5, 5, 42], // 41 Nwachukwu Chika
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
$findSub = $pdo->prepare("SELECT id FROM subjects WHERE subject_name=? LIMIT 1"); $findSub->execute([$SUBJECT]);
$subjectId = (int)($findSub->fetchColumn() ?: 0);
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
    echo "\nrows=".count($rows)." mean=".(count($rows)?round($sum/count($rows),1):0)."\n"; exit;
}

echo "SS1 History | ".($apply?'APPLY':'DRY RUN')." | class $classId subject $subjectId\n\n";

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
        if($c1===null && $c2===null && $c3===null && $ex===null){echo "  blank: $adm\n";$skip++;continue;}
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
