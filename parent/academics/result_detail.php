<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/Assessment.php';
require_once '../../core/Wallet.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['parent_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$pid = $_SESSION['parent_id'];
$sid = parentChildId($db);

// Canonical URL: /parent/child/<student uuid>/result/<result uuid>
$resultId = resolveUuidId($db, 'results', (string) ($_GET['id'] ?? ''));

if(!$resultId || !$sid) { header("Location: ../dashboard"); exit(); }

/*
 * RESULT-CHECK GATE — a single-subject drill-down must honour the same rule as
 * the term sheet, otherwise it is a one-click way around the paywall.
 */
$wallet = new WalletService($db);
$gateRow = $db->pdo()->prepare("SELECT term, session FROM results WHERE id = ? LIMIT 1");
$gateRow->execute([(int) $resultId]);
$gateMeta = $gateRow->fetch(PDO::FETCH_OBJ);
$gate = $wallet->accessState((int) $sid, (string) ($gateMeta->term ?? currentTermName()), (string) ($gateMeta->session ?? currentSessionName()));
if (empty($gate['granted'])) {
    setFlashAndReload(
        'A result-check card is required to open this result.',
        'error',
        parentChildUrl($db, $sid, 'results')
    );
}

// 1. Verify Parentship & Fetch Granular Result Intelligence
$db->query("SELECT r.*, sub.subject_name, sub.subject_code, CONCAT(st.first_name, ' ', st.last_name) as teacher_name, CONCAT(s.first_name, ' ', s.last_name) as student_name
            FROM results r
            JOIN subjects sub ON r.subject_id = sub.id
            LEFT JOIN staff st ON r.added_by = st.id
            JOIN students s ON r.student_id = s.id
            JOIN parent_student ps ON s.id = ps.student_id
            WHERE r.id = :rid AND r.student_id = :sid AND ps.parent_id = :pid AND r.status = 'Approved'");
$db->bind(':rid', $resultId);
$db->bind(':sid', $sid);
$db->bind(':pid', $pid);
$r = $db->single();

if(!$r) { header("Location: ../dashboard"); exit(); }

/* Ceilings come from the LEVEL structure so the printed max is the real one. */
$scheme = AssessmentScheme::fallback('primary');
try {
    if (!empty($r->class_id)) {
        $cc = $db->pdo()->prepare("SELECT * FROM classes WHERE id = ? LIMIT 1");
        $cc->execute([(int) $r->class_id]);
        $classRow = $cc->fetch(PDO::FETCH_OBJ);
        if ($classRow) { $scheme = AssessmentScheme::forClass($classRow, $db); }
    }
} catch (Throwable $e) { /* keep the fallback */ }
$testsMax = $scheme['test_max'];
$examsSum = (float) (array_sum($scheme['exam_max']) ?: 60);
$fmt = static fn($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');

render_parent_header($r->subject_name . ' — Result');
?>

<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="<?php echo parentChildUrl($db, $sid, 'results'); ?>" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Results
    </a>
</nav>

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6">
    <div>
        <h2 class="m-0 text-xl font-bold leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;"><?php echo htmlspecialchars((string) $r->subject_name, ENT_QUOTES, 'UTF-8'); ?></h2>
        <p class="m-0 mt-1 text-[13px] text-[#9aa3b0]">
            <?php echo htmlspecialchars((string) $r->student_name, ENT_QUOTES, 'UTF-8'); ?>
            &middot; <?php echo htmlspecialchars((string) $r->term, ENT_QUOTES, 'UTF-8'); ?>
            <?php echo htmlspecialchars((string) $r->session, ENT_QUOTES, 'UTF-8'); ?>
        </p>
    </div>
    <span class="pill pill-green shrink-0"><i class="fas fa-circle-check text-[10px]"></i> Approved</span>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">

    <div class="lg:col-span-2">
        <div class="card m-0">
            <h3 class="m-0 mb-4 pb-3 border-b border-brand-border text-[13px] font-semibold text-brand-blue">Score Breakdown</h3>

            <dl class="grid grid-cols-2 sm:grid-cols-3 gap-4 m-0">
                <?php
                $stored = AssessmentScheme::scores($scheme, $r);
                $parts  = [];
                foreach ($stored['tests'] as $i => $val) {
                    $parts[] = ['Test ' . ($i + 1), $val, $fmt($testsMax[$i] ?? 0)];
                }
                foreach ($parts as $p):
                ?>
                    <div>
                        <dt class="m-0 text-[12px] text-[#9aa3b0]"><?php echo $p[0]; ?></dt>
                        <dd class="m-0 mt-0.5 text-[16px] font-semibold text-[#3a4250]">
                            <?php echo htmlspecialchars((string) ($p[1] ?? '—'), ENT_QUOTES, 'UTF-8'); ?>
                            <span class="text-[11px] font-normal text-[#9aa3b0]">/ <?php echo $p[2]; ?></span>
                        </dd>
                    </div>
                <?php endforeach; ?>
            </dl>

            <div class="mt-5 pt-4 border-t border-brand-border grid grid-cols-1 sm:grid-cols-2 gap-4">
                <?php foreach ($stored['exams'] as $i => $val): ?>
                <div>
                    <p class="m-0 text-[12px] text-[#9aa3b0]">Exam<?php echo count($stored['exams']) > 1 ? ' ' . ($i + 1) : ''; ?></p>
                    <p class="m-0 mt-0.5 text-[16px] font-semibold text-[#3a4250]">
                        <?php echo htmlspecialchars((string) ($val ?? '—'), ENT_QUOTES, 'UTF-8'); ?>
                        <span class="text-[11px] font-normal text-[#9aa3b0]">/ <?php echo $fmt($examsMax[$i] ?? 0); ?></span>
                    </p>
                </div>
                <?php endforeach; ?>
                <div class="rounded-xl bg-[#eef2f7] px-4 py-3">
                    <p class="m-0 text-[12px] text-[#5a6678]">Total</p>
                    <p class="m-0 mt-0.5 text-2xl font-bold text-brand-blue">
                        <?php echo htmlspecialchars((string) $r->total_score, ENT_QUOTES, 'UTF-8'); ?>%
                    </p>
                </div>
            </div>
        </div>

        <?php if (!empty($r->weak_topics)): ?>
            <div class="card m-0 mt-4">
                <h3 class="m-0 mb-2 text-[13px] font-semibold text-[#3a4250]">Areas to Improve</h3>
                <p class="m-0 text-[13px] leading-relaxed text-[#5a6678]">
                    <?php echo htmlspecialchars((string) $r->weak_topics, ENT_QUOTES, 'UTF-8'); ?>
                </p>
            </div>
        <?php endif; ?>
    </div>

    <aside class="space-y-4">
        <div class="card m-0 text-center">
            <p class="m-0 text-[12px] text-[#9aa3b0]">Grade</p>
            <p class="m-0 mt-2 text-4xl font-bold text-brand-blue"><?php echo htmlspecialchars((string) $r->grade, ENT_QUOTES, 'UTF-8'); ?></p>
            <p class="m-0 mt-1 text-[13px] font-semibold text-[#3a4250]"><?php echo htmlspecialchars((string) $r->remarks, ENT_QUOTES, 'UTF-8'); ?></p>
        </div>

        <div class="card m-0">
            <h4 class="m-0 mb-3 pb-2 border-b border-brand-border text-[12px] font-semibold text-[#5a6678]">Subject Teacher</h4>
            <p class="m-0 text-[13px] font-semibold text-[#3a4250]"><?php echo htmlspecialchars((string) $r->teacher_name, ENT_QUOTES, 'UTF-8'); ?></p>
        </div>

        <div class="card m-0">
            <h4 class="m-0 mb-2 text-[12px] font-semibold text-[#5a6678]">Teacher's Comment</h4>
            <p class="m-0 text-[13px] leading-relaxed text-[#5a6678]">
                <?php echo htmlspecialchars((string) ($r->observation_notes ?: 'No comment recorded.'), ENT_QUOTES, 'UTF-8'); ?>
            </p>
        </div>
    </aside>
</div>

<?php render_parent_footer(); ?>
