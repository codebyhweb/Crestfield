<?php
/**
 * ss2-ai-digital-tech-upload.php - SS 2 First Term: AI Digital Tech.
 * Sheet: SUBJECT "Artificial Intelligence", CLASS SS 2, TERM FIRST.
 * The sheet has CA TOTAL and TOTAL columns - both are SKIPPED.
 * Only 1st CA, 2nd CA, 3rd CA and Exam are taken;
 * total = ca1+ca2+ca3+exam (system). 3rd CA is a flat 20 on this sheet.
 *
 *   /ss2-ai-digital-tech-upload          dry run
 *   /ss2-ai-digital-tech-upload?apply=1  write
 *   /ss2-ai-digital-tech-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 2'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'AI Digital Tech';

// [adm, ca1, ca2, ca3, exam]  -- sheet CA TOTAL and TOTAL columns ignored
$data = [
    ['OGW/2014/0237', 5, 7,20, 39], // 1  Abdulrahman Abdulmalik
    ['OGW/2014/0238', 7, 8,20, 60], // 2  B. Abiodun
    ['OGW/2014/0239', 8, 7,20, 49], // 3  Bright Achuja
    ['OGW/2014/0240', 8, 7,20, 14], // 4  Yusuf Abdulrazaq  (exam red)
    ['OGW/2014/0241', 7, 8,20, 42], // 5  Favour Anthony
    ['OGW/2014/0242', 8, 7,20, 45], // 6  Augustina Anthony
    ['OGW/2014/0243', 7, 8,20, 43], // 7  Emmanuel Ajah
    ['OGW/2014/0244', 8, 8,20, 42], // 8  Emmanuela Attah
    ['OGW/2014/0245', 7, 8,20, 42], // 9  Kingsley Agbo
    ['OGW/2014/0246', 7, 8,20, 32], // 10 Esther Angwe
    ['OGW/2014/0247', 7, 8,20, 51], // 11 Virtue Chijindu
    ['OGW/2014/0248', 7, 8,20, 49], // 12 Prosper Chinwuba
    ['OGW/2014/0250', 7, 8,20, 46], // 13 P. David
    ['OGW/2014/0251', 7, 8,20, 49], // 14 Emmanuel Danlami
    ['OGW/2014/0253', 8, 7,20, 44], // 15 Angela Ezechukwu
    ['OGW/2014/0254', 8, 7,20, 54], // 16 Samuel Eric
    ['OGW/2014/0249', 8, 7,20, 34], // 17 Lorina Danjuma
    ['OGW/2014/0260', 5, 7,20, 35], // 18 F. Inyang
    ['OGW/2014/0255', 7, 8,20, 41], // 19 Anietie Emmanuel
    ['OGW/2014/0256', 8, 7,20, 44], // 20 Godbest Edibe
    ['OGW/2014/0257', 8, 7,20, 51], // 21 Godness Francis
    ['OGW/2014/0258', 8, 7,20, 51], // 22 Favour Igwe (assumed roster pos)
    ['OGW/2014/0259', 5, 7,20, 42], // 23 Hafsat Iliyasu
    ['OGW/2014/0261', 5, 8,20, 46], // 24 Agiende Justine
    ['OGW/2014/0262', 8, 7,20, 53], // 25 Martha Michael
    ['OGW/2014/0263', 8, 7,20, 42], // 26 Halima Mohammed
    ['OGW/2014/0264', 8, 7,20, 45], // 27 Agnes Nwachi
    ['OGW/2014/0265', 8, 5,20, 57], // 28 A. Nyirongo
    ['OGW/2014/0266', 7, 8,20, 40], // 29 Precious Okpaleke
    ['OGW/2014/0267', 8, 7,20, 40], // 30 David Ejiofor
    ['OGW/2014/0268', 8, 7,20, 54], // 31 Ayokunle Olaiya
    ['OGW/2014/0269', 8, 7,20, 45], // 32 Chimamada Okolie
    ['OGW/2014/0270', 8, 7,20, 48], // 33 T. Osita
    ['OGW/2014/0271', 8, 7,20, 49], // 34 Esther Onyema
    ['OGW/2014/0273', 8, 5,20, 45], // 35 Kuyet Philip
    ['OGW/2014/0274', 5, 8,20, 48], // 36 Favour Samuel
    ['OGW/2014/0275', 7, 8,20, 38], // 37 Domilola Sadiku
    ['OGW/2014/0276', 8, 7,20, 51], // 38 B. U. (Ubylfrank Blessing)
    ['OGW/2014/0277', 7, 8,20, 41], // 39 Jane Udaya
    ['OGW/2014/0278', 8, 7,20, 55], // 40 Miracle Tochi
    ['OGW/2014/0279', 7, 8,20, 37], // 41 Joseph Nicholas
    ['OGW/2014/0280', 8, 5,20, 42], // 42 Vincent Kaatyo
    ['OGW/2014/0281', 5, 8,20, 51], // 43 Precious Ugbeh
    ['OGW/2014/0272', 7, 8,20, 34], // 44 Anuoluwapo Ogun
];

// blank rows on the sheet (CA TOTAL 20 only, no marks)
$blanks = [
    'OGW/2014/0252', // 14 David Miracle
    'OGW/2014/0268', // see note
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
