<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/Wallet.php';
require_once '../layout.php';

// Auth Guard
if (!isset($_SESSION['student_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$sid = $_SESSION['student_id'];
$session = currentSessionName();

/*
 * RESULT-CHECK GATE
 * This page aggregates real marks (term averages and per-subject mastery), so it
 * must honour the same rule as the score sheet. ResultAccessGuard is the single
 * place that decides; in free mode it always returns granted.
 */
$wallet = new WalletService($db);
$guardTerms = [currentTermName()];
ResultAccessGuard::requireGranted(
    $wallet,
    (int) $sid,
    $guardTerms,
    (string) $session,
    '/student/academics/results',
    'A result-check card is required to view performance analytics.'
);

// 1. Term-by-term averages
$db->query("SELECT term, AVG(total_score) as avg_score, SUM(total_score) as total
            FROM results 
            WHERE student_id = :sid AND session = :sess AND status = 'Approved'
            GROUP BY term ORDER BY FIELD(term, 'First Term', 'Second Term', 'Third Term')");
$db->bind(':sid', $sid);
$db->bind(':sess', $session);
$term_stats = $db->resultSet() ?: [];

// 2. Subject mastery
$db->query("SELECT sub.subject_name, AVG(r.total_score) as subject_avg 
            FROM results r
            JOIN subjects sub ON r.subject_id = sub.id
            WHERE r.student_id = :sid AND r.session = :sess AND r.status = 'Approved'
            GROUP BY r.subject_id ORDER BY subject_avg DESC");
$db->bind(':sid', $sid);
$db->bind(':sess', $session);
$subject_mastery = $db->resultSet() ?: [];

// 3. Class standing (student_reports holds the computed ranking)
$term = currentTermName();
$db->query("SELECT sr.class_position, sr.average_score,
                   (SELECT COUNT(*) FROM student_reports x
                     WHERE x.class_id = sr.class_id AND x.term = sr.term AND x.session = sr.session) AS total_students
            FROM student_reports sr
            WHERE sr.student_id = :sid AND sr.term = :t AND sr.session = :s
            LIMIT 1");
$db->bind(':sid', $sid);
$db->bind(':t', $term);
$db->bind(':s', $session);
$class_position = $db->single() ?: null;

// Derived figures
$cumAvg = 0;
foreach ($term_stats as $ts) { $cumAvg += (float) $ts->avg_score; }
$cumAvg = count($term_stats) > 0 ? round($cumAvg / count($term_stats), 1) : 0.0;

$bestSubject = $subject_mastery[0] ?? null;
$worstSubject = count($subject_mastery) > 1 ? $subject_mastery[count($subject_mastery) - 1] : null;

render_student_header("Analytics");

$navLinks = ''
    . '<a href="/student/academics/results" class="px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-slate-50 no-underline">Score Sheets</a>'
    . '<a href="/student/academics/analytics" class="px-3.5 py-2 rounded-lg bg-brand-blue text-xs font-semibold text-white shadow-sm no-underline">Analytics</a>';
student_page_header('Mastery Analytics', 'Performance trends and subject-level mastery across assessments.', $navLinks);
?>

<!-- Metric cards -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-chart-line"></i></div>
        <div>
            <div class="stat-number" style="color:var(--brand-blue);"><?php echo $cumAvg; ?>%</div>
            <div class="stat-label">Cumulative Average</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-ranking-star"></i></div>
        <div>
            <div class="stat-number" style="color:#006808;">
                <?php echo $class_position && !empty($class_position->class_position) ? htmlspecialchars((string) $class_position->class_position, ENT_QUOTES, 'UTF-8') : '—'; ?>
            </div>
            <div class="stat-label">Class Position</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-trophy"></i></div>
        <div>
            <div class="stat-number" style="color:#006808; font-size:0.95rem;">
                <?php echo $bestSubject ? htmlspecialchars((string) $bestSubject->subject_name, ENT_QUOTES, 'UTF-8') : '—'; ?>
            </div>
            <div class="stat-label">Strongest Subject</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-lightbulb"></i></div>
        <div>
            <div class="stat-number" style="color:#b45309; font-size:0.95rem;">
                <?php echo $worstSubject ? htmlspecialchars((string) $worstSubject->subject_name, ENT_QUOTES, 'UTF-8') : '—'; ?>
            </div>
            <div class="stat-label">Needs Attention</div>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-4 gap-6 items-start">

    <!-- Sidebar -->
    <div class="lg:col-span-1 space-y-6">
        <div class="card m-0">
            <h3 class="m-0 mb-3">Class Standing</h3>
            <?php if ($class_position): ?>
                <p class="m-0 font-serif text-3xl" style="color:var(--brand-blue);">
                    <?php echo htmlspecialchars((string) ($class_position->class_position ?: '—'), ENT_QUOTES, 'UTF-8'); ?>
                </p>
                <p class="m-0 mt-1 text-xs text-[#9aa3b0]">
                    of <?php echo (int) ($class_position->total_students ?? 0); ?> student(s) &middot;
                    <?php echo number_format((float) ($class_position->average_score ?? 0), 1); ?>% average
                </p>
            <?php else: ?>
                <p class="m-0 text-[13px] text-[#9aa3b0]">Rankings are published after the class results are computed.</p>
            <?php endif; ?>
        </div>

        <div class="card m-0">
            <h3 class="m-0 mb-3">Highest</h3>
            <?php if ($bestSubject): ?>
                <div class="flex items-center justify-between text-[13px]">
                    <span class="text-[#5a6678]"><?php echo htmlspecialchars((string) $bestSubject->subject_name, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="font-semibold" style="color:#006808;"><?php echo round((float) $bestSubject->subject_avg); ?>%</span>
                </div>
            <?php else: ?>
                <p class="m-0 text-[13px] text-[#9aa3b0]">No graded subjects yet.</p>
            <?php endif; ?>
        </div>

        <div class="card m-0">
            <h3 class="m-0 mb-3">Focus Area</h3>
            <?php if ($worstSubject): ?>
                <div class="flex items-center justify-between text-[13px] mb-2">
                    <span class="text-[#5a6678]"><?php echo htmlspecialchars((string) $worstSubject->subject_name, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="font-semibold" style="color:#b45309;"><?php echo round((float) $worstSubject->subject_avg); ?>%</span>
                </div>
                <p class="m-0 text-[12.5px] leading-relaxed text-[#9aa3b0]">
                    Extra practice here would raise your overall average the most.
                </p>
            <?php else: ?>
                <p class="m-0 text-[13px] text-[#9aa3b0]">Not enough subjects to compare.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Charts + mastery -->
    <div class="lg:col-span-3 space-y-6">

        <div class="card m-0">
            <div class="flex items-center justify-between mb-5">
                <h3 class="m-0">Progress Across Terms</h3>
                <span class="text-[11px] text-[#9aa3b0]"><?php echo htmlspecialchars($session, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>

            <?php if (empty($term_stats)): ?>
                <?php echo student_empty_state('fa-chart-simple', 'No approved results have been published yet.'); ?>
            <?php else: ?>
                <div class="flex items-end justify-around gap-4 h-56 border-b border-[#E6E8EC] pb-3">
                    <?php foreach ($term_stats as $ts): ?>
                        <?php $height = min(100, max(2, (float) $ts->avg_score)); ?>
                        <div class="flex-1 flex flex-col items-center justify-end h-full group">
                            <span class="text-[11px] font-serif font-bold mb-1.5" style="color:var(--brand-blue);">
                                <?php echo round((float) $ts->avg_score); ?>%
                            </span>
                            <div class="w-full max-w-[54px] rounded-t-lg transition-all duration-500"
                                 style="height: <?php echo $height; ?>%; background:var(--brand-blue); opacity:.85;"></div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="flex items-start justify-around gap-4 pt-2">
                    <?php foreach ($term_stats as $ts): ?>
                        <div class="flex-1 text-center text-[11px] font-semibold text-[#5a6678]">
                            <?php echo htmlspecialchars((string) $ts->term, ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card m-0">
            <div class="flex items-center justify-between mb-4">
                <h3 class="m-0">Subject Mastery</h3>
                <span class="text-[11px] text-[#9aa3b0]"><?php echo count($subject_mastery); ?> subject<?php echo count($subject_mastery) === 1 ? '' : 's'; ?></span>
            </div>

            <?php if (empty($subject_mastery)): ?>
                <?php echo student_empty_state('fa-book-open', 'No subject results have been recorded yet.'); ?>
            <?php else: ?>
                <div class="space-y-3.5">
                    <?php foreach ($subject_mastery as $sm): ?>
                        <?php
                        $avg = (float) $sm->subject_avg;
                        $barColor = $avg >= 70 ? '#006808' : ($avg >= 50 ? '#0369a1' : ($avg >= 40 ? '#b45309' : '#dc2626'));
                        ?>
                        <div>
                            <div class="flex items-center justify-between text-xs mb-1.5">
                                <span class="text-[#3a4250] font-medium"><?php echo htmlspecialchars((string) $sm->subject_name, ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="font-semibold" style="color:<?php echo $barColor; ?>;"><?php echo round($avg); ?>%</span>
                            </div>
                            <div class="h-1.5 w-full rounded-full bg-[#eef1f5] overflow-hidden">
                                <div class="h-full rounded-full" style="width: <?php echo min(100, $avg); ?>%; background:<?php echo $barColor; ?>;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php render_student_footer(); ?>
