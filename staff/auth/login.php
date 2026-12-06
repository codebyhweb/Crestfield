<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../includes/split_layout.php';

if (session_status() === PHP_SESSION_NONE) { security_session_start(); }

if (isset($_SESSION['staff_id'])) {
    header("Location: ../dashboard");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['login_staff'])) {
    security_csrf_guard();

    $db = new Database();
    $username = sec_str($_POST['username'] ?? '', 190);
    $password = (string) ($_POST['password'] ?? '');

    $throttle = sec_login_status($username);
    if ($throttle['locked']) {
        sec_log('login.blocked', 'high', $username, ['reason' => 'throttled', 'portal' => 'staff']);
        $wait = (int) ceil($throttle['remaining'] / 60);
        setFlashAndReload("Too many failed attempts. Try again in {$wait} minute(s).", 'error', '/staff/auth/login', ['username' => $username]);
    }
    if (!sec_rate_limit('staff_login', 12, 300)) {
        sec_log('login.blocked', 'high', $username, ['reason' => 'rate_limit', 'portal' => 'staff']);
        setFlashAndReload('Too many sign-in attempts from this device. Please wait a few minutes.', 'error', '/staff/auth/login', ['username' => $username]);
    }

    $db->query("SELECT * FROM staff WHERE staff_id = :un OR username = :un LIMIT 1");
    $db->bind(':un', $username);
    $staff = $db->single();

    if ($staff && !empty($staff->password) && password_verify($password, $staff->password)) {
        if ($staff->status == 'Active' || $staff->status == 1) {
            if (password_needs_rehash($staff->password, PASSWORD_DEFAULT)) {
                try {
                    $db->query("UPDATE staff SET password = :p WHERE id = :id");
                    $db->bind(':p', password_hash($password, PASSWORD_DEFAULT));
                    $db->bind(':id', $staff->id);
                    $db->execute();
                } catch (\Throwable $e) { /* non-fatal */ }
            }

            sec_login_success($username);
            security_session_rotate();

            $_SESSION['staff_id']   = $staff->id;
            $_SESSION['staff_name'] = trim($staff->first_name . ' ' . $staff->last_name);
            $_SESSION['_role']      = 'staff';

            logActivity('Staff', $staff->id, 'Logged in to dashboard');
            sec_log('login.success', 'info', $username, ['portal' => 'staff', 'staff_id' => $staff->id]);

            redirect('/staff/dashboard', 'Welcome back, ' . $_SESSION['staff_name']);
        }
        sec_log('login.suspended', 'medium', $username, ['portal' => 'staff']);
        setFlashAndReload('Your account is suspended.', 'error', '/staff/auth/login', ['username' => $username]);
    }

    $fail = sec_login_fail($username);
    sec_log('login.failed', 'medium', $username, ['portal' => 'staff', 'attempts' => $fail['attempts'], 'locked' => $fail['locked']]);
    setFlashAndReload('Invalid username or password.', 'error', '/staff/auth/login', ['username' => $username]);
}

$layoutCfg = [
    'page_title'      => 'Staff Portal',
    'brand_subtitle'  => 'Educator Workspace',
    'brand_url'       => '/',
    'hero_title_html' => 'Empowering<br>educators.',
    'hero_desc'       => 'Sign in to manage classes, record continuous assessments, mark attendance, and share learning materials.',
    'eyebrow'         => 'Staff Portal',
    'panel_title'     => 'Staff Sign In',
    'right_max_width' => 'max-w-[440px]',
    'seo_index'       => false,
];
$t = render_split_page_start($layoutCfg);
?>

<form method="POST" class="space-y-4">
    <?php echo csrf_field(); ?>
    <div>
        <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Staff ID or Username <span class="text-red-500">*</span></label>
        <input type="text" name="username" placeholder="Staff ID or Username" required
               value="<?php echo htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
               class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
    </div>

    <div>
        <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Password <span class="text-red-500">*</span></label>
        <input type="password" name="password" placeholder="••••••••" required
               class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
    </div>

    <button type="submit" name="login_staff"
            class="block w-full text-center py-3.5 rounded-xl bg-brand-blue hover:bg-brand-blue-dark text-[15px] font-semibold transition-colors shadow-sm"
            style="color: <?php echo $t['btn_fg']; ?>;">
        Sign In →
    </button>
</form>

<p class="text-[13.5px] text-[#7a7a7a] text-center mt-5">
    <a href="/" class="text-brand-blue font-semibold hover:underline">← Return to website</a>
</p>

<?php render_split_page_end($layoutCfg); ?>
