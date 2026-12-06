<?php
/**
 * jss2-upload3.php - JSS 2 remaining sheets (S/N 23-30).
 * Digital Science -> Computer Studies / ICT.
 * CA = ca1+ca2+ca3; total = sum; book TOTAL ignored.
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';

header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply = isset($_GET['apply']) && $_GET['apply'] === '1';

$CLASS   = 'JSS 2';
$TERM    = 'First Term';
$SESSION = '2026/2027';

// [subject, adm, ca1, ca2, ca3, exam]
$data = [
    // History
    ['History', 'OGW/2017/0157', 4, 10, 10, 55],
    ['History', 'OGW/2017/0158', 10, 10, 10, 37],
    ['History', 'OGW/2017/0159', 8, 10, 10, 55],
    ['History', 'OGW/2017/0160', 7, 10, 10, 48],
    ['History', 'OGW/2017/0161', 6, 10, 10, 47],
    ['History', 'OGW/2017/0166', 7, 6, 8, 59],
    ['History', 'OGW/2017/0162', 5, 10, 10, 57],

    // Digital Science = Computer Studies / ICT
    ['Computer Studies / ICT', 'OGW/2017/0158', 8, 7, 8, 37],
    ['Computer Studies / ICT', 'OGW/2017/0159', 0, 0, 0, 0],
    ['Computer Studies / ICT', 'OGW/2017/0160', 9, 9, 8, 56],
    ['Computer Studies / ICT', 'OGW/2017/0161', 9, 10, 8, 53],
    ['Computer Studies / ICT', 'OGW/2017/0166', 9, 10, 10, 61],
    ['Computer Studies / ICT', 'OGW/2017/0162', 10, 8, 7, 54],
    ['Computer Studies / ICT', 'OGW/2017/0155', 10, 7, 8, 31],

    // Social / Citizenship Studies
    ['Social Studies', 'OGW/2017/0158', 6, 7, 9, 35],
    ['Social Studies', 'OGW/2017/0159', 7, 7, 5, 0],
    ['Social Studies', 'OGW/2017/0160', 9, 9, 10, 58],
    ['Social Studies', 'OGW/2017/0161', 7, 9, 9, 61],
    ['Social Studies', 'OGW/2017/0162', 9, 9, 10, 55],
    ['Social Studies', 'OGW/2017/0155', 8, 8, 10, 47],
    ['Social Studies', 'OGW/2017/0166', 7, 10, 7, 52],

    // French
    ['French', 'OGW/2017/0151', 6, 6, 6, 56],
    ['French', 'OGW/2017/0160', 9, 7, 9, 61],
    ['French', 'OGW/2017/0139', 10, 10, 9, 48],
    ['French', 'OGW/2017/0145', 7, 7, 9, 30],
    ['French', 'OGW/2017/0146', 10, 10, 9, 31],
    ['French', 'OGW/2017/0164', 10, 10, 9, 50],
    ['French', 'OGW/2017/0149', 10, 10, 9, 52],

    // Basic Science
    ['Basic Science', 'OGW/2017/0159', 9, 9, 10, 67],
    ['Basic Science', 'OGW/2017/0160', 10, 10, 10, 59],
    ['Basic Science', 'OGW/2017/0161', 10, 0, 0, 60],
    ['Basic Science', 'OGW/2017/0166', 10, 10, 10, 62],
    ['Basic Science', 'OGW/2017/0162', 10, 10, 9, 50],
    ['Basic Science', 'OGW/2017/0155', 10, 10, 9, 54],
    ['Basic Science', 'OGW/2017/0165', 9, 10, 9, 54],

    // English Language
    ['English Language', 'OGW/2017/0158', 5, 5, 10, 33],
    ['English Language', 'OGW/2017/0159', 4, 2, 10, 0],
    ['English Language', 'OGW/2017/0160', 6, 6, 10, 61],
    ['English Language', 'OGW/2017/0161', 6, 5, 10, 46],
    ['English Language', 'OGW/2017/0166', 7, 7, 10, 60],
    ['English Language', 'OGW/2017/0162', 5, 7, 10, 52],
    ['English Language', 'OGW/2017/0155', 3, 6, 10, 40],
];

$gradeFor = static function (float $t): array {
    if ($t >= 70) return ['A', 'Distinction'];
    if ($t >= 60) return ['B', 'Very Good'];
    if ($t >= 50) return ['C', 'Credit'];
    if ($t >= 40) return ['D', 'Pass'];
    return ['F', 'Fail'];
};

$db  = new Database();
$pdo = $db->pdo();

$cid = $pdo->prepare("SELECT id FROM classes WHERE class_name = ? ORDER BY id LIMIT 1");
$cid->execute([$CLASS]);
$classId = (int) ($cid->fetchColumn() ?: 0);
if (!$classId) { echo "STOP: class not found\n"; exit; }

echo "JSS2 extra sheets | " . ($apply ? 'APPLY' : 'DRY RUN') . "\n\n";

$findSub = $pdo->prepare("SELECT id FROM subjects WHERE subject_name = ? LIMIT 1");
$getStu  = $pdo->prepare("SELECT s.id FROM students s JOIN student_academic sa ON sa.student_id=s.id
                          WHERE sa.class_id=? AND s.student_id=? LIMIT 1");
$chk     = $pdo->prepare("SELECT id FROM results WHERE student_id=? AND subject_id=? AND term=? AND session=? LIMIT 1");

$ins = 0; $upd = 0; $skip = 0; $err = 0;

if ($apply) { $pdo->beginTransaction(); }

try {
    foreach ($data as [$subj, $adm, $c1, $c2, $c3, $ex]) {
        $findSub->execute([$subj]);
        $subjectId = (int) ($findSub->fetchColumn() ?: 0);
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
        } else {
            $ins++;
        }
    }
    if ($apply) { $pdo->commit(); }
} catch (Throwable $e) {
    if ($apply && $pdo->inTransaction()) { $pdo->rollBack(); }
    echo "ROLLED BACK: " . $e->getMessage() . "\n"; exit;
}

echo "\n" . ($apply ? 'DONE' : 'DRY RUN') . ": inserted=$ins updated=$upd blank=$skip errors=$err\n";
