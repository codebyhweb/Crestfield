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
$db->query("SELECT s.*, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS full_name, sa.class_id, sa.arm, c.class_name 
            FROM parent_student ps
            JOIN students s ON ps.student_id = s.id
            JOIN student_academic sa ON s.id = sa.student_id
            JOIN classes c ON sa.class_id = c.id
            WHERE ps.parent_id = :pid AND s.id = :sid");
$db->bind(':pid', $pid);
$db->bind(':sid', $sid);
$student = $db->single();

if(!$student) { header("Location: ../dashboard"); exit(); }

// 2. Fetch Weekly Matrix
require_once __DIR__ . '/../../core/Students.php';
$entries = student_timetable_rows($db, (int) $student->class_id, currentSessionName(), currentTermName());

$matrix = [];
foreach($entries as $e) {
    if(!isset($matrix[$e->day_of_week])) $matrix[$e->day_of_week] = [];
    $matrix[$e->day_of_week][] = $e;
}

render_parent_header("Learning Matrix: " . $student->full_name);
?>

    
    <!-- HEADER -->
    <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center mb-6 gap-5">
<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="<?php echo parentChildUrl($db, $sid); ?>" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Child Overview
    </a>
</nav>

<?php parent_page_header('Teaching Timetable', 'Weekly period allocations for this class.'); ?>

<div class="space-y-4">
    <?php foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'] as $day): ?>
        <div class="card m-0">
            <div class="flex items-center justify-between gap-3 mb-3 pb-2 border-b border-brand-border">
                <h4 class="m-0 text-[13px] font-semibold text-brand-blue"><?php echo $day; ?></h4>
                <span class="text-[12px] text-[#9aa3b0]"><?php echo count($matrix[$day] ?? []); ?> period<?php echo count($matrix[$day] ?? []) === 1 ? '' : 's'; ?></span>
            </div>

            <?php if (empty($matrix[$day])): ?>
                <p class="m-0 text-[13px] text-[#9aa3b0]">No periods scheduled.</p>
            <?php else: ?>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <?php foreach ($matrix[$day] as $row): ?>
                        <div class="p-3 rounded-xl bg-[#f7f8fa] border border-[#E6E8EC]">
                            <p class="m-0 text-[11px] font-semibold text-[#9aa3b0]">
                                <?php echo date('H:i', strtotime($row->start_time)); ?>&ndash;<?php echo date('H:i', strtotime($row->end_time)); ?>
                            </p>
                            <p class="m-0 mt-1 text-[13px] font-semibold text-[#3a4250]"><?php echo htmlspecialchars((string) $row->subject_name, ENT_QUOTES, 'UTF-8'); ?></p>
                            <a href="<?php echo parentChildUrl($db, $sid, 'session/' . rawurlencode(rowUuid($db, 'timetable_entries', (int) $row->id))); ?>"
                               class="mt-2 inline-flex items-center gap-1.5 text-[12px] font-semibold no-underline text-brand-blue hover:opacity-70 transition-opacity">
                                <i class="fas fa-circle-info text-[11px]"></i> Details
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<?php render_parent_footer(); ?>
