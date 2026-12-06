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

// 1. Fetch Section Toggles
$db->query("SELECT setting_key, setting_value FROM student_settings WHERE setting_group = 'section_toggle' AND is_active = 1");
$toggles = [];
foreach($db->resultSet() as $t) {
    $toggles[$t->setting_key] = ($t->setting_value === 'yes');
}

// 2. Fetch Dropdown Options
$db->query("SELECT setting_key, setting_value FROM student_settings WHERE setting_group = 'dropdown' AND is_active = 1");
$dropdowns = [];
foreach($db->resultSet() as $d) {
    $dropdowns[$d->setting_key][] = $d->setting_value;
}

// Pre-generate Suggested Admission No
$suggestedAdmissionNo = generateAdmissionNo();

/*
 * Pre-fill the admit form from an admission application.
 *
 * "Admit" on /manage/admissions links here with ?from_application=<id>. We copy
 * the applicant's details into $_POST (the form reads its defaults from there)
 * so the office only needs to confirm / add what is missing. A real form POST
 * always wins — prefill only runs on the initial GET.
 */
$fromApplicationId = (int) ($_GET['from_application'] ?? 0);
if ($fromApplicationId > 0 && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' && empty($_POST)) {
    try {
        $db->query("SELECT * FROM admissions WHERE id = :id LIMIT 1");
        $db->bind(':id', $fromApplicationId);
        $appRow = $db->single();
        if ($appRow) {
            $_POST['first_name']          = $appRow->first_name ?? '';
            $_POST['last_name']           = $appRow->last_name ?? '';
            $_POST['gender']              = $appRow->gender ?? 'Male';
            $_POST['dob']                 = $appRow->date_of_birth ?? '';
            $_POST['current_class']       = $appRow->intended_class ?? '';
            $_POST['entry_class']         = $appRow->intended_class ?? '';
            $_POST['parent_name']         = $appRow->parent_name ?? '';
            $_POST['parent_phone']        = $appRow->parent_phone ?? '';
            // The admit form offers Parent / Guardian / Other; map the
            // application's Father / Mother values onto those options.
            $appRel = (string) ($appRow->parent_relationship ?? '');
            $_POST['parent_relationship'] = in_array($appRel, ['Guardian', 'Other'], true)
                ? $appRel
                : 'Parent';
            $_POST['residential_address'] = $appRow->address ?? '';
            $_POST['from_application']    = $fromApplicationId;
            if (!empty($appRow->application_no)) {
                $suggestedAdmissionNo = (string) $appRow->application_no;
            }
        }
    } catch (Throwable $e) {
        error_log('[manage/students/add] application prefill failed: ' . $e->getMessage());
    }
}

// Handle Submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_admission'])) {
    try {
        $db->beginTransaction();

        $currentCls = trim($_POST['current_class'] ?? '');
        $admYear = !empty($_POST['admission_year']) ? (int)$_POST['admission_year'] : calculateAdmissionYear($currentCls);
        $admNo = !empty($_POST['admission_no']) ? trim($_POST['admission_no']) : generateAdmissionNo($currentCls, $admYear);
        $studentId = $admNo; // Student ID is the admission number as well
        $uuid = bin2hex(random_bytes(18));

        $passport = '';
        if (isset($_FILES['passport']) && $_FILES['passport']['error'] == 0) {
            $ext = strtolower(pathinfo($_FILES['passport']['name'], PATHINFO_EXTENSION));
            $passport = "P_" . str_replace('/', '_', $studentId) . "_" . time() . "." . $ext;
            $targetDir = __DIR__ . '/../../assets/img/passports/';
            if(!is_dir($targetDir)) {
                mkdir($targetDir, 0777, true);
            }
            move_uploaded_file($_FILES['passport']['tmp_name'], $targetDir . $passport);
        }

        // Insert Core Student Record
        $db->query("INSERT INTO students (uuid, student_id, admission_no, admission_number, admission_year, first_name, middle_name, last_name, gender, date_of_birth, passport, username, password, status) 
                    VALUES (:uuid, :sid, :adno, :adnum, :admyear, :fname, :mname, :lname, :gender, :dob, :pict, :user, :pass, :status)");
        $db->bind(':uuid', $uuid);
        $db->bind(':sid', $studentId);
        $db->bind(':adno', $admNo);
        $db->bind(':adnum', $admNo);
        $db->bind(':admyear', $admYear);
        $db->bind(':fname', trim($_POST['first_name'] ?? ''));
        $db->bind(':mname', trim($_POST['middle_name'] ?? ''));
        $db->bind(':lname', trim($_POST['last_name'] ?? ''));
        $db->bind(':gender', $_POST['gender'] ?? 'Male');
        $db->bind(':dob', !empty($_POST['dob']) ? $_POST['dob'] : '2000-01-01');
        $db->bind(':pict', $passport);
        $db->bind(':user', !empty($_POST['username']) ? trim($_POST['username']) : $studentId);
        // No password is stored: the learner activates the portal via /student/claim.
        $db->bind(':pass', '');
        $db->bind(':status', $_POST['status'] ?? 'Active');
        $db->execute();
        $internalId = $db->lastInsertId();

        // Academic Record
        $adDate = !empty($_POST['admission_date']) ? $_POST['admission_date'] : sprintf('%04d-09-01', $admYear);

        /*
         * Resolve the class row so `class_id` is stored as well as the name.
         *
         * Attendance, results and every roster query key off `class_id`; the
         * admit form used to write ONLY `current_class`, so a newly admitted
         * learner was invisible to those screens. The arm is optional, so prefer
         * the exact class+arm row and fall back to any row of that class.
         */
        $armVal   = trim((string) ($_POST['arm'] ?? ''));
        $classId  = 0;
        try {
            $db->query("SELECT id FROM classes
                        WHERE class_name = :cn AND (:arm = '' OR arm = :arm)
                        ORDER BY id LIMIT 1");
            $db->bind(':cn', $currentCls);
            $db->bind(':arm', $armVal);
            $row = $db->single();
            $classId = (int) ($row->id ?? 0);
            if ($classId === 0) {
                $db->query("SELECT id FROM classes WHERE class_name = :cn ORDER BY id LIMIT 1");
                $db->bind(':cn', $currentCls);
                $classId = (int) ($db->single()->id ?? 0);
            }
        } catch (Throwable $e) {
            $classId = 0;
        }

        $db->query("INSERT INTO student_academic (student_id, class_id, current_class, arm, current_session, entry_class, admission_date, boarding_type) 
                    VALUES (:sid, :cid, :class, :arm, :session, :entry, :ad_date, :board)");
        $db->bind(':sid', $internalId);
        $db->bind(':cid', $classId > 0 ? $classId : null);
        $db->bind(':class', $currentCls);
        $db->bind(':arm', $armVal);
        $db->bind(':session', !empty($_POST['session']) ? $_POST['session'] : activeSession());
        $db->bind(':entry', $_POST['entry_class'] ?? $currentCls);
        $db->bind(':ad_date', $adDate);
        $db->bind(':board', $_POST['boarding_type'] ?? 'Day');
        $db->execute();

        // Parent / Guardian Record (Unified single contact)
        $pName = trim($_POST['parent_name'] ?? ($_POST['father_name'] ?? ''));
        $pPhone = trim($_POST['parent_phone'] ?? ($_POST['father_phone'] ?? ''));
        $pRel = trim($_POST['parent_relationship'] ?? 'Parent / Guardian');
        $pOcc = trim($_POST['parent_occupation'] ?? ($_POST['father_occupation'] ?? ''));

        $db->query("INSERT INTO student_parents (student_id, parent_name, parent_phone, parent_relationship, father_name, father_phone, father_occupation) 
                    VALUES (:sid, :pn, :pp, :pr, :fn, :fp, :fo)");
        $db->bind(':sid', $internalId);
        $db->bind(':pn', !empty($pName) ? $pName : NULL);
        $db->bind(':pp', !empty($pPhone) ? $pPhone : NULL);
        $db->bind(':pr', !empty($pRel) ? $pRel : 'Parent / Guardian');
        $db->bind(':fn', !empty($pName) ? $pName : NULL);
        $db->bind(':fp', !empty($pPhone) ? $pPhone : NULL);
        $db->bind(':fo', !empty($pOcc) ? $pOcc : NULL);
        $db->execute();

        // Contact Record
        $db->query("INSERT INTO student_contact (student_id, residential_address, state_of_origin, lga) VALUES (:sid, :addr, :st, :lg)");
        $db->bind(':sid', $internalId);
        $db->bind(':addr', !empty($_POST['residential_address']) ? trim($_POST['residential_address']) : NULL);
        $db->bind(':st', !empty($_POST['state_of_origin']) ? trim($_POST['state_of_origin']) : NULL);
        $db->bind(':lg', !empty($_POST['lga']) ? trim($_POST['lga']) : NULL);
        $db->execute();

        // Medical Record
        // ENUM columns: reject out-of-range values instead of letting MySQL
        // silently coerce them to an empty string.
        $bloodGroup = strtoupper(trim((string) ($_POST['blood_group'] ?? '')));
        $genotype   = strtoupper(trim((string) ($_POST['genotype'] ?? '')));
        if (!in_array($bloodGroup, ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true)) { $bloodGroup = NULL; }
        if (!in_array($genotype, ['AA', 'AS', 'SS', 'AC', 'SC'], true))                       { $genotype   = NULL; }

        $db->query("INSERT INTO student_medical (student_id, blood_group, genotype, allergies) VALUES (:sid, :bg, :gt, :alg)");
        $db->bind(':sid', $internalId);
        $db->bind(':bg', $bloodGroup);
        $db->bind(':gt', $genotype);
        $db->bind(':alg', !empty($_POST['allergies']) ? trim($_POST['allergies']) : NULL);
        $db->execute();

        $db->commit();

        /*
         * If this enrolment came from an admission application, mark that
         * application Approved so the office can see it has been actioned.
         */
        $markAppId = (int) ($_POST['from_application'] ?? 0);
        if ($markAppId > 0) {
            try {
                $db->query("UPDATE admissions SET status = 'Approved', reviewed_by = :rb, reviewed_at = NOW() WHERE id = :id");
                $db->bind(':rb', $_SESSION['admin_id'] ?? null);
                $db->bind(':id', $markAppId);
                $db->execute();
            } catch (Throwable $e) {
                error_log('[manage/students/add] could not mark application approved: ' . $e->getMessage());
            }
        }

        logActivity('admin', $_SESSION['admin_id'] ?? 0, "Admitted student record: " . $studentId);
        redirect('/manage/students', 'Student successfully admitted into registry!', 'success');
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        setFlashAndReload("Admission Error: " . $e->getMessage(), "error", "/manage/students/add", $_POST);
    }
}

$old = restoreFlashOldInput();
if (!empty($old)) {
    $_POST = array_merge($_POST, $old);
}

// Classes for dropdown
$rawClasses = getFilteredClasses();
$classOptions = [];
foreach ($rawClasses as $rc) {
    if (!empty($rc->class_name) && !in_array($rc->class_name, $classOptions, true)) {
        $classOptions[] = $rc->class_name;
    }
}

// The `classes` table holds one row PER ARM, so the same class name repeats
// (JSS 1 ×4). A placement dropdown must list every class exactly once.
//
// IMPORTANT: `student_settings` (dropdown / class) is NOT the source of truth.
// It is a fixed seed list that was only ever seeded with the secondary school
// ("JSS 1..SS 3"), with no screen anywhere to edit it — so relying on it hid
// every Nursery and Primary class from this form. Build the list from the real
// `classes` table (already honouring the school_level setting) and fall back to
// the seed only when no classes exist at all.
$classList = [];
foreach ($classOptions as $__cls) {
    $__cls = trim((string) $__cls);
    if ($__cls !== '' && !in_array($__cls, $classList, true)) {
        $classList[] = $__cls;
    }
}
if (empty($classList)) {
    foreach ((array) ($dropdowns['class'] ?? []) as $__cls) {
        $__cls = trim((string) $__cls);
        if ($__cls !== '' && !in_array($__cls, $classList, true)) {
            $classList[] = $__cls;
        }
    }
}

render_header("Admit Student");
?>

<!-- Page Header with Gold Bar Accent -->
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Admit New Student</h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">Enroll a student and configure academic placement, parental linkages, and biometric records.</p>
        </div>
    </div>
    <a href="/manage/students" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline">
        <i class="fas fa-arrow-left text-xs text-[#9aa3b0]"></i> Back to Registry
    </a>
</div>

<!-- Admission Form Form Grid -->
<form action="" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    <input type="hidden" name="from_application" value="<?php echo (int) ($_POST['from_application'] ?? $fromApplicationId); ?>">
    <!-- Left Column: Primary Information (Col 8) -->
    <div class="lg:col-span-8 space-y-6">
        <!-- Personal Identification Card -->
        <div class="card">
            <h3 style="margin:0 0 16px;"><i class="fas fa-user text-xs mr-1 text-[#5a6678]"></i> Personal Identification</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label style="margin-top:0;">Suggested Admission Number</label>
                    <input type="text" name="admission_no"
                           value="<?php echo htmlspecialchars($_POST['admission_no'] ?? $suggestedAdmissionNo, ENT_QUOTES, 'UTF-8'); ?>"
                           placeholder="Auto-generated if left blank">
                    <p class="text-[11px] text-[#9aa3b0] mt-1 m-0">Leave default to accept the auto-sequenced institutional identifier.</p>
                </div>
                <div>
                    <label style="margin-top:0;">Surname / Last Name <span class="text-red-500">*</span></label>
                    <input type="text" name="last_name" required
                           value="<?php echo htmlspecialchars($_POST['last_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                           placeholder="e.g. Adeyemi">
                </div>
                <div>
                    <label style="margin-top:0;">First Name <span class="text-red-500">*</span></label>
                    <input type="text" name="first_name" required
                           value="<?php echo htmlspecialchars($_POST['first_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                           placeholder="e.g. Ibrahim">
                </div>
                <div>
                    <label style="margin-top:0;">Middle Name</label>
                    <input type="text" name="middle_name"
                           value="<?php echo htmlspecialchars($_POST['middle_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                           placeholder="e.g. Babatunde">
                </div>
                <div>
                    <label style="margin-top:0;">Gender <span class="text-red-500">*</span></label>
                    <select name="gender">
                        <option value="Male" <?php echo ($_POST['gender'] ?? 'Male') === 'Male' ? 'selected' : ''; ?>>Male</option>
                        <option value="Female" <?php echo ($_POST['gender'] ?? '') === 'Female' ? 'selected' : ''; ?>>Female</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label style="margin-top:0;">Date of Birth <span class="text-red-500">*</span></label>
                    <input type="date" name="dob" required
                           value="<?php echo htmlspecialchars($_POST['dob'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </div>
            </div>
        </div>

        <!-- Academic Placement Card -->
        <div class="card">
            <h3 style="margin:0 0 16px;"><i class="fas fa-graduation-cap text-xs mr-1 text-[#5a6678]"></i> Academic Placement</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label style="margin-top:0;">Assigned Class <span class="text-red-500">*</span></label>
                    <select name="current_class" required>
                        <option value="">Select Placement Class</option>
                        <?php 
                        foreach ($classList as $v): 
                        ?>
                            <option value="<?php echo htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); ?>" <?php echo ($_POST['current_class'] ?? '') === $v ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="margin-top:0;">Class Arm / Stream <span class="text-[#9aa3b0] font-normal">(optional)</span></label>
                    <select name="arm">
                        <option value="">— No Arm / Single Class —</option>
                        <?php 
                        $arms = !empty($dropdowns['arm']) ? $dropdowns['arm'] : ['A', 'B', 'C', 'D', 'Gold', 'Silver', 'Diamond'];
                        foreach ($arms as $a): 
                        ?>
                            <option value="<?php echo htmlspecialchars($a, ENT_QUOTES, 'UTF-8'); ?>" <?php echo ($_POST['arm'] ?? '') === $a ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($a, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="margin-top:0;">Enrollment Session</label>
                    <select name="session">
                        <option value="">— Select Session —</option>
                        <?php
                        $_allSessions = getAllSessions();
                        if (empty($_allSessions)) {
                            $y = (int)date('Y') - 1;
                            for ($i = 0; $i <= 4; $i++) {
                                $_allSessions[] = (object)['name' => ($y + $i) . '/' . ($y + $i + 1)];
                            }
                        }
                        $curSess = activeSession();
                        $selSess = $_POST['session'] ?? $curSess;
                        foreach ($_allSessions as $_sess):
                            $_sv = is_object($_sess) ? $_sess->name : $_sess;
                        ?>
                            <option value="<?php echo htmlspecialchars($_sv, ENT_QUOTES, 'UTF-8'); ?>"
                                <?php echo ($selSess === $_sv) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($_sv, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="margin-top:0;">Entry Class</label>
                    <select name="entry_class">
                        <option value="">— Same as Current Class —</option>
                        <?php foreach ($classOptions as $_cv): ?>
                            <option value="<?php echo htmlspecialchars($_cv, ENT_QUOTES, 'UTF-8'); ?>"
                                <?php echo (($_POST['entry_class'] ?? '') === $_cv) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($_cv, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="margin-top:0;">Admission Date</label>
                    <input type="date" name="admission_date"
                           value="<?php echo htmlspecialchars($_POST['admission_date'] ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label style="margin-top:0;">Boarding Status</label>
                    <select name="boarding_type">
                        <option value="Day" <?php echo ($_POST['boarding_type'] ?? 'Day') === 'Day' ? 'selected' : ''; ?>>Day Scholar</option>
                        <option value="Boarding" <?php echo ($_POST['boarding_type'] ?? '') === 'Boarding' ? 'selected' : ''; ?>>Boarder / Hostelite</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Parent / Guardian Information Card -->
        <div class="card">
            <h3 style="margin:0 0 6px;"><i class="fas fa-user-friends text-xs mr-1 text-[#5a6678]"></i> Parent / Guardian</h3>
            <p class="text-xs text-[#5a6678] m-0 mb-4">Single primary parent or guardian contact for results, school communications, and records.</p>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label style="margin-top:0;">Parent / Guardian Name *</label>
                    <input type="text" name="parent_name" placeholder="e.g. Mr &amp; Mrs Johnson / Mummy Daniel" required
                           value="<?php echo htmlspecialchars($_POST['parent_name'] ?? ($_POST['father_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label style="margin-top:0;">Phone Number *</label>
                    <input type="tel" name="parent_phone" placeholder="e.g. 08012345678" required
                           value="<?php echo htmlspecialchars($_POST['parent_phone'] ?? ($_POST['father_phone'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label style="margin-top:0;">Relationship / Title</label>
                    <select name="parent_relationship">
                        <option value="Parent" <?php echo (($_POST['parent_relationship'] ?? 'Parent') === 'Parent') ? 'selected' : ''; ?>>Parent / Guardian</option>
                        <option value="Guardian" <?php echo (($_POST['parent_relationship'] ?? '') === 'Guardian') ? 'selected' : ''; ?>>Guardian / Sponsor</option>
                        <option value="Other" <?php echo (($_POST['parent_relationship'] ?? '') === 'Other') ? 'selected' : ''; ?>>Other</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Residency & Contact Information Card -->
        <div class="card">
            <h3 style="margin:0 0 16px;"><i class="fas fa-map-marker-alt text-xs mr-1 text-[#5a6678]"></i> Residency &amp; Location</h3>
            <div class="space-y-4">
                <div>
                    <label style="margin-top:0;">Residential Address</label>
                    <textarea name="residential_address" rows="2" placeholder="Street, City, State..."><?php echo htmlspecialchars($_POST['residential_address'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <?php if (function_exists('ngLocationFields')) { ngLocationFields($_POST['state_of_origin'] ?? '', $_POST['lga'] ?? '', 'contents'); } else { ?>
                        <div><label style="margin-top:0;">State of Origin</label><input type="text" name="state_of_origin" value="<?php echo htmlspecialchars($_POST['state_of_origin'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
                        <div><label style="margin-top:0;">Local Government Area (LGA)</label><input type="text" name="lga" value="<?php echo htmlspecialchars($_POST['lga'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
                    <?php } ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Biometrics, Credentials & Submission (Col 4) -->
    <div class="lg:col-span-4 space-y-6">
        <!-- Biometric Photo Upload Card -->
        <div class="card text-center">
            <h3 style="margin:0 0 14px;"><i class="fas fa-camera text-xs mr-1 text-[#5a6678]"></i> Biometric Photo</h3>
            <div class="w-28 h-28 mx-auto bg-[#F4F5F8] rounded-2xl border-2 border-dashed border-[#d7dbe2] flex flex-col items-center justify-center relative overflow-hidden group mb-3">
                <i class="fas fa-image text-2xl text-[#9aa3b0] group-hover:text-brand-blue transition-colors"></i>
                <span class="text-[11px] font-medium text-[#7a7a7a] mt-1">Select File</span>
                <input type="file" name="passport" accept="image/*" data-upload="image" class="absolute inset-0 opacity-0 cursor-pointer" onchange="previewPhoto(this)">
                <div id="photoPreview" class="absolute inset-0 hidden bg-white">
                    <img class="w-full h-full object-cover">
                </div>
            </div>
            <p class="text-xs text-[#9aa3b0] m-0">Standard JPG or PNG format, maximum 2MB size.</p>
        </div>

        <!-- Clinical Telemetry Card -->
        <div class="card">
            <h3 style="margin:0 0 14px;"><i class="fas fa-heartbeat text-xs mr-1 text-[#DC3545]"></i> Medical Information</h3>
            <div class="grid grid-cols-2 gap-3 mb-3">
                <div>
                    <label style="margin-top:0;">Blood Group</label>
                    <select name="blood_group">
                        <option value="">Unknown</option>
                        <?php foreach (['A+', 'A-', 'B+', 'B-', 'O+', 'O-', 'AB+', 'AB-'] as $bg): ?>
                            <option value="<?php echo $bg; ?>" <?php echo ($_POST['blood_group'] ?? '') === $bg ? 'selected' : ''; ?>><?php echo $bg; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="margin-top:0;">Genotype</label>
                    <select name="genotype">
                        <option value="">Unknown</option>
                        <?php foreach (['AA', 'AS', 'SS', 'AC'] as $gt): ?>
                            <option value="<?php echo $gt; ?>" <?php echo ($_POST['genotype'] ?? '') === $gt ? 'selected' : ''; ?>><?php echo $gt; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div>
                <label style="margin-top:0;">Allergies / Medical Notes</label>
                <textarea name="allergies" rows="2" placeholder="List any known allergies or medical notes..."><?php echo htmlspecialchars($_POST['allergies'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
            </div>
        </div>

        <!-- System Access Credentials Card -->
        <div class="card">
            <h3 style="margin:0 0 14px;"><i class="fas fa-key text-xs mr-1 text-[#5a6678]"></i> System Credentials</h3>
            <div class="space-y-3">
                <div>
                    <label style="margin-top:0;">Portal Username</label>
                    <input type="text" name="username" placeholder="Leave blank to use Student ID"
                           value="<?php echo htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="p-3 rounded-xl bg-[#eef2f7] border border-[#E6E8EC] flex items-start gap-2.5">
                    <i class="fas fa-circle-info text-xs mt-0.5" style="color:var(--brand-blue);"></i>
                    <p class="text-[11px] text-[#5a6678] m-0 leading-relaxed">
                        No password is created here. The student activates their portal themselves at
                        <strong class="text-brand-blue">/student/claim</strong> using this Admission Number.
                    </p>
                </div>
                <div>
                    <label style="margin-top:0;">Initial Status</label>
                    <select name="status">
                        <option value="Active" <?php echo ($_POST['status'] ?? 'Active') === 'Active' ? 'selected' : ''; ?>>Active</option>
                        <option value="Inactive" <?php echo ($_POST['status'] ?? '') === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Submission Action Card -->
        <div class="card">
            <button type="submit" name="submit_admission" class="w-full" style="padding:12px 20px; font-size:14px; display:inline-flex; align-items:center; justify-content:center; gap:8px;">
                <i class="fas fa-user-plus text-xs"></i> Finalize Admission
            </button>
            <a href="/manage/students" class="block text-center mt-3 text-xs text-[#5a6678] hover:text-brand-blue font-semibold no-underline">
                Cancel and return
            </a>
        </div>
    </div>
</form>

<script>
function previewPhoto(input) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function (e) {
            var container = document.getElementById('photoPreview');
            container.querySelector('img').src = e.target.result;
            container.classList.remove('hidden');
        };
        reader.readAsDataURL(input.files[0]);
    }
}
</script>

<?php if (function_exists('ngLocationScript')) { ngLocationScript(); } ?>
<?php render_footer(); ?>
