<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$db = new Database();
$staff_id = $_SESSION['staff_id'];

/*
 * Subjects this teacher actually takes, built from the per-class assignments
 * (`staff_class_subjects`) — the same source the class pages read.
 *
 * Do NOT use `staffCurriculumSubjects()` here: that helper ALSO folds in every
 * subject mapped to the teacher's classes, so a teacher assigned one subject in
 * SS 3 was shown the whole SS 3 curriculum. This page must show exactly the
 * assigned subjects, each tagged with the class(es) it is taught in.
 */
$teachingClasses = staffTeachingClasses($db, (int) $staff_id);

$subjects_data   = [];   // subject row => merged, ordered by name
$subjectClasses  = [];   // subject id => class rows
$seenSubjectIds  = [];

foreach ($teachingClasses as $class) {
    foreach (staffSubjectsForClass($db, (int) $staff_id, (int) $class->id) as $s) {
        $sid = (int) $s->id;

        if (!isset($seenSubjectIds[$sid])) {
            $seenSubjectIds[$sid] = true;
            $subjects_data[$sid]  = $s;
        }
        $subjectClasses[$sid][] = $class;
    }
}

$subjects_data = array_values($subjects_data);
usort($subjects_data, static fn($a, $b) => strcasecmp((string) $a->subject_name, (string) $b->subject_name));

$totalAssignedSubjects = count($subjects_data);

/*
 * Score entry needs BOTH a class and a subject, so there is no single-subject
 * results URL. `/staff/results` opens the picker with the class + subject
 * dropdowns; the `?subject=` parameter it used to receive was never read.
 */
$resultsUrl = '/staff/results';

render_header("Subjects");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">My Assigned Subjects</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Curriculum subjects and pedagogical disciplines under your instruction.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/staff/materials" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-folder-open text-xs text-amber-500"></i> Lesson Materials
            </a>
            <a href="/staff/results" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-4 py-2 rounded-xl shadow transition-all">
                <i class="fas fa-award text-xs text-amber-400"></i> Assessment Results
            </a>
        </div>
    </div>

    <!-- STAT METRIC CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-book-open"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($totalAssignedSubjects); ?></div>
                <div class="stat-label">Assigned Subjects</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-check-circle"></i></div>
            <div>
                <div class="stat-number" style="color:#006808; font-size:1.3rem;">Standard</div>
                <div class="stat-label">Curriculum Track</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-layer-group"></i></div>
            <div>
                <div class="stat-number" style="color:#b45309; font-size:1.3rem;">Active</div>
                <div class="stat-label">Syllabus Status</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-graduation-cap"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.3rem;">Evaluated</div>
                <div class="stat-label">Grades</div>
            </div>
        </div>
    </div>

    <?php if (empty($subjects_data)): ?>
        <div class="card p-12 text-center">
            <div class="w-16 h-16 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center text-2xl mx-auto mb-4">
                <i class="fas fa-book"></i>
            </div>
            <h3 class="text-base font-bold text-slate-800 mb-1" style="font-family:'Marcellus',serif;">No Subjects Currently Assigned</h3>
            <p class="text-xs text-slate-400 max-w-md mx-auto">
                You have not been assigned to any specific subject disciplines yet. Please consult the administrative office to allocate your curriculum responsibilities.
            </p>
        </div>
    <?php else: ?>
        <div class="card p-0 overflow-hidden">
            <div class="px-5 py-4 border-b border-[#E6E8EC] bg-slate-50 flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">My Subjects &amp; The Classes I Teach Them In</h3>
                <span class="text-xs text-slate-400 font-medium"><?php echo (int) $totalAssignedSubjects; ?> subject(s)</span>
            </div>

            <div class="overflow-x-auto">
                <table>
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Code</th>
                            <th>Level</th>
                            <th>Pass Mark</th>
                            <th>Classes You Teach This In</th>
                            <th style="text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($subjects_data as $s): ?>
                        <?php 
                            $code = $s->subject_code ?? ('OGW-' . strtoupper(substr($s->subject_name, 0, 3)));
                            $type = $s->subject_type ?? ($s->category ?? 'Core');
                            $myClasses = $subjectClasses[(int) $s->id] ?? [];
                            $typeBadge = match($type) {
                                'Nursery' => 'bg-amber-50 text-amber-700 border-amber-200',
                                'Primary' => 'bg-sky-50 text-sky-700 border-sky-200',
                                'Junior'  => 'bg-blue-50 text-blue-700 border-blue-200',
                                'Senior'  => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                default   => 'bg-slate-50 text-slate-700 border-slate-200',
                            };
                        ?>
                        <tr>
                            <td>
                                <div class="font-semibold text-slate-800"><?php echo htmlspecialchars($s->subject_name); ?></div>
                            </td>
                            <td>
                                <span class="font-mono text-xs font-semibold text-slate-600"><?php echo htmlspecialchars($code); ?></span>
                            </td>
                            <td>
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border <?php echo $typeBadge; ?>">
                                    <?php echo htmlspecialchars($type); ?>
                                </span>
                            </td>
                            <td class="text-sm font-semibold text-brand-blue"><?php echo (int) ($s->pass_mark ?? 40); ?>%</td>
                            <td>
                                <?php if (empty($myClasses)): ?>
                                    <span class="text-xs text-slate-400">No class assigned for this subject yet</span>
                                <?php else: ?>
                                    <div class="flex flex-wrap gap-1.5">
                                        <?php foreach ($myClasses as $mc): ?>
                                            <a href="/staff/academics/class/view/<?php echo rawurlencode(classUuid($db, (int) $mc->id)); ?>"
                                               class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-blue-50 border border-blue-200 text-[11px] font-semibold text-brand-blue hover:bg-blue-100 transition-all no-underline"
                                               title="Open <?php echo htmlspecialchars($mc->display_name); ?> roster">
                                                <i class="fas fa-chalkboard text-[10px]"></i>
                                                <?php echo htmlspecialchars($mc->display_name); ?>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="/staff/academics/subject/view/<?php echo rawurlencode(subjectUuid($db, (int) $s->id)); ?>"
                                       class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold text-brand-blue bg-slate-100 hover:bg-brand-blue hover:text-white rounded-lg transition-all no-underline">
                                        <i class="fas fa-book-open text-[11px]"></i> Overview
                                    </a>
                                    <a href="/staff/results"
                                       class="w-8 h-8 flex items-center justify-center rounded-lg bg-slate-100 text-slate-500 hover:text-amber-700 hover:bg-amber-50 transition-all"
                                       title="Enter Scores">
                                        <i class="fas fa-award text-xs"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

</div>

<?php render_footer(); ?>
