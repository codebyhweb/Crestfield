<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

// Canonical path: /manage/timetable/edit/{config uuid}
adminRouteCanonicalize('edit.php');
$configUuid = adminRouteIdentifier('edit.php');
if ($configUuid === '') { redirect('/manage/timetable', 'Schedule  missing.', 'error'); }

$db = new Database();

// Resolve ID from UUID
$db->query("SELECT id FROM timetable_configs WHERE uuid = :uuid");
$db->bind(':uuid', $configUuid);
$configNode = $db->single();
if (!$configNode) { redirect('/manage/timetable', 'Invalid schedule .', 'error'); }
$configId = $configNode->id;

// Handle Allocation
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_entry'])) {
    $slotId = $_POST['slot_id'];
    $day = $_POST['day_of_week'];
    $subjId = $_POST['subject_id'];
    $teachId = $_POST['teacher_id'];
    $roomId = !empty($_POST['classroom_id']) ? $_POST['classroom_id'] : null;
    
    try {
        // 1. Get current slot times
        $db->query("SELECT start_time, end_time FROM timetable_slots WHERE id = :sid");
        $db->bind(':sid', $slotId);
        $currSlot = $db->single();
        
        // 2. Check for Teacher Overlap in ANY class at the SAME TIME
        $db->query("SELECT c.class_name, c.arm, s.subject_name 
                    FROM timetable_entries te
                    JOIN timetable_slots ts ON te.slot_id = ts.id
                    JOIN timetable_configs tc ON ts.config_id = tc.id
                    JOIN classes c ON tc.class_id = c.id
                    JOIN subjects s ON te.subject_id = s.id
                    WHERE te.teacher_id = :teach 
                    AND te.day_of_week = :day 
                    AND ts.start_time = :start 
                    AND te.slot_id != :sid");
        $db->bind(':teach', $teachId);
        $db->bind(':day', $day);
        $db->bind(':start', $currSlot->start_time);
        $db->bind(':sid', $slotId);
        $tConflict = $db->single();
        
        if($tConflict) {
            throw new Exception("Teacher Conflict: This personnel is already assigned to {$tConflict->subject_name} in {$tConflict->class_name} {$tConflict->arm} during this interval.");
        }

        // 3. Check for Venue Overlap in ANY class at the SAME TIME
        if($roomId) {
            $db->query("SELECT c.class_name, c.arm, s.subject_name 
                        FROM timetable_entries te
                        JOIN timetable_slots ts ON te.slot_id = ts.id
                        JOIN timetable_configs tc ON ts.config_id = tc.id
                        JOIN classes c ON tc.class_id = c.id
                        JOIN subjects s ON te.subject_id = s.id
                        WHERE te.classroom_id = :room 
                        AND te.day_of_week = :day 
                        AND ts.start_time = :start
                        AND te.slot_id != :sid");
            $db->bind(':room', $roomId);
            $db->bind(':day', $day);
            $db->bind(':start', $currSlot->start_time);
            $db->bind(':sid', $slotId);
            $rConflict = $db->single();
            
            if($rConflict) {
                throw new Exception("Venue Conflict: This room is already occupied by {$rConflict->class_name} {$rConflict->arm} for {$rConflict->subject_name}.");
            }
        }

        $db->query("INSERT INTO timetable_entries (slot_id, day_of_week, subject_id, teacher_id, classroom_id) 
                    VALUES (:sid, :day, :subj, :teach, :room)
                    ON DUPLICATE KEY UPDATE subject_id = :subj, teacher_id = :teach, classroom_id = :room");
        $db->bind(':sid', $slotId);
        $db->bind(':day', $day);
        $db->bind(':subj', $subjId);
        $db->bind(':teach', $teachId);
        $db->bind(':room', $roomId);
        
        if($db->execute()) {
            setFlashAndReload("Lesson allocated successfully!", "success");
        }
    } catch (Exception $e) {
        setFlashAndReload($e->getMessage(), "error");
    }
}

// Handle Auto-Fill from Curriculum
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['auto_fill'])) {
    try {
        // 1. Fetch Class Curriculum
        $db->query("SELECT tc.class_id FROM timetable_configs tc WHERE tc.id = :id");
        $db->bind(':id', $configId);
        $cid = $db->single()->class_id;

        $db->query("SELECT * FROM class_subjects WHERE class_id = :cid");
        $db->bind(':cid', $cid);
        $curriculum = $db->resultSet();
        
        if (empty($curriculum)) {
            throw new Exception("Curriculum Registry is empty. Assign subjects to this class first.");
        }

        // 2. Fetch Slots and existing Entries
        $db->query("SELECT * FROM timetable_slots WHERE config_id = :id AND is_break = 0 ORDER BY start_time ASC");
        $db->bind(':id', $configId);
        $slots = $db->resultSet();

        $db->query("SELECT te.slot_id, te.day_of_week FROM timetable_entries te JOIN timetable_slots ts ON te.slot_id = ts.id WHERE ts.config_id = :id");
        $db->bind(':id', $configId);
        $existing = $db->resultSet();
        $filled = [];
        foreach($existing as $ex) { $filled[$ex->slot_id][$ex->day_of_week] = true; }

        $days = explode(',', $config->days_active);
        $subjIndex = 0;
        $fillCount = 0;

        foreach ($days as $day) {
            foreach ($slots as $s) {
                if (isset($filled[$s->id][$day])) continue; // Skip already filled

                $subject = $curriculum[$subjIndex % count($curriculum)];
                
                // Check for Teacher Conflict at this time
                $db->query("SELECT COUNT(*) as cnt FROM timetable_entries te 
                            JOIN timetable_slots ts ON te.slot_id = ts.id 
                            WHERE te.teacher_id = :tid AND te.day_of_week = :day AND ts.start_time = :start");
                $db->bind(':tid', $subject->teacher_id);
                $db->bind(':day', $day);
                $db->bind(':start', $s->start_time);
                $isBusy = $db->single()->cnt > 0;

                if (!$isBusy && $subject->teacher_id) {
                    $db->query("INSERT INTO timetable_entries (slot_id, day_of_week, subject_id, teacher_id) 
                                VALUES (:sid, :day, :subid, :tid)");
                    $db->bind(':sid', $s->id);
                    $db->bind(':day', $day);
                    $db->bind(':subid', $subject->subject_id);
                    $db->bind(':tid', $subject->teacher_id);
                    $db->execute();
                    $fillCount++;
                }
                
                $subjIndex++;
            }
        }

        $_SESSION['flash_msg'] = "Update complete. $fillCount lesson  successfully allocated from curriculum.";
        $_SESSION['flash_type'] = "success";
        redirect(adminManageUrl('timetable/edit', $configUuid));
    } catch (Exception $e) {
        setFlashAndReload($e->getMessage(), "error", adminManageUrl('timetable/edit', $configUuid));
    }
}

// Fetch Config & Slots
$db->query("SELECT tc.*, c.class_name, c.arm 
            FROM timetable_configs tc 
            JOIN classes c ON tc.class_id = c.id 
            WHERE tc.id = :id");
$db->bind(':id', $configId);
$config = $db->single();

if(!$config) { redirect('/manage/timetable', 'Timetable configuration not found.', 'error'); }

$db->query("SELECT * FROM timetable_slots WHERE config_id = :id ORDER BY start_time ASC");
$db->bind(':id', $configId);
$slots = $db->resultSet();

$db->query("SELECT te.*, s.subject_name, st.first_name, st.last_name, r.room_name
            FROM timetable_entries te 
            JOIN subjects s ON te.subject_id = s.id 
            JOIN staff st ON te.teacher_id = st.id 
            LEFT JOIN classrooms r ON te.classroom_id = r.id
            JOIN timetable_slots ts ON te.slot_id = ts.id
            WHERE ts.config_id = :id");
$db->bind(':id', $configId);
$entries = $db->resultSet();

// Index entries by slot_id and day
$grid = [];
foreach($entries as $e) { $grid[$e->slot_id][$e->day_of_week] = $e; }

$db->query("SELECT * FROM subjects ORDER BY subject_name");
$subjects = $db->resultSet();
$db->query("SELECT * FROM staff WHERE status = 'Active' ORDER BY first_name ASC");
$staff = $db->resultSet();
$db->query("SELECT * FROM classrooms ORDER BY room_name");
$rooms = $db->resultSet();

render_header("Schedule Architect: " . $config->class_name);
?>

<div class="space-y-8 pb-20">
    <div class="flex items-center justify-between">
        <div class="flex items-center space-x-6">
            <a href="/manage/timetable" class="w-10 h-10 bg-white border border-slate-100 rounded-15 flex items-center justify-center text-slate-400 hover:text-primary transition-all shadow-sm">
                <i data-lucide="arrow-left" class="w-5 h-5"></i>
            </a>
            <div>
                <h1 class="text-2xl font-medium text-slate-900"><?php echo $config->class_name." ".$config->arm; ?> <span class="font-normal text-slate-400 font-serif">/</span> Schedule Architect</h1>
                <p class="text-xs text-slate-500 font-medium tracking-tighter mt-1">Interacting with the <span class="text-primary"><?php echo $config->term; ?></span> deployment grid.</p>
            </div>
        </div>
        <div class="flex items-center space-x-3">
             <form action="" method="POST" onsubmit="return confirm('This will attempt to fill empty slots using the class curriculum. Proceed?')">
                <button type="submit" name="auto_fill" class="bg-white border border-slate-100 px-6 h-[45px] rounded-15 text-slate-400 hover:text-primary transition-all shadow-sm text-[11px] font-medium flex items-center">
                    <i data-lucide="zap" class="w-4 h-4 mr-2 text-primary"></i> Sync Curriculum
                </button>
             </form>
             <a href="<?php echo adminManageUrl('timetable/view', $configUuid); ?>" class="bg-slate-900 text-white px-6 py-3 rounded-15 text-[11px] font-medium border border-slate-800 shadow-lg shadow-slate-900/10 flex items-center tracking-widest">
                <i data-lucide="eye" class="w-4 h-4 mr-2"></i> Preview 
            </a>
        </div>
    </div>


    <div class="bg-white rounded-[2rem] border border-slate-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-100">
                        <th class="px-8 py-6 text-[10px] font-semibold text-slate-400 tracking-[0.2em] border-r border-slate-100 text-center">Interval Spans</th>
                        <?php foreach(['Monday','Tuesday','Wednesday','Thursday','Friday'] as $day): ?>
                        <th class="px-6 py-6 text-[10px] font-semibold text-slate-600 tracking-[0.2em] text-center"><?php echo $day; ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach($slots as $s): ?>
                    <tr class="group">
                        <td class="px-8 py-6 border-r border-slate-100 bg-slate-50/20 text-center">
                            <div class="font-semibold text-primary text-[11px]"><?php echo $s->label; ?></div>
                            <div class="text-[9px] text-slate-400 font-medium tracking-tighter mt-1"><?php echo date('H:i', strtotime($s->start_time)); ?> — <?php echo date('H:i', strtotime($s->end_time)); ?></div>
                        </td>
                        
                        <?php if($s->is_break): ?>
                            <td colspan="5" class="bg-slate-50 text-center py-6 border-r border-slate-100">
                                <span class="text-[10px] font-semibold tracking-[0.8em] text-slate-300"><?php echo strtoupper($s->label); ?> </span>
                            </td>
                        <?php else: ?>
                            <?php foreach(['Monday','Tuesday','Wednesday','Thursday','Friday'] as $day): 
                                $entry = $grid[$s->id][$day] ?? null;
                            ?>
                            <td onclick="<?php echo !$s->is_break ? "openAllocation('$s->id', '$day', '$s->label')" : ''; ?>" class="p-3 border-r border-slate-100 relative transition-all <?php echo !$s->is_break ? 'cursor-pointer hover:bg-primary/[0.02]' : ''; ?>">
                                <?php if($entry): ?>
                                    <div class="p-5 bg-white border border-slate-100 rounded-2xl shadow-sm text-center relative overflow-hidden group-hover:border-primary/20 transition-all">
                                        <div class="absolute top-0 right-0 w-8 h-8 bg-primary/5 rounded-bl-2xl flex items-center justify-center">
                                            <i data-lucide="book-open" class="w-3 h-3 text-primary/40"></i>
                                        </div>
                                        <p class="text-[11px] font-medium text-slate-900 leading-none mb-2 tracking-tighter"><?php echo htmlspecialchars($entry->subject_name); ?></p>
                                        <p class="text-[9px] font-medium text-slate-400 tracking-tighter mb-2 truncate"><?php echo $entry->first_name . ' ' . $entry->last_name; ?></p>
                                        <?php if($entry->room_name): ?>
                                            <div class="bg-slate-50 text-slate-400 px-2 py-0.5 rounded-lg text-[8px] font-medium border border-slate-100"><?php echo $entry->room_name; ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="h-16 flex items-center justify-center border-2 border-dashed border-slate-50 rounded-2xl hover:border-primary/20 transition-all group/cell">
                                        <i data-lucide="plus" class="w-4 h-4 text-slate-100 group-hover/cell:text-primary/30 transition-colors"></i>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Assign Lessons -->
<div id="allocModal" class="fixed inset-0 z-[100] flex items-center justify-center p-6 hidden">
    <div class="absolute inset-0 bg-slate-900/80 backdrop-blur-sm" onclick="this.parentElement.classList.add('hidden')"></div>
    <div class="bg-white w-full max-w-xl rounded-[2rem] p-12 border border-slate-100 relative z-10 shadow-2xl animate-in zoom-in-95 duration-200">
        <div class="flex justify-between items-start mb-10">
            <div>
                <h3 class="text-2xl font-medium text-slate-900">Interval Allocation</h3>
                <p id="allocLabel" class="text-[10px] font-medium text-primary tracking-widest mt-1"></p>
            </div>
            <button onclick="document.getElementById('allocModal').classList.add('hidden')" class="w-10 h-10 flex items-center justify-center rounded-15 bg-slate-50 text-slate-400 hover:text-rose-500 transition-colors">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        
        <form action="" method="POST" class="space-y-6 text-[13px]">
            <input type="hidden" name="slot_id" id="formSlotId">
            <input type="hidden" name="day_of_week" id="formDay">
            
            <div class="space-y-2">
                <label class="font-medium text-slate-500 text-[10px] ml-1 tracking-widest">Target Subject</label>
                <select name="subject_id" class="w-full bg-slate-50 border border-slate-200 rounded-15 p-4 text-slate-700 font-medium outline-none focus:border-primary/30 transition-all h-[45px]" required>
                    <?php foreach($subjects as $sb): ?>
                    <option value="<?php echo $sb->id; ?>"><?php echo $sb->subject_name; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="space-y-2">
                    <label class="font-medium text-slate-500 text-[10px] ml-1 tracking-widest">Assigned Personnel</label>
                    <select name="teacher_id" class="w-full bg-slate-50 border border-slate-200 rounded-15 p-4 text-slate-700 font-medium outline-none focus:border-primary/30 transition-all h-[45px]" required>
                        <?php foreach($staff as $st): ?>
                        <option value="<?php echo $st->id; ?>"><?php echo $st->first_name . ' ' . $st->last_name; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="space-y-2">
                    <label class="font-medium text-slate-500 text-[10px] ml-1 tracking-widest">Physical Venue</label>
                    <select name="classroom_id" class="w-full bg-slate-50 border border-slate-200 rounded-15 p-4 text-slate-700 font-medium outline-none focus:border-primary/30 transition-all h-[45px]">
                         <option value="">None Designated</option>
                        <?php foreach($rooms as $rm): ?>
                        <option value="<?php echo $rm->id; ?>"><?php echo $rm->room_name; ?> (<?php echo $rm->room_type; ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <button type="submit" name="save_entry" class="w-full bg-primary text-white h-[45px] rounded-15 font-medium text-[11px] tracking-widest shadow-xl shadow-primary/20 hover:scale-[1.01] transition-all mt-6">
                Commit Lesson 
            </button>
        </form>
    </div>
</div>

<script>
    function openAllocation(sid, day, lbl) {
        document.getElementById('allocModal').classList.remove('hidden');
        document.getElementById('formSlotId').value = sid;
        document.getElementById('formDay').value = day;
        document.getElementById('allocLabel').innerText = day + '  • ' + lbl;
    }
</script>

<?php render_footer(); ?>
