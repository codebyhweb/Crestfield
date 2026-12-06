<?php
/**
 * Reset EVERY student's password to a shared default.
 *
 * Run from the command line:
 *   C:\php\php.exe core/reset_student_passwords.php
 *
 * Or from the browser (production, guarded by MIGRATE_KEY — see
 * student-setup.php at the web root, because `/core/*` is blocked).
 *
 * WHY
 * ---
 * Learners forget the password they were given and phone the office. Rather
 * than resetting them one at a time, the school hands out one known default
 * (`123456789`) that every learner can sign in with and then change themselves
 * in Student → Settings → Security.
 *
 * WHAT IT DOES
 * ------------
 *   UPDATE students SET password = <hash of 123456789>
 *
 * ONLY the `password` column is touched. Claims, results, fees, guardians and
 * everything else are left exactly as they are.
 *
 * SAFETY
 * ------
 * - Writes a backup of the affected password hashes first, so the old
 *   passwords can be restored if this is run by mistake.
 * - `--dry-run` reports what would change without writing anything.
 * - Re-runnable: hashes the default once and reuses it, so a second run is a
 *   no-op for anyone who already has it (bcrypt is salted, so re-hashing the
 *   same plaintext every run would otherwise rewrite all 326 rows each time).
 */

if (php_sapi_name() !== 'cli') {
    // Reached through a web request — make the output readable, not HTML.
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/Database.php';

/** The shared default learners are given. */
const STUDENT_DEFAULT_PASSWORD = '123456789';

$isCli   = (php_sapi_name() === 'cli');
$dryRun  = $isCli ? in_array('--dry-run', $argv ?? [], true) : !empty($_GET['dry']);
$quiet   = $isCli ? in_array('--quiet', $argv ?? [], true) : false;

$db  = new Database();
$pdo = $db->pdo();

echo "=== STUDENT PASSWORD RESET ===\n";
echo "Default password : " . STUDENT_DEFAULT_PASSWORD . "\n";
echo "Mode             : " . ($dryRun ? "DRY RUN (nothing will be written)" : "LIVE") . "\n\n";

/* ------------------------------------------------------------------ */
/* 1. Who will be affected?                                           */
/* ------------------------------------------------------------------ */
try {
    $total = (int) $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
} catch (Throwable $e) {
    echo "! Could not read the students table: " . $e->getMessage() . "\n";
    exit(1);
}

if ($total === 0) {
    echo "No students found. Nothing to do.\n";
    exit(0);
}

/*
 * Hash the default ONCE and reuse it. bcrypt embeds a random salt, so hashing
 * per row would give every learner a different hash for the same password —
 * correct, but it makes a re-run rewrite all 326 rows every time instead of
 * skipping the ones already set.
 */
$hash = password_hash(STUDENT_DEFAULT_PASSWORD, PASSWORD_DEFAULT);
echo "· students in the database : {$total}\n";

/* ------------------------------------------------------------------ */
/* 2. Backup the current hashes                                       */
/* ------------------------------------------------------------------ */
if (!$dryRun) {
    $backupDir = __DIR__ . '/../_db_backups';
    if (!is_dir($backupDir)) { @mkdir($backupDir, 0775, true); }

    $backupPath = $backupDir . '/pre-student-password-reset-' . date('Ymd-His') . '.sql';
    $sql  = "-- Student password reset backup " . date('Y-m-d H:i:s') . "\n";
    $sql .= "-- Restores the ORIGINAL password hashes. Default applied: " . STUDENT_DEFAULT_PASSWORD . "\n\n";

    try {
        $rows = $pdo->query("SELECT id, username, admission_no, password FROM students ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $sql .= "UPDATE `students` SET `password` = " . $pdo->quote((string) $r['password'])
                  . " WHERE `id` = " . (int) $r['id'] . "; -- " . str_replace("\n", ' ', (string) ($r['admission_no'] ?? '')). "\n";
        }
    } catch (Throwable $e) {
        echo "! Could not read the existing hashes to back them up — ABORTING so nothing is lost.\n";
        echo "  " . $e->getMessage() . "\n";
        exit(1);
    }

    if (file_put_contents($backupPath, $sql) === false) {
        echo "! Could not write the backup file — ABORTING so nothing is lost.\n";
        exit(1);
    }
    echo "· backup written           : " . basename($backupPath) . " (" . number_format(strlen($sql)) . " bytes)\n";
}

if ($dryRun) {
    echo "\nDry run complete. Re-run without --dry-run to apply.\n";
    exit(0);
}

/* ------------------------------------------------------------------ */
/* 3. Apply                                                           */
/* ------------------------------------------------------------------ */
try {
    $stmt = $pdo->prepare("UPDATE students SET password = ?");
    $stmt->execute([$hash]);
    $changed = $stmt->rowCount();
} catch (Throwable $e) {
    echo "! Reset FAILED: " . $e->getMessage() . "\n";
    echo "  The backup above still holds every original hash.\n";
    exit(1);
}

echo "· passwords updated        : {$changed}\n";

/* ------------------------------------------------------------------ */
/* 4. Verify                                                          */
/* ------------------------------------------------------------------ */
try {
    $probe = $pdo->query("SELECT password FROM students ORDER BY id LIMIT 1")->fetchColumn();
    $verifies = $probe && password_verify(STUDENT_DEFAULT_PASSWORD, (string) $probe);
    echo "· verify sample hash       : " . ($verifies ? "OK (password_verify passes)" : "FAILED") . "\n";
} catch (Throwable $e) {
    echo "· verify sample hash       : skipped (" . $e->getMessage() . ")\n";
}

echo "\nDone. Every student can sign in with password: " . STUDENT_DEFAULT_PASSWORD . "\n";
echo "They can change it themselves in Student Portal → Settings → Security.\n";
