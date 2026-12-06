<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['parent_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$pid = $_SESSION['parent_id'];
$sid = parentChildId($db);

if(!$sid) { header("Location: ../dashboard"); exit(); }

// 1. Verify Parentship & Fetch Student Bio
$db->query("SELECT s.*, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS full_name, sa.class_id, c.class_name 
            FROM parent_student ps
            JOIN students s ON ps.student_id = s.id
            JOIN student_academic sa ON s.id = sa.student_id
            JOIN classes c ON sa.class_id = c.id
            WHERE ps.parent_id = :pid AND s.id = :sid");
$db->bind(':pid', $pid);
$db->bind(':sid', $sid);
$student = $db->single();

if(!$student) { redirect('/parent/dashboard'); }

$studentName = trim(($student->first_name ?? '') . ' ' . ($student->last_name ?? ''));

// 2. Fetch Assignments Matrix
$db->query("SELECT a.*, sub.subject_name, CONCAT(st.first_name, ' ', st.last_name) as teacher
            FROM assignments a
            JOIN subjects sub ON a.subject_id = sub.id
            LEFT JOIN staff st ON a.staff_id = st.id
            WHERE a.class_id = :cid
            ORDER BY a.due_date DESC");
$db->bind(':cid', $student->class_id);
$assignments = $db->resultSet();

render_parent_header("Assignments");
?>

    
<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="<?php echo parentChildUrl($db, $sid); ?>" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Child Overview
    </a>
</nav>

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6">
    <?php parent_page_header('Assignments', 'Homework and tasks set for your child.'); ?>
    <span class="pill pill-blue shrink-0"><i class="fas fa-book-open text-[10px]"></i> <?php echo count($assignments); ?> open</span>
</div>

<?php if (empty($assignments)): ?>
    <?php echo parent_empty_state('fa-clipboard-list', 'No assignments have been set for this class.'); ?>
<?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <?php foreach ($assignments as $a):
            $isOverdue = (strtotime((string) $a->due_date) < time());
        ?>
            <div class="card m-0 flex flex-col">
                <div class="flex items-start justify-between gap-3 mb-3">
                    <div class="min-w-0">
                        <h4 class="m-0 text-[14px] font-semibold text-[#3a4250] leading-snug"><?php echo htmlspecialchars((string) $a->title, ENT_QUOTES, 'UTF-8'); ?></h4>
                        <p class="m-0 mt-0.5 text-[12px] text-[#9aa3b0]"><?php echo htmlspecialchars((string) $a->subject_name, ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                    <span class="pill <?php echo $isOverdue ? 'pill-red' : 'pill-green'; ?> shrink-0">
                        <?php echo $isOverdue ? 'Overdue' : 'Open'; ?>
                    </span>
                </div>

                <p class="m-0 mb-4 flex-grow text-[13px] leading-relaxed text-[#5a6678]">
                    <?php echo nl2br(htmlspecialchars(mb_substr((string) $a->description, 0, 180), ENT_QUOTES, 'UTF-8')); ?>
                </p>

                <dl class="grid grid-cols-2 gap-3 mb-4 pt-3 border-t border-brand-border text-[12px]">
                    <div>
                        <dt class="m-0 text-[#9aa3b0]">Due</dt>
                        <dd class="m-0 mt-0.5 font-semibold text-[#3a4250]"><?php echo date('M j, Y', strtotime((string) $a->due_date)); ?></dd>
                    </div>
                    <div>
                        <dt class="m-0 text-[#9aa3b0]">Teacher</dt>
                        <dd class="m-0 mt-0.5 font-semibold text-[#3a4250] truncate"><?php echo htmlspecialchars((string) $a->teacher, ENT_QUOTES, 'UTF-8'); ?></dd>
                    </div>
                </dl>

                <div class="flex items-center gap-2">
                    <a href="<?php echo parentChildUrl($db, $sid, 'assignment/' . rawurlencode(rowUuid($db, 'assignments', (int) $a->id))); ?>" class="btn-view flex-grow justify-center">
                        View details <i class="fas fa-arrow-right text-[10px]"></i>
                    </a>
                    <?php if (!empty($a->file_path)): ?>
                        <a href="<?php echo htmlspecialchars((string) $a->file_path, ENT_QUOTES, 'UTF-8'); ?>" class="btn-view" title="Attachment">
                            <i class="fas fa-paperclip text-[11px]"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php render_parent_footer(); ?>
