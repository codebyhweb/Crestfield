<?php
require_once '../core/functions.php';
require_once '../core/Database.php';
require_once 'layout.php';

confirmStaffLogin();

$db = new Database();
$staff_id = $_SESSION['staff_id'];
$today = date('l'); // Monday, Tuesday, etc.
$date_today = date('Y-m-d');

// 1. Fetch Today's Timetable Rota
$db->query("SELECT e.*, c.class_name, c.arm, s.subject_name, sl.start_time, sl.end_time, tc.class_id 
            FROM timetable_entries e
            JOIN timetable_slots sl ON e.slot_id = sl.id
            JOIN timetable_configs tc ON sl.config_id = tc.id
            JOIN classes c ON tc.class_id = c.id
            JOIN subjects s ON e.subject_id = s.id
            WHERE e.teacher_id = :sid AND e.day_of_week = :day
            ORDER BY sl.start_time ASC");
$db->bind(':sid', $staff_id);
$db->bind(':day', $today);
$today_classes = $db->resultSet();

// 2. Attendance Status Check (Pending for today's classes)
$pending_attendance = [];
foreach ($today_classes as $tc) {
    $db->query("SELECT id FROM attendance WHERE class_id = :cid AND date = :d LIMIT 1");
    $db->bind(':cid', $tc->class_id);
    $db->bind(':d', $date_today);
    if (!$db->single()) {
        $pending_attendance[] = $tc;
    }
}

// 3. Announcements Hub
$db->query("SELECT * FROM announcements 
            WHERE (category = 'General' OR category = 'Staff') 
            AND (is_pinned = 1 OR publish_at > DATE_SUB(NOW(), INTERVAL 7 DAY))
            ORDER BY is_pinned DESC, publish_at DESC LIMIT 3");
$announcements = $db->resultSet();

// 4. Academic Progress (Submission status)
$db->query("SELECT COUNT(*) as total, 
            SUM(CASE WHEN status = 'Draft' THEN 1 ELSE 0 END) as drafts,
            SUM(CASE WHEN status = 'Submitted' THEN 1 ELSE 0 END) as submitted
            FROM results WHERE added_by = :sid");
$db->bind(':sid', $staff_id);
$stats = $db->single();

// 5. At-Risk Students (Average < 40%)
$db->query("SELECT CONCAT(s.first_name, ' ', s.last_name) as full_name, r.total_score, sub.subject_name 
            FROM results r
            JOIN students s ON r.student_id = s.id
            JOIN subjects sub ON r.subject_id = sub.id
            WHERE r.added_by = :sid AND r.total_score < 40
            ORDER BY r.total_score ASC LIMIT 5");
$db->bind(':sid', $staff_id);
$at_risk = $db->resultSet();

// 6. Syllabus Progress Analysis
$db->query("SELECT (SELECT COUNT(*) FROM lesson_logs WHERE staff_id = :sid) as taught,
                   (SELECT COUNT(*) FROM syllabus WHERE subject_id IN (SELECT DISTINCT subject_id FROM staff_academic WHERE staff_id = :sid1)) as total_topics");
$db->bind(':sid', $staff_id);
$db->bind(':sid1', $staff_id);
$syllabus_stats = $db->single() ?: null;
$syllabus_pct = ($syllabus_stats && (int) ($syllabus_stats->total_topics ?? 0) > 0)
    ? round(((int) ($syllabus_stats->taught ?? 0) / (int) $syllabus_stats->total_topics) * 100)
    : 0;

render_header("Educator Dashboard");
?>
<?php
global $portalTheme;
if (empty($portalTheme) && function_exists('portal_shell_theme')) {
    $portalTheme = portal_shell_theme();
}
$siteName       = $portalTheme['site_name'] ?? getSetting('school_name', defined('SITE_NAME') ? SITE_NAME : 'OGWNPS');
$currentSession = $portalTheme['current_session'] ?? (date('Y') . '/' . (date('Y') + 1));
$currentTerm    = $portalTheme['current_term'] ?? 'First Term';
$staffName      = trim((string) ($_SESSION['staff_name'] ?? 'Educator'));
$staffInitials  = function_exists('portal_name_initials') ? portal_name_initials($staffName, 'ED') : 'ED';
$heroText       = $portalTheme['text_on_primary'] ?? '#ffffff';
$heroMuted      = $portalTheme['muted_on_primary'] ?? 'rgba(255,255,255,0.72)';
$heroBadgeBg    = $portalTheme['hero_badge_bg'] ?? 'rgba(255,255,255,0.10)';
$btnFg          = $portalTheme['btn_fg'] ?? '#0f172a';
$cardAccent     = (!empty($portalTheme['is_light'])) ? '#0f172a' : ($portalTheme['primary'] ?? '#166534');
?>

<!-- Hero / Educator Overview Card -->
<div class="portal-hero bg-brand-blue rounded-2xl px-7 py-7 relative overflow-hidden mb-5">
    <div class="absolute -right-12 -top-12 w-48 h-48 rounded-full border border-brand-gold/15 pointer-events-none"></div>
    <div class="relative flex items-center gap-5 flex-wrap">
        <div class="w-[84px] h-[84px] shrink-0 border-2 border-brand-gold rounded-full overflow-hidden flex items-center justify-center"
             style="background: <?php echo htmlspecialchars($heroBadgeBg, ENT_QUOTES, 'UTF-8'); ?>;">
            <span class="font-serif text-3xl text-brand-gold">
                <?php echo htmlspecialchars($staffInitials, ENT_QUOTES, 'UTF-8'); ?>
            </span>
        </div>
        <div class="flex-1 min-w-[220px]">
            <div class="text-xs mb-1" style="color: <?php echo htmlspecialchars($heroMuted, ENT_QUOTES, 'UTF-8'); ?>;">
                <?php echo htmlspecialchars($currentSession . ' · ' . $currentTerm . ' · ' . date('D, d M Y'), ENT_QUOTES, 'UTF-8'); ?>
            </div>
            <h1 class="font-serif text-[clamp(20px,2.4vw,25px)] m-0 mb-2" style="color: <?php echo htmlspecialchars($heroText, ENT_QUOTES, 'UTF-8'); ?>;">
                <?php echo htmlspecialchars($staffName, ENT_QUOTES, 'UTF-8'); ?>
            </h1>
            <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs" style="color: <?php echo htmlspecialchars($heroText, ENT_QUOTES, 'UTF-8'); ?>;">
                <span><span style="color: <?php echo htmlspecialchars($heroMuted, ENT_QUOTES, 'UTF-8'); ?>;">Role</span> Academic Staff</span>
                <span><span style="color: <?php echo htmlspecialchars($heroMuted, ENT_QUOTES, 'UTF-8'); ?>;">Institution</span> <?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?></span>
                <span><span style="color: <?php echo htmlspecialchars($heroMuted, ENT_QUOTES, 'UTF-8'); ?>;">Today's Classes</span> <?php echo count($today_classes); ?></span>
                <span><span style="color: <?php echo htmlspecialchars($heroMuted, ENT_QUOTES, 'UTF-8'); ?>;">Syllabus</span> <?php echo $syllabus_pct; ?>%</span>
            </div>
        </div>
        <a href="/staff/attendance"
           class="px-5 py-3 rounded-lg bg-brand-gold text-sm font-bold whitespace-nowrap self-center no-underline hover:opacity-90 transition-opacity"
           style="color: <?php echo htmlspecialchars($btnFg, ENT_QUOTES, 'UTF-8'); ?>;">
            Mark Attendance
        </a>
    </div>
</div>

<!-- Stats Cards -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <?php staff_stat_card('fa-chalkboard-user', (string) count($today_classes), "Today's Sessions", '#eef2f7', 'var(--brand-blue)'); ?>
    <?php staff_stat_card(
        'fa-clipboard-check',
        (string) count($pending_attendance),
        'Pending Attendance',
        count($pending_attendance) > 0 ? '#fdecea' : '#e7f6ee',
        count($pending_attendance) > 0 ? '#DC3545' : '#1F8A5B'
    ); ?>
    <?php staff_stat_card('fa-chart-line', $syllabus_pct . '%', 'Syllabus Velocity', '#fdf2e4', '#b45309'); ?>
    <?php staff_stat_card('fa-file-circle-check', (string) (int) ($stats->submitted ?? 0), 'Results Submitted', '#e7f6ee', '#1F8A5B'); ?>
</div>

<!-- Two-column Dashboard Layout -->
<div class="grid grid-cols-[repeat(auto-fit,minmax(300px,1fr))] gap-4 items-start">
    <!-- Left Column -->
    <div class="flex flex-col gap-4">
        <!-- Today's Teaching Rota -->
        <div class="bg-white border border-brand-border rounded-2xl overflow-hidden">
            <div class="flex items-center justify-between gap-2.5 px-5 py-4 border-b border-[#eef0f3] flex-wrap">
                <div>
                    <h3 class="font-serif text-lg m-0" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">Teaching Rota</h3>
                    <p class="text-xs text-[#9aa3b0] mt-0.5 m-0">Scheduled classes for <?php echo date('l, M d'); ?></p>
                </div>
                <a href="/staff/timetable" class="text-xs font-semibold no-underline" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">
                    Timetable &rarr;
                </a>
            </div>
            <div>
                <?php if (empty($today_classes)): ?>
                    <div class="px-5 py-10 text-center text-[13px] text-[#9aa3b0]">No active sessions scheduled for today.</div>
                <?php else: ?>
                    <?php foreach ($today_classes as $cls): ?>
                        <?php
                        $isPending = false;
                        foreach ($pending_attendance as $pa) {
                            if ($pa->class_id == $cls->class_id) {
                                $isPending = true;
                                break;
                            }
                        }
                        ?>
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-5 py-3.5 border-t border-[#f1f3f6]">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-sm font-semibold text-[#3a4250]"><?php echo htmlspecialchars($cls->subject_name, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full <?php echo $isPending ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-700'; ?>">
                                        <?php echo $isPending ? 'Pending Attendance' : 'Attendance Taken'; ?>
                                    </span>
                                </div>
                                <div class="text-xs text-[#7a7a7a] mt-0.5">
                                    <?php echo htmlspecialchars($cls->class_name . ' ' . $cls->arm, ENT_QUOTES, 'UTF-8'); ?>
                                    &middot;
                                    <?php echo date('h:i A', strtotime($cls->start_time)) . ' - ' . date('h:i A', strtotime($cls->end_time)); ?>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <a href="/staff/attendance/class/<?php echo rawurlencode(classUuid($db, (int) $cls->class_id)); ?>"
                                   class="px-3 py-1.5 rounded-lg border border-brand-border text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline">
                                    Attendance
                                </a>
                                <a href="/staff/academics/lesson/log/<?php echo rawurlencode(classUuid($db, (int) $cls->class_id)); ?>/<?php echo rawurlencode(subjectUuid($db, (int) $cls->subject_id)); ?>"
                                   class="px-3 py-1.5 rounded-lg bg-brand-blue text-xs font-semibold text-white hover:opacity-90 no-underline">
                                    Teach
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <div class="flex items-center justify-between px-5 py-3 border-t border-[#eef0f3] bg-gray-50">
                <span class="text-xs text-[#7a7a7a]">Today's total sessions</span>
                <span class="font-serif text-lg" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">
                    <?php echo count($today_classes); ?>
                </span>
            </div>
        </div>

        <!-- At-Risk Students Card -->
        <div class="bg-white border border-brand-border rounded-2xl overflow-hidden">
            <div class="flex items-center justify-between gap-2.5 px-5 py-4 border-b border-[#eef0f3] flex-wrap">
                <div>
                    <h3 class="font-serif text-lg m-0" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">At-Risk Students</h3>
                    <p class="text-xs text-[#9aa3b0] mt-0.5 m-0">Students scoring below 40% in your subjects</p>
                </div>
                <a href="/staff/results" class="text-xs font-semibold no-underline" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">
                    Results &rarr;
                </a>
            </div>
            <div>
                <?php if (empty($at_risk)): ?>
                    <div class="px-5 py-10 text-center text-[13px] text-[#9aa3b0]">All students are performing above the risk threshold.</div>
                <?php else: ?>
                    <?php foreach ($at_risk as $rs): ?>
                        <div class="grid grid-cols-[1fr_auto_auto] items-center gap-3 px-5 py-3 border-t border-[#f1f3f6]">
                            <div class="text-sm font-medium text-[#3a4250] truncate"><?php echo htmlspecialchars($rs->full_name, ENT_QUOTES, 'UTF-8'); ?></div>
                            <div class="text-xs text-[#7a7a7a] whitespace-nowrap"><?php echo htmlspecialchars($rs->subject_name, ENT_QUOTES, 'UTF-8'); ?></div>
                            <div class="text-xs font-semibold text-rose-600 whitespace-nowrap"><?php echo $rs->total_score; ?>%</div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right Column -->
    <div class="flex flex-col gap-4">
        <!-- Syllabus & Submissions Card -->
        <div class="bg-white border border-brand-border rounded-2xl px-5 py-4">
            <h3 class="font-serif text-lg m-0 mb-1" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">Syllabus &amp; Assessments</h3>
            <p class="text-xs text-[#9aa3b0] m-0 mb-4"><?php echo htmlspecialchars($currentSession . ' · ' . $currentTerm, ENT_QUOTES, 'UTF-8'); ?> progress</p>
            <div class="flex justify-between text-sm text-[#5a6678] mb-2">
                <span>Topics Taught</span>
                <span class="font-semibold" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">
                    <?php echo (int) ($syllabus_stats->taught ?? 0); ?> / <?php echo (int) ($syllabus_stats->total_topics ?? 0); ?>
                </span>
            </div>
            <div class="flex justify-between text-sm text-[#5a6678] mb-2">
                <span>Completion</span>
                <span class="font-semibold text-green-600"><?php echo $syllabus_pct; ?>%</span>
            </div>
            <div class="h-1.5 rounded bg-[#eef0f3] overflow-hidden my-2.5">
                <div class="h-full rounded bg-brand-gold" style="width: <?php echo max(0, min(100, (int) $syllabus_pct)); ?>%;"></div>
            </div>
            <div class="flex justify-between text-sm text-[#5a6678] mb-4">
                <span>Draft Results</span>
                <span class="font-semibold" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;"><?php echo (int) ($stats->drafts ?? 0); ?></span>
            </div>
            <div class="flex items-center justify-center gap-2 py-2.5 rounded-lg bg-gray-50 text-xs font-semibold" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">
                <i class="fas fa-check-circle"></i> <?php echo (int) ($stats->submitted ?? 0); ?> results submitted
            </div>
        </div>

        <!-- Announcements Card -->
        <div class="bg-white border border-brand-border rounded-2xl overflow-hidden">
            <div class="flex items-center justify-between gap-2.5 px-5 py-4 border-b border-[#eef0f3]">
                <div>
                    <h3 class="font-serif text-lg m-0" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">Announcements</h3>
                    <p class="text-xs text-[#9aa3b0] mt-0.5 m-0">Updates from administration</p>
                </div>
                <a href="/staff/announcements" class="text-xs font-semibold no-underline" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">
                    View all &rarr;
                </a>
            </div>
            <div>
                <?php if (empty($announcements)): ?>
                    <div class="px-5 py-8 text-center text-[13px] text-[#9aa3b0]">No recent announcements.</div>
                <?php else: ?>
                    <?php foreach ($announcements as $an): ?>
                        <?php $isUrgent = ($an->priority === 'Urgent'); ?>
                        <a href="/staff/announcements/view/<?php echo (int) $an->id; ?>"
                           class="block px-5 py-3.5 border-t border-[#f1f3f6] hover:bg-gray-50 transition-colors no-underline">
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <span class="text-sm font-semibold text-[#3a4250] truncate"><?php echo htmlspecialchars($an->title, ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php if ($isUrgent): ?>
                                    <span class="text-[11.5px] font-semibold px-2 py-0.5 rounded-full bg-rose-50 text-rose-600 shrink-0">Urgent</span>
                                <?php endif; ?>
                            </div>
                            <div class="text-xs text-[#7a7a7a] line-clamp-2"><?php echo htmlspecialchars(strip_tags($an->content), ENT_QUOTES, 'UTF-8'); ?></div>
                            <div class="text-[11px] text-[#9aa3b0] mt-1"><?php echo date('d M, Y', strtotime($an->publish_at)); ?></div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php render_footer(); ?>