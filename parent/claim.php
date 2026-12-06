<?php
/**
 * Parent account claim / first-time activation.
 *
 * Parents are created by the school office with a record already in the
 * `parents` table. This page lets a guardian activate their own account by
 * proving identity with the PHONE NUMBER stored on that record.
 *
 * Verification requires BOTH:
 *   - the phone number on file (matches after normalising spaces/dashes/+234)
 *   - at least one child's admission number linked to that parent
 */
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../includes/split_layout.php';

if (session_status() === PHP_SESSION_NONE) { security_session_start(); }

if (isset($_SESSION['parent_id'])) {
    header("Location: /parent/dashboard");
    exit();
}

$error = '';

/**
 * Normalises a Nigerian-style phone number to its last 10 digits so that
 * "0913 488 1324", "+2349134881324" and "09134881324" all compare equal.
 */
function parent_claim_normalise_phone(string $raw): string
{
    $digits = preg_replace('/\D+/', '', $raw);
    if ($digits === '') {
        return '';
    }
    // +234 / 234 prefix -> drop it
    if (strlen($digits) > 10 && strpos($digits, '234') === 0) {
        $digits = substr($digits, 3);
    }
    return substr($digits, -10);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    security_csrf_guard();

    $db          = new Database();
    $phone       = sec_str($_POST['phone'] ?? '', 40);
    $admissionNo = sec_str($_POST['admission_no'] ?? '', 60);
    $password    = (string) ($_POST['password'] ?? '');
    $confirmPass = (string) ($_POST['confirm_password'] ?? '');

    $cleanPhone = parent_claim_normalise_phone($phone);
    $cleanAdm   = str_replace(' ', '', $admissionNo);

    // Layer 7: claiming is a high-value action — throttle hard.
    if (!sec_rate_limit('parent_claim', 6, 600)) {
        sec_log('claim.blocked', 'high', $cleanPhone, ['reason' => 'rate_limit', 'portal' => 'parent']);
        $error = 'Too many activation attempts. Please wait a few minutes and try again.';
    } elseif ($cleanPhone === '' || $cleanAdm === '' || $password === '') {
        $error = 'Please enter your phone number, a child\'s admission number, and a password.';
    } elseif (!sec_password_strong($password)) {
        $error = sec_password_requirement_text();
    } elseif ($password !== $confirmPass) {
        $error = 'The two passwords do not match. Please re-enter.';
    } else {
        // Find a parent whose stored phone matches, and who is linked to the
        // stated child admission number.
        $db->query("SELECT p.*,
                           TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS child_name,
                           s.admission_no AS child_admission
                    FROM parents p
                    JOIN parent_student ps ON ps.parent_id = p.id
                    JOIN students s ON ps.student_id = s.id
                    WHERE REPLACE(REPLACE(REPLACE(REPLACE(p.phone, ' ', ''), '-', ''), '+', ''), '234', '') LIKE :ph
                      AND REPLACE(LOWER(COALESCE(s.admission_no, s.student_id)), ' ', '') = LOWER(:adm)
                    LIMIT 1");
        $db->bind(':ph', '%' . $cleanPhone . '%');
        $db->bind(':adm', $cleanAdm);
        $parent = $db->single();

        if (!$parent) {
            sec_log('claim.failed', 'medium', $cleanPhone, ['portal' => 'parent', 'admission' => $cleanAdm]);
            $error = 'We could not match that phone number to a guardian of student '
                   . htmlspecialchars($admissionNo, ENT_QUOTES, 'UTF-8')
                   . '. Please confirm both details, or contact the school office.';
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);

            $db->query("UPDATE parents SET password = :pass WHERE id = :id");
            $db->bind(':pass', $hashed);
            $db->bind(':id', $parent->id);
            $db->execute();

            security_session_rotate();

            $_SESSION['parent_id']   = $parent->id;
            $_SESSION['parent_name'] = $parent->full_name;
            $_SESSION['parent_role'] = 'Parent';
            $_SESSION['_role']       = 'parent';

            if (function_exists('logActivity')) {
                logActivity('Parent', $parent->id, 'Claimed parent account and created new password');
            }
            sec_log('claim.success', 'info', $cleanPhone, ['portal' => 'parent', 'parent_id' => $parent->id]);

            redirect('/parent/dashboard', 'Account activated successfully! Welcome, ' . $parent->full_name);
        }
    }
}

$layoutCfg = [
    'page_title'      => 'Activate Parent Account',
    'brand_subtitle'  => 'Parent Portal',
    'brand_url'       => '/',
    'hero_title_html' => 'Activate your<br>family access.',
    'hero_desc'       => 'Confirm the phone number the school holds for you, plus one child\'s admission number, to set your password.',
    'eyebrow'         => 'First-Time Activation',
    'panel_title'     => 'Activate Parent Account',
    'right_max_width' => 'max-w-[460px]',
];
$t = render_split_page_start($layoutCfg);
?>

<div class="mb-5">
    <p class="text-[13.5px] text-[#5a6678] m-0">
        Your guardian record was created by the school office. Verify it below to choose your own password and sign in immediately.
    </p>
</div>

<?php if ($error !== ''): ?>
    <div class="mb-4 p-3.5 bg-red-50 border border-red-200 rounded-xl text-red-700 text-xs flex items-center gap-2">
        <i class="fas fa-exclamation-circle shrink-0"></i>
        <span><?php echo $error; ?></span>
    </div>
<?php endif; ?>

<form method="POST" class="space-y-4">
    <?php echo csrf_field(); ?>
    <div>
        <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">
            Phone Number on File <span class="text-red-500">*</span>
        </label>
        <input type="tel" name="phone" placeholder="e.g. 0913 488 1324" required autofocus
               value="<?php echo htmlspecialchars($_POST['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
               class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
        <p class="text-[11px] text-[#9aa3b0] mt-1">Use the number the school registered for you. Spaces and +234 are ignored.</p>
    </div>

    <div>
        <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">
            Child's Admission Number <span class="text-red-500">*</span>
        </label>
        <input type="text" name="admission_no" placeholder="e.g. OGW/2026/0001" required
               value="<?php echo htmlspecialchars($_POST['admission_no'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
               class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] font-mono text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1">
        <div>
            <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">
                New Password <span class="text-red-500">*</span>
            </label>
            <input type="password" name="password" placeholder="At least 6 chars" required minlength="6"
                   class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[14px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
        </div>
        <div>
            <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">
                Confirm Password <span class="text-red-500">*</span>
            </label>
            <input type="password" name="confirm_password" placeholder="Repeat password" required minlength="6"
                   class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[14px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
        </div>
    </div>

    <button type="submit"
            class="block w-full text-center py-3.5 rounded-xl bg-brand-blue hover:bg-brand-blue-dark text-[15px] font-semibold transition-colors shadow-sm mt-3"
            style="color: <?php echo $t['btn_fg']; ?>;">
        <i class="fas fa-check-circle mr-1.5 text-xs"></i> Activate Account &amp; Sign In &rarr;
    </button>
</form>

<div class="mt-6 pt-4 border-t border-[#eef0f3] text-center">
    <p class="text-[13px] text-[#7a7a7a] m-0">
        Already have a password?
        <a href="/parent/auth/login" class="text-brand-blue font-semibold hover:underline">
            Sign In here &rarr;
        </a>
    </p>
</div>

<?php render_split_page_end($layoutCfg); ?>
