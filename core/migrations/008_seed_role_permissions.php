<?php
/**
 * Migration: seed default permissions for existing admin and staff roles.
 *
 * Run via: php core/migrate.php   (or open /migrate?key=<MIGRATE_KEY>)
 *
 * WHY
 * ---
 * Menu visibility is now driven by `permissions`. Roles that were created
 * before that (or whose matrix was never saved) have ZERO rows, which would
 * hide the entire menu from every non-super user.
 *
 * This gives each role a sensible baseline:
 *   - staff roles  : their teaching areas
 *   - admin roles  : everything except Administrators, unless they are
 *                    principal / vice_principal / super_admin
 *
 * Idempotent: only fills modules that have NO row yet, so any manual tuning
 * done in Admin Roles / Staff Roles is preserved on re-run.
 */

require_once __DIR__ . '/../Database.php';

$permDb = new Database();

/* Ensure role_type exists (migration 007 may not have run yet). */
$roleCols = [];
try {
    $permDb->query("SHOW COLUMNS FROM `roles`");
    foreach ($permDb->resultSet() ?: [] as $c) { $roleCols[strtolower((string) $c->Field)] = true; }
} catch (Throwable $e) {
    echo "  ! roles table missing\n";
    return;
}
$hasRoleType = isset($roleCols['role_type']);

/* -------------------------------------------------------------------------
 * Baselines
 * ---------------------------------------------------------------------- */

$staffModules = ['dashboard', 'students', 'academics', 'materials', 'timetable',
                 'attendance', 'results', 'communication', 'reports', 'profile'];

$adminModulesAll = ['dashboard', 'students', 'staff', 'parents', 'academics',
                    'results', 'attendance', 'timetable', 'fees', 'communication',
                    'admissions', 'reports', 'settings', 'users'];

$adminModulesNoUsers = array_values(array_diff($adminModulesAll, ['users']));

/* Role slug => [modules => [view, create, edit, delete, approve]] */
$baseline = [
    /* ---- staff ---- */
    'teacher'        => [$staffModules, [1, 0, 0, 0, 0]],
    'class_teacher'  => [$staffModules, [1, 1, 1, 0, 0]],
    'exam_officer'   => [$staffModules, [1, 1, 1, 0, 1]],
    'librarian'      => [['dashboard', 'materials', 'profile'], [1, 1, 1, 0, 0]],
    'nurse'          => [['dashboard', 'students', 'profile'], [1, 0, 1, 0, 0]],

    /* ---- admin ---- */
    'super_admin'    => [$adminModulesAll, [1, 1, 1, 1, 1]],
    'principal'      => [$adminModulesAll, [1, 1, 1, 0, 1]],
    'vice_principal' => [$adminModulesNoUsers, [1, 1, 1, 0, 1]],
    'admin'          => [$adminModulesNoUsers, [1, 1, 1, 1, 1]],
    'bursar'         => [['dashboard', 'students', 'fees', 'reports', 'communication'], [1, 1, 1, 0, 1]],
    'accountant'     => [['dashboard', 'fees', 'reports'], [1, 1, 1, 0, 0]],
    'registrar'      => [['dashboard', 'students', 'admissions', 'reports'], [1, 1, 1, 0, 1]],
];

/* -------------------------------------------------------------------------
 * Apply
 * ---------------------------------------------------------------------- */

$permDb->query("SELECT id, role_slug FROM `roles`");
$allRoles = $permDb->resultSet() ?: [];

$seeded = 0;
$skipped = 0;

foreach ($allRoles as $role) {
    $slug = (string) $role->role_slug;

    if (!isset($baseline[$slug])) {
        $skipped++;
        continue;
    }

    [$mods, $flags] = $baseline[$slug];

    foreach ($mods as $mod) {
        // Only insert when there is no row yet — never overwrite manual edits.
        $permDb->query("SELECT id FROM `permissions` WHERE role_id = :r AND module_slug = :m LIMIT 1");
        $permDb->bind(':r', $role->id);
        $permDb->bind(':m', $mod);
        if ($permDb->single()) {
            continue;
        }

        $permDb->query("INSERT INTO `permissions`
                        (role_id, module_slug, can_view, can_create, can_edit, can_delete, can_approve)
                        VALUES (:r, :m, :v, :c, :e, :d, :a)");
        $permDb->bind(':r', $role->id);
        $permDb->bind(':m', $mod);
        $permDb->bind(':v', $flags[0]);
        $permDb->bind(':c', $flags[1]);
        $permDb->bind(':e', $flags[2]);
        $permDb->bind(':d', $flags[3]);
        $permDb->bind(':a', $flags[4]);
        $permDb->execute();
        $seeded++;
    }
}

echo "  + seeded {$seeded} permission row(s)\n";
if ($skipped) {
    echo "  = skipped {$skipped} role(s) with no baseline\n";
}
echo "  done: role permissions ready\n";
