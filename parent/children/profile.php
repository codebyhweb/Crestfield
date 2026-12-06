<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../layout.php';

// Auth Guard
if (!isset($_SESSION['parent_id'])) { redirect('/parent/auth/login'); }

$db = new Database();
// Accept both spellings: every other parent page (and the nav/child switcher)
// passes ?sid=; in-page links within this file use ?id=. Reading only `id`
// silently bounced parents back to the dashboard.
$sid = parentChildId($db ?? new Database());
$pid = $_SESSION['parent_id'];

if (!$sid) { redirect('/parent/dashboard'); }

// 1. Verify Parentship & Fetch Full Identity
// NB: student_contact exposes residential_address / state_of_origin / lga /
// nationality — NOT address / city / state / phone / email. Referencing the
// wrong names threw "Unknown column 'sc.address'" and blanked the page.
$db->query("SELECT s.*, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS full_name, sa.current_class, sa.arm, sa.admission_date, sa.boarding_type, 
                   sc.residential_address AS address, sc.state_of_origin AS state, sc.lga AS city, sc.nationality,
                   sm.blood_group, sm.genotype, sm.allergies,
                   c.class_name 
            FROM parent_student ps
            JOIN students s ON ps.student_id = s.id
            LEFT JOIN student_academic sa ON s.id = sa.student_id
            LEFT JOIN student_contact sc ON s.id = sc.student_id
            LEFT JOIN student_medical sm ON s.id = sm.student_id
            LEFT JOIN classes c ON (sa.class_id = c.id OR sa.current_class = c.class_name)
            WHERE ps.parent_id = :pid AND s.id = :sid");
$db->bind(':pid', $pid);
$db->bind(':sid', $sid);
$student = $db->single();

if (!$student) { redirect('/parent/dashboard', 'Student profile not linked to your account.', 'error'); }

$studentName = trim(($student->first_name ?? '') . ' ' . ($student->last_name ?? ''));
$studentInitials = function_exists('portal_name_initials') ? portal_name_initials($studentName, 'ST') : 'ST';
$displayClass = $student->class_name ?: ($student->current_class ?: 'Unassigned');

render_parent_header("Student Identity: " . $studentName);
?>

<div class="space-y-6 pb-20">

    <!-- BREADCRUMB & HEADER -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <a href="<?php echo parentChildUrl($db, $sid); ?>" class="inline-flex items-center gap-1.5 text-xs text-[#5a6678] hover:text-brand-blue font-semibold mb-2 no-underline transition-colors">
                <i class="fas fa-arrow-left text-[11px]"></i> Back to Child Overview
            </a>
            <div class="flex items-center gap-3">
                <span class="block w-1.5 h-7 rounded-full shrink-0" style="background:#FDC801;"></span>
                <h2 class="text-2xl font-bold text-brand-blue m-0" style="font-family:'Marcellus',serif;">
                    Student Identity &amp; Record
                </h2>
            </div>
            <p class="text-xs text-[#5a6678] mt-1 mb-0">
                Profile for <strong class="text-brand-blue"><?php echo htmlspecialchars($studentName); ?></strong>
            </p>
        </div>

        <div class="flex items-center gap-2">
            <span class="inline-flex items-center px-3 py-1 rounded-xl text-xs font-semibold bg-white border border-slate-200 text-[#9aa3b0] shadow-sm font-mono">
                <?php echo htmlspecialchars($student->admission_no ?: ($student->student_id ?: 'N/A')); ?>
            </span>
        </div>
    </div>

    <!-- MAIN GRID -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

        <!-- LEFT CARD: PHOTO & ENROLMENT SUMMARY -->
        <div class="card p-6 border border-slate-200 bg-white space-y-6">
            <div class="text-center">
                <div class="w-28 h-28 rounded-xl bg-blue-50 border-2 border-brand-blue/10 flex items-center justify-center overflow-hidden mx-auto mb-4 shadow-sm">
                    <?php if (passport_url((string) ($student->passport ?? '')) !== ''): ?>
                        <img src="<?php echo htmlspecialchars(passport_url((string) $student->passport), ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
                    <?php else: ?>
                        <span class="font-serif text-3xl font-bold text-brand-blue"><?php echo htmlspecialchars($studentInitials); ?></span>
                    <?php endif; ?>
                </div>
                <h3 class="text-lg font-bold text-slate-800 m-0"><?php echo htmlspecialchars($studentName); ?></h3>
                <span class="inline-block mt-2 px-3 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <?php echo htmlspecialchars($student->status ?? 'Active'); ?>
                </span>
            </div>

            <div class="pt-4 border-t border-slate-100 space-y-3 text-xs">
                <div class="flex justify-between items-center py-1 border-b border-slate-50">
                    <span class="text-[#5a6678] font-medium">Admission No</span>
                    <strong class="text-slate-800 font-mono"><?php echo htmlspecialchars($student->admission_no ?: 'N/A'); ?></strong>
                </div>
                <div class="flex justify-between items-center py-1 border-b border-slate-50">
                    <span class="text-[#5a6678] font-medium">Class &amp; Arm</span>
                    <strong class="text-slate-800"><?php echo htmlspecialchars($displayClass . ($student->arm ? ' ' . $student->arm : '')); ?></strong>
                </div>
                <div class="flex justify-between items-center py-1 border-b border-slate-50">
                    <span class="text-[#5a6678] font-medium">Boarding Type</span>
                    <strong class="text-slate-800"><?php echo htmlspecialchars($student->boarding_type ?: 'Day'); ?></strong>
                </div>
                <div class="flex justify-between items-center py-1">
                    <span class="text-[#5a6678] font-medium">Admission Date</span>
                    <strong class="text-slate-800"><?php echo !empty($student->admission_date) ? date('d M, Y', strtotime($student->admission_date)) : 'N/A'; ?></strong>
                </div>
            </div>
        </div>

        <!-- RIGHT: PERSONAL, CONTACT & MEDICAL DETAILS -->
        <div class="lg:col-span-2 space-y-6">

            <!-- Personal Data -->
            <div class="card p-6 border border-slate-200 bg-white">
                <h3 class="text-base font-bold text-slate-800 mb-4 pb-2 border-b border-slate-100" style="font-family:'Marcellus',serif;">
                    Personal Information
                </h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-5 text-xs">
                    <div>
                        <span class="text-[#5a6678] block font-medium mb-1">First Name</span>
                        <strong class="text-slate-800 text-sm"><?php echo htmlspecialchars($student->first_name ?? '--'); ?></strong>
                    </div>
                    <div>
                        <span class="text-[#5a6678] block font-medium mb-1">Middle Name</span>
                        <strong class="text-slate-800 text-sm"><?php echo htmlspecialchars($student->middle_name ?? '--'); ?></strong>
                    </div>
                    <div>
                        <span class="text-[#5a6678] block font-medium mb-1">Last Name</span>
                        <strong class="text-slate-800 text-sm"><?php echo htmlspecialchars($student->last_name ?? '--'); ?></strong>
                    </div>
                    <div>
                        <span class="text-[#5a6678] block font-medium mb-1">Gender</span>
                        <strong class="text-slate-800"><?php echo htmlspecialchars($student->gender ?? 'Not Specified'); ?></strong>
                    </div>
                    <div>
                        <span class="text-[#5a6678] block font-medium mb-1">Date of Birth</span>
                        <strong class="text-slate-800"><?php echo !empty($student->date_of_birth) ? date('d M, Y', strtotime($student->date_of_birth)) : 'Not Recorded'; ?></strong>
                    </div>
                    <div>
                        <span class="text-[#5a6678] block font-medium mb-1">Status</span>
                        <strong class="text-emerald-600 font-semibold"><?php echo htmlspecialchars($student->status ?? 'Active'); ?></strong>
                    </div>
                </div>
            </div>

            <!-- Contact & Address -->
            <div class="card p-6 border border-slate-200 bg-white">
                <h3 class="text-base font-bold text-slate-800 mb-4 pb-2 border-b border-slate-100" style="font-family:'Marcellus',serif;">
                    Residential &amp; Contact Details
                </h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 text-xs">
                    <div class="sm:col-span-2">
                        <span class="text-[#5a6678] block font-medium mb-1">Residential Address</span>
                        <strong class="text-slate-800 text-sm"><?php echo htmlspecialchars($student->address ?? 'On file with administration'); ?></strong>
                    </div>
                    <div>
                        <span class="text-[#5a6678] block font-medium mb-1">City / Town</span>
                        <strong class="text-slate-800"><?php echo htmlspecialchars($student->city ?? 'Abuja'); ?></strong>
                    </div>
                    <div>
                        <span class="text-[#5a6678] block font-medium mb-1">State</span>
                        <strong class="text-slate-800"><?php echo htmlspecialchars($student->state ?? 'FCT'); ?></strong>
                    </div>
                </div>
            </div>

            <!-- Medical Data -->
            <div class="card p-6 border border-slate-200 bg-white">
                <h3 class="text-base font-bold text-slate-800 mb-4 pb-2 border-b border-slate-100" style="font-family:'Marcellus',serif;">
                    Health &amp; Medical Metrics
                </h3>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-5 text-xs">
                    <div>
                        <span class="text-[#5a6678] block font-medium mb-1">Blood Group</span>
                        <span class="inline-flex px-2.5 py-0.5 rounded-lg font-bold bg-slate-100 text-slate-800">
                            <?php echo htmlspecialchars($student->blood_group ?: 'N/A'); ?>
                        </span>
                    </div>
                    <div>
                        <span class="text-[#5a6678] block font-medium mb-1">Genotype</span>
                        <span class="inline-flex px-2.5 py-0.5 rounded-lg font-bold bg-slate-100 text-slate-800">
                            <?php echo htmlspecialchars($student->genotype ?: 'N/A'); ?>
                        </span>
                    </div>
                    <div>
                        <span class="text-[#5a6678] block font-medium mb-1">Known Allergies</span>
                        <strong class="text-slate-800"><?php echo htmlspecialchars($student->allergies ?: 'None Recorded'); ?></strong>
                    </div>
                </div>
            </div>

        </div>

    </div>

</div>

<?php render_parent_footer(); ?>