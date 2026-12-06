<?php
/**
 * Parent Portal — Conversation thread
 * Canonical path: /parent/communication/messages/{message id}
 * Legacy (301):   /parent/communication/messages?id=5
 */
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if (!isset($_SESSION['parent_id'])) { header("Location: /parent/auth/login"); exit(); }

$db = new Database();
$pid = (int) $_SESSION['parent_id'];

$messageId = $_GET['id'] ?? '';
if ($messageId === '') {
    $parts = array_values(array_filter(explode('/', trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/'))));
    $last = end($parts);
    if ($last !== false && $last !== 'messages' && $last !== 'messages.php' && ctype_digit((string) $last)) {
        $messageId = $last;
    }
}

if ($messageId === '' || !ctype_digit((string) $messageId)) {
    setFlashAndReload('Select a message to open.', 'error', 'messages');
}
$messageId = (int) $messageId;

// The seed message must belong to this parent.
// NB: `staff` has no `full_name` column in this deployment — use the shared
// helper so the join works against first_name/last_name instead.
require_once __DIR__ . '/../../core/Students.php';
$staffNameSql = staff_fullname_sql($db, 'st');
$db->query("SELECT m.*, $staffNameSql as staff_name, st.passport
            FROM messages m
            LEFT JOIN staff st ON (m.sender_id = st.id OR m.receiver_id = st.id)
            WHERE m.id = :id
            AND ((m.sender_id = :pid AND m.sender_type = 'Parent') OR (m.receiver_id = :pid AND m.receiver_type = 'Parent'))
            LIMIT 1");
$db->bind(':id', $messageId);
$db->bind(':pid', $pid);
$seed = $db->single();

if (!$seed) {
    setFlashAndReload('Message not found.', 'error', 'messages');
}

// Determine the counterpart staff member
$staffId = null;
if ($seed->sender_type === 'Parent') {
    $staffId = (int) $seed->receiver_id;
} elseif ($seed->sender_type === 'Staff') {
    $staffId = (int) $seed->sender_id;
}

// Full thread between this parent and that staff member
$thread = [$seed];
if ($staffId) {
    $db->query("SELECT m.*, $staffNameSql as staff_name
                FROM messages m
                LEFT JOIN staff st ON (m.sender_id = st.id OR m.receiver_id = st.id)
                WHERE ((m.sender_id = :pid AND m.sender_type = 'Parent' AND m.receiver_id = :stid)
                    OR (m.receiver_id = :pid AND m.receiver_type = 'Parent' AND m.sender_id = :stid2))
                ORDER BY m.created_at ASC, m.id ASC");
    $db->bind(':pid', $pid);
    $db->bind(':stid', $staffId);
    $db->bind(':stid2', $staffId);
    $rows = $db->resultSet();
    if (!empty($rows)) { $thread = $rows; }
}

// Reply
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_reply'])) {
    $reply = trim($_POST['message'] ?? '');
    if ($reply === '') {
        setFlashAndReload('The reply cannot be empty.', 'error', '/parent/communication/messages/' . $messageId);
    }
    if (!$staffId) {
        setFlashAndReload('No teacher is linked to this message.', 'error', 'messages');
    }

    $hasSubject = $db->hasColumn('messages', 'subject');
    $hasReadCol = $db->hasColumn('messages', 'is_read');

    $sql = $hasSubject
        ? "INSERT INTO messages (uuid, sender_id, sender_type, receiver_id, receiver_type, subject, message" . ($hasReadCol ? ", is_read" : "") . ")
           VALUES (:uuid, :pid, 'Parent', :rid, 'Staff', :subject, :msg" . ($hasReadCol ? ", 0" : "") . ")"
        : "INSERT INTO messages (uuid, sender_id, sender_type, receiver_id, receiver_type, message" . ($hasReadCol ? ", is_read" : "") . ")
           VALUES (:uuid, :pid, 'Parent', :rid, 'Staff', :msg" . ($hasReadCol ? ", 0" : "") . ")";

    $db->query($sql);
    $db->bind(':uuid', app_uuid());
    $db->bind(':pid', $pid);
    $db->bind(':rid', $staffId);
    $db->bind(':msg', $reply);
    if ($hasSubject) {
        $db->bind(':subject', 'Re: ' . ($seed->subject ?? 'Message'));
    }

    if ($db->execute()) {
        setFlashAndReload('Reply delivered.', 'success', '/parent/communication/messages/' . $messageId);
    }
    setFlashAndReload('Could not send the reply. Please try again.', 'error', '/parent/communication/messages/' . $messageId);
}

$staffName = $thread[0]->staff_name ?? 'Staff';

render_parent_header('Message Thread');
?>

<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="/parent/communication/messages" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Messages
    </a>
</nav>

<div class="flex items-center justify-between gap-4 mb-6">
    <div class="flex items-center gap-3 min-w-0">
        <img src="<?php echo htmlspecialchars(
                passport_url((string) ($seed->passport ?? ''))
                ?: 'https://ui-avatars.com/api/?name=' . urlencode($staffName) . '&background=eef2f7&color=0f2f5b&size=128',
                ENT_QUOTES, 'UTF-8'); ?>"
             class="w-12 h-12 rounded-full object-cover border border-brand-border shrink-0" alt="">
        <div class="min-w-0">
            <h2 class="m-0 text-xl font-bold leading-none truncate" style="color:var(--brand-blue); font-family:'Marcellus',serif;"><?php echo htmlspecialchars($staffName, ENT_QUOTES, 'UTF-8'); ?></h2>
            <p class="m-0 mt-1 text-[13px] text-[#9aa3b0]"><?php echo count($thread); ?> message<?php echo count($thread) === 1 ? '' : 's'; ?></p>
        </div>
    </div>
</div>

<div class="space-y-3 mb-5">
    <?php foreach ($thread as $msg):
        $fromMe = ($msg->sender_type ?? '') === 'Parent';
    ?>
        <div class="flex <?php echo $fromMe ? 'justify-end' : 'justify-start'; ?>">
            <div class="max-w-[80%] rounded-2xl px-4 py-3 border <?php echo $fromMe
                    ? 'bg-[#eef2f7] border-[#dfe5ee]'
                    : 'bg-white border-[#E6E8EC]'; ?>">
                <div class="flex items-center gap-2 mb-1.5">
                    <span class="text-[12px] font-semibold text-[#3a4250]">
                        <?php echo $fromMe ? 'You' : htmlspecialchars($msg->staff_name ?? 'Staff', ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                    <span class="text-[11px] text-[#9aa3b0]">
                        <?php echo !empty($msg->created_at) ? date('M j, H:i', strtotime($msg->created_at)) : ''; ?>
                    </span>
                </div>
                <?php if (!empty($msg->subject)): ?>
                    <p class="m-0 mb-1.5 text-[12px] font-semibold text-[#3a4250]"><?php echo htmlspecialchars($msg->subject, ENT_QUOTES, 'UTF-8'); ?></p>
                <?php endif; ?>
                <p class="m-0 text-[13px] leading-relaxed text-[#5a6678]"><?php echo nl2br(htmlspecialchars($msg->message ?? '', ENT_QUOTES, 'UTF-8')); ?></p>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="card m-0">
    <form method="POST" class="space-y-3">
        <label for="replyBody" class="block text-[12px] font-semibold text-[#5a6678]">Reply</label>
        <textarea id="replyBody" name="message" required rows="4" placeholder="Write your reply&hellip;"
                  class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-[13px] text-[#3a4250] outline-none focus:border-brand-blue transition-colors resize-y"></textarea>
        <div class="flex justify-end">
            <button type="submit" name="send_reply" class="btn-view border-0 cursor-pointer">
                <i class="fas fa-paper-plane text-[11px]"></i> Send Reply
            </button>
        </div>
    </form>
</div>

<?php render_parent_footer(); ?>
