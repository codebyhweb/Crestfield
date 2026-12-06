<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$db = new Database();
$staff_id = $_SESSION['staff_id'];

// Fetch Announcements targeted at Staff + General.
// The audience column varies by deployment (target_role / target_audience /
// audience) and may be absent entirely, so build the filter defensively.
require_once __DIR__ . '/../../core/Announcements.php';
$audienceSql = announcements_audience_sql($db, ['Staff', 'General', 'All', 'Everyone']);
$whereParts  = ["a.category IN ('Staff', 'General')"];
if ($audienceSql !== null) {
    $whereParts[] = $audienceSql;
}
if ($db->hasColumn('announcements', 'expiry_at')) {
    $whereParts[] = '(a.expiry_at IS NULL OR a.expiry_at >= NOW())';
}
$whereSql = implode(' OR ', $whereParts);

$db->query("SELECT a.*, adm.full_name as author_name, 
                   (SELECT viewed_at FROM announcement_engagement WHERE announcement_id = a.id AND user_id = :sid AND user_type = 'Staff' LIMIT 1) as seen_at
            FROM announcements a 
            LEFT JOIN admins adm ON a.created_by = adm.id
            WHERE {$whereSql}
            ORDER BY a.is_pinned DESC, " . announcements_order_sql($db));
$db->bind(':sid', $staff_id);
$announcements = $db->resultSet() ?: [];

$totalCount = count($announcements);
$unseenCount = count(array_filter($announcements, fn($a) => empty($a->seen_at)));

render_header("Announcements");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Announcements & Memos</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Official announcements, circulars, and executive staff communications.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <span class="pill pill-info"><?php echo $totalCount; ?> Communiqués</span>
            <?php if ($unseenCount > 0): ?>
                <span class="pill pill-warning"><?php echo $unseenCount; ?> Unread</span>
            <?php endif; ?>
        </div>
    </div>

    <?php if (empty($announcements)): ?>
        <div class="card p-12 text-center">
            <div class="w-16 h-16 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center text-2xl mx-auto mb-4">
                <i class="fas fa-bullhorn"></i>
            </div>
            <h3 class="text-base font-bold text-slate-800 mb-1" style="font-family:'Marcellus',serif;">No Official Notices Posted</h3>
            <p class="text-xs text-slate-400 max-w-md mx-auto">
                There are no current announcements or memos issued for academic staff. All upcoming school updates will appear here.
            </p>
        </div>
    <?php else: ?>
        <div class="space-y-4">
            <?php foreach($announcements as $a): ?>
            <?php 
                $isPinned = !empty($a->is_pinned);
                $isSeen = !empty($a->seen_at);
                $dateStr = !empty($a->publish_at) ? $a->publish_at : $a->created_at;
                $author = $a->author_name ?? 'School Administration';
            ?>
            <div class="card p-5 hover:border-brand-blue/30 hover:shadow-md transition-all <?php echo $isPinned ? 'border-amber-300 bg-amber-50/20' : ''; ?>">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3">
                    <div class="flex items-center gap-2 flex-wrap">
                        <?php if ($isPinned): ?>
                            <span class="px-2.5 py-0.5 rounded-md bg-amber-100 text-amber-800 text-[11px] font-bold flex items-center gap-1">
                                <i class="fas fa-thumbtack text-[11px]"></i> Pinned Directive
                            </span>
                        <?php endif; ?>
                        <span class="pill pill-info"><?php echo htmlspecialchars($a->category ?: 'General'); ?></span>
                        <?php if (!$isSeen): ?>
                            <span class="pill pill-success text-[11.5px]">New</span>
                        <?php endif; ?>
                    </div>
                    <span class="text-xs text-slate-400 font-medium">
                        <?php echo date('M d, Y &middot; H:i', strtotime($dateStr)); ?>
                    </span>
                </div>

                <h3 class="text-base font-bold text-slate-900 m-0 mb-2 leading-tight" style="font-family:'Marcellus',serif;">
                    <a href="/staff/announcements/view/<?php echo rawurlencode((string) $a->id); ?>" class="hover:text-brand-blue hover:underline transition-all">
                        <?php echo htmlspecialchars($a->title); ?>
                    </a>
                </h3>

                <p class="text-xs text-slate-600 line-clamp-2 leading-relaxed m-0 mb-4">
                    <?php echo htmlspecialchars(strip_tags($a->content)); ?>
                </p>

                <div class="flex items-center justify-between pt-3 border-t border-slate-100 text-xs">
                    <div class="text-slate-400">
                        Issued by: <strong class="text-slate-700"><?php echo htmlspecialchars($author); ?></strong>
                    </div>
                    <a href="/staff/announcements/view/<?php echo rawurlencode((string) $a->id); ?>" class="font-semibold text-brand-blue hover:underline flex items-center gap-1">
                        <span>Read Full Memo</span>
                        <i class="fas fa-arrow-right text-[11.5px]"></i>
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

</div>

<?php render_footer(); ?>
