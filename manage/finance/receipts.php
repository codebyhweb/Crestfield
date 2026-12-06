<?php
/**
 * Manage → Finance → Transfer Receipts
 *
 * Route: /manage/finance/receipts
 *        (generic /manage/<module>/<action> fallback — no router edit needed)
 *
 * Lists bank-transfer proofs uploaded by parents/students that are waiting for
 * confirmation, and lets the bursary confirm or reject each one. Confirming
 * recalculates the ledger; rejecting leaves the balance untouched.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/FeePayment.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db   = new Database();
$fees = new FeePaymentService($db);

// ---------------------------------------------------------------- POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review_payment'])) {
    $paymentId = (int) ($_POST['payment_id'] ?? 0);
    $decision  = (string) ($_POST['decision'] ?? '');
    $note      = trim((string) ($_POST['note'] ?? ''));

    $res = $fees->review($paymentId, $decision, (int) ($_SESSION['admin_id'] ?? 0), $note);
    if ($res['ok']) {
        logActivity('admin', $_SESSION['admin_id'] ?? 0, "Fee receipt #{$paymentId} {$decision}");
        setFlashAndReload(
            'Payment ' . strtolower($decision) . '.', ($decision === 'Confirmed' ? 'success' : 'info'),
            '/manage/finance/receipts'
        );
    }
    setFlashAndReload($res['error'] ?? 'Could not update the payment.', 'error', '/manage/finance/receipts');
}

$pending = $fees->pendingProofs(200);

// Recently reviewed, for context.
$recent = [];
try {
    $recent = $db->pdo()->query("
        SELECT fp.*, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS student_name, s.admission_no
        FROM fee_payments fp
        JOIN students s ON s.id = fp.student_id
        WHERE fp.status <> 'Pending'
        ORDER BY fp.verified_at DESC, fp.id DESC
        LIMIT 15")->fetchAll(PDO::FETCH_OBJ) ?: [];
} catch (Throwable $e) { $recent = []; }

$pendingTotal = 0.0;
foreach ($pending as $p) { $pendingTotal += (float) $p->amount_paid; }

render_header('Transfer Receipts');
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Transfer Receipts</h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">Bank-transfer proofs waiting for confirmation.</p>
        </div>
    </div>
    <a href="/manage/finance/collect" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline">
        <i class="fas fa-plus text-[#FDC801]"></i> Record Payment
    </a>
</div>

<div class="grid grid-cols-2 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-hourglass-half"></i></div>
        <div>
            <div class="stat-number" style="color:#b45309;"><?php echo count($pending); ?></div>
            <div class="stat-label">Waiting for review</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-money-bill-wave"></i></div>
        <div>
            <div class="stat-number" style="color:var(--brand-blue); font-size:1.25rem;">₦<?php echo number_format($pendingTotal, 2); ?></div>
            <div class="stat-label">Value pending</div>
        </div>
    </div>
</div>

<div class="card p-0 overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-[#E6E8EC] bg-slate-50 flex items-center justify-between">
        <h3 class="m-0 text-sm font-bold text-slate-900" style="font-family:'Marcellus',serif;">Pending proofs</h3>
        <span class="text-[11px] text-slate-400"><?php echo count($pending); ?> record<?php echo count($pending) === 1 ? '' : 's'; ?></span>
    </div>

    <?php if (empty($pending)): ?>
        <div class="p-8 text-center text-slate-400">
            <i class="fas fa-circle-check text-2xl text-emerald-300 mb-2 block"></i>
            <p class="m-0 text-[12.5px]">No transfer receipts are waiting for review.</p>
        </div>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table>
            <thead>
                <tr>
                    <th>Student</th>
                    <th>Amount</th>
                    <th>Outstanding</th>
                    <th>Reference</th>
                    <th>Uploaded</th>
                    <th>Proof</th>
                    <th style="text-align:right;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pending as $p): ?>
                    <tr>
                        <td>
                            <div class="font-semibold text-[#3a4250]"><?php echo htmlspecialchars((string) $p->student_name, ENT_QUOTES, 'UTF-8'); ?></div>
                            <div class="text-[11px] text-[#9aa3b0] font-mono"><?php echo htmlspecialchars((string) ($p->admission_no ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                        </td>
                        <td class="font-semibold">₦<?php echo number_format((float) $p->amount_paid, 2); ?></td>
                        <td class="text-[#5a6678]">₦<?php echo number_format((float) $p->balance, 2); ?></td>
                        <td class="font-mono text-[12px] text-[#5a6678]"><?php echo htmlspecialchars((string) ($p->reference_no ?: '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td class="text-[12px] text-[#5a6678]"><?php echo date('d M, H:i', strtotime($p->payment_date)); ?></td>
                        <td>
                            <?php if (!empty($p->proof_file)): ?>
                                <a href="/uploads/settings/<?php echo rawurlencode((string) $p->proof_file); ?>" target="_blank" rel="noopener"
                                   class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-[#E6E8EC] bg-white text-[11.5px] font-semibold text-brand-blue no-underline hover:bg-slate-50">
                                    <i class="fas fa-paperclip"></i> View
                                </a>
                            <?php else: ?>
                                <span class="text-[#9aa3b0] text-[12px]">—</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:right;">
                            <div class="flex items-center justify-end gap-2">
                                <form method="POST" class="m-0">
                                    <input type="hidden" name="payment_id" value="<?php echo (int) $p->id; ?>">
                                    <input type="hidden" name="decision" value="Confirmed">
                                    <button type="submit" name="review_payment" value="1"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-white text-[11.5px] font-bold cursor-pointer border-0" style="background:#006808;">
                                        <i class="fas fa-check"></i> Confirm
                                    </button>
                                </form>
                                <form method="POST" class="m-0" onsubmit="return confirm('Reject this receipt? The balance will not change.');">
                                    <input type="hidden" name="payment_id" value="<?php echo (int) $p->id; ?>">
                                    <input type="hidden" name="decision" value="Rejected">
                                    <button type="submit" name="review_payment" value="1"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white border border-[#E6E8EC] text-[11.5px] font-bold text-rose-600 hover:bg-rose-50 cursor-pointer">
                                        <i class="fas fa-xmark"></i> Reject
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="card p-0 overflow-hidden">
    <div class="px-5 py-4 border-b border-[#E6E8EC] bg-slate-50">
        <h3 class="m-0 text-sm font-bold text-slate-900" style="font-family:'Marcellus',serif;">Recently reviewed</h3>
    </div>
    <?php if (empty($recent)): ?>
        <div class="p-8 text-center text-slate-400">
            <i class="fas fa-receipt text-2xl text-slate-300 mb-2 block"></i>
            <p class="m-0 text-[12.5px]">No reviewed payments yet.</p>
        </div>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table>
            <thead>
                <tr><th>Student</th><th>Amount</th><th>Method</th><th>Receipt</th><th>Status</th><th>Reviewed</th></tr>
            </thead>
            <tbody>
                <?php foreach ($recent as $r): ?>
                    <tr>
                        <td class="font-semibold text-[#3a4250]"><?php echo htmlspecialchars((string) $r->student_name, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>₦<?php echo number_format((float) $r->amount_paid, 2); ?></td>
                        <td class="text-[12px] text-[#5a6678]"><?php echo htmlspecialchars((string) $r->payment_method, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td class="font-mono text-[11.5px] text-[#9aa3b0]"><?php echo htmlspecialchars((string) $r->receipt_no, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold border"
                                  style="color:<?php echo $r->status === 'Confirmed' ? '#006808' : '#dc2626'; ?>;
                                         border-color:<?php echo $r->status === 'Confirmed' ? '#00680833' : '#dc262633'; ?>;
                                         background:<?php echo $r->status === 'Confirmed' ? '#00680814' : '#dc262614'; ?>;">
                                <?php echo htmlspecialchars((string) $r->status, ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td class="text-[12px] text-[#5a6678]"><?php echo $r->verified_at ? date('d M, H:i', strtotime($r->verified_at)) : '—'; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php render_footer(); ?>
