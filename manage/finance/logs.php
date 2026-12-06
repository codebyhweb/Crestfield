<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Pagination & Filter Configuration
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;
$search = trim($_GET['search'] ?? '');
$method = trim($_GET['method'] ?? '');

$whereClause = "WHERE 1=1";
$params = [];

if (!empty($search)) {
    $whereClause .= " AND (p.receipt_no LIKE :s OR s.first_name LIKE :s OR s.last_name LIKE :s OR s.student_id LIKE :s OR s.admission_no LIKE :s OR a.full_name LIKE :s)";
    $params[':s'] = "%$search%";
}
if (!empty($method)) {
    $whereClause .= " AND p.payment_method = :m";
    $params[':m'] = $method;
}

// Total Count for Pagination
$db->query("SELECT COUNT(*) as total FROM fee_payments p 
            JOIN students s ON p.student_id = s.id 
            LEFT JOIN admins a ON p.collected_by = a.id 
            $whereClause");
foreach ($params as $key => $val) $db->bind($key, $val);
$totalRecords = (int)($db->single()->total ?? 0);

// Fetch Paginated Logs
$db->query("SELECT p.*, p.ledger_id, s.first_name, s.last_name, s.admission_no, s.student_id as reg_no, a.full_name as staff_name
            FROM fee_payments p 
            JOIN students s ON p.student_id = s.id 
            LEFT JOIN admins a ON p.collected_by = a.id
            $whereClause
            ORDER BY p.payment_date DESC 
            LIMIT $limit OFFSET $offset");
foreach ($params as $key => $val) $db->bind($key, $val);
$logs = $db->resultSet() ?: [];

render_header("Payment History");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Transaction Audit Logs
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Every payment recorded, who collected it, and the receipt.
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/manage/finance" class="inline-flex items-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-arrow-left text-xs"></i> Finance
            </a>
            <a href="/manage/finance/collect" class="inline-flex items-center gap-2 bg-[#006808] hover:bg-[#006808]/90 text-white text-xs font-semibold px-4 h-[40px] rounded-xl shadow transition-all">
                <i class="fas fa-plus text-xs text-[#FDC801]"></i> Post Payment
            </a>
        </div>
    </div>

    <!-- FILTER BAR -->
    <div class="card p-4 mb-6 shadow-sm">
        <form action="" method="GET" class="flex flex-col md:flex-row items-center gap-3">
            <div class="relative flex-grow w-full">
                <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                <input type="text" name="search" placeholder="Search receipt voucher, student name, admission no, or collector..." value="<?php echo htmlspecialchars($search); ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-9 pr-3.5 py-2 text-xs font-medium text-slate-800 outline-none focus:border-brand-blue focus:bg-white h-[42px] transition-all">
            </div>
            <select name="method" onchange="this.form.submit()" class="w-full md:w-56 bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2 text-xs font-semibold text-slate-700 outline-none h-[42px]">
                <option value="">All Payment Channels</option>
                <option value="Cash" <?php echo ($method == 'Cash') ? 'selected' : ''; ?>>Cash Settlement</option>
                <option value="Bank Transfer" <?php echo ($method == 'Bank Transfer') ? 'selected' : ''; ?>>Bank Transfer</option>
                <option value="POS" <?php echo ($method == 'POS') ? 'selected' : ''; ?>>POS Card</option>
                <option value="Online" <?php echo ($method == 'Online') ? 'selected' : ''; ?>>Online Gateway</option>
            </select>
            <button type="submit" class="w-full md:w-auto inline-flex items-center justify-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white px-6 h-[42px] rounded-xl text-xs font-semibold shadow transition-all shrink-0">
                <i class="fas fa-filter text-[10px]"></i> Apply Filter
            </button>
            <?php if (!empty($search) || !empty($method)): ?>
                <a href="/manage/finance/logs" class="w-full md:w-auto inline-flex items-center justify-center px-4 h-[42px] rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-semibold transition-all shrink-0">
                    Reset
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- LOGS TABLE CARD -->
    <div class="card p-0 overflow-hidden shadow-sm">
        <div class="px-5 py-3.5 bg-slate-50 border-b border-[#E6E8EC] flex items-center justify-between">
            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 m-0" style="font-family:'Marcellus',serif;">
                Verified Inflow Transactions
            </h3>
            <span class="pill pill-info"><?php echo number_format($totalRecords); ?> Records</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead>
                    <tr class="bg-slate-50/70 border-b border-[#E6E8EC]">
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Transaction Time</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Student Details</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Receipt No</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Amount Settled</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Method</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Collected By</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="7" class="py-16 text-center text-xs text-slate-400">
                                <i class="fas fa-file-invoice text-4xl text-slate-200 mb-2 block"></i>
                                No financial logs matching your filter criteria.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $l): 
                            $studentName = trim($l->first_name . ' ' . $l->last_name);
                            $regNum = $l->admission_no ?: ($l->reg_no ?: 'STU');
                        ?>
                            <tr class="hover:bg-slate-50/60 transition-colors">
                                <td class="px-5 py-3.5">
                                    <div class="text-xs font-bold text-slate-800"><?php echo date('d M, Y', strtotime($l->payment_date)); ?></div>
                                    <div class="text-[11px] text-slate-400 font-mono"><?php echo date('h:i A', strtotime($l->payment_date)); ?></div>
                                </td>
                                <td class="px-5 py-3.5">
                                    <div class="text-xs font-bold text-slate-900 leading-tight"><?php echo htmlspecialchars($studentName); ?></div>
                                    <div class="text-[11px] text-slate-400 font-mono mt-0.5"><?php echo htmlspecialchars($regNum); ?></div>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-slate-100 text-slate-700">
                                        <?php echo htmlspecialchars($l->receipt_no); ?>
                                    </span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="text-xs font-bold text-[#006808] font-mono">
                                        ₦<?php echo number_format($l->amount_paid, 2); ?>
                                    </span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                        <?php echo htmlspecialchars($l->payment_method ?: 'Bank Transfer'); ?>
                                    </span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="text-xs text-slate-700 font-medium">
                                        <?php echo htmlspecialchars($l->staff_name ?? 'System Admin'); ?>
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-right">
                                    <a href="<?php echo adminManageUrl('finance/receipt', (string) $l->receipt_no); ?>" class="w-8 h-8 rounded-lg bg-slate-50 border border-slate-200 text-slate-600 hover:text-brand-blue hover:bg-slate-100 inline-flex items-center justify-center transition-all shadow-xs" title="Print Receipt">
                                        <i class="fas fa-print text-xs"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- UNIVERSAL PAGINATION FOOTER -->
        <?php render_table_footer((int)$totalRecords, (int)$page, (int)$limit); ?>
    </div>

</div>

<?php render_footer(); ?>
