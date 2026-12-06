<?php
/**
 * Staff Portal → Report Card (single learner).
 *
 * Canonical path: /staff/results/report-card/{student uuid|id|admission no}
 * Optional query: ?term=...&session=...
 *
 * A CLASS TEACHER can print a report card for any learner in the class where
 * they are the class teacher — `classes.class_teacher_id` is the authority, so
 * a teacher can never print a card for another class.
 *
 * The card uses the SAME data model as the admin / parent card:
 *   - ONE "Test" column (all configured tests summed) + ONE "Exam" column;
 *   - average = mean of subject totals (AssessmentScheme::average());
 *   - position derived live from the class's marks.
 *
 * Learners read `Approved` marks only, exactly like the parent / student card,
 * so the teacher prints what the family sees. A teacher needs to SEE the marks
 * before they are published, so by default this page shows every saved mark
 * (`status <> 'Draft'`, same rule as the admin card) and marks the ones not yet
 * on the family's card. Add `?scope=approved` to print the published card only.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../../core/Assessment.php';
require_once __DIR__ . '/../../includes/signatories.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$db      = new Database();
$staffId = (int) ($_SESSION['staff_id'] ?? 0);

/* The router puts the path capture in $_GET['student']; also accept ?id=. */
$studentSeg = trim((string) ($_GET['student'] ?? $_GET['id'] ?? ''));
$sid = resolveStudentId($db, $studentSeg);
if ($sid <= 0) {
    redirect('/staff/students/my-students', 'Student record not found.', 'error');
}

/* Learner + placement. */
$db->query("SELECT s.*, sa.current_class, sa.arm AS student_arm, sa.class_id AS academic_class_id
            FROM students s
            LEFT JOIN student_academic sa ON sa.student_id = s.id
            WHERE s.id = :sid LIMIT 1");
$db->bind(':sid', $sid);
$student = $db->single();
if (!$student) {
    redirect('/staff/students/my-students', 'Student record not found.', 'error');
}

/*
 * Resolve the class the card belongs to. `student_academic.class_id` is not
 * always trustworthy (older rows were backfilled by name), so fall back to the
 * recorded class name before refusing access.
 */
$classId = (int) ($student->academic_class_id ?? 0);
if ($classId <= 0 || !staffIsClassTeacherOf($db, $staffId, $classId)) {
    $realClassId = resolveClassId($db, (string) ($student->current_class ?? ''));
    $classId = ($realClassId > 0 && staffIsClassTeacherOf($db, $staffId, $realClassId)) ? $realClassId : 0;
}
if ($classId <= 0) {
    redirect('/staff/students/my-students', 'You can only print report cards for your own class.', 'error');
}

$db->query("SELECT * FROM classes WHERE id = :id LIMIT 1");
$db->bind(':id', $classId);
$class = $db->single();
if (!$class) {
    redirect('/staff/students/my-students', 'Class record not found.', 'error');
}
$className = trim(($class->class_name ?? '') . ' ' . ($class->arm ?? ''));

$term    = trim((string) ($_GET['term'] ?? '')) ?: currentTermName();
$session = trim((string) ($_GET['session'] ?? '')) ?: currentSessionName();

$scheme     = AssessmentScheme::forClass($class, $db);
$subjectMax = AssessmentScheme::subjectMax($scheme);

$studentName = trim(($student->first_name ?? '') . ' ' . ($student->last_name ?? ''));
$admissionNo = (string) ($student->admission_no ?? ($student->student_id ?? ''));

/*
 * Marks — every SAVED mark by default (Submitted + Approved), because a class
 * teacher needs to see the scoresheet before the office publishes it. Only a
 * never-saved `Draft` row is excluded. `?scope=approved` narrows to the
 * published card, i.e. exactly what the parent / student portal prints.
 */
$approvedOnly = (($_GET['scope'] ?? '') === 'approved');
$statusFilter = $approvedOnly ? "AND r.status = 'Approved'" : "AND r.status <> 'Draft'";

$rows = [];
try {
    $q = $db->pdo()->prepare(
        "SELECT r.*, sub.subject_name, sub.subject_code
         FROM results r
         JOIN subjects sub ON r.subject_id = sub.id
         WHERE r.student_id = ? AND r.term = ? AND r.session = ?
           $statusFilter
         ORDER BY sub.subject_name ASC, r.id ASC"
    );
    $q->execute([$sid, $term, $session]);
    $rows = $q->fetchAll(PDO::FETCH_OBJ) ?: [];
} catch (Throwable $e) {
    $rows = [];
}

$results = [];
foreach ($rows as $row) {
    $key = (int) ($row->subject_id ?? 0);
    if ($key <= 0) { continue; }
    if (!isset($results[$key])) { $results[$key] = $row; continue; }
    $prev = $results[$key];
    if ((float) $row->total_score > (float) $prev->total_score
        || ((float) $row->total_score === (float) $prev->total_score && (int) $row->id > (int) $prev->id)) {
        $results[$key] = $row;
    }
}
$results      = array_values($results);
$subjectCount = count($results);
$totalObtained = 0.0;
foreach ($results as $r) { $totalObtained += (float) ($r->total_score ?? 0); }

/* How many of the listed subjects are NOT yet published (visible to families). */
$pendingCount = 0;
foreach ($results as $r) {
    if ((string) ($r->status ?? '') !== 'Approved') { $pendingCount++; }
}

$average    = AssessmentScheme::average($results, $subjectMax);
$obtainable = AssessmentScheme::obtainable($subjectCount, $subjectMax);

/* Traits / comments / attendance entered for this term. */
$db->query("SELECT * FROM student_reports
            WHERE student_id = :sid AND class_id = :cid AND term = :term AND session = :sess
            ORDER BY id DESC LIMIT 1");
$db->bind(':sid', $sid);
$db->bind(':cid', $classId);
$db->bind(':term', $term);
$db->bind(':sess', $session);
$report = $db->single();
if (!is_object($report)) { $report = (object) []; }

$teacherComment   = trim((string) ($report->teacher_comment ?? ''));
$principalComment = trim((string) ($report->principal_comment ?? ''));

$daysSchool  = (int) ($report->total_days_school ?? 0);
$daysPresent = (int) ($report->days_present ?? 0);
$daysAbsent  = (int) ($report->days_absent ?? 0);
$attPercent  = (float) ($report->attendance_percentage ?? 0);
if ($daysSchool === 0) {
    try {
        $q = $db->pdo()->prepare(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN status IN ('Present','Late') THEN 1 ELSE 0 END) AS present
             FROM attendance WHERE student_id = ? AND term = ? AND session = ?"
        );
        $q->execute([$sid, $term, $session]);
        $att = $q->fetch(PDO::FETCH_OBJ);
        $daysSchool  = (int) ($att->total ?? 0);
        $daysPresent = (int) ($att->present ?? 0);
        $daysAbsent  = max(0, $daysSchool - $daysPresent);
        $attPercent  = $daysSchool > 0 ? round(($daysPresent / $daysSchool) * 100, 2) : 0;
    } catch (Throwable $e) { /* attendance optional */ }
}

/* Position within the class — live from the class's marks, using the SAME
 * scope as the rows above so the rank matches the card on screen. */
$position  = null;
$classSize = 0;
try {
    $positionScope = $approvedOnly ? "AND r.status = 'Approved'" : "AND r.status <> 'Draft'";
    $q = $db->pdo()->prepare(
        "SELECT student_id, AVG(total_score) AS mean
         FROM (
             SELECT r.student_id, r.subject_id, MAX(r.total_score) AS total_score
             FROM results r
             WHERE r.class_id = ? AND r.term = ? AND r.session = ?
               $positionScope
             GROUP BY r.student_id, r.subject_id
         ) dedup
         GROUP BY student_id
         ORDER BY mean DESC"
    );
    $q->execute([$classId, $term, $session]);
    $ranked    = $q->fetchAll(PDO::FETCH_OBJ) ?: [];
    $classSize = count($ranked);
    $rank = 1;
    foreach ($ranked as $row) {
        if ((int) $row->student_id === $sid) { $position = $rank; break; }
        $rank++;
    }
} catch (Throwable $e) { $position = null; $classSize = 0; }

$classTeacherName = '';
$ctId = (int) ($class->class_teacher_id ?? 0);
if ($ctId > 0) {
    $db->query("SELECT TRIM(CONCAT_WS(' ', first_name, last_name)) AS n FROM staff WHERE id = :id LIMIT 1");
    $db->bind(':id', $ctId);
    $row = $db->single();
    $classTeacherName = trim((string) ($row->n ?? ''));
}

$principalSig = signatory('principal');
$schoolName   = getSetting('school_name', defined('SITE_NAME') ? SITE_NAME : 'OGWNPS');
$schoolMotto  = getSetting('school_motto', '');
$photoUrl     = passport_url((string) ($student->passport ?? ''));

$fmt = static function ($v, int $dp = 1): string {
    if ($v === null || $v === '') { return '—'; }
    return rtrim(rtrim(number_format((float) $v, $dp, '.', ','), '0'), '.');
};

render_header($studentName . ' — Report Card');
?>

<div class="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden">
    <a href="/staff/students/my-students" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline">
        <i class="fas fa-arrow-left text-xs text-[#9aa3b0]"></i> Back to My Students
    </a>
    <div class="flex items-center gap-2">
        <a href="/staff/students/view/<?php echo rawurlencode(studentUuid($db, $sid)); ?>" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline">
            <i class="fas fa-id-card text-xs text-[#9aa3b0]"></i> Student Page
        </a>
        <button type="button" onclick="window.print()" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-brand-blue text-white text-xs font-semibold hover:opacity-90">
            <i class="fas fa-print text-xs"></i> Print Report Card
        </button>
    </div>
</div>

<?php if ($subjectCount === 0): ?>
    <div class="card mb-4">
        <div style="display:flex;gap:12px;align-items:flex-start;">
            <i class="fas fa-circle-info text-brand-blue" style="font-size:18px;margin-top:2px;"></i>
            <div class="text-xs text-slate-600">
                No saved marks found for <?php echo htmlspecialchars($studentName); ?> in
                <?php echo htmlspecialchars($term . ' ' . $session); ?> yet.
                Open the score sheet, enter the scores, then come back here to print the card.
            </div>
        </div>
    </div>
<?php elseif ($pendingCount > 0): ?>
    <div class="card mb-4">
        <div style="display:flex;gap:12px;align-items:flex-start;">
            <i class="fas fa-eye text-amber-600" style="font-size:18px;margin-top:2px;"></i>
            <div class="text-xs text-slate-600">
                <strong><?php echo (int) $pendingCount; ?> subject<?php echo $pendingCount === 1 ? '' : 's'; ?></strong>
                below not published yet. The figures are included here so you can review them, but
                parents and students will NOT see them until the scores are published on the score sheet.
                <a href="?scope=approved" class="font-semibold text-brand-blue">Print only the published card</a>.
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card p-0 overflow-hidden w-full min-w-0">
    <!-- Letterhead -->
    <div class="p-5 border-b border-[#E6E8EC] flex flex-col sm:flex-row items-center sm:items-start gap-4 text-center sm:text-left">
        <div class="w-20 h-20 rounded-lg overflow-hidden border border-[#E6E8EC] bg-slate-50 flex items-center justify-center shrink-0">
            <?php if ($photoUrl !== ''): ?>
                <img src="<?php echo htmlspecialchars($photoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
            <?php else: ?>
                <span class="font-serif text-2xl font-bold text-brand-blue"><?php echo htmlspecialchars(portal_name_initials($studentName, 'ST')); ?></span>
            <?php endif; ?>
        </div>
        <div class="flex-1 min-w-0">
            <h2 class="m-0 text-xl font-bold" style="color:var(--brand-blue); font-family:'Marcellus',serif;"><?php echo htmlspecialchars($schoolName); ?></h2>
            <?php if ($schoolMotto !== ''): ?>
                <p class="m-0 mt-0.5 text-[11px] text-[#9aa3b0] italic"><?php echo htmlspecialchars($schoolMotto); ?></p>
            <?php endif; ?>
            <p class="m-0 mt-2 text-sm font-semibold text-slate-800"><?php echo htmlspecialchars($studentName); ?></p>
            <p class="m-0 text-xs text-slate-500">
                <?php echo htmlspecialchars($className); ?>
                &middot; Admission No: <span class="font-mono font-semibold text-slate-700"><?php echo htmlspecialchars($admissionNo); ?></span>
            </p>
            <p class="m-0 text-xs text-slate-500"><?php echo htmlspecialchars($term . ' · ' . $session); ?></p>
        </div>
        <div class="grid grid-cols-3 gap-3 text-center shrink-0">
            <div>
                <div class="text-lg font-bold" style="color:var(--brand-blue);"><?php echo $fmt($average); ?>%</div>
                <div class="text-[10px] uppercase tracking-wide text-[#9aa3b0]">Average</div>
            </div>
            <div>
                <div class="text-lg font-bold" style="color:var(--brand-blue);"><?php echo $position !== null ? (int) $position : '—'; ?></div>
                <div class="text-[10px] uppercase tracking-wide text-[#9aa3b0]">Position<?php echo $classSize ? ' / ' . (int) $classSize : ''; ?></div>
            </div>
            <div>
                <div class="text-lg font-bold" style="color:var(--brand-blue);"><?php echo $subjectCount; ?></div>
                <div class="text-[10px] uppercase tracking-wide text-[#9aa3b0]">Subjects</div>
            </div>
        </div>
    </div>

    <!-- Scores -->
    <div class="overflow-x-auto">
        <table>
            <thead>
                <tr>
                    <th>Subject</th>
                    <th style="text-align:center;">Test</th>
                    <th style="text-align:center;">Exam</th>
                    <th style="text-align:center;">Total (<?php echo $fmt($subjectMax, 0); ?>)</th>
                    <th style="text-align:center;">Grade</th>
                    <th>Remark</th>
                    <th style="text-align:center;">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($subjectCount === 0): ?>
                    <tr><td colspan="7" class="text-center text-slate-400" style="padding:32px;">No saved marks for this term.</td></tr>
                <?php else: ?>
                    <?php foreach ($results as $r): ?>
                        <?php
                        $testSum = AssessmentScheme::sumTests($r);
                        $examSum = AssessmentScheme::sumExams($r);
                        $termTot = (float) ($r->total_score ?? ($testSum + $examSum));
                        $g = AssessmentScheme::gradeFor($termTot);
                        $isPublished = ((string) ($r->status ?? '') === 'Approved');
                        ?>
                        <tr>
                            <td class="font-semibold text-slate-800"><?php echo htmlspecialchars((string) $r->subject_name); ?></td>
                            <td class="text-center font-mono"><?php echo $fmt($testSum); ?></td>
                            <td class="text-center font-mono"><?php echo $fmt($examSum); ?></td>
                            <td class="text-center font-mono font-bold" style="color:var(--brand-blue);"><?php echo $fmt($termTot); ?></td>
                            <td class="text-center"><span class="pill <?php echo $termTot >= 40 ? 'pill-success' : 'pill-danger'; ?>"><?php echo htmlspecialchars((string) ($g['grade'] ?? '—')); ?></span></td>
                            <td class="text-slate-600"><?php echo htmlspecialchars((string) ($g['remark'] ?? '')); ?></td>
                            <td style="text-align:center;">
                                <?php if ($isPublished): ?>
                                    <span class="pill pill-success">Published</span>
                                <?php else: ?>
                                    <span class="pill pill-warning">Not published</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Totals + remarks -->
    <div class="p-5 grid gap-4" style="grid-template-columns:repeat(1,minmax(0,1fr));">
        <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-xs text-slate-600">
            <span>Total obtainable: <strong class="text-slate-800"><?php echo $fmt($obtainable); ?></strong></span>
            <span>Total obtained: <strong class="text-slate-800"><?php echo $fmt($totalObtained); ?></strong></span>
            <span>Average: <strong class="text-slate-800"><?php echo $fmt($average); ?>%</strong></span>
            <span>Attendance: <strong class="text-slate-800"><?php echo (int) $daysPresent; ?>/<?php echo (int) $daysSchool; ?><?php echo $daysSchool > 0 ? ' (' . $fmt($attPercent, 0) . '%)' : ''; ?></strong></span>
        </div>

        <div class="grid gap-4" style="grid-template-columns:repeat(1,minmax(0,1fr));">
            <div>
                <p class="m-0 mb-1 text-[11px] font-semibold uppercase tracking-wide text-[#9aa3b0]">Class Teacher's Remark</p>
                <p class="m-0 text-xs text-slate-700" style="min-height:34px;"><?php echo $teacherComment !== '' ? nl2br(htmlspecialchars($teacherComment)) : '<span class="text-slate-400">—</span>'; ?></p>
                <p class="m-0 mt-2 text-[11px] text-slate-400"><?php echo htmlspecialchars($classTeacherName !== '' ? $classTeacherName : 'Class Teacher'); ?></p>
            </div>
            <div>
                <p class="m-0 mb-1 text-[11px] font-semibold uppercase tracking-wide text-[#9aa3b0]">Principal's Remark</p>
                <p class="m-0 text-xs text-slate-700" style="min-height:34px;"><?php echo $principalComment !== '' ? nl2br(htmlspecialchars($principalComment)) : '<span class="text-slate-400">—</span>'; ?></p>
                <div class="mt-2"><?php echo signatory_signature_html('principal', 'h-10'); ?></div>
            </div>
        </div>
    </div>
</div>

<style>
@media print {
    .print\:hidden, .sidebar, .app-header, header, nav, .portal-topbar { display: none !important; }
    .portal-content { padding: 0 !important; }
    .card { border: 1px solid #d6d9df !important; box-shadow: none !important; }
}
</style>

<?php render_footer(); ?>
