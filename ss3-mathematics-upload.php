<?php
/**
 * ss3-mathematics-upload.php - SS 3 First Term: Mathematics.
 * Sheet: 1st CA, 2nd CA, 3rd CA, (CA TOTAL - SKIP), EXAM. total = ca1+ca2+ca3+exam.
 * Rows 41/45/47 (dashes = no marks) are skipped; row 48 is struck through.
 *
 *   /ss3-mathematics-upload          dry run
 *   /ss3-mathematics-upload?apply=1  write
 *   /ss3-mathematics-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 3'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Mathematics';

// [adm, ca1, ca2, ca3, exam]
$data = [
    ['OGW/2013/0287', 8, 7, 9, 42], // 1  Abdulrahman Zainab
    ['OGW/2013/0297', 8, 8, 7, 43], // 2  Michael Miracle Idem
    ['OGW/2013/0293', 9, 8, 8, 46], // 3  Fasasi Taye Dora
    ['OGW/2013/0320', 8, 7, 9, 31], // 4  Reuben Rita
    ['OGW/2013/0318', 9, 9, 8, 43], // 5  Osita Ani Precious C.
    ['OGW/2013/0309',10, 9, 8, 37], // 6  Panmun Dorcas
    ['OGW/2013/0301',10, 9, 9, 54], // 7  Sunday Nanfri M.
    ['OGW/2013/0291',10, 8, 8, 53], // 8  Clement Faith
    ['OGW/2013/0322', 9, 8, 7, 46], // 9  Shagee Solomon
    ['OGW/2013/0317', 7, 7, 8, 38], // 10 Isaac Chinemera
    ['OGW/2013/0312', 7, 6, 6, 23], // 11 Daniel Godwin
    ['OGW/2013/0302', 7, 8, 7, 39], // 12 Ohakwe Chibuike D.
    ['OGW/2013/0326', 7, 9, 8, 39], // 13 Akaabo Paul
    ['OGW/2013/0308', 8, 8, 7, 49], // 14 David Shekwoyemi Rella
    ['OGW/2013/0292', 8, 9, 8, 35], // 15 Emmanuel Henry
    ['OGW/2013/0284', 8, 8, 7, 39], // 16 Adebayo Diwatosin
    ['OGW/2013/0286', 9, 8, 8, 31], // 17 Abel Breakthrough
    ['OGW/2013/0298',10, 9, 9, 49], // 18 Jolaosho Elizabeth
    ['OGW/2013/0321', 6, 8, 7, 37], // 19 Abdullahi Salamatu
    ['OGW/2013/0296', 9, 9,10, 63], // 20 Odoya Favour Onisoya
    ['OGW/2013/0295', 7, 7, 8, 40], // 21 Owoniyi Joy
    ['OGW/2013/0282', 8, 8, 9, 46], // 22 Abii Kosi Victoria
    ['OGW/2013/0300', 7, 8, 7, 36], // 23 Chris Segullah
    ['OGW/2013/0283', 9, 7, 7, 40], // 24 Oyenuga Adenike T.
    ['OGW/2013/0288', 8, 8, 9, 61], // 25 Abdulrasheed Aishat
    ['OGW/2013/0289',10, 9, 7, 67], // 26 Audu Unekwu Victoria
    ['OGW/2013/0311',10, 8, 9, 64], // 27 Celestine Victory
    ['OGW/2013/0315', 9, 9, 7, 54], // 28 Tochi Favour A.c
    ['OGW/2013/0294', 9, 8, 7, 48], // 29 Genesis Goretti
    ['OGW/2013/0304', 8, 8, 7, 40], // 30 Edigbo Blessing M.
    ['OGW/2013/0314', 8, 9, 7, 36], // 31 Peter Esther C.
    ['OGW/2013/0290', 7, 8, 8, 44], // 32 Ani Deborah C.
    ['OGW/2013/0324', 8, 8, 7, 35], // 33 Lorpuu S. Cephas
    ['OGW/2013/0313', 7, 6, 7, 47], // 34 Ibrahim Amina
    ['OGW/2013/0319', 7, 7, 6, 24], // 35 Aliyu Amina
    ['OGW/2013/0303', 8, 8, 7, 46], // 36 Oyiwe Mansor
    ['OGW/2013/0305', 8, 9, 8, 57], // 37 Safiyyah Ahmad Umar
    ['OGW/2013/0325', 9, 8, 8, 44], // 38 Adankat Magret
    ['OGW/2013/0316', 8, 8, 7, 26], // 39 Emmanuel Favour
    ['OGW/2013/0307',10, 9, 9, 69], // 40 Ugwuja Emmanuella
    ['OGW/2013/0306', 6, null, null, null], // 41 Tajudeen Adam (dashes)
    ['OGW/2013/0310', 6, 6, 7, 32], // 42 Grame Godwin
    ['OGW/2013/0330', 6, 7, 6, 27], // 43 Habibla Peter
    ['OGW/2013/0331', 7, 7, 6, 24], // 44 Gift Ese Oghene
    ['OGW/2013/0323', 6, null, null, null], // 45 Kelechi Chibudom (dashes)
    ['OGW/2013/0285', 8, 8, 7, 33], // 46 Ayegbeni Ernest M.
    ['OGW/2013/0299', 9, null, null, null], // 47 Uchenna Esther C. (dashes)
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
        if($ex===null || $c2===null){echo "  INCOMPLETE ROW: $adm - skipped\n";$skip++;continue;}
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
