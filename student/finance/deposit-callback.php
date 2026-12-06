<?php
/**
 * Student → Wallet → Paystack return/callback page.
 *
 * Route: /student/finance/deposit/callback?reference=WAL-...
 *
 * Paystack redirects the learner here (the same URL used for both deposits and
 * direct card purchases). The transaction is ALWAYS re-verified server-side
 * before any money or card is applied — the query string alone is never trusted.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Wallet.php';

/*
 * This endpoint serves BOTH portals.
 *
 * A parent buying a result card is redirected here too (card-buy.php starts the
 * same Paystack flow). The old guard required a student session, so a parent
 * landed on the student login and the PAID card was never issued — the money
 * left their account and nothing arrived. We now accept either portal and send
 * the visitor back to wherever they came from.
 */
$isStudent = isset($_SESSION['student_id']);
$isParent  = isset($_SESSION['parent_id']);

if (!$isStudent && !$isParent) {
    $ref = trim((string) ($_GET['reference'] ?? $_GET['trxref'] ?? ''));
    header('Location: ' . ($ref !== ''
        ? '/student/auth/login?next=' . urlencode('/student/finance/deposit/callback?reference=' . $ref)
        : '/student/auth/login'));
    exit();
}

require_once __DIR__ . '/../layout.php';

$db  = new Database();
$sid = $isStudent ? (int) $_SESSION['student_id'] : 0;
$wallet = new WalletService($db);

$reference = trim((string) ($_GET['reference'] ?? $_GET['trxref'] ?? ''));
$ok = false;
$message = 'We could not find that payment reference.';
$ownerStudent = null;

if ($reference !== '') {
    // Only settle a payment that belongs to the signed-in learner (or, for a
    // parent, to one of their own children).
    try {
        $stmt = $db->pdo()->prepare("SELECT student_id FROM payment_transactions WHERE reference = ? LIMIT 1");
        $stmt->execute([$reference]);
        $ownerStudent = $stmt->fetchColumn();
    } catch (Throwable $e) { $ownerStudent = null; }

    $authorized = false;
    if ($ownerStudent !== null) {
        if ($isStudent) {
            $authorized = ((int) $ownerStudent === $sid);
        } else {
            // Parent may settle a payment made for one of their linked children.
            try {
                $chk = $db->pdo()->prepare("SELECT 1 FROM parent_student WHERE parent_id = ? AND student_id = ? LIMIT 1");
                $chk->execute([(int) $_SESSION['parent_id'], (int) $ownerStudent]);
                $authorized = (bool) $chk->fetchColumn();
            } catch (Throwable $e) { $authorized = false; }
        }
    }

    if ($authorized) {
        $res = $wallet->settleTransaction($reference);
        $ok = $res['ok'];
        if ($ok) {
            if (($res['purpose'] ?? '') === 'ResultCard') {
                $message = 'Card payment received. The result card is ready — open the results to use it.';
            } elseif (!empty($res['already'])) {
                $message = 'This payment was already recorded. Your balance is up to date.';
            } else {
                $message = 'Payment received. ₦' . number_format((float) $res['amount'], 2) . ' added to the wallet.';
            }
        } else {
            $message = $res['error'] ?? 'The payment could not be confirmed.';
        }
    } else {
        $message = 'That payment reference does not belong to your account.';
    }
}

/* ---------------------------------------------------------------- *
 * Render — same page for both portals, with portal-appropriate links
 * ---------------------------------------------------------------- */
if ($isStudent) {
    render_student_header('Payment');
    student_page_header('Payment', 'Result of your Paystack transaction.');
} else {
    render_parent_header('Payment');
}
?>

<div class="max-w-xl mx-auto">
    <div class="card m-0 text-center p-8">
        <div class="w-14 h-14 rounded-2xl mx-auto mb-4 flex items-center justify-center"
             style="background:<?php echo $ok ? '#00680814' : '#dc262614'; ?>; color:<?php echo $ok ? '#006808' : '#dc2626'; ?>;">
            <i class="fas <?php echo $ok ? 'fa-circle-check' : 'fa-circle-exclamation'; ?> text-xl"></i>
        </div>
        <h3 class="m-0 mb-2"><?php echo $ok ? 'Payment successful' : 'Payment not confirmed'; ?></h3>
        <p class="m-0 text-[13px] text-[#5a6678] leading-relaxed"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></p>
        <div class="flex items-center justify-center gap-2 mt-6">
            <?php if ($isStudent): ?>
                <a href="/student/finance/wallet" class="inline-flex items-center justify-center px-4 h-[40px] rounded-xl border border-[#E6E8EC] bg-white text-[12.5px] font-bold text-brand-blue no-underline hover:bg-slate-50">
                    My wallet
                </a>
                <a href="/student/academics/results" class="inline-flex items-center justify-center px-4 h-[40px] rounded-xl text-white text-[12.5px] font-bold no-underline" style="background:var(--brand-blue);">
                    Go to results
                </a>
            <?php else: ?>
                <a href="/parent/results/cards" class="inline-flex items-center justify-center px-4 h-[40px] rounded-xl border border-[#E6E8EC] bg-white text-[12.5px] font-bold text-brand-blue no-underline hover:bg-slate-50">
                    My result cards
                </a>
                <a href="/parent/dashboard" class="inline-flex items-center justify-center px-4 h-[40px] rounded-xl text-white text-[12.5px] font-bold no-underline" style="background:var(--brand-blue);">
                    Go to dashboard
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
if ($isStudent) {
    render_student_footer();
} else {
    render_parent_footer();
}
