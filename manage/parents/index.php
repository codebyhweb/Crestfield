<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// The parents table varies between deployments: some builds have username/gender/nin,
// starter builds only have full_name/phone/email/address/password. Only write columns
// that actually exist so this page never dies on an "Unknown column" error.
$parentCols = $db->columns('parents');

// Handle Account Creation
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_parent'])) {
    $name  = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $pwd   = password_hash($_POST['password'] ?? '', PASSWORD_DEFAULT);

    $insert = ['full_name' => $name, 'email' => $email, 'phone' => $phone, 'password' => $pwd];

    if (in_array('username', $parentCols, true)) {
        $insert['username'] = trim($_POST['username'] ?? '') !== '' ? trim($_POST['username']) : $email;
    }
    if (in_array('gender', $parentCols, true)) {
        $insert['gender'] = $_POST['gender'] ?? 'Male';
    }
    if (in_array('nin', $parentCols, true)) {
        $insert['nin'] = trim($_POST['nin'] ?? '') !== '' ? trim($_POST['nin']) : null;
    }
    if (in_array('uuid', $parentCols, true)) {
        $insert['uuid'] = bin2hex(random_bytes(16));
    }
    if (in_array('status', $parentCols, true)) {
        $insert['status'] = 'Active';
    }

    $placeholders = [];
    foreach (array_keys($insert) as $col) {
        $placeholders[] = ':' . $col;
    }

    $db->query("INSERT INTO parents (" . implode(', ', array_keys($insert)) . ")
                VALUES (" . implode(', ', $placeholders) . ")");
    foreach ($insert as $col => $val) {
        $db->bind(':' . $col, $val);
    }

    if ($db->execute()) {
        $_SESSION['flash_msg'] = "Parent profile for '$name' created successfully!";
        $_SESSION['flash_type'] = "success";
        redirect('/manage/parents');
    }
}

// Handle Student Linking
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['link_student'])) {
    $parent_id  = (int)($_POST['parent_id'] ?? 0);
    $student_id = (int)($_POST['student_id'] ?? 0);

    try {
        // Check if already linked
        $db->query("SELECT id FROM parent_student WHERE parent_id = :pid AND student_id = :sid LIMIT 1");
        $db->bind(':pid', $parent_id);
        $db->bind(':sid', $student_id);
        if ($db->single()) {
            $_SESSION['flash_msg'] = "This student is already linked to this guardian.";
            $_SESSION['flash_type'] = "warning";
        } else {
            $db->query("INSERT INTO parent_student (parent_id, student_id, relationship) VALUES (:pid, :sid, :rel)");
            $db->bind(':pid', $parent_id);
            $db->bind(':sid', $student_id);
            $db->bind(':rel', $_POST['relationship'] ?? 'Guardian');
            $db->execute();

            // Some deployments add an authorization column; set it only when present.
            if ($db->hasColumn('parent_student', 'auth_level') && isset($_POST['auth_level'])) {
                $db->query("UPDATE parent_student SET auth_level = :auth WHERE parent_id = :pid AND student_id = :sid");
                $db->bind(':auth', $_POST['auth_level']);
                $db->bind(':pid', $parent_id);
                $db->bind(':sid', $student_id);
                $db->execute();
            }

            $_SESSION['flash_msg'] = "Student successfully linked to parent!";
            $_SESSION['flash_type'] = "success";
        }
    } catch (PDOException $e) {
        $_SESSION['flash_msg'] = "Could not link student: " . $e->getMessage();
        $_SESSION['flash_type'] = "error";
    }
    redirect('/manage/parents');
}

// Handle Student Unlinking
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['unlink_student'])) {
    $parent_id  = (int)($_POST['parent_id'] ?? 0);
    $student_id = (int)($_POST['student_id'] ?? 0);

    try {
        $db->query("DELETE FROM parent_student WHERE parent_id = :pid AND student_id = :sid");
        $db->bind(':pid', $parent_id);
        $db->bind(':sid', $student_id);
        $db->execute();

        $_SESSION['flash_msg'] = "Student unlinked successfully!";
        $_SESSION['flash_type'] = "success";
    } catch (PDOException $e) {
        $_SESSION['flash_msg'] = "Could not unlink student: " . $e->getMessage();
        $_SESSION['flash_type'] = "error";
    }
    redirect('/manage/parents');
}

// Fetch Parents with Linked Students count
$db->query("SELECT p.*, (SELECT COUNT(*) FROM parent_student ps WHERE ps.parent_id = p.id) as child_count FROM parents p ORDER BY p.id DESC");
$allParents = $db->resultSet();

$limit = 20;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$totalParents = count($allParents);
$offset = ($page - 1) * $limit;
$parents = array_slice($allParents, $offset, $limit);

$db->query("SELECT id, first_name, last_name, student_id, admission_no FROM students ORDER BY first_name, last_name");
$students = $db->resultSet();

// Fetch all existing guardian-student links
$db->query("SELECT ps.parent_id, ps.student_id, ps.relationship,
                   CONCAT(s.first_name, ' ', s.last_name) AS student_name,
                   s.admission_no, s.student_id AS student_code,
                   c.class_name AS class_name
            FROM parent_student ps
            JOIN students s ON ps.student_id = s.id
            LEFT JOIN student_academic sa ON sa.student_id = s.id
            LEFT JOIN classes c ON sa.class_id = c.id
            ORDER BY s.first_name, s.last_name");
$linkedRows = $db->resultSet() ?: [];

$linkedMap = [];
foreach ($linkedRows as $lr) {
    $pid = (int)$lr->parent_id;
    if (!isset($linkedMap[$pid])) {
        $linkedMap[$pid] = [];
    }
    $linkedMap[$pid][] = [
        'student_id'   => (int)$lr->student_id,
        'name'         => trim($lr->student_name ?? ''),
        'admission_no' => $lr->admission_no ?? $lr->student_code ?? 'N/A',
        'class_name'   => $lr->class_name ?? '',
        'relationship' => $lr->relationship ?? 'Ward'
    ];
}

$activeParents = count(array_filter($allParents, fn($p) => ($p->status ?? 'Active') === 'Active'));
$totalLinkedChildren = array_sum(array_map(fn($p) => (int)$p->child_count, $allParents));
$avgLinking = $totalParents > 0 ? round($totalLinkedChildren / $totalParents, 1) : 0;

render_header("Parent Management");
?>

<div class="pb-20">

    <!-- PAGE HEADER -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Parent Registry</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Manage guardian access, authorization levels, and child linkages.</p>
            </div>
        </div>
        <button onclick="document.getElementById('parentModal').classList.remove('hidden')" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-sm font-semibold px-5 h-[42px] rounded-xl shadow transition-all cursor-pointer">
            <i class="fas fa-user-plus"></i> Add Parent
        </button>
    </div>

    <!-- STAT CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-indigo-50 text-indigo-700"><i class="fas fa-users"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($totalParents); ?></div>
                <div class="stat-label">Total Guardians</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-green-50 text-green-700"><i class="fas fa-user-check"></i></div>
            <div>
                <div class="stat-number" style="color:#006808;"><?php echo number_format($activeParents); ?></div>
                <div class="stat-label">Active Portals</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-child"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($totalLinkedChildren); ?></div>
                <div class="stat-label">Linked Children</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-link"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo $avgLinking; ?></div>
                <div class="stat-label">Avg. Wards/Parent</div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2">
            <div class="card p-0 overflow-hidden mb-0">
                <div class="p-4 border-b border-[#E6E8EC] flex items-center justify-between">
                    <h3 class="text-base font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">Authorized Guardians</h3>
                    <span class="pill pill-info"><?php echo count($parents); ?> Registered</span>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                            <tr>
                                <th>Parent / Guardian</th>
                                <th>Linked Children</th>
                                <th>Status</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($parents)): ?>
                                <tr>
                                    <td colspan="4" class="text-center py-10 text-slate-400">
                                        No guardian profiles established in the registry.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach($parents as $p): ?>
                                <?php $parentName = $p->full_name ?? trim(($p->first_name ?? '') . ' ' . ($p->last_name ?? '')); ?>
                                <tr>
                                    <td>
                                        <div class="font-semibold text-slate-800"><?php echo htmlspecialchars($parentName); ?></div>
                                        <div class="text-xs text-slate-400"><?php echo htmlspecialchars($p->phone ?? $p->email ?? 'No contact info'); ?></div>
                                    </td>
                                    <td>
                                        <div class="flex items-center gap-2">
                                            <span class="pill <?php echo (int)$p->child_count > 0 ? 'pill-success' : 'pill-warning'; ?>">
                                                <?php echo (int)$p->child_count; ?> linked
                                            </span>
                                            <button onclick="openLinking('<?php echo $p->id; ?>', '<?php echo htmlspecialchars(addslashes($parentName)); ?>')" class="inline-flex items-center gap-1 text-xs text-brand-blue hover:underline font-semibold cursor-pointer">
                                                <i class="fas fa-plus text-[10px]"></i> Link
                                            </button>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="pill <?php echo ($p->status ?? 'Active') === 'Active' ? 'pill-success' : 'pill-danger'; ?>">
                                            <?php echo htmlspecialchars($p->status ?? 'Active'); ?>
                                        </span>
                                    </td>
                                    <td class="text-right">
                                        <?php if (($p->status ?? 'Active') === 'Active'): ?>
                                            <a href="/manage/impersonate/parent/<?php echo urlencode((string) $p->id); ?>"
                                               title="Open the parent portal as this guardian (read-only monitoring)"
                                               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-50 border border-indigo-200 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-100 transition-all no-underline">
                                                <i class="fas fa-user-secret text-[10px]"></i> View Portal
                                            </a>
                                        <?php else: ?>
                                            <span class="text-[11px] text-slate-300">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php render_table_footer($totalParents, $page, $limit); ?>
            </div>
        </div>

        <div class="space-y-6">
            <div class="card mb-0">
                <h3 class="text-base font-bold text-slate-800 mb-3" style="font-family:'Marcellus',serif;">Guardian Portal Policy</h3>
                <p class="text-xs text-[#5a6678] leading-relaxed mb-4">
                    Linked guardians receive instant visibility into terminal attendance, academic reports, and school invoice schedules.
                </p>
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-600">Access Security</span>
                    <span class="pill pill-success">Enforced</span>
                </div>
            </div>
            
            <div class="card mb-0 bg-blue-50/50 border-blue-100">
                <div class="flex items-start gap-3">
                    <div class="w-9 h-9 rounded-xl bg-blue-100 text-blue-800 flex items-center justify-center shrink-0">
                        <i class="fas fa-shield-halved"></i>
                    </div>
                    <div>
                        <h4 class="text-sm font-bold text-slate-800 mb-1">Ward Security Oversight</h4>
                        <p class="text-xs text-[#5a6678] m-0 leading-relaxed">
                            Parents can view performance metrics and fee balances, but cannot modify marks or attendance records.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Parent Create Modal -->
<div id="parentModal" class="modal-overlay hidden">
    <div class="modal-box max-w-xl">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">Onboard Parent</h3>
            <button onclick="document.getElementById('parentModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-600 text-xl font-bold border-none bg-transparent cursor-pointer">&times;</button>
        </div>
        <form action="" method="POST" class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label style="margin-top:0;">Full Name <span class="text-red-500">*</span></label>
                    <input type="text" name="full_name" required placeholder="e.g. Chief Adebayo Adeleke">
                </div>
                <div>
                    <label style="margin-top:0;">Email Address <span class="text-red-500">*</span></label>
                    <input type="email" name="email" required placeholder="guardian@email.com">
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label style="margin-top:0;">Phone Number <span class="text-red-500">*</span></label>
                    <input type="text" name="phone" required placeholder="e.g. 08012345678">
                </div>
                <div>
                    <label style="margin-top:0;">Portal Password <span class="text-red-500">*</span></label>
                    <input type="password" name="password" required placeholder="Minimum 6 characters">
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label style="margin-top:0;">Gender</label>
                    <select name="gender">
                        <option value="Male">Male</option>
                        <option value="Female">Female</option>
                    </select>
                </div>
                <div>
                    <label style="margin-top:0;">NIN (Optional)</label>
                    <input type="text" name="nin" placeholder="National Identity Number">
                </div>
            </div>
            <div class="pt-3 flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('parentModal').classList.add('hidden')" class="px-4 py-2 rounded-lg bg-slate-100 text-slate-700 text-xs font-semibold hover:bg-slate-200 border-none cursor-pointer">Cancel</button>
                <button type="submit" name="create_parent">Register Guardian Account</button>
            </div>
        </form>
    </div>
</div>

<!-- Linking Modal -->
<div id="linkModal" class="modal-overlay hidden">
    <div class="modal-box max-w-lg">
        <div class="flex justify-between items-center mb-3">
            <h3 class="text-lg font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">Guardian & Student Linkage</h3>
            <button onclick="document.getElementById('linkModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-600 text-xl font-bold border-none bg-transparent cursor-pointer">&times;</button>
        </div>
        <div id="linkParentName" class="text-xs font-semibold text-blue-900 bg-blue-50 border border-blue-100 p-2.5 rounded-lg mb-4 flex items-center gap-2">
            <i class="fas fa-user-shield text-blue-600"></i>
            <span id="linkParentNameText"></span>
        </div>

        <!-- Currently Linked Wards Section -->
        <div class="mb-5">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Currently Linked Wards</span>
                <span id="linkedCountBadge" class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600">0 Linked</span>
            </div>
            <div id="linkedWardsContainer" class="space-y-2 max-h-44 overflow-y-auto pr-1">
                <!-- Populated dynamically via JS -->
            </div>
        </div>

        <!-- Link New Student Section -->
        <div class="border-t border-slate-200 pt-4">
            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3 m-0">Link Another Student</h4>
            <form action="" method="POST" class="space-y-4">
                <input type="hidden" name="parent_id" id="linkParentId">
                <div>
                    <label style="margin-top:0;">Select Ward / Student <span class="text-red-500">*</span></label>
                    <select name="student_id" required>
                        <option value="">— Select Student —</option>
                        <?php foreach($students as $s): ?>
                        <?php $studentLabel = trim(($s->first_name ?? '') . ' ' . ($s->last_name ?? '')); ?>
                        <option value="<?php echo $s->id; ?>">
                            <?php echo htmlspecialchars($studentLabel); ?> (<?php echo htmlspecialchars($s->admission_no ?? $s->student_id ?? ''); ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label style="margin-top:0;">Relationship</label>
                        <select name="relationship">
                            <option value="Parent / Guardian">Parent / Guardian</option>
                            <option value="Guardian">Guardian</option>
                            <option value="Sponsor">Sponsor</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div>
                        <label style="margin-top:0;">Authorization</label>
                        <select name="auth_level">
                            <option value="View Only">View Performance</option>
                            <option value="Payment Access">View + Pay Fees</option>
                            <option value="Full Access">All Permissions</option>
                        </select>
                    </div>
                </div>
                <div class="pt-3 flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('linkModal').classList.add('hidden')" class="px-4 py-2 rounded-lg bg-slate-100 text-slate-700 text-xs font-semibold hover:bg-slate-200 border-none cursor-pointer">Cancel</button>
                    <button type="submit" name="link_student">Confirm Parental Link</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const linkedWardsData = <?php echo json_encode($linkedMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/[&<>"']/g, function(m) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
        });
    }

    function openLinking(id, name) {
        document.getElementById('linkModal').classList.remove('hidden');
        document.getElementById('linkParentId').value = id;
        document.getElementById('linkParentNameText').innerText = "Guardian: " + name;

        const container = document.getElementById('linkedWardsContainer');
        const badge = document.getElementById('linkedCountBadge');
        const wards = linkedWardsData[id] || [];

        badge.innerText = wards.length + (wards.length === 1 ? ' Ward Linked' : ' Wards Linked');

        if (wards.length === 0) {
            container.innerHTML = `
                <div class="p-3 text-center text-xs text-slate-400 bg-slate-50 rounded-xl border border-dashed border-slate-200">
                    <i class="fas fa-user-slash text-slate-300 mr-1.5"></i> No wards currently linked to this guardian.
                </div>`;
        } else {
            let html = '';
            wards.forEach(w => {
                html += `
                    <div class="flex items-center justify-between p-2.5 rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-slate-50 transition-all">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold text-xs shrink-0">
                                <i class="fas fa-graduation-cap"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="text-xs font-bold text-slate-800 truncate">${escapeHtml(w.name)}</div>
                                <div class="text-[11px] text-slate-400 truncate">
                                    ${escapeHtml(w.admission_no)}${w.class_name ? ` • <span class="text-slate-600 font-medium">${escapeHtml(w.class_name)}</span>` : ''} • <span class="text-emerald-700 font-medium">${escapeHtml(w.relationship)}</span>
                                </div>
                            </div>
                        </div>
                        <form action="" method="POST" onsubmit="return confirm('Unlink ${escapeHtml(w.name)} from this guardian?');" class="shrink-0 m-0">
                            <input type="hidden" name="parent_id" value="${id}">
                            <input type="hidden" name="student_id" value="${w.student_id}">
                            <button type="submit" name="unlink_student" class="text-xs text-rose-600 hover:text-rose-800 bg-white hover:bg-rose-50 border border-rose-200 hover:border-rose-300 px-2.5 py-1 rounded-lg transition-all font-semibold flex items-center gap-1 cursor-pointer" title="Remove Link">
                                <i class="fas fa-unlink text-[10px]"></i> Unlink
                            </button>
                        </form>
                    </div>`;
            });
            container.innerHTML = html;
        }
    }
</script>

<?php render_footer(); ?>
