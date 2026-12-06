<?php
/**
 * Student → Wallet action controller (POST only).
 *
 * Route: /student/finance/wallet/action
 *
 * POST action=deposit        amount=N            → Paystack checkout
 * POST action=buy_card       method=wallet|paystack
 *
 * Every branch redirects; this file renders nothing (the callback page shows
 * the outcome). Wallet logic itself lives in core/Wallet.php.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Wallet.php';

if (!isset($_SESSION['student_id'])) { header('Location: /student/auth/login'); exit(); }
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: /student/finance/wallet'); exit();
}

function walletBounce(string $msg, string $type = 'error'): void
{
    $_SESSION['flash_msg']  = $msg;
    $_SESSION['flash_type'] = $type;
    header('Location: /student/finance/wallet');
    exit();
}

$db  = new Database();
$sid = (int) $_SESSION['student_id'];
$wallet = new WalletService($db);

$action = (string) ($_POST['action'] ?? '');

// Minimal student record for Paystack's required email.
// `bought_by_*` records that the LEARNER paid; the card still lands on the same
// student either way, which is what keeps parent and child in sync.
$student = [
    'name'           => (string) ($_SESSION['student_name'] ?? ''),
    'bought_by_type' => 'Student',
    'bought_by_id'   => $sid,
];
try {
    $stmt = $db->pdo()->prepare("SELECT s.first_name, s.last_name, sc.email
                                 FROM students s
                                 LEFT JOIN student_contact sc ON sc.student_id = s.id
                                 WHERE s.id = ? LIMIT 1");
    $stmt->execute([$sid]);
    $row = $stmt->fetch(PDO::FETCH_OBJ);
    if ($row) {
        $student['name']  = trim(($row->first_name ?? '') . ' ' . ($row->last_name ?? ''));
        $student['email'] = trim((string) ($row->email ?? ''));
    }
} catch (Throwable $e) {
    // student_contact may differ; name-only is still fine.
}

if ($action === 'deposit') {
    // A preset button posts `amount`; the free-text box posts `custom_amount`
    // (kept as a DIFFERENT name so the two cannot clobber each other).
    $rawAmount = $_POST['amount'] ?? '';
    if (trim((string) $rawAmount) === '' && isset($_POST['custom_amount'])) {
        $rawAmount = $_POST['custom_amount'];
    }
    $amount = (float) $rawAmount;
    if ($amount <= 0) { walletBounce('Enter an amount to top up.'); }

    $res = $wallet->startDeposit($sid, $amount, $student);
    if (!$res['ok']) {
        walletBounce($res['error'] ?? 'Could not start the payment.');
    }
    header('Location: ' . $res['url']);
    exit();
}

if ($action === 'buy_card') {
    $method = (string) ($_POST['method'] ?? 'wallet');
    if (!in_array($method, ['wallet', 'paystack'], true)) { $method = 'wallet'; }

    $res = $wallet->purchaseCard($sid, $method, $student);
    if (!$res['ok']) {
        walletBounce($res['error'] ?? 'Could not buy the card.');
    }

    if (!empty($res['url'])) {
        header('Location: ' . $res['url']);
        exit();
    }

    logActivity('Student', $sid, 'Bought a result-check card from wallet');
    walletBounce('Result card purchased. Go to Results to use it.', 'success');
}

walletBounce('Unknown request.');
