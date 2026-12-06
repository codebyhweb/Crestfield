<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['parent_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$pid = $_SESSION['parent_id'];
$sid = parentChildId($db);

// Canonical URL: /parent/child/<student uuid>/session/<entry uuid>
$entryId = resolveUuidId($db, 'timetable_entries', (string) ($_GET['id'] ?? ''));

if(!$entryId || !$sid) { header("Location: ../dashboard"); exit(); }

// 1. Verify Parentship & Fetch Session Intelligence
// NB: `timetable_entries` has no class_id — the class lives on
// `timetable_configs` (reached via timetable_slots.config_id). `subjects` also
// has no `description` column. Both drifts previously blanked this page.
$db->query("SELECT te.*, ts.start_time, ts.end_time, ts.period_no, ts.label AS slot_name,
                   sub.subject_name, sub.subject_code, sub.category AS sub_desc,
                   CONCAT(st.first_name, ' ', st.last_name) as teacher, c.class_name
            FROM timetable_entries te
            JOIN timetable_slots ts ON te.slot_id = ts.id
            JOIN timetable_configs tc ON ts.config_id = tc.id
            JOIN classes c ON tc.class_id = c.id
            JOIN subjects sub ON te.subject_id = sub.id
            LEFT JOIN staff st ON te.teacher_id = st.id
            JOIN parent_student ps ON c.id = (SELECT class_id FROM student_academic WHERE student_id = ps.student_id)
            WHERE te.id = :tid AND ps.parent_id = :pid AND ps.student_id = :sid");
$db->bind(':tid', $entryId);
$db->bind(':pid', $pid);
$db->bind(':sid', $sid);
$session = $db->single();

if(!$session) { header("Location: ../dashboard"); exit(); }

render_parent_header($session->subject_name . ' — Period');
?>

<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="<?php echo parentChildUrl($db, $sid, 'timetable'); ?>" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Timetable
    </a>
</nav>

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6">
    <div>
        <h2 class="m-0 text-xl font-bold leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;"><?php echo htmlspecialchars((string) $session->subject_name, ENT_QUOTES, 'UTF-8'); ?></h2>
        <p class="m-0 mt-1 text-[13px] text-[#9aa3b0]">
            <?php echo htmlspecialchars((string) $session->day_of_week, ENT_QUOTES, 'UTF-8'); ?>
            &middot; <?php echo date('H:i', strtotime($session->start_time)); ?>&ndash;<?php echo date('H:i', strtotime($session->end_time)); ?>
        </p>
    </div>
    <span class="pill pill-blue shrink-0"><?php echo htmlspecialchars((string) $session->class_name, ENT_QUOTES, 'UTF-8'); ?></span>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">

    <div class="lg:col-span-2">
        <div class="card m-0">
            <h3 class="m-0 mb-4 pb-3 border-b border-brand-border text-[13px] font-semibold text-brand-blue">About This Period</h3>
            <p class="m-0 mb-4 text-[13px] leading-relaxed text-[#5a6678]">
                <?php echo htmlspecialchars((string) ($session->sub_desc ?: 'No description recorded for this subject.'), ENT_QUOTES, 'UTF-8'); ?>
            </p>

            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 m-0 pt-3 border-t border-brand-border">
                <div>
                    <dt class="m-0 text-[12px] text-[#9aa3b0]">Class</dt>
                    <dd class="m-0 mt-0.5 text-[13px] font-semibold text-[#3a4250]"><?php echo htmlspecialchars((string) $session->class_name, ENT_QUOTES, 'UTF-8'); ?></dd>
                </div>
                <div>
                    <dt class="m-0 text-[12px] text-[#9aa3b0]">Room</dt>
                    <dd class="m-0 mt-0.5 text-[13px] font-semibold text-[#3a4250]"><?php echo htmlspecialchars((string) (($session->classroom ?? '') ?: 'Not set'), ENT_QUOTES, 'UTF-8'); ?></dd>
                </div>
            </dl>
        </div>
    </div>

    <aside>
        <div class="card m-0">
            <h3 class="m-0 mb-4 pb-3 border-b border-brand-border text-[13px] font-semibold text-brand-blue">Teacher</h3>
            <div class="flex items-center gap-3">
                <span class="w-11 h-11 rounded-full bg-[#eef2f7] text-brand-blue flex items-center justify-center shrink-0">
                    <i class="fas fa-chalkboard-teacher"></i>
                </span>
                <div class="min-w-0">
                    <p class="m-0 text-[13px] font-semibold text-[#3a4250]"><?php echo htmlspecialchars((string) ($session->teacher ?: 'Unassigned'), ENT_QUOTES, 'UTF-8'); ?></p>
                    <p class="m-0 mt-0.5 text-[12px] text-[#9aa3b0]"><?php echo htmlspecialchars((string) (($session->qualification ?? '') ?: 'Faculty member'), ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
            </div>
        </div>
    </aside>
</div>

<?php render_parent_footer(); ?>
