<?php
/**
 * Manage → Results → single learner report card.
 *
 * Canonical path: /manage/results/view-report/{class uuid}/{student id}
 * Optional query: ?term=...&session=...
 *
 * This is the ADMIN twin of parent/academics/report_card.php and deliberately
 * uses the SAME data model so the office and the parent never see two different
 * cards for the same learner:
 *
 *  - ONE "Test" column (all configured tests summed) and ONE "Exam" column,
 *    not a column per ca1..ca10.
 *  - Average = the MEAN of the subject totals (Nigerian standard):
 *    AssessmentScheme::average(). The old page printed
 *    `student_reports.average_score`, which is 0.00 until an admin opens
 *    Domains and is never recomputed when marks change.
 *  - Average and position are DERIVED from the approved marks on the fly, so
 *    the card is correct even when `student_reports` is empty or stale.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../../core/Assessment.php';
require_once __DIR__ . '/../../includes/signatories.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Canonical path: /manage/results/view-report/{class uuid}/{student id}
adminRouteCanonicalize('view-report.php', ['uuid'], ['student_id'], ['term', 'session']);
$classUuid = adminRouteIdentifier('view-report.php', ['uuid'], $tail);
$studentSeg = '';
if (isset($_GET['student_id']) && $_GET['student_id'] !== '') {
    $studentSeg = (string) $_GET['student_id'];
} elseif (isset($tail[0]) && $tail[0] !== '') {
    $studentSeg = (string) $tail[0];
}
if ($studentSeg === '' || $classUuid === '') {
    redirect('/manage/results', 'Missing student or class identifier.', 'error');
}

$db->query("SELECT * FROM classes WHERE uuid = :uuid LIMIT 1");
$db->bind(':uuid', $classUuid);
$class = $db->single();
if (!$class) { redirect('/manage/results', 'Class record not found.', 'error'); }
$classId = (int) $class->id;
$className = trim(($class->class_name ?? '') . ' ' . ($class->arm ?? ''));

/* The student segment may be the numeric id (what the links emit), the
   learner's uuid, or an admission number — resolve the same way every other
   portal page does instead of blindly casting to int. */
$sid = resolveStudentId($db, $studentSeg);
if ($sid <= 0) {
    redirect('/manage/results', 'Student record not found.', 'error');
}

$term    = trim($_GET['term'] ?? '') ?: activeTerm();
$session = trim($_GET['session'] ?? '') ?: activeSession();

/* Columns come from the CLASS structure (Assessment Structure), never the
   legacy `ca_count` column. */
$scheme    = AssessmentScheme::forClass($class, $db);
$testCount = (int) $scheme['test_count'];
$examCount = (int) $scheme['exam_count'];
$subjectMax = AssessmentScheme::subjectMax($scheme);

// 1. Student + placement
$db->query("SELECT s.*, sa.current_class, sa.arm AS student_arm, sa.class_id AS academic_class_id
            FROM students s
            LEFT JOIN student_academic sa ON sa.student_id = s.id
            WHERE s.id = :sid LIMIT 1");
$db->bind(':sid', $sid);
$student = $db->single();
if (!$student) { redirect('/manage/results', 'Student record not found.', 'error'); }

$studentName = trim(($student->first_name ?? '') . ' ' . ($student->last_name ?? ''));
$admissionNo = (string) ($student->admission_no ?? ($student->student_id ?? ''));
$studentId   = (string) ($student->student_id ?? $admissionNo);

$placement   = trim(($student->current_class ?? '') . ' ' . ($student->student_arm ?? ''));
$placedInClass = (
    (int) ($student->academic_class_id ?? 0) === $classId
    || ($placement !== '' && strcasecmp($placement, $className) === 0)
);

/*
 * MARK SCOPE — this is the ADMIN review screen, so it must agree with the
 * scoresheet, not with the parent card.
 *
 * `results.status` only becomes 'Approved' after the Publish action; marks a
 * teacher saves from the scoresheet land as 'Submitted'. Filtering on
 * 'Approved' alone therefore printed an empty "No approved marks recorded"
 * card for a learner whose marks are visibly on the scoresheet. The admin view
 * counts every mark that is not a draft, exactly like manage/results/class-reports.php
 * and view-class.php. Learner/parent pages keep requiring 'Approved'.
 */
$markScopeCols = ['r.*', 'sub.subject_name', 'sub.subject_code'];
$approvedOnly  = isset($_GET['scope']) && $_GET['scope'] === 'approved';
$statusFilter  = $approvedOnly ? "AND r.status = 'Approved'" : "AND r.status <> 'Draft'";

$db->query("SELECT " . implode(', ', $markScopeCols) . "
            FROM results r
            JOIN subjects sub ON r.subject_id = sub.id
            WHERE r.student_id = :sid AND r.term = :term AND r.session = :session
              $statusFilter
            ORDER BY sub.subject_name ASC, r.id ASC");
$db->bind(':sid', $sid);
$db->bind(':term', $term);
$db->bind(':session', $session);
$rows = $db->resultSet() ?: [];

/*
 * ONE LINE PER SUBJECT — always.
 *
 * `results` is supposed to hold one row per (student, subject, term, session)
 * (`uniq_result`), but an install where that unique key was never applied can
 * accumulate duplicates. The query above then returned the same subject twice,
 * so the printed card listed it twice while the average only counted it once —
 * e.g. "19 subjects" against 17 real subjects, 1,602 instead of 1,421, and a
 * position computed on the smaller sum.
 *
 * Collapse per subject id, keeping the most complete row (highest total; ties
 * go to the newest id). Log the count so a duplicated install is visible.
 */
$results = [];
$duplicatesCollapsed = 0;
foreach ($rows as $row) {
    $key = (int) ($row->subject_id ?? 0);
    if ($key <= 0) { continue; }
    if (!isset($results[$key])) {
        $results[$key] = $row;
        continue;
    }
    $duplicatesCollapsed++;
    $prev = $results[$key];
    $prevTotal = (float) ($prev->total_score ?? 0);
    $newTotal  = (float) ($row->total_score ?? 0);
    if ($newTotal > $prevTotal
        || ($newTotal === $prevTotal && (int) ($row->id ?? 0) > (int) ($prev->id ?? 0))) {
        $results[$key] = $row;
    }
}
$results = array_values($results);
if ($duplicatesCollapsed > 0) {
    error_log('[view-report] collapsed ' . $duplicatesCollapsed . ' duplicate result row(s) for student ' . $sid . ' (' . $className . ', ' . $term . ' ' . $session . '). Check the uniq_result key on `results`.');
}
$subjectCount = count($results);

/* How many of those are still awaiting approval (shown as a notice). */
$submittedCount = 0;
$approvedCount  = 0;
foreach ($results as $r) {
    if ((string) ($r->status ?? '') === 'Approved') { $approvedCount++; }
    else { $submittedCount++; }
}

// 3. Aggregate — Nigerian standard: mean of subject totals, not the stored row.
$totalObtained = 0.0;
foreach ($results as $r) { $totalObtained += (float) ($r->total_score ?? 0); }
$average    = AssessmentScheme::average($results, $subjectMax);
$obtainable = AssessmentScheme::obtainable($subjectCount, $subjectMax);

// 4. Traits / comments / attendance (teacher-entered, optional)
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
    // Fall back to the register so the tile is never blank for a learner who
    // was actually marked present all term.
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
    } catch (Throwable $e) { /* attendance is optional */ }
}

// 5. Position — derived live from approved totals for the whole class, so it is
// correct before Domains is ever opened. Same rule as the parent card.
//
// Deduplicated in SQL as well: a duplicated install (no working uniq_result
// key) would otherwise weight a learner's repeated subject twice in the class
// ranking while the card counted it once.
$position  = null;
$classSize = 0;
try {
    $q = $db->pdo()->prepare(
        "SELECT student_id, AVG(total_score) AS mean
         FROM (
             SELECT r.student_id, r.subject_id, MAX(r.total_score) AS total_score
             FROM results r
             WHERE r.class_id = ? AND r.term = ? AND r.session = ?
               AND r.status " . ($approvedOnly ? "= 'Approved'" : "<> 'Draft'") . "
             GROUP BY r.student_id, r.subject_id
         ) dedup
         GROUP BY student_id
         ORDER BY mean DESC"
    );
    $q->execute([$classId, $term, $session]);
    $ranked    = $q->fetchAll(PDO::FETCH_OBJ);
    $classSize = count($ranked);
    $rank = 1;
    foreach ($ranked as $row) {
        if ((int) $row->student_id === $sid) { $position = $rank; break; }
        $rank++;
    }
} catch (Throwable $e) { $position = null; $classSize = 0; }

// 6. Previous-term average for the small "change" hint
$prevTerm = ($term === 'Second Term') ? 'First Term' : (($term === 'Third Term') ? 'Second Term' : '');
$prevAvg  = null;
if ($prevTerm !== '') {
    try {
        $q = $db->pdo()->prepare(
            "SELECT AVG(total_score) AS mean FROM (
                 SELECT subject_id, MAX(total_score) AS total_score
                 FROM results
                 WHERE student_id = ? AND session = ? AND term = ? AND status " . ($approvedOnly ? "= 'Approved'" : "<> 'Draft'") . "
                 GROUP BY subject_id
             ) dedup"
        );
        $q->execute([$sid, $session, $prevTerm]);
        $v = $q->fetchColumn();
        if ($v !== null && $v !== false) { $prevAvg = round((float) $v, 1); }
    } catch (Throwable $e) { $prevAvg = null; }
}

// 7. Fee compliance — checkFeeStatus() returns the OUTSTANDING BALANCE.
$feeBalance = checkFeeStatus($sid, $report->structure_id ?? null);
$feeBlocked = ($feeBalance !== null && $feeBalance > 0);

// Signatories, term history and the verification stamp must exist BEFORE the
// POST handler and the markup below, both of which read them.
$principalSig     = signatory('principal');
$vicePrincipalSig = signatory('vice_principal');
$classTeacherName = trim((string) ($class->class_teacher_id ?? ''));
if ($classTeacherName !== '') {
    $db->query("SELECT TRIM(CONCAT_WS(' ', first_name, last_name)) AS n FROM staff WHERE id = :id LIMIT 1");
    $db->bind(':id', (int) $classTeacherName);
    $row = $db->single();
    $classTeacherName = trim((string) ($row->n ?? ''));
}

$schoolName  = getSetting('school_name', defined('SITE_NAME') ? SITE_NAME : 'OGWNPS');
$schoolMotto = getSetting('school_motto', '');

$termOrder     = ['First Term', 'Second Term', 'Third Term'];
$priorTerms    = array_slice($termOrder, 0, max(0, (int) array_search($term, $termOrder, true)));
$prevTermLabel = $priorTerms ? (string) end($priorTerms) : '';

// Previous-term totals per subject (for the cumulative column).
$history = [];
if ($priorTerms) {
    try {
        $ph = implode(',', array_fill(0, count($priorTerms), '?'));
        $q = $db->pdo()->prepare(
            "SELECT subject_id, term, MAX(total_score) AS total_score FROM results
             WHERE student_id = ? AND session = ? AND status " . ($approvedOnly ? "= 'Approved'" : "<> 'Draft'") . " AND term IN ($ph)
             GROUP BY subject_id, term"
        );
        $q->execute(array_merge([$sid, $session], $priorTerms));
        foreach ($q->fetchAll(PDO::FETCH_OBJ) as $row) {
            $history[(int) $row->subject_id][(string) $row->term] = (float) $row->total_score;
        }
    } catch (Throwable $e) { $history = []; }
}
$priorTotal = static function (int $subjectId) use ($history, $priorTerms): float {
    $sum = 0.0;
    foreach ($priorTerms as $t) { $sum += (float) ($history[$subjectId][$t] ?? 0); }
    return $sum;
};
$cumulative = static function (int $subjectId, float $termTotal) use ($priorTotal, $priorTerms): float {
    $parts = count($priorTerms) + 1;
    return $parts > 0 ? ($termTotal + $priorTotal($subjectId)) / $parts : $termTotal;
};

$verifyHash = !empty($report->report_hash)
    ? (string) $report->report_hash
    : strtoupper(substr(hash('sha256', $sid . '|' . $term . '|' . $session), 0, 16));

$fmtNum = static fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') ?: '0';

/*
 * Inline remark editor on the card itself.
 *
 * Comments live in `student_reports`, the same row the parent card reads, so a
 * remark typed here appears on the family's card immediately. The row may not
 * exist yet (nothing computed and no traits saved), so upsert explicitly and
 * only write columns the live schema actually has.
 */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['save_remark'])) {
    security_csrf_guard();
    $backUrl = adminManageUrl('results/view-report', $classUuid, ['student_id' => $sid, 'term' => $term, 'session' => $session]) . '&remark=saved';
    $newTeacher   = sec_str($_POST['teacher_comment'] ?? '', 2000);
    $newPrincipal = sec_str($_POST['principal_comment'] ?? '', 2000);

    try {
        $haveCols = dbTableColumns('student_reports');
        $db->query("SELECT id FROM student_reports
                    WHERE student_id = :sid AND class_id = :cid AND term = :term AND session = :sess
                    ORDER BY id DESC LIMIT 1");
        $db->bind(':sid', $sid);
        $db->bind(':cid', $classId);
        $db->bind(':term', $term);
        $db->bind(':sess', $session);
        $existing = $db->single();

        if ($existing) {
            $db->query("UPDATE student_reports SET teacher_comment = :tc, principal_comment = :pc WHERE id = :id");
            $db->bind(':tc', $newTeacher);
            $db->bind(':pc', $newPrincipal);
            $db->bind(':id', $existing->id);
        } else {
            $cols = ['student_id', 'class_id', 'term', 'session'];
            $vals = [':sid', ':cid', ':term', ':sess'];
            foreach (['teacher_comment' => ':tc', 'principal_comment' => ':pc'] as $col => $ph) {
                if (in_array($col, $haveCols, true)) { $cols[] = $col; $vals[] = $ph; }
            }
            if (in_array('uuid', $haveCols, true)) {
                array_unshift($cols, 'uuid');
                array_unshift($vals, ':uuid');
                $db->bind(':uuid', bin2hex(random_bytes(18)));
            }
            $db->query("INSERT INTO student_reports (" . implode(', ', $cols) . ")
                        VALUES (" . implode(', ', $vals) . ")");
            $db->bind(':sid', $sid);
            $db->bind(':cid', $classId);
            $db->bind(':term', $term);
            $db->bind(':sess', $session);
            $db->bind(':tc', $newTeacher);
            $db->bind(':pc', $newPrincipal);
        }
        $db->execute();
        logActivity('admin', $_SESSION['admin_id'] ?? 0, "Updated remarks for {$studentName} in {$className}.");
        setFlashAndReload('Remark saved.', 'success', $backUrl);
    } catch (Throwable $e) {
        error_log('[view-report] remark save failed: ' . $e->getMessage());
        setFlashAndReload('Could not save the remark. Please try again.', 'error', $backUrl);
    }
}

// Traits, same labels as the parent card.
$affectiveTraits = [
    'punctuality'       => 'Punctuality',
    'attendance_rating' => 'Attendance',
    'behaviour'         => 'Behaviour',
    'leadership'        => 'Leadership',
    'neatness'          => 'Neatness',
    'discipline'        => 'Discipline',
    'social_behaviour'  => 'Relationship with others',
];
$psychomotorTraits = [
    'participation' => 'Participation in class',
    'sports'        => 'Sports & games',
    'handwriting'   => 'Handwriting',
    'creativity'    => 'Creativity & initiative',
];
$traitWord = static function (int $v): string {
    if ($v >= 5) { return 'Excellent'; }
    if ($v === 4) { return 'Very Good'; }
    if ($v === 3) { return 'Good'; }
    if ($v === 2) { return 'Fair'; }
    if ($v === 1) { return 'Poor'; }
    return '—';
};
$hasTraits = false;
foreach (array_merge(array_keys($affectiveTraits), array_keys($psychomotorTraits)) as $k) {
    if ((int) ($report->$k ?? 0) > 0) { $hasTraits = true; break; }
}

// Comment shown on the card: the teacher's own remark, else a plain default.
$remarkText = $teacherComment !== ''
    ? $teacherComment
    : ($average >= 50 ? 'Satisfactory progress this term.' : 'Extra attention is required.');

render_header($studentName . ' — Report Card');

/*
 * PRINT ROUTES TO THE REAL CARD.
 *
 * This screen is the ADMIN REVIEW dashboard (average, standing, per-subject
 * analysis, charts). It has no print stylesheet of its own, so `window.print()`
 * printed the dashboard chrome instead of the report card — the reported bug.
 * Both print actions now open the ONE canonical card
 * (parent/academics/report_card.php, rendered in admin mode) with `?auto=1`,
 * which triggers the browser's print dialog once the sheet has rendered.
 */
$__printUrl = adminManageUrl('results/print-cards', $classUuid, [
    'student'  => $sid,
    'term'     => $term,
    'session'  => $session,
    'auto'     => 1,
]);
?>
<script>
function hwebPrintCard(ev) {
    if (ev) { ev.preventDefault(); }
    window.open(<?php echo json_encode($__printUrl); ?>, '_blank', 'noopener');
    return false;
}
</script>
<?php
?>

<!-- Page header -->
<div class="mb-6 flex flex-wrap items-center justify-between gap-3 no-print">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                <?php echo htmlspecialchars($studentName); ?> — Report Card
            </h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">
                <?php echo htmlspecialchars($className); ?> &middot;
                <strong class="text-brand-blue"><?php echo htmlspecialchars($term); ?></strong> &middot;
                <?php echo htmlspecialchars($session); ?>
            </p>
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <a href="<?php echo adminManageUrl('results/view-class', $classUuid, ['term' => $term, 'session' => $session]); ?>"
           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline">
            <i class="fas fa-arrow-left text-xs"></i> Back to Scoresheet
        </a>
        <a href="<?php echo adminManageUrl('results/domains', $classUuid, ['student_id' => $sid]); ?>"
           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline">
            <i class="fas fa-award text-slate-400"></i> Traits &amp; Remarks
        </a>
        <a href="<?php echo adminManageUrl('results/print-cards', $classUuid, ['term' => $term, 'session' => $session]); ?>" target="_blank" rel="noopener"
           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline">
            <i class="fas fa-layer-group text-slate-400"></i> Whole Class
        </a>
        <button type="button" onclick="return hwebPrintCard(event)"
                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-white text-xs font-bold border-0 cursor-pointer shadow-sm" style="background:var(--brand-blue);">
            <i class="fas fa-print text-[#FDC801]"></i> Print
        </button>
    </div>
</div>

<?php if ($feeBlocked): ?>
    <div class="mb-6 px-4 py-3 rounded-xl border border-amber-200 bg-amber-50 text-[13px] text-amber-800 no-print">
        <i class="fas fa-triangle-exclamation mr-1.5"></i>
        This learner has an outstanding balance of
        <strong>₦<?php echo number_format((float) $feeBalance, 2); ?></strong>.
        The card can still be reviewed here, but the parent portal will keep it restricted until it is settled.
        <a href="/manage/finance/collect?query=<?php echo urlencode($studentId); ?>" class="font-semibold underline ml-1">Collect payment</a>
    </div>
<?php endif; ?>

<?php if (($_GET['remark'] ?? '') === 'saved'): ?>
    <div class="mb-6 px-4 py-3 rounded-xl border border-emerald-200 bg-emerald-50 text-[13px] text-emerald-800 no-print">
        <i class="fas fa-circle-check mr-1.5"></i> Remark saved.
    </div>
<?php endif; ?>

<?php if (!$placedInClass): ?>
    <div class="mb-6 px-4 py-3 rounded-xl border border-amber-200 bg-amber-50 text-[13px] text-amber-800 no-print">
        <i class="fas fa-triangle-exclamation mr-1.5"></i>
        This learner is placed in
        <strong><?php echo htmlspecialchars($placement !== '' ? $placement : 'no class'); ?></strong>,
        not in <strong><?php echo htmlspecialchars($className); ?></strong>.
        Marks shown below are this learner's real record for
        <?php echo htmlspecialchars($term); ?>,
        <?php echo htmlspecialchars($session); ?> — if they belong in another class,
        update their placement in
        <a href="/manage/students/edit/<?php echo rawurlencode((string) ($student->uuid ?? $sid)); ?>" class="font-semibold underline">Student Details</a>.
    </div>
<?php endif; ?>

<?php if ($submittedCount > 0): ?>
    <div class="mb-6 px-4 py-3 rounded-xl border border-sky-200 bg-sky-50 text-[13px] text-sky-800 no-print">
        <i class="fas fa-circle-info mr-1.5"></i>
        <strong><?php echo $submittedCount; ?></strong> of <?php echo $subjectCount; ?> subject<?php echo $subjectCount === 1 ? '' : 's'; ?>
        still awaiting approval. They are included here; families see them once the scoresheet is
        <a href="<?php echo adminManageUrl('results/view-class', $classUuid, ['term' => $term, 'session' => $session]); ?>" class="font-semibold underline">published</a>.
    </div>
<?php endif; ?>

<!-- Same layout as the student portal's results page: summary column + sheet.
     The portal shell wraps page content in a flex COLUMN, so grid children must
     be forced to full width — otherwise each card shrinks to its content and
     the lg:grid-cols-4 never gets room to become 4 columns. -->
<div class="w-full min-w-0 grid grid-cols-1 lg:grid-cols-4 gap-6 items-start">

    <!-- Summary column -->
    <div class="lg:col-span-1 space-y-6 w-full min-w-0">
        <div class="card m-0 text-center">
            <p class="m-0 mb-2 text-[11px] font-semibold uppercase tracking-wider text-[#9aa3b0]">Term Average</p>
            <h3 class="m-0 font-serif text-3xl" style="color:var(--brand-blue);">
                <?php echo $average; ?><span class="text-base">%</span>
            </h3>
            <p class="m-0 mt-1 text-xs text-[#9aa3b0]">
                Mean of <?php echo $subjectCount; ?> subject total<?php echo $subjectCount === 1 ? '' : 's'; ?>
                &middot; <?php echo number_format($totalObtained, 1); ?> / <?php echo number_format($obtainable, 0); ?>
            </p>
        </div>

        <div class="card m-0">
            <h3 class="m-0 mb-3">Standing</h3>
            <div class="flex items-center justify-between text-[13px] mb-2">
                <span class="text-[#5a6678]">Position</span>
                <span class="font-semibold" style="color:#006808;">
                    <?php echo $position !== null ? $position : '—'; ?><?php if ($classSize): ?> / <?php echo $classSize; ?><?php endif; ?>
                </span>
            </div>
            <div class="flex items-center gap-2.5 text-[13px]">
                <span class="w-2 h-2 rounded-full shrink-0" style="background:<?php echo $average >= 40 ? '#006808' : '#dc2626'; ?>;"></span>
                <span class="text-[#5a6678]">
                    <?php echo $average >= 40 ? 'On the promotion track' : 'Academic support recommended'; ?>
                </span>
            </div>
            <div class="flex items-center justify-between text-[13px] mt-3 pt-3 border-t border-[#E6E8EC]">
                <span class="text-[#5a6678]">Attendance</span>
                <span class="font-semibold" style="color:var(--brand-blue);"><?php echo number_format($attPercent, 1); ?>%</span>
            </div>
            <div class="text-[11px] text-[#9aa3b0] text-right mt-0.5"><?php echo $daysPresent; ?> of <?php echo $daysSchool; ?> days</div>
            <button onclick="return hwebPrintCard(event)" class="w-full mt-4 inline-flex items-center justify-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all cursor-pointer">
                <i class="fas fa-print text-xs"></i> Print Report Card
            </button>
        </div>

        <div class="card m-0">
            <h3 class="m-0 mb-3">Student</h3>
            <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-xl overflow-hidden shrink-0 bg-slate-50 border border-[#E6E8EC] flex items-center justify-center" style="color:var(--brand-blue);">
                    <?php if (!empty($student->passport)): ?>
                        <img src="<?php echo htmlspecialchars(passport_url($student->passport), ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
                    <?php else: ?>
                        <span class="font-serif text-sm font-bold"><?php echo htmlspecialchars(portal_name_initials($studentName, 'ST')); ?></span>
                    <?php endif; ?>
                </div>
                <div class="min-w-0">
                    <div class="text-[13px] font-semibold text-slate-800 truncate"><?php echo htmlspecialchars($studentName); ?></div>
                    <div class="text-[11px] text-slate-400"><?php echo htmlspecialchars($studentId); ?></div>
                </div>
            </div>
            <div class="mt-3 pt-3 border-t border-[#E6E8EC] text-[12px] text-[#5a6678] space-y-1">
                <div class="flex justify-between"><span>Class</span><span class="font-medium text-slate-700"><?php echo htmlspecialchars($className); ?></span></div>
                <?php if ($placement !== '' && strcasecmp($placement, $className) !== 0): ?>
                    <div class="flex justify-between"><span>Placed in</span><span class="font-medium text-amber-700"><?php echo htmlspecialchars($placement); ?></span></div>
                <?php endif; ?>
                <div class="flex justify-between"><span>Term</span><span class="font-medium text-slate-700"><?php echo htmlspecialchars($term); ?></span></div>
                <div class="flex justify-between"><span>Session</span><span class="font-medium text-slate-700"><?php echo htmlspecialchars($session); ?></span></div>
            </div>
        </div>
    </div>

    <!-- Score sheet -->
    <div class="lg:col-span-3 space-y-6 w-full min-w-0">
        <div class="card p-0 overflow-hidden m-0 w-full">
            <div class="px-5 py-4 border-b border-[#E6E8EC] bg-slate-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fas fa-table-list text-brand-blue text-xs"></i>
                    <h3 class="m-0 text-sm font-bold text-slate-900" style="font-family:'Marcellus',serif;">Score Sheet &mdash; <?php echo htmlspecialchars($term, ENT_QUOTES, 'UTF-8'); ?></h3>
                </div>
                <span class="text-[11px] text-slate-400"><?php echo $subjectCount; ?> subject<?php echo $subjectCount === 1 ? '' : 's'; ?></span>
            </div>

            <div class="overflow-x-auto w-full">
                <table class="w-full min-w-[640px] text-left border-collapse">
                    <thead>
                        <tr class="bg-white border-b border-[#E6E8EC]">
                            <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Subject</th>
                            <th class="px-3 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-center">Test</th>
                            <th class="px-3 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-center">Exam</th>
                            <th class="px-3 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-center">Total</th>
                            <?php if ($priorTerms): ?>
                                <th class="px-3 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-center"><?php echo htmlspecialchars($prevTermLabel); ?></th>
                                <th class="px-3 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-center">Cumulative</th>
                            <?php endif; ?>
                            <th class="px-3 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-center">Grade</th>
                            <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Remark</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($results)): ?>
                            <tr>
                                <td colspan="<?php echo $priorTerms ? 8 : 6; ?>" class="px-5 py-10 text-center text-[13px] text-[#9aa3b0]">
                                    <?php if (!$placedInClass): ?>
                                        No marks found for this learner in <?php echo htmlspecialchars($className); ?> &mdash;
                                        <?php echo htmlspecialchars($term); ?>, <?php echo htmlspecialchars($session); ?>.
                                        They are placed in <?php echo htmlspecialchars($placement !== '' ? $placement : 'no class'); ?>.
                                    <?php else: ?>
                                        No marks recorded for <?php echo htmlspecialchars($term); ?>
                                        (<?php echo htmlspecialchars($session); ?>) yet.
                                        <a href="<?php echo adminManageUrl('results/view-class', $classUuid, ['term' => $term, 'session' => $session]); ?>"
                                           class="font-semibold underline" style="color:var(--brand-blue);">Open the scoresheet &rarr;</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $cumTotal = 0.0; foreach ($results as $r):
                                $subjId  = (int) $r->subject_id;
                                $testSum = AssessmentScheme::sumTests($r);
                                $examSum = AssessmentScheme::sumExams($r);
                                $termTot = (float) ($r->total_score ?? 0);
                                $prior   = $priorTotal($subjId);
                                $cumu    = $cumulative($subjId, $termTot);
                                $cumTotal += $cumu;
                                // Grade from the MARK, not the stored column: an
                                // edited score keeps its old grade until re-saved.
                                $gi = AssessmentScheme::gradeFor($termTot);
                                $gColor = str_starts_with($gi['grade'], 'A') ? '#006808'
                                    : (str_starts_with($gi['grade'], 'B') ? '#0369a1'
                                    : (str_starts_with($gi['grade'], 'C') ? '#b45309'
                                    : ($gi['grade'] === 'F' ? '#dc2626' : '#5a6678')));
                            ?>
                            <tr class="hover:bg-slate-50/60 transition-colors">
                                <td class="px-5 py-3.5">
                                    <span class="text-[13px] font-semibold text-slate-800 block"><?php echo htmlspecialchars($r->subject_name, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php if (!empty($r->subject_code)): ?>
                                        <span class="text-[11px] text-slate-400"><?php echo htmlspecialchars($r->subject_code, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-3.5 text-center text-[12.5px] text-slate-600"><?php echo $fmtNum($testSum); ?></td>
                                <td class="px-3 py-3.5 text-center text-[12.5px] font-semibold text-slate-800"><?php echo $fmtNum($examSum); ?></td>
                                <td class="px-3 py-3.5 text-center text-[13px] font-bold" style="color:var(--brand-blue);"><?php echo number_format($termTot, 1); ?></td>
                                <?php if ($priorTerms): ?>
                                    <td class="px-3 py-3.5 text-center text-[12.5px] text-slate-500"><?php echo number_format($prior, 1); ?></td>
                                    <td class="px-3 py-3.5 text-center text-[12.5px] font-semibold" style="color:#006808;"><?php echo number_format($cumu, 1); ?></td>
                                <?php endif; ?>
                                <td class="px-3 py-3.5 text-center">
                                    <span class="inline-flex items-center justify-center min-w-[26px] px-2 py-0.5 rounded-md text-[11px] font-bold border"
                                          style="color:<?php echo $gColor; ?>; border-color:<?php echo $gColor; ?>33; background:<?php echo $gColor; ?>14;">
                                        <?php echo htmlspecialchars($gi['grade'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-[12px] text-slate-500"><?php echo htmlspecialchars($gi['remarks'], ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <tr class="bg-slate-50">
                                <td class="px-5 py-3.5 text-[12px] font-bold text-slate-700"><?php echo $subjectCount; ?> subject<?php echo $subjectCount === 1 ? '' : 's'; ?></td>
                                <td class="px-3 py-3.5 text-center text-slate-400">—</td>
                                <td class="px-3 py-3.5 text-center text-slate-400">—</td>
                                <td class="px-3 py-3.5 text-center text-[13px] font-bold" style="color:var(--brand-blue);"><?php echo number_format($totalObtained, 1); ?></td>
                                <?php if ($priorTerms): ?>
                                    <td class="px-3 py-3.5 text-center text-slate-400">—</td>
                                    <td class="px-3 py-3.5 text-center text-[12.5px] font-bold" style="color:#006808;"><?php echo number_format($subjectCount ? $cumTotal / $subjectCount : 0, 1); ?></td>
                                <?php endif; ?>
                                <td colspan="2" class="px-5 py-3.5 text-[12px] font-bold text-slate-700">
                                    Average <?php echo number_format($average, 1); ?>%
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Remarks / comments: view AND edit, right on the card -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 w-full min-w-0" id="remarks">
            <div class="card m-0">
                <h3 class="m-0 mb-3">Class Teacher's Remark</h3>
                <p class="m-0 text-[13px] leading-relaxed text-[#5a6678] border-l-2 pl-3" style="border-color:var(--brand-blue);">
                    <?php echo htmlspecialchars($remarkText, ENT_QUOTES, 'UTF-8'); ?>
                </p>
                <?php if ($principalComment !== ''): ?>
                    <h3 class="m-0 mb-3 mt-5">Principal's Remark</h3>
                    <p class="m-0 text-[13px] leading-relaxed text-[#5a6678] border-l-2 pl-3" style="border-color:#FDC801;">
                        <?php echo htmlspecialchars($principalComment, ENT_QUOTES, 'UTF-8'); ?>
                    </p>
                <?php endif; ?>
            </div>

            <div class="card m-0">
                <h3 class="m-0 mb-3">Behaviour &amp; Skills</h3>
                <?php if (!$hasTraits): ?>
                    <p class="m-0 text-[13px] text-[#9aa3b0]">No traits recorded yet.</p>
                <?php else: ?>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2">
                        <?php foreach (array_merge($affectiveTraits, $psychomotorTraits) as $key => $label): ?>
                            <div class="flex items-center justify-between text-[12.5px]">
                                <span class="text-[#5a6678]"><?php echo htmlspecialchars($label); ?></span>
                                <span class="font-semibold" style="color:var(--brand-blue);"><?php echo htmlspecialchars($traitWord((int) ($report->$key ?? 0))); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Inline remark editor -->
        <div class="card m-0 no-print">
            <div class="flex items-center justify-between mb-3">
                <h3 class="m-0">Add / Edit Remark</h3>
                <a href="<?php echo adminManageUrl('results/domains', $classUuid, ['student_id' => $sid, 'term' => $term, 'session' => $session]); ?>"
                   class="text-xs font-semibold no-underline" style="color:var(--brand-blue);">
                    Full traits &amp; attendance &rarr;
                </a>
            </div>
            <form method="POST" action="" class="space-y-3">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="save_remark" value="1">
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Class Teacher's Remark</label>
                    <textarea name="teacher_comment" rows="3" placeholder="e.g. A dedicated and attentive student who participates well in class."
                              class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg p-2.5 text-[13px] text-slate-800 outline-none focus:border-brand-blue focus:bg-white resize-y"><?php echo htmlspecialchars($teacherComment, ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Principal's Remark</label>
                    <textarea name="principal_comment" rows="2" placeholder="e.g. Excellent terminal performance."
                              class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg p-2.5 text-[13px] text-slate-800 outline-none focus:border-brand-blue focus:bg-white resize-y"><?php echo htmlspecialchars($principalComment, ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="inline-flex items-center gap-2 px-5 py-2 text-white rounded-lg text-xs font-bold border-0 cursor-pointer" style="background:var(--brand-blue);">
                        <i class="fas fa-save text-[#FDC801]"></i> Save Remark
                    </button>
                </div>
            </form>
        </div>

        <!-- Verification -->
        <div class="card m-0">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Verification Code</div>
            <div class="text-[11px] font-mono text-slate-500 break-all bg-slate-50 rounded-lg px-3 py-2 border border-[#E6E8EC]"><?php echo htmlspecialchars($verifyHash); ?></div>
        </div>
    </div>
</div>

<!-- Signatures -->
<div class="card p-6 w-full grid grid-cols-1 sm:grid-cols-3 gap-6 text-center mt-6">
    <?php
    $signCells = [
        [$classTeacherName !== '' ? $classTeacherName : 'Class Teacher', 'Class Teacher', ''],
        [$vicePrincipalSig['name'] !== '' ? $vicePrincipalSig['name'] : 'Vice Principal', 'Vice Principal', $vicePrincipalSig['sig_url']],
        [$principalSig['name'] !== '' ? $principalSig['name'] : 'Principal', 'Principal', $principalSig['sig_url']],
    ];
    foreach ($signCells as $cell):
        [$name, $roleLabel, $sigUrl] = $cell;
    ?>
        <div>
            <div class="h-16 flex items-end justify-center mb-2">
                <?php if ($sigUrl !== ''): ?>
                    <img src="<?php echo htmlspecialchars($sigUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($roleLabel); ?> signature" class="h-14 object-contain">
                <?php else: ?>
                    <span class="block w-full border-b border-dashed border-slate-300"></span>
                <?php endif; ?>
            </div>
            <div class="text-[12px] font-semibold" style="color:var(--brand-blue);"><?php echo htmlspecialchars($name); ?></div>
            <div class="text-[11px] text-slate-400 mt-0.5"><?php echo htmlspecialchars($roleLabel); ?></div>
        </div>
    <?php endforeach; ?>
</div>

<?php render_footer(); ?>
