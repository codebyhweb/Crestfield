<?php
/**
 * Migration: school-fee payment structure.
 *
 * Run via: /migrate?key=...   (or php core/migrate.php)
 *
 * WHAT THIS ADDS
 * --------------
 *   1. `fee_payments.proof_file`     — uploaded bank-transfer receipt image/PDF
 *   2. `fee_payments.verified_by`    — admin who confirmed a transfer receipt
 *   3. `fee_payments.verified_at`    — when it was confirmed
 *   4. `fee_payments.status`         — Pending | Confirmed | Rejected
 *   5. `fee_payment_requests`        — an INTENT to pay that Paystack settles,
 *      so an online fee payment creates exactly one receipt.
 *
 * WHY `status` DEFAULTS TO Confirmed
 * ----------------------------------
 * Cash / POS / admin-recorded payments are confirmed the moment they are saved.
 * Only an uploaded bank-transfer proof starts as Pending and needs an admin to
 * confirm it, so existing behaviour is unchanged.
 *
 * School bank details live in `system_settings` (`school_bank_name`,
 * `school_account_name`, `school_account_number`, `fee_payment_instructions`)
 * and are seeded empty — the bursary fills them in Payment Settings.
 *
 * Idempotent: ADD COLUMN only when missing, CREATE TABLE IF NOT EXISTS.
 */

require_once __DIR__ . '/../Database.php';

$feeDb = new Database();
$pdo   = $feeDb->pdo();

/* ---- fee_payments: proof + verification columns ---- */
$existing = [];
foreach ($pdo->query("SHOW COLUMNS FROM `fee_payments`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
    $existing[strtolower($c['Field'])] = $c;
}

$add = [
    'proof_file'  => "VARCHAR(255) NULL DEFAULT NULL",
    'verified_by' => "INT NULL DEFAULT NULL",
    'verified_at' => "DATETIME NULL DEFAULT NULL",
    'status'      => "ENUM('Pending','Confirmed','Rejected') NOT NULL DEFAULT 'Confirmed'",
];
foreach ($add as $col => $def) {
    if (!isset($existing[$col])) {
        $pdo->exec("ALTER TABLE `fee_payments` ADD COLUMN `{$col}` {$def}");
    }
}

// A rejected proof must not count toward the ledger. The ledger is recalculated
// from CONFIRMED payments only, so make that filter fast.
try {
    $idx = $pdo->query("SHOW INDEX FROM `fee_payments` WHERE Key_name = 'idx_fee_pay_status'")->fetchAll();
    if (!$idx) {
        $pdo->exec("ALTER TABLE `fee_payments` ADD INDEX `idx_fee_pay_status` (`ledger_id`, `status`)");
    }
} catch (Throwable $e) { /* index is an optimisation only */ }

/* ---- fee_payment_requests: online (Paystack) intents ---- */
$pdo->exec("
CREATE TABLE IF NOT EXISTS `fee_payment_requests` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `uuid` CHAR(36) NOT NULL,
    `ledger_id` INT NOT NULL,
    `student_id` INT NOT NULL,
    `parent_id` INT DEFAULT NULL,
    `amount` DECIMAL(15,2) NOT NULL,
    `reference` VARCHAR(120) NOT NULL,
    `status` ENUM('Pending','Paid','Failed','Abandoned') NOT NULL DEFAULT 'Pending',
    `fee_payment_id` INT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_fee_req_uuid` (`uuid`),
    UNIQUE KEY `uniq_fee_req_reference` (`reference`),
    KEY `idx_fee_req_ledger` (`ledger_id`),
    CONSTRAINT `fk_fee_req_ledger` FOREIGN KEY (`ledger_id`)
        REFERENCES `student_fees_ledger`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
");

/* ---- School bank details (INSERT only; never overwrite what the school typed) ---- */
$bankSettings = [
    'school_bank_name'           => '',
    'school_account_name'        => '',
    'school_account_number'      => '',
    'fee_payment_instructions'   => 'Pay into the school account above, then upload your receipt for confirmation.',
    'fee_online_enabled'         => '1',
    'fee_transfer_enabled'       => '1',
];
$stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value, display_title, setting_group)
                       VALUES (:k, :v, :t, 'Payments')
                       ON DUPLICATE KEY UPDATE setting_value = setting_value");
foreach ($bankSettings as $k => $v) {
    $stmt->execute([':k' => $k, ':v' => $v, ':t' => ucwords(str_replace('_', ' ', $k))]);
}
