<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$db = new Database();
$staff_id = $_SESSION['staff_id'];

// Fetch comprehensive staff data
$db->query("SELECT s.*, sc.phone, sc.email as contact_email, sc.residential_address, sc.state_of_origin, sc.lga,
                   se.role as employment_role, se.employment_type, se.date_employed, se.salary,
                   sa.classes_assigned, sa.subjects_assigned, sa.is_class_teacher,
                   sb.bank_name, sb.account_number, sb.account_name, sb.bvn, sb.nin,
                   sed.highest_qualification, sed.course_of_study, sed.institution_attended, sed.year_graduated, sed.certifications
            FROM staff s
            LEFT JOIN staff_contact sc ON s.id = sc.staff_id
            LEFT JOIN staff_employment se ON s.id = se.staff_id
            LEFT JOIN staff_academic sa ON s.id = sa.staff_id
            LEFT JOIN staff_bank sb ON s.id = sb.staff_id
            LEFT JOIN staff_education sed ON s.id = sed.staff_id
            WHERE s.id = :id LIMIT 1");
$db->bind(':id', $staff_id);
$staff = $db->single();

if (!$staff) {
    redirect('/staff/dashboard', 'Staff profile record not localized.', 'error');
}

$classesAssigned = array_filter(array_map('trim', explode(',', $staff->classes_assigned ?? '')));
$subjectsAssigned = array_filter(array_map('trim', explode(',', $staff->subjects_assigned ?? '')));

$fullName = trim(($staff->first_name ?? '') . ' ' . ($staff->last_name ?? ''));
$initials = portal_name_initials($fullName, 'ED');
$status = $staff->status ?? 'Active';
$roleName = $staff->employment_role ?: ($staff->role ?: 'Academic Educator');

render_header("My Profile");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Educator Portfolio</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Official identity, pedagogical assignments, and credentials.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/staff/profile/settings" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-key text-xs text-amber-500"></i> Password & Security
            </a>
            <a href="/staff/dashboard" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-4 py-2 rounded-xl shadow transition-all">
                <i class="fas fa-th-large text-xs"></i> Dashboard
            </a>
        </div>
    </div>

    <!-- PROFILE HERO CARD -->
    <div class="card p-6">
        <div class="flex flex-col sm:flex-row items-center sm:items-start gap-6">
            <div class="w-24 h-24 rounded-2xl bg-slate-100 border-2 border-slate-200 text-brand-blue flex items-center justify-center font-bold text-3xl shadow-sm overflow-hidden shrink-0">
                <?php if (passport_url((string) ($staff->passport ?? '')) !== ''): ?>
                    <img src="<?php echo htmlspecialchars(passport_url((string) $staff->passport), ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
                <?php else: ?>
                    <span><?php echo htmlspecialchars($initials); ?></span>
                <?php endif; ?>
            </div>

            <div class="flex-grow text-center sm:text-left">
                <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2 mb-2">
                    <span class="pill pill-success"><?php echo htmlspecialchars($status); ?></span>
                    <span class="pill pill-info"><?php echo htmlspecialchars($roleName); ?></span>
                </div>
                <h1 class="text-2xl font-bold text-slate-900 m-0 leading-tight" style="font-family:'Marcellus',serif;">
                    <?php echo htmlspecialchars($fullName); ?>
                </h1>
                <p class="text-xs text-slate-500 font-medium mt-1 mb-4">
                    Staff ID: <span class="font-mono text-slate-800 font-bold"><?php echo htmlspecialchars($staff->staff_id); ?></span> &middot; 
                    Username: <span class="text-brand-blue font-semibold">@<?php echo htmlspecialchars($staff->username ?? 'educator'); ?></span>
                </p>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-4 border-t border-slate-100 text-xs">
                    <div>
                        <span class="text-slate-400 block text-[11px]">Primary Phone</span>
                        <strong class="text-slate-800"><?php echo htmlspecialchars($staff->phone ?: '--'); ?></strong>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Official Email</span>
                        <strong class="text-slate-800 truncate block"><?php echo htmlspecialchars((string) (($staff->contact_email ?? '') ?: ($staff->email ?? '') ?: '--')); ?></strong>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Employment Type</span>
                        <strong class="text-slate-800"><?php echo htmlspecialchars($staff->employment_type ?: 'Permanent'); ?></strong>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Date Joined</span>
                        <strong class="text-slate-800"><?php echo !empty($staff->date_employed) ? date('M d, Y', strtotime($staff->date_employed)) : '--'; ?></strong>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MAIN TWO-COLUMN SECTION -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- LEFT COLUMN: CONTACT & PERSONAL -->
        <div class="space-y-6">
            <div class="card p-5">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-4 m-0 flex items-center gap-2">
                    <i class="fas fa-address-card text-amber-500"></i> Personal & Contact Info
                </h3>
                <div class="space-y-3 text-xs">
                    <div>
                        <span class="text-slate-400 block text-[11px]">Gender</span>
                        <strong class="text-slate-800"><?php echo htmlspecialchars($staff->gender ?: '--'); ?></strong>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Date of Birth</span>
                        <strong class="text-slate-800"><?php echo !empty($staff->date_of_birth) ? date('M d, Y', strtotime($staff->date_of_birth)) : '--'; ?></strong>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Residential Address</span>
                        <strong class="text-slate-800"><?php echo htmlspecialchars($staff->residential_address ?: '--'); ?></strong>
                    </div>
                    <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-100">
                        <div>
                            <span class="text-slate-400 block text-[11px]">State of Origin</span>
                            <strong class="text-slate-800"><?php echo htmlspecialchars($staff->state_of_origin ?: '--'); ?></strong>
                        </div>
                        <div>
                            <span class="text-slate-400 block text-[11px]">L.G.A</span>
                            <strong class="text-slate-800"><?php echo htmlspecialchars($staff->lga ?: '--'); ?></strong>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card p-5">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-4 m-0 flex items-center gap-2">
                    <i class="fas fa-graduation-cap text-brand-blue"></i> Academic Credentials
                </h3>
                <div class="space-y-3 text-xs">
                    <div>
                        <span class="text-slate-400 block text-[11px]">Highest Qualification</span>
                        <strong class="text-slate-800"><?php echo htmlspecialchars($staff->highest_qualification ?: '--'); ?></strong>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Course of Study</span>
                        <strong class="text-slate-800"><?php echo htmlspecialchars($staff->course_of_study ?: '--'); ?></strong>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Institution Attended</span>
                        <strong class="text-slate-800"><?php echo htmlspecialchars($staff->institution_attended ?: '--'); ?></strong>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT TWO COLUMNS: ACADEMIC ASSIGNMENTS -->
        <div class="lg:col-span-2 space-y-6">
            <div class="card p-6">
                <h3 class="text-base font-bold text-slate-800 mb-2 m-0" style="font-family:'Marcellus',serif;">
                    Instructional Allocations
                </h3>
                <p class="text-xs text-slate-400 mb-6">Curriculum classes and subject disciplines officially allocated to your profile.</p>

                <div class="space-y-6">
                    <div>
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500 block mb-3">Assigned Classes</span>
                        <?php if (empty($classesAssigned)): ?>
                            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-400">
                                No classes currently assigned.
                            </div>
                        <?php else: ?>
                            <div class="flex flex-wrap gap-2">
                                <?php foreach($classesAssigned as $c): ?>
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-blue-50 border border-blue-200 text-xs font-bold text-blue-800">
                                        <i class="fas fa-chalkboard text-[11.5px]"></i>
                                        <?php echo htmlspecialchars($c); ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div>
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500 block mb-3">Assigned Subjects</span>
                        <?php if (empty($subjectsAssigned)): ?>
                            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-400">
                                No subjects currently assigned.
                            </div>
                        <?php else: ?>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <?php foreach($subjectsAssigned as $s): ?>
                                    <div class="flex items-center gap-3 p-3 rounded-xl border border-slate-200 bg-white hover:border-brand-blue/30 transition-all">
                                        <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center font-bold text-xs shrink-0">
                                            <i class="fas fa-book-open"></i>
                                        </div>
                                        <span class="text-xs font-bold text-slate-800 truncate"><?php echo htmlspecialchars($s); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between text-xs">
                        <div>
                            <strong class="text-slate-800 block">Form Teacher / Class Advisor</strong>
                            <span class="text-slate-500 text-[11px]">Primary pastoral care responsibility</span>
                        </div>
                        <div>
                            <?php if (($staff->is_class_teacher ?? 'No') === 'Yes'): ?>
                                <span class="pill pill-success font-bold">YES</span>
                            <?php else: ?>
                                <span class="pill bg-slate-200 text-slate-600 font-bold">NO</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

</div>

<?php render_footer(); ?>
