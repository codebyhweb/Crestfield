<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Financial Global Matrix
$db->query("SELECT SUM(total_due) as total_expected, SUM(amount_paid) as total_collected, SUM(balance) as total_debt FROM student_fees_ledger");
$finance = $db->single();

$totalExpected = (float)($finance->total_expected ?? 0);
$totalCollected = (float)($finance->total_collected ?? 0);
$totalDebt = (float)($finance->total_debt ?? 0);

// Defaulter List (Top 20 by balance)
$db->query("SELECT sfl.id as ledger_id, s.first_name, s.last_name, s.admission_no, c.class_name, c.arm, sfl.balance, sfl.total_due, sfl.amount_paid, sfl.status,
            (CASE WHEN sfl.total_due > 0 THEN (sfl.amount_paid / sfl.total_due)*100 ELSE 0 END) as pay_pct
            FROM student_fees_ledger sfl 
            JOIN students s ON sfl.student_id = s.id 
            JOIN student_academic sa ON s.id = sa.student_id
            JOIN classes c ON sa.current_class = c.class_name AND (sa.arm = c.arm OR sa.arm IS NULL)
            WHERE sfl.balance > 0 
            ORDER BY sfl.balance DESC LIMIT 20");
$defaulters = $db->resultSet() ?: [];

render_header("Financial Audits");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Financial Audits &amp; Debt Monitoring
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Inflow realization audits, top liability accounts, and debt recovery tracking.
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/manage/reports" class="inline-flex items-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-arrow-left text-xs"></i> Intelligence Hub
            </a>
            <a href="/manage/finance/debtors" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-4 h-[40px] rounded-xl shadow transition-all">
                <i class="fas fa-hand-holding-usd text-xs text-[#FDC801]"></i> Full Debtors Roster
            </a>
        </div>
    </div>

    <!-- STAT METRIC CARDS -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-5 mb-6">
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-file-invoice-dollar"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.4rem;">₦<?php echo number_format($totalExpected, 0); ?></div>
                <div class="stat-label">Projected Revenue</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-check-double"></i></div>
            <div>
                <div class="stat-number" style="color:#006808; font-size:1.4rem;">₦<?php echo number_format($totalCollected, 0); ?></div>
                <div class="stat-label">Realized Inflow</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-rose-50 text-rose-600"><i class="fas fa-exclamation-circle"></i></div>
            <div>
                <div class="stat-number" style="color:#dc2626; font-size:1.4rem;">₦<?php echo number_format($totalDebt, 0); ?></div>
                <div class="stat-label">Overdue Liability</div>
            </div>
        </div>
    </div>

    <!-- TOP DEFAULTERS WATCHLIST TABLE -->
    <div class="card p-0 overflow-hidden shadow-sm">
        <div class="px-5 py-3.5 bg-slate-50 border-b border-[#E6E8EC] flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span class="w-7 h-7 rounded-lg bg-rose-100 text-rose-700 flex items-center justify-center text-xs font-bold">
                    <i class="fas fa-list-ol"></i>
                </span>
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 m-0" style="font-family:'Marcellus',serif;">
                    Top Liability Accounts
                </h3>
            </div>
            <span class="pill pill-danger"><?php echo count($defaulters); ?> High Priority</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead>
                    <tr class="bg-slate-50/70 border-b border-[#E6E8EC]">
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Student Details</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Class</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Bill</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Outstanding Debt</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Payment %</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($defaulters)): ?>
                        <tr>
                            <td colspan="6" class="py-16 text-center text-xs text-slate-400">
                                <i class="fas fa-check-circle text-4xl text-emerald-300 mb-2 block"></i>
                                No active debtors on this audit register.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach($defaulters as $d): 
                            $name = trim($d->first_name . ' ' . $d->last_name);
                            $initials = portal_name_initials($name, 'ST');
                            $pct = round((float)$d->pay_pct);
                        ?>
                        <tr class="hover:bg-slate-50/60 transition-colors">
                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-rose-50 text-rose-700 flex items-center justify-center font-bold text-xs shrink-0">
                                        <?php echo htmlspecialchars($initials); ?>
                                    </div>
                                    <div>
                                        <div class="text-xs font-bold text-slate-800 leading-tight"><?php echo htmlspecialchars($name); ?></div>
                                        <div class="text-[11px] text-slate-400 font-mono mt-0.5"><?php echo htmlspecialchars($d->admission_no ?: 'STU'); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-blue-50 text-blue-800 border border-blue-200">
                                    <?php echo htmlspecialchars($d->class_name . ($d->arm ? ' ' . $d->arm : '')); ?>
                                </span>
                            </td>
                            <td class="px-5 py-3.5 text-xs font-mono font-semibold text-slate-700">
                                ₦<?php echo number_format($d->total_due, 2); ?>
                            </td>
                            <td class="px-5 py-3.5 text-xs font-mono font-bold text-rose-600">
                                ₦<?php echo number_format($d->balance, 2); ?>
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="w-28 space-y-1">
                                    <div class="flex justify-between text-[10px] font-semibold text-slate-500 font-mono">
                                        <span>Paid</span>
                                        <span><?php echo $pct; ?>%</span>
                                    </div>
                                    <div class="w-full bg-slate-100 h-1.5 rounded-full overflow-hidden">
                                        <div class="h-full bg-amber-500 rounded-full" style="width: <?php echo min(100, $pct); ?>%"></div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <a href="/manage/finance/collect?query=<?php echo urlencode($d->admission_no ?: $name); ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-[#006808] hover:bg-[#006808]/90 text-white text-xs font-semibold shadow-xs transition-all no-underline">
                                    <i class="fas fa-hand-holding-usd text-[10px] text-[#FDC801]"></i> Collect
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- UNIVERSAL PAGINATION FOOTER -->
        <?php render_table_footer(count($defaulters), 1, max(1, count($defaulters))); ?>
    </div>

</div>

<?php render_footer(); ?>
