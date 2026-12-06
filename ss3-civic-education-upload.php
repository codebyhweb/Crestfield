<?php
/**
 * ss3-civic-education-upload.php - SS 3 First Term: Civic Education.
 * Sheet: 1st CA, 2nd CA, 3rd CA, (CA TOTAL - SKIP), EXAM. total = ca1+ca2+ca3+exam.
 * Row 40 Tajudeen Adam only has 1st CA (7); row 48 is blank.
 *
 *   /ss3-civic-education-upload          dry run
 *   /ss3-civic-education-upload?apply=1  write
 *   /ss3-civic-education-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 3'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Civic Education';

// [adm, ca1, ca2, ca3, exam]
$data = [
    ['OGW/2013/0297',10, 8,10, 28], // 1  Michael Miracle Idem
    ['OGW/2013/0287', 7, 7,10, 24], // 2  Abdulrahman Zainab
    ['OGW/2013/0293',10, 9,10, 29], // 3  Fasasi Taye Dora
    ['OGW/2013/0301', 8, 7, 8, 23], // 4  Sunday Nanfri M.
    ['OGW/2013/0318',10, 8,10, 28], // 5  Osita Ani Precious C.
    ['OGW/2013/0289',10, 8,10, 28], // 6  Audu Unekwu Victoria
    ['OGW/2013/0288',10, 8,10, 28], // 7  Abdulrasheed Aishat
    ['OGW/2013/0311', 8, 8, 8, 24], // 8  Celestine Victory O.
    ['OGW/2013/0315', 8, 8, 8, 24], // 9  Tochi Favour A.c.
    ['OGW/2013/0294', 8, 8, 8, 24], // 10 Genesis Goretii
    ['OGW/2013/0312', 7, 8, 8, 23], // 11 Daniel Godwin
    ['OGW/2013/0307',10,10, 9, 29], // 12 Ugwuja Emmanuella
    ['OGW/2013/0324', 8, 8, 8, 24], // 13 Lorpau Shagbua Cephas
    ['OGW/2013/0313', 8, 8, 8, 24], // 14 Ibrahim Amina D.
    ['OGW/2013/0291', 8, 8, 8, 24], // 15 Clement Faith
    ['OGW/2013/0304', 8,10, 8, 28], // 16 Edigbo Blessing Owive
    ['OGW/2013/0314', 7, 8, 8, 23], // 17 Peter Esther Chinonso
    ['OGW/2013/0305', 7, 8, 8, 23], // 18 Safiyyah Ahmad U.
    ['OGW/2013/0284', 8, 7, 8, 23], // 19 Adebayo Tosin
    ['OGW/2013/0285', 8, 7, 7, 22], // 20 Ayegbeni Ernest M.
    ['OGW/2013/0283', 8, 8, 8, 24], // 21 Oyenuga Adenike T.
    ['OGW/2013/0282', 8,10,10, 28], // 22 Abii Victoria G.
    ['OGW/2013/0300', 8, 8, 8, 24], // 23 Segullah Cbris
    ['OGW/2013/0298', 8, 8, 8, 24], // 24 Jolaosho Elizabeth
    ['OGW/2013/0296', 8, 8, 8, 24], // 25 Odoya Favour Onisoya
    ['OGW/2013/0286', 8, 8, 8, 24], // 26 Abel Breakthrough
    ['OGW/2013/0303', 8, 8, 8, 24], // 27 Oyiwe Mansoor
    ['OGW/2013/0292', 8, 8, 8, 24], // 28 Emmanuel Henry
    ['OGW/2013/0295', 8, 8, 8, 24], // 29 Owoniyi Joy
    ['OGW/2013/0302', 8, 7, 7, 22], // 30 Ohakwe Chibuike D.
    ['OGW/2013/0290', 8,10, 8, 26], // 31 Ani Deborah Chinoye
    ['OGW/2013/0319', 5, 6, 7, 18], // 32 Aliyu Amina Hadiya
    ['OGW/2013/0331', 8, 8,10, 26], // 33 Ese Oghene Gift
    ['OGW/2013/0321', 7, 7, 7, 21], // 34 Abdullahi Salamatu
    ['OGW/2013/0323', 7, 8, 8, 23], // 35 Kelechi Chibudom
    ['OGW/2013/0320', 8,10,10, 28], // 36 Preuben Rita
    ['OGW/2013/0309', 8, 9,10, 26], // 37 Panmun Dorcas
    ['OGW/2013/0322', 8, 7, 7, 21], // 38 Shagee Solomon
    ['OGW/2013/0317', 8, 8, 7, 22], // 39 Isaac Chiemerem
    ['OGW/2013/0330', 8, 2, 2, 10], // 41 Habila Peter
    ['OGW/2013/0310', 2, 2, 6, 10], // 42 Grama Godwin
    ['OGW/2013/0326', 8, 8, 7, 22], // 43 Akapo Paul
    ['OGW/2013/0299', 8, 8,10, 26], // 44 Uchena Esther C.
    ['OGW/2013/0316', 8,10,10, 28], // 45 Emmanuel Favour
    ['OGW/2013/0325', 8, 8, 8, 24], // 46 Adankat Magret
    ['OGW/2013/0308', 8, 9,10, 27], // 47 David Shekwoyemi Rella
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
