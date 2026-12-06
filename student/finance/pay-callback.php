<?php
/**
 * Student → Fee payment → Paystack return page.
 *
 * Route: /student/finance/pay/callback?reference=FEE-...
 *
 * Re-verifies server-side, then settles exactly once via FeePaymentService.
 */
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/FeePayment.php';
require_once '../layout.php';

if (!isset($_SESSION['student_id'])) { header('Location: /student/auth/login'); exit(); }

$db   = new Database();
$sid  = (int) $_SESSION['student_id'];
$fees = new FeePaymentService($db);

$reference = trim((string) ($_GET['reference'] ?? $_GET['trxref'] ?? ''));
$ok = false;
$message = 'We could not find that payment reference.';

if ($reference !== '') {
    $own = $db->pdo()->prepare("SELECT amount FROM fee_payment_requests WHERE reference = ? AND student_id = ? LIMIT 1");
    $own->execute([$reference, $sid]);
    $row = $own->fetch(PDO::FETCH_OBJ);

    if ($row) {
        $res = $fees->settleOnline($reference);
        $ok  = $res['ok'];
        $message = $ok
            ? (!empty($res['already'])
                ? 'This payment was already recorded. Your balance is up to date.'
                : 'Payment confirmed. ₦' . number_format((float) ($res['amount'] ?? $row->amount), 2) . ' has been recorded.')
            : ($res['error'] ?? 'The payment could not be confirmed.');
    } else {
        $message = 'That payment reference does not belong to your account.';
    }
}

render_student_header('Fee Payment');
?>
<div class="max-w-xl mx-auto">
    <div class="card m-0 text-center p-8">
        <div class="w-14 h-14 rounded-2xl mx-auto mb-4 flex items-center justify-center"
             style="background:<?php echo $ok ? '#00680814' : '#dc262614'; ?>; color:<?php echo $ok ? '#006808' : '#dc2626'; ?>;">
            <i class="fas <?php echo $ok ? 'fa-circle-check' : 'fa-circle-exclamation'; ?> text-xl"></i>
        </div>
        <h3 class="m-0 mb-2"><?php echo $ok ? 'Payment successful' : 'Payment not confirmed'; ?></h3>
        <p class="m-0 text-[13px] text-[#5a6678] leading-relaxed"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></p>
        <a href="/student/finance/fees" class="inline-flex items-center justify-center px-4 h-[40px] rounded-xl text-white text-[12.5px] font-bold no-underline mt-6" style="background:var(--brand-blue);">
            Back to fees
        </a>
    </div>
</div>
<?php render_student_footer(); ?>
