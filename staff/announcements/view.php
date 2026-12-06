<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$staff_id = $_SESSION['staff_id'];
$db = new Database();

$announcementId = resolveUuidId($db, 'announcements', (string) ($_GET['id'] ?? ''));
if ($announcementId <= 0) { 
    redirect('/staff/announcements'); 
}

// 1. Fetch Announcement
$db->query("SELECT a.*, adm.full_name as author_name 
            FROM announcements a 
            LEFT JOIN admins adm ON a.created_by = adm.id 
            WHERE a.id = :id LIMIT 1");
$db->bind(':id', $announcementId);
$an = $db->single();

if (!$an) { 
    redirect('/staff/announcements', 'Notice not found.', 'error'); 
}

// 2. Mark as READ (Institutional Tracking)
try {
    $db->query("INSERT INTO announcement_engagement (announcement_id, user_id, user_type) 
                VALUES (:aid, :uid, 'Staff') 
                ON DUPLICATE KEY UPDATE viewed_at = NOW()");
    $db->bind(':aid', $announcementId);
    $db->bind(':uid', $staff_id);
    $db->execute();
} catch (Exception $e) {}

$dateStr = !empty($an->publish_at) ? $an->publish_at : $an->created_at;
$author = $an->author_name ?? 'School Administration';

render_header("Announcement");
?>

<div class="space-y-6 pb-20 max-w-4xl mx-auto">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Official Dispatch</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Category: <strong class="text-brand-blue"><?php echo htmlspecialchars($an->category ?: 'General'); ?></strong> &middot; Published on <?php echo date('M d, Y &middot; H:i', strtotime($dateStr)); ?></p>
            </div>
        </div>
        <a href="/staff/announcements" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-arrow-left text-xs"></i> All Directives
        </a>
    </div>

    <!-- MEMO CARD -->
    <div class="card p-8">
        <div class="flex items-center justify-between pb-4 mb-6 border-b border-slate-100">
            <div>
                <span class="pill pill-info"><?php echo htmlspecialchars($an->category ?: 'Notice'); ?></span>
                <?php if (!empty($an->is_pinned)): ?>
                    <span class="pill pill-warning ml-2"><i class="fas fa-thumbtack mr-1"></i> Pinned</span>
                <?php endif; ?>
            </div>
            <span class="text-xs text-slate-400 font-medium">
                Issued by <strong class="text-slate-700"><?php echo htmlspecialchars($author); ?></strong>
            </span>
        </div>

        <h1 class="text-2xl font-bold text-slate-900 leading-snug mb-6 m-0" style="font-family:'Marcellus',serif;">
            <?php echo htmlspecialchars($an->title); ?>
        </h1>

        <div class="text-sm text-slate-700 leading-relaxed whitespace-pre-wrap mb-8">
            <?php echo nl2br(htmlspecialchars($an->content)); ?>
        </div>

        <?php if (!empty($an->attachment)): ?>
            <div class="p-4 rounded-xl bg-blue-50 border border-blue-200 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <i class="fas fa-paperclip text-brand-blue text-lg"></i>
                    <div>
                        <div class="text-xs font-bold text-slate-800">Official Directive Attachment</div>
                        <div class="text-[11px] text-slate-500 font-mono"><?php echo htmlspecialchars(basename($an->attachment)); ?></div>
                    </div>
                </div>
                <a href="/uploads/announcements/<?php echo htmlspecialchars($an->attachment); ?>" target="_blank" class="px-3.5 py-1.5 rounded-lg bg-brand-blue text-white text-xs font-semibold hover:bg-brand-blue/90 transition-all flex items-center gap-1.5 shadow-sm">
                    <i class="fas fa-download text-[11.5px]"></i> Download Document
                </a>
            </div>
        <?php endif; ?>
    </div>

</div>

<?php render_footer(); ?>
