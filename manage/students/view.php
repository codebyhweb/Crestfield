<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

// Robust identifier retrieval from GET or URL path (/manage/students/view/{uuid})
$targetUuid = $_GET['uuid'] ?? $_GET['id'] ?? '';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$parts = explode('/', trim($uriPath, '/'));
$last = end($parts);
if ($last !== false && $last !== 'view' && $last !== 'view.php') {
    $targetUuid = urldecode($last);
}

// Canonical redirect: if visited with ?uuid= or ?id= directly on /manage/students/view, 301 redirect to clean REST route
if (!empty($_GET['uuid']) && ($last === 'view' || $last === 'view.php')) {
    header("Location: /manage/students/view/" . urlencode($_GET['uuid']), true, 301);
    exit;
}

if ($targetUuid === '') {
    redirect('/manage/students', 'Institutional identifier missing.', 'error');
}

$db = new Database();

// Resolve the identifier by column type.
// IMPORTANT: never compare a hex UUID against the INT `id` column — MySQL coerces
// '7b0230...' to 7 and would silently load the wrong learner. Only treat the
// identifier as a numeric id when it is entirely digits.
// Also alias the student's own id/uuid: joined `*.id` columns would otherwise
// overwrite `s.id` (and `s.uuid`), which made writes target NULL.
//
// Column lists are resolved against the live schema so a database that is behind
// (e.g. a missing optional column) degrades gracefully instead of throwing 1054.
$selectParts = [
    's.id AS student_pk',
    's.uuid AS student_uuid',
];
$selectParts = array_merge($selectParts, dbSelectColumns('students', 's', [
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
$selectParts = array_merge($selectParts, dbSelectColumns('student_academic', 'sa', [
    'class_id'        => 'class_id',
    'current_class'   => 'current_class',
    'arm'             => 'arm',
    'current_session' => 'current_session',
    'entry_class'     => 'entry_class',
    'admission_date'  => 'admission_date',
    'boarding_type'   => 'boarding_type',
]));
$selectParts = array_merge($selectParts, dbSelectColumns('student_parents', 'sp', [
    'parent_name'         => 'parent_name',
    'parent_phone'        => 'parent_phone',
    'parent_relationship' => 'parent_relationship',
    'father_name'         => 'father_name',
    'father_phone'        => 'father_phone',
    'father_occupation'   => 'father_occupation',
]));
$selectParts = array_merge($selectParts, dbSelectColumns('student_contact', 'sc', [
    'residential_address' => 'residential_address',
    'state_of_origin'     => 'state_of_origin',
    'lga'                 => 'lga',
    'religion'            => 'religion',
]));
$selectParts = array_merge($selectParts, dbSelectColumns('student_medical', 'sm', [
    'blood_group' => 'blood_group',
    'genotype'    => 'genotype',
    'allergies'   => 'allergies',
]));

$lookupSql = "SELECT " . implode(",\n                     ", $selectParts) . "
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
    $lookupSql .= "\n                 OR s.id = :numid";
}
$lookupSql .= "\n              LIMIT 1";

$db->query($lookupSql);
$db->bind(':val', $targetUuid);
if (ctype_digit($targetUuid)) {
    $db->bind(':numid', (int) $targetUuid);
}
$s = $db->single();

if (!$s) {
    redirect('/manage/students', 'Student record not localized in registry.', 'error');
}

// Restore the conventional aliases so the rest of the template keeps working.
$s->id  = $s->student_pk;
$s->uuid = $s->student_uuid;

// Guard against ambiguous/coerced matches: the requested identifier must
// genuinely belong to the returned learner.
$matchedExactly = ($targetUuid === (string) $s->uuid)
    || ($targetUuid === (string) ($s->admission_no ?? ''))
    || ($targetUuid === (string) ($s->student_id ?? ''))
    || (ctype_digit($targetUuid) && (int) $targetUuid === (int) $s->id);

if (!$matchedExactly) {
    redirect('/manage/students', 'Student record not localized in registry.', 'error');
}

$fullName = trim(($s->last_name ?? '') . ' ' . ($s->first_name ?? '') . ' ' . ($s->middle_name ?? ''));
$initials = portal_name_initials($fullName, 'ST');
$admNo    = (string) ($s->admission_no ?: ($s->student_id ?? ''));
$dobLabel = !empty($s->date_of_birth) ? date('d M, Y', strtotime($s->date_of_birth)) : '--';
$admLabel = !empty($s->admission_date) ? date('d M, Y', strtotime($s->admission_date)) : '--';
$pillClass = ($s->status === 'Active') ? 'pill-green' : (($s->status === 'Suspended' || $s->status === 'Inactive') ? 'pill-red' : 'pill-amber');

render_header("Profile: " . $fullName);
?>

<!-- Page Header with Gold Bar Accent -->
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                Student Dossier &mdash; <?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?>
            </h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">
                Admission No: <strong class="text-brand-blue font-mono"><?php echo htmlspecialchars($s->admission_no ?? '--', ENT_QUOTES, 'UTF-8'); ?></strong> &middot; 
                Student ID: <strong class="text-brand-blue font-mono"><?php echo htmlspecialchars($s->student_id ?? '--', ENT_QUOTES, 'UTF-8'); ?></strong>
            </p>
        </div>
    </div>
    <div class="flex items-center gap-2 no-print">
        <a href="/manage/students" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline">
            <i class="fas fa-arrow-left text-xs text-[#9aa3b0]"></i> Registry
        </a>
    </div>
</div>

<!-- Key Stat Cards -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic" style="background:#eef2f7;color:var(--brand-blue);"><i class="fas fa-venus-mars"></i></div>
        <div>
            <div class="stat-number" style="font-size:1.4rem;"><?php echo htmlspecialchars($s->gender ?: '--', ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="stat-label">Gender</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic" style="background:#fdf2e4;color:#b45309;"><i class="fas fa-birthday-cake"></i></div>
        <div>
            <div class="stat-number" style="font-size:1.3rem;"><?php echo htmlspecialchars($dobLabel, ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="stat-label">Date of Birth</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic" style="background:#e8f0fb;color:#3B82F6;"><i class="fas fa-calendar-check"></i></div>
        <div>
            <div class="stat-number" style="font-size:1.3rem;"><?php echo htmlspecialchars($admLabel, ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="stat-label">Admission Date</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic" style="background:#e7f6ee;color:#1F8A5B;"><i class="fas fa-shield-alt"></i></div>
        <div>
            <div class="stat-number" style="font-size:1.4rem;">
                <span class="pill <?php echo $pillClass; ?>"><?php echo htmlspecialchars($s->status ?? 'Active', ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
            <div class="stat-label">Enrollment Status</div>
        </div>
    </div>
</div>

<!-- Main Two-Column Layout -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <!-- Left Column: Primary Identity & Details (Col 8) -->
    <div class="lg:col-span-8 space-y-6">
        <!-- Identity Dossier Card -->
        <div class="card">
            <h3 style="margin:0 0 16px;"><i class="fas fa-id-card text-xs mr-1 text-[#5a6678]"></i> Identity &amp; Placement</h3>
            <div class="flex items-start gap-5 flex-wrap sm:flex-nowrap pb-6 border-b border-[#E6E8EC]">
                <div class="w-24 h-24 rounded-2xl overflow-hidden shrink-0 border border-[#E6E8EC] flex items-center justify-center bg-[#F4F5F8]">
                    <?php if (!empty($s->passport)): ?>
                        <img src="<?php echo htmlspecialchars(passport_url((string) $s->passport), ENT_QUOTES, 'UTF-8'); ?>"
                             alt="<?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?>"
                             class="w-full h-full object-cover">
                    <?php else: ?>
                        <span class="font-serif text-3xl font-bold text-brand-blue"><?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endif; ?>
                </div>
                <div class="flex-1 min-w-[200px]">
                    <h2 class="text-xl font-bold m-0 leading-tight" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                        <?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?>
                    </h2>
                    <p class="text-xs text-[#5a6678] m-0 mt-1">
                        Portal Username: <strong class="text-brand-blue">@<?php echo htmlspecialchars($s->username ?? $s->student_id, ENT_QUOTES, 'UTF-8'); ?></strong>
                    </p>
                    <div class="flex flex-wrap gap-2 mt-3">
                        <span class="pill pill-blue"><i class="fas fa-chalkboard"></i> Class: <?php echo htmlspecialchars(trim(($s->current_class ?? 'Unset') . ' ' . ($s->arm ?? '')), ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="pill pill-amber"><i class="fas fa-bed"></i> <?php echo htmlspecialchars($s->boarding_type ?: 'Day', ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="pill <?php echo $pillClass; ?>"><i class="fas fa-circle text-[8px]"></i> <?php echo htmlspecialchars($s->status ?? 'Active', ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-5 text-sm">
                <div>
                    <label style="margin-top:0; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; color:#9aa3b0;">Surname</label>
                    <div class="font-semibold text-brand-blue mt-0.5"><?php echo htmlspecialchars($s->last_name ?? '--', ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div>
                    <label style="margin-top:0; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; color:#9aa3b0;">First Name</label>
                    <div class="font-semibold text-brand-blue mt-0.5"><?php echo htmlspecialchars($s->first_name ?? '--', ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div>
                    <label style="margin-top:0; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; color:#9aa3b0;">Middle Name</label>
                    <div class="font-semibold text-brand-blue mt-0.5"><?php echo htmlspecialchars($s->middle_name ?: 'None', ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div>
                    <label style="margin-top:0; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; color:#9aa3b0;">Academic Session</label>
                    <div class="font-semibold text-brand-blue mt-0.5"><?php echo htmlspecialchars($s->current_session ?: activeSession(), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div>
                    <label style="margin-top:0; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; color:#9aa3b0;">Entry Class</label>
                    <div class="font-semibold text-brand-blue mt-0.5"><?php echo htmlspecialchars($s->entry_class ?: 'Initial', ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div>
                    <label style="margin-top:0; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; color:#9aa3b0;">Admission Number</label>
                    <div class="font-mono font-semibold text-brand-blue mt-0.5"><?php echo htmlspecialchars($s->admission_no ?? '--', ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div>
                    <label style="margin-top:0; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; color:#9aa3b0;">Admission Year</label>
                    <div class="font-semibold text-brand-blue mt-0.5"><?php echo htmlspecialchars($s->admission_year ?: (isset($s->admission_no) ? (explode('/', $s->admission_no)[1] ?? '--') : '--'), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            </div>
        </div>

        <!-- Parent / Guardian Details Card -->
        <div class="card">
            <h3 style="margin:0 0 16px;"><i class="fas fa-user-friends text-xs mr-1 text-[#5a6678]"></i> Parent / Guardian Details</h3>
            <div class="p-4 rounded-xl border border-[#E6E8EC] bg-[#fafbfc]">
                <div class="flex items-center justify-between gap-3 mb-2">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-brand-darkgold">
                        <i class="fas fa-shield-alt mr-1"></i> <?php echo htmlspecialchars($s->parent_relationship ?: 'Parent / Guardian', ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                </div>
                <?php
                $pDisplayName  = trim((string) ($s->parent_name ?? ''));
                $pDisplayPhone = trim((string) ($s->parent_phone ?? ''));
                if ($pDisplayName === '')  { $pDisplayName  = trim((string) ($s->father_name ?? '')) ?: 'Not recorded'; }
                if ($pDisplayPhone === '') { $pDisplayPhone = trim((string) ($s->father_phone ?? '')); }
                ?>
                <div class="text-base font-bold text-brand-blue"><?php echo htmlspecialchars($pDisplayName, ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="mt-3 pt-2.5 border-t border-[#E6E8EC]">
                    <?php if (!empty($pDisplayPhone)): ?>
                        <a href="tel:<?php echo htmlspecialchars($pDisplayPhone, ENT_QUOTES, 'UTF-8'); ?>" class="inline-flex items-center gap-2 text-xs font-semibold text-brand-blue no-underline hover:underline">
                            <i class="fas fa-phone text-[10px] text-green-600"></i> <?php echo htmlspecialchars($pDisplayPhone, ENT_QUOTES, 'UTF-8'); ?>
                        </a>
                    <?php else: ?>
                        <span class="text-xs text-[#9aa3b0]">No phone number recorded</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Residency & Origin Card -->
        <div class="card">
            <h3 style="margin:0 0 16px;"><i class="fas fa-map-marker-alt text-xs mr-1 text-[#5a6678]"></i> Residency &amp; Origin</h3>
            <div class="space-y-4">
                <div>
                    <label style="margin-top:0; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; color:#9aa3b0;">Residential Address</label>
                    <div class="text-sm font-medium text-brand-blue mt-1 leading-relaxed">
                        <?php echo htmlspecialchars($s->residential_address ?: 'No residential address on file.', ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-3 border-t border-[#E6E8EC]">
                    <div>
                        <label style="margin-top:0; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; color:#9aa3b0;">State of Origin</label>
                        <div class="text-sm font-semibold text-brand-blue mt-0.5"><?php echo htmlspecialchars($s->state_of_origin ?: '--', ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <div>
                        <label style="margin-top:0; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; color:#9aa3b0;">Local Government Area (LGA)</label>
                        <div class="text-sm font-semibold text-brand-blue mt-0.5"><?php echo htmlspecialchars($s->lga ?: '--', ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Quick Links, Telemetry & Audit (Col 4) -->
    <div class="lg:col-span-4 space-y-6">
        <!-- Quick Menu Card -->
        <div class="card">
            <h3 style="margin:0 0 14px;">Quick Actions</h3>
            <div class="space-y-2">
                <a href="<?php echo adminManageUrl('attendance/student-history', $s->uuid); ?>" class="quick-link">
                    <span class="ic" style="background:#eef2f7;color:var(--brand-blue);"><i class="fas fa-calendar-check"></i></span>
                    Attendance History
                </a>
                <a href="/manage/students/edit/<?php echo urlencode($s->uuid); ?>" class="quick-link">
                    <span class="ic" style="background:#fdf2e4;color:#b45309;"><i class="fas fa-user-edit"></i></span>
                    Edit Student Record
                </a>
                <a href="/manage/students/print/<?php echo urlencode($s->uuid); ?>" target="_blank" rel="noopener" class="quick-link">
                    <span class="ic" style="background:#e7f6ee;color:#1F8A5B;"><i class="fas fa-print"></i></span>
                    Print Registration Form
                </a>
                <a href="/manage/impersonate/student/<?php echo urlencode($s->uuid); ?>" class="quick-link"
                   title="Open the student portal as this student (read-only monitoring)">
                    <span class="ic" style="background:#eef2ff;color:#4338ca;"><i class="fas fa-user-secret"></i></span>
                    View Student Portal
                </a>
                <a href="/manage/students" class="quick-link">
                    <span class="ic" style="background:#f0f2f5;color:#5a6678;"><i class="fas fa-users"></i></span>
                    Back to Registry
                </a>
                <button type="button" onclick="openModal('deleteStudentModal')" class="quick-link" style="background:#fdecea;border-color:#f8c9c3;color:#DC3545;">
                    <span class="ic" style="background:#fbd9d5;color:#DC3545;"><i class="fas fa-user-minus"></i></span>
                    Remove Student
                </button>
            </div>
        </div>

        <!-- Medical Telemetry Card -->
        <div class="card">
            <h3 style="margin:0 0 14px;"><i class="fas fa-heartbeat text-xs mr-1 text-[#DC3545]"></i> Clinical Telemetry</h3>
            <div class="grid grid-cols-2 gap-3 mb-4">
                <div class="p-3 rounded-xl border border-[#E6E8EC] bg-[#fafbfc] text-center">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-[#9aa3b0] mb-1">Blood Group</div>
                    <div class="font-serif text-xl font-bold text-brand-blue"><?php echo htmlspecialchars($s->blood_group ?: '--', ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div class="p-3 rounded-xl border border-[#E6E8EC] bg-[#fafbfc] text-center">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-[#9aa3b0] mb-1">Genotype</div>
                    <div class="font-serif text-xl font-bold text-brand-blue"><?php echo htmlspecialchars($s->genotype ?: '--', ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            </div>
            <div>
                <label style="margin-top:0; font-size:11px; text-transform:uppercase; letter-spacing:0.5px; color:#9aa3b0;">Allergies / Clinical Notes</label>
                <div class="text-xs text-[#5a6678] mt-1 p-2.5 rounded-lg bg-[#F8F9FA] border border-[#E6E8EC]">
                    <?php echo htmlspecialchars($s->allergies ?: 'No medical alerts or allergies noted.', ENT_QUOTES, 'UTF-8'); ?>
                </div>
            </div>
        </div>

        <!-- Record Audit Card -->
        <div class="card">
            <h3 style="margin:0 0 14px;">Record History</h3>
            <div class="space-y-2">
                <div class="ov-row" style="background:#F4F5F8;">
                    <span style="color:#5a6678;">Student ID</span>
                    <strong class="font-mono text-brand-blue"><?php echo htmlspecialchars($s->student_id ?? '--', ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
                <div class="ov-row" style="background:#F4F5F8;">
                    <span style="color:#5a6678;">Admission No</span>
                    <strong class="font-mono text-brand-blue"><?php echo htmlspecialchars($s->admission_no ?? '--', ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
                <div class="ov-row" style="background:#e8f0fb;">
                    <span style="color:#3B82F6;">Admitted</span>
                    <strong style="color:#3B82F6;"><?php echo !empty($s->created_at) ? date('d M, Y', strtotime($s->created_at)) : '--'; ?></strong>
                </div>
                <div class="ov-row" style="background:#eef0f3;">
                    <span style="color:#5a6678;">Enrollment Status</span>
                    <strong style="color:var(--brand-blue);"><?php echo htmlspecialchars($s->status ?: 'Active', ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Remove Student (danger zone) -->
<div id="deleteStudentModal" class="modal-overlay hidden">
    <div class="modal-box">
        <button type="button" class="modal-close" onclick="closeModal('deleteStudentModal')">&times;</button>
        <h3 style="color:#DC3545;"><i class="fas fa-triangle-exclamation mr-1"></i> Remove this student</h3>
        <p class="text-sm text-[#5a6678] m-0 mb-3">
            This deletes <strong class="text-brand-blue"><?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?></strong>
            and every record that belongs to them: attendance, results, fees and invoices,
            guardian links, medical notes and portal login.
        </p>
        <p class="text-sm m-0 mb-4 p-3 rounded-lg" style="background:#fdecea;color:#9b1c1c;">
            <i class="fas fa-circle-info mr-1"></i> This cannot be undone. Use <strong>Deactivate</strong> on the edit form
            instead if the student is only leaving temporarily.
        </p>
        <form method="POST" action="/manage/students/delete/<?php echo urlencode($s->uuid); ?>">
            <label for="confirmName" style="margin-top:0;">
                Type the admission number <strong class="font-mono"><?php echo htmlspecialchars($admNo, ENT_QUOTES, 'UTF-8'); ?></strong> to confirm
            </label>
            <input type="text" id="confirmName" name="confirm_name" autocomplete="off" required
                   placeholder="<?php echo htmlspecialchars($admNo, ENT_QUOTES, 'UTF-8'); ?>">
            <div class="flex items-center justify-end gap-2 mt-5">
                <button type="button" class="btn-view btn-muted" onclick="closeModal('deleteStudentModal')">Cancel</button>
                <button type="submit" name="confirm_delete" value="1" class="btn-view btn-danger">
                    <i class="fas fa-trash-can text-xs"></i> Delete Student
                </button>
            </div>
        </form>
    </div>
</div>

<?php render_footer(); ?>
