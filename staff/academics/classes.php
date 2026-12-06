<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$db = new Database();
$staff_id = (int) $_SESSION['staff_id'];

/*
 * Classes this teacher works with — driven by the per-class assignment
 * (`staff_class_subjects`), exactly like Manage → Academics → Classes.
 *
 * For each class, the subjects the teacher takes IN THAT CLASS are loaded from
 * the same pairs, so the Subjects column here always matches what the Subject
 * page lists for that subject. One source of truth, two directions.
 */
$classes_data = [];
foreach (staffTeachingClasses($db, $staff_id) as $row) {
    $classId = (int) $row->id;

    $db->query("SELECT COUNT(*) AS c FROM student_academic WHERE current_class = :c");
    $db->bind(':c', $row->class_name);
    $studentCount = (int) (($db->single()->c) ?? 0);

    $subjects = staffSubjectsForClass($db, $staff_id, $classId);

    $classes_data[] = (object) [
        'id'            => $classId,
        'class_name'    => $row->class_name,
        'arm'           => $row->arm,
        'display_name'  => $row->display_name,
        'student_count' => $studentCount,
        'subjects'      => $subjects,
        'isClassTeacher'=> staffIsClassTeacherOf($db, $staff_id, $classId),
    ];
}

$totalAssignedClasses = count($classes_data);
$totalStudents = array_sum(array_map(fn($c) => (int) $c->student_count, $classes_data));
$totalSubjects = array_sum(array_map(fn($c) => count($c->subjects), $classes_data));

render_header("Classes");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">My Assigned Classes</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Institutional arms and students under your instructional oversight.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/staff/attendance" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-calendar-check text-xs text-emerald-600"></i> Mark Attendance
            </a>
            <a href="/staff/results" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-award text-xs text-amber-500"></i> Assessment Results
            </a>
        </div>
    </div>

    <!-- STAT METRIC CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-chalkboard"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($totalAssignedClasses); ?></div>
                <div class="stat-label">Assigned Classes</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-user-graduate"></i></div>
            <div>
                <div class="stat-number" style="color:#006808;"><?php echo number_format($totalStudents); ?></div>
                <div class="stat-label">Total Students</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-calendar-alt"></i></div>
            <div>
                <div class="stat-number" style="color:#b45309; font-size:1.3rem;">Active</div>
                <div class="stat-label">Academic Term</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-clipboard-check"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.3rem;">Daily</div>
                <div class="stat-label">Status</div>
            </div>
        </div>
    </div>

    <?php if (empty($classes_data)): ?>
        <div class="card p-12 text-center">
            <div class="w-16 h-16 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center text-2xl mx-auto mb-4">
                <i class="fas fa-chalkboard-teacher"></i>
            </div>
            <h3 class="text-base font-bold text-slate-800 mb-1" style="font-family:'Marcellus',serif;">No Classes Currently Assigned</h3>
            <p class="text-xs text-slate-400 max-w-md mx-auto">
                You have not been assigned to any specific classes for this academic session. Please contact the administrative office to calibrate your instructional assignments.
            </p>
        </div>
    <?php else: ?>
        <div class="card p-0 overflow-hidden">
            <div class="px-5 py-4 border-b border-[#E6E8EC] bg-slate-50 flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">My Classes &amp; The Subjects I Take In Each</h3>
                <span class="text-xs text-slate-400 font-medium"><?php echo (int) $totalAssignedClasses; ?> class(es) &middot; <?php echo (int) $totalSubjects; ?> subject assignment(s)</span>
            </div>

            <div class="overflow-x-auto">
                <table>
                    <thead>
                        <tr>
                            <th>Class</th>
                            <th>Students</th>
                            <th>Subjects You Teach</th>
                            <th>Role</th>
                            <th style="text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($classes_data as $c): ?>
                        <tr>
                            <td>
                                <div class="font-semibold text-slate-800"><?php echo htmlspecialchars($c->display_name); ?></div>
                                <?php if (!empty($c->arm)): ?>
                                    <div class="text-xs text-slate-400">Arm <?php echo htmlspecialchars($c->arm); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="font-semibold text-brand-blue"><?php echo (int) $c->student_count; ?></span>
                                <span class="text-xs text-slate-400">students</span>
                            </td>
                            <td>
                                <?php if (empty($c->subjects)): ?>
                                    <span class="text-xs text-slate-400">No subject assigned in this class</span>
                                <?php else: ?>
                                    <div class="flex flex-wrap gap-1.5">
                                        <?php foreach ($c->subjects as $s): ?>
                                            <a href="/staff/academics/subject/view/<?php echo rawurlencode(subjectUuid($db, (int) $s->id)); ?>"
                                               class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-[11px] font-semibold text-emerald-800 hover:bg-emerald-100 transition-all no-underline"
                                               title="Open <?php echo htmlspecialchars($s->subject_name); ?>">
                                                <i class="fas fa-book-open text-[10px]"></i>
                                                <?php echo htmlspecialchars($s->subject_name); ?>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($c->isClassTeacher): ?>
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border bg-blue-50 text-brand-blue border-blue-200">
                                        Class Teacher
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border bg-slate-50 text-slate-600 border-slate-200">
                                        Subject Teacher
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="/staff/results" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold text-brand-blue bg-slate-100 hover:bg-brand-blue hover:text-white rounded-lg transition-all no-underline">
                                        <i class="fas fa-award text-[11px]"></i> Results
                                    </a>
                                    <a href="/staff/academics/class/view/<?php echo rawurlencode(classUuid($db, (int) $c->id)); ?>"
                                       class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold text-brand-blue bg-slate-100 hover:bg-brand-blue hover:text-white rounded-lg transition-all no-underline">
                                        <i class="fas fa-users text-[11px]"></i> Roster
                                    </a>
                                    <?php if ($c->isClassTeacher): ?>
                                        <a href="/staff/attendance/class/<?php echo rawurlencode(classUuid($db, (int) $c->id)); ?>"
                                           class="w-8 h-8 flex items-center justify-center rounded-lg bg-slate-100 text-slate-500 hover:text-emerald-700 hover:bg-emerald-50 transition-all"
                                           title="Mark Attendance">
                                            <i class="fas fa-calendar-check text-xs"></i>
                                        </a>
                                    <?php endif; ?>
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
