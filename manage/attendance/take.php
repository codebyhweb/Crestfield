<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

// Canonical path: /manage/attendance/take/{class uuid}
adminRouteCanonicalize('take.php');
$classUuid = adminRouteIdentifier('take.php');
if ($classUuid === '') {
    redirect('/manage/attendance', 'Select a class.', 'error');
}
$date = date('Y-m-d');
$term = activeTerm();
$session = activeSession();

$db = new Database();

// Resolve ID from UUID
$db->query("SELECT * FROM classes WHERE uuid = :uuid LIMIT 1");
$db->bind(':uuid', $classUuid);
$class = $db->single();
if (!$class) {
    redirect('/manage/attendance', 'Invalid class.', 'error');
}
$classId = (int) $class->id;

// Handle Attendance Marking
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_attendance'])) {
    $db->beginTransaction();
    try {
        if (!empty($_POST['status']) && is_array($_POST['status'])) {
            foreach ($_POST['status'] as $sid => $status) {
                $sid = (int) $sid;
                $reason = trim($_POST['reason'][$sid] ?? 'Unknown');
                $timeIn = ($status == 'Present' || $status == 'Late') ? date('H:i:s') : null;

                $db->query("INSERT INTO attendance (student_id, class_id, date, status, reason_category, time_in, term, session, marked_by)
                            VALUES (:sid, :cid, :date, :stat, :reason, :tin, :term, :sess, :mb)
                            ON DUPLICATE KEY UPDATE status = VALUES(status),
                                                    reason_category = VALUES(reason_category),
                                                    time_in = VALUES(time_in)");

                $db->bind(':sid', $sid);
                $db->bind(':cid', $classId);
                $db->bind(':date', $date);
                $db->bind(':stat', $status);
                $db->bind(':reason', $reason);
                $db->bind(':tin', $timeIn);
                $db->bind(':term', $term);
                $db->bind(':sess', $session);
                $db->bind(':mb', $_SESSION['admin_id'] ?? 1);
                $db->execute();

                // Update summaries in student_reports
                $db->query("SELECT COUNT(CASE WHEN status = 'Present' OR status = 'Late' THEN 1 END) as present,
                                   COUNT(*) as total 
                            FROM attendance 
                            WHERE student_id = :sid AND term = :term AND session = :sess");
                $db->bind(':sid', $sid);
                $db->bind(':term', $term);
                $db->bind(':sess', $session);
                $counts = $db->single();

                $tot = (int) ($counts->total ?? 0);
                $pres = (int) ($counts->present ?? 0);
                $percent = ($tot > 0) ? round(($pres / $tot) * 100, 2) : 0;

                $db->query("INSERT INTO student_reports (student_id, class_id, term, session, total_days_school, days_present, days_absent, attendance_percentage)
                            VALUES (:sid, :cid, :term, :sess, :td, :dp, :da, :ap)
                            ON DUPLICATE KEY UPDATE total_days_school = :td, days_present = :dp, days_absent = :da, attendance_percentage = :ap");
                $db->bind(':sid', $sid);
                $db->bind(':cid', $classId);
                $db->bind(':term', $term);
                $db->bind(':sess', $session);
                $db->bind(':td', $tot);
                $db->bind(':dp', $pres);
                $db->bind(':da', max(0, $tot - $pres));
                $db->bind(':ap', $percent);
                $db->execute();
            }
        }

        $db->commit();
        setFlashAndReload("Daily attendance register for " . $class->class_name . " successfully recorded!", "success", "/manage/attendance");
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        setFlashAndReload("Error marking attendance: " . $e->getMessage(), "error");
    }
}

// Fetch Students enrolled in this class
$db->query("SELECT s.*, sa.current_class, sa.arm as student_arm, a.status as today_status, a.reason_category
            FROM students s 
            JOIN student_academic sa ON s.id = sa.student_id 
            LEFT JOIN attendance a ON s.id = a.student_id AND a.date = :date
            WHERE sa.class_id = :cid OR (sa.current_class = :cname AND (sa.arm = :arm OR :arm = ''))
            ORDER BY s.last_name ASC, s.first_name ASC");
$db->bind(':date', $date);
$db->bind(':cid', $classId);
$db->bind(':cname', $class->class_name);
$db->bind(':arm', $class->arm ?? '');
$students = $db->resultSet() ?: [];

$className = trim($class->class_name . ' ' . ($class->arm ?? ''));
render_header("Take Attendance: " . $className);
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                Attendance Register &mdash; <?php echo htmlspecialchars($className); ?>
            </h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">
                Marking presence for <strong class="text-brand-blue"><?php echo date('l, d F Y'); ?></strong> &middot; 
                Term: <strong class="text-brand-blue"><?php echo htmlspecialchars($term); ?></strong>
            </p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <button type="button" onclick="markAllPresent()" 
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-bold text-emerald-700 hover:bg-emerald-50 transition-all shadow-sm cursor-pointer">
            <i class="fas fa-check-double text-emerald-600"></i> Mark All Present
        </button>
        <a href="/manage/attendance" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-arrow-left text-xs"></i> Registers Hub
        </a>
    </div>
</div>

<form action="" method="POST" id="attendanceForm" class="space-y-6">
    <!-- Quick Search Card -->
    <div class="card p-3.5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="relative flex-1 min-w-[220px]">
                <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                <input type="text" id="studentSearch" placeholder="Filter students by name or admission number..." 
                       class="w-full pl-9 pr-4 py-2 border border-[#E6E8EC] rounded-xl text-xs outline-none focus:border-brand-blue transition-all bg-slate-50/50">
            </div>
            <span class="text-xs font-semibold text-slate-500">
                <strong class="text-brand-blue"><?php echo count($students); ?></strong> students on register
            </span>
        </div>
    </div>

    <!-- Attendance Table Card -->
    <div class="card p-0 overflow-hidden">
        <div class="p-4 border-b border-[#E6E8EC] bg-white flex items-center justify-between">
            <h3 class="font-bold text-brand-blue text-sm m-0" style="font-family:'Marcellus',serif;">Student Roster</h3>
            <span class="text-xs text-slate-400">P = Present, A = Absent, L = Late, E = Excused</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-[#E6E8EC] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3.5 px-4">Student Identity</th>
                        <th class="py-3.5 px-3 text-center" style="width: 220px;">Presence Status</th>
                        <th class="py-3.5 px-4" style="width: 260px;">Reason Category</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E6E8EC] text-xs" id="studentTableBody">
                    <?php if (empty($students)): ?>
                        <tr>
                            <td colspan="3" class="py-12 text-center text-slate-400">
                                <i class="fas fa-user-slash text-2xl mb-2 block opacity-30"></i>
                                No active students currently assigned to this class.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($students as $s):
                            $currentStat = $s->today_status ?: 'Present';
                            $fullName = trim(($s->first_name ?? '') . ' ' . ($s->last_name ?? ''));
                            $initials = portal_name_initials($fullName, 'ST');
                            $admNo = $s->admission_no ?? ($s->student_id ?? '--');
                        ?>
                            <tr class="hover:bg-slate-50/60 transition-colors student-row" 
                                data-name="<?php echo strtolower($fullName); ?>" 
                                data-id="<?php echo strtolower($admNo); ?>">
                                <td class="py-3.5 px-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl border border-slate-200 overflow-hidden bg-white text-brand-blue flex items-center justify-center font-bold text-xs shrink-0">
                                            <?php if (passport_url((string) ($s->passport ?? '')) !== ''): ?>
                                                <img src="<?php echo htmlspecialchars(passport_url((string) $s->passport), ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
                                            <?php else: ?>
                                                <span><?php echo htmlspecialchars($initials); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-bold text-brand-blue truncate"><?php echo htmlspecialchars($fullName); ?></div>
                                            <div class="text-[11px] font-mono text-slate-500 mt-0.5"><?php echo htmlspecialchars($admNo); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-3">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <?php 
                                        $statusOptions = [
                                            'Present' => ['code' => 'P', 'bg' => 'peer-checked:bg-emerald-500 peer-checked:text-white peer-checked:border-emerald-600', 'hover' => 'hover:border-emerald-300'],
                                            'Absent'  => ['code' => 'A', 'bg' => 'peer-checked:bg-rose-500 peer-checked:text-white peer-checked:border-rose-600', 'hover' => 'hover:border-rose-300'],
                                            'Late'    => ['code' => 'L', 'bg' => 'peer-checked:bg-amber-400 peer-checked:text-slate-900 peer-checked:border-amber-500', 'hover' => 'hover:border-amber-300'],
                                            'Excused' => ['code' => 'E', 'bg' => 'peer-checked:bg-blue-600 peer-checked:text-white peer-checked:border-blue-700', 'hover' => 'hover:border-blue-300'],
                                        ];
                                        foreach ($statusOptions as $label => $opt):
                                            $checked = ($currentStat === $label) ? 'checked' : '';
                                        ?>
                                            <label class="cursor-pointer">
                                                <input type="radio" name="status[<?php echo $s->id; ?>]" value="<?php echo $label; ?>" 
                                                       class="peer hidden attendance-radio" data-status="<?php echo $label; ?>" <?php echo $checked; ?>>
                                                <div class="w-8 h-8 rounded-lg border border-slate-200 bg-white text-slate-500 flex items-center justify-center font-bold text-xs transition-all shadow-2xs <?php echo $opt['bg']; ?> <?php echo $opt['hover']; ?>">
                                                    <?php echo $opt['code']; ?>
                                                </div>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="flex items-center gap-2">
                                        <select name="reason[<?php echo $s->id; ?>]" 
                                                class="bg-slate-50 border border-[#E6E8EC] rounded-lg px-2.5 py-1.5 text-xs text-slate-700 outline-none focus:border-brand-blue focus:bg-white transition-all w-full">
                                            <option value="Unknown" <?php echo (($s->reason_category ?? '') === 'Unknown') ? 'selected' : ''; ?>>Category</option>
                                            <option value="Sick" <?php echo (($s->reason_category ?? '') === 'Sick') ? 'selected' : ''; ?>>Sick / Illness</option>
                                            <option value="Travel" <?php echo (($s->reason_category ?? '') === 'Travel') ? 'selected' : ''; ?>>Travel</option>
                                            <option value="Emergency" <?php echo (($s->reason_category ?? '') === 'Emergency') ? 'selected' : ''; ?>>Emergency</option>
                                            <option value="Event" <?php echo (($s->reason_category ?? '') === 'Event') ? 'selected' : ''; ?>>School Event</option>
                                            <option value="Unexcused" <?php echo (($s->reason_category ?? '') === 'Unexcused') ? 'selected' : ''; ?>>Unexcused Absence</option>
                                        </select>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-[#E6E8EC] bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-3">
            <span class="text-xs text-slate-500">Committing registers updates attendance records and student attendance scores.</span>
            <button type="submit" name="submit_attendance" 
                    class="inline-flex items-center gap-2 px-6 py-2.5 bg-brand-blue hover:bg-[#022c61] text-white rounded-xl text-xs font-bold transition-all shadow-sm">
                <i class="fas fa-check-circle text-[#FDC801]"></i>
                <span>Save Attendance Register</span>
            </button>
        </div>
    </div>
</form>

<script>
function markAllPresent() {
    document.querySelectorAll('.attendance-radio[data-status="Present"]').forEach(radio => {
        radio.checked = true;
    });
}

document.getElementById('studentSearch')?.addEventListener('input', function(e) {
    const term = e.target.value.toLowerCase().trim();
    document.querySelectorAll('.student-row').forEach(row => {
        const name = row.getAttribute('data-name') || '';
        const id = row.getAttribute('data-id') || '';
        row.style.display = (name.includes(term) || id.includes(term)) ? '' : 'none';
    });
});
</script>

<?php render_footer(); ?>
