<?php
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

confirmStaffLogin();

$db = new Database();
$staff_id = $_SESSION['staff_id'];

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_password'])) {
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword     = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    $db->query("SELECT password FROM staff WHERE id = :id");
    $db->bind(':id', $staff_id);
    $user = $db->single();

    if ($user && password_verify($currentPassword, $user->password)) {
        if ($newPassword === $confirmPassword) {
            if (strlen($newPassword) >= 8) {
                $db->query("UPDATE staff SET password = :pass WHERE id = :id");
                $db->bind(':pass', password_hash($newPassword, PASSWORD_DEFAULT));
                $db->bind(':id', $staff_id);
                if ($db->execute()) {
                    setFlashAndReload("Password updated successfully!", "success");
                } else {
                    setFlashAndReload("Failed to update password.", "error");
                }
            } else {
                setFlashAndReload("New password must be at least 8 characters long.", "error");
            }
        } else {
            setFlashAndReload("New passwords do not match.", "error");
        }
    } else {
        setFlashAndReload("Current password is incorrect.", "error");
    }
}

render_header("Settings");
?>

<!-- Header -->
<?php staff_page_header(
    'Settings & Preferences',
    'Manage your account preferences, password, and contact preferences.',
    '<a href="/staff/profile" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline"><i class="fas fa-arrow-left text-xs text-[#9aa3b0]"></i> Back to Profile</a>'
); ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Left: Important Notice -->
    <div class="lg:col-span-1 space-y-6">
        <div class="card">
            <h3 class="font-serif text-sm font-semibold text-brand-blue pb-3 mb-4 border-b border-[#E6E8EC] flex items-center gap-2">
                <i class="fas fa-bell w-4 h-4 text-brand-gold"></i>
                <span>Account Policies</span>
            </h3>
            <p class="text-xs text-slate-600 leading-relaxed mb-4">
                Institutional email addresses and academic role allocations are governed by the school administration to maintain integrity across the teacher registry.
            </p>
            <div class="p-3.5 bg-blue-50/70 border border-blue-100 rounded-xl flex items-start gap-2.5">
                <i class="fas fa-circle-info w-4 h-4 text-blue-600 shrink-0 mt-0.5"></i>
                <p class="text-[11px] text-blue-800 leading-normal font-medium">
                    To modify employment terms, salary accounts, or designated class allocations, please contact the Principal's Office.
                </p>
            </div>
        </div>

        <div class="card">
            <h3 class="font-serif text-sm font-semibold text-brand-blue mb-3">Quick Navigation</h3>
            <div class="space-y-2">
                <a href="/staff/profile/edit" class="flex items-center justify-between p-3 rounded-xl border border-[#E6E8EC] hover:border-brand-gold hover:bg-slate-50 text-xs font-medium text-slate-700 transition-all">
                    <span>Edit Personal Details</span>
                    <i class="fas fa-chevron-right w-4 h-4 text-slate-400"></i>
                </a>
                <a href="/staff/profile/vault" class="flex items-center justify-between p-3 rounded-xl border border-[#E6E8EC] hover:border-brand-gold hover:bg-slate-50 text-xs font-medium text-slate-700 transition-all">
                    <span>HR Documents Vault</span>
                    <i class="fas fa-chevron-right w-4 h-4 text-slate-400"></i>
                </a>
            </div>
        </div>
    </div>

    <!-- Right: Password & Security -->
    <div class="lg:col-span-2 space-y-6">
        <div class="card">
            <div class="flex items-center gap-3 pb-4 mb-5 border-b border-[#E6E8EC]">
                <div class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                    <i class="fas fa-shield-halved w-4 h-4"></i>
                </div>
                <div>
                    <h3 class="font-serif text-base font-semibold text-brand-blue">Security & Password</h3>
                    <p class="text-xs text-slate-500">Ensure your account uses a strong, secure password.</p>
                </div>
            </div>

            <form action="" method="POST" class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">
                        Current Password <span class="text-rose-500">*</span>
                    </label>
                    <input type="password" name="current_password" required
                           placeholder="Enter current password"
                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-4 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all font-mono">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">
                            New Password <span class="text-rose-500">*</span>
                        </label>
                        <input type="password" name="new_password" required minlength="8"
                               placeholder="Min. 8 characters"
                               class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-4 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">
                            Confirm New Password <span class="text-rose-500">*</span>
                        </label>
                        <input type="password" name="confirm_password" required minlength="8"
                               placeholder="Repeat new password"
                               class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-4 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all font-mono">
                    </div>
                </div>

                <div class="pt-4 border-t border-[#E6E8EC] flex items-center justify-end">
                    <button type="submit" name="update_password"
                            class="inline-flex items-center gap-2 px-5 py-2.5 bg-brand-blue hover:bg-[#022c61] text-white rounded-lg text-xs font-bold transition-all shadow-sm">
                        <i class="fas fa-check w-4 h-4 text-brand-gold"></i>
                        <span>Update Password</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php render_footer(); ?>
