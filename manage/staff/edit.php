<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
// Optional: only present once deployed. A missing include must not fatal the form.
if (is_file(__DIR__ . '/../../includes/ng_location_select.php')) {
    require_once __DIR__ . '/../../includes/ng_location_select.php';
}
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

// Robust identifier retrieval from GET or URL path (/manage/staff/edit/{uuid})
$targetUuid = $_GET['uuid'] ?? $_GET['id'] ?? '';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$parts = explode('/', trim($uriPath, '/'));
$last = end($parts);
if ($last !== false && $last !== 'edit' && $last !== 'edit.php') {
    $targetUuid = urldecode($last);
}

// Canonical redirect: if visited with ?uuid= or ?id= directly on /manage/staff/edit, 301 redirect to clean REST route
if (!empty($_GET['uuid']) && ($last === 'edit' || $last === 'edit.php')) {
    header("Location: /manage/staff/edit/" . urlencode($_GET['uuid']), true, 301);
    exit;
}

if ($targetUuid === '') {
    redirect('/manage/staff', 'Personnel identifier missing.', 'error');
}

$db = new Database();

// High-precision registry fetch for editing
$staffEditParts = [
    's.id AS staff_pk',
    's.uuid AS staff_uuid',
];
$staffEditParts = array_merge($staffEditParts, dbSelectColumns('staff', 's', [
    'staff_id'      => 'staff_id',
    'first_name'    => 'first_name',
    'last_name'     => 'last_name',
    'gender'        => 'gender',
    'date_of_birth' => 'date_of_birth',
    'passport'      => 'passport',
    'status'        => 'status',
    'created_at'    => 'created_at',
    'username'      => 'username',
]));
$staffEditParts = array_merge($staffEditParts, dbSelectColumns('staff_employment', 'se', [
    'role'            => 'role',
    'employment_type' => 'employment_type',
    'date_employed'   => 'date_employed',
    'salary'          => 'salary',
]));
$staffEditParts = array_merge($staffEditParts, dbSelectColumns('staff_contact', 'sc', [
    'phone'               => 'phone',
    'email'               => 'contact_email',
    'residential_address' => 'residential_address',
    'state_of_origin'     => 'state_of_origin',
    'lga'                 => 'lga',
]));
$staffEditParts = array_merge($staffEditParts, dbSelectColumns('staff_academic', 'sa', [
    'subjects_assigned' => 'subjects_assigned',
    'classes_assigned'  => 'classes_assigned',
    'is_class_teacher'  => 'is_class_teacher',
]));
$staffEditParts = array_merge($staffEditParts, dbSelectColumns('staff_education', 'sed', [
    'highest_qualification' => 'highest_qualification',
    'course_of_study'       => 'course_of_study',
    'institution_attended'  => 'institution_attended',
    'year_graduated'        => 'year_graduated',
    'certifications'        => 'certifications',
]));
$staffEditParts = array_merge($staffEditParts, dbSelectColumns('staff_bank', 'sb', [
    'bank_name'      => 'bank_name',
    'account_number' => 'account_number',
    'account_name'   => 'account_name',
    'bvn'            => 'bvn',
    'nin'            => 'nin',
]));

$staffEditLookup = "SELECT " . implode(",\n                   ", $staffEditParts) . "
            FROM staff s 
            LEFT JOIN staff_employment se ON s.id = se.staff_id
            LEFT JOIN staff_contact sc ON s.id = sc.staff_id
            LEFT JOIN staff_academic sa ON s.id = sa.staff_id
            LEFT JOIN staff_education sed ON s.id = sed.staff_id
            LEFT JOIN staff_bank sb ON s.id = sb.staff_id
            WHERE s.uuid = :val OR s.staff_id = :val";
if (ctype_digit($targetUuid)) {
    $staffEditLookup .= " OR s.id = :numid";
}
$staffEditLookup .= "\n            LIMIT 1";

$db->query($staffEditLookup);
$db->bind(':val', $targetUuid);
if (ctype_digit($targetUuid)) {
    $db->bind(':numid', (int) $targetUuid);
}
$s = $db->single();

if (!$s) {
    redirect('/manage/staff', 'Personnel record not localized in registry.', 'error');
}

// Restore conventional aliases (the joined `*.id` used to shadow s.id -> NULL,
// which made every UPDATE target NULL and silently save nothing).
$s->id   = $s->staff_pk;
$s->uuid = $s->staff_uuid;

$staffEditExact = ($targetUuid === (string) $s->uuid)
    || ($targetUuid === (string) ($s->staff_id ?? ''))
    || (ctype_digit($targetUuid) && (int) $targetUuid === (int) $s->id);
if (!$staffEditExact) {
    redirect('/manage/staff', 'Personnel record not localized in registry.', 'error');
}
if (!$s->id) {
    redirect('/manage/staff', 'Personnel record is missing an internal identifier.', 'error');
}

// Handle Record Update logic
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_update'])) {
    try {
        $db->beginTransaction();

        $passport = $s->passport;
        if (isset($_FILES['passport']) && $_FILES['passport']['error'] == 0) {
            $ext = strtolower(pathinfo($_FILES['passport']['name'], PATHINFO_EXTENSION));
            $passport = "STF_UPD_" . time() . "_" . $s->staff_id . "." . $ext;
            $uploadDir = __DIR__ . '/../../assets/img/passports/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            move_uploaded_file($_FILES['passport']['tmp_name'], $uploadDir . $passport);
        }

        // Update Identity with dynamic column detection for migration resilience
        $username = trim($_POST['username'] ?? '');
        if (empty($username)) {
            $username = $s->username;
        }

        $staffCols = [];
        try {
            $db->query("SHOW COLUMNS FROM staff");
            $colRows = $db->resultSet();
            foreach ($colRows as $cr) {
                $staffCols[] = $cr->Field;
            }
        } catch (Exception $e) {}

        $fields = ["first_name = :fname", "last_name = :lname", "status = :status", "username = :user"];
        if (in_array('gender', $staffCols)) $fields[] = "gender = :gender";
        if (in_array('date_of_birth', $staffCols)) $fields[] = "date_of_birth = :dob";
        if (in_array('passport', $staffCols)) $fields[] = "passport = :pict";

        $db->query("UPDATE staff SET " . implode(', ', $fields) . " WHERE id = :id");
        $db->bind(':fname', trim($_POST['first_name'] ?? ''));
        $db->bind(':lname', trim($_POST['last_name'] ?? ''));
        $db->bind(':status', $_POST['status'] ?? 'Active');
        $db->bind(':user', $username);
        $db->bind(':id', $s->id);
        if (in_array('gender', $staffCols)) $db->bind(':gender', $_POST['gender'] ?? 'Male');
        if (in_array('date_of_birth', $staffCols)) $db->bind(':dob', !empty($_POST['dob']) ? $_POST['dob'] : NULL);
        if (in_array('passport', $staffCols)) $db->bind(':pict', $passport);
        $db->execute();

        // Update Password if provided
        if (!empty($_POST['password'])) {
            $db->query("UPDATE staff SET password = :pass WHERE id = :id");
            $db->bind(':pass', password_hash($_POST['password'], PASSWORD_DEFAULT));
            $db->bind(':id', $s->id);
            $db->execute();
        }

        // Update Contact 
        $db->query("INSERT INTO staff_contact (staff_id, phone, email, residential_address, state_of_origin, lga) 
                    VALUES (:id, :ph, :em, :addr, :st, :lg) 
                    ON DUPLICATE KEY UPDATE phone = VALUES(phone), email = VALUES(email), residential_address = VALUES(residential_address), state_of_origin = VALUES(state_of_origin), lga = VALUES(lga)");
        $db->bind(':ph', trim($_POST['phone'] ?? ''));
        $db->bind(':em', trim($_POST['email'] ?? ''));
        $db->bind(':addr', trim($_POST['residential_address'] ?? ''));
        $db->bind(':st', trim($_POST['state_of_origin'] ?? ''));
        $db->bind(':lg', trim($_POST['lga'] ?? ''));
        $db->bind(':id', $s->id);
        $db->execute();

        // Update Employment 
        $db->query("INSERT INTO staff_employment (staff_id, role, employment_type, salary) 
                    VALUES (:id, :role, :type, :sal) 
                    ON DUPLICATE KEY UPDATE role = VALUES(role), employment_type = VALUES(employment_type), salary = VALUES(salary)");
        $db->bind(':role', $_POST['role'] ?? 'Teacher');
        $db->bind(':type', $_POST['employment_type'] ?? 'Full-time');
        $db->bind(':sal', (float)($_POST['salary'] ?? 0));
        $db->bind(':id', $s->id);
        $db->execute();

        // Update Academic 
        $db->query("INSERT INTO staff_academic (staff_id, is_class_teacher) 
                    VALUES (:id, :ict) 
                    ON DUPLICATE KEY UPDATE is_class_teacher = VALUES(is_class_teacher)");
        $db->bind(':ict', $_POST['is_class_teacher'] ?? 'No');
        $db->bind(':id', $s->id);
        $db->execute();

        // Update Education 
        $db->query("INSERT INTO staff_education (staff_id, highest_qualification, course_of_study, institution_attended, year_graduated, certifications) 
                    VALUES (:id, :qual, :course, :inst, :year, :certs) 
                    ON DUPLICATE KEY UPDATE highest_qualification = VALUES(highest_qualification), course_of_study = VALUES(course_of_study), institution_attended = VALUES(institution_attended), year_graduated = VALUES(year_graduated), certifications = VALUES(certifications)");
        $db->bind(':qual', trim($_POST['highest_qualification'] ?? ''));
        $db->bind(':course', trim($_POST['course_of_study'] ?? ''));
        $db->bind(':inst', trim($_POST['institution_attended'] ?? ''));
        $db->bind(':year', !empty($_POST['year_graduated']) ? (int)$_POST['year_graduated'] : NULL);
        $db->bind(':certs', trim($_POST['certifications'] ?? ''));
        $db->bind(':id', $s->id);
        $db->execute();

        // Update Bank & Identity
        $db->query("INSERT INTO staff_bank (staff_id, bank_name, account_number, account_name, bvn, nin) 
                    VALUES (:id, :bname, :acnum, :aname, :bvn, :nin) 
                    ON DUPLICATE KEY UPDATE bank_name = VALUES(bank_name), account_number = VALUES(account_number), account_name = VALUES(account_name), bvn = VALUES(bvn), nin = VALUES(nin)");
        $db->bind(':bname', trim($_POST['bank_name'] ?? ''));
        $db->bind(':acnum', trim($_POST['account_number'] ?? ''));
        $db->bind(':aname', trim($_POST['account_name'] ?? ''));
        $db->bind(':bvn', trim($_POST['bvn'] ?? ''));
        $db->bind(':nin', trim($_POST['nin'] ?? ''));
        $db->bind(':id', $s->id);
        $db->execute();

        $db->commit();
        if (function_exists('logActivity')) {
            logActivity('admin', $_SESSION['admin_id'], "Updated personnel record: " . $s->staff_id);
        }
        $_SESSION['flash_msg'] = "Personnel profile updated successfully!";
        $_SESSION['flash_type'] = "success";
        redirect('/manage/staff/view/' . urlencode($s->uuid));
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        $_SESSION['flash_msg'] = "Error updating profile: " . $e->getMessage();
        $_SESSION['flash_type'] = "error";
    }
}

$fullName = trim(($s->first_name ?? '') . ' ' . ($s->last_name ?? ''));
render_header("Edit Staff: " . $fullName);
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Edit Staff Profile &mdash; <?php echo htmlspecialchars($fullName); ?>
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Staff ID: <strong class="text-brand-blue font-mono"><?php echo htmlspecialchars($s->staff_id); ?></strong> &middot; Modify credentials, roles, and profile details.
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/manage/staff/view/<?php echo urlencode($s->uuid); ?>" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-eye text-xs"></i> View Dossier
            </a>
            <a href="/manage/staff" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-slate-700 hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-arrow-left text-xs"></i> Directory
            </a>
        </div>
    </div>

    <form action="" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

        <!-- MAIN FORM BODY (8 COLS) -->
        <div class="lg:col-span-8 space-y-6">

            <!-- SECTION 1: PERSONAL INFORMATION -->
            <div class="card p-6">
                <h3 class="text-base font-bold text-slate-800 mb-4 m-0 flex items-center gap-2" style="font-family:'Marcellus',serif;">
                    <i class="fas fa-user-circle text-amber-500"></i> Personal Information
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label style="margin-top:0;">First Name <span class="text-red-500">*</span></label>
                        <input type="text" name="first_name" value="<?php echo htmlspecialchars($s->first_name ?? ''); ?>" required>
                    </div>
                    <div>
                        <label style="margin-top:0;">Last Name (Surname) <span class="text-red-500">*</span></label>
                        <input type="text" name="last_name" value="<?php echo htmlspecialchars($s->last_name ?? ''); ?>" required>
                    </div>
                    <div>
                        <label style="margin-top:0;">Gender <span class="text-red-500">*</span></label>
                        <select name="gender">
                            <option value="Male" <?php echo ($s->gender === 'Male') ? 'selected' : ''; ?>>Male</option>
                            <option value="Female" <?php echo ($s->gender === 'Female') ? 'selected' : ''; ?>>Female</option>
                        </select>
                    </div>
                    <div>
                        <label style="margin-top:0;">Date of Birth</label>
                        <input type="date" name="dob" value="<?php echo htmlspecialchars($s->date_of_birth ?? ''); ?>">
                    </div>
                    <div>
                        <label style="margin-top:0;">Phone Number <span class="text-red-500">*</span></label>
                        <input type="tel" name="phone" value="<?php echo htmlspecialchars($s->phone ?? ''); ?>" required>
                    </div>
                    <div>
                        <label style="margin-top:0;">Official Email <span class="text-red-500">*</span></label>
                        <input type="email" name="email" value="<?php echo htmlspecialchars($s->contact_email ?? ''); ?>" required>
                    </div>
                    <div class="md:col-span-2">
                        <label style="margin-top:0;">Residential Address</label>
                        <textarea name="residential_address" rows="2"><?php echo htmlspecialchars($s->residential_address ?? ''); ?></textarea>
                    </div>
                    <div>
                        <?php if (function_exists('ngLocationFields')): ?>
                            <?php ngLocationFields($s->state_of_origin ?? '', $s->lga ?? '', 'contents'); ?>
                        <?php else: ?>
                            <label style="margin-top:0;">State of Origin</label><input type="text" name="state_of_origin" value="<?php echo htmlspecialchars($s->state_of_origin ?? ''); ?>">
                            <label style="margin-top:0;">L.G.A</label><input type="text" name="lga" value="<?php echo htmlspecialchars($s->lga ?? ''); ?>">
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- SECTION 2: EDUCATION & QUALIFICATIONS -->
            <div class="card p-6">
                <h3 class="text-base font-bold text-slate-800 mb-4 m-0 flex items-center gap-2" style="font-family:'Marcellus',serif;">
                    <i class="fas fa-graduation-cap text-indigo-500"></i> Educational Qualifications
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label style="margin-top:0;">Highest Qualification</label>
                        <input type="text" name="highest_qualification" value="<?php echo htmlspecialchars($s->highest_qualification ?? ''); ?>" placeholder="e.g. B.Ed, B.Sc, M.Ed, NCE">
                    </div>
                    <div>
                        <label style="margin-top:0;">Course of Study</label>
                        <input type="text" name="course_of_study" value="<?php echo htmlspecialchars($s->course_of_study ?? ''); ?>" placeholder="e.g. Mathematics Education">
                    </div>
                    <div>
                        <label style="margin-top:0;">Institution Attended</label>
                        <input type="text" name="institution_attended" value="<?php echo htmlspecialchars($s->institution_attended ?? ''); ?>">
                    </div>
                    <div>
                        <label style="margin-top:0;">Graduation Year</label>
                        <input type="number" name="year_graduated" value="<?php echo htmlspecialchars($s->year_graduated ?? ''); ?>" min="1970" max="<?php echo date('Y'); ?>">
                    </div>
                    <div class="md:col-span-2">
                        <label style="margin-top:0;">Certifications & Accreditations</label>
                        <input type="text" name="certifications" value="<?php echo htmlspecialchars($s->certifications ?? ''); ?>">
                    </div>
                </div>
            </div>

            <!-- SECTION 3: BANK & IDENTITY -->
            <div class="card p-6">
                <h3 class="text-base font-bold text-slate-800 mb-4 m-0 flex items-center gap-2" style="font-family:'Marcellus',serif;">
                    <i class="fas fa-file-invoice-dollar text-emerald-600"></i> Payroll & Banking Information
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label style="margin-top:0;">Bank Name</label>
                        <input type="text" name="bank_name" value="<?php echo htmlspecialchars($s->bank_name ?? ''); ?>">
                    </div>
                    <div>
                        <label style="margin-top:0;">Account Number</label>
                        <input type="text" name="account_number" value="<?php echo htmlspecialchars($s->account_number ?? ''); ?>">
                    </div>
                    <div>
                        <label style="margin-top:0;">Account Name</label>
                        <input type="text" name="account_name" value="<?php echo htmlspecialchars($s->account_name ?? ''); ?>">
                    </div>
                    <div>
                        <label style="margin-top:0;">NIN / BVN</label>
                        <input type="text" name="nin" value="<?php echo htmlspecialchars($s->nin ?: $s->bvn ?: ''); ?>">
                    </div>
                </div>
            </div>

        </div>

        <!-- SIDEBAR: PASSPORT & SETTINGS (4 COLS) -->
        <div class="lg:col-span-4 space-y-6">

            <!-- PASSPORT PHOTO -->
            <div class="card p-6 text-center">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-4 m-0">Official Passport</h3>
                <div class="w-32 h-32 mx-auto bg-slate-50 rounded-2xl border-2 border-dashed border-slate-300 flex flex-col items-center justify-center relative overflow-hidden group mb-3 cursor-pointer hover:border-brand-blue transition-all">
                    <?php if (passport_url((string) ($s->passport ?? '')) !== ''): ?>
                        <img src="<?php echo htmlspecialchars(passport_url((string) $s->passport), ENT_QUOTES, 'UTF-8'); ?>" id="currentPassportImg" class="w-full h-full object-cover">
                    <?php else: ?>
                        <i class="fas fa-camera text-2xl text-slate-300 mb-1"></i>
                        <span class="text-[11px] font-semibold text-slate-400">Upload Photo</span>
                    <?php endif; ?>
                    <input type="file" name="passport" accept="image/*" data-upload="image" class="absolute inset-0 opacity-0 cursor-pointer" onchange="preview(this)">
                    <div id="p-preview" class="absolute inset-0 hidden bg-white">
                        <img class="w-full h-full object-cover">
                    </div>
                </div>
                <p class="text-[11px] text-slate-400 m-0 leading-tight">Click photo to replace.<br>Max size: 2MB.</p>
            </div>

            <!-- EMPLOYMENT & PORTAL SETUP -->
            <div class="card p-6 bg-slate-50/70 border-slate-200">
                <h3 class="text-xs font-bold uppercase tracking-wider text-brand-blue mb-4 m-0 flex items-center gap-2">
                    <i class="fas fa-briefcase"></i> Employment Setup
                </h3>
                <div class="space-y-4">
                    <div>
                        <label style="margin-top:0;">Staff Role <span class="text-red-500">*</span></label>
                        <select name="role" required>
                            <option value="Teacher" <?php echo ($s->role === 'Teacher') ? 'selected' : ''; ?>>Teacher</option>
                            <option value="Class Teacher" <?php echo ($s->role === 'Class Teacher') ? 'selected' : ''; ?>>Class Teacher</option>
                            <option value="Admin" <?php echo ($s->role === 'Admin') ? 'selected' : ''; ?>>Administrator</option>
                            <option value="Principal" <?php echo ($s->role === 'Principal') ? 'selected' : ''; ?>>Principal</option>
                            <option value="Vice Principal" <?php echo ($s->role === 'Vice Principal') ? 'selected' : ''; ?>>Vice Principal</option>
                            <option value="Accountant" <?php echo ($s->role === 'Accountant') ? 'selected' : ''; ?>>Accountant</option>
                        </select>
                    </div>
                    <div>
                        <label style="margin-top:0;">Employment Type</label>
                        <select name="employment_type">
                            <option value="Full-time" <?php echo ($s->employment_type === 'Full-time') ? 'selected' : ''; ?>>Full-time</option>
                            <option value="Part-time" <?php echo ($s->employment_type === 'Part-time') ? 'selected' : ''; ?>>Part-time</option>
                            <option value="Contract" <?php echo ($s->employment_type === 'Contract') ? 'selected' : ''; ?>>Contract</option>
                        </select>
                    </div>
                    <div>
                        <label style="margin-top:0;">Class Teacher Status</label>
                        <select name="is_class_teacher">
                            <option value="No" <?php echo ($s->is_class_teacher !== 'Yes') ? 'selected' : ''; ?>>No</option>
                            <option value="Yes" <?php echo ($s->is_class_teacher === 'Yes') ? 'selected' : ''; ?>>Yes</option>
                        </select>
                    </div>
                    <div>
                        <label style="margin-top:0;">Monthly Salary (₦)</label>
                        <input type="number" name="salary" value="<?php echo htmlspecialchars($s->salary ?? ''); ?>" step="0.01">
                    </div>
                    <div>
                        <label style="margin-top:0;">Account Status</label>
                        <select name="status">
                            <option value="Active" <?php echo ($s->status === 'Active') ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo ($s->status === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                            <option value="Suspended" <?php echo ($s->status === 'Suspended') ? 'selected' : ''; ?>>Suspended</option>
                        </select>
                    </div>

                    <div class="pt-4 border-t border-slate-200">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-brand-blue mb-3 m-0">Portal Access</h4>
                        <div class="space-y-3">
                            <div>
                                <label style="margin-top:0;">Username</label>
                                <input type="text" name="username" value="<?php echo htmlspecialchars($s->username ?? ''); ?>">
                            </div>
                            <div>
                                <label style="margin-top:0;">Change Password</label>
                                <input type="password" name="password" placeholder="Leave blank to keep current">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pt-6">
                    <button type="submit" name="submit_update" class="w-full bg-brand-blue hover:bg-brand-blue/90 text-white font-semibold py-3 px-4 rounded-xl shadow transition-all flex items-center justify-center gap-2 cursor-pointer">
                        <i class="fas fa-save"></i> Save Changes
                    </button>
                </div>
            </div>

        </div>

    </form>
</div>

<script>
function preview(input) {
    if (input.files && input.files[0]) {
        var r = new FileReader();
        r.onload = e => {
            const previewBox = document.querySelector('#p-preview');
            previewBox.querySelector('img').src = e.target.result;
            previewBox.classList.remove('hidden');
            const cur = document.getElementById('currentPassportImg');
            if (cur) cur.style.display = 'none';
        };
        r.readAsDataURL(input.files[0]);
    }
}
</script>

<?php if (function_exists('ngLocationScript')) { ngLocationScript(); } ?>
<?php render_footer(); ?>
