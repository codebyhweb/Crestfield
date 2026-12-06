<?php
/**
 * ss2-mathematics-upload.php - SS 2 First Term: Mathematics.
 * The sheet has CA TOTAL and TOTAL columns - both are SKIPPED.
 * Only 1st CA, 2nd CA, 3rd CA and Exam are taken;
 * total = ca1+ca2+ca3+exam (system). 1st CA is a flat 10 on this sheet.
 *
 *   /ss2-mathematics-upload          dry run
 *   /ss2-mathematics-upload?apply=1  write
 *   /ss2-mathematics-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 2'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Mathematics';

// [adm, ca1, ca2, ca3, exam]  -- sheet CA TOTAL and TOTAL columns ignored
$data = [
    ['OGW/2014/0237',10, 8, 7, 24], // 1  Abdulrahman Abdulmalik
    ['OGW/2014/0238',10, 9, 9, 59], // 2  B. Abiodun
    ['OGW/2014/0239',10, 8, 7, 36], // 3  Bright Achuja
    ['OGW/2014/0240',10, 8, 8, 42], // 4  Yusuf Abdulrazaq
    ['OGW/2014/0241',10, 9, 7, 44], // 5  Favour Anthony
    ['OGW/2014/0242',10, 7, 8, 39], // 6  Augustina Anthony
    ['OGW/2014/0243',10, 6, 7, 35], // 7  Emmanuel Ajah
    ['OGW/2014/0244',10, 9,10, 43], // 8  Emmanuela Attah
    ['OGW/2014/0245',10, 6, 8, 20], // 9  Kingsley Agbo
    ['OGW/2014/0246',10, 7, 8, 35], // 10 Esther Angwe
    ['OGW/2014/0247',10, 7, 7, 28], // 11 Virtue Chijindu
    ['OGW/2014/0248',10, 9, 7, 47], // 12 Prosper Chinwuba
    ['OGW/2014/0249',10, 8, 7, 34], // 13 Lorina Danjuma
    ['OGW/2014/0250',10, 8, 8, 40], // 14 P. David
    ['OGW/2014/0251',10, 8, 7, 33], // 15 Emmanuel Danlami
    ['OGW/2014/0252',10, 7, 7, 22], // 16 David Miracle
    ['OGW/2014/0253',10, 8, 8, 36], // 17 Angela Ezechukwu
    ['OGW/2014/0254',10, 7, 8, 35], // 18 Samuel Eric
    ['OGW/2014/0255',10, 7, 7, 33], // 19 Anietie Emmanuel
    ['OGW/2014/0256',10, 7, 8, 34], // 20 Godbest Edibe
    ['OGW/2014/0257',10, 8, 8, 48], // 21 Godness Francis
    ['OGW/2014/0258',10, 9, 6, 23], // 22 Favour Igwe
    ['OGW/2014/0259',10, 7, 8, 40], // 23 Hafsat Iliyasu
    ['OGW/2014/0260',10, 8, 8, 32], // 24 F. Inyang
    ['OGW/2014/0261',10, 7, 7, 37], // 25 Agiende Justine
    ['OGW/2014/0262',10, 8, 8, 36], // 26 Martha Michael
    ['OGW/2014/0263',10, 7, 7, 22], // 27 Halima Mohammed
    ['OGW/2014/0264',10, 9, 8, 47], // 28 Agnes Nwachi
    ['OGW/2014/0265',10, 7, 8, 42], // 29 A. Nyirongo
    ['OGW/2014/0266',10, 8, 7, 21], // 30 Precious Okpaleke
    ['OGW/2014/0267',10, 7, 8, 42], // 31 David Ejiofor
    ['OGW/2014/0268',10, 7, 8, 32], // 32 Ayokunle Olaiya
    ['OGW/2014/0269',10,10, 9, 54], // 33 Chimamada Okolie
    ['OGW/2014/0270',10, 8, 8, 45], // 34 T. Osita
    ['OGW/2014/0271',10, 8, 8, 36], // 35 Esther Onyema
    ['OGW/2014/0272',10, 7, 8, 43], // 36 Anuoluwapo Ogun
    ['OGW/2014/0273',10, 7, 8, 26], // 37 Kuyet Philip
    ['OGW/2014/0274',10, 8, 8, 35], // 38 Favour Samuel
    ['OGW/2014/0275',10, 7, 8, 33], // 39 Domilola Sadiku
    ['OGW/2014/0276',10, 9, 8, 25], // 40 B. U. (Ubylfrank Blessing)
    ['OGW/2014/0277',10, 8, 8, 34], // 41 Jane Udaya
    ['OGW/2014/0278',10, 6, 9, 41], // 42 Miracle Tochi
    ['OGW/2014/0279',10, 7, 7, 30], // 43 Joseph Nicholas
    ['OGW/2014/0280',10, 8, 7, 23], // 44 Vincent Kaatyo
    ['OGW/2014/0281',10, 7, 7, 25], // 45 Precious Ugbeh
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

$getStu=$pdo->prepare("SELECT s.id FROM students s JOIN student_academic sa ON sa.student_id=s.id WHERE sa.class_id=? AND s.student_id=? LIMIT 1");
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
        $getStu->execute([$classId,$adm]); $sid=(int)($getStu->fetchColumn() ?: 0);
        if(!$sid){echo "  NOT IN CLASS: $adm\n";$err++;continue;}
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
        } else { printf("  %-14s %2d+%2d+%2d+%2d = %3d %s\n",$adm,$c1,$c2,$c3,$ex,$total,$g); $ins++; }
    }
    if($apply){$pdo->commit();}
} catch(Throwable $e){ if($apply&&$pdo->inTransaction()){$pdo->rollBack();} echo "ROLLED BACK: ".$e->getMessage()."\n"; exit; }
echo "\n".($apply?'DONE':'DRY RUN').": inserted=$ins updated=$upd blank=$skip errors=$err\n";
