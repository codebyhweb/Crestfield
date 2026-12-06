<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Handle Setup
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['setup_timetable'])) {
    $classId = (int)$_POST['class_id'];
    $startTime = $_POST['start_time'];
    $duration = (int)$_POST['period_duration'];
    $totalPeriods = (int)$_POST['total_periods'];
    $breakAfter = (int)$_POST['break_after'];
    $breakDur = (int)$_POST['break_duration'];
    $session = activeSession();
    $term = activeTerm();
    
    try {
        $db->beginTransaction();

        $db->query("INSERT INTO timetable_configs (class_id, session, term, start_time, period_duration, total_periods, break_after_period, break_duration) 
                    VALUES (:cid, :sess, :term, :st, :dur, :tp, :ba, :bd)");
        $db->bind(':cid', $classId);
        $db->bind(':sess', $session);
        $db->bind(':term', $term);
        $db->bind(':st', $startTime);
        $db->bind(':dur', $duration);
        $db->bind(':tp', $totalPeriods);
        $db->bind(':ba', $breakAfter);
        $db->bind(':bd', $breakDur);
        
        if($db->execute()) {
            $configId = $db->lastInsertId();
            
            // Generate Slots
            $currTime = strtotime($startTime);
            for($i = 1; $i <= $totalPeriods; $i++) {
                $end = $currTime + ($duration * 60);
                
                $db->query("INSERT INTO timetable_slots (config_id, period_no, label, start_time, end_time) 
                            VALUES (:cid, :pno, :lbl, :st, :et)");
                $db->bind(':cid', $configId);
                $db->bind(':pno', $i);
                $db->bind(':lbl', "Period $i");
                $db->bind(':st', date('H:i:s', $currTime));
                $db->bind(':et', date('H:i:s', $end));
                $db->execute();
                
                $currTime = $end;
                
                // Check for break
                if($i == $breakAfter) {
                    $breakEnd = $currTime + ($breakDur * 60);
                    $db->query("INSERT INTO timetable_slots (config_id, period_no, label, start_time, end_time, is_break) 
                                VALUES (:cid, :pno, :lbl, :st, :et, 1)");
                    $db->bind(':cid', $configId);
                    $db->bind(':pno', 0); // Special period for break
                    $db->bind(':lbl', "Main Recess / Break");
                    $db->bind(':st', date('H:i:s', $currTime));
                    $db->bind(':et', date('H:i:s', $breakEnd));
                    $db->execute();
                    $currTime = $breakEnd;
                }
            }
            
            $db->commit();
            $_SESSION['flash_msg'] = "Timetable rhythm established! Now allocate subjects and teachers to lesson slots.";
            $_SESSION['flash_type'] = "success";
            redirect(adminManageUrl('timetable/edit', (string) $configId));
        }
    } catch (Exception $e) {
        if($db->inTransaction()) $db->rollBack();
        setFlashAndReload("Critical failure during slot generation: " . $e->getMessage(), "error", "/manage/timetable/setup");
    }
}

$classes = getFilteredClasses("c.id NOT IN (SELECT class_id FROM timetable_configs)");

render_header("Schedule Initialization");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Schedule Initialization Wizard
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Configure period times, period durations, and recess breaks.
                </p>
            </div>
        </div>
        <a href="/manage/timetable" class="inline-flex items-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-arrow-left text-xs"></i> Master Timetable
        </a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        
        <!-- MAIN SETUP FORM (8 COLS) -->
        <div class="lg:col-span-8">
            <div class="card p-6 shadow-sm mb-0">
                <div class="flex items-center gap-3 pb-4 mb-6 border-b border-[#E6E8EC]">
                    <div class="w-10 h-10 rounded-xl bg-blue-50 text-brand-blue flex items-center justify-center font-bold text-sm border border-blue-100">
                        <i class="fas fa-sliders-h"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">Session Rhythms &amp; Bell Configuration</h3>
                        <p class="text-xs text-slate-400 m-0">Generated time slots will be automatically populated with periods.</p>
                    </div>
                </div>

                <form action="" method="POST" class="space-y-6">
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div class="space-y-1.5">
                            <label class="font-semibold text-xs text-slate-700">Target Academic Class <span class="text-red-500">*</span></label>
                            <select name="class_id" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white h-[42px] transition-all font-semibold" required>
                                <?php foreach($classes as $c): ?>
                                    <option value="<?php echo $c->id; ?>"><?php echo htmlspecialchars($c->class_name . ($c->arm ? ' ' . $c->arm : '')); ?></option>
                                <?php endforeach; ?>
                                <?php if(empty($classes)): ?>
                                    <option disabled selected>All classes already possess configured timetables.</option>
                                <?php endif; ?>
                            </select>
                            <p class="text-[11px] text-slate-400 m-0">Only classes without an active schedule are displayed.</p>
                        </div>

                        <div class="space-y-1.5">
                            <label class="font-semibold text-xs text-slate-700">Morning Assembly / Start Time <span class="text-red-500">*</span></label>
                            <input type="time" name="start_time" value="08:00" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white h-[42px] transition-all font-mono font-semibold" required>
                            <p class="text-[11px] text-slate-400 m-0">First period begins immediately at this time.</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div class="space-y-1.5">
                            <label class="font-semibold text-xs text-slate-700">Lesson Duration <span class="text-slate-400 font-normal">(Minutes)</span> <span class="text-red-500">*</span></label>
                            <div class="relative">
                                <input type="number" name="period_duration" value="40" min="20" max="90" class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-3.5 pr-12 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white h-[42px] transition-all font-semibold" required>
                                <span class="absolute right-3.5 top-1/2 -translate-y-1/2 text-xs text-slate-400 font-semibold pointer-events-none">mins</span>
                            </div>
                            <p class="text-[11px] text-slate-400 m-0">Standard Nigerian school lesson length is 40–45 mins.</p>
                        </div>

                        <div class="space-y-1.5">
                            <label class="font-semibold text-xs text-slate-700">Total Lesson Periods Per Day <span class="text-red-500">*</span></label>
                            <input type="number" name="total_periods" value="8" min="3" max="12" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white h-[42px] transition-all font-semibold" required>
                            <p class="text-[11px] text-slate-400 m-0">Excludes morning assembly and recess periods.</p>
                        </div>
                    </div>

                    <!-- BREAK / RECESS CARD -->
                    <div class="p-5 rounded-2xl bg-amber-50/60 border border-amber-200/80 space-y-4">
                        <div class="flex items-center gap-2 text-amber-900 font-bold text-xs uppercase tracking-wide">
                            <i class="fas fa-coffee text-amber-600"></i>
                            <span>Mid-Day Recess / Break Protocol</span>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <div class="space-y-1.5">
                                <label class="font-semibold text-xs text-slate-700">Recess Trigger <span class="text-slate-400 font-normal">(After Period #)</span></label>
                                <input type="number" name="break_after" value="4" min="1" max="10" class="w-full bg-white border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue h-[42px] transition-all font-semibold">
                                <p class="text-[11px] text-slate-500 m-0">e.g. Set 4 to trigger break after Period 4.</p>
                            </div>
                            <div class="space-y-1.5">
                                <label class="font-semibold text-xs text-slate-700">Break Duration <span class="text-slate-400 font-normal">(Minutes)</span></label>
                                <div class="relative">
                                    <input type="number" name="break_duration" value="30" min="10" max="60" class="w-full bg-white border border-slate-200 rounded-xl pl-3.5 pr-12 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue h-[42px] transition-all font-semibold">
                                    <span class="absolute right-3.5 top-1/2 -translate-y-1/2 text-xs text-slate-400 font-semibold pointer-events-none">mins</span>
                                </div>
                                <p class="text-[11px] text-slate-500 m-0">Standard main school break duration is 30 mins.</p>
                            </div>
                        </div>
                    </div>

                    <div class="pt-2">
                        <button type="submit" name="setup_timetable" <?php echo empty($classes) ? 'disabled' : ''; ?> class="w-full inline-flex items-center justify-center gap-2 bg-[#006808] hover:bg-[#006808]/90 text-white font-semibold text-xs h-[44px] rounded-xl shadow transition-all disabled:opacity-50 cursor-pointer">
                            <i class="fas fa-magic"></i> Generate &amp; Initialize Timetable Slots
                        </button>
                    </div>

                </form>
            </div>
        </div>

        <!-- SIDEBAR OPERATIONAL GUIDANCE (4 COLS) -->
        <div class="lg:col-span-4 space-y-5">
            <div class="card p-5 mb-0">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3" style="font-family:'Marcellus',serif;">
                    Operational Protocol
                </h3>
                <div class="space-y-3.5 text-xs text-slate-600">
                    <div class="flex items-start gap-2.5">
                        <div class="w-6 h-6 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0 font-bold text-[10px] mt-0.5">
                            1
                        </div>
                        <p class="m-0 leading-relaxed">
                            Slots are generated atomically within a verified database transaction.
                        </p>
                    </div>
                    <div class="flex items-start gap-2.5">
                        <div class="w-6 h-6 rounded-lg bg-blue-50 text-brand-blue flex items-center justify-center shrink-0 font-bold text-[10px] mt-0.5">
                            2
                        </div>
                        <p class="m-0 leading-relaxed">
                            Once generated, the system redirects you to the visual slot editor to drag-and-drop or select teachers and venues.
                        </p>
                    </div>
                    <div class="flex items-start gap-2.5">
                        <div class="w-6 h-6 rounded-lg bg-amber-50 text-amber-700 flex items-center justify-center shrink-0 font-bold text-[10px] mt-0.5">
                            3
                        </div>
                        <p class="m-0 leading-relaxed">
                            Teacher collision detection automatically warns you if an educator is scheduled in another class at the exact same interval.
                        </p>
                    </div>
                </div>
            </div>

            <div class="card p-5 mb-0 bg-slate-50 border-slate-200">
                <div class="flex items-center gap-2 mb-2 text-brand-blue">
                    <i class="fas fa-shield-alt text-xs text-amber-500"></i>
                    <span class="text-xs font-bold">Session Context</span>
                </div>
                <div class="space-y-1 text-xs text-slate-600">
                    <div class="flex justify-between py-1 border-b border-slate-200">
                        <span class="text-slate-400">Academic Session:</span>
                        <strong class="text-slate-800 font-mono"><?php echo htmlspecialchars(activeSession()); ?></strong>
                    </div>
                    <div class="flex justify-between py-1">
                        <span class="text-slate-400">Current Term:</span>
                        <strong class="text-[#006808] font-semibold"><?php echo htmlspecialchars(activeTerm()); ?></strong>
                    </div>
                </div>
            </div>
        </div>

    </div>

</div>

<?php render_footer(); ?>
