<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/Announcements.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['parent_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$pid = $_SESSION['parent_id'];

// 1. Fetch Latest Institutional Announcements
// Built from the columns this deployment actually has (audience/target_audience,
// expiry_date, added_by/created_by, attachment_path/attachment ...).
[$noticeWhere, $noticeParams] = announcements_parent_where($db);
$bodyCol = announcements_body_column($db);

$authorSelect = '';
if ($db->hasColumn('announcements', 'added_by')) {
    // `staff` has no full_name column — derive it from first/last name.
    $authorSelect = ", TRIM(CONCAT_WS(' ', st.first_name, st.last_name)) as author";
} elseif ($db->hasColumn('announcements', 'created_by')) {
    $authorSelect = ", adm.full_name as author";
}

$join = '';
if ($db->hasColumn('announcements', 'added_by')) {
    $join = "LEFT JOIN staff st ON a.added_by = st.id";
} elseif ($db->hasColumn('announcements', 'created_by')) {
    $join = "LEFT JOIN admins adm ON a.created_by = adm.id";
}

$db->query("SELECT a.*$authorSelect
            FROM announcements a
            $join
            WHERE $noticeWhere
            ORDER BY " . announcements_order_sql($db));
foreach ($noticeParams as $k => $v) { $db->bind($k, $v); }
$announcements = $db->resultSet();

render_parent_header("Bulletins");
?>


    <?php parent_page_header('School Notices', 'Announcements and memos from the school.'); ?>

    <!-- Current session clock. #live-clock must close on its own line. -->
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 mb-4 bg-[#f7f8fa] border border-[#E6E8EC] rounded-xl">
        <div id="live-clock" class="text-[15px] font-semibold text-[#3a4250] tabular-nums">00:00:00</div>
        <div class="w-px h-6 bg-[#E6E8EC]"></div>
        <p class="text-[12px] text-[#9aa3b0] m-0">Current time</p>
    </div>

    <!-- ANNOUNCEMENT FEED -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">

        <!-- Column 1: notices -->
        <div class="lg:col-span-2 space-y-6">
            <?php foreach ($announcements as $a): ?>
                <?php
                    $noticeBody       = $a->{$bodyCol} ?? ($a->content ?? ($a->message ?? ''));
                    $noticeAttachment = $a->attachment_path ?? ($a->attachment ?? null);
                    $noticeAuthor     = $a->author ?? 'School Administration';
                    $noticeDate       = $a->publish_at ?? ($a->created_at ?? null);
                ?>
                <article class="card m-0 overflow-hidden">
                    <div class="flex items-start justify-between gap-4 mb-5">
                        <span class="px-3.5 py-1.5 bg-primary/10 text-primary border border-primary/20 rounded-lg text-[11px] font-semibold tracking-wide">
                            <?php echo htmlspecialchars($a->category ?? 'Announcement'); ?>
                        </span>
                        <span class="text-[11px] font-medium text-[#9aa3b0] whitespace-nowrap">
                            <?php echo $noticeDate ? date('M d, Y', strtotime($noticeDate)) : ''; ?>
                        </span>
                    </div>

                    <h3 class="text-xl font-bold text-[#3a4250] m-0 mb-4 leading-snug">
                        <?php echo htmlspecialchars($a->title ?? ''); ?>
                    </h3>

                    <div class="text-[13px] text-[#5a6678] leading-relaxed border-l-2 border-primary/20 pl-4 mb-6">
                        <?php echo nl2br(htmlspecialchars($noticeBody)); ?>
                    </div>

                    <div class="flex items-center justify-between gap-4 pt-5 border-t border-[#E6E8EC] flex-wrap">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-9 h-9 bg-[#f7f8fa] rounded-lg flex items-center justify-center text-[#5a6678] shrink-0">
                                <i class="fas fa-user text-xs"></i>
                            </div>
                            <div class="min-w-0">
                                <p class="text-[12px] font-semibold text-[#3a4250] m-0 truncate"><?php echo htmlspecialchars($noticeAuthor); ?></p>
                                <p class="text-[10.5px] font-medium text-[#9aa3b0] m-0">Administrative Lead</p>
                            </div>
                        </div>
                        <?php if (!empty($noticeAttachment)): ?>
                            <a href="<?php echo htmlspecialchars($noticeAttachment); ?>"
                               class="px-4 py-2 bg-[#f7f8fa] hover:bg-[#eef2f7] rounded-lg text-[11px] font-semibold text-[#5a6678] hover:text-[#3a4250] no-underline transition-all">
                                View Attachment
                            </a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>

            <?php if (empty($announcements)): ?>
                <div class="card m-0 text-center py-10">
                    <i class="fas fa-bell-slash text-3xl text-[#c7cdd6] mb-4 block"></i>
                    <p class="text-[13px] font-semibold text-[#5a6678] m-0">No announcements yet</p>
                    <p class="text-[12px] text-[#9aa3b0] m-0 mt-1">
                        Official notices from the school will appear here.
                    </p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Column 2: sidebar -->
        <aside class="space-y-6">
            <div class="card m-0">
                <h3 class="m-0 mb-3 pb-2 border-b border-brand-border text-[13px] font-semibold text-brand-blue">Upcoming Events</h3>
                <div class="space-y-2">
                    <div class="bg-[#f7f8fa] p-3 rounded-xl border-l-4 border-[#dfe5ee]">
                        <p class="text-[13px] font-semibold text-[#3a4250] m-0">Parent Teacher Conference</p>
                        <p class="text-[12px] text-[#9aa3b0] m-0 mt-0.5">June 24, 2026 &middot; Main Hall</p>
                    </div>
                    <div class="bg-[#f7f8fa] p-3 rounded-xl border-l-4 border-[#eef0f3]">
                        <p class="text-[13px] font-semibold text-[#3a4250] m-0">End of Term Ceremony</p>
                        <p class="text-[12px] text-[#9aa3b0] m-0 mt-0.5">July 15, 2026 &middot; Arena</p>
                    </div>
                </div>
            </div>

            <div class="card m-0 text-center">
                <p class="m-0 mb-1 text-[13px] font-semibold text-[#3a4250]">Need help?</p>
                <p class="text-[12px] text-[#9aa3b0] m-0 mb-3">Send a message to the school office.</p>
                <a href="/parent/communication/messages" class="btn-view justify-center w-full">
                    <i class="fas fa-paper-plane text-[10px]"></i> Message the School
                </a>
            </div>
        </aside>

    </div>
    <!-- /grid -->


<!-- /container -->

<?php render_parent_footer(); ?>
