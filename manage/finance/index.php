<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Fetch Core Stats
$db->query("SELECT 
            SUM(total_due) as total_expected,
            SUM(amount_paid) as total_collected,
            SUM(balance) as total_outstanding,
            COUNT(CASE WHEN status = 'Paid' THEN 1 END) as paid_students,
            COUNT(CASE WHEN status = 'Partial' THEN 1 END) as partial_students,
            COUNT(CASE WHEN status = 'Unpaid' THEN 1 END) as unpaid_students
            FROM student_fees_ledger");
$stats = $db->single();

$totalExpected = (float)($stats->total_expected ?? 0);
$totalCollected = (float)($stats->total_collected ?? 0);
$totalOutstanding = (float)($stats->total_outstanding ?? 0);
$efficiency = ($totalExpected > 0) ? round(($totalCollected / $totalExpected) * 100, 1) : 0;

// Fetch Recent Payments
$db->query("SELECT p.*, s.first_name, s.last_name, s.student_id as reg_no, s.admission_no 
            FROM fee_payments p 
            JOIN students s ON p.student_id = s.id 
            ORDER BY p.payment_date DESC LIMIT 10");
$recent_payments = $db->resultSet() ?: [];

render_header("Finance");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Finance
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Fee collection, income and student balances.
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/manage/finance/collect" class="inline-flex items-center gap-2 bg-[#006808] hover:bg-[#006808]/90 text-white text-xs font-semibold px-4 h-[40px] rounded-xl shadow transition-all">
                <i class="fas fa-cash-register text-xs text-[#FDC801]"></i> Record Payment
            </a>
            <a href="/manage/finance/setup" class="inline-flex items-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-sliders-h text-xs"></i> Fee Setup
            </a>
            <a href="/manage/finance/debtors" class="inline-flex items-center gap-2 px-3.5 h-[40px] rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700 hover:bg-rose-100 transition-all shadow-sm">
                <i class="fas fa-user-clock text-xs"></i> Debtors (<?php echo (int)($stats->unpaid_students ?? 0); ?>)
            </a>
        </div>
    </div>

    <!-- STAT METRIC CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-coins"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.3rem;">₦<?php echo number_format($totalExpected, 0); ?></div>
                <div class="stat-label">Total Expected</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-wallet"></i></div>
            <div>
                <div class="stat-number" style="color:#006808; font-size:1.3rem;">₦<?php echo number_format($totalCollected, 0); ?></div>
                <div class="stat-label">Total Realized</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-rose-50 text-rose-600"><i class="fas fa-hand-holding-usd"></i></div>
            <div>
                <div class="stat-number" style="color:#dc2626; font-size:1.3rem;">₦<?php echo number_format($totalOutstanding, 0); ?></div>
                <div class="stat-label">Outstanding Fees</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-chart-line"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.3rem;"><?php echo $efficiency; ?>%</div>
                <div class="stat-label">Collection Rate</div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        
        <!-- LEFT 8 COLS: CHART & RECENT TRANSACTIONS -->
        <div class="lg:col-span-8 space-y-6">
            
            <!-- Collection Performance Chart -->
            <div class="card p-5 mb-0">
                <div class="flex items-center justify-between mb-4 border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 m-0" style="font-family:'Marcellus',serif;">Revenue Realization Trend</h3>
                        <p class="text-xs text-slate-400 m-0">Inflow breakdown over the operational term cycle</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <i class="fas fa-check-circle text-[10px]"></i> Live Sync
                    </span>
                </div>
                <div class="h-[240px]">
                    <canvas id="revenueChart"></canvas>
                </div>
            </div>

            <!-- Recent Payments Table -->
            <div class="card p-0 overflow-hidden mb-0">
                <div class="px-5 py-4 border-b border-[#E6E8EC] flex items-center justify-between bg-slate-50">
                    <div class="flex items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-emerald-100 text-[#006808] flex items-center justify-center font-bold text-xs">
                            <i class="fas fa-receipt"></i>
                        </span>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900 m-0" style="font-family:'Marcellus',serif;">Recent Receipts</h3>
                            <p class="text-xs text-slate-400 m-0">Recent confirmed payments</p>
                        </div>
                    </div>
                    <a href="/manage/finance/logs" class="text-xs font-semibold text-brand-blue hover:underline flex items-center gap-1">
                        View Audit Ledger <i class="fas fa-arrow-right text-[10px]"></i>
                    </a>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                            <tr class="bg-slate-50/70 border-b border-[#E6E8EC]">
                                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Student Details</th>
                                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Receipt #</th>
                                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Amount Paid</th>
                                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Channel</th>
                                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($recent_payments)): ?>
                                <tr>
                                    <td colspan="5" class="py-12 text-center text-xs text-slate-400">
                                        <i class="fas fa-inbox text-3xl text-slate-200 mb-2 block"></i>
                                        No payments recorded yet.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach($recent_payments as $rp): 
                                    $studentName = trim($rp->first_name . ' ' . $rp->last_name);
                                    $initials = portal_name_initials($studentName, 'ST');
                                    $regDisplay = $rp->admission_no ?: ($rp->reg_no ?: 'STU-ID');
                                ?>
                                <tr class="hover:bg-slate-50/60 transition-colors">
                                    <td class="px-5 py-3.5">
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-lg bg-blue-50 text-brand-blue flex items-center justify-center font-bold text-xs shrink-0">
                                                <?php echo htmlspecialchars($initials); ?>
                                            </div>
                                            <div>
                                                <div class="text-xs font-bold text-slate-800 leading-tight"><?php echo htmlspecialchars($studentName); ?></div>
                                                <div class="text-[11px] text-slate-400 font-mono mt-0.5"><?php echo htmlspecialchars($regDisplay); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <span class="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-slate-100 text-slate-700">
                                            <?php echo htmlspecialchars($rp->receipt_no); ?>
                                        </span>
                                        <div class="text-[10px] text-slate-400 mt-0.5"><?php echo date('d M, Y', strtotime($rp->payment_date)); ?></div>
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <span class="text-xs font-bold text-[#006808] font-mono">
                                            ₦<?php echo number_format($rp->amount_paid, 2); ?>
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                            <?php echo htmlspecialchars($rp->payment_method ?: 'Bank Transfer'); ?>
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-right">
                                        <a href="<?php echo adminManageUrl('finance/receipt', (string) $rp->receipt_no); ?>" class="w-8 h-8 rounded-lg bg-slate-50 border border-slate-200 text-slate-600 hover:text-brand-blue hover:bg-slate-100 inline-flex items-center justify-center transition-all shadow-xs" title="Print Receipt">
                                            <i class="fas fa-print text-xs"></i>
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php render_table_footer(count($recent_payments), 1, max(1, count($recent_payments))); ?>
            </div>

        </div>

        <!-- RIGHT 4 COLS: QUICK TOOLS & VERIFICATION -->
        <div class="lg:col-span-4 space-y-5">
            
            <!-- Quick Receipt Lookup Widget -->
            <div class="card p-5 mb-0">
                <div class="flex items-center gap-2 pb-3 mb-4 border-b border-slate-100">
                    <i class="fas fa-search text-amber-500 text-xs"></i>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 m-0" style="font-family:'Marcellus',serif;">
                        Verify Receipt
                    </h3>
                </div>
                <form action="/manage/finance/receipt" method="GET" class="space-y-3">
                    <div class="space-y-1">
                        <label class="font-semibold text-xs text-slate-600">Receipt Voucher Number</label>
                        <div class="relative">
                            <i class="fas fa-barcode absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                            <input type="text" name="no" placeholder="RCPT-2026-XXXXXX" class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-9 pr-3 py-2 text-xs font-mono font-semibold text-slate-800 outline-none focus:border-brand-blue focus:bg-white h-[42px] transition-all" required>
                        </div>
                    </div>
                    <button type="submit" class="w-full inline-flex items-center justify-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white font-semibold text-xs h-[42px] rounded-xl shadow transition-all cursor-pointer">
                        <i class="fas fa-check-circle text-xs text-[#FDC801]"></i> Locate Voucher
                    </button>
                </form>
            </div>

            <!-- Batch Billing Card -->
            <div class="card p-5 mb-0 bg-gradient-to-br from-brand-blue to-[#011633] text-white border-0 shadow-sm">
                <div class="flex items-center gap-2 mb-2 text-[#FDC801]">
                    <i class="fas fa-sync-alt text-xs"></i>
                    <span class="text-[11px] font-bold uppercase tracking-wider">Automated Billing</span>
                </div>
                <h4 class="text-base font-bold text-white mb-2" style="font-family:'Marcellus',serif;">Fee Update Fees</h4>
                <p class="text-xs text-slate-300 m-0 leading-relaxed mb-4">
                    Add term fees to every student in a class in one click.
                </p>
                <a href="/manage/finance/setup" class="inline-flex items-center gap-2 bg-[#FDC801] hover:bg-amber-400 text-brand-blue font-bold text-xs px-4 py-2.5 rounded-xl shadow transition-all w-full justify-center no-underline">
                    <i class="fas fa-cogs"></i> Manage Fee Structures
                </a>
            </div>

            <!-- Summary Breakdown Card -->
            <div class="card p-5 mb-0">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3 border-b border-slate-100 pb-2" style="font-family:'Marcellus',serif;">
                    Student Settlement Status
                </h3>
                <div class="space-y-3 text-xs">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                            <span class="text-slate-600">Fully Settled:</span>
                        </div>
                        <strong class="text-slate-800 font-mono"><?php echo (int)($stats->paid_students ?? 0); ?> Students</strong>
                    </div>
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                            <span class="text-slate-600">Partial Settlements:</span>
                        </div>
                        <strong class="text-slate-800 font-mono"><?php echo (int)($stats->partial_students ?? 0); ?> Students</strong>
                    </div>
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span>
                            <span class="text-slate-600">Full Outstanding:</span>
                        </div>
                        <strong class="text-rose-600 font-mono"><?php echo (int)($stats->unpaid_students ?? 0); ?> Students</strong>
                    </div>
                </div>
            </div>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    Chart.defaults.font.family = 'Jost, sans-serif';
    const ctx = document.getElementById('revenueChart').getContext('2d');
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: ['Total Expected', 'Total Realized', 'Outstanding'],
            datasets: [{
                label: 'Amount (₦)',
                data: [<?php echo $totalExpected; ?>, <?php echo $totalCollected; ?>, <?php echo $totalOutstanding; ?>],
                backgroundColor: [
                    'var(--brand-blue)',
                    '#006808',
                    '#dc2626'
                ],
                borderRadius: 8,
                borderSkipped: false
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return ' ₦' + Number(context.raw).toLocaleString();
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: '#f1f5f9' },
                    ticks: {
                        callback: function(val) {
                            return '₦' + (val >= 1000000 ? (val/1000000).toFixed(1) + 'M' : (val >= 1000 ? (val/1000).toFixed(0) + 'K' : val));
                        },
                        font: { size: 11, weight: 'bold' }
                    }
                },
                x: {
                    grid: { display: false },
                    ticks: { font: { size: 12, weight: 'bold' }, color: '#334155' }
                }
            }
        }
    });
</script>

<?php render_footer(); ?>
