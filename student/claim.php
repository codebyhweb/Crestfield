<?php
require_once __DIR__ . '/../core/config.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../includes/split_layout.php';

if (session_status() === PHP_SESSION_NONE) { security_session_start(); }

if (isset($_SESSION['student_id'])) {
    header("Location: /student/dashboard");
    exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    security_csrf_guard();

    $db = new Database();
    $admissionNo = sec_str($_POST['admission_no'] ?? '', 60);
    $password    = (string) ($_POST['password'] ?? '');
    $confirmPass = (string) ($_POST['confirm_password'] ?? '');

    if (!sec_rate_limit('student_claim', 8, 600)) {
        sec_log('claim.blocked', 'high', $admissionNo, ['reason' => 'rate_limit', 'portal' => 'student']);
        $error = 'Too many activation attempts. Please wait a few minutes and try again.';
    } elseif ($admissionNo === '' || $password === '') {
        $error = 'Please enter your Admission Number and choose a password.';
    } elseif (!sec_password_strong($password)) {
        $error = sec_password_requirement_text();
    } elseif ($password !== $confirmPass) {
        $error = 'The two passwords do not match. Please re-enter.';
    } else {
        // Find matching student by admission_no, student_id, or username
        $cleanAdm = str_replace(' ', '', $admissionNo);

        $db->query("SELECT s.*, sa.class_id, sa.current_class 
                    FROM students s 
                    LEFT JOIN student_academic sa ON s.id = sa.student_id 
                    WHERE (REPLACE(LOWER(s.admission_no), ' ', '') = LOWER(:adm) 
                       OR REPLACE(LOWER(s.student_id), ' ', '') = LOWER(:adm)
                       OR REPLACE(LOWER(s.admission_number), ' ', '') = LOWER(:adm)
                       OR REPLACE(LOWER(s.username), ' ', '') = LOWER(:adm))
                    LIMIT 1");
        $db->bind(':adm', $cleanAdm);
        $student = $db->single();

        if (!$student) {
            sec_log('claim.failed', 'medium', $admissionNo, ['portal' => 'student']);
            $error = 'No student was found with Admission Number: ' . htmlspecialchars($admissionNo, ENT_QUOTES, 'UTF-8') . '. Please verify the number (e.g. OGW/2026/0001).';
        } else {
            // Update password and synchronize student_id and username to admission_no
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $adm = !empty($student->admission_no) ? $student->admission_no : $admissionNo;

            $db->query("UPDATE students 
                        SET password = :pass, 
                            student_id = :sid, 
                            username = :usr 
                        WHERE id = :id");
            $db->bind(':pass', $hashed);
            $db->bind(':sid', $adm);
            $db->bind(':usr', $adm);
            $db->bind(':id', $student->id);
            $db->execute();

            // Initialize student session & redirect straight to dashboard
            security_session_rotate();

            $_SESSION['student_id']       = $student->id;
            $_SESSION['student_name']     = trim($student->first_name . ' ' . $student->last_name);
            $_SESSION['student_adm']      = $adm;
            $_SESSION['class_id']         = $student->class_id;
            $_SESSION['current_class']    = $student->current_class;
            $_SESSION['academic_term']    = currentTermName();
            $_SESSION['academic_session'] = currentSessionName();
            $_SESSION['_role']            = 'student';

            logActivity('Student', $student->id, 'Claimed student account and created new password');
            sec_log('claim.success', 'info', $admissionNo, ['portal' => 'student', 'student_id' => $student->id]);
            redirect('/student/dashboard', 'Account claimed successfully! Welcome, ' . $_SESSION['student_name']);
        }
    }
}

$layoutCfg = [
    'page_title'      => 'Claim Student Account',
    'brand_subtitle'  => 'Student Hub',
    'brand_url'       => '/',
    'hero_title_html' => 'Activate your<br>account.',
    'hero_desc'       => 'Enter your Admission Number to set up your password and access your student dashboard.',
    'eyebrow'         => 'First-Time Activation',
    'panel_title'     => 'Claim Student Account',
    'right_max_width' => 'max-w-[460px]',
    'seo_index'       => false,
];
$t = render_split_page_start($layoutCfg);
?>

<div class="mb-5">
    <p class="text-[13.5px] text-[#5a6678] m-0">
        Enter your Admission Number below and choose your password to activate your portal account immediately.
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
            Admission Number / Student ID <span class="text-red-500">*</span>
        </label>
        <div class="relative">
            <input type="text" name="admission_no" placeholder="e.g. OGW/2026/0001" required autofocus
                   value="<?php echo htmlspecialchars($_POST['admission_no'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                   class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] font-mono text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
        </div>
        <p class="text-[11px] text-[#9aa3b0] mt-1">Official format: <code class="text-brand-blue font-mono font-semibold">OGW/YYYY/XXXX</code></p>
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
        <i class="fas fa-check-circle mr-1.5 text-xs"></i> Claim Account &amp; Sign In &rarr;
    </button>
</form>

<div class="mt-6 pt-4 border-t border-[#eef0f3] text-center">
    <p class="text-[13px] text-[#7a7a7a] m-0">
        Already have a password? 
        <a href="/student/auth/login" class="text-brand-blue font-semibold hover:underline">
            Sign In here &rarr;
        </a>
    </p>
</div>

<?php render_split_page_end($layoutCfg); ?>
