<?php
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if (!isset($_SESSION['student_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$sid = (int) $_SESSION['student_id'];
$classId = (int) ($_SESSION['class_id'] ?? 0);
$active_term = $_GET['term'] ?? currentTermName();
// The filter carries a subject UUID (not a numeric id).
$subject_filter = (string) ($_GET['subject'] ?? 'All');
$subjectFilterId = ($subject_filter !== '' && $subject_filter !== 'All')
    ? resolveSubjectId($db, $subject_filter)
    : 0;

// 1. Fetch Registered Subjects for the Class
$db->query("SELECT DISTINCT sub.id, sub.subject_name
            FROM class_subjects cs
            JOIN subjects sub ON cs.subject_id = sub.id
            WHERE cs.class_id = :cid
            ORDER BY sub.subject_name");
$db->bind(':cid', $classId);
$subjects = $db->resultSet() ?: [];

// 2. Fetch Learning Materials
// LEFT JOINs so material without a recorded staff/subject still shows up.
$query = "SELECT a.*, TRIM(CONCAT_WS(' ', st.first_name, st.last_name)) as teacher_name, sub.subject_name
          FROM assignments a
          LEFT JOIN staff st ON a.staff_id = st.id
          LEFT JOIN subjects sub ON a.subject_id = sub.id
          WHERE a.class_id = :cid AND a.type IN ('Material', 'Notes')";

if ($subjectFilterId > 0) { $query .= " AND a.subject_id = :sid"; }

$query .= " ORDER BY a.created_at DESC";

$db->query($query);
$db->bind(':cid', $classId);
if ($subjectFilterId > 0) { $db->bind(':sid', $subjectFilterId); }
$materials = $db->resultSet() ?: [];

$actions = '<select onchange="location = this.value;" class="px-3 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] outline-none cursor-pointer">'
    . '<option value="?term=' . urlencode((string) $active_term) . '&subject=All">All Subjects</option>';
foreach ($subjects as $s) {
    $sUuid = subjectUuid($db, (int) $s->id);
    $selected = ($subjectFilterId > 0 && $subjectFilterId === (int) $s->id) ? ' selected' : '';
    $actions .= '<option value="?term=' . urlencode((string) $active_term) . '&subject=' . rawurlencode($sUuid) . '"' . $selected . '>'
        . htmlspecialchars((string) $s->subject_name, ENT_QUOTES, 'UTF-8') . '</option>';
}
$actions .= '</select>';

render_student_header("Materials");

student_page_header(
    'Learning Materials',
    'Notes, resources and reference documents shared by your educators.',
    $actions
);
?>

<?php if (empty($materials)): ?>
    <div class="card m-0">
        <?php echo student_empty_state('fa-book', 'No learning materials have been shared for the selected subject yet.'); ?>
    </div>
<?php else: ?>
<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
    <?php foreach ($materials as $m): ?>
    <div class="card m-0 flex flex-col">
        <div class="flex justify-between items-start gap-3 mb-4">
            <div class="w-10 h-10 rounded-xl bg-purple-50 text-purple-700 flex items-center justify-center shrink-0">
                <i class="fas fa-book-bookmark"></i>
            </div>
            <span class="inline-flex px-2.5 py-1 rounded-md text-[11px] font-semibold bg-[#f7f8fa] border border-[#E6E8EC] text-[#5a6678]">
                <?php echo htmlspecialchars((string) ($m->type ?? 'Material'), ENT_QUOTES, 'UTF-8'); ?>
            </span>
        </div>

        <h3 class="m-0 mb-2 text-[15px] leading-snug"><?php echo htmlspecialchars((string) $m->title, ENT_QUOTES, 'UTF-8'); ?></h3>

        <p class="text-[11px] text-[#9aa3b0] m-0 mb-3">
            <?php echo htmlspecialchars((string) ($m->subject_name ?? '—'), ENT_QUOTES, 'UTF-8'); ?>
            <?php if (!empty($m->teacher_name)): ?>
                &middot; <?php echo htmlspecialchars((string) $m->teacher_name, ENT_QUOTES, 'UTF-8'); ?>
            <?php endif; ?>
        </p>

        <div class="bg-[#f7f8fa] border border-[#E6E8EC] rounded-xl p-3.5 mb-4 flex-grow">
            <p class="text-[12.5px] text-[#5a6678] leading-relaxed m-0 line-clamp-3">
                <?php echo htmlspecialchars(strip_tags((string) ($m->description ?? '')), ENT_QUOTES, 'UTF-8'); ?>
            </p>
        </div>

        <p class="text-[11px] text-[#9aa3b0] m-0 mb-3">
            <i class="fas fa-clock mr-1.5"></i>
            Added <?php echo !empty($m->created_at) ? date('M d, Y', strtotime((string) $m->created_at)) : '—'; ?>
        </p>

        <div class="flex items-center gap-2 mt-auto">
            <?php if (!empty($m->file_path)): ?>
                <a href="<?php echo htmlspecialchars((string) $m->file_path, ENT_QUOTES, 'UTF-8'); ?>" download
                   class="flex-1 text-center py-2.5 rounded-xl text-xs font-semibold text-white no-underline transition-all shadow-sm"
                   style="background:var(--brand-blue);">
                    <i class="fas fa-download mr-1.5"></i> Download
                </a>
            <?php else: ?>
                <span class="flex-1 text-center py-2.5 rounded-xl text-xs font-semibold bg-[#f7f8fa] border border-[#E6E8EC] text-[#9aa3b0]">
                    No file attached
                </span>
            <?php endif; ?>
            <a href="/student/academics/assignment/<?php echo rawurlencode(rowUuid($db, 'assignments', (int) $m->id)); ?>"
               class="w-10 h-10 rounded-xl bg-white border border-[#E6E8EC] text-[#5a6678] hover:bg-slate-50 flex items-center justify-center no-underline transition-all"
               title="View details">
                <i class="fas fa-circle-info"></i>
            </a>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php render_student_footer(); ?>
