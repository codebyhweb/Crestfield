<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Pagination & Search parameters
$limit = 15;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;
$search = trim($_GET['search'] ?? '');
$class_filter = trim($_GET['class'] ?? '');
$status_filter = trim($_GET['status'] ?? '');

// Build Query Filter
$where = "WHERE 1=1";
$params = [];
if (!empty($search)) {
    $where .= " AND (s.first_name LIKE :search OR s.last_name LIKE :search OR s.admission_no LIKE :search OR s.student_id LIKE :search OR s.username LIKE :search)";
    $params[':search'] = "%$search%";
}
if (!empty($class_filter)) {
    $where .= " AND sa.current_class = :class";
    $params[':class'] = $class_filter;
}
if (!empty($status_filter)) {
    $where .= " AND s.status = :status";
    $params[':status'] = $status_filter;
}

// Compute Total Count
$db->query("SELECT COUNT(*) as total FROM students s LEFT JOIN student_academic sa ON s.id = sa.student_id $where");
foreach ($params as $k => $v) $db->bind($k, $v);
$totalRecords = (int)($db->single()->total ?? 0);
$totalPages = max(1, (int)ceil($totalRecords / $limit));

// Fetch Paginated Students
$db->query("SELECT s.*, sa.current_class, sa.arm, 
            (SELECT p.full_name FROM parents p JOIN parent_student ps ON p.id = ps.parent_id WHERE ps.student_id = s.id LIMIT 1) as parent_name 
            FROM students s 
            LEFT JOIN student_academic sa ON s.id = sa.student_id
            $where
            ORDER BY s.created_at DESC 
            LIMIT $limit OFFSET $offset");
foreach ($params as $k => $v) $db->bind($k, $v);
$students = $db->resultSet();

// Distinct classes for filter dropdown.
// The `classes` table stores one row PER ARM, so JSS 1 appears four times —
// collapse to one entry per class name or the filter lists the same class
// over and over and the "Enrolled Classes" card counts arms, not classes.
$raw = getFilteredClasses();
$seen = [];
$classes = [];
foreach ($raw as $c) {
    $cn = trim((string) ($c->class_name ?? ''));
    if ($cn !== '' && !isset($seen[$cn])) {
        $seen[$cn] = true;
        $classes[] = (object)['class_name' => $cn];
    }
}
usort($classes, static fn ($a, $b) => strnatcasecmp($a->class_name, $b->class_name));

// Aggregate registry metrics
$db->query("SELECT 
    COUNT(s.id) as total_students,
    SUM(CASE WHEN s.status = 'Active' THEN 1 ELSE 0 END) as active_students,
    SUM(CASE WHEN s.status IN ('Inactive', 'Suspended') THEN 1 ELSE 0 END) as inactive_students
FROM students s");
$statRow = $db->single();
$totalStudents = (int)($statRow->total_students ?? 0);
$activeStudents = (int)($statRow->active_students ?? 0);
$inactiveStudents = (int)($statRow->inactive_students ?? 0);
$classCount = count($classes);

render_header("Students");
?>

<!-- Page Header with Gold Bar Accent -->
<div class="mb-6">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Students</h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">Comprehensive database of admitted, enrolled, and archived student profiles.</p>
        </div>
    </div>
</div>

<!-- Registry Stats Row -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic" style="background:#eef2f7;color:var(--brand-blue);"><i class="fas fa-user-graduate"></i></div>
        <div>
            <div class="stat-number"><?php echo number_format($totalStudents); ?></div>
            <div class="stat-label">Total Students</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic" style="background:#e7f6ee;color:#1F8A5B;"><i class="fas fa-check-circle"></i></div>
        <div>
            <div class="stat-number"><?php echo number_format($activeStudents); ?></div>
            <div class="stat-label">Active Students</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic" style="background:#fdecea;color:#DC3545;"><i class="fas fa-user-slash"></i></div>
        <div>
            <div class="stat-number"><?php echo number_format($inactiveStudents); ?></div>
            <div class="stat-label">Inactive / Suspended</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic" style="background:#fdf2e4;color:#b45309;"><i class="fas fa-layer-group"></i></div>
        <div>
            <div class="stat-number"><?php echo number_format($classCount); ?></div>
            <div class="stat-label">Enrolled Classes</div>
        </div>
    </div>
</div>

<!-- Generate Roster (print / PDF) -->
<div class="card mb-6">
    <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
        <h3 style="margin:0;"><i class="fas fa-file-pdf text-xs mr-1 text-[#DC3545]"></i> Generate Student Roster</h3>
        <span class="text-[11.5px] text-[#9aa3b0]">Opens a print-ready A4 sheet in a new tab &mdash; use Print &rarr; Save as PDF.</span>
    </div>

    <form method="GET" action="/manage/students/roster-pdf" target="_blank"
          class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
        <div class="md:col-span-4">
            <label style="margin-top:0;">Class</label>
            <select name="class" style="height:38px;">
                <option value="">All Classes</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?php echo htmlspecialchars($c->class_name, ENT_QUOTES, 'UTF-8'); ?>"
                        <?php echo $class_filter === $c->class_name ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($c->class_name, ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="md:col-span-3">
            <label style="margin-top:0;">Status</label>
            <select name="status" style="height:38px;">
                <option value="">All Statuses</option>
                <option value="Active"    <?php echo $status_filter === 'Active' ? 'selected' : ''; ?>>Active</option>
                <option value="Inactive"  <?php echo $status_filter === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                <option value="Suspended" <?php echo $status_filter === 'Suspended' ? 'selected' : ''; ?>>Suspended</option>
            </select>
        </div>
        <div class="md:col-span-3">
            <label style="margin-top:0;">Format</label>
            <select name="layout" style="height:38px;">
                <option value="list">Class list (compact)</option>
                <option value="detail">Full profiles (table)</option>
            </select>
        </div>
        <div class="md:col-span-2">
            <label class="hidden md:block invisible" style="margin-top:0; font-size:13px; line-height:1.2; height:18px;">&nbsp;</label>
            <button type="submit"
                    style="width:100%; height:38px !important; min-height:38px !important; max-height:38px !important; padding:0 14px !important; white-space:nowrap !important; display:inline-flex !important; align-items:center !important; justify-content:center !important; gap:6px !important; font-size:13px; font-weight:600; border-radius:8px; margin:0; cursor:pointer; line-height:1 !important; background:var(--brand-blue); color:#fff; border:0;">
                <i class="fas fa-print text-xs"></i>
                <span>Generate</span>
            </button>
        </div>
    </form>
</div>

<!-- Search & Filter Card -->
<div class="card mb-6">
    <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
        <h3 style="margin:0;"><i class="fas fa-search text-xs mr-1 text-[#5a6678]"></i> Search Registry</h3>
        <div class="flex items-center gap-2">
            <a href="/manage/students/import" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline">
                <i class="fas fa-file-csv text-xs text-[#9aa3b0]"></i> Bulk Import
            </a>
            <a href="/manage/students/add" class="btn-view" style="padding: 7px 16px;">
                <i class="fas fa-user-plus text-xs"></i> Admit Student
            </a>
        </div>
    </div>
    <form method="GET" action="/manage/students" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
        <div class="md:col-span-4">
            <label style="margin-top:0;">Search Query</label>
            <div class="relative">
                <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-[#9aa3b0] text-xs pointer-events-none"></i>
                <input type="text" name="search" value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Admission no, student name, username..." style="padding-left:36px; height:38px;">
            </div>
        </div>
        <div class="md:col-span-3">
            <label style="margin-top:0;">Class Placement</label>
            <select name="class" style="height:38px;">
                <option value="">All Classes</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?php echo htmlspecialchars($c->class_name, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $class_filter === $c->class_name ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($c->class_name, ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="md:col-span-2">
            <label style="margin-top:0;">Status</label>
            <select name="status" style="height:38px;">
                <option value="">All Statuses</option>
                <option value="Active" <?php echo $status_filter === 'Active' ? 'selected' : ''; ?>>Active</option>
                <option value="Inactive" <?php echo $status_filter === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                <option value="Suspended" <?php echo $status_filter === 'Suspended' ? 'selected' : ''; ?>>Suspended</option>
            </select>
        </div>
        <div class="md:col-span-3">
            <label class="hidden md:block invisible" style="margin-top:0; font-size:13px; line-height:1.2; height:18px;">&nbsp;</label>
            <div class="flex flex-row flex-nowrap gap-2 items-center">
                <button type="submit" style="flex:1; height:38px !important; min-height:38px !important; max-height:38px !important; padding:0 14px !important; white-space:nowrap !important; display:inline-flex !important; flex-direction:row !important; flex-wrap:nowrap !important; align-items:center !important; justify-content:center !important; gap:6px !important; font-size:13px; font-weight:600; border-radius:8px; margin:0; cursor:pointer; line-height:1 !important;">
                    <i class="fas fa-filter text-xs shrink-0" style="display:inline-block !important;"></i>
                    <span class="shrink-0" style="display:inline-block !important;">Filter</span>
                </button>
                <a href="/manage/students" style="width:38px !important; height:38px !important; min-width:38px !important; min-height:38px !important; max-height:38px !important; padding:0 !important; background:#f0f2f5; color:#5a6678; border-radius:8px; font-weight:600; text-decoration:none; display:inline-flex !important; align-items:center !important; justify-content:center !important; shrink-0; border:1px solid #d7dbe2;" title="Reset Filters">
                    <i class="fas fa-rotate-left text-xs"></i>
                </a>
            </div>
        </div>
    </form>
</div>

<!-- Students Directory Table Card -->
<div class="card">
    <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
        <h3 style="margin:0;">Students Directory</h3>
        <span class="text-xs text-[#5a6678]">
            Showing <strong style="color:var(--brand-blue);"><?php echo count($students); ?></strong> of <strong style="color:var(--brand-blue);"><?php echo number_format($totalRecords); ?></strong> students
        </span>
    </div>

    <?php if (empty($students)): ?>
        <div style="text-align:center; padding:48px; color:#9ca3af;">
            <i class="fas fa-user-graduate" style="font-size:32px; display:block; margin-bottom:12px; opacity:.4;"></i>
            No student records localized matching the specified filter criteria.
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>Student Details</th>
                        <th>Admission No</th>
                        <th>Class &amp; Arm</th>
                        <th>Parent / Guardian</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $stu): 
                        $stFullName = trim(($stu->last_name ?? '') . ' ' . ($stu->first_name ?? '') . ' ' . ($stu->middle_name ?? ''));
                        $stInitials = portal_name_initials($stFullName, 'ST');
                        $pillClass = ($stu->status === 'Active') ? 'pill-green' : (($stu->status === 'Suspended' || $stu->status === 'Inactive') ? 'pill-red' : 'pill-amber');
                    ?>
                        <tr>
                            <td>
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-full overflow-hidden shrink-0 border border-brand-border flex items-center justify-center bg-[#F4F5F8]">
                                        <?php if (!empty($stu->passport)): ?>
                                            <img src="<?php echo htmlspecialchars(passport_url((string) $stu->passport), ENT_QUOTES, 'UTF-8'); ?>"
                                                 alt="<?php echo htmlspecialchars($stFullName, ENT_QUOTES, 'UTF-8'); ?>"
                                                 class="w-full h-full object-cover">
                                        <?php else: ?>
                                            <span class="font-serif text-xs font-bold text-brand-blue"><?php echo htmlspecialchars($stInitials, ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <a href="/manage/students/view/<?php echo urlencode($stu->uuid); ?>" class="font-semibold text-brand-blue hover:underline no-underline block">
                                            <?php echo htmlspecialchars($stFullName, ENT_QUOTES, 'UTF-8'); ?>
                                        </a>
                                        <span class="text-[11px] text-[#9aa3b0]">@<?php echo htmlspecialchars($stu->username ?: $stu->student_id, ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="font-mono text-xs font-semibold text-brand-blue"><?php echo htmlspecialchars($stu->admission_no ?? '--', ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td>
                                <span class="font-medium text-[#3a4250]">
                                    <?php echo htmlspecialchars(trim(($stu->current_class ?? 'Unset') . ' ' . ($stu->arm ?? '')), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td>
                                <span class="text-xs text-[#5a6678]">
                                    <?php echo htmlspecialchars($stu->parent_name ?: 'None linked', ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td>
                                <span class="pill <?php echo $pillClass; ?>">
                                    <?php echo htmlspecialchars($stu->status ?? 'Active', ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td style="text-align:right;">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="/manage/students/view/<?php echo urlencode($stu->uuid); ?>" class="btn-view" title="Inspect Student Dossier">
                                        <i class="fas fa-eye text-xs"></i> View
                                    </a>
                                    <a href="/manage/students/edit/<?php echo urlencode($stu->uuid); ?>" 
                                       style="padding:6px 10px; background:#f0f2f5; color:var(--brand-blue); border-radius:8px; font-size:12px; font-weight:600; text-decoration:none;" 
                                       title="Edit Record">
                                        <i class="fas fa-pen text-xs"></i>
                                    </a>
                                    <a href="/manage/attendance/student-history/<?php echo urlencode($stu->uuid); ?>" 
                                       style="padding:6px 10px; background:#f0f2f5; color:var(--brand-blue); border-radius:8px; font-size:12px; font-weight:600; text-decoration:none;" 
                                       title="Attendance Record">
                                        <i class="fas fa-calendar-check text-xs"></i>
                                    </a>
                                    <a href="/manage/students/view/<?php echo urlencode($stu->uuid); ?>" 
                                       onclick="return confirm('Open the dossier to remove <?php echo htmlspecialchars(addslashes($stFullName), ENT_QUOTES, 'UTF-8'); ?>? Deleting needs a second confirmation there.');"
                                       style="padding:6px 10px; background:#fdecea; color:#DC3545; border-radius:8px; font-size:12px; font-weight:600; text-decoration:none;" 
                                       title="Remove Student">
                                        <i class="fas fa-user-minus text-xs"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Table Footer Pagination -->
        <?php render_table_footer($totalRecords, $page, $limit); ?>
    <?php endif; ?>
</div>

<?php render_footer(); ?>
