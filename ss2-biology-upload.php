<?php
/**
 * ss2-biology-upload.php - SS 2 First Term: Biology.
 * Rows are matched by NAME (sheet order differs from roster order).
 * CA TOTAL and TOTAL columns are SKIPPED; only 1st CA, 2nd CA, 3rd CA, Exam.
 * This sheet is PARTIAL: many learners have only CA marks or only an exam mark;
 * a missing cell is stored as 0 so the system total stays ca1+ca2+ca3+exam.
 *
 *   /ss2-biology-upload          dry run
 *   /ss2-biology-upload?apply=1  write
 *   /ss2-biology-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 2'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Biology';

// [adm, ca1, ca2, ca3, exam, sheet name]
$data = [
    ['OGW/2014/0237', 5, 5, 2, 12, 'Abdulmalik Abdulmalik'],   // 1
    ['OGW/2014/0238', 8, 8, 8, 60, 'Abiodun B. Peculiar'],     // 2
    ['OGW/2014/0239',10, 5, 7, 52, 'Achuja Bright'],           // 3
    ['OGW/2014/0240', 4, 5, 5, 18, 'Abdulrazaq Yusuf'],        // 4
    ['OGW/2014/0241', 7, 8, 5, 46, 'Anthony Favour'],          // 5
    ['OGW/2014/0242',10, 8, 6, 23, 'Anthony Augustina'],       // 6
    ['OGW/2014/0243', null,null,null,null,'Ajah Emmanuel C.'], // 7  blank
    ['OGW/2014/0244',10, 8, 6, 51, 'Attah Emmanuella O.'],     // 8
    ['OGW/2014/0245', null,null,null,null,'Agbo C. Kingsley'], // 9  blank
    ['OGW/2014/0246', 6, 6, 6, 35, 'Angwe D. Esther'],         // 10
    ['OGW/2014/0247', 7, 7, 5, 41, 'Chijindu Virtue'],         // 11
    ['OGW/2014/0248', 8, 5, 6, 61, 'Chinwuba Prosper'],        // 12
    ['OGW/2014/0249', null,null,null,null,'Danjuma lorina'],   // 13 blank
    ['OGW/2014/0250', 8, 6, 6, 62, 'David O. Daniel'],         // 14
    ['OGW/2014/0251', null,null,null,null,'Danlami Emmanuella'], // 15 blank
    ['OGW/2014/0252', null,null,null,null,'David Miracle'],    // 16 blank
    ['OGW/2014/0253', 5, 5, 5, 29, 'Ezechukwu Angela'],        // 17
    ['OGW/2014/0254', null,null,null,null,'Eric Samuel Precious'], // 18 blank
    ['OGW/2014/0255', null,null,null,null,'Emmanuel Anatie'],  // 19 blank
    ['OGW/2014/0256', 5, 7, 5, 25, 'Edibe G. Timothy'],        // 20
    ['OGW/2014/0257', 8, 5, 6, 32, 'Francis Goodness'],        // 21
    ['OGW/2014/0258', null,null,null,null,'Igwe favour'],      // 22 blank
    ['OGW/2014/0259', 8, 5, 6, 20, 'Iliyasu Hafsat'],          // 23
    ['OGW/2014/0260', 8, 5, 7, 33, 'Inyang F. Grace'],         // 24
    ['OGW/2014/0261', 7, 6,10, 28, 'Justine Agiende'],         // 25 (3rd CA 10 over 4)
    ['OGW/2014/0262', 6, 6, 6, 42, 'Michael Martha'],          // 26
    ['OGW/2014/0263', 8, 8, 5, 28, 'Mohammed H. Halima'],      // 27
    ['OGW/2014/0264', null,null,null,null,'Nwachi Agnes'],     // 28 blank
    ['OGW/2014/0265', null,null,null,null,'Nyirongo Marvelous'], // 29 blank
    ['OGW/2014/0267', 4, 5, 7, 36, 'Ejiofor O. David'],        // 30
    ['OGW/2014/0268', 7, 5, 7, 42, 'Olaiya Ayokunle'],         // 31
    ['OGW/2014/0269', 8, 7, 5, 57, 'Okolie Chimamada'],        // 32
    ['OGW/2014/0270', null,null,null,null,'Osita T. David'],   // 33 blank
    ['OGW/2014/0271', null,null,null,null,'Onyema Esther'],    // 34 blank
    ['OGW/2014/0272', 7, 7, 5, 38, 'Ogun Anuoluwapo'],         // 35
    ['OGW/2014/0273', 5, 6, 7, 24, 'Philip Kuyet T.'],         // 36
    ['OGW/2014/0274', null,null,null,null,'Samuel Favour'],    // 37 blank
    ['OGW/2014/0275', 8, 8, 5, 36, 'Sadiku Tomiwa'],           // 38
    ['OGW/2014/0276', 4, 8, 4, 42, 'Ubylfrank Blessing'],      // 39
    ['OGW/2014/0277',10, 8, 5, 35, 'Udaya Jane'],              // 40
    ['OGW/2014/0278', null,null,null,null,'Tochi Miracle'],    // 41 blank
    ['OGW/2014/0279', 8, 5, 7, 31, 'Nicholas Joseph'],         // 42
    ['OGW/2014/0280', 6, 6, 7, 24, 'Ugbeh Precious'],          // 43
    ['OGW/2014/0281', null,null,null,null,'Kaatyo Vincent'],   // 44 blank
    ['OGW/2014/0266', 7, 7, 5, 43, 'Okpaleke Precious'],       // 45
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
