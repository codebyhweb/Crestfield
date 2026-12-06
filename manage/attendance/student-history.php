<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

// Robust identifier retrieval from GET or URL path (/manage/attendance/student-history/{uuid})
$studentUuid = $_GET['uuid'] ?? $_GET['id'] ?? '';
if ($studentUuid === '') {
    $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $parts = explode('/', trim($uriPath, '/'));
    $last = end($parts);
    if ($last !== false && $last !== 'student-history' && $last !== 'student-history.php') {
        $studentUuid = urldecode($last);
    }
}

if ($studentUuid === '') {
    redirect('/manage/attendance', 'Institutional student identifier required.', 'error');
}
$term = activeTerm();
$session = activeSession();

$db = new Database();

// Resolve ID from UUID / Admission No / Student ID. Never compare a hex UUID
// against the INT `id` column (MySQL coerces '7b0230...' to 7).
$lookup = "SELECT id, uuid, admission_no, student_id FROM students
           WHERE uuid = :val OR admission_no = :val OR student_id = :val";
if (ctype_digit($studentUuid)) {
    $lookup .= " OR id = :numid";
}
$lookup .= " LIMIT 1";
$db->query($lookup);
$db->bind(':val', $studentUuid);
if (ctype_digit($studentUuid)) {
    $db->bind(':numid', (int) $studentUuid);
}
$studentNode = $db->single();
if (!$studentNode) {
    redirect('/manage/attendance', 'Student record not localized.', 'error');
}

// Reject coerced/ambiguous matches.
$exact = ($studentUuid === (string) $studentNode->uuid)
    || ($studentUuid === (string) ($studentNode->admission_no ?? ''))
    || ($studentUuid === (string) ($studentNode->student_id ?? ''))
    || (ctype_digit($studentUuid) && (int) $studentUuid === (int) $studentNode->id);
if (!$exact) {
    redirect('/manage/attendance', 'Student record not localized.', 'error');
}
$sid = (int)$studentNode->id;

// 1. Fetch Student Details (Reliable query joining student_academic & classes directly)
$db->query("SELECT s.*, sa.current_class, sa.arm as student_arm, c.class_name, c.arm as class_arm
            FROM students s 
            LEFT JOIN student_academic sa ON s.id = sa.student_id
            LEFT JOIN classes c ON (sa.class_id = c.id OR (sa.current_class = c.class_name AND (sa.arm = c.arm OR c.arm = '')))
            WHERE s.id = :sid 
            LIMIT 1");
$db->bind(':sid', $sid);
$student = $db->single();

if (!$student) {
    redirect('/manage/attendance', 'Student profile record missing.', 'error');
}

// 2. Fetch Live Attendance Statistics from attendance table
$db->query("SELECT 
            COUNT(*) as total_days,
            SUM(CASE WHEN status = 'Present' OR status = 'Late' THEN 1 ELSE 0 END) as days_present,
            SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as days_absent,
            SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as days_late,
            SUM(CASE WHEN status = 'Excused' THEN 1 ELSE 0 END) as days_excused
            FROM attendance 
            WHERE student_id = :sid AND term = :term AND session = :sess");
$db->bind(':sid', $sid);
$db->bind(':term', $term);
$db->bind(':sess', $session);
$attStats = $db->single();

$total    = (int) ($attStats->total_days ?? 0);
$present  = (int) ($attStats->days_present ?? 0);
$absent   = (int) ($attStats->days_absent ?? 0);
$late     = (int) ($attStats->days_late ?? 0);
$attPct   = ($total > 0) ? round(($present / $total) * 100) : 100;
$critical = ($total > 0 && $attPct < 75);

// 3. Fetch Detailed History (Paginated)
$db->query("SELECT * FROM attendance WHERE student_id = :sid AND term = :term AND session = :sess ORDER BY date DESC");
$db->bind(':sid', $sid);
$db->bind(':term', $term);
$db->bind(':sess', $session);
$allHistory = $db->resultSet() ?: [];

$limit = 20;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$totalHistory = count($allHistory);
$offset = ($page - 1) * $limit;
$history = array_slice($allHistory, $offset, $limit);

$fullName = trim(($student->first_name ?? '') . ' ' . ($student->last_name ?? ''));
$initials = portal_name_initials($fullName, 'ST');
$className = trim(($student->class_name ?? ($student->current_class ?? 'Unassigned')) . ' ' . ($student->class_arm ?? ($student->student_arm ?? '')));

render_header("Attendance History: " . $fullName);
?>

<!-- Page Header with Gold Bar Accent -->
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                Attendance History &mdash; <?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?>
            </h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">
                Session: <strong class="text-brand-blue"><?php echo htmlspecialchars($session, ENT_QUOTES, 'UTF-8'); ?></strong> &middot; 
                Term: <strong class="text-brand-blue"><?php echo htmlspecialchars($term, ENT_QUOTES, 'UTF-8'); ?></strong> &middot; 
                Class: <strong class="text-brand-blue"><?php echo htmlspecialchars($className, ENT_QUOTES, 'UTF-8'); ?></strong>
            </p>
        </div>
    </div>
    <div class="flex items-center gap-2 no-print">
        <a href="<?php echo adminManageUrl('students/view', (string) ($student->uuid ?? $studentUuid)); ?>" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline shadow-sm">
            <i class="fas fa-user text-xs text-[#9aa3b0]"></i> Student Dossier
        </a>
        <button type="button" onclick="window.print()" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 cursor-pointer shadow-sm">
            <i class="fas fa-print text-xs text-[#9aa3b0]"></i> Print Log
        </button>
    </div>
</div>

<!-- Attendance Stat Cards -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic" style="background:#e8f0fb;color:#3B82F6;"><i class="fas fa-percent"></i></div>
        <div>
            <div class="stat-number"><?php echo $attPct; ?>%</div>
            <div class="stat-label">Presence Rate</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic" style="background:#e7f6ee;color:#1F8A5B;"><i class="fas fa-check-circle"></i></div>
        <div>
            <div class="stat-number" style="color:#1F8A5B;"><?php echo $present; ?></div>
            <div class="stat-label">Days Present</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic" style="background:#fdecea;color:#DC3545;"><i class="fas fa-times-circle"></i></div>
        <div>
            <div class="stat-number" style="color:<?php echo $critical ? '#DC3545' : 'var(--brand-blue)'; ?>;"><?php echo $absent; ?></div>
            <div class="stat-label">Days Absent</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic" style="background:#fdf2e4;color:#b45309;"><i class="fas fa-shield-alt"></i></div>
        <div>
            <div class="stat-number" style="font-size:1.15rem;">
                <span class="pill <?php echo $critical ? 'pill-red' : 'pill-green'; ?>">
                    <?php echo $critical ? 'Below 75%' : 'Satisfactory'; ?>
                </span>
            </div>
            <div class="stat-label">Compliance Status</div>
        </div>
    </div>
</div>

<!-- Two-Column Layout -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    <!-- Left Column: Attendance Log Table (Col 8) -->
    <div class="lg:col-span-8 space-y-6">
        <div class="card">
            <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                <h3 style="margin:0;"><i class="fas fa-clipboard-list text-xs mr-1 text-[#5a6678]"></i> Attendance Marking Log</h3>
                <span class="text-xs text-[#5a6678]">
                    <?php echo $total; ?> sessions recorded
                </span>
            </div>

            <?php if (empty($history)): ?>
                <div style="text-align:center; padding:48px; color:#9ca3af;">
                    <i class="fas fa-calendar-times" style="font-size:32px; display:block; margin-bottom:12px; opacity:.4;"></i>
                    No attendance sessions logged for this student in the active session &amp; term.
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>Date &amp; Day</th>
                                <th style="text-align:center;">Status</th>
                                <th>Time In</th>
                                <th>Remarks / Reason</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($history as $h): 
                                $statusClass = match ($h->status) {
                                    'Present' => 'pill-green',
                                    'Absent'  => 'pill-red',
                                    'Late'    => 'pill-amber',
                                    default   => 'pill-blue',
                                };
                            ?>
                                <tr>
                                    <td>
                                        <div class="font-semibold text-brand-blue"><?php echo date('d M, Y', strtotime($h->date)); ?></div>
                                        <span class="text-[11px] text-[#9aa3b0]"><?php echo htmlspecialchars($h->day_of_week ?? date('l', strtotime($h->date)), ENT_QUOTES, 'UTF-8'); ?></span>
                                    </td>
                                    <td style="text-align:center;">
                                        <span class="pill <?php echo $statusClass; ?>">
                                            <?php echo htmlspecialchars($h->status ?? 'Present', ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="font-mono text-xs text-[#5a6678]">
                                            <?php echo !empty($h->time_in) ? date('h:i A', strtotime($h->time_in)) : '--:--'; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($h->reason_category) && $h->reason_category !== 'Unknown'): ?>
                                            <span class="font-semibold text-brand-blue block text-xs"><?php echo htmlspecialchars($h->reason_category, ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                        <span class="text-xs text-[#5a6678]"><?php echo htmlspecialchars($h->remarks ?: '--', ENT_QUOTES, 'UTF-8'); ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php render_table_footer($totalHistory, $page, $limit); ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Column: Student Summary & Actions (Col 4) -->
    <div class="lg:col-span-4 space-y-6">
        <!-- Student Identity Summary Card -->
        <div class="card">
            <div class="flex items-center gap-3.5 mb-3">
                <div class="w-14 h-14 rounded-2xl overflow-hidden shrink-0 border border-[#E6E8EC] flex items-center justify-center bg-[#F4F5F8]">
                    <?php if (passport_url((string) ($student->passport ?? '')) !== ''): ?>
                        <img src="<?php echo htmlspecialchars(passport_url((string) $student->passport), ENT_QUOTES, 'UTF-8'); ?>"
                             alt="<?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?>"
                             class="w-full h-full object-cover">
                    <?php else: ?>
                        <span class="font-serif text-xl font-bold text-brand-blue"><?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endif; ?>
                </div>
                <div class="min-w-0">
                    <h3 style="margin:0; font-size:1.05rem;" class="truncate"><?php echo htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?></h3>
                    <div class="text-xs text-[#5a6678] font-mono mt-0.5"><?php echo htmlspecialchars($student->admission_no ?? ($student->student_id ?? '--'), ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="text-[11px] text-[#9aa3b0]"><?php echo htmlspecialchars($student->gender ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            </div>
            <div class="pt-3 border-t border-[#E6E8EC] flex justify-between items-center text-xs">
                <span class="text-[#5a6678]">Academic Class</span>
                <span class="font-semibold text-brand-blue"><?php echo htmlspecialchars($className, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        </div>

        <!-- Term Summary Card -->
        <div class="card">
            <h3 style="margin:0 0 14px;">Term Telemetry</h3>
            <div class="space-y-2">
                <div class="ov-row" style="background:#F4F5F8;">
                    <span style="color:#5a6678;">School Days Recorded</span>
                    <strong class="text-brand-blue"><?php echo $total; ?></strong>
                </div>
                <div class="ov-row" style="background:#e7f6ee;">
                    <span style="color:#1F8A5B;">Days Present</span>
                    <strong style="color:#1F8A5B;"><?php echo $present; ?> (<?php echo $attPct; ?>%)</strong>
                </div>
                <div class="ov-row" style="background:<?php echo $critical ? '#fdecea' : '#F4F5F8'; ?>;">
                    <span style="color:<?php echo $critical ? '#DC3545' : '#5a6678'; ?>;">Days Absent</span>
                    <strong style="color:<?php echo $critical ? '#DC3545' : 'var(--brand-blue)'; ?>;"><?php echo $absent; ?></strong>
                </div>
            </div>

            <!-- Progress Bar -->
            <div class="mt-4 pt-3 border-t border-[#E6E8EC]">
                <div class="flex justify-between items-center text-xs mb-1.5">
                    <span class="text-[#5a6678]">Attendance Rate</span>
                    <span class="font-bold text-brand-blue"><?php echo $attPct; ?>%</span>
                </div>
                <div class="w-full h-2 rounded-full bg-[#eef0f3] overflow-hidden">
                    <div class="h-full rounded-full transition-all duration-300"
                         style="width:<?php echo max(0, min(100, $attPct)); ?>%; background:<?php echo $critical ? '#DC3545' : '#FDC801'; ?>;"></div>
                </div>
            </div>
        </div>

        <!-- Quick Actions Card -->
        <div class="card no-print">
            <h3 style="margin:0 0 14px;">Quick Actions</h3>
            <div class="space-y-2">
                <a href="<?php echo adminManageUrl('students/view', (string) ($student->uuid ?? $studentUuid)); ?>" class="quick-link">
                    <span class="ic" style="background:#eef2f7;color:var(--brand-blue);"><i class="fas fa-id-card"></i></span>
                    View Student Dossier
                </a>
                <a href="/manage/attendance" class="quick-link">
                    <span class="ic" style="background:#f0f2f5;color:#5a6678;"><i class="fas fa-calendar-alt"></i></span>
                    Attendance Hub
                </a>
                <button type="button" onclick="window.print()" class="quick-link w-full" style="text-align:left;">
                    <span class="ic" style="background:#e7f6ee;color:#1F8A5B;"><i class="fas fa-print"></i></span>
                    Print Attendance Sheet
                </button>
            </div>
        </div>
    </div>
</div>

<?php render_footer(); ?>
