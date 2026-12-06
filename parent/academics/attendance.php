<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['parent_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$pid = $_SESSION['parent_id'];
// The URL carries the learner UUID: /parent/child/<uuid>/attendance
$sid = parentChildId($db);
$month = $_GET['month'] ?? date('m');

if(!$sid) { header("Location: ../dashboard"); exit(); }

// 1. Verify Parentship & Fetch Student Bio
$db->query("SELECT s.*, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS full_name, sa.class_id, c.class_name 
            FROM parent_student ps
            JOIN students s ON ps.student_id = s.id
            JOIN student_academic sa ON s.id = sa.student_id
            JOIN classes c ON sa.class_id = c.id
            WHERE ps.parent_id = :pid AND s.id = :sid");
$db->bind(':pid', $pid);
$db->bind(':sid', $sid);
$student = $db->single();

if(!$student) { header("Location: ../dashboard"); exit(); }

// 2. Fetch Attendance Insights
$db->query("SELECT 
            COUNT(*) as total, 
            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent
            FROM attendance WHERE student_id = :sid");
$db->bind(':sid', $sid);
$stats = $db->single();

$db->query("SELECT date, status, reason_category AS remarks 
            FROM attendance 
            WHERE student_id = :sid AND MONTH(date) = :m
            ORDER BY date DESC");
$db->bind(':sid', $sid);
$db->bind(':m', $month);
$monthly_log = $db->resultSet();

$pct = ($stats->total > 0) ? round(($stats->present / $stats->total) * 100) : 100;

// Recent absence alert (last 14 days)
$db->query("SELECT COUNT(*) AS recent_absent
            FROM attendance
            WHERE student_id = :sid AND status = 'Absent'
              AND date >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)");
$db->bind(':sid', $sid);
$recent = $db->single();

render_parent_header("Attendance");
?>

<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="<?php echo parentChildUrl($db, $sid); ?>" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Child Overview
    </a>
</nav>

<?php parent_page_header(
    'Attendance Record',
    'Daily register and monthly summary for ' . ($student->full_name ?? 'this student') . '.'
); ?>

<?php if (($recent->recent_absent ?? 0) > 0): ?>
    <div class="card m-0 mb-4 border-l-4" style="border-left-color:#b45309;">
        <div class="flex items-center gap-2">
            <i class="fas fa-triangle-exclamation text-[#b45309]"></i>
            <span class="text-[13px] font-semibold text-[#3a4250]">
                <?php echo (int) $recent->recent_absent; ?> absence<?php echo ((int) $recent->recent_absent) === 1 ? '' : 's'; ?> in the last 14 days
            </span>
        </div>
    </div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-4 gap-5 items-start">

    <div class="space-y-4">
        <div class="card m-0">
            <h4 class="m-0 mb-3 pb-2 border-b border-brand-border text-[12px] font-semibold text-[#5a6678]">Monthly Attendance</h4>
            <div class="space-y-3">
                <?php
                $db->query("SELECT MONTHNAME(date) as mname, MONTH(date) as mval, COUNT(*) as total,
                                   SUM(CASE WHEN status='Present' THEN 1 ELSE 0 END) as pres
                            FROM attendance WHERE student_id = :sid
                            GROUP BY MONTH(date), MONTHNAME(date)
                            ORDER BY MONTH(date) DESC LIMIT 4");
                $db->bind(':sid', $sid);
                $trends = $db->resultSet();
                foreach ($trends as $t):
                    $pct = ($t->total > 0) ? round(($t->pres / $t->total) * 100) : 0;
                ?>
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <span class="text-[12px] text-[#5a6678]"><?php echo htmlspecialchars((string) $t->mname, ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="text-[12px] font-semibold text-[#3a4250]"><?php echo $pct; ?>%</span>
                        </div>
                        <div class="w-full h-1.5 rounded-full bg-[#eef0f3] overflow-hidden">
                            <div class="h-full rounded-full" style="width:<?php echo $pct; ?>%; background:#1F8A5B;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($trends)): ?>
                    <p class="m-0 text-[12px] text-[#9aa3b0]">No attendance recorded yet.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="card m-0">
            <h4 class="m-0 mb-3 pb-2 border-b border-brand-border text-[12px] font-semibold text-[#5a6678]">Filter by Month</h4>
            <div class="space-y-2">
                <?php
                for ($i = (int) date('m'); $i >= (int) date('m') - 3; $i--):
                    $mVal  = ($i <= 0) ? $i + 12 : $i;
                    $mName = date('F', mktime(0, 0, 0, $mVal, 10));
                    $active = ((int) $month === (int) $mVal);
                ?>
                    <a href="<?php echo parentChildUrl($db, $sid, 'attendance'); ?>?month=<?php echo urlencode($mVal); ?>"
                       class="block px-3 py-2 rounded-lg text-[13px] font-semibold no-underline transition-colors <?php echo $active
                            ? 'bg-brand-blue text-white'
                            : 'bg-[#f7f8fa] text-[#5a6678] hover:bg-[#eef2f7]'; ?>">
                        <?php echo $mName; ?>
                    </a>
                <?php endfor; ?>
            </div>
        </div>
    </div>

    <div class="lg:col-span-3">
        <div class="card m-0 p-0 overflow-hidden">
            <div class="px-4 py-3 border-b border-brand-border flex items-center justify-between">
                <h4 class="m-0 text-[13px] font-semibold text-brand-blue">Attendance Log</h4>
                <span class="text-[12px] text-[#9aa3b0]">Recorded by teachers</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-brand-border">
                            <th class="px-4 py-3 text-[12px] font-semibold text-[#5a6678]">Date</th>
                            <th class="px-4 py-3 text-[12px] font-semibold text-[#5a6678] text-center">Status</th>
                            <th class="px-4 py-3 text-[12px] font-semibold text-[#5a6678] text-right">Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($monthly_log as $log): ?>
                            <tr class="border-b border-[#f1f3f6] last:border-0">
                                <td class="px-4 py-3 text-[13px] text-[#3a4250]"><?php echo date('D, M j, Y', strtotime($log->date)); ?></td>
                                <td class="px-4 py-3 text-center">
                                    <span class="pill <?php echo ($log->status === 'Present') ? 'pill-green' : 'pill-red'; ?>">
                                        <?php echo htmlspecialchars((string) $log->status, ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right text-[12px] text-[#9aa3b0]">
                                    <?php echo htmlspecialchars((string) ($log->remarks ?: '—'), ENT_QUOTES, 'UTF-8'); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($monthly_log)): ?>
                            <tr>
                                <td colspan="3" class="px-4 py-8 text-center text-[13px] text-[#9aa3b0]">
                                    No attendance records for this month.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php render_parent_footer(); ?>
