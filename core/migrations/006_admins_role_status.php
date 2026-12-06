<?php
/**
 * Migration: Administrator role & status columns
 *
 * Run via: php core/migrate.php   (or open /migrate?key=<MIGRATE_KEY>)
 *
 * WHY
 * ---
 * `admins` is the login store for the MANAGE portal. `staff` is a completely
 * separate login store for the STAFF portal. They share no rows and no columns.
 *
 * Some deployments created `admins` with only:
 *     id, uuid, username, password, full_name, email, created_at
 * which makes it impossible to give administrators different levels of access,
 * or to deactivate one without deleting the row.
 *
 * This migration adds:
 *     role    VARCHAR(50)  DEFAULT 'admin'   -- super_admin|admin|principal|bursar|registrar
 *     status  VARCHAR(20)  DEFAULT 'Active'  -- Active|Inactive
 *
 * Idempotent: checks SHOW COLUMNS first, so re-running is harmless.
 */

require_once __DIR__ . '/../Database.php';

$admDb = new Database();

/* -------------------------------------------------------------------------
 * 1. Which columns already exist?
 * ---------------------------------------------------------------------- */

$admExisting = [];
$admDb->query("SHOW COLUMNS FROM `admins`");
foreach ($admDb->resultSet() ?: [] as $col) {
    $admExisting[strtolower((string) $col->Field)] = true;
}

/* -------------------------------------------------------------------------
 * 2. Add missing columns
 * ---------------------------------------------------------------------- */

if (!isset($admExisting['role'])) {
    $admDb->query("ALTER TABLE `admins` ADD COLUMN `role` VARCHAR(50) NOT NULL DEFAULT 'admin'");
    $admDb->execute();
    echo "  + added admins.role\n";
} else {
    echo "  = admins.role already present\n";
}

if (!isset($admExisting['status'])) {
    $admDb->query("ALTER TABLE `admins` ADD COLUMN `status` VARCHAR(20) NOT NULL DEFAULT 'Active'");
    $admDb->execute();
    echo "  + added admins.status\n";
} else {
    echo "  = admins.status already present\n";
}

/* -------------------------------------------------------------------------
 * 3. Make sure at least one super admin exists.
 *    Without this the Administrators screen has nothing to authorise against
 *    and the school could lock itself out of account management.
 * ---------------------------------------------------------------------- */

$admDb->query("SELECT COUNT(*) AS n FROM `admins` WHERE `role` = 'super_admin'");
$admSupers = (int) ($admDb->single()->n ?? 0);

if ($admSupers === 0) {
    $admDb->query("SELECT `id` FROM `admins` ORDER BY `id` ASC LIMIT 1");
    $admFirst = $admDb->single();

    if ($admFirst) {
        $admDb->query("UPDATE `admins` SET `role` = 'super_admin' WHERE `id` = :id");
        $admDb->bind(':id', $admFirst->id);
        $admDb->execute();
        echo "  + promoted admin #{$admFirst->id} to super_admin\n";
    } else {
        echo "  ! admins table is empty - create the first admin before using the portal\n";
    }
} else {
    echo "  = {$admSupers} super admin(s) present\n";
}

echo "  done: admins table ready\n";
