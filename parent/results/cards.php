<?php
/**
 * Parent → Other Payments → Result Cards
 *
 * Route: /parent/results/cards
 *
 * Deliberately SEPARATE from school fees: this is the result-check card, paid
 * for on its own. Showing it under a "School Fees" menu made parents think the
 * card was part of the term bill, so it lives in its own section now.
 *
 * Cards unlock a learner's result sheet. The wallet — where card money lives —
 * stays on the student portal; here a parent buys a card directly.
 */
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/Wallet.php';
require_once '../layout.php';

if (!isset($_SESSION['parent_id'])) { header('Location: ../auth/login'); exit(); }

$db  = new Database();
$pid = (int) $_SESSION['parent_id'];

/*
 * This is a FAMILY-level page — it lists every child — so it does not need a
 * single `?sid=` child context the way the academics pages do. We only look up
 * the current child so the breadcrumb can point somewhere sensible.
 */
$sid = 0;
try { $sid = (int) parentChildId($db); } catch (Throwable $e) { $sid = 0; }

$wallet = new WalletService($db);
$cardPrice = $wallet->cardPrice();
$available = $wallet->resultCheckEnabled();
$gatewayReady = $wallet->gateway()->isReady();

// Children linked to this parent, with their card pool.
//
// A card belongs to the CHILD, so a card the child bought themselves shows up
// here too — and a card bought here is instantly usable from the student
// portal. That shared pool is the whole point; the purchaser is only used to
// label where the card came from.
$kids = [];
try {
    $stmt = $db->pdo()->prepare("
        SELECT s.id, s.uuid, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS full_name,
               c.class_name,
               (SELECT COUNT(*) FROM result_cards rc
                 WHERE rc.student_id = s.id AND rc.status = 'Unused') AS unused_cards,
               (SELECT COUNT(*) FROM result_cards rc
                 WHERE rc.student_id = s.id AND rc.status = 'Unused'
                   AND rc.bought_by_type = 'Parent' AND rc.bought_by_id = ?) AS parent_bought,
               (SELECT COUNT(*) FROM result_cards rc
                 WHERE rc.student_id = s.id AND rc.status = 'Unused'
                   AND (rc.bought_by_type IS NULL OR rc.bought_by_type <> 'Parent')) AS child_bought,
               (SELECT GROUP_CONCAT(DISTINCT rc.used_term ORDER BY rc.id SEPARATOR ', ')
                  FROM result_cards rc
                 WHERE rc.student_id = s.id AND rc.status = 'Used'
                   AND rc.used_session = ?
                   AND rc.used_term IS NOT NULL) AS open_terms
        FROM parent_student ps
        JOIN students s ON s.id = ps.student_id
        LEFT JOIN student_academic sa ON sa.student_id = s.id
        LEFT JOIN classes c ON c.id = sa.class_id
        WHERE ps.parent_id = ?
        ORDER BY s.first_name ASC");
    $stmt->execute([$pid, currentSessionName(), $pid]);
    $kids = $stmt->fetchAll(PDO::FETCH_OBJ) ?: [];
} catch (Throwable $e) { $kids = []; }

$flash = $_SESSION['flash_msg'] ?? '';
$flashType = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash_msg'], $_SESSION['flash_type']);

render_parent_header('Result Cards');
?>
<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="/parent/dashboard" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Dashboard
    </a>
</nav>

<?php parent_page_header('Result Cards', 'Buy a card to open a child\'s result sheet. This is separate from school fees.'); ?>

<?php if ($flash !== ''): ?>
    <div class="mb-4 px-4 py-3 rounded-xl text-[13px] font-semibold <?php echo $flashType === 'error' ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'; ?>">
        <?php echo htmlspecialchars($flash, ENT_QUOTES, 'UTF-8'); ?>
    </div>
<?php endif; ?>

<?php if (!$available): ?>
    <div class="card m-0">
        <p class="m-0 text-[13px] text-[#5a6678]">Result cards are not enabled by the school right now.</p>
    </div>
<?php elseif (empty($kids)): ?>
    <?php echo parent_empty_state('fa-users', 'No children are linked to your account.'); ?>
<?php else: ?>
    <div class="grid grid-cols-2 md:grid-cols-2 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-tag"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.25rem;">₦<?php echo number_format($cardPrice, 0); ?></div>
                <div class="stat-label">Price per card</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-ticket"></i></div>
            <div>
                <div class="stat-number" style="color:#006808; font-size:1.25rem;"><?php echo array_sum(array_map(static fn($k) => (int) $k->unused_cards, $kids)); ?></div>
                <div class="stat-label">Unused cards</div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <?php foreach ($kids as $k): ?>
            <div class="card m-0">
                <div class="flex items-start justify-between gap-3 mb-3">
                    <div class="min-w-0">
                        <h3 class="m-0 text-[14px] font-bold" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                            <?php echo htmlspecialchars((string) $k->full_name, ENT_QUOTES, 'UTF-8'); ?>
                        </h3>
                        <p class="m-0 mt-0.5 text-[11.5px] text-[#9aa3b0]"><?php echo htmlspecialchars((string) ($k->class_name ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                    <?php if ((int) $k->unused_cards > 0): ?>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold border shrink-0" style="color:#006808; border-color:#00680833; background:#00680814;">
                            <i class="fas fa-ticket text-[9px]"></i> <?php echo (int) $k->unused_cards; ?> unused
                        </span>
                    <?php endif; ?>
                </div>

                <?php if ((int) $k->unused_cards > 0 && ((int) $k->parent_bought > 0 || (int) $k->child_bought > 0)): ?>
                    <p class="m-0 mb-2.5 text-[11px] text-[#9aa3b0]">
                        <?php if ((int) $k->parent_bought > 0): ?>
                            <?php echo (int) $k->parent_bought; ?> bought by you
                        <?php endif; ?>
                        <?php if ((int) $k->parent_bought > 0 && (int) $k->child_bought > 0): ?>&middot;<?php endif; ?>
                        <?php if ((int) $k->child_bought > 0): ?>
                            <?php echo (int) $k->child_bought; ?> bought by <?php echo htmlspecialchars(explode(' ', (string) $k->full_name)[0], ENT_QUOTES, 'UTF-8'); ?>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>

                <?php if (!empty($k->open_terms)): ?>
                    <p class="m-0 mb-2.5 text-[11px] text-[#006808]">
                        <i class="fas fa-lock-open text-[9px]"></i> Open this session: <?php echo htmlspecialchars((string) $k->open_terms, ENT_QUOTES, 'UTF-8'); ?>
                    </p>
                <?php endif; ?>

                <?php if ((int) $k->unused_cards > 0): ?>
                    <a href="<?php echo parentChildUrl($db, (int) $k->id, 'results'); ?>"
                       class="w-full inline-flex items-center justify-center gap-2 h-[40px] rounded-xl text-white text-[12.5px] font-bold no-underline" style="background:var(--brand-blue);">
                        <i class="fas fa-award text-[11px]"></i> Open Results
                    </a>
                <?php elseif (!$gatewayReady): ?>
                    <div class="rounded-xl bg-amber-50 border border-amber-200 px-3 py-2.5 text-[12px] text-amber-800">
                        Card payment is not set up yet. Please buy from the school office.
                    </div>
                <?php else: ?>
                    <div class="flex items-center gap-2">
                        <a href="<?php echo parentChildUrl($db, (int) $k->id, 'results'); ?>"
                           class="flex-1 inline-flex items-center justify-center gap-2 h-[40px] rounded-xl border border-[#E6E8EC] bg-white text-[12.5px] font-bold text-brand-blue no-underline hover:bg-slate-50">
                            <i class="fas fa-eye text-[11px]"></i> View Results
                        </a>
                        <form method="post" action="/parent/results/card-buy" class="m-0 shrink-0">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="student_id" value="<?php echo (int) $k->id; ?>">
                            <button type="submit"
                                    class="inline-flex items-center justify-center gap-2 h-[40px] px-3 rounded-xl text-white text-[12.5px] font-bold border-0 cursor-pointer"
                                    style="background:var(--brand-blue);">
                                <i class="fas fa-ticket text-[11px]"></i> Buy ₦<?php echo number_format($cardPrice, 0); ?>
                            </button>
                        </form>
                    </div>
                    <p class="m-0 mt-2 text-[11.5px] text-[#9aa3b0]">
                        A card unlocks one term. When results are locked you'll be asked to buy one.
                    </p>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card m-0 mt-6 flex items-start gap-2.5">
        <i class="fas fa-circle-info text-brand-blue text-sm mt-0.5"></i>
        <p class="m-0 text-[12.5px] leading-relaxed text-[#5a6678]">
            Result cards are <strong>not</strong> part of the school fee bill and are never taken from a fee payment.
            If a child's class is set to view results free, no card is needed.
        </p>
    </div>
<?php endif; ?>

<?php render_parent_footer(); ?>
