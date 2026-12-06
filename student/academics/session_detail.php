<?php
/**
 * Student Portal — Timetable session detail
 * Canonical path: /student/academics/timetable/{entry id}
 * Legacy (301):   /student/academics/timetable?id=5
 */
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if (!isset($_SESSION['student_id'])) { header("Location: /student/auth/login"); exit(); }

$db = new Database();
$sid = (int) $_SESSION['student_id'];
$classId = (int) ($_SESSION['class_id'] ?? 0);

$entryId = $_GET['id'] ?? '';
if ($entryId === '') {
    $parts = array_values(array_filter(explode('/', trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/'))));
    $last = end($parts);
    if ($last !== false && $last !== 'timetable' && $last !== 'timetable.php' && ctype_digit((string) $last)) {
        $entryId = $last;
    }
}

if ($entryId === '' || !ctype_digit((string) $entryId)) {
    setFlashAndReload('Select a lesson to inspect.', 'error', 'timetable');
}
$entryId = (int) $entryId;

require_once __DIR__ . '/../../core/Students.php';
$staffName = staff_fullname_sql($db, 'st');
$db->query("SELECT t.*, ts.start_time, ts.end_time, ts.period_no, ts.label AS slot_name,
                   s.subject_name, s.subject_code, $staffName as teacher_name, st.passport
            FROM timetable_entries t
            JOIN timetable_slots ts ON t.slot_id = ts.id
            JOIN timetable_configs tc ON ts.config_id = tc.id
            JOIN subjects s ON t.subject_id = s.id
            LEFT JOIN staff st ON t.teacher_id = st.id
            WHERE t.id = :id AND tc.class_id = :cid
            LIMIT 1");
$db->bind(':id', $entryId);
$db->bind(':cid', $classId);
$entry = $db->single();

if (!$entry) {
    setFlashAndReload('That lesson is not part of your timetable.', 'error', 'timetable');
}

$duration = (int) round((strtotime((string) $entry->end_time) - strtotime((string) $entry->start_time)) / 60);
$periodLabel = (string) ($entry->slot_name ?? ('Period ' . ($entry->period_no ?? '—')));
$teacherName = trim((string) ($entry->teacher_name ?? ''));
if ($teacherName === '') { $teacherName = 'Unassigned'; }

render_student_header('Lesson Detail');

student_page_header(
    (string) ($entry->subject_name ?? 'Lesson'),
    'Timetable slot breakdown and teaching staff.',
    '<a href="timetable" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline"><i class="fas fa-arrow-left text-xs"></i> Back to Timetable</a>'
);
?>

<div class="card m-0">
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
        <div>
            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider m-0 mb-1.5">Subject Code</p>
            <p class="text-sm font-semibold text-[#3a4250] m-0"><?php echo htmlspecialchars((string) ($entry->subject_code ?? '—'), ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
        <div>
            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider m-0 mb-1.5">Period</p>
            <p class="text-sm font-semibold text-[#3a4250] m-0"><?php echo htmlspecialchars($periodLabel, ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
        <div>
            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider m-0 mb-1.5">Duration</p>
            <p class="text-sm font-semibold text-[#3a4250] m-0"><?php echo $duration; ?> mins</p>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mt-6 pt-6 border-t border-[#E6E8EC]">
        <div>
            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider m-0 mb-1.5">Day</p>
            <p class="text-sm font-semibold text-[#3a4250] m-0"><?php echo htmlspecialchars((string) ($entry->day_of_week ?? '—'), ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
        <div>
            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider m-0 mb-1.5">Time</p>
            <p class="text-sm font-semibold text-[#3a4250] m-0">
                <?php echo date('H:i', strtotime((string) $entry->start_time)); ?> &ndash; <?php echo date('H:i', strtotime((string) $entry->end_time)); ?>
            </p>
        </div>
    </div>
</div>

<div class="card m-0">
    <h3 class="m-0 mb-4">Teaching Staff</h3>
    <div class="flex items-center gap-4 flex-wrap">
        <div class="w-12 h-12 rounded-xl overflow-hidden border border-[#E6E8EC] shrink-0 bg-[#f7f8fa] flex items-center justify-center">
            <?php if (!empty($entry->passport)): ?>
                <img src="<?php echo htmlspecialchars(passport_url((string) $entry->passport), ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-full object-cover" alt="">
            <?php else: ?>
                <i class="fas fa-user text-[#9aa3b0]"></i>
            <?php endif; ?>
        </div>
        <div>
            <p class="text-[13px] font-semibold text-[#3a4250] m-0"><?php echo htmlspecialchars($teacherName, ENT_QUOTES, 'UTF-8'); ?></p>
            <p class="text-[11px] text-[#9aa3b0] m-0 mt-0.5">Subject Instructor</p>
        </div>
        <a href="materials" class="ml-auto inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-semibold text-white no-underline transition-all shadow-sm" style="background:var(--brand-blue);">
            <i class="fas fa-book-open text-xs"></i> Lesson Materials
        </a>
    </div>
</div>

<?php render_student_footer(); ?>
