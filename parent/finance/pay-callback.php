<?php
/**
 * Parent → Fee payment → Paystack return page.
 *
 * Route: /parent/finance/pay/callback?reference=FEE-...
 *
 * The reference is ALWAYS re-verified server-side before a receipt is written.
 * `FeePaymentService::settleOnline()` is idempotent, so a refresh here or a
 * webhook arriving later both settle the same payment exactly once.
 */
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/FeePayment.php';
require_once '../layout.php';

if (!isset($_SESSION['parent_id'])) { header('Location: /parent/auth/login'); exit(); }

$db   = new Database();
$pid  = (int) $_SESSION['parent_id'];
$fees = new FeePaymentService($db);

$reference = trim((string) ($_GET['reference'] ?? $_GET['trxref'] ?? ''));
$ok = false;
$message = 'We could not find that payment reference.';
$amount = 0.0;

if ($reference !== '') {
    // Only settle a fee request belonging to one of THIS parent's children.
    $own = $db->pdo()->prepare("
        SELECT r.amount
        FROM fee_payment_requests r
        JOIN parent_student ps ON ps.student_id = r.student_id
        WHERE r.reference = ? AND ps.parent_id = ?
        LIMIT 1");
    $own->execute([$reference, $pid]);
    $row = $own->fetch(PDO::FETCH_OBJ);

    if ($row) {
        $res = $fees->settleOnline($reference);
        $ok  = $res['ok'];
        $amount = (float) ($res['amount'] ?? $row->amount);
        if ($ok) {
            $message = !empty($res['already'])
                ? 'This payment was already recorded. Your balance is up to date.'
                : 'Payment confirmed. ₦' . number_format($amount, 2) . ' has been recorded against the fee account.';
        } else {
            $message = $res['error'] ?? 'The payment could not be confirmed.';
        }
    } else {
        $message = 'That payment reference does not belong to your account.';
    }
}

render_parent_header('Fee Payment');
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
            <a href="/parent/finance/registry" class="inline-flex items-center justify-center px-4 h-[40px] rounded-xl text-white text-[12.5px] font-bold no-underline" style="background:var(--brand-blue);">
                Back to fees
            </a>
        </div>
    </div>
</div>
<?php render_parent_footer(); ?>
