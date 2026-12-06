<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Handle Subject Creation
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_subject'])) {
    $uuid = bin2hex(random_bytes(18));
    $name = trim($_POST['subject_name']);
    $code = strtoupper(trim($_POST['subject_code']));

    $db->query("INSERT INTO subjects (uuid, subject_name, subject_code, category, subject_type, pass_mark, max_score, include_in_gpa, is_practical) 
                VALUES (:uuid, :name, :code, :cat, :type, :pass, :max, :gpa, :prac)");
    $db->bind(':uuid', $uuid);
    $db->bind(':name', $name);
    $db->bind(':code', $code);
    $db->bind(':cat', $_POST['category'] ?? 'Core');
    $db->bind(':type', $_POST['subject_type'] ?? 'General');
    $db->bind(':pass', (int) (($_POST['pass_mark'] ?? '') ?: 40));
    $db->bind(':max', (int) (($_POST['max_score'] ?? '') ?: 100));
    $db->bind(':gpa', isset($_POST['include_in_gpa']) ? 1 : 0);
    $db->bind(':prac', isset($_POST['is_practical']) ? 1 : 0);

    if ($db->execute()) {
        logActivity('admin', $_SESSION['admin_id'], "Added subject: " . $name);
        $_SESSION['flash_msg'] = "Subject added to curriculum successfully!";
        $_SESSION['flash_type'] = "success";
        redirect('/manage/academics/subjects');
    }
}

// Handle Subject Edit
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_subject'])) {
    $name = trim($_POST['subject_name']);
    $code = strtoupper(trim($_POST['subject_code']));

    $db->query("UPDATE subjects SET 
                subject_name = :name, 
                subject_code = :code, 
                category = :cat, 
                subject_type = :type, 
                pass_mark = :pass, 
                max_score = :max, 
                include_in_gpa = :gpa, 
                is_practical = :prac
                WHERE uuid = :uuid");
    $db->bind(':uuid', $_POST['uuid'] ?? '');
    $db->bind(':name', $name);
    $db->bind(':code', $code);
    $db->bind(':cat', $_POST['category'] ?? 'Core');
    $db->bind(':type', $_POST['subject_type'] ?? 'General');
    $db->bind(':pass', (int) (($_POST['pass_mark'] ?? '') ?: 40));
    $db->bind(':max', (int) (($_POST['max_score'] ?? '') ?: 100));
    $db->bind(':gpa', isset($_POST['include_in_gpa']) ? 1 : 0);
    $db->bind(':prac', isset($_POST['is_practical']) ? 1 : 0);

    if ($db->execute()) {
        logActivity('admin', $_SESSION['admin_id'], "Updated subject: " . $name);
        $_SESSION['flash_msg'] = "Subject updated successfully!";
        $_SESSION['flash_type'] = "success";
        redirect('/manage/academics/subjects');
    }
}

/*
 * Subject deletion is REFUSED once a subject is in use.
 *
 * `subjects.id` is a FK target for class_subjects, results, academic_materials
 * and timetable_entries. Hard-deleting a subject therefore either throws a FK
 * error or (with cascade) erases recorded marks — so a subject that is mapped
 * to a class, has results, has materials or is timetabled can never be removed.
 * Nothing here deletes; an unused subject is simply retired by the admin.
 */
if (isset($_POST['delete_subject'])) {
    security_csrf_guard();

    $uuid = (string) ($_POST['uuid'] ?? '');
    $db->query("SELECT id, subject_name FROM subjects WHERE uuid = :uuid LIMIT 1");
    $db->bind(':uuid', $uuid);
    $subject = $db->single();

    if (!$subject) {
        setFlashAndReload('That subject no longer exists.', 'error', '/manage/academics/subjects');
    }

    $sid = (int) $subject->id;
    $blockers = [];
    $checks = [
        ['class_subjects',       'class curriculum mapping'],
        ['results',              'recorded results'],
        ['academic_materials',   'learning materials'],
        ['timetable_entries',    'timetable entries'],
        ['staff_class_subjects', 'staff assignments'],
    ];
    foreach ($checks as [$table, $label]) {
        try {
            $db->query("SELECT COUNT(*) AS c FROM `{$table}` WHERE subject_id = :sid");
            $db->bind(':sid', $sid);
            $n = (int) ($db->single()->c ?? 0);
            if ($n > 0) { $blockers[] = $n . ' ' . $label; }
        } catch (Throwable $e) { /* table absent in this deployment */ }
    }

    if ($blockers) {
        setFlashAndReload(
            '"' . $subject->subject_name . '" cannot be deleted — it is still used by '
            . implode(', ', $blockers) . '. Remove those references first.',
            'error',
            '/manage/academics/subjects'
        );
    }

    // Unused: safe to remove.
    $db->query("DELETE FROM subjects WHERE id = :id");
    $db->bind(':id', $sid);
    $db->execute();

    logActivity('admin', $_SESSION['admin_id'], "Deleted unused subject: " . $subject->subject_name);
    setFlashAndReload('Subject "' . $subject->subject_name . '" removed from the curriculum.', 'success', '/manage/academics/subjects');
}

// Legacy GET delete links no longer mutate anything — send them to the page.
if (isset($_GET['delete'])) {
    setFlashAndReload('Deleting a subject requires confirmation.', 'error', '/manage/academics/subjects');
}

// Pagination Logic
$limit = 20;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = isset($_GET['offset']) ? (int)$_GET['offset'] : (($page - 1) * $limit);

// Filter Logic
$catFilter = $_GET['category'] ?? '';
$typeFilter = $_GET['type'] ?? '';
$searchFilter = $_GET['search'] ?? '';

$whereClauses = [];
$queryParams = [];

if ($catFilter) {
    $whereClauses[] = "category = :cat";
    $queryParams[':cat'] = $catFilter;
}
if ($typeFilter) {
    $whereClauses[] = "subject_type = :type";
    $queryParams[':type'] = $typeFilter;
}
if ($searchFilter) {
    $whereClauses[] = "(subject_name LIKE :search OR subject_code LIKE :search_code)";
    $queryParams[':search'] = "%$searchFilter%";
    $queryParams[':search_code'] = "%$searchFilter%";
}

$whereSql = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

// Fetch Subjects
$db->query("SELECT s.*,
            (SELECT COUNT(*) FROM class_subjects cs WHERE cs.subject_id = s.id) as mapped_classes_count
            FROM subjects s $whereSql 
            ORDER BY s.subject_type ASC, s.subject_name ASC
            LIMIT :limit OFFSET :offset");

foreach ($queryParams as $key => $val) {
    $db->bind($key, $val);
}
$db->bind(':limit', (int)$limit);
$db->bind(':offset', (int)$offset);
$subjects = $db->resultSet();

// Handle AJAX for Infinite Scroll
if (isset($_GET['ajax'])) {
    foreach ($subjects as $s): 
        $typeBadge = match($s->subject_type) {
            'Nursery' => 'bg-amber-50 text-amber-700 border-amber-200',
            'Primary' => 'bg-sky-50 text-sky-700 border-sky-200',
            'Junior' => 'bg-blue-50 text-blue-700 border-blue-200',
            'Senior' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
            default => 'bg-slate-50 text-slate-700 border-slate-200'
        };
        $catBadge = ($s->category == 'Core') ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-purple-50 text-purple-700 border-purple-200';
    ?>
        <tr class="hover:bg-slate-50/60 transition-colors">
            <td class="px-4 py-3.5">
                <div class="font-semibold text-slate-800"><?php echo htmlspecialchars($s->subject_name); ?></div>
                <div class="text-xs text-slate-400 font-mono"><?php echo htmlspecialchars($s->subject_code); ?></div>
            </td>
            <td class="px-4 py-3.5">
                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border <?php echo $typeBadge; ?>">
                    <?php echo htmlspecialchars($s->subject_type); ?>
                </span>
            </td>
            <td class="px-4 py-3.5">
                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border <?php echo $catBadge; ?>">
                    <?php echo htmlspecialchars($s->category); ?>
                </span>
            </td>
            <td class="px-4 py-3.5 text-sm font-semibold text-brand-blue"><?php echo (int)$s->pass_mark; ?>%</td>
            <td class="px-4 py-3.5 text-sm text-slate-600"><?php echo (int)$s->max_score; ?></td>
            <td class="px-4 py-3.5 text-sm">
                <span class="font-semibold text-brand-blue"><?php echo (int)$s->mapped_classes_count; ?></span>
                <span class="text-xs text-slate-400">classes</span>
            </td>
            <td class="px-4 py-3.5">
                <?php if ($s->is_practical): ?>
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Yes</span>
                <?php else: ?>
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-500 border border-slate-200">No</span>
                <?php endif; ?>
            </td>
            <td class="px-4 py-3.5">
                <div class="flex items-center gap-2">
                    <button onclick='openEditModal(<?php echo json_encode($s); ?>)' class="w-8 h-8 flex items-center justify-center rounded-lg bg-slate-100 text-slate-500 hover:text-brand-blue hover:bg-slate-200 transition-all" title="Edit Subject">
                        <i class="fas fa-pen text-xs"></i>
                    </button>
                    <button type="button"
                            onclick="askDeleteSubject(<?php echo (int) $s->mapped_classes_count; ?>, <?php echo htmlspecialchars(json_encode([
                                'uuid' => $s->uuid,
                                'name' => $s->subject_name,
                                'code' => $s->subject_code,
                            ]), ENT_QUOTES); ?>)"
                            class="w-8 h-8 flex items-center justify-center rounded-lg bg-slate-100 text-slate-500 hover:text-rose-500 hover:bg-rose-50 transition-all" title="Delete Subject">
                        <i class="fas fa-trash text-xs"></i>
                    </button>
                </div>
            </td>
        </tr>
    <?php endforeach; exit;
}

$db->query("SELECT COUNT(*) as total FROM subjects $whereSql");
foreach ($queryParams as $key => $val) {
    $db->bind($key, $val);
}
$totalCount = $db->single()->total;

$db->query("SELECT 
    COUNT(*) as total,
    COUNT(CASE WHEN category = 'Core' THEN 1 END) as core_cnt,
    COUNT(CASE WHEN subject_type = 'Junior' THEN 1 END) as junior_cnt,
    COUNT(CASE WHEN subject_type = 'Senior' THEN 1 END) as senior_cnt,
    COUNT(CASE WHEN is_practical = 1 THEN 1 END) as practical_cnt
    FROM subjects");
$subStats = $db->single();

render_header("Curriculum Subjects");
?>

<div class="pb-20">

    <!-- PAGE HEADER -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Subjects & Curriculum</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Configure school subjects, pass marks, categories, and practical requirements.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/manage/academics/class-subjects" class="inline-flex items-center gap-2 bg-slate-100 hover:bg-slate-200 text-brand-blue text-sm font-semibold px-4 h-[42px] rounded-xl transition-all no-underline">
                <i class="fas fa-network-wired"></i> Subject Mapping
            </a>
            <button onclick="document.getElementById('addModal').classList.remove('hidden')" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-sm font-semibold px-5 h-[42px] rounded-xl shadow transition-all">
                <i class="fas fa-plus"></i> Add Subject
            </button>
        </div>
    </div>

    <!-- STAT CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-indigo-50 text-indigo-700"><i class="fas fa-book"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($subStats->total ?? 0); ?></div>
                <div class="stat-label">Total Subjects</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-star"></i></div>
            <div>
                <div class="stat-number" style="color:#006808;"><?php echo number_format($subStats->core_cnt ?? 0); ?></div>
                <div class="stat-label">Core Subjects</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-graduation-cap"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($subStats->junior_cnt ?? 0); ?></div>
                <div class="stat-label">Junior Secondary</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-purple-50 text-purple-700"><i class="fas fa-award"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($subStats->senior_cnt ?? 0); ?></div>
                <div class="stat-label">Senior Secondary</div>
            </div>
        </div>
    </div>

    <!-- FILTERS CARD -->
    <div class="card mb-4">
        <div class="flex flex-wrap items-center gap-3">
            <div class="flex-grow relative min-w-[200px]">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                <input type="text" id="searchInput" value="<?php echo htmlspecialchars($searchFilter); ?>"
                    placeholder="Search subjects or codes..."
                    onkeyup="if(event.key === 'Enter') applyFilters()"
                    class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-9 pr-3 py-2 text-sm text-slate-600 outline-none focus:border-brand-blue/30 transition-all">
            </div>
            <select id="typeFilter" onchange="applyFilters()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-600 outline-none">
                <option value="">All Levels</option>
                <option value="Nursery" <?php echo ($typeFilter == 'Nursery') ? 'selected' : ''; ?>>Nursery</option>
                <option value="Primary" <?php echo ($typeFilter == 'Primary') ? 'selected' : ''; ?>>Primary</option>
                <option value="Junior" <?php echo ($typeFilter == 'Junior') ? 'selected' : ''; ?>>Junior</option>
                <option value="Senior" <?php echo ($typeFilter == 'Senior') ? 'selected' : ''; ?>>Senior</option>
                <option value="General" <?php echo ($typeFilter == 'General') ? 'selected' : ''; ?>>General</option>
            </select>
            <select id="catFilter" onchange="applyFilters()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-600 outline-none">
                <option value="">All Categories</option>
                <option value="Core" <?php echo ($catFilter == 'Core') ? 'selected' : ''; ?>>Core</option>
                <option value="Elective" <?php echo ($catFilter == 'Elective') ? 'selected' : ''; ?>>Elective</option>
                <option value="Vocational" <?php echo ($catFilter == 'Vocational') ? 'selected' : ''; ?>>Vocational</option>
                <option value="General" <?php echo ($catFilter == 'General') ? 'selected' : ''; ?>>General</option>
            </select>
            <button onclick="applyFilters()" class="inline-flex items-center gap-1.5 px-4 py-2 bg-brand-blue text-white rounded-xl text-xs font-semibold hover:bg-brand-blue/90 transition-all">
                <i class="fas fa-filter text-[10px]"></i> Filter
            </button>
            <?php if ($catFilter || $typeFilter || $searchFilter): ?>
                <a href="/manage/academics/subjects" class="inline-flex items-center gap-1 px-4 py-2 bg-rose-50 text-rose-500 rounded-xl text-xs font-semibold hover:bg-rose-100 transition-all no-underline">
                    <i class="fas fa-rotate-right text-[10px]"></i> Reset
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- SUBJECTS TABLE CARD -->
    <div class="card">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-base font-semibold text-brand-blue m-0" style="font-family:'Marcellus',serif;">Subjects</h3>
            <span class="text-xs text-slate-500 font-medium">Showing <strong><?php echo count($subjects); ?></strong> of <?php echo $totalCount; ?> subjects</span>
        </div>

        <?php if (empty($subjects)): ?>
            <div class="text-center py-16">
                <i class="fas fa-book text-4xl text-slate-200 mb-4"></i>
                <p class="text-sm text-slate-400 font-medium">No subjects found matching your criteria.</p>
                <button onclick="document.getElementById('addModal').classList.remove('hidden')" class="mt-4 inline-flex items-center gap-2 bg-brand-blue text-white text-sm font-semibold px-5 h-[40px] rounded-xl shadow transition-all">
                    <i class="fas fa-plus"></i> Add Subject
                </button>
            </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50">
                        <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Subject Name</th>
                        <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Level</th>
                        <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Category</th>
                        <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Pass Mark</th>
                        <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Max Score</th>
                        <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Assigned Classes</th>
                        <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Practical</th>
                        <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Actions</th>
                    </tr>
                </thead>
                <tbody id="subjectRegistry" class="divide-y divide-slate-100">
                    <?php foreach ($subjects as $s): 
                        $typeBadge = match($s->subject_type) {
                            'Nursery' => 'bg-amber-50 text-amber-700 border-amber-200',
                            'Primary' => 'bg-sky-50 text-sky-700 border-sky-200',
                            'Junior' => 'bg-blue-50 text-blue-700 border-blue-200',
                            'Senior' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                            default => 'bg-slate-50 text-slate-700 border-slate-200'
                        };
                        $catBadge = ($s->category == 'Core') ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-purple-50 text-purple-700 border-purple-200';
                    ?>
                    <tr class="hover:bg-slate-50/60 transition-colors">
                        <td class="px-4 py-3.5">
                            <div class="font-semibold text-slate-800"><?php echo htmlspecialchars($s->subject_name); ?></div>
                            <div class="text-xs text-slate-400 font-mono"><?php echo htmlspecialchars($s->subject_code); ?></div>
                        </td>
                        <td class="px-4 py-3.5">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border <?php echo $typeBadge; ?>">
                                <?php echo htmlspecialchars($s->subject_type); ?>
                            </span>
                        </td>
                        <td class="px-4 py-3.5">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border <?php echo $catBadge; ?>">
                                <?php echo htmlspecialchars($s->category); ?>
                            </span>
                        </td>
                        <td class="px-4 py-3.5 text-sm font-semibold text-brand-blue"><?php echo (int)$s->pass_mark; ?>%</td>
                        <td class="px-4 py-3.5 text-sm text-slate-600"><?php echo (int)$s->max_score; ?></td>
                        <td class="px-4 py-3.5 text-sm">
                            <span class="font-semibold text-brand-blue"><?php echo (int)$s->mapped_classes_count; ?></span>
                            <span class="text-xs text-slate-400">classes</span>
                        </td>
                        <td class="px-4 py-3.5">
                            <?php if ($s->is_practical): ?>
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Yes</span>
                            <?php else: ?>
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-500 border border-slate-200">No</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3.5">
                            <div class="flex items-center gap-2">
                                <button onclick='openEditModal(<?php echo json_encode($s); ?>)' class="w-8 h-8 flex items-center justify-center rounded-lg bg-slate-100 text-slate-500 hover:text-brand-blue hover:bg-slate-200 transition-all" title="Edit Subject">
                                    <i class="fas fa-pen text-xs"></i>
                                </button>
                                <button type="button"
                                        onclick="askDeleteSubject(<?php echo (int) $s->mapped_classes_count; ?>, <?php echo htmlspecialchars(json_encode([
                                            'uuid'  => $s->uuid,
                                            'name'  => $s->subject_name,
                                            'code'  => $s->subject_code,
                                        ]), ENT_QUOTES); ?>)"
                                        class="w-8 h-8 flex items-center justify-center rounded-lg bg-slate-100 text-slate-500 hover:text-rose-500 hover:bg-rose-50 transition-all" title="Delete Subject">
                                    <i class="fas fa-trash text-xs"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php render_table_footer((int)$totalCount, (int)$page, (int)$limit); ?>
        <?php endif; ?>
    </div>

</div>

<!-- Add Modal -->
<div class="modal-overlay hidden" id="addModal">
    <div class="modal-box max-w-xl">
        <div class="flex justify-between items-center mb-4 pb-3 border-b border-slate-100">
            <h3 class="text-lg font-bold text-brand-blue m-0" style="font-family:'Marcellus',serif;">Add New Subject</h3>
            <button onclick="document.getElementById('addModal').classList.add('hidden')" class="w-8 h-8 flex items-center justify-center rounded-lg bg-slate-100 text-slate-400 hover:text-rose-500 transition-colors text-lg leading-none">&times;</button>
        </div>
        <form action="" method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Subject Name <span class="text-rose-500">*</span></label>
                <input type="text" name="subject_name" placeholder="e.g. Mathematics" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none focus:border-brand-blue/50 transition-all text-slate-800 h-[42px]">
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Subject Code <span class="text-rose-500">*</span></label>
                <input type="text" name="subject_code" placeholder="e.g. MTH" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none focus:border-brand-blue/50 transition-all text-slate-800 h-[42px]">
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Level</label>
                <select name="subject_type" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
                    <option value="Nursery">Nursery</option>
                    <option value="Primary">Primary</option>
                    <option value="Junior">Junior Secondary</option>
                    <option value="Senior">Senior Secondary</option>
                    <option value="General" selected>General</option>
                </select>
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Category</label>
                <select name="category" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
                    <option value="Core" selected>Core</option>
                    <option value="Elective">Elective</option>
                    <option value="Vocational">Vocational</option>
                    <option value="General">General</option>
                </select>
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Pass Mark (%)</label>
                <input type="number" name="pass_mark" value="40" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Maximum Score</label>
                <input type="number" name="max_score" value="100" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
            </div>
            <div class="col-span-1 md:col-span-2 flex items-center gap-6 py-2">
                <label class="flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-700">
                    <input type="checkbox" name="include_in_gpa" value="1" checked class="w-4 h-4 rounded text-brand-blue focus:ring-0">
                    Include in Report GPA / Overall Average
                </label>
                <label class="flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-700">
                    <input type="checkbox" name="is_practical" value="1" class="w-4 h-4 rounded text-brand-blue focus:ring-0">
                    Has Practical Component
                </label>
            </div>
            <button type="submit" name="add_subject" class="col-span-1 md:col-span-2 bg-brand-blue hover:bg-brand-blue/90 text-white h-[42px] rounded-xl font-semibold shadow transition-all mt-1">Add Subject</button>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal-overlay hidden" id="editModal">
    <div class="modal-box max-w-xl">
        <div class="flex justify-between items-center mb-4 pb-3 border-b border-slate-100">
            <h3 class="text-lg font-bold text-brand-blue m-0" style="font-family:'Marcellus',serif;">Edit Subject</h3>
            <button onclick="document.getElementById('editModal').classList.add('hidden')" class="w-8 h-8 flex items-center justify-center rounded-lg bg-slate-100 text-slate-400 hover:text-rose-500 transition-colors text-lg leading-none">&times;</button>
        </div>
        <form action="" method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
            <input type="hidden" name="uuid" id="edit_uuid">
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Subject Name</label>
                <input type="text" name="subject_name" id="edit_name" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none focus:border-brand-blue/50 transition-all text-slate-800 h-[42px]">
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Subject Code</label>
                <input type="text" name="subject_code" id="edit_code" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none focus:border-brand-blue/50 transition-all text-slate-800 h-[42px]">
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Level</label>
                <select name="subject_type" id="edit_type" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
                    <option value="Nursery">Nursery</option>
                    <option value="Primary">Primary</option>
                    <option value="Junior">Junior Secondary</option>
                    <option value="Senior">Senior Secondary</option>
                    <option value="General">General</option>
                </select>
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Category</label>
                <select name="category" id="edit_cat" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
                    <option value="Core">Core</option>
                    <option value="Elective">Elective</option>
                    <option value="Vocational">Vocational</option>
                    <option value="General">General</option>
                </select>
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Pass Mark (%)</label>
                <input type="number" name="pass_mark" id="edit_pass" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
            </div>
            <div class="space-y-1">
                <label class="font-semibold text-slate-600 text-xs">Maximum Score</label>
                <input type="number" name="max_score" id="edit_max" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 outline-none text-slate-800 h-[42px]">
            </div>
            <div class="col-span-1 md:col-span-2 flex items-center gap-6 py-2">
                <label class="flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-700">
                    <input type="checkbox" name="include_in_gpa" id="edit_gpa" value="1" class="w-4 h-4 rounded text-brand-blue focus:ring-0">
                    Include in Report GPA / Overall Average
                </label>
                <label class="flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-700">
                    <input type="checkbox" name="is_practical" id="edit_prac" value="1" class="w-4 h-4 rounded text-brand-blue focus:ring-0">
                    Has Practical Component
                </label>
            </div>
            <button type="submit" name="edit_subject" class="col-span-1 md:col-span-2 bg-brand-blue hover:bg-brand-blue/90 text-white h-[42px] rounded-xl font-semibold shadow transition-all mt-1">Save Changes</button>
        </form>
    </div>
</div>

<!-- Delete Subject Modal (POST + CSRF; blocked when the subject is in use) -->
<div class="modal-overlay hidden" id="deleteModal">
    <div class="modal-box max-w-md">
        <div class="flex justify-between items-center mb-4 pb-3 border-b border-slate-100">
            <h3 class="text-lg font-bold text-rose-600 m-0" style="font-family:'Marcellus',serif;">Delete Subject</h3>
            <button type="button" onclick="closeDeleteModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-slate-100 text-slate-400 hover:text-rose-500 transition-colors text-lg leading-none">&times;</button>
        </div>

        <div id="deleteBlocked" class="hidden">
            <div class="rounded-xl px-4 py-3 mb-4" style="background:#fffbeb;border:1px solid #fde68a;">
                <p class="text-[12px] m-0" style="color:#92400e;">
                    <i class="fas fa-lock text-[10px]"></i>
                    <strong id="deleteBlockedName"></strong> is mapped to
                    <span id="deleteBlockedCount"></span> class(es). Remove it from the class
                    curriculum in <a href="/manage/academics/class-subjects" class="underline font-semibold">Subject Mapping</a>
                    before deleting it.
                </p>
            </div>
            <p class="text-[12px] text-slate-500 mb-4">
                Deleting a subject in use would detach recorded results and timetable entries, so it is blocked.
            </p>
            <button type="button" onclick="closeDeleteModal()" class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 h-[42px] rounded-xl font-semibold transition-all">Close</button>
        </div>

        <div id="deleteAllowed" class="hidden">
            <p class="text-[12.5px] text-slate-600 mb-1">
                Permanently remove <strong id="deleteName"></strong> <span class="font-mono text-xs text-slate-400" id="deleteCode"></span> from the curriculum?
            </p>
            <p class="text-[11px] text-slate-400 mb-4">This subject is not used by any class, result, material or timetable entry.</p>
            <form method="POST" action="" class="flex gap-3">
                <input type="hidden" name="uuid" id="delete_uuid">
                <?php /* The action flag must be a real field too — a button's name/value is NOT submitted when JS builds the FormData. */ ?>
                <input type="hidden" name="delete_subject" value="1">
                <button type="button" onclick="closeDeleteModal()" class="flex-1 bg-slate-100 hover:bg-slate-200 text-slate-700 h-[42px] rounded-xl font-semibold transition-all">Cancel</button>
                <button type="submit" class="flex-1 bg-rose-600 hover:bg-rose-700 text-white h-[42px] rounded-xl font-semibold shadow transition-all">Delete Subject</button>
            </form>
        </div>
    </div>
</div>

<script>
    function openDeleteModal(subject, mappedCount) {
        const modal = document.getElementById('deleteModal');
        document.getElementById('delete_uuid').value = subject.uuid || '';
        document.getElementById('deleteName').textContent = subject.name || '';
        document.getElementById('deleteCode').textContent = subject.code ? '(' + subject.code + ')' : '';
        document.getElementById('deleteBlockedName').textContent = subject.name || 'This subject';
        document.getElementById('deleteBlockedCount').textContent = mappedCount;

        const blocked = mappedCount > 0;
        document.getElementById('deleteBlocked').classList.toggle('hidden', !blocked);
        document.getElementById('deleteAllowed').classList.toggle('hidden', blocked);

        modal.classList.remove('hidden');
    }
    function closeDeleteModal() {
        document.getElementById('deleteModal').classList.add('hidden');
    }
    document.getElementById('deleteModal').addEventListener('click', function (e) {
        if (e.target === this) closeDeleteModal();
    });
</script>

<script>
    function openEditModal(data) {
        document.getElementById('edit_uuid').value = data.uuid;
        document.getElementById('edit_name').value = data.subject_name;
        document.getElementById('edit_code').value = data.subject_code;
        document.getElementById('edit_type').value = data.subject_type || 'General';
        document.getElementById('edit_cat').value = data.category || 'Core';
        document.getElementById('edit_pass').value = data.pass_mark || 40;
        document.getElementById('edit_max').value = data.max_score || 100;
        document.getElementById('edit_gpa').checked = (parseInt(data.include_in_gpa) === 1);
        document.getElementById('edit_prac').checked = (parseInt(data.is_practical) === 1);
        document.getElementById('editModal').classList.remove('hidden');
    }

    function askDeleteSubject(mappedCount, subject) {
        openDeleteModal(subject, parseInt(mappedCount) || 0);
    }

    function applyFilters() {
        const cat = document.getElementById('catFilter').value;
        const type = document.getElementById('typeFilter').value;
        const search = document.getElementById('searchInput').value;
        window.location.href = `?category=${encodeURIComponent(cat)}&type=${encodeURIComponent(type)}&search=${encodeURIComponent(search)}`;
    }

    // Infinite Scroll Engine
    let offset = <?php echo $limit; ?>;
    let loading = false;
    let allLoaded = <?php echo (count($subjects) < $limit) ? 'true' : 'false'; ?>;

    const observer = new IntersectionObserver((entries) => {
        if (entries[0].isIntersecting && !loading && !allLoaded) {
            loadMore();
        }
    }, { threshold: 0.1 });

    const sentinel = document.getElementById('loadMoreSentinel');
    if (sentinel) observer.observe(sentinel);

    async function loadMore() {
        loading = true;
        const cat = "<?php echo addslashes($catFilter); ?>";
        const type = "<?php echo addslashes($typeFilter); ?>";
        const search = "<?php echo addslashes($searchFilter); ?>";

        try {
            const response = await fetch(`?ajax=1&offset=${offset}&category=${encodeURIComponent(cat)}&type=${encodeURIComponent(type)}&search=${encodeURIComponent(search)}`);
            const html = await response.text();

            if (html.trim() === '') {
                allLoaded = true;
                sentinel.classList.add('hidden');
            } else {
                document.getElementById('subjectRegistry').insertAdjacentHTML('beforeend', html);
                offset += <?php echo $limit; ?>;
                const tempDiv = document.createElement('div');
                tempDiv.innerHTML = html;
                if (tempDiv.children.length < <?php echo $limit; ?>) {
                    allLoaded = true;
                    sentinel.classList.add('hidden');
                }
            }
        } catch (error) {
            console.error('Failed to load subjects:', error);
        } finally {
            loading = false;
        }
    }
</script>

<?php render_footer(); ?>
