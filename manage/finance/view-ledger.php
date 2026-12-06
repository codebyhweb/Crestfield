<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Canonical path: /manage/finance/view-ledger/{ledger id}
adminRouteCanonicalize('view-ledger.php', ['id']);
$ledgerId = adminRouteIdentifier('view-ledger.php', ['id']);
if ($ledgerId === '') {
    redirect('/manage/finance/debtors', 'Ledger reference missing.');
}

// Fetch Ledger & Student Details
$db->query("SELECT sl.*, s.first_name, s.last_name, s.student_id as sid, s.admission_no, 
            fs.term, fs.session, fs.id as structure_id, c.class_name, c.arm
            FROM student_fees_ledger sl 
            JOIN students s ON sl.student_id = s.id 
            JOIN fee_structures fs ON sl.structure_id = fs.id
            JOIN classes c ON fs.class_id = c.id
            WHERE sl.id = :id");
$db->bind(':id', $ledgerId);
$ledger = $db->single();

if (!$ledger) {
    redirect('/manage/finance/debtors', 'Ledger not found.');
}

// Fetch Fee Breakdown (Items)
$db->query("SELECT fsi.*, fc.category_name 
            FROM fee_structure_items fsi 
            JOIN fee_categories fc ON fsi.category_id = fc.id 
            WHERE fsi.structure_id = :sid");
$db->bind(':sid', $ledger->structure_id);
$items = $db->resultSet();

// Fetch Payment History
$db->query("SELECT p.*, a.full_name as cashier_name
            FROM fee_payments p 
            LEFT JOIN admins a ON p.collected_by = a.id
            WHERE p.ledger_id = :lid 
            ORDER BY p.payment_date DESC");
$db->bind(':lid', $ledgerId);
$payments = $db->resultSet();

render_header("Student Financial Profile");
?>

<div class="space-y-8 pb-20 text-[13px]">
    <div class="flex items-center justify-between">
        <div class="flex items-center space-x-6">
            <div>
                <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Financial profile</h1>
                <p class="text-[10px] text-slate-400 font-medium tracking-widest mt-1">Deep-dive school records audit</p>
            </div>
        </div>
        <div class="flex items-center space-x-3">
            <a href="/manage/finance/collect?query=<?php echo $ledger->admission_no; ?>" class="bg-primary text-white px-6 py-3 rounded-15 font-medium text-[10px] tracking-widest shadow-lg shadow-primary/20 hover:bg-primary/90 transition-all flex items-center">
                <i data-lucide="plus" class="w-3.5 h-3.5 mr-2"></i> Post payment
            </a>
        </div>
    </div>


    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Sidebar: Student & Summary -->
        <div class="lg:col-span-4 space-y-8">
            <!-- Student Mini-Card -->
            <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm relative overflow-hidden">
                <div class="absolute top-0 right-0 w-32 h-32 bg-primary/5 rounded-full blur-3xl -mr-16 -mt-16"></div>
                <div class="relative z-10">
                    <div class="w-20 h-20 bg-slate-50 border border-slate-100 rounded-2xl flex items-center justify-center text-3xl font-semibold text-slate-300 mb-6 mx-auto">
                        <?php echo $ledger->first_name[0]; ?>
                    </div>
                    <div class="text-center">
                        <h2 class="text-xl font-semibold text-slate-900 leading-tight"><?php echo $ledger->first_name . ' ' . $ledger->last_name; ?></h2>
                        <p class="text-[11px] text-primary font-medium tracking-widest mt-2"><?php echo $ledger->class_name . ' ' . $ledger->arm; ?></p>
                        <div class="mt-6 pt-6 border-t border-slate-50 flex justify-center space-x-8">
                            <div class="text-center">
                                <p class="text-[9px] font-medium text-slate-400 tracking-widest mb-1">ID no.</p>
                                <p class="font-medium text-slate-700"><?php echo $ledger->admission_no; ?></p>
                            </div>
                            <div class="text-center">
                                <p class="text-[9px] font-medium text-slate-400 tracking-widest mb-1">Cycle</p>
                                <p class="font-medium text-slate-700"><?php echo $ledger->term; ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Financial Pulse -->
            <div class="bg-slate-900 p-6 rounded-15 shadow-xl shadow-slate-900/20 relative overflow-hidden">
                <div class="absolute top-0 right-0 w-40 h-40 bg-white/5 rounded-full blur-3xl -mr-20 -mt-20"></div>
                <div class="relative z-10">
                    <p class="text-[10px] font-medium text-white/50 tracking-widest mb-8 flex items-center">
                        <i data-lucide="bar-chart-3" class="w-4 h-4 mr-3 text-primary"></i> Fiscal pulse
                    </p>
                    <div class="space-y-6">
                        <div>
                            <div class="flex justify-between items-center mb-2">
                                <span class="text-[10px] font-medium text-white/70">Ledger progress</span>
                                <span class="text-[10px] font-medium text-primary"><?php echo ($ledger->total_due > 0) ? number_format(($ledger->amount_paid / $ledger->total_due) * 100, 1) : '0'; ?>%</span>
                            </div>
                            <div class="h-2 bg-white/10 rounded-full overflow-hidden">
                                <div class="h-full bg-primary" style="width: <?php echo ($ledger->total_due > 0) ? ($ledger->amount_paid / $ledger->total_due) * 100 : 0; ?>%"></div>
                            </div>
                        </div>
                        <div class="pt-4 grid grid-cols-1 gap-4">
                            <div class="bg-white/5 rounded-xl p-4 border border-white/5">
                                <p class="text-[9px] font-medium text-white/40 mb-1">Outstanding liability</p>
                                <p class="text-2xl font-semibold text-white tracking-tighter">₦<?php echo number_format($ledger->balance, 0); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content: Breakdown & History -->
        <div class="lg:col-span-8 space-y-8">
            <!-- Fee Breakdown -->
            <div class="bg-white rounded-15 border border-slate-100 shadow-sm overflow-hidden">
                <div class="p-8 border-b border-slate-50 flex justify-between items-center bg-slate-50/30">
                    <h3 class="text-xs font-medium text-slate-900 tracking-widest flex items-center">
                        <i data-lucide="layers" class="w-4 h-4 mr-3 text-primary"></i> Obligation breakdown
                    </h3>
                    <span class="text-[10px] font-medium text-slate-400 tracking-widest">Total: ₦<?php echo number_format($ledger->total_due, 0); ?></span>
                </div>
                <div class="divide-y divide-slate-50">
                    <?php foreach ($items as $item): ?>
                        <div class="p-6 flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4 hover:bg-slate-50/50 transition-colors">
                            <div class="flex items-center space-x-4">
                                <div class="w-8 h-8 bg-slate-100 rounded-lg flex items-center justify-center text-slate-400">
                                    <i data-lucide="check" class="w-4 h-4"></i>
                                </div>
                                <span class="font-medium text-slate-700"><?php echo htmlspecialchars($item->category_name); ?></span>
                            </div>
                            <span class="font-semibold text-slate-900">₦<?php echo number_format($item->amount, 0); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Payment Timeline -->
            <div class="bg-white rounded-15 border border-slate-100 shadow-sm overflow-hidden">
                <div class="p-8 border-b border-slate-50 bg-slate-50/30">
                    <h3 class="text-xs font-medium text-slate-900 tracking-widest flex items-center">
                        <i data-lucide="history" class="w-4 h-4 mr-3 text-primary"></i> Payment chronology
                    </h3>
                </div>
                <div class="p-2">
                    <?php if (empty($payments)): ?>
                        <div class="p-10 text-center text-slate-400 italic font-medium">No settlements recorded for this cycle yet.</div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left">
                                <thead>
                                    <tr class="text-[9px] font-medium text-slate-400 tracking-widest border-b border-slate-50">
                                        <th class="p-6">Date</th>
                                        <th class="p-6">Receipt #</th>
                                        <th class="p-6">Method</th>
                                        <th class="p-6 text-right">Settlement</th>
                                        <th class="p-6">Audit</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-50">
                                    <?php foreach ($payments as $p): ?>
                                        <tr class="hover:bg-slate-50/50 transition-all group">
                                            <td class="p-6">
                                                <p class="font-medium text-slate-700"><?php echo date('d M, Y', strtotime($p->payment_date)); ?></p>
                                                <p class="text-[9px] text-slate-400 font-medium tracking-tighter"><?php echo date('H:i A', strtotime($p->payment_date)); ?></p>
                                            </td>
                                            <td class="p-6">
                                                <span class="px-3 py-1 bg-slate-100 rounded-15 text-[10px] font-semibold text-slate-600 group-hover:bg-primary/5 group-hover:text-primary transition-colors"><?php echo $p->receipt_no; ?></span>
                                            </td>
                                            <td class="p-6">
                                                <p class="text-[10px] font-medium text-slate-500 tracking-widest"><?php echo $p->payment_method; ?></p>
                                            </td>
                                            <td class="p-6 text-right">
                                                <span class="text-sm font-semibold text-slate-900 italic tracking-tighter">₦<?php echo number_format($p->amount_paid, 0); ?></span>
                                            </td>
                                            <td class="p-6">
                                                <a href="<?php echo adminManageUrl('finance/receipt', (string) $p->receipt_no); ?>" class="w-8 h-8 bg-slate-50 rounded-15 flex items-center justify-center text-slate-400 hover:text-primary border border-slate-100 hover:border-primary/20 transition-all">
                                                    <i data-lucide="printer" class="w-4 h-4"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php render_footer(); ?>