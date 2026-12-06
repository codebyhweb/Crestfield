<?php
/**
 * Student Portal — Message composer
 * Canonical path: /student/communication/composer/{staff id}
 * Legacy (301):   /student/communication/composer?to=5
 */
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/Students.php';
require_once '../layout.php';

// Auth Guard
if (!isset($_SESSION['student_id'])) { header("Location: /student/auth/login"); exit(); }

$db = new Database();
$sid = (int) $_SESSION['student_id'];

// Resolve the recipient (teacher) id from the path or ?to=
adminRouteCanonicalize('composer.php', ['to'], [], ['to']);
$recipientId = adminRouteIdentifier('composer.php', ['to']);
if ($recipientId === '' || !ctype_digit((string) $recipientId)) {
    setFlashAndReload('Select an instructor to message.', 'error', 'messages');
}
$recipientId = (int) $recipientId;

// NB: `staff` has no full_name column — derive it from first/last name.
$db->query("SELECT id, TRIM(CONCAT_WS(' ', first_name, last_name)) AS full_name, passport
            FROM staff WHERE id = :id LIMIT 1");
$db->bind(':id', $recipientId);
$teacher = $db->single();

if (!$teacher) {
    setFlashAndReload('Instructor record not found.', 'error', 'messages');
}

// Handle send
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if ($message === '') {
        setFlashAndReload('The message body cannot be empty.', 'error', '/student/communication/composer/' . $recipientId);
    }

    $hasSubject = $db->hasColumn('messages', 'subject');
    $hasReadCol = $db->hasColumn('messages', 'is_read');

    if ($hasSubject) {
        $sql = "INSERT INTO messages (uuid, sender_id, sender_type, receiver_id, receiver_type, subject, message"
             . ($hasReadCol ? ", is_read" : "") . ")
                VALUES (:uuid, :sid, 'Student', :rid, 'Staff', :subject, :msg"
             . ($hasReadCol ? ", 0" : "") . ")";
    } else {
        $sql = "INSERT INTO messages (uuid, sender_id, sender_type, receiver_id, receiver_type, message"
             . ($hasReadCol ? ", is_read" : "") . ")
                VALUES (:uuid, :sid, 'Student', :rid, 'Staff', :msg"
             . ($hasReadCol ? ", 0" : "") . ")";
    }

    $db->query($sql);
    $db->bind(':uuid', app_uuid());
    $db->bind(':sid', $sid);
    $db->bind(':rid', $recipientId);
    $db->bind(':msg', $message);
    if ($hasSubject) {
        $db->bind(':subject', $subject !== '' ? $subject : 'Pedagogical Query');
    }

    if ($db->execute()) {
        setFlashAndReload('Message delivered to ' . $teacher->full_name . '.', 'success', 'messages');
    }
    setFlashAndReload('Could not deliver the message. Please try again.', 'error', '/student/communication/composer/' . $recipientId);
}

render_student_header("Compose Message");

student_page_header(
    'Compose Message',
    'Send a direct message to your instructor.',
    '<a href="messages" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline"><i class="fas fa-arrow-left text-xs"></i> Back to Inbox</a>'
);
?>

<div class="card m-0 mb-6">
    <div class="flex items-center gap-4">
        <div class="w-12 h-12 rounded-xl overflow-hidden border border-[#E6E8EC] shrink-0 bg-[#f7f8fa] flex items-center justify-center">
            <?php if (!empty($teacher->passport)): ?>
                <img src="<?php echo htmlspecialchars(passport_url((string) $teacher->passport), ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-full object-cover" alt="">
            <?php else: ?>
                <i class="fas fa-user text-[#9aa3b0]"></i>
            <?php endif; ?>
        </div>
        <div>
            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider m-0 mb-1">To</p>
            <p class="text-[13px] font-semibold text-[#3a4250] m-0"><?php echo htmlspecialchars((string) $teacher->full_name, ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
    </div>
</div>

<form method="POST" class="card m-0">
    <?php if ($db->hasColumn('messages', 'subject')): ?>
    <div class="mb-5">
        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Subject</label>
        <input type="text" name="subject" placeholder="e.g. Question about the Physics assignment"
               class="w-full bg-[#f7f8fa] border border-[#E6E8EC] rounded-xl px-4 py-3 text-[13px] text-[#3a4250] outline-none focus:border-brand-blue transition-all">
    </div>
    <?php endif; ?>

    <div class="mb-6">
        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Message <span class="text-red-500">*</span></label>
        <textarea name="message" required rows="9" placeholder="Write your message..."
                  class="w-full bg-[#f7f8fa] border border-[#E6E8EC] rounded-xl px-4 py-3 text-[13px] text-[#3a4250] outline-none focus:border-brand-blue transition-all resize-none"></textarea>
    </div>

    <div class="flex justify-end gap-3">
        <a href="messages" class="px-4 py-2.5 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-[#5a6678] hover:bg-slate-50 transition-all no-underline">Cancel</a>
        <button type="submit" name="send_message"
                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-xs font-semibold text-white transition-all shadow-sm" style="background:var(--brand-blue);">
            <i class="fas fa-paper-plane text-xs"></i> Send Message
        </button>
    </div>
</form>

<?php render_student_footer(); ?>
