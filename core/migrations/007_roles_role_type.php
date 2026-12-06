<?php
/**
 * Migration: Split roles into admin and staff role sets.
 *
 * Run via: php core/migrate.php   (or open /migrate?key=<MIGRATE_KEY>)
 *
 * WHY
 * ---
 * The `roles` table mixed two different populations:
 *
 *   admin  : super_admin, principal, vice_principal, bursar, accountant, admin
 *   staff  : teacher, class_teacher, exam_officer, librarian, nurse
 *
 * `manage/users/roles.php` counted rows in `staff` against these roles, so the
 * screen presented staff roles while `admins.role` pointed at the same slugs
 * with no way to tell them apart.
 *
 * This migration adds `role_type` ('admin' | 'staff') so the two sets can be
 * listed and edited independently:
 *
 *   Admin  -> Administrators + Admin Roles
 *   Staff  -> Teachers & Staff + Staff Roles + Staff Role Assignment
 *
 * Idempotent: adds the column only when missing, then classifies any row whose
 * type is still at the default.
 */

require_once __DIR__ . '/../Database.php';

$rDb = new Database();

/* -------------------------------------------------------------------------
 * 1. Add role_type when missing
 * ---------------------------------------------------------------------- */

$rExisting = [];
$rDb->query("SHOW COLUMNS FROM `roles`");
foreach ($rDb->resultSet() ?: [] as $col) {
    $rExisting[strtolower((string) $col->Field)] = true;
}

if (!isset($rExisting['role_type'])) {
    $rDb->query("ALTER TABLE `roles`
                 ADD COLUMN `role_type` VARCHAR(20) NOT NULL DEFAULT 'staff'");
    $rDb->execute();
    echo "  + added roles.role_type\n";
} else {
    echo "  = roles.role_type already present\n";
}

/* -------------------------------------------------------------------------
 * 2. Classify known slugs.
 *
 * Anything not listed stays 'staff' (the safer default: a staff role cannot
 * reach the manage portal).
 * ---------------------------------------------------------------------- */

$adminSlugs = [
    'super_admin',
    'principal',
    'vice_principal',
    'admin',
    'bursar',
    'accountant',
    'registrar',
];

$placeholders = implode(',', array_fill(0, count($adminSlugs), '?'));

$rDb->query("UPDATE `roles` SET `role_type` = 'admin' WHERE `role_slug` IN ($placeholders)");
$i = 1;
foreach ($adminSlugs as $slug) {
    $rDb->bind($i++, $slug);
}
$rDb->execute();
echo "  = classified admin roles\n";

$rDb->query("UPDATE `roles` SET `role_type` = 'staff' WHERE `role_slug` NOT IN ($placeholders)");
$i = 1;
foreach ($adminSlugs as $slug) {
    $rDb->bind($i++, $slug);
}
$rDb->execute();
echo "  = classified staff roles\n";

/* -------------------------------------------------------------------------
 * 3. Report
 * ---------------------------------------------------------------------- */

$rDb->query("SELECT role_type, COUNT(*) AS n FROM `roles` GROUP BY role_type");
foreach ($rDb->resultSet() ?: [] as $row) {
    echo "  · {$row->role_type}: {$row->n}\n";
}

echo "  done: roles split into admin / staff\n";
