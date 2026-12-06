<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Institutional Teacher Rating Logic
// 1. Average student score under each teacher
// 2. Pass rate under each teacher
$db->query("SELECT st.id, CONCAT(st.first_name, ' ', st.last_name) as full_name, 
            AVG(r.total_score) as avg_student_score,
            COUNT(DISTINCT te.subject_id) as subjects_taught_count
            FROM staff st 
            JOIN timetable_entries te ON st.id = te.teacher_id 
            JOIN results r ON te.subject_id = r.subject_id
            GROUP BY st.id, st.first_name, st.last_name
            ORDER BY avg_student_score DESC");
$teacher_metrics = $db->resultSet();

render_header("Teacher Performance");
?>

<div class="space-y-8">
    <div class="flex items-center space-x-6">
        <a href="/manage/reports" class="w-10 h-10 bg-white border border-slate-100 rounded-15 flex items-center justify-center text-slate-400 hover:text-primary transition-all shadow-sm">
            <i data-lucide="arrow-left" class="w-5 h-5"></i>
        </a>
        <div>
            <h1 class="text-2xl font-medium text-slate-900">Teacher Performance</h1>
            <p class="text-[13px] text-slate-500">Benchmarking teacher effectiveness based on student outcomes.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        <?php foreach($teacher_metrics as $t): 
            $rating = round(($t->avg_student_score / 100) * 5, 1);
            $color = ($rating >= 4) ? 'primary' : (($rating >= 3) ? 'emerald' : 'amber');
        ?>
        <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm hover:border-primary/20 transition-all">
             <div class="flex justify-between items-start mb-6">
                <div class="w-14 h-14 bg-slate-50 rounded-2xl flex items-center justify-center text-slate-400 border border-slate-100">
                    <i data-lucide="user-check" class="w-7 h-7"></i>
                </div>
                <div class="text-right">
                    <div class="text-2xl font-medium text-slate-900"><?php echo $rating; ?></div>
                    <div class="text-[8px] font-medium text-slate-400 tracking-wider">Performance Index</div>
                </div>
             </div>

             <h4 class="text-lg font-medium text-slate-900 mb-1"><?php echo $t->full_name; ?></h4>
             <p class="text-[10px] font-medium text-slate-400 tracking-wider mb-6"><?php echo $t->subjects_taught_count; ?> Active Subjects</p>

             <div class="space-y-3">
                 <div>
                    <div class="flex justify-between items-end text-[9px] font-medium text-slate-500 mb-1.5">
                        <span>Student Mastery</span>
                        <span class="text-slate-900"><?php echo round($t->avg_student_score); ?>% Avg</span>
                    </div>
                    <div class="h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full rounded-full bg-<?php echo $color; ?>-500 transition-all" style="width: <?php echo $t->avg_student_score; ?>%"></div>
                    </div>
                 </div>
             </div>

             <div class="mt-6 pt-4 border-t border-slate-100 flex items-center justify-between">
                 <span class="text-[8px] font-medium tracking-wider text-slate-400">Rating</span>
                 <div class="flex space-x-0.5">
                    <?php for($i=1; $i<=5; $i++): ?>
                        <i data-lucide="star" class="w-3 h-3 <?php echo ($i <= $rating) ? "text-yellow-500 fill-yellow-500" : "text-slate-200"; ?>"></i>
                    <?php endfor; ?>
                 </div>
             </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<?php render_footer(); ?>
