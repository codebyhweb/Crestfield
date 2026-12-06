<?php
/**
 * Student Portal — Announcement detail
 * Canonical path: /student/communication/announcements/{id}
 * Legacy (301):   /student/communication/announcements?id=5
 */
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if (!isset($_SESSION['student_id'])) { header("Location: /student/auth/login"); exit(); }

$db = new Database();
$sid = (int) $_SESSION['student_id'];
$classId = (int) ($_SESSION['class_id'] ?? 0);

// --id wins on this list page, so canonicalise list URLs to the detail path.
$announcementId = $_GET['id'] ?? '';
if ($announcementId === '') {
    $parts = array_values(array_filter(explode('/', trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/'))));
    $last = end($parts);
    if ($last !== false && $last !== 'announcements' && $last !== 'announcements.php' && ctype_digit((string) $last)) {
        $announcementId = $last;
    }
}

if ($announcementId === '' || !ctype_digit((string) $announcementId)) {
    setFlashAndReload('Select a bulletin to read.', 'error', 'announcements');
}
$announcementId = (int) $announcementId;

require_once __DIR__ . '/../../core/Announcements.php';
[$avWhere, $avParams] = announcements_student_where($db);
$db->query("SELECT a.*, adm.full_name as author_name
            FROM announcements a
            LEFT JOIN admins adm ON a.created_by = adm.id
            WHERE a.id = :id AND $avWhere
            LIMIT 1");
$db->bind(':id', $announcementId);
foreach ($avParams as $k => $v) { $db->bind($k, $v); }
$announcement = $db->single();

if (!$announcement) {
    setFlashAndReload('That bulletin is not available to you.', 'error', 'announcements');
}

render_student_header('Announcement');

student_page_header(
    (string) $announcement->title,
    date('M d, Y \a\t H:i', strtotime((string) ($announcement->publish_at ?? $announcement->created_at ?? 'now'))),
    '<a href="announcements" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline"><i class="fas fa-arrow-left text-xs"></i> All Announcements</a>'
);
?>

<div class="mb-6 flex items-center gap-2 flex-wrap">
    <span class="inline-flex px-2.5 py-1 rounded-md text-[11px] font-semibold bg-[#f7f8fa] border border-[#E6E8EC] text-[#5a6678]">
        <?php echo htmlspecialchars((string) ($announcement->category ?? 'General'), ENT_QUOTES, 'UTF-8'); ?>
    </span>
    <?php if (!empty($announcement->is_pinned)): ?>
        <span class="inline-flex px-2.5 py-1 rounded-md text-[11px] font-semibold border" style="color:var(--brand-blue); border-color:var(--brand-blue); background:#f0f5ff;">Pinned</span>
    <?php endif; ?>
    <?php if (($announcement->priority ?? '') === 'Urgent'): ?>
        <span class="inline-flex px-2.5 py-1 rounded-md text-[11px] font-semibold border" style="color:#b91c1c; border-color:#b91c1c33; background:#b91c1c14;">Urgent</span>
    <?php endif; ?>
</div>

<article class="card m-0">
    <div class="text-[14px] text-[#3a4250] leading-relaxed">
        <?php echo nl2br(htmlspecialchars((string) ($announcement->content ?? $announcement->message ?? ''), ENT_QUOTES, 'UTF-8')); ?>
    </div>
    <div class="pt-4 mt-6 border-t border-[#E6E8EC] flex items-center justify-between gap-4 flex-wrap">
        <span class="text-[11px] text-[#9aa3b0]">
            Published by <?php echo htmlspecialchars((string) ($announcement->author_name ?? 'School Administration'), ENT_QUOTES, 'UTF-8'); ?>
        </span>
        <a href="announcements" class="text-[12px] font-semibold text-brand-blue no-underline inline-flex items-center gap-1.5">
            Back to announcements <i class="fas fa-arrow-right text-[10px]"></i>
        </a>
    </div>
</article>

<?php render_student_footer(); ?>
