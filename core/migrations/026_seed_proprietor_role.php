<?php
/**
 * Migration: seed the PROPRIETOR admin role + permissions, and lock admin
 * management to Super Admins only.
 *
 * Run via: /migrate?key=<MIGRATE_KEY>   (or: php core/migrate.php)
 *
 * BACKGROUND
 * ----------
 * The software is rented to the school. The DEVELOPER keeps `super_admin`
 * (and the first account, id 1). The school's top user is the PROPRIETOR: they
 * run day-to-day operations but must NOT be able to manage administrator
 * accounts or roles (otherwise they could delete/demote us, create their own
 * super admin, or otherwise take the system over).
 *
 * WHAT THIS DOES (idempotent)
 * ---------------------------
 *   1. Creates the `proprietor` admin role if it does not exist.
 *   2. Grants it every operational module except `users` (Administrators).
 *   3. Removes the `users` permission from every role except `super_admin`,
 *      so only the developer can reach Administrators / Admin Roles.
 */

return function (PDO $pdo): void {
    // ---- 1. Ensure the role exists ------------------------------------
    $roleId = 0;
    try {
        $sel = $pdo->prepare("SELECT id FROM `roles` WHERE role_slug = 'proprietor' LIMIT 1");
        $sel->execute();
        $roleId = (int) $sel->fetchColumn();
    } catch (Throwable $e) {
        echo "  ! roles table unreadable: " . $e->getMessage() . "\n";
        return;
    }

    if ($roleId <= 0) {
        try {
            // role_type added by migration 007.
            $ins = $pdo->prepare("INSERT INTO `roles` (role_name, role_slug, role_type)
                                  VALUES ('Proprietor', 'proprietor', 'admin')");
            $ins->execute();
            $roleId = (int) $pdo->lastInsertId();
            echo "  + created role 'proprietor' (#{$roleId})\n";
        } catch (Throwable $e) {
            echo "  ! could not create role: " . $e->getMessage() . "\n";
            return;
        }
    } else {
        echo "  = role 'proprietor' already exists (#{$roleId})\n";
    }

    // ---- 2. Permissions ------------------------------------------------
    /*
     * [can_view, can_create, can_edit, can_delete, can_approve]
     *
     * NOTE: `users` is deliberately ABSENT. It is the module that governs
     * Administrators + Admin Roles — the developer-only area.
     */
    $modules = [
        'dashboard'     => [1, 0, 0, 0, 0],
        'students'      => [1, 1, 1, 1, 0],
        'staff'         => [1, 1, 1, 1, 0],
        'parents'       => [1, 1, 1, 1, 0],
        'academics'     => [1, 1, 1, 1, 0],
        'results'       => [1, 1, 1, 1, 1],
        'attendance'    => [1, 1, 1, 1, 0],
        'timetable'     => [1, 1, 1, 1, 0],
        'fees'          => [1, 1, 1, 1, 1],
        'communication' => [1, 1, 1, 1, 0],
        'admissions'    => [1, 1, 1, 1, 1],
        'reports'       => [1, 0, 0, 0, 0],
        'settings'      => [1, 1, 1, 0, 0],
    ];

    $seeded = 0;
    foreach ($modules as $mod => $f) {
        try {
            // INSERT IGNORE: never overwrite a row an admin has tuned by hand.
            $st = $pdo->prepare("INSERT IGNORE INTO `permissions`
                (role_id, module_slug, can_view, can_create, can_edit, can_delete, can_approve)
                VALUES (?, ?, ?, ?, ?, ?, ?)");
            $st->execute([$roleId, $mod, $f[0], $f[1], $f[2], $f[3], $f[4]]);
            $seeded += $st->rowCount();
        } catch (Throwable $e) {
            echo "  ! permission {$mod}: " . $e->getMessage() . "\n";
        }
    }
    echo "  + proprietor permission row(s) added: {$seeded}\n";

    // Make sure the proprietor can NOT manage administrators, even if a row
    // was created earlier by some other path.
    try {
        $pdo->prepare("DELETE FROM `permissions` WHERE role_id = ? AND module_slug = 'users'")->execute([$roleId]);
    } catch (Throwable $e) { /* ignore */ }

    // ---- 3. Only super_admin may manage administrators -----------------
    try {
        $del = $pdo->exec("DELETE p FROM `permissions` p
                           JOIN `roles` r ON r.id = p.role_id
                           WHERE p.module_slug = 'users'
                             AND r.role_slug <> 'super_admin'");
        echo "  - removed 'users' permission from non-super roles: {$del} row(s)\n";
    } catch (Throwable $e) {
        echo "  ! could not lock 'users' module: " . $e->getMessage() . "\n";
    }
};
