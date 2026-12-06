<?php
/**
 * Migration: restrict the RESULT ACCESS switch to Super Admins only.
 *
 * Run via: /migrate?key=<MIGRATE_KEY>   (or: php core/migrate.php)
 *
 * BACKGROUND
 * ----------
 * "Result Check Enabled" (Manage → Payments) decides whether learners pay for
 * results or see them free. It is a REVENUE switch, so it must not be reachable
 * by the school's own operator roles (proprietor/principal/bursar/...).
 *
 * A dedicated permission module `results_access` is used for it instead of the
 * broad `settings` or `payments` modules, so Super Admin can hand out payment
 * settings without also handing out control of the paywall.
 *
 * WHAT THIS DOES (idempotent)
 * ---------------------------
 *   1. Grants `results_access` [view, edit] to `super_admin`.
 *   2. REMOVES every `results_access` row from every other role, so no other
 *      role can flip the switch (extra defence: the page also checks the role).
 */

return function (PDO $pdo): void {
    $module = 'results_access';

    // ---- 1. Super Admin gets it ---------------------------------------
    $superId = 0;
    try {
        $sel = $pdo->prepare("SELECT id FROM `roles` WHERE role_slug = 'super_admin' LIMIT 1");
        $sel->execute();
        $superId = (int) $sel->fetchColumn();
    } catch (Throwable $e) {
        echo "  ! roles table unreadable: " . $e->getMessage() . "\n";
        return;
    }

    if ($superId <= 0) {
        echo "  ! role 'super_admin' not found — nothing to grant\n";
    } else {
        try {
            $up = $pdo->prepare("INSERT INTO `permissions`
                                    (role_id, module_slug, can_view, can_create, can_edit, can_delete, can_approve)
                                 VALUES (?, ?, 1, 0, 1, 0, 0)
                                 ON DUPLICATE KEY UPDATE can_view = 1, can_edit = 1");
            $up->execute([$superId, $module]);
            echo "  + super_admin granted '{$module}' (view, edit)\n";
        } catch (Throwable $e) {
            echo "  ! could not grant to super_admin: " . $e->getMessage() . "\n";
        }
    }

    // ---- 2. Nobody else may have it ------------------------------------
    try {
        $del = $pdo->prepare("DELETE FROM `permissions`
                              WHERE module_slug = ?
                                AND role_id NOT IN (SELECT id FROM `roles` WHERE role_slug = 'super_admin')");
        $del->execute([$module]);
        echo "  - removed '{$module}' from " . $del->rowCount() . " non-super-admin role row(s)\n";
    } catch (Throwable $e) {
        echo "  ! could not revoke from other roles: " . $e->getMessage() . "\n";
    }

    /*
     * NOTE: first-account safety. `portalPermissions()` treats admin id 1 (and
     * role_slug 'super_admin') as all-powerful, so the developer account keeps
     * access even on a database where the role rows were never seeded.
     */
};
