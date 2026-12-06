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

if(!$student) { header("Location: ../dashboard"); exit(); }

// 2. Fetch Learning Resources
$db->query("SELECT m.*, sub.subject_name
            FROM assignments m
            JOIN subjects sub ON m.subject_id = sub.id
            WHERE m.class_id = :cid AND m.type IN ('Material', 'Notes')
            ORDER BY m.created_at DESC");
$db->bind(':cid', $student->class_id);
$materials = $db->resultSet();

render_parent_header("Materials");
?>

<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="<?php echo parentChildUrl($db, $sid); ?>" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Child Overview
    </a>
</nav>

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6">
    <?php parent_page_header('Learning Materials', 'Notes and resources shared by your child\'s teachers.'); ?>
    <span class="pill pill-blue shrink-0">
        <i class="fas fa-book-open text-[10px]"></i> <?php echo count($materials); ?> material<?php echo count($materials) === 1 ? '' : 's'; ?>
    </span>
</div>

<?php if (empty($materials)): ?>
    <?php echo parent_empty_state('fa-folder-open', 'No materials have been shared for this class yet.'); ?>
<?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        <?php foreach ($materials as $m): ?>
            <div class="card m-0 flex flex-col">
                <div class="flex items-center gap-3 mb-3">
                    <span class="w-11 h-11 rounded-xl bg-[#eef2f7] text-brand-blue flex items-center justify-center shrink-0">
                        <i class="fas fa-file-lines"></i>
                    </span>
                    <div class="min-w-0">
                        <h4 class="m-0 text-[14px] font-semibold text-[#3a4250] leading-snug"><?php echo htmlspecialchars((string) $m->title, ENT_QUOTES, 'UTF-8'); ?></h4>
                        <p class="m-0 mt-0.5 text-[12px] text-[#9aa3b0]"><?php echo htmlspecialchars((string) $m->subject_name, ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                </div>

                <p class="m-0 mb-4 flex-grow text-[13px] leading-relaxed text-[#5a6678]">
                    <?php echo htmlspecialchars((string) ($m->description ?: 'No description provided.'), ENT_QUOTES, 'UTF-8'); ?>
                </p>

                <a href="<?php echo htmlspecialchars((string) $m->file_path, ENT_QUOTES, 'UTF-8'); ?>" download
                   class="btn-view justify-center w-full">
                    <i class="fas fa-download text-[11px]"></i> Download
                </a>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php render_parent_footer(); ?>
