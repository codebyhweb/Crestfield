<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Filters
$class_id = $_GET['class_id'] ?? '';
$status = $_GET['status'] ?? '';
$start_date = $_GET['start_date'] ?? date('Y-m-01'); // Default to start of month
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$search = $_GET['search'] ?? '';

// Fetch Classes for filter
$classes = getFilteredClasses('', 'class_name ASC');

// Build Query
$query = "SELECT a.*, s.first_name, s.last_name, s.student_id as sid, c.class_name, c.arm 
          FROM attendance a
          JOIN students s ON a.student_id = s.id
          JOIN classes c ON a.class_id = c.id
          WHERE a.date BETWEEN :start AND :end";

$params = [
    ':start' => $start_date,
    ':end' => $end_date
];

if (!empty($class_id)) {
    $query .= " AND a.class_id = :cid";
    $params[':cid'] = $class_id;
}

if (!empty($status)) {
    $query .= " AND a.status = :status";
    $params[':status'] = $status;
}

if (!empty($search)) {
    $query .= " AND (s.first_name LIKE :search OR s.last_name LIKE :search OR s.student_id LIKE :search)";
    $params[':search'] = "%$search%";
}

$query .= " ORDER BY a.date DESC, c.class_name ASC, s.last_name ASC";

$db->query($query);
foreach($params as $k => $v) $db->bind($k, $v);
$allHistory = $db->resultSet();

$limit = 20;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$totalHistory = count($allHistory);
$offset = ($page - 1) * $limit;
$history = array_slice($allHistory, $offset, $limit);

render_header("Attendance History");
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Attendance History</h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">Comprehensive attendance audit &amp; history</p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <span class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250]">
            <i class="fas fa-history text-[#FDC801]"></i> <?php echo count($history); ?> Logged Entries
        </span>
        <a href="/manage/attendance" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline">
            <i class="fas fa-arrow-left"></i> Dashboard
        </a>
    </div>
</div>

<!-- Filter Card -->
<div class="card mb-6">
    <form action="" method="GET" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
        <!-- Date Range -->
        <div class="lg:col-span-2">
            <label class="block text-xs font-semibold text-gray-500 mb-1">Date Range</label>
            <div class="flex items-center gap-2">
                <input type="date" name="start_date" value="<?php echo $start_date; ?>"
                    class="flex-1 border border-[#E6E8EC] rounded-lg px-3 py-2 text-sm outline-none focus:border-[#FDC801] bg-gray-50">
                <span class="text-gray-400">-</span>
                <input type="date" name="end_date" value="<?php echo $end_date; ?>"
                    class="flex-1 border border-[#E6E8EC] rounded-lg px-3 py-2 text-sm outline-none focus:border-[#FDC801] bg-gray-50">
            </div>
        </div>

        <!-- Class -->
        <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Class</label>
            <select name="class_id" class="w-full border border-[#E6E8EC] rounded-lg px-3 py-2 text-sm outline-none focus:border-[#FDC801] bg-gray-50">
                <option value="">All Classes</option>
                <?php foreach($classes as $c): ?>
                    <option value="<?php echo $c->id; ?>" <?php echo ($class_id == $c->id) ? 'selected' : ''; ?>>
                        <?php echo $c->class_name . " " . $c->arm; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Status -->
        <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Status</label>
            <select name="status" class="w-full border border-[#E6E8EC] rounded-lg px-3 py-2 text-sm outline-none focus:border-[#FDC801] bg-gray-50">
                <option value="">All Statuses</option>
                <option value="Present" <?php echo ($status == 'Present') ? 'selected' : ''; ?>>Present</option>
                <option value="Absent" <?php echo ($status == 'Absent') ? 'selected' : ''; ?>>Absent</option>
                <option value="Late" <?php echo ($status == 'Late') ? 'selected' : ''; ?>>Late</option>
                <option value="Excused" <?php echo ($status == 'Excused') ? 'selected' : ''; ?>>Excused</option>
            </select>
        </div>

        <!-- Search + Submit -->
        <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Search Student</label>
            <div class="flex gap-2">
                <div class="relative flex-1">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs pointer-events-none"></i>
                    <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Name or ID..."
                        class="w-full pl-8 pr-3 py-2 border border-[#E6E8EC] rounded-lg text-sm outline-none focus:border-[#FDC801] bg-gray-50">
                </div>
                <button type="submit" class="px-4 py-2 rounded-lg text-white text-sm font-semibold shrink-0" style="background:var(--brand-blue);">
                    Go
                </button>
            </div>
        </div>
    </form>

    <!-- Export actions -->
    <div class="flex items-center gap-2 mt-4 pt-4 border-t border-[#E6E8EC]">
        <span class="text-xs text-gray-500 font-semibold mr-1">Export:</span>
        <a href="/manage/attendance/export?format=csv&<?php echo $_SERVER['QUERY_STRING'] ?? ''; ?>"
            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline">
            <i class="fas fa-file-csv"></i> CSV
        </a>
        <a href="/manage/attendance/export?format=pdf&<?php echo $_SERVER['QUERY_STRING'] ?? ''; ?>" target="_blank"
            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline">
            <i class="fas fa-file-pdf"></i> PDF
        </a>
        <button onclick="window.print()"
            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 cursor-pointer">
            <i class="fas fa-print"></i> Print
        </button>
    </div>
</div>

<!-- Stat Cards -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <?php
    $hPresent  = 0; $hAbsent = 0; $hLate = 0; $hExcused = 0;
    foreach($history as $h) {
        if($h->status === 'Present')  $hPresent++;
        elseif($h->status === 'Absent')  $hAbsent++;
        elseif($h->status === 'Late')    $hLate++;
        elseif($h->status === 'Excused') $hExcused++;
    }
    ?>
    <div class="stat-card">
        <div class="ic bg-green-50 text-green-700"><i class="fas fa-user-check"></i></div>
        <div>
            <div class="stat-number" style="color:#006808;"><?php echo $hPresent; ?></div>
            <div class="stat-label">Present</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-red-50 text-red-700"><i class="fas fa-user-times"></i></div>
        <div>
            <div class="stat-number" style="color:#9b1c1c;"><?php echo $hAbsent; ?></div>
            <div class="stat-label">Absent</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-yellow-50 text-yellow-700"><i class="fas fa-clock"></i></div>
        <div>
            <div class="stat-number" style="color:#92400e;"><?php echo $hLate; ?></div>
            <div class="stat-label">Late</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-clipboard-list"></i></div>
        <div>
            <div class="stat-number" style="color:#1e3a5f;"><?php echo $hExcused; ?></div>
            <div class="stat-label">Excused</div>
        </div>
    </div>
</div>

<!-- Data Table Card -->
<div class="card">
    <div class="flex items-center justify-between mb-4">
        <h3 class="font-semibold text-brand-blue text-base m-0">Attendance Log</h3>
        <span class="text-xs text-gray-500"><?php echo count($history); ?> records</span>
    </div>
    <div class="overflow-x-auto">
        <table>
            <thead>
                <tr>
                    <th>Date / Day</th>
                    <th>Student</th>
                    <th>Class</th>
                    <th class="text-center">Status</th>
                    <th>Category</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($history as $h): ?>
                <tr>
                    <td>
                        <div class="font-medium"><?php echo date('d M, Y', strtotime((string) $h->date)); ?></div>
                        <div class="text-xs text-gray-400"><?php echo date('l', strtotime((string) $h->date)); ?></div>
                    </td>
                    <td>
                        <div class="font-medium"><?php echo htmlspecialchars($h->first_name . ' ' . $h->last_name); ?></div>
                        <div class="text-xs text-gray-400"><?php echo $h->sid; ?></div>
                    </td>
                    <td>
                        <div class="font-medium"><?php echo htmlspecialchars($h->class_name); ?></div>
                        <div class="text-xs text-gray-400"><?php echo htmlspecialchars($h->arm); ?></div>
                    </td>
                    <td class="text-center">
                        <?php
                        $pillClass = match($h->status) {
                            'Present' => 'pill pill-success',
                            'Absent'  => 'pill pill-danger',
                            'Late'    => 'pill pill-warning',
                            'Excused' => 'pill pill-info',
                            default   => 'pill'
                        };
                        ?>
                        <span class="<?php echo $pillClass; ?>"><?php echo $h->status; ?></span>
                    </td>
                    <td>
                        <?php if(!empty($h->reason_category) && $h->reason_category !== 'Unknown'): ?>
                            <span class="text-xs font-semibold text-brand-blue block"><?php echo htmlspecialchars($h->reason_category); ?></span>
                        <?php else: ?>
                            <span class="text-xs text-gray-500 italic">--</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($history)): ?>
                <tr>
                    <td colspan="5" class="text-center text-gray-400 py-10">
                        <i class="fas fa-search text-2xl mb-2 block opacity-30"></i>
                        No attendance records found within specified parameters.
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php render_table_footer($totalHistory, $page, $limit); ?>
</div>

<?php render_footer(); ?>
