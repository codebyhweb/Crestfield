<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Handle Delete Notice
if (isset($_GET['delete_id']) && is_numeric($_GET['delete_id'])) {
    $delId = (int)$_GET['delete_id'];
    $db->query("DELETE FROM announcements WHERE id = :id");
    $db->bind(':id', $delId);
    $db->execute();
    $_SESSION['flash_msg'] = "Notice removed successfully.";
    $_SESSION['flash_type'] = "success";
    redirect('/manage/communication');
}

// Handle New Announcement
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['post_announcement'])) {
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $category = $_POST['category'] ?? 'General';
    // announcements.target_role is a string audience: General|Staff|Student|Parent
    $targetRole = trim($_POST['target_class'] ?? $_POST['target_role'] ?? 'General');
    if ($targetRole === '' || ctype_digit($targetRole)) { $targetRole = 'General'; }
    $allowedRoles = ['General', 'Staff', 'Student', 'Parent'];
    if (!in_array($targetRole, $allowedRoles, true)) { $targetRole = 'General'; }
    $priority = $_POST['priority'] ?? 'Standard';
    $isPinned = isset($_POST['is_pinned']) ? 1 : 0;
    $publishAt = !empty($_POST['publish_at']) ? $_POST['publish_at'] : date('Y-m-d H:i:s');
    
    $filename = null;
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] == 0) {
        $ext = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));
        $filename = "NOTICE_" . time() . "_" . uniqid() . "." . $ext;
        $uploadDir = __DIR__ . "/../../uploads/announcements/";
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        move_uploaded_file($_FILES['attachment']['tmp_name'], $uploadDir . $filename);
    }
    
    // NB: `announcements` has NO target_role column — audience is expressed via
    // `category`. Including target_role made every publish a "Unknown column"
    // fatal, so the announcement was never saved.
    $db->query("INSERT INTO announcements (uuid, title, content, category, priority, is_pinned, attachment, publish_at, created_by) 
                VALUES (:uuid, :title, :content, :cat, :pri, :pin, :file, :pub, :cb)");
    $db->bind(':uuid', app_uuid());
    $db->bind(':title', $title);
    $db->bind(':content', $content);
    $db->bind(':cat', $category);
    $db->bind(':pri', $priority);
    $db->bind(':pin', $isPinned);
    $db->bind(':file', $filename);
    $db->bind(':pub', $publishAt);
    $db->bind(':cb', $_SESSION['admin_id'] ?? 1);
    
    if($db->execute()) {
        $_SESSION['flash_msg'] = "Announcement '$title' has been sent!";
        $_SESSION['flash_type'] = "success";
        redirect('/manage/communication');
    }
}

// Fetch Announcements with Seen Counts
$db->query("SELECT a.*, NULL AS class_name, NULL AS arm,
            (SELECT COUNT(*) FROM announcement_engagement ae WHERE ae.announcement_id = a.id) as read_count 
            FROM announcements a 
            ORDER BY a.publish_at DESC");
$announcements = $db->resultSet() ?: [];

$classes = getFilteredClasses();

$urgentCount = count(array_filter($announcements, fn($a) => $a->priority === 'Urgent'));
$pinnedCount = count(array_filter($announcements, fn($a) => (int)$a->is_pinned === 1));

render_header("Communication Center");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Communication
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Broadcast circulars, school bulletins, emergency alerts, and class notices.
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/manage/announcements" class="inline-flex items-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-bullhorn text-xs text-amber-500"></i> Notice Board
            </a>
            <button onclick="document.getElementById('composeModal').classList.remove('hidden')" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-4 h-[40px] rounded-xl shadow transition-all cursor-pointer">
                <i class="fas fa-plus text-xs text-[#FDC801]"></i> New Announcement
            </button>
        </div>
    </div>

    <!-- STAT METRIC CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-broadcast-tower"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.4rem;"><?php echo count($announcements); ?></div>
                <div class="stat-label">Total Sent</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-rose-50 text-rose-600"><i class="fas fa-exclamation-triangle"></i></div>
            <div>
                <div class="stat-number" style="color:#dc2626; font-size:1.4rem;"><?php echo $urgentCount; ?></div>
                <div class="stat-label">Urgent Bulletins</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-thumbtack"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.4rem;"><?php echo $pinnedCount; ?></div>
                <div class="stat-label">Pinned Notices</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-eye"></i></div>
            <div>
                <div class="stat-number" style="color:#006808; font-size:1.4rem;">Live</div>
                <div class="stat-label">Multi-Portal Reach</div>
            </div>
        </div>
    </div>

    <!-- BROADCAST FEED -->
    <div class="space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-sm font-bold uppercase tracking-wider text-slate-500 m-0" style="font-family:'Marcellus',serif;">
                Sent Announcements
            </h3>
            <span class="text-xs text-slate-400 font-medium"><?php echo count($announcements); ?> Messages Established</span>
        </div>

        <?php if (empty($announcements)): ?>
            <div class="card p-12 text-center">
                <i class="fas fa-comments text-4xl text-slate-200 mb-3 block"></i>
                <h4 class="text-sm font-bold text-slate-700 m-0 mb-1" style="font-family:'Marcellus',serif;">No Announcements Yet</h4>
                <p class="text-xs text-slate-400 max-w-sm mx-auto mb-4">Click "New Announcement" above to send your first announcement.</p>
                <button onclick="document.getElementById('composeModal').classList.remove('hidden')" class="inline-flex items-center gap-2 bg-brand-blue text-white text-xs font-semibold px-4 py-2 rounded-xl shadow cursor-pointer">
                    <i class="fas fa-plus text-xs"></i> Compose Notice
                </button>
            </div>
        <?php else: ?>
            <div class="space-y-3.5">
                <?php foreach($announcements as $a): 
                    $isUrgent = ($a->priority === 'Urgent');
                    $categoryPill = match($a->category) {
                        'Staff' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                        'Student' => 'bg-blue-50 text-blue-700 border-blue-200',
                        'Parent' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        default => 'bg-slate-100 text-slate-700 border-slate-200'
                    };
                    $categoryIcon = match($a->category) {
                        'Staff' => 'fa-chalkboard-teacher',
                        'Student' => 'fa-user-graduate',
                        'Parent' => 'fa-users',
                        default => 'fa-globe'
                    };
                ?>
                <div class="card p-5 mb-0 transition-all hover:border-brand-blue <?php echo $isUrgent ? 'border-rose-200 bg-rose-50/20' : ''; ?>">
                    <div class="flex flex-col md:flex-row items-start justify-between gap-4">
                        <div class="flex items-start gap-3.5 min-w-0">
                            <div class="w-10 h-10 rounded-xl <?php echo $isUrgent ? 'bg-rose-100 text-rose-700' : 'bg-blue-50 text-brand-blue'; ?> flex items-center justify-center text-sm font-bold shrink-0 border border-slate-200">
                                <i class="fas <?php echo $categoryIcon; ?>"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2 mb-1.5">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold border <?php echo $categoryPill; ?>">
                                        <?php echo htmlspecialchars($a->category); ?>
                                    </span>
                                    <?php if ($a->is_pinned): ?>
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                            <i class="fas fa-thumbtack text-[9px]"></i> Pinned
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($isUrgent): ?>
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-700 border border-rose-200">
                                            <i class="fas fa-exclamation-circle text-[9px]"></i> Urgent Alert
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($a->class_name)): ?>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-purple-50 text-purple-700 border border-purple-200">
                                            <?php echo htmlspecialchars($a->class_name . ($a->arm ? ' ' . $a->arm : '')); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <h4 class="text-base font-bold text-slate-900 m-0 mb-1 leading-snug">
                                    <?php echo htmlspecialchars($a->title); ?>
                                </h4>
                                <p class="text-xs text-slate-600 m-0 leading-relaxed mb-3 line-clamp-2">
                                    <?php echo nl2br(htmlspecialchars(strip_tags($a->content))); ?>
                                </p>
                                <div class="flex flex-wrap items-center gap-4 text-xs text-slate-400 font-medium">
                                    <span class="flex items-center gap-1.5">
                                        <i class="fas fa-clock text-slate-300"></i>
                                        <?php echo date('d M, Y \a\t h:i A', strtotime($a->publish_at)); ?>
                                    </span>
                                    <span class="flex items-center gap-1.5 text-emerald-700">
                                        <i class="fas fa-eye text-emerald-500"></i>
                                        <?php echo (int)$a->read_count; ?> Viewed
                                    </span>
                                    <?php if (!empty($a->attachment)): ?>
                                        <a href="/uploads/announcements/<?php echo htmlspecialchars($a->attachment); ?>" target="_blank" class="inline-flex items-center gap-1 text-brand-blue hover:underline font-semibold">
                                            <i class="fas fa-paperclip"></i> View Attachment
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="flex items-center gap-1.5 shrink-0 self-start">
                            <a href="/manage/communication?delete_id=<?php echo $a->id; ?>" onclick="return confirm('Remove this announcement broadcast?');" class="w-8 h-8 rounded-lg bg-rose-50 border border-rose-200 text-rose-600 hover:bg-rose-100 flex items-center justify-center text-xs transition-all" title="Delete Notice">
                                <i class="fas fa-trash-alt"></i>
                            </a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

</div>

<!-- COMPOSE NOTICE MODAL -->
<div id="composeModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm hidden">
    <div class="bg-white w-full max-w-xl rounded-2xl p-6 border border-[#E6E8EC] shadow-2xl relative max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 mb-4 border-b border-[#E6E8EC]">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-blue-50 text-brand-blue flex items-center justify-center text-xs font-bold">
                    <i class="fas fa-paper-plane"></i>
                </span>
                <h3 class="text-base font-bold text-slate-900 m-0" style="font-family:'Marcellus',serif;">
                    New Announcement Circular
                </h3>
            </div>
            <button type="button" onclick="document.getElementById('composeModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-600 text-xl font-bold bg-transparent border-none cursor-pointer">
                &times;
            </button>
        </div>

        <form action="" method="POST" enctype="multipart/form-data" class="space-y-4">
            <div class="space-y-1">
                <label class="font-semibold text-xs text-slate-700">Notice Title <span class="text-red-500">*</span></label>
                <input type="text" name="title" placeholder="e.g. Resumption Guidelines for Term 2" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2 text-xs font-semibold text-slate-800 outline-none focus:border-brand-blue focus:bg-white h-[40px]" required>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="font-semibold text-xs text-slate-700">Target Audience <span class="text-red-500">*</span></label>
                    <select name="category" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 outline-none h-[40px]">
                        <option value="General">Entire Community (General)</option>
                        <option value="Staff">Staff Only</option>
                        <option value="Student">Students Only</option>
                        <option value="Parent">Parents Only</option>
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="font-semibold text-xs text-slate-700">Priority Level</label>
                    <select name="priority" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 outline-none h-[40px]">
                        <option value="Standard">Standard Bulletin</option>
                        <option value="Urgent">Urgent / Action Required</option>
                    </select>
                </div>
            </div>

            <div class="space-y-1">
                <label class="font-semibold text-xs text-slate-700">Audience</label>
                <select name="target_role" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 outline-none h-[40px]">
                    <option value="General">Entire Community (General)</option>
                    <option value="Staff">Staff &amp; Educators Only</option>
                    <option value="Student">Enrolled Students Only</option>
                    <option value="Parent">Guardians &amp; Parents Only</option>
                </select>
            </div>

            <div class="space-y-1">
                <label class="font-semibold text-xs text-slate-700">Broadcast Content <span class="text-red-500">*</span></label>
                <textarea name="content" rows="5" placeholder="Compose notice message..." class="w-full bg-slate-50 border border-slate-200 rounded-xl p-3 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white resize-none" required></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-center">
                <div class="space-y-1">
                    <label class="font-semibold text-xs text-slate-700">Attachment <span class="text-slate-400 font-normal">(PDF / Image)</span></label>
                    <input type="file" name="attachment" data-upload="document" class="w-full text-xs text-slate-600 bg-slate-50 border border-slate-200 rounded-xl p-1.5">
                </div>
                <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer mt-4">
                    <input type="checkbox" name="is_pinned" class="w-4 h-4 rounded text-brand-blue focus:ring-0">
                    <span class="text-xs font-semibold text-slate-700">Pin to Feed Top</span>
                </label>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" onclick="document.getElementById('composeModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-semibold hover:bg-slate-200 transition-all cursor-pointer">
                    Cancel
                </button>
                <button type="submit" name="post_announcement" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-5 py-2.5 rounded-xl shadow transition-all cursor-pointer">
                    <i class="fas fa-paper-plane text-xs text-[#FDC801]"></i> Send Notice
                </button>
            </div>
        </form>
    </div>
</div>

<?php render_footer(); ?>
