<?php
/**
 * core/FeePayment.php — the single place school-fee money is recorded.
 *
 * THREE WAYS A FEE GETS PAID (all funnel through here):
 *   1. ADMIN MANUAL   — the bursary records cash / POS / transfer it received.
 *   2. BANK TRANSFER  — parent/student uploads a receipt; starts Pending and an
 *                       admin confirms or rejects it.
 *   3. PAYSTACK       — parent/student pays online; the verified callback
 *                       records it as a Confirmed 'Online' payment.
 *
 * MONEY RULES
 * -----------
 * - `fee_payments` is the only source of truth for "how much was paid".
 * - `student_fees_ledger` is DERIVED: amount_paid / balance / status are
 *   recalculated from CONFIRMED payments on every change. Nothing is ever
 *   incremented in place, so a double-submit or a rejected proof cannot drift
 *   the balance.
 * - Rejected proofs never count. Pending proofs never count.
 * - `allow_part_payment` (system_settings) decides whether less than the full
 *   balance may be paid.
 */

require_once __DIR__ . '/Database.php';

if (!class_exists('FeePaymentService')) {
    class FeePaymentService
    {
        private Database $db;

        public function __construct(?Database $db = null)
        {
            $this->db = $db ?: new Database();
        }

        public function db(): Database
        {
            return $this->db;
        }

        // -----------------------------------------------------------------
        // Settings
        // -----------------------------------------------------------------

        public function onlineEnabled(): bool
        {
            return (string) getSetting('fee_online_enabled', '1') === '1';
        }

        public function transferEnabled(): bool
        {
            return (string) getSetting('fee_transfer_enabled', '1') === '1';
        }

        public function partialAllowed(): bool
        {
            $v = strtolower(trim((string) getSetting('allow_part_payment', 'Yes')));
            return in_array($v, ['yes', '1', 'true', 'on'], true);
        }

        public function minPartial(): float
        {
            $v = (float) getSetting('fee_min_partial', '1000');
            return $v > 0 ? $v : 1000.0;
        }

        /** The school's bank details shown on the transfer screen. */
        public function bankDetails(): array
        {
            return [
                'bank_name'      => trim((string) getSetting('school_bank_name', '')),
                'account_name'   => trim((string) getSetting('school_account_name', '')),
                'account_number' => trim((string) getSetting('school_account_number', '')),
                'instructions'   => trim((string) getSetting('fee_payment_instructions', '')),
            ];
        }

        public function hasBankDetails(): bool
        {
            $b = $this->bankDetails();
            return $b['bank_name'] !== '' && $b['account_number'] !== '';
        }

        // -----------------------------------------------------------------
        // Ledger
        // -----------------------------------------------------------------

        public function ledger(int $ledgerId): ?object
        {
            $stmt = $this->db->pdo()->prepare("SELECT * FROM student_fees_ledger WHERE id = ? LIMIT 1");
            $stmt->execute([$ledgerId]);
            return $stmt->fetch(PDO::FETCH_OBJ) ?: null;
        }

        /** The learner's current (or most recent) ledger row. */
        public function ledgerForStudent(int $studentId): ?object
        {
            $stmt = $this->db->pdo()->prepare("SELECT * FROM student_fees_ledger WHERE student_id = ? ORDER BY id DESC LIMIT 1");
            $stmt->execute([$studentId]);
            return $stmt->fetch(PDO::FETCH_OBJ) ?: null;
        }

        /**
         * Confirm the ledger row belongs to this student (guards direct URL use).
         */
        public function ledgerBelongsTo(int $ledgerId, int $studentId): bool
        {
            $l = $this->ledger($ledgerId);
            return $l !== null && (int) $l->student_id === $studentId;
        }

        /**
         * Recalculate a ledger row from its CONFIRMED payments.
         *
         * Called after every insert/confirm/reject. Returns the fresh state.
         *
         * @return array{paid:float,balance:float,status:string}
         */
        public function recalcLedger(int $ledgerId): array
        {
            $pdo = $this->db->pdo();

            $row = $this->ledger($ledgerId);
            if (!$row) {
                return ['paid' => 0.0, 'balance' => 0.0, 'status' => 'Unpaid'];
            }

            $agg = $pdo->prepare("SELECT COALESCE(SUM(amount_paid), 0) AS paid, MAX(payment_date) AS last_paid
                                  FROM fee_payments
                                  WHERE ledger_id = ? AND status = 'Confirmed'");
            $agg->execute([$ledgerId]);
            $sum = $agg->fetch(PDO::FETCH_OBJ) ?: null;

            $paid    = round((float) ($sum->paid ?? 0), 2);
            $due     = round((float) $row->total_due, 2);
            $balance = max(0.0, round($due - $paid, 2));
            $status  = $paid <= 0 ? 'Unpaid' : ($balance <= 0.0 ? 'Paid' : 'Partial');

            $upd = $pdo->prepare("UPDATE student_fees_ledger
                                  SET amount_paid = ?, balance = ?, status = ?, last_payment_date = ?
                                  WHERE id = ?");
            $upd->execute([$paid, $balance, $status, $sum->last_paid ?? null, $ledgerId]);

            return ['paid' => $paid, 'balance' => $balance, 'status' => $status];
        }

        // -----------------------------------------------------------------
        // Validation
        // -----------------------------------------------------------------

        /**
         * Validate an amount against the ledger and the partial-payment policy.
         *
         * @return array{ok:bool, error?:string, amount?:float}
         */
        public function validateAmount(int $ledgerId, float $amount): array
        {
            $ledger = $this->ledger($ledgerId);
            if (!$ledger) {
                return ['ok' => false, 'error' => 'That fee account no longer exists.'];
            }

            $amount = round($amount, 2);
            if ($amount <= 0) {
                return ['ok' => false, 'error' => 'Enter an amount greater than zero.'];
            }

            // Use the CURRENT outstanding (derived), not the stored column.
            $state = $this->recalcLedger($ledgerId);
            $outstanding = $state['balance'];

            if ($outstanding <= 0) {
                return ['ok' => false, 'error' => 'This account has no outstanding balance.'];
            }
            if ($amount > $outstanding) {
                return ['ok' => false, 'error' => 'The amount is more than the outstanding balance of ₦'
                    . number_format($outstanding, 2) . '.'];
            }
            if (!$this->partialAllowed() && abs($amount - $outstanding) > 0.01) {
                return ['ok' => false, 'error' => 'Part payments are not allowed. Please pay the full ₦'
                    . number_format($outstanding, 2) . '.'];
            }
            if ($this->partialAllowed() && $amount < $outstanding && $amount < $this->minPartial()) {
                return ['ok' => false, 'error' => 'The smallest part payment is ₦'
                    . number_format($this->minPartial(), 0) . '.'];
            }

            return ['ok' => true, 'amount' => $amount];
        }

        // -----------------------------------------------------------------
        // Recording
        // -----------------------------------------------------------------

        public function nextReceiptNo(): string
        {
            $pdo = $this->db->pdo();
            $check = $pdo->prepare("SELECT 1 FROM fee_payments WHERE receipt_no = ? LIMIT 1");
            for ($i = 0; $i < 25; $i++) {
                $candidate = 'RCPT-' . date('Y') . '-' . str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
                $check->execute([$candidate]);
                if (!$check->fetchColumn()) {
                    return $candidate;
                }
            }
            return 'RCPT-' . date('Y') . '-' . substr((string) time(), -6);
        }

        /**
         * Insert a fee payment and recalculate the ledger.
         *
         * @param string $method  Cash | Bank Transfer | POS | Online
         * @param string $status  Confirmed (default) | Pending
         * @param array  $extra   proof_file, reference_no, remarks, collected_by,
         *                        amount_paid, verified_by, verified_at
         * @return array{ok:bool, id?:int, receipt?:string, error?:string, ledger?:array}
         */
        public function record(int $ledgerId, float $amount, string $method, string $status = 'Confirmed', array $extra = []): array
        {
            $valid = $this->validateAmount($ledgerId, $amount);
            if (!$valid['ok']) {
                return ['ok' => false, 'error' => $valid['error']];
            }
            $ledger = $this->ledger($ledgerId);
            $amount = $valid['amount'];

            $pdo = $this->db->pdo();
            $uuid = function_exists('app_uuid') ? app_uuid() : bin2hex(random_bytes(18));
            $receipt = $extra['receipt_no'] ?? $this->nextReceiptNo();

            try {
                $pdo->beginTransaction();

                $ins = $pdo->prepare("INSERT INTO fee_payments
                    (uuid, ledger_id, student_id, amount_paid, payment_method, receipt_no, reference_no,
                     collected_by, remarks, payment_date, status, proof_file, verified_by, verified_at)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                $ins->execute([
                    $uuid,
                    $ledgerId,
                    (int) $ledger->student_id,
                    $amount,
                    $method,
                    $receipt,
                    $extra['reference_no'] ?? null,
                    $extra['collected_by'] ?? null,
                    $extra['remarks'] ?? null,
                    $extra['payment_date'] ?? date('Y-m-d H:i:s'),
                    $status,
                    $extra['proof_file'] ?? null,
                    $extra['verified_by'] ?? null,
                    $extra['verified_at'] ?? null,
                ]);
                $id = (int) $pdo->lastInsertId();

                $state = $this->recalcLedger($ledgerId);

                $pdo->commit();
                return ['ok' => true, 'id' => $id, 'receipt' => $receipt, 'uuid' => $uuid, 'ledger' => $state];
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('[fee] record failed: ' . $e->getMessage());
                return ['ok' => false, 'error' => 'The payment could not be saved. Please try again.'];
            }
        }

        /**
         * Admin confirms or rejects a Pending (bank-transfer) proof.
         */
        public function review(int $paymentId, string $decision, int $adminId, string $note = ''): array
        {
            if (!in_array($decision, ['Confirmed', 'Rejected'], true)) {
                return ['ok' => false, 'error' => 'Unknown decision.'];
            }

            $pdo = $this->db->pdo();
            $stmt = $pdo->prepare("SELECT * FROM fee_payments WHERE id = ? LIMIT 1");
            $stmt->execute([$paymentId]);
            $pay = $stmt->fetch(PDO::FETCH_OBJ);
            if (!$pay) {
                return ['ok' => false, 'error' => 'Payment not found.'];
            }
            if ($pay->status !== 'Pending') {
                return ['ok' => false, 'error' => 'This payment has already been ' . strtolower($pay->status) . '.'];
            }

            // A confirmation must still fit the outstanding balance — another
            // admin may have confirmed something else while this sat pending.
            if ($decision === 'Confirmed') {
                $valid = $this->validateAmount((int) $pay->ledger_id, (float) $pay->amount_paid);
                if (!$valid['ok']) {
                    return ['ok' => false, 'error' => $valid['error']];
                }
            }

            try {
                $pdo->beginTransaction();

                $upd = $pdo->prepare("UPDATE fee_payments
                                      SET status = ?, verified_by = ?, verified_at = NOW(),
                                          remarks = CONCAT(COALESCE(remarks, ''), ?)
                                      WHERE id = ? AND status = 'Pending'");
                $upd->execute([
                    $decision,
                    $adminId,
                    $note !== '' ? "\n[Admin] " . $note : '',
                    $paymentId,
                ]);
                if ($upd->rowCount() < 1) {
                    $pdo->rollBack();
                    return ['ok' => false, 'error' => 'That payment was already reviewed.'];
                }

                $state = $this->recalcLedger((int) $pay->ledger_id);
                $pdo->commit();

                return ['ok' => true, 'ledger' => $state];
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('[fee] review failed: ' . $e->getMessage());
                return ['ok' => false, 'error' => 'Could not update the payment.'];
            }
        }

        // -----------------------------------------------------------------
        // Paystack (online)
        // -----------------------------------------------------------------

        /**
         * Start an online fee payment. Returns the Paystack checkout URL.
         *
         * @return array{ok:bool, url?:string, reference?:string, error?:string}
         */
        public function startOnline(int $ledgerId, float $amount, array $payer = []): array
        {
            if (!$this->onlineEnabled()) {
                return ['ok' => false, 'error' => 'Online payment is currently unavailable.'];
            }
            if (!class_exists('PaystackGateway')) {
                require_once __DIR__ . '/Paystack.php';
            }
            if (!class_exists('WalletService')) {
                require_once __DIR__ . '/Wallet.php';
            }

            $valid = $this->validateAmount($ledgerId, $amount);
            if (!$valid['ok']) {
                return ['ok' => false, 'error' => $valid['error']];
            }
            $amount = $valid['amount'];

            $gateway = new PaystackGateway($this->db);
            if (!$gateway->isReady()) {
                return ['ok' => false, 'error' => 'Card payment is not set up yet. Please use the bank transfer option.'];
            }

            $ledger = $this->ledger($ledgerId);
            $email  = trim((string) ($payer['email'] ?? ''));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $email = (string) (getSetting('school_email', '') ?: env('MAIL_FROM_ADDRESS', 'payments@school.local'));
            }

            $reference = 'FEE-' . (int) $ledger->student_id . '-' . strtoupper(bin2hex(random_bytes(8)));
            $uuid = function_exists('app_uuid') ? app_uuid() : bin2hex(random_bytes(18));
            $pdo = $this->db->pdo();

            $ins = $pdo->prepare("INSERT INTO fee_payment_requests
                (uuid, ledger_id, student_id, parent_id, amount, reference, status)
                VALUES (?,?,?,?,?,?, 'Pending')");
            $ins->execute([
                $uuid,
                $ledgerId,
                (int) $ledger->student_id,
                $payer['parent_id'] ?? null,
                $amount,
                $reference,
            ]);

            $init = $gateway->initialize(
                $email,
                $amount,
                $reference,
                WalletService::callbackUrl('/parent/finance/pay/callback'),
                [
                    'kind'       => 'school_fee',
                    'ledger_id'  => $ledgerId,
                    'student_id' => (int) $ledger->student_id,
                ]
            );

            if (!$init['ok']) {
                $pdo->prepare("UPDATE fee_payment_requests SET status = 'Failed' WHERE reference = ?")->execute([$reference]);
                return ['ok' => false, 'error' => $init['error'] ?? 'Could not start the payment.'];
            }

            return ['ok' => true, 'url' => $init['url'], 'reference' => $reference];
        }

        /**
         * Settle a Paystack fee reference. Idempotent: a repeated callback is a no-op.
         *
         * @return array{ok:bool, status?:string, amount?:float, already?:bool, error?:string}
         */
        public function settleOnline(string $reference): array
        {
            if (!class_exists('PaystackGateway')) {
                require_once __DIR__ . '/Paystack.php';
            }

            $pdo = $this->db->pdo();
            $sel = $pdo->prepare("SELECT * FROM fee_payment_requests WHERE reference = ? LIMIT 1");
            $sel->execute([$reference]);
            $req = $sel->fetch(PDO::FETCH_OBJ);

            if (!$req) {
                return ['ok' => false, 'error' => 'Unknown fee payment reference.'];
            }
            if ($req->status === 'Paid') {
                return ['ok' => true, 'status' => 'Paid', 'amount' => (float) $req->amount, 'already' => true];
            }

            $gateway = new PaystackGateway($this->db);
            $verify  = $gateway->verify($reference);
            if (!$verify['ok']) {
                return ['ok' => false, 'status' => $req->status, 'error' => $verify['error']];
            }

            $paid    = (float) $verify['amount'];
            $expected = (float) $req->amount;

            if ($verify['status'] !== 'success') {
                $pdo->prepare("UPDATE fee_payment_requests SET status = 'Failed' WHERE id = ?")->execute([$req->id]);
                return ['ok' => false, 'status' => (string) $verify['status'], 'error' => 'Payment was not successful.'];
            }
            if (abs($paid - $expected) > 0.01) {
                $pdo->prepare("UPDATE fee_payment_requests SET status = 'Failed' WHERE id = ?")->execute([$req->id]);
                return ['ok' => false, 'status' => 'Failed', 'error' => 'Paid amount does not match the expected amount.'];
            }

            // Claim it exactly once.
            $claim = $pdo->prepare("UPDATE fee_payment_requests SET status = 'Paid' WHERE id = ? AND status = 'Pending'");
            $claim->execute([$req->id]);
            if ($claim->rowCount() < 1) {
                return ['ok' => true, 'status' => 'Paid', 'amount' => $expected, 'already' => true];
            }

            // Record the receipt. If the ledger rejects it (e.g. paid twice), the
            // request is reopened so an admin can sort it out rather than losing it.
            $rec = $this->record((int) $req->ledger_id, $expected, 'Online', 'Confirmed', [
                'reference_no' => $reference,
                'remarks'      => 'Paid online via Paystack',
            ]);

            if (!$rec['ok']) {
                $pdo->prepare("UPDATE fee_payment_requests SET status = 'Pending' WHERE id = ?")->execute([$req->id]);
                return ['ok' => false, 'status' => 'Pending', 'error' => $rec['error']];
            }

            $pdo->prepare("UPDATE fee_payment_requests SET fee_payment_id = ? WHERE id = ?")
                ->execute([(int) $rec['id'], $req->id]);

            return ['ok' => true, 'status' => 'Paid', 'amount' => $expected, 'receipt' => $rec['receipt']];
        }

        // -----------------------------------------------------------------
        // Reads
        // -----------------------------------------------------------------

        /** Payments for a ledger, newest first, with the reviewer's name. */
        public function paymentsFor(int $ledgerId): array
        {
            $stmt = $this->db->pdo()->prepare("
                SELECT fp.*, TRIM(CONCAT_WS(' ', a.full_name)) AS verified_by_name
                FROM fee_payments fp
                LEFT JOIN admins a ON a.id = fp.verified_by
                WHERE fp.ledger_id = ?
                ORDER BY fp.payment_date DESC, fp.id DESC");
            $stmt->execute([$ledgerId]);
            return $stmt->fetchAll(PDO::FETCH_OBJ) ?: [];
        }

        /** Pending bank-transfer proofs awaiting review (manage → Finance). */
        public function pendingProofs(int $limit = 100): array
        {
            $limit = max(1, min(500, $limit));
            $stmt = $this->db->pdo()->query("
                SELECT fp.*, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS student_name,
                       s.admission_no, l.total_due, l.balance
                FROM fee_payments fp
                JOIN students s ON s.id = fp.student_id
                JOIN student_fees_ledger l ON l.id = fp.ledger_id
                WHERE fp.status = 'Pending'
                ORDER BY fp.payment_date ASC
                LIMIT {$limit}");
            return $stmt->fetchAll(PDO::FETCH_OBJ) ?: [];
        }
    }
}
