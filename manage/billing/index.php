<?php
/**
 * Manage → Billing → Platform Billing
 * Canonical path: /manage/billing
 *
 * Invoice the school owner for the licence of this platform.
 *
 * Models:
 *   per_student       — rate × enrolled learners × billed terms  (default ₦300 / learner / term)
 *   per_student_once  — rate × enrolled learners                (one-off per session)
 *   flat              — flat fee per term
 *
 * The rate is FIXED and owned by the platform: it is read from
 * `system_settings` (`billing_*`) and seeded once by this page when missing.
 * There is deliberately NO editing form — the school cannot change pricing.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

/* -------------------------------------------------------------------------
 * Helpers
 * ---------------------------------------------------------------------- */

/** Read (and cache) a system setting row without the per-call connection churn. */
function billingSetting(Database $db, string $key, string $default = ''): string
{
    static $cache = [];
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $db->query("SELECT setting_value FROM system_settings WHERE setting_key = :k LIMIT 1");
    $db->bind(':k', $key);
    $row = $db->single();
    $cache[$key] = $row ? (string) $row->setting_value : $default;
    return $cache[$key];
}

/**
 * Seed a pricing row ONCE. Never overwrites an existing value, so the amount
 * can only ever be changed directly in the database.
 */
function billingSeedSetting(Database $db, string $key, string $value): void
{
    $db->query("INSERT INTO system_settings (setting_key, setting_value) VALUES (:k, :v)
                ON DUPLICATE KEY UPDATE setting_value = setting_value");
    $db->bind(':k', $key);
    $db->bind(':v', $value);
    $db->execute();
}

/** Count students that are currently enrolled (active status, valid class link). */
function billingEnrolledCount(Database $db): int
{
    $db->query("SELECT COUNT(DISTINCT s.id) AS total
                FROM students s
                LEFT JOIN student_academic sa ON sa.student_id = s.id
                WHERE s.status = 'Active'
                  AND sa.student_id IS NOT NULL");
    $row = $db->single();
    return (int) ($row->total ?? 0);
}

/* -------------------------------------------------------------------------
 * Pricing defaults — seeded into the database only when absent.
 * ₦300 per learner per term, all three terms billed.
 * ---------------------------------------------------------------------- */
billingSeedSetting($db, 'billing_model', 'per_student');
billingSeedSetting($db, 'billing_rate', '300.00');
billingSeedSetting($db, 'billing_flat_fee', '0.00');
billingSeedSetting($db, 'billing_currency', 'NGN');
billingSeedSetting($db, 'billing_terms', '1,2,3');

/* -------------------------------------------------------------------------
 * Read current configuration
 * ---------------------------------------------------------------------- */
$currency    = strtoupper(billingSetting($db, 'billing_currency', 'NGN') ?: 'NGN');
$model       = billingSetting($db, 'billing_model', 'per_student') ?: 'per_student';
$rate        = (float) (billingSetting($db, 'billing_rate', '300') ?: 300);
$flatFee     = (float) (billingSetting($db, 'billing_flat_fee', '0') ?: 0);

$billedTermsRaw = billingSetting($db, 'billing_terms', '1,2,3');
$billedTerms    = array_values(array_filter(array_map('trim', explode(',', $billedTermsRaw !== '' ? $billedTermsRaw : '1,2,3'))));
$billedTermCount = max(1, count($billedTerms));

$enrolled     = billingEnrolledCount($db);
$currentSession = activeSession();
$currentTerm    = activeTerm();

/** Compute a single invoice line total for the current configuration. */
function billingInvoiceTotal(string $model, int $students, float $rate, float $flatFee, int $terms): float
{
    switch ($model) {
        case 'flat':
            return $flatFee * $terms;
        case 'per_student_once':
            return $rate * $students;
        case 'per_student':
        default:
            return $rate * $students * $terms;
    }
}

$subtotal = billingInvoiceTotal($model, $enrolled, $rate, $flatFee, $billedTermCount);

/* -------------------------------------------------------------------------
 * Session history — one row per session discovered in the results table, so
 * the school can see how the bill tracks enrolment growth over time.
 * ---------------------------------------------------------------------- */
$db->query("SELECT session, term, COUNT(DISTINCT student_id) AS students
            FROM results
            GROUP BY session, term
            ORDER BY session DESC, term ASC");
$historyRows = $db->resultSet() ?: [];

// Collapse into per-session aggregates (each session has up to N terms).
$sessionRows = [];
foreach ($historyRows as $row) {
    $sess = (string) $row->session;
    if (!isset($sessionRows[$sess])) {
        $sessionRows[$sess] = ['session' => $sess, 'students' => 0, 'terms' => []];
    }
    $sessionRows[$sess]['students'] = max($sessionRows[$sess]['students'], (int) $row->students);
    $sessionRows[$sess]['terms'][(string) $row->term] = (int) $row->students;
}

// Always surface the *current* session even when nothing is recorded yet.
if (!isset($sessionRows[$currentSession])) {
    $sessionRows[$currentSession] = ['session' => $currentSession, 'students' => $enrolled, 'terms' => []];
}

/* -------------------------------------------------------------------------
 * Per-term projection for the active session
 * ---------------------------------------------------------------------- */
$termLabels = ['First Term', 'Second Term', 'Third Term'];
$projection = [];
foreach ($termLabels as $index => $label) {
    $sequence = $index + 1;
    $included = in_array((string) $sequence, $billedTerms, true);
    $projection[] = [
        'label'    => $label,
        'sequence' => $sequence,
        'students' => $enrolled,
        'amount'   => $included ? billingInvoiceTotal($model, $enrolled, $rate, $flatFee, 1) : 0.0,
        'included' => $included,
        'current'  => ($label === $currentTerm),
    ];
}

$modelLabels = [
    'per_student'      => 'Per student, per term',
    'per_student_once' => 'Per student, once per session',
    'flat'             => 'Flat fee per term',
];

render_header('Platform Billing');
?>

<div class="space-y-6 pb-20">

    <!-- ============================ PAGE HEADER ========================= -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Platform Billing
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Licence invoice for the current academic cycle &mdash; calculated from live enrolment.
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 px-3 h-[34px] rounded-xl text-xs font-semibold bg-white border border-[#E6E8EC] text-brand-blue shadow-sm">
                <i class="fas fa-calendar-alt text-[11px]"></i>
                <?php echo htmlspecialchars($currentTerm); ?> &middot; <?php echo htmlspecialchars($currentSession); ?>
            </span>
            <button onclick="window.print()" class="inline-flex items-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-4 h-[40px] rounded-xl shadow transition-all cursor-pointer">
                <i class="fas fa-print text-xs text-[#FDC801]"></i> Print Invoice
            </button>
        </div>
    </div>

    <!-- ============================ HERO INVOICE ========================= -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">

        <!-- Invoice summary -->
        <div class="lg:col-span-7 card p-0 overflow-hidden mb-0">
            <div class="px-6 py-5" style="background:var(--brand-blue);">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="m-0 text-[10px] tracking-[0.22em] uppercase font-semibold" style="color:rgba(255,255,255,0.55);">Invoice Total</p>
                        <p class="m-0 mt-2 text-4xl font-bold text-white leading-none" style="font-family:'Marcellus',serif;">
                            <?php echo htmlspecialchars($currency); ?> <?php echo number_format($subtotal, 2); ?>
                        </p>
                        <p class="m-0 mt-2 text-[12px]" style="color:rgba(255,255,255,0.6);">
                            <?php echo number_format($enrolled); ?> enrolled student<?php echo $enrolled === 1 ? '' : 's'; ?>
                            &middot; <?php echo htmlspecialchars($modelLabels[$model] ?? $modelLabels['per_student']); ?>
                        </p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-[11px] font-bold bg-[#FDC801] text-[#1b2a4a]">
                        <i class="fas fa-receipt text-[10px]"></i> Current Cycle
                    </span>
                </div>
            </div>

            <!-- Invoice lines -->
            <div class="divide-y divide-slate-100">
                <div class="flex items-center justify-between px-6 py-3.5">
                    <div class="flex items-center gap-3">
                        <span class="w-8 h-8 rounded-lg bg-slate-50 text-brand-blue flex items-center justify-center"><i class="fas fa-user-graduate text-xs"></i></span>
                        <div>
                            <p class="m-0 text-[13px] font-semibold text-slate-800">Enrolled students</p>
                            <p class="m-0 text-[11px] text-slate-400">Active students with a class link</p>
                        </div>
                    </div>
                    <span class="text-[14px] font-bold text-slate-800"><?php echo number_format($enrolled); ?></span>
                </div>

                <div class="flex items-center justify-between px-6 py-3.5">
                    <div class="flex items-center gap-3">
                        <span class="w-8 h-8 rounded-lg bg-slate-50 text-brand-blue flex items-center justify-center"><i class="fas fa-tag text-xs"></i></span>
                        <div>
                            <p class="m-0 text-[13px] font-semibold text-slate-800">Rate</p>
                            <p class="m-0 text-[11px] text-slate-400">
                                <?php if ($model === 'flat'): ?>
                                    Flat fee per term
                                <?php elseif ($model === 'per_student_once'): ?>
                                    Per student, once per session
                                <?php else: ?>
                                    Per student, per term
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>
                    <span class="text-[14px] font-bold text-slate-800">
                        <?php echo htmlspecialchars($currency); ?> <?php echo number_format($model === 'flat' ? $flatFee : $rate, 2); ?>
                    </span>
                </div>

                <div class="flex items-center justify-between px-6 py-3.5">
                    <div class="flex items-center gap-3">
                        <span class="w-8 h-8 rounded-lg bg-slate-50 text-brand-blue flex items-center justify-center"><i class="fas fa-layer-group text-xs"></i></span>
                        <div>
                            <p class="m-0 text-[13px] font-semibold text-slate-800">Billed terms</p>
                            <p class="m-0 text-[11px] text-slate-400">
                                <?php
                                $termNames = [];
                                foreach ($billedTerms as $t) {
                                    $idx = ((int) $t) - 1;
                                    $termNames[] = $termLabels[$idx] ?? ('Term ' . (int) $t);
                                }
                                echo htmlspecialchars(implode(', ', $termNames));
                                ?>
                            </p>
                        </div>
                    </div>
                    <span class="text-[14px] font-bold text-slate-800"><?php echo $billedTermCount; ?></span>
                </div>

                <div class="flex items-center justify-between px-6 py-4 bg-slate-50">
                    <p class="m-0 text-[13px] font-bold text-slate-800">Amount due this cycle</p>
                    <span class="text-[18px] font-bold" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                        <?php echo htmlspecialchars($currency); ?> <?php echo number_format($subtotal, 2); ?>
                    </span>
                </div>
            </div>

            <div class="px-6 py-3.5 bg-amber-50 border-t border-amber-100 flex items-start gap-2.5">
                <i class="fas fa-circle-info text-amber-600 text-xs mt-0.5"></i>
                <p class="m-0 text-[11.5px] text-amber-800 leading-relaxed">
                    This invoice is <strong>informational</strong> — it is generated from live enrolment and does not post to the
                    school fee ledger or the student&rsquo;s finance records.
                </p>
            </div>
        </div>

        <!-- Pricing summary (read-only — no editing controls by design) -->
        <div class="lg:col-span-5 card p-0 overflow-hidden mb-0 flex flex-col">
            <div class="px-5 py-4 border-b border-[#E6E8EC] bg-slate-50 flex items-center gap-2">
                <i class="fas fa-tags text-brand-blue text-xs"></i>
                <h3 class="m-0 text-sm font-bold text-slate-900" style="font-family:'Marcellus',serif;">Pricing Summary</h3>
            </div>

            <div class="divide-y divide-slate-100">
                <div class="flex items-center justify-between px-5 py-3.5">
                    <span class="text-[12px] text-slate-500">Billing model</span>
                    <span class="text-[12.5px] font-semibold text-slate-800 text-right"><?php echo htmlspecialchars($modelLabels[$model] ?? $modelLabels['per_student']); ?></span>
                </div>
                <div class="flex items-center justify-between px-5 py-3.5">
                    <span class="text-[12px] text-slate-500">Rate per student</span>
                    <span class="text-[12.5px] font-semibold text-slate-800"><?php echo htmlspecialchars($currency); ?> <?php echo number_format($rate, 2); ?></span>
                </div>
                <div class="flex items-center justify-between px-5 py-3.5">
                    <span class="text-[12px] text-slate-500">Currency</span>
                    <span class="text-[12.5px] font-semibold text-slate-800"><?php echo htmlspecialchars($currency); ?></span>
                </div>
                <div class="flex items-center justify-between px-5 py-3.5">
                    <span class="text-[12px] text-slate-500">Terms billed</span>
                    <span class="text-[12.5px] font-semibold text-slate-800">
                        <?php
                        $termShort = [];
                        foreach ($billedTerms as $t) { $termShort[] = 'T' . (int) $t; }
                        echo htmlspecialchars(implode(' + ', $termShort) . ' (' . $billedTermCount . ' term' . ($billedTermCount === 1 ? '' : 's') . ')');
                        ?>
                    </span>
                </div>
                <div class="flex items-center justify-between px-5 py-3.5">
                    <span class="text-[12px] text-slate-500">Enrolled students</span>
                    <span class="text-[12.5px] font-semibold text-slate-800"><?php echo number_format($enrolled); ?></span>
                </div>
            </div>

            <div class="px-5 py-4 mt-auto" style="background:var(--brand-blue);">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] uppercase tracking-[0.16em] font-semibold" style="color:rgba(255,255,255,0.6);">Total due</span>
                    <span class="text-[17px] font-bold text-white" style="font-family:'Marcellus',serif;"><?php echo htmlspecialchars($currency); ?> <?php echo number_format($subtotal, 2); ?></span>
                </div>
            </div>

            <div class="px-5 py-3 bg-slate-50 border-t border-[#E6E8EC] flex items-start gap-2">
                <i class="fas fa-lock text-slate-400 text-[11px] mt-0.5"></i>
                <p class="m-0 text-[11px] text-slate-500 leading-relaxed">
                    Pricing is fixed by the platform provider and cannot be changed from this portal.
                    Contact support if a rate needs adjusting.
                </p>
            </div>
        </div>
    </div>

    <!-- ============================ TERM PROJECTION ========================= -->
    <div class="card p-0 overflow-hidden mb-0">
        <div class="px-5 py-4 border-b border-[#E6E8EC] bg-slate-50 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <i class="fas fa-table-columns text-brand-blue text-xs"></i>
                <h3 class="m-0 text-sm font-bold text-slate-900" style="font-family:'Marcellus',serif;">Term Projection &mdash; <?php echo htmlspecialchars($currentSession); ?></h3>
            </div>
            <span class="text-[11px] text-slate-400"><?php echo number_format($enrolled); ?> students &times; <?php echo htmlspecialchars($modelLabels[$model] ?? ''); ?></span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-white border-b border-[#E6E8EC]">
                        <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Term</th>
                        <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-right">Students</th>
                        <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-right">Amount</th>
                        <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($projection as $row): ?>
                    <tr class="hover:bg-slate-50/60 transition-colors">
                        <td class="px-5 py-3.5">
                            <span class="text-[13px] font-semibold text-slate-800"><?php echo htmlspecialchars($row['label']); ?></span>
                            <?php if ($row['current']): ?>
                                <span class="ml-2 inline-flex items-center px-2 py-0.5 rounded-full text-[9px] font-bold bg-blue-50 text-brand-blue border border-blue-100">CURRENT</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3.5 text-right text-[13px] text-slate-600"><?php echo number_format($row['students']); ?></td>
                        <td class="px-5 py-3.5 text-right text-[13px] font-semibold text-slate-800">
                            <?php if ($row['included']): ?>
                                <?php echo htmlspecialchars($currency); ?> <?php echo number_format($row['amount'], 2); ?>
                            <?php else: ?>
                                <span class="text-slate-300">&mdash;</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3.5">
                            <?php if (!$row['included']): ?>
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-500">Not billed</span>
                            <?php elseif ($row['current']): ?>
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 text-amber-700 border border-amber-100">
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> Due now
                                </span>
                            <?php else: ?>
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-50 text-slate-500 border border-slate-100">Scheduled</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="bg-slate-50 border-t-2" style="border-color:var(--brand-blue);">
                        <td class="px-5 py-3.5 text-[12px] font-bold text-slate-800 uppercase tracking-wide">Session total</td>
                        <td class="px-5 py-3.5 text-right text-[12px] text-slate-500">&mdash;</td>
                        <td colspan="2" class="px-5 py-3.5 text-[15px] font-bold" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                            <?php
                            $projectionTotal = 0.0;
                            foreach ($projection as $row) { $projectionTotal += (float) $row['amount']; }
                            echo htmlspecialchars($currency) . ' ' . number_format($projectionTotal, 2);
                            ?>
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- ============================ SESSION HISTORY ========================= -->
    <div class="card p-0 overflow-hidden mb-0">
        <div class="px-5 py-4 border-b border-[#E6E8EC] bg-slate-50 flex items-center gap-2">
            <i class="fas fa-clock-rotate-left text-brand-blue text-xs"></i>
            <h3 class="m-0 text-sm font-bold text-slate-900" style="font-family:'Marcellus',serif;">Historical Fee Generations</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-white border-b border-[#E6E8EC]">
                        <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Session</th>
                        <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-right">Peak Students</th>
                        <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider text-right">Invoice</th>
                        <th class="px-5 py-3 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Notes</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php
                    krsort($sessionRows);
                    foreach ($sessionRows as $sess => $info):
                        $students = max((int) $info['students'], $sess === $currentSession ? $enrolled : 0);
                        $terms    = count($info['terms']) > 0 ? count($info['terms']) : $billedTermCount;
                        $invoice  = billingInvoiceTotal($model, $students, $rate, $flatFee, $terms);
                    ?>
                    <tr class="hover:bg-slate-50/60 transition-colors">
                        <td class="px-5 py-3.5">
                            <span class="text-[13px] font-semibold text-slate-800"><?php echo htmlspecialchars((string) $sess); ?></span>
                            <?php if ($sess === $currentSession): ?>
                                <span class="ml-2 inline-flex items-center px-2 py-0.5 rounded-full text-[9px] font-bold bg-blue-50 text-brand-blue border border-blue-100">ACTIVE</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3.5 text-right text-[13px] text-slate-600"><?php echo number_format($students); ?></td>
                        <td class="px-5 py-3.5 text-right text-[13px] font-semibold text-slate-800">
                            <?php echo htmlspecialchars($currency); ?> <?php echo number_format($invoice, 2); ?>
                        </td>
                        <td class="px-5 py-3.5 text-[11.5px] text-slate-400">
                            <?php echo $terms; ?> term<?php echo $terms === 1 ? '' : 's'; ?> recorded
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <p class="text-[11px] text-slate-400 text-center m-0">
        Billing figures are derived from <code class="text-slate-500">students</code> (status = Active) and
        <code class="text-slate-500">student_academic</code> enrolment. Rates are stored in <code class="text-slate-500">system_settings</code>
        (<code class="text-slate-500">billing_*</code>) and can be changed at any time.
    </p>
</div>

<?php
render_footer();
