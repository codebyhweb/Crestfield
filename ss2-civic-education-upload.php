<?php
/**
 * ss2-civic-education-upload.php - SS 2 First Term: Civic Education.
 * Rows are matched by NAME (sheet order differs from roster order).
 * CA TOTAL and TOTAL columns are SKIPPED; only 1st CA, 2nd CA, 3rd CA, Exam.
 *
 *   /ss2-civic-education-upload          dry run
 *   /ss2-civic-education-upload?apply=1  write
 *   /ss2-civic-education-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 2'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Civic Education';

// [adm, ca1, ca2, ca3, exam, sheet name]
$data = [
    ['OGW/2014/0237', 6,10, 5, 44, 'Abdulmalik Abdulrahman'],  // 1
    ['OGW/2014/0238',10,10,10, 69, 'Abiodun B. Peculiar'],     // 2
    ['OGW/2014/0239', 7, 8,10, 68, 'Achuja Bright'],           // 3
    ['OGW/2014/0240',10, 7,10, 56, 'Abdulrazaq Yusuf'],        // 4
    ['OGW/2014/0241',10,10,10, 68, 'Anthony Favour'],          // 5
    ['OGW/2014/0242',10,10,10, 64, 'Anthony Augustina'],       // 6
    ['OGW/2014/0243',10,10,10, 63, 'Ajah Emmanuel'],           // 7
    ['OGW/2014/0244', 9,10,10, 68, 'Attah O. Emmanuella'],     // 8
    ['OGW/2014/0245', 2, 2, 2, 37, 'Agbo Kingsley C.'],        // 9
    ['OGW/2014/0246', 8,10,10, 61, 'Angwe Esther D.'],         // 10
    ['OGW/2014/0247', 6,10, 6, 68, 'Chijindu Virtue'],         // 11
    ['OGW/2014/0248',10,10,10, 68, 'Chinwuba Prosper'],        // 12
    ['OGW/2014/0249', 9, 8,10, 50, 'Danjuma Lorina'],          // 13
    ['OGW/2014/0250',10,10,10, 62, 'David P. Daniel'],         // 14
    ['OGW/2014/0251',10,10, 8, 60, 'Danlami Emmanuel'],        // 15
    ['OGW/2014/0252',10,10, 4, 50, 'David Miracle'],           // 16
    ['OGW/2014/0253',10,10, 8, 65, 'Ezechukwu Angela'],        // 17
    ['OGW/2014/0254',10,10, 8, 66, 'Eric Samuel Precious'],    // 18
    ['OGW/2014/0255',10, 6, 6, 48, 'Emmanuel Aniete'],         // 19
    ['OGW/2014/0256',10,10, 6, 58, 'Edibe G. Timothy'],        // 20
    ['OGW/2014/0257',10,10,10, 67, 'Francis Goodness'],        // 21
    ['OGW/2014/0258', 6, 8, 6, 33, 'Igwe Favour'],             // 22
    ['OGW/2014/0259',10,10,10, 66, 'Iliyasu Hafsat'],          // 23
    ['OGW/2014/0260',10,10,10, 66, 'Inyang F. Grace'],         // 24
    ['OGW/2014/0261', 7,10, 5, 58, 'Justine Agiede'],          // 25
    ['OGW/2014/0262', 8,10,10, 64, 'Michael Martha'],          // 26
    ['OGW/2014/0263', 8,10,10, 62, 'Mohammed Hawa'],           // 27
    ['OGW/2014/0264',10,10,10, 70, 'Nwachi Agnes'],            // 28
    ['OGW/2014/0265',10,10,10, 68, 'Nyirongo Marvelous'],      // 29
    ['OGW/2014/0266',10,10, 8, 65, 'Okpaleke Precious'],       // 30
    ['OGW/2014/0267', 7,10,10, 57, 'Ejiofor David'],           // 31
    ['OGW/2014/0268',10,10,10, 59, 'Olaiya Ayokunle'],         // 32 (TOTAL red 59)
    ['OGW/2014/0269',10,10,10, 67, 'Okolie Chimamada'],        // 33
    ['OGW/2014/0270',10,10,10, 69, 'Osita David'],             // 34
    ['OGW/2014/0271',10,10,10, 57, 'Onyema Esther'],           // 35
    ['OGW/2014/0272',10,10, 8, 66, 'Ogun Anuoluwapo'],         // 36
    ['OGW/2014/0273', 6, 8, 7, 60, 'Philip Kuyet J.'],         // 37
    ['OGW/2014/0274',10,10, 7, 63, 'Samuel Favour'],           // 38
    ['OGW/2014/0275',10,10,10, 54, 'Sadiku Tomiwa'],           // 39
    ['OGW/2014/0276',10, 8,10, 65, 'Ubylfrank Blessing'],      // 40
    ['OGW/2014/0277',10,10, 4, 60, 'Udaya Jane'],              // 41
    ['OGW/2014/0278',10,10,10, 67, 'Tochi Miracle'],           // 42
    ['OGW/2014/0279',10, 8,10, 41, 'Nicholas Joseph'],         // 43
    ['OGW/2014/0280', 9, 8, 7, 65, 'Ugben Precious'],          // 44
    ['OGW/2014/0281',10, 6,10, 62, 'Kaatyo Vincent'],          // 45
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
