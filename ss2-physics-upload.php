<?php
/**
 * ss2-physics-upload.php - SS 2 First Term: Physics.
 * Sheet: 1st CA, 2nd CA, 3rd CA (written "3+5" = 8), (CA TOTAL - SKIP), EXAM, (TOTAL - SKIP).
 * total = ca1+ca2+ca3+exam (system).
 *
 *   /ss2-physics-upload          dry run
 *   /ss2-physics-upload?apply=1  write
 *   /ss2-physics-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 2'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Physics';

// [adm, ca1, ca2, ca3, exam]  -- 3rd CA on the sheet is written "3+5" = 8 everywhere
$data = [
    ['OGW/2014/0237', 8, 6, 8, 18], // 1  Abdurahman Abdulrahman (Adeyemi)
    ['OGW/2014/0238', 8, 9, 8, 32], // 2  Abiodun B. Peculiar
    ['OGW/2014/0239', 8, 6, 8, 18], // 3  Achuya Bright
    ['OGW/2014/0240', 8, 6, 8, 17], // 4  Abdulrazaq Yusuf
    ['OGW/2014/0241', 8, 7, 8, 27], // 5  Anthony Favour
    ['OGW/2014/0242', 8, 6, 8, 29], // 6  Anthony Augustina
    ['OGW/2014/0244', 8, 7, 8, 30], // 7  Attah Emmanuella D.
    ['OGW/2014/0246', 7, 7, 8, 23], // 8  Angwe Esther Doose
    ['OGW/2014/0247', 7, 6, 8, 31], // 9  Chijindu Virtue
    ['OGW/2014/0248', 8, 9, 8, 41], // 10 Chinwuba Prosper
    ['OGW/2014/0250', 8, 8, 8, 27], // 11 David Daniel Praise
    ['OGW/2014/0253', 8, 7, 8, 25], // 12 Ezechukwu Angela
    ['OGW/2014/0256', 7, 6, 8, 22], // 13 Edibe Godbest Timothy
    ['OGW/2014/0257', 8, 7, 8, 30], // 14 Francis Godness
    ['OGW/2014/0259', 7, 6, 8, 22], // 15 Iliyasu Hafsat
    ['OGW/2014/0260', 7, 6, 8, 22], // 16 Inyang F. Grace
    ['OGW/2014/0261',10, 6, 8, 14], // 17 Justine Agiende
    ['OGW/2014/0262', 8, 7, 8, 29], // 18 Michael Martha
    ['OGW/2014/0263', 6, 7, 8, 31], // 19 Mohammed Hauwa J.
    ['OGW/2014/0266', 8, 6, 8, 28], // 20 Okpaleke Precious
    ['OGW/2014/0267', 8, 6, 8, 33], // 21 Ejiofor David / Chigozie
    ['OGW/2014/0268',10, 7, 8, 29], // 22 Olaiya Ayokunle
    ['OGW/2014/0269', 8, 7, 8, 33], // 23 Okolie Chimamada Christabel
    ['OGW/2014/0272', 8, 6, 8, 24], // 24 Ogun Anuoluwapo
    ['OGW/2014/0273', 6, 6, 8, 13], // 25 Philip Kuyet J.
    ['OGW/2014/0275', 7, 6, 8, 27], // 26 Sadiku Tomilola
    ['OGW/2014/0276', 7, 6, 8, 29], // 27 Ubi Frank Blessing
    ['OGW/2014/0277', 6, 7, 8, 29], // 28 Udaya Jane
    ['OGW/2014/0278', 8, 6, 8, 27], // 30 Nicholas Joseph
    ['OGW/2014/0281', 8, 7, 8, 29], // 31 Ugbeh Precious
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

echo "SS2 $SUBJECT (id $subjectId) | ".($apply?'APPLY':'DRY RUN')." | class $classId\n\n";

$getStu=$pdo->prepare("SELECT s.id, CONCAT(s.first_name,' ',s.last_name) nm FROM students s JOIN student_academic sa ON sa.student_id=s.id WHERE sa.class_id=? AND s.student_id=? LIMIT 1");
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
        $getStu->execute([$classId,$adm]); $stu=$getStu->fetch(PDO::FETCH_ASSOC);
        if(!$stu){echo "  NOT IN CLASS: $adm\n";$err++;continue;}
        $sid=(int)$stu['id'];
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
        } else { printf("  %-14s %-24s %2d+%2d+%2d+%2d = %3d %s\n",$adm,$stu['nm'],$c1,$c2,$c3,$ex,$total,$g); $ins++; }
    }
    if($apply){$pdo->commit();}
} catch(Throwable $e){ if($apply&&$pdo->inTransaction()){$pdo->rollBack();} echo "ROLLED BACK: ".$e->getMessage()."\n"; exit; }
echo "\n".($apply?'DONE':'DRY RUN').": inserted=$ins updated=$upd blank=$skip errors=$err\n";
