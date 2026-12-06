<?php
/**
 * Staff → Students → Edit learner details
 *
 * Route: /staff/students/edit/<student uuid | id | admission no>
 *
 * A CLASS TEACHER may edit the learner records of their OWN class — the same
 * fields an administrator can change on /manage/students/edit, minus the
 * placement/status controls that belong to the school office (moving a learner
 * between classes, suspending an account, or changing the admission year).
 *
 * Access is enforced SERVER-SIDE on both GET and POST:
 *   `classes.class_teacher_id` is the authority. It is the same rule attendance
 *   uses, so the edit link, the class roster and this page can never disagree.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Uploads.php';
// passport_url() lives here, not in functions.php — without it the page is a
// fatal the moment a learner HAS a photograph to render.
require_once __DIR__ . '/../../core/Students.php';
// Optional: only present once deployed. A missing include must not fatal the form.
if (is_file(__DIR__ . '/../../includes/ng_location_select.php')) {
    require_once __DIR__ . '/../../includes/ng_location_select.php';
}
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$db       = new Database();
$staffId  = (int) ($_SESSION['staff_id'] ?? 0);
$staffName = trim((string) ($_SESSION['staff_name'] ?? 'Teacher'));

/* ------------------------------------------------------------------ access */

/** Classes this teacher is the class teacher of (id => display name). */
$myClasses = [];
foreach (staffAttendanceClasses($db, $staffId) as $c) {
    $myClasses[(int) $c->id] = (string) $c->display_name;
}

if (empty($myClasses)) {
    render_header('Edit Student');
    staff_page_header('Edit Student', 'Only a class teacher can edit learner records.');
    ?>
    <div class="card m-0 p-8 text-center">
        <div class="w-14 h-14 rounded-2xl mx-auto mb-4 flex items-center justify-center" style="background:#b4530914; color:#b45309;">
            <i class="fas fa-lock text-xl"></i>
        </div>
        <h3 class="m-0 mb-2">You are not a class teacher</h3>
        <p class="m-0 text-[13px] text-[#5a6678] leading-relaxed">
            Editing learner details is limited to the class teacher of that class.
            Ask the school office to make you the class teacher of your class.
        </p>
    </div>
    <?php
    render_footer();
    exit();
}

/* ------------------------------------------------------- resolve the learner */

// The router puts the path segment into $_GET['student'] (falling back to
// ?student_id= / ?id= / ?uuid= for in-portal links).
$segment = trim((string) (
    $_GET['student'] ?? $_GET['student_id'] ?? $_GET['id'] ?? $_GET['uuid'] ?? ''
));
if ($segment === '') {
    redirect('/staff/academics/classes', 'Pick a learner to edit.', 'error');
}

// Column lists are resolved against the live schema so a database that is
// behind degrades gracefully instead of throwing "Unknown column".
$parts = [
    's.id AS student_pk',
    's.uuid AS student_uuid',
    'sa.class_id AS student_class_id',
];
$parts = array_merge($parts, dbSelectColumns('students', 's', [
    'student_id'      => 'student_id',
    'admission_no'    => 'admission_no',
    'admission_number' => 'admission_number',
    'admission_year'  => 'admission_year',
    'first_name'      => 'first_name',
    'middle_name'     => 'middle_name',
    'last_name'       => 'last_name',
    'gender'          => 'gender',
    'date_of_birth'   => 'date_of_birth',
    'passport'        => 'passport',
    'status'          => 'status',
]));
$parts = array_merge($parts, dbSelectColumns('student_academic', 'sa', [
    'class_id'        => 'class_id',
    'current_class'   => 'current_class',
    'arm'             => 'arm',
    'current_session' => 'current_session',
    'boarding_type'   => 'boarding_type',
]));
$parts = array_merge($parts, dbSelectColumns('student_parents', 'sp', [
    'parent_name'         => 'parent_name',
    'parent_phone'        => 'parent_phone',
    'parent_relationship' => 'parent_relationship',
    'father_name'         => 'father_name',
    'father_phone'        => 'father_phone',
]));
$parts = array_merge($parts, dbSelectColumns('student_contact', 'sc', [
    'residential_address' => 'residential_address',
    'state_of_origin'     => 'state_of_origin',
    'lga'                 => 'lga',
]));
$parts = array_merge($parts, dbSelectColumns('student_medical', 'sm', [
    'blood_group' => 'blood_group',
    'genotype'    => 'genotype',
    'allergies'   => 'allergies',
]));

$lookupSql = "SELECT " . implode(",\n                     ", $parts) . "
              FROM students s
              LEFT JOIN student_academic sa ON s.id = sa.student_id
              LEFT JOIN student_parents sp ON s.id = sp.student_id
              LEFT JOIN student_contact sc ON s.id = sc.student_id
              LEFT JOIN student_medical sm ON s.id = sm.student_id
              WHERE s.uuid = :val OR s.admission_no = :val OR s.student_id = :val";
if (ctype_digit($segment)) {
    $lookupSql .= " OR s.id = :numid";
}
$lookupSql .= " LIMIT 1";

$db->query($lookupSql);
$db->bind(':val', $segment);
if (ctype_digit($segment)) {
    $db->bind(':numid', (int) $segment);
}
$s = $db->single();

if (!$s || !$s->student_pk) {
    redirect('/staff/academics/classes', 'Student record not found.', 'error');
}

// Restore the conventional aliases the page and the UPDATE handlers use.
$s->id   = $s->student_pk;
$s->uuid = $s->student_uuid;

/*
 * Reject coerced/ambiguous matches: MySQL would happily compare a hex uuid
 * against an INT id, so an exact match on one of the real identifiers is
 * required before anything is shown or saved.
 */
$exact = ($segment === (string) $s->uuid)
    || ($segment === (string) ($s->admission_no ?? ''))
    || ($segment === (string) ($s->student_id ?? ''))
    || (ctype_digit($segment) && (int) $segment === (int) $s->id);
if (!$exact) {
    redirect('/staff/academics/classes', 'Student record not found.', 'error');
}

/* ------------------------------------------------------- ownership check */

// The learner's class comes from `student_academic.class_id`, falling back to a
// name match when the id was never set (older imported rows).
$learnerClassId = (int) ($s->student_class_id ?? 0);
if ($learnerClassId <= 0 && trim((string) ($s->current_class ?? '')) !== '') {
    try {
        $db->query("SELECT id FROM classes
                    WHERE CONVERT(class_name USING utf8mb4) COLLATE utf8mb4_general_ci
                        = CONVERT(:cn USING utf8mb4) COLLATE utf8mb4_general_ci
                      AND (arm = :arm OR COALESCE(arm, '') = '')
                    ORDER BY id LIMIT 1");
        $db->bind(':cn', trim((string) $s->current_class));
        $db->bind(':arm', trim((string) ($s->arm ?? '')));
        $learnerClassId = (int) ($db->single()->id ?? 0);
    } catch (Throwable $e) {
        $learnerClassId = 0;
    }
}

if ($learnerClassId <= 0 || !isset($myClasses[$learnerClassId])) {
    // `student_academic.class_id` is sometimes stale: fall back to the
    // recorded class NAME before refusing (the eligibility rule is the
    // teacher owns the learner's real class).
    $byName = trim((string) ($s->current_class ?? ''));
    if ($byName !== '') {
        try {
            $db->query("SELECT id FROM classes
                        WHERE CONVERT(class_name USING utf8mb4) COLLATE utf8mb4_general_ci
                            = CONVERT(:cn USING utf8mb4) COLLATE utf8mb4_general_ci
                          AND (arm = :arm OR COALESCE(arm, '') = '')
                        ORDER BY id LIMIT 1");
            $db->bind(':cn', $byName);
            $db->bind(':arm', trim((string) ($s->arm ?? '')));
            $learnerClassId = (int) ($db->single()->id ?? 0);
        } catch (Throwable $e) {
            $learnerClassId = 0;
        }
    }
}

if (!isset($myClasses[$learnerClassId])) {
    redirect(
        '/staff/academics/classes',
        'That learner is not in a class you are the class teacher of.',
        'error'
    );
}

$classLabel = $myClasses[$learnerClassId];

/* ------------------------------------------------------------- POST: save */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_update'])) {
    security_csrf_guard();

    // Re-check ownership on POST: never trust a hidden field.
    if (!isset($myClasses[$learnerClassId])) {
        redirect('/staff/academics/classes', 'You cannot edit that learner.', 'error');
    }

    $errors = [];
    $firstName = trim((string) ($_POST['first_name'] ?? ''));
    $lastName  = trim((string) ($_POST['last_name'] ?? ''));
    $middle    = trim((string) ($_POST['middle_name'] ?? ''));
    $gender    = (string) ($_POST['gender'] ?? '');
    $dob       = trim((string) ($_POST['dob'] ?? ''));

    if ($firstName === '') { $errors[] = 'First name is required.'; }
    if ($lastName === '')  { $errors[] = 'Surname is required.'; }
    if (!in_array($gender, ['Male', 'Female'], true)) { $errors[] = 'Pick a gender.'; }
    if ($dob === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
        $errors[] = 'Date of birth is required (YYYY-MM-DD).';
    }

    $parentName  = trim((string) ($_POST['parent_name'] ?? ''));
    $parentPhone = trim((string) ($_POST['parent_phone'] ?? ''));
    /*
     * The guardian block is OPTIONAL, not mandatory.
     *
     * Many learners imported from the old register have no guardian row at all
     * (locally all 13 Primary 2 learners had none). Making the phone mandatory
     * here meant a class teacher could never save the form — not even to fix a
     * spelling or add a passport photo — because the field started empty and
     * `required` blocked the submit. Accept a blank phone; validate it only when
     * something was actually typed.
     */
    if ($parentPhone !== '' && strlen(preg_replace('/\D/', '', $parentPhone)) < 7) {
        $errors[] = 'The parent / guardian phone number looks incomplete. Use at least 7 digits, or leave it blank.';
    }

    // Optional photograph — validated by core/Uploads.php, never by extension.
    $passport = (string) ($s->passport ?? '');
    $newUpload = null;
    if (!empty($_FILES['passport']['name'] ?? '')) {
        $upload = sec_handle_upload(
            $_FILES['passport'],
            __DIR__ . '/../../assets/img/passports',
            'image',
            'P_STF_'
        );
        if (!empty($upload['ok'])) {
            $passport  = (string) $upload['filename'];
            $newUpload = (string) ($upload['path'] ?? '');
        } else {
            $errors[] = (string) ($upload['error'] ?? 'The photograph could not be saved.');
        }
    }

    if ($errors) {
        setFlashAndReload(
            implode(' ', $errors),
            'error',
            '/staff/students/edit/' . rawurlencode((string) $s->uuid)
        );
    }

    try {
        $db->beginTransaction();

        // Update Identity — the SAME columns the admin screen writes. Placement
        // (current_class / arm / session / boarding / status / admission year)
        // is deliberately NOT writable from the staff portal.
        $db->query("UPDATE students
                    SET first_name = :fname, middle_name = :mname, last_name = :lname,
                        gender = :gender, date_of_birth = :dob, passport = :pict
                    WHERE id = :id");
        $db->bind(':fname', $firstName);
        $db->bind(':mname', $middle);
        $db->bind(':lname', $lastName);
        $db->bind(':gender', $gender);
        $db->bind(':dob', $dob);
        $db->bind(':pict', $passport);
        $db->bind(':id', (int) $s->id);
        $db->execute();

        $studentPk = (int) $s->id;

        // Parent / Guardian (unified single contact, same as the admin form).
        $relationship = trim((string) ($_POST['parent_relationship'] ?? ''));
        if (!in_array($relationship, ['Parent', 'Guardian', 'Other'], true)) {
            $relationship = 'Parent';
        }

        dbUpsertStudentChild($db, 'student_parents', $studentPk, [
            'parent_name'         => $parentName !== '' ? $parentName : null,
            'parent_phone'        => $parentPhone !== '' ? $parentPhone : null,
            'parent_relationship' => $relationship,
            'father_name'         => $parentName !== '' ? $parentName : null,
            'father_phone'        => $parentPhone !== '' ? $parentPhone : null,
        ]);

        // Residency / origin.
        dbUpsertStudentChild($db, 'student_contact', $studentPk, [
            'residential_address' => trim((string) ($_POST['residential_address'] ?? '')) ?: null,
            'state_of_origin'     => trim((string) ($_POST['state_of_origin'] ?? '')) ?: null,
            'lga'                 => trim((string) ($_POST['lga'] ?? '')) ?: null,
        ]);

        // Medical — the columns are ENUMs, so normalise before binding or MySQL
        // silently stores '' (or throws in strict mode).
        $allowedBlood = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
        $allowedGeno  = ['AA', 'AS', 'SS', 'AC', 'SC'];
        $bloodGroup   = strtoupper(trim((string) ($_POST['blood_group'] ?? '')));
        $genotype     = strtoupper(trim((string) ($_POST['genotype'] ?? '')));
        if (!in_array($bloodGroup, $allowedBlood, true)) { $bloodGroup = null; }
        if (!in_array($genotype, $allowedGeno, true))   { $genotype   = null; }

        dbUpsertStudentChild($db, 'student_medical', $studentPk, [
            'blood_group' => $bloodGroup,
            'genotype'    => $genotype,
            'allergies'   => trim((string) ($_POST['allergies'] ?? '')) ?: null,
        ]);

        $db->commit();

        // Drop the previous photograph only AFTER the row is committed, so a
        // failed save can never leave the learner pointing at a deleted file.
        $oldPassport = (string) ($s->passport ?? '');
        if ($newUpload !== null && $oldPassport !== '' && $oldPassport !== $passport) {
            $oldFile = __DIR__ . '/../../assets/img/passports/' . basename($oldPassport);
            if (is_file($oldFile)) {
                @unlink($oldFile);
            }
        }

        logActivity('staff', $staffId, 'Updated learner record: ' . (string) ($s->student_id ?? $s->id));
        redirect(
            '/staff/students/view/' . rawurlencode((string) $s->uuid),
            'Learner record updated.',
            'success'
        );
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        // Do not leave an orphaned photo behind when the write failed.
        if ($newUpload !== null) {
            @unlink($newUpload);
        }
        error_log('[staff/students/edit] ' . $e->getMessage());
        setFlashAndReload(
            'The record could not be saved. Please try again.',
            'error',
            '/staff/students/edit/' . rawurlencode((string) $s->uuid)
        );
    }
}

/* ------------------------------------------------------------------ render */

// Dropdown values (same source the admin form uses).
$dropdowns = [];
try {
    $db->query("SELECT setting_key, setting_value FROM student_settings
                WHERE setting_group = 'dropdown' AND is_active = 1");
    foreach ($db->resultSet() ?: [] as $d) {
        $dropdowns[$d->setting_key][] = $d->setting_value;
    }
} catch (Throwable $e) {
    $dropdowns = [];
}

$sessions = getAllSessions();
if (empty($sessions)) {
    $y = (int) date('Y') - 1;
    for ($i = 0; $i <= 4; $i++) {
        $sessions[] = (object) ['name' => ($y + $i) . '/' . ($y + $i + 1)];
    }
}
$currentSession = (string) ($s->current_session ?? activeSession());

$fullName = trim(($s->last_name ?? '') . ' ' . ($s->first_name ?? '') . ' ' . ($s->middle_name ?? ''));
$initials = portal_name_initials($fullName, 'ST');

render_header('Edit Student: ' . ($s->first_name ?? ''));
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
                Admission No: <strong class="text-brand-blue font-mono"><?php echo htmlspecialchars((string) ($s->admission_no ?? '--'), ENT_QUOTES, 'UTF-8'); ?></strong>
                &middot; Class: <strong class="text-brand-blue"><?php echo htmlspecialchars($classLabel, ENT_QUOTES, 'UTF-8'); ?></strong>
            </p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="/staff/students/view/<?php echo rawurlencode((string) $s->uuid); ?>" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline">
            <i class="fas fa-eye text-xs text-[#9aa3b0]"></i> View Dossier
        </a>
        <a href="/staff/academics/classes" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline">
            <i class="fas fa-arrow-left text-xs text-[#9aa3b0]"></i> My Classes
        </a>
    </div>
</div>

<div class="mb-6 px-4 py-3 rounded-xl text-[12.5px] bg-blue-50 text-[#012047] border border-blue-100">
    <i class="fas fa-circle-info mr-1.5"></i>
    You can correct this learner's details for your class. Moving a learner to another class,
    changing the admission year or suspending an account stays with the school office.
</div>

<form action="" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    <!-- Left Column: primary information -->
    <div class="lg:col-span-8 space-y-6">
        <!-- Personal Identification -->
        <div class="card">
            <h3 style="margin:0 0 16px;"><i class="fas fa-user text-xs mr-1 text-[#5a6678]"></i> Personal Identification</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label style="margin-top:0;">Surname / Last Name <span class="text-red-500">*</span></label>
                    <input type="text" name="last_name" value="<?php echo htmlspecialchars((string) ($s->last_name ?? ''), ENT_QUOTES, 'UTF-8'); ?>" required>
                </div>
                <div>
                    <label style="margin-top:0;">First Name <span class="text-red-500">*</span></label>
                    <input type="text" name="first_name" value="<?php echo htmlspecialchars((string) ($s->first_name ?? ''), ENT_QUOTES, 'UTF-8'); ?>" required>
                </div>
                <div>
                    <label style="margin-top:0;">Middle Name</label>
                    <input type="text" name="middle_name" value="<?php echo htmlspecialchars((string) ($s->middle_name ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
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
                    <input type="date" name="dob" value="<?php echo htmlspecialchars((string) ($s->date_of_birth ?? ''), ENT_QUOTES, 'UTF-8'); ?>" required>
                </div>
            </div>
        </div>

        <!-- Academic Placement (read-only) -->
        <div class="card">
            <h3 style="margin:0 0 6px;"><i class="fas fa-graduation-cap text-xs mr-1 text-[#5a6678]"></i> Academic Placement</h3>
            <p class="text-xs text-[#5a6678] m-0 mb-4">Set by the school office. Tell the office if any of this is wrong.</p>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label style="margin-top:0;">Current Class</label>
                    <input type="text" value="<?php echo htmlspecialchars(trim((string) ($s->current_class ?? '') . ' ' . (string) ($s->arm ?? '')), ENT_QUOTES, 'UTF-8'); ?>" readonly style="background:#f2f4f7;">
                </div>
                <div>
                    <label style="margin-top:0;">Academic Session</label>
                    <input type="text" value="<?php echo htmlspecialchars($currentSession, ENT_QUOTES, 'UTF-8'); ?>" readonly style="background:#f2f4f7;">
                </div>
                <div>
                    <label style="margin-top:0;">Boarding Type</label>
                    <input type="text" value="<?php echo htmlspecialchars((string) ($s->boarding_type ?? 'Day') === 'Boarding' ? 'Boarding' : 'Day Scholar', ENT_QUOTES, 'UTF-8'); ?>" readonly style="background:#f2f4f7;">
                </div>
            </div>
        </div>

        <!-- Parent / Guardian -->
        <div class="card">
            <h3 style="margin:0 0 6px;"><i class="fas fa-user-friends text-xs mr-1 text-[#5a6678]"></i> Parent / Guardian</h3>
            <p class="text-xs text-[#5a6678] m-0 mb-4">Primary parent or guardian contact for results, communications, and emergency notices.</p>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label style="margin-top:0;">Parent / Guardian Name <span class="text-[#9aa3b0] font-normal">(optional)</span></label>
                    <input type="text" name="parent_name" value="<?php echo htmlspecialchars((string) (($s->parent_name ?: ($s->father_name ?? '')) ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Parent's full name">
                </div>
                <div>
                    <label style="margin-top:0;">Phone Number <span class="text-[#9aa3b0] font-normal">(optional)</span></label>
                    <input type="tel" name="parent_phone" value="<?php echo htmlspecialchars((string) (($s->parent_phone ?: ($s->father_phone ?? '')) ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. 08012345678">
                </div>
                <div>
                    <label style="margin-top:0;">Relationship / Title</label>
                    <?php $curRel = (string) ($s->parent_relationship ?? 'Parent'); ?>
                    <select name="parent_relationship">
                        <option value="Parent" <?php echo in_array($curRel, ['Parent', 'Parent / Guardian'], true) ? 'selected' : ''; ?>>Parent / Guardian</option>
                        <option value="Guardian" <?php echo $curRel === 'Guardian' ? 'selected' : ''; ?>>Guardian / Sponsor</option>
                        <option value="Other" <?php echo $curRel === 'Other' ? 'selected' : ''; ?>>Other</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Residency & Contact -->
        <div class="card">
            <h3 style="margin:0 0 16px;"><i class="fas fa-map-marker-alt text-xs mr-1 text-[#5a6678]"></i> Residency &amp; Location</h3>
            <div class="space-y-4">
                <div>
                    <label style="margin-top:0;">Residential Address</label>
                    <textarea name="residential_address" rows="2"><?php echo htmlspecialchars((string) ($s->residential_address ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <?php if (function_exists('ngLocationFields')) { ngLocationFields((string) ($s->state_of_origin ?? ''), (string) ($s->lga ?? ''), 'contents'); } else { ?>
                        <div><label style="margin-top:0;">State of Origin</label><input type="text" name="state_of_origin" value="<?php echo htmlspecialchars((string) ($s->state_of_origin ?? ''), ENT_QUOTES, 'UTF-8'); ?>"></div>
                        <div><label style="margin-top:0;">Local Government Area (LGA)</label><input type="text" name="lga" value="<?php echo htmlspecialchars((string) ($s->lga ?? ''), ENT_QUOTES, 'UTF-8'); ?>"></div>
                    <?php } ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: photograph, medical, actions -->
    <div class="lg:col-span-4 space-y-6">
        <!-- Photograph -->
        <div class="card text-center">
            <h3 style="margin:0 0 14px;"><i class="fas fa-camera text-xs mr-1 text-[#5a6678]"></i> Student Photograph</h3>
            <div class="w-28 h-28 mx-auto rounded-2xl border-2 border-brand-gold bg-[#F4F5F8] relative overflow-hidden group mb-3 flex items-center justify-center">
                <?php if (!empty($s->passport)): ?>
                    <img src="<?php echo htmlspecialchars(passport_url((string) $s->passport), ENT_QUOTES, 'UTF-8'); ?>" id="pImg" class="w-full h-full object-cover">
                <?php else: ?>
                    <span id="pInitials" class="font-serif text-3xl font-bold text-brand-blue"><?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?></span>
                    <img src="" id="pImg" class="w-full h-full object-cover hidden" alt="">
                <?php endif; ?>
                <div class="absolute inset-0 bg-black/50 flex flex-col items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity cursor-pointer text-white">
                    <i class="fas fa-camera text-lg"></i>
                    <span class="text-[10px] mt-1 font-semibold">Change</span>
                </div>
                <input type="file" name="passport" accept="image/*" data-upload="image" class="absolute inset-0 opacity-0 cursor-pointer" onchange="staffPreviewPhoto(this)">
            </div>
            <p class="text-xs text-[#9aa3b0] m-0">Click the photo to choose a replacement (max 5 MB).</p>
        </div>

        <!-- Medical -->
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
                        <?php foreach (['AA', 'AS', 'SS', 'AC', 'SC'] as $gt): ?>
                            <option value="<?php echo $gt; ?>" <?php echo (($s->genotype ?? '') === $gt) ? 'selected' : ''; ?>><?php echo $gt; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div>
                <label style="margin-top:0;">Allergies / Medical Notes</label>
                <textarea name="allergies" rows="2" placeholder="List any known allergies or medical notes..."><?php echo htmlspecialchars((string) ($s->allergies ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
            </div>
        </div>

        <!-- Actions -->
        <div class="card">
            <button type="submit" name="submit_update" class="w-full" style="padding:12px 20px; font-size:14px; display:inline-flex; align-items:center; justify-content:center; gap:8px;">
                <i class="fas fa-save text-xs"></i> Save Changes
            </button>
            <a href="/staff/students/view/<?php echo rawurlencode((string) $s->uuid); ?>" class="block text-center mt-3 text-xs text-[#5a6678] hover:text-brand-blue font-semibold no-underline">
                Cancel &amp; return to dossier
            </a>
        </div>
    </div>
</form>

<?php if (function_exists('ngLocationScript')) { ngLocationScript(); } ?>

<script>
function staffPreviewPhoto(input) {
    if (!input.files || !input.files[0]) { return; }
    const img = document.getElementById('pImg');
    const initials = document.getElementById('pInitials');
    if (!img) { return; }
    img.src = URL.createObjectURL(input.files[0]);
    img.classList.remove('hidden');
    if (initials) { initials.classList.add('hidden'); }
}
</script>

<?php render_footer(); ?>
