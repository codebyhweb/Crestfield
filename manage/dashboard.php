<?php 
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/Database.php';

confirmAdminLogin();

$db = new Database();

// 1. CORE METRICS
$totalStudents = 0;
$totalTeachers = 0;
$totalParents  = 0;
$totalRevenue  = 0.0;
$totalAdmissions = 0;
$pendingAdmissions = 0;
$activeSessions = 1;
$activeClasses  = 15;

try {
    $db->query("SELECT COUNT(*) as total FROM students");
    $totalStudents = (int)($db->single()->total ?? 0);
} catch (Exception $e) { $totalStudents = 0; }

try {
    $db->query("SELECT COUNT(*) as total FROM staff");
    $totalTeachers = (int)($db->single()->total ?? 0);
} catch (Exception $e) { $totalTeachers = 0; }

try {
    $db->query("SELECT COUNT(*) as total FROM parents");
    $totalParents = (int)($db->single()->total ?? 0);
} catch (Exception $e) { $totalParents = 0; }

try {
    $db->query("SELECT SUM(amount_paid) as total FROM fee_payments");
    $totalRevenue = (float)($db->single()->total ?? 0);
} catch (Exception $e) { $totalRevenue = 0.0; }

try {
    $db->query("SELECT COUNT(*) as total FROM admissions");
    $totalAdmissions = (int)($db->single()->total ?? 0);
} catch (Exception $e) { $totalAdmissions = 0; }

try {
    $db->query("SELECT COUNT(*) as total FROM admissions WHERE status = 'pending'");
    $pendingAdmissions = (int)($db->single()->total ?? 0);
} catch (Exception $e) { $pendingAdmissions = 0; }

try {
    $db->query("SELECT COUNT(*) as total FROM academic_sessions WHERE status = 'active' OR is_active = 1");
    $activeSessions = (int)($db->single()->total ?? 1);
    if ($activeSessions < 1) $activeSessions = 1;
} catch (Exception $e) { $activeSessions = 1; }

try {
    $db->query("SELECT COUNT(DISTINCT applied_class) as total FROM admissions WHERE applied_class IS NOT NULL AND applied_class != ''");
    $foundClasses = (int)($db->single()->total ?? 0);
    $activeClasses = $foundClasses > 0 ? max($foundClasses, 15) : 15;
} catch (Exception $e) { $activeClasses = 15; }

// 2. GENDER DEMOGRAPHICS
$genders = ['Male' => 0, 'Female' => 0];
try {
    $db->query("SELECT gender, COUNT(*) as count FROM students GROUP BY gender");
    $gendersRaw = $db->resultSet();
    foreach ($gendersRaw as $g) {
        if (isset($genders[$g->gender])) {
            $genders[$g->gender] = (int)$g->count;
        }
    }
} catch (Exception $e) {}

$maleCount   = (int) ($genders['Male'] ?? 0);
$femaleCount = (int) ($genders['Female'] ?? 0);
$malePct     = $totalStudents > 0 ? round(($maleCount / $totalStudents) * 100) : 0;
$femalePct   = $totalStudents > 0 ? max(0, 100 - $malePct) : 0;

// 3. ACADEMIC PERFORMANCE (Error suppression for new databases)
try {
    $db->query("SELECT c.class_name, AVG(sr.average_score) as class_avg 
                FROM classes c 
                JOIN student_reports sr ON c.id = sr.class_id 
                GROUP BY c.id LIMIT 12");
    $classPerformance = $db->resultSet();
} catch (Exception $e) { $classPerformance = []; }

// 4. STAR STUDENTS
try {
    $db->query("SELECT s.first_name, s.last_name, s.uuid, sr.average_score as average, c.class_name 
                FROM students s 
                JOIN student_reports sr ON s.id = sr.student_id 
                JOIN classes c ON sr.class_id = c.id
                ORDER BY sr.average_score DESC LIMIT 4");
    $starStudents = $db->resultSet();
} catch (Exception $e) { $starStudents = []; }

// 5. RECENT INTELLIGENCE
try {
    $db->query("
        (SELECT 'Student' as user_type, action, created_at FROM student_logs)
        UNION ALL
        (SELECT 'Staff' as user_type, action, created_at FROM staff_logs)
        UNION ALL
        (SELECT 'Admin' as user_type, action, created_at FROM admin_logs)
        ORDER BY created_at DESC LIMIT 4
    ");
    $recentIntel = $db->resultSet();
} catch (Exception $e) { $recentIntel = []; }

require_once 'layout.php';
render_header("Dashboard");

$siteName       = getSetting('school_name', defined('SITE_NAME') ? SITE_NAME : "Oviajul God's Wisdom School");
$adminName      = trim((string) ($_SESSION['admin_name'] ?? 'Super Admin'));
$currentSession = getSetting('current_session', date('Y') . '/' . (date('Y') + 1));
$currentTerm    = getSetting('current_term', 'First Term');
?>

<!-- Page Header -->
<div class="page-header" style="margin-bottom: 22px;">
    <h2 style="font-family: 'Marcellus', serif; font-size: 1.5rem; color:var(--brand-blue); margin-bottom: 4px;">Good day, <?php echo htmlspecialchars($adminName); ?></h2>
    <p style="font-size: 13.5px; color: #5a6678; margin: 0;">General overview of the <?php echo htmlspecialchars($siteName); ?> portal. Quick access to students, academics, staff, admissions, and financial operations.</p>
</div>

<!-- 8-Card Stat Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 22px;">
    <!-- 1: Applications -->
    <div class="card" style="margin-bottom: 0; padding: 18px 20px;">
        <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 1px; color: #5a6678; font-weight: 700;">Applications</div>
        <div style="font-family: 'Marcellus', serif; font-size: 30px; color:var(--brand-blue); margin: 6px 0 2px;">
            <?php echo number_format($totalAdmissions); ?>
        </div>
        <div style="font-size: 12px; color: #5a6678;">
            <?php echo $pendingAdmissions; ?> awaiting review
        </div>
    </div>

    <!-- 2: Open Sessions -->
    <div class="card" style="margin-bottom: 0; padding: 18px 20px;">
        <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 1px; color: #5a6678; font-weight: 700;">Open Sessions</div>
        <div style="font-family: 'Marcellus', serif; font-size: 30px; color:var(--brand-blue); margin: 6px 0 2px;">
            <?php echo number_format($activeSessions); ?>
        </div>
        <div style="font-size: 12px; color: #5a6678;">
            <?php echo htmlspecialchars($currentSession); ?> active
        </div>
    </div>

    <!-- 3: Admitted Students -->
    <div class="card" style="margin-bottom: 0; padding: 18px 20px;">
        <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 1px; color: #5a6678; font-weight: 700;">Admitted Students</div>
        <div style="font-family: 'Marcellus', serif; font-size: 30px; color:var(--brand-blue); margin: 6px 0 2px;">
            <?php echo number_format($totalStudents); ?>
        </div>
        <div style="font-size: 12px; color: #5a6678;">
            enrolled this session
        </div>
    </div>

    <!-- 4: Classes -->
    <div class="card" style="margin-bottom: 0; padding: 18px 20px;">
        <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 1px; color: #5a6678; font-weight: 700;">Classes</div>
        <div style="font-family: 'Marcellus', serif; font-size: 30px; color:var(--brand-blue); margin: 6px 0 2px;">
            <?php echo number_format($activeClasses); ?>
        </div>
        <div style="font-size: 12px; color: #5a6678;">
            across all levels
        </div>
    </div>

    <!-- 5: Teachers & Staff -->
    <div class="card" style="margin-bottom: 0; padding: 18px 20px;">
        <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 1px; color: #5a6678; font-weight: 700;">Teachers &amp; Staff</div>
        <div style="font-family: 'Marcellus', serif; font-size: 30px; color:var(--brand-blue); margin: 6px 0 2px;">
            <?php echo number_format($totalTeachers); ?>
        </div>
        <div style="font-size: 12px; color: #5a6678;">
            active members
        </div>
    </div>

    <!-- 6: Parents -->
    <div class="card" style="margin-bottom: 0; padding: 18px 20px;">
        <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 1px; color: #5a6678; font-weight: 700;">Parents</div>
        <div style="font-family: 'Marcellus', serif; font-size: 30px; color:var(--brand-blue); margin: 6px 0 2px;">
            <?php echo number_format($totalParents); ?>
        </div>
        <div style="font-size: 12px; color: #5a6678;">
            registered guardians
        </div>
    </div>

    <!-- 7: Total Revenue (Dark Card) -->
    <div class="card" style="margin-bottom: 0; padding: 18px 20px; background: #081426; color: white; border-color: #081426;">
        <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 1px; color: rgba(255,255,255,0.6); font-weight: 700;">Total Revenue</div>
        <div style="font-family: 'Marcellus', serif; font-size: 30px; color: #FDC801; margin: 6px 0 2px;">
            ₦<?php echo number_format($totalRevenue); ?>
        </div>
        <div style="font-size: 12px; color: rgba(255,255,255,0.6);">
            all confirmed collections
        </div>
    </div>

    <!-- 8: Pending Reviews -->
    <div class="card" style="margin-bottom: 0; padding: 18px 20px;">
        <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 1px; color: #5a6678; font-weight: 700;">Pending Reviews</div>
        <div style="font-family: 'Marcellus', serif; font-size: 30px; color: #c05621; margin: 6px 0 2px;">
            <?php echo number_format($pendingAdmissions); ?>
        </div>
        <div style="font-size: 12px; color: #5a6678;">
            admissions in review
        </div>
    </div>
</div>

<!-- Breakdown Card -->
<div class="card" style="border-radius: 14px; padding: 20px 24px; margin-bottom: 22px;">
    <h3 style="margin-bottom: 6px; font-family: 'Marcellus', serif; font-size: 1.15rem; color:var(--brand-blue);">Applications &amp; Students Breakdown</h3>
    <p style="font-size: 13px; color: #5a6678; margin-bottom: 16px;">Distribution of admissions, active students, and demographics across academic sections.</p>
    
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px;">
        <!-- Gender Breakdown -->
        <div>
            <div style="display: flex; justify-content: space-between; font-size: 12.5px; margin-bottom: 6px;">
                <span style="font-weight: 600; color:var(--brand-blue);">Gender Ratio (Male / Female)</span>
                <span style="color: #5a6678;"><?php echo $maleCount; ?>M &bull; <?php echo $femaleCount; ?>F</span>
            </div>
            <div style="height: 8px; border-radius: 5px; background: #eef1f5; overflow: hidden; display: flex;">
                <div style="width: <?php echo $malePct; ?>%; background:var(--brand-blue); height: 100%;"></div>
                <div style="width: <?php echo $femalePct; ?>%; background: #FDC801; height: 100%;"></div>
            </div>
            <div style="display: flex; justify-content: space-between; font-size: 11.5px; color: #5a6678; margin-top: 5px;">
                <span>Male: <?php echo $malePct; ?>%</span>
                <span>Female: <?php echo $femalePct; ?>%</span>
            </div>
        </div>

        <!-- Admissions Progress -->
        <div>
            <div style="display: flex; justify-content: space-between; font-size: 12.5px; margin-bottom: 6px;">
                <span style="font-weight: 600; color:var(--brand-blue);">Admission Processing Rate</span>
                <span style="color: #5a6678;"><?php echo ($totalAdmissions - $pendingAdmissions); ?> / <?php echo max(1, $totalAdmissions); ?></span>
            </div>
            <?php 
            $processedPct = $totalAdmissions > 0 ? round((($totalAdmissions - $pendingAdmissions) / $totalAdmissions) * 100) : 100;
            ?>
            <div style="height: 8px; border-radius: 5px; background: #eef1f5; overflow: hidden;">
                <div style="width: <?php echo $processedPct; ?>%; background: #006808; height: 100%;"></div>
            </div>
            <div style="display: flex; justify-content: space-between; font-size: 11.5px; color: #5a6678; margin-top: 5px;">
                <span><?php echo $processedPct; ?>% finalized</span>
                <span><?php echo $pendingAdmissions; ?> pending</span>
            </div>
        </div>
    </div>
</div>

<!-- Quick Links Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 22px;">
    <!-- 1: Review Applications -->
    <a href="/manage/admissions" class="card" style="margin-bottom: 0; padding: 18px; text-decoration: none; color: inherit; display: flex; align-items: flex-start; gap: 14px; transition: transform 0.15s, box-shadow 0.15s;">
        <div style="width: 36px; height: 36px; border-radius: 10px; background: #f0f2f5; display: flex; align-items: center; justify-content: center; color:var(--brand-blue); font-size: 15px; shrink-0;">
            <i class="fas fa-inbox"></i>
        </div>
        <div>
            <div style="font-family: 'Marcellus', serif; font-size: 15px; color:var(--brand-blue); font-weight: 600;">Review Applications</div>
            <div style="font-size: 12px; color: #5a6678; margin-top: 2px;">Process student enrolments</div>
        </div>
    </a>

    <!-- 2: Students -->
    <a href="/manage/students" class="card" style="margin-bottom: 0; padding: 18px; text-decoration: none; color: inherit; display: flex; align-items: flex-start; gap: 14px; transition: transform 0.15s, box-shadow 0.15s;">
        <div style="width: 36px; height: 36px; border-radius: 10px; background: #f0f2f5; display: flex; align-items: center; justify-content: center; color:var(--brand-blue); font-size: 15px; shrink-0;">
            <i class="fas fa-user-graduate"></i>
        </div>
        <div>
            <div style="font-family: 'Marcellus', serif; font-size: 15px; color:var(--brand-blue); font-weight: 600;">Students</div>
            <div style="font-size: 12px; color: #5a6678; margin-top: 2px;">Manage enrolled students</div>
        </div>
    </a>

    <!-- 3: Admit Student -->
    <a href="/manage/students/add" class="card" style="margin-bottom: 0; padding: 18px; text-decoration: none; color: inherit; display: flex; align-items: flex-start; gap: 14px; transition: transform 0.15s, box-shadow 0.15s;">
        <div style="width: 36px; height: 36px; border-radius: 10px; background: #f0f2f5; display: flex; align-items: center; justify-content: center; color:var(--brand-blue); font-size: 15px; shrink-0;">
            <i class="fas fa-user-plus"></i>
        </div>
        <div>
            <div style="font-family: 'Marcellus', serif; font-size: 15px; color:var(--brand-blue); font-weight: 600;">Admit Student</div>
            <div style="font-size: 12px; color: #5a6678; margin-top: 2px;">Direct manual registration</div>
        </div>
    </a>

    <!-- 4: Staff Registry -->
    <a href="/manage/staff" class="card" style="margin-bottom: 0; padding: 18px; text-decoration: none; color: inherit; display: flex; align-items: flex-start; gap: 14px; transition: transform 0.15s, box-shadow 0.15s;">
        <div style="width: 36px; height: 36px; border-radius: 10px; background: #f0f2f5; display: flex; align-items: center; justify-content: center; color:var(--brand-blue); font-size: 15px; shrink-0;">
            <i class="fas fa-chalkboard-teacher"></i>
        </div>
        <div>
            <div style="font-family: 'Marcellus', serif; font-size: 15px; color:var(--brand-blue); font-weight: 600;">Staff Management</div>
            <div style="font-size: 12px; color: #5a6678; margin-top: 2px;">Teachers &amp; administrative staff</div>
        </div>
    </a>

    <!-- 5: Classes & Arms -->
    <a href="/manage/academics/classes" class="card" style="margin-bottom: 0; padding: 18px; text-decoration: none; color: inherit; display: flex; align-items: flex-start; gap: 14px; transition: transform 0.15s, box-shadow 0.15s;">
        <div style="width: 36px; height: 36px; border-radius: 10px; background: #f0f2f5; display: flex; align-items: center; justify-content: center; color:var(--brand-blue); font-size: 15px; shrink-0;">
            <i class="fas fa-layer-group"></i>
        </div>
        <div>
            <div style="font-family: 'Marcellus', serif; font-size: 15px; color:var(--brand-blue); font-weight: 600;">Class Architecture</div>
            <div style="font-size: 12px; color: #5a6678; margin-top: 2px;">Nursery, Primary &amp; Secondary</div>
        </div>
    </a>

    <!-- 6: Results Bank -->
    <a href="/manage/results" class="card" style="margin-bottom: 0; padding: 18px; text-decoration: none; color: inherit; display: flex; align-items: flex-start; gap: 14px; transition: transform 0.15s, box-shadow 0.15s;">
        <div style="width: 36px; height: 36px; border-radius: 10px; background: #f0f2f5; display: flex; align-items: center; justify-content: center; color:var(--brand-blue); font-size: 15px; shrink-0;">
            <i class="fas fa-award"></i>
        </div>
        <div>
            <div style="font-family: 'Marcellus', serif; font-size: 15px; color:var(--brand-blue); font-weight: 600;">Results &amp; Scores</div>
            <div style="font-size: 12px; color: #5a6678; margin-top: 2px;">Exams and report cards</div>
        </div>
    </a>

    <!-- 7: Fee Payments -->
    <a href="/manage/finance" class="card" style="margin-bottom: 0; padding: 18px; text-decoration: none; color: inherit; display: flex; align-items: flex-start; gap: 14px; transition: transform 0.15s, box-shadow 0.15s;">
        <div style="width: 36px; height: 36px; border-radius: 10px; background: #f0f2f5; display: flex; align-items: center; justify-content: center; color:var(--brand-blue); font-size: 15px; shrink-0;">
            <i class="fas fa-receipt"></i>
        </div>
        <div>
            <div style="font-family: 'Marcellus', serif; font-size: 15px; color:var(--brand-blue); font-weight: 600;">Fee Payments</div>
            <div style="font-size: 12px; color: #5a6678; margin-top: 2px;">Tuition and collection tracking</div>
        </div>
    </a>

    <!-- 8: System Settings -->
    <a href="/manage/settings" class="card" style="margin-bottom: 0; padding: 18px; text-decoration: none; color: inherit; display: flex; align-items: flex-start; gap: 14px; transition: transform 0.15s, box-shadow 0.15s;">
        <div style="width: 36px; height: 36px; border-radius: 10px; background: #f0f2f5; display: flex; align-items: center; justify-content: center; color:var(--brand-blue); font-size: 15px; shrink-0;">
            <i class="fas fa-sliders-h"></i>
        </div>
        <div>
            <div style="font-family: 'Marcellus', serif; font-size: 15px; color:var(--brand-blue); font-weight: 600;">System Settings</div>
            <div style="font-size: 12px; color: #5a6678; margin-top: 2px;">School identity, sessions &amp; portal</div>
        </div>
    </a>
</div>

<!-- Bottom Section: Top Performers & Recent Activity -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 18px;">
    <!-- Top Performers Card -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
            <h3 style="margin: 0; font-family: 'Marcellus', serif; font-size: 1.15rem; color:var(--brand-blue);">Star Performers</h3>
            <a href="/manage/students" style="font-size: 12px; font-weight: 600; color:var(--brand-blue); text-decoration: none;">Registry &rarr;</a>
        </div>
        <?php if (empty($starStudents)): ?>
            <div style="padding: 30px 10px; text-align: center; color: #9aa3b0; font-size: 13px;">No active academic report data.</div>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 10px;">
                <?php foreach ($starStudents as $idx => $s): 
                    $sFullName = trim(($s->last_name ?? '') . ' ' . ($s->first_name ?? ''));
                ?>
                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px 12px; background: #f8f9fa; border-radius: 8px;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <span style="font-weight: 700; color: #CAA000; font-size: 13px;">#<?php echo $idx + 1; ?></span>
                            <div>
                                <div style="font-size: 13.5px; font-weight: 600; color:var(--brand-blue);"><?php echo htmlspecialchars($sFullName); ?></div>
                                <div style="font-size: 11.5px; color: #5a6678;"><?php echo htmlspecialchars($s->class_name ?? ''); ?></div>
                            </div>
                        </div>
                        <span style="font-size: 12px; font-weight: 700; color: #006808; background: #e8f5e9; padding: 3px 8px; border-radius: 6px;">
                            <?php echo round((float) $s->average, 1); ?>%
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Live Activity Logs -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
            <h3 style="margin: 0; font-family: 'Marcellus', serif; font-size: 1.15rem; color:var(--brand-blue);">Recent Activity</h3>
            <a href="/manage/reports" style="font-size: 12px; font-weight: 600; color:var(--brand-blue); text-decoration: none;">All Logs &rarr;</a>
        </div>
        <?php if (empty($recentIntel)): ?>
            <div style="padding: 30px 10px; text-align: center; color: #9aa3b0; font-size: 13px;">No recent activity logs.</div>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 10px;">
                <?php foreach ($recentIntel as $intel): 
                    $badgeBg = ($intel->user_type === 'Student') ? '#e8f5e9' : (($intel->user_type === 'Admin') ? '#e8eaf6' : '#fff8e1');
                    $badgeColor = ($intel->user_type === 'Student') ? '#006808' : (($intel->user_type === 'Admin') ? '#283593' : '#b78103');
                ?>
                    <div style="display: flex; gap: 10px; align-items: flex-start; padding: 10px 12px; border-bottom: 1px solid #f0f2f5;">
                        <span style="font-size: 10.5px; font-weight: 700; text-transform: uppercase; padding: 2px 7px; border-radius: 4px; background: <?php echo $badgeBg; ?>; color: <?php echo $badgeColor; ?>; shrink-0;">
                            <?php echo htmlspecialchars($intel->user_type); ?>
                        </span>
                        <div style="flex: 1; min-width: 0;">
                            <div style="font-size: 13px; color: #3a4250;"><?php echo htmlspecialchars($intel->action); ?></div>
                            <div style="font-size: 11px; color: #9aa3b0; margin-top: 2px;"><?php echo date('H:i, d M Y', strtotime($intel->created_at)); ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php render_footer(); ?>
