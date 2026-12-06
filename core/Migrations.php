<?php
/**
 * Migration bookkeeping.
 *
 * WHY
 * ---
 * The old runner re-required every file in `core/migrations/` on every visit.
 * PHP migrations are mostly `CREATE TABLE IF NOT EXISTS` so they survived, but
 * a migration containing a plain `ALTER TABLE … ADD COLUMN` or `INSERT` throws
 * "duplicate column"/"duplicate entry" on the second run, and the page still
 * printed a green "Migrations Executed Successfully".
 *
 * WHAT THIS DOES
 * --------------
 * - `migrations` table records every file that ran to completion:
 *     filename (unique), checksum, statements, applied_at, duration_ms.
 * - `migrationRunner()` lists every file, marks each as Pending / Applied /
 *   Changed (checksum differs from what was recorded), and only executes the
 *   ones that have NOT been applied.
 * - A failed migration is NOT recorded, so it retries on the next visit.
 * - `--force` / `?force=1` re-runs applied migrations (for a known-safe re-run).
 * - `--fresh` / `?fresh=1` forgets the history (use with a rebuilt DB).
 *
 * PHP migrations are `require`d; SQL migrations are split into statements.
 * Both receive `$pdo` and `$db` so either can talk to the schema.
 */

if (!function_exists('migration_table_ensure')) {
    /**
     * Create the bookkeeping table if it does not exist.
     */
    function migration_table_ensure(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `migrations` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `filename` VARCHAR(190) NOT NULL,
            `checksum` CHAR(64) NOT NULL DEFAULT '',
            `statements` INT NOT NULL DEFAULT 0,
            `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `duration_ms` INT NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_migration_filename` (`filename`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    }

    /**
     * Every migration already applied, keyed by filename.
     *
     * @return array<string,array{checksum:string,applied_at:string,statements:int,duration_ms:int}>
     */
    function migration_applied(PDO $pdo): array
    {
        $out = [];
        try {
            migration_table_ensure($pdo);
            foreach ($pdo->query("SELECT * FROM `migrations`")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $out[(string) $row['filename']] = [
                    'checksum'    => (string) $row['checksum'],
                    'applied_at'  => (string) $row['applied_at'],
                    'statements'  => (int) $row['statements'],
                    'duration_ms' => (int) $row['duration_ms'],
                ];
            }
        } catch (Throwable $e) {
            // A DB that cannot even hold the table is reported by the caller.
        }
        return $out;
    }

    /**
     * Record one migration as applied (idempotent on filename).
     */
    function migration_record(PDO $pdo, string $filename, string $checksum, int $statements, int $durationMs): void
    {
        migration_table_ensure($pdo);
        $stmt = $pdo->prepare("INSERT INTO `migrations` (`filename`, `checksum`, `statements`, `duration_ms`)
                               VALUES (?, ?, ?, ?)
                               ON DUPLICATE KEY UPDATE
                                 `checksum` = VALUES(`checksum`),
                                 `statements` = VALUES(`statements`),
                                 `duration_ms` = VALUES(`duration_ms`),
                                 `applied_at` = CURRENT_TIMESTAMP");
        $stmt->execute([$filename, $checksum, $statements, $durationMs]);
    }

    /**
     * Inventory every migration file with its current state.
     *
     * state: 'pending' (never ran) | 'applied' (ran, checksum matches)
     *        | 'changed' (ran, but the file was edited afterwards)
     *
     * @return array<int,array{file:string,name:string,type:string,path:string,checksum:string,state:string,applied_at:?string,statements:int,duration_ms:int}>
     */
    function migration_inventory(string $dir, array $applied): array
    {
        $files = [];
        foreach (['php' => '/*.php', 'sql' => '/*.sql'] as $type => $glob) {
            foreach (glob($dir . $glob) ?: [] as $path) {
                $files[basename($path)] = ['path' => $path, 'type' => $type];
            }
        }
        ksort($files, SORT_NATURAL | SORT_FLAG_CASE);

        $out = [];
        foreach ($files as $name => $meta) {
            $checksum = @hash_file('sha256', $meta['path']) ?: '';
            $done     = $applied[$name] ?? null;
            $state    = $done === null
                ? 'pending'
                : ($done['checksum'] !== '' && $checksum !== '' && $done['checksum'] !== $checksum ? 'changed' : 'applied');

            $out[] = [
                'file'        => $name,
                'name'        => basename($meta['path']),
                'type'        => $meta['type'],
                'path'        => $meta['path'],
                'checksum'    => $checksum,
                'state'       => $state,
                'applied_at'  => $done['applied_at'] ?? null,
                'statements'  => $done['statements'] ?? 0,
                'duration_ms' => $done['duration_ms'] ?? 0,
            ];
        }
        return $out;
    }

    /**
     * Run ONE migration file. Returns [ok, statementsOrMessage, durationMs].
     *
     * @return array{0:bool,1:string,2:int}
     */
    function migration_execute(PDO $pdo, array $item, $db = null): array
    {
        $started = microtime(true);
        $count   = 0;

        // Make the connection visible to PHP migration scripts, which expect
        // `$db` (a Database) and often `$pdo`.
        if (!isset($GLOBALS['pdo'])) { $GLOBALS['pdo'] = $pdo; }
        if ($db !== null && !isset($GLOBALS['db'])) { $GLOBALS['db'] = $db; }

        try {
            if ($item['type'] === 'php') {
                // require (not require_once): the runner controls calls, and
                // require_once silently skipped a retry after a failed run.
                $ret = require $item['path'];
                /*
                 * Migrations come in two shapes:
                 *   - script style: the file executes at include time.
                 *   - closure style: `return function (PDO $pdo): void { ... }`.
                 *
                 * The closure MUST be invoked here. Previously it was not, so
                 * every `return function` migration (019, 020, 021, 022, 025,
                 * 026, …) was recorded as "applied" without ever running — the
                 * silent reason `ca4` columns and the `proprietor` role were
                 * missing on production.
                 */
                if (is_callable($ret)) {
                    $ret($pdo);
                }
                $count = 1;
            } else {
                $sql = (string) @file_get_contents($item['path']);
                if (trim($sql) === '') {
                    return [true, 'empty', (int) round((microtime(true) - $started) * 1000)];
                }
                // Comments and statement splitting, without touching `;` inside quotes.
                $sql   = preg_replace('/^\s*--.*$/m', '', $sql);
                $parts = migration_split_sql((string) $sql);
                foreach ($parts as $stmt) {
                    $pdo->exec($stmt);
                    $count++;
                }
            }
        } catch (Throwable $e) {
            $ms = (int) round((microtime(true) - $started) * 1000);
            return [false, $e->getMessage(), $ms];
        }

        return [true, (string) $count, (int) round((microtime(true) - $started) * 1000)];
    }

    /**
     * Split a SQL file into statements, ignoring `;` inside quotes and comments.
     *
     * @return string[]
     */
    function migration_split_sql(string $sql): array
    {
        $out   = [];
        $buf   = '';
        $len   = strlen($sql);
        $quote = null;
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];

            // Inside a quoted string: copy verbatim, honour escapes.
            if ($quote !== null) {
                $buf .= $ch;
                if ($ch === '\\' && $i + 1 < $len) { $buf .= $sql[++$i]; continue; }
                if ($ch === $quote) { $quote = null; }
                continue;
            }

            // Line comment: skip to end of line.
            if ($ch === '-' && $i + 1 < $len && $sql[$i + 1] === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]))) {
                while ($i < $len && $sql[$i] !== "\n") { $i++; }
                $buf .= "\n";
                continue;
            }
            // Block comment: skip to the closing marker.
            if ($ch === '/' && $i + 1 < $len && $sql[$i + 1] === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $i = $end === false ? $len : $end + 1;
                continue;
            }
            // Block-comment style `/*! ... */` (MySQL version guards) — keep the body.
            if ($ch === "'" || $ch === '"' || $ch === '`') { $quote = $ch; $buf .= $ch; continue; }

            if ($ch === ';') {
                $trimmed = trim($buf);
                if ($trimmed !== '') { $out[] = $trimmed; }
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        $trimmed = trim($buf);
        if ($trimmed !== '') { $out[] = $trimmed; }
        return $out;
    }
}
