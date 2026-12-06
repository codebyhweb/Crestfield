<?php
/**
 * Paystack webhook — /paystack/webhook
 *
 * Server-to-server safety net for when the learner closes the browser before
 * the callback page loads. The callback path and this webhook both funnel into
 * WalletService::settleTransaction(), which settles a reference only ONCE, so
 * whichever arrives first wins and the other is a no-op.
 *
 * Security: the raw body is verified with HMAC-SHA512 using the secret key
 * (`x-paystack-signature`). An invalid signature is rejected with 401 and
 * NEVER touches the database.
 *
 * This path is CSRF-exempt in core/Security.php (`/paystack/webhook`).
 */

require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/Wallet.php';

header('Content-Type: application/json');

$raw = file_get_contents('php://input');
if ($raw === false || $raw === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'empty body']);
    exit();
}

try {
    $wallet = new WalletService(new Database());
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'service unavailable']);
    exit();
}

$signature = (string) ($_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '');
if (!$wallet->gateway()->signatureIsValid($raw, $signature)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'invalid signature']);
    exit();
}

$event = json_decode($raw, true);
$data  = is_array($event['data'] ?? null) ? $event['data'] : [];
$reference = (string) ($data['reference'] ?? '');

if (($event['event'] ?? '') !== 'charge.success' || $reference === '') {
    // Acknowledge non-charge events so Paystack does not retry them.
    echo json_encode(['ok' => true, 'ignored' => true]);
    exit();
}

$result = $wallet->settleTransaction($reference);

// A FEE-… reference belongs to the school-fee flow, not the wallet. When the
// wallet handler reports "Unknown payment reference", hand it to the fee
// settler (both are idempotent, so only one ever writes the receipt).
if (!$result['ok'] && stripos((string) ($result['error'] ?? ''), 'unknown') !== false) {
    require_once __DIR__ . '/../core/FeePayment.php';
    try {
        $fees = new FeePaymentService(new Database());
        $feeRes = $fees->settleOnline($reference);
        echo json_encode([
            'ok'     => (bool) ($feeRes['ok'] ?? false),
            'status' => $feeRes['status'] ?? null,
            'error'  => $feeRes['error'] ?? null,
        ]);
        exit();
    } catch (Throwable $e) {
        error_log('[webhook] fee settle failed: ' . $e->getMessage());
    }
}

echo json_encode([
    'ok'     => (bool) ($result['ok'] ?? false),
    'status' => $result['status'] ?? null,
    'error'  => $result['error'] ?? null,
]);
