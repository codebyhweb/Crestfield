<?php
/**
 * Parent → Other Payments → Result Cards → Buy (POST only).
 *
 * Route: /parent/results/card-buy
 *
 * Parents pay with Paystack and the card is issued straight to the chosen
 * child. Cards are deliberately kept OUT of the school-fee ledger: buying one
 * never touches fees and never appears on a fee statement.
 *
 * The actual Paystack round-trip reuses WalletService so a parent purchase and
 * a student purchase settle through exactly the same (already tested) path.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Wallet.php';

if (!isset($_SESSION['parent_id'])) { header('Location: /parent/auth/login'); exit(); }
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: /parent/results/cards'); exit();
}

function cardBounce(string $msg, string $type = 'error'): void
{
    $_SESSION['flash_msg']  = $msg;
    $_SESSION['flash_type'] = $type;
    header('Location: /parent/results/cards');
    exit();
}

$db  = new Database();
$pid = (int) $_SESSION['parent_id'];
$studentId = (int) ($_POST['student_id'] ?? 0);

// Ownership check — a parent may only buy for a child actually linked to them.
$linked = false;
try {
    $stmt = $db->pdo()->prepare("SELECT 1 FROM parent_student WHERE parent_id = ? AND student_id = ? LIMIT 1");
    $stmt->execute([$pid, $studentId]);
    $linked = (bool) $stmt->fetchColumn();
} catch (Throwable $e) { $linked = false; }

if (!$studentId || !$linked) { cardBounce('Choose a child before buying a card.'); }

$wallet = new WalletService($db);
if (!$wallet->resultCheckEnabled()) { cardBounce('Result cards are not enabled right now.'); }

// Minimal identity so Paystack has an email to file the receipt under.
// A parent purchase still belongs to the CHILD — that is the shared pool; the
// buyer is recorded separately so both sides can see who paid.
$student = [
    'name'           => (string) ($_SESSION['parent_name'] ?? 'Parent'),
    'bought_by_type' => 'Parent',
    'bought_by_id'   => $pid,
];
try {
    $stmt = $db->pdo()->prepare("
        SELECT s.first_name, s.last_name, sc.email AS student_email, p.email AS parent_email
        FROM students s
        LEFT JOIN student_contact sc ON sc.student_id = s.id
        LEFT JOIN parents p ON p.id = ?
        WHERE s.id = ? LIMIT 1");
    $stmt->execute([$pid, $studentId]);
    $row = $stmt->fetch(PDO::FETCH_OBJ);
    if ($row) {
        $student['name']  = trim(($row->first_name ?? '') . ' ' . ($row->last_name ?? '')) ?: $student['name'];
        $email = trim((string) ($row->parent_email ?? ''));
        if ($email === '') { $email = trim((string) ($row->student_email ?? '')); }
        if ($email !== '') { $student['email'] = $email; }
    }
} catch (Throwable $e) {
    // Name-only is still fine for the gateway.
}

$res = $wallet->purchaseCard($studentId, 'paystack', $student);
if (!$res['ok']) {
    cardBounce($res['error'] ?? 'Could not start the card payment.');
}

if (!empty($res['url'])) {
    header('Location: ' . $res['url']);
    exit();
}

// No gateway URL means the card was issued without a round-trip.
logActivity('Parent', $pid, 'Bought a result-check card for student #' . $studentId);
cardBounce('Result card purchased. Open the child\'s results to use it.', 'success');
