<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['student_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$sid = $_SESSION['student_id'];
$classId = $_SESSION['class_id'];
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
$active_day = $_GET['day'] ?? date('l');
if(!in_array($active_day, $days)) $active_day = 'Monday';

// 1. Fetch Weekly Schedule (Grouped by Day)
require_once __DIR__ . '/../../core/Students.php';
$schedule_raw = student_timetable_rows($db, (int) $classId, currentSessionName(), currentTermName());
$schedule = [];
foreach($schedule_raw as $s) {
    $schedule[$s->day_of_week][] = $s;
}

render_student_header("Timetable");
?>

<?php
$dayLinks = '';
foreach ($days as $d) {
    $active = ($active_day === $d);
    $dayLinks .= '<a href="?day=' . urlencode($d) . '" class="px-3.5 py-2 rounded-lg text-xs font-semibold no-underline transition-all '
        . ($active ? 'bg-brand-blue text-white shadow-sm' : 'bg-white border border-[#E6E8EC] text-[#3a4250] hover:bg-slate-50')
        . '">' . htmlspecialchars($d, ENT_QUOTES, 'UTF-8') . '</a>';
}
student_page_header(
    'Teaching Timetable',
    'Weekly learning matrix — period allocations and classroom rota.',
    $dayLinks
);
?>

<div class="grid grid-cols-1 lg:grid-cols-4 gap-6">

    <!-- Day summary -->
    <div class="lg:col-span-1 space-y-6">
        <div class="card m-0 text-center">
            <p class="m-0 mb-2 text-[11px] font-semibold uppercase tracking-wider text-[#9aa3b0]"><?php echo htmlspecialchars($active_day, ENT_QUOTES, 'UTF-8'); ?> Overview</p>
            <h3 class="m-0 font-serif text-3xl" style="color:var(--brand-blue);"><?php echo count($schedule[$active_day] ?? []); ?></h3>
            <p class="m-0 mt-1 text-xs text-[#9aa3b0]">Periods scheduled</p>
        </div>

        <div class="card m-0">
            <h3 class="m-0 mb-3">Classroom Notes</h3>
            <ul class="m-0 p-0 list-none space-y-3">
                <li class="flex items-start gap-2.5 text-[13px] text-[#5a6678]">
                    <i class="fas fa-circle-info text-xs mt-0.5 shrink-0" style="color:var(--brand-blue);"></i>
                    <span>Be present at least 5 minutes before each period starts.</span>
                </li>
                <li class="flex items-start gap-2.5 text-[13px] text-[#5a6678]">
                    <i class="fas fa-circle-info text-xs mt-0.5 shrink-0" style="color:var(--brand-blue);"></i>
                    <span>Prepare materials in advance as listed under Assignments.</span>
                </li>
            </ul>
        </div>
    </div>

    <!-- Schedule -->
    <div class="lg:col-span-3 space-y-4">
        <?php if(empty($schedule[$active_day])): ?>
            <div class="card m-0">
                <?php echo student_empty_state('fa-calendar-xmark', 'No learning sessions scheduled for ' . $active_day . '.'); ?>
            </div>
        <?php endif; ?>

        <?php foreach($schedule[$active_day] ?? [] as $row):
            $isNow = (date('l') == $active_day && time() >= strtotime((string)$row->start_time) && time() <= strtotime((string)$row->end_time));
            $teacher = trim((string)($row->teacher_first ?? '') . ' ' . (string)($row->teacher_last ?? ''));
        ?>
        <div class="bg-white rounded-2xl border p-4 md:p-5 flex flex-col md:flex-row md:items-center justify-between gap-4 transition-all hover:shadow-sm"
             style="border-color: <?php echo $isNow ? 'var(--brand-blue)' : 'var(--brand-border)'; ?>;">
            <div class="flex items-center gap-4 min-w-0">
                <div class="px-4 py-2.5 rounded-xl text-center shrink-0 <?php echo $isNow ? 'bg-brand-blue text-white' : 'bg-[#eef2f7] text-[#3a4250]'; ?>">
                    <div class="text-sm font-bold leading-none"><?php echo date('H:i', strtotime((string)$row->start_time)); ?></div>
                    <div class="text-[10px] mt-1 opacity-70"><?php echo date('H:i', strtotime((string)$row->end_time)); ?></div>
                </div>
                <div class="min-w-0">
                    <h4 class="m-0 text-[15px] font-bold truncate" style="color:var(--brand-blue);"><?php echo htmlspecialchars($row->subject_name, ENT_QUOTES, 'UTF-8'); ?></h4>
                    <p class="m-0 mt-1 text-xs text-[#5a6678] truncate">
                        Educator: <?php echo $teacher !== '' ? htmlspecialchars($teacher, ENT_QUOTES, 'UTF-8') : '<span class="text-[#9aa3b0]">Not assigned</span>'; ?>
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-3 shrink-0">
                <div class="text-right">
                    <span class="block text-[10px] font-semibold uppercase tracking-wide text-[#9aa3b0]">Duration</span>
                    <span class="text-sm font-semibold text-[#3a4250]"><?php echo (int) round((strtotime((string)$row->end_time) - strtotime((string)$row->start_time)) / 60); ?> mins</span>
                </div>
                <?php if($isNow): ?>
                    <span class="pill pill-green">Now</span>
                <?php endif; ?>
                <a href="/student/academics/session/<?php echo rawurlencode(rowUuid($db, 'timetable_entries', (int) $row->id)); ?>"
                   class="inline-flex items-center justify-center w-9 h-9 rounded-lg bg-[#eef2f7] text-[#5a6678] hover:bg-brand-blue hover:text-white transition-colors no-underline">
                    <i class="fas fa-arrow-right text-xs"></i>
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

</div>

<?php render_student_footer(); ?>
