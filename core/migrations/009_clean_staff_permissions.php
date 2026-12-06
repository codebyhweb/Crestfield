<?php
/**
 * Migration: remove admin-only modules from STAFF role permissions.
 *
 * Run via: php core/migrate.php
 *
 * WHY
 * ---
 * `manage/users/roles.php` historically managed ONE shared role list, so staff
 * roles (teacher, class_teacher, ...) accumulated permission rows for
 * ADMIN-ONLY modules such as fees, settings, staff and admissions.
 *
 * Now that staff roles drive the staff portal menu and admin roles drive the
 * manage portal menu, those rows are meaningless at best and a privilege
 * escalation at worst. This removes them.
 *
 * Also adds the staff portal modules that were missing (materials, profile).
 *
 * Idempotent.
 */

require_once __DIR__ . '/../Database.php';

$cleanDb = new Database();

/* Modules that only make sense inside the manage (admin) portal. */
$adminOnly = ['staff', 'parents', 'fees', 'admissions', 'settings', 'users'];

$placeholders = implode(',', array_fill(0, count($adminOnly), '?'));

/* 1. Delete admin-only rows belonging to staff roles. ------------------- */
$cleanDb->query("DELETE p FROM `permissions` p
                 JOIN `roles` r ON r.id = p.role_id
                 WHERE r.role_type = 'staff'
                   AND p.module_slug IN ($placeholders)");
$i = 1;
foreach ($adminOnly as $m) { $cleanDb->bind($i++, $m); }
$cleanDb->execute();
$removed = $cleanDb->rowCount();
echo "  - removed {$removed} admin-only permission row(s) from staff roles\n";

/* 2. Make sure every staff role can at least reach its dashboard. ------- */
$cleanDb->query("SELECT id, role_slug FROM `roles` WHERE role_type = 'staff'");
$staffRoles = $cleanDb->resultSet() ?: [];

$added = 0;
foreach ($staffRoles as $role) {
    foreach (['dashboard', 'profile'] as $mod) {
        $cleanDb->query("SELECT id FROM `permissions` WHERE role_id = :r AND module_slug = :m LIMIT 1");
        $cleanDb->bind(':r', $role->id);
        $cleanDb->bind(':m', $mod);
        if ($cleanDb->single()) {
            continue;
        }
        $cleanDb->query("INSERT INTO `permissions` (role_id, module_slug, can_view) VALUES (:r, :m, 1)");
        $cleanDb->bind(':r', $role->id);
        $cleanDb->bind(':m', $mod);
        $cleanDb->execute();
        $added++;
    }
}
echo "  + ensured dashboard/profile on {$added} row(s)\n";

/* 3. Report ------------------------------------------------------------- */
$cleanDb->query("SELECT r.role_slug, GROUP_CONCAT(p.module_slug ORDER BY p.module_slug) mods
                 FROM permissions p JOIN roles r ON r.id = p.role_id
                 WHERE r.role_type = 'staff' GROUP BY r.role_slug");
foreach ($cleanDb->resultSet() ?: [] as $row) {
    echo "  · {$row->role_slug}: {$row->mods}\n";
}

echo "  done: staff permissions cleaned\n";
