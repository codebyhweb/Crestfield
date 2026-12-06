<?php
/**
 * jss2-upload4.php - JSS 2 Agricultural, CCA, PHE, Basic Tech, Security Ed.
 * CA = ca1+ca2+ca3; total = sum; book TOTAL ignored.
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';

header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply = isset($_GET['apply']) && $_GET['apply'] === '1';

$CLASS = 'JSS 2'; $TERM = 'First Term'; $SESSION = '2026/2027';

// [subject, adm, ca1, ca2, ca3, exam]
$data = [
    // Agricultural Science
    ['Agricultural Science', 'OGW/2017/0159', 10, 10, 9, 49],
    ['Agricultural Science', 'OGW/2017/0160', 10, 10, 8, 63],
    ['Agricultural Science', 'OGW/2017/0161', 10, 10, 10, 64],
    ['Agricultural Science', 'OGW/2017/0166', 10, 10, 10, 60],
    ['Agricultural Science', 'OGW/2017/0162', 10, 10, 10, 60],
    ['Agricultural Science', 'OGW/2017/0155', 10, 10, 8, 62],
    ['Agricultural Science', 'OGW/2017/0165', 10, 10, 10, 54],

    // Cultural & Creative Arts
    ['Cultural & Creative Arts', 'OGW/2017/0158', 5, 5, 10, 52],
    ['Cultural & Creative Arts', 'OGW/2017/0159', 6, 6, 10, 0],
    ['Cultural & Creative Arts', 'OGW/2017/0160', 7, 9, 10, 63],
    ['Cultural & Creative Arts', 'OGW/2017/0161', 10, 9, 10, 66],
    ['Cultural & Creative Arts', 'OGW/2017/0166', 10, 8, 10, 63],
    ['Cultural & Creative Arts', 'OGW/2017/0162', 7, 7, 10, 66],
    ['Cultural & Creative Arts', 'OGW/2017/0155', 5, 8, 10, 68],

    // Physical & Health Education
    ['Physical & Health Education', 'OGW/2017/0158', 7, 7, 10, 24],
    ['Physical & Health Education', 'OGW/2017/0159', 8, 8, 10, 26],
    ['Physical & Health Education', 'OGW/2017/0160', 8, 7, 10, 25],
    ['Physical & Health Education', 'OGW/2017/0161', 9, 8, 10, 27],
    ['Physical & Health Education', 'OGW/2017/0166', 10, 7, 10, 27],
    ['Physical & Health Education', 'OGW/2017/0162', 8, 9, 10, 27],
    ['Physical & Health Education', 'OGW/2017/0155', 8, 7, 10, 25],

    // Basic Technology
    ['Basic Technology', 'OGW/2017/0161', 6, 6, 9, 47],
    ['Basic Technology', 'OGW/2017/0162', 7, 5, 10, 42],
    ['Basic Technology', 'OGW/2017/0163', 5, 6, 9, 38],
    ['Basic Technology', 'OGW/2017/0164', 6, 5, 9, 39],
    ['Basic Technology', 'OGW/2017/0165', 5, 7, 10, 43],
    ['Basic Technology', 'OGW/2017/0166', 6, 7, 9, 45],

    // Security Education
    ['Security Education', 'OGW/2017/0159', 9, 10, 10, 65],
    ['Security Education', 'OGW/2017/0160', 10, 10, 10, 66],
    ['Security Education', 'OGW/2017/0161', 10, 10, 10, 63],
    ['Security Education', 'OGW/2017/0166', 10, 10, 10, 64],
    ['Security Education', 'OGW/2017/0162', 10, 10, 10, 62],
    ['Security Education', 'OGW/2017/0155', 10, 10, 9, 59],
    ['Security Education', 'OGW/2017/0165', 10, 10, 8, 59],
];

$gradeFor = static function (float $t): array {
    if ($t >= 70) return ['A', 'Distinction'];
    if ($t >= 60) return ['B', 'Very Good'];
    if ($t >= 50) return ['C', 'Credit'];
    if ($t >= 40) return ['D', 'Pass'];
    return ['F', 'Fail'];
};

$db = new Database(); $pdo = $db->pdo();

$cid = $pdo->prepare("SELECT id FROM classes WHERE class_name=? ORDER BY id LIMIT 1");
$cid->execute([$CLASS]);
$classId = (int) ($cid->fetchColumn() ?: 0);
if (!$classId) { echo "STOP: class not found\n"; exit; }

echo "JSS2 batch 4 | " . ($apply ? 'APPLY' : 'DRY RUN') . "\n\n";

$findSub = $pdo->prepare("SELECT id FROM subjects WHERE subject_name=? LIMIT 1");
$getStu  = $pdo->prepare("SELECT s.id FROM students s JOIN student_academic sa ON sa.student_id=s.id
                          WHERE sa.class_id=? AND s.student_id=? LIMIT 1");
$chk     = $pdo->prepare("SELECT id FROM results WHERE student_id=? AND subject_id=? AND term=? AND session=? LIMIT 1");

$ins = 0; $upd = 0; $skip = 0; $err = 0;

if ($apply) { $pdo->beginTransaction(); }

try {
    foreach ($data as [$subj, $adm, $c1, $c2, $c3, $ex]) {
        $findSub->execute([$subj]);
        $subjectId = (int) ($findSub->fetchColumn() ?: 0);
        if (!$subjectId) {
            // Not a real subject here — fall back to the generic name.
            $alt = ['Physical & Health Education' => 'Physical and Health Education'][$subj] ?? null;
            if ($alt) { $findSub->execute([$alt]); $subjectId = (int) ($findSub->fetchColumn() ?: 0); }
        }
        if (!$subjectId) { echo "  MISSING SUBJECT: $subj\n"; $err++; continue; }

        $getStu->execute([$classId, $adm]);
        $sid = (int) ($getStu->fetchColumn() ?: 0);
        if (!$sid) { echo "  NOT IN CLASS: $adm ($subj)\n"; $err++; continue; }

        if ($c1 + $c2 + $c3 + $ex === 0) { echo "  blank: $subj $adm\n"; $skip++; continue; }

        $total = $c1 + $c2 + $c3 + $ex;
        [$g, $rem] = $gradeFor((float) $total);

        if ($apply) {
            $chk->execute([$sid, $subjectId, $TERM, $SESSION]);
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
        } else { $ins++; }
    }
    if ($apply) { $pdo->commit(); }
} catch (Throwable $e) {
    if ($apply && $pdo->inTransaction()) { $pdo->rollBack(); }
    echo "ROLLED BACK: " . $e->getMessage() . "\n"; exit;
}

echo "\n" . ($apply ? 'DONE' : 'DRY RUN') . ": inserted=$ins updated=$upd blank=$skip errors=$err\n";
