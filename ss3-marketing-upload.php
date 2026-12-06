<?php
/**
 * ss3-marketing-upload.php - SS 3 First Term: Marketing.
 * Sheet: 1st CA, 2nd CA, 3rd CA, (CA TOTAL - SKIP), EXAM. total = ca1+ca2+ca3+exam.
 * Rows 42 (exam blank) and 47/48 (duplicates of 19/47) are skipped.
 *
 *   /ss3-marketing-upload          dry run
 *   /ss3-marketing-upload?apply=1  write
 *   /ss3-marketing-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 3'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Marketing';

// [adm, ca1, ca2, ca3, exam]
$data = [
    ['OGW/2013/0282',10, 8, 6, 64], // 1  Abii Victoria Kosi
    ['OGW/2013/0283',10, 8, 7, 56], // 2  Adenike Testimony O.
    ['OGW/2013/0284',10,10, 8, 62], // 3  Adebayo Tosin
    ['OGW/2013/0285', 9, 2, 2, 45], // 4  Ayegbeni Ernest Moses
    ['OGW/2013/0286', 9,10, 9, 61], // 5  Abel Breakthrough
    ['OGW/2013/0287',10, 2, 2, 64], // 6  Abdulrahman Zainab
    ['OGW/2013/0288',10, 8, 9, 68], // 7  Abdulrasheed Aishat
    ['OGW/2013/0289',10, 8, 9, 67], // 8  Audu Victoria
    ['OGW/2013/0290', 8,10, 8, 55], // 9  Ani Deborah
    ['OGW/2013/0291', 9,10, 8, 61], // 10 Clement Faith
    ['OGW/2013/0292', 2,10, 8, 60], // 11 Emmanuel Henry
    ['OGW/2013/0293', 8, 8, 9, 65], // 12 Fasasi Dora Taye
    ['OGW/2013/0294',10,10, 8, 60], // 13 Genesis Goretti
    ['OGW/2013/0295', 2, 8, 8, 56], // 14 Owoniyi Joy
    ['OGW/2013/0296', 9,10, 9, 65], // 15 Odoya Favour Onisoya
    ['OGW/2013/0297', 9,10, 8, 64], // 16 Michael Idem Miracle
    ['OGW/2013/0298',10,10, 8, 62], // 17 Jolaosho Elizabeth
    ['OGW/2013/0299', 8, 8, 9, 58], // 18 Uchenna / Chiemera Esther (exam 58)
    ['OGW/2013/0300', 6, 2, 2, 58], // 19 Christian Segullah
    ['OGW/2013/0301', 8, 8, 7, 64], // 20 Sunday Manfri Mandar
    ['OGW/2013/0303', 9,10, 9, 67], // 21 Oyiwe Mansor
    ['OGW/2013/0304', 9, 5, 2, 55], // 22 Edigbo Blessing
    ['OGW/2013/0305', 8,10, 8, 63], // 23 Safiyyad Ahmad Umar
    ['OGW/2013/0306', 2,10, 7, 63], // 24 Tajudeen Adam
    ['OGW/2013/0307',10,10, 8, 65], // 25 Ugwuja Emmanuella
    ['OGW/2013/0308',10, 8, 8, 62], // 26 David S. Rella
    ['OGW/2013/0302', 9,10, 6, 46], // 27 Ohakwe Chibuike D.
    ['OGW/2013/0309',10, 2, 2, 54], // 28 Panmun Dorcas
    ['OGW/2013/0310', 2,10, 8, 54], // 29 Grema Godwin
    ['OGW/2013/0311', 9,10, 9, 65], // 30 Celestine Victory
    ['OGW/2013/0315',10,10, 9, 69], // 31 Tochi Favour
    ['OGW/2013/0312',10, 6, 7, 56], // 32 Daniel Godwin
    ['OGW/2013/0313', 2, 5, 2, 60], // 33 Ibrahim Aminat
    ['OGW/2013/0314', 8, 8, 7, 48], // 34 Peter Esther Chinoso
    ['OGW/2013/0316', 5, 8, 9, 58], // 35 Emmanuel Favour
    ['OGW/2013/0317', 9, 8, 8, 61], // 36 Isaac Chiemere
    ['OGW/2013/0318', 9,10, 9, 60], // 37 Osita Ani Precious
    ['OGW/2013/0319', 2, 2, 2, 57], // 38 Aliyu Amina
    ['OGW/2013/0320', 9,10, 8, 54], // 39 Reuben Rita Auta
    ['OGW/2013/0321', 2,10, 8, 55], // 40 Abdullahi Salamatu
    ['OGW/2013/0322', 2,10, 7, 54], // 41 Shagee Solomon
    ['OGW/2013/0323', 2,10, 8, null], // 42 Greatman Chibudum (exam blank)
    ['OGW/2013/0324', 8,10, 8, 61], // 43 Torpuu S. Cephas
    ['OGW/2013/0325',10, 2, 2, 64], // 44 Adankat Margret
    ['OGW/2013/0326', 9,10, 8, 55], // 45 Akaabo Paul
    ['OGW/2013/0330', 2, 8, 9, 63], // 46 Habila Peter Nicholas
    ['OGW/2013/0331', 9, 8, 8, 63], // 47 Gift Ese Oghene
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
        if($ex===null){echo "  NO EXAM MARK: $adm - skipped\n";$skip++;continue;}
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
