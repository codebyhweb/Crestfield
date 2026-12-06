<?php
/**
 * Migration: turn OFF every free-result exemption.
 *
 * Run via: /migrate?key=<MIGRATE_KEY>  (or: php core/migrate.php)
 *
 * WHY
 * ---
 * Result viewing is a PAID feature. When `result_check_enabled` is on, EVERY
 * learner must buy a scratch card. Older installs could mark a class (or a
 * legacy assessment level) as "free results"; that let whole classes skip
 * payment. Access is now enforced in `core/Wallet.php::freeCheckAllowed()`
 * (always false), and this migration clears the stale flags so the stored data
 * matches the rule and no admin screen shows a misleading "Free" badge.
 *
 * Idempotent: it only ever sets the flags to 0.
 */

return function (PDO $pdo): void {
    $cleared = 0;

    // 1. Per-class exemption (migration 018).
    try {
        $cleared += $pdo->exec("UPDATE `classes` SET `free_result_check` = 0 WHERE `free_result_check` <> 0");
        echo "  classes.free_result_check cleared: {$cleared} row(s)\n";
    } catch (Throwable $e) {
        echo "  classes.free_result_check: " . $e->getMessage() . "\n";
    }

    // 2. Legacy per-level exemption (migration 016).
    try {
        $n = $pdo->exec("UPDATE `assessment_levels` SET `free_result_check` = 0 WHERE `free_result_check` <> 0");
        echo "  assessment_levels.free_result_check cleared: {$n} row(s)\n";
    } catch (Throwable $e) {
        echo "  assessment_levels.free_result_check: " . $e->getMessage() . "\n";
    }
};
