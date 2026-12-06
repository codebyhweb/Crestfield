<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
// Optional: only present once deployed. A missing include must not fatal the form.
if (is_file(__DIR__ . '/../../includes/ng_location_select.php')) {
    require_once __DIR__ . '/../../includes/ng_location_select.php';
}
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['onboard_staff'])) {
    try {
        $db->beginTransaction();

        // 1. Generate Staff ID
        $db->query("SELECT COUNT(id) as total FROM staff");
        $count = (int)($db->single()->total ?? 0) + 1;
        $staffId = "STF-" . date('y') . "-" . str_pad($count, 3, '0', STR_PAD_LEFT);
        $uuid = bin2hex(random_bytes(18));

        // 2. Handle Passport
        $passport = '';
        if (isset($_FILES['passport']) && $_FILES['passport']['error'] == 0) {
            $ext = strtolower(pathinfo($_FILES['passport']['name'], PATHINFO_EXTENSION));
            $passport = "STF_" . $staffId . "." . $ext;
            $uploadDir = __DIR__ . '/../../assets/img/passports/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            move_uploaded_file($_FILES['passport']['tmp_name'], $uploadDir . $passport);
        }

        // 3. Core Staff
        $username = trim($_POST['username'] ?? '');
        if (empty($username)) {
            $username = strtolower($staffId);
        }
        $password = !empty($_POST['password']) ? password_hash($_POST['password'], PASSWORD_DEFAULT) : password_hash('staff123', PASSWORD_DEFAULT);

        $db->query("INSERT INTO staff (uuid, staff_id, first_name, last_name, gender, date_of_birth, passport, username, password, role_permissions, status) 
                    VALUES (:uuid, :sid, :fname, :lname, :gender, :dob, :pict, :user, :pass, :role, :status)");
        $db->bind(':uuid', $uuid);
        $db->bind(':sid', $staffId);
        $db->bind(':fname', trim($_POST['first_name'] ?? ''));
        $db->bind(':lname', trim($_POST['last_name'] ?? ''));
        $db->bind(':gender', $_POST['gender'] ?? 'Male');
        $db->bind(':dob', !empty($_POST['dob']) ? $_POST['dob'] : NULL);
        $db->bind(':pict', $passport);
        $db->bind(':user', $username);
        $db->bind(':pass', $password);
        $db->bind(':role', $_POST['role'] ?? 'Teacher');
        $db->bind(':status', $_POST['status'] ?? 'Active');
        $db->execute();
        $internalId = $db->lastInsertId();

        // 4. Contact
        $db->query("INSERT INTO staff_contact (staff_id, phone, email, residential_address, state_of_origin, lga) VALUES (:sid, :ph, :em, :addr, :st, :lg)");
        $db->bind(':sid', $internalId);
        $db->bind(':ph', trim($_POST['phone'] ?? ''));
        $db->bind(':em', trim($_POST['email'] ?? ''));
        $db->bind(':addr', trim($_POST['residential_address'] ?? ''));
        $db->bind(':st', trim($_POST['state_of_origin'] ?? ''));
        $db->bind(':lg', trim($_POST['lga'] ?? ''));
        $db->execute();

        // 5. Employment
        $db->query("INSERT INTO staff_employment (staff_id, role, employment_type, date_employed, salary) VALUES (:sid, :role, :type, :date, :sal)");
        $db->bind(':sid', $internalId);
        $db->bind(':role', $_POST['role'] ?? 'Teacher');
        $db->bind(':type', $_POST['employment_type'] ?? 'Full-time');
        $db->bind(':date', !empty($_POST['date_employed']) ? $_POST['date_employed'] : date('Y-m-d'));
        $db->bind(':sal', (float)($_POST['salary'] ?? 0));
        $db->execute();

        // 6. Academic
        $db->query("INSERT INTO staff_academic (staff_id, subjects_assigned, classes_assigned, is_class_teacher) VALUES (:sid, :subj, :cls, :ict)");
        $db->bind(':sid', $internalId);
        $db->bind(':subj', ''); 
        $db->bind(':cls', ''); 
        $db->bind(':ict', $_POST['is_class_teacher'] ?? 'No');
        $db->execute();

        // 7. Education
        $db->query("INSERT INTO staff_education (staff_id, highest_qualification, course_of_study, institution_attended, year_graduated, certifications) VALUES (:sid, :qual, :course, :inst, :year, :certs)");
        $db->bind(':sid', $internalId);
        $db->bind(':qual', trim($_POST['highest_qualification'] ?? ''));
        $db->bind(':course', trim($_POST['course_of_study'] ?? ''));
        $db->bind(':inst', trim($_POST['institution_attended'] ?? ''));
        $db->bind(':year', !empty($_POST['year_graduated']) ? (int)$_POST['year_graduated'] : NULL);
        $db->bind(':certs', trim($_POST['certifications'] ?? ''));
        $db->execute();

        // 8. Bank & Identity
        $db->query("INSERT INTO staff_bank (staff_id, bank_name, account_number, account_name, bvn, nin) VALUES (:sid, :bn, :an, :name, :bvn, :nin)");
        $db->bind(':sid', $internalId);
        $db->bind(':bn', trim($_POST['bank_name'] ?? ''));
        $db->bind(':an', trim($_POST['account_number'] ?? ''));
        $db->bind(':name', trim($_POST['account_name'] ?? ''));
        $db->bind(':bvn', trim($_POST['bvn'] ?? ''));
        $db->bind(':nin', trim($_POST['nin'] ?? ''));
        $db->execute();

        $db->commit();
        if (function_exists('logActivity')) {
            logActivity('admin', $_SESSION['admin_id'], "Staff Onboarded: ".($_POST['first_name'] ?? '')." ".($_POST['last_name'] ?? ''));
        }
        $_SESSION['flash_msg'] = "Staff member successfully onboarded with ID $staffId!";
        $_SESSION['flash_type'] = "success";
        redirect('/manage/staff');
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        $_SESSION['flash_msg'] = "Error during onboarding: " . $e->getMessage();
        $_SESSION['flash_type'] = "error";
        redirect('/manage/staff/add');
    }
}

render_header("Staff Onboarding");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Onboard Staff Personnel</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Create a complete personnel profile, credentials, and institutional role.</p>
            </div>
        </div>
        <a href="/manage/staff" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-arrow-left text-xs"></i> Back to Directory
        </a>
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
                        <input type="text" name="first_name" required placeholder="e.g. Samuel">
                    </div>
                    <div>
                        <label style="margin-top:0;">Last Name (Surname) <span class="text-red-500">*</span></label>
                        <input type="text" name="last_name" required placeholder="e.g. Balogun">
                    </div>
                    <div>
                        <label style="margin-top:0;">Gender <span class="text-red-500">*</span></label>
                        <select name="gender">
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                        </select>
                    </div>
                    <div>
                        <label style="margin-top:0;">Date of Birth</label>
                        <input type="date" name="dob">
                    </div>
                    <div>
                        <label style="margin-top:0;">Phone Number <span class="text-red-500">*</span></label>
                        <input type="tel" name="phone" required placeholder="e.g. 08012345678">
                    </div>
                    <div>
                        <label style="margin-top:0;">Official Email <span class="text-red-500">*</span></label>
                        <input type="email" name="email" required placeholder="staff@school.com">
                    </div>
                    <div class="md:col-span-2">
                        <label style="margin-top:0;">Residential Address</label>
                        <textarea name="residential_address" rows="2" placeholder="Street name, landmark, area"></textarea>
                    </div>
                    <div>
                        <?php if (function_exists('ngLocationFields')): ?>
                            <?php ngLocationFields($_POST['state_of_origin'] ?? '', $_POST['lga'] ?? '', 'contents'); ?>
                        <?php else: ?>
                            <label style="margin-top:0;">State of Origin</label><input type="text" name="state_of_origin">
                            <label style="margin-top:0;">L.G.A</label><input type="text" name="lga">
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
                        <input type="text" name="highest_qualification" placeholder="e.g. B.Ed, B.Sc, M.Ed, NCE">
                    </div>
                    <div>
                        <label style="margin-top:0;">Course of Study</label>
                        <input type="text" name="course_of_study" placeholder="e.g. Mathematics Education">
                    </div>
                    <div>
                        <label style="margin-top:0;">Institution Attended</label>
                        <input type="text" name="institution_attended" placeholder="e.g. University of Lagos">
                    </div>
                    <div>
                        <label style="margin-top:0;">Graduation Year</label>
                        <input type="number" name="year_graduated" placeholder="e.g. 2018" min="1970" max="<?php echo date('Y'); ?>">
                    </div>
                    <div class="md:col-span-2">
                        <label style="margin-top:0;">Certifications & Accreditations (Optional)</label>
                        <input type="text" name="certifications" placeholder="e.g. TRCN Certified, Google Certified Educator">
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
                        <input type="text" name="bank_name" placeholder="e.g. Access Bank, First Bank">
                    </div>
                    <div>
                        <label style="margin-top:0;">Account Number</label>
                        <input type="text" name="account_number" placeholder="10-digit NUBAN">
                    </div>
                    <div>
                        <label style="margin-top:0;">Account Name</label>
                        <input type="text" name="account_name" placeholder="Account holder name">
                    </div>
                    <div>
                        <label style="margin-top:0;">NIN / BVN</label>
                        <input type="text" name="nin" placeholder="National Identity Number">
                    </div>
                </div>
            </div>

        </div>

        <!-- SIDEBAR: PASSPORT & CREDENTIALS (4 COLS) -->
        <div class="lg:col-span-4 space-y-6">

            <!-- PASSPORT UPLOAD -->
            <div class="card p-6 text-center">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-4 m-0">Official Passport</h3>
                <div class="w-32 h-32 mx-auto bg-slate-50 rounded-2xl border-2 border-dashed border-slate-300 flex flex-col items-center justify-center relative overflow-hidden group mb-3 cursor-pointer hover:border-brand-blue transition-all">
                    <i class="fas fa-camera text-2xl text-slate-300 mb-1"></i>
                    <span class="text-[11px] font-semibold text-slate-400">Upload Photo</span>
                    <input type="file" name="passport" accept="image/*" data-upload="image" class="absolute inset-0 opacity-0 cursor-pointer" onchange="preview(this)">
                    <div id="p-preview" class="absolute inset-0 hidden bg-white">
                        <img class="w-full h-full object-cover">
                    </div>
                </div>
                <p class="text-[11px] text-slate-400 m-0 leading-tight">Allowed formats: JPG, PNG, WEBP.<br>Max size: 2MB.</p>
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
                            <option value="Teacher">Teacher</option>
                            <option value="Class Teacher">Class Teacher</option>
                            <option value="Admin">Administrator</option>
                            <option value="Principal">Principal</option>
                            <option value="Vice Principal">Vice Principal</option>
                            <option value="Accountant">Accountant</option>
                        </select>
                    </div>
                    <div>
                        <label style="margin-top:0;">Employment Type</label>
                        <select name="employment_type">
                            <option value="Full-time">Full-time</option>
                            <option value="Part-time">Part-time</option>
                            <option value="Contract">Contract</option>
                        </select>
                    </div>
                    <div>
                        <label style="margin-top:0;">Employment Date</label>
                        <input type="date" name="date_employed" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div>
                        <label style="margin-top:0;">Monthly Salary (₦)</label>
                        <input type="number" name="salary" placeholder="0.00" step="0.01">
                    </div>
                    <div>
                        <label style="margin-top:0;">Account Status</label>
                        <select name="status">
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive</option>
                            <option value="On-hold">On-hold</option>
                        </select>
                    </div>

                    <div class="pt-4 border-t border-slate-200">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-brand-blue mb-3 m-0">Portal Access</h4>
                        <div class="space-y-3">
                            <div>
                                <label style="margin-top:0;">Username</label>
                                <input type="text" name="username" placeholder="Leave empty for Staff ID">
                            </div>
                            <div>
                                <label style="margin-top:0;">Password</label>
                                <input type="password" name="password" placeholder="Defaults to staff123">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pt-6">
                    <button type="submit" name="onboard_staff" class="w-full bg-brand-blue hover:bg-brand-blue/90 text-white font-semibold py-3 px-4 rounded-xl shadow transition-all flex items-center justify-center gap-2 cursor-pointer">
                        <i class="fas fa-check-circle"></i> Complete Onboarding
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
            document.querySelector('#p-preview img').src = e.target.result;
            document.querySelector('#p-preview').classList.remove('hidden');
        };
        r.readAsDataURL(input.files[0]);
    }
}
</script>

<?php if (function_exists('ngLocationScript')) { ngLocationScript(); } ?>
<?php render_footer(); ?>
