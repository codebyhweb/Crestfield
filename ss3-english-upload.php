<?php
/**
 * ss3-english-upload.php - SS 3 First Term: English Language.
 * Sheet: 1st CA, 2nd CA, 3rd CA, (CA TOTAL - SKIP), EXAM. total = ca1+ca2+ca3+exam.
 * 3rd CA is a flat 10 for every row on this sheet.
 * Row 18 is struck out; rows 25 (dashes) and 41 (dashes) are skipped.
 *
 *   /ss3-english-upload          dry run
 *   /ss3-english-upload?apply=1  write
 *   /ss3-english-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 3'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'English Language';

// [adm, ca1, ca2, ca3, exam]
$data = [
    ['OGW/2013/0282', 8, 8,10, 60], // 1  Abii Victoria Kosi
    ['OGW/2013/0283', 8, 7,10, 60], // 2  Adenike Testimony O.
    ['OGW/2013/0284', 7, 8,10, 60], // 3  Adebayo Tosin
    ['OGW/2013/0285', 8, 7,10, 46], // 4  Ayegbeni Earnest M.
    ['OGW/2013/0286', 7, 8,10, 52], // 5  Abel Breakthrough
    ['OGW/2013/0288', 8, 7,10, 53], // 6  Abdulrasheed Aishat
    ['OGW/2013/0287', 7, 8,10, 51], // 7  Abdulrahman Zainab
    ['OGW/2013/0289', 8, 8,10, 68], // 8  Audu Victoria
    ['OGW/2013/0290', 7, 8,10, 46], // 9  Ani Deborah
    ['OGW/2013/0291', 8, 7,10, 58], // 10 Clement Faith
    ['OGW/2013/0292', 8, 7,10, 58], // 11 Emmanuel Henry
    ['OGW/2013/0293', 7, 8,10, 51], // 12 Fasasi Dora Taye
    ['OGW/2013/0294', 7, 8,10, 43], // 13 Genesis Goretti
    ['OGW/2013/0295', 7, 8,10, 55], // 14 Owoniyi Joy
    ['OGW/2013/0296', 8, 7,10, 61], // 15 Odoya Favour Onisoya
    ['OGW/2013/0297', 8, 8,10, 57], // 16 Michael Idem Miracle
    ['OGW/2013/0298', 8, 8,10, 59], // 17 Jolaosho Elizabeth
    ['OGW/2013/0300', 7, 8,10, 54], // 19 Christian Segullah
    ['OGW/2013/0301', 8, 8,10, 62], // 20 Sunday Nanfri Mandar
    ['OGW/2013/0302', 7, 8,10, 58], // 21 Ohakwe Chibuike A.
    ['OGW/2013/0303', 7, 8,10, 57], // 22 Oyiwe Mansor
    ['OGW/2013/0304', 7, 8,10, 44], // 23 Edigbo Blessing
    ['OGW/2013/0305', 7, 8,10, 59], // 24 Safiyyah Ahmad Umar
    ['OGW/2013/0307', 8, 8,10, 60], // 26 Ugwuja Emmanuella
    ['OGW/2013/0308', 7, 8,10, 55], // 27 David S. Bella
    ['OGW/2013/0309', 7, 8,10, 70], // 28 Panmun Dorcas
    ['OGW/2013/0310', 7, 8,10, 46], // 29 Grema Godwin
    ['OGW/2013/0311', 8, 8,10, 52], // 30 Celestine Victory
    ['OGW/2013/0312', 8, 7,10, 51], // 31 Daniel Godwin
    ['OGW/2013/0313', 7, 8,10, 48], // 32 Ibrahim Amina O.
    ['OGW/2013/0314', 7, 8,10, 58], // 33 Peter Esther C.
    ['OGW/2013/0315', 8, 8,10, 40], // 34 Tochi Favour A.c
    ['OGW/2013/0316', 7, 8,10, 60], // 35 Emmanuel Favour
    ['OGW/2013/0317', 7, 8,10, 58], // 36 Isaac Chiemerem
    ['OGW/2013/0318', 8, 8,10, 58], // 37 Osita Ani Precious
    ['OGW/2013/0319', 7, 8,10, 39], // 38 Aliyu Amina
    ['OGW/2013/0320', 8, 7,10, 41], // 39 Ruben Rita Auta
    ['OGW/2013/0321', 7, 8,10, 48], // 40 Abdullahi Salamatu
    ['OGW/2013/0322', 7, 8,10, 58], // 42 Shagee Solomon
    ['OGW/2013/0324', 8, 7,10, 61], // 43 Lorpau S. Cephas
    ['OGW/2013/0325', 7, 8,10, 48], // 44 Adankat Magret
    ['OGW/2013/0326', 7, 8,10, 40], // 45 Akaabo Paul
    ['OGW/2013/0330', 8, 7,10, 47], // 46 Habila Peter Nicholas
    ['OGW/2013/0331', 8, 7,10, 45], // 47 Gift Ese Oghene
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
