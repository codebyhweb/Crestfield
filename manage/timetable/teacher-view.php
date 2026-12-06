<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

// Canonical path: /manage/timetable/teacher-view/{staff id}
adminRouteCanonicalize('teacher-view.php', ['id']);
$teachId = adminRouteIdentifier('teacher-view.php', ['id']);
if ($teachId === '') { redirect('/manage/timetable', 'Academic staff identity missing.', 'error'); }

$db = new Database();

// Fetch Teacher Info
$db->query("SELECT * FROM staff WHERE id = :id");
$db->bind(':id', $teachId);
$teacher = $db->single();

if(!$teacher) { redirect('/manage/timetable', 'Staff record not found in directory.', 'error'); }

// Fetch Teacher's Entries across all classes
$db->query("SELECT te.*, s.subject_name, c.class_name, c.arm, ts.start_time, ts.end_time, ts.label, r.room_name
            FROM timetable_entries te 
            JOIN subjects s ON te.subject_id = s.id 
            JOIN timetable_slots ts ON te.slot_id = ts.id
            JOIN timetable_configs tc ON ts.config_id = tc.id
            JOIN classes c ON tc.class_id = c.id
            LEFT JOIN classrooms r ON te.classroom_id = r.id
            WHERE te.teacher_id = :id
            ORDER BY ts.start_time ASC");
$db->bind(':id', $teachId);
$entries = $db->resultSet() ?: [];

// Group by Day
$teacher_grid = [];
foreach($entries as $e) { $teacher_grid[$e->day_of_week][] = $e; }

$fullName = trim($teacher->first_name . ' ' . $teacher->last_name);
$totalPeriods = count($entries);

render_header("Schedule: " . $fullName);
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT (HIDDEN ON PRINT) -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4 no-print">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    My Timetable
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Timetable allocations &amp; weekly intervals for <strong><?php echo htmlspecialchars($fullName); ?></strong>.
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/manage/timetable" class="inline-flex items-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-arrow-left text-xs"></i> Timetable
            </a>
            <button onclick="window.print()" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-4 h-[40px] rounded-xl shadow transition-all cursor-pointer">
                <i class="fas fa-print text-xs text-[#FDC801]"></i> Print Schedule
            </button>
        </div>
    </div>

    <!-- TEACHER IDENTITY DOSSIER CARD -->
    <div class="card p-5 shadow-sm mb-6 bg-white border border-[#E6E8EC]">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <div class="w-14 h-14 rounded-2xl bg-blue-50 text-brand-blue border border-blue-100 flex items-center justify-center font-bold text-lg shrink-0">
                    <i class="fas fa-user-clock text-xl"></i>
                </div>
                <div>
                    <h3 class="text-lg font-bold text-slate-900 m-0 leading-tight" style="font-family:'Marcellus',serif;">
                        <?php echo htmlspecialchars($fullName); ?>
                    </h3>
                    <p class="text-xs text-slate-400 m-0 mt-1 flex items-center gap-2">
                        <span>Staff ID: <strong class="text-slate-700 font-mono"><?php echo htmlspecialchars($teacher->staff_id); ?></strong></span>
                        <span>&middot;</span>
                        <span class="text-emerald-700 font-semibold"><?php echo htmlspecialchars($teacher->status ?? 'Active'); ?></span>
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <div class="text-right">
                    <span class="text-xs text-slate-400 font-bold uppercase tracking-wider block">Weekly Intervals</span>
                    <span class="text-xl font-bold text-brand-blue font-mono"><?php echo $totalPeriods; ?> / 25</span>
                </div>
                <span class="pill <?php echo ($totalPeriods > 0) ? 'pill-success' : 'pill-warning'; ?>">
                    <?php echo ($totalPeriods > 0) ? 'Active Roster' : 'No Allocations'; ?>
                </span>
            </div>
        </div>
    </div>

    <!-- WEEKLY LESSON SCHEDULE ACCORDION / GRID -->
    <div class="space-y-4">
        <?php foreach(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'] as $day): 
            $daySlots = $teacher_grid[$day] ?? [];
            $hasLessons = !empty($daySlots);
        ?>
        <div class="card p-0 overflow-hidden shadow-sm mb-0">
            <!-- Day Bar -->
            <div class="px-5 py-3.5 bg-slate-50 border-b border-[#E6E8EC] flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <span class="w-2.5 h-2.5 rounded-full <?php echo $hasLessons ? 'bg-[#006808]' : 'bg-slate-300'; ?>"></span>
                    <h4 class="text-sm font-bold text-slate-800 m-0 tracking-wide uppercase" style="font-family:'Marcellus',serif;">
                        <?php echo $day; ?>
                    </h4>
                </div>
                <span class="text-xs font-semibold text-slate-500 font-mono">
                    <?php echo count($daySlots); ?> <?php echo count($daySlots) === 1 ? 'Period' : 'Periods'; ?>
                </span>
            </div>

            <!-- Lessons List -->
            <div class="p-4">
                <?php if ($hasLessons): ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                        <?php foreach($daySlots as $slot): ?>
                        <div class="p-3.5 rounded-xl border border-slate-200 bg-white hover:border-brand-blue transition-all flex flex-col justify-between">
                            <div class="flex items-start justify-between gap-2 mb-2">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-blue-50 text-blue-800 border border-blue-200">
                                    <?php echo htmlspecialchars($slot->class_name . ($slot->arm ? ' ' . $slot->arm : '')); ?>
                                </span>
                                <span class="text-xs font-mono font-bold text-brand-blue">
                                    <?php echo date('h:i A', strtotime($slot->start_time)); ?> &ndash; <?php echo date('h:i A', strtotime($slot->end_time)); ?>
                                </span>
                            </div>
                            <div>
                                <h5 class="text-xs font-bold text-slate-900 m-0 mb-1">
                                    <?php echo htmlspecialchars($slot->subject_name); ?>
                                </h5>
                                <p class="text-[11px] text-slate-400 m-0 flex items-center gap-1">
                                    <i class="fas fa-map-marker-alt text-amber-500 text-[10px]"></i>
                                    <span><?php echo htmlspecialchars($slot->room_name ?: 'General Classroom'); ?></span>
                                </p>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="py-6 text-center text-xs text-slate-400">
                        <i class="fas fa-coffee text-slate-300 mr-1.5"></i> No teaching intervals assigned on <?php echo $day; ?>.
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

</div>

<?php render_footer(); ?>
