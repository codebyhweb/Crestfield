<?php 
require_once '../core/functions.php';
require_once '../core/Database.php';
require_once '../core/Wallet.php';
require_once 'layout.php';

// Auth Guard
if(!isset($_SESSION['student_id'])) { header("Location: auth/login"); exit(); }

$db = new Database();
$sid = $_SESSION['student_id'];
$classId = $_SESSION['class_id'] ?? 1;
$today = date('l');
$term = currentTermName();
$session = currentSessionName();

/*
 * RESULT-CHECK GATE (dashboard mark widget only)
 * The dashboard renders per-subject CA/Exam/total. Without this the paywall on
 * the score sheet is pointless — the same marks are readable here for free.
 * When access is not granted the widget is replaced with a prompt; the rest of
 * the dashboard is unaffected.
 */
$wallet = new WalletService($db);
$dashboardResultsGranted = ResultAccessGuard::isGranted(
    $wallet,
    (int) $sid,
    [(string) $term],
    (string) $session
);

// 1. Fetch Academic & Bio Identity
$db->query("SELECT s.*, sa.arm, c.class_name 
            FROM students s 
            JOIN student_academic sa ON s.id = sa.student_id 
            JOIN classes c ON sa.class_id = c.id 
            WHERE s.id = :sid");
$db->bind(':sid', $sid);
$student = $db->single();

// 2. Academic Summary Widget
$db->query("SELECT r.*, sub.subject_name 
            FROM results r
            JOIN subjects sub ON r.subject_id = sub.id
            WHERE r.student_id = :sid AND r.term = :term AND r.session = :sess");
$db->bind(':sid', $sid);
$db->bind(':term', $term);
$db->bind(':sess', $session);
$results = $db->resultSet();
$results = is_array($results) ? $results : [];

/*
 * NIGERIAN SECONDARY SCHOOL AVERAGE: the mean of the subject totals
 * (Tests + Exam per subject, each out of the class ceiling, normally 100).
 * Do NOT divide the summed totals by (subjects × 100) yet again — that treats
 * the sum as a raw score and halves the average.
 */
require_once __DIR__ . '/../core/Assessment.php';
$scheme = AssessmentScheme::fallback('primary');
try {
    $cs = $db->pdo()->prepare("SELECT c.* FROM student_academic sa
                               JOIN classes c ON c.id = sa.class_id
                               WHERE sa.student_id = ? LIMIT 1");
    $cs->execute([(int) $sid]);
    $crow = $cs->fetch(PDO::FETCH_OBJ);
    if ($crow) { $scheme = AssessmentScheme::forClass($crow, $db); }
} catch (Throwable $e) { /* keep the fallback */ }

$total_score = 0; $count = count($results);
foreach($results as $r) $total_score += (float) $r->total_score;
$avg = AssessmentScheme::average($results, AssessmentScheme::subjectMax($scheme));

$status = 'Average';
if($avg >= 75) $status = 'Excellent';
elseif($avg >= 60) $status = 'Good';
elseif($avg < 40) $status = 'Poor';

// 3. Attendance Intelligence
$db->query("SELECT 
            COUNT(*) as total, 
            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present
            FROM attendance WHERE student_id = :sid");
$db->bind(':sid', $sid);
$attendance = $db->single() ?: null;
$att_pct = ($attendance && (int) ($attendance->total ?? 0) > 0)
    ? round(((int) ($attendance->present ?? 0) / (int) $attendance->total) * 100)
    : 100;

// 4. Financial Panels
$db->query("SELECT * FROM student_fees_ledger WHERE student_id = :sid ORDER BY updated_at DESC LIMIT 1");
$db->bind(':sid', $sid);
$ledger = $db->single();

// 5. Assignments/Tasks
$db->query("SELECT * FROM assignments WHERE class_id = :cid AND due_date >= CURDATE() ORDER BY due_date ASC");
$db->bind(':cid', $classId);
$tasks = $db->resultSet();

// 6. Institutional Feed
require_once __DIR__ . '/../core/Announcements.php';
[$newsWhere, $newsParams] = announcements_student_where($db);
$db->query("SELECT a.* FROM announcements a WHERE $newsWhere ORDER BY " . announcements_order_sql($db) . " LIMIT 2");
foreach ($newsParams as $k => $v) {
    $db->bind($k, $v);
}
$news = $db->resultSet();

// 7. Today's Rota
require_once __DIR__ . '/../core/Students.php';
$today_rota = student_timetable_rows($db, (int) $classId, $session, $term, $today);

render_student_header("Dashboard");
?>
<?php
global $portalTheme;
if (empty($portalTheme) && function_exists('portal_shell_theme')) {
    $portalTheme = portal_shell_theme();
}
$siteName       = $portalTheme['site_name'] ?? getSetting('school_name', defined('SITE_NAME') ? SITE_NAME : 'OGWNPS');
$studentName    = trim((string) ($student->full_name ?? ($_SESSION['student_name'] ?? 'Student')));
$studentCode    = trim((string) ($student->student_id ?? ($student->admission_no ?? 'N/A')));
$studentClass   = trim((string) (($student->class_name ?? 'Class') . ' ' . ($student->arm ?? '')));
$studentInitials = function_exists('portal_name_initials') ? portal_name_initials($studentName, 'ST') : 'ST';
$heroText       = $portalTheme['text_on_primary'] ?? '#ffffff';
$heroMuted      = $portalTheme['muted_on_primary'] ?? 'rgba(255,255,255,0.72)';
$heroBadgeBg    = $portalTheme['hero_badge_bg'] ?? 'rgba(255,255,255,0.10)';
$btnFg          = $portalTheme['btn_fg'] ?? '#0f172a';
$cardAccent     = (!empty($portalTheme['is_light'])) ? '#0f172a' : ($portalTheme['primary'] ?? '#166534');

$totalDue   = (float) ($ledger->total_due ?? 0);
$amountPaid = (float) ($ledger->amount_paid ?? 0);
$balance    = (float) ($ledger->balance ?? max(0, $totalDue - $amountPaid));
$feePct     = $totalDue > 0 ? min(100, round(($amountPaid / $totalDue) * 100)) : ($balance <= 0 ? 100 : 0);
$attPresent = (int) ($attendance->present ?? 0);
$attTotal   = (int) ($attendance->total ?? 0);
$statusCls  = ($status === 'Excellent' || $status === 'Good') ? 'text-green-600' : (($status === 'Poor') ? 'text-rose-600' : 'text-amber-600');
?>

<!-- Canonical page header -->
<?php student_page_header(
    'Student Dashboard',
    'Academic standing, attendance, fees and pending deliverables at a glance.',
    '<a href="/student/academics/results" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline"><i class="fas fa-award text-xs text-amber-500"></i> My Results</a>'
); ?>

<!-- Hero / Student Profile Card -->
<div class="portal-hero bg-brand-blue rounded-2xl px-7 py-7 relative overflow-hidden mb-5">
    <div class="absolute -right-12 -top-12 w-48 h-48 rounded-full border border-brand-gold/15 pointer-events-none"></div>
    <div class="relative flex items-center gap-5 flex-wrap">
        <div class="w-[84px] h-[84px] shrink-0 border-2 border-brand-gold rounded-full overflow-hidden flex items-center justify-center"
             style="background: <?php echo htmlspecialchars($heroBadgeBg, ENT_QUOTES, 'UTF-8'); ?>;">
            <?php if (!empty($student->passport)): ?>
                <img src="<?php echo htmlspecialchars(passport_url($student->passport), ENT_QUOTES, 'UTF-8'); ?>"
                     alt="<?php echo htmlspecialchars($studentName, ENT_QUOTES, 'UTF-8'); ?>"
                     class="w-full h-full object-cover">
            <?php else: ?>
                <span class="font-serif text-3xl text-brand-gold">
                    <?php echo htmlspecialchars($studentInitials, ENT_QUOTES, 'UTF-8'); ?>
                </span>
            <?php endif; ?>
        </div>
        <div class="flex-1 min-w-[220px]">
            <div class="text-xs mb-1" style="color: <?php echo htmlspecialchars($heroMuted, ENT_QUOTES, 'UTF-8'); ?>;">
                <?php echo htmlspecialchars($session . ' · ' . $term, ENT_QUOTES, 'UTF-8'); ?>
            </div>
            <h1 class="font-serif text-[clamp(20px,2.4vw,25px)] m-0 mb-2" style="color: <?php echo htmlspecialchars($heroText, ENT_QUOTES, 'UTF-8'); ?>;">
                <?php echo htmlspecialchars($studentName, ENT_QUOTES, 'UTF-8'); ?>
            </h1>
            <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs" style="color: <?php echo htmlspecialchars($heroText, ENT_QUOTES, 'UTF-8'); ?>;">
                <span><span style="color: <?php echo htmlspecialchars($heroMuted, ENT_QUOTES, 'UTF-8'); ?>;">Student ID</span> <?php echo htmlspecialchars($studentCode, ENT_QUOTES, 'UTF-8'); ?></span>
                <span><span style="color: <?php echo htmlspecialchars($heroMuted, ENT_QUOTES, 'UTF-8'); ?>;">Class</span> <?php echo htmlspecialchars($studentClass, ENT_QUOTES, 'UTF-8'); ?></span>
                <span><span style="color: <?php echo htmlspecialchars($heroMuted, ENT_QUOTES, 'UTF-8'); ?>;">Attendance</span> <?php echo $att_pct; ?>%</span>
                <span><span style="color: <?php echo htmlspecialchars($heroMuted, ENT_QUOTES, 'UTF-8'); ?>;">Standing</span> <?php echo htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        </div>
        <a href="/student/academics/results"
           class="px-5 py-3 rounded-lg bg-brand-gold text-sm font-bold whitespace-nowrap self-center no-underline hover:opacity-90 transition-opacity"
           style="color: <?php echo htmlspecialchars($btnFg, ENT_QUOTES, 'UTF-8'); ?>;">
            View results
        </a>
    </div>
</div>

<!-- Stats Cards -->
<div class="grid grid-cols-2 md:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6">
    <?php echo student_stat_card('fa-chart-line', $dashboardResultsGranted ? $avg . '%' : '—', 'Term Average', '#eef2f7', 'var(--brand-blue)'); ?>
    <?php echo student_stat_card('fa-book', (string) (int) $count, 'Subjects Enrolled', '#e8f0fb', '#2563eb'); ?>
    <?php echo student_stat_card('fa-calendar-check', $att_pct . '%', 'Attendance Rate', '#e7f6ee', '#1F8A5B'); ?>
    <?php echo student_stat_card('fa-award', $dashboardResultsGranted ? htmlspecialchars($status, ENT_QUOTES, 'UTF-8') : '—', 'Standing', '#fdf2e4', '#b45309'); ?>
</div>

<!-- Two-column Dashboard Layout -->
<div class="grid grid-cols-[repeat(auto-fit,minmax(300px,1fr))] gap-4 items-start">
    <!-- Left Column -->
    <div class="flex flex-col gap-4">
        <!-- Academic Performance Card -->
        <div class="bg-white border border-brand-border rounded-2xl overflow-hidden">
            <div class="flex items-center justify-between gap-2.5 px-5 py-4 border-b border-[#eef0f3] flex-wrap">
                <div>
                    <h3 class="font-serif text-lg m-0" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">Academic Performance</h3>
                    <p class="text-xs text-[#9aa3b0] mt-0.5 m-0"><?php echo htmlspecialchars($session . ' · ' . $term, ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
                <a href="/student/academics/results" class="text-xs font-semibold no-underline" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">
                    Manage &rarr;
                </a>
            </div>
            <div>
                <?php if (empty($results)): ?>
                    <div class="px-5 py-10 text-center text-[13px] text-[#9aa3b0]">No academic scores recorded yet for this term.</div>
                <?php elseif (!$dashboardResultsGranted): ?>
                    <div class="px-5 py-10 text-center">
                        <div class="w-12 h-12 rounded-2xl mx-auto mb-3 flex items-center justify-center" style="background:#b4530914; color:#b45309;">
                            <i class="fas fa-lock"></i>
                        </div>
                        <p class="m-0 text-[13px] text-[#5a6678]">Your scores are locked for this term.</p>
                        <a href="/student/academics/results" class="inline-flex items-center justify-center mt-3 px-4 h-[38px] rounded-xl text-white text-[12.5px] font-bold no-underline" style="background:var(--brand-blue);">
                            <i class="fas fa-ticket mr-1.5"></i> Unlock with a result card
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($results as $res): ?>
                        <?php $caSum = (float) (($res->ca1 ?? 0) + ($res->ca2 ?? 0) + ($res->ca3 ?? 0)); ?>
                        <div class="grid grid-cols-[1fr_auto_auto] items-center gap-3.5 px-5 py-3 border-t border-[#f1f3f6]">
                            <div class="min-w-0">
                                <div class="text-sm font-medium text-[#3a4250] truncate"><?php echo htmlspecialchars($res->subject_name, ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="text-xs text-[#9aa3b0]">CA: <?php echo $caSum; ?> · Exam: <?php echo $res->exam; ?></div>
                            </div>
                            <div class="text-xs font-semibold whitespace-nowrap" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">
                                <?php echo $res->total_score; ?>%
                            </div>
                            <div class="text-xs font-semibold px-2 py-0.5 rounded bg-gray-100 text-[#3a4250] whitespace-nowrap">
                                <?php echo htmlspecialchars($res->grade ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <div class="flex items-center justify-between px-5 py-3 border-t border-[#eef0f3] bg-gray-50">
                <span class="text-xs text-[#7a7a7a]">Total recorded subjects</span>
                <span class="font-serif text-lg" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;"><?php echo (int) $count; ?></span>
            </div>
        </div>

        <!-- Pending Deliverables Card -->
        <div class="bg-white border border-brand-border rounded-2xl overflow-hidden">
            <div class="flex items-center justify-between gap-2.5 px-5 py-4 border-b border-[#eef0f3] flex-wrap">
                <div>
                    <h3 class="font-serif text-lg m-0" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">Pending Deliverables</h3>
                    <p class="text-xs text-[#9aa3b0] mt-0.5 m-0">Upcoming class assignments</p>
                </div>
                <a href="/student/academics/assignments" class="text-xs font-semibold no-underline" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">
                    All tasks &rarr;
                </a>
            </div>
            <div>
                <?php if (empty($tasks)): ?>
                    <div class="px-5 py-10 text-center text-[13px] text-[#9aa3b0]">No pending assignments found.</div>
                <?php else: ?>
                    <?php foreach ($tasks as $t): ?>
                        <a href="/student/academics/assignment/<?php echo rawurlencode(rowUuid($db, 'assignments', (int) $t->id)); ?>"
                           class="grid grid-cols-[1fr_auto] items-center gap-3.5 px-5 py-3 border-t border-[#f1f3f6] hover:bg-gray-50 transition-colors no-underline">
                            <div class="min-w-0">
                                <div class="text-sm font-medium text-[#3a4250] truncate"><?php echo htmlspecialchars($t->title, ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="text-xs text-[#9aa3b0] truncate"><?php echo htmlspecialchars(strip_tags($t->description ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                            <span class="text-xs font-semibold text-amber-700 bg-amber-50 px-2.5 py-1 rounded-full whitespace-nowrap">
                                Due <?php echo date('M d', strtotime($t->due_date)); ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right Column -->
    <div class="flex flex-col gap-4">
        <!-- Fees & Payments Card -->
        <div class="bg-white border border-brand-border rounded-2xl px-5 py-4">
            <h3 class="font-serif text-lg m-0 mb-1" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">Fees &amp; Payments</h3>
            <p class="text-xs text-[#9aa3b0] m-0 mb-4"><?php echo htmlspecialchars($session, ENT_QUOTES, 'UTF-8'); ?> School Fees</p>
            <div class="flex justify-between text-sm text-[#5a6678] mb-2">
                <span>Total</span>
                <span class="font-semibold" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">₦<?php echo number_format($totalDue); ?></span>
            </div>
            <div class="flex justify-between text-sm text-[#5a6678] mb-2">
                <span>Paid</span>
                <span class="text-green-600 font-semibold">₦<?php echo number_format($amountPaid); ?></span>
            </div>
            <div class="h-1.5 rounded bg-[#eef0f3] overflow-hidden my-2.5">
                <div class="h-full rounded bg-brand-gold" style="width: <?php echo $feePct; ?>%;"></div>
            </div>
            <div class="flex justify-between text-sm text-[#5a6678] mb-4">
                <span>Outstanding</span>
                <span class="<?php echo $balance <= 0 ? 'text-green-600' : 'text-rose-600'; ?> font-semibold">₦<?php echo number_format($balance); ?></span>
            </div>
            <?php if ($balance <= 0): ?>
                <div class="flex items-center justify-center gap-2 py-3 rounded-lg bg-green-50 text-green-700 text-sm font-semibold">
                    <i class="fas fa-check-circle"></i> All fees paid
                </div>
            <?php else: ?>
                <a href="/student/finance/fees" class="flex items-center justify-center gap-2 py-3 rounded-lg bg-amber-50 text-amber-800 text-sm font-semibold no-underline hover:bg-amber-100">
                    <i class="fas fa-wallet"></i> View Fee Ledger
                </a>
            <?php endif; ?>
        </div>

        <!-- Today's Timetable -->
        <div class="bg-white border border-brand-border rounded-2xl overflow-hidden">
            <div class="flex items-center justify-between gap-2.5 px-5 py-4 border-b border-[#eef0f3]">
                <div>
                    <h3 class="font-serif text-lg m-0" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">Today's Timetable</h3>
                    <p class="text-xs text-[#9aa3b0] mt-0.5 m-0"><?php echo htmlspecialchars($today, ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
                <a href="/student/academics/timetable" class="text-xs font-semibold no-underline" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">
                    Full rota &rarr;
                </a>
            </div>
            <div>
                <?php if (empty($today_rota)): ?>
                    <div class="px-5 py-8 text-center text-[13px] text-[#9aa3b0]">No classes scheduled for today.</div>
                <?php else: ?>
                    <?php foreach ($today_rota as $rt): ?>
                        <div class="grid grid-cols-[auto_1fr] items-center gap-3.5 px-5 py-3 border-t border-[#f1f3f6]">
                            <div class="text-xs font-semibold whitespace-nowrap min-w-[54px]" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">
                                <?php echo date('H:i', strtotime($rt->start_time)); ?>
                            </div>
                            <div class="text-sm text-[#3a4250] truncate"><?php echo htmlspecialchars($rt->subject_name, ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php render_student_footer(); ?>
