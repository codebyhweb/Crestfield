<?php
require_once __DIR__ . '/../../core/config.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../includes/split_layout.php';

if (session_status() === PHP_SESSION_NONE) { security_session_start(); }

if (isset($_SESSION['student_id'])) {
    header("Location: ../dashboard");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    security_csrf_guard();

    $db = new Database();
    $username  = sec_str($_POST['username'] ?? '', 190);
    $password  = (string) ($_POST['password'] ?? '');
    $cleanUser = str_replace(' ', '', $username);

    $throttle = sec_login_status($username);
    if ($throttle['locked']) {
        sec_log('login.blocked', 'high', $username, ['reason' => 'throttled', 'portal' => 'student']);
        $wait = (int) ceil($throttle['remaining'] / 60);
        setFlashAndReload("Too many failed attempts. Try again in {$wait} minute(s).", 'error', '/student/auth/login', ['username' => $username]);
    }
    if (!sec_rate_limit('student_login', 15, 300)) {
        sec_log('login.blocked', 'high', $username, ['reason' => 'rate_limit', 'portal' => 'student']);
        setFlashAndReload('Too many sign-in attempts from this device. Please wait a few minutes.', 'error', '/student/auth/login', ['username' => $username]);
    }

    $db->query("SELECT s.*, sa.class_id, sa.current_class 
                FROM students s 
                LEFT JOIN student_academic sa ON s.id = sa.student_id 
                WHERE s.username = :u 
                   OR s.admission_no = :u 
                   OR s.student_id = :u 
                   OR s.admission_number = :u 
                   OR REPLACE(s.admission_no, ' ', '') = :cu 
                   OR REPLACE(s.student_id, ' ', '') = :cu 
                   OR REPLACE(s.username, ' ', '') = :cu 
                LIMIT 1");
    $db->bind(':u', $username);
    $db->bind(':cu', $cleanUser);
    $user = $db->single();

    // An account with no stored password has never been claimed — it cannot sign in.
    $hasPassword = isset($user->password) && trim((string) $user->password) !== '';

    if ($user && $hasPassword && password_verify($password, $user->password)) {
        if (password_needs_rehash($user->password, PASSWORD_DEFAULT)) {
            try {
                $db->query("UPDATE students SET password = :p WHERE id = :id");
                $db->bind(':p', password_hash($password, PASSWORD_DEFAULT));
                $db->bind(':id', $user->id);
                $db->execute();
            } catch (\Throwable $e) { /* non-fatal */ }
        }

        sec_login_success($username);
        security_session_rotate();

        $_SESSION['student_id']       = $user->id;
        $_SESSION['student_name']     = trim($user->first_name . ' ' . $user->last_name);
        $_SESSION['student_adm']      = $user->admission_no ?? $user->student_id;
        $_SESSION['class_id']         = $user->class_id;
        $_SESSION['current_class']    = $user->current_class;
        $_SESSION['academic_term']    = currentTermName();
        $_SESSION['academic_session'] = currentSessionName();
        $_SESSION['_role']            = 'student';

        logActivity('Student', $user->id, 'Logged in to student portal');
        sec_log('login.success', 'info', $username, ['portal' => 'student', 'student_id' => $user->id]);
        redirect('/student/dashboard', 'Welcome back, ' . $_SESSION['student_name']);
    }

    if ($user && !$hasPassword) {
        sec_log('login.unclaimed', 'low', $username, ['portal' => 'student']);
        setFlashAndReload(
            'This account has not been activated yet. Please use <a href="/student/claim" class="font-semibold underline">Claim Account</a> with your Admission Number.',
            'error',
            '/student/auth/login'
        );
    }

    $fail = sec_login_fail($username);
    sec_log('login.failed', 'medium', $username, ['portal' => 'student', 'attempts' => $fail['attempts'], 'locked' => $fail['locked']]);
    setFlashAndReload('Invalid credentials. Please verify your Admission Number / Student ID and Password.', 'error', '/student/auth/login', ['username' => $username]);
}

$layoutCfg = [
    'page_title'      => 'Student Portal',
    'brand_subtitle'  => 'Student Hub',
    'brand_url'       => '/',
    'hero_title_html' => 'Inspiring<br>students.',
    'hero_desc'       => 'Sign in with your student credentials to view results, timetable, assignments, and learning materials.',
    'eyebrow'         => 'Student Portal',
    'panel_title'     => 'Student Sign In',
    'right_max_width' => 'max-w-[440px]',
    'seo_index'       => false,
];
$t = render_split_page_start($layoutCfg);
?>

<form method="POST" class="space-y-4">
    <?php echo csrf_field(); ?>
    <div>
        <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Admission Number / Student ID <span class="text-red-500">*</span></label>
        <input type="text" name="username" placeholder="e.g. OGW/2026/0001" required
               value="<?php echo htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
               class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
    </div>

    <div>
        <div class="flex items-center justify-between mb-1.5">
            <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] m-0">Password <span class="text-red-500">*</span></label>
            <a href="/student/claim" class="text-xs font-semibold text-brand-blue hover:underline">Claim / Set Password</a>
        </div>
        <input type="password" name="password" placeholder="••••••••" required
               class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
    </div>

    <button type="submit"
            class="block w-full text-center py-3.5 rounded-xl bg-brand-blue hover:bg-brand-blue-dark text-[15px] font-semibold transition-colors shadow-sm"
            style="color: <?php echo $t['btn_fg']; ?>;">
        Sign In →
    </button>
</form>

<div class="mt-5 p-3.5 bg-amber-50/80 border border-amber-200/80 rounded-xl text-center">
    <div class="text-xs font-medium text-amber-900">First time logging in or yet to get your password?</div>
    <a href="/student/claim" class="inline-flex items-center gap-1.5 mt-1.5 text-xs font-bold text-brand-blue hover:underline">
        <i class="fas fa-key text-[10px]"></i> Claim Your Student Account &rarr;
    </a>
</div>

<p class="text-[13.5px] text-[#7a7a7a] text-center mt-5">
    <a href="/" class="text-brand-blue font-semibold hover:underline">← Return to website</a>
</p>

<?php render_split_page_end($layoutCfg); ?>
