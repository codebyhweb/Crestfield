<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Handle Post
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_broadcast'])) {
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');

    // `announcements.category` is enum('General','Class','Staff','Parent').
    // The form historically offered 'Student', which MySQL rejects with
    // "Data truncated", so map everything onto a valid value.
    $categoryMap = [
        'General' => 'General', 'All' => 'General', 'Everyone' => 'General',
        'Staff'   => 'Staff',   'Parent' => 'Parent',  'Parents' => 'Parent',
        'Student' => 'Class',   'Class'  => 'Class',
    ];
    $category = $categoryMap[trim($_POST['category'] ?? 'General')] ?? 'General';

    $priority = in_array($_POST['priority'] ?? '', ['Standard', 'Urgent'], true)
        ? $_POST['priority'] : 'Standard';
    $is_pinned = isset($_POST['is_pinned']) ? 1 : 0;
    $admin_id  = $_SESSION['admin_id'] ?? 1;

    $targetClassId = !empty($_POST['target_class_id']) ? (int) $_POST['target_class_id'] : null;

    // NB: `announcements` has NO target_role column — the audience is expressed
    // via `category` (plus target_class_id for class notices). Including
    // target_role made every publish attempt a hard "Unknown column" error.
    $db->query("INSERT INTO announcements (uuid, title, content, category, target_class_id, priority, is_pinned, created_by) 
                VALUES (:uuid, :title, :content, :cat, :tcid, :pri, :pin, :cb)");
    $db->bind(':uuid', app_uuid());
    $db->bind(':title', $title);
    $db->bind(':content', $content);
    $db->bind(':cat', $category);
    $db->bind(':tcid', $targetClassId);
    $db->bind(':pri', $priority);
    $db->bind(':pin', $is_pinned);
    $db->bind(':cb', $admin_id);
    
    if($db->execute()) {
        $_SESSION['flash_msg'] = "Official broadcast '$title' published successfully!";
        $_SESSION['flash_type'] = "success";
        header("Location: /manage/announcements");
        exit();
    }
}

$classes = getFilteredClasses();

render_header("Create Announcement");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Draft Official Announcement
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Compose and broadcast bulletins across student, parent, or staff portals.
                </p>
            </div>
        </div>
        <a href="/manage/announcements" class="inline-flex items-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-arrow-left text-xs"></i> Notice Board
        </a>
    </div>

    <form action="" method="POST" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        
        <!-- LEFT: AUDIENCE & SETTINGS (4 COLS) -->
        <div class="lg:col-span-4 space-y-5">
            <div class="card p-5 shadow-sm mb-0">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-4 pb-2 border-b border-slate-100" style="font-family:'Marcellus',serif;">
                    Targeting &amp; Distribution
                </h3>
                
                <div class="space-y-4">
                    <div class="space-y-1.5">
                        <label class="font-semibold text-xs text-slate-700">Target Audience <span class="text-red-500">*</span></label>
                        <select name="category" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 outline-none h-[42px]">
                            <option value="General">Entire Community (General)</option>
                            <option value="Staff">Staff &amp; Educators Only</option>
                            <option value="Class">Enrolled Students Only</option>
                            <option value="Parent">Guardians &amp; Parents Only</option>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label class="font-semibold text-xs text-slate-700">Urgency Level <span class="text-red-500">*</span></label>
                        <select name="priority" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 outline-none h-[42px]">
                            <option value="Standard">Standard Bulletin</option>
                            <option value="Urgent">Urgent / Action Required</option>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label class="font-semibold text-xs text-slate-700">Class (only for class notices)</label>
                        <select name="target_class_id" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 outline-none h-[42px]">
                            <option value="">All classes</option>
                            <?php foreach (($classes ?? []) as $c): ?>
                                <option value="<?php echo (int) ($c->id ?? 0); ?>">
                                    <?php echo htmlspecialchars(trim(($c->class_name ?? '') . ' ' . ($c->arm ?? ''))); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between">
                        <div>
                            <span class="text-xs font-bold text-slate-800 block">Pin to Bulletin Top</span>
                            <span class="text-[11px] text-slate-400">Keep pinned above new posts</span>
                        </div>
                        <input type="checkbox" name="is_pinned" class="w-4 h-4 rounded text-brand-blue focus:ring-0 cursor-pointer">
                    </div>
                </div>
            </div>

            <!-- Notice Protocol Tip Card -->
            <div class="card p-5 mb-0 bg-blue-50/60 border border-blue-200/80">
                <div class="flex items-center gap-2 mb-2 text-brand-blue">
                    <i class="fas fa-broadcast-tower text-xs text-brand-blue"></i>
                    <span class="text-xs font-bold uppercase tracking-wider">Multi-Channel Delivery</span>
                </div>
                <p class="text-xs text-slate-600 m-0 leading-relaxed">
                    Published announcements appear on the dashboard notice board and sync across student and parent portals in real time.
                </p>
            </div>
        </div>

        <!-- RIGHT: CONTENT (8 COLS) -->
        <div class="lg:col-span-8">
            <div class="card p-6 shadow-sm mb-0">
                <div class="space-y-5">
                    <div class="space-y-1.5">
                        <label class="font-semibold text-xs text-slate-700">Notice Headline / Title <span class="text-red-500">*</span></label>
                        <input type="text" name="title" required placeholder="e.g. Resumption Guidelines for Second Term 2026/2027" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-sm font-semibold text-slate-900 outline-none focus:border-brand-blue focus:bg-white h-[44px] transition-all">
                    </div>

                    <div class="space-y-1.5">
                        <label class="font-semibold text-xs text-slate-700">Bulletin Body Content <span class="text-red-500">*</span></label>
                        <textarea name="content" required rows="10" placeholder="Type the complete announcement message here..." class="w-full bg-slate-50 border border-slate-200 rounded-xl p-4 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white resize-y transition-all leading-relaxed"></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-slate-100">
                        <a href="/manage/announcements" class="inline-flex items-center justify-center px-4 h-[42px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-slate-700 hover:bg-slate-50 transition-all">
                            Cancel
                        </a>
                        <button type="submit" name="send_broadcast" class="inline-flex items-center justify-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white font-semibold text-xs px-6 h-[42px] rounded-xl shadow transition-all cursor-pointer">
                            <i class="fas fa-paper-plane text-xs text-[#FDC801]"></i> Publish Announcement
                        </button>
                    </div>
                </div>
            </div>
        </div>

    </form>

</div>

<?php render_footer(); ?>
