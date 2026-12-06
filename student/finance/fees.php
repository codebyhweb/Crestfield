<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if (!isset($_SESSION['student_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$sid = $_SESSION['student_id'];

// 1. Latest ledger entry
$db->query("SELECT l.*, fs.total_amount as original_structure_amount, fs.term, fs.session
            FROM student_fees_ledger l
            JOIN fee_structures fs ON l.structure_id = fs.id
            WHERE l.student_id = :sid 
            ORDER BY l.updated_at DESC LIMIT 1");
$db->bind(':sid', $sid);
$ledger = $db->single() ?: null;

// 2. Fee breakdown
$structure_items = [];
if ($ledger && !empty($ledger->structure_id)) {
    $db->query("SELECT fsi.*, fc.category_name
                FROM fee_structure_items fsi
                JOIN fee_categories fc ON fsi.category_id = fc.id
                WHERE fsi.structure_id = :fsid");
    $db->bind(':fsid', $ledger->structure_id);
    $structure_items = $db->resultSet() ?: [];
}

// 3. Payment history
$db->query("SELECT * FROM fee_payments WHERE student_id = :sid ORDER BY payment_date DESC");
$db->bind(':sid', $sid);
$payments = $db->resultSet() ?: [];

$totalDue = (float) ($ledger->total_due ?? 0);
$paid     = (float) ($ledger->amount_paid ?? 0);
$balance  = (float) ($ledger->balance ?? 0);
$paidPct  = ($totalDue > 0) ? (int) round(($paid / $totalDue) * 100) : 0;
$status   = (string) ($ledger->status ?? 'Unpaid');
$isCleared = ($balance <= 0);

render_student_header("Fees");

student_page_header(
    'School Fees',
    'Fee structure, payment history and outstanding balance.',
    (!$isCleared && $ledger)
        ? '<a href="/student/finance/pay" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-white text-xs font-semibold no-underline" style="background:var(--brand-blue);"><i class="fas fa-credit-card text-xs"></i> Pay Fees</a>'
        : ''
);
?>

<!-- Summary cards -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-file-invoice-dollar"></i></div>
        <div>
            <div class="stat-number" style="color:var(--brand-blue); font-size:1.25rem;">₦<?php echo number_format($totalDue, 0); ?></div>
            <div class="stat-label">Total Due</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-wallet"></i></div>
        <div>
            <div class="stat-number" style="color:#006808; font-size:1.25rem;">₦<?php echo number_format($paid, 0); ?></div>
            <div class="stat-label">Amount Paid</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic <?php echo $isCleared ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-600'; ?>">
            <i class="fas <?php echo $isCleared ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i>
        </div>
        <div>
            <div class="stat-number" style="color:<?php echo $isCleared ? '#006808' : '#dc2626'; ?>; font-size:1.25rem;">₦<?php echo number_format($balance, 0); ?></div>
            <div class="stat-label">Outstanding</div>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-4 gap-6 items-start">

    <!-- Breakdown -->
    <div class="lg:col-span-1 space-y-6">
        <div class="card m-0">
            <h3 class="m-0 mb-3">Fee Structure</h3>

            <div class="mb-4">
                <div class="flex items-center justify-between text-xs mb-1.5">
                    <span class="text-[#5a6678]">Payment progress</span>
                    <span class="font-semibold" style="color:#006808;"><?php echo $paidPct; ?>%</span>
                </div>
                <div class="h-2 w-full rounded-full bg-[#eef1f5] overflow-hidden">
                    <div class="h-full rounded-full" style="width: <?php echo min(100, $paidPct); ?>%; background:#006808;"></div>
                </div>
            </div>

            <?php if (empty($structure_items)): ?>
                <p class="m-0 text-[13px] text-[#9aa3b0]">No billing structure has been set for this term.</p>
            <?php else: ?>
                <div class="space-y-2.5">
                    <?php foreach ($structure_items as $si): ?>
                        <div class="flex items-start justify-between gap-3 text-[13px]">
                            <span class="text-[#5a6678]"><?php echo htmlspecialchars((string) $si->category_name, ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="font-semibold text-[#3a4250] whitespace-nowrap">₦<?php echo number_format((float) $si->amount, 0); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="mt-4 pt-3 border-t border-[#E6E8EC] space-y-2 text-[13px]">
                <div class="flex items-center justify-between">
                    <span class="text-[#5a6678]">Base total</span>
                    <span class="font-semibold text-[#3a4250]">₦<?php echo number_format((float) ($ledger->original_structure_amount ?? 0), 0); ?></span>
                </div>
                <?php if ($ledger && (float) ($ledger->discount_amount ?? 0) > 0): ?>
                    <div class="flex items-center justify-between">
                        <span class="text-[#5a6678]">Discount</span>
                        <span class="font-semibold" style="color:#006808;">-₦<?php echo number_format((float) $ledger->discount_amount, 0); ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card m-0">
            <h3 class="m-0 mb-3">Status</h3>
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-bold border"
                  style="color:<?php echo $isCleared ? '#006808' : '#b45309'; ?>; border-color:<?php echo $isCleared ? '#00680833' : '#b4530933'; ?>; background:<?php echo $isCleared ? '#00680814' : '#b4530914'; ?>;">
                <?php echo htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?>
            </span>
            <p class="m-0 mt-3 text-[12.5px] leading-relaxed text-[#5a6678]">
                <?php echo $isCleared
                    ? 'All fees for this term have been settled. Thank you.'
                    : 'Please settle the outstanding balance with the school bursary.'; ?>
            </p>
        </div>
    </div>

    <!-- Payment history -->
    <div class="lg:col-span-3 space-y-6">
        <div class="card p-0 overflow-hidden m-0">
            <div class="px-5 py-4 border-b border-[#E6E8EC] bg-slate-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fas fa-receipt text-brand-blue text-xs"></i>
                    <h3 class="m-0 text-sm font-bold text-slate-900" style="font-family:'Marcellus',serif;">Payment History</h3>
                </div>
                <span class="text-[11px] text-slate-400"><?php echo count($payments); ?> payment<?php echo count($payments) === 1 ? '' : 's'; ?></span>
            </div>

            <?php if (empty($payments)): ?>
                <div class="p-6">
                    <?php echo student_empty_state('fa-credit-card', 'No payments have been recorded for your account yet.'); ?>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-white border-b border-[#E6E8EC]">
                                <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Reference</th>
                                <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Date</th>
                                <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Method</th>
                                <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-right">Amount</th>
                                <th class="px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($payments as $pm): ?>
                                <tr class="hover:bg-slate-50/60 transition-colors">
                                    <td class="px-5 py-3.5">
                                        <span class="text-[12.5px] font-semibold text-slate-800 font-mono">
                                            <?php echo htmlspecialchars(substr((string) $pm->uuid, 0, 12), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-[12.5px] text-slate-600">
                                        <?php echo !empty($pm->payment_date) ? date('d M Y', strtotime((string) $pm->payment_date)) : '—'; ?>
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <span class="inline-flex px-2.5 py-1 rounded-md text-[11px] font-semibold bg-slate-50 border border-[#E6E8EC] text-slate-600">
                                            <?php echo htmlspecialchars((string) ($pm->payment_method ?? '—'), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-right text-[13px] font-bold" style="color:#006808;">
                                        ₦<?php echo number_format((float) $pm->amount_paid, 2); ?>
                                    </td>
                                    <td class="px-5 py-3.5 text-right">
                                        <a href="receipt_view/<?php echo urlencode((string) $pm->uuid); ?>"
                                           class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-50 border border-[#E6E8EC] text-slate-500 hover:text-brand-blue hover:bg-slate-100 transition-all no-underline"
                                           title="Open receipt">
                                            <i class="fas fa-print text-[11px]"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="card m-0 flex items-start gap-2.5">
            <i class="fas fa-shield-halved text-emerald-600 text-sm mt-0.5"></i>
            <p class="m-0 text-[12.5px] leading-relaxed text-[#5a6678]">
                All payments are processed through secure gateways. Keep a copy of each official receipt.
            </p>
        </div>
    </div>
</div>

<?php render_student_footer(); ?>
