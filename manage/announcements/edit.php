<?php
/**
 * Announcements — Edit broadcast
 * Canonical path: /manage/announcements/edit/{id}
 * Legacy (301):   /manage/announcements/edit?id=5
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Announcements.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Canonical path first, then legacy ?id=
adminRouteCanonicalize('edit.php', ['id']);
$announcementId = adminRouteIdentifier('edit.php', ['id']);

if ($announcementId === '' || !ctype_digit((string) $announcementId)) {
    redirect('/manage/announcements', 'Broadcast reference missing.', 'error');
}
$announcementId = (int) $announcementId;

// Columns vary between deployments — resolve them once.
$hasAudienceCol = $db->hasColumn('announcements', 'target_audience');
$audienceCol    = $hasAudienceCol ? 'target_audience' : 'category';
$hasPinCol      = $db->hasColumn('announcements', 'is_pinned');
$hasPriorityCol = $db->hasColumn('announcements', 'priority');
$hasTargetClass = $db->hasColumn('announcements', 'target_class_id');
$bodyCol        = announcements_body_column($db);

// ---- Handle update -------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_broadcast'])) {
    $title    = trim($_POST['title'] ?? '');
    $content  = trim($_POST['content'] ?? '');
    $category = $_POST['category'] ?? 'General';
    $priority = $_POST['priority'] ?? 'Standard';
    $isPinned = isset($_POST['is_pinned']) ? 1 : 0;
    $target   = !empty($_POST['target_class']) ? (int) $_POST['target_class'] : null;

    if ($title === '' || $content === '') {
        setFlashAndReload('Title and message are both required.', 'error', adminManageUrl('announcements/edit', (string) $announcementId));
    }

    $sets   = ["title = :title", "`$bodyCol` = :content"];
    $params = [':title' => $title, ':content' => $content];

    if ($db->hasColumn('announcements', $audienceCol)) {
        $sets[] = "`$audienceCol` = :audience";
        $params[':audience'] = $category;
    }
    if ($hasPriorityCol) {
        $sets[] = "priority = :priority";
        $params[':priority'] = $priority;
    }
    if ($hasPinCol) {
        $sets[] = "is_pinned = :pinned";
        $params[':pinned'] = $isPinned;
    }
    if ($hasTargetClass) {
        $sets[] = "target_class_id = :tcid";
        $params[':tcid'] = $target;
    }

    $db->query("UPDATE announcements SET " . implode(', ', $sets) . " WHERE id = :id");
    foreach ($params as $key => $value) {
        $db->bind($key, $value);
    }
    $db->bind(':id', $announcementId);

    if ($db->execute()) {
        logActivity('admin', $_SESSION['admin_id'] ?? 0, "Updated announcement #{$announcementId}: {$title}");
        setFlashAndReload('Broadcast updated successfully.', 'success', '/manage/announcements');
    }
    setFlashAndReload('Could not update the broadcast. Please try again.', 'error', adminManageUrl('announcements/edit', (string) $announcementId));
}

// ---- Load record ---------------------------------------------------------
$db->query("SELECT * FROM announcements WHERE id = :id LIMIT 1");
$db->bind(':id', $announcementId);
$announcement = $db->single();

if (!$announcement) {
    redirect('/manage/announcements', 'Announcement not found.', 'error');
}

$classes = getFilteredClasses();

$currentAudience = $announcement->{$audienceCol} ?? 'General';
$currentPriority = $announcement->priority ?? 'Standard';
$currentPinned   = !empty($announcement->is_pinned);
$currentTarget   = $announcement->target_class_id ?? '';
$currentBody     = $announcement->{$bodyCol} ?? '';

render_header('Edit Announcement');
?>

<div class="space-y-6 pb-20">
    <div class="flex items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h1 class="text-xl md:text-2xl font-bold tracking-tight" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Edit Announcement</h1>
                <p class="text-xs text-slate-500">Update broadcast details, audience criteria, and message content</p>
            </div>
        </div>
        <a href="/manage/announcements" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-[#E6E8EC] rounded-xl text-xs font-bold text-slate-700 hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-arrow-left text-slate-400"></i> Back to Notices
        </a>
    </div>

    <form action="" method="POST" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- LEFT: SETTINGS -->
        <div class="lg:col-span-1 space-y-6">
            <div class="bg-white p-5 rounded-xl border border-[#E6E8EC] shadow-sm space-y-5">
                <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider border-b border-slate-100 pb-3 flex items-center gap-2">
                    <i class="fas fa-sliders text-brand-blue"></i> Broadcast Settings
                </h3>

                <div class="space-y-1.5">
                    <label class="text-[10px] font-bold text-slate-600 uppercase tracking-wider">Audience</label>
                    <select name="category" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs font-semibold text-slate-800 outline-none focus:border-brand-blue focus:bg-white">
                        <?php foreach (['General' => 'General (All)', 'Staff' => 'Staff Only', 'Student' => 'Students Only', 'Parent' => 'Parents Only'] as $value => $label): ?>
                            <option value="<?php echo $value; ?>" <?php echo $currentAudience === $value ? 'selected' : ''; ?>><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="space-y-1.5">
                    <label class="text-[10px] font-bold text-slate-600 uppercase tracking-wider">Priority</label>
                    <select name="priority" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs font-semibold text-slate-800 outline-none focus:border-brand-blue focus:bg-white">
                        <?php foreach (['Standard', 'Urgent'] as $priority): ?>
                            <option value="<?php echo $priority; ?>" <?php echo $currentPriority === $priority ? 'selected' : ''; ?>><?php echo $priority; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="space-y-1.5">
                    <label class="text-[10px] font-bold text-slate-600 uppercase tracking-wider">Target Class (Optional)</label>
                    <select name="target_class" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs font-semibold text-slate-800 outline-none focus:border-brand-blue focus:bg-white">
                        <option value="">All Classes</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo $c->id; ?>" <?php echo (string) $currentTarget === (string) $c->id ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($c->class_name . ' ' . $c->arm); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="flex items-center justify-between p-3.5 bg-slate-50 rounded-xl border border-slate-200">
                    <div>
                        <p class="text-xs font-bold text-slate-800">Pin to Top</p>
                        <p class="text-[10px] text-slate-400">Keep notice at the top of portal feeds</p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="is_pinned" class="sr-only peer" <?php echo $currentPinned ? 'checked' : ''; ?>>
                        <div class="w-10 h-5 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-brand-blue"></div>
                    </label>
                </div>
            </div>
        </div>

        <!-- RIGHT: CONTENT -->
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white p-5 rounded-xl border border-[#E6E8EC] shadow-sm space-y-4">
                <div class="space-y-1.5">
                    <label class="text-[10px] font-bold text-slate-600 uppercase tracking-wider">Bulletin Title <span class="text-rose-500">*</span></label>
                    <input type="text" name="title" required value="<?php echo htmlspecialchars($announcement->title ?? ''); ?>"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-900 outline-none focus:border-brand-blue focus:bg-white">
                </div>

                <div class="space-y-1.5">
                    <label class="text-[10px] font-bold text-slate-600 uppercase tracking-wider">Bulletin Message Body <span class="text-rose-500">*</span></label>
                    <textarea name="content" required class="w-full bg-slate-50 border border-slate-200 rounded-xl p-4 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white h-72 resize-none leading-relaxed"><?php echo htmlspecialchars($currentBody); ?></textarea>
                </div>
            </div>

            <div class="flex justify-end gap-3">
                <a href="/manage/announcements" class="px-5 py-2.5 bg-white border border-[#E6E8EC] rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 transition-all">Cancel</a>
                <button type="submit" name="update_broadcast" class="bg-brand-blue hover:bg-brand-blue/90 text-white px-6 py-2.5 rounded-xl text-xs font-bold transition-all shadow flex items-center gap-2">
                    <i class="fas fa-floppy-disk text-[#FDC801]"></i> Save Changes
                </button>
            </div>
        </div>
    </form>
</div>

<?php render_footer(); ?>
