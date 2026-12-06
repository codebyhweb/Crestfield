<?php
/**
 * ss3-physics-upload.php - SS 3 First Term: Physics.
 * Sheet: 1st CA, 2nd CA, 3rd CA, (CA TOTAL - SKIP), EXAM. total = ca1+ca2+ca3+exam.
 * Rows 16, 36, 37 are crossed out / blank on the sheet and are skipped.
 *
 *   /ss3-physics-upload          dry run
 *   /ss3-physics-upload?apply=1  write
 *   /ss3-physics-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 3'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Physics';

// [adm, ca1, ca2, ca3, exam]
$data = [
    ['OGW/2013/0282', 5, 5,10, 41], // 1  Abii Victoria
    ['OGW/2013/0289', 5, 6,10, 49], // 2  Audu Victoria
    ['OGW/2013/0288', 5, 3,10, 46], // 3  Abdulrasheed Aishat
    ['OGW/2013/0325', 5, 3,10, 40], // 4  Adankat Magret
    ['OGW/2013/0311', 5, 3,10, 35], // 5  Celestine Victory
    ['OGW/2013/0315', 5, 3,10, 36], // 6  Tochi Favour
    ['OGW/2013/0294', 5, 3,10, 34], // 7  Genesis Goretti
    ['OGW/2013/0314', 5, 6,10, 31], // 8  Peter Esther
    ['OGW/2013/0326', 1, 1,10, 29], // 9  Akabo Paul
    ['OGW/2013/0316', 5, 3,10, 28], // 10 Emmanuel Favour
    ['OGW/2013/0296', 5, 4,10, 41], // 11 Odoya Favour
    ['OGW/2013/0286', 5, 3,10, 32], // 12 Abel Breakthrough
    ['OGW/2013/0301', 5, 3,10, 35], // 13 Sunday Nanfri
    ['OGW/2013/0298', 5, 2,10, 42], // 14 Jolaosho Elizabeth
    ['OGW/2013/0283', 5, 4,10, 31], // 15 Adenike Testimony
    ['OGW/2013/0291', 5, 2,10, 47], // 17 Clement Faith
    ['OGW/2013/0300', 5, 2,10, 38], // 18 Chris Segullah
    ['OGW/2013/0302', 1, 1,10, 34], // 19 Ohakwe Chibuike
    ['OGW/2013/0321', 1, 1,10, 30], // 20 Abdullahi Salamatu
    ['OGW/2013/0303', 5, 3,10, 35], // 21 Oyiwe Mansor
    ['OGW/2013/0285', 5, 2,10, 29], // 22 Ayegbeni Ernest
    ['OGW/2013/0284', 5, 2,10, 33], // 23 Adebayo Tosin
    ['OGW/2013/0304', 5, 2,10, 36], // 24 Edigbo Blessing
    ['OGW/2013/0290', 1, 1,10, 35], // 25 Ani Deborah
    ['OGW/2013/0305', 5, 2,10, 39], // 26 Umar Safiyyah
    ['OGW/2013/0317', 1, 1,10, 41], // 27 Isaac Chinemera
    ['OGW/2013/0295', 5, 2,10, 35], // 28 Joy Owoniyi
    ['OGW/2013/0307', 5, 4,10, 50], // 29 Ugwuja Emmanuella
    ['OGW/2013/0324', 5, 3,10, 35], // 30 Lorpus Cephas
    ['OGW/2013/0319', 1, 1,10, 32], // 31 Aliyu Amina
    ['OGW/2013/0297', 5, 3,10, 31], // 32 Michael Idem Miracle
    ['OGW/2013/0313', 5, 7,10, 32], // 33 Ibrahim Amina
    ['OGW/2013/0292', 5, 2,10, 34], // 34 Henry Emmanuel
    ['OGW/2013/0312', 1, 1,10, null], // 35 Daniel Godwin (exam blank on sheet)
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

echo "SS3 $SUBJECT (id $subjectId) | ".($apply?'APPLY':'DRY RUN')." | class $classId\n\n";

$getStu=$pdo->prepare("SELECT s.id, CONCAT(s.first_name,' ',s.last_name) nm FROM students s JOIN student_academic sa ON sa.student_id=s.id WHERE sa.class_id=? AND s.student_id=? LIMIT 1");
$chk=$pdo->prepare("SELECT id FROM results WHERE student_id=? AND subject_id=? AND term=? AND session=? LIMIT 1");
$map=$pdo->prepare("SELECT COUNT(*) FROM class_subjects WHERE class_id=? AND subject_id=?");

$ins=0;$upd=0;$skip=0;$err=0;$seen=[];
if ($apply){$pdo->beginTransaction();}
try {
    if ($apply){
        $map->execute([$classId,$subjectId]);
        if((int)$map->fetchColumn()===0){$pdo->prepare("INSERT INTO class_subjects (class_id,subject_id) VALUES (?,?)")->execute([$classId,$subjectId]);echo "  mapped $SUBJECT to $CLASS\n";}
    }
    foreach ($data as [$adm,$c1,$c2,$c3,$ex]) {
        $getStu->execute([$classId,$adm]); $stu=$getStu->fetch(PDO::FETCH_ASSOC);
        if(!$stu){echo "  NOT IN CLASS: $adm\n";$err++;continue;}
        if(isset($seen[$adm])){echo "  DUPLICATE SKIPPED: $adm\n";$skip++;continue;}
        $seen[$adm]=1;
        $sid=(int)$stu['id'];
        if($c1===null && $ex===null){echo "  blank: $adm\n";$skip++;continue;}
        $exNum = $ex === null ? 0 : $ex;
        $total=$c1+$c2+$c3+$exNum; [$g,$rem]=$gradeFor((float)$total);
        if($apply){
            $chk->execute([$sid,$subjectId,$TERM,$SESSION]); $rid=$chk->fetchColumn();
            if($rid){
                $pdo->prepare("UPDATE results SET class_id=?,ca1=?,ca2=?,ca3=?,exam=?,total_score=?,grade=?,remarks=?,
                               status=CASE WHEN status='Approved' THEN 'Approved' ELSE 'Submitted' END,updated_at=NOW() WHERE id=?")
                    ->execute([$classId,$c1,$c2,$c3,$exNum,$total,$g,$rem,$rid]); $upd++;
            } else {
                $pdo->prepare("INSERT INTO results (uuid,student_id,subject_id,class_id,term,session,result_type,ca1,ca2,ca3,exam,total_score,grade,remarks,status,is_locked,is_published,added_by,approved_by)
                    VALUES (?,?,?,?,?,?,'Normal',?,?,?,?,?,?,?,'Submitted',0,0,NULL,NULL)")
                    ->execute([bin2hex(random_bytes(18)),$sid,$subjectId,$classId,$TERM,$SESSION,$c1,$c2,$c3,$exNum,$total,$g,$rem]); $ins++;
            }
        } else { printf("  %-14s %-24s %2d+%2d+%2d+%s = %3d %s\n",$adm,$stu['nm'],$c1,$c2,$c3,$ex===null?'--':$ex,$total,$g); $ins++; }
    }
    if($apply){$pdo->commit();}
} catch(Throwable $e){ if($apply&&$pdo->inTransaction()){$pdo->rollBack();} echo "ROLLED BACK: ".$e->getMessage()."\n"; exit; }
echo "\n".($apply?'DONE':'DRY RUN').": inserted=$ins updated=$upd blank=$skip errors=$err\n";
