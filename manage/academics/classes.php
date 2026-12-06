<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Global Academic Config
$activeSession = activeSession();
$activeTerm = activeTerm();

// Handle Class Creation
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_class'])) {
    $className = trim($_POST['class_name']);
    $arm = trim($_POST['arm'] ?? '');
    $code = strtoupper(str_replace(' ', '', $className) . ($arm ? '_' . $arm : ''));

    $db->query("INSERT INTO classes (uuid, class_name, arm, class_code, section, category, capacity, academic_session, active_term, class_teacher_id) 
                VALUES (:uuid, :name, :arm, :code, :sect, :cat, :cap, :sess, :term, :teacher)");
    $db->bind(':uuid', bin2hex(random_bytes(18)));
    $db->bind(':name', $className);
    $db->bind(':arm', $arm);
    $db->bind(':code', $code);
    $db->bind(':sect', $_POST['section'] ?? '');
    $db->bind(':cat', $_POST['category'] ?? 'General');
    $db->bind(':cap', (int) (($_POST['capacity'] ?? '') ?: 40));
    $db->bind(':sess', $activeSession);
    $db->bind(':term', $activeTerm);
    $db->bind(':teacher', ($_POST['class_teacher_id'] ?? '') ?: null);

    if ($db->execute()) {
        logActivity('admin', $_SESSION['admin_id'], "Admin created class: " . $className);
        $_SESSION['flash_msg'] = "Class established successfully!";
        $_SESSION['flash_type'] = "success";
        redirect('/manage/academics/classes');
    }
}

// Handle Class Update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_class'])) {
    $className = trim($_POST['class_name']);
    $arm = trim($_POST['arm'] ?? '');
    $code = trim($_POST['class_code'] ?? '');
    if (empty($code)) {
        $code = strtoupper(str_replace(' ', '', $className) . ($arm ? '_' . $arm : ''));
    }

    $db->query("UPDATE classes SET class_name = :name, arm = :arm, class_code = :code, section = :sect, category = :cat, capacity = :cap, academic_session = :sess, active_term = :term, class_teacher_id = :teacher WHERE uuid = :uuid");
    $db->bind(':uuid', $_POST['uuid'] ?? '');
    $db->bind(':name', $className);
    $db->bind(':arm', $arm);
    $db->bind(':code', $code);
    $db->bind(':sect', $_POST['section'] ?? '');
    $db->bind(':cat', $_POST['category'] ?? 'General');
    $db->bind(':cap', (int) (($_POST['capacity'] ?? '') ?: 40));
    $db->bind(':sess', $activeSession);
    $db->bind(':term', $activeTerm);
    $db->bind(':teacher', ($_POST['class_teacher_id'] ?? '') ?: null);

    if ($db->execute()) {
        logActivity('admin', $_SESSION['admin_id'], "Admin updated class: " . $className);
        $_SESSION['flash_msg'] = "Class updated successfully!";
        $_SESSION['flash_type'] = "success";
        redirect('/manage/academics/classes');
    }
}

// Pagination Logic
$limit = 20;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = isset($_GET['offset']) ? (int)$_GET['offset'] : (($page - 1) * $limit);

// Filter Logic
$sectFilter = $_GET['section'] ?? '';
$catFilter = $_GET['category'] ?? '';
$searchFilter = $_GET['search'] ?? '';

$whereClauses = [];
$queryParams = [];

if ($sectFilter) {
    $whereClauses[] = "c.section = :sect";
    $queryParams[':sect'] = $sectFilter;
}
if ($catFilter) {
    $whereClauses[] = "c.category = :cat";
    $queryParams[':cat'] = $catFilter;
}
if ($searchFilter) {
    $whereClauses[] = "(c.class_name LIKE :search OR c.class_code LIKE :search_code)";
    $queryParams[':search'] = "%$searchFilter%";
    $queryParams[':search_code'] = "%$searchFilter%";
}

$whereSql = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

// Fetch Classes with student count and teacher info
$db->query("SELECT c.*, s.first_name, s.last_name,
            (SELECT COUNT(*) FROM student_academic sa WHERE sa.current_class = c.class_name AND sa.current_session = :sess) as enrolled_count
            FROM classes c 
            LEFT JOIN staff s ON c.class_teacher_id = s.id 
            $whereSql
            ORDER BY c.id ASC
            LIMIT :limit OFFSET :offset");

$db->bind(':sess', $activeSession);
foreach ($queryParams as $key => $val) {
    $db->bind($key, $val);
}
$db->bind(':limit', (int)$limit);
$db->bind(':offset', (int)$offset);
$classes = $db->resultSet();

// Handle AJAX for Infinite Scroll — output <tr> rows and exit
// NOTE: keep this markup identical to the server-rendered rows below, or the
// appended page will look different from the first page.
if (isset($_GET['ajax'])) {
    foreach ($classes as $c): 
        $displayName = htmlspecialchars($c->class_name . ($c->arm ? ' ' . $c->arm : ''));
        $sectionPill = match(true) {
            str_contains((string) $c->section, 'Nursery') => 'pill-amber',
            str_contains((string) $c->section, 'Primary') => 'pill-blue',
            str_contains((string) $c->section, 'Junior')  => 'pill-blue',
            str_contains((string) $c->section, 'Senior')  => 'pill-green',
            default => 'pill-gray'
        };
    ?>
        <tr>
            <td>
                <div class="font-semibold text-[#3a4250]"><?php echo $displayName; ?></div>
                <div class="text-[11px] text-[#9aa3b0] font-mono"><?php echo htmlspecialchars($c->class_code); ?></div>
            </td>
            <td class="text-[13px] text-[#5a6678]">
                <?php echo $c->arm ? htmlspecialchars($c->arm) : '<span class="text-[#9aa3b0]">—</span>'; ?>
            </td>
            <td>
                <span class="pill <?php echo $sectionPill; ?>"><?php echo htmlspecialchars($c->section); ?></span>
            </td>
            <td class="text-[13px] text-[#5a6678]"><?php echo htmlspecialchars($c->category ?: 'General'); ?></td>
            <td class="text-[13px]">
                <span class="font-semibold text-brand-blue"><?php echo (int)$c->enrolled_count; ?></span>
                <span class="text-[#9aa3b0]"> / <?php echo (int)$c->capacity; ?></span>
            </td>
            <td class="text-[13px]">
                <?php if ($c->first_name): ?>
                    <span class="text-[#3a4250] font-medium"><?php echo htmlspecialchars($c->first_name . ' ' . $c->last_name); ?></span>
                <?php else: ?>
                    <span class="pill pill-gray">Unassigned</span>
                <?php endif; ?>
            </td>
            <td style="text-align:right;">
                <div class="flex items-center justify-end gap-2">
                    <a href="<?php echo adminManageUrl('academics/class-subjects', $c->uuid); ?>" class="btn-view btn-muted no-underline" title="Manage subjects for this class">
                        <i class="fas fa-book-open"></i> Subjects
                    </a>
                    <button type="button" onclick='openEditModal(<?php echo json_encode($c); ?>)' data-teacher-id="<?php echo (int) ($c->class_teacher_id ?? 0); ?>" data-teacher-name="<?php echo htmlspecialchars(trim(($c->first_name ?? '') . ' ' . ($c->last_name ?? ''))); ?>" class="w-8 h-8 flex items-center justify-center rounded-lg bg-[#eef0f3] text-[#5a6678] hover:text-brand-blue hover:bg-[#e3e6ec] transition-all" title="Edit Class">
                        <i class="fas fa-pen text-xs"></i>
                    </button>
                </div>
            </td>
        </tr>
    <?php endforeach; exit;
}

$db->query("SELECT COUNT(*) as total FROM classes c $whereSql");
foreach ($queryParams as $key => $val) {
    $db->bind($key, $val);
}
$totalClassesCount = $db->single()->total;

// Section breakdown counts
$db->query("SELECT 
    COUNT(CASE WHEN section LIKE '%Nursery%' THEN 1 END) as nursery_cnt,
    COUNT(CASE WHEN section LIKE '%Primary%' THEN 1 END) as primary_cnt,
    COUNT(CASE WHEN section LIKE '%Secondary%' THEN 1 END) as secondary_cnt,
    SUM(capacity) as total_cap
    FROM classes");
$secStats = $db->single();
$nurseryCount = $secStats->nursery_cnt ?? 0;
$primaryCount = $secStats->primary_cnt ?? 0;
$secondaryCount = $secStats->secondary_cnt ?? 0;
$totalCap = $secStats->total_cap ?? 0;

// Every active staff member who may be a class teacher. The old
// `se.role = 'Teacher'` filter hid staff whose role is "Class Teacher" (or
// whose employment row is missing), so an already-assigned class teacher was
// not in the <option> list and the edit modal rendered "No Teacher Assigned".
$db->query("SELECT s.id, s.first_name, s.last_name, se.role
            FROM staff s
            LEFT JOIN staff_employment se ON s.id = se.staff_id
            WHERE s.status = 'Active'
              AND (se.role IS NULL OR se.role IN ('Teacher', 'Class Teacher'))
            ORDER BY s.first_name ASC, s.last_name ASC");
$teachers = $db->resultSet() ?: [];

// Safety net: the class's current class teacher must always be selectable,
// even if their employment row/status is inconsistent.
$db->query("SELECT DISTINCT s.id, s.first_name, s.last_name
            FROM classes c JOIN staff s ON s.id = c.class_teacher_id
            WHERE c.class_teacher_id IS NOT NULL");
$knownTeacherIds = array_map(static fn ($t) => (int) $t->id, $teachers);
foreach (($db->resultSet() ?: []) as $extraTeacher) {
    if (!in_array((int) $extraTeacher->id, $knownTeacherIds, true)) {
        $teachers[] = $extraTeacher;
        $knownTeacherIds[] = (int) $extraTeacher->id;
    }
}

render_header("Classes");
?>

<div class="pb-20">

    <!-- PAGE HEADER -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Classes</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Organise classes, arms, capacities and class teachers.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <span class="pill pill-blue">Session: <?php echo htmlspecialchars($activeSession); ?></span>
            <button onclick="document.getElementById('addModal').classList.remove('hidden')" class="btn-view border-0 cursor-pointer">
                <i class="fas fa-plus"></i> Add Class
            </button>
        </div>
    </div>

    <!-- STAT CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-indigo-50 text-indigo-700"><i class="fas fa-layer-group"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($totalClassesCount); ?></div>
                <div class="stat-label">Total Classes</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-baby"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($nurseryCount); ?></div>
                <div class="stat-label">Nursery Classes</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-school"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($primaryCount); ?></div>
                <div class="stat-label">Primary Classes</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-green-50 text-green-700"><i class="fas fa-graduation-cap"></i></div>
            <div>
                <div class="stat-number" style="color:#006808;"><?php echo number_format($secondaryCount); ?></div>
                <div class="stat-label">Secondary Classes</div>
            </div>
        </div>
    </div>

    <!-- FILTERS -->
    <div class="card m-0 mb-4">
        <div class="flex flex-col md:flex-row md:flex-wrap items-stretch gap-2.5">
            <div class="relative flex-1 min-w-0 md:min-w-[220px]">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-[#9aa3b0] text-[11px] pointer-events-none"></i>
                <input type="text" id="searchInput" value="<?php echo htmlspecialchars($searchFilter); ?>"
                    placeholder="Search classes or codes..."
                    onkeyup="if(event.key === 'Enter') applyFilters()"
                    class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] pl-8 pr-3 py-2 text-[13px] text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
            </div>
            <select id="sectFilter" onchange="applyFilters()" class="class-filter-select w-full md:w-auto md:flex-none shrink-0 rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2 text-[13px] text-[#3a4250] outline-none cursor-pointer">
                <option value="">All Sections</option>
                <option value="Nursery" <?php echo ($sectFilter == 'Nursery') ? 'selected' : ''; ?>>Nursery</option>
                <option value="Primary" <?php echo ($sectFilter == 'Primary') ? 'selected' : ''; ?>>Primary</option>
                <option value="Junior Secondary" <?php echo ($sectFilter == 'Junior Secondary') ? 'selected' : ''; ?>>Junior Secondary</option>
                <option value="Senior Secondary" <?php echo ($sectFilter == 'Senior Secondary') ? 'selected' : ''; ?>>Senior Secondary</option>
            </select>
            <select id="catFilter" onchange="applyFilters()" class="class-filter-select w-full md:w-auto md:flex-none shrink-0 rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2 text-[13px] text-[#3a4250] outline-none cursor-pointer">
                <option value="">All Categories</option>
                <option value="General" <?php echo ($catFilter == 'General') ? 'selected' : ''; ?>>General</option>
                <option value="Science" <?php echo ($catFilter == 'Science') ? 'selected' : ''; ?>>Science</option>
                <option value="Commercial" <?php echo ($catFilter == 'Commercial') ? 'selected' : ''; ?>>Commercial</option>
                <option value="Art" <?php echo ($catFilter == 'Art') ? 'selected' : ''; ?>>Art</option>
            </select>
            <button type="button" onclick="applyFilters()" class="btn-view border-0 cursor-pointer w-full md:w-auto shrink-0">
                <i class="fas fa-filter"></i> Filter
            </button>
            <?php if ($sectFilter || $catFilter || $searchFilter): ?>
                <a href="/manage/academics/classes" class="btn-view btn-muted no-underline w-full md:w-auto shrink-0 justify-center">
                    <i class="fas fa-rotate-right"></i> Reset
                </a>
            <?php endif; ?>
        </div>
    </div>

    <style>
        /* Filter bar: TomSelect replaces the <select> with a wrapper whose
           inner <input> has a browser-default width. Without these rules the
           wrappers stole the row and squeezed both dropdowns to a sliver. */
        .class-filter-select { min-width: 165px; }
        .ts-wrapper.class-filter-select,
        .ts-wrapper:has(> .class-filter-select) { min-width: 165px; flex: 0 0 auto; }
        .ts-wrapper .ts-control { min-height: 42px; padding: 0.5rem 0.75rem; }
        @media (max-width: 767px) {
            .class-filter-select,
            .ts-wrapper.class-filter-select,
            .ts-wrapper:has(> .class-filter-select) { min-width: 0; width: 100%; flex: 1 1 auto; }
        }
    </style>

    <!-- CLASS REGISTRY TABLE CARD -->
    <div class="card m-0 p-0 overflow-hidden">
        <div class="px-4 py-3 border-b border-brand-border flex flex-wrap items-center justify-between gap-3">
            <h3 class="m-0 text-[13px] font-semibold text-brand-blue">Classes</h3>
            <span class="text-xs text-[#9aa3b0]">
                Session: <strong class="text-brand-blue"><?php echo htmlspecialchars($activeSession); ?></strong>
            </span>
        </div>

        <?php if (empty($classes)): ?>
            <div class="py-16 text-center">
                <i class="fas fa-layer-group text-4xl text-slate-200 mb-3 block"></i>
                <p class="text-[13px] text-[#9aa3b0] m-0">No classes found matching your criteria.</p>
                <button onclick="document.getElementById('addModal').classList.remove('hidden')" class="btn-view border-0 cursor-pointer mt-4">
                    <i class="fas fa-plus"></i> Add Class
                </button>
            </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>Class Name</th>
                        <th>Arm</th>
                        <th>Section</th>
                        <th>Category</th>
                        <th>Enrolled / Cap</th>
                        <th>Class Teacher</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody id="classRegistry">
                    <?php foreach ($classes as $c): 
                        $displayName = htmlspecialchars($c->class_name . ($c->arm ? ' ' . $c->arm : ''));
                        $sectionPill = match(true) {
                            str_contains((string) $c->section, 'Nursery') => 'pill-amber',
                            str_contains((string) $c->section, 'Primary') => 'pill-blue',
                            str_contains((string) $c->section, 'Junior')  => 'pill-blue',
                            str_contains((string) $c->section, 'Senior')  => 'pill-green',
                            default => 'pill-gray'
                        };
                    ?>
                    <tr>
                        <td>
                            <div class="font-semibold text-[#3a4250]"><?php echo $displayName; ?></div>
                            <div class="text-[11px] text-[#9aa3b0] font-mono"><?php echo htmlspecialchars($c->class_code); ?></div>
                        </td>
                        <td class="text-[13px] text-[#5a6678]">
                            <?php echo $c->arm ? htmlspecialchars($c->arm) : '<span class="text-[#9aa3b0]">—</span>'; ?>
                        </td>
                        <td>
                            <span class="pill <?php echo $sectionPill; ?>"><?php echo htmlspecialchars($c->section); ?></span>
                        </td>
                        <td class="text-[13px] text-[#5a6678]"><?php echo htmlspecialchars($c->category ?: 'General'); ?></td>
                        <td class="text-[13px]">
                            <span class="font-semibold text-brand-blue"><?php echo (int)$c->enrolled_count; ?></span>
                            <span class="text-[#9aa3b0]"> / <?php echo (int)$c->capacity; ?></span>
                        </td>
                        <td class="text-[13px]">
                            <?php if ($c->first_name): ?>
                                <span class="text-[#3a4250] font-medium"><?php echo htmlspecialchars($c->first_name . ' ' . $c->last_name); ?></span>
                            <?php else: ?>
                                <span class="pill pill-gray">Unassigned</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:right;">
                            <div class="flex items-center justify-end gap-2">
                                <a href="<?php echo adminManageUrl('academics/class-subjects', $c->uuid); ?>" class="btn-view btn-muted no-underline" title="Manage subjects for this class">
                                    <i class="fas fa-book-open"></i> Subjects
                                </a>
                                <button onclick='openEditModal(<?php echo json_encode($c); ?>)' data-teacher-id="<?php echo (int) ($c->class_teacher_id ?? 0); ?>" data-teacher-name="<?php echo htmlspecialchars(trim(($c->first_name ?? '') . ' ' . ($c->last_name ?? ''))); ?>" class="w-8 h-8 flex items-center justify-center rounded-lg bg-[#eef0f3] text-[#5a6678] hover:text-brand-blue hover:bg-[#e3e6ec] transition-all" title="Edit Class">
                                    <i class="fas fa-pen text-xs"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php render_table_footer((int)$totalClassesCount, (int)$page, (int)$limit); ?>
        <?php endif; ?>
    </div>

</div>

<!-- Add Modal -->
<div class="modal-overlay hidden" id="addModal">
    <div class="modal-box max-w-xl">
        <div class="flex justify-between items-center mb-4 pb-3 border-b border-slate-100">
            <h3 class="text-lg font-bold text-brand-blue m-0" style="font-family:'Marcellus',serif;">Add New Academic Class</h3>
            <button onclick="document.getElementById('addModal').classList.add('hidden')" class="w-8 h-8 flex items-center justify-center rounded-lg bg-slate-100 text-slate-400 hover:text-rose-500 transition-colors text-lg leading-none">&times;</button>
        </div>
        <form action="" method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Class Name <span class="text-rose-500">*</span></label>
                <input type="text" name="class_name" placeholder="e.g. Primary 1 or JSS 1" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none focus:border-brand-blue/50 transition-all text-slate-800 h-[42px]">
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Class Arm <span class="text-slate-400 font-normal">(Optional)</span></label>
                <input type="text" name="arm" placeholder="Leave blank if no arms" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none focus:border-brand-blue/50 transition-all text-slate-800 h-[42px]">
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Section <span class="text-rose-500">*</span></label>
                <select name="section" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
                    <option value="Nursery">Nursery</option>
                    <option value="Primary" selected>Primary</option>
                    <option value="Junior Secondary">Junior Secondary</option>
                    <option value="Senior Secondary">Senior Secondary</option>
                </select>
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Category</label>
                <select name="category" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
                    <option value="General">General</option>
                    <option value="Science">Science</option>
                    <option value="Commercial">Commercial</option>
                    <option value="Art">Art</option>
                </select>
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Student Capacity</label>
                <input type="number" name="capacity" value="40" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Assigned Class Teacher</label>
                <select name="class_teacher_id" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
                    <option value="">No Teacher Assigned</option>
                    <?php foreach ($teachers as $t): ?><option value="<?php echo $t->id; ?>"><?php echo htmlspecialchars($t->first_name . ' ' . $t->last_name); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-span-1 md:col-span-2 text-xs text-slate-500 bg-slate-50 p-3 rounded-xl border border-slate-100 text-center">
                Class will be initialized for <span class="text-brand-blue font-semibold"><?php echo $activeSession; ?></span> &bull; <span class="text-brand-blue font-semibold"><?php echo $activeTerm; ?></span>
            </div>
            <button type="submit" name="add_class" class="col-span-1 md:col-span-2 bg-brand-blue hover:bg-brand-blue/90 text-white h-[42px] rounded-xl font-semibold shadow transition-all mt-1">Create Class</button>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal-overlay hidden" id="editModal">
    <div class="modal-box max-w-xl">
        <div class="flex justify-between items-center mb-4 pb-3 border-b border-slate-100">
            <h3 class="text-lg font-bold text-brand-blue m-0" style="font-family:'Marcellus',serif;">Edit Class Details</h3>
            <button type="button" onclick="document.getElementById('editModal').classList.add('hidden')" class="w-8 h-8 flex items-center justify-center rounded-lg bg-slate-100 text-slate-400 hover:text-rose-500 transition-colors text-lg leading-none">&times;</button>
        </div>
        <form action="" method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
            <input type="hidden" name="uuid" id="edit_uuid">
            <input type="hidden" name="class_code" id="edit_code">
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Class Name</label>
                <input type="text" name="class_name" id="edit_name" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none focus:border-brand-blue/50 transition-all text-slate-800 h-[42px]">
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Class Arm <span class="text-slate-400 font-normal">(Optional)</span></label>
                <input type="text" name="arm" id="edit_arm" placeholder="Leave blank if no arms" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none focus:border-brand-blue/50 transition-all text-slate-800 h-[42px]">
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Section</label>
                <select name="section" id="edit_section" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
                    <option value="Nursery">Nursery</option>
                    <option value="Primary">Primary</option>
                    <option value="Junior Secondary">Junior Secondary</option>
                    <option value="Senior Secondary">Senior Secondary</option>
                </select>
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Category</label>
                <select name="category" id="edit_category" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
                    <option value="General">General</option>
                    <option value="Science">Science</option>
                    <option value="Commercial">Commercial</option>
                    <option value="Art">Art</option>
                </select>
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Student Capacity</label>
                <input type="number" name="capacity" id="edit_capacity" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Assigned Teacher</label>
                <select name="class_teacher_id" id="edit_teacher" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
                    <option value="">No Teacher Assigned</option>
                    <?php foreach ($teachers as $t): ?><option value="<?php echo $t->id; ?>"><?php echo htmlspecialchars($t->first_name . ' ' . $t->last_name); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-span-1 md:col-span-2 text-xs text-slate-500 bg-slate-50 p-3 rounded-xl border border-slate-100 text-center">
                Class is bound to <span class="text-brand-blue font-semibold"><?php echo $activeSession; ?></span> &bull; <span class="text-brand-blue font-semibold"><?php echo $activeTerm; ?></span>
            </div>
            <button type="submit" name="edit_class" class="col-span-1 md:col-span-2 bg-brand-blue hover:bg-brand-blue/90 text-white h-[42px] rounded-xl font-semibold shadow transition-all mt-1">Save Changes</button>
        </form>
    </div>
</div>

<script>
    /*
     * TomSelect replaces a <select> with a .ts-wrapper and keeps its OWN
     * internal state. Assigning `select.value = x` afterwards updates the
     * hidden native <select> but leaves the visible control showing the
     * placeholder — which is why the modal kept asking to "select a teacher".
     * This helper writes through TomSelect when it is attached.
     */
    function setSelectValue(id, value) {
        const el = document.getElementById(id);
        if (!el) { return null; }
        const val = (value === null || value === undefined) ? '' : String(value);
        el.value = val;
        if (el.tomselect) {
            try {
                if (val === '') {
                    el.tomselect.clear(true);
                } else {
                    el.tomselect.setValue(val, true);
                }
                el.tomselect.refreshOptions(false);
            } catch (e) {
                // Fall back to the native element below.
            }
        }
        return el;
    }

    /*
     * Populate the edit modal.
     *
     * `data` is the row's JSON (the class incl. `class_teacher_id`). When the
     * click comes from the infinite-scroll markup or the row was rendered from
     * a JOIN that did not expose the id, we fall back to the button's
     * data-teacher-id / data-teacher-name attributes so the Assigned Teacher
     * dropdown still reflects the real assignment instead of "No Teacher".
     */
    function openEditModal(data, btn) {
        if (!data || typeof data !== 'object') { data = {}; }
        if (!btn && window.event && window.event.currentTarget) {
            btn = window.event.currentTarget;
        }

        const setVal = (id, val) => {
            const el = document.getElementById(id);
            if (el) { el.value = (val === null || val === undefined) ? '' : val; }
        };

        setVal('edit_uuid', data.uuid || '');
        setVal('edit_name', data.class_name || '');
        setVal('edit_arm', data.arm || '');
        setVal('edit_code', data.class_code || '');
        setVal('edit_capacity', data.capacity || '');

        const selectByText = (id, val, fallback) => {
            const el = document.getElementById(id);
            if (!el || !val) { return; }
            let target = String(val);
            const nativeHasIt = Array.from(el.options).some(o => o.value === target);
            if (!nativeHasIt) {
                const ci = Array.from(el.options).find(o => o.value.toLowerCase() === target.toLowerCase());
                target = ci ? ci.value : (fallback === undefined ? '' : fallback);
            }
            setSelectValue(id, target);
        };
        selectByText('edit_section', data.section, 'Primary');
        selectByText('edit_category', data.category || 'General', 'General');

        // Assigned teacher: JSON first, then the row's data-* attributes.
        const teacherSelect = document.getElementById('edit_teacher');
        let teacherId = (data.class_teacher_id === null || data.class_teacher_id === undefined)
            ? ''
            : String(data.class_teacher_id).trim();
        let teacherName = ((data.first_name || '') + ' ' + (data.last_name || '')).trim();

        if (btn) {
            const attrId = (btn.getAttribute('data-teacher-id') || '').trim();
            if (!teacherId || teacherId === '0' || teacherId === 'null') {
                if (attrId && attrId !== '0') { teacherId = attrId; }
            }
            if (!teacherName) {
                teacherName = (btn.getAttribute('data-teacher-name') || '').trim();
            }
        }

        if (teacherSelect) {
            const usable = teacherId !== '' && teacherId !== '0' && teacherId !== 'null';
            const hasOption = usable && Array.from(teacherSelect.options).some(o => o.value === teacherId);

            // Teacher is assigned but missing from the list (inactive/removed):
            // inject the option BEFORE TomSelect reads the select.
            if (usable && !hasOption) {
                const label = teacherName || ('Current Teacher (#' + teacherId + ')');
                teacherSelect.add(new Option(label, teacherId, true, true));
            }

            teacherSelect.value = usable ? teacherId : '';
            // The modal is revealed below; the theme's MutationObserver/init
            // wraps this select on show. Sync BOTH the current wrapper and the
            // eventual one so neither can show the placeholder.
            setSelectValue('edit_teacher', usable ? teacherId : '');
        }

        document.getElementById('editModal').classList.remove('hidden');
        document.getElementById('editModal').classList.add('open');

        // Re-apply after the modal is visible: TomSelect may initialise on
        // show (see portal_theme.php) and would overwrite our selection.
        if (teacherSelect) {
            requestAnimationFrame(() => {
                const usable = teacherId !== '' && teacherId !== '0' && teacherId !== 'null';
                setSelectValue('edit_teacher', usable ? teacherId : '');
            });
        }
    }

    function applyFilters() {
        const sect = document.getElementById('sectFilter').value;
        const cat = document.getElementById('catFilter').value;
        const search = document.getElementById('searchInput').value;
        window.location.href = `?section=${encodeURIComponent(sect)}&category=${encodeURIComponent(cat)}&search=${encodeURIComponent(search)}`;
    }

    // Infinite Scroll Engine
    let offset = <?php echo $limit; ?>;
    let loading = false;
    let allLoaded = <?php echo (count($classes) < $limit) ? 'true' : 'false'; ?>;

    const observer = new IntersectionObserver((entries) => {
        if (entries[0].isIntersecting && !loading && !allLoaded) {
            loadMore();
        }
    }, { threshold: 0.1 });

    const sentinel = document.getElementById('loadMoreSentinel');
    if (sentinel) observer.observe(sentinel);

    async function loadMore() {
        loading = true;
        const sect = "<?php echo addslashes($sectFilter); ?>";
        const cat = "<?php echo addslashes($catFilter); ?>";
        const search = "<?php echo addslashes($searchFilter); ?>";

        try {
            const response = await fetch(`?ajax=1&offset=${offset}&section=${encodeURIComponent(sect)}&category=${encodeURIComponent(cat)}&search=${encodeURIComponent(search)}`);
            const html = await response.text();

            if (html.trim() === '') {
                allLoaded = true;
                sentinel.classList.add('hidden');
            } else {
                document.getElementById('classRegistry').insertAdjacentHTML('beforeend', html);
                offset += <?php echo $limit; ?>;
                const tempDiv = document.createElement('div');
                tempDiv.innerHTML = html;
                if (tempDiv.children.length < <?php echo $limit; ?>) {
                    allLoaded = true;
                    sentinel.classList.add('hidden');
                }
            }
        } catch (error) {
            console.error('Failed to load classes:', error);
        } finally {
            loading = false;
        }
    }
</script>

<?php render_footer(); ?>
