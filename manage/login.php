<?php
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../includes/split_layout.php';

// If already logged in, go to dashboard
if (isset($_SESSION['admin_id'])) {
    redirect('/manage/dashboard');
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['login_admin'])) {
    security_csrf_guard();

    $db = new Database();
    $username = sec_str($_POST['username'] ?? '', 190);
    $password = (string) ($_POST['password'] ?? '');

    // --- Layer 7: login throttling (per identity + IP) -------------------
    $throttle = sec_login_status($username);
    if ($throttle['locked']) {
        sec_log('login.blocked', 'high', $username, ['reason' => 'throttled', 'portal' => 'admin']);
        $wait = (int) ceil($throttle['remaining'] / 60);
        setFlashAndReload("Too many failed attempts. Try again in {$wait} minute(s).", 'error', '/manage/login', ['username' => $username]);
    }

    // --- Layer 5: generic rate limit regardless of identity --------------
    if (!sec_rate_limit('admin_login', 12, 300)) {
        sec_log('login.blocked', 'high', $username, ['reason' => 'rate_limit', 'portal' => 'admin']);
        setFlashAndReload('Too many sign-in attempts from this device. Please wait a few minutes.', 'error', '/manage/login', ['username' => $username]);
    }

    $db->query("SELECT * FROM admins WHERE username = :un OR email = :un LIMIT 1");
    $db->bind(':un', $username);
    $admin = $db->single();

    if ($admin && !empty($admin->password) && password_verify($password, $admin->password)) {
        // Transparent upgrade if the stored hash uses an older algorithm/cost.
        if (password_needs_rehash($admin->password, PASSWORD_DEFAULT)) {
            try {
                $db->query("UPDATE admins SET password = :p WHERE id = :id");
                $db->bind(':p', password_hash($password, PASSWORD_DEFAULT));
                $db->bind(':id', $admin->id);
                $db->execute();
            } catch (\Throwable $e) { /* non-fatal */ }
        }

        sec_login_success($username);
        security_session_rotate();   // Layer 2: prevent session fixation

        $_SESSION['admin_id']   = $admin->id;
        $_SESSION['admin_name'] = $admin->full_name;
        $_SESSION['admin_role'] = (string) ($admin->role ?? 'admin');
        $_SESSION['_role']      = 'admin';

        logActivity('Admin', $admin->id, 'Logged in to dashboard');
        sec_log('login.success', 'info', $username, ['portal' => 'admin', 'admin_id' => $admin->id]);

        redirect('/manage/dashboard', 'Welcome back, ' . $admin->full_name);
    }

    $fail = sec_login_fail($username);
    sec_log('login.failed', 'medium', $username, [
        'portal'   => 'admin',
        'attempts' => $fail['attempts'],
        'locked'   => $fail['locked'],
    ]);
    setFlashAndReload('Invalid username or password.', 'error', '/manage/login', ['username' => $username]);
}

$layoutCfg = [
    'page_title'      => 'Admin Portal',
    'brand_subtitle'  => 'Administrative Console',
    'brand_url'       => '/',
    'hero_title_html' => 'Institutional<br>governance.',
    'hero_desc'       => 'Sign in with your administrator credentials to manage academics, admissions, finance, and school settings.',
    'eyebrow'         => 'Admin Portal',
    'panel_title'     => 'Administrator Sign In',
    'right_max_width' => 'max-w-[440px]',
    'seo_index'       => false,
];
$t = render_split_page_start($layoutCfg);
?>

<form method="POST" class="space-y-4">
    <?php echo csrf_field(); ?>
    <div>
        <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Username or Email <span class="text-red-500">*</span></label>
        <input type="text" name="username" placeholder="Username or Email" required
               value="<?php echo htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
               class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
    </div>

    <div>
        <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Password <span class="text-red-500">*</span></label>
        <input type="password" name="password" placeholder="••••••••" required
               class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
    </div>

    <button type="submit" name="login_admin"
            class="block w-full text-center py-3.5 rounded-xl bg-brand-blue hover:bg-brand-blue-dark text-[15px] font-semibold transition-colors shadow-sm"
            style="color: <?php echo $t['btn_fg']; ?>;">
        Sign In →
    </button>
</form>

<p class="text-[13.5px] text-[#7a7a7a] text-center mt-5">
    <a href="/" class="text-brand-blue font-semibold hover:underline">← Return to website</a>
</p>

<?php render_split_page_end($layoutCfg); ?>
