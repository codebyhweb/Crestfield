<?php
/**
 * Student → Pay School Fees.
 *
 * Route: /student/finance/pay
 *
 * Same three paths as the parent portal, but for the signed-in learner only.
 * Shared UI is built here; the money logic is entirely core/FeePayment.php.
 */
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/FeePayment.php';
require_once '../layout.php';

if (!isset($_SESSION['student_id'])) { header('Location: ../auth/login'); exit(); }
if ($_SERVER['REQUEST_METHOD'] !== 'GET') { header('Location: /student/finance/fees'); exit(); }

$db  = new Database();
$sid = (int) $_SESSION['student_id'];
$fees = new FeePaymentService($db);

$ledger = $fees->ledgerForStudent($sid);
$state  = $ledger ? $fees->recalcLedger((int) $ledger->id) : ['paid' => 0, 'balance' => 0, 'status' => 'Unpaid'];
$outstanding = (float) $state['balance'];

$bank       = $fees->bankDetails();
$hasBank    = $fees->hasBankDetails();
$onlineOn   = $fees->onlineEnabled();
$transferOn = $fees->transferEnabled();
$partialOK  = $fees->partialAllowed();
$minPartial = $fees->minPartial();
$payments   = $ledger ? $fees->paymentsFor((int) $ledger->id) : [];

$flash     = $_SESSION['flash_msg'] ?? '';
$flashType = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash_msg'], $_SESSION['flash_type']);

$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

render_student_header('Pay Fees');
student_page_header('Pay School Fees', 'Pay online, transfer to the school account, or check what has been recorded.');
?>

<?php if ($flash !== ''): ?>
    <div class="mb-4 px-4 py-3 rounded-xl text-[13px] font-semibold <?php echo $flashType === 'error' ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'; ?>">
        <?php echo $h($flash); ?>
    </div>
<?php endif; ?>

<?php if (!$ledger): ?>
    <?php echo student_empty_state('fa-file-invoice', 'You have not been billed for any term yet.'); ?>
<?php elseif ($outstanding <= 0): ?>
    <?php echo student_empty_state('fa-circle-check', 'All your fees are paid up. Nothing outstanding.'); ?>
<?php else: ?>

<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-file-invoice-dollar"></i></div>
        <div>
            <div class="stat-number" style="color:var(--brand-blue); font-size:1.2rem;">₦<?php echo number_format((float) $ledger->total_due, 0); ?></div>
            <div class="stat-label">Billed</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-wallet"></i></div>
        <div>
            <div class="stat-number" style="color:#006808; font-size:1.2rem;">₦<?php echo number_format((float) $state['paid'], 0); ?></div>
            <div class="stat-label">Paid</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-circle-exclamation"></i></div>
        <div>
            <div class="stat-number" style="color:#b45309; font-size:1.2rem;">₦<?php echo number_format($outstanding, 0); ?></div>
            <div class="stat-label">Outstanding</div>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-start">

    <!-- Online -->
    <div class="space-y-4">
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
                <form method="POST" action="/student/finance/pay/action" class="space-y-3">
                    <input type="hidden" name="action" value="online">
                    <input type="hidden" name="ledger_id" value="<?php echo (int) $ledger->id; ?>">
                    <div>
                        <label class="block text-[11px] font-semibold text-[#5a6678] mb-1.5">Amount (₦)</label>
                        <input type="number" name="amount" step="50"
                               min="<?php echo $partialOK ? $h($minPartial) : $h($outstanding); ?>"
                               max="<?php echo $h($outstanding); ?>"
                               value="<?php echo $h($outstanding); ?>" required
                               class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-[15px] font-semibold text-[#3a4250] outline-none focus:border-brand-blue">
                    </div>
                    <button type="submit" class="w-full h-11 rounded-xl text-white text-[12.5px] font-bold border-0 cursor-pointer" style="background:var(--brand-blue);">
                        <i class="fas fa-arrow-right-to-bracket"></i> Pay now
                    </button>
                    <p class="m-0 text-[11.5px] text-[#9aa3b0]">
                        <?php echo $partialOK
                            ? 'Part payments allowed from ₦' . number_format($minPartial, 0) . '.'
                            : 'Full balance of ₦' . number_format($outstanding, 2) . ' is required.'; ?>
                    </p>
                </form>
            <?php endif; ?>
        </div>

        <!-- Transfer -->
        <div class="card m-0">
            <div class="flex items-start gap-3 mb-3">
                <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0" style="background:#b4530914; color:#b45309;">
                    <i class="fas fa-building-columns"></i>
                </div>
                <div>
                    <h3 class="m-0 text-[14px] font-bold" style="color:var(--brand-blue);">Bank transfer</h3>
                    <p class="m-0 mt-0.5 text-[12px] text-[#5a6678]">Transfer, then upload the receipt for the bursary to confirm.</p>
                </div>
            </div>

            <?php if (!$transferOn): ?>
                <p class="m-0 text-[12.5px] text-[#9aa3b0]">Bank transfer is currently turned off.</p>
            <?php elseif (!$hasBank): ?>
                <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-[12.5px] text-amber-800">
                    The school has not published its bank details yet. Please contact the bursary.
                </div>
            <?php else: ?>
                <div class="rounded-xl border border-[#E6E8EC] bg-slate-50 p-4 mb-4 space-y-1.5 text-[13px]">
                    <div class="flex items-center justify-between"><span class="text-[#5a6678]">Bank</span><span class="font-semibold text-[#3a4250]"><?php echo $h($bank['bank_name']); ?></span></div>
                    <div class="flex items-center justify-between"><span class="text-[#5a6678]">Account name</span><span class="font-semibold text-[#3a4250]"><?php echo $h($bank['account_name']); ?></span></div>
                    <div class="flex items-center justify-between"><span class="text-[#5a6678]">Account number</span><span class="font-mono font-bold text-[15px]" style="color:var(--brand-blue);"><?php echo $h($bank['account_number']); ?></span></div>
                    <?php if ($bank['instructions'] !== ''): ?>
                        <p class="m-0 pt-2 mt-1 border-t border-[#E6E8EC] text-[12px] text-[#5a6678]"><?php echo nl2br($h($bank['instructions'])); ?></p>
                    <?php endif; ?>
                </div>

                <form method="POST" action="/student/finance/pay/action" enctype="multipart/form-data" class="space-y-3">
                    <input type="hidden" name="action" value="transfer">
                    <input type="hidden" name="ledger_id" value="<?php echo (int) $ledger->id; ?>">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-[#5a6678] mb-1.5">Amount (₦)</label>
                            <input type="number" name="amount" step="50"
                                   min="<?php echo $partialOK ? $h($minPartial) : $h($outstanding); ?>"
                                   max="<?php echo $h($outstanding); ?>" value="<?php echo $h($outstanding); ?>" required
                                   class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-[14px] font-semibold text-[#3a4250] outline-none focus:border-brand-blue">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#5a6678] mb-1.5">Reference</label>
                            <input type="text" name="reference_no" maxlength="100" placeholder="Teller / transfer no."
                                   class="w-full rounded-xl border border-[#E6E8EC] bg-[#f7f8fa] px-3 py-2.5 text-[14px] text-[#3a4250] outline-none focus:border-brand-blue">
                        </div>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-[#5a6678] mb-1.5">Upload receipt (image or PDF)</label>
                        <input type="file" name="proof" accept="image/png,image/jpeg,image/webp,application/pdf" data-upload="document" class="w-full text-[13px]" required>
                    </div>
                    <button type="submit" class="w-full h-11 rounded-xl text-white text-[12.5px] font-bold border-0 cursor-pointer" style="background:var(--brand-blue);">
                        <i class="fas fa-upload"></i> Submit receipt
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- History -->
    <div class="card p-0 overflow-hidden m-0">
        <div class="px-5 py-3 border-b border-[#E6E8EC] bg-slate-50">
            <h4 class="m-0 text-[12.5px] font-bold text-slate-800">Payment history</h4>
        </div>
        <?php if (empty($payments)): ?>
            <div class="p-5"><?php echo student_empty_state('fa-receipt', 'No payments recorded yet.'); ?></div>
        <?php else: ?>
            <div class="divide-y divide-slate-100">
                <?php foreach ($payments as $p):
                    $isConfirmed = $p->status === 'Confirmed';
                    $isPending   = $p->status === 'Pending';
                ?>
                    <div class="px-5 py-3 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-[13px] font-semibold text-[#3a4250]">₦<?php echo number_format((float) $p->amount_paid, 2); ?>
                                <span class="font-normal text-[11.5px] text-[#9aa3b0]">· <?php echo $h($p->payment_method); ?></span>
                            </div>
                            <div class="text-[11px] text-[#9aa3b0]">
                                <?php echo date('d M Y, H:i', strtotime($p->payment_date)); ?>
                                &middot; <?php echo $h($p->receipt_no); ?>
                            </div>
                        </div>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold border shrink-0"
                              style="color:<?php echo $isConfirmed ? '#006808' : ($isPending ? '#b45309' : '#dc2626'); ?>;
                                     border-color:<?php echo $isConfirmed ? '#00680833' : ($isPending ? '#b4530933' : '#dc262633'); ?>;
                                     background:<?php echo $isConfirmed ? '#00680814' : ($isPending ? '#b4530914' : '#dc262614'); ?>;">
                            <?php echo $h($p->status); ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php render_student_footer(); ?>
