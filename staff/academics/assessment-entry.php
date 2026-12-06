<?php
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

confirmStaffLogin();

$db = new Database();

/*
 * Canonical URL: /staff/academics/assessment/entry/<class>/<subject>
 * Segments may be ids, uuids, class names or subject codes.
 */
$classId   = urlSegmentId($db, 'class_id', 'class');
$subjectId = urlSegmentId($db, 'subject_id', 'subject');

/*
 * The term must come from the live academic cycle, never a hard-coded default.
 * This page WRITES marks; a hard-coded 'First Term' meant that after "Advance
 * Term" every score was still saved into First Term.
 *
 * `?term=` is honoured but validated, so a crafted value cannot create a term
 * that does not exist.
 */
$termChoices = ['First Term', 'Second Term', 'Third Term'];
$requestedTerm = trim((string) ($_GET['term'] ?? ''));
$term = in_array($requestedTerm, $termChoices, true) ? $requestedTerm : currentTermName();
if (!in_array($term, $termChoices, true)) { $term = 'First Term'; }
$session = currentSessionName();

if ($classId <= 0 || $subjectId <= 0) {
    redirect('/staff/academics/classes');
}

// 1. Fetch Context
$db->query("SELECT subject_name FROM subjects WHERE id = :id");
$db->bind(':id', $subjectId);
$subject = $db->single();

$db->query("SELECT class_name, arm FROM classes WHERE id = :id");
$db->bind(':id', $classId);
$class = $db->single();

if (!$subject || !$class) {
    header("Location: ../dashboard");
    exit();
}

// 2. Fetch Students enrolled in this class
//
// Enrolment is matched on BOTH links the app uses (student_academic.class_id and
// the class-name/arm pair). Filtering on class_id alone silently drops every
// learner whose class_id was never backfilled, and filtering on the name alone
// leaks in other arms with the same class name.
$db->query("SELECT s.id, CONCAT(s.first_name, ' ', s.last_name) as full_name, s.student_id
            FROM students s
            JOIN student_academic sa ON s.id = sa.student_id
            LEFT JOIN classes c ON c.id = :cid
            WHERE (sa.class_id = :cid
                   OR (sa.current_class = c.class_name AND (c.arm = '' OR c.arm IS NULL OR sa.arm = c.arm)))
              AND (s.status IS NULL OR s.status = 'Active')
            ORDER BY s.last_name ASC, s.first_name ASC");
$db->bind(':cid', $classId);
$students = $db->resultSet();

// Fallback: some deployments store only the class NAME (no class_id at all).
if (empty($students) && !empty($class->class_name)) {
    $db->query("SELECT s.id, CONCAT(s.first_name, ' ', s.last_name) as full_name, s.student_id
                FROM students s
                JOIN student_academic sa ON s.id = sa.student_id
                WHERE sa.current_class = :cname
                  AND (s.status IS NULL OR s.status = 'Active')
                ORDER BY s.last_name ASC, s.first_name ASC");
    $db->bind(':cname', $class->class_name);
    $students = $db->resultSet();
}

// 3. Fetch Existing Scores
$db->query("SELECT * FROM results WHERE subject_id = :sid AND class_id = :cid AND term = :term AND session = :sess");
$db->bind(':sid', $subjectId);
$db->bind(':cid', $classId);
$db->bind(':term', $term);
$db->bind(':sess', $session);
$existing_raw = $db->resultSet();
$existing = [];
foreach ($existing_raw as $r) {
    $existing[$r->student_id] = $r;
}

// Helper: Determine Grade
function computeGrade($score) {
    if ($score >= 70) return ['grade' => 'A', 'remarks' => 'Excellent'];
    if ($score >= 60) return ['grade' => 'B', 'remarks' => 'Very Good'];
    if ($score >= 50) return ['grade' => 'C', 'remarks' => 'Good'];
    if ($score >= 45) return ['grade' => 'D', 'remarks' => 'Fair'];
    if ($score >= 40) return ['grade' => 'E', 'remarks' => 'Pass'];
    return ['grade' => 'F', 'remarks' => 'Fail'];
}

// Handle Submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_assessments'])) {
    if (!empty($_POST['res']) && is_array($_POST['res'])) {
        // Only learners on THIS class register may be written to.
        $allowed = [];
        foreach ($students as $st) { $allowed[(int) $st->id] = true; }

        foreach ($_POST['res'] as $sid => $v) {
            $sid = (int) $sid;
            if (!isset($allowed[$sid])) { continue; }

            $ca1 = min(20, max(0, floatval($v['ca1'] ?? 0)));
            $ca2 = min(20, max(0, floatval($v['ca2'] ?? 0)));
            $exam = min(60, max(0, floatval($v['exam'] ?? 0)));
            $total = min(100, $ca1 + $ca2 + $exam);

            $gradeInfo = computeGrade($total);
            $grade = $gradeInfo['grade'];
            $remark = !empty($v['manual_remark']) ? trim($v['manual_remark']) : $gradeInfo['remarks'];

            /*
             * `results.remarks` is the real column — there is no `remark`.
             * `uuid` is NOT NULL with no default, so every INSERT must supply
             * one or the statement dies with "Field 'uuid' doesn't have a
             * default value" (which is what made this page fail on every save).
             */
            $query = "INSERT INTO results
                        (uuid, student_id, subject_id, class_id, term, session,
                         ca1, ca2, exam, total_score, grade, remarks, added_by, status)
                      VALUES
                        (:uuid, :sid, :subid, :cid, :term, :sess,
                         :c1, :c2, :ex, :ts, :gr, :rem, :ab, 'Draft')
                      ON DUPLICATE KEY UPDATE
                        ca1 = VALUES(ca1), ca2 = VALUES(ca2), exam = VALUES(exam),
                        total_score = VALUES(total_score), grade = VALUES(grade),
                        remarks = VALUES(remarks), added_by = VALUES(added_by)";
            $db->query($query);
            $db->bind(':uuid', bin2hex(random_bytes(18)));
            $db->bind(':sid', $sid);
            $db->bind(':subid', $subjectId);
            $db->bind(':cid', $classId);
            $db->bind(':term', $term);
            $db->bind(':sess', $session);
            $db->bind(':c1', $ca1);
            $db->bind(':c2', $ca2);
            $db->bind(':ex', $exam);
            $db->bind(':ts', $total);
            $db->bind(':gr', $grade);
            $db->bind(':rem', $remark);
            $db->bind(':ab', $_SESSION['staff_id'] ?? null);
            $db->execute();
        }
        setFlashAndReload("Assessment entries saved successfully!", "success",
            "performance?subject_id=$subjectId&class_id=$classId&term=" . urlencode($term));
    }
}

$className = trim($class->class_name . ' ' . $class->arm);
render_header("Assessment Entry");
?>

<!-- Header -->
<?php staff_page_header(
    'Assessment Station',
    'Class: ' . $className . ' · Subject: ' . $subject->subject_name . ' · ' . $session . ' - ' . $term,
    '<a href="/staff/academics/performance/view/' . rawurlencode(subjectUuid($db, (int) $subjectId)) . '/' . rawurlencode(classUuid($db, (int) $classId)) . '" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline"><i class="fas fa-arrow-left text-xs text-[#9aa3b0]"></i> Performance Overview</a>'
); ?>

<form action="" method="POST" class="space-y-6">
    <!-- Student Score Sheet -->
    <div class="bg-white rounded-2xl border border-[#E6E8EC] shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-[#E6E8EC] flex items-center justify-between">
            <h3 class="font-serif text-base font-bold text-brand-blue">Student Mark Register</h3>
            <span class="text-xs text-slate-500"><?php echo count($students); ?> Students Enrolled</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-[#f8fafc] border-b border-[#E6E8EC] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-4">Student Name</th>
                        <th class="py-3 px-3">Admission No</th>
                        <th class="py-3 px-3 text-center" style="width: 100px;">CA 1 (20)</th>
                        <th class="py-3 px-3 text-center" style="width: 100px;">CA 2 (20)</th>
                        <th class="py-3 px-3 text-center" style="width: 100px;">Exam (60)</th>
                        <th class="py-3 px-3 text-center" style="width: 90px;">Total (100)</th>
                        <th class="py-3 px-3 text-center" style="width: 80px;">Grade</th>
                        <th class="py-3 px-4">Teacher Remark</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E6E8EC] text-xs">
                    <?php if (empty($students)): ?>
                        <tr>
                            <td colspan="8" class="py-10 text-center text-slate-400">
                                No active students registered in this class.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($students as $st): ?>
                            <?php
                            $rec = $existing[$st->id] ?? null;
                            $ca1 = $rec ? (float) $rec->ca1 : 0;
                            $ca2 = $rec ? (float) $rec->ca2 : 0;
                            $exam = $rec ? (float) $rec->exam : 0;
                            $tot = $ca1 + $ca2 + $exam;
                            $grade = $rec->grade ?? computeGrade($tot)['grade'];
                            $remark = $rec->remarks ?? computeGrade($tot)['remarks'];
                            ?>
                            <tr class="hover:bg-slate-50/60 transition-colors student-row" data-sid="<?php echo $st->id; ?>">
                                <td class="py-3 px-4 font-bold text-brand-blue">
                                    <?php echo htmlspecialchars($st->full_name); ?>
                                </td>
                                <td class="py-3 px-3 font-mono text-slate-600">
                                    <?php echo htmlspecialchars($st->student_id); ?>
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <input type="number" step="0.5" min="0" max="20"
                                           name="res[<?php echo $st->id; ?>][ca1]"
                                           value="<?php echo $rec ? $ca1 : ''; ?>"
                                           placeholder="0"
                                           class="score-input ca1-input w-20 text-center bg-[#f8fafc] border border-[#E6E8EC] rounded-lg py-1.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white font-mono">
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <input type="number" step="0.5" min="0" max="20"
                                           name="res[<?php echo $st->id; ?>][ca2]"
                                           value="<?php echo $rec ? $ca2 : ''; ?>"
                                           placeholder="0"
                                           class="score-input ca2-input w-20 text-center bg-[#f8fafc] border border-[#E6E8EC] rounded-lg py-1.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white font-mono">
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <input type="number" step="0.5" min="0" max="60"
                                           name="res[<?php echo $st->id; ?>][exam]"
                                           value="<?php echo $rec ? $exam : ''; ?>"
                                           placeholder="0"
                                           class="score-input exam-input w-20 text-center bg-[#f8fafc] border border-[#E6E8EC] rounded-lg py-1.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white font-mono">
                                </td>
                                <td class="py-3 px-3 text-center font-mono font-bold text-brand-blue total-display">
                                    <?php echo round($tot, 1); ?>
                                </td>
                                <td class="py-3 px-3 text-center">
                                    <span class="grade-badge inline-block px-2 py-0.5 rounded text-[11px] font-bold border bg-slate-50 text-slate-700 border-slate-200">
                                        <?php echo htmlspecialchars($grade); ?>
                                    </span>
                                </td>
                                <td class="py-2 px-4">
                                    <input type="text" name="res[<?php echo $st->id; ?>][manual_remark]"
                                           value="<?php echo htmlspecialchars($remark); ?>"
                                           placeholder="e.g. Excellent mastery"
                                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-2.5 py-1.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="px-5 py-4 border-t border-[#E6E8EC] flex items-center justify-between bg-[#f8fafc]">
            <span class="text-xs text-slate-500">All changes will be updated with draft status ready for administrative audit.</span>
            <button type="submit" name="save_assessments"
                    class="inline-flex items-center gap-2 px-6 py-2.5 bg-brand-blue hover:bg-[#022c61] text-white rounded-lg text-xs font-bold transition-all shadow-sm">
                <i class="fas fa-floppy-disk w-4 h-4 text-brand-gold"></i>
                <span>Save Mark Register</span>
            </button>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function calculateRow(row) {
        const ca1 = parseFloat(row.querySelector('.ca1-input')?.value || 0) || 0;
        const ca2 = parseFloat(row.querySelector('.ca2-input')?.value || 0) || 0;
        const exam = parseFloat(row.querySelector('.exam-input')?.value || 0) || 0;
        const total = Math.min(100, ca1 + ca2 + exam);

        const totalDisplay = row.querySelector('.total-display');
        if (totalDisplay) {
            totalDisplay.textContent = total.toFixed(1);
        }

        const gradeBadge = row.querySelector('.grade-badge');
        if (gradeBadge) {
            let grade = 'F';
            let cls = 'bg-rose-50 text-rose-700 border-rose-200';
            if (total >= 70) { grade = 'A'; cls = 'bg-emerald-50 text-emerald-700 border-emerald-200'; }
            else if (total >= 60) { grade = 'B'; cls = 'bg-blue-50 text-blue-700 border-blue-200'; }
            else if (total >= 50) { grade = 'C'; cls = 'bg-amber-50 text-amber-700 border-amber-200'; }
            else if (total >= 45) { grade = 'D'; cls = 'bg-slate-50 text-slate-700 border-slate-200'; }
            else if (total >= 40) { grade = 'E'; cls = 'bg-slate-50 text-slate-700 border-slate-200'; }

            gradeBadge.textContent = grade;
            gradeBadge.className = 'grade-badge inline-block px-2 py-0.5 rounded text-[11px] font-bold border ' + cls;
        }
    }

    document.querySelectorAll('.score-input').forEach(input => {
        input.addEventListener('input', function() {
            const row = this.closest('.student-row');
            if (row) calculateRow(row);
        });
    });
});
</script>

<?php render_footer(); ?>
