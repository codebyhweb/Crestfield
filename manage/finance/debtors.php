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
$classFilter = trim($_GET['class_id'] ?? '');

$whereClause = "WHERE sl.balance > 0";
$params = [];

if (!empty($search)) {
    $whereClause .= " AND (s.first_name LIKE :s OR s.last_name LIKE :s OR s.student_id LIKE :s OR s.admission_no LIKE :s)";
    $params[':s'] = "%$search%";
}
if (!empty($classFilter)) {
    $whereClause .= " AND fs.class_id = :cid";
    $params[':cid'] = $classFilter;
}

// Total Count for Pagination
$db->query("SELECT COUNT(*) as total, SUM(sl.balance) as total_debt FROM student_fees_ledger sl 
            JOIN students s ON sl.student_id = s.id 
            JOIN fee_structures fs ON sl.structure_id = fs.id 
            $whereClause");
foreach ($params as $key => $val) $db->bind($key, $val);
$aggregate = $db->single();
$totalRecords = (int)($aggregate->total ?? 0);
$totalDebt = (float)($aggregate->total_debt ?? 0);

// Fetch Paginated Debtors
$db->query("SELECT s.*, sl.balance, sl.total_due, sl.amount_paid, sl.status, fs.term, fs.session, c.class_name, c.arm
            FROM student_fees_ledger sl 
            JOIN students s ON sl.student_id = s.id 
            JOIN fee_structures fs ON sl.structure_id = fs.id
            JOIN classes c ON fs.class_id = c.id
            $whereClause
            ORDER BY sl.balance DESC 
            LIMIT $limit OFFSET $offset");
foreach ($params as $key => $val) $db->bind($key, $val);
$debtors = $db->resultSet() ?: [];

// Fetch Classes for Filter
$allClasses = getFilteredClasses();

render_header("Outstanding Fees");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Outstanding Fees
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    See who still owes fees and how much has been paid.
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/manage/finance" class="inline-flex items-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-arrow-left text-xs"></i> Finance
            </a>
            <button onclick="window.print()" class="inline-flex items-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-slate-700 hover:bg-slate-50 transition-all shadow-sm cursor-pointer">
                <i class="fas fa-print text-xs"></i> Print list
            </button>
        </div>
    </div>

    <!-- STAT METRIC CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-rose-50 text-rose-600"><i class="fas fa-hand-holding-usd"></i></div>
            <div>
                <div class="stat-number" style="color:#dc2626; font-size:1.3rem;">₦<?php echo number_format($totalDebt, 0); ?></div>
                <div class="stat-label">Total Outstanding</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-user-clock"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.3rem;"><?php echo number_format($totalRecords); ?></div>
                <div class="stat-label">Active Debtors</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-graduation-cap"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue); font-size:1.3rem;"><?php echo count($allClasses); ?></div>
                <div class="stat-label">Classes</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-shield-alt"></i></div>
            <div>
                <div class="stat-number" style="color:#006808; font-size:1.3rem;">Enforced</div>
                <div class="stat-label">Recovery Status</div>
            </div>
        </div>
    </div>

    <!-- FILTER CARD -->
    <div class="card p-4 mb-6 shadow-sm">
        <form action="" method="GET" class="flex flex-col md:flex-row items-center gap-3">
            <div class="relative flex-grow w-full">
                <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                <input type="text" name="search" placeholder="Search student name, student ID, or admission no..." value="<?php echo htmlspecialchars($search); ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-9 pr-3.5 py-2 text-xs font-medium text-slate-800 outline-none focus:border-brand-blue focus:bg-white h-[42px] transition-all">
            </div>
            <select name="class_id" onchange="this.form.submit()" class="w-full md:w-56 bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2 text-xs font-semibold text-slate-700 outline-none h-[42px]">
                <option value="">All Academic Classes</option>
                <?php foreach ($allClasses as $c): ?>
                    <option value="<?php echo $c->id; ?>" <?php echo ($classFilter == $c->id) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($c->class_name . ($c->arm ? ' ' . $c->arm : '')); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="w-full md:w-auto inline-flex items-center justify-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white px-6 h-[42px] rounded-xl text-xs font-semibold shadow transition-all shrink-0">
                <i class="fas fa-filter text-[10px]"></i> Filter
            </button>
            <?php if (!empty($search) || !empty($classFilter)): ?>
                <a href="/manage/finance/debtors" class="w-full md:w-auto inline-flex items-center justify-center px-4 h-[42px] rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-semibold transition-all shrink-0">
                    Reset
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- DEBTORS TABLE CARD -->
    <div class="card p-0 overflow-hidden shadow-sm">
        <div class="px-5 py-3.5 bg-slate-50 border-b border-[#E6E8EC] flex items-center justify-between">
            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 m-0" style="font-family:'Marcellus',serif;">
                Students Who Owe
            </h3>
            <span class="pill pill-danger"><?php echo number_format($totalRecords); ?> Debtors Pending</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead>
                    <tr class="bg-slate-50/70 border-b border-[#E6E8EC]">
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Student Details</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Class</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Academic Term</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Billed</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Amount Paid</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Outstanding Balance</th>
                        <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider text-right">Settlement</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($debtors)): ?>
                        <tr>
                            <td colspan="7" class="py-16 text-center text-xs text-slate-400">
                                <i class="fas fa-check-circle text-4xl text-emerald-300 mb-2 block"></i>
                                Exceptional! No outstanding debtors detected in this filter selection.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($debtors as $d): 
                            $studentName = trim($d->first_name . ' ' . $d->last_name);
                            $initials = portal_name_initials($studentName, 'ST');
                            $regNumber = $d->admission_no ?: ($d->student_id ?: 'STU');
                        ?>
                            <tr class="hover:bg-slate-50/60 transition-colors">
                                <td class="px-5 py-3.5">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-lg bg-rose-50 text-rose-700 flex items-center justify-center font-bold text-xs shrink-0">
                                            <?php echo htmlspecialchars($initials); ?>
                                        </div>
                                        <div>
                                            <div class="text-xs font-bold text-slate-800 leading-tight"><?php echo htmlspecialchars($studentName); ?></div>
                                            <div class="text-[11px] text-slate-400 font-mono mt-0.5"><?php echo htmlspecialchars($regNumber); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-blue-50 text-blue-800 border border-blue-200">
                                        <?php echo htmlspecialchars($d->class_name . ($d->arm ? ' ' . $d->arm : '')); ?>
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-xs text-slate-600">
                                    <div><?php echo htmlspecialchars($d->term); ?></div>
                                    <div class="text-[10px] text-slate-400 font-mono"><?php echo htmlspecialchars($d->session); ?></div>
                                </td>
                                <td class="px-5 py-3.5 font-mono text-xs font-semibold text-slate-700">
                                    ₦<?php echo number_format($d->total_due, 2); ?>
                                </td>
                                <td class="px-5 py-3.5 font-mono text-xs font-semibold text-emerald-700">
                                    ₦<?php echo number_format($d->amount_paid ?? 0, 2); ?>
                                </td>
                                <td class="px-5 py-3.5 font-mono text-xs font-bold text-rose-600">
                                    ₦<?php echo number_format($d->balance, 2); ?>
                                </td>
                                <td class="px-5 py-3.5 text-right">
                                    <a href="/manage/finance/collect?query=<?php echo urlencode($regNumber); ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-[#006808] hover:bg-[#006808]/90 text-white text-xs font-semibold shadow-xs transition-all no-underline">
                                        <i class="fas fa-hand-holding-usd text-[10px] text-[#FDC801]"></i> Settle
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
