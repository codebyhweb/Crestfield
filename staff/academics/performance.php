<?php
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

confirmStaffLogin();

$db = new Database();

/*
 * Canonical URL: /staff/academics/performance/view/<subject>/<class>
 * Each segment may be a numeric id, a uuid, a subject code/name or a class
 * name — resolveClassId()/resolveSubjectId() normalise whichever is given.
 */
$subjId  = urlSegmentId($db, 'subject_id', 'subject');
$classId = urlSegmentId($db, 'class_id', 'class');

if ($subjId <= 0 || $classId <= 0) {
    redirect('/staff/academics/classes');
}

$term = $_GET['term'] ?? 'First Term';
$session = $_GET['session'] ?? activeSession();

// 1. Fetch Subject & Class Info
$db->query("SELECT s.subject_name, c.class_name, c.arm 
            FROM subjects s, classes c 
            WHERE s.id = :sid AND c.id = :cid");
$db->bind(':sid', $subjId);
$db->bind(':cid', $classId);
$meta = $db->single();

if (!$meta) {
    header("Location: ../dashboard");
    exit();
}

// 2. Fetch Performance Data
$db->query("SELECT r.*, CONCAT(st.first_name, ' ', st.last_name) as full_name, st.student_id as sid_code, st.id as student_real_id
            FROM results r
            JOIN students st ON r.student_id = st.id
            WHERE r.subject_id = :sid AND r.class_id = :cid AND r.term = :term AND r.session = :sess
            ORDER BY r.total_score DESC");
$db->bind(':sid', $subjId);
$db->bind(':cid', $classId);
$db->bind(':term', $term);
$db->bind(':sess', $session);
$results = $db->resultSet();

// Generate Metrics
$totalStudents = count($results);
$avgScore = $totalStudents > 0 ? array_sum(array_column($results, 'total_score')) / $totalStudents : 0;
$maxScore = $totalStudents > 0 ? max(array_column($results, 'total_score')) : 0;
$passed = 0;
$atRisk = 0;
foreach ($results as $res) {
    if ($res->total_score >= 50) $passed++;
    if ($res->total_score < 40) $atRisk++;
}
$passRate = $totalStudents > 0 ? round(($passed / $totalStudents) * 100) : 0;

$className = trim($meta->class_name . ' ' . $meta->arm);
render_header("Performance");
?>

<!-- Header -->
<?php staff_page_header(
    'Subject Performance Intelligence',
    'Class: ' . $className . ' | Subject: ' . $meta->subject_name . ' | ' . $session . ' - ' . $term,
    '<a href="/staff/academics/assessment/entry/' . rawurlencode(classUuid($db, (int) $classId)) . '/' . rawurlencode(subjectUuid($db, (int) $subjId)) . '" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-brand-blue text-white text-xs font-semibold hover:opacity-90 no-underline"><i class="fas fa-pen text-xs"></i> Score Entry</a>'
      . '<a href="/staff/dashboard" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline"><i class="fas fa-arrow-left text-xs text-[#9aa3b0]"></i> Dashboard</a>'
); ?>

<!-- Metrics Grid -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-2xl border border-[#E6E8EC] p-4 shadow-sm flex items-center justify-between">
        <div>
            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Class Average</div>
            <div class="font-serif text-2xl font-bold text-brand-blue"><?php echo number_format($avgScore, 1); ?>%</div>
            <div class="text-[11px] text-slate-500 mt-0.5">Average Performance</div>
        </div>
        <div class="w-10 h-10 rounded-xl bg-blue-50 text-brand-blue flex items-center justify-center">
            <i class="fas fa-chart-column w-5 h-5"></i>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-[#E6E8EC] p-4 shadow-sm flex items-center justify-between">
        <div>
            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Pass Rate</div>
            <div class="font-serif text-2xl font-bold text-emerald-600"><?php echo $passRate; ?>%</div>
            <div class="text-[11px] text-slate-500 mt-0.5"><?php echo $passed; ?> of <?php echo $totalStudents; ?> Scored &ge; 50%</div>
        </div>
        <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
            <i class="fas fa-circle-check w-5 h-5"></i>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-[#E6E8EC] p-4 shadow-sm flex items-center justify-between">
        <div>
            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Highest Score</div>
            <div class="font-serif text-2xl font-bold text-brand-gold"><?php echo round($maxScore, 1); ?>%</div>
            <div class="text-[11px] text-slate-500 mt-0.5">Best Student</div>
        </div>
        <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
            <i class="fas fa-trophy w-5 h-5"></i>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-[#E6E8EC] p-4 shadow-sm flex items-center justify-between">
        <div>
            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">At-Risk Students</div>
            <div class="font-serif text-2xl font-bold <?php echo $atRisk > 0 ? 'text-rose-600' : 'text-slate-400'; ?>"><?php echo $atRisk; ?></div>
            <div class="text-[11px] text-slate-500 mt-0.5">Score Below 40%</div>
        </div>
        <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center">
            <i class="fas fa-triangle-exclamation w-5 h-5"></i>
        </div>
    </div>
</div>

<!-- Performance Roster Table -->
<div class="bg-white rounded-2xl border border-[#E6E8EC] shadow-sm overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-[#E6E8EC] flex items-center justify-between">
        <h3 class="font-serif text-base font-bold text-brand-blue">Student Performance Roster</h3>
        <span class="text-xs text-slate-500"><?php echo $totalStudents; ?> Students Enrolled</span>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-[#f8fafc] border-b border-[#E6E8EC] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    <th class="py-3 px-4">Student Details</th>
                    <th class="py-3 px-3">Admission No</th>
                    <th class="py-3 px-3 text-center">CA Total (40)</th>
                    <th class="py-3 px-3 text-center">Exam (60)</th>
                    <th class="py-3 px-3 text-center">Total Score</th>
                    <th class="py-3 px-3 text-center">Grade</th>
                    <th class="py-3 px-4 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#E6E8EC] text-xs">
                <?php if (empty($results)): ?>
                    <tr>
                        <td colspan="7" class="py-10 text-center text-slate-400">
                            No student scores recorded yet for this class and subject in <?php echo htmlspecialchars($term); ?>.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($results as $res): ?>
                        <?php
                        $ca = ($res->ca1 ?? 0) + ($res->ca2 ?? 0) + ($res->ca3 ?? 0) + ($res->assignment ?? 0) + ($res->participation ?? 0) + ($res->project ?? 0);
                        $score = (float) ($res->total_score ?? 0);
                        $gradeColor = $score >= 70 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' :
                                     ($score >= 50 ? 'bg-blue-50 text-blue-700 border-blue-200' :
                                     ($score >= 40 ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-rose-50 text-rose-700 border-rose-200'));
                        ?>
                        <tr class="hover:bg-slate-50/60 transition-colors">
                            <td class="py-3 px-4">
                                <span class="font-bold text-brand-blue block"><?php echo htmlspecialchars($res->full_name); ?></span>
                            </td>
                            <td class="py-3 px-3 font-mono text-slate-600">
                                <?php echo htmlspecialchars($res->sid_code); ?>
                            </td>
                            <td class="py-3 px-3 text-center font-mono text-slate-600">
                                <?php echo round($ca, 1); ?>
                            </td>
                            <td class="py-3 px-3 text-center font-mono text-slate-600">
                                <?php echo round($res->exam ?? 0, 1); ?>
                            </td>
                            <td class="py-3 px-3 text-center font-mono font-bold text-brand-blue">
                                <?php echo round($score, 1); ?>
                            </td>
                            <td class="py-3 px-3 text-center">
                                <span class="inline-block px-2.5 py-0.5 rounded text-[11px] font-bold border <?php echo $gradeColor; ?>">
                                    <?php echo htmlspecialchars($res->grade ?? 'N/A'); ?>
                                </span>
                            </td>
                            <td class="py-3 px-4 text-right">
                                <a href="/staff/students/view/<?php echo rawurlencode(studentUuid($db, (int) $res->student_real_id)); ?>"
                                   class="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-slate-50 hover:bg-slate-100 border border-[#E6E8EC] text-[11px] font-semibold text-slate-700 transition-colors">
                                    <i class="fas fa-user w-3.5 h-3.5 text-slate-400"></i>
                                    <span>Radar</span>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Universal Table Footer -->
    <div class="px-5 py-3.5 border-t border-[#E6E8EC] flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500 bg-[#f8fafc]/50">
        <div>
            Total: <strong class="text-slate-800"><?php echo $totalStudents; ?></strong> students assessed
        </div>
        <div>
            Target Pass Mastery Threshold: <strong class="text-slate-800">50%</strong>
        </div>
    </div>
</div>

<?php render_footer(); ?>
