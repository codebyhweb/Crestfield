<?php
/**
 * ss3-digital-tech-upload.php - SS 3 First Term: Digital Tech.
 * Sheet: 1st CA, 2nd CA, 3rd CA, (CA TOTAL - SKIP), EXAM. total = ca1+ca2+ca3+exam.
 * Rows 22, 40 and 43 (row 40 struck through) are skipped where no exam is written.
 *
 *   /ss3-digital-tech-upload          dry run
 *   /ss3-digital-tech-upload?apply=1  write
 *   /ss3-digital-tech-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 3'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Digital Tech';

// [adm, ca1, ca2, ca3, exam]
$data = [
    ['OGW/2013/0282', 8, 7, 9, 32], // 1  Abii Victoria
    ['OGW/2013/0289',10, 7, 9, 47], // 2  Audu Victoria
    ['OGW/2013/0288', 5, 7, 9, 39], // 3  Abdulrasheed Aishat
    ['OGW/2013/0325', 4, 7, 9, 34], // 4  Adankat Magret
    ['OGW/2013/0311',10, 7, 9, 41], // 5  Celestine Victory
    ['OGW/2013/0315',10, 7, 9, 38], // 6  Tochi favour
    ['OGW/2013/0294', 4, 7, 9, 37], // 7  Genesis Goretii
    ['OGW/2013/0314', 3, 7, 9, 36], // 8  Peter Esther C
    ['OGW/2013/0326', 1, 7, 8, 46], // 9  Akabo Paul
    ['OGW/2013/0322',10, 7, 7, 46], // 10 Shagari Solomon
    ['OGW/2013/0318',10, 2, 9, 38], // 11 Osita Ani Precious
    ['OGW/2013/0316', 1, 6, 8, 28], // 12 Emmanuel Favour
    ['OGW/2013/0287', 2, 2, 8, 35], // 13 Abdulrahaman Zainab
    ['OGW/2013/0296',10, 7, 9, 42], // 14 Odoya favour
    ['OGW/2013/0309',10, 7, 9, 48], // 15 Panmun Dorcas
    ['OGW/2013/0286', 4, 7, 7, 46], // 16 Abel Breakthrough
    ['OGW/2013/0293', 4, 9, 9, 40], // 17 Fasasi Dora Taye
    ['OGW/2013/0301', 4, 9, 9, 41], // 18 Sunday Nanfri
    ['OGW/2013/0320', 3, 7, 8, 38], // 19 Ruben Rita
    ['OGW/2013/0298',10, 7, 9, 45], // 20 Jolaosho Elizabeth
    ['OGW/2013/0283', 8, 2, 9, 34], // 21 Adenike Testimony
    ['OGW/2013/0291', 4, 7, 9, 40], // 23 Clement Faith
    ['OGW/2013/0300', 6, 2, 9, 42], // 24 Christian Segullah
    ['OGW/2013/0302', 6, 7, 8, 36], // 25 Ohakiwe Chibuke
    ['OGW/2013/0321', 1, 7, 6, 40], // 26 Abdulahi Salamatu
    ['OGW/2013/0303', 8, 7, 9, 47], // 27 Oyiwe Mansor
    ['OGW/2013/0285',10, 2, 9, 28], // 28 Ayebeni Ernest
    ['OGW/2013/0284', 2, 7, 7, 45], // 29 Adebayo Tosin
    ['OGW/2013/0304', 4, 7, 9, 31], // 30 Edigbo Blessing
    ['OGW/2013/0290', 1, 7, 8, 42], // 31 Ani Deborah
    ['OGW/2013/0305',10, 7, 8, 32], // 32 Umar Safiyyah A
    ['OGW/2013/0317', 8, 7, 9, 47], // 33 Isaac Chiemera
    ['OGW/2013/0313',10, 2, 7, 36], // 34 Ibrahim Amina
    ['OGW/2013/0319', 1, 2, 6, 39], // 35 Aliyu Amina
    ['OGW/2013/0292', 6, 7, 7, 40], // 36 Emmanuel Henry
    ['OGW/2013/0310', 1, 2, 8, 29], // 37 Germa Godwin
    ['OGW/2013/0308',11, 2, 9, 42], // 38 David Rella
    ['OGW/2013/0331', 8, 2, 9, 34], // 39 Ese Oghine Gift
    ['OGW/2013/0297', 9, 2, 9, 34], // 41 Michael Idem Miracle
    ['OGW/2013/0330', 8, 2, 5, 24], // 42 Habila Peter
    ['OGW/2013/0312', 2, 2, 6, 34], // 43 Daniel A. Godwin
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
