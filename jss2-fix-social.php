<?php
/**
 * jss2-fix-social.php - move the 7 marks from Social Studies (147) to
 * Social and Citizenship Studies (315) for JSS 2.
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply = isset($_GET['apply']) && $_GET['apply'] === '1';
$pdo = (new Database())->pdo();

$FROM = 147; $TO = 315; $TERM = 'First Term'; $SESSION = '2026/2027';

$cid = $pdo->query("SELECT id FROM classes WHERE class_name='JSS 2' ORDER BY id LIMIT 1")->fetchColumn();
$classId = (int) $cid;

echo "JSS2 class $classId | " . ($apply ? 'APPLY' : 'DRY RUN') . "\n\n";

$rows = $pdo->prepare("SELECT id, student_id, ca1, ca2, ca3, exam, total_score, grade, remarks
                       FROM results WHERE class_id=? AND subject_id=? AND term=? AND session=?
                       ORDER BY student_id");
$rows->execute([$classId, $FROM, $TERM, $SESSION]);
$list = $rows->fetchAll(PDO::FETCH_ASSOC);

echo count($list) . " row(s) on subject $FROM\n\n";

$chk = $pdo->prepare("SELECT id FROM results WHERE student_id=? AND subject_id=? AND term=? AND session=? LIMIT 1");

$moved = 0; $conflict = 0;
if ($apply) { $pdo->beginTransaction(); }
try {
    foreach ($list as $r) {
        $chk->execute([$r['student_id'], $TO, $TERM, $SESSION]);
        $existing = $chk->fetchColumn();

        printf("  student #%-4d  %3.0f/%3.0f  %s\n", $r['student_id'], $r['total_score'], 0 + 0, $existing ? 'EXISTS -> update' : 'move');

        if (!$apply) { $moved++; continue; }

        if ($existing) {
            $pdo->prepare("UPDATE results SET ca1=?,ca2=?,ca3=?,exam=?,total_score=?,grade=?,remarks=?,updated_at=NOW() WHERE id=?")
                ->execute([$r['ca1'],$r['ca2'],$r['ca3'],$r['exam'],$r['total_score'],$r['grade'],$r['remarks'],$existing]);
            $conflict++;
        } else {
            $pdo->prepare("UPDATE results SET subject_id=? WHERE id=?")->execute([$TO, $r['id']]);
        }
        $moved++;
    }

    // Only delete leftovers on the old subject that are now empty duplicates.
    if ($apply) {
        $del = $pdo->prepare("DELETE FROM results WHERE class_id=? AND subject_id=? AND term=? AND session=?");
        $del->execute([$classId, $FROM, $TERM, $SESSION]);
        echo "\n  removed " . $del->rowCount() . " leftover row(s) from subject $FROM\n";
    }

    if ($apply) { $pdo->commit(); }
} catch (Throwable $e) {
    if ($apply && $pdo->inTransaction()) { $pdo->rollBack(); }
    echo "ROLLED BACK: " . $e->getMessage() . "\n"; exit;
}

echo "\n" . ($apply ? 'DONE' : 'DRY RUN') . ": processed=$moved overwritten=$conflict\n";
