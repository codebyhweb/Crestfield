<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/Assessment.php';
require_once '../../core/Wallet.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['student_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$sid = $_SESSION['student_id'];
$resultId = $_GET['id'] ?? null;

if(!$resultId) { header("Location: results"); exit(); }

/*
 * RESULT-CHECK GATE — a single-subject drill-down must honour the same rule as
 * the term sheet (Manage → Payments → "Result Check Enabled"), otherwise it is
 * a one-click way around the paywall. When that setting is OFF, results are
 * free and nothing below blocks the page.
 */
$wallet = new WalletService($db);
if ($wallet->resultCheckEnabled()) {
    $gateRow = $db->pdo()->prepare("SELECT term, session FROM results WHERE id = ? AND student_id = ? LIMIT 1");
    $gateRow->execute([(int) $resultId, (int) $sid]);
    $gateMeta = $gateRow->fetch(PDO::FETCH_OBJ);

    ResultAccessGuard::requireGranted(
        $wallet,
        (int) $sid,
        [(string) ($gateMeta->term ?? currentTermName())],
        (string) ($gateMeta->session ?? currentSessionName()),
        '/student/academics/results',
        'A result-check card is required to open this result.'
    );
}

// Fetch Granular Result Intelligence
// NB: staff is LEFT JOINed — results recorded without added_by must still be reachable.
$db->query("SELECT r.*, sub.subject_name, sub.subject_code, TRIM(CONCAT_WS(' ', st.first_name, st.last_name)) as teacher_name
            FROM results r
            LEFT JOIN subjects sub ON r.subject_id = sub.id
            LEFT JOIN staff st ON r.added_by = st.id
            WHERE r.id = :rid AND r.student_id = :sid");
$db->bind(':rid', $resultId);
$db->bind(':sid', $sid);
$r = $db->single();

if(!$r) { header("Location: results"); exit(); }

$grade = (string) ($r->grade ?? '');
$remark = (string) ($r->remarks ?? $r->remark ?? '');
$obsNotes = trim((string) ($r->observation_notes ?? ''));
$teacherLabel = trim((string) ($r->teacher_name ?? ''));
if ($teacherLabel === '') { $teacherLabel = 'Not recorded'; }

/*
 * Ceilings come from the LEVEL structure so "3 / 10" is replaced by the real
 * max the class was scored out of.
 */
$scheme = AssessmentScheme::fallback('primary');
try {
    if (!empty($r->class_id)) {
        $cc = $db->pdo()->prepare("SELECT * FROM classes WHERE id = ? LIMIT 1");
        $cc->execute([(int) $r->class_id]);
        $classRow = $cc->fetch(PDO::FETCH_OBJ);
        if ($classRow) { $scheme = AssessmentScheme::forClass($classRow, $db); }
    }
} catch (Throwable $e) { /* keep the fallback */ }
$testsMax  = $scheme['test_max'];
$examsMax  = $scheme['exam_max'];
$examsSum  = (float) (array_sum($examsMax) ?: 60);
$stored    = AssessmentScheme::scores($scheme, $r);
$fmt = static fn($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');

render_student_header($r->subject_name . " Breakdown");

student_page_header(
    (string) ($r->subject_name ?? 'Subject') . ' Breakdown',
    trim(((string) ($r->term ?? '')) . ' · ' . ((string) ($r->session ?? ''))),
    '<a href="results" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline"><i class="fas fa-arrow-left text-xs"></i> Back to Results</a>'
);
?>

<div class="mb-6">
    <div class="px-5 py-4 bg-white border border-[#E6E8EC] rounded-xl inline-flex items-center gap-4">
        <div>
            <span class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Record Status</span>
            <span class="text-sm font-semibold" style="color:#006808;"><?php echo htmlspecialchars((string) ($r->status ?? 'Draft'), ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
        <div class="w-10 h-10 bg-emerald-50 text-emerald-700 rounded-xl flex items-center justify-center">
            <i class="fas fa-shield-halved"></i>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        
        <!-- Pillar Breakdown -->
        <div class="lg:col-span-2 space-y-12">
            
            <!-- SCOREBOARD -->
            <div class="card m-0">
                 <h3 class="m-0 mb-6 pb-4 border-b border-[#E6E8EC]">Assessment Breakdown</h3>
                 
                 <div class="grid grid-cols-2 md:grid-cols-4 gap-6">
                    <?php foreach ($stored['tests'] as $i => $value): ?>
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider m-0 mb-1.5">Test <?php echo $i + 1; ?></p>
                        <p class="text-2xl font-bold text-[#3a4250] m-0"><?php echo htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); ?> <span class="text-[11px] font-medium text-slate-400">/ <?php echo $fmt($testsMax[$i] ?? 0); ?></span></p>
                    </div>
                    <?php endforeach; ?>
                    <?php foreach ($stored['exams'] as $i => $value): ?>
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider m-0 mb-1.5">Exam<?php echo count($stored['exams']) > 1 ? ' ' . ($i + 1) : ''; ?></p>
                        <p class="text-2xl font-bold text-[#3a4250] m-0"><?php echo htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); ?> <span class="text-[11px] font-medium text-slate-400">/ <?php echo $fmt($examsMax[$i] ?? 0); ?></span></p>
                    </div>
                    <?php endforeach; ?>
                    <div class="pt-5 border-t border-[#E6E8EC] col-span-2">
                        <p class="text-[10px] font-bold text-brand-blue uppercase tracking-wider m-0 mb-1.5">Total Score</p>
                        <p class="text-4xl font-bold m-0" style="color:var(--brand-blue);"><?php echo htmlspecialchars((string) ($r->total_score ?? 0), ENT_QUOTES, 'UTF-8'); ?>%</p>
                    </div>
                 </div>
            </div>

            <!-- Weak Topics Analysis -->
            <?php if (!empty($r->weak_topics)): ?>
            <div class="card m-0">
                 <div class="flex items-center gap-3 mb-3">
                      <div class="w-10 h-10 bg-red-50 text-red-600 rounded-xl flex items-center justify-center shrink-0">
                           <i class="fas fa-triangle-exclamation"></i>
                      </div>
                      <h3 class="m-0">Learning Gaps</h3>
                 </div>
                 <p class="text-[13px] text-[#5a6678] leading-relaxed m-0 border-l-2 border-red-200 pl-4 py-1">
                    Teachers identified limited mastery in: <span class="font-semibold text-[#3a4250]"><?php echo htmlspecialchars((string) $r->weak_topics, ENT_QUOTES, 'UTF-8'); ?></span>. Revision recommended.
                 </p>
            </div>
            <?php endif; ?>

        </div>

        <!-- Sidebar: Observations & Educator -->
        <div class="space-y-12">
            
            <!-- Result Grade Card -->
            <div class="card m-0 text-center">
                 <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider m-0 mb-4">Overall Grade</p>
                 <div class="w-20 h-20 rounded-full mx-auto flex items-center justify-center text-2xl font-bold text-white mb-4" style="background:var(--brand-blue);">
                    <?php echo htmlspecialchars($grade, ENT_QUOTES, 'UTF-8'); ?>
                 </div>
                 <p class="text-sm font-semibold text-[#3a4250] m-0"><?php echo htmlspecialchars($remark, ENT_QUOTES, 'UTF-8'); ?></p>
            </div>

            <!-- Subject Teacher -->
            <div class="card m-0">
                 <h3 class="m-0 mb-4">Subject Teacher</h3>
                 <div class="flex items-center gap-3">
                      <div class="w-11 h-11 bg-[#f7f8fa] rounded-xl flex items-center justify-center text-[#5a6678] shrink-0">
                           <i class="fas fa-user"></i>
                      </div>
                      <div>
                           <p class="text-[13px] font-semibold text-[#3a4250] m-0"><?php echo htmlspecialchars($teacherLabel, ENT_QUOTES, 'UTF-8'); ?></p>
                           <p class="text-[11px] text-[#9aa3b0] m-0 mt-0.5">Subject Instructor</p>
                      </div>
                 </div>
            </div>

            <!-- Teacher Observation -->
            <div class="card m-0">
                 <h3 class="m-0 mb-4">Teacher's Remarks</h3>
                 <p class="text-[13px] text-[#5a6678] leading-relaxed m-0 bg-[#f7f8fa] p-4 rounded-xl border border-[#E6E8EC]">
                    &ldquo;<?php echo htmlspecialchars($obsNotes !== '' ? $obsNotes : 'No additional remarks were recorded for this assessment.', ENT_QUOTES, 'UTF-8'); ?>&rdquo;
                 </p>
            </div>

        </div>
    </div>

<?php render_student_footer(); ?>
