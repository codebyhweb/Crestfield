<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$db       = new Database();
$staff_id = (int) ($_SESSION['staff_id'] ?? 0);

/*
 * Canonical URL: /staff/academics/class/view/<class uuid | id | name>
 * The router places the path segment in $_GET['class_name'], so the roster
 * accepts a uuid, a numeric id or the class name. Nothing else is trusted.
 */
$classSegment = trim((string) ($_GET['class_name'] ?? ''));
$classId      = resolveClassId($db, $classSegment);

if ($classId <= 0) {
    redirect('/staff/academics/classes', 'Class not found.', 'error');
}

$db->query("SELECT * FROM classes WHERE id = :id LIMIT 1");
$db->bind(':id', $classId);
$class = $db->single();

if (!$class) {
    redirect('/staff/academics/classes', 'Class not found.', 'error');
}

$className = (string) $class->class_name;
$arm       = (string) ($class->arm ?? '');

// Fetch Students in this class
$db->query("SELECT s.*, sa.admission_date, sa.current_session,
                   (SELECT p.phone FROM parents p JOIN parent_student ps ON p.id = ps.parent_id WHERE ps.student_id = s.id LIMIT 1) as parent_phone
            FROM students s 
            JOIN student_academic sa ON s.id = sa.student_id 
            WHERE sa.current_class = :c 
            ORDER BY s.last_name ASC, s.first_name ASC");
$db->bind(':c', $className);
$students = $db->resultSet() ?: [];
$totalStudents = count($students);

$maleCount = 0; 
$femaleCount = 0;
foreach($students as $st) {
    if (strtolower($st->gender ?? '') === 'male') {
        $maleCount++;
    } else {
        $femaleCount++;
    }
}

$displayName = $className . (!empty($class->arm) ? ' ' . $class->arm : '');

/*
 * The subjects THIS teacher takes in THIS class.
 *
 * Mirror of the Subject page: the same `staff_class_subjects` pairs drive both,
 * so a subject shown here always lists this class on its own page.
 */
$classSubjects = staffSubjectsForClass($db, $staff_id, $classId);

/*
 * Only the CLASS TEACHER of this class may correct learner details, and the
 * edit page re-checks `classes.class_teacher_id` server-side.
 */
$canEditLearners = staffIsClassTeacherOf($db, $staff_id, $classId);

render_header("Class Roster");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Class Roster &mdash; <?php echo htmlspecialchars($displayName); ?>
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Student list assigned for your clinical pedagogical oversight.
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/staff/academics/classes" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-arrow-left text-xs"></i> All Classes
            </a>
            <a href="/staff/attendance/class/<?php echo rawurlencode(classUuid($db, (int) $classId)); ?>" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-emerald-700 hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-calendar-check text-xs"></i> Mark Attendance
            </a>
            <a href="/staff/results" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-4 py-2 rounded-xl shadow transition-all">
                <i class="fas fa-award text-xs text-amber-400"></i> Enter Results
            </a>
        </div>
    </div>

    <!-- STAT METRIC CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-user-graduate"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($totalStudents); ?></div>
                <div class="stat-label">Total Students</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-mars"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($maleCount); ?></div>
                <div class="stat-label">Male Students</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-pink-50 text-pink-700"><i class="fas fa-venus"></i></div>
            <div>
                <div class="stat-number" style="color:#be185d;"><?php echo number_format($femaleCount); ?></div>
                <div class="stat-label">Female Students</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-shield-alt"></i></div>
            <div>
                <div class="stat-number" style="color:#006808; font-size:1.3rem;">Active</div>
                <div class="stat-label">Roster Status</div>
            </div>
        </div>
    </div>

    <!-- SUBJECTS I TEACH IN THIS CLASS -->
    <div class="card p-0 overflow-hidden mb-6">
        <div class="p-4 border-b border-[#E6E8EC] flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-base font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">
                Subjects You Teach In <?php echo htmlspecialchars($displayName); ?>
            </h3>
            <span class="text-xs text-slate-400 font-medium"><?php echo count($classSubjects); ?> subject(s)</span>
        </div>
        <div class="p-4">
            <?php if (empty($classSubjects)): ?>
                <p class="text-xs text-slate-400 m-0">
                    You have no subject assigned in this class yet.
                    Ask the school office to set it under
                    <strong>Teachers &amp; Staff &rarr; Assign Academics</strong>.
                </p>
            <?php else: ?>
                <div class="flex flex-wrap gap-2">
                    <?php foreach ($classSubjects as $s): ?>
                        <a href="/staff/academics/subject/view/<?php echo rawurlencode(subjectUuid($db, (int) $s->id)); ?>"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-xs font-semibold text-emerald-800 hover:bg-emerald-100 transition-all no-underline">
                            <i class="fas fa-book-open text-[11px]"></i>
                            <?php echo htmlspecialchars($s->subject_name); ?>
                            <?php if (!empty($s->subject_code)): ?>
                                <span class="font-mono text-[10px] font-normal text-emerald-600"><?php echo htmlspecialchars($s->subject_code); ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- STUDENT ROSTER TABLE -->
    <div class="card p-0 overflow-hidden mb-0">
        <div class="p-4 border-b border-[#E6E8EC] flex flex-col sm:flex-row justify-between items-center gap-3">
            <h3 class="text-base font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">
                Student Roster (<?php echo $totalStudents; ?>)
            </h3>
            <div class="relative w-full sm:w-64">
                <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                <input type="text" id="rosterSearch" placeholder="Filter students by name or ID..." onkeyup="filterRoster(this.value)" class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-9 pr-3 py-1.5 text-xs outline-none focus:border-brand-blue focus:bg-white transition-all">
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left" id="rosterTable">
                <thead>
                    <tr>
                        <th>Student Details</th>
                        <th>Admission No</th>
                        <th>Gender</th>
                        <th>Guardian Contact</th>
                        <th>Status</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($students)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-12 text-slate-400">
                                <i class="fas fa-users-slash text-2xl text-slate-300 mb-2 block"></i>
                                No students currently enrolled in this class arm.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach($students as $s): ?>
                        <?php 
                            $name = trim(($s->last_name ?? '') . ' ' . ($s->first_name ?? '') . ' ' . ($s->middle_name ?? ''));
                            $initials = portal_name_initials($name, 'ST');
                            $status = $s->status ?? 'Active';
                            $statusPill = ($status === 'Active') ? 'pill-success' : (($status === 'Inactive') ? 'pill-warning' : 'pill-danger');
                        ?>
                        <tr class="roster-row">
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
                                        <div class="font-semibold text-xs text-slate-900 student-name">
                                            <?php echo htmlspecialchars($name); ?>
                                        </div>
                                        <div class="text-[11px] text-slate-400">
                                            <?php echo htmlspecialchars($s->gender ?? 'Student'); ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="font-mono text-xs font-semibold px-2.5 py-1 rounded-md bg-slate-100 text-slate-700 student-adm">
                                    <?php echo htmlspecialchars($s->admission_no ?? $s->student_id ?? 'N/A'); ?>
                                </span>
                            </td>
                            <td>
                                <span class="text-xs font-medium text-slate-700"><?php echo htmlspecialchars($s->gender ?? '--'); ?></span>
                            </td>
                            <td>
                                <span class="text-xs text-slate-600 font-medium"><?php echo htmlspecialchars($s->parent_phone ?: '--'); ?></span>
                            </td>
                            <td>
                                <span class="pill <?php echo $statusPill; ?>">
                                    <?php echo htmlspecialchars($status); ?>
                                </span>
                            </td>
                            <td class="text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <?php if ($canEditLearners): ?>
                                        <a href="/staff/students/edit/<?php echo rawurlencode(studentUuid($db, (int) $s->id)); ?>" class="w-8 h-8 rounded-lg bg-slate-50 border border-slate-200 text-slate-600 hover:text-brand-blue hover:bg-slate-100 inline-flex items-center justify-center transition-all" title="Edit Details">
                                            <i class="fas fa-pen-to-square text-xs"></i>
                                        </a>
                                    <?php endif; ?>
                                    <a href="/staff/students/view/<?php echo rawurlencode(studentUuid($db, (int) $s->id)); ?>" class="w-8 h-8 rounded-lg bg-slate-50 border border-slate-200 text-slate-600 hover:text-brand-blue hover:bg-slate-100 inline-flex items-center justify-center transition-all" title="View Profile">
                                        <i class="fas fa-eye text-xs"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="p-3 border-t border-[#E6E8EC] bg-slate-50/50 flex items-center justify-between text-xs text-slate-500">
            <span>Class: <strong class="text-slate-700"><?php echo htmlspecialchars($displayName); ?></strong></span>
            <span>Total: <strong class="text-slate-700" id="visibleCount"><?php echo $totalStudents; ?></strong> students</span>
        </div>
    </div>

</div>

<script>
function filterRoster(query) {
    const q = query.toLowerCase().trim();
    const rows = document.querySelectorAll('.roster-row');
    let visible = 0;
    rows.forEach(r => {
        const name = r.querySelector('.student-name').innerText.toLowerCase();
        const adm = r.querySelector('.student-adm').innerText.toLowerCase();
        if (name.includes(q) || adm.includes(q)) {
            r.style.display = '';
            visible++;
        } else {
            r.style.display = 'none';
        }
    });
    document.getElementById('visibleCount').innerText = visible;
}
</script>

<?php render_footer(); ?>
