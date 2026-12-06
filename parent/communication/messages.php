<?php
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth guard
if (!isset($_SESSION['parent_id'])) {
    header("Location: ../auth/login");
    exit();
}

$db  = new Database();
$pid = (int) $_SESSION['parent_id'];

// 1. Conversations involving this parent
$staffName = "TRIM(CONCAT_WS(' ', st.first_name, st.last_name))";
$db->query("SELECT m.*, $staffName AS staff_name
            FROM messages m
            JOIN staff st ON (m.sender_id = st.id OR m.receiver_id = st.id)
            WHERE (m.sender_id = :pid AND m.sender_type = 'Parent')
               OR (m.receiver_id = :pid AND m.receiver_type = 'Parent')
            ORDER BY m.created_at DESC");
$db->bind(':pid', $pid);
$messages = $db->resultSet();

// 2. Subject teachers of this parent's children (recipients for a new message)
$db->query("SELECT DISTINCT st.id, $staffName AS full_name, sub.subject_name,
                   CONCAT(s.first_name, ' ', s.last_name) AS child_name
            FROM parent_student ps
            JOIN students s ON ps.student_id = s.id
            JOIN student_academic sa ON s.id = sa.student_id
            JOIN timetable_configs tc ON tc.class_id = sa.class_id
            JOIN timetable_slots ts ON ts.config_id = tc.id
            JOIN timetable_entries te ON te.slot_id = ts.id
            JOIN staff st ON te.teacher_id = st.id
            JOIN subjects sub ON te.subject_id = sub.id
            WHERE ps.parent_id = :pid");
$db->bind(':pid', $pid);
$teachers = $db->resultSet();

// Local escape helper for this page's output.
$e = static function ($v) {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
};

render_parent_header("Messages");
?>

<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="/parent/dashboard" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Dashboard
    </a>
</nav>

<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-6">
    <?php parent_page_header('Messages', 'Talk to your child\'s teachers.'); ?>
    <button type="button" onclick="document.getElementById('new-msg-modal').classList.remove('hidden')"
            class="inline-flex items-center justify-center gap-2 px-5 h-[44px] rounded-xl bg-brand-blue text-white text-sm font-semibold no-underline border-0 cursor-pointer hover:opacity-90 transition-opacity shrink-0">
        <i class="fas fa-plus text-[12px]"></i> New Message
    </button>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">

    <!-- Threads -->
    <div class="lg:col-span-2 space-y-4">
        <?php if (empty($messages)): ?>
            <?php echo parent_empty_state('fa-comments', 'No messages yet. Send one to your child\'s teacher.'); ?>
        <?php else: ?>
            <?php foreach ($messages as $m): ?>
                <?php $isFromMe = ((int) $m->sender_id === (int) $pid && $m->sender_type === 'Parent'); ?>
                <article class="card m-0">
                    <div class="flex items-start justify-between gap-4 mb-4">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-11 h-11 rounded-xl bg-[#eef2f7] flex items-center justify-center text-brand-blue shrink-0">
                                <i class="fas fa-chalkboard-teacher"></i>
                            </div>
                            <div class="min-w-0">
                                <h4 class="m-0 text-[15px] font-semibold text-[#3a4250] truncate"><?php echo $e($m->staff_name); ?></h4>
                                <span class="pill <?php echo $isFromMe ? 'pill-blue' : 'pill-green'; ?> mt-1">
                                    <?php echo $isFromMe ? 'Sent by you' : 'From teacher'; ?>
                                </span>
                            </div>
                        </div>
                        <time class="text-[12px] text-[#9aa3b0] whitespace-nowrap">
                            <?php echo $e(date('M j, H:i', strtotime($m->created_at))); ?>
                        </time>
                    </div>

                    <p class="m-0 mb-4 px-4 py-3 rounded-xl bg-[#f7f8fa] border border-[#E6E8EC] text-[13px] leading-relaxed text-[#5a6678]">
                        <?php echo nl2br($e($m->message)); ?>
                    </p>

                    <div class="flex justify-end">
                        <a href="/parent/communication/messages/<?php echo rawurlencode(rowUuid($db, 'messages', (int) $m->id)); ?>" class="btn-view">
                            Open thread <i class="fas fa-arrow-right text-[10px]"></i>
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Contacts -->
    <aside class="space-y-4">
        <div class="card m-0">
            <h4 class="m-0 mb-4 pb-3 border-b border-brand-border text-[13px] font-semibold text-brand-blue">
                Subject Teachers
            </h4>

            <?php if (empty($teachers)): ?>
                <?php echo parent_empty_state('fa-user-slash', 'No teachers assigned yet.'); ?>
            <?php else: ?>
                <ul class="m-0 p-0 list-none space-y-3">
                    <?php foreach ($teachers as $t): ?>
                        <li class="p-3 rounded-xl bg-[#f7f8fa] border border-[#E6E8EC]">
                            <p class="m-0 text-[13px] font-semibold text-[#3a4250]"><?php echo $e($t->full_name); ?></p>
                            <p class="m-0 mt-0.5 text-[12px] text-[#9aa3b0]">
                                <?php echo $e($t->subject_name); ?> &middot; <?php echo $e($t->child_name); ?>
                            </p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </aside>
</div>

<!-- New message modal -->
<div id="new-msg-modal" class="fixed inset-0 z-[100] hidden items-center justify-center p-4 bg-black/50">
    <div class="modal-box" style="max-width:560px; width:100%; margin:0;">
        <button type="button" class="modal-close" onclick="document.getElementById('new-msg-modal').classList.add('hidden')" aria-label="Close">&times;</button>
        <h3 class="m-0 mb-4" style="font-family:'Marcellus',serif; color:var(--brand-blue); font-size:1.25rem;">New Message</h3>

        <form action="/parent/communication/send_message.php" method="POST" class="space-y-4">
            <div>
                <label for="mTarget" class="block text-[12px] font-semibold text-[#5a6678] mb-1.5">Send to</label>
                <select id="mTarget" name="receiver_id" class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
                    <option value="">Select a recipient&hellip;</option>
                    <?php foreach ($teachers as $t): ?>
                        <option value="<?php echo (int) $t->id; ?>">
                            <?php echo $e($t->full_name); ?> (<?php echo $e($t->subject_name); ?>)
                        </option>
                    <?php endforeach; ?>
                    <option value="admin">School Administrator</option>
                </select>
            </div>

            <div>
                <label for="mBody" class="block text-[12px] font-semibold text-[#5a6678] mb-1.5">Message</label>
                <textarea id="mBody" name="message" rows="5" required placeholder="Type your message&hellip;"
                          class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors resize-y"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-1">
                <button type="button" class="btn-view" style="background:#eef0f3; color:#5a6678;"
                        onclick="document.getElementById('new-msg-modal').classList.add('hidden')">Cancel</button>
                <button type="submit" class="btn-view border-0 cursor-pointer">Send Message</button>
            </div>
        </form>
    </div>
</div>

<?php render_parent_footer(); ?>