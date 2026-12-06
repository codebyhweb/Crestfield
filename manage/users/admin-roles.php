<?php
/**
 * Manage portal — Administrator roles.
 *
 * This is the ADMIN counterpart of manage/users/roles.php (which manages STAFF
 * roles). The two are kept separate on purpose:
 *
 *   Admin roles  -> who can sign in to /manage/login, and what they may do.
 *   Staff roles  -> who can sign in to /staff, and what they may do.
 *
 * Roles are distinguished by `roles.role_type` ('admin' | 'staff'), added by
 * migration 007_roles_role_type.php.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

$currentRole = (string) ($_SESSION['admin_role'] ?? '');
$isSuper     = ($currentRole === 'super_admin') || ((int) ($_SESSION['admin_id'] ?? 0) === 1);

/* Admin roles are the DEVELOPER-only area — Super Admin access only. */
if (!$isSuper) {
    setFlashAndReload('Only a Super Admin can manage administrator roles.', 'error', '/manage/dashboard');
}

$modules = [
    'dashboard'     => 'Dashboard',
    'students'      => 'Students',
    'staff'         => 'Teachers & Staff',
    'parents'       => 'Parents',
    'academics'     => 'Academics',
    'results'       => 'Results',
    'attendance'    => 'Attendance',
    'timetable'     => 'Timetable',
    'fees'          => 'Finance',
    'communication' => 'Communication',
    'admissions'    => 'Admissions',
    'reports'       => 'Reports',
    'settings'      => 'Settings',
    'users'         => 'Administrators',
];

$actions = [
    'can_view'    => 'View',
    'can_create'  => 'Create',
    'can_edit'    => 'Edit',
    'can_delete'  => 'Delete',
    'can_approve' => 'Approve',
];

$errors = [];

// ---------------------------------------------------------------- create
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_role'])) {
    if (!$isSuper) {
        setFlashAndReload('Only a Super Admin can create administrator roles.', 'error', '/manage/users/admin-roles');
    }

    $name = trim((string) ($_POST['role_name'] ?? ''));
    if ($name === '') {
        $errors[] = 'Role name is required.';
    }

    $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $name), '_'));

    if (!$errors) {
        try {
            $db->query("SELECT id FROM roles WHERE role_slug = :s AND role_type = 'admin' LIMIT 1");
            $db->bind(':s', $slug);
            if ($db->single()) {
                $errors[] = 'An admin role with that name already exists.';
            }
        } catch (\Throwable $e) { /* non-fatal */ }
    }

    if (!$errors) {
        try {
            $db->query("INSERT INTO roles (role_name, role_slug, role_type) VALUES (:n, :s, 'admin')");
            $db->bind(':n', $name);
            $db->bind(':s', $slug);
            $db->execute();

            logActivity('Admin', $_SESSION['admin_id'] ?? 1, "Created admin role: $name");
            setFlashAndReload("Admin role '$name' created.", 'success', '/manage/users/admin-roles?role=' . urlencode($slug));
        } catch (\Throwable $e) {
            error_log('[manage/users/admin-roles] create: ' . $e->getMessage());
            $errors[] = 'Could not create the role.';
        }
    }
}

// ---------------------------------------------------------------- permissions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_permissions'])) {
    if (!$isSuper) {
        setFlashAndReload('Only a Super Admin can change role permissions.', 'error', '/manage/users/admin-roles');
    }

    $roleId = (int) ($_POST['role_id'] ?? 0);
    $matrix = $_POST['perm'] ?? [];

    if ($roleId > 0) {
        try {
            foreach ($modules as $mod => $label) {
                $v = isset($matrix[$mod]['can_view'])    ? 1 : 0;
                $c = isset($matrix[$mod]['can_create'])  ? 1 : 0;
                $e = isset($matrix[$mod]['can_edit'])    ? 1 : 0;
                $d = isset($matrix[$mod]['can_delete'])  ? 1 : 0;
                $a = isset($matrix[$mod]['can_approve']) ? 1 : 0;

                $db->query("INSERT INTO permissions (role_id, module_slug, can_view, can_create, can_edit, can_delete, can_approve)
                            VALUES (:r, :m, :v, :c, :e, :d, :a)
                            ON DUPLICATE KEY UPDATE can_view = :v2, can_create = :c2, can_edit = :e2, can_delete = :d2, can_approve = :a2");
                $db->bind(':r', $roleId);
                $db->bind(':m', $mod);
                $db->bind(':v', $v);  $db->bind(':v2', $v);
                $db->bind(':c', $c);  $db->bind(':c2', $c);
                $db->bind(':e', $e);  $db->bind(':e2', $e);
                $db->bind(':d', $d);  $db->bind(':d2', $d);
                $db->bind(':a', $a);  $db->bind(':a2', $a);
                $db->execute();
            }

            logActivity('Admin', $_SESSION['admin_id'] ?? 1, "Updated permissions for admin role #$roleId");
            setFlashAndReload('Permissions saved.', 'success', '/manage/users/admin-roles?role=' . urlencode((string) ($_GET['role'] ?? '')));
        } catch (\Throwable $e) {
            error_log('[manage/users/admin-roles] perms: ' . $e->getMessage());
            setFlashAndReload('Could not save permissions.', 'error', '/manage/users/admin-roles');
        }
    }
}

// ---------------------------------------------------------------- delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_role'])) {
    if (!$isSuper) {
        setFlashAndReload('Only a Super Admin can remove administrator roles.', 'error', '/manage/users/admin-roles');
    }

    $roleId = (int) ($_POST['role_id'] ?? 0);

    try {
        $db->query("SELECT role_slug, role_name FROM roles WHERE id = :id AND role_type = 'admin' LIMIT 1");
        $db->bind(':id', $roleId);
        $role = $db->single();

        if (!$role) {
            setFlashAndReload('That role no longer exists.', 'error', '/manage/users/admin-roles');
        }
        if ($role->role_slug === 'super_admin') {
            setFlashAndReload('The Super Admin role cannot be removed.', 'error', '/manage/users/admin-roles');
        }

        // Refuse while admins still use it — otherwise they lose their role silently.
        $db->query("SELECT COUNT(*) AS n FROM admins WHERE role = :s");
        $db->bind(':s', $role->role_slug);
        $inUse = (int) ($db->single()->n ?? 0);

        if ($inUse > 0) {
            setFlashAndReload(
                "Cannot remove '{$role->role_name}' while $inUse administrator(s) still use it. Reassign them first.",
                'error',
                '/manage/users/admin-roles'
            );
        }

        $db->query("DELETE FROM permissions WHERE role_id = :id");
        $db->bind(':id', $roleId);
        $db->execute();

        $db->query("DELETE FROM roles WHERE id = :id");
        $db->bind(':id', $roleId);
        $db->execute();

        logActivity('Admin', $_SESSION['admin_id'] ?? 1, "Deleted admin role: {$role->role_name}");
        setFlashAndReload('Role removed.', 'success', '/manage/users/admin-roles');
    } catch (\Throwable $e) {
        error_log('[manage/users/admin-roles] delete: ' . $e->getMessage());
        setFlashAndReload('Could not remove the role.', 'error', '/manage/users/admin-roles');
    }
}

// ---------------------------------------------------------------- read
$roles = [];
try {
    $db->query("SELECT * FROM roles WHERE role_type = 'admin' ORDER BY
                CASE WHEN role_slug = 'super_admin' THEN 0 ELSE 1 END, role_name ASC");
    $roles = $db->resultSet() ?: [];
} catch (\Throwable $e) {
    $errors[] = 'Could not load admin roles.';
}

// How many admins hold each role.
$usage = [];
try {
    $db->query("SELECT role, COUNT(*) AS n FROM admins GROUP BY role");
    foreach ($db->resultSet() ?: [] as $row) {
        $usage[(string) $row->role] = (int) $row->n;
    }
} catch (\Throwable $e) { /* non-fatal */ }

$activeSlug = (string) ($_GET['role'] ?? ($roles[0]->role_slug ?? ''));
$activeRole = null;
foreach ($roles as $r) {
    if ($r->role_slug === $activeSlug) { $activeRole = $r; break; }
}
if (!$activeRole && !empty($roles)) {
    $activeRole = $roles[0];
    $activeSlug = $activeRole->role_slug;
}

$perms = [];
if ($activeRole) {
    try {
        $db->query("SELECT * FROM permissions WHERE role_id = :rid");
        $db->bind(':rid', $activeRole->id);
        foreach ($db->resultSet() ?: [] as $p) {
            $perms[$p->module_slug] = $p;
        }
    } catch (\Throwable $e) { /* non-fatal */ }
}

$isSuperRole = ($activeRole && $activeRole->role_slug === 'super_admin');

render_header('Admin Roles');
?>

<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="/manage/users/admins" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Administrators
    </a>
</nav>

<?php if ($errors): ?>
    <div class="card m-0 mb-4" style="border-left:4px solid #dc2626;">
        <ul class="m-0 pl-5 text-[13px] text-[#5a6678]">
            <?php foreach ($errors as $err): ?>
                <li><?php echo htmlspecialchars($err, ENT_QUOTES, 'UTF-8'); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6">
    <div>
        <h2 class="m-0 text-xl font-bold leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Admin Roles</h2>
        <p class="m-0 mt-1 text-[13px] text-[#9aa3b0]">
            What each kind of administrator can do. Separate from staff roles.
        </p>
    </div>
    <a href="/manage/users/roles" class="btn-view no-underline shrink-0" style="background:#eef0f3; color:#5a6678;">
        <i class="fas fa-chalkboard-teacher text-[10px]"></i> Staff Roles
    </a>
</div>

<div class="grid grid-cols-1 lg:grid-cols-4 gap-5 items-start">

    <!-- Role list -->
    <aside class="space-y-3">
        <div class="card m-0 p-0 overflow-hidden">
            <div class="px-4 py-3 border-b border-brand-border">
                <h4 class="m-0 text-[13px] font-semibold text-brand-blue">Roles</h4>
            </div>
            <ul class="m-0 p-0 list-none">
                <?php foreach ($roles as $r): ?>
                    <?php $isActive = ($r->role_slug === $activeSlug); ?>
                    <li class="border-b border-[#f1f3f6] last:border-0">
                        <a href="/manage/users/admin-roles?role=<?php echo urlencode((string) $r->role_slug); ?>"
                           class="flex items-center justify-between gap-2 px-4 py-2.5 no-underline transition-colors <?php echo $isActive ? 'bg-[#eef2f7]' : 'hover:bg-[#f7f8fa]'; ?>">
                            <span class="text-[13px] font-semibold <?php echo $isActive ? 'text-brand-blue' : 'text-[#3a4250]'; ?>">
                                <?php echo htmlspecialchars((string) $r->role_name, ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                            <span class="pill pill-gray"><?php echo $usage[(string) $r->role_slug] ?? 0; ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
                <?php if (empty($roles)): ?>
                    <li class="px-4 py-6 text-center text-[13px] text-[#9aa3b0]">No admin roles yet.</li>
                <?php endif; ?>
            </ul>
        </div>

        <?php if ($isSuper): ?>
            <div class="card m-0">
                <h4 class="m-0 mb-2 text-[12px] font-semibold text-[#5a6678]">Add a role</h4>
                <form method="POST" class="space-y-2">
                    <input name="role_name" required placeholder="e.g. Exam Officer"
                           class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
                    <button type="submit" name="create_role" class="btn-view justify-center w-full border-0 cursor-pointer">
                        <i class="fas fa-plus text-[10px]"></i> Create role
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </aside>

    <!-- Permission matrix -->
    <div class="lg:col-span-3">
        <?php if (!$activeRole): ?>
            <div class="card m-0 text-center py-8">
                <p class="m-0 text-[13px] text-[#9aa3b0]">Select a role to edit its permissions.</p>
            </div>
        <?php else: ?>
            <div class="card m-0 p-0 overflow-hidden">
                <div class="px-4 py-3 border-b border-brand-border flex items-center justify-between gap-3 flex-wrap">
                    <div>
                        <h4 class="m-0 text-[13px] font-semibold text-brand-blue">
                            <?php echo htmlspecialchars((string) $activeRole->role_name, ENT_QUOTES, 'UTF-8'); ?>
                        </h4>
                        <p class="m-0 mt-0.5 text-[12px] text-[#9aa3b0]">
                            <?php echo $isSuperRole ? 'Super Admin always has full access.' : 'Tick what this role may do.'; ?>
                        </p>
                    </div>

                    <?php if ($isSuper && !$isSuperRole): ?>
                        <form method="POST" onsubmit="return confirm('Remove this role?');">
                            <input type="hidden" name="role_id" value="<?php echo (int) $activeRole->id; ?>">
                            <button type="submit" name="delete_role" class="btn-view border-0 cursor-pointer"
                                    style="background:#fdecea; color:#DC3545;">
                                <i class="fas fa-trash text-[10px]"></i> Remove
                            </button>
                        </form>
                    <?php endif; ?>
                </div>

                <form method="POST">
                    <input type="hidden" name="role_id" value="<?php echo (int) $activeRole->id; ?>">
                    <div class="overflow-x-auto">
                        <table>
                            <thead>
                                <tr>
                                    <th>Area</th>
                                    <?php foreach ($actions as $label): ?>
                                        <th style="text-align:center;"><?php echo $label; ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($modules as $slug => $label): ?>
                                    <?php $p = $perms[$slug] ?? null; ?>
                                    <tr>
                                        <td><?php echo $label; ?></td>
                                        <?php foreach ($actions as $col => $aLabel): ?>
                                            <?php
                                                $checked = $isSuperRole
                                                    ? true
                                                    : ($p && !empty($p->$col));
                                            ?>
                                            <td style="text-align:center;">
                                                <input type="checkbox"
                                                       name="perm[<?php echo $slug; ?>][<?php echo $col; ?>]"
                                                       value="1"
                                                       <?php echo $checked ? 'checked' : ''; ?>
                                                       <?php echo ($isSuperRole || !$isSuper) ? 'disabled' : ''; ?>
                                                       style="width:16px;height:16px;accent-color:var(--brand-blue);cursor:pointer;">
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($isSuper && !$isSuperRole): ?>
                        <div class="px-4 py-3 border-t border-brand-border flex justify-end">
                            <button type="submit" name="save_permissions" class="btn-view border-0 cursor-pointer">
                                <i class="fas fa-check text-[10px]"></i> Save permissions
                            </button>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php render_footer(); ?>
