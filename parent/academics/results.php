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

// The URL carries the learner UUID: /parent/child/<uuid>/results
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

/* Column count follows the class's assessment structure (ca1..ca10 + exam..exam10). */
$scheme = AssessmentScheme::fallback('primary');
try {
    if (!empty($student->class_id)) {
        $cc = $db->pdo()->prepare("SELECT * FROM classes WHERE id = ? LIMIT 1");
        $cc->execute([(int) $student->class_id]);
        $classRow = $cc->fetch(PDO::FETCH_OBJ);
        if ($classRow) { $scheme = AssessmentScheme::forClass($classRow, $db); }
    }
} catch (Throwable $e) { /* keep the fallback */ }
$visibleTests = (int) $scheme['test_count'];
$visibleExams = (int) $scheme['exam_count'];

$current_term = $_GET['term'] ?? currentTermName();
$session = currentSessionName();

/* ------------------------------------------------------------------
 * RESULT-CHECK GATE (parents)
 *
 * A parent opens a card for their child exactly like the learner does: either
 * the class policy allows free viewing, a card is already spent on this term,
 * or an unused card is redeemed here. Without this the parent portal was a
 * free bypass of the very gate the student portal enforces.
 *
 * `readOnly` keeps the page viewable while never spending a card on a plain
 * page load you did not ask for.
 * ------------------------------------------------------------------ */
$wallet       = new WalletService($db);
// Read-only: never spends a card just because the page was opened.
$gate         = $wallet->accessState((int) $sid, (string) $current_term, (string) $session);
$resultLocked = empty($gate['granted']);
$cardPrice    = $wallet->cardPrice();
$hasUnused    = !empty($gate['has_unused']);
$cardsEnabled = $wallet->resultCheckEnabled();

/*
 * "Use my card" is the ONE place a card is spent for a parent. It is a POST so a
 * casual page load (or a link preview) can never burn a term's card.
 */
if (isset($_POST['use_card'])) {
    security_csrf_guard();
    $redeem = $wallet->unlockResult((int) $sid, (string) $current_term, (string) $session);
    if (!empty($redeem['granted'])) {
        setFlashAndReload(
            'Result card applied. ' . $current_term . ' results are now open.',
            'success',
            parentChildUrl($db, $sid, 'results') . '?term=' . urlencode($current_term)
        );
    }
    setFlashAndReload(
        $redeem['reason'] ?? 'That card could not be used.',
        'error',
        parentChildUrl($db, $sid, 'results') . '?term=' . urlencode($current_term)
    );
}

// 2. Fetch Approved Results
$db->query("SELECT r.*, sub.subject_name 
            FROM results r
            JOIN subjects sub ON r.subject_id = sub.id
            WHERE r.student_id = :sid AND r.term = :term AND r.session = :sess AND r.status = 'Approved'");
$db->bind(':sid', $sid);
$db->bind(':term', $current_term);
$db->bind(':sess', $session);
// Never load marks we are not allowed to show.
$results = $resultLocked ? [] : ($db->resultSet() ?: []);

// 3. Performance Summary
$total_score = 0; $count = count($results);
foreach($results as $r) $total_score += (float) $r->total_score;
$average = ($count > 0) ? round($total_score / $count, 1) : 0;

render_parent_header("Results: " . $student->full_name);
?>

    
<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="<?php echo parentChildUrl($db, $sid); ?>" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Child Overview
    </a>
</nav>

<?php if ($resultLocked): ?>
    <div class="max-w-2xl mx-auto">
        <div class="card m-0 p-8 text-center">
            <div class="w-14 h-14 rounded-2xl mx-auto mb-4 flex items-center justify-center" style="background:#b4530914; color:#b45309;">
                <i class="fas fa-lock text-xl"></i>
            </div>
            <h3 class="m-0 mb-2">Results are locked</h3>
            <p class="m-0 text-[13px] text-[#5a6678] leading-relaxed">
                Use a result-check card to open <strong><?php echo htmlspecialchars($student->full_name, ENT_QUOTES, 'UTF-8'); ?></strong>'s
                <strong><?php echo htmlspecialchars($current_term, ENT_QUOTES, 'UTF-8'); ?></strong> result sheet. One card opens one term.
            </p>

            <?php if ($cardsEnabled && $hasUnused): ?>
                <form method="post" action="" class="m-0 mt-6">
                    <?php echo csrf_field(); ?>
                    <button type="submit" name="use_card" value="1"
                            class="inline-flex items-center justify-center px-5 h-[42px] rounded-xl text-white text-[12.5px] font-bold border-0 cursor-pointer"
                            style="background:var(--brand-blue);">
                        <i class="fas fa-ticket mr-1.5"></i> Use my card
                    </button>
                </form>
            <?php elseif ($cardsEnabled): ?>
                <div class="mt-6 p-4 rounded-xl border border-[#E6E8EC] bg-slate-50 text-left">
                    <div class="flex items-center justify-between text-[13px]">
                        <span class="text-[#5a6678]">Card price</span>
                        <span class="font-bold" style="color:var(--brand-blue);">₦<?php echo number_format($cardPrice, 0); ?></span>
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-center gap-2 mt-6">
                    <a href="/parent/results/cards" class="inline-flex items-center justify-center px-5 h-[42px] rounded-xl text-white text-[12.5px] font-bold no-underline" style="background:var(--brand-blue);">
                        <i class="fas fa-cart-shopping mr-1.5"></i> Buy a card
                    </a>
                </div>
            <?php endif; ?>

            <p class="m-0 mt-5 text-[11.5px] text-[#9aa3b0]">
                Result cards are not part of the school fee bill.
                If you believe this is an error, contact the school office.
            </p>
        </div>
    </div>
<?php else: ?>

<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 mb-6">

<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 mb-6">
    <div>
        <?php parent_page_header('Academic Results', 'Published scores and subject performance for this term.'); ?>
    </div>
    <div class="flex gap-1 p-1 bg-[#f7f8fa] rounded-xl border border-[#E6E8EC] shrink-0">
        <?php foreach (['First Term', 'Second Term', 'Third Term'] as $t): ?>
            <a href="<?php echo parentChildUrl($db, $sid, 'results'); ?>?term=<?php echo urlencode($t); ?>"
               class="px-3 py-2 rounded-lg text-[12px] font-semibold no-underline whitespace-nowrap transition-colors <?php echo ($current_term === $t)
                    ? 'bg-white text-brand-blue shadow-sm'
                    : 'text-[#5a6678] hover:text-brand-blue'; ?>">
                <?php echo htmlspecialchars(str_replace(' Term', '', $t), ENT_QUOTES, 'UTF-8'); ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-4 gap-5 items-start">

    <div class="space-y-4">
        <div class="card m-0 text-center">
            <p class="m-0 text-[12px] text-[#9aa3b0]">Term Average</p>
            <p class="m-0 mt-1 text-4xl font-bold text-[#3a4250]"><?php echo htmlspecialchars((string) $average, ENT_QUOTES, 'UTF-8'); ?><span class="text-lg text-brand-blue">%</span></p>
        </div>
        <div class="card m-0">
            <h4 class="m-0 mb-3 pb-2 border-b border-brand-border text-[12px] font-semibold text-[#5a6678]">Subjects</h4>
            <p class="m-0 text-2xl font-bold text-brand-blue"><?php echo count($results); ?></p>
            <p class="m-0 mt-1 text-[12px] text-[#9aa3b0]">Graded this term</p>
        </div>
    </div>

    <div class="lg:col-span-3 space-y-4">
        <div class="card m-0 p-0 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-brand-border">
                            <th class="px-4 py-3 text-[12px] font-semibold text-[#5a6678]">Subject</th>
                            <?php for ($i = 0; $i < $visibleTests; $i++): ?>
                                <th class="px-3 py-3 text-[12px] font-semibold text-[#5a6678] text-center">Test <?php echo $i + 1; ?></th>
                            <?php endfor; ?>
                            <?php for ($i = 0; $i < $visibleExams; $i++): ?>
                                <th class="px-3 py-3 text-[12px] font-semibold text-[#5a6678] text-center">Exam<?php echo $visibleExams > 1 ? ' ' . ($i + 1) : ''; ?></th>
                            <?php endfor; ?>
                            <th class="px-4 py-3 text-[12px] font-semibold text-[#5a6678] text-right">Total</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($results as $r): ?>
                            <tr class="border-b border-[#f1f3f6] last:border-0">
                                <td class="px-4 py-3">
                                    <span class="text-[13px] font-semibold text-[#3a4250]"><?php echo htmlspecialchars((string) $r->subject_name, ENT_QUOTES, 'UTF-8'); ?></span>
                                </td>
                                <?php
                                $stored = AssessmentScheme::scores($scheme, $r);
                                for ($i = 0; $i < $visibleTests; $i++): ?>
                                    <td class="px-3 py-3 text-center text-[13px] text-[#5a6678]"><?php echo htmlspecialchars((string) ($stored['tests'][$i] ?? 0), ENT_QUOTES, 'UTF-8'); ?></td>
                                <?php endfor; ?>
                                <?php for ($i = 0; $i < $visibleExams; $i++): ?>
                                    <td class="px-3 py-3 text-center text-[13px] text-[#5a6678]"><?php echo htmlspecialchars((string) ($stored['exams'][$i] ?? 0), ENT_QUOTES, 'UTF-8'); ?></td>
                                <?php endfor; ?>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <span class="text-[13px] font-bold text-[#3a4250]"><?php echo htmlspecialchars((string) $r->total_score, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="pill pill-blue ml-2"><?php echo htmlspecialchars((string) $r->grade, ENT_QUOTES, 'UTF-8'); ?></span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a href="<?php echo parentChildUrl($db, $sid, 'result/' . rawurlencode(rowUuid($db, 'results', (int) $r->id))); ?>" class="btn-view" title="View detail">
                                        <i class="fas fa-eye text-[10px]"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($results)): ?>
                            <tr>
                                <td colspan="<?php echo 3 + $visibleTests + $visibleExams; ?>" class="px-4 py-8 text-center text-[13px] text-[#9aa3b0]">
                                    Results for this term have not been published yet.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card m-0">
            <h4 class="m-0 mb-2 text-[12px] font-semibold text-[#5a6678]">Teacher's Comment</h4>
            <p class="m-0 text-[13px] leading-relaxed text-[#5a6678]">
                <?php echo htmlspecialchars((string) ($results[0]->observation_notes ?? 'No comment recorded for this term.'), ENT_QUOTES, 'UTF-8'); ?>
            </p>
            <div class="mt-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <p class="m-0 text-[12px] text-[#9aa3b0]">Verified by the school office</p>
                <a href="<?php echo parentChildUrl($db, $sid, 'report-card'); ?>?term=<?php echo urlencode($current_term); ?>" class="btn-view justify-center">
                    <i class="fas fa-award text-[11px]"></i> View Report Card
                </a>
            </div>
        </div>
    </div>
</div>

<?php endif; /* !$resultLocked */ ?>

<?php render_parent_footer(); ?>
