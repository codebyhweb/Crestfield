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
$db->query("SELECT a.*, TRIM(CONCAT_WS(' ', st.first_name, st.last_name)) as teacher_name, sub.subject_name, sub.subject_code 
            FROM assignments a
            JOIN staff st ON a.staff_id = st.id
            JOIN subjects sub ON a.subject_id = sub.id
            WHERE a.id = :tid");
$db->bind(':tid', $taskId);
$item = $db->single();

if(!$item) { header("Location: assignments"); exit(); }

$isOverdue = (strtotime((string) $item->due_date) < time());
$dueLabel  = date('M d, Y', strtotime((string) $item->due_date));

render_student_header($item->title);

student_page_header(
    (string) $item->title,
    trim(((string) ($item->subject_name ?? '')) . ' · ' . ((string) ($item->type ?? ''))),
    '<a href="assignments" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline"><i class="fas fa-arrow-left text-xs"></i> Back to Assignments</a>'
);
?>

<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-award"></i></div>
        <div>
            <div class="stat-number" style="font-size:1.35rem;"><?php echo htmlspecialchars((string) ($item->mark_allocation ?? '0'), ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="stat-label">Mark Allocation</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic <?php echo $isOverdue ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-700'; ?>">
            <i class="fas <?php echo $isOverdue ? 'fa-clock' : 'fa-hourglass-half'; ?>"></i>
        </div>
        <div>
            <div class="stat-number" style="font-size:1.15rem; color:<?php echo $isOverdue ? '#dc2626' : '#006808'; ?>;"><?php echo $dueLabel; ?></div>
            <div class="stat-label"><?php echo $isOverdue ? 'Past Due' : 'Due Date'; ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-[#eef2f7]" style="color:var(--brand-blue);"><i class="fas fa-chalkboard-user"></i></div>
        <div>
            <div class="stat-number" style="font-size:0.95rem;"><?php echo htmlspecialchars((string) ($item->teacher_name ?? 'Unassigned'), ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="stat-label">Subject Teacher</div>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">

    <div class="lg:col-span-2 space-y-6">
        <div class="card m-0">
            <h3 class="m-0 mb-4">Instructions</h3>
            <div class="bg-[#f7f8fa] border border-[#E6E8EC] rounded-xl p-5">
                <div class="text-[13px] text-[#5a6678] leading-relaxed">
                    <?php echo nl2br(htmlspecialchars((string) ($item->description ?? ''), ENT_QUOTES, 'UTF-8')); ?>
                </div>
            </div>
        </div>

        <?php if (!empty($item->file_path)): ?>
        <div class="card m-0">
            <div class="flex items-center justify-between gap-4 flex-wrap">
                <div class="flex items-center gap-3">
                    <div class="w-11 h-11 bg-emerald-50 text-emerald-700 rounded-xl flex items-center justify-center shrink-0">
                        <i class="fas fa-file-arrow-down"></i>
                    </div>
                    <div>
                        <p class="text-[13px] font-semibold text-[#3a4250] m-0">Attached Resource</p>
                        <p class="text-[11px] text-[#9aa3b0] m-0 mt-0.5">Download the material for this task</p>
                    </div>
                </div>
                <a href="<?php echo htmlspecialchars((string) $item->file_path, ENT_QUOTES, 'UTF-8'); ?>" download
                   class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-semibold text-white no-underline shadow-sm" style="background:var(--brand-blue);">
                    <i class="fas fa-download text-xs"></i> Download
                </a>
            </div>
        </div>
        <?php endif; ?>

        <div class="card m-0">
            <h3 class="m-0 mb-3">Submit Your Work</h3>
            <p class="text-[13px] text-[#5a6678] m-0 mb-4">
                <?php echo $isOverdue
                    ? 'The submission window has closed. Contact your teacher if you still need to hand this in.'
                    : 'Upload your completed work before the due date.'; ?>
            </p>
            <a href="/student/academics/assignment/submit/<?php echo rawurlencode(rowUuid($db, 'assignments', (int) $item->id)); ?>"
               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-semibold text-white no-underline shadow-sm" style="background:<?php echo $isOverdue ? '#9aa3b0' : 'var(--brand-blue)'; ?>;">
                <i class="fas fa-upload text-xs"></i> <?php echo $isOverdue ? 'View Submission' : 'Open Submission'; ?>
            </a>
        </div>
    </div>

    <div class="space-y-6">
        <div class="card m-0">
            <h3 class="m-0 mb-3">Deadline</h3>
            <p class="text-xl font-bold text-[#3a4250] m-0 mb-2"><?php echo $dueLabel; ?></p>
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-bold border"
                  style="color:<?php echo $isOverdue ? '#b91c1c' : '#006808'; ?>; border-color:<?php echo $isOverdue ? '#b91c1c33' : '#00680833'; ?>; background:<?php echo $isOverdue ? '#b91c1c14' : '#00680814'; ?>;">
                <?php echo $isOverdue ? 'Window Closed' : 'Window Open'; ?>
            </span>
        </div>

        <div class="card m-0">
            <h3 class="m-0 mb-3">Subject</h3>
            <p class="text-[13px] font-semibold text-[#3a4250] m-0"><?php echo htmlspecialchars((string) ($item->subject_name ?? '—'), ENT_QUOTES, 'UTF-8'); ?></p>
            <p class="text-[11px] text-[#9aa3b0] m-0 mt-0.5"><?php echo htmlspecialchars((string) ($item->subject_code ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
    </div>

</div>

<?php render_student_footer(); ?>
