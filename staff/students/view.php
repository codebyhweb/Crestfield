<?php
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/Students.php';
require_once '../layout.php';

confirmStaffLogin();

// Accept both parameter spellings: in-portal links use ?id=, while the shared
// admin/staff helpers emit ?student_id=/uuid. Missing this silently bounced the
// visitor back to the dashboard.
$studentId = $_GET['id'] ?? $_GET['student_id'] ?? $_GET['uuid'] ?? null;
if (!$studentId) {
    header("Location: ../dashboard");
    exit();
}

$db = new Database();

// Resolve a uuid / admission number to the numeric primary key when needed.
if (!is_numeric($studentId)) {
    $db->query("SELECT id FROM students WHERE uuid = :v OR admission_no = :v2 OR student_id = :v3 LIMIT 1");
    $db->bind(':v', $studentId);
    $db->bind(':v2', $studentId);
    $db->bind(':v3', $studentId);
    $lookup = $db->single();
    if (!$lookup) {
        header("Location: ../dashboard");
        exit();
    }
    $studentId = $lookup->id;
}

// 1. Fetch Student Core Bio & Academic Identity
$db->query("SELECT s.*, sa.class_id, sa.arm, sa.current_class, sa.current_session, sa.boarding_type, c.class_name 
            FROM students s 
            LEFT JOIN student_academic sa ON s.id = sa.student_id
            LEFT JOIN classes c ON sa.class_id = c.id
            WHERE s.id = :id");
$db->bind(':id', $studentId);
$student = $db->single();

if (!$student) {
    header("Location: ../dashboard");
    exit();
}

// 2. Academic Intelligence Snapshot
$term = currentTermName();
$session = currentSessionName();

$db->query("SELECT r.*, sub.subject_name 
            FROM results r
            JOIN subjects sub ON r.subject_id = sub.id
            WHERE r.student_id = :sid AND r.term = :term AND r.session = :sess");
$db->bind(':sid', $studentId);
$db->bind(':term', $term);
$db->bind(':sess', $session);
$results = $db->resultSet();

$total_score = 0;
$subject_count = count($results);
$best_subject = null;
$weakest_subject = null;
$max_score = -1;
$min_score = 101;

foreach ($results as $r) {
    $total_score += $r->total_score;
    if ($r->total_score > $max_score) {
        $max_score = $r->total_score;
        $best_subject = $r->subject_name;
    }
    if ($r->total_score < $min_score) {
        $min_score = $r->total_score;
        $weakest_subject = $r->subject_name;
    }
}
$average = ($subject_count > 0) ? round($total_score / $subject_count, 1) : 0;

// 3. Attendance Radar
$db->query("SELECT COUNT(*) as total_days,
            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent
            FROM attendance WHERE student_id = :sid AND date >= DATE_SUB(NOW(), INTERVAL 90 DAY)");
$db->bind(':sid', $studentId);
$attendance = $db->single();
$att_pct = ($attendance && $attendance->total_days > 0) ? round(($attendance->present / $attendance->total_days) * 100) : 100;

// 4. Financial Status
$ledger = null;
try {
    $db->query("SELECT balance, total_due, amount_paid FROM student_fees_ledger WHERE student_id = :sid ORDER BY updated_at DESC LIMIT 1");
    $db->bind(':sid', $studentId);
    $ledger = $db->single();
} catch (Exception $e) {
    // optional table
}

$fullName = trim(($student->first_name ?? '') . ' ' . ($student->last_name ?? ($student->full_name ?? 'Student')));

/*
 * A CLASS TEACHER may correct the details of a learner in their own class.
 * `classes.class_teacher_id` decides this — the same authority attendance and
 * the score structure use — and the edit page re-checks it server-side.
 */
$canEditLearner = false;
try {
    /*
     * `class_id` from `student_academic` is not always trustworthy (older rows
     * were backfilled by name), so the helper falls back to resolving the
     * recorded class NAME when the stored id does not belong to this teacher.
     * Same rule the edit page enforces server-side.
     */
    $learnerClassId = (int) ($student->class_id ?? 0);
    $staffId        = (int) ($_SESSION['staff_id'] ?? 0);

    $canEditLearner = $learnerClassId > 0
        && staffIsClassTeacherOf($db, $staffId, $learnerClassId);

    if (!$canEditLearner && trim((string) ($student->current_class ?? '')) !== '') {
        $realClassId = resolveClassId($db, (string) $student->current_class);
        $canEditLearner = $realClassId > 0 && staffIsClassTeacherOf($db, $staffId, $realClassId);
    }
} catch (Throwable $e) {
    $canEditLearner = false;
}

render_header($fullName . " - Student Dossier");
?>

<!-- Header -->
<?php staff_page_header(
    'Student Dossier',
    $fullName . ' | ' . ($student->student_id ?? 'N/A'),
    '<a href="javascript:history.back()" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline"><i class="fas fa-arrow-left text-xs text-[#9aa3b0]"></i> Back</a>'
      . ($canEditLearner
            ? '<a href="/staff/students/edit/' . rawurlencode((string) ($student->uuid ?? '')) . '" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline"><i class="fas fa-pen-to-square text-xs text-[#9aa3b0]"></i> Edit Details</a>'
            : '')
      . ($canEditLearner
            ? '<a href="/staff/results/report-card/' . rawurlencode(studentUuid($db, (int) $student->id)) . '" target="_blank" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-emerald-700 hover:bg-gray-50 no-underline"><i class="fas fa-print text-xs"></i> Report Card</a>'
            : '')
      . '<button type="button" onclick="window.print()" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-brand-blue text-white text-xs font-semibold hover:opacity-90"><i class="fas fa-print text-xs"></i> Print Dossier</button>'
); ?>

<!-- Learner Identity Hero -->
<div class="card mb-6">
    <div class="flex flex-col sm:flex-row items-center sm:items-start gap-5">
        <div class="w-24 h-24 rounded-2xl overflow-hidden border-2 border-brand-gold/30 shrink-0 shadow-sm bg-slate-50 flex items-center justify-center">
            <?php if (!empty($student->passport)): ?>
                <img src="<?php echo htmlspecialchars(passport_url((string) $student->passport)); ?>" class="w-full h-full object-cover">
            <?php else: ?>
                <span class="font-serif text-3xl font-bold text-brand-blue">
                    <?php echo strtoupper(substr($student->first_name ?? $fullName, 0, 1) . substr($student->last_name ?? '', 0, 1)); ?>
                </span>
            <?php endif; ?>
        </div>

        <div class="flex-1 text-center sm:text-left min-w-0">
            <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2 mb-1.5">
                <h2 class="font-serif text-xl font-bold text-brand-blue"><?php echo htmlspecialchars($fullName); ?></h2>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-100">
                    <?php echo htmlspecialchars($student->status ?? 'Active'); ?>
                </span>
            </div>

            <p class="text-xs text-slate-500 mb-3 font-mono">
                Admission No: <span class="font-bold text-brand-blue"><?php echo htmlspecialchars($student->student_id ?? 'N/A'); ?></span>
                &middot; Gender: <span class="text-slate-700"><?php echo htmlspecialchars($student->gender ?? 'N/A'); ?></span>
            </p>

            <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2 text-xs">
                <span class="px-3 py-1 bg-blue-50 text-brand-blue font-semibold rounded-lg border border-blue-100">
                    Class: <?php echo htmlspecialchars(trim(($student->class_name ?? '') . ' ' . ($student->arm ?? ''))); ?>
                </span>
                <span class="px-3 py-1 bg-amber-50 text-amber-800 font-semibold rounded-lg border border-amber-100">
                    <?php echo htmlspecialchars($session . ' &middot; ' . $term); ?>
                </span>
            </div>
        </div>
    </div>
</div>

<!-- Metrics Cards -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
    <div class="bg-white rounded-2xl border border-[#E6E8EC] p-4 shadow-sm flex items-center justify-between">
        <div>
            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Term Average</div>
            <div class="font-serif text-2xl font-bold text-brand-blue"><?php echo $average; ?>%</div>
            <div class="text-[11px] text-slate-500 mt-0.5"><?php echo $subject_count; ?> Subjects Evaluated</div>
        </div>
        <div class="w-10 h-10 rounded-xl bg-amber-50 text-brand-gold flex items-center justify-center">
            <i class="fas fa-award w-5 h-5"></i>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-[#E6E8EC] p-4 shadow-sm flex items-center justify-between">
        <div>
            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Top Subject</div>
            <div class="font-serif text-lg font-bold text-brand-blue truncate max-w-[150px]"><?php echo htmlspecialchars($best_subject ?? 'N/A'); ?></div>
            <div class="text-[11px] text-emerald-600 font-semibold mt-0.5">High: <?php echo $max_score >= 0 ? $max_score . '%' : 'N/A'; ?></div>
        </div>
        <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
            <i class="fas fa-arrow-trend-up w-5 h-5"></i>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-[#E6E8EC] p-4 shadow-sm flex items-center justify-between">
        <div>
            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Attendance Rate</div>
            <div class="font-serif text-2xl font-bold <?php echo $att_pct >= 80 ? 'text-emerald-600' : 'text-rose-600'; ?>"><?php echo $att_pct; ?>%</div>
            <div class="text-[11px] text-slate-500 mt-0.5">Last 90 School Days</div>
        </div>
        <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
            <i class="fas fa-calendar-check w-5 h-5"></i>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Academic Score Register Table -->
    <div class="lg:col-span-2 bg-white rounded-2xl border border-[#E6E8EC] shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-[#E6E8EC] flex items-center justify-between">
            <h3 class="font-serif text-base font-bold text-brand-blue">Academic Assessment Breakdown</h3>
            <span class="text-xs text-slate-500 font-medium"><?php echo htmlspecialchars($term); ?></span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-[#f8fafc] border-b border-[#E6E8EC] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-4">Subject</th>
                        <th class="py-3 px-3 text-center">CA (40)</th>
                        <th class="py-3 px-3 text-center">Exam (60)</th>
                        <th class="py-3 px-3 text-center">Total</th>
                        <th class="py-3 px-4 text-center">Grade</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E6E8EC] text-xs">
                    <?php if (empty($results)): ?>
                        <tr>
                            <td colspan="5" class="py-8 text-center text-slate-400">
                                No assessment records compiled for this term yet.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($results as $res): ?>
                            <?php
                            $caTotal = ($res->ca1 ?? 0) + ($res->ca2 ?? 0) + ($res->ca3 ?? 0) + ($res->assignment ?? 0) + ($res->participation ?? 0) + ($res->project ?? 0);
                            $score = (float) ($res->total_score ?? 0);
                            $gradeColor = $score >= 70 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' :
                                         ($score >= 50 ? 'bg-blue-50 text-blue-700 border-blue-200' :
                                         ($score >= 40 ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-rose-50 text-rose-700 border-rose-200'));
                            ?>
                            <tr class="hover:bg-slate-50/60 transition-colors">
                                <td class="py-3 px-4 font-semibold text-brand-blue">
                                    <?php echo htmlspecialchars($res->subject_name); ?>
                                </td>
                                <td class="py-3 px-3 text-center font-mono text-slate-600">
                                    <?php echo round($caTotal, 1); ?>
                                </td>
                                <td class="py-3 px-3 text-center font-mono text-slate-600">
                                    <?php echo round($res->exam ?? 0, 1); ?>
                                </td>
                                <td class="py-3 px-3 text-center font-mono font-bold text-brand-blue">
                                    <?php echo round($score, 1); ?>
                                </td>
                                <td class="py-3 px-4 text-center">
                                    <span class="inline-block px-2.5 py-0.5 rounded text-[11px] font-bold border <?php echo $gradeColor; ?>">
                                        <?php echo htmlspecialchars($res->grade ?? 'N/A'); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Sidebar: Pedagogical & Tuition Overview -->
    <div class="space-y-6">
        <!-- Behavioral / Pedagogical Notes -->
        <div class="card">
            <h4 class="font-serif text-sm font-bold text-brand-blue pb-3 mb-3 border-b border-[#E6E8EC] flex items-center gap-2">
                <i class="fas fa-comment w-4 h-4 text-brand-gold"></i>
                <span>Pedagogical Observation</span>
            </h4>
            <p class="text-xs text-slate-600 leading-relaxed bg-[#f8fafc] p-3.5 rounded-xl border border-[#E6E8EC]">
                "<?php echo htmlspecialchars($results[0]->observation_notes ?? 'No specific educator observation notes submitted for this student in the current cycle.'); ?>"
            </p>
        </div>

        <?php if ($ledger): ?>
            <!-- Fee Clearance Status (Staff High-Level Radar) -->
            <div class="card">
                <h4 class="font-serif text-sm font-bold text-brand-blue pb-3 mb-3 border-b border-[#E6E8EC] flex items-center gap-2">
                    <i class="fas fa-receipt w-4 h-4 text-emerald-600"></i>
                    <span>Tuition Clearance Status</span>
                </h4>
                <div class="flex items-center justify-between text-xs mb-2">
                    <span class="text-slate-500">Balance:</span>
                    <span class="font-bold font-mono <?php echo ($ledger->balance <= 0) ? 'text-emerald-600' : 'text-rose-600'; ?>">
                        ₦<?php echo number_format($ledger->balance, 2); ?>
                    </span>
                </div>
                <div class="flex items-center justify-between text-xs mb-3">
                    <span class="text-slate-500">Status:</span>
                    <span class="inline-block px-2 py-0.5 rounded text-[11.5px] font-bold <?php echo ($ledger->balance <= 0) ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'; ?>">
                        <?php echo ($ledger->balance <= 0) ? 'Cleared / Paid' : 'Outstanding Balance'; ?>
                    </span>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php render_footer(); ?>
