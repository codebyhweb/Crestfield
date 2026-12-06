<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['student_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$sid = $_SESSION['student_id'];
$classId = $_SESSION['class_id'];

require_once __DIR__ . '/../../core/Announcements.php';
[$aWhere, $aParams] = announcements_student_where($db);
$aOrder = announcements_order_sql($db);

// 1. Fetch Pinned / Primary Bulletins
$db->query("SELECT a.*, adm.full_name as author_name
            FROM announcements a
            LEFT JOIN admins adm ON a.created_by = adm.id
            WHERE $aWhere AND a.is_pinned = 1
            ORDER BY $aOrder");
foreach ($aParams as $k => $v) { $db->bind($k, $v); }
$pinned = $db->resultSet();

// 2. Fetch General Feed
$db->query("SELECT a.*, adm.full_name as author_name
            FROM announcements a
            LEFT JOIN admins adm ON a.created_by = adm.id
            WHERE $aWhere AND (a.is_pinned = 0 OR a.is_pinned IS NULL)
            ORDER BY $aOrder LIMIT 20");
foreach ($aParams as $k => $v) { $db->bind($k, $v); }
$feed = $db->resultSet();

render_student_header("Announcements");

student_page_header(
    'Announcements',
    'Official notices, memos and scheduling alerts from the school.'
);
?>

<?php if (!empty($pinned)): ?>
<div class="mb-6">
    <div class="flex items-center gap-2 mb-3">
        <i class="fas fa-thumbtack text-brand-blue text-xs"></i>
        <h3 class="m-0 text-sm font-bold text-slate-900" style="font-family:'Marcellus',serif;">Pinned Notices</h3>
    </div>
    <div class="space-y-3">
        <?php foreach ($pinned as $pa): ?>
        <div class="card m-0" style="border-left:4px solid var(--brand-blue);">
            <div class="flex items-start justify-between gap-4 mb-2 flex-wrap">
                <div class="flex items-center gap-2">
                    <span class="inline-flex px-2 py-0.5 rounded-md text-[10px] font-bold text-white" style="background:var(--brand-blue);">PINNED</span>
                    <?php if (($pa->priority ?? '') === 'Urgent'): ?>
                        <span class="inline-flex px-2 py-0.5 rounded-md text-[10px] font-bold border" style="color:#b91c1c; border-color:#b91c1c33; background:#b91c1c14;">URGENT</span>
                    <?php endif; ?>
                </div>
                <span class="text-[11px] text-[#9aa3b0]"><?php echo date('M d, Y', strtotime((string) $pa->publish_at)); ?></span>
            </div>
            <h4 class="m-0 mb-2 text-[15px] leading-snug"><?php echo htmlspecialchars((string) $pa->title, ENT_QUOTES, 'UTF-8'); ?></h4>
            <div class="bg-[#f7f8fa] border border-[#E6E8EC] rounded-xl p-4 mb-3">
                <p class="text-[12.5px] text-[#5a6678] leading-relaxed m-0">
                    <?php echo nl2br(htmlspecialchars((string) $pa->content, ENT_QUOTES, 'UTF-8')); ?>
                </p>
            </div>
            <div class="flex items-center justify-between gap-3 flex-wrap">
                <span class="text-[11px] text-[#9aa3b0]">
                    <?php echo htmlspecialchars((string) ($pa->author_name ?? 'School Administration'), ENT_QUOTES, 'UTF-8'); ?>
                </span>
                <a href="announcement_view/<?php echo (int) $pa->id; ?>" class="text-[12px] font-semibold text-brand-blue no-underline inline-flex items-center gap-1.5">
                    Open <i class="fas fa-arrow-right text-[10px]"></i>
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="card p-0 overflow-hidden m-0">
    <div class="px-5 py-4 border-b border-[#E6E8EC] bg-slate-50 flex items-center justify-between">
        <div class="flex items-center gap-2">
            <i class="fas fa-bullhorn text-brand-blue text-xs"></i>
            <h3 class="m-0 text-sm font-bold text-slate-900" style="font-family:'Marcellus',serif;">All Announcements</h3>
        </div>
        <span class="text-[11px] text-slate-400"><?php echo count($feed); ?> notice<?php echo count($feed) === 1 ? '' : 's'; ?></span>
    </div>

    <?php if (empty($feed) && empty($pinned)): ?>
        <div class="p-6">
            <?php echo student_empty_state('fa-bullhorn', 'No announcements have been published yet.'); ?>
        </div>
    <?php elseif (empty($feed)): ?>
        <div class="p-6">
            <?php echo student_empty_state('fa-bullhorn', 'There are no other announcements at the moment.'); ?>
        </div>
    <?php else: ?>
        <div class="divide-y divide-slate-100">
            <?php foreach ($feed as $fa): ?>
            <a href="announcement_view/<?php echo (int) $fa->id; ?>" class="block p-5 hover:bg-slate-50 transition-colors no-underline">
                <div class="flex items-start gap-3">
                    <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-700 flex items-center justify-center shrink-0">
                        <i class="fas fa-bullhorn text-xs"></i>
                    </div>
                    <div class="min-w-0 flex-grow">
                        <div class="flex items-center justify-between gap-3 mb-1 flex-wrap">
                            <span class="text-[11px] text-[#9aa3b0]"><?php echo date('M d, Y', strtotime((string) $fa->publish_at)); ?></span>
                            <span class="inline-flex px-2 py-0.5 rounded-md text-[10px] font-semibold bg-[#f7f8fa] border border-[#E6E8EC] text-[#5a6678]">
                                <?php echo htmlspecialchars((string) ($fa->category ?? 'General'), ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </div>
                        <p class="text-[13.5px] font-semibold text-[#3a4250] m-0 mb-1"><?php echo htmlspecialchars((string) $fa->title, ENT_QUOTES, 'UTF-8'); ?></p>
                        <p class="text-[12.5px] text-[#5a6678] m-0 leading-relaxed line-clamp-2"><?php echo htmlspecialchars(strip_tags((string) $fa->content), ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                    <i class="fas fa-chevron-right text-[#cbd2dc] text-xs mt-2 shrink-0"></i>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php render_student_footer(); ?>
