<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Assessment.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$db = new Database();
$staff_id = $_SESSION['staff_id'];

/*
 * Canonical URL: /staff/results/entry/<class>/<subject>
 * The class segment may be an id, a uuid or the class name.
 */
$classId   = urlSegmentId($db, 'class_name', 'class');
$subjectId = urlSegmentId($db, 'subject_id', 'subject');
$term = trim($_GET['term'] ?? (function_exists('activeTerm') ? activeTerm() : 'First Term'));
$session = function_exists('activeSession') ? activeSession() : '2026/2027';

if ($classId <= 0 || $subjectId <= 0) {
    redirect('/staff/results');
}

// Check Lockdown Protocol
$upload_enabled = getSetting('result_upload_enabled', '1');
if ($upload_enabled == '0') {
    $_SESSION['flash_msg'] = "The institutional result registry is currently locked for this term.";
    $_SESSION['flash_type'] = "error";
    redirect('/staff/results');
}

// 1. Fetch Class
$db->query("SELECT * FROM classes WHERE id = :c LIMIT 1");
$db->bind(':c', $classId);
$class = $db->single();

if (!$class) { 
    redirect('/staff/results', 'Target class not localized.', 'error'); 
}
$className = (string) $class->class_name;

/*
 * The score columns come from the CLASS structure (Manage → Results →
 * Assessment Structure). `results` stores every test in ca1..ca10 and every
 * exam in `exam`, exam2..exam10 (migration 021), so a class configured for
 * 6 tests + 2 exams gets 8 real, separately stored columns.
 *
 * AssessmentScheme::writeColumns() is the ONLY place the mapping from a test
 * index to a physical column lives, so the entry screen, the admin screen and
 * every report can never disagree.
 */
$scheme      = AssessmentScheme::forClass($class, $db);
$testsMax    = $scheme['test_max'];
$examsMax    = $scheme['exam_max'];
$testCount   = (int) $scheme['test_count'];
$examCount   = (int) $scheme['exam_count'];
$examsMaxSum = (float) (array_sum($examsMax) ?: 0);

// 2. Fetch Subject Info
$db->query("SELECT * FROM subjects WHERE id = :id LIMIT 1");
$db->bind(':id', $subjectId);
$subject = $db->single();

if (!$subject) {
    redirect('/staff/results', 'Target subject not localized.', 'error');
}

// 3. Fetch Students in class
$db->query("SELECT s.id, s.first_name, s.last_name, s.admission_no, s.student_id, s.passport 
            FROM students s 
            JOIN student_academic sa ON s.id = sa.student_id 
            WHERE sa.current_class = :c OR sa.class_id = :cid 
            ORDER BY s.last_name ASC, s.first_name ASC");
$db->bind(':c', $className);
$db->bind(':cid', $classId);
$students = $db->resultSet() ?: [];

// 4. Fetch Existing Scores
$db->query("SELECT * FROM results WHERE subject_id = :sid AND class_id = :cid AND term = :term AND session = :sess");
$db->bind(':sid', $subjectId);
$db->bind(':cid', $classId);
$db->bind(':term', $term);
$db->bind(':sess', $session);
$existing_raw = $db->resultSet() ?: [];
$existing = [];
foreach($existing_raw as $r) { 
    $existing[$r->student_id] = $r; 
}

// Grade calculation helper
function determineGrade($total) {
    if ($total >= 70) return ['grade' => 'A', 'remark' => 'Distinction'];
    if ($total >= 60) return ['grade' => 'B', 'remark' => 'Very Good'];
    if ($total >= 50) return ['grade' => 'C', 'remark' => 'Credit'];
    if ($total >= 45) return ['grade' => 'D', 'remark' => 'Pass'];
    if ($total >= 40) return ['grade' => 'E', 'remark' => 'Fair'];
    return ['grade' => 'F', 'remark' => 'Fail'];
}

/*
 * The physical column list is fixed by the scheme, so the INSERT/UPDATE is
 * built ONCE from it instead of naming ca1..ca3/exam by hand.
 */
$scoreColumns = [];
for ($i = 0; $i < $testCount; $i++)  { $scoreColumns[] = AssessmentScheme::testColumn($i); }
for ($i = 0; $i < $examCount; $i++)  { $scoreColumns[] = AssessmentScheme::examColumn($i); }
$scoreColumns = array_values(array_filter($scoreColumns));

/*
 * Only ever touch columns that physically exist on `results`.
 *
 * The scheme is stored on `classes`, but the physical score columns are added
 * by a migration (ca4..ca10 / exam2..exam10). On an install where that was
 * never run, naming a missing column threw
 *   SQLSTATE[42S22] 1054 Unknown column 'ca4'
 * which is the "error code" teachers were seeing. ensureResultScoreColumns()
 * CREATES any missing column (best effort) and then reports what really
 * exists; anything still missing is folded into the legacy `exam` column so no
 * mark is lost and the save never crashes.
 */
$resultColumns = AssessmentScheme::ensureResultScoreColumns($db);
$missingScoreCols = [];
if (!empty($resultColumns)) {
    foreach ($scoreColumns as $col) {
        if (!in_array(strtolower($col), $resultColumns, true)) { $missingScoreCols[] = $col; }
    }
    if (!empty($missingScoreCols)) {
        $scoreColumns = array_values(array_diff($scoreColumns, $missingScoreCols));
    }
}

// Handle Form Submission
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') == 'POST' && isset($_POST['save_results'])) {
    /*
     * Re-check the lockdown on POST, not just on GET.
     *
     * The GET branch above already redirects when the gate is closed, but a
     * stale page (opened while the gate was open, then submitted after the
     * office locked it) would otherwise still write scores.
     */
    if (getSetting('result_upload_enabled', '1') == '0') {
        $_SESSION['flash_msg'] = "The institutional result registry is currently locked for this term.";
        $_SESSION['flash_type'] = "error";
        redirect('/staff/results');
    }

    if (!empty($_POST['scores'])) {
        /*
         * `results.uuid` is CHAR(36) NOT NULL with no default. The old INSERT
         * never supplied it, so EVERY save died with
         *   SQLSTATE[HY000] 1364 Field 'uuid' doesn't have a default value
         * and no mark was ever stored. Generate one per new row; the UPDATE
         * branch of ON DUPLICATE KEY leaves the existing uuid alone.
         *
         * The score columns are taken from the scheme, so a class configured
         * for 7 tests + 2 exams writes ca1..ca7 + exam,exam2 — nothing is
         * summed into a single "exam" column any more.
         */
        $insertCols = array_merge(
            ['uuid', 'student_id', 'class_id', 'subject_id'],
            $scoreColumns,
            ['total_score', 'grade', 'remarks', 'term', 'session', 'added_by']
        );
        $insertVals = array_merge(
            ['uuid', 'sid', 'cid', 'subid'],
            array_map(static fn($c) => 'i_' . $c, $scoreColumns),
            ['total', 'grade', 'remark', 'term', 'sess', 'mid']
        );
        $updates = array_merge(
            array_map(static fn($c) => "{$c} = :i_{$c}", $scoreColumns),
            [
                // Keep the row attributed to the class it was saved from.
                // `uniq_result` is (student, subject, term, session) WITHOUT
                // class_id, so a learner who was moved between classes would
                // otherwise keep the OLD class_id and the mark would "disappear"
                // from the sheet the teacher just submitted.
                'class_id = :cid_upd',
                'total_score = :total', 'grade = :grade', 'remarks = :remark', 'added_by = :mid',
                "status = CASE WHEN status = 'Approved' THEN 'Approved' ELSE 'Submitted' END",
            ]
        );

        if (empty($scoreColumns)) {
            $_SESSION['flash_msg'] = !empty($missingScoreCols)
                ? 'This class is set to more tests/exams than this database can store (' . implode(', ', $missingScoreCols) . ' missing). Ask the school office to reduce the assessment structure or run the upgrade at /migrate.'
                : 'This class has no tests or exams configured yet, so there is nothing to save. Ask the school office to set the assessment structure.';
            $_SESSION['flash_type'] = 'error';
            redirect('/staff/results/entry/' . rawurlencode(classUuid($db, (int) $classId)) . '/' . rawurlencode(subjectUuid($db, (int) $subjectId))
                . '?term=' . rawurlencode($term));
        }

        try {
            $db->query("INSERT INTO results (" . implode(', ', $insertCols) . ")
                        VALUES (" . implode(', ', array_map(static fn($v) => ':' . $v, $insertVals)) . ")
                        ON DUPLICATE KEY UPDATE " . implode(', ', $updates));

            foreach ($_POST['scores'] as $sid => $score) {
                $sid = (int) $sid;
                if ($sid <= 0) { continue; }

                // Clip each score to its OWN ceiling, straight from the scheme.
                $postedTests = [];
                for ($i = 0; $i < $testCount; $i++) {
                    $key = AssessmentScheme::testColumn($i);
                    $postedTests[] = (float) ($score[$key] ?? 0);
                }
                $postedExams = [];
                for ($i = 0; $i < $examCount; $i++) {
                    $key = AssessmentScheme::examColumn($i);
                    $postedExams[] = (float) ($score[$key] ?? 0);
                }

                $set = AssessmentScheme::writeColumns($scheme, $postedTests, $postedExams);

                // Fold any score whose column this database cannot store into
                // the legacy `exam` column, so the total stays correct.
                $colVals = $set['columns'];
                if (!empty($missingScoreCols)) {
                    $extra = 0.0;
                    foreach ($missingScoreCols as $mc) {
                        $extra += (float) ($colVals[$mc] ?? 0);
                        unset($colVals[$mc]);
                    }
                    if ($extra > 0 && isset($colVals['exam'])) {
                        $colVals['exam'] = round((float) $colVals['exam'] + $extra, 2);
                    }
                }

                $db->bind(':uuid', bin2hex(random_bytes(18)));
                $db->bind(':sid', $sid);
                $db->bind(':cid', $classId);
                $db->bind(':cid_upd', $classId);
                $db->bind(':subid', $subjectId);
                // Bind ONLY the columns the statement actually names (the
                // scheme may include columns this database cannot store).
                foreach ($scoreColumns as $col) {
                    $db->bind(':i_' . $col, $colVals[$col] ?? 0);
                }
                $db->bind(':total', $set['total']);
                $db->bind(':grade', $set['gradeInfo']['grade']);
                $db->bind(':remark', $set['gradeInfo']['remarks']);
                $db->bind(':term', $term);
                $db->bind(':sess', $session);
                $db->bind(':mid', $staff_id);
                $db->execute();
            }
        } catch (Throwable $e) {
            // Never leak a raw SQLSTATE error code to a teacher. Log it for the
            // office and show a plain message they can act on.
            error_log('[staff/results/entry] save failed: ' . $e->getMessage());
            $_SESSION['flash_msg'] = 'Could not save the scores. Please try again, and if it keeps happening tell the school office.';
            $_SESSION['flash_type'] = 'error';
            redirect('/staff/results/entry/' . rawurlencode(classUuid($db, (int) $classId)) . '/' . rawurlencode(subjectUuid($db, (int) $subjectId))
                . '?term=' . rawurlencode($term));
        }

        $_SESSION['flash_msg'] = "Assessment scores for " . htmlspecialchars($subject->subject_name) . " successfully saved!"
            . (!empty($missingScoreCols) ? ' (' . count($missingScoreCols) . ' extra column(s) were combined into the Exam figure.)' : '');
        $_SESSION['flash_type'] = "success";
    }
    redirect('/staff/results/entry/' . rawurlencode(classUuid($db, (int) $classId)) . '/' . rawurlencode(subjectUuid($db, (int) $subjectId))
        . '?term=' . rawurlencode($term));
}

$totalStudents = count($students);
$classDisplay = $className . (!empty($class->arm) ? ' ' . $class->arm : '');
$fmt = static fn($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');

render_header("Score Entry");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Score Sheet &mdash; <?php echo htmlspecialchars($subject->subject_name); ?>
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Class: <strong class="text-brand-blue"><?php echo htmlspecialchars($classDisplay); ?></strong> &middot; 
                    Term: <strong class="text-brand-blue"><?php echo htmlspecialchars($term); ?></strong> &middot; 
                    Session: <strong class="text-brand-blue"><?php echo htmlspecialchars($session); ?></strong>
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/staff/results" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-arrow-left text-xs"></i> Change Scope
            </a>
            <span class="pill pill-success">Session <?php echo htmlspecialchars($session); ?></span>
        </div>
    </div>

    <?php if ($testCount === 0 && $examCount === 0): ?>
        <div class="px-4 py-2.5 rounded-xl border border-amber-200 bg-amber-50 text-[12.5px] text-amber-800">
            <i class="fas fa-triangle-exclamation mr-1.5"></i>
            This class has no tests or exams configured yet. Set the assessment structure before entering marks.
        </div>
    <?php endif; ?>

    <!-- SCORE SHEET FORM -->
    <form action="" method="POST" id="scoreForm">
        <div class="card p-0 overflow-hidden mb-6">
            <div class="p-4 border-b border-[#E6E8EC] flex items-center justify-between bg-white">
                <h3 class="text-base font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">
                    Student Marks Entry (<?php echo $totalStudents; ?> Enrolled)
                </h3>
                <span class="text-xs text-slate-500 font-medium">
                    <i class="fas fa-layer-group mr-1" style="color:var(--brand-blue);"></i>
                    <?php echo htmlspecialchars($scheme['label']); ?>:
                    <?php echo $testCount; ?> test<?php echo $testCount === 1 ? '' : 's'; ?>
                    <?php if ($testCount > 0): ?>(<?php echo implode(' + ', array_map($fmt, $testsMax)) ?: '0'; ?>)<?php endif; ?>
                    + <?php echo $examCount; ?> exam<?php echo $examCount === 1 ? '' : 's'; ?>
                    <?php if ($examCount > 0): ?>(<?php echo implode(' + ', array_map($fmt, $examsMax)) ?: '0'; ?>)<?php endif; ?>
                    = 100%
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr>
                            <th>Student Details</th>
                            <?php for ($i = 0; $i < $testCount; $i++): ?>
                                <th class="text-center" style="min-width:88px;">Test <?php echo $i + 1; ?> (<?php echo $fmt($testsMax[$i] ?? 0); ?>)</th>
                            <?php endfor; ?>
                            <?php for ($i = 0; $i < $examCount; $i++): ?>
                                <th class="text-center" style="min-width:88px;">Exam<?php echo $examCount > 1 ? ' ' . ($i + 1) : ''; ?> (<?php echo $fmt($examsMax[$i] ?? 0); ?>)</th>
                            <?php endfor; ?>
                            <th class="text-center w-24">Total</th>
                            <th class="text-center w-20">Grade</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($students)): ?>
                            <tr>
                                <td colspan="<?php echo 3 + $testCount + $examCount; ?>" class="text-center py-12 text-slate-400">
                                    <i class="fas fa-users-slash text-2xl text-slate-300 mb-2 block"></i>
                                    No students in this class yet.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach($students as $s): ?>
                            <?php 
                                $ex = $existing[$s->id] ?? null;
                                $stored = $ex ? AssessmentScheme::scores($scheme, $ex) : ['tests' => [], 'exams' => []];
                                $testVals = $stored['tests'];
                                $examVals = $stored['exams'];
                                $total = (float) ($ex->total_score ?? (array_sum($testVals) + array_sum($examVals)));
                                $grade = $ex->grade ?? determineGrade($total)['grade'];
                                $initials = portal_name_initials($s->first_name . ' ' . $s->last_name, 'ST');
                            ?>
                            <tr class="score-row" data-sid="<?php echo $s->id; ?>">
                                <td>
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl bg-slate-100 border border-slate-200 text-brand-blue flex items-center justify-center font-bold text-xs shrink-0 overflow-hidden">
                                            <?php if (passport_url((string) ($s->passport ?? '')) !== ''): ?>
                                                <img src="<?php echo htmlspecialchars(passport_url((string) $s->passport), ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
                                            <?php else: ?>
                                                <span><?php echo htmlspecialchars($initials); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <div class="font-semibold text-xs text-slate-900"><?php echo htmlspecialchars($s->first_name . ' ' . $s->last_name); ?></div>
                                            <div class="font-mono text-[11px] text-slate-400"><?php echo htmlspecialchars($s->admission_no ?? $s->student_id); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <?php for ($i = 0; $i < $testCount; $i++): $key = AssessmentScheme::testColumn($i); ?>
                                    <td>
                                        <input type="number" 
                                               name="scores[<?php echo $s->id; ?>][<?php echo $key; ?>]" 
                                               value="<?php echo htmlspecialchars((string) ($testVals[$i] ?? 0)); ?>" 
                                               min="0" max="<?php echo $fmt($testsMax[$i] ?? 0); ?>" step="0.5" 
                                               class="w-full bg-slate-50 border border-slate-200 rounded-lg text-xs font-semibold text-slate-800 text-center py-1.5 px-2 outline-none focus:border-brand-blue score-input" 
                                               oninput="recalcRow(this)">
                                    </td>
                                <?php endfor; ?>
                                <?php for ($i = 0; $i < $examCount; $i++): $key = AssessmentScheme::examColumn($i); ?>
                                    <td>
                                        <input type="number" 
                                               name="scores[<?php echo $s->id; ?>][<?php echo $key; ?>]" 
                                               value="<?php echo htmlspecialchars((string) ($examVals[$i] ?? 0)); ?>" 
                                               min="0" max="<?php echo $fmt($examsMax[$i] ?? 0); ?>" step="0.5" 
                                               class="w-full bg-slate-50 border border-slate-200 rounded-lg text-xs font-semibold text-slate-800 text-center py-1.5 px-2 outline-none focus:border-brand-blue score-input" 
                                               oninput="recalcRow(this)">
                                    </td>
                                <?php endfor; ?>
                                <td class="text-center">
                                    <span class="total-display font-bold text-sm text-brand-blue"><?php echo $total; ?></span>
                                </td>
                                <td class="text-center">
                                    <span class="grade-pill pill pill-info font-bold text-xs"><?php echo htmlspecialchars($grade); ?></span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if (!empty($students)): ?>
                <div class="p-4 border-t border-[#E6E8EC] bg-slate-50/50 flex items-center justify-between">
                    <span class="text-xs text-slate-500">
                        <strong class="text-slate-800"><?php echo $totalStudents; ?></strong> students on score sheet
                    </span>
                    <button type="submit" name="save_results" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-6 py-2.5 rounded-xl shadow transition-all cursor-pointer">
                        <i class="fas fa-save text-xs"></i> Save &amp; Commit Scores
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </form>

</div>

<script>
function getGrade(score) {
    if (score >= 70) return { grade: 'A', pill: 'pill-success' };
    if (score >= 60) return { grade: 'B', pill: 'pill-info' };
    if (score >= 50) return { grade: 'C', pill: 'pill-warning' };
    if (score >= 45) return { grade: 'D', pill: 'pill-warning' };
    if (score >= 40) return { grade: 'E', pill: 'pill-warning' };
    return { grade: 'F', pill: 'pill-danger' };
}

function recalcRow(input) {
    const row = input.closest('.score-row');
    let total = 0;
    row.querySelectorAll('.score-input').forEach(function (i) {
        total += parseFloat(i.value || 0);
    });
    total = Math.min(100, Math.max(0, Math.round(total * 10) / 10));
    const display = row.querySelector('.total-display');
    if (display) display.innerText = total;

    const gInfo = getGrade(total);
    const pill = row.querySelector('.grade-pill');
    if (pill) {
        pill.innerText = gInfo.grade;
        pill.className = 'grade-pill pill ' + gInfo.pill + ' font-bold text-xs';
    }
}
</script>

<?php render_footer(); ?>
