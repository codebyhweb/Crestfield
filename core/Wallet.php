<?php
/**
 * core/Wallet.php — student wallet, Paystack deposits and result-check cards.
 *
 * DESIGN
 * ------
 *  - ONE money pot per student (`wallets.balance`).
 *  - Every movement writes a row to `wallet_transactions` and updates the
 *    balance inside the SAME DB transaction, so the ledger always sums to the
 *    balance. `balance_before` / `balance_after` make statements auditable.
 *  - Paystack deposits are two-phase: create a `payment_transactions` row
 *    (Pending) → user pays on Paystack → callback verifies server-side →
 *    credit the wallet exactly once (guarded by status = 'Pending').
 *  - A result-check card is an UNLOCK TOKEN, not money. Buying a card debits
 *    the wallet (or is paid for directly via Paystack) and creates a
 *    `result_cards` row. Spending it marks the row Used for a term+session.
 *
 * All public methods return arrays/objects — never throw for expected states
 * (insufficient funds, already used) so callers can render a message.
 */

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Paystack.php';

/**
 * ResultAccessGuard — the ONE place that decides whether a portal may show marks.
 *
 * WHY A SEPARATE CLASS
 * --------------------
 * Result data is reachable from many URLs (term sheet, single-result drill-down,
 * analytics, dashboards, profile print, parent report card). Each page inventing
 * its own check is how a paywall springs leaks: one forgotten page means every
 * mark is free. Every result-bearing surface therefore calls `requireGranted()`
 * before it renders, so the rule lives in exactly one place.
 *
 * THE RULE
 * --------
 *   Manage → Payments → "Result Check Enabled" = 0  →  results are FREE.
 *   = 1 (paid)  →  the learner needs a card spent on THAT term.
 *
 * A card is per TERM, so a page that shows several terms is granted as soon as
 * ANY one term is unlocked; pages for a single term pass that term only.
 */
if (!class_exists('ResultAccessGuard')) {
    final class ResultAccessGuard
    {
        /**
         * Is the learner granted result access?
         *
         * @param int      $studentId
         * @param string[] $terms       Terms the page will display. Empty => current term.
         * @param string   $session
         */
        public static function isGranted(WalletService $wallet, int $studentId, array $terms, string $session): bool
        {
            // Free mode: no card needed at all.
            if (!$wallet->resultCheckEnabled()) {
                return true;
            }

            $terms = array_values(array_unique(array_filter(array_map('strval', $terms), static fn ($t) => $t !== '')));
            if (!$terms) {
                $terms = [getCurrentTermSafe()];
            }

            foreach ($terms as $term) {
                $state = $wallet->accessState($studentId, $term, $session);
                if (!empty($state['granted'])) {
                    return true;
                }
            }
            return false;
        }

        /**
         * Gate a page: send the visitor to the portal's result page (where they can
         * use or buy a card) when access is not granted.
         *
         * @param string[] $terms
         */
        public static function requireGranted(
            WalletService $wallet,
            int $studentId,
            array $terms,
            string $session,
            string $redirectUrl,
            string $message = 'A result-check card is required to view results.'
        ): void {
            if (self::isGranted($wallet, $studentId, $terms, $session)) {
                return;
            }
            setFlashAndReload($message, 'error', $redirectUrl);
        }
    }

    /** Current term, without requiring the caller to have the portal loaded. */
    function getCurrentTermSafe(): string
    {
        if (function_exists('currentTermName')) {
            try { return (string) currentTermName(); } catch (Throwable $e) { /* fall through */ }
        }
        return 'First Term';
    }
}

if (!class_exists('WalletService')) {
    class WalletService
    {
        private Database $db;
        private PaystackGateway $paystack;

        public function __construct(?Database $db = null)
        {
            $this->db = $db ?: new Database();
            $this->paystack = new PaystackGateway($this->db);
        }

        // -----------------------------------------------------------------
        // Settings
        // -----------------------------------------------------------------

        public function gateway(): PaystackGateway
        {
            return $this->paystack;
        }

        public function cardPrice(): float
        {
            $v = getSetting('result_card_price', '1000');
            $n = (float) $v;
            return $n > 0 ? $n : 1000.0;
        }

        public function currency(): string
        {
            return (string) (getSetting('result_card_currency', 'NGN') ?: 'NGN');
        }

        public function walletEnabled(): bool
        {
            return (string) getSetting('wallet_enabled', '1') === '1';
        }

        public function resultCheckEnabled(): bool
        {
            return (string) getSetting('result_check_enabled', '1') === '1';
        }

        // -----------------------------------------------------------------
        // Wallet row / balances
        // -----------------------------------------------------------------

        /** Get (creating if needed) the wallet for a student. */
        public function walletFor(int $studentId): ?object
        {
            $stmt = $this->db->pdo()->prepare("SELECT * FROM wallets WHERE student_id = ? LIMIT 1");
            $stmt->execute([$studentId]);
            $wallet = $stmt->fetch(PDO::FETCH_OBJ);
            if ($wallet) { return $wallet; }

            try {
                $ins = $this->db->pdo()->prepare("INSERT INTO wallets (student_id, balance, currency) VALUES (?, 0.00, ?)");
                $ins->execute([$studentId, $this->currency()]);
            } catch (Throwable $e) {
                // Race: another request created it first. Re-read.
            }

            $stmt->execute([$studentId]);
            return $stmt->fetch(PDO::FETCH_OBJ) ?: null;
        }

        public function balance(int $studentId): float
        {
            $w = $this->walletFor($studentId);
            return $w ? (float) $w->balance : 0.0;
        }

        /**
         * Credit or debit a wallet atomically.
         *
         * @param string $direction 'Credit' | 'Debit'
         * @param string $source    Paystack | ResultCard | Adjustment | Refund | FeePayment
         * @return array{ok:bool, balance?:float, transaction_id?:int, error?:string}
         */
        public function post(int $studentId, string $direction, float $amount, string $source, string $reference, string $description = '', array $links = []): array
        {
            $amount = round($amount, 2);
            if ($amount <= 0) {
                return ['ok' => false, 'error' => 'Amount must be greater than zero.'];
            }
            if (!in_array($direction, ['Credit', 'Debit'], true)) {
                return ['ok' => false, 'error' => 'Invalid direction.'];
            }

            $wallet = $this->walletFor($studentId);
            if (!$wallet) {
                return ['ok' => false, 'error' => 'Wallet could not be created.'];
            }
            if (($wallet->status ?? 'Active') !== 'Active') {
                return ['ok' => false, 'error' => 'This wallet is blocked. Contact the school bursary.'];
            }

            $pdo = $this->db->pdo();
            try {
                $pdo->beginTransaction();

                // Lock the wallet row so two concurrent debits cannot both pass.
                $lock = $pdo->prepare("SELECT balance FROM wallets WHERE id = ? FOR UPDATE");
                $lock->execute([$wallet->id]);
                $current = (float) ($lock->fetchColumn() ?: 0);

                $delta = $direction === 'Credit' ? $amount : -$amount;
                $after = round($current + $delta, 2);

                if ($after < 0) {
                    $pdo->rollBack();
                    return ['ok' => false, 'error' => 'Insufficient wallet balance.'];
                }

                $upd = $pdo->prepare("UPDATE wallets SET balance = ? WHERE id = ?");
                $upd->execute([$after, $wallet->id]);

                $uuid = function_exists('app_uuid') ? app_uuid() : bin2hex(random_bytes(18));
                $ins = $pdo->prepare("INSERT INTO wallet_transactions
                    (uuid, student_id, wallet_id, direction, amount, balance_before, balance_after, source, reference, description, payment_transaction_id, result_card_id, created_by)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
                $ins->execute([
                    $uuid,
                    $studentId,
                    (int) $wallet->id,
                    $direction,
                    $amount,
                    $current,
                    $after,
                    $source,
                    $reference,
                    mb_substr($description, 0, 255),
                    $links['payment_transaction_id'] ?? null,
                    $links['result_card_id'] ?? null,
                    $links['created_by'] ?? null,
                ]);
                $txId = (int) $pdo->lastInsertId();

                $pdo->commit();
                return ['ok' => true, 'balance' => $after, 'transaction_id' => $txId, 'before' => $current];
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('[wallet] post failed: ' . $e->getMessage());
                return ['ok' => false, 'error' => 'Wallet update failed. Please try again.'];
            }
        }

        public function transactions(int $studentId, int $limit = 50): array
        {
            $limit = max(1, min(500, $limit));
            $stmt = $this->db->pdo()->prepare("SELECT * FROM wallet_transactions WHERE student_id = ? ORDER BY id DESC LIMIT {$limit}");
            $stmt->execute([$studentId]);
            return $stmt->fetchAll(PDO::FETCH_OBJ) ?: [];
        }

        // -----------------------------------------------------------------
        // Paystack deposits
        // -----------------------------------------------------------------

        /**
         * Build the absolute URL Paystack should return the learner to.
         *
         * Derived from `PaystackGateway::baseUrl()`, which prefers the
         * deploy-managed `APP_URL` and only falls back to the request host, so
         * nothing about the domain is hard-coded here.
         */
        public static function callbackUrl(string $path = '/student/finance/deposit/callback'): string
        {
            $base = PaystackGateway::baseUrl();
            return ($base !== '' ? $base : '') . $path;
        }

        /**
         * Phase 1 of a deposit: create a Pending payment_transactions row and
         * ask Paystack for a checkout URL.
         *
         * @return array{ok:bool, url?:string, reference?:string, error?:string}
         */
        public function startDeposit(int $studentId, float $amount, array $student = []): array
        {
            if (!$this->walletEnabled()) {
                return ['ok' => false, 'error' => 'Wallet deposits are currently disabled.'];
            }
            if ($amount < 100) {
                return ['ok' => false, 'error' => 'Minimum deposit is ₦100.'];
            }
            if (!$this->paystack->isReady()) {
                return ['ok' => false, 'error' => 'Card payment is not available right now. Please try again later.'];
            }

            $email = trim((string) ($student['email'] ?? ''));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                // Paystack requires an email; fall back to the school address.
                $email = (string) (getSetting('school_email', '') ?: env('MAIL_FROM_ADDRESS', 'payments@school.local'));
            }

            $reference = 'WAL-' . $studentId . '-' . strtoupper(bin2hex(random_bytes(8)));
            $uuid = function_exists('app_uuid') ? app_uuid() : bin2hex(random_bytes(18));

            $pdo = $this->db->pdo();
            $ins = $pdo->prepare("INSERT INTO payment_transactions
                (uuid, reference, student_id, gateway, purpose, amount, currency, status)
                VALUES (?,?,?,?,?,?,?, 'Pending')");
            $ins->execute([$uuid, $reference, $studentId, 'paystack', 'WalletDeposit', round($amount, 2), $this->currency()]);

            $init = $this->paystack->initialize(
                $email,
                $amount,
                $reference,
                self::callbackUrl('/student/finance/deposit/callback'),
                [
                    'student_id'  => $studentId,
                    'student_name'=> (string) ($student['name'] ?? ''),
                    'purpose'     => 'wallet_deposit',
                ]
            );

            if (!$init['ok']) {
                $upd = $pdo->prepare("UPDATE payment_transactions SET status = 'Failed', gateway_payload = ? WHERE reference = ?");
                $upd->execute([$this->paystack->lastError, $reference]);
                return ['ok' => false, 'error' => $init['error'] ?? 'Could not start the payment.'];
            }

            return ['ok' => true, 'url' => $init['url'], 'reference' => $reference];
        }

        /**
         * Phase 2: verify a reference with Paystack and settle it once.
         *
         * @return array{ok:bool, status?:string, amount?:float, purpose?:string, error?:string, already?:bool}
         */
        public function settleTransaction(string $reference): array
        {
            $pdo = $this->db->pdo();
            $sel = $pdo->prepare("SELECT * FROM payment_transactions WHERE reference = ? LIMIT 1");
            $sel->execute([$reference]);
            $tx = $sel->fetch(PDO::FETCH_OBJ);
            if (!$tx) {
                return ['ok' => false, 'error' => 'Unknown payment reference.'];
            }
            if ($tx->status === 'Success') {
                return ['ok' => true, 'status' => 'Success', 'amount' => (float) $tx->amount, 'purpose' => $tx->purpose, 'already' => true];
            }

            $verify = $this->paystack->verify($reference);
            if (!$verify['ok']) {
                return ['ok' => false, 'status' => $tx->status, 'error' => $verify['error']];
            }

            $verifiedAmount = (float) $verify['amount'];
            $expected       = (float) $tx->amount;

            if ($verify['status'] !== 'success') {
                $pdo->prepare("UPDATE payment_transactions SET status = 'Failed', gateway_payload = ? WHERE id = ?")
                    ->execute([json_encode($verify['raw'] ?? []), $tx->id]);
                return ['ok' => false, 'status' => (string) $verify['status'], 'error' => 'Payment was not successful.'];
            }

            // Amount mismatch: never credit. Refuse loudly.
            if (abs($verifiedAmount - $expected) > 0.01) {
                $pdo->prepare("UPDATE payment_transactions SET status = 'Failed', gateway_payload = ? WHERE id = ?")
                    ->execute([json_encode($verify['raw'] ?? []), $tx->id]);
                return ['ok' => false, 'status' => 'Failed', 'error' => 'Paid amount does not match the expected amount.'];
            }

            // Mark Success FIRST (status guard) so a repeated callback cannot double-credit.
            $claim = $pdo->prepare("UPDATE payment_transactions SET status = 'Success', gateway_reference = ?, gateway_payload = ?, callback_at = NOW() WHERE id = ? AND status = 'Pending'");
            $claim->execute([(string) ($verify['reference'] ?? $reference), json_encode($verify['raw'] ?? []), $tx->id]);
            if ($claim->rowCount() < 1) {
                // Someone else settled it between our read and the update.
                return ['ok' => true, 'status' => 'Success', 'amount' => $expected, 'purpose' => $tx->purpose, 'already' => true];
            }

            // Apply the effect.
            if ($tx->purpose === 'WalletDeposit') {
                $credit = $this->post(
                    (int) $tx->student_id,
                    'Credit',
                    $expected,
                    'Paystack',
                    'DEP-' . $reference,
                    'Wallet top-up via Paystack',
                    ['payment_transaction_id' => (int) $tx->id]
                );
                if (!$credit['ok']) {
                    // Roll the status back so a retry can settle it.
                    $pdo->prepare("UPDATE payment_transactions SET status = 'Pending' WHERE id = ?")->execute([$tx->id]);
                    return ['ok' => false, 'status' => 'Pending', 'error' => $credit['error']];
                }
            } elseif ($tx->purpose === 'ResultCard') {
                $this->issueCardForTransaction($tx);
            }

            return ['ok' => true, 'status' => 'Success', 'amount' => $expected, 'purpose' => $tx->purpose];
        }

        // -----------------------------------------------------------------
        // Result-check cards
        // -----------------------------------------------------------------

        /**
         * Does the learner get free result viewing?
         *
         * POLICY (2026-11-30): PAID RESULTS => EVERYONE PAYS.
         *
         * Result checking is a paid feature. Whenever `result_check_enabled` is
         * ON, every learner must buy a scratch card — there is no longer any
         * per-class "free results" exemption. (When the feature is OFF,
         * accessState()/unlockResult() already grant access through their
         * 'disabled' path, so there is nothing to exempt here either.)
         *
         * Kept as a method so existing callers keep working; it now always
         * returns false. The per-class `classes.free_result_check` flag and the
         * legacy `assessment_levels.free_result_check` flag are cleared by
         * migration 025 and are no longer consulted.
         */
        public function freeCheckAllowed(int $studentId): bool
        {
            return false;
        }

        /** An UNUSED card the learner already owns (from any purchase). */
        public function unusedCard(int $studentId): ?object
        {
            $stmt = $this->db->pdo()->prepare("SELECT * FROM result_cards WHERE student_id = ? AND status = 'Unused' ORDER BY id DESC LIMIT 1");
            $stmt->execute([$studentId]);
            return $stmt->fetch(PDO::FETCH_OBJ) ?: null;
        }

        /** Has this learner unlocked THIS term+session? */
        public function hasUnlockedTerm(int $studentId, string $term, string $session): bool
        {
            $stmt = $this->db->pdo()->prepare("SELECT COUNT(*) FROM result_cards WHERE used_by_student_id = ? AND status = 'Used' AND used_term = ? AND used_session = ?");
            $stmt->execute([$studentId, $term, $session]);
            return (int) $stmt->fetchColumn() > 0;
        }

        /**
         * Non-spending access check — "may this learner see this term right now?"
         *
         * `unlockResult()` SPENDS a card as a side effect, so calling it just to
         * decide whether to render a page burns a term's card on an idle page
         * load. Use this for read-only decisions and only call unlockResult()
         * when the visitor has explicitly chosen to spend one.
         *
         * @return array{granted:bool, method:string, has_unused:bool}
         */
        public function accessState(int $studentId, string $term, string $session): array
        {
            if (!$this->resultCheckEnabled()) {
                return ['granted' => true, 'method' => 'disabled', 'has_unused' => false];
            }
            if ($this->freeCheckAllowed($studentId)) {
                return ['granted' => true, 'method' => 'free', 'has_unused' => false];
            }
            if ($this->hasUnlockedTerm($studentId, $term, $session)) {
                return ['granted' => true, 'method' => 'already', 'has_unused' => $this->unusedCard($studentId) !== null];
            }
            return ['granted' => false, 'method' => 'locked', 'has_unused' => $this->unusedCard($studentId) !== null];
        }

        /**
         * Grant result access — either free (class policy) or by spending a card.
         *
         * @return array{ok:bool, granted:bool, method?:string, card?:object, needs_purchase?:bool, reason?:string}
         */
        public function unlockResult(int $studentId, string $term, string $session): array
        {
            if (!$this->resultCheckEnabled()) {
                return ['ok' => true, 'granted' => true, 'method' => 'disabled'];
            }
            if ($this->freeCheckAllowed($studentId)) {
                return ['ok' => true, 'granted' => true, 'method' => 'free'];
            }
            if ($this->hasUnlockedTerm($studentId, $term, $session)) {
                return ['ok' => true, 'granted' => true, 'method' => 'already'];
            }

            $card = $this->unusedCard($studentId);
            if (!$card) {
                return ['ok' => true, 'granted' => false, 'needs_purchase' => true, 'reason' => 'no_card'];
            }

            $res = $this->redeemCard((int) $card->id, $studentId, $term, $session);
            if (!$res['ok']) {
                return ['ok' => false, 'granted' => false, 'reason' => $res['error'] ?? 'Card could not be redeemed.'];
            }
            return ['ok' => true, 'granted' => true, 'method' => 'card', 'card' => $res['card'] ?? $card];
        }

        /** Mark a card Used for a term (single-use, atomic). */
        public function redeemCard(int $cardId, int $studentId, string $term, string $session): array
        {            $pdo = $this->db->pdo();
            $stmt = $pdo->prepare("UPDATE result_cards
                SET status = 'Used', used_by_student_id = ?, used_term = ?, used_session = ?, used_at = NOW()
                WHERE id = ? AND student_id = ? AND status = 'Unused'");
            $stmt->execute([$studentId, $term, $session, $cardId, $studentId]);
            if ($stmt->rowCount() < 1) {
                return ['ok' => false, 'error' => 'This card is no longer available.'];
            }
            return ['ok' => true];
        }

        /**
         * Buy a card. method = 'wallet' | 'paystack'.
         *
         * wallet   → debits immediately and issues the card.
         * paystack → creates a Pending ResultCard transaction and returns a URL;
         *            the card is issued when the callback settles.
         *
         * @return array{ok:bool, card?:object, url?:string, reference?:string, error?:string}
         */
        /**
         * Buy a card. method = 'wallet' | 'paystack'.
         *
         * The card ALWAYS belongs to the learner (`$studentId`) — that is what
         * lets a parent and a child share one pool: whoever pays, the card lands
         * on the same student, and either portal can spend it on any term.
         *
         * `$student['bought_by_type']` / `['bought_by_id']` record WHO paid,
         * purely for display ("You bought this" vs "Your child bought this").
         *
         * wallet   → debits immediately and issues the card.
         * paystack → creates a Pending ResultCard transaction and returns a URL;
         *            the card is issued when the callback settles.
         *
         * @return array{ok:bool, card?:object, url?:string, reference?:string, error?:string}
         */
        public function purchaseCard(int $studentId, string $method, array $student = []): array
        {
            $price = $this->cardPrice();

            if ($method === 'paystack') {
                if (!$this->paystack->isReady()) {
                    return ['ok' => false, 'error' => 'Card payment is not available right now.'];
                }
                $email = trim((string) ($student['email'] ?? ''));
                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $email = (string) (getSetting('school_email', '') ?: env('MAIL_FROM_ADDRESS', 'payments@school.local'));
                }

                $reference = 'CARD-' . $studentId . '-' . strtoupper(bin2hex(random_bytes(8)));
                $uuid = function_exists('app_uuid') ? app_uuid() : bin2hex(random_bytes(18));
                $pdo  = $this->db->pdo();

                // The payer is captured now, because settlement happens in a
                // separate request (the Paystack redirect) where the buyer's
                // identity is no longer in scope.
                $payerType = $student['bought_by_type'] ?? 'Student';
                $payerId   = (int) ($student['bought_by_id'] ?? $studentId);

                $pdo->prepare("INSERT INTO payment_transactions
                    (uuid, reference, student_id, gateway, purpose, bought_by_type, bought_by_id, amount, currency, status)
                    VALUES (?,?,?,?,?,?,?,?,?, 'Pending')")
                    ->execute([$uuid, $reference, $studentId, 'paystack', 'ResultCard', $payerType, $payerId, $price, $this->currency()]);

                $init = $this->paystack->initialize(
                    $email,
                    $price,
                    $reference,
                    self::callbackUrl('/student/finance/deposit/callback'),
                    ['student_id' => $studentId, 'purpose' => 'result_card']
                );
                if (!$init['ok']) {
                    $pdo->prepare("UPDATE payment_transactions SET status = 'Failed', gateway_payload = ? WHERE reference = ?")
                        ->execute([$this->paystack->lastError, $reference]);
                    return ['ok' => false, 'error' => $init['error'] ?? 'Could not start the payment.'];
                }
                return ['ok' => true, 'url' => $init['url'], 'reference' => $reference];
            }

            // ---- Wallet purchase ----
            $reference = 'CARDW-' . $studentId . '-' . strtoupper(bin2hex(random_bytes(8)));
            $debit = $this->post(
                $studentId,
                'Debit',
                $price,
                'ResultCard',
                $reference,
                'Result check card purchase'
            );
            if (!$debit['ok']) {
                return ['ok' => false, 'error' => $debit['error'] === 'Insufficient wallet balance.'
                    ? 'Not enough wallet balance. Top up your wallet or pay by card.'
                    : $debit['error']];
            }

            $card = $this->createCard($studentId, $price, 'Wallet', null, (int) $debit['transaction_id']);
            if (!$card) {
                // Give the money back — never leave a learner charged without a card.
                $this->post($studentId, 'Credit', $price, 'Refund', $reference . '-REF', 'Card purchase failed — refund');
                return ['ok' => false, 'error' => 'Card could not be created. Your wallet was refunded.'];
            }

            return ['ok' => true, 'card' => $card];
        }

        /** Issue the card attached to a settled ResultCard payment. */
        private function issueCardForTransaction(object $tx): ?object
        {
            $existing = $this->db->pdo()->prepare("SELECT * FROM result_cards WHERE payment_transaction_id = ? LIMIT 1");
            $existing->execute([(int) $tx->id]);
            $row = $existing->fetch(PDO::FETCH_OBJ);
            if ($row) { return $row; }

            // The PENDING transaction carries who started the payment, so the
            // issued card records the real payer (parent or learner).
            $purchaser = $this->pendingPurchaserFor((int) $tx->id);
            return $this->createCard(
                (int) $tx->student_id,
                (float) $tx->amount,
                'Paystack',
                (int) $tx->id,
                null,
                $purchaser['type'],
                $purchaser['id']
            );
        }

        /**
         * Who started this card payment? Falls back to the learner.
         *
         * @return array{type:?string, id:?int}
         */
        private function pendingPurchaserFor(int $paymentTxId): array
        {
            try {
                $stmt = $this->db->pdo()->prepare(
                    "SELECT bought_by_type, bought_by_id FROM payment_transactions WHERE id = ? LIMIT 1"
                );
                $stmt->execute([$paymentTxId]);
                $row = $stmt->fetch(PDO::FETCH_OBJ);
                if ($row && !empty($row->bought_by_type)) {
                    return ['type' => (string) $row->bought_by_type, 'id' => (int) $row->bought_by_id];
                }
            } catch (Throwable $e) { /* column absent on an old DB */ }
            return ['type' => null, 'id' => null];
        }

        /**
         * Create a card row with a unique serial + 12-digit pin.
         * Retries on serial collision (astronomically unlikely, cheap to handle).
         */
        public function createCard(int $studentId, ?float $price = null, string $method = 'Wallet', ?int $paymentTxId = null, ?int $walletTxId = null, ?string $boughtByType = null, ?int $boughtById = null): ?object
        {
            $price = $price ?? $this->cardPrice();
            $pdo = $this->db->pdo();

            // A wallet purchase is the learner's own money.
            if ($boughtByType === null) {
                $boughtByType = ($method === 'Wallet') ? 'Student' : null;
                $boughtById   = ($method === 'Wallet') ? $studentId : null;
            }

            for ($attempt = 0; $attempt < 5; $attempt++) {
                $serial = 'RC-' . date('ym') . '-' . strtoupper(bin2hex(random_bytes(4)));
                $pin    = implode('', array_map(static fn() => random_int(0, 9), range(1, 12)));
                try {
                    $stmt = $pdo->prepare("INSERT INTO result_cards
                        (serial, pin, price, status, payment_method, student_id, payment_transaction_id, wallet_transaction_id, bought_by_type, bought_by_id)
                        VALUES (?,?,?, 'Unused', ?,?,?,?,?,?)");
                    $stmt->execute([$serial, $pin, round($price, 2), $method, $studentId, $paymentTxId, $walletTxId, $boughtByType, $boughtById]);
                    $id = (int) $pdo->lastInsertId();
                    $sel = $pdo->prepare("SELECT * FROM result_cards WHERE id = ?");
                    $sel->execute([$id]);
                    return $sel->fetch(PDO::FETCH_OBJ) ?: null;
                } catch (Throwable $e) {
                    // Duplicate serial → retry with a new one.
                    if (str_contains($e->getMessage(), 'Duplicate')) { continue; }
                    error_log('[wallet] createCard failed: ' . $e->getMessage());
                    return null;
                }
            }
            return null;
        }

        public function cards(int $studentId, int $limit = 50): array
        {
            $limit = max(1, min(200, $limit));
            $stmt = $this->db->pdo()->prepare("SELECT * FROM result_cards WHERE student_id = ? ORDER BY id DESC LIMIT {$limit}");
            $stmt->execute([$studentId]);
            return $stmt->fetchAll(PDO::FETCH_OBJ) ?: [];
        }
    }
}
