<?php
/**
 * Student → Wallet
 *
 * Route: /student/finance/wallet
 *
 * Shows the ledger, owned result-check cards, and the deposit / buy-card
 * actions. All money logic lives in `core/Wallet.php` — this page only reads
 * and posts to `wallet-action.php`.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Wallet.php';
require_once __DIR__ . '/../layout.php';

if (!isset($_SESSION['student_id'])) { header('Location: ../auth/login'); exit(); }

$db  = new Database();
$sid = (int) $_SESSION['student_id'];
$wallet = new WalletService($db);

$balance        = $wallet->balance($sid);
$transactions   = $wallet->transactions($sid, 20);
$cards          = $wallet->cards($sid, 20);
$unusedCard     = $wallet->unusedCard($sid);
$cardPrice      = $wallet->cardPrice();
$paystackReady  = $wallet->gateway()->isReady();
$walletOn       = $wallet->walletEnabled();

$flash = $_SESSION['flash_msg'] ?? '';
$flashType = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash_msg'], $_SESSION['flash_type']);

render_student_header('Wallet');
student_page_header(
    'Wallet',
    'Top up your wallet with Paystack and buy result-check cards.',
    $unusedCard
        ? '<a href="/student/academics/results" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-white text-xs font-semibold no-underline" style="background:var(--brand-blue);"><i class="fas fa-award text-xs"></i> Open Results</a>'
        : ''
);
?>

<?php if ($flash !== ''): ?>
    <div class="mb-5 px-4 py-3 rounded-xl text-[13px] font-semibold <?php echo $flashType === 'error' ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'; ?>">
        <?php echo htmlspecialchars($flash, ENT_QUOTES, 'UTF-8'); ?>
    </div>
<?php endif; ?>

<!-- Summary -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-wallet"></i></div>
        <div>
            <div class="stat-number" style="color:#006808; font-size:1.25rem;">₦<?php echo number_format($balance, 2); ?></div>
            <div class="stat-label">Wallet balance</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-ticket"></i></div>
        <div>
            <div class="stat-number" style="color:var(--brand-blue); font-size:1.25rem;"><?php echo count(array_filter($cards, fn($c) => $c->status === 'Unused')); ?></div>
            <div class="stat-label">Unused result cards</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-tag"></i></div>
        <div>
            <div class="stat-number" style="color:#b45309; font-size:1.25rem;">₦<?php echo number_format($cardPrice, 0); ?></div>
            <div class="stat-label">Result card price</div>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">

    <!-- Left: actions -->
    <div class="lg:col-span-1 space-y-6">
        <?php if ($walletOn && $paystackReady): ?>
            <!-- Top up -->
            <div class="card m-0">
                <h3 class="m-0 mb-1">Top up wallet</h3>
                <p class="m-0 mb-4 text-[12.5px] text-[#5a6678]">Pay by card or transfer. The money lands in your wallet.</p>
                <form method="POST" action="/student/finance/wallet/action" class="space-y-3">
                    <input type="hidden" name="action" value="deposit">
                    <div class="grid grid-cols-3 gap-2">
                        <?php foreach ([1000, 2000, 5000] as $amt): ?>
                            <button type="submit" name="amount" value="<?php echo $amt; ?>"
                                    class="h-[40px] rounded-xl border border-[#E6E8EC] bg-white text-[12.5px] font-bold text-brand-blue hover:bg-slate-50 transition-all">
                                ₦<?php echo number_format($amt); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <div class="flex gap-2">
                        <?php /* NOTE: a DIFFERENT field name from the preset buttons above.
                                 Two inputs named "amount" in one form made the browser send
                                 both, and PHP kept the last (often the empty text box), so a
                                 preset top-up could post amount=0. */ ?>
                        <input type="number" name="custom_amount" min="100" step="50" placeholder="Other amount"
                               class="flex-1 h-[40px] bg-[#f8fafc] border border-[#E6E8EC] rounded-xl px-3 text-[13px] outline-none focus:border-brand-blue focus:bg-white">
                        <button type="submit" class="px-4 h-[40px] rounded-xl text-white text-[12.5px] font-bold" style="background:var(--brand-blue);">
                            Continue
                        </button>
                    </div>
                </form>
            </div>

            <!-- Buy card -->
            <?php if (!$unusedCard): ?>
            <div class="card m-0">
                <h3 class="m-0 mb-1">Buy a result card</h3>
                <p class="m-0 mb-4 text-[12.5px] text-[#5a6678]">A card unlocks one term's result sheet.</p>
                <form method="POST" action="/student/finance/wallet/action" class="space-y-2.5">
                    <input type="hidden" name="action" value="buy_card">
                    <button type="submit" name="method" value="wallet"
                            class="w-full h-[42px] rounded-xl text-white text-[12.5px] font-bold <?php echo $balance < $cardPrice ? 'opacity-50 pointer-events-none' : ''; ?>"
                            style="background:var(--brand-blue);">
                        <i class="fas fa-wallet mr-1.5"></i> Pay from wallet (₦<?php echo number_format($cardPrice, 0); ?>)
                    </button>
                    <button type="submit" name="method" value="paystack"
                            class="w-full h-[42px] rounded-xl border border-[#E6E8EC] bg-white text-[12.5px] font-bold text-brand-blue hover:bg-slate-50">
                        <i class="fas fa-credit-card mr-1.5"></i> Pay by card
                    </button>
                    <?php if ($balance < $cardPrice): ?>
                        <p class="m-0 pt-1 text-[11.5px] text-[#9aa3b0]">Wallet balance is below the card price.</p>
                    <?php endif; ?>
                </form>
            </div>
            <?php else: ?>
            <div class="card m-0 text-center">
                <div class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center mx-auto mb-3">
                    <i class="fas fa-ticket"></i>
                </div>
                <h3 class="m-0 mb-1">You have a card</h3>
                <p class="m-0 text-[12.5px] text-[#5a6678]">Open your results and tap <strong>Use my card</strong> to open the term. A card covers one term.</p>
                <a href="/student/academics/results" class="inline-flex items-center justify-center mt-4 px-4 h-[40px] rounded-xl text-white text-[12.5px] font-bold no-underline" style="background:var(--brand-blue);">
                    Go to Results
                </a>
            </div>
            <?php endif; ?>
        <?php elseif (!$walletOn): ?>
            <div class="card m-0">
                <h3 class="m-0 mb-2">Wallet unavailable</h3>
                <p class="m-0 text-[12.5px] text-[#5a6678]">Wallet top-ups are currently turned off. Please contact the school bursary.</p>
            </div>
        <?php else: ?>
            <div class="card m-0">
                <h3 class="m-0 mb-2">Card payment unavailable</h3>
                <p class="m-0 text-[12.5px] text-[#5a6678]">Online payment is not set up yet. Please buy a result card from the school office.</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Right: ledger + cards -->
    <div class="lg:col-span-2 space-y-6">
        <div class="card p-0 overflow-hidden m-0">
            <div class="px-5 py-4 border-b border-[#E6E8EC] bg-slate-50 flex items-center justify-between">
                <h3 class="m-0 text-sm font-bold text-slate-900" style="font-family:'Marcellus',serif;">Wallet activity</h3>
                <span class="text-[11px] text-slate-400"><?php echo count($transactions); ?> record<?php echo count($transactions) === 1 ? '' : 's'; ?></span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-white border-b border-[#E6E8EC]">
                            <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Date</th>
                            <th class="px-3 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">What</th>
                            <th class="px-3 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-right">Amount</th>
                            <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-right">Balance</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($transactions as $t): ?>
                            <?php $isCredit = $t->direction === 'Credit'; ?>
                            <tr class="hover:bg-slate-50/60 transition-colors">
                                <td class="px-5 py-3 text-[12px] text-slate-500"><?php echo date('d M, H:i', strtotime($t->created_at)); ?></td>
                                <td class="px-3 py-3">
                                    <span class="block text-[12.5px] font-semibold text-slate-800"><?php echo htmlspecialchars((string) ($t->description ?: $t->source), ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="text-[11px] text-slate-400"><?php echo htmlspecialchars((string) $t->source, ENT_QUOTES, 'UTF-8'); ?></span>
                                </td>
                                <td class="px-3 py-3 text-right text-[12.5px] font-bold" style="color:<?php echo $isCredit ? '#006808' : '#dc2626'; ?>;">
                                    <?php echo $isCredit ? '+' : '−'; ?>₦<?php echo number_format((float) $t->amount, 2); ?>
                                </td>
                                <td class="px-5 py-3 text-right text-[12.5px] text-slate-700 font-mono">₦<?php echo number_format((float) $t->balance_after, 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (empty($transactions)): ?>
                <div class="p-6"><?php echo student_empty_state('fa-receipt', 'No wallet activity yet. Top up to get started.'); ?></div>
            <?php endif; ?>
        </div>

        <div class="card p-0 overflow-hidden m-0">
            <div class="px-5 py-4 border-b border-[#E6E8EC] bg-slate-50 flex items-center justify-between">
                <h3 class="m-0 text-sm font-bold text-slate-900" style="font-family:'Marcellus',serif;">My result cards</h3>
                <span class="text-[11px] text-slate-400"><?php echo count($cards); ?></span>
            </div>
            <?php if (empty($cards)): ?>
                <div class="p-6"><?php echo student_empty_state('fa-ticket', 'You have not bought a result card yet.'); ?></div>
            <?php else: ?>
                <div class="divide-y divide-slate-100">
                    <?php foreach ($cards as $c): ?>
                        <?php
                            $used = $c->status === 'Used';
                            // A card in this list may have been bought by a parent —
                            // the pool is per learner, so show where it came from.
                            $byParent = (($c->bought_by_type ?? '') === 'Parent');
                        ?>
                        <div class="px-5 py-3.5 flex items-center justify-between gap-3">
                            <div>
                                <div class="font-mono text-[13px] font-bold text-slate-800"><?php echo htmlspecialchars((string) $c->serial, ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="text-[11px] text-slate-400">
                                    <?php echo $used
                                        ? 'Used for ' . htmlspecialchars((string) $c->used_term, ENT_QUOTES, 'UTF-8')
                                        : 'PIN ' . htmlspecialchars((string) $c->pin, ENT_QUOTES, 'UTF-8'); ?>
                                    <?php if ($byParent): ?>
                                        &middot; <span style="color:#006808;">bought by your parent</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold border"
                                  style="color:<?php echo $used ? '#5a6678' : '#006808'; ?>; border-color:<?php echo $used ? '#5a667833' : '#00680833'; ?>; background:<?php echo $used ? '#5a667814' : '#00680814'; ?>;">
                                <?php echo $used ? 'Used' : 'Unused'; ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php render_student_footer(); ?>
