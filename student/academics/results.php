<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/Wallet.php';
require_once '../../core/Assessment.php';
require_once '../layout.php';

// Auth Guard
if (!isset($_SESSION['student_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$sid = $_SESSION['student_id'];
$current_term = $_GET['term'] ?? currentTermName();
$session = currentSessionName();

/* ------------------------------------------------------------------
 * RESULT-CHECK GATE  (follows Manage → Payments → "Result Check Enabled")
 * When the setting is OFF, results are FREE for every learner.
 * When it is ON, a term's result sheet needs either:
 *   - a card already spent on this exact term, OR
 *   - an unused card, which is spent ONLY when the learner clicks "Use my card".
 *
 * Loading the page must never cost a card — otherwise a refresh, a back button
 * or a link preview silently burns a term's card.
 * ------------------------------------------------------------------ */
$wallet = new WalletService($db);

// Explicit spend action.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['use_card'])) {
    security_csrf_guard();
    $spend = $wallet->unlockResult((int) $sid, (string) $current_term, (string) $session);
    if (!empty($spend['granted'])) {
        setFlashAndReload('Result card applied. ' . $current_term . ' results are now open.', 'success', '/student/academics/results?term=' . urlencode((string) $current_term));
    }
    setFlashAndReload($spend['reason'] ?? 'That card could not be used.', 'error', '/student/academics/results?term=' . urlencode((string) $current_term));
}

$gate         = $wallet->accessState((int) $sid, (string) $current_term, (string) $session);
$resultLocked = empty($gate['granted']);
$cardPrice   = $wallet->cardPrice();
$hasUnused   = !empty($gate['has_unused']);
$walletBal   = $wallet->balance((int) $sid);

/* Column count follows the class's assessment structure (ca1..ca10 + exam..exam10). */
$scheme = AssessmentScheme::fallback('primary');
try {
    $sc = $db->pdo()->prepare("SELECT c.* FROM student_academic sa
                               JOIN classes c ON c.id = sa.class_id
                               WHERE sa.student_id = ? LIMIT 1");
    $sc->execute([(int) $sid]);
    $classRow = $sc->fetch(PDO::FETCH_OBJ);
    if ($classRow) { $scheme = AssessmentScheme::forClass($classRow, $db); }
} catch (Throwable $e) { /* keep the fallback */ }
$visibleTests = (int) $scheme['test_count'];
$visibleExams = (int) $scheme['exam_count'];

// 1. Fetch Selected Term Results
$db->query("SELECT r.*, sub.subject_name, sub.subject_code 
            FROM results r
            JOIN subjects sub ON r.subject_id = sub.id
            WHERE r.student_id = :sid AND r.term = :term AND r.session = :sess AND r.status = 'Approved'");
$db->bind(':sid', $sid);
$db->bind(':term', $current_term);
$db->bind(':sess', $session);
$results = $db->resultSet() ?: [];

// 2. Performance Summary
/*
 * NIGERIAN SECONDARY SCHOOL AVERAGE.
 * Each subject total is Tests + Exam (out of the class ceiling, normally 100).
 * The term average is the MEAN of those subject totals — the figure a Nigerian
 * report card prints. Dividing by (subjects × 100) again double-counts the
 * denominator and drags the average down (e.g. 6 subjects totalling 452 shows
 * 75.3%, not 45.2%).
 */
$subjectMax  = AssessmentScheme::subjectMax($scheme);
$total_score = 0; $count = count($results);
foreach ($results as $r) $total_score += (float) $r->total_score;
$average = AssessmentScheme::average($results, $subjectMax);
$obtainable = AssessmentScheme::obtainable($count, $subjectMax);

// 3. Term trends (same rule: mean of each term's subject totals)
$db->query("SELECT term, AVG(total_score) as term_avg 
            FROM results 
            WHERE student_id = :sid AND session = :sess AND status = 'Approved'
            GROUP BY term");
$db->bind(':sid', $sid);
$db->bind(':sess', $session);
$trends = [];
foreach ($db->resultSet() ?: [] as $t) {
    $val = (float) $t->term_avg;
    // AVG(total_score) is already the mean of subject totals; rescale only when
    // the class ceiling is not 100 so the trend matches the headline average.
    if (abs($subjectMax - 100.0) > 0.001) { $val = ($val / $subjectMax) * 100.0; }
    $trends[$t->term] = round($val, 1);
}

render_student_header("Results");

student_page_header(
    'Academic Results',
    'Published scores, grades and subject performance for the selected term.'
);

if ($resultLocked):
?>
    <div class="max-w-2xl mx-auto">
        <div class="card m-0 p-8 text-center">
            <div class="w-14 h-14 rounded-2xl mx-auto mb-4 flex items-center justify-center" style="background:#b4530914; color:#b45309;">
                <i class="fas fa-lock text-xl"></i>
            </div>
            <h3 class="m-0 mb-2">Results are locked</h3>
            <p class="m-0 text-[13px] text-[#5a6678] leading-relaxed">
                Use a result-check card to open your <strong><?php echo htmlspecialchars($current_term, ENT_QUOTES, 'UTF-8'); ?></strong>
                result sheet. One card opens one term.
            </p>

            <div class="mt-6 p-4 rounded-xl border border-[#E6E8EC] bg-slate-50 text-left">
                <div class="flex items-center justify-between text-[13px]">
                    <span class="text-[#5a6678]">Card price</span>
                    <span class="font-bold" style="color:var(--brand-blue);">₦<?php echo number_format($cardPrice, 0); ?></span>
                </div>
                <div class="flex items-center justify-between text-[13px] mt-2">
                    <span class="text-[#5a6678]">Wallet balance</span>
                    <span class="font-semibold text-[#3a4250]">₦<?php echo number_format($walletBal, 2); ?></span>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-center gap-2 mt-6">
                <?php if ($hasUnused): ?>
                    <form method="post" action="" class="m-0">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="use_card" value="1">
                        <button type="submit" class="inline-flex items-center justify-center px-4 h-[42px] rounded-xl text-white text-[12.5px] font-bold border-0 cursor-pointer" style="background:var(--brand-blue);">
                            <i class="fas fa-ticket mr-1.5"></i> Use my card
                        </button>
                    </form>
                <?php endif; ?>
                <a href="/student/finance/wallet" class="inline-flex items-center justify-center px-4 h-[42px] rounded-xl text-white text-[12.5px] font-bold no-underline" style="background:<?php echo $hasUnused ? '#006808' : 'var(--brand-blue)'; ?>;">
                    <i class="fas fa-cart-shopping mr-1.5"></i> Buy a card
                </a>
                <a href="/student/finance/wallet" class="inline-flex items-center justify-center px-4 h-[42px] rounded-xl border border-[#E6E8EC] bg-white text-[12.5px] font-bold text-brand-blue no-underline hover:bg-slate-50">
                    <i class="fas fa-wallet mr-1.5"></i> My wallet
                </a>
            </div>

            <p class="m-0 mt-5 text-[11.5px] text-[#9aa3b0]">
                One card opens one term. If you believe this is an error, contact the school office.
            </p>
        </div>
    </div>
<?php else: ?>

<div class="grid grid-cols-1 lg:grid-cols-4 gap-6 items-start">

    <!-- Summary column -->
    <div class="lg:col-span-1 space-y-6">
        <div class="card m-0 text-center">
            <p class="m-0 mb-2 text-[11px] font-semibold uppercase tracking-wider text-[#9aa3b0]">Term Average</p>
            <h3 class="m-0 font-serif text-3xl" style="color:var(--brand-blue);">
                <?php echo $average; ?><span class="text-base">%</span>
            </h3>
            <p class="m-0 mt-1 text-xs text-[#9aa3b0]">
                Mean of <?php echo $count; ?> subject total<?php echo $count === 1 ? '' : 's'; ?>
                &middot; <?php echo number_format((float) $total_score, 1); ?> / <?php echo number_format($obtainable, 0); ?>
            </p>
        </div>

        <div class="card m-0">
            <h3 class="m-0 mb-3">Term Trend</h3>
            <div class="space-y-3.5">
                <?php foreach (['First Term', 'Second Term', 'Third Term'] as $t): ?>
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1.5">
                            <span class="text-[#5a6678]"><?php echo $t; ?></span>
                            <span class="font-semibold" style="color:var(--brand-blue);"><?php echo $trends[$t] ?? '—'; ?><?php echo isset($trends[$t]) ? '%' : ''; ?></span>
                        </div>
                        <div class="h-1.5 w-full rounded-full bg-[#eef1f5] overflow-hidden">
                            <div class="h-full rounded-full" style="width: <?php echo isset($trends[$t]) ? min(100, (float) $trends[$t]) : 0; ?>%; background:var(--brand-blue);"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card m-0">
            <h3 class="m-0 mb-3">Standing</h3>
            <div class="flex items-center gap-2.5 text-[13px]">
                <span class="w-2 h-2 rounded-full shrink-0" style="background:<?php echo $average >= 40 ? '#006808' : '#dc2626'; ?>;"></span>
                <span class="text-[#5a6678]">
                    <?php echo $average >= 40 ? 'On the promotion track' : 'Academic support recommended'; ?>
                </span>
            </div>
            <button onclick="window.print()" class="w-full mt-4 inline-flex items-center justify-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all cursor-pointer">
                <i class="fas fa-print text-xs"></i> Print Results
            </button>
        </div>
    </div>

    <!-- Score sheet -->
    <div class="lg:col-span-3 space-y-6">
        <div class="card p-0 overflow-hidden m-0">
            <div class="px-5 py-4 border-b border-[#E6E8EC] bg-slate-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fas fa-table-list text-brand-blue text-xs"></i>
                    <h3 class="m-0 text-sm font-bold text-slate-900" style="font-family:'Marcellus',serif;">Score Sheet &mdash; <?php echo htmlspecialchars($current_term, ENT_QUOTES, 'UTF-8'); ?></h3>
                </div>
                <span class="text-[11px] text-slate-400"><?php echo $count; ?> subject<?php echo $count === 1 ? '' : 's'; ?></span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-white border-b border-[#E6E8EC]">
                            <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Subject</th>
                            <?php for ($i = 0; $i < $visibleTests; $i++): ?>
                                <th class="px-3 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-center">Test <?php echo $i + 1; ?></th>
                            <?php endfor; ?>
                            <?php for ($i = 0; $i < $visibleExams; $i++): ?>
                                <th class="px-3 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-center">Exam<?php echo $visibleExams > 1 ? ' ' . ($i + 1) : ''; ?></th>
                            <?php endfor; ?>
                            <th class="px-3 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-center">Total</th>
                            <th class="px-3 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-center">Grade</th>
                            <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Remark</th>
                            <th class="px-3 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($results as $r): ?>
                            <?php
                            $grade = strtoupper(trim((string) ($r->grade ?? '')));
                            $gradeColor = str_starts_with($grade, 'A') ? '#006808'
                                : (str_starts_with($grade, 'B') ? '#0369a1'
                                : (str_starts_with($grade, 'C') ? '#b45309'
                                : (str_starts_with($grade, 'F') ? '#dc2626' : '#5a6678')));
                            ?>
                            <tr class="hover:bg-slate-50/60 transition-colors">
                                <td class="px-5 py-3.5">
                                    <span class="text-[13px] font-semibold text-slate-800 block"><?php echo htmlspecialchars($r->subject_name, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php if (!empty($r->subject_code)): ?>
                                        <span class="text-[11px] text-slate-400"><?php echo htmlspecialchars($r->subject_code, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <?php
                                $stored = AssessmentScheme::scores($scheme, $r);
                                for ($i = 0; $i < $visibleTests; $i++): ?>
                                    <td class="px-3 py-3.5 text-center text-[12.5px] text-slate-600"><?php echo htmlspecialchars((string) ($stored['tests'][$i] ?? 0), ENT_QUOTES, 'UTF-8'); ?></td>
                                <?php endfor; ?>
                                <?php for ($i = 0; $i < $visibleExams; $i++): ?>
                                    <td class="px-3 py-3.5 text-center text-[12.5px] font-semibold text-slate-800"><?php echo htmlspecialchars((string) ($stored['exams'][$i] ?? 0), ENT_QUOTES, 'UTF-8'); ?></td>
                                <?php endfor; ?>
                                <td class="px-3 py-3.5 text-center text-[13px] font-bold" style="color:var(--brand-blue);"><?php echo number_format((float) $r->total_score, 1); ?></td>
                                <td class="px-3 py-3.5 text-center">
                                    <span class="inline-flex items-center justify-center min-w-[26px] px-2 py-0.5 rounded-md text-[11px] font-bold border"
                                          style="color:<?php echo $gradeColor; ?>; border-color:<?php echo $gradeColor; ?>33; background:<?php echo $gradeColor; ?>14;">
                                        <?php echo $grade !== '' ? htmlspecialchars($grade, ENT_QUOTES, 'UTF-8') : '—'; ?>
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-[12px] text-slate-500"><?php echo htmlspecialchars((string) ($r->remarks ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="px-3 py-3.5 text-right">
                                    <a href="/student/academics/result/<?php echo rawurlencode(rowUuid($db, 'results', (int) $r->id)); ?>"
                                       class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-50 border border-[#E6E8EC] text-slate-500 hover:text-brand-blue hover:bg-slate-100 transition-all no-underline"
                                       title="View subject detail">
                                        <i class="fas fa-eye text-[11px]"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if (empty($results)): ?>
                <div class="p-6">
                    <?php echo student_empty_state('fa-database', 'No approved results have been published for ' . $current_term . ' yet.'); ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($results)): ?>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="card m-0">
                    <h3 class="m-0 mb-3">Educator Observation</h3>
                    <p class="m-0 text-[13px] leading-relaxed text-[#5a6678] border-l-2 pl-3" style="border-color:var(--brand-blue);">
                        <?php
                        $note = trim((string) ($results[0]->observation_notes ?? ''));
                        echo htmlspecialchars($note !== '' ? $note : 'No observation notes recorded for this term.', ENT_QUOTES, 'UTF-8');
                        ?>
                    </p>
                </div>
                <div class="card m-0">
                    <h3 class="m-0 mb-3">Recommendation</h3>
                    <p class="m-0 text-[13px] leading-relaxed text-[#5a6678]">
                        <?php echo $average >= 40
                            ? 'Progress is consistent with the promotion threshold. Keep up the current study routine.'
                            : 'Consider additional support in weaker subjects and speak with your class teacher.'; ?>
                    </p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php endif; // end result-lock gate ?>

<?php render_student_footer(); ?>
