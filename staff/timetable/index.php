<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$db = new Database();
$staff_id = $_SESSION['staff_id'];
$today = date('l');

// 1. Fetch Today's Specific Rota
$db->query("SELECT te.*, s.subject_name, c.class_name, c.arm, ts.start_time, ts.end_time, ts.period_no, ts.label AS slot_name
            FROM timetable_entries te 
            JOIN subjects s ON te.subject_id = s.id 
            JOIN timetable_slots ts ON te.slot_id = ts.id 
            LEFT JOIN timetable_configs tc ON ts.config_id = tc.id 
            LEFT JOIN classes c ON tc.class_id = c.id 
            WHERE te.teacher_id = :sid AND te.day_of_week = :day 
            ORDER BY ts.start_time ASC");
$db->bind(':sid', $staff_id);
$db->bind(':day', $today);
$today_rota = $db->resultSet() ?: [];

// 2. Fetch Weekly Master Grid
$db->query("SELECT te.*, s.subject_name, c.class_name, c.arm, ts.start_time, ts.end_time, ts.period_no, ts.label AS slot_name
            FROM timetable_entries te 
            JOIN subjects s ON te.subject_id = s.id 
            JOIN timetable_slots ts ON te.slot_id = ts.id 
            LEFT JOIN timetable_configs tc ON ts.config_id = tc.id 
            LEFT JOIN classes c ON tc.class_id = c.id 
            WHERE te.teacher_id = :sid 
            ORDER BY ts.start_time ASC");
$db->bind(':sid', $staff_id);
$weekly_raw = $db->resultSet() ?: [];

$grid = [];
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
foreach($days as $d) { 
    $grid[$d] = []; 
}
foreach($weekly_raw as $w) { 
    if (isset($grid[$w->day_of_week])) {
        $grid[$w->day_of_week][] = $w; 
    }
}

// 3. Fetch Distinct Slots
$db->query("SELECT * FROM timetable_slots ORDER BY start_time ASC");
$slots = $db->resultSet() ?: [];

render_header("Timetable");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Teaching Timetable</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Instructional schedule, period allocations, and rooms used.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <div class="inline-flex rounded-xl p-1 bg-slate-100 border border-slate-200">
                <button type="button" onclick="switchView('daily')" id="btn-daily" class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all bg-white text-brand-blue shadow-sm cursor-pointer">
                    <i class="fas fa-calendar-day mr-1"></i> Today
                </button>
                <button type="button" onclick="switchView('weekly')" id="btn-weekly" class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-800 cursor-pointer">
                    <i class="fas fa-calendar-week mr-1"></i> Weekly Grid
                </button>
            </div>
        </div>
    </div>

    <!-- DAILY VIEW -->
    <div id="view-daily" class="space-y-6">
        <div class="flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">
                Today's Instructional Rota &mdash; <span class="text-brand-blue"><?php echo date('l, d F Y'); ?></span>
            </h3>
            <span class="pill pill-info"><?php echo count($today_rota); ?> Sessions</span>
        </div>

        <?php if (empty($today_rota)): ?>
            <div class="card p-12 text-center">
                <div class="w-16 h-16 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center text-2xl mx-auto mb-4">
                    <i class="fas fa-mug-hot"></i>
                </div>
                <h3 class="text-base font-bold text-slate-800 mb-1" style="font-family:'Marcellus',serif;">No Scheduled Classes Today</h3>
                <p class="text-xs text-slate-400 max-w-md mx-auto">
                    You have no scheduled teaching periods for today. Take time for lesson preparation, continuous assessment grading, or administrative updates.
                </p>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php foreach($today_rota as $r): ?>
                <?php 
                    $slotLabel = $r->slot_name ?? ($r->label ?? 'Period');
                    $classDisplay = ($r->class_name ?? 'Class') . (!empty($r->arm) ? ' ' . $r->arm : '');
                ?>
                <div class="card p-5 flex flex-col justify-between hover:border-brand-blue/30 hover:shadow-md transition-all">
                    <div>
                        <div class="flex justify-between items-start mb-4">
                            <span class="pill pill-info"><?php echo htmlspecialchars($slotLabel); ?></span>
                            <div class="w-8 h-8 rounded-lg bg-slate-100 text-slate-500 flex items-center justify-center text-xs">
                                <i class="fas fa-clock"></i>
                            </div>
                        </div>

                        <div class="text-xs font-bold text-brand-blue mb-1">
                            <?php echo date('h:i A', strtotime($r->start_time)); ?> &ndash; <?php echo date('h:i A', strtotime($r->end_time)); ?>
                        </div>

                        <h4 class="text-base font-bold text-slate-800 m-0 mb-1" style="font-family:'Marcellus',serif;">
                            <?php echo htmlspecialchars($r->subject_name); ?>
                        </h4>
                        <p class="text-xs text-slate-500 m-0">
                            Class: <strong class="text-slate-700"><?php echo htmlspecialchars($classDisplay); ?></strong>
                        </p>
                    </div>

                    <div class="pt-4 mt-4 border-t border-slate-100 flex items-center gap-2">
                        <?php if (!empty($r->class_name)): ?>
                            <a href="/staff/academics/class/view/<?php echo rawurlencode(classUuid($db, resolveClassId($db, (string) ($r->class_name ?? '')))); ?>" class="flex-1 py-2 px-3 rounded-xl bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold flex items-center justify-center gap-1.5 shadow transition-all">
                                <span>Open Roster</span>
                                <i class="fas fa-arrow-right text-[11.5px]"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- WEEKLY GRID VIEW -->
    <div id="view-weekly" class="hidden">
        <div class="card p-0 overflow-hidden mb-0">
            <div class="p-4 border-b border-[#E6E8EC] flex items-center justify-between">
                <h3 class="text-base font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">
                    Weekly Master Rota
                </h3>
                <span class="text-xs text-slate-500 font-medium">Monday through Friday</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr>
                            <th class="w-36">Timeline</th>
                            <?php foreach($days as $day): ?>
                                <th><?php echo $day; ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($slots)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-12 text-slate-400">
                                    <i class="fas fa-calendar-times text-2xl text-slate-300 mb-2 block"></i>
                                    No timetable slots established in the system settings.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach($slots as $slot): ?>
                            <?php $slotTitle = $slot->slot_name ?? ($slot->label ?? 'Period'); ?>
                            <tr>
                                <td class="bg-slate-50/50">
                                    <span class="text-xs font-bold text-brand-blue block"><?php echo htmlspecialchars($slotTitle); ?></span>
                                    <span class="text-[11px] text-slate-400 font-mono"><?php echo date('h:i A', strtotime($slot->start_time)); ?></span>
                                </td>
                                <?php foreach($days as $day): ?>
                                <?php 
                                    $entry = null;
                                    foreach($grid[$day] as $ge) { 
                                        if ($ge->slot_id == $slot->id) {
                                            $entry = $ge;
                                            break;
                                        }
                                    }
                                ?>
                                <td>
                                    <?php if ($entry): ?>
                                        <div class="p-2.5 rounded-xl bg-blue-50 border border-blue-200">
                                            <div class="text-xs font-bold text-blue-900 truncate"><?php echo htmlspecialchars($entry->subject_name); ?></div>
                                            <div class="text-[11px] text-brand-blue font-medium truncate"><?php echo htmlspecialchars(($entry->class_name ?? '') . ' ' . ($entry->arm ?? '')); ?></div>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-slate-300 text-xs text-center block">&mdash;</span>
                                    <?php endif; ?>
                                </td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<script>
function switchView(view) {
    const dailyView = document.getElementById('view-daily');
    const weeklyView = document.getElementById('view-weekly');
    const btnDaily = document.getElementById('btn-daily');
    const btnWeekly = document.getElementById('btn-weekly');

    if (view === 'daily') {
        dailyView.classList.remove('hidden');
        weeklyView.classList.add('hidden');
        btnDaily.className = 'px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all bg-white text-brand-blue shadow-sm cursor-pointer';
        btnWeekly.className = 'px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-800 cursor-pointer';
    } else {
        weeklyView.classList.remove('hidden');
        dailyView.classList.add('hidden');
        btnWeekly.className = 'px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all bg-white text-brand-blue shadow-sm cursor-pointer';
        btnDaily.className = 'px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-800 cursor-pointer';
    }
}
</script>

<?php render_footer(); ?>
