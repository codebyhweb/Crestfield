<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$staff_id = $_SESSION['staff_id'];
$db = new Database();

$submissionId = resolveUuidId($db, 'material_submissions', (string) ($_GET['submission_id'] ?? ''));
if ($submissionId <= 0) { 
    redirect('/staff/materials'); 
}

// 1. Fetch Submission Detail
$db->query("SELECT ms.*, CONCAT(s.first_name, ' ', s.last_name) as full_name, s.admission_no, s.student_id as student_code,
                   am.id as material_id, am.title as assignment_title, am.max_score, am.instructions 
            FROM material_submissions ms 
            JOIN students s ON ms.student_id = s.id 
            JOIN academic_materials am ON ms.material_id = am.id 
            WHERE ms.id = :id LIMIT 1");
$db->bind(':id', $submissionId);
$sub = $db->single();

if (!$sub) {
    redirect('/staff/materials', 'Submission not found.', 'error');
}

// Handle Grading
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_grade'])) {
    $score = (float)($_POST['score'] ?? 0);
    $remarks = trim($_POST['remarks'] ?? '');

    $db->query("UPDATE material_submissions 
                SET score = :score, 
                    obtained_score = :score2, 
                    grade = :score3,
                    remarks = :remarks, 
                    feedback = :remarks2,
                    staff_feedback = :remarks3,
                    status = 'Graded', 
                    graded_at = NOW(), 
                    graded_by = :mid 
                WHERE id = :id");
    $db->bind(':score', $score);
    $db->bind(':score2', $score);
    $db->bind(':score3', $score);
    $db->bind(':remarks', $remarks);
    $db->bind(':remarks2', $remarks);
    $db->bind(':remarks3', $remarks);
    $db->bind(':mid', $staff_id);
    $db->bind(':id', $submissionId);
    $db->execute();

    $_SESSION['flash_msg'] = "Assessment evaluation for " . htmlspecialchars($sub->full_name) . " saved successfully!";
    $_SESSION['flash_type'] = "success";
    redirect('/staff/materials/submissions?id=' . urlencode($sub->material_id));
}

$currentScore = $sub->score ?? ($sub->obtained_score ?? 0);
$currentFeedback = $sub->remarks ?? ($sub->feedback ?? ($sub->staff_feedback ?? ''));

render_header("Grading");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Grade Submission &mdash; <?php echo htmlspecialchars($sub->full_name); ?>
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Task: <strong class="text-brand-blue"><?php echo htmlspecialchars($sub->assignment_title); ?></strong> &middot; 
                    Student ID: <strong class="text-brand-blue font-mono"><?php echo htmlspecialchars($sub->admission_no ?? $sub->student_code); ?></strong>
                </p>
            </div>
        </div>
        <a href="/staff/materials/submissions/<?php echo rawurlencode(rowUuid($db, 'academic_materials', (int) $sub->material_id)); ?>" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-arrow-left text-xs"></i> Back to Submissions
        </a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

        <!-- LEFT COLUMN: STUDENT SUBMISSION (7 COLS) -->
        <div class="lg:col-span-7 space-y-6">

            <!-- SUBMISSION WORK CARD -->
            <div class="card p-6">
                <h3 class="text-base font-bold text-slate-800 mb-4 m-0 flex items-center gap-2" style="font-family:'Marcellus',serif;">
                    <i class="fas fa-file-signature text-brand-blue"></i> Student Response
                </h3>

                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-700 leading-relaxed min-h-[220px] whitespace-pre-wrap">
                    <?php 
                        $text = $sub->submission_text ?? ($sub->answer_text ?? '');
                        echo !empty($text) ? htmlspecialchars($text) : "No text response submitted. The student may have submitted an offline worksheet or an uploaded file.";
                    ?>
                </div>

                <?php 
                    $file = $sub->file_path ?? ($sub->answer_file ?? '');
                    if (!empty($file)): 
                ?>
                    <div class="mt-4 p-3.5 rounded-xl bg-blue-50 border border-blue-200 flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <i class="fas fa-paperclip text-brand-blue text-base"></i>
                            <div>
                                <span class="text-xs font-bold text-slate-800 block">Attached Student Work</span>
                                <span class="text-[11px] text-slate-500 font-mono"><?php echo htmlspecialchars(basename($file)); ?></span>
                            </div>
                        </div>
                        <a href="/uploads/submissions/<?php echo htmlspecialchars($file); ?>" target="_blank" class="px-3 py-1.5 rounded-lg bg-brand-blue text-white text-xs font-semibold hover:bg-brand-blue/90 transition-all flex items-center gap-1.5 shadow-sm">
                            <i class="fas fa-download text-[11.5px]"></i> Download
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <!-- TASK INSTRUCTIONS REFERENCE -->
            <div class="card p-5">
                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3 m-0 flex items-center gap-2">
                    <i class="fas fa-info-circle text-amber-500"></i> Original Assignment Brief
                </h4>
                <div class="text-xs text-slate-600 leading-relaxed whitespace-pre-wrap">
                    <?php echo htmlspecialchars($sub->instructions); ?>
                </div>
            </div>

        </div>

        <!-- RIGHT COLUMN: MARKING FORM (5 COLS) -->
        <div class="lg:col-span-5 space-y-6">
            <form action="" method="POST" class="card p-6">
                <h3 class="text-base font-bold text-slate-800 mb-4 m-0 flex items-center gap-2" style="font-family:'Marcellus',serif;">
                    <i class="fas fa-check-circle text-emerald-600"></i> Grading & Feedback
                </h3>

                <div class="space-y-4">
                    <div>
                        <label style="margin-top:0;">Score Awarded (Max: <?php echo (int)($sub->max_score ?? 20); ?>) <span class="text-red-500">*</span></label>
                        <div class="flex items-center gap-3">
                            <input type="number" name="score" value="<?php echo htmlspecialchars($currentScore); ?>" min="0" max="<?php echo (int)($sub->max_score ?? 100); ?>" step="0.5" required class="w-32 text-xl font-bold text-center text-brand-blue">
                            <span class="text-sm font-semibold text-slate-400">/ <?php echo (int)($sub->max_score ?? 20); ?> Marks</span>
                        </div>
                    </div>

                    <div>
                        <label style="margin-top:0;">Teacher's Comments & Feedback</label>
                        <textarea name="remarks" rows="6" placeholder="Provide constructive comments to guide the student's mastery..."><?php echo htmlspecialchars($currentFeedback); ?></textarea>
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-2">
                        <a href="/staff/materials/submissions/<?php echo rawurlencode(rowUuid($db, 'academic_materials', (int) $sub->material_id)); ?>" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-semibold hover:bg-slate-200">
                            Cancel
                        </a>
                        <button type="submit" name="save_grade" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-5 py-2.5 rounded-xl shadow transition-all cursor-pointer">
                            <i class="fas fa-check-double text-xs"></i> Save Grade
                        </button>
                    </div>
                </div>
            </form>
        </div>

    </div>

</div>

<?php render_footer(); ?>
