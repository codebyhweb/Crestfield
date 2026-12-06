<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../../core/Assessment.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

// Canonical path: /manage/results/class-reports/{class uuid}
adminRouteCanonicalize('class-reports.php');
$classUuid = adminRouteIdentifier('class-reports.php');
if ($classUuid === '') {
    redirect('/manage/results', 'Select a class.', 'error');
}
/*
 * Respect the scope the administrator is actually looking at.
 *
 * This page used to hard-code activeTerm()/activeSession(), so opening
 *   /manage/results/class-reports/<uuid>?term=First Term&session=2026/2027
 * silently queried whatever the ACTIVE term happened to be. When the active
 * term differed from the one holding the marks, every learner showed 0.0%.
 * The query string is now the source of truth, falling back to the active
 * term/session only when it is absent.
 */
$term = trim((string) ($_GET['term'] ?? '')) ?: activeTerm();
$session = trim((string) ($_GET['session'] ?? ($_GET['sess'] ?? ''))) ?: activeSession();

$db = new Database();

// Fetch Class Info
$db->query("SELECT * FROM classes WHERE uuid = :uuid LIMIT 1");
$db->bind(':uuid', $classUuid);
$class = $db->single();

if (!$class) { 
    redirect('/manage/results', 'Class not found.', 'error'); 
}
$classId = (int) $class->id;

// Fetch Students in Class with their current average and position.
//
// `student_reports.average_score` is only written when an admin runs
// "Recalibrate Rankings", so a class that has never been computed used to show
// 0.0% for every learner. Derive the totals from the marks first and fall back
// to the stored row, exactly like the report card itself.
//
// STATUS: marks saved from the scoresheet land as 'Submitted'; only the Publish
// bulk action promotes them to 'Approved'. This screen is the ADMIN view of its
// own class, so showing 0.0% for perfectly good 'Submitted' marks was wrong —
// it now counts any mark that is not a draft ('Submitted' or 'Approved').
// The learner-facing pages still require 'Approved', unchanged.
$db->query("SELECT s.*, sa.current_class, sa.arm as student_arm,
                   sr.average_score, sr.total_score, sr.class_position, sr.attendance_percentage,
                   (SELECT COUNT(*) FROM results r
                     WHERE r.student_id = s.id AND r.class_id = :cid_r AND r.term = :term_r
                       AND r.session = :sess_r AND r.status <> 'Draft') AS live_subjects,
                   (SELECT AVG(r.total_score) FROM results r
                     WHERE r.student_id = s.id AND r.class_id = :cid_a AND r.term = :term_a
                       AND r.session = :sess_a AND r.status <> 'Draft') AS live_average
            FROM students s 
            JOIN student_academic sa ON s.id = sa.student_id 
            LEFT JOIN student_reports sr ON s.id = sr.student_id AND sr.class_id = :cid AND sr.term = :term AND sr.session = :sess
            WHERE sa.class_id = :cid1 OR (sa.current_class = :cname AND (sa.arm = :arm OR :arm = ''))
            ORDER BY s.last_name ASC, s.first_name ASC");
$db->bind(':cid', $classId);
$db->bind(':term', $term);
$db->bind(':sess', $session);
$db->bind(':cid1', $classId);
$db->bind(':cname', $class->class_name);
$db->bind(':arm', $class->arm ?? '');
$db->bind(':cid_r', $classId);
$db->bind(':term_r', $term);
$db->bind(':sess_r', $session);
$db->bind(':cid_a', $classId);
$db->bind(':term_a', $term);
$db->bind(':sess_a', $session);
$students = $db->resultSet() ?: [];

// Rank on the live average so the order matches the printed cards.
usort($students, static function ($a, $b) {
    $av = (float) ($a->live_average ?? $a->average_score ?? 0);
    $bv = (float) ($b->live_average ?? $b->average_score ?? 0);
    return $bv <=> $av;
});
$livePos = 1;
foreach ($students as $st) {
    if ((float) ($st->live_average ?? $st->average_score ?? 0) > 0) {
        $st->display_position = $livePos++;
    } else {
        $st->display_position = null;
    }
}

$className = trim($class->class_name . ' ' . ($class->arm ?? ''));
render_header($className . " Report Cards");
?>

<!-- Page Header with Gold Bar Accent -->
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                <?php echo htmlspecialchars($className); ?> &mdash; Report Cards
            </h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">
                Session: <strong class="text-brand-blue"><?php echo htmlspecialchars($session); ?></strong> &middot; 
                Term: <strong class="text-brand-blue"><?php echo htmlspecialchars($term); ?></strong> &middot; 
                <span class="text-slate-500"><?php echo count($students); ?> Students Enrolled</span>
            </p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="/manage/results?action=compute&uuid=<?php echo urlencode($class->uuid); ?>" 
           onclick="return confirm('Recalculate averages and terminal rankings for this class?');"
           class="inline-flex items-center gap-1.5 px-4 py-2 bg-brand-blue hover:bg-[#022c61] text-white rounded-xl text-xs font-bold transition-all shadow-sm">
            <i class="fas fa-calculator text-[#FDC801]"></i> Recalibrate Rankings
        </a>
        <a href="<?php echo adminManageUrl('results/view-class', $class->uuid, ['term' => $term, 'session' => $session]); ?>" 
           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-table text-slate-400"></i> Master Scoresheet
        </a>
        <?php /* Whole-class print: one learner per A4 page. Term/session are
                 carried over so the batch matches the marks on screen. */ ?>
        <a href="<?php echo adminManageUrl('results/print-cards', $class->uuid, [
                'term' => $term, 'session' => $session, 'auto' => 1,
                'all' => 1,
            ]); ?>" rel="noopener"
           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-print text-slate-400"></i> Print All Cards (<?php echo count($students); ?>)
        </a>
        <a href="/manage/results" 
           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-arrow-left text-xs"></i> Oversight
        </a>
    </div>
</div>

<!-- Student Report Cards Grid -->
<?php if (empty($students)): ?>
    <div class="card p-12 text-center text-slate-400">
        <i class="fas fa-users-slash text-3xl mb-3 block opacity-30"></i>
        <h3 class="font-serif text-lg font-bold text-brand-blue mb-1">No Students Assigned</h3>
        <p class="text-xs text-slate-500">There are currently no active students allocated to this class.</p>
    </div>
<?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5 mb-8">
        <?php foreach ($students as $s): 
            $fullName = trim(($s->first_name ?? '') . ' ' . ($s->last_name ?? ''));
            $initials = portal_name_initials($fullName, 'ST');
            // Live marks win over the stored summary row.
            $avg = (float) ($s->live_average ?? $s->average_score ?? 0);
            $pos = $s->display_position !== null ? $s->display_position : 'Pending';
        ?>
            <div class="card p-5 flex flex-col justify-between hover:border-brand-gold/60 transition-all shadow-sm">
                <div>
                    <!-- Student Header -->
                    <div class="flex items-center gap-3.5 pb-4 mb-4 border-b border-[#E6E8EC]">
                        <div class="w-12 h-12 rounded-xl border border-slate-200 overflow-hidden bg-slate-50 text-brand-blue flex items-center justify-center font-bold text-sm shrink-0 shadow-2xs">
                            <?php if (!empty($s->passport)): ?>
                                <img src="<?php echo htmlspecialchars(passport_url($s->passport), ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-full object-cover">
                            <?php else: ?>
                                <span><?php echo htmlspecialchars($initials); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="min-w-0">
                            <h3 class="font-bold text-sm text-brand-blue m-0 truncate"><?php echo htmlspecialchars($fullName); ?></h3>
                            <div class="text-xs font-mono text-slate-500 mt-0.5"><?php echo htmlspecialchars($s->admission_no ?? ($s->student_id ?? '--')); ?></div>
                        </div>
                    </div>

                    <!-- Metrics Badges -->
                    <div class="grid grid-cols-2 gap-3 mb-5">
                        <div class="p-3 bg-slate-50 rounded-xl border border-[#E6E8EC] text-center">
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Average</span>
                            <span class="font-serif text-xl font-bold text-brand-blue">
                                <?php echo number_format($avg, 1); ?>%
                            </span>
                        </div>
                        <div class="p-3 bg-amber-50/60 rounded-xl border border-amber-100 text-center">
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-amber-700 mb-0.5">Standing</span>
                            <span class="font-serif text-xl font-bold text-amber-900">
                                <?php echo htmlspecialchars($pos); ?>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Actions -->
                <div class="space-y-2 pt-3 border-t border-[#E6E8EC]">
                    <a href="<?php echo adminManageUrl('results/view-report', $class->uuid, ['student_id' => $s->id]); ?>" 
                       class="w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 bg-brand-blue hover:bg-[#022c61] text-white rounded-lg text-xs font-bold transition-all shadow-sm">
                        <i class="fas fa-file-alt text-[#FDC801]"></i>
                        <span>View Report Card</span>
                    </a>
                    <a href="<?php echo adminManageUrl('results/domains', $class->uuid, ['student_id' => $s->id]); ?>" 
                       class="w-full inline-flex items-center justify-center gap-1.5 py-2 px-3 bg-white hover:bg-slate-50 border border-[#E6E8EC] text-slate-700 rounded-lg text-xs font-semibold transition-colors">
                        <i class="fas fa-award text-slate-400"></i>
                        <span>Behavioral Traits &amp; Remarks</span>
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php render_footer(); ?>
