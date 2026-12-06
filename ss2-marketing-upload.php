<?php
/**
 * ss2-marketing-upload.php - SS 2 First Term: Marketing.
 * Rows are matched by NAME (sheet order differs from roster order).
 * CA TOTAL and TOTAL columns are SKIPPED; only 1st CA, 2nd CA, 3rd CA, Exam.
 *
 *   /ss2-marketing-upload          dry run
 *   /ss2-marketing-upload?apply=1  write
 *   /ss2-marketing-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 2'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Marketing';

// [adm, ca1, ca2, ca3, exam, sheet name]
$data = [
    ['OGW/2014/0237', 5, 5, 5, 35, 'Abdulmalik Abdulrahman'],  // 1
    ['OGW/2014/0238',10, 5, 5, 64, 'Abiodun B. Peculiar'],     // 2
    ['OGW/2014/0239', 8, 5, 4, 50, 'Achuja Bright'],           // 3
    ['OGW/2014/0240',10, 5, 4, 48, 'Abdulrazaq Yusuf'],        // 4
    ['OGW/2014/0241',10, 6, 6, 48, 'Anthony Favour'],          // 5
    ['OGW/2014/0242',10, 6, 6, 62, 'Anthony Augustina'],       // 6
    ['OGW/2014/0243', 7, 7, 6, 40, 'Ajah Emmanuel C.'],        // 7
    ['OGW/2014/0244', 8, 7, 6, 57, 'Attah Emmanuella O.'],     // 8
    ['OGW/2014/0245', 5, 3, 3, 42, 'Agbo C. Kingsley'],        // 9
    ['OGW/2014/0246',10, 5, 6, 53, 'Angwe D. Esther'],         // 10
    ['OGW/2014/0247', 5, 2, 4, 59, 'Chijindu Virtue'],         // 11
    ['OGW/2014/0248',10, 5, 8, 70, 'Chinwuba Prosper'],        // 12
    ['OGW/2014/0249', 9, 6, 7, 49, 'Danjuma lorina'],          // 13
    ['OGW/2014/0250',10, 5, 7, 49, 'David P. Daniel'],         // 14
    ['OGW/2014/0251',10, 7, 6, 54, 'Danlami Emmanuella'],      // 15
    ['OGW/2014/0252', 6, 4, 5, 39, 'David Miracle'],           // 16
    ['OGW/2014/0253', 2, 5, 2, 44, 'Ezechukwu Angela'],        // 17
    ['OGW/2014/0254', 2, 2, 5, 49, 'Eric Samuel Precious'],    // 18
    ['OGW/2014/0255', 6, 6, 5, 51, 'Emmanuel Anatie'],         // 19
    ['OGW/2014/0256', 6, 6, 4, 57, 'Edibe G. Timothy'],        // 20
    ['OGW/2014/0257',10, 8, 5, 71, 'Francis Goodness'],        // 21 (TOTAL 71)
    ['OGW/2014/0258', 8, 7, 5, 55, 'Igwe favour'],             // 22
    ['OGW/2014/0259',10, 8, 5, 56, 'Iliyasu Hafsat'],          // 23
    ['OGW/2014/0260',10, 8, 6, 56, 'Inyang F. Grace'],         // 24
    ['OGW/2014/0261', 2, 5, 3, 49, 'Justine Agiende'],         // 25
    ['OGW/2014/0262',10, 8, 5, 64, 'Michael Martha'],          // 26
    ['OGW/2014/0263', 2, 2, 5, 56, 'Mohammed H. Hawa'],        // 27
    ['OGW/2014/0264',10, 5, 6, 64, 'Nwachi Agnes'],            // 28 (3rd CA red 6)
    ['OGW/2014/0265',10, 5, 4, 68, 'Nyirongo Marvelous'],      // 29
    ['OGW/2014/0266', 9, 7, 4, 51, 'Okpaleke Precious'],       // 30
    ['OGW/2014/0267', 2, 5, 2, 49, 'Ejiofor O. David'],        // 31
    ['OGW/2014/0268', 8, 6, 5, 56, 'Olaiya Ayokunle'],         // 32
    ['OGW/2014/0269',10, 8, 7, 45, 'Okolie Chimamada'],        // 33
    ['OGW/2014/0270', 8, 8, 6, 70, 'Osita T. David'],          // 34
    ['OGW/2014/0271', 6, 5, 6, 60, 'Onyema Esther'],           // 35
    ['OGW/2014/0272',10, 8, 5, 69, 'Ogun Anuoluwapo'],         // 36
    ['OGW/2014/0273', 6, 5, 6, 54, 'Philip Kuyet T.'],         // 37
    ['OGW/2014/0274',10, 7, 5, 50, 'Samuel Favour'],           // 38
    ['OGW/2014/0275', 8, 6, 7, 59, 'Sadiku Tomiwa'],           // 39 (1st CA red 8)
    ['OGW/2014/0276',10, 8, 4, 66, 'Ubylfrank Blessing'],      // 40
    ['OGW/2014/0277', 8, 7, 4, 53, 'Udaya Jane'],              // 41
    ['OGW/2014/0278',10, 5, 6, 70, 'Tochi Miracle'],           // 42
    ['OGW/2014/0279', 8, 5, 7, 45, 'Nicholas Joseph'],         // 43
    ['OGW/2014/0280', 2, 2, 5, 58, 'Ugbeh Precious'],          // 44
    ['OGW/2014/0281', 2, 2, 5, 44, 'Kaatyo Vincent'],          // 45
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
