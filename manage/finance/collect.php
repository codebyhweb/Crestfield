<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

/**
 * Generate a unique receipt number: RCPT-<year>-<6 digits>
 * Retries against the fee_payments table so receipts never collide.
 */
if (!function_exists('nextReceiptNo')) {
    function nextReceiptNo(Database $db): string
    {
        for ($i = 0; $i < 25; $i++) {
            $candidate = 'RCPT-' . date('Y') . '-' . str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
            $db->query("SELECT 1 FROM fee_payments WHERE receipt_no = :r LIMIT 1");
            $db->bind(':r', $candidate);
            if (!$db->single()) {
                return $candidate;
            }
        }
        // Fall back to a timestamp-derived value; still unique in practice.
        return 'RCPT-' . date('Y') . '-' . substr((string) time(), -6);
    }
}

/**
 * Recalculate a ledger row from its payments and return the fresh state.
 */
if (!function_exists('syncLedger')) {
    function syncLedger(Database $db, int $ledgerId): ?object
    {
        $db->query("SELECT id, total_due FROM student_fees_ledger WHERE id = :id LIMIT 1");
        $db->bind(':id', $ledgerId);
        $row = $db->single();
        if (!$row) { return null; }

        $db->query("SELECT COALESCE(SUM(amount), 0) AS paid, MAX(payment_date) AS last_paid FROM fee_payments WHERE ledger_id = :id");
        $db->bind(':id', $ledgerId);
        $agg = $db->single();

        $paid    = (float) ($agg->paid ?? 0);
        $due     = (float) $row->total_due;
        $balance = max(0.0, $due - $paid);
        $status  = $paid <= 0 ? 'Unpaid' : ($balance <= 0 ? 'Paid' : 'Partial');

        $db->query("UPDATE student_fees_ledger
                       SET amount_paid = :paid, balance = :bal, status = :stat, last_payment_date = :last
                     WHERE id = :id");
        $db->bind(':paid', $paid);
        $db->bind(':bal', $balance);
        $db->bind(':stat', $status);
        $db->bind(':last', $agg->last_paid ?? null);
        $db->bind(':id', $ledgerId);
        $db->execute();

        return (object) ['amount_paid' => $paid, 'balance' => $balance, 'status' => $status];
    }
}

// Handle Payment
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['record_payment'])) {
    $ledgerId = (int) ($_POST['ledger_id'] ?? 0);
    $amount   = round((float) ($_POST['amount'] ?? 0), 2);
    $method   = trim($_POST['payment_method'] ?? 'Cash');
    $ref      = trim($_POST['reference_no'] ?? '') ?: null;
    $remarks  = trim($_POST['remarks'] ?? '') ?: null;
    $paidOn   = trim($_POST['payment_date'] ?? '') ?: date('Y-m-d H:i:s');

    // --- Validation -----------------------------------------------------
    if ($ledgerId <= 0) {
        setFlashAndReload('Select a student account before recording a payment.', 'error', '/manage/finance/collect');
    }
    if ($amount <= 0) {
        setFlashAndReload('The payment amount must be greater than zero.', 'error', '/manage/finance/collect');
    }

    $db->query("SELECT * FROM student_fees_ledger WHERE id = :id LIMIT 1");
    $db->bind(':id', $ledgerId);
    $ledger = $db->single();

    if (!$ledger) {
        setFlashAndReload('That fee ledger no longer exists.', 'error', '/manage/finance/collect');
    }

    // Re-derive the true outstanding balance from recorded payments.
    $fresh = syncLedger($db, (int) $ledger->id);
    $outstanding = (float) ($fresh->balance ?? 0);

    if ($amount > $outstanding) {
        setFlashAndReload(
            'Payment exceeds the outstanding balance of ₦' . number_format($outstanding, 2) . '.',
            'error',
            '/manage/finance/collect'
        );
    }

    // --- Persist (transactional) ---------------------------------------
    $receiptNo = nextReceiptNo($db);

    try {
        $db->beginTransaction();

        $db->query("INSERT INTO fee_payments
                        (uuid, ledger_id, student_id, amount, payment_method, receipt_no, reference_no, collected_by, remarks, payment_date)
                    VALUES
                        (:uuid, :lid, :sid, :amt, :meth, :rec, :ref, :cb, :rem, :pdate)");
        $db->bind(':uuid', bin2hex(random_bytes(18)));
        $db->bind(':lid', $ledger->id);
        $db->bind(':sid', $ledger->student_id);
        $db->bind(':amt', $amount);
        $db->bind(':meth', $method);
        $db->bind(':rec', $receiptNo);
        $db->bind(':ref', $ref);
        $db->bind(':cb', $_SESSION['admin_id'] ?? null);
        $db->bind(':rem', $remarks);
        $db->bind(':pdate', date('Y-m-d H:i:s', strtotime($paidOn) ?: time()));
        $db->execute();

        syncLedger($db, (int) $ledger->id);

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        error_log('fee payment failed: ' . $e->getMessage());
        setFlashAndReload('The payment could not be recorded. Please try again.', 'error', '/manage/finance/collect');
    }

    logActivity('admin', $_SESSION['admin_id'] ?? 0, "Recorded payment of ₦{$amount} for ledger #{$ledger->id}. Receipt: {$receiptNo}");
    redirect(adminManageUrl('finance/receipt', (string) $receiptNo));
}

// ---------------------------------------------------------------------------
// Handle MANUAL charge / fee assignment to a single student
// Creates (or tops up) a student_fees_ledger row so a learner can be billed
// outside the class-wide batch generator in finance/generate.php.
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['assign_fee'])) {
    $studentId  = (int) ($_POST['student_id'] ?? 0);
    $term       = trim($_POST['term'] ?? '') ?: activeTerm();
    $session    = trim($_POST['session'] ?? '') ?: activeSession();
    $amount     = round((float) ($_POST['charge_amount'] ?? 0), 2);
    $categoryId = (int) ($_POST['category_id'] ?? 0);
    $note       = trim($_POST['charge_note'] ?? '') ?: null;

    if ($studentId <= 0 || $amount <= 0) {
        setFlashAndReload('Choose a student and enter an amount greater than zero.', 'error', adminManageUrl('finance/collect', null, ['query' => $_POST['search_back'] ?? '']));
    }

    // Resolve the learner's class so the structure key is correct.
    $db->query("SELECT sa.class_id, sa.current_class, sa.arm, s.first_name, s.last_name
                FROM students s
                LEFT JOIN student_academic sa ON s.id = sa.student_id
                WHERE s.id = :sid LIMIT 1");
    $db->bind(':sid', $studentId);
    $student = $db->single();

    if (!$student) {
        setFlashAndReload('That student could not be found.', 'error', '/manage/finance/collect');
    }

    $classId = (int) ($student->class_id ?? 0);
    if ($classId <= 0) {
        $db->query("SELECT id FROM classes WHERE class_name = :cn AND (arm = :arm OR :arm = '') LIMIT 1");
        $db->bind(':cn', $student->current_class ?? '');
        $db->bind(':arm', $student->arm ?? '');
        $classId = (int) ($db->single()->id ?? 0);
    }

    if ($classId <= 0) {
        setFlashAndReload('This student has no class assigned; set their class before billing them.', 'error', '/manage/finance/collect');
    }

    try {
        $db->beginTransaction();

        // Find or create the structure for this class/term/session.
        $db->query("SELECT * FROM fee_structures WHERE class_id = :cid AND term = :term AND session = :sess LIMIT 1");
        $db->bind(':cid', $classId);
        $db->bind(':term', $term);
        $db->bind(':sess', $session);
        $structure = $db->single();

        if (!$structure) {
            $db->query("INSERT INTO fee_structures (uuid, class_id, term, session, total_amount) VALUES (:uuid, :cid, :term, :sess, 0)");
            $db->bind(':uuid', bin2hex(random_bytes(18)));
            $db->bind(':cid', $classId);
            $db->bind(':term', $term);
            $db->bind(':sess', $session);
            $db->execute();
            $structureId = (int) $db->lastInsertId();

            $db->query("SELECT * FROM fee_structures WHERE id = :id LIMIT 1");
            $db->bind(':id', $structureId);
            $structure = $db->single();
        }
        $structureId = (int) $structure->id;

        // Record the charge as a structure line item when a category was chosen.
        if ($categoryId > 0) {
            $db->query("INSERT INTO fee_structure_items (structure_id, category_id, amount) VALUES (:sid, :cid, :amt)");
            $db->bind(':sid', $structureId);
            $db->bind(':cid', $categoryId);
            $db->bind(':amt', $amount);
            $db->execute();
        }

        // Grow the structure total (protects the invariant total = sum of items
        // when no item was recorded, and keeps the batch generator consistent).
        $db->query("UPDATE fee_structures SET total_amount = total_amount + :amt WHERE id = :id");
        $db->bind(':amt', $amount);
        $db->bind(':id', $structureId);
        $db->execute();

        // Find or create the learner's ledger row.
        $db->query("SELECT * FROM student_fees_ledger WHERE student_id = :sid AND structure_id = :struc LIMIT 1");
        $db->bind(':sid', $studentId);
        $db->bind(':struc', $structureId);
        $ledger = $db->single();

        if ($ledger) {
            $newDue = (float) $ledger->total_due + $amount;
            $balance = max(0.0, $newDue - (float) $ledger->amount_paid);
            $status = ((float) $ledger->amount_paid <= 0) ? 'Unpaid' : ($balance <= 0 ? 'Paid' : 'Partial');

            $db->query("UPDATE student_fees_ledger SET total_due = :due, balance = :bal, status = :stat WHERE id = :id");
            $db->bind(':due', $newDue);
            $db->bind(':bal', $balance);
            $db->bind(':stat', $status);
            $db->bind(':id', $ledger->id);
            $db->execute();
            $ledgerId = (int) $ledger->id;
        } else {
            $db->query("INSERT INTO student_fees_ledger (uuid, student_id, structure_id, total_due, amount_paid, balance, status)
                        VALUES (:uuid, :sid, :struc, :due, 0, :bal, 'Unpaid')");
            $db->bind(':uuid', bin2hex(random_bytes(18)));
            $db->bind(':sid', $studentId);
            $db->bind(':struc', $structureId);
            $db->bind(':due', $amount);
            $db->bind(':bal', $amount);
            $db->execute();
            $ledgerId = (int) $db->lastInsertId();
        }

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        error_log('manual fee assignment failed: ' . $e->getMessage());
        setFlashAndReload('The fee could not be assigned. Please try again.', 'error', '/manage/finance/collect');
    }

    $studentName = trim(($student->first_name ?? '') . ' ' . ($student->last_name ?? ''));
    logActivity('admin', $_SESSION['admin_id'] ?? 0, "Assigned ₦{$amount} fee to {$studentName} ({$term}, {$session}). Ledger #{$ledgerId}");

    $backQuery = trim($_POST['search_back'] ?? '');
    redirect(
        adminManageUrl('finance/collect', null, $backQuery !== '' ? ['query' => $backQuery] : []),
        '₦' . number_format($amount, 2) . ' charged to ' . $studentName . '.',
        'success'
    );
}

// Pagination & Search Logic
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;
$query = $_GET['query'] ?? '';

$search_results = [];
$totalRecords = 0;
$totalPages = 0;

if (!empty($query)) {
    $q = "%" . $query . "%";

    // Total count for pagination (LEFT JOIN so un-billed learners are searchable too)
    $db->query("SELECT COUNT(*) as total
                FROM students s 
                LEFT JOIN student_fees_ledger sl ON s.id = sl.student_id 
                WHERE s.first_name LIKE :q OR s.last_name LIKE :q OR s.student_id LIKE :q OR s.admission_no LIKE :q");
    $db->bind(':q', $q);
    $totalRecords = $db->single()->total;
    $totalPages = ceil($totalRecords / $limit);

    // Paginated results — one row per learner (newest ledger wins).
    // A correlated subquery avoids GROUP BY, which breaks under ONLY_FULL_GROUP_BY.
    $db->query("SELECT s.*,
                       sl.id as ledger_id, sl.balance, sl.total_due, sl.status,
                       fs.term, fs.session, c.class_name, c.arm
                FROM students s
                LEFT JOIN student_fees_ledger sl ON sl.id = (
                    SELECT l2.id FROM student_fees_ledger l2
                    WHERE l2.student_id = s.id
                    ORDER BY l2.updated_at DESC, l2.id DESC
                    LIMIT 1
                )
                LEFT JOIN fee_structures fs ON sl.structure_id = fs.id
                LEFT JOIN classes c ON fs.class_id = c.id
                WHERE s.first_name LIKE :q OR s.last_name LIKE :q
                   OR s.student_id LIKE :q OR s.admission_no LIKE :q
                ORDER BY s.last_name ASC, s.first_name ASC
                LIMIT $limit OFFSET $offset");
    $db->bind(':q', $q);
    $search_results = $db->resultSet();
}

// Fee categories for the manual-charge form
$feeCategories = [];
try {
    $db->query("SELECT id, category_name FROM fee_categories ORDER BY category_name ASC");
    $feeCategories = $db->resultSet() ?: [];
} catch (Throwable $e) {
    $feeCategories = [];
}

// Fetch Recent Collections for Sidebar
$db->query("SELECT p.*, s.first_name, s.last_name 
            FROM fee_payments p 
            JOIN students s ON p.student_id = s.id 
            ORDER BY p.payment_date DESC 
            LIMIT 5");
$recentCollections = $db->resultSet();

render_header("Collect Payment");
?>

<div class="space-y-6 pb-20 text-[13px]">
    <!-- Header & Search Toolbar -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h1 class="text-xl md:text-2xl font-bold tracking-tight" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Collect Payment</h1>
                <p class="text-xs text-slate-500">Update student fee accounts, record settlements, and print audit receipts</p>
            </div>
        </div>
        <div class="w-full md:w-auto md:min-w-[380px]">
            <form action="" method="GET" class="relative flex items-center">
                <i class="fas fa-search absolute left-4 text-slate-400 text-xs pointer-events-none"></i>
                <input type="text" name="query" placeholder="Search student name or admission no..." value="<?php echo htmlspecialchars($query); ?>" 
                       class="w-full pl-10 pr-24 py-2.5 bg-white border border-[#E6E8EC] rounded-xl text-xs font-medium text-slate-800 outline-none focus:border-brand-blue shadow-sm">
                <button type="submit" class="absolute right-1.5 top-1.5 bottom-1.5 bg-brand-blue hover:bg-brand-blue/90 text-white px-4 rounded-lg font-bold text-[10px] tracking-wider transition-all">
                    Find
                </button>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Registry Results (Paginated) -->
        <div class="<?php echo empty($query) ? 'lg:col-span-2' : ''; ?> space-y-4">
            <?php if (empty($query)): ?>
                <!-- Initial State View -->
                <div class="bg-white rounded-xl border border-[#E6E8EC] p-12 text-center shadow-sm relative overflow-hidden">
                    <div class="relative z-10 max-w-lg mx-auto">
                        <div class="w-16 h-16 rounded-2xl flex items-center justify-center mx-auto mb-6 bg-slate-100 text-brand-blue">
                            <i class="fas fa-cash-register text-2xl text-[#FDC801]"></i>
                        </div>
                        <h2 class="text-xl font-bold tracking-tight mb-2" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Student Settlement Terminal</h2>
                        <p class="text-slate-500 text-xs leading-relaxed mb-8">Search for any student using their full name or admission registration number to look up active dues, post settlements, or assign customized levies.</p>

                        <div class="grid grid-cols-3 gap-4">
                            <div class="p-4 bg-slate-50 rounded-xl border border-slate-100 text-center">
                                <i class="fas fa-user-check text-brand-blue mb-2 text-sm"></i>
                                <p class="text-[10px] font-bold text-slate-700 uppercase tracking-wider">1. Verify Student</p>
                                <p class="text-[10px] text-slate-400 mt-0.5">Locate ledger account</p>
                            </div>
                            <div class="p-4 bg-slate-50 rounded-xl border border-slate-100 text-center">
                                <i class="fas fa-money-bill-wave text-[#006808] mb-2 text-sm"></i>
                                <p class="text-[10px] font-bold text-slate-700 uppercase tracking-wider">2. Post Payment</p>
                                <p class="text-[10px] text-slate-400 mt-0.5">Cash, POS, or Transfer</p>
                            </div>
                            <div class="p-4 bg-slate-50 rounded-xl border border-slate-100 text-center">
                                <i class="fas fa-print text-[#FDC801] mb-2 text-sm"></i>
                                <p class="text-[10px] font-bold text-slate-700 uppercase tracking-wider">3. Audit Slip</p>
                                <p class="text-[10px] text-slate-400 mt-0.5">Instant verifiable receipt</p>
                            </div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="flex items-center justify-between px-1">
                    <h3 class="text-xs font-bold text-slate-600 uppercase tracking-wider flex items-center gap-2">
                        <i class="fas fa-users text-brand-blue"></i> Search Results
                    </h3>
                    <span class="text-[10px] font-bold text-brand-blue bg-slate-100 border border-slate-200 px-2.5 py-0.5 rounded-full"><?php echo $totalRecords; ?> Found</span>
                </div>

                <div class="space-y-3">
                    <?php foreach ($search_results as $s):
                        $hasLedger = !empty($s->ledger_id);
                        $bal = (float) ($s->balance ?? 0);
                        $due = (float) ($s->total_due ?? 0);
                        $statusLabel = $s->status ?: ($hasLedger ? 'Unpaid' : 'Not billed');
                        $classLabel = trim(($s->class_name ?? '') . ' ' . ($s->arm ?? '')) ?: 'No class';
                        $termLabel = $s->term ?? activeTerm();
                    ?>
                        <div onclick="selectStudent('<?php echo $hasLedger ? (int) $s->ledger_id : ''; ?>', '<?php echo htmlspecialchars($s->first_name . ' ' . $s->last_name, ENT_QUOTES); ?>', '<?php echo $bal; ?>', '<?php echo $due; ?>', '<?php echo htmlspecialchars($classLabel, ENT_QUOTES); ?>', '<?php echo htmlspecialchars($termLabel, ENT_QUOTES); ?>', <?php echo (int) $s->id; ?>, '<?php echo htmlspecialchars($s->first_name . ' ' . $s->last_name, ENT_QUOTES); ?>')"
                            class="student-card bg-white p-4 rounded-xl border border-[#E6E8EC] hover:border-brand-blue cursor-pointer transition-all shadow-sm relative"
                            id="card-<?php echo $s->id; ?>">
                            <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-slate-100 flex items-center justify-center font-bold text-brand-blue text-sm border border-slate-200">
                                        <?php echo htmlspecialchars($s->first_name[0] ?? '?'); ?>
                                    </div>
                                    <div>
                                        <h4 class="font-bold text-slate-900 text-xs leading-snug"><?php echo htmlspecialchars($s->first_name . ' ' . $s->last_name); ?></h4>
                                        <p class="text-[10px] text-slate-500 font-medium"><?php echo htmlspecialchars($classLabel); ?> &bull; <span class="text-slate-400"><?php echo htmlspecialchars($s->admission_no ?? $s->student_id ?? ''); ?></span></p>
                                    </div>
                                </div>
                                <div class="text-left sm:text-right">
                                    <p class="text-[9px] font-bold text-slate-400 uppercase tracking-wider">Outstanding Balance</p>
                                    <p class="text-sm font-bold <?php echo $bal > 0 ? 'text-rose-600' : 'text-emerald-700'; ?>">
                                        <?php echo $hasLedger ? '₦' . number_format($bal, 2) : '<span class="text-slate-400 font-medium">Not billed</span>'; ?>
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center justify-between pt-3 mt-3 border-t border-slate-100">
                                <span class="text-[9px] font-bold px-2 py-0.5 rounded-full <?php echo ($statusLabel === 'Paid') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : (($statusLabel === 'Partial') ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-rose-50 text-rose-700 border border-rose-200'); ?>">
                                    <?php echo htmlspecialchars($statusLabel); ?>
                                </span>
                                <span class="text-[10px] font-semibold text-brand-blue hover:underline flex items-center gap-1">
                                    Select Student <i class="fas fa-chevron-right text-[8px]"></i>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <?php if (!empty($search_results)): ?>
                        <div class="pt-2">
                            <?php echo render_table_footer($totalRecords, $page, $limit); ?>
                        </div>
                    <?php endif; ?>

                    <?php if (empty($search_results) && !empty($query)): ?>
                        <div class="text-center py-12 bg-white rounded-xl border border-dashed border-[#E6E8EC] shadow-sm">
                            <div class="w-12 h-12 bg-slate-100 rounded-full flex items-center justify-center mx-auto mb-3 text-slate-400">
                                <i class="fas fa-user-xmark text-lg"></i>
                            </div>
                            <p class="text-slate-600 font-bold text-xs">No matching students found</p>
                            <p class="text-[11px] text-slate-400 mt-1">Please verify the name spelling or admission number.</p>
                        </div>
                    <?php endif; ?>

                    <!-- Recent Activity -->
                    <div class="mt-8 pt-6 border-t border-slate-200">
                        <h3 class="text-xs font-bold text-slate-600 uppercase tracking-wider mb-3 flex items-center gap-2">
                            <i class="fas fa-clock-rotate-left text-brand-blue"></i> Recent Collections
                        </h3>
                        <div class="space-y-2">
                            <?php foreach ($recentCollections as $rc): ?>
                                <div class="flex items-center justify-between p-3 bg-white border border-[#E6E8EC] rounded-xl hover:bg-slate-50 transition-all">
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-7 h-7 bg-emerald-50 text-emerald-600 rounded-lg flex items-center justify-center text-xs">
                                            <i class="fas fa-check"></i>
                                        </div>
                                        <div>
                                            <p class="text-xs font-bold text-slate-800 leading-none"><?php echo $rc->first_name . ' ' . $rc->last_name; ?></p>
                                            <p class="text-[9px] text-slate-400 font-mono mt-0.5"><?php echo $rc->receipt_no; ?></p>
                                        </div>
                                    </div>
                                    <p class="text-xs font-bold text-emerald-700">₦<?php echo number_format((float) ($rc->amount ?? 0), 2); ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Payment Method -->
        <div id="paymentColumn" class="hidden">
            <div class="bg-white p-6 rounded-xl border border-[#E6E8EC] sticky top-24 shadow-sm space-y-6">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-brand-blue text-white flex items-center justify-center shadow">
                            <i class="fas fa-receipt text-[#FDC801]"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900" style="font-family:'Marcellus',serif;">Record Fee Settlement</h3>
                            <p id="selectedName" class="text-xs font-bold text-brand-blue mt-0.5"></p>
                        </div>
                    </div>
                </div>

                <form action="" method="POST" class="space-y-4">
                    <input type="hidden" name="ledger_id" id="formLedgerId">

                    <div class="grid grid-cols-2 gap-3">
                        <div class="bg-slate-50 border border-slate-200 p-3.5 rounded-xl text-center">
                            <p class="text-[9px] font-bold text-slate-500 uppercase tracking-wider mb-1">Total Billed</p>
                            <p id="formTotalDue" class="text-base font-bold text-slate-900"></p>
                        </div>
                        <div class="bg-rose-50 border border-rose-200 p-3.5 rounded-xl text-center">
                            <p class="text-[9px] font-bold text-rose-700 uppercase tracking-wider mb-1">Balance Due</p>
                            <p id="formBalance" class="text-base font-bold text-rose-700"></p>
                        </div>
                    </div>

                    <div class="space-y-1">
                        <label class="text-[10px] font-bold text-slate-600 uppercase tracking-wider">Settlement Amount (₦)</label>
                        <input type="number" name="amount" id="payAmount" step="0.01" 
                               class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-lg font-bold text-slate-900 outline-none focus:border-brand-blue focus:bg-white text-center" required>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <label class="text-[10px] font-bold text-slate-600 uppercase tracking-wider">Payment Method</label>
                            <select name="payment_method" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 outline-none focus:border-brand-blue focus:bg-white" required>
                                <option value="Cash">Cash Settlement</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                                <option value="POS">POS</option>
                                <option value="Online">Paystack / Online</option>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[10px] font-bold text-slate-600 uppercase tracking-wider">Reference No</label>
                            <input type="text" name="reference_no" placeholder="e.g. TRX-90045" 
                                   class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white">
                        </div>
                    </div>

                    <div class="space-y-1">
                        <label class="text-[10px] font-bold text-slate-600 uppercase tracking-wider">Collector Audit Remarks</label>
                        <textarea name="remarks" rows="2" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white resize-none" placeholder="Optional audit notes or receipt cross-references..."></textarea>
                    </div>

                    <button type="submit" name="record_payment" class="w-full bg-[#006808] hover:bg-[#006808]/90 text-white py-2.5 rounded-xl font-bold text-xs tracking-wider transition-all shadow flex items-center justify-center gap-2">
                        <i class="fas fa-check-circle text-[#FDC801]"></i> Post Settlement &amp; Issue Receipt
                    </button>
                </form>

                <!-- MANUAL FEE ASSIGNMENT -->
                <div class="pt-6 border-t border-slate-200">
                    <div class="flex items-center gap-2.5 mb-4">
                        <div class="w-8 h-8 bg-amber-50 text-amber-700 rounded-lg flex items-center justify-center shrink-0 border border-amber-200">
                            <i class="fas fa-plus-circle text-xs"></i>
                        </div>
                        <div>
                            <h4 class="text-xs font-bold text-slate-900">Add Manual Levy / Extra Fee</h4>
                            <p class="text-[10px] text-slate-400">Bills this specific student individually.</p>
                        </div>
                    </div>

                    <form action="" method="POST" class="space-y-3">
                        <input type="hidden" name="student_id" id="chargeStudentId">
                        <input type="hidden" name="search_back" value="<?php echo htmlspecialchars($query); ?>">
                        <p id="chargeTarget" class="text-[11px] font-bold text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-1.5">Select a student from results</p>

                        <div class="grid grid-cols-2 gap-2.5">
                            <div class="space-y-1">
                                <label class="text-[9px] font-bold text-slate-500 uppercase tracking-wider">Term</label>
                                <select name="term" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 text-xs text-slate-700 outline-none">
                                    <?php foreach (['First Term', 'Second Term', 'Third Term'] as $t): ?>
                                        <option value="<?php echo $t; ?>" <?php echo activeTerm() === $t ? 'selected' : ''; ?>><?php echo $t; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="space-y-1">
                                <label class="text-[9px] font-bold text-slate-500 uppercase tracking-wider">Session</label>
                                <input type="text" name="session" value="<?php echo htmlspecialchars(activeSession()); ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 text-xs text-slate-700 outline-none">
                            </div>
                        </div>

                        <div class="space-y-1">
                            <label class="text-[9px] font-bold text-slate-500 uppercase tracking-wider">Fee Category</label>
                            <select name="category_id" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 text-xs text-slate-700 outline-none">
                                <option value="0">— General Charge —</option>
                                <?php foreach ($feeCategories as $fc): ?>
                                    <option value="<?php echo (int) $fc->id; ?>"><?php echo htmlspecialchars($fc->category_name); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="space-y-1">
                            <label class="text-[9px] font-bold text-slate-500 uppercase tracking-wider">Charge Amount (₦)</label>
                            <input type="number" name="charge_amount" step="0.01" min="0.01" required placeholder="0.00"
                                   class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-900 outline-none text-center">
                        </div>

                        <div class="space-y-1">
                            <label class="text-[9px] font-bold text-slate-500 uppercase tracking-wider">Audit Note</label>
                            <input type="text" name="charge_note" placeholder="e.g. Extra lesson levy"
                                   class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-700 outline-none">
                        </div>

                        <button type="submit" name="assign_fee" id="assignFeeBtn" disabled
                                class="w-full bg-brand-blue hover:bg-brand-blue/90 text-white py-2 rounded-xl font-bold text-xs tracking-wider transition-all disabled:opacity-40 disabled:cursor-not-allowed">
                            Apply Custom Fee
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function selectStudent(lid, name, bal, total, className, term, studentId, plainName) {
        document.querySelectorAll('.student-card').forEach(c => {
            c.classList.remove('border-brand-blue', 'bg-slate-50');
            c.classList.add('border-[#E6E8EC]', 'bg-white');
        });
        const activeCard = document.getElementById('card-' + (studentId || lid));
        if (activeCard) {
            activeCard.classList.remove('border-[#E6E8EC]', 'bg-white');
            activeCard.classList.add('border-brand-blue', 'bg-slate-50');
        }

        const payCol = document.getElementById('paymentColumn');
        payCol.classList.remove('hidden');

        const hasLedger = lid !== '' && lid !== null && lid !== undefined;

        document.getElementById('formLedgerId').value = hasLedger ? lid : '';
        document.getElementById('selectedName').innerText = name;
        document.getElementById('formBalance').innerText = hasLedger ? '₦' + parseFloat(bal || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2}) : 'Not billed';
        document.getElementById('formTotalDue').innerText = hasLedger ? '₦' + parseFloat(total || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2}) : '₦0.00';
        document.getElementById('payAmount').value = hasLedger ? (bal || 0) : '';
        document.getElementById('payAmount').disabled = !hasLedger;

        document.getElementById('chargeStudentId').value = studentId || '';
        document.getElementById('chargeTarget').innerText = 'Charging: ' + (plainName || name);
        document.getElementById('assignFeeBtn').disabled = !studentId;
    }
</script>

<?php render_footer(); ?>