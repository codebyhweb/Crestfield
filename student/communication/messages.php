<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['student_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$sid = $_SESSION['student_id'];
$classId = $_SESSION['class_id'];

// 1. Fetch Assigned Educators for the Student's Class (via Timetable)
require_once __DIR__ . '/../../core/Students.php';
$staffName = staff_fullname_sql($db, 'st');
$db->query("SELECT DISTINCT st.id, $staffName AS full_name, st.passport
            FROM timetable_entries te
            JOIN timetable_slots ts ON te.slot_id = ts.id
            JOIN timetable_configs tc ON ts.config_id = tc.id
            JOIN staff st ON te.teacher_id = st.id
            WHERE tc.class_id = :cid");
$db->bind(':cid', $classId);
$teachers = $db->resultSet();

// 2. Fetch Pedagogical Correspondence (Inbox)
$db->query("SELECT m.*, $staffName as sender_name
            FROM messages m
            JOIN staff st ON m.sender_id = st.id
            WHERE m.receiver_id = :sid AND m.receiver_type = 'Student'
            ORDER BY m.created_at DESC");
$db->bind(':sid', $sid);
$inbox = $db->resultSet();

$unreadCount = 0;
foreach ($inbox as $m) { if (empty($m->is_read)) { $unreadCount++; } }

render_student_header("Messages");

student_page_header(
    'Messages',
    'Direct correspondence with your assigned educators.',
    '<span class="inline-flex items-center gap-2 px-3 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-[#5a6678]"><i class="fas fa-comment text-brand-blue"></i> ' . $unreadCount . ' unread</span>'
);
?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">

    <div class="space-y-6">
        <div class="card m-0">
            <h3 class="m-0 mb-4">Subject Teachers</h3>
            <?php if (empty($teachers)): ?>
                <p class="text-[13px] text-[#9aa3b0] m-0">No teachers have been assigned to your class yet.</p>
            <?php else: ?>
            <div class="space-y-3">
                <?php foreach ($teachers as $th): ?>
                <div class="flex items-center justify-between gap-3 p-3 bg-[#f7f8fa] border border-[#E6E8EC] rounded-xl">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-xl overflow-hidden border border-[#E6E8EC] bg-white shrink-0 flex items-center justify-center">
                            <?php if (!empty($th->passport)): ?>
                                <img src="<?php echo htmlspecialchars(passport_url((string) $th->passport), ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-full object-cover" alt="">
                            <?php else: ?>
                                <i class="fas fa-user text-[#9aa3b0] text-xs"></i>
                            <?php endif; ?>
                        </div>
                        <div class="min-w-0">
                            <p class="text-[12.5px] font-semibold text-[#3a4250] m-0 truncate"><?php echo htmlspecialchars((string) $th->full_name, ENT_QUOTES, 'UTF-8'); ?></p>
                            <p class="text-[11px] text-[#9aa3b0] m-0">Subject Instructor</p>
                        </div>
                    </div>
                    <a href="composer/<?php echo (int) $th->id; ?>"
                       class="w-9 h-9 rounded-xl text-white flex items-center justify-center shrink-0 no-underline transition-all" style="background:var(--brand-blue);"
                       title="Send a message">
                        <i class="fas fa-paper-plane text-xs"></i>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <div class="card m-0">
            <h3 class="m-0 mb-3">Please Note</h3>
            <p class="text-[12.5px] text-[#5a6678] leading-relaxed m-0">
                Messaging is intended for questions about lessons, assignments and school activities.
            </p>
        </div>
    </div>

    <div class="lg:col-span-2">
        <div class="card p-0 overflow-hidden m-0">
            <div class="px-5 py-4 border-b border-[#E6E8EC] bg-slate-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fas fa-inbox text-brand-blue text-xs"></i>
                    <h3 class="m-0 text-sm font-bold text-slate-900" style="font-family:'Marcellus',serif;">Inbox</h3>
                </div>
                <span class="text-[11px] text-slate-400"><?php echo count($inbox); ?> message<?php echo count($inbox) === 1 ? '' : 's'; ?></span>
            </div>

            <?php if (empty($inbox)): ?>
                <div class="p-6">
                    <?php echo student_empty_state('fa-envelope', 'Your inbox is empty. Messages from your teachers will appear here.'); ?>
                </div>
            <?php else: ?>
                <div class="divide-y divide-slate-100">
                    <?php foreach ($inbox as $msg): ?>
                    <div class="p-5 <?php echo empty($msg->is_read) ? 'bg-blue-50/40' : ''; ?>">
                        <div class="flex items-start justify-between gap-3 mb-2">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 <?php echo empty($msg->is_read) ? 'bg-blue-100 text-blue-700' : 'bg-[#f7f8fa] text-[#5a6678]'; ?>">
                                    <i class="fas <?php echo empty($msg->is_read) ? 'fa-envelope' : 'fa-envelope-open'; ?> text-xs"></i>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-[13px] font-semibold text-[#3a4250] m-0 truncate"><?php echo htmlspecialchars((string) $msg->sender_name, ENT_QUOTES, 'UTF-8'); ?></p>
                                    <p class="text-[11px] text-[#9aa3b0] m-0"><?php echo date('M d, Y \a\t H:i', strtotime((string) $msg->created_at)); ?></p>
                                </div>
                            </div>
                            <?php if (empty($msg->is_read)): ?>
                                <span class="shrink-0 inline-flex px-2 py-0.5 rounded-md text-[10px] font-bold text-white" style="background:var(--brand-blue);">NEW</span>
                            <?php endif; ?>
                        </div>
                        <p class="text-[13px] font-semibold text-[#3a4250] m-0 mb-1.5"><?php echo htmlspecialchars((string) ($msg->subject ?? 'No subject'), ENT_QUOTES, 'UTF-8'); ?></p>
                        <p class="text-[13px] text-[#5a6678] leading-relaxed m-0">
                            <?php echo nl2br(htmlspecialchars((string) $msg->message, ENT_QUOTES, 'UTF-8')); ?>
                        </p>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<?php render_student_footer(); ?>
