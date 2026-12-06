<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['student_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$sid = $_SESSION['student_id'];
$taskId = $_GET['id'] ?? null;

if(!$taskId) { header("Location: assignments"); exit(); }

// Fetch Assignment Intelligence
$db->query("SELECT a.*, sub.subject_name 
            FROM assignments a
            JOIN subjects sub ON a.subject_id = sub.id
            WHERE a.id = :tid");
$db->bind(':tid', $taskId);
$item = $db->single();

if(!$item) { header("Location: assignments"); exit(); }

// Check for existing submission
$db->query("SELECT * FROM assignment_submissions WHERE assignment_id = :aid AND student_id = :sid");
$db->bind(':aid', $taskId);
$db->bind(':sid', $sid);
$existingSub = $db->single();

render_student_header("Submit: " . $item->title);

student_page_header(
    'Submit Your Work',
    trim(((string) ($item->subject_name ?? '')) . ' · ' . ((string) ($item->title ?? ''))),
    '<a href="/student/academics/assignment/' . rawurlencode(rowUuid($db, 'assignments', (int) $taskId)) . '" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline"><i class="fas fa-arrow-left text-xs"></i> Back to Task</a>'
);
?>

<?php if ($existingSub): ?>
    <div class="card m-0 max-w-2xl">
        <div class="text-center mb-6">
            <div class="w-16 h-16 bg-emerald-50 text-emerald-700 rounded-full flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-circle-check text-2xl"></i>
            </div>
            <h3 class="m-0 mb-2">Submission Received</h3>
            <p class="text-[13px] text-[#5a6678] m-0">
                Your work was recorded on <?php echo date('M d, Y \a\t H:i', strtotime((string) $existingSub->submitted_at)); ?>.
            </p>
        </div>

        <div class="bg-[#f7f8fa] p-5 rounded-xl border border-[#E6E8EC]">
            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider m-0 mb-3 pb-3 border-b border-[#E6E8EC]">Teacher Feedback</p>
            <?php if (($existingSub->status ?? '') === 'Graded'): ?>
                <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                    <div>
                        <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider m-0 mb-1">Score</p>
                        <p class="text-2xl font-bold m-0" style="color:#006808;">
                            <?php echo htmlspecialchars((string) ($existingSub->grade ?? '—'), ENT_QUOTES, 'UTF-8'); ?>
                            <span class="text-sm font-medium text-slate-400">/ <?php echo htmlspecialchars((string) ($item->mark_allocation ?? '—'), ENT_QUOTES, 'UTF-8'); ?></span>
                        </p>
                    </div>
                    <div class="flex-grow md:ml-8 p-4 bg-white rounded-xl border border-[#E6E8EC]">
                        <p class="text-[13px] text-[#5a6678] leading-relaxed m-0">
                            <?php echo htmlspecialchars((string) ($existingSub->teacher_feedback ?? 'No written feedback was left.'), ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                    </div>
                </div>
            <?php else: ?>
                <p class="text-[13px] text-[#5a6678] m-0">
                    Your submission is awaiting grading. Feedback will appear here once your teacher has reviewed it.
                </p>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <form action="process_submission.php" method="POST" enctype="multipart/form-data" class="card m-0 max-w-2xl">
        <input type="hidden" name="assignment_id" value="<?php echo (int) $taskId; ?>">

        <div class="mb-5">
            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Your Response</label>
            <textarea name="submission_text" rows="8" placeholder="Type your answer or describe the work you are submitting..."
                      class="w-full bg-[#f7f8fa] border border-[#E6E8EC] rounded-xl p-4 text-[13px] text-[#3a4250] outline-none focus:border-brand-blue transition-all"></textarea>
        </div>

        <div class="mb-6">
            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Attach a File (PDF or image)</label>
            <div class="bg-[#f7f8fa] border-2 border-dashed border-[#E6E8EC] rounded-xl p-8 text-center hover:border-brand-blue/40 transition-all cursor-pointer relative">
                <input type="file" name="submission_file"
                       accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.webp"
                       data-upload="coursework" data-upload-max="10"
                       class="absolute inset-0 opacity-0 cursor-pointer">
                <i class="fas fa-cloud-arrow-up text-2xl text-[#9aa3b0] mb-3 block"></i>
                <p class="text-[13px] font-semibold text-[#5a6678] m-0">Click to choose a file</p>
                <p class="text-[11px] text-[#9aa3b0] m-0 mt-1">PDF, Word or image &middot; maximum 10&nbsp;MB</p>
            </div>
        </div>

        <button type="submit" class="w-full text-white py-3 rounded-xl text-sm font-semibold transition-all shadow-sm" style="background:var(--brand-blue);">
            Submit Assignment
        </button>

        <p class="text-center text-[11px] text-[#9aa3b0] m-0 mt-4">
            Make sure your work is original and complete before submitting.
        </p>
    </form>
<?php endif; ?>

<?php render_student_footer(); ?>
