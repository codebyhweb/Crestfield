<?php
/**
 * Student → Fee payment action (POST only).
 *
 * Route: /student/finance/pay/action
 *
 * The learner may only pay their OWN ledger, so the student id comes from the
 * session — never from the form.
 */
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/FeePayment.php';

if (!isset($_SESSION['student_id'])) { header('Location: /student/auth/login'); exit(); }
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { header('Location: /student/finance/fees'); exit(); }

function stuBounce(string $msg, string $type = 'error'): void
{
    $_SESSION['flash_msg']  = $msg;
    $_SESSION['flash_type'] = $type;
    header('Location: /student/finance/pay');
    exit();
}

$db   = new Database();
$sid  = (int) $_SESSION['student_id'];
$fees = new FeePaymentService($db);

$action   = (string) ($_POST['action'] ?? '');
$ledgerId = (int) ($_POST['ledger_id'] ?? 0);
$amount   = round((float) ($_POST['amount'] ?? 0), 2);

if ($ledgerId <= 0) { stuBounce('No fee account was selected.'); }
// Ownership: this ledger must be the learner's own.
if (!$fees->ledgerBelongsTo($ledgerId, $sid)) { stuBounce('That fee account does not belong to you.'); }

// ------------------------------------------------------------------ ONLINE
if ($action === 'online') {
    $payer = [];
    try {
        $e = $db->pdo()->prepare("SELECT sc.email FROM student_contact sc WHERE sc.student_id = ? LIMIT 1");
        $e->execute([$sid]);
        $payer['email'] = (string) ($e->fetchColumn() ?: '');
    } catch (Throwable $ex) { /* student_contact may differ */ }

    $res = $fees->startOnline($ledgerId, $amount, $payer);
    if (!$res['ok']) { stuBounce($res['error'] ?? 'Could not start the payment.'); }
    header('Location: ' . $res['url']);
    exit();
}

// --------------------------------------------------------------- TRANSFER
if ($action === 'transfer') {
    if (!$fees->transferEnabled()) { stuBounce('Bank transfer payments are turned off.'); }

    $valid = $fees->validateAmount($ledgerId, $amount);
    if (!$valid['ok']) { stuBounce($valid['error']); }

    if (empty($_FILES['proof']) || ($_FILES['proof']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        stuBounce('Attach the transfer receipt (image or PDF).');
    }

    $file = $_FILES['proof'];
    $ext  = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'pdf'], true)) {
        stuBounce('The receipt must be a PNG, JPG, WEBP or PDF file.');
    }
    if ((int) $file['size'] > 8 * 1024 * 1024) {
        stuBounce('The receipt is larger than 8 MB.');
    }

    $dir = __DIR__ . '/../../uploads/settings/';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $stored = 'FEE_PROOF_' . $sid . '_' . uniqid() . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . $stored)) {
        stuBounce('The receipt could not be saved. Please try again.');
    }

    $res = $fees->record($ledgerId, $valid['amount'], 'Bank Transfer', 'Pending', [
        'proof_file'   => $stored,
        'reference_no' => trim((string) ($_POST['reference_no'] ?? '')) ?: null,
        'remarks'      => 'Receipt uploaded by student, awaiting confirmation',
    ]);

    if (!$res['ok']) {
        @unlink($dir . $stored);
        stuBounce($res['error'] ?? 'The payment could not be saved.');
    }

    logActivity('Student', $sid, 'Uploaded a fee transfer receipt for confirmation');
    stuBounce('Receipt received. Your payment shows as Pending until the bursary confirms it.', 'success');
}

stuBounce('Unknown request.');
