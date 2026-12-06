<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Fetch Timetable Configs
$db->query("SELECT tc.*, c.class_name, c.arm 
            FROM timetable_configs tc 
            JOIN classes c ON tc.class_id = c.id 
            ORDER BY c.class_name ASC");
$configs = $db->resultSet() ?: [];

// Classroom register (venue mapping)
$rooms = [];
if ($db->hasColumn('classrooms', 'room_name')) {
    $db->query("SELECT * FROM classrooms ORDER BY room_name ASC");
    $rooms = $db->resultSet() ?: [];
}

// Teacher workload telemetry
$db->query("SELECT st.id, st.first_name, st.last_name, COUNT(te.id) as period_count 
            FROM staff st 
            LEFT JOIN timetable_entries te ON st.id = te.teacher_id 
            WHERE st.status = 'Active'
            GROUP BY st.id 
            ORDER BY period_count DESC LIMIT 5");
$load = $db->resultSet() ?: [];

$activeTeachersCount = count(array_filter($load, fn($l) => (int)$l->period_count > 0));

render_header("Timetable");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Timetable
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Lesson periods, weekly schedules and teacher loads.
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/manage/timetable/setup" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-4 h-[40px] rounded-xl shadow transition-all">
                <i class="fas fa-plus text-xs text-[#FDC801]"></i> Create Schedule
            </a>
            <a href="#venueMapping" class="inline-flex items-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-map-marker-alt text-xs text-amber-500"></i> Venues (<?php echo count($rooms); ?>)
            </a>
        </div>
    </div>

    <!-- STAT METRIC CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-calendar-alt"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.4rem;"><?php echo count($configs); ?></div>
                <div class="stat-label">Active Schedules</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-chalkboard-teacher"></i></div>
            <div>
                <div class="stat-number" style="color:#006808; font-size:1.4rem;"><?php echo $activeTeachersCount; ?></div>
                <div class="stat-label">Teachers Assigned</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-door-open"></i></div>
            <div>
                <div class="stat-number" style="color:#006808; font-size:1.4rem;"><?php echo count($rooms); ?></div>
                <div class="stat-label">Registered Venues</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-purple-50 text-purple-700"><i class="fas fa-clock"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.4rem;">25 / wk</div>
                <div class="stat-label">Max Load Cap</div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        
        <!-- COLUMN 8: TIMETABLE CONFIGS -->
        <div class="lg:col-span-8 space-y-5">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold uppercase tracking-wider text-slate-500 m-0" style="font-family:'Marcellus',serif;">
                    Configured Class Schedules
                </h3>
                <span class="text-xs text-slate-400 font-medium"><?php echo count($configs); ?> Classes Active</span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php foreach($configs as $tc): 
                    $className = htmlspecialchars($tc->class_name . ($tc->arm ? ' ' . $tc->arm : ''));
                ?>
                <div class="bg-white rounded-2xl border border-[#E6E8EC] p-5 shadow-sm flex flex-col justify-between hover:shadow-md transition-all group">
                    <div>
                        <div class="flex justify-between items-start mb-4">
                            <div class="w-10 h-10 rounded-xl bg-blue-50 text-brand-blue flex items-center justify-center font-bold text-sm border border-blue-100">
                                <i class="fas fa-calendar-week"></i>
                            </div>
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                <?php echo htmlspecialchars($tc->term ?: 'Current Term'); ?>
                            </span>
                        </div>
                        <h4 class="text-base font-bold text-slate-900 m-0 mb-1 leading-snug group-hover:text-brand-blue transition-colors">
                            <?php echo $className; ?>
                        </h4>
                        <p class="text-xs text-slate-400 m-0 mb-4 flex items-center gap-1.5 font-mono">
                            <i class="fas fa-stopwatch text-slate-300"></i>
                            <span><?php echo (int)$tc->total_periods; ?> Periods/Day</span>
                            <span>&middot;</span>
                            <span><?php echo (int)$tc->period_duration; ?> Min/Period</span>
                        </p>
                        
                        <!-- Days of Week Badges -->
                        <div class="flex flex-wrap gap-1 mb-5">
                            <?php 
                                $days = explode(',', (string)$tc->days_active);
                                foreach(['Mon','Tue','Wed','Thu','Fri'] as $d): 
                                    $fullDay = match($d){'Mon'=>'Monday','Tue'=>'Tuesday','Wed'=>'Wednesday','Thu'=>'Thursday','Fri'=>'Friday'};
                                    $isActive = in_array($fullDay, $days);
                            ?>
                                <span class="w-7 h-7 rounded-lg flex items-center justify-center text-[10px] font-bold transition-all <?php echo $isActive ? 'bg-brand-blue text-white shadow-xs' : 'bg-slate-50 text-slate-300 border border-slate-100'; ?>">
                                    <?php echo $d; ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 pt-3 border-t border-slate-100">
                        <a href="<?php echo adminManageUrl('timetable/edit', $tc->uuid); ?>" class="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 hover:text-brand-blue hover:bg-slate-100 transition-all">
                            <i class="fas fa-pen text-[10px]"></i> Edit Slots
                        </a>
                        <a href="<?php echo adminManageUrl('timetable/view', $tc->uuid); ?>" class="w-9 h-9 inline-flex items-center justify-center rounded-xl bg-brand-blue text-white hover:bg-brand-blue/90 transition-all shadow-sm" title="View Full Grid">
                            <i class="fas fa-eye text-xs"></i>
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>

                <?php if(empty($configs)): ?>
                    <div class="md:col-span-2 text-center py-16 bg-white rounded-2xl border border-dashed border-[#E6E8EC] p-8">
                        <div class="w-14 h-14 rounded-2xl bg-slate-50 text-slate-300 flex items-center justify-center mx-auto mb-3 text-xl">
                            <i class="fas fa-calendar-times"></i>
                        </div>
                        <h4 class="text-sm font-bold text-slate-700 m-0 mb-1" style="font-family:'Marcellus',serif;">No Active Timetables</h4>
                        <p class="text-xs text-slate-400 max-w-sm mx-auto mb-5">Start by defining the period intervals, daily lesson durations, and recess times for a class.</p>
                        <a href="/manage/timetable/setup" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-5 h-[38px] rounded-xl shadow transition-all">
                            <i class="fas fa-plus text-xs"></i> Initialize First Timetable
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- COLUMN 4: STAFF TELEMETRY -->
        <div class="lg:col-span-4 space-y-5">
            <div class="card p-5 mb-0">
                <div class="flex items-center justify-between mb-4 border-b border-slate-100 pb-3">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 m-0" style="font-family:'Marcellus',serif;">
                        Teacher Weekly Workload
                    </h3>
                    <span class="text-[11px] text-slate-400">Cap: 25 / wk</span>
                </div>
                <div class="space-y-4">
                    <?php if (empty($load)): ?>
                        <p class="text-xs text-slate-400 text-center py-4">No lesson allocations recorded yet.</p>
                    <?php else: ?>
                        <?php foreach($load as $l):
                            $fullName = trim($l->first_name . ' ' . $l->last_name);
                            $initials = portal_name_initials($fullName, 'ED');
                            $percent = min(100, round(($l->period_count / 25) * 100));
                            $barColor = ($percent > 90) ? 'bg-rose-500' : (($percent >= 50) ? 'bg-[#006808]' : 'bg-brand-blue');
                        ?>
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2 min-w-0">
                                    <div class="w-7 h-7 rounded-lg bg-blue-50 text-brand-blue flex items-center justify-center text-[10px] font-bold shrink-0">
                                        <?php echo htmlspecialchars($initials); ?>
                                    </div>
                                    <a href="<?php echo adminManageUrl('timetable/teacher-view', (string) $l->id); ?>" class="text-xs font-semibold text-slate-800 hover:text-brand-blue hover:underline truncate">
                                        <?php echo htmlspecialchars($fullName); ?>
                                    </a>
                                </div>
                                <span class="text-xs font-bold text-slate-700 font-mono shrink-0">
                                    <?php echo (int)$l->period_count; ?> <span class="text-slate-400 font-normal text-[10px]">/ 25</span>
                                </span>
                            </div>
                            <div class="h-2 w-full bg-slate-100 rounded-full overflow-hidden">
                                <div class="h-full <?php echo $barColor; ?> rounded-full transition-all duration-700" style="width: <?php echo $percent; ?>%"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="mt-5 pt-3 border-t border-slate-100">
                    <p class="text-[11px] text-slate-400 m-0 leading-relaxed">
                        <i class="fas fa-info-circle text-amber-500 mr-1"></i> Lessons automatically synchronize with the staff dossier and mobile portal.
                    </p>
                </div>
            </div>

            <!-- Operational Notice Card -->
            <div class="card p-5 mb-0 bg-gradient-to-br from-brand-blue to-[#011633] text-white border-0 shadow-sm">
                <div class="flex items-center gap-2 mb-2 text-[#FDC801]">
                    <i class="fas fa-bolt text-xs"></i>
                    <span class="text-[11px] font-bold uppercase tracking-wider">Live Synchronization</span>
                </div>
                <h4 class="text-sm font-bold text-white mb-1.5" style="font-family:'Marcellus',serif;">Zero-Lag Schedules</h4>
                <p class="text-xs text-slate-300 m-0 leading-relaxed">
                    Any modification made in a timetable immediately updates teacher rosters, class notices, and guardian schedules.
                </p>
            </div>
        </div>
    </div>

    <!-- VENUE MAPPING -->
    <div id="venueMapping" class="card p-0 overflow-hidden mt-6 scroll-mt-8">
        <div class="px-5 py-4 border-b border-[#E6E8EC] flex items-center justify-between bg-slate-50">
            <div class="flex items-center gap-3">
                <span class="w-8 h-8 bg-amber-100 text-amber-800 rounded-xl flex items-center justify-center font-bold text-xs">
                    <i class="fas fa-map-marker-alt"></i>
                </span>
                <div>
                    <h3 class="text-sm font-bold text-slate-900 m-0" style="font-family:'Marcellus',serif;">Rooms</h3>
                    <p class="text-xs text-slate-400 m-0">Dedicated teaching locations accessible for session dispatch.</p>
                </div>
            </div>
            <span class="pill pill-info"><?php echo count($rooms); ?> Venues</span>
        </div>

        <?php if (empty($rooms)): ?>
            <div class="px-6 py-12 text-center">
                <i class="fas fa-map-marked-alt text-3xl text-slate-200 mx-auto mb-3"></i>
                <p class="text-xs font-semibold text-slate-600 m-0">No physical venues mapped yet.</p>
                <p class="text-xs text-slate-400 m-0 mt-1">Classrooms added to the system appear here automatically for lesson scheduling.</p>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-100">
                <?php foreach ($rooms as $room): ?>
                    <div class="p-4 flex items-center gap-3 hover:bg-slate-50/50 transition-colors">
                        <span class="w-9 h-9 rounded-xl bg-slate-100 border border-slate-200 text-slate-600 flex items-center justify-center shrink-0">
                            <i class="fas fa-door-open text-xs"></i>
                        </span>
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-slate-800 m-0 truncate"><?php echo htmlspecialchars($room->room_name); ?></p>
                            <p class="text-[11px] text-slate-400 m-0 truncate">
                                <?php echo htmlspecialchars($room->room_type ?? $room->location ?? 'General Classroom'); ?>
                            </p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

</div>

<?php render_footer(); ?>
