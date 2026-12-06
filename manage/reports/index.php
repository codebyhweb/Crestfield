<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// 1. Financial Analytics
$db->query("SELECT SUM(total_due) as total_expected, SUM(amount_paid) as total_collected, SUM(balance) as total_debt FROM student_fees_ledger");
$finance = $db->single();

$totalExpected = (float)($finance->total_expected ?? 0);
$totalCollected = (float)($finance->total_collected ?? 0);
$totalDebt = (float)($finance->total_debt ?? 0);

// 2. Academic Analytics (Pass vs Fail) - Assume 50 is Pass
$db->query("SELECT 
            SUM(CASE WHEN average_score >= 50 THEN 1 ELSE 0 END) as pass_count,
            SUM(CASE WHEN average_score < 50 THEN 1 ELSE 0 END) as fail_count,
            AVG(average_score) as global_avg
            FROM student_reports");
$academic = $db->single();

$passCount = (int)($academic->pass_count ?? 0);
$failCount = (int)($academic->fail_count ?? 0);
$totalScored = $passCount + $failCount;
$passRate = ($totalScored > 0) ? round(($passCount / $totalScored) * 100) : 0;
$globalAvg = round((float)($academic->global_avg ?? 0), 1);

// 3. Attendance Global Stats
$db->query("SELECT AVG(attendance_percentage) as global_attendance FROM student_reports");
$attendance = $db->single();
$globalAttendance = round((float)($attendance->global_attendance ?? 0));

// 4. Defaulters Count
$db->query("SELECT COUNT(*) as def_count FROM student_fees_ledger WHERE balance > 0");
$defaulters = $db->single();
$defCount = (int)($defaulters->def_count ?? 0);

// 5. Elite Performers
$db->query("SELECT sr.*, s.first_name, s.last_name, s.admission_no, c.class_name, c.arm 
            FROM student_reports sr 
            JOIN students s ON sr.student_id = s.id 
            JOIN student_academic sa ON s.id = sa.student_id
            JOIN classes c ON sa.current_class = c.class_name AND (sa.arm = c.arm OR sa.arm IS NULL)
            ORDER BY sr.average_score DESC LIMIT 5");
$elites = $db->resultSet() ?: [];

// 6. Subject difficulty
$db->query("SELECT s.subject_name, AVG(r.total_score) as avg_sub_score 
            FROM results r 
            JOIN subjects s ON r.subject_id = s.id 
            GROUP BY s.id ORDER BY avg_sub_score ASC LIMIT 5");
$difficulty = $db->resultSet() ?: [];

render_header("Institutional Intelligence");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Intelligence &amp; Analytics Hub
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Cross-module operational telemetry, academic outcomes, and financial audit intelligence.
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/manage/reports/academic" class="inline-flex items-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-graduation-cap text-xs"></i> Academic Trends
            </a>
            <a href="/manage/reports/finance" class="inline-flex items-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-file-invoice-dollar text-xs"></i> Financial Audits
            </a>
            <button onclick="window.print()" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-4 h-[40px] rounded-xl shadow transition-all cursor-pointer">
                <i class="fas fa-print text-xs text-[#FDC801]"></i> Print Report
            </button>
        </div>
    </div>

    <!-- STAT METRIC CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-trophy"></i></div>
            <div>
                <div class="stat-number" style="color:#006808; font-size:1.4rem;"><?php echo $passRate; ?>%</div>
                <div class="stat-label">Global Pass Rate</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-calendar-check"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.4rem;"><?php echo $globalAttendance; ?>%</div>
                <div class="stat-label">Mean Attendance</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-rose-50 text-rose-600"><i class="fas fa-user-times"></i></div>
            <div>
                <div class="stat-number" style="color:#dc2626; font-size:1.4rem;"><?php echo number_format($defCount); ?></div>
                <div class="stat-label">Fee Defaulters</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-coins"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.4rem;">₦<?php echo number_format($totalCollected, 0); ?></div>
                <div class="stat-label">Treasury Inflow</div>
            </div>
        </div>
    </div>

    <!-- CHARTS LAYER -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        
        <!-- Treasury Flow Chart (8 cols) -->
        <div class="lg:col-span-8 card p-5 shadow-sm mb-0">
            <div class="flex items-center justify-between pb-3 mb-4 border-b border-slate-100">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 m-0" style="font-family:'Marcellus',serif;">Treasury Inflow vs Outstanding Liability</h3>
                    <p class="text-xs text-slate-400 m-0">Live comparison of realized collections versus pending arrears</p>
                </div>
                <span class="pill pill-info font-mono">2026/2027</span>
            </div>
            <div class="h-[250px]">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>

        <!-- Academic Performance Doughnut (4 cols) -->
        <div class="lg:col-span-4 card p-5 shadow-sm mb-0">
            <div class="flex items-center justify-between pb-3 mb-4 border-b border-slate-100">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 m-0" style="font-family:'Marcellus',serif;">
                    Terminal Pass / Fail Ratio
                </h3>
                <span class="text-xs font-semibold text-emerald-700 font-mono"><?php echo $globalAvg; ?>% Avg</span>
            </div>
            <div class="h-[180px] flex items-center justify-center">
                <canvas id="academicChart"></canvas>
            </div>
            <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs font-semibold">
                <span class="text-emerald-700 flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-[#006808]"></span> Pass: <?php echo $passCount; ?></span>
                <span class="text-rose-600 flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span> Fail: <?php echo $failCount; ?></span>
            </div>
        </div>

    </div>

    <!-- PERFORMANCE RANKINGS (2 COLUMNS) -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-6">
        
        <!-- Highest Academic Performers -->
        <div class="card p-0 overflow-hidden shadow-sm mb-0">
            <div class="px-5 py-3.5 bg-slate-50 border-b border-[#E6E8EC] flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="w-7 h-7 rounded-lg bg-amber-100 text-amber-800 flex items-center justify-center text-xs font-bold">
                        <i class="fas fa-medal"></i>
                    </span>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 m-0" style="font-family:'Marcellus',serif;">
                        Top Academic Achievers
                    </h3>
                </div>
                <span class="text-[11px] font-semibold text-slate-400">Terminal Averages</span>
            </div>

            <div class="p-4 space-y-2.5">
                <?php if (empty($elites)): ?>
                    <div class="py-8 text-center text-xs text-slate-400">
                        No report scores compiled for this session yet.
                    </div>
                <?php else: ?>
                    <?php foreach($elites as $index => $e): 
                        $studentName = trim($e->first_name . ' ' . $e->last_name);
                        $badgeBg = match($index) {
                            0 => 'bg-amber-100 text-amber-900 border-amber-300',
                            1 => 'bg-slate-200 text-slate-800 border-slate-300',
                            2 => 'bg-amber-50 text-amber-800 border-amber-200',
                            default => 'bg-slate-100 text-slate-600 border-slate-200'
                        };
                    ?>
                    <div class="p-3 rounded-xl border border-slate-200 bg-white hover:border-brand-blue transition-all flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="w-7 h-7 rounded-lg flex items-center justify-center font-bold text-xs border shrink-0 <?php echo $badgeBg; ?>">
                                #<?php echo $index + 1; ?>
                            </span>
                            <div class="min-w-0">
                                <h4 class="text-xs font-bold text-slate-900 m-0 truncate"><?php echo htmlspecialchars($studentName); ?></h4>
                                <p class="text-[11px] text-slate-400 font-mono m-0 mt-0.5">
                                    <?php echo htmlspecialchars($e->class_name . ($e->arm ? ' ' . $e->arm : '')); ?> &middot; <?php echo htmlspecialchars($e->admission_no ?: 'STU'); ?>
                                </p>
                            </div>
                        </div>
                        <div class="text-right shrink-0">
                            <span class="text-sm font-bold text-[#006808] font-mono"><?php echo round($e->average_score, 1); ?>%</span>
                            <span class="text-[10px] text-slate-400 block font-semibold">Average</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Curriculum Difficulty Watchlist -->
        <div class="card p-0 overflow-hidden shadow-sm mb-0">
            <div class="px-5 py-3.5 bg-slate-50 border-b border-[#E6E8EC] flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="w-7 h-7 rounded-lg bg-rose-100 text-rose-800 flex items-center justify-center text-xs font-bold">
                        <i class="fas fa-exclamation-circle"></i>
                    </span>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 m-0" style="font-family:'Marcellus',serif;">
                        Curriculum Intervention Radar
                    </h3>
                </div>
                <span class="text-[11px] font-semibold text-rose-600">Lowest Mean Scores</span>
            </div>

            <div class="p-4 space-y-3.5">
                <?php if (empty($difficulty)): ?>
                    <div class="py-8 text-center text-xs text-slate-400">
                        No subject examination records compiled yet.
                    </div>
                <?php else: ?>
                    <?php foreach($difficulty as $d): 
                        $score = round((float)$d->avg_sub_score, 1);
                        $barColor = ($score < 50) ? 'bg-rose-500' : 'bg-amber-500';
                    ?>
                    <div class="space-y-1">
                        <div class="flex items-center justify-between text-xs font-semibold">
                            <span class="text-slate-800"><?php echo htmlspecialchars($d->subject_name); ?></span>
                            <span class="<?php echo ($score < 50) ? 'text-rose-600' : 'text-slate-700'; ?> font-mono"><?php echo $score; ?>% Mean</span>
                        </div>
                        <div class="h-2 w-full bg-slate-100 rounded-full overflow-hidden">
                            <div class="h-full <?php echo $barColor; ?> rounded-full transition-all duration-700" style="width: <?php echo min(100, $score); ?>%"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <p class="text-[11px] text-slate-400 m-0 pt-2 text-center">
                        <i class="fas fa-info-circle text-amber-500 mr-1"></i> Subjects registering below 50% average warrant curriculum adjustment.
                    </p>
                <?php endif; ?>
            </div>
        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    Chart.defaults.font.family = 'Jost, sans-serif';

    // Revenue Chart
    const revCtx = document.getElementById('revenueChart').getContext('2d');
    new Chart(revCtx, {
        type: 'bar',
        data: {
            labels: ['Total Expected', 'Collected Inflow', 'Pending Liability'],
            datasets: [{
                label: 'NGN',
                data: [<?php echo $totalExpected; ?>, <?php echo $totalCollected; ?>, <?php echo $totalDebt; ?>],
                backgroundColor: ['var(--brand-blue)', '#006808', '#dc2626'],
                borderRadius: 8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: function(ctx) { return ' ₦' + Number(ctx.raw).toLocaleString(); }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: '#f1f5f9' },
                    ticks: {
                        callback: function(val) { return '₦' + (val >= 1000000 ? (val/1000000).toFixed(1) + 'M' : (val >= 1000 ? (val/1000).toFixed(0) + 'K' : val)); },
                        font: { size: 10, weight: 'bold' }
                    }
                },
                x: { grid: { display: false }, ticks: { font: { size: 11, weight: 'bold' }, color: '#334155' } }
            }
        }
    });

    // Academic Doughnut
    const acaCtx = document.getElementById('academicChart').getContext('2d');
    new Chart(acaCtx, {
        type: 'doughnut',
        data: {
            labels: ['Pass (>=50%)', 'Fail (<50%)'],
            datasets: [{
                data: [<?php echo $passCount; ?>, <?php echo $failCount; ?>],
                backgroundColor: ['#006808', '#dc2626'],
                borderWidth: 0,
                hoverOffset: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '72%',
            plugins: {
                legend: { display: false }
            }
        }
    });
</script>

<?php render_footer(); ?>
