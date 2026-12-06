<?php
/**
 * ss2-agricultural-science-upload.php - SS 2 First Term: Agricultural Science.
 * Sheet: 1st CA, 2nd CA, 3rd CA, (CA TOTAL - SKIP), EXAM. total = ca1+ca2+ca3+exam.
 *
 *   /ss2-agricultural-science-upload          dry run
 *   /ss2-agricultural-science-upload?apply=1  write
 *   /ss2-agricultural-science-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 2'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Agricultural Science';

// [adm, ca1, ca2, ca3, exam]
$data = [
    ['OGW/2014/0255', 6, 6, 7, 37], // 1  Anietie Emmanuel
    ['OGW/2014/0246', 8, 9,10, 52], // 2  Angwe Esther D.
    ['OGW/2014/0241', 8, 9, 9, 67], // 3  Antony favour
    ['OGW/2014/0244',10,10, 9, 67], // 4  Attah D. Emmanuella
    ['OGW/2014/0248', 9,10, 9, 67], // 5  Chinwuba Prosper
    ['OGW/2014/0247', 8, 8, 9, 60], // 6  Chijindu Virtue
    ['OGW/2014/0250', 8, 9, 8, 63], // 7  David Praise Daniel
    ['OGW/2014/0256', 6, 7, 8, 53], // 8  Francis Goodness O.
    ['OGW/2014/0260', 6, 6, 7, 48], // 9  Inyang Friday Grace
    ['OGW/2014/0259', 8, 8, 7, 50], // 10 Iliyasu Hafsat Z.
    ['OGW/2014/0262', 9,10, 8, 62], // 11 Micheal Martha
    ['OGW/2014/0263', 8, 9, 7, 47], // 12 Muhammed Hauwa
    ['OGW/2014/0270',10, 8, 7, 68], // 13 Osita T. David
    ['OGW/2014/0266', 8,10, 8, 60], // 14 Okpalene Precious
    ['OGW/2014/0275', 5, 6, 7, 27], // 15 Sadiku Tomiwa
    ['OGW/2014/0281', 6, 7, 8, 49], // 16 Ugben Precious
    ['OGW/2014/0276', 9, 6, 7, 53], // 17 Ubi frank Blessing
    ['OGW/2014/0277', 9, 8, 9, 67], // 18 Udaya jane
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
