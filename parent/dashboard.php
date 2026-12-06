<?php 
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/Announcements.php';
require_once __DIR__ . '/../core/Students.php';
require_once __DIR__ . '/../core/Wallet.php';
require_once __DIR__ . '/layout.php';

// Auth Guard (Redirect through redirect function)
if(!isset($_SESSION['parent_id'])) { redirect('/parent/auth/login'); }

$db = new Database();
$pid = $_SESSION['parent_id'];

// 1. Fetch Urgent Bulletin
// The announcements schema differs per deployment, so the WHERE clause is built from
// the columns that actually exist (audience vs target_audience, expiry_date, priority...).
[$noticeWhere, $noticeParams] = announcements_parent_where($db);
if ($db->hasColumn('announcements', 'priority')) {
    $noticeWhere .= " AND a.priority = 'Urgent'";
}

$db->query("SELECT a.* FROM announcements a WHERE $noticeWhere ORDER BY " . announcements_order_sql($db) . " LIMIT 1");
foreach ($noticeParams as $k => $v) { $db->bind($k, $v); }
$urgent = $db->single();

// 2. Fetch Linked Children
$db->query("SELECT s.*, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS full_name, sa.class_id, sa.arm, c.class_name 
            FROM parent_student ps
            JOIN students s ON ps.student_id = s.id
            JOIN student_academic sa ON s.id = sa.student_id
            JOIN classes c ON sa.class_id = c.id
            WHERE ps.parent_id = :pid");
$db->bind(':pid', $pid);
$children = $db->resultSet();

// 3. Aggregate Family Financial Standing
$total_due = 0; $total_paid = 0;
foreach($children as $child) {
    $db->query("SELECT SUM(total_due) as due, SUM(amount_paid) as paid FROM student_fees_ledger WHERE student_id = :sid");
    $db->bind(':sid', $child->id);
    $fin = $db->single();
    $total_due += $fin->due ?? 0;
    $total_paid += $fin->paid ?? 0;
}
$family_balance = $total_due - $total_paid;

// Fetch 3 most recent approved results for the family
$db->query("SELECT r.*, CONCAT(s.first_name, ' ', s.last_name) as student_name, sub.subject_name
            FROM results r
            JOIN students s ON r.student_id = s.id
            JOIN subjects sub ON r.subject_id = sub.id
            JOIN parent_student ps ON s.id = ps.student_id
            WHERE ps.parent_id = :pid AND r.status = 'Approved'
            ORDER BY r.created_at DESC LIMIT 3");
$db->bind(':pid', $pid);
$recent_results = $db->resultSet();

/*
 * RESULT-CHECK GATE
 * The dashboard previews real marks per subject. Hide them unless the family has
 * result access for the relevant term (free mode => always granted).
 */
$wallet        = new WalletService($db);
$recentVisible = [];
foreach ($recent_results ?: [] as $rr) {
    if (ResultAccessGuard::isGranted($wallet, (int) $rr->student_id, [(string) $rr->term], (string) $rr->session)) {
        $recentVisible[] = $rr;
    }
}
$recentHidden = count($recent_results ?: []) - count($recentVisible);
$recent_results = $recentVisible;

render_parent_header("Dashboard");

global $portalTheme;
if (empty($portalTheme) && function_exists('portal_shell_theme')) {
    $portalTheme = portal_shell_theme();
}
$siteName       = $portalTheme['site_name'] ?? getSetting('school_name', defined('SITE_NAME') ? SITE_NAME : 'OGWNPS');
$currentSession = $portalTheme['current_session'] ?? (date('Y') . '/' . (date('Y') + 1));
$currentTerm    = $portalTheme['current_term'] ?? 'First Term';
$parentName     = trim((string) ($_SESSION['parent_name'] ?? 'Parent / Guardian'));
$parentInitials = function_exists('portal_name_initials') ? portal_name_initials($parentName, 'PR') : 'PR';
$heroText       = $portalTheme['text_on_primary'] ?? '#ffffff';
$heroMuted      = $portalTheme['muted_on_primary'] ?? 'rgba(255,255,255,0.72)';
$heroBadgeBg    = $portalTheme['hero_badge_bg'] ?? 'rgba(255,255,255,0.10)';
$btnFg          = $portalTheme['btn_fg'] ?? '#0f172a';
$cardAccent     = (!empty($portalTheme['is_light'])) ? '#0f172a' : ($portalTheme['primary'] ?? '#166534');
$paidPct        = $total_due > 0 ? min(100, round(($total_paid / $total_due) * 100)) : 100;
?>

<?php if ($urgent): ?>
<div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-5 py-4 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3.5 min-w-0">
        <div class="w-10 h-10 rounded-full bg-red-100 text-red-600 flex items-center justify-center shrink-0">
            <i class="fas fa-bell text-sm"></i>
        </div>
        <div class="min-w-0">
            <div class="text-[11px] font-semibold tracking-wider uppercase text-red-600">Priority Notice</div>
            <div class="text-sm font-semibold text-red-900 truncate"><?php echo htmlspecialchars($urgent->title, ENT_QUOTES, 'UTF-8'); ?></div>
        </div>
    </div>
    <a href="/parent/communication/bulletin" class="px-4 py-2 rounded-lg bg-red-600 text-[#3a4250] text-xs font-semibold no-underline hover:bg-red-700 shrink-0">
        Review Notice &rarr;
    </a>
</div>
<?php endif; ?>

<!-- Hero / Family Command Card -->
<div class="portal-hero bg-brand-blue rounded-xl px-7 py-7 relative overflow-hidden mb-5">
    <div class="absolute -right-12 -top-12 w-48 h-48 rounded-full border border-brand-gold/15 pointer-events-none"></div>
    <div class="relative flex items-center gap-5 flex-wrap">
        <div class="w-[84px] h-[84px] shrink-0 border-2 border-brand-gold rounded-full overflow-hidden flex items-center justify-center"
             style="background: <?php echo htmlspecialchars($heroBadgeBg, ENT_QUOTES, 'UTF-8'); ?>;">
            <span class="font-serif text-3xl text-brand-gold">
                <?php echo htmlspecialchars($parentInitials, ENT_QUOTES, 'UTF-8'); ?>
            </span>
        </div>
        <div class="flex-1 min-w-[220px]">
            <div class="text-xs mb-1" style="color: <?php echo htmlspecialchars($heroMuted, ENT_QUOTES, 'UTF-8'); ?>;">
                <?php echo htmlspecialchars($currentSession . ' · ' . $currentTerm, ENT_QUOTES, 'UTF-8'); ?>
            </div>
            <?php parent_page_header('Dashboard', 'Your children, results, fees and school notices.'); ?>
<div class="flex flex-wrap gap-x-5 gap-y-1 text-xs" style="color: <?php echo htmlspecialchars($heroText, ENT_QUOTES, 'UTF-8'); ?>;">
                <span><span style="color: <?php echo htmlspecialchars($heroMuted, ENT_QUOTES, 'UTF-8'); ?>;">Parent ID</span> PR-<?php echo htmlspecialchars((string) $pid, ENT_QUOTES, 'UTF-8'); ?></span>
                <span><span style="color: <?php echo htmlspecialchars($heroMuted, ENT_QUOTES, 'UTF-8'); ?>;">Children Linked</span> <?php echo count($children); ?></span>
                <span><span style="color: <?php echo htmlspecialchars($heroMuted, ENT_QUOTES, 'UTF-8'); ?>;">Institution</span> <?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?></span>
                <span><span style="color: <?php echo htmlspecialchars($heroMuted, ENT_QUOTES, 'UTF-8'); ?>;">Balance</span> ₦<?php echo number_format($family_balance); ?></span>
            </div>
        </div>
        <a href="/parent/finance/payment"
           class="px-5 py-3 rounded-lg bg-brand-gold text-sm font-bold whitespace-nowrap self-center no-underline hover:opacity-90 transition-opacity"
           style="color: <?php echo htmlspecialchars($btnFg, ENT_QUOTES, 'UTF-8'); ?>;">
            Pay school fees
        </a>
    </div>
</div>

<!-- Stats Cards -->
<div class="grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] gap-4 mb-5">
    <div class="bg-white border border-brand-border rounded-xl p-4">
        <div class="text-xs font-semibold tracking-wide uppercase text-[#9aa3b0] mb-2.5">Linked Students</div>
        <div class="font-serif text-2xl leading-tight" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">
            <?php echo count($children); ?>
        </div>
    </div>
    <div class="bg-white border border-brand-border rounded-xl p-4">
        <div class="text-xs font-semibold tracking-wide uppercase text-[#9aa3b0] mb-2.5">Total Billed</div>
        <div class="font-serif text-2xl leading-tight" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">
            ₦<?php echo number_format($total_due); ?>
        </div>
    </div>
    <div class="bg-white border border-brand-border rounded-xl p-4">
        <div class="text-xs font-semibold tracking-wide uppercase text-[#9aa3b0] mb-2.5">Amount Paid</div>
        <div class="font-serif text-2xl leading-none text-green-600">
            ₦<?php echo number_format($total_paid); ?>
        </div>
    </div>
    <div class="rounded-xl p-4 border bg-white border-brand-border">
        <div class="text-xs font-semibold tracking-wide uppercase mb-2.5 text-[#9aa3b0]">Outstanding</div>
        <div class="font-serif text-2xl leading-none <?php echo $family_balance <= 0 ? 'text-green-600' : 'text-rose-600'; ?>">
            ₦<?php echo number_format($family_balance); ?>
        </div>
    </div>
</div>

<!-- Two-column Dashboard Layout -->
<div class="grid grid-cols-[repeat(auto-fit,minmax(300px,1fr))] gap-4 items-start">
    <!-- Left Column -->
    <div class="flex flex-col gap-4">
        <!-- Linked Learners Card -->
        <div class="bg-white border border-brand-border rounded-xl overflow-hidden">
            <div class="flex items-center justify-between gap-2.5 px-5 py-4 border-b border-[#eef0f3] flex-wrap">
                <div>
                    <h3 class="font-serif text-lg m-0" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">Linked Students</h3>
                    <p class="text-xs text-[#9aa3b0] mt-0.5 m-0">Students assigned to your family account</p>
                </div>
            </div>
            <div>
                <?php if (empty($children)): ?>
                    <div class="px-5 py-5 text-center text-[13px] text-[#9aa3b0]">No students have been linked to this family account yet.</div>
                <?php else: ?>
                    <?php foreach ($children as $child): ?>
                        <?php
                        $db->query("SELECT balance FROM student_fees_ledger WHERE student_id = :sid ORDER BY updated_at DESC LIMIT 1");
                        $db->bind(':sid', $child->id);
                        $cb = $db->single();
                        $childBalance = (float) ($cb->balance ?? 0);
                        ?>
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-5 py-4 border-t border-[#f1f3f6]">
                            <div class="flex items-center gap-3.5 min-w-0">
                                <div class="w-11 h-11 rounded-full overflow-hidden border border-brand-border shrink-0 bg-brand-bg flex items-center justify-center">
                                    <?php if (!empty($child->passport)): ?>
                                        <img src="<?php echo htmlspecialchars(passport_url($child->passport), ENT_QUOTES, 'UTF-8'); ?>"
                                             alt="<?php echo htmlspecialchars((string) ($child->full_name ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                             class="w-full h-full object-cover">
                                    <?php else: ?>
                                        <span class="font-serif text-sm font-semibold" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">
                                            <?php echo htmlspecialchars(portal_name_initials((string) ($child->full_name ?? ''), 'CH'), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0">
                                    <div class="text-sm font-semibold text-[#3a4250] truncate"><?php echo htmlspecialchars((string) ($child->full_name ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div class="text-xs text-[#7a7a7a] truncate">
                                        <?php echo htmlspecialchars(($child->class_name ?? '') . ' (Arm ' . ($child->arm ?? '') . ')', ENT_QUOTES, 'UTF-8'); ?>
                                        &middot; ID: <?php echo htmlspecialchars($child->admission_number ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                    <div class="text-[11px] font-semibold mt-0.5 <?php echo $childBalance <= 0 ? 'text-green-600' : 'text-amber-700'; ?>">
                                        Balance: ₦<?php echo number_format($childBalance); ?>
                                    </div>
                                </div>
                            </div>
                            <a href="<?php echo parentChildUrl($db, (int) $child->id); ?>"
                               class="px-3.5 py-2 rounded-lg bg-brand-blue text-xs font-semibold text-white hover:opacity-90 transition-opacity no-underline shrink-0 text-center">
                                View Progress &rarr;
                            </a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Latest Approved Results Card -->
        <div class="bg-white border border-brand-border rounded-xl overflow-hidden">
            <div class="flex items-center justify-between gap-2.5 px-5 py-4 border-b border-[#eef0f3]">
                <div>
                    <h3 class="font-serif text-lg m-0" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">Latest Approved Results</h3>
                    <p class="text-xs text-[#9aa3b0] mt-0.5 m-0">Recent subject scores across linked students</p>
                </div>
            </div>
            <div>
                <?php if (empty($recent_results)): ?>
                    <div class="px-5 py-4 text-center text-[13px] text-[#9aa3b0]">
                        <?php echo $recentHidden > 0
                            ? 'Results are locked until a result-check card is used for that term.'
                            : 'Waiting for approved academic updates.'; ?>
                        <?php if ($recentHidden > 0): ?>
                            <br><a href="/parent/results/cards" class="text-[12px] font-semibold no-underline" style="color:var(--brand-blue);">Open result cards &rarr;</a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <?php foreach ($recent_results as $rr): ?>
                        <div class="grid grid-cols-[1fr_auto_auto] items-center gap-3.5 px-5 py-3 border-t border-[#f1f3f6]">
                            <div class="min-w-0">
                                <div class="text-sm font-medium text-[#3a4250] truncate"><?php echo htmlspecialchars($rr->subject_name, ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="text-xs text-[#9aa3b0] truncate"><?php echo htmlspecialchars($rr->student_name, ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                            <div class="text-xs font-semibold whitespace-nowrap" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">
                                <?php echo $rr->total_score; ?>%
                            </div>
                            <div class="text-xs font-semibold px-2 py-0.5 rounded bg-gray-100 text-[#3a4250] whitespace-nowrap">
                                <?php echo htmlspecialchars($rr->grade ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right Column -->
    <div class="flex flex-col gap-4">
        <!-- Fees & Payments Summary -->
        <div class="bg-white border border-brand-border rounded-xl px-5 py-4">
            <h3 class="font-serif text-lg m-0 mb-1" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">Fees &amp; Payments</h3>
            <p class="text-xs text-[#9aa3b0] m-0 mb-4"><?php echo htmlspecialchars($currentSession, ENT_QUOTES, 'UTF-8'); ?> Family Ledger</p>
            <div class="flex justify-between text-sm text-[#5a6678] mb-2">
                <span>Total Due</span>
                <span class="font-semibold" style="color: <?php echo htmlspecialchars($cardAccent, ENT_QUOTES, 'UTF-8'); ?>;">₦<?php echo number_format($total_due); ?></span>
            </div>
            <div class="flex justify-between text-sm text-[#5a6678] mb-2">
                <span>Paid</span>
                <span class="text-green-600 font-semibold">₦<?php echo number_format($total_paid); ?></span>
            </div>
            <div class="h-1.5 rounded bg-[#eef0f3] overflow-hidden my-2.5">
                <div class="h-full rounded bg-brand-gold" style="width: <?php echo $paidPct; ?>%;"></div>
            </div>
            <div class="flex justify-between text-sm text-[#5a6678] mb-4">
                <span>Outstanding</span>
                <span class="<?php echo $family_balance <= 0 ? 'text-green-600' : 'text-rose-600'; ?> font-semibold">₦<?php echo number_format($family_balance); ?></span>
            </div>
            <?php if ($family_balance <= 0): ?>
                <div class="flex items-center justify-center gap-2 py-3 rounded-lg bg-green-50 text-green-700 text-sm font-semibold">
                    <i class="fas fa-check-circle"></i> All fees paid
                </div>
            <?php else: ?>
                <a href="/parent/finance/payment" class="flex items-center justify-center gap-2 py-3 rounded-lg bg-amber-50 text-amber-800 text-sm font-semibold no-underline hover:bg-amber-100">
                    <i class="fas fa-credit-card"></i> Settle Family Balance
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php render_parent_footer(); ?>
