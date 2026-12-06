<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

// Canonical path: /manage/attendance/view/{class uuid}
adminRouteCanonicalize('view.php');
$classUuid = adminRouteIdentifier('view.php');
if ($classUuid === '') {
    redirect('/manage/attendance', 'Select a class.', 'error');
}
$term = activeTerm();
$session = activeSession();

$db = new Database();

// Resolve Class
$db->query("SELECT * FROM classes WHERE uuid = :uuid LIMIT 1");
$db->bind(':uuid', $classUuid);
$class = $db->single();
if (!$class) {
    redirect('/manage/attendance', 'Class not found.', 'error');
}
$classId = (int) $class->id;

// Student List with Stats (Resilient query joining student_academic & classes)
$db->query("SELECT s.*, sa.current_class, sa.arm as student_arm,
                   sr.attendance_percentage, sr.days_present, sr.total_days_school,
                   (SELECT COUNT(*) FROM attendance a WHERE a.student_id = s.id AND a.term = :term1 AND a.session = :sess1) as live_total,
                   (SELECT COUNT(*) FROM attendance a WHERE a.student_id = s.id AND a.term = :term2 AND a.session = :sess2 AND (a.status = 'Present' OR a.status = 'Late')) as live_present
            FROM students s
            JOIN student_academic sa ON s.id = sa.student_id
            LEFT JOIN student_reports sr ON s.id = sr.student_id AND sr.term = :term AND sr.session = :sess
            WHERE sa.class_id = :cid OR (sa.current_class = :cname AND (sa.arm = :arm OR :arm = ''))
            ORDER BY s.last_name ASC, s.first_name ASC");
$db->bind(':term', $term);
$db->bind(':sess', $session);
$db->bind(':term1', $term);
$db->bind(':sess1', $session);
$db->bind(':term2', $term);
$db->bind(':sess2', $session);
$db->bind(':cid', $classId);
$db->bind(':cname', $class->class_name);
$db->bind(':arm', $class->arm ?? '');
$students = $db->resultSet() ?: [];

// Recent Attendance by Date for this class
$db->query("SELECT date, status, COUNT(*) as count 
            FROM attendance 
            WHERE class_id = :cid AND term = :term AND session = :sess 
            GROUP BY date, status 
            ORDER BY date DESC LIMIT 30");
$db->bind(':cid', $classId);
$db->bind(':term', $term);
$db->bind(':sess', $session);
$rawHistory = $db->resultSet() ?: [];

$history = [];
foreach ($rawHistory as $rh) {
    if (!isset($history[$rh->date])) {
        $history[$rh->date] = ['Present' => 0, 'Absent' => 0, 'Late' => 0, 'Excused' => 0];
    }
    $history[$rh->date][$rh->status] = (int) $rh->count;
}

$today = date('Y-m-d');
$isMarked = isset($history[$today]);

// Metrics calculation
$totalStudents = count($students);
$perfectCount = 0;
$criticalCount = 0;
$totalAttSum = 0;

foreach ($students as $s) {
    $tot = (int) ($s->total_days_school ?: $s->live_total);
    $pres = (int) ($s->days_present ?: $s->live_present);
    $pct = ($tot > 0) ? round(($pres / $tot) * 100) : 100;
    $s->computed_pct = $pct;
    $s->computed_total = $tot;
    $s->computed_present = $pres;
    $totalAttSum += $pct;

    if ($pct >= 100) $perfectCount++;
    if ($tot > 0 && $pct < 75) $criticalCount++;
}

$classAvg = ($totalStudents > 0) ? round($totalAttSum / $totalStudents) : 0;
$className = trim($class->class_name . ' ' . ($class->arm ?? ''));

render_header($className . " Attendance");
?>

<!-- Page Header -->
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                <?php echo htmlspecialchars($className); ?> &mdash; Classes
            </h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">
                Session: <strong class="text-brand-blue"><?php echo htmlspecialchars($session); ?></strong> &middot; 
                Term: <strong class="text-brand-blue"><?php echo htmlspecialchars($term); ?></strong>
            </p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="<?php echo adminManageUrl('attendance/take', $classUuid); ?>" 
           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-white text-xs font-bold shadow-sm transition-all" style="background:var(--brand-blue);">
            <i class="fas fa-edit text-[#FDC801]"></i> <?php echo $isMarked ? 'Update Register' : 'Mark Today'; ?>
        </a>
        <a href="/manage/attendance" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-arrow-left text-xs"></i> Back
        </a>
    </div>
</div>

<!-- Stat Cards -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-users"></i></div>
        <div>
            <div class="stat-number" style="color:var(--brand-blue);"><?php echo $totalStudents; ?></div>
            <div class="stat-label">Enrolled Students</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-green-50 text-green-700"><i class="fas fa-chart-line"></i></div>
        <div>
            <div class="stat-number" style="color:#006808;"><?php echo $classAvg; ?>%</div>
            <div class="stat-label">Class Mean Attendance</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-green-50 text-green-700"><i class="fas fa-star"></i></div>
        <div>
            <div class="stat-number" style="color:#006808;"><?php echo $perfectCount; ?></div>
            <div class="stat-label">Perfect Attendance (100%)</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-red-50 text-red-700"><i class="fas fa-flag"></i></div>
        <div>
            <div class="stat-number" style="color:#9b1c1c;"><?php echo $criticalCount; ?></div>
            <div class="stat-label">Chronic Risk (&lt;75%)</div>
        </div>
    </div>
</div>

<!-- Main Content Grid -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Student Roster Table (Col 2) -->
    <div class="card lg:col-span-2 p-0 overflow-hidden">
        <div class="p-4 border-b border-[#E6E8EC] bg-white flex items-center justify-between">
            <h3 class="font-bold text-brand-blue text-sm m-0" style="font-family:'Marcellus',serif;">Student Presence Standing</h3>
            <span class="text-xs text-slate-500 font-semibold"><?php echo $totalStudents; ?> students</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-[#E6E8EC] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3.5 px-4">Student</th>
                        <th class="py-3.5 px-3 text-center">Days Present / Total</th>
                        <th class="py-3.5 px-3 text-center">Presence %</th>
                        <th class="py-3.5 px-3 text-center">Standing</th>
                        <th class="py-3.5 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E6E8EC] text-xs">
                    <?php if (empty($students)): ?>
                        <tr>
                            <td colspan="5" class="py-12 text-center text-slate-400">
                                <i class="fas fa-users-slash text-2xl mb-2 block opacity-30"></i>
                                No students found enrolled in this class.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($students as $s):
                            $fullName = trim(($s->first_name ?? '') . ' ' . ($s->last_name ?? ''));
                            $initials = portal_name_initials($fullName, 'ST');
                            $score = $s->computed_pct;
                            $pillClass = ($score >= 80) ? 'pill-green' : (($score >= 70) ? 'pill-amber' : 'pill-red');
                            $pillText = ($score >= 80) ? 'Regular' : (($score >= 70) ? 'Moderate' : 'At-Risk');
                        ?>
                            <tr class="hover:bg-slate-50/60 transition-colors">
                                <td class="py-3.5 px-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl border border-slate-200 overflow-hidden bg-white text-brand-blue flex items-center justify-center font-bold text-xs shrink-0">
                                            <?php if (passport_url((string) ($s->passport ?? '')) !== ''): ?>
                                                <img src="<?php echo htmlspecialchars(passport_url((string) $s->passport), ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
                                            <?php else: ?>
                                                <span><?php echo htmlspecialchars($initials); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-bold text-brand-blue truncate"><?php echo htmlspecialchars($fullName); ?></div>
                                            <div class="text-[11px] font-mono text-slate-500"><?php echo htmlspecialchars($s->admission_no ?? ($s->student_id ?? '--')); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-3 text-center font-mono font-semibold text-slate-700">
                                    <?php echo $s->computed_present; ?> / <?php echo $s->computed_total; ?>
                                </td>
                                <td class="py-3.5 px-3 text-center">
                                    <div class="inline-flex items-center gap-1.5 font-mono font-bold text-xs text-brand-blue">
                                        <span><?php echo $score; ?>%</span>
                                    </div>
                                </td>
                                <td class="py-3.5 px-3 text-center">
                                    <span class="pill <?php echo $pillClass; ?>"><?php echo $pillText; ?></span>
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    <a href="<?php echo adminManageUrl('attendance/student-history', (string) ($s->uuid ?? $s->id)); ?>" 
                                       class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold transition-all">
                                        <i class="fas fa-history text-slate-400 text-[10px]"></i>
                                        <span>Log</span>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php render_table_footer(count($students), 1, max(1, count($students))); ?>
    </div>

    <!-- Right Column: Recent Sessions History (Col 1) -->
    <div class="space-y-6">
        <!-- Today's State Card -->
        <div class="card p-5">
            <div class="flex items-center gap-3.5">
                <div class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 <?php echo $isMarked ? 'bg-emerald-50 text-emerald-600' : 'bg-amber-50 text-amber-600'; ?>">
                    <i class="fas <?php echo $isMarked ? 'fa-check-circle text-lg' : 'fa-clock text-lg'; ?>"></i>
                </div>
                <div>
                    <div class="text-xs text-slate-400 font-semibold uppercase tracking-wider">Today's Marking</div>
                    <div class="font-bold text-base text-brand-blue"><?php echo $isMarked ? 'Completed' : 'Pending Register'; ?></div>
                    <div class="text-xs text-slate-500 mt-0.5"><?php echo date('D, d M Y'); ?></div>
                </div>
            </div>
            <div class="mt-4 pt-3 border-t border-[#E6E8EC]">
                <a href="<?php echo adminManageUrl('attendance/take', $classUuid); ?>"
                   class="w-full inline-flex items-center justify-center gap-2 py-2 rounded-xl text-xs font-bold transition-all shadow-sm text-white"
                   style="background:var(--brand-blue);">
                    <i class="fas fa-calendar-check text-[#FDC801]"></i>
                    <span><?php echo $isMarked ? 'Review / Edit Register' : 'Take Roll Call'; ?></span>
                </a>
            </div>
        </div>

        <!-- Recent Session Log Card -->
        <div class="card p-5">
            <h4 class="font-serif text-sm font-bold text-brand-blue pb-3 mb-3 border-b border-[#E6E8EC] flex items-center justify-between">
                <span>Recent Daily Records</span>
                <span class="text-xs text-slate-400 font-sans font-normal"><?php echo count($history); ?> recorded</span>
            </h4>

            <?php if (empty($history)): ?>
                <p class="text-xs text-slate-400 italic text-center py-6">No historical records logged for this class yet.</p>
            <?php else: ?>
                <div class="space-y-2.5 max-h-[360px] overflow-y-auto custom-scrollbar pr-1">
                    <?php foreach ($history as $hDate => $hStats): ?>
                        <div class="p-3 rounded-xl bg-slate-50/70 border border-[#E6E8EC] flex items-center justify-between">
                            <div>
                                <div class="font-bold text-xs text-brand-blue"><?php echo date('D, d M Y', strtotime($hDate)); ?></div>
                                <div class="text-[11px] text-slate-400 mt-0.5">
                                    <span class="text-emerald-600 font-semibold">P: <?php echo $hStats['Present']; ?></span> &middot; 
                                    <span class="text-rose-600 font-semibold">A: <?php echo $hStats['Absent']; ?></span> &middot; 
                                    <span class="text-amber-600 font-semibold">L: <?php echo $hStats['Late']; ?></span>
                                </div>
                            </div>
                            <span class="pill <?php echo ($hStats['Absent'] == 0) ? 'pill-green' : 'pill-blue'; ?>" style="font-size:10px;">
                                <?php echo ($hStats['Absent'] == 0) ? '100% Full' : ($hStats['Present'] . ' Present'); ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php render_footer(); ?>
