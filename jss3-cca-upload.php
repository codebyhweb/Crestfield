<?php
/**
 * jss3-cca-upload.php - JSS 3 First Term: Cultural & Creative Arts (CCA).
 * CA = ca1+ca2+ca3 ; exam from sheet ; total recomputed.
 *
 *   /jss3-cca-upload          dry run
 *   /jss3-cca-upload?apply=1  write rows
 *   /jss3-cca-upload?verify=1 read-only dump
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply = isset($_GET['apply']) && $_GET['apply'] === '1';
$CLASS = 'JSS 3'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Cultural & Creative Arts';

// [adm, ca1, ca2, ca3, exam]
$data = [
    ['OGW/2016/0167', 7, 6,10, 47], // 1  Abdulrasheed Khalid
    ['OGW/2016/0168', 8, 8,10, 62], // 2  Abdullahi Salisu
    ['OGW/2016/0169', 8,10,10, 62], // 3  Christian Havilah
    ['OGW/2016/0170', 6, 4,10, 57], // 4  Danjuma Precious
    ['OGW/2016/0171', 7, 7, 2, 48], // 5  Emmanuel Donnel
    ['OGW/2016/0172', 7, 7,10, 52], // 6  Emmanuel Elvis
    ['OGW/2016/0173', 5, 4, 2, 49], // 7  Emmanuel Isaac
    ['OGW/2016/0174', 8, 6,10, 62], // 8  Eze Destiny Munachi
    ['OGW/2016/0175', 9, 5,10, 59], // 9  Francis Christabel
    ['OGW/2016/0176', 2, 4, 2, 43], // 10 Igwe Elijah
    ['OGW/2016/0177', 7, 7,10, 51], // 11 Isaac Chidera
    ['OGW/2016/0178', 6, 7, 2, 51], // 12 Israel Praise
    ['OGW/2016/0180', 7, 6,10, 46], // 13 Jolaosho Korede
    ['OGW/2016/0179', 5, 4, 2, 60], // 14 Michael Idem Favour
    ['OGW/2016/0181', 8, 6,10, 56], // 15 Michael J.G Christabel
    ['OGW/2016/0182', 3, 8,10, 52], // 16 Muhammed Abdulgafar
    ['OGW/2016/0183', 7, 6, 2, 45], // 17 Muhammed Edo Uzayru
    ['OGW/2016/0184', 3, 4,10, 52], // 18 Muhammed Tukur
    ['OGW/2016/0185', 9, 7,10, 51], // 19 Odurukwe King David
    ['OGW/2016/0186', 7, 4,10, 48], // 20 Ofu Michael Eneche
    ['OGW/2016/0187', 8, 7, 2, 59], // 21 Ohakwe Esther Nneoma
    ['OGW/2016/0188', 8, 6,10, 49], // 22 Olaiya Ayodeji Oluwasemilore
    ['OGW/2016/0189', 9, 9,10, 61], // 23 Olakunle Roqibat
    ['OGW/2016/0190', 8, 6,10, 66], // 24 Peace Friday Ojodeomo
    ['OGW/2016/0191', 6, 2, 2, 35], // 25 Sodiku Oluwatomisin
    ['OGW/2016/0192', 8, 7,10, 63], // 26 Tochi Ebenezer
    ['OGW/2016/0194', 6,10,10, 63], // 27 Isaac James Godsfavour
    ['OGW/2016/0193', 2, 2, 2, 45], // 28 Paul Saviour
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

if (isset($_GET['verify']) && $_GET['verify'] === '1') {
    $q = $pdo->prepare("SELECT s.student_id AS adm, s.first_name, s.last_name,
                               r.ca1, r.ca2, r.ca3, r.exam, r.total_score, r.grade, r.status
                          FROM results r JOIN students s ON s.id=r.student_id
                         WHERE r.class_id=? AND r.subject_id=? AND r.term=? AND r.session=?
                      ORDER BY s.student_id");
    $q->execute([$classId, $subjectId, $TERM, $SESSION]);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);
    $sum = 0;
    foreach ($rows as $r) {
        $sum += (float) $r['total_score'];
        printf("%-14s %-22s CA %s+%s+%s Exam %s = %s  %s  %s\n",
            $r['adm'], $r['first_name'].' '.$r['last_name'],
            $r['ca1'], $r['ca2'], $r['ca3'], $r['exam'], $r['total_score'], $r['grade'], $r['status']);
    }
    echo "\nrows=" . count($rows) . "  mean=" . (count($rows) ? round($sum / count($rows), 1) : 0) . "\n";
    exit;
}

echo "JSS3 CCA | " . ($apply ? 'APPLY' : 'DRY RUN') . " | class $classId  subject $subjectId\n\n";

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
