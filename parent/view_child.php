<?php 
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/Students.php';
require_once __DIR__ . '/layout.php';

// Auth Guard
if (!isset($_SESSION['parent_id'])) { redirect('/parent/auth/login'); }

$db = new Database();
// Accepts /parent/child/<student uuid> (canonical), plus legacy ?sid= / ?id=.
$sid = parentChildId($db);
$pid = $_SESSION['parent_id'];

if (!$sid) { redirect('/parent/dashboard'); }

// 1. Verify Parentship & Fetch Bio
$db->query("SELECT s.*, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS full_name, sa.class_id, sa.current_class, sa.arm, c.class_name 
            FROM parent_student ps
            JOIN students s ON ps.student_id = s.id
            LEFT JOIN student_academic sa ON s.id = sa.student_id
            LEFT JOIN classes c ON (sa.class_id = c.id OR sa.current_class = c.class_name)
            WHERE ps.parent_id = :pid AND s.id = :sid");
$db->bind(':pid', $pid);
$db->bind(':sid', $sid);
$student = $db->single();

if (!$student) { redirect('/parent/dashboard', 'Student profile not linked to your account.', 'error'); }

$studentName = trim(($student->first_name ?? '') . ' ' . ($student->last_name ?? ''));
$studentInitials = function_exists('portal_name_initials') ? portal_name_initials($studentName, 'ST') : 'ST';
$displayClass = $student->class_name ?: ($student->current_class ?: 'Unassigned');

// 2. Fetch Siblings for Switcher
$db->query("SELECT s.id, CONCAT(s.first_name, ' ', s.last_name) as full_name, s.admission_no 
            FROM parent_student ps 
            JOIN students s ON ps.student_id = s.id 
            WHERE ps.parent_id = :pid ORDER BY s.first_name ASC");
$db->bind(':pid', $pid);
$children = $db->resultSet();

// 3. Performance Summary
$db->query("SELECT AVG(total_score) as avg FROM results WHERE student_id = :sid AND status = 'Approved'");
$db->bind(':sid', $sid);
$perf = $db->single();

/*
 * RESULT-CHECK GATE
 * This is a cross-term average of approved marks, so it is hidden unless the
 * family has unlocked at least one term (free mode => always visible).
 */
require_once __DIR__ . '/../core/Wallet.php';
$wallet        = new WalletService($db);
$termsWithMarks = [];
try {
    $tw = $db->pdo()->prepare("SELECT DISTINCT term FROM results WHERE student_id = ? AND status = 'Approved'");
    $tw->execute([(int) $sid]);
    $termsWithMarks = $tw->fetchAll(PDO::FETCH_COLUMN) ?: [];
} catch (Throwable $e) { /* treat as no access */ }

$perfVisible = false;
if (ResultAccessGuard::isGranted($wallet, (int) $sid, array_map('strval', $termsWithMarks), (string) currentSessionName())
    || !$wallet->resultCheckEnabled()) {
    $perfVisible = true;
}

$avgScore = ($perfVisible && $perf && $perf->avg !== null) ? round((float)$perf->avg, 1) : null;

// 4. Financial Summary
$db->query("SELECT SUM(total_due) as due, SUM(amount_paid) as paid, SUM(balance) as bal FROM student_fees_ledger WHERE student_id = :sid");
$db->bind(':sid', $sid);
$fin = $db->single();
$feeBalance = (float)($fin->bal ?? 0);

// 5. Attendance Summary
$db->query("SELECT COUNT(*) as total_days, SUM(CASE WHEN status='Present' THEN 1 ELSE 0 END) as present_days FROM attendance WHERE student_id = :sid");
$db->bind(':sid', $sid);
$attRow = $db->single();
$attPct = ($attRow && (int)$attRow->total_days > 0) ? round(((int)$attRow->present_days / (int)$attRow->total_days) * 100) : null;

render_parent_header("Child Overview");
?>

<div class="space-y-6 pb-20">

    <!-- BREADCRUMB & HEADER -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <a href="/parent/dashboard" class="inline-flex items-center gap-1.5 text-xs text-[#5a6678] hover:text-brand-blue font-semibold mb-2 no-underline transition-colors">
                <i class="fas fa-arrow-left text-[11px]"></i> Back to Dashboard
            </a>
            <div class="flex items-center gap-3">
                <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
                <h2 class="text-2xl font-bold text-brand-blue m-0" style="font-family:'Marcellus',serif;">
                    <?php echo htmlspecialchars($studentName); ?>
                </h2>
            </div>
            <p class="text-xs text-[#5a6678] mt-1 mb-0">
                Admission No: <strong class="text-brand-blue font-mono"><?php echo htmlspecialchars($student->admission_no ?: ($student->student_id ?: 'N/A')); ?></strong> &bull; Class: <strong class="text-brand-blue"><?php echo htmlspecialchars($displayClass . ($student->arm ? ' ' . $student->arm : '')); ?></strong>
            </p>
        </div>

        <!-- SIBLING SWITCHER -->
        <?php if (count($children) > 1): ?>
        <div class="flex items-center gap-2">
            <span class="text-xs font-semibold text-[#5a6678]">Switch Ward:</span>
            <select onchange="if(this.value) window.location.href='/parent/view_child?id=' + this.value;" class="bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-brand-blue outline-none shadow-sm cursor-pointer h-[40px]">
                <?php foreach ($children as $c): ?>
                    <option value="<?php echo $c->id; ?>" <?php echo ((string)$c->id === (string)$sid) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($c->full_name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
    </div>

    <!-- STUDENT IDENTITY HERO CARD -->
    <div class="card p-6 border border-slate-200 bg-white">
        <div class="flex flex-col md:flex-row items-center md:items-start gap-5">
            <div class="w-24 h-24 rounded-xl bg-blue-50 border-2 border-brand-blue/10 flex items-center justify-center overflow-hidden shrink-0 shadow-sm">
                <?php if (passport_url((string) ($student->passport ?? '')) !== ''): ?>
                    <img src="<?php echo htmlspecialchars(passport_url((string) $student->passport), ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
                <?php else: ?>
                    <span class="font-serif text-2xl font-bold text-brand-blue"><?php echo htmlspecialchars($studentInitials); ?></span>
                <?php endif; ?>
            </div>
            <div class="flex-1 text-center md:text-left space-y-2">
                <div class="flex flex-wrap items-center justify-center md:justify-start gap-2">
                    <h3 class="text-xl font-bold text-slate-800 m-0"><?php echo htmlspecialchars($studentName); ?></h3>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <?php echo htmlspecialchars($student->status ?? 'Active'); ?>
                    </span>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 pt-2 text-xs">
                    <div>
                        <span class="text-[#5a6678] block font-medium">Gender</span>
                        <strong class="text-[#9aa3b0]"><?php echo htmlspecialchars($student->gender ?: 'N/A'); ?></strong>
                    </div>
                    <div>
                        <span class="text-[#5a6678] block font-medium">Date of Birth</span>
                        <strong class="text-[#9aa3b0]"><?php echo !empty($student->date_of_birth) ? date('d M, Y', strtotime($student->date_of_birth)) : 'Not Recorded'; ?></strong>
                    </div>
                    <div>
                        <span class="text-[#5a6678] block font-medium">Class &amp; Arm</span>
                        <strong class="text-[#9aa3b0]"><?php echo htmlspecialchars($displayClass . ($student->arm ? ' ' . $student->arm : '')); ?></strong>
                    </div>
                    <div>
                        <span class="text-[#5a6678] block font-medium">Portal Access</span>
                        <strong class="text-emerald-600 font-semibold">Active</strong>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- KPI modules -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        
        <!-- ACADEMIC PERFORMANCE -->
        <div class="card p-5 border border-slate-200 bg-white hover:border-brand-blue/30 transition-all flex flex-col justify-between">
            <div class="flex items-center justify-between mb-4">
                <div class="w-11 h-11 bg-blue-50 text-blue-700 rounded-xl flex items-center justify-center text-lg">
                    <i class="fas fa-graduation-cap"></i>
                </div>
                <span class="text-xs font-semibold text-[#5a6678] uppercase tracking-wider">Academics</span>
            </div>
            <div>
                <h4 class="text-2xl font-bold text-brand-blue m-0">
                    <?php echo $avgScore !== null ? $avgScore . '%' : '--'; ?>
                </h4>
                <p class="text-xs text-[#5a6678] mt-1 mb-4">
                    <?php echo $perfVisible ? 'Cumulative assessment average' : 'Locked — a result card is required'; ?>
                </p>
            </div>
            <a href="<?php echo parentChildUrl($db, $sid, 'results'); ?>" class="inline-flex items-center justify-between text-xs font-semibold text-brand-blue hover:underline pt-3 border-t border-slate-100 no-underline">
                <span>View Full Results</span>
                <i class="fas fa-arrow-right text-[11.5px]"></i>
            </a>
        </div>

        <!-- Fees -->
        <div class="card p-5 border border-slate-200 bg-white hover:border-brand-blue/30 transition-all flex flex-col justify-between">
            <div class="flex items-center justify-between mb-4">
                <div class="w-11 h-11 bg-emerald-50 text-emerald-700 rounded-xl flex items-center justify-center text-lg">
                    <i class="fas fa-wallet"></i>
                </div>
                <span class="text-xs font-semibold text-[#5a6678] uppercase tracking-wider">Fees Status</span>
            </div>
            <div>
                <h4 class="text-2xl font-bold <?php echo $feeBalance > 0 ? 'text-amber-600' : 'text-[#006808]'; ?> m-0">
                    ₦<?php echo number_format($feeBalance, 2); ?>
                </h4>
                <p class="text-xs text-[#5a6678] mt-1 mb-4">
                    <?php echo $feeBalance > 0 ? 'Outstanding balance pending' : 'All accounts settled'; ?>
                </p>
            </div>
            <a href="<?php echo parentChildUrl($db, $sid, 'fees'); ?>" class="inline-flex items-center justify-between text-xs font-semibold text-brand-blue hover:underline pt-3 border-t border-slate-100 no-underline">
                <span>Fee Ledger &amp; Receipts</span>
                <i class="fas fa-arrow-right text-[11.5px]"></i>
            </a>
        </div>

        <!-- ATTENDANCE COMPLIANCE -->
        <div class="card p-5 border border-slate-200 bg-white hover:border-brand-blue/30 transition-all flex flex-col justify-between">
            <div class="flex items-center justify-between mb-4">
                <div class="w-11 h-11 bg-blue-50 text-blue-700 rounded-xl flex items-center justify-center text-lg">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <span class="text-xs font-semibold text-[#5a6678] uppercase tracking-wider">Attendance</span>
            </div>
            <div>
                <h4 class="text-2xl font-bold text-brand-blue m-0">
                    <?php echo $attPct !== null ? $attPct . '%' : '100%'; ?>
                </h4>
                <p class="text-xs text-[#5a6678] mt-1 mb-4">Term presence rate</p>
            </div>
            <a href="<?php echo parentChildUrl($db, $sid, 'attendance'); ?>" class="inline-flex items-center justify-between text-xs font-semibold text-brand-blue hover:underline pt-3 border-t border-slate-100 no-underline">
                <span>View Attendance Log</span>
                <i class="fas fa-arrow-right text-[11.5px]"></i>
            </a>
        </div>

        <!-- TIMETABLE & SCHEDULE -->
        <div class="card p-5 border border-slate-200 bg-white hover:border-brand-blue/30 transition-all flex flex-col justify-between">
            <div class="flex items-center justify-between mb-4">
                <div class="w-11 h-11 bg-amber-50 text-amber-700 rounded-xl flex items-center justify-center text-lg">
                    <i class="fas fa-clock"></i>
                </div>
                <span class="text-xs font-semibold text-[#5a6678] uppercase tracking-wider">Timetable</span>
            </div>
            <div>
                <h4 class="text-xl font-bold text-brand-blue m-0">Active</h4>
                <p class="text-xs text-[#5a6678] mt-1 mb-4">Weekly class roster &amp; lessons</p>
            </div>
            <a href="<?php echo parentChildUrl($db, $sid, 'timetable'); ?>" class="inline-flex items-center justify-between text-xs font-semibold text-brand-blue hover:underline pt-3 border-t border-slate-100 no-underline">
                <span>View Schedule</span>
                <i class="fas fa-arrow-right text-[11.5px]"></i>
            </a>
        </div>

    </div>

</div>

<?php render_parent_footer(); ?>