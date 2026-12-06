<?php
/**
 * jss-eng-to-lit.php - JSS 2 & JSS 3 First Term.
 * Copy every English Language result into Literature in English (same scores).
 * Fills only learners who have no Literature row; never overwrites.
 *
 *   /jss-eng-to-lit            dry run
 *   /jss-eng-to-lit?apply=1    write
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$apply = isset($_GET['apply']) && $_GET['apply'] === '1';
$TERM = 'First Term'; $SESSION = '2026/2027';
$ENG = 'English Language'; $LIT = 'Literature in English';

$gradeFor = static function (float $t): array {
    if ($t >= 70) return ['A','Distinction'];
    if ($t >= 60) return ['B','Very Good'];
    if ($t >= 50) return ['C','Credit'];
    if ($t >= 40) return ['D','Pass'];
    return ['F','Fail'];
};

$db = new Database(); $pdo = $db->pdo();

$sEng = $pdo->prepare("SELECT id FROM subjects WHERE subject_name=? LIMIT 1"); $sEng->execute([$ENG]);
$engId = (int)($sEng->fetchColumn() ?: 0);
$sLit = $pdo->prepare("SELECT id FROM subjects WHERE subject_name=? LIMIT 1"); $sLit->execute([$LIT]);
$litId = (int)($sLit->fetchColumn() ?: 0);
if (!$engId || !$litId) { echo "STOP: subject missing (eng=$engId lit=$litId)\n"; exit; }

echo "English->Literature copy | " . ($apply ? 'APPLY' : 'DRY RUN') . " | eng=$engId lit=$litId\n\n";

$ins=0; $skip=0; $err=0;
if ($apply) { $pdo->beginTransaction(); }

try {
    foreach (['JSS 2','JSS 3'] as $cls) {
        $st = $pdo->prepare("SELECT id FROM classes WHERE class_name=? ORDER BY id LIMIT 1"); $st->execute([$cls]);
        $classId = (int)($st->fetchColumn() ?: 0);
        if (!$classId) { echo "  no class $cls\n"; $err++; continue; }

        // map both subjects to the class so Literature shows on scoresheets
        if ($apply) {
            $map = $pdo->prepare("SELECT COUNT(*) FROM class_subjects WHERE class_id=? AND subject_id=?");
            foreach ([$engId,$litId] as $sid2) {
                $map->execute([$classId,$sid2]);
                if ((int)$map->fetchColumn() === 0)
                    $pdo->prepare("INSERT INTO class_subjects (class_id,subject_id) VALUES (?,?)")->execute([$classId,$sid2]);
            }
        }

        $q = $pdo->prepare("SELECT r.student_id, r.ca1,r.ca2,r.ca3,r.exam,r.total_score,r.grade, r.ca4,r.ca5,r.ca6,r.ca7,r.ca8,r.ca9,r.ca10,
                                   r.exam2,r.exam3,r.exam4,r.exam5,r.exam6,r.exam7,r.exam8,r.exam9,r.exam10,
                                   s.student_id adm, s.first_name, s.last_name
                              FROM results r JOIN students s ON s.id=r.student_id
                             WHERE r.class_id=? AND r.subject_id=? AND r.term=? AND r.session=?");
        $q->execute([$classId,$engId,$TERM,$SESSION]);
        $engRows = $q->fetchAll(PDO::FETCH_ASSOC);

        $chk = $pdo->prepare("SELECT id FROM results WHERE student_id=? AND subject_id=? AND term=? AND session=? LIMIT 1");

        echo "=== $cls (class $classId) — " . count($engRows) . " English rows ===\n";
        foreach ($engRows as $r) {
            $chk->execute([$r['student_id'],$litId,$TERM,$SESSION]);
            if ($chk->fetchColumn()) { $skip++; continue; }

            [$g,$rem] = $gradeFor((float)$r['total_score']);
            // keep the English grade/remark exactly as stored if present
            $grade = $r['grade'] ?: $g;

            if ($apply) {
                $pdo->prepare("INSERT INTO results
                    (uuid,student_id,subject_id,class_id,term,session,result_type,
                     ca1,ca2,ca3,ca4,ca5,ca6,ca7,ca8,ca9,ca10,
                     exam,exam2,exam3,exam4,exam5,exam6,exam7,exam8,exam9,exam10,
                     total_score,grade,remarks,status,is_locked,is_published,added_by,approved_by)
                    VALUES (?,?,?,?,?,?,'Normal',
                     ?,?,?,?,?,?,?,?,?,?,
                     ?,?,?,?,?,?,?,?,?,?,
                     ?,?,?,'Submitted',0,0,NULL,NULL)")
                    ->execute([
                        bin2hex(random_bytes(18)),$r['student_id'],$litId,$classId,$TERM,$SESSION,
                        $r['ca1'],$r['ca2'],$r['ca3'],$r['ca4'],$r['ca5'],$r['ca6'],$r['ca7'],$r['ca8'],$r['ca9'],$r['ca10'],
                        $r['exam'],$r['exam2'],$r['exam3'],$r['exam4'],$r['exam5'],$r['exam6'],$r['exam7'],$r['exam8'],$r['exam9'],$r['exam10'],
                        $r['total_score'],$grade,$rem,
                    ]);
                printf("  + %-14s %-20s => %s %s\n",$r['adm'],$r['first_name'].' '.$r['last_name'],
                       rtrim(rtrim($r['total_score'],'0'),'.'),$grade);
                $ins++;
            } else {
                printf("  %-14s %-20s => %s %s\n",$r['adm'],$r['first_name'].' '.$r['last_name'],
                       rtrim(rtrim($r['total_score'],'0'),'.'),$grade);
                $ins++;
            }
        }
        echo "\n";
    }
    if ($apply) { $pdo->commit(); }
} catch (Throwable $e) {
    if ($apply && $pdo->inTransaction()) { $pdo->rollBack(); }
    echo "ROLLED BACK: " . $e->getMessage() . "\n"; exit;
}

echo ($apply ? 'DONE' : 'DRY RUN') . ": inserted=$ins skipped(existing)=$skip errors=$err\n";
