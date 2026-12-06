<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Quick Overview Stats
$db->query("SELECT 
    COUNT(*) as total_staff,
    SUM(CASE WHEN s.status = 'Active' THEN 1 ELSE 0 END) as active_staff,
    SUM(CASE WHEN se.role = 'Teacher' OR se.role = 'Class Teacher' THEN 1 ELSE 0 END) as teachers_count,
    SUM(CASE WHEN se.role NOT IN ('Teacher', 'Class Teacher') AND se.role IS NOT NULL AND se.role != '' THEN 1 ELSE 0 END) as admin_count
    FROM staff s 
    LEFT JOIN staff_employment se ON s.id = se.staff_id");
$statRow = $db->single();
$totalStaffCount = (int)($statRow->total_staff ?? 0);
$activeStaffCount = (int)($statRow->active_staff ?? 0);
$teachersCount = (int)($statRow->teachers_count ?? 0);
$nonTeachingCount = max(0, $totalStaffCount - $teachersCount);

// Pagination & Search Filters
$limit = 15;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;
$search = trim($_GET['search'] ?? '');
$role = trim($_GET['role'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

// Build Query
$where = "WHERE 1=1";
$params = [];
if (!empty($search)) {
    $where .= " AND (s.first_name LIKE :search OR s.last_name LIKE :search OR s.staff_id LIKE :search OR s.username LIKE :search)";
    $params[':search'] = "%$search%";
}
if (!empty($role)) {
    $where .= " AND se.role = :role";
    $params[':role'] = $role;
}
if (!empty($statusFilter)) {
    $where .= " AND s.status = :status";
    $params[':status'] = $statusFilter;
}

// Total Count for Pagination
$db->query("SELECT COUNT(*) as total FROM staff s LEFT JOIN staff_employment se ON s.id = se.staff_id $where");
foreach ($params as $k => $v) $db->bind($k, $v);
$totalRecords = (int)($db->single()->total ?? 0);

// Fetch Data
$db->query("SELECT s.*, se.role, se.employment_type, sc.phone, sc.email as contact_email 
            FROM staff s 
            LEFT JOIN staff_employment se ON s.id = se.staff_id 
            LEFT JOIN staff_contact sc ON s.id = sc.staff_id
            $where
            ORDER BY s.id DESC 
            LIMIT $limit OFFSET $offset");
foreach ($params as $k => $v) $db->bind($k, $v);
$staffList = $db->resultSet() ?: [];

render_header("Staff Management");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Staff Directory</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Manage institutional personnel, departmental roles, and academic allocations.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/manage/staff/academic-assign" class="inline-flex items-center gap-2 px-4 h-[42px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-chalkboard-teacher text-amber-500"></i> Academic Assignments
            </a>
            <a href="/manage/staff/add" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-sm font-semibold px-5 h-[42px] rounded-xl shadow transition-all cursor-pointer">
                <i class="fas fa-user-plus"></i> Onboard Staff
            </a>
        </div>
    </div>

    <!-- METRIC / STAT CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-indigo-50 text-indigo-700"><i class="fas fa-id-badge"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($totalStaffCount); ?></div>
                <div class="stat-label">Total Personnel</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-chalkboard-teacher"></i></div>
            <div>
                <div class="stat-number" style="color:#006808;"><?php echo number_format($teachersCount); ?></div>
                <div class="stat-label">Teachers</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-user-shield"></i></div>
            <div>
                <div class="stat-number" style="color:#b45309;"><?php echo number_format($nonTeachingCount); ?></div>
                <div class="stat-label">Admin & Support</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-user-check"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($activeStaffCount); ?></div>
                <div class="stat-label">Active Profiles</div>
            </div>
        </div>
    </div>

    <!-- FILTER & SEARCH BAR -->
    <div class="card p-4 mb-6">
        <form method="GET" class="flex flex-col md:flex-row gap-3 items-center">
            <div class="relative flex-grow w-full">
                <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none text-xs"></i>
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search personnel by name, staff ID, or username..." class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-10 pr-4 py-2 text-xs outline-none focus:border-brand-blue focus:bg-white transition-all h-[40px]">
            </div>
            
            <div class="flex items-center gap-2 w-full md:w-auto">
                <select name="role" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs outline-none text-slate-700 font-medium h-[40px] focus:border-brand-blue w-full md:w-44" onchange="this.form.submit()">
                    <option value="">All Roles</option>
                    <option value="Teacher" <?php echo $role === 'Teacher' ? 'selected' : ''; ?>>Teacher</option>
                    <option value="Class Teacher" <?php echo $role === 'Class Teacher' ? 'selected' : ''; ?>>Class Teacher</option>
                    <option value="Admin" <?php echo $role === 'Admin' ? 'selected' : ''; ?>>Admin</option>
                    <option value="Principal" <?php echo $role === 'Principal' ? 'selected' : ''; ?>>Principal</option>
                    <option value="Vice Principal" <?php echo $role === 'Vice Principal' ? 'selected' : ''; ?>>Vice Principal</option>
                    <option value="Accountant" <?php echo $role === 'Accountant' ? 'selected' : ''; ?>>Accountant</option>
                </select>

                <select name="status" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs outline-none text-slate-700 font-medium h-[40px] focus:border-brand-blue w-full md:w-36" onchange="this.form.submit()">
                    <option value="">All Statuses</option>
                    <option value="Active" <?php echo $statusFilter === 'Active' ? 'selected' : ''; ?>>Active</option>
                    <option value="Inactive" <?php echo $statusFilter === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                    <option value="Suspended" <?php echo $statusFilter === 'Suspended' ? 'selected' : ''; ?>>Suspended</option>
                </select>

                <?php if (!empty($search) || !empty($role) || !empty($statusFilter)): ?>
                    <a href="/manage/staff" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-semibold flex items-center gap-1.5 h-[40px] whitespace-nowrap" title="Reset Filters">
                        <i class="fas fa-times"></i> Clear
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- STAFF TABLE -->
    <div class="card p-0 overflow-hidden mb-0">
        <div class="p-4 border-b border-[#E6E8EC] flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">Staff List</h3>
            <span class="pill pill-info"><?php echo number_format($totalRecords); ?> Records</span>
        </div>
        
        <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>Staff Member</th>
                        <th>Staff ID</th>
                        <th>Role &amp; Department</th>
                        <th>Contact</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($staffList)): ?>
                        <tr>
                            <td colspan="6" style="text-align:center; padding:40px; color:#9ca3af;">
                                <i class="fas fa-users-slash" style="font-size:24px; display:block; margin-bottom:8px; opacity:.4;"></i>
                                No personnel records matching your search criteria.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach($staffList as $staff): ?>
                        <?php 
                            $name = trim(($staff->first_name ?? '') . ' ' . ($staff->last_name ?? ''));
                            $initials = portal_name_initials($name, 'ST');
                            $status = $staff->status ?? 'Active';
                            $statusPill = ($status === 'Active') ? 'pill-success' : (($status === 'Inactive') ? 'pill-warning' : 'pill-danger');
                            $roleLabel = $staff->role ?: 'Unassigned';
                        ?>
                        <tr>
                            <td>
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-slate-100 border border-slate-200 text-brand-blue flex items-center justify-center font-bold text-xs shrink-0 overflow-hidden">
                                        <?php if (passport_url((string) ($staff->passport ?? '')) !== ''): ?>
                                            <img src="<?php echo htmlspecialchars(passport_url((string) $staff->passport), ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
                                        <?php else: ?>
                                            <span><?php echo htmlspecialchars($initials); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <a href="/manage/staff/view/<?php echo urlencode($staff->uuid); ?>" class="font-semibold text-slate-900 hover:text-brand-blue hover:underline transition-all">
                                            <?php echo htmlspecialchars($name); ?>
                                        </a>
                                        <div class="text-xs text-slate-400">@<?php echo htmlspecialchars($staff->username ?? 'staff'); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="font-mono text-xs font-semibold px-2.5 py-1 rounded-md bg-slate-100 text-slate-700">
                                    <?php echo htmlspecialchars($staff->staff_id); ?>
                                </span>
                            </td>
                            <td>
                                <div class="font-medium text-xs text-slate-800"><?php echo htmlspecialchars($roleLabel); ?></div>
                                <div class="text-[11px] text-slate-400"><?php echo htmlspecialchars($staff->employment_type ?: 'Full-Time'); ?></div>
                            </td>
                            <td>
                                <div class="text-xs text-slate-700 font-medium"><?php echo htmlspecialchars($staff->phone ?: '--'); ?></div>
                                <div class="text-[11px] text-slate-400 truncate max-w-[180px]"><?php echo htmlspecialchars($staff->contact_email ?: '--'); ?></div>
                            </td>
                            <td>
                                <span class="pill <?php echo $statusPill; ?>">
                                    <?php echo htmlspecialchars($status); ?>
                                </span>
                            </td>
                            <td style="text-align:right;">
                                <div class="flex items-center justify-end gap-1.5">
                                    <a href="/manage/staff/view/<?php echo urlencode($staff->uuid); ?>" class="w-8 h-8 rounded-lg bg-slate-50 border border-slate-200 text-slate-600 hover:text-brand-blue hover:bg-slate-100 flex items-center justify-center transition-all" title="View Dossier">
                                        <i class="fas fa-eye text-xs"></i>
                                    </a>
                                    <a href="/manage/staff/edit/<?php echo urlencode($staff->uuid); ?>" class="w-8 h-8 rounded-lg bg-slate-50 border border-slate-200 text-slate-600 hover:text-amber-600 hover:bg-slate-100 flex items-center justify-center transition-all" title="Edit Profile">
                                        <i class="fas fa-pen text-xs"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- UNIVERSAL PAGINATION FOOTER -->
        <?php render_table_footer($totalRecords, $page, $limit); ?>
    </div>
</div>

<?php render_footer(); ?>
