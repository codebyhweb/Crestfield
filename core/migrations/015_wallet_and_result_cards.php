<?php
/**
 * Migration: student wallet + Paystack deposits + result-check scratch cards.
 *
 * Run via: /migrate?key=...   (or php core/migrate.php)
 *
 * WHAT THIS CREATES
 * -----------------
 *   wallets                  one row per student — spendable balance
 *   wallet_transactions      every credit / debit against a wallet
 *   payment_gateway          Paystack (and future gateways) key store
 *   payment_transactions     deposit intents, verified on callback
 *   result_cards             one sold check card (sold or unused)
 *
 * WHY
 * ---
 * A learner has two ways to see a term result sheet:
 *   1. FREE (school policy — e.g. class setting `result_free_check` = 1)
 *   2. A scratch card, bought either with wallet balance or Paystack directly.
 *
 * Money NEVER lives on the card — the wallet is the single money pot. A card is
 * just an unlock token, which keeps refunds / audit simple.
 *
 * Idempotent: uses CREATE TABLE IF NOT EXISTS only. Re-running is a no-op.
 */

require_once __DIR__ . '/../Database.php';

$walletDb = new Database();
$pdo = $walletDb->pdo();

$pdo->exec("
CREATE TABLE IF NOT EXISTS `wallets` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `student_id` INT NOT NULL,
    `balance` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `currency` VARCHAR(8) NOT NULL DEFAULT 'NGN',
    `status` ENUM('Active','Blocked') NOT NULL DEFAULT 'Active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_wallet_student` (`student_id`),
    CONSTRAINT `fk_wallet_student` FOREIGN KEY (`student_id`)
        REFERENCES `students`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$pdo->exec("
CREATE TABLE IF NOT EXISTS `wallet_transactions` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `uuid` CHAR(36) NOT NULL,
    `student_id` INT NOT NULL,
    `wallet_id` INT NOT NULL,
    `direction` ENUM('Credit','Debit') NOT NULL,
    `amount` DECIMAL(15,2) NOT NULL,
    `balance_before` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `balance_after` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `source` ENUM('Paystack','ResultCard','Adjustment','Refund','FeePayment') NOT NULL DEFAULT 'Adjustment',
    `reference` VARCHAR(120) NOT NULL,
    `description` VARCHAR(255) DEFAULT NULL,
    `payment_transaction_id` INT DEFAULT NULL,
    `result_card_id` INT DEFAULT NULL,
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_wallet_tx_uuid` (`uuid`),
    UNIQUE KEY `uniq_wallet_tx_reference` (`reference`),
    KEY `idx_wallet_tx_student` (`student_id`),
    CONSTRAINT `fk_wallet_tx_student` FOREIGN KEY (`student_id`)
        REFERENCES `students`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_wallet_tx_wallet` FOREIGN KEY (`wallet_id`)
        REFERENCES `wallets`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$pdo->exec("
CREATE TABLE IF NOT EXISTS `payment_gateway` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `slug` VARCHAR(40) NOT NULL,
    `name` VARCHAR(80) NOT NULL,
    `public_key` VARCHAR(255) DEFAULT NULL,
    `secret_key` VARCHAR(255) DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 0,
    `is_test_mode` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_gateway_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$pdo->exec("
CREATE TABLE IF NOT EXISTS `payment_transactions` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `uuid` CHAR(36) NOT NULL,
    `reference` VARCHAR(120) NOT NULL,
    `student_id` INT NOT NULL,
    `gateway` VARCHAR(40) NOT NULL DEFAULT 'paystack',
    `purpose` ENUM('WalletDeposit','ResultCard','FeePayment') NOT NULL DEFAULT 'WalletDeposit',
    `amount` DECIMAL(15,2) NOT NULL,
    `currency` VARCHAR(8) NOT NULL DEFAULT 'NGN',
    `status` ENUM('Pending','Success','Failed','Abandoned') NOT NULL DEFAULT 'Pending',
    `gateway_reference` VARCHAR(120) DEFAULT NULL,
    `gateway_payload` TEXT DEFAULT NULL,
    `callback_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_paytx_uuid` (`uuid`),
    UNIQUE KEY `uniq_paytx_reference` (`reference`),
    KEY `idx_paytx_student` (`student_id`),
    CONSTRAINT `fk_paytx_student` FOREIGN KEY (`student_id`)
        REFERENCES `students`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$pdo->exec("
CREATE TABLE IF NOT EXISTS `result_cards` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `serial` VARCHAR(40) NOT NULL,
    `pin` VARCHAR(40) NOT NULL,
    `price` DECIMAL(15,2) NOT NULL DEFAULT 1000.00,
    `status` ENUM('Unused','Used') NOT NULL DEFAULT 'Unused',
    `payment_method` ENUM('Wallet','Paystack') NOT NULL DEFAULT 'Wallet',
    `student_id` INT DEFAULT NULL,
    `payment_transaction_id` INT DEFAULT NULL,
    `wallet_transaction_id` INT DEFAULT NULL,
    `used_by_student_id` INT DEFAULT NULL,
    `used_term` VARCHAR(20) DEFAULT NULL,
    `used_session` VARCHAR(20) DEFAULT NULL,
    `used_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_card_serial` (`serial`),
    KEY `idx_card_student` (`student_id`),
    CONSTRAINT `fk_card_student` FOREIGN KEY (`student_id`)
        REFERENCES `students`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// Seed the Paystack gateway row (never overwrites keys already saved).
$stmt = $pdo->prepare("INSERT INTO `payment_gateway` (`slug`, `name`, `is_active`, `is_test_mode`)
                       VALUES ('paystack', 'Paystack', 0, 1)
                       ON DUPLICATE KEY UPDATE `slug` = `slug`");
$stmt->execute();

// Seed defaults into system_settings (INSERT only, never overwrite).
$settings = [
    'wallet_enabled'         => '1',
    'result_card_price'      => '1000',
    'result_card_currency'   => 'NGN',
    'result_check_enabled'   => '1',
    'paystack_enabled'       => '1',
];
$stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value, display_title, setting_group)
                       VALUES (:k, :v, :t, 'Payments')
                       ON DUPLICATE KEY UPDATE setting_value = setting_value");
foreach ($settings as $k => $v) {
    $stmt->execute([':k' => $k, ':v' => $v, ':t' => ucwords(str_replace('_', ' ', $k))]);
}
