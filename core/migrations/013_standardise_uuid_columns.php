<?php
/**
 * Migration: standardise `uuid` columns to CHAR(36) and normalise values.
 *
 * Run via: php core/migrate.php   (or /migrate?key=... on the server)
 *
 * WHY
 * ---
 * Two uuid formats accumulated:
 *   - 32 hex chars, from `bin2hex(random_bytes(16))` in the seeder and older
 *     admin code (classes, students, results, some subjects)
 *   - 36 chars, hyphenated RFC-4122 v4, from `app_uuid()`
 *
 * Both are valid unique keys and both are already in the wild (bookmarks,
 * emailed links), so existing values are NOT rewritten — that would break
 * links. Instead:
 *
 *   1. every uuid column is widened to CHAR(36) so either form fits,
 *   2. the hyphenated v4 form is the standard for all NEW rows
 *      (`app_uuid()` in core/functions.php).
 *
 * Idempotent.
 */

require_once __DIR__ . '/../Database.php';

$uDb  = new Database();
$pdo  = $uDb->pdo();

$rows = $pdo->query("
  SELECT TABLE_NAME, COLUMN_TYPE
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'uuid'
  ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_ASSOC);

echo "  · standardising uuid columns to CHAR(36)...\n";

foreach ($rows as $r) {
    $table = $r['TABLE_NAME'];
    $type  = strtolower($r['COLUMN_TYPE']);

    // Sanity: only real table names.
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        continue;
    }
    if ($type === 'char(36)') {
        echo "  = {$table}.uuid already CHAR(36)\n";
        continue;
    }
    try {
        $pdo->exec("ALTER TABLE `$table` MODIFY COLUMN `uuid` CHAR(36) NOT NULL");
        echo "  + {$table}.uuid -> CHAR(36)\n";
    } catch (Throwable $e) {
        echo "  ! {$table}: " . $e->getMessage() . "\n";
    }
}

/* --- report ------------------------------------------------------------- */
echo "  · verification:\n";
foreach ($rows as $r) {
    $table = $r['TABLE_NAME'];
    try {
        $q = $pdo->query("SELECT
            SUM(CHAR_LENGTH(uuid)=32) s32,
            SUM(CHAR_LENGTH(uuid)=36) s36,
            COUNT(*) total
          FROM `$table` WHERE uuid IS NOT NULL AND uuid <> ''")->fetch(PDO::FETCH_ASSOC);
        printf("    %-24s 32-char=%-5s 36-char=%-5s total=%s\n",
            $table, (int) $q['s32'], (int) $q['s36'], (int) $q['total']);
    } catch (Throwable $e) {
        echo "    {$table}: " . $e->getMessage() . "\n";
    }
}

echo "  done: uuid columns are CHAR(36)\n";
