<?php
/**
 * Migration: give every URL-addressable table a `uuid` column.
 *
 * Run via: php core/migrate.php   (or /migrate?key=... on the server)
 *
 * WHY
 * ---
 * Portal URLs identify records by uuid, not by the auto-increment id, so that
 * URLs are not enumerable (a parent cannot walk /parent/child/2, /3, /4 …) and
 * so ids never leak the enrolment count. These six tables were the only ones
 * still missing the column:
 *
 *   parents, assignments, student_fees_ledger, announcements,
 *   material_submissions, messages
 *
 * WHAT THIS DOES
 * --------------
 *   1. ALTER TABLE … ADD COLUMN uuid CHAR(36) NULL        (idempotent)
 *   2. Backfill a random uuid for every existing row
 *   3. ALTER … MODIFY uuid CHAR(36) NOT NULL              (only after backfill)
 *   4. Add UNIQUE KEY … (uuid)
 *
 * Idempotent: re-running adds/backfills/fails nothing.
 *
 * NB: every INSERT into these tables must now supply a uuid. Use
 *     `bin2hex(random_bytes(18))` — see app_uuid() in core/functions.php.
 */

require_once __DIR__ . '/../Database.php';

$uuidDb = new Database();
$pdo    = $uuidDb->pdo();

$tables = [
    'parents',
    'assignments',
    'student_fees_ledger',
    'announcements',
    'material_submissions',
    'messages',
];

/** RFC-4122 v4 uuid. */
function uuid_mig_v4(): string
{
    $d = random_bytes(16);
    $d[6] = chr((ord($d[6]) & 0x0f) | 0x40);
    $d[8] = chr((ord($d[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
}

echo "  · ensuring uuid columns...\n";

foreach ($tables as $table) {
    try {
        $exists = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table))->fetchAll();
        if (!$exists) {
            echo "  - {$table}: table not present, skipped\n";
            continue;
        }

        $cols = [];
        foreach ($pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $cols[$c['Field']] = $c;
        }

        /* 1. add the column ------------------------------------------------ */
        if (!isset($cols['uuid'])) {
            $pdo->exec("ALTER TABLE `$table` ADD COLUMN `uuid` CHAR(36) NULL DEFAULT NULL");
            echo "  + {$table}.uuid added\n";
        } else {
            echo "  = {$table}.uuid already present\n";
        }

        /* 2. backfill ------------------------------------------------------ */
        $missing = (int) $pdo->query("SELECT COUNT(*) FROM `$table` WHERE uuid IS NULL OR uuid = ''")->fetchColumn();
        if ($missing > 0) {
            $sel = $pdo->query("SELECT id FROM `$table` WHERE uuid IS NULL OR uuid = ''")->fetchAll(PDO::FETCH_COLUMN);
            $upd = $pdo->prepare("UPDATE `$table` SET uuid = ? WHERE id = ?");
            $pdo->beginTransaction();
            foreach ($sel as $id) {
                $upd->execute([uuid_mig_v4(), $id]);
            }
            $pdo->commit();
            echo "  + {$table}: backfilled {$missing} uuid(s)\n";
        }

        /* 3. make NOT NULL (only when every row has one) -------------------- */
        $stillNull = (int) $pdo->query("SELECT COUNT(*) FROM `$table` WHERE uuid IS NULL OR uuid = ''")->fetchColumn();
        if ($stillNull === 0) {
            try {
                $pdo->exec("ALTER TABLE `$table` MODIFY COLUMN `uuid` CHAR(36) NOT NULL");
            } catch (Throwable $e) {
                // Already NOT NULL, or a duplicate blocks it — reported below.
            }
        } else {
            echo "  ! {$table}: {$stillNull} row(s) still without a uuid — left nullable\n";
        }

        /* 4. unique index -------------------------------------------------- */
        $idx = [];
        foreach ($pdo->query("SHOW INDEX FROM `$table`")->fetchAll(PDO::FETCH_ASSOC) as $ix) {
            $idx[$ix['Key_name']] = true;
        }
        if (!isset($idx['uuid'])) {
            try {
                $pdo->exec("ALTER TABLE `$table` ADD UNIQUE KEY `uuid` (`uuid`)");
                echo "  + {$table}: unique key on uuid\n";
            } catch (Throwable $e) {
                echo "  ! {$table}: could not add unique key: " . $e->getMessage() . "\n";
            }
        }
    } catch (Throwable $e) {
        echo "  ! {$table}: " . $e->getMessage() . "\n";
    }
}

/* --- report ------------------------------------------------------------- */
echo "  · verification:\n";
$bad = 0;
foreach ($tables as $table) {
    try {
        $total = (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        $withU = (int) $pdo->query("SELECT COUNT(uuid) FROM `$table`")->fetchColumn();
        $dupes = (int) $pdo->query("SELECT COUNT(*) FROM (SELECT uuid FROM `$table` GROUP BY uuid HAVING COUNT(*) > 1) x")->fetchColumn();
        printf("    %-24s %d/%d uuid, %d duplicate(s)\n", $table, $withU, $total, $dupes);
        if ($withU !== $total || $dupes > 0) { $bad++; }
    } catch (Throwable $e) {
        echo "    {$table}: " . $e->getMessage() . "\n";
        $bad++;
    }
}

echo $bad === 0 ? "  done: every row has a unique uuid\n" : "  done with {$bad} issue(s)\n";
