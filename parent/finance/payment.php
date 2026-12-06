<?php
/**
 * Parent → Pay School Fees
 *
 * Route: /parent/child/<student uuid>/pay/<ledger uuid>
 *
 * THREE WAYS TO PAY, all landing in core/FeePayment.php:
 *   1. Pay online (Paystack)        → Confirmed immediately after verification
 *   2. Bank transfer + upload proof → Pending until the bursary confirms
 *   3. (Admin manual entry lives in Manage → Finance → Record Payment)
 *
 * Nothing is written to the ledger here — only a payment row and then a
 * recalculation, so the balance can never drift.
 */
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/FeePayment.php';
require_once '../layout.php';

if (!isset($_SESSION['parent_id'])) { header('Location: ../auth/login'); exit(); }
if ($_SERVER['REQUEST_METHOD'] !== 'GET') { header('Location: /parent/dashboard'); exit(); }

$db  = new Database();
$pid = (int) $_SESSION['parent_id'];
$sid = parentChildId($db);
if (!$sid) { header('Location: ../dashboard'); exit(); }

$fees     = new FeePaymentService($db);
$ledgerId = (int) ($_GET['id'] ?? 0);

// Every child of this parent that still owes something.
$stmt = $db->pdo()->prepare("
    SELECT s.id, s.first_name, s.last_name, s.admission_no,
           TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS full_name,
           c.class_name, l.id AS ledger_id, l.total_due, l.balance, l.amount_paid, l.status
    FROM parent_student ps
    JOIN students s ON s.id = ps.student_id
    LEFT JOIN student_academic sa ON sa.student_id = s.id
    LEFT JOIN classes c ON c.id = sa.class_id
    JOIN student_fees_ledger l ON l.student_id = s.id
    WHERE ps.parent_id = ?
    ORDER BY s.first_name ASC");
$stmt->execute([$pid]);
$rows = $stmt->fetchAll(PDO::FETCH_OBJ) ?: [];

// Only one ledger per learner should be shown (the latest).
$byStudent = [];
foreach ($rows as $r) {
    $byStudent[(int) $r->id] = $r;   // later rows overwrite earlier ones
}
$students = array_values($byStudent);

$selected = null;
foreach ($students as $s) {
    if ($ledgerId > 0 && (int) $s->ledger_id === $ledgerId) { $selected = $s; break; }
}
if (!$selected && $students) { $selected = $students[0]; }
if ($selected) { $ledgerId = (int) $selected->ledger_id; }

// Refresh the true balance (a proof may have been confirmed since page load).
$state = $selected ? $fees->recalcLedger($ledgerId) : ['paid' => 0, 'balance' => 0, 'status' => 'Unpaid'];
$outstanding = (float) $state['balance'];

$bank        = $fees->bankDetails();
$hasBank     = $fees->hasBankDetails();
$onlineOn    = $fees->onlineEnabled();
$transferOn  = $fees->transferEnabled();
$partialOK   = $fees->partialAllowed();
$minPartial  = $fees->minPartial();
$payments    = $selected ? $fees->paymentsFor($ledgerId) : [];

$flash     = $_SESSION['flash_msg'] ?? '';
$flashType = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash_msg'], $_SESSION['flash_type']);

render_parent_header('Pay Fees');
?>
<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="<?php echo parentChildUrl($db, $sid, 'fees'); ?>" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Fees
    </a>
</nav>

<?php parent_page_header('Pay School Fees', 'Pay online, transfer to the school account, or check what has been recorded.'); ?>

<?php if ($flash !== ''): ?>
    <div class="mb-4 px-4 py-3 rounded-xl text-[13px] font-semibold <?php echo $flashType === 'error' ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'; ?>">
        <?php echo htmlspecialchars($flash, ENT_QUOTES, 'UTF-8'); ?>
    </div>
<?php endif; ?>

<?php if (empty($students)): ?>
    <?php echo parent_empty_state('fa-circle-check', 'No fee account has been billed for your children yet.'); ?>
<?php else: ?>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">

    <!-- Learner picker + balance -->
    <div class="space-y-4">
        <div class="card m-0">
            <h4 class="m-0 mb-3 pb-2 border-b border-brand-border text-[12px] font-semibold text-[#5a6678]">Select Child</h4>
            <div class="space-y-2">
                <?php foreach ($students as $l):
                    $isSel = ($selected && (int) $selected->ledger_id === (int) $l->ledger_id);
                    $lBal  = (float) $l->balance;
                ?>
                    <a href="<?php echo parentChildUrl($db, (int) $l->id, 'pay/' . rawurlencode(rowUuid($db, 'student_fees_ledger', (int) $l->ledger_id))); ?>"
                       class="block p-3 rounded-xl border no-underline transition-colors <?php echo $isSel
                            ? 'bg-[#eef2f7] border-brand-blue'
                            : 'bg-[#f7f8fa] border-[#E6E8EC] hover:border-[#d5dbe5]'; ?>">
                        <span class="flex items-center justify-between gap-3">
                            <span class="min-w-0">
                                <span class="block text-[13px] font-semibold text-[#3a4250] truncate"><?php echo htmlspecialchars((string) $l->full_name, ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="block text-[12px] text-[#9aa3b0]"><?php echo htmlspecialchars((string) ($l->class_name ?? ''), ENT_QUOTES, 'UTF-8'); ?></span>
                            </span>
                            <span class="shrink-0 text-[12.5px] font-bold" style="color:<?php echo $lBal > 0 ? '#b45309' : '#006808'; ?>;">
                                ₦<?php echo number_format($lBal, 0); ?>
                            </span>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($selected): ?>
            <div class="card m-0 text-center">
                <p class="m-0 text-[12px] text-[#9aa3b0]">Outstanding</p>
                <p class="m-0 mt-1 text-3xl font-bold" style="color:<?php echo $outstanding > 0 ? '#b45309' : '#006808'; ?>;">
                    ₦<?php echo number_format($outstanding, 2); ?>
                </p>
                <p class="m-0 mt-2 text-[12px] text-[#9aa3b0]">
                    Billed ₦<?php echo number_format((float) $selected->total_due, 2); ?>
                    &middot; Paid ₦<?php echo number_format((float) $state['paid'], 2); ?>
                </p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Payment options -->
    <div class="lg:col-span-2 space-y-4">
        <?php if (!$selected): ?>
            <?php echo parent_empty_state('fa-wallet', 'Select a child to see payment options.'); ?>

        <?php elseif ($outstanding <= 0): ?>
            <?php echo parent_empty_state('fa-circle-check', 'All fees are paid up. Nothing outstanding.'); ?>

        <?php else: ?>

            <!-- 1. PAY ONLINE -->
            <div class="card m-0">
                <div class="flex items-start gap-3 mb-3">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0" style="background:#00680814; color:#006808;">
                        <i class="fas fa-credit-card"></i>
                    </div>
                    <div>
                        <h3 class="m-0 text-[14px] font-bold" style="color:var(--brand-blue);">Pay online</h3>
                        <p class="m-0 mt-0.5 text-[12px] text-[#5a6678]">Card or bank transfer through Paystack. Confirmed instantly.</p>
                    </div>
                </div>

                <?php if (!$onlineOn): ?>
                    <p class="m-0 text-[12.5px] text-[#9aa3b0]">Online payment is currently turned off by the school.</p>
                <?php else: ?>
                    <form method="POST" action="/parent/finance/pay/action" class="space-y-3">
                        <input type="hidden" name="action" value="online">
                        <input type="hidden" name="ledger_id" value="<?php echo (int) $ledgerId; ?>">
                        <input type="hidden" name="student_id" value="<?php echo (int) $selected->id; ?>">
                        <div class="flex flex-col sm:flex-row gap-3">
                            <div class="flex-1">
                                <label class="block text-[11px] font-semibold text-[#5a6678] mb-1.5">Amount (₦)</label>
                                <input type="number" name="amount" min="<?php echo $partialOK ? htmlspecialchars((string) $minPartial, ENT_QUOTES, 'UTF-8') : htmlspecialchars((string) $outstanding, ENT_QUOTES, 'UTF-8'); ?>"
                                       max="<?php echo htmlspecialchars((string) $outstanding, ENT_QUOTES, 'UTF-8'); ?>" step="50"
                                       value="<?php echo htmlspecialchars((string) $outstanding, ENT_QUOTES, 'UTF-8'); ?>"
                                       class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-[15px] font-semibold text-[#3a4250] outline-none focus:border-brand-blue transition-colors" required>
                            </div>
                            <div class="flex items-end">
                                <button type="submit" class="btn-view justify-center h-11 border-0 cursor-pointer px-5" style="background:var(--brand-blue); color:#fff;">
                                    <i class="fas fa-arrow-right-to-bracket text-[12px]"></i> Pay now
                                </button>
                            </div>
                        </div>
                        <p class="m-0 text-[11.5px] text-[#9aa3b0]">
                            <?php if ($partialOK): ?>
                                Part payments allowed from ₦<?php echo number_format($minPartial, 0); ?> up to ₦<?php echo number_format($outstanding, 2); ?>.
                            <?php else: ?>
                                Full balance of ₦<?php echo number_format($outstanding, 2); ?> is required.
                            <?php endif; ?>
                        </p>
                    </form>
                <?php endif; ?>
            </div>

            <!-- 2. BANK TRANSFER -->
            <div class="card m-0">
                <div class="flex items-start gap-3 mb-3">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0" style="background:#b4530914; color:#b45309;">
                        <i class="fas fa-building-columns"></i>
                    </div>
                    <div>
                        <h3 class="m-0 text-[14px] font-bold" style="color:var(--brand-blue);">Bank transfer</h3>
                        <p class="m-0 mt-0.5 text-[12px] text-[#5a6678]">Transfer to the school account, then upload the receipt. The bursary confirms it.</p>
                    </div>
                </div>

                <?php if (!$transferOn): ?>
                    <p class="m-0 text-[12.5px] text-[#9aa3b0]">Bank transfer is currently turned off by the school.</p>
                <?php elseif (!$hasBank): ?>
                    <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-[12.5px] text-amber-800">
                        <i class="fas fa-circle-info mr-1.5"></i>
                        The school has not published its bank details yet. Please contact the bursary.
                    </div>
                <?php else: ?>
                    <div class="rounded-xl border border-[#E6E8EC] bg-slate-50 p-4 mb-4 space-y-1.5 text-[13px]">
                        <div class="flex items-center justify-between">
                            <span class="text-[#5a6678]">Bank</span>
                            <span class="font-semibold text-[#3a4250]"><?php echo htmlspecialchars($bank['bank_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-[#5a6678]">Account name</span>
                            <span class="font-semibold text-[#3a4250]"><?php echo htmlspecialchars($bank['account_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-[#5a6678]">Account number</span>
                            <span class="font-mono font-bold text-[15px]" style="color:var(--brand-blue);"><?php echo htmlspecialchars($bank['account_number'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <?php if ($bank['instructions'] !== ''): ?>
                            <p class="m-0 pt-2 mt-1 border-t border-[#E6E8EC] text-[12px] text-[#5a6678] leading-relaxed">
                                <?php echo nl2br(htmlspecialchars($bank['instructions'], ENT_QUOTES, 'UTF-8')); ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <form method="POST" action="/parent/finance/pay/action" enctype="multipart/form-data" class="space-y-3">
                        <input type="hidden" name="action" value="transfer">
                        <input type="hidden" name="ledger_id" value="<?php echo (int) $ledgerId; ?>">
                        <input type="hidden" name="student_id" value="<?php echo (int) $selected->id; ?>">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5a6678] mb-1.5">Amount transferred (₦)</label>
                                <input type="number" name="amount" min="<?php echo $partialOK ? htmlspecialchars((string) $minPartial, ENT_QUOTES, 'UTF-8') : htmlspecialchars((string) $outstanding, ENT_QUOTES, 'UTF-8'); ?>"
                                       max="<?php echo htmlspecialchars((string) $outstanding, ENT_QUOTES, 'UTF-8'); ?>" step="50"
                                       value="<?php echo htmlspecialchars((string) $outstanding, ENT_QUOTES, 'UTF-8'); ?>"
                                       class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-[14px] font-semibold text-[#3a4250] outline-none focus:border-brand-blue" required>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5a6678] mb-1.5">Bank reference / teller no.</label>
                                <input type="text" name="reference_no" maxlength="100" placeholder="e.g. TRF-8892013"
                                       class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-[14px] text-[#3a4250] outline-none focus:border-brand-blue">
                            </div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#5a6678] mb-1.5">Upload receipt (image or PDF)</label>
                            <input type="file" name="proof" accept="image/png,image/jpeg,image/webp,application/pdf" data-upload="document" class="w-full text-[13px]" required>
                        </div>
                        <button type="submit" class="btn-view justify-center h-11 border-0 cursor-pointer w-full sm:w-auto px-5">
                            <i class="fas fa-upload text-[12px]"></i> Submit receipt for confirmation
                        </button>
                        <p class="m-0 text-[11.5px] text-[#9aa3b0]">
                            Your payment shows as <strong>Pending</strong> until the bursary confirms the receipt.
                        </p>
                    </form>
                <?php endif; ?>
            </div>

            <!-- 3. HISTORY -->
            <div class="card p-0 overflow-hidden m-0">
                <div class="px-5 py-3 border-b border-brand-border bg-slate-50">
                    <h4 class="m-0 text-[12.5px] font-bold text-slate-800">Payment history</h4>
                </div>
                <?php if (empty($payments)): ?>
                    <div class="p-5"><?php echo parent_empty_state('fa-receipt', 'No payments recorded yet.'); ?></div>
                <?php else: ?>
                    <div class="divide-y divide-slate-100">
                        <?php foreach ($payments as $p):
                            $isConfirmed = $p->status === 'Confirmed';
                            $isPending   = $p->status === 'Pending';
                        ?>
                            <div class="px-5 py-3 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="text-[13px] font-semibold text-[#3a4250]">₦<?php echo number_format((float) $p->amount_paid, 2); ?>
                                        <span class="font-normal text-[11.5px] text-[#9aa3b0]">· <?php echo htmlspecialchars((string) $p->payment_method, ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                    <div class="text-[11px] text-[#9aa3b0]">
                                        <?php echo date('d M Y, H:i', strtotime($p->payment_date)); ?>
                                        &middot; <?php echo htmlspecialchars((string) $p->receipt_no, ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                </div>
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold border shrink-0"
                                      style="color:<?php echo $isConfirmed ? '#006808' : ($isPending ? '#b45309' : '#dc2626'); ?>;
                                             border-color:<?php echo $isConfirmed ? '#00680833' : ($isPending ? '#b4530933' : '#dc262633'); ?>;
                                             background:<?php echo $isConfirmed ? '#00680814' : ($isPending ? '#b4530914' : '#dc262614'); ?>;">
                                    <?php echo htmlspecialchars((string) $p->status, ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php render_parent_footer(); ?>
