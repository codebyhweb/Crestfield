<?php
/**
 * ss3-biology-upload.php - SS 3 First Term: Biology.
 * Sheet: 1st CA, 2nd CA, 3rd CA, (CA TOTAL - SKIP), EXAM. total = ca1+ca2+ca3+exam.
 * Rows left blank on the sheet (1, 3) are skipped.
 *
 *   /ss3-biology-upload          dry run
 *   /ss3-biology-upload?apply=1  write
 *   /ss3-biology-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 3'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Biology';

// [adm, ca1, ca2, ca3, exam]
$data = [
    ['OGW/2013/0309', 2, 5, 7, 43], // 2  Dorcas Panmun
    ['OGW/2013/0287', 2, 5, 7, 43], // 4  Abdulrahman Zainab
    ['OGW/2013/0318', 2, 5, 7, 43], // 5  Osita Ani Precious
    ['OGW/2013/0310',10, 7, 5, 40], // 5b Greeme Godwin
    ['OGW/2013/0308',10, 7, 5, 40], // 7  David Shekwoyemi Rella
    ['OGW/2013/0323', 7, 6, 4, 32], // 8  Keibech Chibudom
    ['OGW/2013/0331', 7, 6, 4, 32], // 9  Ese Oghene Gift
    ['OGW/2013/0291',10, 5, 5, 58], // 11 Clement Faith
    ['OGW/2013/0315',10, 8, 5, 50], // 12 Favour Tochi
    ['OGW/2013/0322',10, 8, 5, 50], // 13 Shagee Solomon (CA blank on sheet)
    ['OGW/2013/0314',10, 5, 5, 30], // 14 Peter Esther
    ['OGW/2013/0290', 2, 5, 7, 46], // 15 Deborah Ani
    ['OGW/2013/0319', 2, 8, 7, 54], // 16 Aliyu Amina Hauwa
    ['OGW/2013/0301',10, 8, 3, 53], // 17 Nasfri Mandar Sunday
    ['OGW/2013/0297', 2, 9, 7, 48], // 18 Michael Miracle Idem
    ['OGW/2013/0325', 6, 5, 6, 40], // 23 Margret Adankat
    ['OGW/2013/0303',10, 5, 8, 58], // 26 Odo / Mansor
    ['OGW/2013/0285',10, 7, 5, 40], // 27 Earnest Enike Ayegbeni
    ['OGW/2013/0286', 5, 5, 5, 51], // 32 Breakthrough Abel
    ['OGW/2013/0289',10, 6, 6, 52], // 33 Olakunle Roqibat
    ['OGW/2013/0304',10, 5, 5, 32], // 25 Edigbo Blessing Gode
    ['OGW/2013/0295', 6, 7, 5, 30], // 20 Joy Owoniyi
    ['OGW/2013/0282',10, 5, 5, 47], // 38 Haji Christabel Kosi
    ['OGW/2013/0283',10, 6, 5, 58], // 37 Adenike
    ['OGW/2013/0317', 8, 5, 5, 49], // 30 Isaac Chiemerem
    ['OGW/2013/0284',10, 5, 8, 49], // 31 Adebayo Abu Ohulayomi
    ['OGW/2013/0300', 6, 7, 5, 47], // 21 Chris Segullah
    ['OGW/2013/0320',10, 5, 8, 58], // 39 Rita Auta Ruben
    ['OGW/2013/0311',10, 5, 6, 46], // 21b Celestino Victory
    ['OGW/2013/0288',10, 5, 6, 46], // 32b Aishat Abdulrasheed
    ['OGW/2013/0305',10, 5, 5, 30], // 35 Safiyah Ahmad Umar
    ['OGW/2013/0313', 2, 6, 5, 43], // 15b Amina Ibrahim
    ['OGW/2013/0316',10, 6, 6, 45], // 45 Emmanuel Favour
    ['OGW/2013/0292', 2, 5, 7, 40], // 46 Emmanuel Henry
    ['OGW/2013/0293',10, 6, 4, 43], // 47 Doraly Michael
    ['OGW/2013/0312', 2, 8, 5, 43], // 48 Daniel Godwin
    ['OGW/2013/0326',10, 5, 5, 30], // 42 Paul Akaabo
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
