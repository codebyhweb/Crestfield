<?php
/**
 * ss3-agricultural-science-upload.php - SS 3 First Term: Agricultural Science.
 * Sheet: 1st CA, 2nd CA, 3rd CA, (CA TOTAL - SKIP), EXAM. total = ca1+ca2+ca3+exam.
 *
 *   /ss3-agricultural-science-upload          dry run
 *   /ss3-agricultural-science-upload?apply=1  write
 *   /ss3-agricultural-science-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 3'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Agricultural Science';

// [adm, ca1, ca2, ca3, exam]
$data = [
    ['OGW/2013/0297', 9, 8, 7, 59], // 1  Michael Miracle
    ['OGW/2013/0311', 9, 9, 9, 66], // 2  Celestine Victory
    ['OGW/2013/0315', 8,10, 8, 66], // 3  Tochi Favour
    ['OGW/2013/0294', 9, 6, 8, 53], // 4  Genesis Goreti
    ['OGW/2013/0314', 7, 6, 9, 24], // 5  Chinedu Esther
    ['OGW/2013/0313', 9, 8, 8, 41], // 6  Ibrahim Amina
    ['OGW/2013/0325', 7, 8, 9, 58], // 7  Adankat Magret
    ['OGW/2013/0316', 7, 8, 8, 49], // 8  Emmanuel Favour
    ['OGW/2013/0326', 9, 8, 4, 54], // 9  Akaabo Paul
    ['OGW/2013/0317', 6, 6, 8, 50], // 10 Isaac Chiemerem
    ['OGW/2013/0285', 9,10, 6, 28], // 11 Ayegbeni Ernest
    ['OGW/2013/0312', 8, 8, 5, 45], // 12 Daniel Godwin
    ['OGW/2013/0284',10, 9, 9, 38], // 13 Adebayo Tosin
    ['OGW/2013/0305', 9, 9, 9, 67], // 14 Safiyat Umar
    ['OGW/2013/0303', 9, 8, 9, 66], // 15 Oyiwe Mansor
    ['OGW/2013/0307', 7, 9, 7, 69], // 16 Ugonjua Emmanuella
    ['OGW/2013/0286', 8, 6, 9, 45], // 17 Abel Breakthrough
    ['OGW/2013/0292', 7, 6, 7, 54], // 18 Emmanuel Henry
    ['OGW/2013/0298', 8, 8, 8, 57], // 19 Jolaosho Tomitope
    ['OGW/2013/0295', 9, 6, 9, 43], // 20 Owoniyi Joy
    ['OGW/2013/0300', 6, 8, 9, 63], // 21 Chris Segullah
    ['OGW/2013/0296', 9, 9, 6, 62], // 22 Odoya Favour
    ['OGW/2013/0302', 9, 8, 9, 54], // 23 Ohakiwe Chibuike
    ['OGW/2013/0282', 8, 9, 9, 66], // 24 Abii Kosis Victoria
    ['OGW/2013/0283', 9, 8, 8, 60], // 25 Oyenuga Adenike
    ['OGW/2013/0301', 9, 8, 6, 64], // 26 Nanfri Sunday
    ['OGW/2013/0324',10,10, 8, 43], // 27 Lorpnu S. Cephas
    ['OGW/2013/0304', 8, 9, 6, 46], // 28 Edigbo Blessing
    ['OGW/2013/0319',10, 9, 8, 40], // 29 Aliyu Amina
    ['OGW/2013/0321', 9, 8, 8, 39], // 30 Abdulahi Salamat
    ['OGW/2013/0290', 9, 9, 8, 67], // 31 Ani Deborah
    ['OGW/2013/0291', 9, 8, 9, 66], // 32 Clement Faith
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
