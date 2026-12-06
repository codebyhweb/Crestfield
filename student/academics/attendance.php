<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if (!isset($_SESSION['student_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$sid   = $_SESSION['student_id'];
$month = (int) ($_GET['month'] ?? date('m'));
$year  = (int) ($_GET['year'] ?? date('Y'));
if ($month < 1 || $month > 12) { $month = (int) date('m'); }

// 1. Overall standing
$db->query("SELECT 
            COUNT(*) as total, 
            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late
            FROM attendance WHERE student_id = :sid");
$db->bind(':sid', $sid);
$stats = $db->single();

$total    = (int) ($stats->total ?? 0);
$present  = (int) ($stats->present ?? 0);
$absent   = (int) ($stats->absent ?? 0);
$late     = (int) ($stats->late ?? 0);
$pct      = ($total > 0) ? (int) round(($present / $total) * 100) : 0;

// 2. Monthly register
$db->query("SELECT date, status, reason_category AS remarks
            FROM attendance 
            WHERE student_id = :sid AND MONTH(date) = :m AND YEAR(date) = :y
            ORDER BY date DESC");
$db->bind(':sid', $sid);
$db->bind(':m', $month);
$db->bind(':y', $year);
$monthly_records = $db->resultSet() ?: [];

render_student_header("Attendance");

$monthLinks = '';
for ($i = (int) date('n'); $i >= (int) date('n') - 3; $i--) {
    $mVal  = ($i <= 0) ? $i + 12 : $i;
    $mName = date('F', mktime(0, 0, 0, $mVal, 10));
    $active = ((int) $month === (int) $mVal);
    $monthLinks .= '<a href="?month=' . (int) $mVal . '&year=' . (int) $year . '" class="px-3.5 py-2 rounded-lg text-xs font-semibold no-underline transition-all '
        . ($active ? 'bg-brand-blue text-white shadow-sm' : 'bg-white border border-[#E6E8EC] text-[#3a4250] hover:bg-slate-50')
        . '">' . htmlspecialchars($mName, ENT_QUOTES, 'UTF-8') . '</a>';
}

student_page_header(
    'Attendance Record',
    'Daily register, punctuality and monthly attendance summary.',
    $monthLinks
);
?>

<!-- Metric cards -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-percent"></i></div>
        <div>
            <div class="stat-number" style="color:#006808;"><?php echo $pct; ?>%</div>
            <div class="stat-label">Attendance Rate</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-calendar-check"></i></div>
        <div>
            <div class="stat-number" style="color:var(--brand-blue);"><?php echo $total; ?></div>
            <div class="stat-label">Total Sessions</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-check"></i></div>
        <div>
            <div class="stat-number" style="color:#006808;"><?php echo $present; ?></div>
            <div class="stat-label">Days Present</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-rose-50 text-rose-600"><i class="fas fa-xmark"></i></div>
        <div>
            <div class="stat-number" style="color:#dc2626;"><?php echo $absent; ?></div>
            <div class="stat-label">Days Absent</div>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-4 gap-6 items-start">

    <!-- Sidebar -->
    <div class="lg:col-span-1 space-y-6">
        <div class="card m-0">
            <h3 class="m-0 mb-3">Summary</h3>
            <div class="space-y-3">
                <div>
                    <div class="flex items-center justify-between text-xs mb-1.5">
                        <span class="text-[#5a6678]">Present</span>
                        <span class="font-semibold" style="color:#006808;"><?php echo $pct; ?>%</span>
                    </div>
                    <div class="h-1.5 w-full rounded-full bg-[#eef1f5] overflow-hidden">
                        <div class="h-full rounded-full" style="width: <?php echo $pct; ?>%; background:#006808;"></div>
                    </div>
                </div>
                <div class="flex items-center justify-between text-[13px] pt-1">
                    <span class="text-[#5A6678]">Late arrivals</span>
                    <span class="font-semibold" style="color:var(--brand-blue);"><?php echo $late; ?></span>
                </div>
                <div class="flex items-center justify-between text-[13px]">
                    <span class="text-[#5A6678]">Absences</span>
                    <span class="font-semibold" style="color:#dc2626;"><?php echo $absent; ?></span>
                </div>
            </div>
        </div>

        <div class="card m-0">
            <h3 class="m-0 mb-3">Standing</h3>
            <div class="flex items-start gap-2.5 text-[13px]">
                <i class="fas fa-circle-info text-xs mt-0.5 shrink-0" style="color:var(--brand-blue);"></i>
                <span class="text-[#5a6678] leading-relaxed">
                    <?php if ($pct >= 90): ?>
                        Excellent attendance. Keep it up.
                    <?php elseif ($pct >= 75): ?>
                        Satisfactory attendance — stay consistent.
                    <?php else: ?>
                        Attendance below 75%. Please speak with your class teacher.
                    <?php endif; ?>
                </span>
            </div>
        </div>
    </div>

    <!-- Register -->
    <div class="lg:col-span-3">
        <div class="card p-0 overflow-hidden m-0">
            <div class="px-5 py-4 border-b border-[#E6E8EC] bg-slate-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fas fa-calendar-check text-brand-blue text-xs"></i>
                    <h3 class="m-0 text-sm font-bold text-slate-900" style="font-family:'Marcellus',serif;">
                        Attendance Log &mdash; <?php echo date('F Y', mktime(0, 0, 0, $month, 10, $year)); ?>
                    </h3>
                </div>
                <span class="text-[11px] text-slate-400"><?php echo count($monthly_records); ?> record<?php echo count($monthly_records) === 1 ? '' : 's'; ?></span>
            </div>

            <?php if (empty($monthly_records)): ?>
                <div class="p-6">
                    <?php echo student_empty_state('fa-calendar-xmark', 'No attendance records for this month.'); ?>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-white border-b border-[#E6E8EC]">
                                <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Date</th>
                                <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Status</th>
                                <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Note</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($monthly_records as $rec): ?>
                                <?php
                                $isPresent = (($rec->status ?? '') === 'Present');
                                $isLate    = (($rec->status ?? '') === 'Late');
                                $badgeColor = $isPresent ? '#006808' : ($isLate ? '#b45309' : '#dc2626');
                                ?>
                                <tr class="hover:bg-slate-50/60 transition-colors">
                                    <td class="px-5 py-3.5 text-[13px] font-semibold text-slate-800">
                                        <?php echo date('D, d M Y', strtotime((string) $rec->date)); ?>
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-bold border"
                                              style="color:<?php echo $badgeColor; ?>; border-color:<?php echo $badgeColor; ?>33; background:<?php echo $badgeColor; ?>14;">
                                            <span class="w-1.5 h-1.5 rounded-full" style="background:<?php echo $badgeColor; ?>;"></span>
                                            <?php echo htmlspecialchars((string) $rec->status, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-[12px] text-slate-500">
                                        <?php echo htmlspecialchars((string) ($rec->remarks ?? 'Automatically verified'), ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php render_student_footer(); ?>
