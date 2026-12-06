<?php
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if (!isset($_SESSION['student_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$sid = (int) $_SESSION['student_id'];
$classId = (int) ($_SESSION['class_id'] ?? 0);
$filter = $_GET['filter'] ?? 'All';
if (!in_array($filter, ['All', 'Assignment', 'Material'], true)) { $filter = 'All'; }

// 1. Fetch Assignments & Materials
$query = "SELECT a.*, TRIM(CONCAT_WS(' ', st.first_name, st.last_name)) as teacher_name, sub.subject_name
          FROM assignments a
          LEFT JOIN staff st ON a.staff_id = st.id
          LEFT JOIN subjects sub ON a.subject_id = sub.id
          WHERE a.class_id = :cid";

if ($filter === 'Assignment') {
    $query .= " AND a.type = 'Assignment'";
} elseif ($filter === 'Material') {
    $query .= " AND a.type IN ('Material', 'Notes')";
}

$query .= " ORDER BY a.due_date ASC, a.created_at DESC";

$db->query($query);
$db->bind(':cid', $classId);
$items = $db->resultSet() ?: [];

$tabs = '';
foreach (['All' => 'All', 'Assignment' => 'Assignments', 'Material' => 'Notes & Materials'] as $key => $label) {
    $active = ($filter === $key);
    $base = 'px-3.5 py-2 rounded-xl text-xs font-semibold no-underline transition-all ';
    if ($active) {
        $tabs .= '<a href="?filter=' . $key . '" class="' . $base . 'text-white shadow-sm" style="background:var(--brand-blue);">' . $label . '</a>';
    } else {
        $tabs .= '<a href="?filter=' . $key . '" class="' . $base . 'bg-white border border-[#E6E8EC] text-[#3a4250] hover:bg-slate-50">' . $label . '</a>';
    }
}

render_student_header("Assignments");

student_page_header(
    'Assignments & Tasks',
    'Outstanding deliverables, due dates and submitted work.',
    $tabs
);
?>

<?php if (empty($items)): ?>
    <div class="card m-0">
        <?php echo student_empty_state('fa-box-archive', 'No assignments or materials have been posted for your class yet.'); ?>
    </div>
<?php else: ?>
<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
    <?php foreach ($items as $item):
        $isAssignment = (($item->type ?? '') === 'Assignment');
        $isOverdue = ($isAssignment && !empty($item->due_date) && strtotime((string) $item->due_date) < time());
        ?>
    <div class="card m-0 flex flex-col">
        <div class="flex justify-between items-start gap-3 mb-4">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 <?php echo $isAssignment ? 'bg-blue-50 text-blue-700' : 'bg-pink-50 text-pink-600'; ?>">
                <i class="fas <?php echo $isAssignment ? 'fa-clipboard-list' : 'fa-book-open'; ?>"></i>
            </div>
            <span class="inline-flex px-2.5 py-1 rounded-md text-[11px] font-semibold border"
                  style="color:<?php echo $isOverdue ? '#b91c1c' : '#5a6678'; ?>; border-color:<?php echo $isOverdue ? '#b91c1c33' : '#E6E8EC'; ?>; background:<?php echo $isOverdue ? '#b91c1c14' : '#f7f8fa'; ?>;">
                <?php echo $isOverdue ? 'Overdue' : htmlspecialchars((string) ($item->type ?? 'Task'), ENT_QUOTES, 'UTF-8'); ?>
            </span>
        </div>

        <h3 class="m-0 mb-2 text-[15px] leading-snug"><?php echo htmlspecialchars((string) $item->title, ENT_QUOTES, 'UTF-8'); ?></h3>

        <p class="text-[11px] text-[#9aa3b0] m-0 mb-3">
            <?php echo htmlspecialchars((string) ($item->subject_name ?? '—'), ENT_QUOTES, 'UTF-8'); ?>
            <?php if (!empty($item->teacher_name)): ?>
                &middot; <?php echo htmlspecialchars((string) $item->teacher_name, ENT_QUOTES, 'UTF-8'); ?>
            <?php endif; ?>
        </p>

        <div class="bg-[#f7f8fa] border border-[#E6E8EC] rounded-xl p-3.5 mb-4 flex-grow">
            <p class="text-[12.5px] text-[#5a6678] leading-relaxed m-0 line-clamp-3">
                <?php echo htmlspecialchars(strip_tags((string) ($item->description ?? '')), ENT_QUOTES, 'UTF-8'); ?>
            </p>
        </div>

        <?php if (!empty($item->due_date)): ?>
        <p class="text-[11px] m-0 mb-3 <?php echo $isOverdue ? 'text-red-600 font-semibold' : 'text-[#9aa3b0]'; ?>">
            <i class="fas fa-calendar-day mr-1.5"></i>
            Due <?php echo date('M d, Y', strtotime((string) $item->due_date)); ?>
        </p>
        <?php endif; ?>

        <div class="flex items-center gap-2 mt-auto">
            <a href="/student/academics/assignment/<?php echo rawurlencode(rowUuid($db, 'assignments', (int) $item->id)); ?>"
               class="flex-1 text-center py-2.5 rounded-xl text-xs font-semibold text-white no-underline transition-all shadow-sm"
               style="background:var(--brand-blue);">
                View Task
            </a>
            <?php if (!empty($item->file_path)): ?>
                <a href="<?php echo htmlspecialchars((string) $item->file_path, ENT_QUOTES, 'UTF-8'); ?>" download
                   class="w-10 h-10 rounded-xl bg-white border border-[#E6E8EC] text-[#5a6678] hover:bg-slate-50 flex items-center justify-center no-underline transition-all"
                   title="Download attachment">
                    <i class="fas fa-download"></i>
                </a>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php render_student_footer(); ?>
