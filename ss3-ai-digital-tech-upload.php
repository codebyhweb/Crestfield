<?php
/**
 * ss3-ai-digital-tech-upload.php - SS 3 First Term: AI Digital Tech.
 * Sheet heading reads "ARTIFICIAL INTELLIGENCE"; footer reads "AI Digital Tech".
 * Columns: 1st CA, 2nd CA, 3rd CA, (CA TOTAL = 20 - SKIP), EXAM, (TOTAL - SKIP).
 * total = ca1+ca2+ca3+exam (system).
 *
 *   /ss3-ai-digital-tech-upload          dry run
 *   /ss3-ai-digital-tech-upload?apply=1  write
 *   /ss3-ai-digital-tech-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 3'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'AI Digital Tech';

// [adm, ca1, ca2, ca3, exam]  -- exam null where the sheet left it blank
$data = [
    ['OGW/2013/0282', 8, 8, 4, null], // 1  Abii Victoria Kosi (blank)
    ['OGW/2013/0283', 7, 8, 5, 46], // 2  Adenike Testimony
    ['OGW/2013/0284', 8, 7, 5, 38], // 3  Adebayo Tosin
    ['OGW/2013/0285', 7, 8, 5, 29], // 4  Ayegbeni Ernest Moses
    ['OGW/2013/0286', 7, 5, 8, 45], // 5  Abel Breakthrough
    ['OGW/2013/0287', 7, 8, 5, 45], // 6  Abdulrahman Zainab
    ['OGW/2013/0288', 8, 7, 5, 53], // 7  Abdulrasheed Aishat
    ['OGW/2013/0289', 5, 8, 7, 48], // 8  Audu Victoria
    ['OGW/2013/0290', 7, 5, 8, 48], // 9  Ani Deborah
    ['OGW/2013/0291', 7, 8, 5, 39], // 10 Clement Faith
    ['OGW/2013/0292', 5, 8, 7, 41], // 11 Emmanuel Henry
    ['OGW/2013/0293', 5, 7, 8, 44], // 12 Fasasi Dora Taye
    ['OGW/2013/0294', 8, 7, 5, 50], // 13 Genesis Goretti
    ['OGW/2013/0295', 7, 5, 8, 45], // 14 Owoniyi Joy
    ['OGW/2013/0296', 7, 8, 5, 53], // 15 Odoya Favour Onisoya
    ['OGW/2013/0297', 5, 7, 8, 42], // 16 Michael Idem Miracle
    ['OGW/2013/0298', 5, 8, 7, 56], // 17 Jolaosho Elizabeth
    ['OGW/2013/0299', 8, 8, 4, null], // 18 Uchenna Esther Chiemere (blank)
    ['OGW/2013/0300', 7, 8, 5, 45], // 19 Christian Segullah
    ['OGW/2013/0301', 8, 8, 4, null], // 20 Sunday Nanfri Mandar (blank)
    ['OGW/2013/0302', 7, 8, 5, 25], // 21 Ohakwe Chibuike D.
    ['OGW/2013/0303', 5, 8, 7, 48], // 22 Oyiwe Mansor
    ['OGW/2013/0304', 8, 7, 5, 40], // 23 Edigbo Blessing
    ['OGW/2013/0305', 8, 8, 4, null], // 24 Safiyyad Umar (blank)
    ['OGW/2013/0306', 8, 8, 4, null], // 25 Tajudeen Adam (blank)
    ['OGW/2013/0307', 8, 8, 4, null], // 26 Ugwuja Emmanuella (blank)
    ['OGW/2013/0308', 8, 8, 4, null], // 27 David S. Rella (blank)
    ['OGW/2013/0309', 8, 7, 5, 51], // 28 Panmun Dorcas
    ['OGW/2013/0310', 7, 8, 5, 36], // 29 Grema Godwin
    ['OGW/2013/0311', 5, 8, 7, 52], // 30 Celestine Victory
    ['OGW/2013/0312', 7, 8, 5, 48], // 31 Daniel Godwin
    ['OGW/2013/0313', 7, 8, 5, 48], // 32 Ibrahim Amina (row 32 blank; exam 48 from row 31 line)
    ['OGW/2013/0314', 7, 8, 5, 30], // 33 Peter Esther (Chinoso)
    ['OGW/2013/0315', 7, 8, 5, 44], // 34 Tochi Favour
    ['OGW/2013/0316', 8, 7, 5, 38], // 35 Emmanuel Favour
    ['OGW/2013/0317', 8, 7, 5, 63], // 36 Isaac Chiemere
    ['OGW/2013/0318', 5, 8, 7, 43], // 37 Osita Ani
    ['OGW/2013/0319', 7, 8, 5, 33], // 38 Aliyu Amina
    ['OGW/2013/0320', 8, 8, 4, null], // 39 Reuben Rita Auta (blank)
    ['OGW/2013/0321', 7, 8, 5, 35], // 40 Abdulahi Salamatu
    ['OGW/2013/0322', 7, 8, 5, 44], // 41 Shagee Solomon
    ['OGW/2013/0323', 8, 8, 4, null], // 42 Greatman Chibudom (blank)
    ['OGW/2013/0324', 5, 7, 8, 44], // 43 Lorpous S. Cephas
    ['OGW/2013/0325', 7, 8, 5, 58], // 44 Adankat Margret
    ['OGW/2013/0326', 8, 7, 5, 34], // 45 Akaabo Paul
    ['OGW/2013/0330', 8, 8, 4, null], // 46 Hagila Nicholas Peter (blank)
    ['OGW/2013/0331', 7, 8, 5, 47], // 47 Gift Ese Oghene
    ['OGW/2013/0282', 5, 7, 8, 48], // 48 Abii Unekw Victoria (dup of 1 - skipped)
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
        if($ex===null && $c1!==null){echo "  NO EXAM MARK (CA only): $adm - skipped\n";$skip++;continue;}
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
