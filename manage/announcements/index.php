<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Fetch All Announcements
$db->query("SELECT a.*, adm.full_name as author_name,
            (SELECT COUNT(*) FROM announcement_engagement WHERE announcement_id = a.id) as read_count
            FROM announcements a 
            LEFT JOIN admins adm ON a.created_by = adm.id
            ORDER BY a.publish_at DESC");
$announcements = $db->resultSet();

// Computed stat counts
$totalCount   = count($announcements);
$urgentCount  = count(array_filter($announcements, fn($a) => $a->priority == 'Urgent'));
$pinnedCount  = count(array_filter($announcements, fn($a) => $a->is_pinned));
$generalCount = count(array_filter($announcements, fn($a) => $a->category == 'General'));

$limit = 20;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;
$paginatedAnnouncements = array_slice($announcements, $offset, $limit);

render_header("Announcements & Notices");
?>

<!-- Page Header -->
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Announcements &amp; Notices</h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">Manage announcements and communications.</p>
        </div>
    </div>
    <a href="/manage/announcements/create" class="btn-primary flex items-center gap-2">
        <i class="fas fa-plus-circle"></i> Post Announcement
    </a>
</div>

<!-- Stat Cards -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-bullhorn"></i></div>
        <div>
            <div class="stat-number" style="color:#006808;"><?php echo $totalCount; ?></div>
            <div class="stat-label">Total</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-red-50 text-red-600"><i class="fas fa-exclamation-circle"></i></div>
        <div>
            <div class="stat-number" style="color:#006808;"><?php echo $urgentCount; ?></div>
            <div class="stat-label">Urgent</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-yellow-50 text-yellow-600"><i class="fas fa-thumbtack"></i></div>
        <div>
            <div class="stat-number" style="color:#006808;"><?php echo $pinnedCount; ?></div>
            <div class="stat-label">Pinned</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-green-50 text-green-700"><i class="fas fa-layer-group"></i></div>
        <div>
            <div class="stat-number" style="color:#006808;"><?php echo $generalCount; ?></div>
            <div class="stat-label">General</div>
        </div>
    </div>
</div>

<!-- Announcements Table Card -->
<div class="card">
    <div class="overflow-x-auto">
        <table class="w-full text-left">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Category</th>
                    <th>Audience</th>
                    <th>Priority</th>
                    <th>Published</th>
                    <th class="text-center">Views</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($announcements)): ?>
                    <tr>
                        <td colspan="7" class="px-6 py-20 text-center text-slate-400 text-sm">
                            No announcements found.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($paginatedAnnouncements as $an):
                    $isUrgent = ($an->priority == 'Urgent');
                    $isPinned = ($an->is_pinned);
                ?>
                <tr>
                    <td>
                        <p class="text-sm font-semibold text-slate-900 mb-0.5">
                            <?php if ($isPinned): ?>
                                <i class="fas fa-thumbtack text-yellow-500 mr-1 text-xs"></i>
                            <?php endif; ?>
                            <?php echo htmlspecialchars($an->title); ?>
                        </p>
                        <p class="text-xs text-slate-400"><?php echo htmlspecialchars($an->author_name ?? '—'); ?></p>
                    </td>
                    <td>
                        <span class="pill pill-info"><?php echo htmlspecialchars($an->category); ?></span>
                    </td>
                    <td class="text-sm text-slate-600">
                        <?php echo htmlspecialchars($an->audience ?? 'All'); ?>
                    </td>
                    <td>
                        <?php if ($isUrgent): ?>
                            <span class="pill pill-danger">Urgent</span>
                        <?php else: ?>
                            <span class="pill pill-info"><?php echo htmlspecialchars($an->priority); ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="text-xs text-slate-500">
                        <?php echo date('M d, Y', strtotime($an->publish_at)); ?><br>
                        <span class="text-slate-400"><?php echo date('H:i', strtotime($an->publish_at)); ?></span>
                    </td>
                    <td class="text-center text-sm font-medium text-slate-700">
                        <?php echo $an->read_count; ?>
                    </td>
                    <td class="text-right">
                        <div class="flex justify-end gap-1.5">
                            <a href="<?php echo adminManageUrl('announcements/edit', (string) $an->id); ?>"
                               class="w-8 h-8 bg-slate-50 border border-slate-200 rounded-lg flex items-center justify-center text-slate-500 hover:text-blue-600 hover:border-blue-200 transition-all"
                               title="Edit">
                                <i class="fas fa-pen text-xs"></i>
                            </a>
                            <button onclick="confirmDeleteAnnouncement(<?php echo (int) $an->id; ?>)"
                                    class="w-8 h-8 bg-red-50 border border-red-100 rounded-lg flex items-center justify-center text-red-400 hover:text-red-600 hover:border-red-300 transition-all"
                                    title="Delete">
                                <i class="fas fa-trash-alt text-xs"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php render_table_footer($totalCount, $page, $limit); ?>
</div>

<?php render_footer(); ?>

<script>
    function confirmDeleteAnnouncement(id) {
        if (confirm('Are you sure you want to delete this broadcast? This cannot be undone.')) {
            window.location.href = '/manage/announcements/delete/' + encodeURIComponent(id);
        }
    }
</script>
