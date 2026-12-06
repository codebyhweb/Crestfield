<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_material'])) {
    $mid = $_POST['material_id'];
    $db->query("DELETE FROM academic_materials WHERE id = :id");
    $db->bind(':id', $mid);
    if ($db->execute()) {
        logActivity('admin', $_SESSION['admin_id'], "Deleted academic material ID: $mid");
        setFlashAndReload("Material removed from repository successfully.", "success", "/manage/academics/materials");
    } else {
        setFlashAndReload("Failed to delete material.", "error", "/manage/academics/materials");
    }
}

// Pagination Logic
$limit = 12;
$offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;

// Filter Logic
$typeFilter = $_GET['type'] ?? '';
$classFilter = $_GET['class_id'] ?? '';
$searchFilter = $_GET['search'] ?? '';

$whereClauses = [];
$queryParams = [];

if ($typeFilter) {
    $whereClauses[] = "m.material_type = :type";
    $queryParams[':type'] = $typeFilter;
}
if ($classFilter) {
    $whereClauses[] = "m.class_id = :cid";
    $queryParams[':cid'] = $classFilter;
}
if ($searchFilter) {
    $whereClauses[] = "(m.title LIKE :search OR s.subject_name LIKE :search_sub)";
    $queryParams[':search'] = "%$searchFilter%";
    $queryParams[':search_sub'] = "%$searchFilter%";
}

$whereSql = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

// Fetch Materials
$db->query("SELECT m.*, s.subject_name, c.class_name, c.arm,
            (SELECT COUNT(*) FROM material_submissions WHERE material_id = m.id) as submission_count
            FROM academic_materials m 
            JOIN subjects s ON m.subject_id = s.id 
            JOIN classes c ON m.class_id = c.id 
            $whereSql
            ORDER BY m.created_at DESC
            LIMIT :limit OFFSET :offset");

foreach ($queryParams as $key => $val) {
    $db->bind($key, $val);
}
$db->bind(':limit', (int)$limit);
$db->bind(':offset', (int)$offset);
$materials = $db->resultSet();

// Handle AJAX for Infinite Scroll
if (isset($_GET['ajax'])) {
    foreach ($materials as $m):
        $typeIcon = match ($m->material_type) {
            'Note' => 'fa-book-open',
            'Assignment' => 'fa-pen-to-square',
            'Revision' => 'fa-rotate-right',
            'Past Question' => 'fa-clock-rotate-left',
            'Project' => 'fa-layer-group',
            default => 'fa-file-lines'
        };
        $pillClass = match ($m->material_type) {
            'Note' => 'bg-blue-50 text-blue-700 border-blue-200',
            'Assignment' => 'bg-amber-50 text-amber-700 border-amber-200',
            'Revision' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'Past Question' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
            'Project' => 'bg-purple-50 text-purple-700 border-purple-200',
            default => 'bg-slate-50 text-slate-700 border-slate-200'
        };
        $classDisplay = htmlspecialchars($m->class_name . ($m->arm ? ' ' . $m->arm : ''));
?>
        <div class="card relative flex flex-col justify-between mb-0 hover:border-brand-blue/30 transition-all">
            <div class="flex justify-between items-start mb-3">
                <div class="w-10 h-10 rounded-xl bg-slate-50 flex items-center justify-center text-brand-blue border border-slate-200">
                    <i class="fas <?php echo $typeIcon; ?> text-sm"></i>
                </div>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border <?php echo $pillClass; ?>">
                    <?php echo htmlspecialchars($m->material_type); ?>
                </span>
            </div>
            <div class="mb-4">
                <h4 class="text-sm font-bold text-slate-800 mb-1 line-clamp-1" title="<?php echo htmlspecialchars($m->title); ?>">
                    <?php echo htmlspecialchars($m->title); ?>
                </h4>
                <p class="text-xs text-slate-400 m-0">
                    <span class="font-medium text-slate-600"><?php echo htmlspecialchars($m->subject_name); ?></span> &bull; <?php echo $classDisplay; ?>
                </p>
            </div>
            <div class="flex items-center justify-between pt-3 border-t border-[#E6E8EC]">
                <span class="text-[11px] text-slate-400 font-medium"><?php echo date('M d, Y', strtotime($m->created_at)); ?></span>
                <div class="flex items-center gap-1.5">
                    <?php if ($m->file_path): ?>
                        <a href="/uploads/materials/<?php echo htmlspecialchars($m->file_path); ?>" target="_blank" class="w-7 h-7 bg-slate-50 border border-slate-200 rounded-lg flex items-center justify-center text-slate-500 hover:text-brand-blue hover:bg-slate-100 transition-all text-xs" title="Download Resource">
                            <i class="fas fa-download"></i>
                        </a>
                    <?php endif; ?>
                    <form method="POST" onsubmit="return confirm('Delete this learning material?')">
                        <input type="hidden" name="material_id" value="<?php echo $m->id; ?>">
                        <button type="submit" name="delete_material" class="w-7 h-7 bg-slate-50 border border-slate-200 rounded-lg flex items-center justify-center text-slate-500 hover:text-rose-500 hover:bg-rose-50 transition-all text-xs" title="Delete Material">
                            <i class="fas fa-trash"></i>
                        </button>
                    </form>
                </div>
            </div>
        </div>
<?php endforeach;
    exit;
}

$db->query("SELECT COUNT(*) as total FROM academic_materials m JOIN subjects s ON m.subject_id = s.id JOIN classes c ON m.class_id = c.id $whereSql");
foreach ($queryParams as $key => $val) {
    $db->bind($key, $val);
}
$totalMaterialsCount = $db->single()->total ?? 0;

// Fetch Storage (Sum of file sizes)
$totalStorageBytes = 0;
$db->query("SELECT file_path AS content_file FROM academic_materials WHERE file_path IS NOT NULL AND file_path <> ''");
$files = $db->resultSet();
foreach ($files as $f) {
    $filePath = __DIR__ . "/../../uploads/materials/" . $f->content_file;
    if (file_exists($filePath)) {
        $totalStorageBytes += filesize($filePath);
    }
}
$storageDisplay = ($totalStorageBytes > 1048576)
    ? round($totalStorageBytes / 1048576, 2) . " MB"
    : round($totalStorageBytes / 1024, 2) . " KB";

$db->query("SELECT * FROM subjects ORDER BY subject_name");
$subjects = $db->resultSet();

$classes = getFilteredClasses('', 'c.id ASC');

$db->query("SELECT COUNT(DISTINCT subject_id) as count FROM academic_materials");
$subjectCount = $db->single()->count ?? 0;

$db->query("SELECT COUNT(DISTINCT class_id) as count FROM academic_materials");
$classCount = $db->single()->count ?? 0;

render_header("Learning Materials");
?>

<div class="pb-20">

    <!-- PAGE HEADER -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Learning Materials</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Distribute lesson notes, assignments, past papers, and digital classroom assets.</p>
            </div>
        </div>
        <a href="/manage/academics/material-add" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-sm font-semibold px-5 h-[42px] rounded-xl shadow transition-all no-underline">
            <i class="fas fa-plus"></i> Upload Material
        </a>
    </div>

    <!-- STAT CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-indigo-50 text-indigo-700"><i class="fas fa-layer-group"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($totalMaterialsCount); ?></div>
                <div class="stat-label">Total Resources</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-book-open"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($subjectCount); ?></div>
                <div class="stat-label">Subject Coverage</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-school"></i></div>
            <div>
                <div class="stat-number" style="color:#006808;"><?php echo number_format($classCount); ?></div>
                <div class="stat-label">Class Reach</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-hard-drive"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo $storageDisplay; ?></div>
                <div class="stat-label">Storage Used</div>
            </div>
        </div>
    </div>

    <!-- FILTERS CARD -->
    <div class="card mb-4">
        <div class="flex flex-wrap items-center gap-3">
            <div class="flex-grow relative min-w-[200px]">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                <input type="text" id="searchInput" value="<?php echo htmlspecialchars($searchFilter); ?>"
                    placeholder="Search materials or subjects..."
                    onkeyup="if(event.key === 'Enter') applyFilters()"
                    class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-9 pr-3 py-2 text-sm text-slate-600 outline-none focus:border-brand-blue/30 transition-all">
            </div>
            <select id="typeFilter" onchange="applyFilters()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-600 outline-none">
                <option value="">All Types</option>
                <option value="Note" <?php echo ($typeFilter == 'Note') ? 'selected' : ''; ?>>Notes</option>
                <option value="Assignment" <?php echo ($typeFilter == 'Assignment') ? 'selected' : ''; ?>>Assignments</option>
                <option value="Revision" <?php echo ($typeFilter == 'Revision') ? 'selected' : ''; ?>>Revision</option>
                <option value="Past Question" <?php echo ($typeFilter == 'Past Question') ? 'selected' : ''; ?>>Past Questions</option>
                <option value="Project" <?php echo ($typeFilter == 'Project') ? 'selected' : ''; ?>>Project</option>
            </select>
            <select id="classFilter" onchange="applyFilters()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-600 outline-none">
                <option value="">All Classes</option>
                <?php foreach ($classes as $cl): 
                    $clName = htmlspecialchars($cl->class_name . ($cl->arm ? ' ' . $cl->arm : ''));
                ?>
                    <option value="<?php echo $cl->id; ?>" <?php echo ($classFilter == $cl->id) ? 'selected' : ''; ?>><?php echo $clName; ?></option>
                <?php endforeach; ?>
            </select>
            <button onclick="applyFilters()" class="inline-flex items-center gap-1.5 px-4 py-2 bg-brand-blue text-white rounded-xl text-xs font-semibold hover:bg-brand-blue/90 transition-all">
                <i class="fas fa-filter text-[10px]"></i> Filter
            </button>
            <?php if ($typeFilter || $classFilter || $searchFilter): ?>
                <a href="/manage/academics/materials" class="inline-flex items-center gap-1 px-4 py-2 bg-rose-50 text-rose-500 rounded-xl text-xs font-semibold hover:bg-rose-100 transition-all no-underline">
                    <i class="fas fa-rotate-right text-[10px]"></i> Reset
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- DIGITAL REPOSITORY GRID -->
    <div class="space-y-6">
        <div id="materialRegistry" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
            <?php if (empty($materials)): ?>
                <div class="col-span-full card text-center py-16">
                    <i class="fas fa-folder-open text-4xl text-slate-300 mb-3 block"></i>
                    <h4 class="text-base font-bold text-slate-700 mb-1">No Materials Found</h4>
                    <p class="text-xs text-slate-400 mb-4">No academic notes, assignments, or past papers have been uploaded yet.</p>
                    <a href="/manage/academics/material-add" class="inline-flex items-center gap-2 bg-brand-blue text-white text-xs font-semibold px-4 py-2 rounded-xl no-underline">
                        <i class="fas fa-plus"></i> Upload First Resource
                    </a>
                </div>
            <?php else: ?>
                <?php foreach ($materials as $m):
                    $typeIcon = match ($m->material_type) {
                        'Note' => 'fa-book-open',
                        'Assignment' => 'fa-pen-to-square',
                        'Revision' => 'fa-rotate-right',
                        'Past Question' => 'fa-clock-rotate-left',
                        'Project' => 'fa-layer-group',
                        default => 'fa-file-lines'
                    };
                    $pillClass = match ($m->material_type) {
                        'Note' => 'bg-blue-50 text-blue-700 border-blue-200',
                        'Assignment' => 'bg-amber-50 text-amber-700 border-amber-200',
                        'Revision' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        'Past Question' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                        'Project' => 'bg-purple-50 text-purple-700 border-purple-200',
                        default => 'bg-slate-50 text-slate-700 border-slate-200'
                    };
                    $classDisplay = htmlspecialchars($m->class_name . ($m->arm ? ' ' . $m->arm : ''));
                ?>
                    <div class="card relative flex flex-col justify-between mb-0 hover:border-brand-blue/30 transition-all">
                        <div class="flex justify-between items-start mb-3">
                            <div class="w-10 h-10 rounded-xl bg-slate-50 flex items-center justify-center text-brand-blue border border-slate-200">
                                <i class="fas <?php echo $typeIcon; ?> text-sm"></i>
                            </div>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border <?php echo $pillClass; ?>">
                                <?php echo htmlspecialchars($m->material_type); ?>
                            </span>
                        </div>
                        <div class="mb-4">
                            <h4 class="text-sm font-bold text-slate-800 mb-1 line-clamp-1" title="<?php echo htmlspecialchars($m->title); ?>">
                                <?php echo htmlspecialchars($m->title); ?>
                            </h4>
                            <p class="text-xs text-slate-400 m-0">
                                <span class="font-medium text-slate-600"><?php echo htmlspecialchars($m->subject_name); ?></span> &bull; <?php echo $classDisplay; ?>
                            </p>
                        </div>
                        <div class="flex items-center justify-between pt-3 border-t border-[#E6E8EC]">
                            <span class="text-[11px] text-slate-400 font-medium"><?php echo date('M d, Y', strtotime($m->created_at)); ?></span>
                            <div class="flex items-center gap-1.5">
                                <?php if ($m->file_path): ?>
                                    <a href="/uploads/materials/<?php echo htmlspecialchars($m->file_path); ?>" target="_blank" class="w-7 h-7 bg-slate-50 border border-slate-200 rounded-lg flex items-center justify-center text-slate-500 hover:text-brand-blue hover:bg-slate-100 transition-all text-xs" title="Download Resource">
                                        <i class="fas fa-download"></i>
                                    </a>
                                <?php endif; ?>
                                <form method="POST" onsubmit="return confirm('Delete this learning material?')">
                                    <input type="hidden" name="material_id" value="<?php echo $m->id; ?>">
                                    <button type="submit" name="delete_material" class="w-7 h-7 bg-slate-50 border border-slate-200 rounded-lg flex items-center justify-center text-slate-500 hover:text-rose-500 hover:bg-rose-50 transition-all text-xs" title="Delete Material">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Pagination Sentinel -->
        <div id="loadMoreSentinel" class="py-10 flex justify-center <?php echo (count($materials) < $limit) ? 'hidden' : ''; ?>">
            <div class="flex items-center gap-3">
                <div class="w-5 h-5 border-2 border-slate-300 border-t-brand-blue rounded-full animate-spin"></div>
                <span class="text-xs text-slate-400">Loading more resources...</span>
            </div>
        </div>
    </div>
</div>

<script>
    function applyFilters() {
        const type = document.getElementById('typeFilter').value;
        const cls = document.getElementById('classFilter').value;
        const search = document.getElementById('searchInput').value;
        window.location.href = `?type=${encodeURIComponent(type)}&class_id=${encodeURIComponent(cls)}&search=${encodeURIComponent(search)}`;
    }

    // Infinite Scroll Engine
    let offset = <?php echo $limit; ?>;
    let loading = false;
    let allLoaded = <?php echo (count($materials) < $limit) ? 'true' : 'false'; ?>;

    const observer = new IntersectionObserver((entries) => {
        if (entries[0].isIntersecting && !loading && !allLoaded) {
            loadMore();
        }
    }, {
        threshold: 0.1
    });

    const sentinel = document.getElementById('loadMoreSentinel');
    if (sentinel) {
        observer.observe(sentinel);
    }

    async function loadMore() {
        loading = true;
        const type = "<?php echo addslashes($typeFilter); ?>";
        const cls = "<?php echo addslashes($classFilter); ?>";
        const search = "<?php echo addslashes($searchFilter); ?>";

        try {
            const response = await fetch(`?ajax=1&offset=${offset}&type=${encodeURIComponent(type)}&class_id=${encodeURIComponent(cls)}&search=${encodeURIComponent(search)}`);
            const html = await response.text();

            if (html.trim() === '') {
                allLoaded = true;
                if (sentinel) sentinel.classList.add('hidden');
            } else {
                const container = document.getElementById('materialRegistry');
                container.insertAdjacentHTML('beforeend', html);

                offset += <?php echo $limit; ?>;

                const tempDiv = document.createElement('div');
                tempDiv.innerHTML = html;
                if (tempDiv.children.length < <?php echo $limit; ?>) {
                    allLoaded = true;
                    if (sentinel) sentinel.classList.add('hidden');
                }
            }
        } catch (error) {
            console.error('Failed to load materials:', error);
        } finally {
            loading = false;
        }
    }
</script>

<?php render_footer(); ?>
