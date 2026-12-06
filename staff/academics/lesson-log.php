<?php
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

confirmStaffLogin();

$db = new Database();

/*
 * Canonical URL: /staff/academics/lesson/log/<class>/<subject>
 * Segments may be ids, uuids, class names or subject codes.
 */
$classId   = urlSegmentId($db, 'class_id', 'class');
$subjectId = urlSegmentId($db, 'subject_id', 'subject');

if ($classId <= 0 || $subjectId <= 0) {
    redirect('/staff/academics/classes');
}

// 1. Fetch Context
$db->query("SELECT subject_name FROM subjects WHERE id = :id");
$db->bind(':id', $subjectId);
$subject = $db->single();

$db->query("SELECT class_name, arm FROM classes WHERE id = :id");
$db->bind(':id', $classId);
$class = $db->single();

if (!$subject || !$class) {
    header("Location: ../dashboard");
    exit();
}

// Handle Lesson Log Submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['log_lesson'])) {
    $topic = trim($_POST['topic'] ?? '');
    $subTopic = trim($_POST['sub_topic'] ?? '');
    $teachingNote = trim($_POST['teaching_note'] ?? '');
    $hwGiven = trim($_POST['homework_given'] ?? 'No');

    if (!empty($topic)) {
        $db->query("INSERT INTO lesson_logs (staff_id, class_id, subject_id, topic, sub_topic, teaching_note, homework_given, status) 
                    VALUES (:sid, :cid, :subid, :topic, :sub, :note, :hw, 'Completed')");
        $db->bind(':sid', $_SESSION['staff_id']);
        $db->bind(':cid', $classId);
        $db->bind(':subid', $subjectId);
        $db->bind(':topic', $topic);
        $db->bind(':sub', $subTopic);
        $db->bind(':note', $teachingNote);
        $db->bind(':hw', $hwGiven);
        if ($db->execute()) {
            setFlashAndReload("Instructional lesson log saved!", "success");
        } else {
            setFlashAndReload("Failed to save lesson log.", "error");
        }
    } else {
        setFlashAndReload("Please provide a topic title.", "error");
    }
}

// Fetch recent logs for this class & subject
$db->query("SELECT * FROM lesson_logs 
            WHERE class_id = :cid AND subject_id = :subid 
            ORDER BY created_at DESC LIMIT 5");
$db->bind(':cid', $classId);
$db->bind(':subid', $subjectId);
$recent_logs = $db->resultSet();

$className = trim($class->class_name . ' ' . $class->arm);
render_header("Lesson Log");
?>

<!-- Header -->
<?php staff_page_header(
    'Instructional Log Station',
    'Class: ' . $className . ' · Subject: ' . $subject->subject_name,
    '<a href="/staff/dashboard" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline"><i class="fas fa-arrow-left text-xs text-[#9aa3b0]"></i> Dashboard</a>'
); ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Log Entry Form -->
    <div class="lg:col-span-2 space-y-6">
        <div class="card">
            <div class="flex items-center gap-3 pb-4 mb-5 border-b border-[#E6E8EC]">
                <div class="w-9 h-9 rounded-xl bg-blue-50 text-brand-blue flex items-center justify-center">
                    <i class="fas fa-book-open w-4 h-4"></i>
                </div>
                <div>
                    <h3 class="font-serif text-base font-bold text-brand-blue">Record Teaching Activity</h3>
                    <p class="text-xs text-slate-500">Document topic coverage and student engagement observations</p>
                </div>
            </div>

            <form action="" method="POST" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">
                            Topic Title <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" name="topic" required placeholder="e.g. Fractions and Decimals"
                               class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-3.5 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">
                            Sub-Topic (Optional)
                        </label>
                        <input type="text" name="sub_topic" placeholder="e.g. Adding Mixed Numbers"
                               class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-3.5 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">
                        Teaching Observations & Notes
                    </label>
                    <textarea name="teaching_note" rows="4" placeholder="Brief notes on classroom delivery, student questions, concepts mastered, or difficulties encountered..."
                              class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg p-3 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all resize-y"></textarea>
                </div>

                <div class="p-4 bg-[#f8fafc] rounded-xl border border-[#E6E8EC] flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <span class="block text-xs font-bold text-brand-blue">Was Homework / Assignment Given?</span>
                        <span class="text-[11px] text-slate-500">Students assigned take-home practice exercises</span>
                    </div>
                    <div class="flex items-center gap-3">
                        <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-700">
                            <input type="radio" name="homework_given" value="Yes" checked class="w-4 h-4 text-emerald-600">
                            <span>Yes</span>
                        </label>
                        <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-700">
                            <input type="radio" name="homework_given" value="No" class="w-4 h-4 text-slate-400">
                            <span>No</span>
                        </label>
                    </div>
                </div>

                <div class="pt-4 border-t border-[#E6E8EC] flex items-center justify-end">
                    <button type="submit" name="log_lesson"
                            class="inline-flex items-center gap-2 px-6 py-2.5 bg-brand-blue hover:bg-[#022c61] text-white rounded-lg text-xs font-bold transition-all shadow-sm">
                        <i class="fas fa-circle-check w-4 h-4 text-brand-gold"></i>
                        <span>Archive Lesson Log</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Recent History Sidebar -->
    <div class="space-y-6">
        <div class="card">
            <h4 class="font-serif text-sm font-bold text-brand-blue pb-3 mb-4 border-b border-[#E6E8EC] flex items-center gap-2">
                <i class="fas fa-history w-4 h-4 text-brand-gold"></i>
                <span>Recent Class Logs</span>
            </h4>

            <?php if (empty($recent_logs)): ?>
                <p class="text-xs text-slate-400 text-center py-6">No previous lesson logs logged for this class/subject yet.</p>
            <?php else: ?>
                <div class="space-y-3">
                    <?php foreach ($recent_logs as $rl): ?>
                        <div class="p-3 bg-[#f8fafc] rounded-xl border border-[#E6E8EC]">
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <span class="text-xs font-bold text-brand-blue truncate"><?php echo htmlspecialchars($rl->topic); ?></span>
                                <span class="text-[11.5px] text-slate-400 shrink-0"><?php echo date('M d', strtotime($rl->created_at)); ?></span>
                            </div>
                            <?php if (!empty($rl->sub_topic)): ?>
                                <p class="text-[11px] text-slate-500 mb-1 truncate"><?php echo htmlspecialchars($rl->sub_topic); ?></p>
                            <?php endif; ?>
                            <div class="flex items-center gap-2 text-[11.5px] text-slate-400 mt-1">
                                <span>HW: <strong class="<?php echo ($rl->homework_given == 'Yes') ? 'text-emerald-600' : 'text-slate-500'; ?>"><?php echo htmlspecialchars($rl->homework_given); ?></strong></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php render_footer(); ?>
