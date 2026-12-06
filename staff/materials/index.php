<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$db = new Database();
$staff_id = $_SESSION['staff_id'];

// Fetch All Materials Uploaded by this Staff
$db->query("SELECT am.*, s.subject_name, c.class_name, c.arm,
                   (SELECT COUNT(*) FROM material_submissions ms WHERE ms.material_id = am.id) as submission_count
            FROM academic_materials am 
            JOIN subjects s ON am.subject_id = s.id 
            JOIN classes c ON am.class_id = c.id 
            WHERE am.uploaded_by = :sid 
            ORDER BY am.created_at DESC");
$db->bind(':sid', $staff_id);
$materials = $db->resultSet() ?: [];

$totalMaterials = count($materials);
$notesCount = count(array_filter($materials, fn($m) => ($m->material_type ?? '') === 'Note'));
$assignmentsCount = count(array_filter($materials, fn($m) => ($m->material_type ?? '') === 'Assignment'));

render_header("Materials");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Instructional Library</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Publish lesson notes, study materials, and assignments for your students.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="create-note" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-file-alt text-amber-500"></i> Create Lesson Note
            </a>
            <a href="create-assignment" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-4 py-2 rounded-xl shadow transition-all">
                <i class="fas fa-tasks text-amber-400"></i> New Assignment
            </a>
        </div>
    </div>

    <!-- STAT METRIC CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-folder-open"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($totalMaterials); ?></div>
                <div class="stat-label">Total Resources</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-book"></i></div>
            <div>
                <div class="stat-number" style="color:#006808;"><?php echo number_format($notesCount); ?></div>
                <div class="stat-label">Lesson Notes</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-clipboard-list"></i></div>
            <div>
                <div class="stat-number" style="color:#b45309;"><?php echo number_format($assignmentsCount); ?></div>
                <div class="stat-label">Assignments</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-calendar-check"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.3rem;">Active</div>
                <div class="stat-label">Term Syllabus</div>
            </div>
        </div>
    </div>

    <!-- MATERIALS TABLE -->
    <div class="card p-0 overflow-hidden mb-0">
        <div class="p-4 border-b border-[#E6E8EC] flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">
                Resource Portfolio
            </h3>
            <span class="pill pill-info"><?php echo $totalMaterials; ?> Items</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead>
                    <tr>
                        <th>Resource Topic</th>
                        <th>Class & Subject</th>
                        <th>Type & Schedule</th>
                        <th>Submissions</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($materials)): ?>
                        <tr>
                            <td colspan="5" class="text-center py-12 text-slate-400">
                                <i class="fas fa-folder-open text-2xl text-slate-300 mb-2 block"></i>
                                Your teaching library is currently empty. Create your first lesson note or assignment.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach($materials as $m): ?>
                        <?php 
                            $isAssignment = ($m->material_type === 'Assignment');
                            $typePill = $isAssignment ? 'pill-warning' : 'pill-info';
                            $classDisplay = $m->class_name . (!empty($m->arm) ? ' ' . $m->arm : '');
                        ?>
                        <tr>
                            <td>
                                <div class="font-semibold text-xs text-slate-900"><?php echo htmlspecialchars($m->title); ?></div>
                                <div class="text-[11px] text-slate-400">
                                    Added on <?php echo date('M d, Y', strtotime($m->created_at)); ?>
                                    <?php if (!empty($m->due_date)): ?>
                                        &middot; <span class="text-rose-600 font-medium">Due <?php echo date('M d, H:i', strtotime($m->due_date)); ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="font-medium text-xs text-slate-800"><?php echo htmlspecialchars($m->subject_name); ?></div>
                                <div class="text-[11px] text-slate-500 font-medium"><?php echo htmlspecialchars($classDisplay); ?></div>
                            </td>
                            <td>
                                <div class="flex items-center gap-1.5">
                                    <span class="pill <?php echo $typePill; ?>"><?php echo htmlspecialchars($m->material_type ?? 'Note'); ?></span>
                                    <span class="text-xs font-semibold px-2 py-0.5 rounded bg-slate-100 text-slate-600">Wk <?php echo (int)($m->week_no ?? 1); ?></span>
                                </div>
                            </td>
                            <td>
                                <?php if ($isAssignment): ?>
                                    <a href="/staff/materials/submissions/<?php echo rawurlencode(rowUuid($db, 'academic_materials', (int) $m->id)); ?>" class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-blue hover:underline">
                                        <i class="fas fa-users text-[11.5px]"></i>
                                        <span><?php echo (int)$m->submission_count; ?> Submissions</span>
                                    </a>
                                <?php else: ?>
                                    <span class="text-xs text-slate-400">Self-Study Note</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    <?php if ($isAssignment): ?>
                                        <a href="/staff/materials/submissions/<?php echo rawurlencode(rowUuid($db, 'academic_materials', (int) $m->id)); ?>" class="w-8 h-8 rounded-lg bg-slate-50 border border-slate-200 text-slate-600 hover:opacity-90 hover:bg-slate-100 inline-flex items-center justify-center transition-all" title="View Submissions">
                                            <i class="fas fa-inbox text-xs"></i>
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!empty($m->file_path)): ?>
                                        <a href="/uploads/materials/<?php echo htmlspecialchars($m->file_path); ?>" target="_blank" class="w-8 h-8 rounded-lg bg-slate-50 border border-slate-200 text-slate-600 hover:text-brand-blue hover:bg-slate-100 inline-flex items-center justify-center transition-all" title="Download Resource">
                                            <i class="fas fa-download text-xs"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php render_footer(); ?>
