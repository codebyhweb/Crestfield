<?php
/**
 * jss3-ai-upload.php - JSS 3 First Term: AI Digital Tech.
 * Sheet columns: 1st CA, 2nd CA, 3rd CA, CA TOTAL(20), EXAM(60), TOTAL(80).
 * CA = ca1+ca2+ca3 ; exam from sheet ; total recomputed.
 *
 *   /jss3-ai-upload                        dry run
 *   /jss3-ai-upload?apply=1                write rows (Subject 'AI Digital Tech', id 308)
 *   /jss3-ai-upload?verify=1               read-only dump of what is stored
 *
 * ?key=<MIGRATE_KEY> required when the key is configured.
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$argvFlags = PHP_SAPI === 'cli' ? ($GLOBALS['argv'] ?? []) : [];
$apply   = (isset($_GET['apply'])  && $_GET['apply']  === '1') || in_array('--apply',  $argvFlags, true);
$doVerify= (isset($_GET['verify']) && $_GET['verify'] === '1') || in_array('--verify', $argvFlags, true);
$CLASS = 'JSS 3'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'AI Digital Tech';

// [adm, ca1, ca2, ca3, exam]  -- total = ca1+ca2+ca3+exam (recomputed)
$data = [
    ['OGW/2016/0167',  7, 8, 5, 52], // 1  Abdulrasheed Izheild
    ['OGW/2016/0168', 10, 8, 2, 27], // 2  Abdullahi Salisu
    ['OGW/2016/0169',  8, 7, 5, 38], // 3  Christian Havilah
    ['OGW/2016/0170',  7, 8, 5, 34], // 4  Danjuma Precious
    ['OGW/2016/0171', 10, 7, 3, 28], // 5  Emmanuel Donnel
    ['OGW/2016/0172', 10, 7, 3, 42], // 6  Emmanuel Elvis
    ['OGW/2016/0173', 10, 7, 3, 43], // 7  Emmanuel Isaac
    ['OGW/2016/0174', 10, 7, 3, 46], // 8  Eze Destiny Munachi
    ['OGW/2016/0175', 10, 7, 3, 45], // 9  Francis Christabel
    ['OGW/2016/0176', 10, 7, 3, 32], // 10 Igwe Elijah
    ['OGW/2016/0177', 10, 7, 3, 43], // 11 Isaac Chidera
    ['OGW/2016/0178', 10, 8, 2, 33], // 12 Israel Praise
    ['OGW/2016/0180', 10, 8, 2, 46], // 13 Jolaosho Ilorode
    ['OGW/2016/0179', 10, 7, 3, 37], // 14 Michael Favour Christabel
    ['OGW/2016/0181', 10, 7, 3, 48], // 15 Michael Christabel
    ['OGW/2016/0182',  7, 8, 5, 30], // 16 Muhammed Uzayru
    ['OGW/2016/0183',  7, 8, 5, 28], // 17 Muhammed Abdulgafar
    ['OGW/2016/0184',  7, 8, 5, 34], // 18 Muhammed Tukur
    ['OGW/2016/0185',  7,10, 3, 41], // 19 Odurukwe King David
    ['OGW/2016/0186',  8, 8, 4, 33], // 20 Ofu Michael Eneche
    ['OGW/2016/0187',  7, 8, 5, 45], // 21 Ohakwe Esther
    ['OGW/2016/0188',  7,10, 3, 43], // 22 Olaiya Ayodeji
    ['OGW/2016/0189', 10, 8, 2, 41], // 23 Olakunle Roqibat
    ['OGW/2016/0190',  7, 8, 5, 46], // 24 Peace Friday
    ['OGW/2016/0191',  7,10, 3, 24], // 25 Sodiku Oluwatomisin
    ['OGW/2016/0192', 10, 7, 3, 53], // 26 Tochi Ebenezer
    ['OGW/2016/0194', 10, 8, 2, 41], // 27 Isaac Godsfavour
    ['OGW/2016/0193',  8,10, 2, 24], // 28 Paul Saviour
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

if ($doVerify) {
    $q = $pdo->prepare("SELECT r.student_id, s.student_id AS adm, s.first_name, s.last_name,
                               r.ca1, r.ca2, r.ca3, r.exam, r.total_score, r.grade, r.status
                          FROM results r JOIN students s ON s.id=r.student_id
                         WHERE r.class_id=? AND r.subject_id=? AND r.term=? AND r.session=?
                      ORDER BY s.student_id");
    $q->execute([$classId, $subjectId, $TERM, $SESSION]);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);
    $sum = 0;
    foreach ($rows as $r) {
        $sum += (float) $r['total_score'];
        printf("%-14s %s %s  CA %s+%s+%s  Exam %s = %s  %s  %s\n",
            $r['adm'], $r['first_name'], $r['last_name'],
            $r['ca1'], $r['ca2'], $r['ca3'], $r['exam'], $r['total_score'], $r['grade'], $r['status']);
    }
    echo "\nrows=" . count($rows) . "  mean=" . (count($rows) ? round($sum / count($rows), 1) : 0) . "\n";
    exit;
}

echo "JSS3 AI Digital Tech | " . ($apply ? 'APPLY' : 'DRY RUN') . " | class $classId  subject $subjectId\n\n";

$getStu = $pdo->prepare("SELECT s.id FROM students s JOIN student_academic sa ON sa.student_id=s.id
                         WHERE sa.class_id=? AND s.student_id=? LIMIT 1");
$chk    = $pdo->prepare("SELECT id FROM results WHERE student_id=? AND subject_id=? AND term=? AND session=? LIMIT 1");
$map    = $pdo->prepare("SELECT COUNT(*) FROM class_subjects WHERE class_id=? AND subject_id=?");

$ins=0; $upd=0; $skip=0; $err=0;
if ($apply) { $pdo->beginTransaction(); }

try {
    if ($apply) {
        $map->execute([$classId,$subjectId]);
        if ((int)$map->fetchColumn() === 0) {
            $pdo->prepare("INSERT INTO class_subjects (class_id,subject_id) VALUES (?,?)")
                ->execute([$classId,$subjectId]);
            echo "  mapped $SUBJECT to JSS 3\n";
        }
    }

    foreach ($data as [$adm,$c1,$c2,$c3,$ex]) {
        $getStu->execute([$classId,$adm]);
        $sid = (int) ($getStu->fetchColumn() ?: 0);
        if (!$sid) { echo "  NOT IN CLASS: $adm\n"; $err++; continue; }

        if ($c1+$c2+$c3+$ex === 0) { echo "  blank: $adm\n"; $skip++; continue; }

        $total = $c1+$c2+$c3+$ex;
        [$g,$rem] = $gradeFor((float)$total);

        if ($apply) {
            $chk->execute([$sid,$subjectId,$TERM,$SESSION]);
            $rid = $chk->fetchColumn();
            if ($rid) {
                $pdo->prepare("UPDATE results SET class_id=?,ca1=?,ca2=?,ca3=?,exam=?,total_score=?,grade=?,remarks=?,
                               status=CASE WHEN status='Approved' THEN 'Approved' ELSE 'Submitted' END,updated_at=NOW()
                               WHERE id=?")
                    ->execute([$classId,$c1,$c2,$c3,$ex,$total,$g,$rem,$rid]);
                $upd++;
            } else {
                $pdo->prepare("INSERT INTO results
                    (uuid,student_id,subject_id,class_id,term,session,result_type,ca1,ca2,ca3,exam,total_score,grade,remarks,
                     status,is_locked,is_published,added_by,approved_by)
                    VALUES (?,?,?,?,?,?,'Normal',?,?,?,?,?,?,?,'Submitted',0,0,NULL,NULL)")
                    ->execute([bin2hex(random_bytes(18)),$sid,$subjectId,$classId,$TERM,$SESSION,$c1,$c2,$c3,$ex,$total,$g,$rem]);
                $ins++;
            }
        } else {
            printf("  %-14s CA %2d+%2d+%2d Exam %2d = %3d  %s\n",$adm,$c1,$c2,$c3,$ex,$total,$g);
            $ins++;
        }
    }
    if ($apply) { $pdo->commit(); }
} catch (Throwable $e) {
    if ($apply && $pdo->inTransaction()) { $pdo->rollBack(); }
    echo "ROLLED BACK: " . $e->getMessage() . "\n"; exit;
}

echo "\n" . ($apply ? 'DONE' : 'DRY RUN') . ": inserted=$ins updated=$upd blank=$skip errors=$err\n";
