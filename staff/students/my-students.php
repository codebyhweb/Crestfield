<?php
/**
 * Staff Portal → My Students
 *
 * Shows every learner in the class(es) where the signed-in teacher is the
 * CLASS TEACHER. Authority is `classes.class_teacher_id` — the same one the
 * attendance register and the learner edit page use — so a subject teacher
 * without a class never sees learners here.
 *
 * Each row links to the learner's show page (dossier) and carries quick
 * actions (report card, edit details, attendance).
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../../core/Assessment.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$db       = new Database();
$staffId  = (int) ($_SESSION['staff_id'] ?? 0);

/* Classes where this teacher is the class teacher. */
$myClasses = staffAttendanceClasses($db, $staffId);
$myClassIds = array_map(static fn($c) => (int) $c->id, $myClasses);

/*
 * Class filter when the teacher owns more than one class. Accepts a class id,
 * a uuid or a class name — anything else falls back to "all my classes".
 */
$classFilter = trim((string) ($_GET['class'] ?? ''));
$filterId    = 0;
if ($classFilter !== '') {
    $filterId = resolveClassId($db, $classFilter);
    if (!in_array($filterId, $myClassIds, true)) {
        $filterId = 0;
    }
}

$scopeIds = $filterId > 0 ? [$filterId] : $myClassIds;

/* The active term/session drive the report-card link and the average column. */
$term    = currentTermName();
$session = currentSessionName();

$students = [];
$classNamesById = [];
foreach ($myClasses as $c) {
    $classNamesById[(int) $c->id] = trim((string) $c->display_name);
}

if (!empty($scopeIds)) {
    $ph = implode(',', array_fill(0, count($scopeIds), '?'));
    try {
        $q = $db->pdo()->prepare(
            "SELECT s.id, s.uuid, s.first_name, s.middle_name, s.last_name,
                    s.admission_no, s.student_id, s.gender, s.passport, s.status,
                    sa.class_id AS academic_class_id, sa.current_class, sa.arm,
                    (SELECT p.phone FROM parents p
                       JOIN parent_student ps ON p.id = ps.parent_id
                      WHERE ps.student_id = s.id LIMIT 1) AS parent_phone
             FROM students s
             JOIN student_academic sa ON sa.student_id = s.id
             WHERE sa.class_id IN ($ph)
             ORDER BY sa.class_id ASC, s.last_name ASC, s.first_name ASC"
        );
        $q->execute($scopeIds);
        $students = $q->fetchAll(PDO::FETCH_OBJ) ?: [];
    } catch (Throwable $e) {
        $students = [];
    }

    /*
     * Rows whose class_id was never set (older imports) are matched by the
     * recorded class NAME — only for classes that produced NO id-matched
     * learners, so a stale `current_class` value cannot drag unrelated
     * learners into the list.
     */
    $seenClasses = [];
    foreach ($students as $row) {
        $seenClasses[(int) ($row->academic_class_id ?? 0)] = true;
    }
    foreach ($myClasses as $c) {
        $cid = (int) $c->id;
        if ($cid <= 0 || $filterId > 0 && $cid !== $filterId) {
            continue;
        }
        if (!empty($seenClasses[$cid])) {
            continue;
        }
        $className = trim((string) $c->class_name);
        if ($className === '') {
            continue;
        }
        try {
            $q = $db->pdo()->prepare(
                "SELECT s.id, s.uuid, s.first_name, s.middle_name, s.last_name,
                        s.admission_no, s.student_id, s.gender, s.passport, s.status,
                        sa.class_id AS academic_class_id, sa.current_class, sa.arm,
                        (SELECT p.phone FROM parents p
                           JOIN parent_student ps ON p.id = ps.parent_id
                          WHERE ps.student_id = s.id LIMIT 1) AS parent_phone
                 FROM students s
                 JOIN student_academic sa ON sa.student_id = s.id
                 WHERE sa.current_class = ?
                   AND (sa.arm = ? OR COALESCE(sa.arm, '') = '' OR COALESCE(?, '') = '')
                 ORDER BY s.last_name ASC, s.first_name ASC"
            );
            $q->execute([$className, trim((string) ($c->arm ?? '')), trim((string) ($c->arm ?? ''))]);
            foreach (($q->fetchAll(PDO::FETCH_OBJ) ?: []) as $row) {
                $students[] = $row;
            }
        } catch (Throwable $e) {
            /* name fallback is optional */
        }
    }
}

/*
 * Term average per learner — one query for the whole list (mean of subject
 * totals, Nigerian standard, via AssessmentScheme::average()).
 */
$averages = [];
$issuedReportHashes = [];
if (!empty($students)) {
    $studentIds = array_values(array_unique(array_map(static fn($s) => (int) $s->id, $students)));
    $ph = implode(',', array_fill(0, count($studentIds), '?'));
    try {
        $q = $db->pdo()->prepare(
            "SELECT student_id, subject_id, MAX(total_score) AS total_score
             FROM results
             WHERE student_id IN ($ph) AND term = ? AND session = ? AND status <> 'Draft'
             GROUP BY student_id, subject_id"
        );
        $q->execute(array_merge($studentIds, [$term, $session]));
        $grouped = [];
        foreach (($q->fetchAll(PDO::FETCH_OBJ) ?: []) as $r) {
            $grouped[(int) $r->student_id][] = $r;
        }
        foreach ($grouped as $sid => $rows) {
            $averages[$sid] = AssessmentScheme::average($rows, 100.0);
        }
    } catch (Throwable $e) {
        $averages = [];
    }
}

/* Per-class ceiling, so the average uses the class's own structure. */
$classSchemes = [];
foreach ($myClasses as $c) {
    try {
        $classSchemes[(int) $c->id] = AssessmentScheme::forClass($c, $db);
    } catch (Throwable $e) {
        $classSchemes[(int) $c->id] = AssessmentScheme::fallback();
    }
}

$displayCounts = ['total' => count($students), 'male' => 0, 'female' => 0];
foreach ($students as $s) {
    if (strtolower((string) ($s->gender ?? '')) === 'male') {
        $displayCounts['male']++;
    } else {
        $displayCounts['female']++;
    }
}

$singleClass = count($myClasses) === 1 ? $myClasses[0] : null;

render_header('My Students');
?>

<?php
$headerActions = '';
if ($singleClass) {
    $headerActions .= '<a href="/staff/attendance/class/' . rawurlencode(classUuid($db, (int) $singleClass->id)) . '" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-emerald-700 hover:bg-gray-50 no-underline"><i class="fas fa-calendar-check text-xs"></i> Mark Attendance</a>';
}
$headerActions .= '<a href="/staff/academics/classes" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline"><i class="fas fa-users text-xs text-[#9aa3b0]"></i> My Classes</a>';
staff_page_header(
    'My Students',
    $filterId > 0
        ? ($classNamesById[$filterId] ?? 'Your class') . ' · ' . $term . ' ' . $session
        : 'Every learner in the class where you are the class teacher.',
    $headerActions
);
?>

<?php if (empty($myClasses)): ?>
    <div class="card">
        <?php staff_empty_state(
            'fa-user-shield',
            'You are not the class teacher of any class yet. The school office sets the class teacher under Manage → Academics → Classes.'
        ); ?>
    </div>
<?php else: ?>

    <?php if (count($myClasses) > 1): ?>
        <form method="get" class="card mb-6 flex flex-wrap items-end gap-3">
            <div class="flex flex-col gap-1.5" style="min-width:220px;">
                <label class="text-[11px] font-semibold uppercase tracking-wide text-[#9aa3b0]">Class</label>
                <select name="class" onchange="this.form.submit()" style="min-width:220px;">
                    <option value="">All my classes (<?php echo count($myClasses); ?>)</option>
                    <?php foreach ($myClasses as $c): $cid = (int) $c->id; ?>
                        <option value="<?php echo htmlspecialchars((string) $cid); ?>" <?php echo $filterId === $cid ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars((string) $c->display_name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($filterId > 0): ?>
                <a href="/staff/students/my-students" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline" style="height:44px;">
                    <i class="fas fa-xmark text-xs text-[#9aa3b0]"></i> Clear
                </a>
            <?php endif; ?>
        </form>
    <?php endif; ?>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <?php staff_stat_card('fa-user-graduate', number_format($displayCounts['total']), 'Students', '#eef2f7', 'var(--brand-blue)'); ?>
        <?php staff_stat_card('fa-mars', number_format($displayCounts['male']), 'Boys', '#eff6ff', '#1d4ed8'); ?>
        <?php staff_stat_card('fa-venus', number_format($displayCounts['female']), 'Girls', '#fdf2f8', '#be185d'); ?>
        <?php staff_stat_card('fa-chalkboard-user', number_format(count($myClasses)), 'Class' . (count($myClasses) === 1 ? '' : 'es'), '#ecfdf5', '#047857'); ?>
    </div>

    <div class="card p-0 overflow-hidden mb-0">
        <div class="px-5 py-4 border-b border-[#E6E8EC] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <h3 class="m-0 text-base font-bold" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                Class List (<?php echo count($students); ?>)
            </h3>
            <div class="relative w-full sm:w-72">
                <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                <input type="text" id="myStudentsSearch" placeholder="Search name or admission no…"
                       oninput="filterMyStudents(this.value)"
                       class="w-full bg-slate-50 border border-[#E6E8EC] rounded-lg pl-9 pr-3 py-2 text-xs outline-none focus:border-brand-blue focus:bg-white">
            </div>
        </div>

        <div class="overflow-x-auto">
            <table id="myStudentsTable">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Admission No</th>
                        <th>Class</th>
                        <th>Term Average</th>
                        <th>Guardian Phone</th>
                        <th>Status</th>
                        <th style="text-align:right;">Quick Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($students)): ?>
                        <tr>
                            <td colspan="7">
                                <?php staff_empty_state('fa-users-slash', 'No learners are enrolled in your class yet.'); ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($students as $s): ?>
                            <?php
                            $sid        = (int) $s->id;
                            $fullName   = trim(($s->last_name ?? '') . ' ' . ($s->first_name ?? '') . ' ' . ($s->middle_name ?? ''));
                            $initials   = portal_name_initials($fullName, 'ST');
                            $photoUrl   = passport_url((string) ($s->passport ?? ''));
                            $rowClassId = (int) ($s->academic_class_id ?? 0);
                            $rowClass   = $classNamesById[$rowClassId] ?? trim((string) ($s->current_class ?? '') . ' ' . ($s->arm ?? ''));
                            $ugId       = studentUuid($db, $sid);
                            $avg        = $averages[$sid] ?? null;
                            $avgText    = $avg !== null ? number_format($avg, 1) . '%' : '—';
                            $avgClass   = $avg === null ? 'text-slate-400'
                                : ($avg >= 70 ? 'text-emerald-700' : ($avg >= 50 ? 'text-blue-700' : ($avg >= 40 ? 'text-amber-700' : 'text-rose-700')));
                            $issuedClass = $rowClassId > 0 ? $rowClassId : (int) ($myClasses[0]->id ?? 0);
                            ?>
                            <tr class="my-student-row">
                                <td>
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-lg bg-slate-100 border border-[#E6E8EC] text-brand-blue flex items-center justify-center font-bold text-xs shrink-0 overflow-hidden">
                                            <?php if ($photoUrl !== ''): ?>
                                                <img src="<?php echo htmlspecialchars($photoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
                                            <?php else: ?>
                                                <span><?php echo htmlspecialchars($initials); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <div class="font-semibold text-xs text-slate-900 student-name"><?php echo htmlspecialchars($fullName); ?></div>
                                            <div class="text-[11px] text-slate-400"><?php echo htmlspecialchars((string) ($s->gender ?? 'Student')); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td><span class="font-mono text-xs font-semibold px-2.5 py-1 rounded-md bg-slate-100 text-slate-700 student-adm"><?php echo htmlspecialchars((string) ($s->admission_no ?? $s->student_id ?? 'N/A')); ?></span></td>
                                <td class="text-xs font-medium text-slate-700"><?php echo htmlspecialchars($rowClass !== '' ? $rowClass : '—'); ?></td>
                                <td class="text-xs font-bold <?php echo $avgClass; ?>"><?php echo htmlspecialchars($avgText); ?></td>
                                <td class="text-xs text-slate-600"><?php echo htmlspecialchars((string) (($s->parent_phone ?? '') !== '' ? $s->parent_phone : '—')); ?></td>
                                <td><span class="pill <?php echo staff_status_pill((string) ($s->status ?? 'Active')); ?>"><?php echo htmlspecialchars((string) ($s->status ?? 'Active')); ?></span></td>
                                <td style="text-align:right;">
                                    <div class="inline-flex items-center gap-1.5">
                                        <a href="/staff/students/view/<?php echo rawurlencode($ugId); ?>"
                                           class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-slate-50 border border-[#E6E8EC] text-[11px] font-semibold text-[#3a4250] hover:bg-slate-100 no-underline"
                                           title="Open the student page">
                                            <i class="fas fa-eye text-[11px]"></i> View
                                        </a>
                                        <a href="/staff/students/edit/<?php echo rawurlencode($ugId); ?>"
                                           class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-white border border-[#E6E8EC] text-[11px] font-semibold text-[#3a4250] hover:bg-slate-50 no-underline"
                                           title="Edit this learner's details">
                                            <i class="fas fa-pen-to-square text-[11px]"></i> Edit
                                        </a>
                                        <a href="/staff/results/report-card/<?php echo rawurlencode($ugId); ?>?term=<?php echo rawurlencode($term); ?>&session=<?php echo rawurlencode($session); ?>"
                                           target="_blank"
                                           class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-brand-blue text-white text-[11px] font-semibold hover:opacity-90 no-underline"
                                           title="Print this learner's report card">
                                            <i class="fas fa-print text-[11px]"></i> Report Card
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="px-5 py-3 border-t border-[#E6E8EC] bg-slate-50/60 flex items-center justify-between text-xs text-slate-500">
            <span>Showing <strong class="text-slate-700" id="myStudentsVisible"><?php echo count($students); ?></strong> of <?php echo count($students); ?></span>
            <span><?php echo htmlspecialchars($session . ' · ' . $term); ?></span>
        </div>
    </div>

    <script>
    function filterMyStudents(query) {
        const q = (query || '').toLowerCase().trim();
        const rows = document.querySelectorAll('.my-student-row');
        let visible = 0;
        rows.forEach(function (row) {
            const name = (row.querySelector('.student-name')?.innerText || '').toLowerCase();
            const adm  = (row.querySelector('.student-adm')?.innerText || '').toLowerCase();
            const show = name.includes(q) || adm.includes(q);
            row.style.display = show ? '' : 'none';
            if (show) { visible++; }
        });
        const out = document.getElementById('myStudentsVisible');
        if (out) { out.innerText = visible; }
    }
    </script>

<?php endif; ?>

<?php render_footer(); ?>
