<?php
/**
 * Email every staff member their portal login details + a welcome message.
 *
 * Run:  C:\php\php.exe core/email_staff_credentials.php
 *
 * Options (optional):
 *   --test=<email>   send ONE sample message to this address only (no staff
 *                    touched, nothing written to the database)
 *   --dry-run        print what WOULD be sent, send nothing
 *   --resend         re-issue a NEW temporary password to staff who have
 *                    already been emailed (tracked in `staff_credential_mail`)
 *
 * HOW PASSWORDS WORK
 * ------------------
 * The seeded accounts share one known password (`Teacher@2026`). Emailing a
 * password that everyone knows is poor practice, so this script:
 *
 *   1. generates a UNIQUE temporary password per teacher,
 *   2. writes its hash to `staff.password` (the plain text exists only long
 *      enough to build the email),
 *   3. emails it,
 *   4. records the send in `staff_credential_mail`.
 *
 * A teacher who never receives the email keeps the password that was on the
 * account before the run, because the hash is only replaced for recipients
 * whose mail was actually accepted.
 *
 * SAFETY
 * ------
 * - One connection per message (this relay closes the session after a
 *   rejection, so reusing a socket across recipients loses mail).
 * - 1 second between sends — cPanel/Exim rate-limits.
 * - Never upserts a new staff row; it only reads existing staff.
 * - Plain-text and HTML alternatives in every message.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Mailer.php';

/*
 * CLI options.
 *
 * `$testTo` / `$dryRun` may already be set by a caller that includes this file
 * (Staff-setup.php maps its web query string onto them), so only read $argv
 * when they are not defined yet.
 */
if (!isset($testTo))  { $testTo = ''; }
if (!isset($dryRun))  { $dryRun = false; }
if (!isset($resend))  { $resend = false; }

$testTo = (string) $testTo;
$dryRun = (bool) $dryRun;
$resend = (bool) $resend;

if (PHP_SAPI === 'cli' && isset($argv) && is_array($argv)) {
    foreach ($argv as $a) {
        if (str_starts_with($a, '--test='))     { $testTo = trim(substr($a, 7)); }
        if ($a === '--dry-run')                 { $dryRun = true; }
        if ($a === '--resend')                  { $resend = true; }
    }
}

$db  = new Database();
$pdo = $db->pdo();

/* ------------------------------------------------------------------ */
/* Ensure the send-log table exists                                  */
/* ------------------------------------------------------------------ */
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS `staff_credential_mail` (
        `staff_id`   INT NOT NULL,
        `email`      VARCHAR(100) NOT NULL,
        `sent_at`    DATETIME NOT NULL,
        `message_id` VARCHAR(120) NULL,
        PRIMARY KEY (`staff_id`),
        KEY `idx_scm_email` (`email`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
);

/* ------------------------------------------------------------------ */
/* School identity + login URL                                        */
/* ------------------------------------------------------------------ */
function cred_setting(PDO $pdo, string $key, string $default): string
{
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1");
        $stmt->execute([$key]);
        $v = $stmt->fetchColumn();
        if (is_string($v) && trim($v) !== '') {
            return trim($v);
        }
    } catch (Throwable $e) {
        // system_settings missing on a lean install.
    }
    return $default;
}

$schoolName  = cred_setting($pdo, 'school_name', (string) env('SCHOOL_NAME', "Oviajul God's Wisdom School"));
$schoolPhone = cred_setting($pdo, 'school_phone', (string) env('SCHOOL_PHONE', ''));
$schoolEmail = cred_setting($pdo, 'school_email', (string) env('SCHOOL_EMAIL', ''));
$schoolMotto = cred_setting($pdo, 'school_motto', (string) env('SCHOOL_MOTTO', 'God gives wisdom we impact lives together'));

/*
 * Login URL. NEVER put a local address in an email — the teacher's mail client
 * would have nowhere to connect.
 *
 * Priority: SCHOOL_URL / SITE_URL (https) → APP_URL (only if non-local) →
 * the known production domain.
 */
$isLocalHost = static function (string $u): bool {
    $u = strtolower($u);
    return $u === ''
        || str_contains($u, 'localhost')
        || str_contains($u, '127.0.0.1')
        || str_contains($u, '0.0.0.0');
};

$baseUrl = '';
foreach (['SCHOOL_URL', 'SITE_URL', 'APP_URL'] as $envKey) {
    $candidate = trim((string) env($envKey, ''));
    if ($candidate !== '' && !$isLocalHost($candidate)) {
        $baseUrl = $candidate;
        break;
    }
}
if ($baseUrl === '') {
    $baseUrl = 'https://oviajulgodswisdomschoollimited.com';
}
$baseUrl  = rtrim($baseUrl, '/');
$loginUrl = $baseUrl . '/staff/auth/login';

echo "=== STAFF CREDENTIAL EMAIL ===\n";
echo "  school  : {$schoolName}\n";
echo "  login   : {$loginUrl}\n";
echo "  from    : " . env('MAIL_FROM_ADDRESS', '(not set)') . "\n";

$mailer = new SmtpMailer();
echo "  smtp    : " . $mailer->describe() . "\n";

if (!$mailer->isConfigured()) {
    echo "\n  ! SMTP is not configured — nothing sent.\n";
    exit(1);
}

/* ------------------------------------------------------------------ */
/* Recipients                                                        */
/* ------------------------------------------------------------------ */
$stmt = $pdo->query(
    "SELECT s.id, s.staff_id, s.first_name, s.last_name, s.username,
            c.email, c.phone
     FROM staff s
     LEFT JOIN staff_contact c ON c.staff_id = s.id
     WHERE s.status = 'Active'
     ORDER BY s.id"
);
$staff = $stmt->fetchAll(PDO::FETCH_ASSOC);

$mailed = [];
if (!$resend) {
    foreach ($pdo->query("SELECT staff_id FROM staff_credential_mail")->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $mailed[(int) $id] = true;
    }
}

echo "  staff   : " . count($staff) . " active\n\n";

/* ------------------------------------------------------------------ */
/* Email bodies                                                      */
/* ------------------------------------------------------------------ */
function cred_text(string $fullName, string $username, string $password, string $loginUrl): string
{
    global $schoolName, $schoolMotto, $schoolPhone, $schoolEmail;

    $lines = [];
    $lines[] = "Dear {$fullName},";
    $lines[] = '';
    $lines[] = "Welcome to {$schoolName}!";
    $lines[] = '';
    $lines[] = "Your staff portal account is ready. Please use the details below to sign in.";
    $lines[] = '';
    $lines[] = '  Login page : ' . $loginUrl;
    $lines[] = '  Username   : ' . $username;
    $lines[] = '  Password   : ' . $password;
    $lines[] = '';
    $lines[] = 'For your security, please change this password the first time you sign in';
    $lines[] = '(Profile -> Settings & Security).';
    $lines[] = '';
    $lines[] = 'What you can do on the portal:';
    $lines[] = '  - View the classes and subjects assigned to you';
    $lines[] = '  - Enter continuous assessment and examination scores';
    $lines[] = '  - Upload lesson notes and assignments';
    $lines[] = '  - Mark daily attendance (class teachers)';
    $lines[] = '  - Read school notices and messages';
    $lines[] = '';
    $lines[] = 'If you have any trouble signing in, please contact the school office.';
    $lines[] = '';
    $lines[] = 'We are glad to have you on the team.';
    $lines[] = '';
    $lines[] = 'Warm regards,';
    $lines[] = $schoolName;
    if ($schoolPhone !== '') { $lines[] = 'Phone: ' . $schoolPhone; }
    if ($schoolEmail !== '') { $lines[] = 'Email: ' . $schoolEmail; }
    $lines[] = $schoolMotto;

    return implode("\n", $lines);
}

function cred_html(string $fullName, string $username, string $password, string $loginUrl): string
{
    global $schoolName, $schoolMotto, $schoolPhone, $schoolEmail;

    $safe = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

    $phone = $schoolPhone !== ''
        ? '<p style="margin:4px 0;font-size:13px;color:#5a6678;">Phone: ' . $safe($schoolPhone) . '</p>'
        : '';
    $email = $schoolEmail !== ''
        ? '<p style="margin:4px 0;font-size:13px;color:#5a6678;">Email: ' . $safe($schoolEmail) . '</p>'
        : '';

    return '<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Welcome to ' . $safe($schoolName) . '</title></head>
<body style="margin:0;padding:0;background:#F4F5F8;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4F5F8;padding:24px 12px;">
    <tr><td align="center">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
             style="max-width:600px;background:#ffffff;border:1px solid #E6E8EC;border-radius:16px;overflow:hidden;font-family:Arial,Helvetica,sans-serif;">
        <tr>
          <td style="background:#006808;padding:22px 28px;">
            <p style="margin:0;color:#ffffff;font-size:19px;font-weight:bold;">' . $safe($schoolName) . '</p>
            <p style="margin:4px 0 0;color:#e7f6ee;font-size:12px;">Staff Portal</p>
          </td>
        </tr>
        <tr>
          <td style="padding:28px;">
            <p style="margin:0 0 14px;font-size:15px;color:#3a4250;">Dear <strong>' . $safe($fullName) . '</strong>,</p>

            <p style="margin:0 0 14px;font-size:14px;color:#5a6678;line-height:1.6;">
              Welcome to <strong>' . $safe($schoolName) . '</strong>. Your staff portal account is ready.
              Please use the details below to sign in.
            </p>

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                   style="background:#f7f8fa;border:1px solid #E6E8EC;border-radius:12px;margin:18px 0;">
              <tr><td style="padding:16px 18px;">
                <p style="margin:0 0 10px;font-size:11px;letter-spacing:.5px;text-transform:uppercase;color:#9aa3b0;font-weight:bold;">Your login details</p>
                <p style="margin:6px 0;font-size:14px;color:#3a4250;">Username:&nbsp;
                  <strong style="font-family:Consolas,monospace;">' . $safe($username) . '</strong></p>
                <p style="margin:6px 0;font-size:14px;color:#3a4250;">Password:&nbsp;
                  <strong style="font-family:Consolas,monospace;">' . $safe($password) . '</strong></p>
              </td></tr>
            </table>

            <p style="margin:0 0 20px;">
              <a href="' . $safe($loginUrl) . '"
                 style="display:inline-block;background:#006808;color:#ffffff;text-decoration:none;
                        font-size:14px;font-weight:bold;padding:12px 22px;border-radius:10px;">
                Sign in to the Staff Portal
              </a>
            </p>

            <p style="margin:0 0 10px;font-size:13px;color:#9aa3b0;">
              Or open this address in your browser:<br>
              <a href="' . $safe($loginUrl) . '" style="color:#006808;">' . $safe($loginUrl) . '</a>
            </p>

            <p style="margin:0 0 16px;font-size:13px;color:#b45309;background:#fdf2e4;border:1px solid #f3e0c4;border-radius:10px;padding:10px 14px;">
              For your security, please change this password the first time you sign in
              (<strong>Profile &rarr; Settings &amp; Security</strong>).
            </p>

            <p style="margin:0 0 8px;font-size:13px;color:#3a4250;font-weight:bold;">What you can do on the portal</p>
            <ul style="margin:0 0 18px;padding-left:20px;font-size:13px;color:#5a6678;line-height:1.8;">
              <li>View the classes and subjects assigned to you</li>
              <li>Enter continuous assessment and examination scores</li>
              <li>Upload lesson notes and assignments</li>
              <li>Mark daily attendance (class teachers)</li>
              <li>Read school notices and messages</li>
            </ul>

            <p style="margin:0 0 18px;font-size:13px;color:#5a6678;line-height:1.6;">
              If you have any trouble signing in, please contact the school office.
            </p>

            <p style="margin:0;font-size:14px;color:#3a4250;">We are glad to have you on the team.</p>
            <p style="margin:16px 0 0;font-size:13px;color:#5a6678;line-height:1.6;">
              Warm regards,<br>
              <strong style="color:#006808;">' . $safe($schoolName) . '</strong>
            </p>
          </td>
        </tr>
        <tr>
          <td style="background:#f7f8fa;border-top:1px solid #E6E8EC;padding:16px 28px;">
            ' . $phone . $email . '
            <p style="margin:8px 0 0;font-size:12px;color:#9aa3b0;font-style:italic;">' . $safe($schoolMotto) . '</p>
          </td>
        </tr>
      </table>
      <p style="max-width:600px;margin:14px auto 0;font-size:11px;color:#9aa3b0;text-align:center;">
        This message contains your login details. Please do not forward it.
      </p>
    </td></tr>
  </table>
</body></html>';
}

/* ------------------------------------------------------------------ */
/* Test mode: one sample message, no staff changes                    */
/* ------------------------------------------------------------------ */
if ($testTo !== '') {
    echo "  TEST MODE → {$testTo}\n";
    $sampleUser = 'firstname.lastname';
    $samplePass = 'Example@1234';
    $r = $mailer->send(
        $testTo,
        'Sample Teacher',
        'Welcome to ' . $schoolName . ' — your staff portal login details',
        cred_html('Sample Teacher', $sampleUser, $samplePass, $loginUrl),
        cred_text('Sample Teacher', $sampleUser, $samplePass, $loginUrl)
    );
    echo "\n  RESULT: " . ($r['ok'] ? 'SENT' : 'FAILED — ' . $r['error']) . "\n";
    foreach ($mailer->transcript as $line) { echo "    {$line}\n"; }
    exit($r['ok'] ? 0 : 1);
}

/* ------------------------------------------------------------------ */
/* Real run                                                          */
/* ------------------------------------------------------------------ */
$sent = 0;
$skipped = 0;
$failed = 0;

foreach ($staff as $s) {
    $id       = (int) $s['id'];
    $email    = trim((string) ($s['email'] ?? ''));
    $username = trim((string) ($s['username'] ?? ''));
    $fullName = trim(($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? ''));

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        printf("  - %-26s SKIP (no valid email)\n", $fullName);
        $skipped++;
        continue;
    }

    if (!$resend && isset($mailed[$id])) {
        printf("  - %-26s SKIP (already emailed, use --resend)\n", $fullName);
        $skipped++;
        continue;
    }

    /* Unique temporary password, readable but not guessable. */
    $password = 'OGW-' . strtoupper(bin2hex(random_bytes(3))) . '-' . rand(1000, 9999);

    if ($dryRun) {
        printf("  ~ %-26s %-34s would email\n", $fullName, $email);
        $sent++;
        continue;
    }

    /* Remember the old hash so an undelivered address keeps its password. */
    $oldHashStmt = $pdo->prepare("SELECT password FROM staff WHERE id = ?");
    $oldHashStmt->execute([$id]);
    $oldHash = (string) $oldHashStmt->fetchColumn();

    $newHash = password_hash($password, PASSWORD_DEFAULT);

    $upd = $pdo->prepare("UPDATE staff SET password = ? WHERE id = ?");
    $upd->execute([$newHash, $id]);

    $subject = 'Welcome to ' . $schoolName . ' — your staff portal login details';
    $result  = $mailer->send(
        $email,
        $fullName,
        $subject,
        cred_html($fullName, $username, $password, $loginUrl),
        cred_text($fullName, $username, $password, $loginUrl)
    );

    if ($result['ok']) {
        $pdo->prepare(
            "INSERT INTO staff_credential_mail (staff_id, email, sent_at)
             VALUES (?, ?, NOW())
             ON DUPLICATE KEY UPDATE email = VALUES(email), sent_at = VALUES(sent_at)"
        )->execute([$id, $email]);

        printf("  + %-26s %-34s SENT\n", $fullName, $email);
        $sent++;
    } else {
        /* Roll the password back — the teacher never saw the new one. */
        $pdo->prepare("UPDATE staff SET password = ? WHERE id = ?")->execute([$oldHash, $id]);

        printf("  ! %-26s %-34s FAILED: %s\n", $fullName, $email, $result['error']);
        $failed++;
    }

    sleep(1); // Be gentle with the relay.
}

echo "\n  sent: {$sent}   skipped: {$skipped}   failed: {$failed}\n";
if (!$dryRun && $sent > 0) {
    echo "  · the new passwords are now active; each teacher must change theirs on first login\n";
}
