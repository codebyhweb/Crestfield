<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$db = new Database();
$staff_id = $_SESSION['staff_id'];

// Handle Submission
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') == 'POST' && isset($_POST['save_assignment'])) {
    $uuid = bin2hex(random_bytes(16));
    $title = trim($_POST['title'] ?? '');
    $subjectId = (int)($_POST['subject_id'] ?? 0);
    $classId = (int)($_POST['class_id'] ?? 0);
    $week = (int)($_POST['week'] ?? 1);
    $term = trim($_POST['term'] ?? (function_exists('activeTerm') ? activeTerm() : 'First Term'));
    $dueDate = trim($_POST['due_date'] ?? date('Y-m-d')) . ' ' . trim($_POST['due_time'] ?? '23:59:00');
    $marks = (float)($_POST['marks'] ?? 20);
    $session = function_exists('activeSession') ? activeSession() : '2026/2027';
    $instructions = trim($_POST['instructions'] ?? '');

    $db->query("INSERT INTO academic_materials (uuid, title, subject_id, class_id, term, session, week_no, material_type, instructions, due_date, max_score, uploaded_by) 
                VALUES (:uuid, :title, :sid, :cid, :term, :sess, :week, 'Assignment', :instruction, :due, :marks, :mid)");
    $db->bind(':uuid', $uuid);
    $db->bind(':title', $title);
    $db->bind(':sid', $subjectId);
    $db->bind(':cid', $classId);
    $db->bind(':term', $term);
    $db->bind(':sess', $session);
    $db->bind(':week', $week);
    $db->bind(':instruction', $instructions);
    $db->bind(':due', $dueDate);
    $db->bind(':marks', $marks);
    $db->bind(':mid', $staff_id);
    $db->execute();

    $_SESSION['flash_msg'] = "Assignment '$title' successfully published!";
    $_SESSION['flash_type'] = "success";
    redirect('/staff/materials');
}

/*
 * Subjects + classes come from the teacher's OWN per-class pairs
 * (`staff_class_subjects`). `staffCurriculumSubjects()` is deliberately NOT used
 * here: it also folds in every subject mapped to the assigned classes, so a
 * teacher taking one subject in a class could post work for the whole
 * curriculum. The shared snippet derives both lists from the same pairs so the
 * class and subject dropdowns can never disagree.
 */
require __DIR__ . '/materials-scope.php';

render_header("New Assignment");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Post New Assignment</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Design and publish tasks with grading rubrics and strict submission deadlines.</p>
            </div>
        </div>
        <a href="/staff/materials" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-arrow-left text-xs"></i> Back to Library
        </a>
    </div>

    <form action="" method="POST" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

        <!-- LEFT COLUMN: SETTINGS (4 COLS) -->
        <div class="lg:col-span-4 space-y-6">
            <div class="card p-5">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-4 m-0 flex items-center gap-2">
                    <i class="fas fa-sliders-h text-amber-500"></i> Task Parameters
                </h3>
                <div class="space-y-4">
                    <div>
                        <label style="margin-top:0;">Subject <span class="text-red-500">*</span></label>
                        <select name="subject_id" required>
                            <option value="">— Select Subject —</option>
                            <?php foreach($subjs as $s): ?>
                                <option value="<?php echo $s->id; ?>"><?php echo htmlspecialchars($s->subject_name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label style="margin-top:0;">Target Class <span class="text-red-500">*</span></label>
                        <select name="class_id" required>
                            <option value="">— Select Class —</option>
                            <?php foreach($cls as $c): ?>
                                <option value="<?php echo $c->id; ?>">
                                    <?php echo htmlspecialchars($c->class_name . (!empty($c->arm) ? ' ' . $c->arm : '')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label style="margin-top:0;">Max Marks</label>
                            <input type="number" name="marks" value="20" min="1" max="100" required>
                        </div>
                        <div>
                            <label style="margin-top:0;">Week #</label>
                            <input type="number" name="week" value="1" min="1" max="14" required>
                        </div>
                    </div>

                    <div>
                        <label style="margin-top:0;">Term</label>
                        <select name="term">
                            <option value="First Term">First Term</option>
                            <option value="Second Term">Second Term</option>
                            <option value="Third Term">Third Term</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- DEADLINE -->
            <div class="card p-5">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-4 m-0 flex items-center gap-2">
                    <i class="fas fa-clock text-rose-500"></i> Submission Deadline
                </h3>
                <div class="space-y-3">
                    <div>
                        <label style="margin-top:0;">Due Date <span class="text-red-500">*</span></label>
                        <input type="date" name="due_date" value="<?php echo date('Y-m-d', strtotime('+3 days')); ?>" required>
                    </div>
                    <div>
                        <label style="margin-top:0;">Cutoff Time</label>
                        <input type="time" name="due_time" value="23:59">
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT COLUMN: CONTENT & INSTRUCTIONS (8 COLS) -->
        <div class="lg:col-span-8 space-y-6">
            <div class="card p-6">
                <h3 class="text-base font-bold text-slate-800 mb-4 m-0 flex items-center gap-2" style="font-family:'Marcellus',serif;">
                    <i class="fas fa-tasks text-brand-blue"></i> Assignment Details & Instructions
                </h3>

                <div class="space-y-4">
                    <div>
                        <label style="margin-top:0;">Assignment Title / Topic <span class="text-red-500">*</span></label>
                        <input type="text" name="title" required placeholder="e.g. Practical Exercise on Quadratic Equations">
                    </div>

                    <div>
                        <label style="margin-top:0;">Detailed Instructions / Questions <span class="text-red-500">*</span></label>
                        <textarea name="instructions" rows="12" required placeholder="Type the questions, expectations, guidelines, and formatting rules for your students..."></textarea>
                    </div>
                </div>

                <div class="pt-6 border-t border-slate-100 flex items-center justify-end gap-3 mt-4">
                    <a href="/staff/materials" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-semibold hover:bg-slate-200">
                        Cancel
                    </a>
                    <button type="submit" name="save_assignment" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-6 py-2.5 rounded-xl shadow transition-all cursor-pointer">
                        <i class="fas fa-paper-plane text-xs"></i> Publish Assignment
                    </button>
                </div>
            </div>
        </div>

    </form>
</div>

<?php render_footer(); ?>
