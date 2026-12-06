<?php
/**
 * ss2-digital-tech-upload.php - SS 2 First Term: Digital Tech.
 * CA TOTAL and TOTAL columns are SKIPPED; only 1st CA, 2nd CA, 3rd CA, Exam.
 * 3rd CA is a flat 10 on this sheet. Rows matched by NAME.
 *
 *   /ss2-digital-tech-upload          dry run
 *   /ss2-digital-tech-upload?apply=1  write
 *   /ss2-digital-tech-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 2'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Digital Tech';
$RESOLVE = ['Digital Tech', 'AI Digital Tech'];

// [adm, ca1, ca2, ca3, exam, sheet name]
$data = [
    ['OGW/2014/0238', 6, 8,10, 48, 'Abiodun B. Popular'],      // 1
    ['OGW/2014/0237', 7, 6,10, 86, 'Abdulmalik Abdulrahman'],  // 2
    ['OGW/2014/0279', 5, 6,10, 81, 'Nicholas Joseph'],         // 3
    ['OGW/2014/0240', 6, 6,10, 38, 'Abdulrazaq Yusuf'],        // 5
    ['OGW/2014/0241', 6, 5,10, 40, 'Anthony Favour'],          // 6
    ['OGW/2014/0242', 6, 5,10, 41, 'Anthony Augustina'],       // 7
    ['OGW/2014/0243', 5, 5,10, 33, 'Ajah Emmanuel C.'],        // 8
    ['OGW/2014/0244', 5, 6,10, 90, 'Attah Emmanuella O.'],     // 9
    ['OGW/2014/0246', 6, 6,10, 35, 'Angwe Esther D.'],         // 10
    ['OGW/2014/0247', 5, 6,10, 36, 'Chijindu Virtue'],         // 11
    ['OGW/2014/0248', 5, 7,10, 48, 'Chinwuba Prosper'],        // 12
    ['OGW/2014/0249', 5, 4,10, 38, 'Danjuma Lorina'],          // 13
    ['OGW/2014/0250', 6, 5,10, 38, 'David P. Praise'],         // 14
    ['OGW/2014/0251', 5, 5,10, 35, 'Danlami Emmanuel'],        // 15
    ['OGW/2014/0252', 5, 4,10, 23, 'David Miracle'],           // 16
    ['OGW/2014/0253', 5, 5,10, 33, 'Ezechukwu Angela'],        // 17
    ['OGW/2014/0255', 8, 5,10, 33, 'Emmanuel Anietie'],        // 18
    ['OGW/2014/0256', 5, 5,10, 36, 'Edibe Godbest Timothy'],   // 19
    ['OGW/2014/0275', 6, 6,10, 32, 'Sadiku Domilola'],         // 20
    ['OGW/2014/0257', 7, 5,10, 48, 'Francis Godness'],         // 21
    ['OGW/2014/0259', 5, 5,10, 39, 'Iliyasu Hafsat'],          // 22
    ['OGW/2014/0269', 6, 6,10, 43, 'Okolie Chimamanda C.'],    // 23
    ['OGW/2014/0276', 5, 4,10, 39, 'Ubylfrank Blessing'],      // 24
    ['OGW/2014/0262', 5, 5,10, 39, 'Michael Martha'],          // 25
    ['OGW/2014/0267', 4, 6,10, 25, 'Ejiofor David C.'],        // 26
    ['OGW/2014/0263', 5, 5,10, 31, 'Mohammed Hawa'],           // 27
    ['OGW/2014/0280', 5, 6,10, 21, 'Kaatyo Vincent'],          // 28
    ['OGW/2014/0278', 6, 5,10, 44, 'Tochi Miracle'],           // 29
    ['OGW/2014/0277', 6, 5,10, 44, 'Udaya Jane'],              // 30
    ['OGW/2014/0274', 5, 4,10, 35, 'Samuel Favour'],           // 31
    ['OGW/2014/0272', 3, 6,10, 43, 'Ogun Anuoluwapo'],         // 32
    ['OGW/2014/0271', 5, 7,10, 23, 'Onyema Esther'],           // 33
    ['OGW/2014/0273', 3, 5,10, 28, 'Philip Huyet John'],       // 34
    ['OGW/2014/0270', 6, 5,10, 48, 'Osita T. David'],          // 35
    ['OGW/2014/0268', 5, 7,10, 31, 'Olaiya Ayokunle'],         // 36
    ['OGW/2014/0266', 5, 6,10, 34, 'Okpaleke Precious'],       // 37
    ['OGW/2014/0265', 5, 5,10, 41, 'Nyirongo A. Marvelous'],   // 38
    ['OGW/2014/0264', 6, 7,10, 48, 'Nwachi Agnes'],            // 39
    ['OGW/2014/0281', 5, 6,10, 31, 'Ugbeh Precious'],          // 40
    ['OGW/2014/0245', 3, 5,10, 25, 'Agbo Kingsley'],           // 42
    ['OGW/2014/0260', 5, 7,10, 30, 'Inyang Grace'],            // Row after 42
    ['OGW/2014/0254', 6, 5,10, 25, 'Eric Samuel Precious'],    // Last row (blank marks)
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
$subjectId = 0;
foreach ($RESOLVE as $cand) { $findSub->execute([$cand]); $r=$findSub->fetch(PDO::FETCH_ASSOC); if ($r) { $subjectId=(int)$r['id']; $SUBJECT=$r['subject_name']; break; } }
if (!$subjectId) { echo "STOP: none of these exist: ".implode(', ',$RESOLVE)."\n"; exit; }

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

$getStu=$pdo->prepare("SELECT s.id, CONCAT(s.first_name,' ',s.last_name) nm FROM students s JOIN student_academic sa ON sa.student_id=s.id WHERE sa.class_id=? AND s.student_id=? LIMIT 1");
$chk=$pdo->prepare("SELECT id FROM results WHERE student_id=? AND subject_id=? AND term=? AND session=? LIMIT 1");
$map=$pdo->prepare("SELECT COUNT(*) FROM class_subjects WHERE class_id=? AND subject_id=?");

$ins=0;$upd=0;$skip=0;$err=0;
if ($apply){$pdo->beginTransaction();}
try {
    if ($apply){
        $map->execute([$classId,$subjectId]);
        if((int)$map->fetchColumn()===0){$pdo->prepare("INSERT INTO class_subjects (class_id,subject_id) VALUES (?,?)")->execute([$classId,$subjectId]);echo "  mapped $SUBJECT to $CLASS\n";}
    }
    foreach ($data as [$adm,$c1,$c2,$c3,$ex,$sheetName]) {
        $getStu->execute([$classId,$adm]); $stu=$getStu->fetch(PDO::FETCH_ASSOC);
        if(!$stu){echo "  NOT IN CLASS: $adm ($sheetName)\n";$err++;continue;}
        $sid=(int)$stu['id'];
        if($c1===null && $ex===null){echo "  blank: $adm ($sheetName)\n";$skip++;continue;}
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
        } else { printf("  %-14s %-24s %2d+%2d+%2d+%2d = %3d %s  <- sheet: %s\n",$adm,$stu['nm'],$c1,$c2,$c3,$ex,$total,$g,$sheetName); $ins++; }
    }
    if($apply){$pdo->commit();}
} catch(Throwable $e){ if($apply&&$pdo->inTransaction()){$pdo->rollBack();} echo "ROLLED BACK: ".$e->getMessage()."\n"; exit; }
echo "\n".($apply?'DONE':'DRY RUN').": inserted=$ins updated=$upd blank=$skip errors=$err\n";
