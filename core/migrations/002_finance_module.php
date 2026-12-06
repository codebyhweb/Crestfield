<?php
/**
 * Migration: Institutional Finance (fees) + Results/Report-card schema repairs
 *
 * Run: php core/migrate.php
 *
 * WHY THIS EXISTS
 * ---------------
 * Every finance screen (manage/finance/*) queries fee_categories, fee_structures,
 * fee_structure_items, student_fees_ledger and fee_payments, but no migration ever
 * created those tables — so the entire fee module failed with
 * "Base table or view not found".
 *
 * Separately, the report-card screens read columns that did not exist:
 *   results.ca3, results.remarks, results.is_published, results.is_locked
 *   classes.ca_count, classes.ca1_max, classes.ca2_max, classes.ca3_max, classes.exam_max
 *
 * This migration is idempotent: safe to run on every deployment.
 */

require_once __DIR__ . '/../Database.php';

$db = new Database();

/* -------------------------------------------------------------------------
 * 1. FEE MODULE
 * ---------------------------------------------------------------------- */

// 1.1 Fee categories (headings such as Tuition, Transport, Uniform)
$db->query("CREATE TABLE IF NOT EXISTS `fee_categories` (
    id INT AUTO_INCREMENT PRIMARY KEY,
    uuid VARCHAR(36) NOT NULL,
    category_name VARCHAR(150) NOT NULL,
    description VARCHAR(255) NULL DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_fee_category_uuid (uuid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->execute();

// 1.2 Fee structures — one per class / term / session
$db->query("CREATE TABLE IF NOT EXISTS `fee_structures` (
    id INT AUTO_INCREMENT PRIMARY KEY,
    uuid VARCHAR(36) NOT NULL,
    class_id INT NOT NULL,
    term VARCHAR(50) NOT NULL,
    session VARCHAR(50) NOT NULL,
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_fee_structure_scope (class_id, term, session),
    UNIQUE KEY uq_fee_structure_uuid (uuid),
    KEY idx_fee_structure_class (class_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->execute();

// 1.3 Line items for each structure
$db->query("CREATE TABLE IF NOT EXISTS `fee_structure_items` (
    id INT AUTO_INCREMENT PRIMARY KEY,
    structure_id INT NOT NULL,
    category_id INT NOT NULL,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_fsi_structure (structure_id),
    KEY idx_fsi_category (category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->execute();

// 1.4 Per-student ledger (what a learner owes for a structure)
$db->query("CREATE TABLE IF NOT EXISTS `student_fees_ledger` (
    id INT AUTO_INCREMENT PRIMARY KEY,
    uuid VARCHAR(36) NOT NULL,
    student_id INT NOT NULL,
    structure_id INT NOT NULL,
    total_due DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    amount_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status VARCHAR(20) NOT NULL DEFAULT 'Unpaid',
    last_payment_date DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ledger_student_structure (student_id, structure_id),
    UNIQUE KEY uq_ledger_uuid (uuid),
    KEY idx_ledger_student (student_id),
    KEY idx_ledger_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->execute();

// 1.5 Payments / receipts
$db->query("CREATE TABLE IF NOT EXISTS `fee_payments` (
    id INT AUTO_INCREMENT PRIMARY KEY,
    uuid VARCHAR(36) NOT NULL,
    ledger_id INT NOT NULL,
    student_id INT NOT NULL,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    payment_method VARCHAR(50) NOT NULL DEFAULT 'Cash',
    receipt_no VARCHAR(50) NOT NULL,
    reference_no VARCHAR(120) NULL DEFAULT NULL,
    collected_by INT NULL DEFAULT NULL,
    remarks VARCHAR(255) NULL DEFAULT NULL,
    payment_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payment_uuid (uuid),
    UNIQUE KEY uq_payment_receipt (receipt_no),
    KEY idx_payment_student (student_id),
    KEY idx_payment_ledger (ledger_id),
    KEY idx_payment_date (payment_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->execute();

// 1.6 Seed the standard categories once, so the setup screen is usable immediately.
$db->query("SELECT COUNT(*) AS c FROM fee_categories");
$catCount = (int) ($db->single()->c ?? 0);
if ($catCount === 0) {
    $defaults = [
        ['Tuition', 'Core academic tuition for the term'],
        ['Development Levy', 'Infrastructure and facility development'],
        ['Transport', 'School bus / shuttle service'],
        ['Uniform & Kits', 'Uniforms, PE kits and learning materials'],
        ['Examination', 'Examination and assessment fees'],
        ['Boarding', 'Boarding and hostel services'],
    ];
    foreach ($defaults as [$name, $desc]) {
        $db->query("INSERT INTO fee_categories (uuid, category_name, description) VALUES (:uuid, :name, :desc)");
        $db->bind(':uuid', bin2hex(random_bytes(18)));
        $db->bind(':name', $name);
        $db->bind(':desc', $desc);
        $db->execute();
    }
}

/* -------------------------------------------------------------------------
 * 2. CLASSES — continuous-assessment architecture
 *    (report card + class-settings screens read these)
 * ---------------------------------------------------------------------- */
$classCols = [
    'ca_count'  => "INT NOT NULL DEFAULT 2",
    'ca1_max'   => "DECIMAL(5,2) NOT NULL DEFAULT 20.00",
    'ca2_max'   => "DECIMAL(5,2) NOT NULL DEFAULT 20.00",
    'ca3_max'   => "DECIMAL(5,2) NOT NULL DEFAULT 10.00",
    'exam_max'  => "DECIMAL(5,2) NOT NULL DEFAULT 60.00",
];
foreach ($classCols as $col => $definition) {
    if (!$db->hasColumn('classes', $col)) {
        $db->query("ALTER TABLE `classes` ADD COLUMN `$col` $definition");
        $db->execute();
    }
}

/* -------------------------------------------------------------------------
 * 3. RESULTS — CA3, remarks, publication & lock state
 * ---------------------------------------------------------------------- */
$resultCols = [
    'ca3'          => "DECIMAL(5,2) NULL DEFAULT 0.00",
    'remarks'      => "VARCHAR(255) NULL DEFAULT NULL",
    'is_published' => "TINYINT(1) NOT NULL DEFAULT 0",
    'is_locked'    => "TINYINT(1) NOT NULL DEFAULT 0",
];
foreach ($resultCols as $col => $definition) {
    if (!$db->hasColumn('results', $col)) {
        $db->query("ALTER TABLE `results` ADD COLUMN `$col` $definition");
        $db->execute();
    }
}

// The table has always exposed `remark` (singular); the UI reads `remarks`.
// Keep both in sync so neither legacy import nor new writes lose the value.
if ($db->hasColumn('results', 'remark') && $db->hasColumn('results', 'remarks')) {
    $db->query("UPDATE results SET remarks = remark WHERE (remarks IS NULL OR remarks = '') AND remark IS NOT NULL AND remark <> ''");
    $db->execute();
}

/* -------------------------------------------------------------------------
 * 4. Backfill: give every already-billed learner a ledger uuid where missing
 * ---------------------------------------------------------------------- */
if ($db->hasColumn('student_fees_ledger', 'uuid')) {
    $db->query("UPDATE student_fees_ledger SET uuid = UUID() WHERE uuid IS NULL OR uuid = ''");
    $db->execute();
}
if ($db->hasColumn('fee_payments', 'uuid')) {
    $db->query("UPDATE fee_payments SET uuid = UUID() WHERE uuid IS NULL OR uuid = ''");
    $db->execute();
}
if ($db->hasColumn('fee_structures', 'uuid')) {
    $db->query("UPDATE fee_structures SET uuid = UUID() WHERE uuid IS NULL OR uuid = ''");
    $db->execute();
}

/* -------------------------------------------------------------------------
 * 5. Recalculate ledger balances so amount_paid / balance agree with payments
 * ---------------------------------------------------------------------- */
$db->query("SELECT id, total_due FROM student_fees_ledger");
foreach (($db->resultSet() ?: []) as $row) {
    $db->query("SELECT COALESCE(SUM(amount), 0) AS paid FROM fee_payments WHERE ledger_id = :lid");
    $db->bind(':lid', $row->id);
    $paid = (float) ($db->single()->paid ?? 0);
    $due = (float) $row->total_due;
    $balance = max(0, $due - $paid);
    $status = $paid <= 0 ? 'Unpaid' : ($balance <= 0 ? 'Paid' : 'Partial');

    $db->query("UPDATE student_fees_ledger SET amount_paid = :paid, balance = :bal, status = :stat WHERE id = :id");
    $db->bind(':paid', $paid);
    $db->bind(':bal', $balance);
    $db->bind(':stat', $status);
    $db->bind(':id', $row->id);
    $db->execute();
}

echo "Finance module tables, result columns and ledger balances synchronized.\n";
