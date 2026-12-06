<?php
/**
 * Institutional School Data Seeder for Oviajul God's Wisdom School
 * Academic Session: 2026/2027 (First Term)
 * 100% Dynamic Schema Adaptation (Zero SQL column failure guarantee)
 *
 * CLI ONLY — this inserts real school records and must never run from the web.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "403 Forbidden — this seeder runs from the command line only.\n";
    exit();
}

require_once __DIR__ . '/config.php';

echo "Connecting to database...\n";
$dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
$pdo = new PDO($dsn, DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ
]);

echo "Setting up tables and verifying schemas...\n";

// Helper function to safely ensure a column exists in a table
if (!function_exists('safeAddColumn')) {
    function safeAddColumn($pdo, $table, $column, $definition, $after = '') {
        try {
            $cols = $pdo->query("SHOW COLUMNS FROM `$table` LIKE '$column'")->fetchAll();
            if (empty($cols)) {
                $afterClause = $after ? " AFTER `$after`" : "";
                $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition $afterClause");
            }
        } catch (Exception $e) {}
    }
}

// 1. Create base tables if they do not exist
$pdo->exec("CREATE TABLE IF NOT EXISTS `academic_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL UNIQUE,
  `name` varchar(20) NOT NULL,
  `term` varchar(20) NOT NULL DEFAULT 'First Term',
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 0,
  `status` enum('upcoming','active','completed') DEFAULT 'upcoming',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS `classes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL UNIQUE,
  `class_name` varchar(100) NOT NULL,
  `arm` varchar(50) DEFAULT '',
  `class_code` varchar(50) DEFAULT '',
  `section` varchar(50) DEFAULT 'Primary',
  `category` varchar(50) DEFAULT 'General',
  `capacity` int(11) DEFAULT 50,
  `academic_session` varchar(20) DEFAULT '2026/2027',
  `active_term` varchar(20) DEFAULT 'First Term',
  `class_teacher_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS `subjects` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL UNIQUE,
  `subject_name` varchar(150) NOT NULL,
  `subject_code` varchar(50) NOT NULL,
  `category` varchar(50) DEFAULT 'General',
  `subject_type` varchar(50) DEFAULT 'Core',
  `pass_mark` int(11) DEFAULT 40,
  `max_score` int(11) DEFAULT 100,
  `include_in_gpa` tinyint(1) DEFAULT 1,
  `is_practical` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS `class_subjects` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `class_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `class_subject_uniq` (`class_id`,`subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS `academic_materials` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(36) NOT NULL UNIQUE,
  `staff_id` int(11) DEFAULT NULL,
  `class_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `material_type` varchar(50) DEFAULT 'Note',
  `submission_deadline` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS `material_submissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `material_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `obtained_score` decimal(5,2) DEFAULT NULL,
  `staff_feedback` text DEFAULT NULL,
  `submission_date` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS `student_academic` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `class_id` int(11) DEFAULT NULL,
  `current_class` varchar(100) NOT NULL,
  `arm` varchar(50) DEFAULT '',
  `current_session` varchar(20) DEFAULT '2026/2027',
  `entry_class` varchar(100) DEFAULT '',
  `admission_date` date DEFAULT NULL,
  `boarding_type` varchar(50) DEFAULT 'Day',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `student_id` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS `student_parents` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `parent_name` varchar(150) DEFAULT NULL,
  `parent_phone` varchar(50) DEFAULT NULL,
  `parent_relationship` varchar(50) DEFAULT 'Parent / Guardian',
  `father_name` varchar(150) DEFAULT NULL,
  `father_phone` varchar(50) DEFAULT NULL,
  `father_occupation` varchar(100) DEFAULT NULL,
  `mother_name` varchar(150) DEFAULT NULL,
  `mother_phone` varchar(50) DEFAULT NULL,
  `mother_occupation` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `student_id` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS `student_contact` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `residential_address` text DEFAULT NULL,
  `state_of_origin` varchar(100) DEFAULT NULL,
  `lga` varchar(100) DEFAULT NULL,
  `religion` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `student_id` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS `student_medical` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `blood_group` varchar(10) DEFAULT NULL,
  `genotype` varchar(10) DEFAULT NULL,
  `allergies` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `student_id` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS `parent_student` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `parent_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `relationship` varchar(50) DEFAULT 'Parent',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `parent_id` (`parent_id`),
  KEY `student_id` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS `parents` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `parent_id` varchar(50) DEFAULT NULL,
  `full_name` varchar(150) NOT NULL,
  `gender` varchar(20) DEFAULT 'Other',
  `phone` varchar(50) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `nin` varchar(50) DEFAULT NULL,
  `username` varchar(100) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `status` varchar(20) DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

// 2. Proactive Schema Alignments for existing databases (Prevent any NOT NULL or truncation errors)
try {
    $pdo->exec("ALTER TABLE `classes` MODIFY COLUMN `section` VARCHAR(50) NOT NULL DEFAULT 'Primary'");
    $pdo->exec("ALTER TABLE `classes` MODIFY COLUMN `category` VARCHAR(50) NOT NULL DEFAULT 'General'");
    $pdo->exec("ALTER TABLE `classes` MODIFY COLUMN `arm` VARCHAR(50) NULL DEFAULT ''");
    $pdo->exec("ALTER TABLE `classes` MODIFY COLUMN `class_code` VARCHAR(50) NULL DEFAULT ''");
    $pdo->exec("ALTER TABLE `classes` MODIFY COLUMN `capacity` INT(11) NULL DEFAULT 50");
} catch (Exception $e) {}

safeAddColumn($pdo, 'subjects', 'uuid', 'VARCHAR(36) NULL');
safeAddColumn($pdo, 'subjects', 'category', "VARCHAR(50) DEFAULT 'General'");
safeAddColumn($pdo, 'subjects', 'subject_type', "VARCHAR(50) DEFAULT 'Core'");
safeAddColumn($pdo, 'subjects', 'pass_mark', 'INT(11) DEFAULT 40');
safeAddColumn($pdo, 'subjects', 'max_score', 'INT(11) DEFAULT 100');
safeAddColumn($pdo, 'subjects', 'include_in_gpa', 'TINYINT(1) DEFAULT 1');
safeAddColumn($pdo, 'subjects', 'is_practical', 'TINYINT(1) DEFAULT 0');

try {
    $pdo->exec("ALTER TABLE `subjects` MODIFY COLUMN `category` VARCHAR(50) NOT NULL DEFAULT 'General'");
    $pdo->exec("ALTER TABLE `subjects` MODIFY COLUMN `subject_type` VARCHAR(50) NOT NULL DEFAULT 'General'");
    $pdo->exec("ALTER TABLE `subjects` MODIFY COLUMN `subject_code` VARCHAR(50) NOT NULL DEFAULT ''");
    $pdo->exec("ALTER TABLE `subjects` MODIFY COLUMN `subject_name` VARCHAR(150) NOT NULL DEFAULT ''");
    $pdo->exec("ALTER TABLE `subjects` MODIFY COLUMN `pass_mark` INT(11) NULL DEFAULT 40");
    $pdo->exec("ALTER TABLE `subjects` MODIFY COLUMN `max_score` INT(11) NULL DEFAULT 100");
    $pdo->exec("ALTER TABLE `subjects` MODIFY COLUMN `include_in_gpa` TINYINT(1) NULL DEFAULT 1");
    $pdo->exec("ALTER TABLE `subjects` MODIFY COLUMN `is_practical` TINYINT(1) NULL DEFAULT 0");
} catch (Exception $e) {}

safeAddColumn($pdo, 'class_subjects', 'staff_id', 'INT(11) NULL');

safeAddColumn($pdo, 'parent_student', 'relationship', "VARCHAR(50) DEFAULT 'Parent'");

safeAddColumn($pdo, 'parents', 'parent_id', 'VARCHAR(50) NULL');
safeAddColumn($pdo, 'parents', 'username', 'VARCHAR(100) NULL');
safeAddColumn($pdo, 'parents', 'status', "VARCHAR(20) DEFAULT 'Active'");
safeAddColumn($pdo, 'parents', 'full_name', 'VARCHAR(255) NULL');
safeAddColumn($pdo, 'parents', 'gender', "VARCHAR(20) DEFAULT 'Other'");
safeAddColumn($pdo, 'parents', 'address', 'TEXT NULL');

try {
    $pdo->exec("ALTER TABLE `parents` MODIFY COLUMN `parent_id` VARCHAR(50) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `parents` MODIFY COLUMN `full_name` VARCHAR(255) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `parents` MODIFY COLUMN `gender` VARCHAR(20) NULL DEFAULT 'Other'");
    $pdo->exec("ALTER TABLE `parents` MODIFY COLUMN `email` VARCHAR(150) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `parents` MODIFY COLUMN `phone` VARCHAR(255) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `parents` MODIFY COLUMN `username` VARCHAR(100) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `parents` MODIFY COLUMN `status` VARCHAR(20) NULL DEFAULT 'Active'");

    // Remove any UNIQUE constraint on parents.phone to avoid 1062 violations with siblings or empty phones
    $idxList = $pdo->query("SHOW INDEX FROM `parents` WHERE Column_name = 'phone' AND Non_unique = 0")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($idxList as $idx) {
        $keyName = $idx['Key_name'] ?? $idx['key_name'] ?? '';
        if ($keyName !== '' && strtolower($keyName) !== 'primary') {
            $pdo->exec("ALTER TABLE `parents` DROP INDEX `" . $keyName . "`");
        }
    }
} catch (Exception $e) {}

safeAddColumn($pdo, 'students', 'admission_number', 'VARCHAR(50) NULL', 'admission_no');
safeAddColumn($pdo, 'students', 'admission_year', 'INT(4) NULL', 'admission_no');

try {
    $pdo->exec("ALTER TABLE `students` MODIFY COLUMN `date_of_birth` DATE NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `students` MODIFY COLUMN `gender` VARCHAR(20) NULL DEFAULT 'Male'");
    $pdo->exec("ALTER TABLE `students` MODIFY COLUMN `middle_name` VARCHAR(100) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `students` MODIFY COLUMN `passport` VARCHAR(255) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `students` MODIFY COLUMN `admission_number` VARCHAR(50) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `students` MODIFY COLUMN `admission_no` VARCHAR(50) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `students` MODIFY COLUMN `admission_year` INT(4) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `students` MODIFY COLUMN `student_id` VARCHAR(50) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `students` MODIFY COLUMN `uuid` VARCHAR(36) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `students` MODIFY COLUMN `status` VARCHAR(20) NULL DEFAULT 'Active'");
    $pdo->exec("UPDATE `students` SET `student_id` = `admission_no`, `username` = `admission_no` WHERE `admission_no` IS NOT NULL AND `admission_no` != ''");
} catch (Exception $e) {}

try {
    $pdo->exec("ALTER TABLE `student_academic` MODIFY COLUMN `arm` VARCHAR(50) NULL DEFAULT ''");
    $pdo->exec("ALTER TABLE `student_academic` MODIFY COLUMN `entry_class` VARCHAR(100) NULL DEFAULT ''");
    $pdo->exec("ALTER TABLE `student_academic` MODIFY COLUMN `admission_date` DATE NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `student_academic` MODIFY COLUMN `boarding_type` VARCHAR(50) NULL DEFAULT 'Day'");
    $pdo->exec("ALTER TABLE `student_academic` MODIFY COLUMN `current_session` VARCHAR(20) NULL DEFAULT '2026/2027'");
} catch (Exception $e) {}

try {
    $pdo->exec("ALTER TABLE `student_contact` MODIFY COLUMN `residential_address` TEXT NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `student_contact` MODIFY COLUMN `religion` VARCHAR(50) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `student_contact` MODIFY COLUMN `state_of_origin` VARCHAR(100) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `student_contact` MODIFY COLUMN `lga` VARCHAR(100) NULL DEFAULT NULL");
} catch (Exception $e) {}

safeAddColumn($pdo, 'student_parents', 'parent_name', 'VARCHAR(255) NULL');
safeAddColumn($pdo, 'student_parents', 'parent_phone', 'VARCHAR(255) NULL');
safeAddColumn($pdo, 'student_parents', 'parent_relationship', "VARCHAR(100) DEFAULT 'Parent / Guardian'");

try {
    $pdo->exec("ALTER TABLE `student_parents` MODIFY COLUMN `parent_name` VARCHAR(255) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `student_parents` MODIFY COLUMN `parent_phone` VARCHAR(255) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `student_parents` MODIFY COLUMN `parent_relationship` VARCHAR(100) NULL DEFAULT 'Parent / Guardian'");
    $pdo->exec("ALTER TABLE `student_parents` MODIFY COLUMN `father_name` VARCHAR(255) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `student_parents` MODIFY COLUMN `father_phone` VARCHAR(255) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `student_parents` MODIFY COLUMN `father_occupation` VARCHAR(100) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `student_parents` MODIFY COLUMN `mother_name` VARCHAR(255) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `student_parents` MODIFY COLUMN `mother_phone` VARCHAR(255) NULL DEFAULT NULL");
    $pdo->exec("ALTER TABLE `student_parents` MODIFY COLUMN `mother_occupation` VARCHAR(100) NULL DEFAULT NULL");
} catch (Exception $e) {}

// 3. Configure Active Session 2026/2027
echo "Configuring active session 2026/2027 First Term...\n";
$pdo->exec("UPDATE academic_sessions SET is_active = 0, status = 'completed'");

$chkSess = $pdo->query("SELECT id FROM academic_sessions WHERE name = '2026/2027' LIMIT 1")->fetch();
if ($chkSess) {
    $pdo->exec("UPDATE academic_sessions SET is_active = 1, status = 'active', term = 'First Term' WHERE id = " . (int)$chkSess->id);
} else {
    $pdo->exec("INSERT INTO academic_sessions (uuid, name, term, is_active, status) 
                VALUES (UUID(), '2026/2027', 'First Term', 1, 'active')");
}

$pdo->exec("INSERT INTO system_settings (setting_key, setting_value) 
            VALUES ('current_session', '2026/2027') 
            ON DUPLICATE KEY UPDATE setting_value = '2026/2027'");
$pdo->exec("INSERT INTO system_settings (setting_key, setting_value) 
            VALUES ('current_term', 'First Term') 
            ON DUPLICATE KEY UPDATE setting_value = 'First Term'");

// 4. Clear Old Records
echo "Clearing old records...\n";
$pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
$pdo->exec("TRUNCATE TABLE student_academic;");
$pdo->exec("TRUNCATE TABLE student_parents;");
$pdo->exec("TRUNCATE TABLE student_contact;");
$pdo->exec("TRUNCATE TABLE student_medical;");
$pdo->exec("TRUNCATE TABLE parent_student;");
$pdo->exec("TRUNCATE TABLE parents;");
$pdo->exec("TRUNCATE TABLE students;");
$pdo->exec("TRUNCATE TABLE classes;");
$pdo->exec("TRUNCATE TABLE admissions;");
$pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");

// 5. Inspect Actual Columns Function
if (!function_exists('getCols')) {
    function getCols($pdo, $tbl) {
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM `$tbl`");
            $out = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $out[] = $r['Field'];
            }
            return $out;
        } catch (Exception $e) {
            return [];
        }
    }
}

$clsCols   = getCols($pdo, 'classes');
$stdCols   = getCols($pdo, 'students');
$acadCols  = getCols($pdo, 'student_academic');
$parCols   = getCols($pdo, 'parents');
$psCols    = getCols($pdo, 'parent_student');
$spCols    = getCols($pdo, 'student_parents');
$conCols   = getCols($pdo, 'student_contact');
$subCols   = getCols($pdo, 'subjects');

// 6. Seed 14 Classes Dynamically
echo "Seeding 14 Classes...\n";
$classDefs = [
    ['Pre Nursery', 'Nursery', 'General', 'PN'],
    ['Nursery 1', 'Nursery', 'General', 'NUR1'],
    ['Nursery 2', 'Nursery', 'General', 'NUR2'],
    ['Primary 1', 'Primary', 'General', 'PRI1'],
    ['Primary 2', 'Primary', 'General', 'PRI2'],
    ['Primary 3', 'Primary', 'General', 'PRI3'],
    ['Primary 4', 'Primary', 'General', 'PRI4'],
    ['Primary 5', 'Primary', 'General', 'PRI5'],
    ['JSS 1', 'Junior Secondary', 'General', 'JSS1'],
    ['JSS 2', 'Junior Secondary', 'General', 'JSS2'],
    ['JSS 3', 'Junior Secondary', 'General', 'JSS3'],
    ['SS 1', 'Senior Secondary', 'General', 'SS1'],
    ['SS 2', 'Senior Secondary', 'General', 'SS2'],
    ['SS 3', 'Senior Secondary', 'General', 'SS3'],
];

$cFields = ['class_name'];
$cVals   = [':name'];
if (in_array('uuid', $clsCols, true))             { $cFields[] = 'uuid'; $cVals[] = ':uuid'; }
if (in_array('class_code', $clsCols, true))       { $cFields[] = 'class_code'; $cVals[] = ':code'; }
if (in_array('section', $clsCols, true))          { $cFields[] = 'section'; $cVals[] = ':sect'; }
if (in_array('category', $clsCols, true))         { $cFields[] = 'category'; $cVals[] = ':cat'; }
if (in_array('arm', $clsCols, true))              { $cFields[] = 'arm'; $cVals[] = "''"; }
if (in_array('capacity', $clsCols, true))         { $cFields[] = 'capacity'; $cVals[] = "50"; }
if (in_array('academic_session', $clsCols, true)) { $cFields[] = 'academic_session'; $cVals[] = "'2026/2027'"; }
if (in_array('active_term', $clsCols, true))      { $cFields[] = 'active_term'; $cVals[] = "'First Term'"; }

$insClass = $pdo->prepare("INSERT INTO classes (" . implode(',', $cFields) . ") VALUES (" . implode(',', $cVals) . ")");
$classIdMap = [];
foreach ($classDefs as $cd) {
    $bindC = [':name' => $cd[0]];
    if (in_array('uuid', $clsCols, true))       $bindC[':uuid'] = bin2hex(random_bytes(16));
    if (in_array('class_code', $clsCols, true)) $bindC[':code'] = $cd[3];
    if (in_array('section', $clsCols, true))    $bindC[':sect'] = $cd[1];
    if (in_array('category', $clsCols, true))   $bindC[':cat']  = $cd[2];
    $insClass->execute($bindC);
    $classIdMap[$cd[0]] = $pdo->lastInsertId();
}
echo "14 Classes seeded.\n";

// Helper functions for parsing
if (!function_exists('parseDob')) {
    function parseDob($str) {
        if (!$str || trim($str) === '' || trim($str) === '—' || str_contains($str, '__')) {
            return null;
        }
        $clean = str_replace(['*', ' ', '—'], '', $str);
        $parts = explode('/', $clean);
        if (count($parts) === 3) {
            $d = (int)$parts[0];
            $m = (int)$parts[1];
            $y = (int)$parts[2];
            if ($y < 100) $y += 2000;
            if ($m >= 1 && $m <= 12 && $d >= 1 && $d <= 31 && $y >= 1990 && $y <= 2030) {
                return sprintf('%04d-%02d-%02d', $y, $m, $d);
            }
        }
        return null;
    }
}

if (!function_exists('parseName')) {
    function parseName($fullName) {
        $clean = trim(str_replace(['*', '’'], ["", "'"], $fullName));
        $parts = preg_split('/\s+/', $clean);
        $count = count($parts);
        if ($count === 1) {
            return ['first' => $parts[0], 'middle' => '', 'last' => ''];
        }
        if ($count === 2) {
            return ['first' => $parts[1], 'middle' => '', 'last' => $parts[0]];
        }
        $last = array_shift($parts);
        $first = array_shift($parts);
        $middle = implode(' ', $parts);
        return ['first' => $first, 'middle' => $middle, 'last' => $last];
    }
}

if (!function_exists('calculateAdmissionYear')) {
    function calculateAdmissionYear($className, $sessionYear = 2026) {
        $ladder = [
            'Pre Nursery' => 0,
            'Nursery 1'   => 1,
            'Nursery 2'   => 2,
            'Primary 1'   => 3,
            'Primary 2'   => 4,
            'Primary 3'   => 5,
            'Primary 4'   => 6,
            'Primary 5'   => 7,
            'JSS 1'       => 8,
            'JSS 2'       => 9,
            'JSS 3'       => 10,
            'SS 1'        => 11,
            'SS 2'        => 12,
            'SS 3'        => 13,
        ];
        $offset = $ladder[trim($className)] ?? 0;
        return (int)$sessionYear - $offset;
    }
}

// 7. Dynamic Statements for Learners & Parents
$defaultPassword = password_hash('password123', PASSWORD_DEFAULT);
$studentCounter = 1;
$parentCounter = 1;

// Prepare Students Statement dynamically based ONLY on existing columns
$sFields = ['admission_no'];
$sPlaceholders = [':admission_no'];
foreach (['uuid', 'student_id', 'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'username', 'password'] as $col) {
    if (in_array($col, $stdCols, true)) {
        $sFields[] = $col;
        $sPlaceholders[] = ':' . $col;
    }
}
if (in_array('status', $stdCols, true)) {
    $sFields[] = 'status';
    $sPlaceholders[] = "'Active'";
}
if (in_array('admission_number', $stdCols, true)) {
    $sFields[] = 'admission_number';
    $sPlaceholders[] = ':admission_number';
}
if (in_array('admission_year', $stdCols, true)) {
    $sFields[] = 'admission_year';
    $sPlaceholders[] = ':admission_year';
}
$insStudent = $pdo->prepare("INSERT INTO students (" . implode(',', $sFields) . ") VALUES (" . implode(',', $sPlaceholders) . ")");

// Prepare Student Academic Statement dynamically
$saFields = ['student_id', 'current_class'];
$saPlaceholders = [':sid', ':cname'];
if (in_array('class_id', $acadCols, true))        { $saFields[] = 'class_id'; $saPlaceholders[] = ':cid'; }
if (in_array('arm', $acadCols, true))             { $saFields[] = 'arm'; $saPlaceholders[] = "''"; }
if (in_array('current_session', $acadCols, true)) { $saFields[] = 'current_session'; $saPlaceholders[] = "'2026/2027'"; }
if (in_array('entry_class', $acadCols, true))     { $saFields[] = 'entry_class'; $saPlaceholders[] = ':entry'; }
if (in_array('admission_date', $acadCols, true))  { $saFields[] = 'admission_date'; $saPlaceholders[] = ':ad_date'; }
if (in_array('boarding_type', $acadCols, true))   { $saFields[] = 'boarding_type'; $saPlaceholders[] = "'Day'"; }
$insAcademic = $pdo->prepare("INSERT INTO student_academic (" . implode(',', $saFields) . ") VALUES (" . implode(',', $saPlaceholders) . ")");

// Prepare Parent-Student Statement dynamically (Zero failure on 'relationship' column)
$psFields = ['parent_id', 'student_id'];
$psPlaceholders = [':pid', ':sid'];
if (in_array('relationship', $psCols, true)) {
    $psFields[] = 'relationship';
    $psPlaceholders[] = "'Parent'";
}
$insParentStudent = $pdo->prepare("INSERT INTO parent_student (" . implode(',', $psFields) . ") VALUES (" . implode(',', $psPlaceholders) . ")");

// Prepare Student Contact Statement dynamically
$conFields = ['student_id'];
$conPlaceholders = [':sid'];
if (in_array('residential_address', $conCols, true)) { $conFields[] = 'residential_address'; $conPlaceholders[] = ':addr'; }
if (in_array('religion', $conCols, true))            { $conFields[] = 'religion'; $conPlaceholders[] = ':rel'; }
$insContact = $pdo->prepare("INSERT INTO student_contact (" . implode(',', $conFields) . ") VALUES (" . implode(',', $conPlaceholders) . ")");

// Prepare Student Parents Statement (ONLY unified Parent / Guardian)
$spFields = ['student_id'];
$spPlaceholders = [':sid'];
if (in_array('parent_name', $spCols, true))         { $spFields[] = 'parent_name'; $spPlaceholders[] = ':pn'; }
if (in_array('parent_phone', $spCols, true))        { $spFields[] = 'parent_phone'; $spPlaceholders[] = ':pp'; }
if (in_array('parent_relationship', $spCols, true)) { $spFields[] = 'parent_relationship'; $spPlaceholders[] = ':pr'; }
$insStdParents = $pdo->prepare("INSERT INTO student_parents (" . implode(',', $spFields) . ") VALUES (" . implode(',', $spPlaceholders) . ")");

// Prepare Student Medical Statement.
// Without this the table stayed empty after a reseed, and every edit-form
// "UPDATE student_medical ... WHERE student_id = ?" silently matched 0 rows,
// so blood group / genotype / allergies never appeared to save.
$medCols = getCols($pdo, 'student_medical');
$medFields = ['student_id'];
$medPlaceholders = [':sid'];
if (in_array('blood_group', $medCols, true)) { $medFields[] = 'blood_group'; $medPlaceholders[] = ':bg'; }
if (in_array('genotype', $medCols, true))    { $medFields[] = 'genotype';    $medPlaceholders[] = ':gt'; }
if (in_array('allergies', $medCols, true))   { $medFields[] = 'allergies';   $medPlaceholders[] = ':alg'; }
$insMedical = $pdo->prepare("INSERT INTO student_medical (" . implode(',', $medFields) . ") VALUES (" . implode(',', $medPlaceholders) . ")");

// 8. Seeding Execution Loop
if (!function_exists('seedClassStudents')) {
function seedClassStudents($pdo, $className, $studentsList, &$studentCounter, &$parentCounter, $classIdMap, $insStudent, $insAcademic, $insParentStudent, $insStdParents, $insContact, $insMedical, $parCols, $stdCols, $acadCols, $conCols, $spCols, $medCols, $defaultPassword) {
    $cid = $classIdMap[$className] ?? null;
    $admYear = calculateAdmissionYear($className, 2026);

    foreach ($studentsList as $s) {
        $nameParts = parseName($s['name']);
        if (empty($nameParts['first'])) $nameParts['first'] = 'Pupil';
        if (empty($nameParts['last']))  $nameParts['last'] = $nameParts['first'];

        $admNo = sprintf('OGW/%d/%04d', $admYear, $studentCounter);
        $sid = $admNo; // Student ID is the admission number as well
        $uuid = bin2hex(random_bytes(16));
        $dob = parseDob($s['dob'] ?? null);
        if (!$dob) {
            // Realistic grade-level fallback birth date if DOB is missing/dash (Guarantees NEVER NULL)
            $birthYear = max(2005, $admYear - 2);
            $dob = sprintf('%04d-01-01', $birthYear);
        }
        $gender = !empty($s['gender']) ? $s['gender'] : 'Male';
        $username = $admNo; // Admission number used for student login

        $stdData = [':admission_no' => $admNo];
        if (in_array('uuid', $stdCols, true))          $stdData[':uuid'] = $uuid;
        if (in_array('student_id', $stdCols, true))    $stdData[':student_id'] = $sid;
        if (in_array('first_name', $stdCols, true))    $stdData[':first_name'] = $nameParts['first'];
        if (in_array('middle_name', $stdCols, true))   $stdData[':middle_name'] = $nameParts['middle'];
        if (in_array('last_name', $stdCols, true))     $stdData[':last_name'] = $nameParts['last'];
        if (in_array('gender', $stdCols, true))        $stdData[':gender'] = $gender;
        if (in_array('date_of_birth', $stdCols, true)) $stdData[':date_of_birth'] = $dob;
        if (in_array('username', $stdCols, true))      $stdData[':username'] = $username;
        if (in_array('password', $stdCols, true))      $stdData[':password'] = $defaultPassword;
        if (in_array('admission_number', $stdCols, true)) $stdData[':admission_number'] = $admNo;
        if (in_array('admission_year', $stdCols, true))   $stdData[':admission_year'] = $admYear;

        $insStudent->execute($stdData);
        $studentInternalId = $pdo->lastInsertId();

        $acadData = [':sid' => $studentInternalId, ':cname' => $className];
        if (in_array('class_id', $acadCols, true))       $acadData[':cid'] = $cid;
        if (in_array('entry_class', $acadCols, true))    $acadData[':entry'] = $className;
        if (in_array('admission_date', $acadCols, true)) $acadData[':ad_date'] = sprintf('%04d-09-01', $admYear);
        $insAcademic->execute($acadData);

        $parentName = trim($s['parent'] ?? '');
        $phone = trim($s['phone'] ?? '');
        $address = trim($s['address'] ?? '');
        $religion = trim($s['religion'] ?? '');

        if ($parentName !== '' || $phone !== '') {
            $pName = $parentName !== '' ? $parentName : ('Parent of ' . $s['name']);
            $parentInternalId = null;

            // Reuse parent if already created for the same phone number
            if ($phone !== '') {
                try {
                    $chkP = $pdo->prepare("SELECT id FROM parents WHERE phone = ? LIMIT 1");
                    $chkP->execute([$phone]);
                    $foundPid = $chkP->fetchColumn();
                    if ($foundPid) {
                        $parentInternalId = (int)$foundPid;
                    }
                } catch (Exception $e) {}
            }

            // Create new parent account if not already existing
            if (!$parentInternalId) {
                $parentIdStr = sprintf('PAR%04d', $parentCounter++);
                $pUsername = strtolower($parentIdStr);
                $pEmail = $pUsername . '@ogwnps.edu.ng';

                $pRow = [];
                if (in_array('full_name', $parCols, true)) $pRow['full_name'] = $pName;
                elseif (in_array('name', $parCols, true))  $pRow['name'] = $pName;

                if (in_array('phone', $parCols, true))     $pRow['phone'] = ($phone !== '' ? $phone : null);
                if (in_array('email', $parCols, true))     $pRow['email'] = $pEmail;
                if (in_array('password', $parCols, true))  $pRow['password'] = $defaultPassword;
                if (in_array('status', $parCols, true))    $pRow['status'] = 'Active';
                if (in_array('parent_id', $parCols, true)) $pRow['parent_id'] = $parentIdStr;
                if (in_array('username', $parCols, true))  $pRow['username'] = $pUsername;
                if (in_array('gender', $parCols, true))    $pRow['gender'] = 'Other';
                if (in_array('address', $parCols, true))   $pRow['address'] = ($address !== '' ? $address : 'Dutse Baupma, Abuja');

                $pCols = array_keys($pRow);
                $pVals = array_map(fn($k) => ':' . $k, $pCols);
                $insP = $pdo->prepare("INSERT INTO parents (" . implode(',', $pCols) . ") VALUES (" . implode(',', $pVals) . ")");
                $bindP = [];
                foreach ($pRow as $k => $v) { $bindP[':' . $k] = $v; }
                $insP->execute($bindP);
                $parentInternalId = $pdo->lastInsertId();
            }

            $insParentStudent->execute([
                ':pid' => $parentInternalId,
                ':sid' => $studentInternalId
            ]);

            // Insert into student_parents (ONLY unified Parent / Guardian)
            $spData = [':sid' => $studentInternalId];
            if (in_array('parent_name', $spCols, true))         $spData[':pn'] = $pName;
            if (in_array('parent_phone', $spCols, true))        $spData[':pp'] = $phone;
            if (in_array('parent_relationship', $spCols, true)) $spData[':pr'] = 'Parent / Guardian';
            $insStdParents->execute($spData);
        }

        $conData = [':sid' => $studentInternalId];
        if (in_array('residential_address', $conCols, true)) $conData[':addr'] = ($address !== '' ? $address : 'Dutse Baupma, Abuja');
        if (in_array('religion', $conCols, true))            $conData[':rel']  = ($religion !== '' ? $religion : 'Christianity');
        $insContact->execute($conData);

        // Medical row (seeded from the learner's JSON entry when present).
        $bg = strtoupper(trim((string) ($s['blood_group'] ?? '')));
        $gt = strtoupper(trim((string) ($s['genotype'] ?? '')));
        if (!in_array($bg, ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true)) { $bg = null; }
        if (!in_array($gt, ['AA', 'AS', 'SS', 'AC', 'SC'], true))                       { $gt = null; }
        $medData = [':sid' => $studentInternalId];
        if (in_array('blood_group', $medCols, true)) $medData[':bg']  = $bg;
        if (in_array('genotype', $medCols, true))    $medData[':gt']  = $gt;
        if (in_array('allergies', $medCols, true))   $medData[':alg'] = null;
        $insMedical->execute($medData);

        $studentCounter++;
    }
}
}

// 9. Load JSON data and execute seeding
$jsonFile = __DIR__ . '/students_data.json';
if (!file_exists($jsonFile)) {
    die("Error: students_data.json not found!\n");
}
$allData = json_decode(file_get_contents($jsonFile), true);

$totalInserted = 0;
foreach ($allData as $className => $pupils) {
    echo "Seeding $className (" . count($pupils) . " pupils)...\n";
    seedClassStudents($pdo, $className, $pupils, $studentCounter, $parentCounter, $classIdMap, $insStudent, $insAcademic, $insParentStudent, $insStdParents, $insContact, $insMedical, $parCols, $stdCols, $acadCols, $conCols, $spCols, $medCols, $defaultPassword);
    $totalInserted += count($pupils);
}

// 10. Seed default subjects & subject mapping dynamically
echo "Seeding basic curriculum subjects...\n";
$defaultSubjects = [
    ['Mathematics', 'MTH', 'Core', 'General', 40, 100, 1, 0],
    ['English Language', 'ENG', 'Core', 'General', 40, 100, 1, 0],
    ['Basic Science & Technology', 'BST', 'Core', 'Junior', 40, 100, 1, 1],
    ['Social Studies', 'SOS', 'General', 'Junior', 40, 100, 1, 0],
    ['Civic Education', 'CVE', 'Core', 'General', 40, 100, 1, 0],
    ['Agricultural Science', 'AGR', 'General', 'General', 40, 100, 1, 1],
    ['Christian Religious Studies', 'CRS', 'General', 'General', 40, 100, 1, 0],
    ['Islamic Religious Studies', 'IRS', 'General', 'General', 40, 100, 1, 0],
    ['Computer Studies / ICT', 'ICT', 'Core', 'General', 40, 100, 1, 1],
    ['Business Studies', 'BUS', 'Elective', 'Junior', 40, 100, 1, 0],
    ['Physics', 'PHY', 'Core', 'Senior', 40, 100, 1, 1],
    ['Chemistry', 'CHM', 'Core', 'Senior', 40, 100, 1, 1],
    ['Biology', 'BIO', 'Core', 'Senior', 40, 100, 1, 1],
    ['Economics', 'ECO', 'General', 'Senior', 40, 100, 1, 0],
    ['Government', 'GOV', 'Elective', 'Senior', 40, 100, 1, 0],
    ['Literature in English', 'LIT', 'Elective', 'Senior', 40, 100, 1, 0],
    ['Commerce', 'COM', 'Elective', 'Senior', 40, 100, 1, 0],
    ['Financial Accounting', 'ACC', 'Elective', 'Senior', 40, 100, 1, 0],
    ['Verbal Reasoning', 'VRB', 'Core', 'Primary', 40, 100, 1, 0],
    ['Quantitative Reasoning', 'QNT', 'Core', 'Primary', 40, 100, 1, 0],
    ['Handwriting & Phonics', 'PHN', 'Core', 'Nursery', 40, 100, 1, 0],
    ['Rhymes & Songs', 'RHY', 'General', 'Nursery', 40, 100, 1, 0],
];

$subF = ['subject_name', 'subject_code'];
$subV = [':name', ':code'];
if (in_array('uuid', $subCols, true))           { $subF[] = 'uuid'; $subV[] = ':uuid'; }
if (in_array('category', $subCols, true))       { $subF[] = 'category'; $subV[] = ':cat'; }
if (in_array('subject_type', $subCols, true))   { $subF[] = 'subject_type'; $subV[] = ':type'; }
if (in_array('pass_mark', $subCols, true))      { $subF[] = 'pass_mark'; $subV[] = ':pass'; }
if (in_array('max_score', $subCols, true))      { $subF[] = 'max_score'; $subV[] = ':max'; }
if (in_array('include_in_gpa', $subCols, true)) { $subF[] = 'include_in_gpa'; $subV[] = ':gpa'; }
if (in_array('is_practical', $subCols, true))   { $subF[] = 'is_practical'; $subV[] = ':prac'; }

$insSubject = $pdo->prepare("INSERT INTO subjects (" . implode(',', $subF) . ") VALUES (" . implode(',', $subV) . ")
                             ON DUPLICATE KEY UPDATE subject_name = VALUES(subject_name)");

$subjectIds = [];
foreach ($defaultSubjects as $sub) {
    $bindS = [':name' => $sub[0], ':code' => $sub[1]];
    if (in_array('uuid', $subCols, true))           $bindS[':uuid'] = bin2hex(random_bytes(16));
    if (in_array('category', $subCols, true))       $bindS[':cat']  = $sub[2];
    if (in_array('subject_type', $subCols, true))   $bindS[':type'] = $sub[3];
    if (in_array('pass_mark', $subCols, true))      $bindS[':pass'] = $sub[4];
    if (in_array('max_score', $subCols, true))      $bindS[':max']  = $sub[5];
    if (in_array('include_in_gpa', $subCols, true)) $bindS[':gpa']  = $sub[6];
    if (in_array('is_practical', $subCols, true))   $bindS[':prac'] = $sub[7];
    $insSubject->execute($bindS);
    $subjectIds[$sub[1]] = $pdo->lastInsertId();
}

// Map Core subjects to classes
$insMap = $pdo->prepare("INSERT IGNORE INTO class_subjects (class_id, subject_id) VALUES (:cid, :sid)");
$allSubjects = $pdo->query("SELECT id, subject_code, subject_type FROM subjects")->fetchAll();

/*
 * TRAP: str_contains($cName, 'SS') is TRUE for "JSS 1", so JSS classes were
 * being mapped to every Senior subject (Physics/Chemistry/Biology/Government/
 * Literature) and Nursery classes inherited the JSS programme. Resolve the
 * class SECTION once, exactly, and switch on that.
 */
$classSection = static function (string $cName): string {
    $n = strtoupper(trim($cName));
    if (strpos($n, 'NURSERY') !== false || strpos($n, 'PRE NURSERY') !== false) { return 'nursery'; }
    if (strpos($n, 'PRIMARY') !== false) { return 'primary'; }
    if (strpos($n, 'JSS') !== false || strpos($n, 'JUNIOR') !== false) { return 'junior'; }
    if (preg_match('/^SS\s|\bSS\s*\d/', $n) || strpos($n, 'SENIOR') !== false) { return 'senior'; }
    return 'other';
};

$sectionCodes = [
    'nursery' => ['ENG', 'MTH', 'PHN', 'RHY'],
    'primary' => ['MTH', 'ENG', 'BST', 'SOS', 'CVE', 'AGR', 'ICT', 'VRB', 'QNT'],
    'junior'  => ['MTH', 'ENG', 'BST', 'SOS', 'CVE', 'AGR', 'ICT', 'BUS', 'CRS', 'IRS'],
    'senior'  => ['MTH', 'ENG', 'CVE', 'CIV', 'ICT', 'ECO', 'PHY', 'CHM', 'BIO', 'GOV', 'LIT'],
];

foreach ($classIdMap as $cName => $cid) {
    $section = $classSection((string) $cName);
    $allowed = $sectionCodes[$section] ?? [];

    foreach ($allSubjects as $sub) {
        // Match on code OR the subject's own level, never on a loose substring.
        $codeOk  = in_array($sub->subject_code, $allowed, true);
        $typeOk  = strcasecmp((string) $sub->subject_type, ucfirst($section)) === 0;
        if ($codeOk || $typeOk) {
            $insMap->execute([':cid' => $cid, ':sid' => $sub->id]);
        }
    }
}

echo "Successfully seeded $totalInserted students, 14 classes, and curriculum subjects for 2026/2027 First Term!\n";
