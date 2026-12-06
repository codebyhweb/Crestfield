<?php
/**
 * Parent → Fee payment action (POST only).
 *
 * Route: /parent/finance/pay/action
 *
 * action=online    → start a Paystack checkout, redirect to it.
 * action=transfer  → store a Pending payment with the uploaded receipt.
 *
 * Every branch redirects. All money logic lives in core/FeePayment.php.
 */
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/FeePayment.php';

if (!isset($_SESSION['parent_id'])) { header('Location: /parent/auth/login'); exit(); }
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { header('Location: /parent/dashboard'); exit(); }

function feeBounce(string $msg, string $type = 'error', string $backUrl = '/parent/finance/registry'): void
{
    $_SESSION['flash_msg']  = $msg;
    $_SESSION['flash_type'] = $type;
    header('Location: ' . $backUrl);
    exit();
}

$db   = new Database();
$pid  = (int) $_SESSION['parent_id'];
$fees = new FeePaymentService($db);

$action    = (string) ($_POST['action'] ?? '');
$ledgerId  = (int) ($_POST['ledger_id'] ?? 0);
$studentId = (int) ($_POST['student_id'] ?? 0);
$amount    = round((float) ($_POST['amount'] ?? 0), 2);

if ($ledgerId <= 0) { feeBounce('Choose a fee account first.'); }

// Canonical "back to this learner's payment page" URL.
$backUrl = $studentId > 0
    ? parentChildUrl($db, $studentId, 'pay/' . rawurlencode(rowUuid($db, 'student_fees_ledger', $ledgerId)))
    : '/parent/finance/registry';

// Ownership: the ledger must belong to a child of THIS parent.
$own = $db->pdo()->prepare("SELECT 1 FROM parent_student WHERE parent_id = ? AND student_id = ? LIMIT 1");
$own->execute([$pid, $studentId]);
if (!$own->fetchColumn()) {
    feeBounce('That learner is not linked to your account.', 'error', $backUrl);
}
if (!$fees->ledgerBelongsTo($ledgerId, $studentId)) {
    feeBounce('That fee account does not match the learner.', 'error', $backUrl);
}

// ------------------------------------------------------------------ ONLINE
if ($action === 'online') {
    $payer = ['parent_id' => $pid];
    try {
        $e = $db->pdo()->prepare("SELECT email, full_name FROM parents WHERE id = ? LIMIT 1");
        $e->execute([$pid]);
        $row = $e->fetch(PDO::FETCH_OBJ);
        if ($row) {
            $payer['email'] = (string) ($row->email ?? '');
            $payer['name']  = (string) ($row->full_name ?? '');
        }
    } catch (Throwable $ex) {
        // The parents table may name the e-mail column differently — not fatal.
    }

    $res = $fees->startOnline($ledgerId, $amount, $payer);
    if (!$res['ok']) {
        feeBounce($res['error'] ?? 'Could not start the payment.', 'error', $backUrl);
    }
    header('Location: ' . $res['url']);
    exit();
}

// --------------------------------------------------------------- TRANSFER
if ($action === 'transfer') {
    if (!$fees->transferEnabled()) {
        feeBounce('Bank transfer payments are turned off.', 'error', $backUrl);
    }

    $valid = $fees->validateAmount($ledgerId, $amount);
    if (!$valid['ok']) {
        feeBounce($valid['error'], 'error', $backUrl);
    }

    if (empty($_FILES['proof']) || ($_FILES['proof']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        feeBounce('Attach the transfer receipt (image or PDF).', 'error', $backUrl);
    }

    $file = $_FILES['proof'];
    $ext  = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'pdf'], true)) {
        feeBounce('The receipt must be a PNG, JPG, WEBP or PDF file.', 'error', $backUrl);
    }
    if ((int) $file['size'] > 8 * 1024 * 1024) {
        feeBounce('The receipt is larger than 8 MB.', 'error', $backUrl);
    }

    $dir = __DIR__ . '/../../uploads/settings/';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }

    $stored = 'FEE_PROOF_' . $studentId . '_' . uniqid() . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . $stored)) {
        feeBounce('The receipt could not be saved. Please try again.', 'error', $backUrl);
    }

    $res = $fees->record($ledgerId, $valid['amount'], 'Bank Transfer', 'Pending', [
        'proof_file'   => $stored,
        'reference_no' => trim((string) ($_POST['reference_no'] ?? '')) ?: null,
        'remarks'      => 'Receipt uploaded by parent, awaiting confirmation',
    ]);

    if (!$res['ok']) {
        @unlink($dir . $stored);
        feeBounce($res['error'] ?? 'The payment could not be saved.', 'error', $backUrl);
    }

    logActivity('Parent', $pid, 'Uploaded a fee transfer receipt for confirmation');
    feeBounce('Receipt received. Your payment shows as Pending until the bursary confirms it.', 'success', $backUrl);
}

feeBounce('Unknown request.', 'error', $backUrl);
