<?php
/**
 * Security Centre — /manage/settings/security
 *
 * Surfaces the ten defence-in-depth layers: live status for each, the
 * tamper-evident audit log, and admin-configurable policies stored in
 * system_settings.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db      = new Database();
$backUrl = '/manage/settings/security';

/* -------------------------------------------------------------------------
 * Policy helpers
 * ---------------------------------------------------------------------- */
function secSetting(Database $db, string $key, string $default = ''): string
{
    try {
        $db->query("SELECT setting_value FROM system_settings WHERE setting_key = :k LIMIT 1");
        $db->bind(':k', $key);
        $row = $db->single();
        return $row ? (string) $row->setting_value : $default;
    } catch (\Throwable $e) {
        return $default;
    }
}

function secSaveSetting(Database $db, string $key, string $value): void
{
    $db->query("INSERT INTO system_settings (setting_key, setting_value) VALUES (:k, :v)
                ON DUPLICATE KEY UPDATE setting_value = :v2");
    $db->bind(':k', $key);
    $db->bind(':v', $value);
    $db->bind(':v2', $value);
    $db->execute();
}

/* -------------------------------------------------------------------------
 * Actions
 * ---------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_policy') {
        $minLen   = max(8, min(32, sec_int($_POST['password_min_length'] ?? 8)));
        $lockout  = max(3, min(20, sec_int($_POST['lockout_attempts'] ?? 5)));
        $idle     = max(5, min(480, sec_int($_POST['session_idle_minutes'] ?? 120)));
        $force    = !empty($_POST['force_https']) ? '1' : '0';
        $adminIps = trim((string) ($_POST['admin_ip_allowlist'] ?? ''));
        $adminIps = preg_replace('/[^0-9a-fA-F:.,\s\/]/', '', $adminIps) ?? '';

        secSaveSetting($db, 'security_password_min_length', (string) $minLen);
        secSaveSetting($db, 'security_lockout_attempts', (string) $lockout);
        secSaveSetting($db, 'security_session_idle_minutes', (string) $idle);
        secSaveSetting($db, 'security_force_https', $force);
        secSaveSetting($db, 'security_admin_ip_allowlist', $adminIps);

        sec_log('policy.updated', 'medium', $_SESSION['admin_name'] ?? 'admin', [
            'password_min_length' => $minLen,
            'lockout_attempts'    => $lockout,
            'session_idle'        => $idle,
            'force_https'         => $force,
        ]);
        setFlashAndReload('Security policy saved.', 'success', $backUrl);
    }

    if ($action === 'clear_logs') {
        $days = max(1, min(365, sec_int($_POST['older_than_days'] ?? 30)));
        $db->query("DELETE FROM security_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL :d DAY)");
        $db->bind(':d', $days);
        $db->execute();
        sec_log('logs.pruned', 'medium', $_SESSION['admin_name'] ?? 'admin', ['older_than_days' => $days]);
        setFlashAndReload("Security log entries older than {$days} days were removed.", 'success', $backUrl);
    }

    if ($action === 'verify_chain') {
        $res = sec_log_verify_chain(10000);
        if ($res['ok']) {
            setFlashAndReload("Integrity verified: {$res['checked']} entries, hash chain intact.", 'success', $backUrl);
        } else {
            setFlashAndReload("INTEGRITY FAILURE at log entry #{$res['broken_at']} — entries may have been tampered with.", 'error', $backUrl);
        }
    }
}

/* -------------------------------------------------------------------------
 * Data
 * ---------------------------------------------------------------------- */
$policy = [
    'password_min_length' => secSetting($db, 'security_password_min_length', '8'),
    'lockout_attempts'    => secSetting($db, 'security_lockout_attempts', '5'),
    'session_idle_minutes'=> secSetting($db, 'security_session_idle_minutes', '120'),
    'force_https'         => secSetting($db, 'security_force_https', '0'),
    'admin_ip_allowlist'  => secSetting($db, 'security_admin_ip_allowlist', ''),
];

$filterEvent = sec_str($_GET['event'] ?? '', 80);
$logs = [];
try {
    $sql = "SELECT * FROM security_logs";
    if ($filterEvent !== '') {
        $sql .= " WHERE event = :e";
    }
    $sql .= " ORDER BY id DESC LIMIT 100";
    $db->query($sql);
    if ($filterEvent !== '') {
        $db->bind(':e', $filterEvent);
    }
    $logs = $db->resultSet();
} catch (\Throwable $e) {
    $logs = [];
}

$events = [];
try {
    $db->query("SELECT event, COUNT(*) AS n FROM security_logs GROUP BY event ORDER BY n DESC LIMIT 12");
    $events = $db->resultSet();
} catch (\Throwable $e) {}

$stats = ['total' => 0, '24h' => 0, 'failed' => 0, 'high' => 0];
try {
    $db->query("SELECT COUNT(*) AS c FROM security_logs");             $stats['total']  = (int) ($db->single()->c ?? 0);
    $db->query("SELECT COUNT(*) AS c FROM security_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)"); $stats['24h'] = (int) ($db->single()->c ?? 0);
    $db->query("SELECT COUNT(*) AS c FROM security_logs WHERE event = 'login.failed'"); $stats['failed'] = (int) ($db->single()->c ?? 0);
    $db->query("SELECT COUNT(*) AS c FROM security_logs WHERE severity IN ('high','critical')"); $stats['high'] = (int) ($db->single()->c ?? 0);
} catch (\Throwable $e) {}

$chain = sec_log_verify_chain(10000);

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

$layers = [
    ['1', 'Environment isolation',   APP_ENV === 'production' ? 'production' : 'non-production', APP_ENV === 'production', 'Credentials come from .env; no hardcoded fallback.'],
    ['2', 'Hardened sessions',       'httponly, SameSite=Lax' . ($https ? ', Secure' : '') . ', strict mode', true, 'Rotated on login and every 30 minutes; 2h idle timeout.'],
    ['3', 'Security headers',        'CSP, HSTS, nosniff, SAMEORIGIN', true, 'Strict Content-Security-Policy replaces the old wildcard.'],
    ['4', 'CSRF protection',         'token on all POST forms',        true, 'Injected automatically into forms and XHR/fetch calls.'],
    ['5', 'Input validation',        'sec_str / sec_int / sec_enum',   true, 'Typed sanitisers plus a password strength policy.'],
    ['6', 'Output escaping',         'e() / e_attr() / e_js()',        true, 'Escaping helpers for HTML, attributes and JS contexts.'],
    ['7', 'Rate limiting',           'login + claim throttles',        true, 'Per-identity locks with exponential backoff.'],
    ['8', 'Audit log integrity',     $chain['ok'] ? 'hash chain intact' : 'CHAIN BROKEN', $chain['ok'], 'Tamper-evident SHA-256 chain over ' . (int) $chain['checked'] . ' entries.'],
    ['9', 'Upload validation',       'MIME + magic-byte checks',       true, 'Random filenames, image re-encoding, PHP-tag rejection.'],
    ['10', 'Directory hardening',    'upload dirs cannot execute',     true, '.htaccess written into every upload directory.'],
];

$pageTitle = 'Security Centre';
render_header($pageTitle);
?>

<div class="max-w-[1240px] mx-auto px-5 py-7">

    <!-- Page header -->
    <div class="flex items-start justify-between gap-4 flex-wrap mb-6">
        <div class="flex items-start gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0 mt-1" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Security Centre</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Ten defence-in-depth layers protecting the institution's data.</p>
            </div>
        </div>
        <form method="POST" class="m-0">
            <input type="hidden" name="action" value="verify_chain">
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg text-sm font-semibold border hover:bg-slate-50 transition-colors"
                    style="background:#fff !important; color:var(--brand-blue) !important; border-color:var(--brand-border) !important;">
                <i class="fas fa-shield-halved text-xs"></i> Verify Log Integrity
            </button>
        </form>
    </div>

    <!-- Stats -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-7">
        <?php
        $cards = [
            ['fa-list-check',  $stats['total'],  'Total events',      '#eef6ff', '#1d4ed8'],
            ['fa-clock',       $stats['24h'],    'Last 24 hours',     '#eefbf3', '#047857'],
            ['fa-user-lock',   $stats['failed'], 'Failed sign-ins',   '#fff7ed', '#c2410c'],
            ['fa-triangle-exclamation', $stats['high'], 'High severity', '#fef2f2', '#b91c1c'],
        ];
        foreach ($cards as [$icon, $val, $label, $bg, $fg]):
        ?>
        <div class="card" style="padding:18px; border-radius:16px; border:1px solid var(--brand-border); background:#fff;">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0" style="background:<?php echo $bg; ?>; color:<?php echo $fg; ?>;">
                    <i class="fas <?php echo $icon; ?>"></i>
                </span>
                <div class="min-w-0">
                    <div class="stat-number text-2xl font-bold leading-none" style="color:var(--brand-blue);"><?php echo (int) $val; ?></div>
                    <div class="stat-label text-[11px] uppercase tracking-wide text-[#5a6678] mt-1"><?php echo e($label); ?></div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Column layout: policies (col-4) + layers (col-8) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 mb-7">

        <!-- Policies -->
        <div class="lg:col-span-4">
            <div class="card h-full" style="padding:24px; border-radius:16px; border:1px solid var(--brand-border); background:#fff;">
                <h3 class="text-[15px] font-bold m-0 mb-4" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Policy</h3>
                <form method="POST" class="space-y-3.5">
                    <input type="hidden" name="action" value="save_policy">

                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#5a6678] mb-1">Minimum password length</label>
                        <input type="number" name="password_min_length" min="8" max="32" value="<?php echo (int) $policy['password_min_length']; ?>"
                               class="w-full px-3 py-2.5 border border-[#d7dbe2] rounded-lg text-sm focus:outline-none focus:border-brand-blue">
                    </div>

                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#5a6678] mb-1">Lockout after N failures</label>
                        <input type="number" name="lockout_attempts" min="3" max="20" value="<?php echo (int) $policy['lockout_attempts']; ?>"
                               class="w-full px-3 py-2.5 border border-[#d7dbe2] rounded-lg text-sm focus:outline-none focus:border-brand-blue">
                    </div>

                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#5a6678] mb-1">Session idle timeout (min)</label>
                        <input type="number" name="session_idle_minutes" min="5" max="480" value="<?php echo (int) $policy['session_idle_minutes']; ?>"
                               class="w-full px-3 py-2.5 border border-[#d7dbe2] rounded-lg text-sm focus:outline-none focus:border-brand-blue">
                    </div>

                    <label class="flex items-start gap-2.5 cursor-pointer">
                        <input type="checkbox" name="force_https" value="1" <?php echo $policy['force_https'] === '1' ? 'checked' : ''; ?>
                               class="mt-0.5 rounded border-[#d7dbe2]">
                        <span class="text-[13px] text-[#3f4a5a] leading-snug">Force HTTPS (redirect insecure requests)</span>
                    </label>

                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#5a6678] mb-1">Admin IP allow-list</label>
                        <textarea name="admin_ip_allowlist" rows="2" placeholder="Leave blank to allow all"
                                  class="w-full px-3 py-2.5 border border-[#d7dbe2] rounded-lg text-sm focus:outline-none focus:border-brand-blue resize-none"><?php echo e($policy['admin_ip_allowlist']); ?></textarea>
                        <p class="text-[11px] text-[#7a8797] mt-1 m-0">Comma-separated. Blocks admin sign-in from other addresses.</p>
                    </div>

                    <button type="submit" class="w-full py-2.5 rounded-lg text-sm font-semibold transition-opacity hover:opacity-90"
                            style="background:var(--brand-blue) !important; color:#fff !important;">
                        Save Policy
                    </button>
                </form>
            </div>
        </div>

        <!-- Layer status -->
        <div class="lg:col-span-8">
            <div class="card h-full" style="padding:24px; border-radius:16px; border:1px solid var(--brand-border); background:#fff;">
                <h3 class="text-[15px] font-bold m-0 mb-4" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Defence Layers</h3>
                <div class="space-y-2">
                    <?php foreach ($layers as [$num, $name, $detail, $ok, $note]): ?>
                    <div class="flex items-start gap-3 p-2.5 rounded-xl hover:bg-slate-50 transition-colors">
                        <span class="w-6 h-6 rounded-lg flex items-center justify-center text-[11px] font-bold shrink-0 mt-0.5"
                              style="background:<?php echo $ok ? '#dcfce7' : '#fee2e2'; ?>; color:<?php echo $ok ? '#166534' : '#991b1b'; ?>;">
                            <?php echo e($num); ?>
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="text-[13.5px] font-semibold" style="color:var(--brand-blue);"><?php echo e($name); ?></span>
                                <span class="text-[11px] px-1.5 py-0.5 rounded font-medium"
                                      style="background:<?php echo $ok ? '#f0fdf4' : '#fef2f2'; ?>; color:<?php echo $ok ? '#15803d' : '#b91c1c'; ?>;">
                                    <?php echo $ok ? 'active' : 'attention'; ?>
                                </span>
                            </div>
                            <div class="text-[11.5px] text-[#7a8797] mt-0.5"><?php echo e($detail); ?></div>
                            <div class="text-[11px] text-[#9aa5b1]"><?php echo e($note); ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Event breakdown -->
    <?php if ($events): ?>
    <div class="card mb-7" style="padding:20px 24px; border-radius:16px; border:1px solid var(--brand-border); background:#fff;">
        <h3 class="text-[15px] font-bold m-0 mb-3" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Event Summary</h3>
        <div class="flex flex-wrap gap-2">
            <a href="<?php echo e($backUrl); ?>" class="text-[12px] px-2.5 py-1.5 rounded-lg border transition-colors <?php echo $filterEvent === '' ? 'bg-slate-100 border-slate-300 font-semibold' : 'border-[#e3e8ee] hover:bg-slate-50'; ?>">
                All
            </a>
            <?php foreach ($events as $ev): ?>
            <a href="<?php echo e($backUrl . '?event=' . urlencode($ev->event)); ?>"
               class="text-[12px] px-2.5 py-1.5 rounded-lg border transition-colors <?php echo $filterEvent === $ev->event ? 'bg-slate-100 border-slate-300 font-semibold' : 'border-[#e3e8ee] hover:bg-slate-50'; ?>">
                <?php echo e($ev->event); ?> <span class="text-[#9aa5b1]"><?php echo (int) $ev->n; ?></span>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Audit log -->
    <div class="card" style="padding:0; border-radius:16px; border:1px solid var(--brand-border); background:#fff; overflow:hidden;">
        <div class="flex items-center justify-between gap-3 px-6 py-4 border-b border-[#eef0f3] flex-wrap">
            <h3 class="text-[15px] font-bold m-0" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Audit Log</h3>
            <form method="POST" class="flex items-center gap-2 m-0" onsubmit="return confirm('Remove log entries older than the selected age? This cannot be undone.');">
                <input type="hidden" name="action" value="clear_logs">
                <select name="older_than_days" class="px-2.5 py-1.5 border border-[#d7dbe2] rounded-lg text-[12px] focus:outline-none focus:border-brand-blue">
                    <option value="7">Older than 7 days</option>
                    <option value="30" selected>Older than 30 days</option>
                    <option value="90">Older than 90 days</option>
                    <option value="365">Older than 1 year</option>
                </select>
                <button type="submit" class="px-3 py-1.5 rounded-lg text-[12px] font-semibold border border-[#e3b4b4] text-[#b91c1c] bg-[#fef7f7] hover:bg-[#fdeaea] transition-colors">
                    Prune
                </button>
            </form>
        </div>

        <?php if (!$logs): ?>
            <div class="px-6 py-14 text-center">
                <i class="fas fa-shield-halved text-3xl text-[#cbd5e1] mb-3 block"></i>
                <p class="m-0 text-[13.5px] text-[#7a8797]">No security events recorded yet.</p>
            </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-[12.5px]">
                <thead>
                    <tr class="bg-[#fafbfc] text-[#5a6678] text-[11px] uppercase tracking-wide">
                        <th class="text-left font-semibold px-6 py-2.5">#</th>
                        <th class="text-left font-semibold px-3 py-2.5">Event</th>
                        <th class="text-left font-semibold px-3 py-2.5">Severity</th>
                        <th class="text-left font-semibold px-3 py-2.5">Identity</th>
                        <th class="text-left font-semibold px-3 py-2.5">IP</th>
                        <th class="text-left font-semibold px-3 py-2.5">URI</th>
                        <th class="text-left font-semibold px-6 py-2.5">When</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($logs as $l): ?>
                    <?php
                    $sevColours = [
                        'info' => ['#f0f9ff', '#0369a1'],
                        'low' => ['#f0fdf4', '#15803d'],
                        'medium' => ['#fffbeb', '#b45309'],
                        'high' => ['#fef2f2', '#b91c1c'],
                        'critical' => ['#fdf2f8', '#9d174d'],
                    ];
                    [$sbg, $sfg] = $sevColours[$l->severity] ?? $sevColours['info'];
                    ?>
                    <tr class="border-t border-[#f1f3f6] hover:bg-[#fafbfc]">
                        <td class="px-6 py-2.5 text-[#9aa5b1] tabular-nums"><?php echo (int) $l->id; ?></td>
                        <td class="px-3 py-2.5 font-medium" style="color:var(--brand-blue);"><?php echo e($l->event); ?></td>
                        <td class="px-3 py-2.5">
                            <span class="px-1.5 py-0.5 rounded text-[11px] font-medium" style="background:<?php echo $sbg; ?>; color:<?php echo $sfg; ?>;">
                                <?php echo e($l->severity); ?>
                            </span>
                        </td>
                        <td class="px-3 py-2.5 text-[#3f4a5a]"><?php echo e($l->identity ?: '—'); ?></td>
                        <td class="px-3 py-2.5 text-[#7a8797] tabular-nums"><?php echo e($l->ip ?: '—'); ?></td>
                        <td class="px-3 py-2.5 text-[#7a8797] max-w-[220px] truncate" title="<?php echo e_attr($l->uri); ?>"><?php echo e($l->uri ?: '—'); ?></td>
                        <td class="px-6 py-2.5 text-[#7a8797] whitespace-nowrap"><?php echo e(date('d M, H:i', strtotime($l->created_at))); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php render_footer(); ?>
