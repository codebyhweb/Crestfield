<?php
/**
 * ss2-english-upload.php - SS 2 First Term: English Language.
 * Sheet: 1st CA, 2nd CA, 3rd CA, (CA TOTAL - SKIP), EXAM, (TOTAL - SKIP).
 * total = ca1+ca2+ca3+exam (system).
 *
 *   /ss2-english-upload          dry run
 *   /ss2-english-upload?apply=1  write
 *   /ss2-english-upload?verify=1 read-only
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 2'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'English Language';

// [adm, ca1, ca2, ca3, exam]  -- 3rd CA is a flat 10 for everyone on this sheet
$data = [
    ['OGW/2014/0237', 9, 8,10, 44], // 1  Abdulmalik Abdulrahman
    ['OGW/2014/0238', 8, 8,10, 67], // 2  Abiodun B. Peculiar
    ['OGW/2014/0239', 7, 8,10, 50], // 3  Achuya Bright
    ['OGW/2014/0240', 7, 8,10, 42], // 4  Abdulrazaq Yusuf
    ['OGW/2014/0241', 8, 7,10, 62], // 5  Anthony Favour
    ['OGW/2014/0242', 7, 8,10, 43], // 6  Anthony Augustina
    ['OGW/2014/0245', 7, 8,10, 43], // 7  Agbo Kingsley C.
    ['OGW/2014/0243', 8, 7,10, 55], // 8  Ajah Emmanuel C.
    ['OGW/2014/0244', 8, 8,10, 49], // 9  Attah Emmanuella D.
    ['OGW/2014/0247', 7, 8,10, 57], // 10 Chijindu Virtue
    ['OGW/2014/0248', 7, 8,10, 66], // 11 Chinwuba Prosper
    ['OGW/2014/0249', 8, 7,10, 34], // 12 Danjuma Lorina
    ['OGW/2014/0250', 7, 8,10, 65], // 13 David D. Daniel
    ['OGW/2014/0251', 7, 8,10, 63], // 14 Danlami Emmanuella
    ['OGW/2014/0252', 8, 7,10, 47], // 15 David Miracle
    ['OGW/2014/0253', 7, 8,10, 54], // 16 Ezechukwu Angela
    ['OGW/2014/0254', 7, 8,10, 52], // 17 Eric Samuel Precious
    ['OGW/2014/0255', 8, 7,10, 57], // 18 Emmanuel Anietie
    ['OGW/2014/0256', 7, 8,10, 41], // 19 Edibe Godbest Timothy
    ['OGW/2014/0257', 8, 8,10, 68], // 20 Francis Goodness
    ['OGW/2014/0258', 7, 8,10, 50], // 21 Igwe Favour
    ['OGW/2014/0259', 8, 8,10, 52], // 22 Iliyasu Hafsat
    ['OGW/2014/0246', 8, 8,10, 53], // 23 Angwe Esther
    ['OGW/2014/0260', 7, 8,10, 57], // 24 Inyang F. Grace
    ['OGW/2014/0261', 7, 8,10, 26], // 25 Justine Agiende
    ['OGW/2014/0262', 8, 7,10, 62], // 26 Michael Martha
    ['OGW/2014/0263', 7, 8,10, 30], // 27 Mohammed Hauwa
    ['OGW/2014/0264', 8, 8,10, 69], // 28 Nwachi Agnes
    ['OGW/2014/0265', 7, 8,10, 52], // 29 Nyinongo Marvelous
    ['OGW/2014/0266', 7, 8,10, 47], // 30 Okpaleke Precious
    ['OGW/2014/0267', 6, 7,10, 52], // 31 Ejiofor David
    ['OGW/2014/0268', 7, 8,10, 57], // 32 Olaiya Ayokunle
    ['OGW/2014/0269', 8, 7,10, 60], // 33 Okolie Chimamada C.
    ['OGW/2014/0270', 8, 8,10, 64], // 34 Osita T. David
    ['OGW/2014/0271', 7, 8,10, 55], // 35 Onyema Esther
    ['OGW/2014/0272', 8, 7,10, 56], // 36 Ogun Anuoluwapo
    ['OGW/2014/0273', 7, 8,10, 39], // 37 Philip Kuyet J.
    ['OGW/2014/0274', 7, 8,10, 52], // 38 Samuel Favour
    ['OGW/2014/0275', 7, 8,10, 52], // 39 Sadiku Tomiwa
    ['OGW/2014/0276', 8, 7,10, 55], // 40 Ubi Frank Blessing
    ['OGW/2014/0277', 8, 7,10, 55], // 41 Udaya Jane
    ['OGW/2014/0278', 8, 8,10, 42], // 42 Tochi Miracle
    ['OGW/2014/0279', 7, 8,10, 43], // 43 Nicholas Joseph
    ['OGW/2014/0280', 7, 8,10, 47], // 44 Kaatyo Vincent
    ['OGW/2014/0281', 8, 8,10, 30], // 45 Ugbeh Precious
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
    foreach ($data as [$adm,$c1,$c2,$c3,$ex]) {
        $getStu->execute([$classId,$adm]); $stu=$getStu->fetch(PDO::FETCH_ASSOC);
        if(!$stu){echo "  NOT IN CLASS: $adm\n";$err++;continue;}
        $sid=(int)$stu['id'];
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
        } else { printf("  %-14s %-24s %2d+%2d+%2d+%2d = %3d %s\n",$adm,$stu['nm'],$c1,$c2,$c3,$ex,$total,$g); $ins++; }
    }
    if($apply){$pdo->commit();}
} catch(Throwable $e){ if($apply&&$pdo->inTransaction()){$pdo->rollBack();} echo "ROLLED BACK: ".$e->getMessage()."\n"; exit; }
echo "\n".($apply?'DONE':'DRY RUN').": inserted=$ins updated=$upd blank=$skip errors=$err\n";
