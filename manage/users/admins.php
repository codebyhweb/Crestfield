<?php
/**
 * Manage portal — Administrator accounts.
 *
 * Admins are a SEPARATE identity from staff:
 *   - admins  → manage portal login (/manage/login)
 *   - staff   → staff portal login  (/staff/auth/login)
 * The two tables are unrelated; a person may have a record in both.
 *
 * Create / edit happen in a modal so the table stays the focus of the page.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

$currentRole = (string) ($_SESSION['admin_role'] ?? '');
$isSuper     = ($currentRole === 'super_admin') || ((int) ($_SESSION['admin_id'] ?? 0) === 1);

/*
 * Administrators + roles are the DEVELOPER-only area. The school's own top role
 * is `proprietor` and has NO `users` permission; block even direct URL access
 * to this page for anyone who is not a Super Admin.
 */
if (!$isSuper) {
    setFlashAndReload('Only a Super Admin can manage administrator accounts.', 'error', '/manage/dashboard');
}

/*
 * Roles come from the database (roles.role_type = 'admin') so any role created
 * in Admin Roles — including `proprietor` — is assignable here. Fall back to a
 * small built-in list only if the table can't be read.
 */
$adminRoles = [
    'super_admin' => 'Super Admin',
    'admin'       => 'Administrator',
    'proprietor'  => 'Proprietor',
    'principal'   => 'Principal',
    'vice_principal' => 'Vice Principal',
    'bursar'      => 'Bursar',
    'accountant'  => 'Accountant',
    'registrar'   => 'Registrar',
];
try {
    $db->query("SELECT role_slug, role_name FROM roles WHERE role_type = 'admin' ORDER BY role_name ASC");
    $rows = $db->resultSet() ?: [];
    if (!empty($rows)) {
        $fromDb = ['super_admin' => 'Super Admin'];
        foreach ($rows as $rr) {
            $slug = (string) $rr->role_slug;
            if ($slug === '') { continue; }
            $fromDb[$slug] = (string) ($rr->role_name ?: ucwords(str_replace('_', ' ', $slug)));
        }
        $adminRoles = $fromDb;
    }
} catch (Throwable $e) {
    // Keep the built-in fallback above.
}

$errors = [];

// ---------------------------------------------------------------- create
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_admin'])) {
    if (!$isSuper) {
        setFlashAndReload('Only a Super Admin can create administrator accounts.', 'error', '/manage/users/admins');
    }

    $username = trim((string) ($_POST['username'] ?? ''));
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $email    = trim((string) ($_POST['email'] ?? ''));
    $role     = (string) ($_POST['role'] ?? 'admin');
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['password_confirm'] ?? '');

    if ($username === '')                           { $errors[] = 'Username is required.'; }
    if ($fullName === '')                           { $errors[] = 'Full name is required.'; }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'A valid email address is required.'; }
    if (strlen($password) < 8)                      { $errors[] = 'Password must be at least 8 characters.'; }
    if ($password !== $confirm)                     { $errors[] = 'The two passwords do not match.'; }
    if (!isset($adminRoles[$role]))                 { $errors[] = 'Please choose a valid role.'; }

    if (!$errors) {
        try {
            $db->query("SELECT id FROM admins WHERE username = :u OR email = :e LIMIT 1");
            $db->bind(':u', $username);
            $db->bind(':e', $email);
            if ($db->single()) {
                $errors[] = 'That username or email is already in use.';
            }
        } catch (\Throwable $e) {
            $errors[] = 'Could not check for duplicate accounts.';
        }
    }

    if (!$errors) {
        try {
            // admins.uuid is CHAR(36) NOT NULL with no default.
            $uuid = bin2hex(random_bytes(18));

            $db->query("INSERT INTO admins (uuid, username, password, full_name, email, role)
                        VALUES (:uuid, :u, :p, :n, :e, :r)");
            $db->bind(':uuid', $uuid);
            $db->bind(':u', $username);
            $db->bind(':p', password_hash($password, PASSWORD_DEFAULT));
            $db->bind(':n', $fullName);
            $db->bind(':e', $email);
            $db->bind(':r', $role);
            $db->execute();

            logActivity('Admin', $_SESSION['admin_id'] ?? 1, "Created administrator: $username");
            setFlashAndReload("Administrator $fullName has been created.", 'success', '/manage/users/admins');
        } catch (\Throwable $e) {
            error_log('[manage/users/admins] create: ' . $e->getMessage());
            $errors[] = 'Could not create the account. Please try again.';
        }
    }
}

// ---------------------------------------------------------------- update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_admin'])) {
    if (!$isSuper) {
        setFlashAndReload('Only a Super Admin can edit administrator accounts.', 'error', '/manage/users/admins');
    }

    $id       = (int) ($_POST['admin_id'] ?? 0);
    $username = trim((string) ($_POST['username'] ?? ''));
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $email    = trim((string) ($_POST['email'] ?? ''));
    $role     = (string) ($_POST['role'] ?? 'admin');
    $status   = (string) ($_POST['status'] ?? 'Active');
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '')                           { $errors[] = 'Username is required.'; }
    if ($fullName === '')                           { $errors[] = 'Full name is required.'; }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'A valid email address is required.'; }
    if (!isset($adminRoles[$role]))                 { $errors[] = 'Please choose a valid role.'; }
    if ($password !== '' && strlen($password) < 8)  { $errors[] = 'New password must be at least 8 characters.'; }

    if ($id === (int) ($_SESSION['admin_id'] ?? 0) && $role !== 'super_admin') {
        $errors[] = 'You cannot change your own role away from Super Admin.';
    }
    if ($id === (int) ($_SESSION['admin_id'] ?? 0) && $status !== 'Active') {
        $errors[] = 'You cannot deactivate your own account.';
    }

    if (!$errors) {
        try {
            $db->query("SELECT id FROM admins WHERE (username = :u OR email = :e) AND id <> :id LIMIT 1");
            $db->bind(':u', $username);
            $db->bind(':e', $email);
            $db->bind(':id', $id);
            if ($db->single()) {
                $errors[] = 'That username or email belongs to another account.';
            }
        } catch (\Throwable $e) {
            $errors[] = 'Could not check for duplicate accounts.';
        }
    }

    if (!$errors && $id > 0) {
        try {
            $hasStatus = $db->hasColumn('admins', 'status');

            $sql = "UPDATE admins SET username = :u, full_name = :n, email = :e, role = :r";
            if ($hasStatus) { $sql .= ", status = :s"; }
            if ($password !== '') { $sql .= ", password = :p"; }
            $sql .= " WHERE id = :id";

            $db->query($sql);
            $db->bind(':u', $username);
            $db->bind(':n', $fullName);
            $db->bind(':e', $email);
            $db->bind(':r', $role);
            if ($hasStatus) { $db->bind(':s', $status); }
            if ($password !== '') { $db->bind(':p', password_hash($password, PASSWORD_DEFAULT)); }
            $db->bind(':id', $id);
            $db->execute();

            logActivity('Admin', $_SESSION['admin_id'] ?? 1, "Updated administrator: $username");
            setFlashAndReload("Administrator $fullName has been updated.", 'success', '/manage/users/admins');
        } catch (\Throwable $e) {
            error_log('[manage/users/admins] update: ' . $e->getMessage());
            $errors[] = 'Could not update the account. Please try again.';
        }
    }
}

// ---------------------------------------------------------------- delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_admin'])) {
    if (!$isSuper) {
        setFlashAndReload('Only a Super Admin can remove administrator accounts.', 'error', '/manage/users/admins');
    }

    $id = (int) ($_POST['admin_id'] ?? 0);
    if ($id === (int) ($_SESSION['admin_id'] ?? 0)) {
        setFlashAndReload('You cannot delete the account you are signed in with.', 'error', '/manage/users/admins');
    }

    try {
        $db->query("SELECT COUNT(*) AS n FROM admins WHERE role = 'super_admin'");
        $superCount = (int) ($db->single()->n ?? 0);

        $db->query("SELECT role, full_name FROM admins WHERE id = :id");
        $db->bind(':id', $id);
        $target = $db->single();

        if (!$target) {
            setFlashAndReload('That account no longer exists.', 'error', '/manage/users/admins');
        }
        if ($target->role === 'super_admin' && $superCount <= 1) {
            setFlashAndReload('You cannot remove the last Super Admin.', 'error', '/manage/users/admins');
        }

        $db->query("DELETE FROM admins WHERE id = :id");
        $db->bind(':id', $id);
        $db->execute();

        logActivity('Admin', $_SESSION['admin_id'] ?? 1, 'Deleted administrator: ' . $target->full_name);
        setFlashAndReload('Administrator removed.', 'success', '/manage/users/admins');
    } catch (\Throwable $e) {
        error_log('[manage/users/admins] delete: ' . $e->getMessage());
        setFlashAndReload('Could not remove the account.', 'error', '/manage/users/admins');
    }
}

// ---------------------------------------------------------------- read
$hasStatusCol = $db->hasColumn('admins', 'status');

$admins = [];
try {
    $db->query("SELECT * FROM admins ORDER BY id ASC");
    $admins = $db->resultSet() ?: [];
} catch (\Throwable $e) {
    $errors[] = 'Could not load administrator accounts.';
}

$staffCount = 0;
try {
    $db->query("SELECT COUNT(*) AS n FROM staff WHERE status = 'Active'");
    $staffCount = (int) ($db->single()->n ?? 0);
} catch (\Throwable $e) { /* non-fatal */ }

$editId  = (int) ($_GET['edit'] ?? 0);
$editing = null;
foreach ($admins as $a) {
    if ((int) $a->id === $editId) { $editing = $a; break; }
}

// Open the modal automatically after a failed submit so errors stay visible.
$openModal = !empty($errors) || $editing !== null;

render_header('Administrators');
?>

<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="/manage/users/admin-roles" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Admin Roles
    </a>
</nav>

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
    <div>
        <h2 class="m-0 text-xl font-bold leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Administrators</h2>
        <p class="m-0 mt-1 text-[13px] text-[#9aa3b0]">
            People who can sign in to this admin portal. Separate from staff accounts.
        </p>
    </div>
    <div class="flex items-center gap-2 shrink-0">
        <span class="pill pill-blue"><?php echo count($admins); ?> admin<?php echo count($admins) === 1 ? '' : 's'; ?></span>
        <span class="pill pill-gray"><?php echo $staffCount; ?> staff</span>
        <?php if ($isSuper): ?>
            <button type="button" onclick="openAdminModal()" class="btn-view border-0 cursor-pointer h-10">
                <i class="fas fa-plus text-[10px]"></i> Add Administrator
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Accounts table (theme-styled bare table) -->
<div class="card m-0">
    <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
        <h3 style="margin:0;">Admin Accounts</h3>
        <span class="text-xs text-[#5a6678]">
            <?php if ($hasStatusCol): ?><?php echo count(array_filter($admins, fn ($a) => (($a->status ?? 'Active') === 'Active'))); ?> active<?php endif; ?>
        </span>
    </div>

    <?php if (empty($admins)): ?>
        <div style="text-align:center; padding:40px; color:#9ca3af;">
            <i class="fas fa-user-shield" style="font-size:28px; display:block; margin-bottom:10px; opacity:.4;"></i>
            No administrator accounts yet.
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($admins as $a): ?>
                        <?php
                            $isMe      = ((int) $a->id === (int) ($_SESSION['admin_id'] ?? 0));
                            $statusVal = $hasStatusCol ? (string) ($a->status ?? 'Active') : 'Active';
                            $fullName  = (string) ($a->full_name ?? '');
                            $initials  = strtoupper(mb_substr($fullName, 0, 1) . (strpos($fullName, ' ') !== false ? mb_substr($fullName, strrpos($fullName, ' ') + 1, 1) : ''));
                        ?>
                        <tr>
                            <td>
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-full shrink-0 border border-brand-border flex items-center justify-center bg-[#F4F5F8]">
                                        <span class="font-serif text-xs font-bold text-brand-blue"><?php echo htmlspecialchars($initials ?: 'AD', ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                    <div>
                                        <span class="font-semibold text-[#3a4250] block">
                                            <?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                        <?php if ($isMe): ?>
                                            <span class="pill pill-gray mt-0.5">you</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars((string) $a->username, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="text-[#9aa3b0]"><?php echo htmlspecialchars((string) ($a->email ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td>
                                <span class="pill <?php echo ($a->role ?? '') === 'super_admin' ? 'pill-blue' : 'pill-gray'; ?>">
                                    <?php echo htmlspecialchars($adminRoles[$a->role ?? ''] ?? ucfirst((string) ($a->role ?? 'admin')), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td>
                                <span class="pill <?php echo $statusVal === 'Active' ? 'pill-green' : 'pill-red'; ?>">
                                    <?php echo htmlspecialchars($statusVal, ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td style="text-align:right; white-space:nowrap;">
                                <?php if ($isSuper): ?>
                                    <a href="/manage/users/admins?edit=<?php echo (int) $a->id; ?>" class="btn-view" title="Edit">
                                        <i class="fas fa-pen text-[10px]"></i>
                                    </a>
                                    <?php if (!$isMe): ?>
                                        <form method="POST" class="inline" onsubmit="return confirm('Remove this administrator? They will lose access immediately.');">
                                            <input type="hidden" name="admin_id" value="<?php echo (int) $a->id; ?>">
                                            <button type="submit" name="delete_admin" class="btn-view border-0 cursor-pointer"
                                                    style="background:#fdecea; color:#DC3545;" title="Remove">
                                                <i class="fas fa-trash text-[10px]"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-[#9aa3b0]">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card m-0 mt-4">
    <h3 style="margin-top:0;">How admin and staff differ</h3>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-[13px] text-[#5a6678]">
        <div class="rounded-xl bg-[#f7f8fa] border border-[#E6E8EC] p-3">
            <p class="m-0 font-semibold text-[#3a4250] mb-1">Administrators</p>
            <p class="m-0">Sign in at <code>/manage/login</code>. Manage the whole school: students, staff, fees, results, settings.</p>
        </div>
        <div class="rounded-xl bg-[#f7f8fa] border border-[#E6E8EC] p-3">
            <p class="m-0 font-semibold text-[#3a4250] mb-1">Teachers &amp; Staff</p>
            <p class="m-0">Sign in at <code>/staff</code>. See only their subjects, classes and timetable. Managed under <a href="/manage/staff" class="text-brand-blue">Teachers &amp; Staff</a>.</p>
        </div>
    </div>
</div>

<!-- ============ ADD / EDIT MODAL ============ -->
<div id="adminModal" class="modal-overlay<?php echo $openModal ? '' : ' hidden'; ?>">
    <div class="modal-box">
        <button type="button" class="modal-close" onclick="closeAdminModal()" aria-label="Close">&times;</button>

        <h3><?php echo $editing ? 'Edit Administrator' : 'Add Administrator'; ?></h3>

        <?php if ($errors): ?>
            <div class="mb-4 px-3 py-2 rounded-lg text-[13px]" style="background:#fef2f2; border:1px solid #fecaca; color:#b91c1c;">
                <ul class="m-0 pl-4">
                    <?php foreach ($errors as $err): ?>
                        <li><?php echo htmlspecialchars($err, ENT_QUOTES, 'UTF-8'); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" class="space-y-3">
            <?php if ($editing): ?>
                <input type="hidden" name="admin_id" value="<?php echo (int) $editing->id; ?>">
            <?php endif; ?>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="aName" class="block text-[12px] font-semibold text-[#5a6678] mb-1">Full name</label>
                    <input id="aName" name="full_name" required placeholder="e.g. Adaeze Okonkwo"
                           value="<?php echo htmlspecialchars((string) ($editing->full_name ?? ($_POST['full_name'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>"
                           class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
                </div>
                <div>
                    <label for="aUser" class="block text-[12px] font-semibold text-[#5a6678] mb-1">Username</label>
                    <input id="aUser" name="username" required placeholder="e.g. a.okonkwo"
                           value="<?php echo htmlspecialchars((string) ($editing->username ?? ($_POST['username'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>"
                           class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
                </div>
            </div>

            <div>
                <label for="aEmail" class="block text-[12px] font-semibold text-[#5a6678] mb-1">Email</label>
                <input id="aEmail" type="email" name="email" required placeholder="name@school.edu.ng"
                       value="<?php echo htmlspecialchars((string) ($editing->email ?? ($_POST['email'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>"
                       class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="aRole" class="block text-[12px] font-semibold text-[#5a6678] mb-1">Role</label>
                    <select id="aRole" name="role"
                            class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
                        <?php $selRole = (string) ($editing->role ?? ($_POST['role'] ?? 'admin')); ?>
                        <?php foreach ($adminRoles as $slug => $label): ?>
                            <option value="<?php echo htmlspecialchars($slug, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $selRole === $slug ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($editing && $hasStatusCol): ?>
                    <div>
                        <label for="aStatus" class="block text-[12px] font-semibold text-[#5a6678] mb-1">Status</label>
                        <select id="aStatus" name="status"
                                class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
                            <?php $selStatus = (string) ($editing->status ?? 'Active'); ?>
                            <?php foreach (['Active', 'Inactive'] as $s): ?>
                                <option value="<?php echo $s; ?>" <?php echo $selStatus === $s ? 'selected' : ''; ?>><?php echo $s; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
            </div>

            <div>
                <label for="aPass" class="block text-[12px] font-semibold text-[#5a6678] mb-1">
                    <?php echo $editing ? 'New password (leave blank to keep)' : 'Password'; ?>
                </label>
                <input id="aPass" type="password" name="password" <?php echo $editing ? '' : 'required'; ?>
                       minlength="8" autocomplete="new-password"
                       placeholder="<?php echo $editing ? 'Leave blank to keep current password' : 'At least 8 characters'; ?>"
                       class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
            </div>

            <?php if (!$editing): ?>
                <div>
                    <label for="aPass2" class="block text-[12px] font-semibold text-[#5a6678] mb-1">Confirm password</label>
                    <input id="aPass2" type="password" name="password_confirm" required
                           minlength="8" autocomplete="new-password" placeholder="Type the password again"
                           class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-sm text-[#3a4250] outline-none focus:border-brand-blue transition-colors">
                </div>
            <?php endif; ?>

            <div class="flex items-center justify-end gap-2 pt-2">
                <button type="button" class="btn-view border-0 cursor-pointer" style="background:#eef0f3; color:#5a6678;" onclick="closeAdminModal()">
                    Cancel
                </button>
                <button type="submit" name="<?php echo $editing ? 'update_admin' : 'create_admin'; ?>" class="btn-view border-0 cursor-pointer">
                    <i class="fas fa-<?php echo $editing ? 'check' : 'plus'; ?> text-[10px]"></i>
                    <?php echo $editing ? 'Save Changes' : 'Add Administrator'; ?>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openAdminModal() {
    document.getElementById('adminModal').classList.remove('hidden');
}
function closeAdminModal() {
    // When editing, going back to the list keeps the URL clean.
    var isEdit = <?php echo $editing ? 'true' : 'false'; ?>;
    if (isEdit) {
        window.location.href = '/manage/users/admins';
    } else {
        document.getElementById('adminModal').classList.add('hidden');
    }
}
</script>

<?php render_footer(); ?>
