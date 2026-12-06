<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../includes/split_layout.php';

if (session_status() === PHP_SESSION_NONE) { security_session_start(); }

if (isset($_SESSION['parent_id'])) {
    header("Location: ../dashboard");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    security_csrf_guard();

    $db = new Database();
    $login    = sec_str($_POST['login'] ?? '', 190);
    $password = (string) ($_POST['password'] ?? '');

    $throttle = sec_login_status($login);
    if ($throttle['locked']) {
        sec_log('login.blocked', 'high', $login, ['reason' => 'throttled', 'portal' => 'parent']);
        $wait = (int) ceil($throttle['remaining'] / 60);
        setFlashAndReload("Too many failed attempts. Try again in {$wait} minute(s).", 'error', '/parent/auth/login', ['login' => $login]);
    }
    if (!sec_rate_limit('parent_login', 15, 300)) {
        sec_log('login.blocked', 'high', $login, ['reason' => 'rate_limit', 'portal' => 'parent']);
        setFlashAndReload('Too many sign-in attempts from this device. Please wait a few minutes.', 'error', '/parent/auth/login', ['login' => $login]);
    }

    // The school office may store several numbers in one field (e.g.
    // "09134881324 / 08164014469"), so an exact match is not enough.
    // Normalise both sides to the last 10 digits before comparing.
    $loginDigits = preg_replace('/\D+/', '', $login);
    if (strlen($loginDigits) > 10 && strpos($loginDigits, '234') === 0) {
        $loginDigits = substr($loginDigits, 3);
    }
    $loginDigits = substr($loginDigits, -10);

    $db->query("SELECT * FROM parents
                WHERE LOWER(TRIM(email)) = LOWER(:l)
                   OR LOWER(TRIM(username)) = LOWER(:l)
                   OR (:digits <> '' AND
                       REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '234', '')
                       LIKE CONCAT('%', :digits, '%'))
                LIMIT 1");
    $db->bind(':l', $login);
    $db->bind(':digits', $loginDigits);
    $parent = $db->single();

    if ($parent && !empty($parent->password) && password_verify($password, $parent->password)) {
        if ($parent->status == 'Active') {
            if (password_needs_rehash($parent->password, PASSWORD_DEFAULT)) {
                try {
                    $db->query("UPDATE parents SET password = :p WHERE id = :id");
                    $db->bind(':p', password_hash($password, PASSWORD_DEFAULT));
                    $db->bind(':id', $parent->id);
                    $db->execute();
                } catch (\Throwable $e) { /* non-fatal */ }
            }

            sec_login_success($login);
            security_session_rotate();

            $_SESSION['parent_id']   = $parent->id;
            $_SESSION['parent_name'] = $parent->full_name;
            $_SESSION['parent_role'] = 'Parent';
            $_SESSION['_role']       = 'parent';

            sec_log('login.success', 'info', $login, ['portal' => 'parent', 'parent_id' => $parent->id]);
            redirect('/parent/dashboard', 'Welcome back, ' . $parent->full_name);
        }
        sec_log('login.suspended', 'medium', $login, ['portal' => 'parent']);
        setFlashAndReload('Your account has been suspended.', 'error', '/parent/auth/login', ['login' => $login]);
    }

    $fail = sec_login_fail($login);
    sec_log('login.failed', 'medium', $login, ['portal' => 'parent', 'attempts' => $fail['attempts'], 'locked' => $fail['locked']]);
    setFlashAndReload('Wrong email or password.', 'error', '/parent/auth/login', ['login' => $login]);
}

$layoutCfg = [
    'page_title'      => 'Parent Portal',
    'brand_subtitle'  => 'Parent Portal',
    'brand_url'       => '/',
    'hero_title_html' => 'Connecting<br>families.',
    'hero_desc'       => 'Sign in to follow your child\'s attendance, report cards, fee ledger, and school communications.',
    'eyebrow'         => 'Parent Portal',
    'panel_title'     => 'Parent Sign In',
    'right_max_width' => 'max-w-[440px]',
    'seo_index'       => false,
];
$t = render_split_page_start($layoutCfg);
?>

<form method="POST" class="space-y-4">
    <?php echo csrf_field(); ?>
    <div>
        <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Email or Phone <span class="text-red-500">*</span></label>
        <input type="text" name="login" placeholder="Email or Phone" required
               value="<?php echo htmlspecialchars($_POST['login'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
               class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
    </div>

    <div>
        <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Password <span class="text-red-500">*</span></label>
        <input type="password" name="password" placeholder="••••••••" required
               class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
    </div>

    <button type="submit"
            class="block w-full text-center py-3.5 rounded-xl bg-brand-blue hover:bg-brand-blue-dark text-[15px] font-semibold transition-colors shadow-sm"
            style="color: <?php echo $t['btn_fg']; ?>;">
        Sign In →
    </button>
</form>

<p class="text-[13.5px] text-[#7a7a7a] text-center mt-5">
    <a href="/" class="text-brand-blue font-semibold hover:underline">← Return to website</a>
</p>

<div class="mt-6 pt-4 border-t border-[#eef0f3] text-center">
    <p class="text-[13px] text-[#7a7a7a] m-0 mb-2">
        First time logging in or yet to get your password?
    </p>
    <a href="/parent/claim" class="inline-flex items-center gap-2 text-[13px] text-brand-blue font-semibold hover:underline">
        <i class="fas fa-key text-xs"></i> Activate Your Parent Account →
    </a>
</div>

<?php render_split_page_end($layoutCfg); ?>
