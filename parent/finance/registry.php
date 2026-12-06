<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['parent_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$pid = $_SESSION['parent_id'];
$sid = parentChildId($db);

// Logic: If sid is provided, show specific child, else show family overview summary
$child = null;
if($sid) {
    $db->query("SELECT s.*, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS full_name, sa.class_id, c.class_name 
                FROM parent_student ps
                JOIN students s ON ps.student_id = s.id
                JOIN student_academic sa ON s.id = sa.student_id
                JOIN classes c ON sa.class_id = c.id
                WHERE ps.parent_id = :pid AND s.id = :sid");
    $db->bind(':pid', $pid);
    $db->bind(':sid', $sid);
    $child = $db->single();
}

// 1. Fetch Latest Financial Ledger(s)
if($child) {
    $db->query("SELECT l.*, fs.total_amount as original_amount, fs.term, fs.session
                FROM student_fees_ledger l
                JOIN fee_structures fs ON l.structure_id = fs.id
                WHERE l.student_id = :sid ORDER BY l.updated_at DESC");
    $db->bind(':sid', $sid);
    $ledgers = $db->resultSet();
    
    $db->query("SELECT * FROM fee_payments WHERE student_id = :sid ORDER BY payment_date DESC");
    $db->bind(':sid', $sid);
    $payments = $db->resultSet();
} else {
    // Family Overview - Fetch all children's latest ledgers
    $db->query("SELECT l.*, CONCAT(s.first_name, ' ', s.last_name) as student_name, fs.term, fs.session
                FROM student_fees_ledger l
                JOIN students s ON l.student_id = s.id
                JOIN parent_student ps ON s.id = ps.student_id
                JOIN fee_structures fs ON l.structure_id = fs.id
                WHERE ps.parent_id = :pid ORDER BY l.updated_at DESC");
    $db->bind(':pid', $pid);
    $ledgers = $db->resultSet();
    
    $db->query("SELECT fp.*, CONCAT(s.first_name, ' ', s.last_name) as student_name 
                FROM fee_payments fp 
                JOIN students s ON fp.student_id = s.id
                JOIN parent_student ps ON s.id = ps.student_id
                WHERE ps.parent_id = :pid ORDER BY fp.payment_date DESC");
    $db->bind(':pid', $pid);
    $payments = $db->resultSet();
}

render_parent_header("Fees & Payments");
?>

<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="/parent/dashboard" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Dashboard
    </a>
</nav>

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6">
    <?php parent_page_header('School Fees', 'What you have been billed, what you have paid, and what is left.'); ?>
    <a href="/parent/finance/payment" class="btn-view justify-center shrink-0 h-11">
        <i class="fas fa-credit-card text-[11px]"></i> Pay Fees
    </a>
</div>

<div class="space-y-4">
    <div class="card m-0 p-0 overflow-hidden">
        <div class="px-4 py-3 border-b border-brand-border">
            <h4 class="m-0 text-[13px] font-semibold text-brand-blue">Bills</h4>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-brand-border">
                        <th class="px-4 py-3 text-[12px] font-semibold text-[#5a6678]">Child / Term</th>
                        <th class="px-4 py-3 text-[12px] font-semibold text-[#5a6678] text-right">Billed</th>
                        <th class="px-4 py-3 text-[12px] font-semibold text-[#5a6678] text-right">Paid</th>
                        <th class="px-4 py-3 text-[12px] font-semibold text-[#5a6678] text-right">Balance</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ledgers as $l): ?>
                        <tr class="border-b border-[#f1f3f6] last:border-0">
                            <td class="px-4 py-3">
                                <span class="block text-[13px] font-semibold text-[#3a4250]"><?php echo htmlspecialchars((string) ($l->student_name ?? $child->full_name), ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="block text-[12px] text-[#9aa3b0]"><?php echo htmlspecialchars((string) $l->term, ENT_QUOTES, 'UTF-8'); ?> &middot; <?php echo htmlspecialchars((string) $l->session, ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td class="px-4 py-3 text-right text-[13px] text-[#5a6678]">₦<?php echo number_format((float) $l->total_due, 2); ?></td>
                            <td class="px-4 py-3 text-right text-[13px] text-[#1F8A5B]">₦<?php echo number_format((float) $l->amount_paid, 2); ?></td>
                            <td class="px-4 py-3 text-right">
                                <span class="pill <?php echo ((float) $l->balance > 0) ? 'pill-red' : 'pill-green'; ?>">
                                    ₦<?php echo number_format((float) $l->balance, 2); ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="<?php echo parentChildUrl($db, (int) $sid, 'fee/' . rawurlencode(rowUuid($db, 'student_fees_ledger', (int) $l->id))); ?>" class="btn-view">Breakdown</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($ledgers)): ?>
                        <tr><td colspan="5" class="px-4 py-6 text-center text-[13px] text-[#9aa3b0]">No bills recorded.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card m-0 p-0 overflow-hidden">
        <div class="px-4 py-3 border-b border-brand-border">
            <h4 class="m-0 text-[13px] font-semibold text-brand-blue">Payment History</h4>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-brand-border">
                        <th class="px-4 py-3 text-[12px] font-semibold text-[#5a6678]">Child / Date</th>
                        <th class="px-4 py-3 text-[12px] font-semibold text-[#5a6678]">Reference</th>
                        <th class="px-4 py-3 text-[12px] font-semibold text-[#5a6678]">Method</th>
                        <th class="px-4 py-3 text-[12px] font-semibold text-[#5a6678] text-right">Amount</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $p): ?>
                        <tr class="border-b border-[#f1f3f6] last:border-0">
                            <td class="px-4 py-3">
                                <span class="block text-[13px] font-semibold text-[#3a4250]"><?php echo htmlspecialchars((string) ($p->student_name ?? $child->full_name), ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="block text-[12px] text-[#9aa3b0]"><?php echo date('M j, Y H:i', strtotime((string) $p->payment_date)); ?></span>
                            </td>
                            <td class="px-4 py-3 text-[12px] text-[#5a6678]"><?php echo htmlspecialchars(substr((string) $p->uuid, 0, 15), ENT_QUOTES, 'UTF-8'); ?>...</td>
                            <td class="px-4 py-3 text-[12px] text-[#5a6678]"><?php echo htmlspecialchars((string) $p->payment_method, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="px-4 py-3 text-right text-[13px] font-semibold text-[#3a4250]">₦<?php echo number_format((float) $p->amount_paid, 2); ?></td>
                            <td class="px-4 py-3 text-right">
                                <a href="/parent/receipt/<?php echo htmlspecialchars((string) $p->uuid, ENT_QUOTES, 'UTF-8'); ?>" class="btn-view" title="Receipt">
                                    <i class="fas fa-print text-[10px]"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($payments)): ?>
                        <tr><td colspan="5" class="px-4 py-6 text-center text-[13px] text-[#9aa3b0]">No payments yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php render_parent_footer(); ?>
