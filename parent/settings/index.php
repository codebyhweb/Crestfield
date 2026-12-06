<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['parent_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$pid = $_SESSION['parent_id'];

// Handle Password Change
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_password'])) {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    
    $db->query("SELECT password FROM parents WHERE id = :pid");
    $db->bind(':pid', $pid);
    $user = $db->single();
    
    if($user && password_verify($current, $user->password)) {
        if($new === $confirm) {
            if(strlen($new) >= 8) {
                $hashed = password_hash($new, PASSWORD_DEFAULT);
                $db->query("UPDATE parents SET password = :p WHERE id = :pid");
                $db->bind(':p', $hashed);
                $db->bind(':pid', $pid);
                $db->execute();
                setFlashAndReload("Security credentials updated successfully.", "success");
            } else {
                setFlashAndReload("New password must be at least 8 characters.", "error");
            }
        } else {
            setFlashAndReload("Password confirmation mismatch.", "error");
        }
    } else {
        setFlashAndReload("Current credential verification failed.", "error");
    }
}

// Handle Profile Update
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $phone = $_POST['phone'] ?? '';
    $email = $_POST['email'] ?? '';
    $address = $_POST['address'] ?? '';
    $db->query("UPDATE parents SET phone = :p, email = :e, address = :a WHERE id = :pid");
    $db->bind(':p', $phone);
    $db->bind(':e', $email);
    $db->bind(':a', $address);
    $db->bind(':pid', $pid);
    $db->execute();
    setFlashAndReload("Your details have been updated.", "success");
}

// Fetch Latest Meta
$db->query("SELECT * FROM parents WHERE id = :pid");
$db->bind(':pid', $pid);
$parent = $db->single();

// Fetch Linked Children for Overview
$db->query("SELECT CONCAT(s.first_name, ' ', s.last_name) as full_name, s.admission_no as admission_number, c.class_name 
            FROM parent_student ps
            JOIN students s ON ps.student_id = s.id
            JOIN student_academic sa ON s.id = sa.student_id
            JOIN classes c ON sa.class_id = c.id
            WHERE ps.parent_id = :pid");
$db->bind(':pid', $pid);
$linked = $db->resultSet();

render_parent_header("Settings");
?>

<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="/parent/dashboard" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Dashboard
    </a>
</nav>

<?php parent_page_header('Account Settings', 'Contact details and password management for your account.'); ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">

    <!-- Sidebar -->
    <aside class="space-y-4">
        <div class="card m-0">
            <h4 class="m-0 mb-4 pb-3 border-b border-brand-border text-[13px] font-semibold text-brand-blue">Linked Children</h4>
            <?php if (empty($linked)): ?>
                <?php echo parent_empty_state('fa-user-slash', 'No children linked to this account yet.'); ?>
            <?php else: ?>
                <ul class="m-0 p-0 list-none space-y-3">
                    <?php foreach ($linked as $l): ?>
                        <li class="flex items-center gap-3 p-3 rounded-xl bg-[#f7f8fa] border border-[#E6E8EC]">
                            <span class="w-9 h-9 rounded-xl bg-white border border-[#E6E8EC] flex items-center justify-center text-brand-blue shrink-0">
                                <i class="fas fa-user-graduate text-[13px]"></i>
                            </span>
                            <span class="min-w-0">
                                <span class="block text-[13px] font-semibold text-[#3a4250] truncate"><?php echo htmlspecialchars($l->full_name, ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="block text-[12px] text-[#9aa3b0]"><?php echo htmlspecialchars((string) $l->class_name, ENT_QUOTES, 'UTF-8'); ?></span>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="card m-0 text-center">
            <div class="w-14 h-14 rounded-full bg-[#eef2f7] mx-auto flex items-center justify-center text-brand-blue mb-3">
                <i class="fas fa-id-card text-lg"></i>
            </div>
            <p class="m-0 text-sm font-semibold text-[#3a4250]">PR-<?php echo str_pad((string) $parent->id, 4, '0', STR_PAD_LEFT); ?></p>
            <p class="m-0 mt-1 text-[12px] text-[#9aa3b0]">Parent Account ID</p>
        </div>
    </aside>

    <!-- Main -->
    <div class="lg:col-span-2 space-y-4">

        <!-- Contact details -->
        <div class="card m-0">
            <h3 class="m-0 mb-4 pb-3 border-b border-brand-border text-[13px] font-semibold text-brand-blue">
                Contact Details
            </h3>
            <form action="" method="POST" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[12px] font-semibold text-[#5a6678] mb-1.5">Full Name <span class="font-normal text-[#9aa3b0]">(cannot be changed)</span></label>
                        <div class="rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#9aa3b0]">
                            <?php echo htmlspecialchars((string) $parent->full_name, ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    </div>
                    <div>
                        <label class="block text-[12px] font-semibold text-[#5a6678] mb-1.5">Relationship</label>
                        <div class="rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#9aa3b0]">
                            <?php echo htmlspecialchars((string) ($parent->relationship ?? 'Parent / Guardian'), ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    </div>
                    <div>
                        <label for="sEmail" class="block text-[12px] font-semibold text-[#5a6678] mb-1.5">Email Address</label>
                        <input id="sEmail" type="email" name="email" value="<?php echo htmlspecialchars((string) ($parent->email ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                               class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
                    </div>
                    <div>
                        <label for="sPhone" class="block text-[12px] font-semibold text-[#5a6678] mb-1.5">Phone Number</label>
                        <input id="sPhone" type="tel" name="phone" value="<?php echo htmlspecialchars((string) $parent->phone, ENT_QUOTES, 'UTF-8'); ?>"
                               class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
                    </div>
                </div>
                <div>
                    <label for="sAddr" class="block text-[12px] font-semibold text-[#5a6678] mb-1.5">Home Address</label>
                    <textarea id="sAddr" name="address" rows="3"
                              class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors resize-y"><?php echo htmlspecialchars((string) $parent->address, ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
                <div class="flex justify-end pt-1">
                    <button type="submit" name="update_profile" class="btn-view border-0 cursor-pointer">Save Changes</button>
                </div>
            </form>
        </div>

        <!-- Password -->
        <div class="card m-0">
            <h3 class="m-0 mb-4 pb-3 border-b border-brand-border text-[13px] font-semibold text-brand-blue">
                Change Password
            </h3>
            <form action="" method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label for="sCur" class="block text-[12px] font-semibold text-[#5a6678] mb-1.5">Current Password</label>
                    <input id="sCur" type="password" name="current_password" required autocomplete="current-password"
                           class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
                </div>
                <div>
                    <label for="sNew" class="block text-[12px] font-semibold text-[#5a6678] mb-1.5">New Password</label>
                    <input id="sNew" type="password" name="new_password" required minlength="8" placeholder="At least 8 characters" autocomplete="new-password"
                           class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
                </div>
                <div>
                    <label for="sConf" class="block text-[12px] font-semibold text-[#5a6678] mb-1.5">Confirm New Password</label>
                    <input id="sConf" type="password" name="confirm_password" required minlength="8" autocomplete="new-password"
                           class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
                </div>
                <div class="md:col-span-2 flex justify-end pt-1">
                    <button type="submit" name="update_password" class="btn-view border-0 cursor-pointer">Update Password</button>
                </div>
            </form>
        </div>

    </div>
</div>

<?php render_parent_footer(); ?>
