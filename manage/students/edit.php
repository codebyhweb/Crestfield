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

// Robust identifier retrieval from GET or URL path (/manage/students/edit/{uuid})
$targetUuid = $_GET['uuid'] ?? $_GET['id'] ?? '';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$parts = explode('/', trim($uriPath, '/'));
$last = end($parts);
if ($last !== false && $last !== 'edit' && $last !== 'edit.php') {
    $targetUuid = urldecode($last);
}

// Canonical redirect: if visited with ?uuid= or ?id= directly on /manage/students/edit, 301 redirect to clean REST route
if (!empty($_GET['uuid']) && ($last === 'edit' || $last === 'edit.php')) {
    header("Location: /manage/students/edit/" . urlencode($_GET['uuid']), true, 301);
    exit;
}

if ($targetUuid === '') {
    redirect('/manage/students', 'Institutional identifier missing for edit.', 'error');
}

$db = new Database();

// High-precision registry fetch for edit.
// Never compare a hex UUID against the INT `id` column (MySQL coerces it).
// Also alias the student's own id/uuid: joined `*.id` columns would otherwise
// overwrite `s.id` and every UPDATE would target NULL.
// Column lists are resolved against the live schema so a database that is behind
// degrades gracefully instead of throwing "Unknown column".
$editParts = [
    's.id AS student_pk',
    's.uuid AS student_uuid',
];
$editParts = array_merge($editParts, dbSelectColumns('students', 's', [
    'student_id'       => 'student_id',
    'admission_no'     => 'admission_no',
    'admission_number' => 'admission_number',
    'admission_year'   => 'admission_year',
    'first_name'       => 'first_name',
    'middle_name'      => 'middle_name',
    'last_name'        => 'last_name',
    'gender'           => 'gender',
    'date_of_birth'    => 'date_of_birth',
    'passport'         => 'passport',
    'username'         => 'username',
    'status'           => 'status',
    'created_at'       => 'created_at',
]));
$editParts = array_merge($editParts, dbSelectColumns('student_academic', 'sa', [
    'class_id'        => 'class_id',
    'current_class'   => 'current_class',
    'arm'             => 'arm',
    'current_session' => 'current_session',
    'entry_class'     => 'entry_class',
    'admission_date'  => 'admission_date',
    'boarding_type'   => 'boarding_type',
]));
$editParts = array_merge($editParts, dbSelectColumns('student_parents', 'sp', [
    'parent_name'         => 'parent_name',
    'parent_phone'        => 'parent_phone',
    'parent_relationship' => 'parent_relationship',
    'father_name'         => 'father_name',
    'father_phone'        => 'father_phone',
    'father_occupation'   => 'father_occupation',
]));
$editParts = array_merge($editParts, dbSelectColumns('student_contact', 'sc', [
    'residential_address' => 'residential_address',
    'state_of_origin'     => 'state_of_origin',
    'lga'                 => 'lga',
    'religion'            => 'religion',
]));
$editParts = array_merge($editParts, dbSelectColumns('student_medical', 'sm', [
    'blood_group' => 'blood_group',
    'genotype'    => 'genotype',
    'allergies'   => 'allergies',
]));

$editLookup = "SELECT " . implode(",\n                     ", $editParts) . "
            FROM students s
            LEFT JOIN student_academic sa ON s.id = sa.student_id
            LEFT JOIN student_parents sp ON s.id = sp.student_id
            LEFT JOIN student_contact sc ON s.id = sc.student_id
            LEFT JOIN student_medical sm ON s.id = sm.student_id
            WHERE s.uuid = :val
               OR s.admission_no = :val
               OR s.admission_number = :val
               OR s.student_id = :val";
if (ctype_digit($targetUuid)) {
    $editLookup .= "\n               OR s.id = :numid";
}
$editLookup .= "\n            LIMIT 1";

$db->query($editLookup);
$db->bind(':val', $targetUuid);
if (ctype_digit($targetUuid)) {
    $db->bind(':numid', (int) $targetUuid);
}
$s = $db->single();

if (!$s) {
    redirect('/manage/students', 'Student record not localized in registry.', 'error');
}

// Restore conventional aliases used throughout the page and the UPDATE handlers.
$s->id   = $s->student_pk;
$s->uuid = $s->student_uuid;

// Reject coerced/ambiguous matches.
$exactEdit = ($targetUuid === (string) $s->uuid)
    || ($targetUuid === (string) ($s->admission_no ?? ''))
    || ($targetUuid === (string) ($s->student_id ?? ''))
    || (ctype_digit($targetUuid) && (int) $targetUuid === (int) $s->id);
if (!$exactEdit) {
    redirect('/manage/students', 'Student record not localized in registry.', 'error');
}

if (!$s->id) {
    redirect('/manage/students', 'Student record is missing an internal identifier.', 'error');
}

// Fetch dropdown configurations
$db->query("SELECT setting_key, setting_value FROM student_settings WHERE setting_group = 'dropdown' AND is_active = 1");
$dropdowns = [];
foreach($db->resultSet() as $d) { 
    $dropdowns[$d->setting_key][] = $d->setting_value; 
}

// Handle Record Update logic
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_update'])) {
    try {
        $db->beginTransaction();

        $oldPassport = (string) ($s->passport ?? '');
        $passport    = $oldPassport;
        $newUpload   = false;

        if (isset($_FILES['passport']) && $_FILES['passport']['error'] == 0) {
            $clientName = (string) ($_FILES['passport']['name'] ?? '');
            $ext        = strtolower(pathinfo($clientName, PATHINFO_EXTENSION));
            // Guard the extension AND the real image type before touching the
            // filesystem: an SVG/HTML renamed to .png must never land in the
            // public asset folder.
            $allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            if (!in_array($ext, $allowedExt, true)) {
                throw new Exception('Photo must be a JPG, PNG, GIF or WEBP image.');
            }
            // A dot in the middle of the name is a classic bypass
            // (`evil.php.png`): the real extension is fine but the server may
            // still execute the earlier one. Refuse anything with a second
            // executable-looking extension.
            $nameParts = array_map('strtolower', array_slice(explode('.', $clientName), 0, -1));
            foreach (['php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'pht', 'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp', 'htaccess', 'htm', 'html', 'js', 'svg'] as $badExt) {
                if (in_array($badExt, $nameParts, true)) {
                    throw new Exception('That file name is not allowed. Please rename the photo and try again.');
                }
            }
            $info = @getimagesize($_FILES['passport']['tmp_name']);
            if ($info === false || empty($info[0]) || empty($info[1])) {
                throw new Exception('That file is not a readable image. Please choose a JPG or PNG photo.');
            }
            // Must agree with the bytes we just inspected.
            $detected = ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'image/gif' => ['gif'], 'image/webp' => ['webp']];
            $realMime = (string) ($info['mime'] ?? '');
            if (!isset($detected[$realMime]) || !in_array($ext, $detected[$realMime], true)) {
                throw new Exception('The photo content does not match its file type. Please choose a real JPG or PNG.');
            }
            $passport  = "P_UPD_" . time() . "_" . preg_replace('/[^A-Za-z0-9_\-]/', '_', (string) $s->student_id) . "." . $ext;
            $targetDir = __DIR__ . '/../../assets/img/passports/';
            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0777, true);
            }
            if (!move_uploaded_file($_FILES['passport']['tmp_name'], $targetDir . $passport)) {
                throw new Exception('The photo could not be saved. Please try again.');
            }
            $newUpload = true;
        } elseif (!empty($_POST['remove_passport'])) {
            $passport = '';
        }

        // Update Identity 
        $admYear = !empty($_POST['admission_year']) ? (int)$_POST['admission_year'] : null;
        $db->query("UPDATE students SET first_name = :fname, middle_name = :mname, last_name = :lname, gender = :gender, date_of_birth = :dob, passport = :pict, status = :status, admission_year = :admyear WHERE id = :id");
        $db->bind(':fname', trim($_POST['first_name'] ?? ''));
        $db->bind(':mname', trim($_POST['middle_name'] ?? ''));
        $db->bind(':lname', trim($_POST['last_name'] ?? ''));
        $db->bind(':gender', $_POST['gender'] ?? 'Male');
        $db->bind(':dob', !empty($_POST['dob']) ? $_POST['dob'] : '2000-01-01');
        $db->bind(':pict', $passport);
        $db->bind(':status', $_POST['status'] ?? 'Active');
        $db->bind(':admyear', $admYear);
        $db->bind(':id', $s->id);
        $db->execute();

        $studentPk = (int) $s->id;

        // Update Academic
        // (upsert: a learner with no student_academic row would otherwise be a silent no-op)
        $editClass = trim((string) ($_POST['current_class'] ?? ''));
        $editArm   = trim((string) ($_POST['arm'] ?? ''));

        // Keep `class_id` in step with the class NAME. Attendance, results and
        // every roster query key off class_id, so moving a learner without
        // updating it silently left them in their old class everywhere else.
        $editClassId = 0;
        try {
            $db->query("SELECT id FROM classes
                        WHERE class_name = :cn AND (:arm = '' OR arm = :arm)
                        ORDER BY id LIMIT 1");
            $db->bind(':cn', $editClass);
            $db->bind(':arm', $editArm);
            $editClassId = (int) ($db->single()->id ?? 0);
            if ($editClassId === 0) {
                $db->query("SELECT id FROM classes WHERE class_name = :cn ORDER BY id LIMIT 1");
                $db->bind(':cn', $editClass);
                $editClassId = (int) ($db->single()->id ?? 0);
            }
        } catch (Throwable $e) {
            $editClassId = 0;
        }

        dbUpsertStudentChild($db, 'student_academic', $studentPk, [
            'class_id'        => $editClassId > 0 ? $editClassId : null,
            'current_class'   => $editClass,
            'arm'             => $editArm,
            'current_session' => !empty($_POST['session']) ? $_POST['session'] : activeSession(),
            'boarding_type'   => $_POST['boarding_type'] ?? 'Day',
        ]);

        // Update Parent / Guardian (Unified single contact)
        $pName = trim($_POST['parent_name'] ?? ($_POST['father_name'] ?? ''));
        $pPhone = trim($_POST['parent_phone'] ?? ($_POST['father_phone'] ?? ''));
        $pRel = trim($_POST['parent_relationship'] ?? 'Parent / Guardian');

        dbUpsertStudentChild($db, 'student_parents', $studentPk, [
            'parent_name'         => $pName !== '' ? $pName : NULL,
            'parent_phone'        => $pPhone !== '' ? $pPhone : NULL,
            'parent_relationship' => $pRel !== '' ? $pRel : 'Parent / Guardian',
            'father_name'         => $pName !== '' ? $pName : NULL,
            'father_phone'        => $pPhone !== '' ? $pPhone : NULL,
        ]);

        // Update Contact
        dbUpsertStudentChild($db, 'student_contact', $studentPk, [
            'residential_address' => !empty($_POST['residential_address']) ? trim($_POST['residential_address']) : NULL,
            'state_of_origin'     => !empty($_POST['state_of_origin']) ? trim($_POST['state_of_origin']) : NULL,
            'lga'                 => !empty($_POST['lga']) ? trim($_POST['lga']) : NULL,
        ]);

        // Update Medical
        // `student_medical` is keyed by student_id and is NEVER created for
        // seeded/imported learners, so a plain UPDATE silently changed nothing.
        $bloodGroup = trim((string) ($_POST['blood_group'] ?? ''));
        $genotype   = trim((string) ($_POST['genotype'] ?? ''));

        // The columns are ENUMs: a value outside the enum is silently coerced to
        // '' (or throws in STRICT mode), so normalise / validate before binding.
        $allowedBlood = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
        $allowedGeno  = ['AA', 'AS', 'SS', 'AC', 'SC'];
        $bloodGroup   = strtoupper($bloodGroup);
        $genotype     = strtoupper($genotype);
        if (!in_array($bloodGroup, $allowedBlood, true)) { $bloodGroup = NULL; }
        if (!in_array($genotype, $allowedGeno, true))    { $genotype   = NULL; }

        dbUpsertStudentChild($db, 'student_medical', $studentPk, [
            'blood_group' => $bloodGroup,
            'genotype'    => $genotype,
            'allergies'   => !empty($_POST['allergies']) ? trim($_POST['allergies']) : NULL,
        ]);

        $db->commit();

        // Only remove the previous image AFTER the row is committed, so a failed
        // save can never leave the learner without a photo it still points at.
        if (($newUpload || $passport === '') && $oldPassport !== '' && $oldPassport !== $passport) {
            $oldFile = __DIR__ . '/../../assets/img/passports/' . basename($oldPassport);
            if (is_file($oldFile)) {
                @unlink($oldFile);
            }
        }

        logActivity('admin', $_SESSION['admin_id'] ?? 0, "Updated student record: " . $s->student_id);
        redirect(adminManageUrl('students/view', (string) $s->uuid), 'Student record updated successfully!', 'success');
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        setFlashAndReload("Update Error: " . $e->getMessage(), "error");
    }
}

$fullName = trim(($s->last_name ?? '') . ' ' . ($s->first_name ?? '') . ' ' . ($s->middle_name ?? ''));
$initials = portal_name_initials($fullName, 'ST');

// Classes for dropdown
$rawClasses = getFilteredClasses();
$classOptions = [];
foreach ($rawClasses as $rc) {
    if (!empty($rc->class_name) && !in_array($rc->class_name, $classOptions, true)) {
        $classOptions[] = $rc->class_name;
    }
}

// `classes` stores one row per ARM, so a bare class name repeats (JSS 1 ×4).
// Keep one entry per class so the placement dropdown is not a wall of clones.
//
// The real `classes` table is the source of truth. `student_settings`
// (dropdown / class) is only a stale seed list — it was seeded with the
// secondary school alone and has no admin screen, so using it as the primary
// source hid every Nursery and Primary class here too.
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

render_header("Edit Student: " . $s->first_name);
?>

<!-- Page Header with Gold Bar Accent -->
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                Edit Student &mdash; <?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?>
            </h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">
                Admission No: <strong class="text-brand-blue font-mono"><?php echo htmlspecialchars($s->admission_no ?? '--', ENT_QUOTES, 'UTF-8'); ?></strong> &middot; 
                Student ID: <strong class="text-brand-blue font-mono"><?php echo htmlspecialchars($s->student_id ?? '--', ENT_QUOTES, 'UTF-8'); ?></strong>
            </p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="/manage/students/view/<?php echo urlencode($s->uuid); ?>" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline">
            <i class="fas fa-eye text-xs text-[#9aa3b0]"></i> View Dossier
        </a>
        <a href="/manage/students" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline">
            <i class="fas fa-arrow-left text-xs text-[#9aa3b0]"></i> Registry
        </a>
    </div>
</div>

<!-- Edit Student Form Grid -->
<form action="" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    <!-- Left Column: Primary Information (Col 8) -->
    <div class="lg:col-span-8 space-y-6">
        <!-- Personal Identification Card -->
        <div class="card">
            <h3 style="margin:0 0 16px;"><i class="fas fa-user text-xs mr-1 text-[#5a6678]"></i> Personal Identification</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label style="margin-top:0;">Surname / Last Name <span class="text-red-500">*</span></label>
                    <input type="text" name="last_name" value="<?php echo htmlspecialchars($s->last_name ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                </div>
                <div>
                    <label style="margin-top:0;">First Name <span class="text-red-500">*</span></label>
                    <input type="text" name="first_name" value="<?php echo htmlspecialchars($s->first_name ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                </div>
                <div>
                    <label style="margin-top:0;">Middle Name</label>
                    <input type="text" name="middle_name" value="<?php echo htmlspecialchars($s->middle_name ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label style="margin-top:0;">Gender <span class="text-red-500">*</span></label>
                    <select name="gender">
                        <option value="Male" <?php echo ($s->gender ?? '') === 'Male' ? 'selected' : ''; ?>>Male</option>
                        <option value="Female" <?php echo ($s->gender ?? '') === 'Female' ? 'selected' : ''; ?>>Female</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label style="margin-top:0;">Date of Birth <span class="text-red-500">*</span></label>
                    <input type="date" name="dob" value="<?php echo htmlspecialchars($s->date_of_birth ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                </div>
            </div>
        </div>

        <!-- Academic Placement Card -->
        <div class="card">
            <h3 style="margin:0 0 16px;"><i class="fas fa-graduation-cap text-xs mr-1 text-[#5a6678]"></i> Academic Placement</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label style="margin-top:0;">Current Class <span class="text-red-500">*</span></label>
                    <select name="current_class" required>
                        <?php 
                        foreach ($classList as $v): 
                        ?>
                            <option value="<?php echo htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); ?>" <?php echo ($s->current_class ?? '') === $v ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="margin-top:0;">Class Arm <span class="text-slate-400 font-normal">(Optional)</span></label>
                    <select name="arm">
                        <option value="">— No Arm / Single Class —</option>
                        <?php 
                        $arms = !empty($dropdowns['arm']) ? $dropdowns['arm'] : ['A', 'B', 'C', 'D'];
                        foreach ($arms as $a): 
                        ?>
                            <option value="<?php echo htmlspecialchars($a, ENT_QUOTES, 'UTF-8'); ?>" <?php echo ($s->arm ?? '') === $a ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($a, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="margin-top:0;">Admission Year</label>
                    <input type="number" name="admission_year" value="<?php echo htmlspecialchars($s->admission_year ?? (isset($s->admission_no) ? (explode('/', $s->admission_no)[1] ?? date('Y')) : date('Y')), ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label style="margin-top:0;">Academic Session</label>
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
                        $selSess = $_POST['session'] ?? $s->current_session ?? activeSession();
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
                    <label style="margin-top:0;">Boarding Type</label>
                    <select name="boarding_type">
                        <option value="Day" <?php echo ($s->boarding_type ?? 'Day') === 'Day' ? 'selected' : ''; ?>>Day Scholar</option>
                        <option value="Boarding" <?php echo ($s->boarding_type ?? '') === 'Boarding' ? 'selected' : ''; ?>>Boarder / Hostelite</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Parent / Guardian Information Card -->
        <div class="card">
            <h3 style="margin:0 0 6px;"><i class="fas fa-user-friends text-xs mr-1 text-[#5a6678]"></i> Parent / Guardian</h3>
            <p class="text-xs text-[#5a6678] m-0 mb-4">Primary parent or guardian contact for results, communications, and emergency notices.</p>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label style="margin-top:0;">Parent / Guardian Name</label>
                    <input type="text" name="parent_name" value="<?php echo htmlspecialchars($s->parent_name ?: ($s->father_name ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Parent's full name">
                </div>
                <div>
                    <label style="margin-top:0;">Phone Number</label>
                    <input type="tel" name="parent_phone" value="<?php echo htmlspecialchars($s->parent_phone ?: ($s->father_phone ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. 08012345678">
                </div>
                <div>
                    <label style="margin-top:0;">Relationship / Title</label>
                    <select name="parent_relationship">
                        <?php $curRel = $s->parent_relationship ?? 'Parent'; ?>
                        <option value="Parent" <?php echo ($curRel === 'Parent' || $curRel === 'Parent / Guardian') ? 'selected' : ''; ?>>Parent / Guardian</option>
                        <option value="Guardian" <?php echo ($curRel === 'Guardian') ? 'selected' : ''; ?>>Guardian / Sponsor</option>
                        <option value="Other" <?php echo ($curRel === 'Other') ? 'selected' : ''; ?>>Other</option>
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
                    <textarea name="residential_address" rows="2"><?php echo htmlspecialchars($s->residential_address ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <?php if (function_exists('ngLocationFields')) { ngLocationFields($s->state_of_origin ?? '', $s->lga ?? '', 'contents'); } else { ?>
                        <div><label style="margin-top:0;">State of Origin</label><input type="text" name="state_of_origin" value="<?php echo htmlspecialchars($s->state_of_origin ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
                        <div><label style="margin-top:0;">Local Government Area (LGA)</label><input type="text" name="lga" value="<?php echo htmlspecialchars($s->lga ?? '', ENT_QUOTES, 'UTF-8'); ?>"></div>
                    <?php } ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Biometrics, Status & Actions (Col 4) -->
    <div class="lg:col-span-4 space-y-6">
        <!-- Photograph Update Card -->
        <div class="card text-center" data-upload-host>
            <h3 style="margin:0 0 14px;"><i class="fas fa-camera text-xs mr-1 text-[#5a6678]"></i> Student Photograph</h3>
            <div class="w-28 h-28 mx-auto rounded-2xl border-2 border-brand-gold bg-[#F4F5F8] relative overflow-hidden group mb-3 flex items-center justify-center">
                <?php if (!empty($s->passport)): ?>
                    <img src="<?php echo htmlspecialchars(passport_url((string) $s->passport), ENT_QUOTES, 'UTF-8'); ?>" id="pImg" class="w-full h-full object-cover">
                <?php else: ?>
                    <span id="pInitials" class="font-serif text-3xl font-bold text-brand-blue"><?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?></span>
                    <img src="" id="pImg" class="w-full h-full object-cover hidden">
                <?php endif; ?>
                <div class="absolute inset-0 bg-black/50 flex flex-col items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none text-white">
                    <i class="fas fa-camera text-lg"></i>
                    <span class="text-[10px] mt-1 font-semibold">Change</span>
                </div>
                <input type="file" name="passport" id="passportInput" accept="image/jpeg,image/png,image/webp,image/gif" data-upload="image"
                       class="absolute inset-0 opacity-0 cursor-pointer" style="z-index:2;" onchange="previewEditPhoto(this)">
            </div>
            <label for="passportInput" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold cursor-pointer mb-2"
                   style="background:#f0f2f5;color:var(--brand-blue);border:1px solid #d7dbe2;">
                <i class="fas fa-upload text-[11px]"></i> Choose Photo
            </label>
            <p class="text-xs text-[#9aa3b0] m-0">JPG, PNG or WEBP &middot; up to 5 MB. Tap the photo or the button.</p>
            <?php if (!empty($s->passport)): ?>
                <label class="inline-flex items-center gap-1.5 mt-2 text-[11px] font-semibold cursor-pointer" style="color:#DC3545;">
                    <input type="checkbox" name="remove_passport" value="1" class="m-0" style="width:auto;min-height:auto;">
                    Remove current photo
                </label>
            <?php endif; ?>
        </div>

        <!-- Status Card -->
        <div class="card">
            <h3 style="margin:0 0 14px;"><i class="fas fa-shield-alt text-xs mr-1 text-[#5a6678]"></i> Status</h3>
            <div>
                <label style="margin-top:0;">Account Status</label>
                <select name="status">
                    <?php foreach (['Active', 'Inactive', 'Suspended', 'Graduated'] as $opt): ?>
                        <option value="<?php echo $opt; ?>" <?php echo (($s->status ?? '') === $opt) ? 'selected' : ''; ?>><?php echo $opt; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- Medical Metadata Card -->
        <div class="card">
            <h3 style="margin:0 0 14px;"><i class="fas fa-heartbeat text-xs mr-1 text-[#DC3545]"></i> Medical Information</h3>
            <div class="grid grid-cols-2 gap-3 mb-3">
                <div>
                    <label style="margin-top:0;">Blood Group</label>
                    <select name="blood_group">
                        <option value="">Unknown</option>
                        <?php foreach (['A+', 'A-', 'B+', 'B-', 'O+', 'O-', 'AB+', 'AB-'] as $bg): ?>
                            <option value="<?php echo $bg; ?>" <?php echo (($s->blood_group ?? '') === $bg) ? 'selected' : ''; ?>><?php echo $bg; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="margin-top:0;">Genotype</label>
                    <select name="genotype">
                        <option value="">Unknown</option>
                        <?php foreach (['AA', 'AS', 'SS', 'AC'] as $gt): ?>
                            <option value="<?php echo $gt; ?>" <?php echo (($s->genotype ?? '') === $gt) ? 'selected' : ''; ?>><?php echo $gt; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div>
                <label style="margin-top:0;">Allergies / Clinical Notes</label>
                <textarea name="allergies" rows="2" placeholder="List any known allergies or medical notes..."><?php echo htmlspecialchars($s->allergies ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
            </div>
        </div>

        <!-- Submission Actions Card -->
        <div class="card">
            <button type="submit" name="submit_update" class="w-full" style="padding:12px 20px; font-size:14px; display:inline-flex; align-items:center; justify-content:center; gap:8px;">
                <i class="fas fa-save text-xs"></i> Save Changes
            </button>
            <a href="<?php echo adminManageUrl('students/view', $s->uuid); ?>" class="block text-center mt-3 text-xs text-[#5a6678] hover:text-brand-blue font-semibold no-underline">
                Discard changes
            </a>
        </div>
    </div>
</form>

<script>
function previewEditPhoto(input) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function (e) {
            var img = document.getElementById('pImg');
            var initials = document.getElementById('pInitials');
            if (img) {
                img.src = e.target.result;
                img.classList.remove('hidden');
            }
            if (initials) {
                initials.classList.add('hidden');
            }
        };
        reader.readAsDataURL(input.files[0]);
    }
}
</script>

<?php if (function_exists('ngLocationScript')) { ngLocationScript(); } ?>
<?php render_footer(); ?>
