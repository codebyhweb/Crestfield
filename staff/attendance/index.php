<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$db = new Database();
$staff_id = (int) $_SESSION['staff_id'];

/*
 * Attendance scope: ONLY the class(es) this teacher is the class teacher of.
 *
 * Teaching a subject in a class does NOT grant attendance rights — attendance
 * is the class teacher's duty. The authoritative record is
 * `classes.class_teacher_id`; a teacher who teaches five subjects across three
 * classes but is not their class teacher sees the empty state.
 *
 * Deliberately no "fall back to all classes": an unassigned teacher must not
 * see the whole school.
 */
$attendanceClasses = staffAttendanceClasses($db, $staff_id);
$scopeEmpty = empty($attendanceClasses);

$attendanceByName = [];
$myOwnedClassIds  = [];
foreach ($attendanceClasses as $c) {
    $attendanceByName[strtolower((string) $c->class_name)] = $c;
    $myOwnedClassIds[(int) $c->id] = true;
}

/*
 * Active Selection.
 *
 * The canonical URL is /staff/attendance/class/<uuid>, and the router drops
 * that segment into $_GET['class_name']. The page used to ignore it (it read
 * only ?class_id / ?class_name) and always opened the FIRST class the teacher
 * owns — so the class a teacher clicked was never the class they marked.
 * Every in-portal links (sidebar + roster "Mark Attendance") uses the path
 * form, so the segment is resolved FIRST, then the legacy query forms.
 */
$requestedId   = 0;
$requestedName = '';

$segment = trim((string) ($_GET['class_name'] ?? $_GET['class'] ?? ''));
if ($segment !== '') {
    $requestedId = resolveClassId($db, $segment);
    if ($requestedId <= 0) {
        $requestedName = strtolower($segment);
    }
}

if ($requestedId <= 0 && (int) ($_GET['class_id'] ?? 0) > 0) {
    $requestedId = (int) $_GET['class_id'];
}
if ($requestedId <= 0 && $requestedName === '' && trim((string) ($_GET['class_name'] ?? '')) !== '') {
    $requestedName = strtolower(trim((string) $_GET['class_name']));
}

$activeClassRow = null;

if ($requestedId > 0) {
    foreach ($attendanceClasses as $c) {
        if ((int) $c->id === $requestedId) {
            $activeClassRow = $c;
            break;
        }
    }
} elseif ($requestedName !== '') {
    // Legacy ?class_name= support, still restricted to the teacher's own class.
    if (isset($attendanceByName[$requestedName])) {
        $activeClassRow = $attendanceByName[$requestedName];
    } else {
        // Tolerate "Primary 2 A" vs class "Primary 2" + arm "A".
        $normal = static fn(string $s): string => preg_replace('/\s+/', ' ', strtolower(trim($s)));
        foreach ($attendanceClasses as $c) {
            if ($normal((string) $c->display_name) === $normal($requestedName)
                || $normal((string) $c->class_name) === $normal($requestedName)) {
                $activeClassRow = $c;
                break;
            }
        }
    }
}

// A crafted/foreign class segment must never open another teacher's class.
if ($requestedId > 0 && !$activeClassRow) {
    redirect(
        '/staff/attendance/class/' . rawurlencode(classUuid($db, (int) ($attendanceClasses[0]->id ?? 0))),
        'You can only mark attendance for a class you are the class teacher of.',
        'error'
    );
}

// Never let a crafted URL open a class this teacher does not own.
if (!$activeClassRow) {
    $activeClassRow = $attendanceClasses[0] ?? null;
}

$activeClass = $activeClassRow ? (string) $activeClassRow->class_name : '';
$activeDisplay = $activeClassRow ? (string) $activeClassRow->display_name : '';
$cid = $activeClassRow ? (int) $activeClassRow->id : 0;

// Accept `YYYY-MM-DD` only — never hand an arbitrary string to strtotime().
$activeDate = trim((string) ($_GET['date'] ?? ''));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $activeDate) || !strtotime($activeDate)) {
    $activeDate = date('Y-m-d');
}

// Fetch Students
/*
 * The roster MUST come from the class the teacher selected.
 *
 * Local data proves why `current_class` alone is not safe here: every learner's
 * `student_academic.current_class` still reads "Primary 2" (a stale backfill),
 * so a name match pulled the whole school into one class's sheet. `class_id` is
 * the column every other portal writes and reads, so it is the authority; the
 * name match is only a fallback for rows whose class_id was never set.
 */
$students = [];
if ($cid > 0) {
    $db->query("SELECT s.id, CONCAT(s.first_name, ' ', s.last_name) as full_name, s.student_id, s.admission_no, s.passport, s.gender 
                FROM students s 
                JOIN student_academic sa ON s.id = sa.student_id 
                WHERE sa.class_id = :cid
                ORDER BY s.last_name ASC, s.first_name ASC");
    $db->bind(':cid', $cid);
    $students = $db->resultSet() ?: [];

    /*
     * Fallback only when the class has NO learner tagged with its id: match the
     * recorded class name (older imports never set class_id). This must never
     * be OR-ed with the id match — a stale `current_class` name would then pull
     * unrelated learners into the same sheet.
     */
    if (empty($students) && trim($activeClass) !== '') {
        $db->query("SELECT s.id, CONCAT(s.first_name, ' ', s.last_name) as full_name, s.student_id, s.admission_no, s.passport, s.gender 
                    FROM students s 
                    JOIN student_academic sa ON s.id = sa.student_id 
                    WHERE sa.current_class = :c
                      AND (sa.arm = :arm OR COALESCE(sa.arm, '') = '' OR COALESCE(:arm, '') = '')
                    ORDER BY s.last_name ASC, s.first_name ASC");
        $db->bind(':c', $activeClass);
        $db->bind(':arm', trim((string) ($activeClassRow->arm ?? '')));
        $students = $db->resultSet() ?: [];
    }
}

// Fetch Existing Attendance for Date & Class
$existing = [];
if ($cid > 0) {
    $db->query("SELECT * FROM attendance WHERE date = :date AND class_id = :cid");
    $db->bind(':date', $activeDate);
    $db->bind(':cid', $cid);
    $existing_raw = $db->resultSet() ?: [];
    foreach($existing_raw as $r) { 
        $existing[$r->student_id] = $r; 
    }
}

// Handle Attendance Save Submission
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') == 'POST' && isset($_POST['save_attendance'])) {
    security_csrf_guard();

    /*
     * Re-resolve the class from the POSTed sheet itself.
     *
     * The register form posts no class field (the class lives in the URL), so a
     * POST straight back to /staff/attendance would fall through to the
     * teacher's FIRST class and write marks to the wrong sheet. Each learner is
     * verified against a class the teacher owns before anything is written.
     */
    $postedIds = array_values(array_filter(array_map('intval', array_keys((array) ($_POST['attendance'] ?? [])))));
    if (($cid <= 0 || empty($students)) && $postedIds) {
        $inList = implode(',', $postedIds);
        $db->query("SELECT sa.class_id, COUNT(*) AS n
                    FROM student_academic sa
                    WHERE sa.student_id IN ($inList) AND sa.class_id > 0
                    GROUP BY sa.class_id
                    ORDER BY n DESC");
        foreach (($db->resultSet() ?: []) as $row) {
            $rowClassId = (int) $row->class_id;
            if (isset($myOwnedClassIds[$rowClassId])) {
                $cid = $rowClassId;
                $activeClassRow = null;
                foreach ($attendanceClasses as $c) {
                    if ((int) $c->id === $rowClassId) { $activeClassRow = $c; break; }
                }
                $activeClass   = (string) ($activeClassRow->class_name ?? '');
                $activeDisplay = (string) ($activeClassRow->display_name ?? '');
                break;
            }
        }

        if ($activeClassRow) {
            $db->query("SELECT s.id FROM students s
                        JOIN student_academic sa ON s.id = sa.student_id
                        WHERE sa.class_id = :cid");
            $db->bind(':cid', $cid);
            $students = $db->resultSet() ?: [];
        } else {
            redirect('/staff/academics/classes', 'You can only mark attendance for your own class.', 'error');
        }
    }

    $term = currentTermName();
    $session = currentSessionName();

    // Only learners on THIS sheet may be written — a crafted POST must not be
    // able to mark another class (or the whole school) present.
    $roster = [];
    foreach ($students as $st) {
        $roster[(int) $st->id] = true;
    }

    $allowedStatus = ['Present', 'Absent', 'Late', 'Excused'];
    $allowedReason = ['Sick', 'Travel', 'Family Emergency', 'School Event', 'Unknown'];
    $saved = 0;

    if ($cid > 0 && !empty($_POST['attendance']) && is_array($_POST['attendance'])) {
        $db->beginTransaction();
        try {
            foreach ($_POST['attendance'] as $sid => $data) {
                $sid = (int) $sid;
                if ($sid <= 0 || !isset($roster[$sid])) {
                    continue;   // not on this class's sheet
                }

                $status = (string) ($data['status'] ?? 'Present');
                if (!in_array($status, $allowedStatus, true)) {
                    $status = 'Present';
                }

                $timeIn = trim((string) ($data['time_in'] ?? ''));
                if ($timeIn === '' || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $timeIn)) {
                    $timeIn = null;
                } elseif (strlen($timeIn) === 5) {
                    $timeIn .= ':00';   // <input type="time"> posts HH:MM
                }

                $reason = (string) ($data['reason'] ?? 'Unknown');
                if (!in_array($reason, $allowedReason, true)) {
                    $reason = 'Unknown';
                }

                $db->query("INSERT INTO attendance (student_id, class_id, date, day_of_week, status, time_in, reason_category, term, session, marked_by) 
                            VALUES (:sid, :cid, :date, :dow, :status, :time_in, :reason, :term, :sess, :mid)
                            ON DUPLICATE KEY UPDATE status = :status, time_in = :time_in, reason_category = :reason,
                                                    class_id = :cid, marked_by = :mid, term = :term, session = :sess");
                $db->bind(':sid', $sid);
                $db->bind(':cid', $cid);
                $db->bind(':date', $activeDate);
                $db->bind(':dow', date('l', strtotime($activeDate)));
                $db->bind(':status', $status);
                $db->bind(':time_in', $timeIn);
                $db->bind(':reason', $reason);
                $db->bind(':term', $term);
                $db->bind(':sess', $session);
                $db->bind(':mid', $staff_id);
                $db->execute();

                /*
                 * Mirror the running totals into `student_reports`, exactly like
                 * the admin screen does. Without this the report card's
                 * attendance block stayed at whatever the office last wrote.
                 */
                $db->query("SELECT COUNT(*) AS total,
                                   SUM(CASE WHEN status IN ('Present','Late') THEN 1 ELSE 0 END) AS present
                            FROM attendance
                            WHERE student_id = :sid AND term = :term AND session = :sess");
                $db->bind(':sid', $sid);
                $db->bind(':term', $term);
                $db->bind(':sess', $session);
                $counts = $db->single();

                $tot  = (int) ($counts->total ?? 0);
                $pres = (int) ($counts->present ?? 0);
                $pct  = $tot > 0 ? round(($pres / $tot) * 100, 2) : 0;

                $db->query("INSERT INTO student_reports (student_id, class_id, term, session,
                                                         total_days_school, days_present, days_absent, attendance_percentage)
                            VALUES (:sid, :cid, :term, :sess, :td, :dp, :da, :ap)
                            ON DUPLICATE KEY UPDATE total_days_school = :td, days_present = :dp,
                                                    days_absent = :da, attendance_percentage = :ap");
                $db->bind(':sid', $sid);
                $db->bind(':cid', $cid);
                $db->bind(':term', $term);
                $db->bind(':sess', $session);
                $db->bind(':td', $tot);
                $db->bind(':dp', $pres);
                $db->bind(':da', max(0, $tot - $pres));
                $db->bind(':ap', $pct);
                $db->execute();

                $saved++;
            }

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[staff/attendance] save failed: ' . $e->getMessage());
            $_SESSION['flash_msg']  = 'Attendance could not be saved. Please try again.';
            $_SESSION['flash_type'] = 'error';
            redirect('/staff/attendance/class/' . rawurlencode(classUuid($db, $cid)) . '?date=' . urlencode($activeDate));
        }
    }

    if ($saved > 0) {
        logActivity('staff', $staff_id, 'Marked attendance for class #' . $cid . ' on ' . $activeDate);
        $_SESSION['flash_msg'] = "Attendance saved for " . $activeDisplay . " — " . date('M d, Y', strtotime($activeDate)) . ".";
        $_SESSION['flash_type'] = "success";
    } else {
        $_SESSION['flash_msg'] = "Nothing was saved — no learner on this sheet was submitted.";
        $_SESSION['flash_type'] = "error";
    }

    redirect('/staff/attendance/class/' . rawurlencode(classUuid($db, $cid)) . '?date=' . urlencode($activeDate));
}

$totalStudents = count($students);

render_header("Attendance");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Daily Attendance</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Class: <strong class="text-brand-blue"><?php echo htmlspecialchars($activeDisplay); ?></strong> &middot; Mark presence, punctuality, and pupil absenteeism.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/staff/academics/classes" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-arrow-left text-xs"></i> Assigned Classes
            </a>
            <?php if (!empty($students)): ?>
                <button type="button" onclick="markAllPresent()" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-xs font-semibold text-emerald-800 hover:bg-emerald-100 transition-all shadow-sm cursor-pointer">
                    <i class="fas fa-check-double text-xs"></i> Mark All Present
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- FILTER BAR -->
    <?php if ($scopeEmpty): ?>
        <div class="card p-8 text-center mb-6">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:#eef2f7; color:var(--brand-blue);">
                <i class="fas fa-lock text-xl"></i>
            </div>
            <h3 class="text-base font-bold m-0 mb-2" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Attendance is for class teachers only</h3>
            <p class="text-sm text-[#5a6678] m-0 mb-1">
                Only the class teacher of a class can mark its attendance. You are not the class teacher of any class yet.
            </p>
            <p class="text-sm text-[#9aa3b0] m-0">
                Ask the school office to set you as class teacher under
                <strong>Teachers &amp; Staff &rarr; Assign Academics</strong>.
            </p>
        </div>
    <?php else: ?>
    <div class="card p-4 mb-6">
        <form action="" method="GET" id="attendanceFilter" class="flex flex-col sm:flex-row gap-3 items-center justify-between">
            <div class="flex flex-wrap items-center gap-3 w-full sm:w-auto">
                <div class="flex items-center gap-2">
                    <label class="text-xs font-semibold text-slate-600 m-0">Class:</label>
                    <select name="class" onchange="submitAttendanceFilter()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs outline-none text-slate-800 font-medium h-[38px] focus:border-brand-blue" style="min-width:180px;">
                        <?php foreach ($attendanceClasses as $c): ?>
                            <option value="<?php echo rawurlencode(classUuid($db, (int) $c->id)); ?>" <?php echo $cid === (int) $c->id ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($c->display_name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="flex items-center gap-2">
                    <label class="text-xs font-semibold text-slate-600 m-0">Date:</label>
                    <input type="date" name="date" value="<?php echo htmlspecialchars($activeDate); ?>" onchange="submitAttendanceFilter()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs outline-none text-slate-800 font-medium h-[38px] focus:border-brand-blue">
                </div>
            </div>

            <div class="text-xs text-slate-500 font-medium">
                Showing <strong class="text-slate-800"><?php echo $totalStudents; ?></strong> students for <?php echo htmlspecialchars(date('D, d M Y', strtotime($activeDate))); ?>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <?php if (!$scopeEmpty): ?>
    <!-- ATTENDANCE REGISTER FORM -->
    <form action="" method="POST">
        <?php echo csrf_field(); ?>
        <div class="card p-0 overflow-hidden mb-6">
            <div class="p-4 border-b border-[#E6E8EC] flex items-center justify-between">
                <h3 class="text-base font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">
                    Attendance Sheet &mdash; <?php echo htmlspecialchars($activeDisplay); ?>
                </h3>
                <span class="pill pill-info"><?php echo date('M d, Y', strtotime($activeDate)); ?></span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr>
                            <th>Active Student</th>
                            <th class="text-center">Status</th>
                            <th class="text-center w-36">Time In</th>
                            <th class="w-52">Observation / Note</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($students)): ?>
                            <tr>
                                <td colspan="4" class="text-center py-12 text-slate-400">
                                    <i class="fas fa-users-slash text-2xl text-slate-300 mb-2 block"></i>
                                    No students localized for this class class.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach($students as $s): ?>
                            <?php 
                                $ex = $existing[$s->id] ?? null;
                                $st = $ex->status ?? 'Present';
                                $initials = portal_name_initials($s->full_name, 'ST');
                            ?>
                            <tr>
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
                                            <div class="font-semibold text-xs text-slate-900"><?php echo htmlspecialchars($s->full_name); ?></div>
                                            <div class="font-mono text-[11px] text-slate-400"><?php echo htmlspecialchars($s->admission_no ?? $s->student_id); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="flex items-center justify-center gap-1.5">
                                        <label class="cursor-pointer">
                                            <input type="radio" name="attendance[<?php echo $s->id; ?>][status]" value="Present" <?php echo ($st == 'Present') ? 'checked' : ''; ?> class="hidden peer status-radio status-present">
                                            <span class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-50 border border-slate-200 text-xs font-bold text-slate-400 peer-checked:bg-emerald-50 peer-checked:border-emerald-500 peer-checked:text-emerald-700 transition-all shadow-sm" title="Present">P</span>
                                        </label>
                                        <label class="cursor-pointer">
                                            <input type="radio" name="attendance[<?php echo $s->id; ?>][status]" value="Absent" <?php echo ($st == 'Absent') ? 'checked' : ''; ?> class="hidden peer status-radio">
                                            <span class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-50 border border-slate-200 text-xs font-bold text-slate-400 peer-checked:bg-rose-50 peer-checked:border-rose-500 peer-checked:text-rose-700 transition-all shadow-sm" title="Absent">A</span>
                                        </label>
                                        <label class="cursor-pointer">
                                            <input type="radio" name="attendance[<?php echo $s->id; ?>][status]" value="Late" <?php echo ($st == 'Late') ? 'checked' : ''; ?> class="hidden peer status-radio">
                                            <span class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-50 border border-slate-200 text-xs font-bold text-slate-400 peer-checked:bg-amber-50 peer-checked:border-amber-500 peer-checked:text-amber-700 transition-all shadow-sm" title="Late">L</span>
                                        </label>
                                        <label class="cursor-pointer">
                                            <input type="radio" name="attendance[<?php echo $s->id; ?>][status]" value="Excused" <?php echo ($st == 'Excused') ? 'checked' : ''; ?> class="hidden peer status-radio">
                                            <span class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-50 border border-slate-200 text-xs font-bold text-slate-400 peer-checked:bg-blue-50 peer-checked:brand-blue peer-checked:brand-blue transition-all shadow-sm" title="Excused">E</span>
                                        </label>
                                    </div>
                                </td>
                                <td>
                                    <input type="time" name="attendance[<?php echo $s->id; ?>][time_in]" value="<?php echo htmlspecialchars($ex->time_in ?? ''); ?>" class="w-full bg-slate-50 border border-slate-200 rounded-lg text-xs text-slate-800 text-center py-1 px-2 outline-none focus:border-brand-blue">
                                </td>
                                <td>
                                    <select name="attendance[<?php echo $s->id; ?>][reason]" class="w-full bg-slate-50 border border-slate-200 rounded-lg text-xs text-slate-700 py-1 px-2 outline-none focus:border-brand-blue">
                                        <option value="Unknown">Normal / None</option>
                                        <option value="Sick" <?php echo ($ex && $ex->reason_category == 'Sick') ? 'selected' : ''; ?>>Medical / Sick</option>
                                        <option value="Travel" <?php echo ($ex && $ex->reason_category == 'Travel') ? 'selected' : ''; ?>>Authorized Travel</option>
                                        <option value="Family Emergency" <?php echo ($ex && $ex->reason_category == 'Family Emergency') ? 'selected' : ''; ?>>Family Logistics</option>
                                    </select>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if (!empty($students)): ?>
                <div class="p-4 border-t border-[#E6E8EC] bg-slate-50/50 flex items-center justify-between">
                    <span class="text-xs text-slate-500">
                        <strong class="text-slate-800"><?php echo $totalStudents; ?></strong> students listed
                    </span>
                    <button type="submit" name="save_attendance" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-5 py-2.5 rounded-xl shadow transition-all cursor-pointer">
                        <i class="fas fa-save text-xs"></i> Save Attendance Register
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </form>
    <?php endif; ?>

</div>

<script>
/*
 * The class + date live in the PATH (/staff/attendance/class/<uuid>?date=…),
 * so the filter navigates instead of reloading with ?class_id=.
 */
function submitAttendanceFilter() {
    const form = document.getElementById('attendanceFilter');
    if (!form) { return; }
    const uuid = form.querySelector('select[name="class"]').value;
    const date = form.querySelector('input[name="date"]').value;
    window.location.href = '/staff/attendance/class/' + encodeURIComponent(uuid)
        + (date ? '?date=' + encodeURIComponent(date) : '');
}

function markAllPresent() {
    document.querySelectorAll('.status-present').forEach(radio => {
        radio.checked = true;
    });
}
</script>

<?php render_footer(); ?>
