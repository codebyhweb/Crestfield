<?php
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

if (!isset($_GET['d'])) { echo "usage: ?d=subject~adm~c1~c2~c3~ex|...&apply=1\n"; exit; }

$apply = isset($_GET['apply']) && $_GET['apply'] === '1';

$g = static function ($t) {
    if ($t >= 70) return ['A', 'Distinction'];
    if ($t >= 60) return ['B', 'Very Good'];
    if ($t >= 50) return ['C', 'Credit'];
    if ($t >= 40) return ['D', 'Pass'];
    return ['F', 'Fail'];
};

$pdo = (new Database())->pdo();

$qc = $pdo->prepare("SELECT id FROM classes WHERE class_name='JSS 2' ORDER BY id LIMIT 1");
$qc->execute();
$classId = (int) ($qc->fetchColumn() ?: 0);
if (!$classId) { echo "NO CLASS\n"; exit; }

$TERM = 'First Term';
$SESSION = '2026/2027';

$fs = $pdo->prepare("SELECT id FROM subjects WHERE subject_name=? LIMIT 1");
$ft = $pdo->prepare("SELECT s.id FROM students s JOIN student_academic sa ON sa.student_id=s.id
                     WHERE sa.class_id=? AND s.student_id=? LIMIT 1");
$ch = $pdo->prepare("SELECT id FROM results WHERE student_id=? AND subject_id=? AND term=? AND session=? LIMIT 1");

$i = 0; $u = 0; $e = 0;
if ($apply) { $pdo->beginTransaction(); }

foreach (explode('|', $_GET['d']) as $rec) {
    $p = explode('~', $rec);
    if (count($p) < 6) { continue; }
    [$subj, $adm, $c1, $c2, $c3, $ex] = $p;

    $fs->execute([$subj]); $subId = (int) ($fs->fetchColumn() ?: 0);
    if (!$subId) { echo "NO SUBJECT: $subj\n"; $e++; continue; }

    $ft->execute([$classId, $adm]); $stId = (int) ($ft->fetchColumn() ?: 0);
    if (!$stId) { echo "NO STUDENT: $adm\n"; $e++; continue; }

    $t = (int) $c1 + (int) $c2 + (int) $c3 + (int) $ex;
    [$gr, $rm] = $g($t);
    echo "$subj | $adm | $t $gr\n";

    if (!$apply) { $i++; continue; }

    $ch->execute([$stId, $subId, $TERM, $SESSION]);
    $rid = $ch->fetchColumn();

    if ($rid) {
        $pdo->prepare("UPDATE results SET class_id=?,ca1=?,ca2=?,ca3=?,exam=?,total_score=?,grade=?,remarks=?,
                       status=CASE WHEN status='Approved' THEN 'Approved' ELSE 'Submitted' END,updated_at=NOW()
                       WHERE id=?")->execute([$classId, $c1, $c2, $c3, $ex, $t, $gr, $rm, $rid]);
        $u++;
    } else {
        $pdo->prepare("INSERT INTO results
            (uuid,student_id,subject_id,class_id,term,session,result_type,ca1,ca2,ca3,exam,total_score,grade,remarks,
             status,is_locked,is_published,added_by,approved_by)
            VALUES (?,?,?,?,?,?,'Normal',?,?,?,?,?,?,?,'Submitted',0,0,NULL,NULL)")
            ->execute([bin2hex(random_bytes(18)), $stId, $subId, $classId, $TERM, $SESSION,
                       $c1, $c2, $c3, $ex, $t, $gr, $rm]);
        $i++;
    }
}

if ($apply) { $pdo->commit(); }
echo "\n" . ($apply ? 'DONE' : 'DRY') . " inserted=$i updated=$u errors=$e\n";
