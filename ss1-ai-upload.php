<?php
/**
 * ss1-ai-upload.php - SS 1 First Term: Artificial Intelligence (AI Digital Tech).
 * Sheet: 1st CA, 2nd CA, 3rd CA, (CA total 20), EXAM, TOTAL.
 * total = ca1+ca2+ca3+exam (system recomputes; book total ignored).
 *
 *   /ss1-ai-upload            dry run
 *   /ss1-ai-upload?apply=1    write
 *   /ss1-ai-upload?verify=1   read-only dump
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply'])  && $_GET['apply']  === '1';
$verify = isset($_GET['verify']) && $_GET['verify'] === '1';
$CLASS = 'SS 1'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'AI Digital Tech';

// [adm, ca1, ca2, ca3, exam]  (null,null,null,null = blank on sheet)
$data = [
    ['OGW/2015/0196', 7, 8, 5, 44], // 1  Champion Afolabi
    ['OGW/2015/0195', 8, 7, 5, 48], // 2  Deborah (Fabian Abii row)
    ['OGW/2015/0197', 7, 8, 5, 20], // 3  Delight Ambrose
    ['OGW/2015/0198', 7, 8, 5, 41], // 4  Victory Ajah
    ['OGW/2015/0199', null,null,null,null], // 5  Mirabel Ayegbeni (blank)
    ['OGW/2015/0200', 7, 8, 5, 39], // 6  Excel Chijindu
    ['OGW/2015/0201', 7, 8, 5, 49], // 7  Sandra Daniel
    ['OGW/2015/0203', 8, 7, 5, 22], // 8  Elvis Festus
    ['OGW/2015/0204', 8, 7, 5, 28], // 9  Kelvin Festus
    ['OGW/2015/0205', 8, 5, 7, 36], // 10 Chelsea Ekumbe
    ['OGW/2015/0206', 7, 8, 5, 13], // 11 Faith Isaac
    ['OGW/2015/0207', 7, 8, 5, 39], // 12 Patience Luke
    ['OGW/2015/0202', 8, 7, 5, 57], // 13 Shilomite Ebohon
    ['OGW/2015/0208', 8, 5, 7, 36], // 14 Jason Ofoegbu
    ['OGW/2015/0209', 7, 8, 5, 42], // 15 Rachael Ogun
    ['OGW/2015/0210', 8, 7, 5, 48], // 16 Emmanuel Okpe
    ['OGW/2015/0211', 8, 7, 5, 37], // 17 Jegede Olamide
    ['OGW/2015/0212', 8, 7, 5, 39], // 18 Abdulhalim Ozemede
    ['OGW/2015/0213', 8, 7, 5, 50], // 19 Emilia Usenedem
    ['OGW/2015/0214', 8, 5, 7, 21], // 20 Blessing Ifeanyi
    ['OGW/2015/0220', 8, 7, 5, 51], // 21 David Felix
    ['OGW/2015/0215', 7, 8, 5, 28], // 22 David Ukume
    ['OGW/2015/0216', 5, 7, 8, 32], // 23 Kamsi Ugochukwu
    ['OGW/2015/0217', 8, 7, 5, 20], // 24 God'swill Sunny
    ['OGW/2015/0218', 8, 7, 5, 21], // 25 Divine Udeh
    ['OGW/2015/0219', 8, 5, 7, 20], // 26 Divine Ezeigbo
    ['OGW/2015/0221', 5, 8, 7, 20], // 27 Joy Mba
    ['OGW/2015/0222', 7, 8, 5, 41], // 28 Jacob Shaagee
    ['OGW/2015/0223', 8, 7, 5, 20], // 29 Solomon Paul
    ['OGW/2015/0224', null,null,null,null], // 30 Zuwerath Yerukwanu (blank)
    ['OGW/2015/0225', 8, 7, 5, 44], // 31 Esther Christopher
    ['OGW/2015/0228', 7, 8, 5, 36], // 32 Priscilla Ozemede
    ['OGW/2015/0227', 8, 7, 5, 36], // 33 Daniel Ogbodo
    ['OGW/2015/0226', 7, 8, 5, 42], // 34 Blessing Odiniya
    ['OGW/2015/0229', 8, 5, 7, 38], // 35 Jessica Samuel
    ['OGW/2015/0230', 7, 5, 5, 23], // 36 Bright Olade
    ['OGW/2015/0231', 8, 7, 5, 36], // 37 Solomon Oldrunfemi
    ['OGW/2015/0232', 7, 8, 5, 43], // 38 Testimony Otong
    ['OGW/2015/0233', 5, 7, 8, 38], // 39 Courage Isek Francis
    ['OGW/2015/0234', 7, 8, 5, 49], // 40 Blessing Oseh
    ['OGW/2015/0235', 7, 8, 5, 34], // 41 Chika Nwachukwu Samuel
    ['OGW/2015/0236', 8, 5, 7, 32], // 42 Tahav Ageba Bernard
];

$gradeFor = static function (float $t): array {
    if ($t >= 70) return ['A','Distinction'];
    if ($t >= 60) return ['B','Very Good'];
    if ($t >= 50) return ['C','Credit'];
    if ($t >= 40) return ['D','Pass'];
    return ['F','Fail'];
};

$db = new Database(); $pdo = $db->pdo();
$cid = $pdo->prepare("SELECT id FROM classes WHERE class_name=? ORDER BY id LIMIT 1");
$cid->execute([$CLASS]);
$classId = (int) ($cid->fetchColumn() ?: 0);
if (!$classId) { echo "STOP: class not found\n"; exit; }

$findSub = $pdo->prepare("SELECT id FROM subjects WHERE subject_name=? LIMIT 1");
$findSub->execute([$SUBJECT]);
$subjectId = (int) ($findSub->fetchColumn() ?: 0);
if (!$subjectId) { echo "STOP: subject '$SUBJECT' not found\n"; exit; }

if ($verify) {
    $q = $pdo->prepare("SELECT s.student_id adm, s.first_name, s.last_name,
                               r.ca1,r.ca2,r.ca3,r.exam,r.total_score,r.grade,r.status
                          FROM results r JOIN students s ON s.id=r.student_id
                         WHERE r.class_id=? AND r.subject_id=? AND r.term=? AND r.session=?
                      ORDER BY s.student_id");
    $q->execute([$classId,$subjectId,$TERM,$SESSION]);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC); $sum=0;
    foreach ($rows as $r) { $sum+=(float)$r['total_score'];
        printf("%-14s %-22s CA %s+%s+%s Ex %s = %s %s %s\n",$r['adm'],$r['first_name'].' '.$r['last_name'],
            rtrim(rtrim($r['ca1'],'0'),'.'),rtrim(rtrim($r['ca2'],'0'),'.'),rtrim(rtrim($r['ca3'],'0'),'.'),
            rtrim(rtrim($r['exam'],'0'),'.'),rtrim(rtrim($r['total_score'],'0'),'.'),$r['grade'],$r['status']); }
    echo "\nrows=".count($rows)." mean=".(count($rows)?round($sum/count($rows),1):0)."\n";
    exit;
}

echo "SS1 AI Digital Tech | ".($apply?'APPLY':'DRY RUN')." | class $classId subject $subjectId\n\n";

$getStu = $pdo->prepare("SELECT s.id FROM students s JOIN student_academic sa ON sa.student_id=s.id
                         WHERE sa.class_id=? AND s.student_id=? LIMIT 1");
$chk = $pdo->prepare("SELECT id FROM results WHERE student_id=? AND subject_id=? AND term=? AND session=? LIMIT 1");
$map = $pdo->prepare("SELECT COUNT(*) FROM class_subjects WHERE class_id=? AND subject_id=?");

$ins=0; $upd=0; $skip=0; $err=0;
if ($apply) { $pdo->beginTransaction(); }
try {
    if ($apply) {
        $map->execute([$classId,$subjectId]);
        if ((int)$map->fetchColumn()===0) {
            $pdo->prepare("INSERT INTO class_subjects (class_id,subject_id) VALUES (?,?)")->execute([$classId,$subjectId]);
            echo "  mapped $SUBJECT to $CLASS\n";
        }
    }
    foreach ($data as [$adm,$c1,$c2,$c3,$ex]) {
        $getStu->execute([$classId,$adm]);
        $sid = (int)($getStu->fetchColumn() ?: 0);
        if (!$sid) { echo "  NOT IN CLASS: $adm\n"; $err++; continue; }
        if ($c1===null && $c2===null && $c3===null && $ex===null) { echo "  blank: $adm\n"; $skip++; continue; }
        $total = $c1+$c2+$c3+$ex;
        [$g,$rem] = $gradeFor((float)$total);
        if ($apply) {
            $chk->execute([$sid,$subjectId,$TERM,$SESSION]); $rid=$chk->fetchColumn();
            if ($rid) {
                $pdo->prepare("UPDATE results SET class_id=?,ca1=?,ca2=?,ca3=?,exam=?,total_score=?,grade=?,remarks=?,
                               status=CASE WHEN status='Approved' THEN 'Approved' ELSE 'Submitted' END,updated_at=NOW() WHERE id=?")
                    ->execute([$classId,$c1,$c2,$c3,$ex,$total,$g,$rem,$rid]);
                $upd++;
            } else {
                $pdo->prepare("INSERT INTO results (uuid,student_id,subject_id,class_id,term,session,result_type,ca1,ca2,ca3,exam,total_score,grade,remarks,status,is_locked,is_published,added_by,approved_by)
                    VALUES (?,?,?,?,?,?,'Normal',?,?,?,?,?,?,?,'Submitted',0,0,NULL,NULL)")
                    ->execute([bin2hex(random_bytes(18)),$sid,$subjectId,$classId,$TERM,$SESSION,$c1,$c2,$c3,$ex,$total,$g,$rem]);
                $ins++;
            }
        } else {
            printf("  %-14s %2d+%2d+%2d+%2d = %3d %s\n",$adm,$c1,$c2,$c3,$ex,$total,$g);
            $ins++;
        }
    }
    if ($apply) { $pdo->commit(); }
} catch (Throwable $e) {
    if ($apply && $pdo->inTransaction()) { $pdo->rollBack(); }
    echo "ROLLED BACK: ".$e->getMessage()."\n"; exit;
}
echo "\n".($apply?'DONE':'DRY RUN').": inserted=$ins updated=$upd blank=$skip errors=$err\n";
