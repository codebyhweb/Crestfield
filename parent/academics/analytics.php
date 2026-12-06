<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/Wallet.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['parent_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$pid = $_SESSION['parent_id'];
$sid = parentChildId($db);

if(!$sid) { header("Location: ../dashboard"); exit(); }

/*
 * RESULT-CHECK GATE
 * Performance analytics are derived from real marks (term averages, subject
 * mastery), so they must honour the same rule as the term sheet. In free mode
 * ResultAccessGuard returns granted immediately.
 */
$wallet = new WalletService($db);
ResultAccessGuard::requireGranted(
    $wallet,
    (int) $sid,
    [currentTermName()],
    (string) currentSessionName(),
    parentChildUrl($db, $sid, 'results'),
    'A result-check card is required to view performance analytics.'
);

// 1. Verify Parentship & Fetch Student Bio
$db->query("SELECT s.*, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS full_name, sa.class_id, c.class_name 
            FROM parent_student ps
            JOIN students s ON ps.student_id = s.id
            JOIN student_academic sa ON s.id = sa.student_id
            JOIN classes c ON sa.class_id = c.id
            WHERE ps.parent_id = :pid AND s.id = :sid");
$db->bind(':pid', $pid);
$db->bind(':sid', $sid);
$student = $db->single();

if(!$student) { header("Location: ../dashboard"); exit(); }

$session = currentSessionName();

// 2. Fetch Performance Trends (Verified Only)
$db->query("SELECT term, AVG(total_score) as avg_score, SUM(total_score) as total
            FROM results 
            WHERE student_id = :sid AND session = :sess AND status = 'Approved'
            GROUP BY term ORDER BY FIELD(term, 'First Term', 'Second Term', 'Third Term')");
$db->bind(':sid', $sid);
$db->bind(':sess', $session);
$trends = $db->resultSet();

// 3. Subject averages (best and weakest)
$db->query("SELECT sub.subject_name, AVG(r.total_score) as subject_avg 
            FROM results r
            JOIN subjects sub ON r.subject_id = sub.id
            WHERE r.student_id = :sid AND r.session = :sess AND r.status = 'Approved'
            GROUP BY r.subject_id ORDER BY subject_avg DESC");
$db->bind(':sid', $sid);
$db->bind(':sess', $session);
$mastery = $db->resultSet();

$peak = !empty($mastery) ? $mastery[0] : null;
$valley = !empty($mastery) ? end($mastery) : null;

render_parent_header("Performance: " . $student->full_name);
?>

    
<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="<?php echo parentChildUrl($db, $sid); ?>" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Child Overview
    </a>
</nav>

<?php parent_page_header('Performance Analytics', 'Subject-level averages across this child\'s assessments.'); ?>

<!-- Best / weakest subject -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-5 mb-5">
    <div class="card m-0">
        <div class="flex items-center gap-2 mb-2">
            <span class="pill pill-green"><i class="fas fa-arrow-trend-up text-[10px]"></i> Strongest</span>
        </div>
        <h3 class="m-0 text-lg font-bold text-[#3a4250]"><?php echo htmlspecialchars((string) ($peak->subject_name ?? 'Not available'), ENT_QUOTES, 'UTF-8'); ?></h3>
        <p class="m-0 mt-1 text-[13px] text-[#9aa3b0]">
            Average <strong class="text-[#3a4250]"><?php echo round((float) ($peak->subject_avg ?? 0)); ?>%</strong>
        </p>
    </div>

    <div class="card m-0">
        <div class="flex items-center gap-2 mb-2">
            <span class="pill pill-amber"><i class="fas fa-arrow-trend-down text-[10px]"></i> Needs work</span>
        </div>
        <h3 class="m-0 text-lg font-bold text-[#3a4250]"><?php echo htmlspecialchars((string) (($valley && $valley != $peak) ? $valley->subject_name : 'Not available'), ENT_QUOTES, 'UTF-8'); ?></h3>
        <p class="m-0 mt-1 text-[13px] text-[#9aa3b0]">
            Average <strong class="text-[#3a4250]"><?php echo round((float) ($valley->subject_avg ?? 0)); ?>%</strong>
        </p>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">

    <!-- Subject averages -->
    <div class="lg:col-span-2">
        <div class="card m-0">
            <h3 class="m-0 mb-4 pb-3 border-b border-brand-border text-[13px] font-semibold text-brand-blue">Subject Averages</h3>

            <?php if (empty($mastery)): ?>
                <?php echo parent_empty_state('fa-chart-simple', 'No verified results for this term yet.'); ?>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($mastery as $m):
                        $avg = (float) $m->subject_avg;
                        $bar = $avg >= 70 ? '#1F8A5B' : ($avg >= 50 ? '#3B82F6' : '#DC3545');
                    ?>
                        <div>
                            <div class="flex items-center justify-between gap-3 mb-1.5">
                                <span class="text-[13px] font-semibold text-[#3a4250]"><?php echo htmlspecialchars((string) $m->subject_name, ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="text-[13px] font-bold text-[#3a4250]"><?php echo round($avg); ?>%</span>
                            </div>
                            <div class="w-full h-2 rounded-full bg-[#eef0f3] overflow-hidden">
                                <div class="h-full rounded-full" style="width:<?php echo max(0, min(100, $avg)); ?>%; background:<?php echo $bar; ?>;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Term trend -->
    <aside>
        <div class="card m-0">
            <h3 class="m-0 mb-4 pb-3 border-b border-brand-border text-[13px] font-semibold text-brand-blue">Term Trend</h3>

            <?php if (empty($trends)): ?>
                <?php echo parent_empty_state('fa-chart-line', 'Trend appears once more terms are published.'); ?>
            <?php else: ?>
                <div class="flex items-end justify-between gap-2 h-40">
                    <?php foreach ($trends as $t): ?>
                        <div class="flex flex-col items-center justify-end h-full flex-1" title="<?php echo round((float) $t->avg_score, 1); ?>%">
                            <span class="text-[11px] font-semibold text-[#5a6678] mb-1"><?php echo round((float) $t->avg_score); ?></span>
                            <div class="w-full rounded-t-lg bg-brand-blue/70" style="height:<?php echo max(2, min(100, (float) $t->avg_score)); ?>%"></div>
                            <span class="text-[11px] text-[#9aa3b0] mt-2 whitespace-nowrap"><?php echo htmlspecialchars(str_replace(' Term', '', (string) $t->term), ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </aside>
</div>

<?php render_parent_footer(); ?>
