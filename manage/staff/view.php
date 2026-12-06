<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

// Robust identifier retrieval from GET or URL path (/manage/staff/view/{uuid})
$targetUuid = $_GET['uuid'] ?? $_GET['id'] ?? '';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$parts = explode('/', trim($uriPath, '/'));
$last = end($parts);
if ($last !== false && $last !== 'view' && $last !== 'view.php') {
    $targetUuid = urldecode($last);
}

// Canonical redirect: if visited with ?uuid= or ?id= directly on /manage/staff/view, 301 redirect to clean REST route
if (!empty($_GET['uuid']) && ($last === 'view' || $last === 'view.php')) {
    header("Location: /manage/staff/view/" . urlencode($_GET['uuid']), true, 301);
    exit;
}

if ($targetUuid === '') {
    redirect('/manage/staff', 'Personnel identifier missing.', 'error');
}

$db = new Database();

// High-precision staff registry fetch.
// Never compare a hex UUID against the INT `id` column (MySQL coerces it to a number).
// Column lists are resolved against the live schema so a lagging database degrades.
$staffParts = [
    's.id AS staff_pk',
    's.uuid AS staff_uuid',
];
$staffParts = array_merge($staffParts, dbSelectColumns('staff', 's', [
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
$staffParts = array_merge($staffParts, dbSelectColumns('staff_employment', 'se', [
    'role'            => 'role',
    'employment_type' => 'employment_type',
    'date_employed'   => 'date_employed',
    'salary'          => 'salary',
]));
$staffParts = array_merge($staffParts, dbSelectColumns('staff_contact', 'sc', [
    'phone'               => 'phone',
    'email'               => 'contact_email',
    'residential_address' => 'residential_address',
    'state_of_origin'     => 'state_of_origin',
    'lga'                 => 'lga',
]));
$staffParts = array_merge($staffParts, dbSelectColumns('staff_academic', 'sa', [
    'subjects_assigned' => 'subjects_assigned',
    'classes_assigned'  => 'classes_assigned',
    'is_class_teacher'  => 'is_class_teacher',
]));
$staffParts = array_merge($staffParts, dbSelectColumns('staff_education', 'sed', [
    'highest_qualification' => 'highest_qualification',
    'course_of_study'       => 'course_of_study',
    'institution_attended'  => 'institution_attended',
    'year_graduated'        => 'year_graduated',
    'certifications'        => 'certifications',
]));
$staffParts = array_merge($staffParts, dbSelectColumns('staff_bank', 'sb', [
    'bank_name'      => 'bank_name',
    'account_number' => 'account_number',
    'account_name'   => 'account_name',
    'bvn'            => 'bvn',
    'nin'            => 'nin',
]));

$staffLookup = "SELECT " . implode(",\n                   ", $staffParts) . "
            FROM staff s 
            LEFT JOIN staff_employment se ON s.id = se.staff_id
            LEFT JOIN staff_contact sc ON s.id = sc.staff_id
            LEFT JOIN staff_academic sa ON s.id = sa.staff_id
            LEFT JOIN staff_education sed ON s.id = sed.staff_id
            LEFT JOIN staff_bank sb ON s.id = sb.staff_id
            WHERE s.uuid = :val OR s.staff_id = :val";
if (ctype_digit($targetUuid)) {
    $staffLookup .= " OR s.id = :numid";
}
$staffLookup .= "\n            LIMIT 1";
$db->query($staffLookup);
$db->bind(':val', $targetUuid);
if (ctype_digit($targetUuid)) {
    $db->bind(':numid', (int) $targetUuid);
}
$s = $db->single();

if (!$s) {
    redirect('/manage/staff', 'Personnel record not localized in registry.', 'error');
}

// Restore conventional aliases shadowed by the joined `*.id` columns.
$s->id   = $s->staff_pk;
$s->uuid = $s->staff_uuid;

$staffExact = ($targetUuid === (string) $s->uuid)
    || ($targetUuid === (string) ($s->staff_id ?? ''))
    || (ctype_digit($targetUuid) && (int) $targetUuid === (int) $s->id);
if (!$staffExact) {
    redirect('/manage/staff', 'Personnel record not localized in registry.', 'error');
}

$fullName = trim(($s->first_name ?? '') . ' ' . ($s->last_name ?? ''));
$initials = portal_name_initials($fullName, 'ST');
$status = $s->status ?? 'Active';
$statusPill = ($status === 'Active') ? 'pill-success' : (($status === 'Inactive') ? 'pill-warning' : 'pill-danger');

// Parse Assigned Classes and Subjects
$assignedClasses = array_filter(array_map('trim', explode(',', $s->classes_assigned ?? '')));
$assignedSubjects = array_filter(array_map('trim', explode(',', $s->subjects_assigned ?? '')));

// Class teacher status: `staff_academic.is_class_teacher` is only the legacy
// manual flag and is never set by Manage → Academics → Classes. The
// authoritative record is `classes.class_teacher_id`, so derive the status
// from BOTH and use the real assignment when the flag disagrees.
$classTeacherOf = staffTeachingClasses($db, (int) $s->id);
$classTeacherOf = array_values(array_filter($classTeacherOf, static function ($c) use ($db, $s) {
    return staffIsClassTeacherOf($db, (int) $s->id, (int) $c->id);
}));
$isClassTeacher = !empty($classTeacherOf);
$classTeacherFlag = (($s->is_class_teacher ?? 'No') === 'Yes');

render_header("Profile: " . $fullName);
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Staff Dossier &mdash; <?php echo htmlspecialchars($fullName); ?>
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Staff ID: <strong class="text-brand-blue font-mono"><?php echo htmlspecialchars($s->staff_id); ?></strong> &middot; 
                    Role: <strong class="text-brand-blue"><?php echo htmlspecialchars($s->role ?: 'Unassigned'); ?></strong>
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2 no-print">
            <a href="/manage/staff" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-arrow-left text-xs"></i> Directory
            </a>
            <a href="/manage/impersonate/staff/<?php echo urlencode($s->uuid); ?>"
               title="Open the staff portal as this educator (read-only monitoring)"
               class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-indigo-50 border border-indigo-200 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 transition-all shadow-sm">
                <i class="fas fa-user-secret text-xs"></i> View Staff Portal
            </a>
            <a href="/manage/staff/edit/<?php echo urlencode($s->uuid); ?>" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-4 py-2 rounded-xl shadow transition-all">
                <i class="fas fa-pen text-xs"></i> Edit Profile
            </a>
            <button type="button" onclick="window.print()" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-slate-700 hover:bg-slate-50 transition-all shadow-sm cursor-pointer">
                <i class="fas fa-print text-xs"></i> Print
            </button>
        </div>
    </div>

    <!-- STAT METRIC CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-indigo-50 text-indigo-700"><i class="fas fa-venus-mars"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.3rem;"><?php echo htmlspecialchars($s->gender ?: '--'); ?></div>
                <div class="stat-label">Gender</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-briefcase"></i></div>
            <div>
                <div class="stat-number" style="color:#006808; font-size:1.3rem;"><?php echo htmlspecialchars($s->role ?: 'Staff'); ?></div>
                <div class="stat-label">Department / Role</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-clock"></i></div>
            <div>
                <div class="stat-number" style="color:#b45309; font-size:1.3rem;"><?php echo htmlspecialchars($s->employment_type ?: 'Permanent'); ?></div>
                <div class="stat-label">Employment Type</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-shield-alt"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.3rem;"><?php echo htmlspecialchars($status); ?></div>
                <div class="stat-label">Account Status</div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- LEFT COLUMN: AVATAR & CONTACT INFO -->
        <div class="space-y-6">
            <div class="card text-center p-6">
                <div class="w-28 h-28 mx-auto rounded-2xl bg-slate-100 border-2 border-slate-200 text-brand-blue flex items-center justify-center font-bold text-3xl shadow-sm overflow-hidden mb-4">
                    <?php if (passport_url((string) ($s->passport ?? '')) !== ''): ?>
                        <img src="<?php echo htmlspecialchars(passport_url((string) $s->passport), ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
                    <?php else: ?>
                        <span><?php echo htmlspecialchars($initials); ?></span>
                    <?php endif; ?>
                </div>
                <h3 class="text-lg font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;"><?php echo htmlspecialchars($fullName); ?></h3>
                <p class="text-xs text-slate-400 mt-1 mb-3">@<?php echo htmlspecialchars($s->username ?? 'staff'); ?></p>
                <div class="flex items-center justify-center gap-2">
                    <span class="pill <?php echo $statusPill; ?>"><?php echo htmlspecialchars($status); ?></span>
                    <span class="pill pill-info"><?php echo htmlspecialchars($s->role ?: 'Educator'); ?></span>
                </div>
            </div>

            <!-- CONTACT DETAILS -->
            <div class="card p-5">
                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-4 m-0 flex items-center gap-2">
                    <i class="fas fa-address-book text-amber-500"></i> Contact Information
                </h4>
                <div class="space-y-3 text-xs">
                    <div>
                        <span class="text-slate-400 block text-[11px]">Primary Phone</span>
                        <span class="font-semibold text-slate-800"><?php echo htmlspecialchars($s->phone ?: '--'); ?></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Official Email</span>
                        <span class="font-semibold text-slate-800 break-all"><?php echo htmlspecialchars($s->contact_email ?: '--'); ?></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Residential Address</span>
                        <span class="font-semibold text-slate-800"><?php echo htmlspecialchars($s->residential_address ?: '--'); ?></span>
                    </div>
                    <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-100">
                        <div>
                            <span class="text-slate-400 block text-[11px]">State of Origin</span>
                            <span class="font-semibold text-slate-800"><?php echo htmlspecialchars($s->state_of_origin ?: '--'); ?></span>
                        </div>
                        <div>
                            <span class="text-slate-400 block text-[11px]">L.G.A</span>
                            <span class="font-semibold text-slate-800"><?php echo htmlspecialchars($s->lga ?: '--'); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT TWO COLUMNS: DETAILS -->
        <div class="lg:col-span-2 space-y-6">

            <!-- ACADEMIC ASSIGNMENTS -->
            <div class="card p-5">
                <div class="flex items-center justify-between mb-4 border-b border-slate-100 pb-3">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 m-0 flex items-center gap-2">
                        <i class="fas fa-chalkboard-teacher text-indigo-500"></i> Academic Assignments
                    </h4>
                    <a href="/manage/staff/academic-assign" class="text-xs font-semibold text-brand-blue hover:underline flex items-center gap-1">
                        <i class="fas fa-cog text-[10px]"></i> Configure
                    </a>
                </div>

                <div class="space-y-4">
                    <div>
                        <span class="text-xs font-semibold text-slate-600 block mb-2">Assigned Classes</span>
                        <?php if (empty($assignedClasses)): ?>
                            <span class="text-xs text-slate-400 italic">No classes currently assigned.</span>
                        <?php else: ?>
                            <div class="flex flex-wrap gap-1.5">
                                <?php foreach($assignedClasses as $ac): ?>
                                    <span class="px-3 py-1 rounded-lg bg-indigo-50 text-indigo-800 border border-indigo-100 text-xs font-semibold">
                                        <?php echo htmlspecialchars($ac); ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div>
                        <span class="text-xs font-semibold text-slate-600 block mb-2">Assigned Subjects</span>
                        <?php if (empty($assignedSubjects)): ?>
                            <span class="text-xs text-slate-400 italic">No subjects currently assigned.</span>
                        <?php else: ?>
                            <div class="flex flex-wrap gap-1.5">
                                <?php foreach($assignedSubjects as $as): ?>
                                    <span class="px-3 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-100 text-xs font-semibold">
                                        <?php echo htmlspecialchars($as); ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="pt-2 border-t border-slate-100 space-y-2 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500 font-medium">Class Teacher Status:</span>
                            <span class="font-semibold <?php echo $isClassTeacher ? 'text-emerald-700' : 'text-slate-600'; ?>">
                                <?php echo $isClassTeacher ? 'Yes' : 'No'; ?>
                            </span>
                        </div>
                        <?php if ($isClassTeacher): ?>
                            <div class="flex flex-wrap items-center justify-end gap-1.5">
                                <?php foreach ($classTeacherOf as $ctClass): ?>
                                    <span class="px-3 py-1 rounded-lg bg-amber-50 text-amber-800 border border-amber-100 text-xs font-semibold">
                                        <i class="fas fa-chalkboard-teacher text-[10px] mr-1"></i><?php echo htmlspecialchars($ctClass->display_name ?? $ctClass->class_name); ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($classTeacherFlag): ?>
                            <p class="text-[11px] text-amber-700 bg-amber-50 border border-amber-100 rounded-lg px-2.5 py-1.5 m-0 leading-snug">
                                The legacy flag is set to <strong>Yes</strong>, but no class currently has this teacher assigned as its class teacher. Assign them in <em>Academics → Classes</em>.
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- EDUCATIONAL QUALIFICATIONS -->
            <div class="card p-5">
                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-4 m-0 flex items-center gap-2">
                    <i class="fas fa-graduation-cap text-amber-500"></i> Qualifications & Education
                </h4>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                    <div>
                        <span class="text-slate-400 block text-[11px]">Highest Qualification</span>
                        <span class="font-semibold text-slate-800"><?php echo htmlspecialchars($s->highest_qualification ?: '--'); ?></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Course of Study</span>
                        <span class="font-semibold text-slate-800"><?php echo htmlspecialchars($s->course_of_study ?: '--'); ?></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Institution Attended</span>
                        <span class="font-semibold text-slate-800"><?php echo htmlspecialchars($s->institution_attended ?: '--'); ?></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Graduation Year</span>
                        <span class="font-semibold text-slate-800"><?php echo htmlspecialchars($s->year_graduated ?: '--'); ?></span>
                    </div>
                    <div class="md:col-span-2">
                        <span class="text-slate-400 block text-[11px]">Certifications & Accreditations</span>
                        <span class="font-semibold text-slate-800"><?php echo htmlspecialchars($s->certifications ?: '--'); ?></span>
                    </div>
                </div>
            </div>

            <!-- EMPLOYMENT & PAYROLL -->
            <div class="card p-5">
                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-4 m-0 flex items-center gap-2">
                    <i class="fas fa-file-invoice-dollar text-emerald-600"></i> Employment & Payroll Information
                </h4>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                    <div>
                        <span class="text-slate-400 block text-[11px]">Date Employed</span>
                        <span class="font-semibold text-slate-800"><?php echo !empty($s->date_employed) ? date('d M, Y', strtotime($s->date_employed)) : '--'; ?></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Salary Grade / Amount</span>
                        <span class="font-semibold text-slate-800"><?php echo !empty($s->salary) ? '₦' . number_format((float)$s->salary, 2) : '--'; ?></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Bank Name</span>
                        <span class="font-semibold text-slate-800"><?php echo htmlspecialchars($s->bank_name ?: '--'); ?></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Account Number</span>
                        <span class="font-semibold font-mono text-slate-800"><?php echo htmlspecialchars($s->account_number ?: '--'); ?></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Account Name</span>
                        <span class="font-semibold text-slate-800"><?php echo htmlspecialchars($s->account_name ?: '--'); ?></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">NIN / BVN</span>
                        <span class="font-semibold font-mono text-slate-800"><?php echo htmlspecialchars($s->nin ?: $s->bvn ?: '--'); ?></span>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<?php render_footer(); ?>
