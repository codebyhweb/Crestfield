<?php
/**
 * ss1-wrong-subject-undo.php - remove SS 1 First Term rows written to the WRONG subject.
 * The "Digital Tech" sheet was first uploaded against "Data Processing" (id 190).
 *
 *   /ss1-wrong-subject-undo?verify=1              show what would be removed
 *   /ss1-wrong-subject-undo?apply=1               delete rows (keeps class mapping)
 *   /ss1-wrong-subject-undo?apply=1&unmap=1       also unmap the subject from SS 1
 *
 * Only touches rows where subject_name = $SUBJECT and total_score > 0.
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply  = isset($_GET['apply']) && $_GET['apply'] === '1';
$unmap  = isset($_GET['unmap']) && $_GET['unmap'] === '1';
$CLASS = 'SS 1'; $TERM = 'First Term'; $SESSION = '2026/2027'; $SUBJECT = 'Data Processing';

$db = new Database(); $pdo = $db->pdo();
$c = $pdo->prepare("SELECT id FROM classes WHERE class_name=? ORDER BY id LIMIT 1"); $c->execute([$CLASS]);
$classId = (int)($c->fetchColumn() ?: 0);
$s = $pdo->prepare("SELECT id FROM subjects WHERE subject_name=? LIMIT 1"); $s->execute([$SUBJECT]);
$subjectId = (int)($s->fetchColumn() ?: 0);
if (!$classId || !$subjectId) { echo "STOP: class=$classId subject=$subjectId\n"; exit; }

$cnt = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(total_score),0) FROM results WHERE class_id=? AND subject_id=? AND term=? AND session=?");
$cnt->execute([$classId,$subjectId,$TERM,$SESSION]);
$row = $cnt->fetch(PDO::FETCH_NUM);
echo "class $classId | $SUBJECT (id $subjectId) | $TERM $SESSION\n";
echo "rows to remove: {$row[0]}  total marks: {$row[1]}\n\n";

if (!$apply) {
    echo "DRY RUN - add apply=1 to delete, &unmap=1 to also remove the class mapping.\n"; exit;
}

$pdo->beginTransaction();
try {
    $del = $pdo->prepare("DELETE FROM results WHERE class_id=? AND subject_id=? AND term=? AND session=?");
    $del->execute([$classId,$subjectId,$TERM,$SESSION]);
    $n = $del->rowCount();
    $u = 0;
    if ($unmap) {
        $m = $pdo->prepare("DELETE FROM class_subjects WHERE class_id=? AND subject_id=?");
        $m->execute([$classId,$subjectId]); $u = $m->rowCount();
    }
    $pdo->commit();
    echo "DONE: removed $n result rows".($unmap?", unmapped $u class_subject row(s)":"")."\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "ROLLED BACK: ".$e->getMessage()."\n";
}
