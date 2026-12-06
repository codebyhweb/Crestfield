<?php
/**
 * Production entry point for the one-off student password reset.
 *
 *   /student-setup?key=<MIGRATE_KEY>&confirm=RESET   reset every student to 123456789
 *   /student-setup?key=<MIGRATE_KEY>&dry=1          report only, write nothing
 *
 * WHY A ROOT FILE
 * ---------------
 * `/core/*` is blocked by BOTH `.htaccess` (`RewriteRule ^core/ - [F,L]`) and
 * `router.php` (`~^/core/~`), so `core/reset_student_passwords.php` can never
 * be reached from a browser. This file is the only web-accessible door, exactly
 * like `migrate.php` and `staff-setup.php`.
 *
 * SAFETY
 * ------
 * - Requires `MIGRATE_KEY` from `.env` (constant-time compare). No key set →
 *   the endpoint is disabled entirely.
 * - Refuses to run unless `confirm=RESET` is supplied, because it overwrites
 *   every learner's password.
 * - Backs up the original hashes before writing (see the core script).
 * - CLI keeps working:  php student-setup.php --dry-run
 *
 * REMOVE THIS FILE after the reset is done (or blank MIGRATE_KEY).
 */

$isCli = (php_sapi_name() === 'cli');

require_once __DIR__ . '/core/config.php';

if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
}

/* ------------------------------------------------------------------ */
/* Guard                                                              */
/* ------------------------------------------------------------------ */
$expected = (string) env('MIGRATE_KEY', '');
$supplied = $isCli ? $expected : (string) ($_GET['key'] ?? '');

if ($expected === '') {
    http_response_code(403);
    echo "403 — student-setup is DISABLED because MIGRATE_KEY is empty in .env.\n\n";
    echo "Set MIGRATE_KEY to a long random string, then retry with:\n";
    echo "  /student-setup?key=<MIGRATE_KEY>&confirm=RESET\n";
    exit;
}

if (!hash_equals($expected, $supplied)) {
    http_response_code(403);
    echo "403 Forbidden — wrong or missing ?key=.\n";
    exit;
}

$dryRun  = $isCli ? in_array('--dry-run', $argv ?? [], true) : !empty($_GET['dry']);
$confirm = $isCli ? true : (string) ($_GET['confirm'] ?? '');

if (!$dryRun && $confirm !== 'RESET') {
    http_response_code(400);
    echo "400 — this will overwrite the password of EVERY student.\n\n";
    echo "Preview what would happen:\n";
    echo "  /student-setup?key=<MIGRATE_KEY>&dry=1\n\n";
    echo "Then apply it with:\n";
    echo "  /student-setup?key=<MIGRATE_KEY>&confirm=RESET\n";
    exit;
}

/*
 * Hand the flags to the core script through $_GET / $argv so the two entry
 * points share exactly one implementation.
 */
if (!$isCli) {
    $_GET['dry'] = $dryRun ? '1' : '';
}

require __DIR__ . '/core/reset_student_passwords.php';
