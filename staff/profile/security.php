<?php
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

confirmStaffLogin();

$db = new Database();
$staff_id = $_SESSION['staff_id'];

// Handle Password Change
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_password'])) {
    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    // Fetch existing hash
    $db->query("SELECT password FROM staff WHERE id = :id");
    $db->bind(':id', $staff_id);
    $user = $db->single();

    if ($user && password_verify($current, $user->password)) {
        if ($new === $confirm) {
            if (strlen($new) >= 8) {
                $hashed = password_hash($new, PASSWORD_DEFAULT);
                $db->query("UPDATE staff SET password = :p WHERE id = :id");
                $db->bind(':p', $hashed);
                $db->bind(':id', $staff_id);
                $db->execute();
                setFlashAndReload("Security credentials updated successfully!", "success");
            } else {
                setFlashAndReload("New password must be at least 8 characters long.", "error");
            }
        } else {
            setFlashAndReload("Password confirmation does not match.", "error");
        }
    } else {
        setFlashAndReload("Identity Verification Failed: Current password is incorrect.", "error");
    }
}

render_header("Security");
?>

<!-- Header -->
<?php staff_page_header(
    'Security & Credentials',
    'Manage your account password and authentication integrity.',
    '<a href="/staff/profile" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline"><i class="fas fa-arrow-left text-xs text-[#9aa3b0]"></i> Back to Profile</a>'
); ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Password Rotation Form -->
    <div class="lg:col-span-2 bg-white rounded-2xl border border-[#E6E8EC] p-6 shadow-sm">
        <div class="flex items-center gap-3 pb-5 mb-6 border-b border-[#E6E8EC]">
            <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                <i class="fas fa-key w-5 h-5"></i>
            </div>
            <div>
                <h3 class="font-serif text-base font-semibold text-brand-blue">Update Account Password</h3>
                <p class="text-xs text-slate-500">Rotate your security key to protect classroom data and educator privileges.</p>
            </div>
        </div>

        <form action="" method="POST" class="space-y-5">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">
                    Current Password <span class="text-rose-500">*</span>
                </label>
                <div class="relative">
                    <input type="password" name="current_password" required
                           placeholder="Enter current password"
                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-4 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all font-mono">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">
                        New Password <span class="text-rose-500">*</span>
                    </label>
                    <input type="password" name="new_password" required minlength="8"
                           placeholder="At least 8 characters"
                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-4 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all font-mono">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">
                        Confirm New Password <span class="text-rose-500">*</span>
                    </label>
                    <input type="password" name="confirm_password" required minlength="8"
                           placeholder="Re-type new password"
                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-4 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all font-mono">
                </div>
            </div>

            <div class="pt-4 border-t border-[#E6E8EC] flex items-center justify-end">
                <button type="submit" name="update_password"
                        class="inline-flex items-center gap-2 px-6 py-2.5 bg-brand-blue hover:bg-[#022c61] text-white rounded-lg text-xs font-bold transition-all shadow-sm">
                    <i class="fas fa-shield-halved w-4 h-4 text-brand-gold"></i>
                    <span>Save Password Changes</span>
                </button>
            </div>
        </form>
    </div>

    <!-- Security Tips & Audit Info -->
    <div class="space-y-6">
        <div class="card">
            <h4 class="font-serif text-sm font-semibold text-brand-blue mb-4 flex items-center gap-2">
                <i class="fas fa-shield-halved w-4 h-4 text-brand-gold"></i>
                <span>Password Requirements</span>
            </h4>
            <ul class="space-y-2.5 text-xs text-slate-600">
                <li class="flex items-center gap-2">
                    <i class="fas fa-circle-check w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                    <span>Minimum of 8 alphanumeric characters</span>
                </li>
                <li class="flex items-center gap-2">
                    <i class="fas fa-circle-check w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                    <span>Include letters, digits, and special symbols</span>
                </li>
                <li class="flex items-center gap-2">
                    <i class="fas fa-circle-check w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                    <span>Do not share credentials with colleagues or students</span>
                </li>
            </ul>
        </div>

        <div class="bg-[#f8fafc] rounded-2xl border border-[#E6E8EC] p-6">
            <div class="flex items-start gap-3">
                <div class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                    <i class="fas fa-circle-info w-4 h-4"></i>
                </div>
                <div>
                    <h5 class="text-xs font-bold text-brand-blue mb-1">School Policy</h5>
                    <p class="text-[11px] text-slate-500 leading-relaxed">
                        To maintain compliance with student privacy regulations, faculty credentials must be rotated each academic term.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php render_footer(); ?>
