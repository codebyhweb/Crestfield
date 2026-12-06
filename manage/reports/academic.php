<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

$activeClass = $_GET['class'] ?? null;
$activeTerm = $_GET['term'] ?? activeTerm();

// Fetch Classes
$classes = getFilteredClasses();

// Academic Performance by Class
$query = "SELECT c.id, c.uuid, c.class_name, c.arm, AVG(sr.average_score) as class_avg, 
          COUNT(CASE WHEN sr.average_score >= 50 THEN 1 END) as pass_count,
          COUNT(CASE WHEN sr.average_score < 50 THEN 1 END) as fail_count
          FROM classes c 
          LEFT JOIN student_academic sa ON c.class_name = sa.current_class AND (c.arm = sa.arm OR sa.arm IS NULL)
          LEFT JOIN student_reports sr ON sa.student_id = sr.student_id
          GROUP BY c.id ORDER BY class_avg DESC";
$db->query($query);
$class_metrics = $db->resultSet() ?: [];

render_header("Academic Reports");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Academic Class Performance Rankings
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Class performance audits, terminal grade distributions, and class mastery standings.
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/manage/reports" class="inline-flex items-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-arrow-left text-xs"></i> Intelligence Hub
            </a>
            <a href="/manage/results" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-4 h-[40px] rounded-xl shadow transition-all">
                <i class="fas fa-file-alt text-xs text-[#FDC801]"></i> Result Registry
            </a>
        </div>
    </div>

    <!-- COHORT RANKINGS LIST -->
    <div class="space-y-3.5">
        <?php if (empty($class_metrics)): ?>
            <div class="card p-12 text-center">
                <i class="fas fa-graduation-cap text-4xl text-slate-200 mb-2 block"></i>
                <h4 class="text-sm font-bold text-slate-700 m-0 mb-1" style="font-family:'Marcellus',serif;">No Class Metrics Found</h4>
                <p class="text-xs text-slate-400 max-w-sm mx-auto mb-0">No classes registered or report scores compiled for this academic period.</p>
            </div>
        <?php else: ?>
            <?php foreach($class_metrics as $index => $m): 
                $total = (int)$m->pass_count + (int)$m->fail_count;
                $passRate = ($total > 0) ? round(($m->pass_count / $total) * 100) : 0;
                $meanScore = round((float)($m->class_avg ?? 0), 1);
                $tierBadge = ($meanScore >= 70) ? 'bg-emerald-50 text-[#006808] border-emerald-200' : (($meanScore >= 50) ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-rose-50 text-rose-700 border-rose-200');
                $tierLabel = ($meanScore >= 70) ? 'Distinction Tier' : (($meanScore >= 50) ? 'Standard Pass Tier' : 'Intervention Needed');
                $barColor = ($meanScore >= 70) ? 'bg-[#006808]' : (($meanScore >= 50) ? 'bg-brand-blue' : 'bg-rose-500');
            ?>
            <div class="card p-5 mb-0 hover:border-brand-blue transition-all flex flex-col md:flex-row items-center gap-5 shadow-sm">
                <!-- Rank & Average Badge -->
                <div class="w-20 h-20 rounded-2xl bg-slate-50 border border-slate-200 flex flex-col items-center justify-center shrink-0">
                    <span class="text-xs font-bold text-slate-400 font-mono">#<?php echo $index + 1; ?></span>
                    <span class="text-xl font-bold text-brand-blue font-mono leading-none my-0.5"><?php echo $meanScore; ?>%</span>
                    <span class="text-[9px] font-semibold text-slate-400 uppercase tracking-wider">Class Avg</span>
                </div>

                <!-- Class Title & Progress -->
                <div class="flex-grow min-w-0 w-full">
                    <div class="flex flex-wrap items-center gap-2 mb-1.5">
                        <h3 class="text-base font-bold text-slate-900 m-0" style="font-family:'Marcellus',serif;">
                            <?php echo htmlspecialchars($m->class_name . ($m->arm ? ' ' . $m->arm : '')); ?>
                        </h3>
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold border <?php echo $tierBadge; ?>">
                            <?php echo $tierLabel; ?>
                        </span>
                    </div>
                    <div class="flex items-center justify-between text-xs text-slate-500 mb-1.5 font-medium">
                        <span>Class Pass Rate: <strong class="text-slate-800"><?php echo $passRate; ?>%</strong></span>
                        <span><?php echo $total; ?> Graded Students</span>
                    </div>
                    <div class="h-2 w-full bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full <?php echo $barColor; ?> rounded-full transition-all duration-700" style="width: <?php echo min(100, $meanScore); ?>%"></div>
                    </div>
                </div>

                <!-- Passes & Fails Breakdown -->
                <div class="grid grid-cols-2 gap-4 text-center shrink-0 min-w-[140px] px-3 py-2 rounded-xl bg-slate-50 border border-slate-200">
                    <div>
                        <span class="text-sm font-bold text-[#006808] font-mono block leading-none"><?php echo (int)$m->pass_count; ?></span>
                        <span class="text-[10px] text-slate-400 font-semibold uppercase tracking-wider mt-1 block">Passes</span>
                    </div>
                    <div>
                        <span class="text-sm font-bold text-rose-600 font-mono block leading-none"><?php echo (int)$m->fail_count; ?></span>
                        <span class="text-[10px] text-slate-400 font-semibold uppercase tracking-wider mt-1 block">Fails</span>
                    </div>
                </div>

                <!-- Link to Scoresheet / Reports -->
                <div class="shrink-0">
                    <a href="<?php echo adminManageUrl('results/class-reports', (string) $m->uuid); ?>" class="w-10 h-10 rounded-xl bg-white border border-[#E6E8EC] text-brand-blue hover:bg-slate-50 hover:border-brand-blue inline-flex items-center justify-center transition-all shadow-xs" title="Open Class Report Cards">
                        <i class="fas fa-chevron-right text-xs"></i>
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

</div>

<?php render_footer(); ?>
