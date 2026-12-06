<?php
/**
 * Manage portal — assign STAFF roles.
 *
 * Staff roles only (`roles.role_type = 'staff'`). Admin roles are managed on
 * /manage/users/admin-roles and assigned on /manage/users/admins.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// ---------------------------------------------------------------- assign
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['assign_role'])) {
    $staffId  = (int) ($_POST['staff_id'] ?? 0);
    $roleSlug = trim((string) ($_POST['role_slug'] ?? ''));

    if ($staffId > 0) {
        try {
            if ($roleSlug === '') {
                $db->query("UPDATE staff SET role_permissions = NULL WHERE id = :id");
                $db->bind(':id', $staffId);
                $db->execute();
                setFlashAndReload('Role cleared for that staff member.', 'success', '/manage/users/role-assign');
            }

            // Only staff roles may be assigned to staff.
            $hasRoleType = in_array('role_type', dbTableColumns('roles'), true);
            $db->query("SELECT role_name FROM roles WHERE role_slug = :s"
                . ($hasRoleType ? " AND role_type = 'staff'" : "") . " LIMIT 1");
            $db->bind(':s', $roleSlug);
            $role = $db->single();

            if (!$role) {
                setFlashAndReload('That is not a staff role.', 'error', '/manage/users/role-assign');
            }

            $db->query("UPDATE staff SET role_permissions = :role WHERE id = :id");
            $db->bind(':role', $roleSlug);
            $db->bind(':id', $staffId);
            $db->execute();

            logActivity('Admin', $_SESSION['admin_id'], "Assigned role '{$role->role_name}' to staff #$staffId");
            setFlashAndReload("Role '{$role->role_name}' assigned.", 'success', '/manage/users/role-assign');
        } catch (\Throwable $e) {
            error_log('[manage/users/role-assign] ' . $e->getMessage());
            setFlashAndReload('Could not assign the role.', 'error', '/manage/users/role-assign');
        }
    }
}

// ---------------------------------------------------------------- read
$staffList = [];
try {
    $db->query("SELECT s.*, se.role
                FROM staff s
                LEFT JOIN staff_employment se ON s.id = se.staff_id
                WHERE s.status = 'Active'
                ORDER BY s.first_name ASC");
    $staffList = $db->resultSet() ?: [];
} catch (\Throwable $e) {
    // staff_employment may be absent on a lean deployment.
    try {
        $db->query("SELECT * FROM staff WHERE status = 'Active' ORDER BY first_name ASC");
        $staffList = $db->resultSet() ?: [];
    } catch (\Throwable $e2) {
        $staffList = [];
    }
}

// STAFF roles only.
$hasRoleType = in_array('role_type', dbTableColumns('roles'), true);
$roles = [];
try {
    $db->query("SELECT * FROM roles"
        . ($hasRoleType ? " WHERE role_type = 'staff'" : "")
        . " ORDER BY role_name ASC");
    $roles = $db->resultSet() ?: [];
} catch (\Throwable $e) {
    $roles = [];
}

$roleMap = [];
foreach ($roles as $r) {
    $roleMap[$r->role_slug] = $r->role_name;
}

foreach ($staffList as $st) {
    $slug = (string) ($st->role_permissions ?? '');
    $st->role_name = $roleMap[$slug] ?? null;
}

$unassigned = count(array_filter($staffList, static function ($s) {
    return empty($s->role_permissions);
}));

render_header('Staff Role Assignment');
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Staff Role Assignment</h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">Give each teacher a staff role. Separate from administrator roles.</p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="/manage/users/roles" class="btn-view btn-muted no-underline">
            <i class="fas fa-user-tag"></i> Staff Roles
        </a>
        <a href="/manage/users/admin-roles" class="btn-view btn-muted no-underline">
            <i class="fas fa-user-shield"></i> Admin Roles
        </a>
    </div>
</div>

<!-- SUMMARY -->
<div class="grid grid-cols-2 md:grid-cols-3 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic" style="background:#eef2f7; color:var(--brand-blue);"><i class="fas fa-users"></i></div>
        <div>
            <div class="stat-number" style="color:var(--brand-blue);"><?php echo count($staffList); ?></div>
            <div class="stat-label">Active Staff</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic" style="background:#e7f6ee; color:#1F8A5B;"><i class="fas fa-user-check"></i></div>
        <div>
            <div class="stat-number" style="color:#1F8A5B;"><?php echo max(0, count($staffList) - $unassigned); ?></div>
            <div class="stat-label">With a Role</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic" style="background:#fdf2e4; color:#b45309;"><i class="fas fa-user-tag"></i></div>
        <div>
            <div class="stat-number" style="color:#b45309;"><?php echo (int) $unassigned; ?></div>
            <div class="stat-label">Unassigned</div>
        </div>
    </div>
</div>

<?php if (empty($roles)): ?>
    <div class="card m-0 mb-4" style="border-left:4px solid #b45309;">
        <p class="m-0 text-[13px] text-[#5a6678]">
            No staff roles exist yet.
            <a href="/manage/users/roles" class="text-brand-blue font-semibold">Create one first</a>
            &mdash; then you can assign it here.
        </p>
    </div>
<?php endif; ?>

<!-- STAFF TABLE -->
<div class="card m-0 p-0 overflow-hidden">
    <div class="px-4 py-3 border-b border-brand-border flex flex-wrap items-center justify-between gap-3">
        <h3 class="m-0 text-[13px] font-semibold text-brand-blue">Teachers &amp; Staff</h3>
        <div class="relative w-full sm:w-64">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-[#9aa3b0] text-[11px]"></i>
            <input type="text" id="staffSearch" oninput="filterStaff()"
                   placeholder="Search name or staff ID..."
                   class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] pl-8 pr-3 py-2 text-[13px] text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
        </div>
    </div>

    <div class="overflow-x-auto">
        <table>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Staff ID</th>
                    <th>Current role</th>
                    <th style="text-align:right;">Assign role</th>
                </tr>
            </thead>
            <tbody id="staffRows">
                <?php if (empty($staffList)): ?>
                    <tr>
                        <td colspan="4" style="text-align:center; padding:32px; color:#9ca3af;">
                            No active staff members found.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($staffList as $s): ?>
                        <?php
                            $first    = (string) ($s->first_name ?? '');
                            $last     = (string) ($s->last_name ?? '');
                            $fullName = trim($first . ' ' . $last);
                            $initials = strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
                            $searchKey = strtolower($fullName . ' ' . (string) ($s->staff_id ?? ''));
                        ?>
                        <tr data-search="<?php echo htmlspecialchars($searchKey, ENT_QUOTES, 'UTF-8'); ?>">
                            <td>
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-full shrink-0 border border-brand-border flex items-center justify-center bg-[#F4F5F8]">
                                        <span class="font-serif text-xs font-bold text-brand-blue"><?php echo htmlspecialchars($initials ?: 'ST', ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                    <div>
                                        <span class="font-semibold text-[#3a4250] block">
                                            <?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                        <?php if (!empty($s->role)): ?>
                                            <span class="text-[11px] text-[#9aa3b0]"><?php echo htmlspecialchars((string) $s->role, ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="font-mono text-[12px] text-[#9aa3b0]"><?php echo htmlspecialchars((string) ($s->staff_id ?? '—'), ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td>
                                <?php if (!empty($s->role_permissions)): ?>
                                    <span class="pill pill-blue"><?php echo htmlspecialchars((string) ($s->role_name ?? $s->role_permissions), ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php else: ?>
                                    <span class="pill pill-amber">Unassigned</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;">
                                <form method="POST" class="flex items-center justify-end gap-2">
                                    <input type="hidden" name="staff_id" value="<?php echo (int) $s->id; ?>">
                                    <select name="role_slug" class="no-ts"
                                            style="max-width:200px; border:1px solid #E6E8EC; background:#f7f8fa; border-radius:10px; padding:7px 10px; font-size:13px; color:#3a4250; outline:none;">
                                        <option value="">— None —</option>
                                        <?php foreach ($roles as $r): ?>
                                            <option value="<?php echo htmlspecialchars((string) $r->role_slug, ENT_QUOTES, 'UTF-8'); ?>"
                                                <?php echo ($s->role_permissions === $r->role_slug) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars((string) $r->role_name, ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" name="assign_role" class="btn-view border-0 cursor-pointer whitespace-nowrap">
                                        Save
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function filterStaff() {
    var q = document.getElementById('staffSearch').value.toLowerCase().trim();
    document.querySelectorAll('#staffRows tr[data-search]').forEach(function (row) {
        row.style.display = row.getAttribute('data-search').indexOf(q) !== -1 ? '' : 'none';
    });
}
</script>

<?php render_footer(); ?>
