<?php
/**
 * Parent Portal — Assignment detail
 * Canonical path: /parent/academics/assignments/{assignment id}?sid={student id}
 * Legacy (301):   /parent/academics/assignments?id=5&sid=2
 */
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if (!isset($_SESSION['parent_id'])) { header("Location: /parent/auth/login"); exit(); }

$db = new Database();
$pid = (int) $_SESSION['parent_id'];

// Canonical URL: /parent/child/<student uuid>/assignment/<assignment uuid>
$sid = parentChildId($db);
if ($sid === 0) {
    setFlashAndReload('Select a child first.', 'error', '../dashboard');
}

$assignmentId = resolveUuidId($db, 'assignments', (string) ($_GET['id'] ?? ''));
if ($assignmentId === 0) {
    setFlashAndReload('Select a task to inspect.', 'error', '../dashboard');
}

// Verify parentship
$db->query("SELECT s.*, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS full_name, sa.class_id, c.class_name, c.arm
            FROM parent_student ps
            JOIN students s ON ps.student_id = s.id
            JOIN student_academic sa ON s.id = sa.student_id
            JOIN classes c ON sa.class_id = c.id
            WHERE ps.parent_id = :pid AND s.id = :sid
            LIMIT 1");
$db->bind(':pid', $pid);
$db->bind(':sid', $sid);
$student = $db->single();

if (!$student) { setFlashAndReload('Student not linked to your account.', 'error', '../dashboard'); }

$studentName = trim(($student->first_name ?? '') . ' ' . ($student->last_name ?? ''));

// NB: `assignments` links its author via `staff_id` (there is no created_by column).
$db->query("SELECT a.*, sub.subject_name, CONCAT(st.first_name, ' ', st.last_name) as teacher
            FROM assignments a
            JOIN subjects sub ON a.subject_id = sub.id
            LEFT JOIN staff st ON a.staff_id = st.id
            WHERE a.id = :id AND a.class_id = :cid
            LIMIT 1");
$db->bind(':id', $assignmentId);
$db->bind(':cid', $student->class_id);
$assignment = $db->single();

if (!$assignment) { setFlashAndReload('Assignment not found for this class.', 'error', 'assignments?sid=' . $sid); }

// Submission (may or may not exist — the table is material_submissions and it
// keys submissions by `material_id`, not `assignment_id`)
$submission = null;
try {
    $db->query("SELECT * FROM material_submissions WHERE material_id = :aid AND student_id = :sid ORDER BY id DESC LIMIT 1");
    $db->bind(':aid', $assignmentId);
    $db->bind(':sid', $sid);
    $submission = $db->single();
} catch (Throwable $e) {
    $submission = null;
}

$isOverdue = !empty($assignment->due_date) && strtotime($assignment->due_date) < time();

render_parent_header('Assignment');
?>

<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="/parent/child/<?php echo (int) $sid; ?>/assignments" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Assignments
    </a>
</nav>

<div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 mb-6">
    <div class="min-w-0">
        <h2 class="m-0 text-xl font-bold leading-snug" style="color:var(--brand-blue); font-family:'Marcellus',serif;"><?php echo htmlspecialchars((string) $assignment->title, ENT_QUOTES, 'UTF-8'); ?></h2>
        <p class="m-0 mt-1 text-[13px] text-[#9aa3b0]">
            <?php echo htmlspecialchars((string) $assignment->subject_name, ENT_QUOTES, 'UTF-8'); ?>
            &middot; <?php echo htmlspecialchars((string) $studentName, ENT_QUOTES, 'UTF-8'); ?>
            &middot; <?php echo htmlspecialchars(trim(($student->class_name ?? '') . ' ' . ($student->arm ?? '')), ENT_QUOTES, 'UTF-8'); ?>
        </p>
    </div>
    <span class="pill <?php echo $isOverdue ? 'pill-red' : 'pill-green'; ?> shrink-0"><?php echo $isOverdue ? 'Overdue' : 'Open'; ?></span>
</div>

<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
    <div class="card m-0">
        <p class="m-0 text-[12px] text-[#9aa3b0]">Due</p>
        <p class="m-0 mt-0.5 text-[13px] font-semibold text-[#3a4250]">
            <?php echo !empty($assignment->due_date) ? date('M j, Y', strtotime((string) $assignment->due_date)) : '—'; ?>
        </p>
    </div>
    <div class="card m-0">
        <p class="m-0 text-[12px] text-[#9aa3b0]">Teacher</p>
        <p class="m-0 mt-0.5 text-[13px] font-semibold text-[#3a4250]"><?php echo htmlspecialchars((string) ($assignment->teacher ?: 'Not assigned'), ENT_QUOTES, 'UTF-8'); ?></p>
    </div>
    <div class="card m-0">
        <p class="m-0 text-[12px] text-[#9aa3b0]">Submitted</p>
        <p class="m-0 mt-0.5 text-[13px] font-semibold <?php echo $submission ? 'text-[#1F8A5B]' : 'text-[#b45309]'; ?>">
            <?php echo $submission ? 'Yes' : 'Not yet'; ?>
        </p>
    </div>
</div>

<div class="card m-0">
    <h3 class="m-0 mb-2 pb-2 border-b border-brand-border text-[13px] font-semibold text-brand-blue">Instructions</h3>
    <div class="text-[13px] leading-relaxed text-[#3a4250]">
        <?php echo nl2br(htmlspecialchars((string) ($assignment->description ?: 'No instructions given.'), ENT_QUOTES, 'UTF-8')); ?>
    </div>

    <?php if (!empty($assignment->file_path)): ?>
        <a href="<?php echo htmlspecialchars((string) $assignment->file_path, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"
           class="btn-view mt-4">
            <i class="fas fa-paperclip text-[11px]"></i> Open Attachment
        </a>
    <?php endif; ?>

    <?php if ($submission): ?>
        <div class="mt-4 pt-3 border-t border-brand-border">
            <h4 class="m-0 mb-1 text-[12px] font-semibold text-[#5a6678]">What was submitted</h4>
            <p class="m-0 text-[13px] leading-relaxed text-[#5a6678]">
                <?php echo nl2br(htmlspecialchars((string) ($submission->content ?? $submission->remarks ?? 'Submitted without notes.'), ENT_QUOTES, 'UTF-8')); ?>
            </p>
            <p class="m-0 mt-2 text-[12px] text-[#9aa3b0]">
                Score: <strong class="text-[#3a4250]"><?php echo htmlspecialchars((string) ($submission->score ?? 'Pending'), ENT_QUOTES, 'UTF-8'); ?></strong>
                <?php if (!empty($submission->created_at)): ?>
                    &middot; <?php echo date('M j, Y', strtotime((string) $submission->created_at)); ?>
                <?php endif; ?>
            </p>
        </div>
    <?php endif; ?>
</div>

<?php render_parent_footer(); ?>
