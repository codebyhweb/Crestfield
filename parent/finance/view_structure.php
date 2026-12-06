<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['parent_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$pid = $_SESSION['parent_id'];
$sid = parentChildId($db);
$ledgerId = $_GET['id'] ?? null;

if(!$ledgerId) { header("Location: registry"); exit(); }

// 1. Fetch Ledger & Structure Intelligence
$db->query("SELECT l.*, CONCAT(s.first_name, ' ', s.last_name) as student_name, fs.total_amount, fs.term, fs.session, fs.id as struct_id, c.class_name
            FROM student_fees_ledger l
            JOIN students s ON l.student_id = s.id
            JOIN student_academic sa ON s.id = sa.student_id
            JOIN classes c ON sa.class_id = c.id
            JOIN fee_structures fs ON l.structure_id = fs.id
            JOIN parent_student ps ON s.id = ps.student_id
            WHERE l.id = :lid AND ps.parent_id = :pid");
$db->bind(':lid', $ledgerId);
$db->bind(':pid', $pid);
$ledger = $db->single();

if(!$ledger) { header("Location: registry"); exit(); }

// 2. Fetch Detailed Line Items
$db->query("SELECT i.*, fc.category_name 
            FROM fee_structure_items i
            JOIN fee_categories fc ON i.category_id = fc.id
            WHERE i.structure_id = :struct_id");
$db->bind(':struct_id', $ledger->struct_id);
$items = $db->resultSet();

render_parent_header("Billing Structure: " . $ledger->student_name);
?>

<nav class="flex items-center gap-2 mb-4 text-[13px]">
    <a href="<?php echo parentChildUrl($db, (int) $ledger->student_id, 'fees'); ?>" class="inline-flex items-center gap-2 no-underline text-[#5a6678] hover:text-brand-blue transition-colors">
        <i class="fas fa-arrow-left text-[11px]"></i> Back to Fees
    </a>
</nav>

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6">
    <div>
        <h2 class="m-0 text-xl font-bold leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Fee Breakdown</h2>
        <p class="m-0 mt-1 text-[13px] text-[#9aa3b0]">
            <?php echo htmlspecialchars((string) $ledger->term, ENT_QUOTES, 'UTF-8'); ?>
            <?php echo htmlspecialchars((string) $ledger->session, ENT_QUOTES, 'UTF-8'); ?>
            &middot; <?php echo htmlspecialchars((string) $ledger->class_name, ENT_QUOTES, 'UTF-8'); ?>
        </p>
    </div>
    <div class="rounded-xl bg-[#eef2f7] px-4 py-2 shrink-0">
        <p class="m-0 text-[11px] text-[#5a6678]">Total due</p>
        <p class="m-0 text-[15px] font-bold text-brand-blue">₦<?php echo number_format((float) $ledger->total_due, 2); ?></p>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">

    <div class="lg:col-span-2">
        <div class="card m-0 p-0 overflow-hidden">
            <div class="px-4 py-3 border-b border-brand-border">
                <h4 class="m-0 text-[13px] font-semibold text-brand-blue">Breakdown</h4>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-brand-border">
                            <th class="px-4 py-3 text-[12px] font-semibold text-[#5a6678]">Item</th>
                            <th class="px-4 py-3 text-[12px] font-semibold text-[#5a6678] text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr class="border-b border-[#f1f3f6] last:border-0">
                                <td class="px-4 py-3 text-[13px] text-[#3a4250]"><?php echo htmlspecialchars((string) $item->category_name, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="px-4 py-3 text-right text-[13px] font-semibold text-[#3a4250]">₦<?php echo number_format((float) $item->amount, 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($items)): ?>
                            <tr><td colspan="2" class="px-4 py-6 text-center text-[13px] text-[#9aa3b0]">No fee items recorded.</td></tr>
                        <?php endif; ?>
                        <?php if ((float) $ledger->discount_amount > 0): ?>
                            <tr class="bg-[#f0faf4]">
                                <td class="px-4 py-3 text-[13px] font-semibold text-[#1F8A5B]">
                                    Discount <?php echo $ledger->scholarship_type ? '(' . htmlspecialchars((string) $ledger->scholarship_type, ENT_QUOTES, 'UTF-8') . ')' : ''; ?>
                                </td>
                                <td class="px-4 py-3 text-right text-[13px] font-semibold text-[#1F8A5B]">- ₦<?php echo number_format((float) $ledger->discount_amount, 2); ?></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <aside class="space-y-4">
        <div class="card m-0 text-center">
            <p class="m-0 text-[12px] text-[#9aa3b0]">Outstanding Balance</p>
            <p class="m-0 mt-1 text-2xl font-bold text-brand-blue">₦<?php echo number_format((float) $ledger->balance, 2); ?></p>
            <?php if ((float) $ledger->balance > 0): ?>
                <a href="<?php echo parentChildUrl($db, (int) $ledger->student_id, 'pay/' . rawurlencode(rowUuid($db, 'student_fees_ledger', (int) $ledger->id))); ?>" class="btn-view justify-center w-full mt-4">
                    <i class="fas fa-credit-card text-[11px]"></i> Pay Now
                </a>
            <?php else: ?>
                <p class="m-0 mt-3 text-[12px] font-semibold text-[#1F8A5B]">
                    <i class="fas fa-circle-check"></i> Fully paid
                </p>
            <?php endif; ?>
        </div>
    </aside>
</div>

<?php render_parent_footer(); ?>
<?php render_parent_footer(); ?>
