<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();
$date = date('Y-m-d');
$term = activeTerm();
$session = activeSession();

// Search logic
$search = trim($_GET['search'] ?? '');
$searchQuery = "";
$params = [':date' => $date];

if (!empty($search)) {
    $searchQuery = " AND (c.class_name LIKE :s OR c.arm LIKE :s)";
    $params[':s'] = "%$search%";
}

// 1. Today's Global Stats
$db->query("SELECT 
            COUNT(CASE WHEN status = 'Present' THEN 1 END) as present,
            COUNT(CASE WHEN status = 'Absent' THEN 1 END) as absent,
            COUNT(CASE WHEN status = 'Late' THEN 1 END) as late,
            COUNT(CASE WHEN status = 'Excused' THEN 1 END) as excused
            FROM attendance WHERE date = :date");
$db->bind(':date', $date);
$stats = $db->single();

// 2. Classes Marking Status
$db->query("SELECT c.id, c.uuid, c.class_name, c.arm, 
            (SELECT COUNT(*) FROM attendance a WHERE a.class_id = c.id AND a.date = :date) as marked_count,
            (SELECT COUNT(*) FROM student_academic sa WHERE sa.class_id = c.id OR (sa.current_class = c.class_name AND (sa.arm = c.arm OR c.arm = ''))) as total_students
            FROM classes c 
            WHERE 1=1 $searchQuery
            ORDER BY c.class_name ASC, c.arm ASC");
foreach ($params as $k => $v) $db->bind($k, $v);
$classes = $db->resultSet() ?: [];

// 3. Chronic Absenteeism (Students < 75% attendance)
$chronic = [];
try {
    $db->query("SELECT s.first_name, s.last_name, s.uuid as student_uuid, c.class_name, c.arm, sr.attendance_percentage, s.id as sid
                FROM student_reports sr
                JOIN students s ON sr.student_id = s.id
                JOIN classes c ON sr.class_id = c.id
                WHERE sr.attendance_percentage < 75 AND sr.term = :term AND sr.session = :sess
                ORDER BY sr.attendance_percentage ASC LIMIT 5");
    $db->bind(':term', $term);
    $db->bind(':sess', $session);
    $chronic = $db->resultSet() ?: [];
} catch (Exception $e) { 
    $chronic = []; 
}

render_header("Attendance Dashboard");
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Attendance</h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">Mark today's attendance and see who is absent.</p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue shadow-sm">
            <i class="fas fa-calendar-check text-[#FDC801]"></i> <?php echo date('D, d M Y'); ?>
        </span>
        <a href="/manage/attendance/history" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-slate-50 no-underline shadow-sm">
            <i class="fas fa-history text-slate-400"></i> Term History
        </a>
    </div>
</div>

<!-- Stat Cards -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic bg-green-50 text-green-700"><i class="fas fa-user-check"></i></div>
        <div>
            <div class="stat-number" style="color:#006808;"><?php echo (int)($stats->present ?? 0); ?></div>
            <div class="stat-label">Present Today</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-red-50 text-red-700"><i class="fas fa-user-times"></i></div>
        <div>
            <div class="stat-number" style="color:#9b1c1c;"><?php echo (int)($stats->absent ?? 0); ?></div>
            <div class="stat-label">Absent</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-yellow-50 text-yellow-700"><i class="fas fa-clock"></i></div>
        <div>
            <div class="stat-number" style="color:#92400e;"><?php echo (int)($stats->late ?? 0); ?></div>
            <div class="stat-label">Late Arrivals</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-flag"></i></div>
        <div>
            <div class="stat-number" style="color:var(--brand-blue);"><?php echo count($chronic); ?></div>
            <div class="stat-label">Chronic Flags (&lt;75%)</div>
        </div>
    </div>
</div>

<!-- Filter Card -->
<div class="card mb-6 p-4">
    <form action="" method="GET" class="flex flex-wrap gap-3 items-center">
        <div class="relative flex-1 min-w-[220px]">
            <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
            <input type="text" name="search" placeholder="Search class name..." value="<?php echo htmlspecialchars($search); ?>"
                class="w-full pl-9 pr-4 py-2 border border-[#E6E8EC] rounded-xl text-xs outline-none focus:border-brand-blue transition-all bg-slate-50/50">
        </div>
        <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-white text-xs font-bold transition-all shadow-sm" style="background:var(--brand-blue);">
            <i class="fas fa-filter text-[#FDC801]"></i> Filter Registers
        </button>
        <?php if (!empty($search)): ?>
            <a href="/manage/attendance" class="inline-flex items-center gap-1 px-3 py-2 rounded-xl border border-[#E6E8EC] text-xs font-semibold text-slate-500 hover:bg-slate-50">
                Clear
            </a>
        <?php endif; ?>
    </form>
</div>

<!-- Class Registers Card -->
<div class="card p-0 overflow-hidden">
    <div class="p-4 border-b border-[#E6E8EC] bg-white flex items-center justify-between">
        <h3 class="font-bold text-brand-blue text-sm m-0" style="font-family:'Marcellus',serif;">Class Registers</h3>
        <span class="text-xs text-slate-500 font-semibold"><?php echo count($classes); ?> active classes</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-slate-50/80 border-b border-[#E6E8EC] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    <th class="py-3 px-4">Class</th>
                    <th class="py-3 px-3">Arm</th>
                    <th class="py-3 px-3 text-center">Enrolled</th>
                    <th class="py-3 px-3 text-center">Marked</th>
                    <th class="py-3 px-3" style="min-width: 140px;">Coverage</th>
                    <th class="py-3 px-3 text-center">Status</th>
                    <th class="py-3 px-4 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#E6E8EC] text-xs">
                <?php foreach ($classes as $c):
                    $totalStuds = (int) $c->total_students;
                    $marked = (int) $c->marked_count;
                    $progress = ($totalStuds > 0) ? min(100, round(($marked / $totalStuds) * 100, 1)) : 0;
                    $isDone = ($marked > 0 && $marked >= $totalStuds);
                ?>
                <tr class="hover:bg-slate-50/60 transition-colors">
                    <td class="py-3 px-4 font-bold text-brand-blue"><?php echo htmlspecialchars($c->class_name); ?></td>
                    <td class="py-3 px-3 text-slate-600"><?php echo htmlspecialchars($c->arm ?: '--'); ?></td>
                    <td class="py-3 px-3 text-center font-mono font-semibold text-slate-700"><?php echo $totalStuds; ?></td>
                    <td class="py-3 px-3 text-center font-mono font-bold text-brand-blue"><?php echo $marked; ?></td>
                    <td class="py-3 px-3">
                        <div class="flex items-center gap-2">
                            <div class="flex-1 h-1.5 rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-full rounded-full transition-all duration-300 <?php echo $isDone ? 'bg-emerald-500' : 'bg-amber-400'; ?>"
                                     style="width: <?php echo $progress; ?>%;"></div>
                            </div>
                            <span class="text-[11px] font-mono font-semibold text-slate-600 w-9 text-right"><?php echo $progress; ?>%</span>
                        </div>
                    </td>
                    <td class="py-3 px-3 text-center">
                        <?php if ($isDone): ?>
                            <span class="pill pill-success">Done</span>
                        <?php elseif ($marked > 0): ?>
                            <span class="pill pill-warning">Partial</span>
                        <?php else: ?>
                            <span class="pill pill-danger">Unmarked</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-3 px-4 text-right">
                        <div class="inline-flex items-center gap-1.5">
                            <a href="<?php echo adminManageUrl('attendance/take', $c->uuid); ?>" 
                               class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-brand-blue hover:bg-[#022c61] text-white text-[11px] font-bold transition-all shadow-sm">
                                <i class="fas fa-edit text-[#FDC801] text-[10px]"></i>
                                <span><?php echo ($marked > 0) ? 'Update' : 'Mark'; ?></span>
                            </a>
                            <a href="<?php echo adminManageUrl('attendance/view', $c->uuid); ?>" 
                               class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold transition-all">
                                <i class="fas fa-eye text-slate-400 text-[10px]"></i>
                                <span>View</span>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($classes)): ?>
                <tr>
                    <td colspan="7" class="text-center text-slate-400 py-12">
                        <i class="fas fa-search text-2xl mb-2 block opacity-30"></i>
                        No matching class registers found.
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php render_table_footer(count($classes), 1, max(1, count($classes))); ?>
</div>

<?php render_footer(); ?>
