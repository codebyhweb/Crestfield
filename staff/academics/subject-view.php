<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$staff_id = $_SESSION['staff_id'];
$db = new Database();

/*
 * Canonical URL: /staff/academics/subject/view/<subject uuid>
 * resolveSubjectId() accepts the uuid (canonical), plus a numeric id or a
 * subject code/name for old links.
 */
$subjectId = urlSegmentId($db, 'id', 'subject');
if ($subjectId <= 0) {
    redirect('/staff/academics/subjects');
}

// 1. Fetch Subject Info
$db->query("SELECT * FROM subjects WHERE id = :id LIMIT 1");
$db->bind(':id', $subjectId);
$subject = $db->single();

if (!$subject) {
    redirect('/staff/academics/subjects', 'Subject not found.', 'error');
}

/*
 * Classes this teacher takes THIS subject in.
 *
 * Reading it from `staff_class_subjects` means this list always agrees with the
 * per-class view: if the Subject page says "SS 3", the SS 3 page lists this
 * subject too. Never the whole school — only this teacher's own pairs.
 */
$subjectClasses = staffClassesForSubject($db, (int) $staff_id, (int) $subjectId);

// 2. Performance Stats (Summary from results table)
$db->query("SELECT AVG(total_score) as sub_avg, MAX(total_score) as high_score,
                   COUNT(*) as total_records
            FROM results 
            WHERE subject_id = :sid");
$db->bind(':sid', $subjectId);
$stats = $db->single();
$avgScore = round((float)($stats->sub_avg ?? 0), 1);
$highScore = round((float)($stats->high_score ?? 0), 1);
$totalRecords = (int)($stats->total_records ?? 0);

// 3. Class-Wise Mastery
$db->query("SELECT sa.current_class, AVG(r.total_score) as class_avg, COUNT(r.id) as count_records 
            FROM results r 
            JOIN student_academic sa ON r.student_id = sa.student_id 
            WHERE r.subject_id = :sid 
            GROUP BY sa.current_class");
$db->bind(':sid', $subjectId);
$classAvgs = $db->resultSet() ?: [];

// 4. Curriculum (syllabus topics) for this subject
$curriculum = [];
try {
    $db->query("SELECT id, topic, description, term
                FROM syllabus
                WHERE subject_id = :sid
                ORDER BY term ASC, id ASC");
    $db->bind(':sid', $subjectId);
    $curriculum = $db->resultSet() ?: [];
} catch (Throwable $e) {
    $curriculum = [];
}

// 5. Topics already taught (lesson logs by this teacher for this subject)
$taughtTopics = [];
try {
    $db->query("SELECT topic, status, created_at
                FROM lesson_logs
                WHERE subject_id = :sid AND staff_id = :tid
                ORDER BY created_at DESC, id DESC");
    $db->bind(':sid', $subjectId);
    $db->bind(':tid', $staff_id);
    $taughtTopics = $db->resultSet() ?: [];
} catch (Throwable $e) {
    $taughtTopics = [];
}

$taughtKeys = [];
foreach ($taughtTopics as $t) {
    $taughtKeys[staffSubjectKey((string) $t->topic)] = true;
}
$totalTopics = count($curriculum);
$coveredTopics = 0;
foreach ($curriculum as $c) {
    if (isset($taughtKeys[staffSubjectKey((string) $c->topic)])) {
        $coveredTopics++;
    }
}
$coveragePct = $totalTopics > 0 ? (int) round(($coveredTopics / $totalTopics) * 100) : 0;

$code = $subject->subject_code ?? ('OGW-' . strtoupper(substr($subject->subject_name, 0, 3)));
$type = $subject->subject_type ?? ($subject->category ?? 'Core');

render_header("Subject");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    <?php echo htmlspecialchars($subject->subject_name); ?>
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Code: <strong class="text-brand-blue font-mono"><?php echo htmlspecialchars($code); ?></strong> &middot; 
                    Curriculum Type: <strong class="text-brand-blue"><?php echo htmlspecialchars($type); ?></strong>
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/staff/academics/subjects" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-arrow-left text-xs"></i> All Subjects
            </a>
            <a href="/staff/results" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-4 py-2 rounded-xl shadow transition-all">
                <i class="fas fa-award text-xs text-amber-400"></i> Enter Scores
            </a>
        </div>
    </div>

    <!-- STAT METRIC CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-chart-line"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo $avgScore; ?>%</div>
                <div class="stat-label">Class Average</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-trophy"></i></div>
            <div>
                <div class="stat-number" style="color:#006808;"><?php echo $highScore; ?>%</div>
                <div class="stat-label">Highest Score</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-file-signature"></i></div>
            <div>
                <div class="stat-number" style="color:#b45309;"><?php echo number_format($totalRecords); ?></div>
                <div class="stat-label">Evaluated Assessments</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-check-double"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.3rem;"><?php echo (int)($subject->pass_mark ?? 40); ?>%</div>
                <div class="stat-label">Pass Benchmark</div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- LEFT COLUMN: QUICK ACTIONS & SPECS -->
        <div class="space-y-6">
            <div class="card p-5">
                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-4 m-0 flex items-center gap-2">
                    <i class="fas fa-bolt text-amber-500"></i> Instructional Shortcuts
                </h4>
                <div class="space-y-2">
                    <a href="/staff/results" class="flex items-center justify-between p-3 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 transition-all text-xs font-semibold text-slate-800">
                        <span class="flex items-center gap-2">
                            <i class="fas fa-pen-fancy text-brand-blue"></i> Enter Term Scores
                        </span>
                        <i class="fas fa-chevron-right text-[11.5px] text-slate-400"></i>
                    </a>
                    <a href="/staff/materials/create-note" class="flex items-center justify-between p-3 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 transition-all text-xs font-semibold text-slate-800">
                        <span class="flex items-center gap-2">
                            <i class="fas fa-file-upload text-emerald-600"></i> Upload Lesson Note
                        </span>
                        <i class="fas fa-chevron-right text-[11.5px] text-slate-400"></i>
                    </a>
                    <a href="/staff/materials/create-assignment" class="flex items-center justify-between p-3 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 transition-all text-xs font-semibold text-slate-800">
                        <span class="flex items-center gap-2">
                            <i class="fas fa-tasks text-amber-600"></i> Post Assignment
                        </span>
                        <i class="fas fa-chevron-right text-[11.5px] text-slate-400"></i>
                    </a>
                </div>
            </div>

            <div class="card p-5">
                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-4 m-0 flex items-center gap-2">
                    <i class="fas fa-chalkboard text-blue-600"></i> Classes You Teach This Subject
                </h4>
                <?php if (empty($subjectClasses)): ?>
                    <p class="text-xs text-slate-400 m-0">
                        This subject is not linked to any of your classes yet.
                        Ask the school office to assign it under
                        <strong>Teachers &amp; Staff &rarr; Assign Academics</strong>.
                    </p>
                <?php else: ?>
                    <div class="space-y-2">
                        <?php foreach ($subjectClasses as $sc): ?>
                        <a href="/staff/academics/class/view/<?php echo rawurlencode(classUuid($db, (int) $sc->id)); ?>"
                           class="flex items-center justify-between p-3 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 transition-all text-xs font-semibold text-slate-800">
                            <span class="flex items-center gap-2">
                                <i class="fas fa-chalkboard text-brand-blue"></i>
                                <?php echo htmlspecialchars($sc->display_name); ?>
                            </span>
                            <i class="fas fa-chevron-right text-[11.5px] text-slate-400"></i>
                        </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card p-5">
                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-4 m-0 flex items-center gap-2">
                    <i class="fas fa-info-circle text-blue-600"></i> Curriculum Specifications
                </h4>
                <div class="space-y-3 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Subject Category:</span>
                        <span class="font-semibold text-slate-800"><?php echo htmlspecialchars($type); ?></span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Maximum Mark:</span>
                        <span class="font-semibold text-slate-800"><?php echo (int)($subject->max_score ?? 100); ?> Marks</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Pass Threshold:</span>
                        <span class="font-semibold text-slate-800"><?php echo (int)($subject->pass_mark ?? 40); ?> Marks</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Included in GPA:</span>
                        <span class="font-semibold text-emerald-700"><?php echo (!empty($subject->include_in_gpa)) ? 'Yes' : 'No'; ?></span>
                    </div>
                    <div class="flex items-center justify-between border-t border-slate-100 pt-3 mt-3">
                        <span class="text-slate-400">Topics in curriculum:</span>
                        <span class="font-semibold text-slate-800"><?php echo number_format($totalTopics); ?></span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Topics taught:</span>
                        <span class="font-semibold text-slate-800"><?php echo number_format($coveredTopics); ?> (<?php echo $coveragePct; ?>%)</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT TWO COLUMNS: PERFORMANCE & COHORT MASTERY -->
        <div class="lg:col-span-2 space-y-6">
            <div class="card p-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <div>
                        <h3 class="text-base font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">
                            Curriculum Topics
                        </h3>
                        <p class="text-xs text-slate-400 m-0 mt-1">What this subject covers, and what you have already taught.</p>
                    </div>
                    <?php if ($totalTopics > 0): ?>
                        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700">
                            <i class="fas fa-list-check text-emerald-600"></i>
                            <?php echo $coveredTopics; ?> of <?php echo $totalTopics; ?> taught
                        </span>
                    <?php endif; ?>
                </div>

                <?php if (empty($curriculum)): ?>
                    <div class="p-8 text-center text-xs text-slate-400 bg-slate-50 rounded-xl border border-dashed border-slate-200">
                        <i class="fas fa-book-open text-2xl text-slate-300 mb-2 block"></i>
                        No curriculum topics have been published for this subject yet.
                        <?php if ($totalTopics === 0 && !empty($taughtTopics)): ?>
                            <span class="block mt-1">Your lesson logs are listed below.</span>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-slate-100 bg-slate-50">
                                    <th class="px-4 py-2.5 text-xs font-semibold text-slate-500 uppercase tracking-wide">Topic</th>
                                    <th class="px-4 py-2.5 text-xs font-semibold text-slate-500 uppercase tracking-wide">Term</th>
                                    <th class="px-4 py-2.5 text-xs font-semibold text-slate-500 uppercase tracking-wide" style="text-align:right;">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($curriculum as $c): ?>
                                    <?php $done = isset($taughtKeys[staffSubjectKey((string) $c->topic)]); ?>
                                    <tr class="hover:bg-slate-50/60 transition-colors">
                                        <td class="px-4 py-3">
                                            <div class="font-semibold text-slate-800"><?php echo htmlspecialchars($c->topic); ?></div>
                                            <?php if (!empty($c->description)): ?>
                                                <div class="text-xs text-slate-400 mt-0.5"><?php echo htmlspecialchars($c->description); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 text-xs text-slate-500"><?php echo htmlspecialchars($c->term ?: '—'); ?></td>
                                        <td class="px-4 py-3" style="text-align:right;">
                                            <?php if ($done): ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Taught</span>
                                            <?php else: ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-500 border border-slate-200">Not yet</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card p-6">
                <h3 class="text-base font-bold text-slate-800 mb-2 m-0" style="font-family:'Marcellus',serif;">
                    Class Performance
                </h3>
                <p class="text-xs text-slate-400 mb-6">Aggregate performance across assigned class classes.</p>

                <?php if (empty($classAvgs)): ?>
                    <div class="p-8 text-center text-xs text-slate-400 bg-slate-50 rounded-xl border border-dashed border-slate-200">
                        <i class="fas fa-chart-bar text-2xl text-slate-300 mb-2 block"></i>
                        No terminal assessment scores recorded for this subject yet.
                    </div>
                <?php else: ?>
                    <div class="space-y-4">
                        <?php foreach($classAvgs as $cv): ?>
                        <?php 
                            $cAvg = round((float)$cv->class_avg, 1);
                            $barWidth = min(100, max(5, $cAvg));
                            $colorClass = ($cAvg >= 60) ? 'bg-emerald-600' : (($cAvg >= 40) ? 'bg-amber-500' : 'bg-rose-500');
                        ?>
                        <div>
                            <div class="flex justify-between items-center text-xs font-medium text-slate-700 mb-1.5">
                                <span class="font-bold text-slate-800"><?php echo htmlspecialchars($cv->current_class); ?></span>
                                <span><strong><?php echo $cAvg; ?>%</strong> (<?php echo (int)$cv->count_records; ?> students)</span>
                            </div>
                            <div class="h-2.5 w-full bg-slate-100 rounded-full overflow-hidden">
                                <div class="h-full rounded-full <?php echo $colorClass; ?>" style="width: <?php echo $barWidth; ?>%;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>

</div>

<?php render_footer(); ?>
