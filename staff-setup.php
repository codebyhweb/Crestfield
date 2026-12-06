<?php
/**
 * Production entry point for the one-off staff jobs.
 *
 *   /staff-setup?key=<MIGRATE_KEY>              reset ALL staff data, then seed
 *   /staff-setup?key=<MIGRATE_KEY>&email=1      ... then email each teacher
 *   /staff-setup?key=<MIGRATE_KEY>&email=1&dry=1
 *                                               show who would be emailed only
 *   /staff-setup?key=<MIGRATE_KEY>&email=test@example.com
 *                                               send ONE sample message
 *   /staff-setup?key=<MIGRATE_KEY>&seed=1       seed only (no data reset)
 *   /staff-setup?key=<MIGRATE_KEY>&diag=1       check SMTP + config, send nothing
 *
 * WHY A ROOT FILE
 * ---------------
 * `/core/*` is blocked by BOTH `.htaccess` (`RewriteRule ^core/ - [F,L]`) and
 * `router.php` (`~^/core/~`), so `core/reset_staff_and_seed.php` can never be
 * reached from a browser. This file is the only web-accessible door, exactly
 * like `migrate.php`.
 *
 * SAFETY
 * ------
 * - Requires `MIGRATE_KEY` from `.env` (constant-time compare). No key set →
 *   the endpoint is disabled entirely.
 * - Refuses to run the RESET unless `confirm=RESET` is supplied, because it
 *   deletes every staff row.
 * - CLI keeps working:  php staff-setup.php --email
 *
 * REMOVE THIS FILE after the roster is live (or blank MIGRATE_KEY).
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
    echo "403 — staff-setup is DISABLED because MIGRATE_KEY is empty in .env.\n\n";
    echo "Set MIGRATE_KEY to a long random string, then retry with:\n";
    echo "  /staff-setup?key=<MIGRATE_KEY>&confirm=RESET&email=1\n";
    exit;
}

if (!hash_equals($expected, $supplied)) {
    http_response_code(403);
    echo "403 Forbidden — wrong or missing ?key=.\n";
    exit;
}

/* ------------------------------------------------------------------ */
/* Options                                                            */
/* ------------------------------------------------------------------ */
$doReset = $isCli
    ? in_array('--reset', $argv, true)
    : (($_GET['confirm'] ?? '') === 'RESET');

$doSeed  = $isCli
    ? (!in_array('--email', $argv, true))            // CLI default: seed only
    : (isset($_GET['seed']) || isset($_GET['email']) || $doReset);

$emailTo = null;          // null = no email; '' = real send to everyone
$dryRun  = false;
$resend  = false;

if ($isCli) {
    foreach ($argv as $a) {
        if ($a === '--email')   { $emailTo = ''; }
        if ($a === '--dry-run') { $dryRun  = true; }
        if ($a === '--resend')  { $resend  = true; }
        if (str_starts_with($a, '--test=')) { $emailTo = substr($a, 7); }
    }
} else {
    if (isset($_GET['email'])) {
        $emailTo = trim((string) $_GET['email']);

        /*
         * `?email=1` means "send to everyone"; only a real address selects the
         * single-message sample mode.
         */
        if ($emailTo === '1' || $emailTo === '' || $emailTo === 'all') {
            $emailTo = '';
        }
    }
    $dryRun = !empty($_GET['dry']);
    $resend = !empty($_GET['resend']);
}

/* ------------------------------------------------------------------ */
/* Output helpers                                                     */
/* ------------------------------------------------------------------ */
$say = static function (string $line = '') {
    echo $line . "\n";
    @ob_flush();
    @flush();
};

$say("=== OGWNPS staff setup ===");
$say("  mode   : " . ($isCli ? 'CLI' : 'web'));
$say("  reset  : " . ($doReset ? 'YES — all staff data will be deleted' : 'no'));
$say("  seed   : " . ($doSeed ? 'yes' : 'no'));
$say("  email  : " . ($emailTo === null ? 'no' : ($emailTo === '' ? 'yes (all staff)' : "sample → {$emailTo}")));
$say("");

/* ------------------------------------------------------------------ */
/* Run                                                                */
/* ------------------------------------------------------------------ */
try {
    if ($doReset) {
        $say('--- RESET + SEED -------------------------------------------');
        /*
         * core/reset_staff_and_seed.php performs its own SQL backup, deletes all
         * staff data and then requires the seeder.
         */
        require __DIR__ . '/core/reset_staff_and_seed.php';
    } elseif ($doSeed) {
        $say('--- SEED ONLY ----------------------------------------------');
        require __DIR__ . '/core/seed_teachers_2026_11.php';
    }

    if ($emailTo !== null) {
        $say('');
        $say('--- EMAIL --------------------------------------------------');

        /*
         * core/email_staff_credentials.php reads $testTo / $dryRun / $resend
         * from this file's scope (it only parses $argv when they are not
         * already set), so map the web options onto them here.
         */
        $testTo = (string) $emailTo;
        $argv   = [];
        if ($testTo !== '') {
            $argv[] = '--test=' . $testTo;
        }
        if ($dryRun) {
            $argv[] = '--dry-run';
        }

        require __DIR__ . '/core/email_staff_credentials.php';
    }

    $say('');
    $say('=== done ===');
} catch (Throwable $e) {
    $say('');
    $say('!!! FAILED: ' . $e->getMessage());
    $say('    file: ' . $e->getFile() . ':' . $e->getLine());
    if (!$isCli) {
        http_response_code(500);
    }
    exit(1);
}
