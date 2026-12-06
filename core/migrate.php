<?php
// core/migrate.php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Migrations.php';

// If requested via browser, output HTML shell
$isCli = (php_sapi_name() === 'cli');

/**
 * SECURITY: this script performs DDL (CREATE/ALTER) and seeds data.
 * It must never run for an anonymous web request.
 *
 * Web access is allowed only when EITHER:
 *   1. the request carries a live admin session (normal case), OR
 *   2. the request supplies the one-time deploy key as ?key=...
 *      (set MIGRATE_KEY in .env — used to bootstrap/repair a deployment
 *      when no admin session exists yet).
 *
 * CLI keeps working for deploys.
 */
if (!$isCli) {
    if (session_status() === PHP_SESSION_NONE) { security_session_start(); }

    $authenticated = !empty($_SESSION['admin_id']);

    if (!$authenticated) {
        $expected = defined('MIGRATE_KEY') ? (string) MIGRATE_KEY : (string) env('MIGRATE_KEY', '');
        $supplied = (string) ($_GET['key'] ?? '');
        // Constant-time compare; an empty expected key disables this path entirely.
        $authenticated = $expected !== '' && $supplied !== '' && hash_equals($expected, $supplied);
    }

    if (!$authenticated) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "403 Forbidden — migrations require an authenticated administrator.\n"
           . "Sign in at /manage/login first, or append ?key=<MIGRATE_KEY>.\n"
           . "CLI: php core/migrate.php\n";
        exit();
    }
}

if (!$isCli) {
    header('Content-Type: text/html; charset=utf-8');

    // Resolve brand colors from saved settings so this utility page matches the portal.
    $migPrimary     = '#0b5d1e';
    $migPrimaryDark = '#084715';
    $migGold        = '#FDC801';
    try {
        require_once __DIR__ . '/functions.php';
        $migPrimary = getSetting('portal_primary_color', $migPrimary) ?: $migPrimary;
        $migGold    = getSetting('portal_secondary_color', $migGold) ?: $migGold;
        if (function_exists('adjustBrightness')) {
            $migPrimaryDark = adjustBrightness($migPrimary, -18);
        }
    } catch (Throwable $e) {
        // Fall back to defaults if settings are unavailable during migration.
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Migration & Setup</title>
    <style>
        :root {
            --brand-blue: <?php echo htmlspecialchars($migPrimary, ENT_QUOTES, 'UTF-8'); ?>;
            --brand-blue-dark: <?php echo htmlspecialchars($migPrimaryDark, ENT_QUOTES, 'UTF-8'); ?>;
            --brand-gold: <?php echo htmlspecialchars($migGold, ENT_QUOTES, 'UTF-8'); ?>;
        }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background:var(--brand-blue); color: #fff; padding: 40px 20px; line-height: 1.6; }
        .container { max-width: 800px; margin: 0 auto; background: var(--brand-blue-dark); border: 1px solid rgba(255,255,255,0.1); border-radius: 16px; padding: 32px; box-shadow: 0 20px 40px rgba(0,0,0,0.3); }
        h1 { margin-top: 0; color: var(--brand-gold); font-size: 24px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 16px; }
        .log-item { padding: 10px 14px; margin-bottom: 8px; border-radius: 8px; font-size: 13.5px; display: flex; align-items: center; gap: 10px; }
        .log-success { background: rgba(16, 185, 129, 0.15); border-left: 4px solid #10b981; color: #6ee7b7; }
        .log-info { background: rgba(59, 130, 246, 0.15); border-left: 4px solid #3b82f6; color: #93c5fd; }
        .log-warn { background: rgba(245, 158, 11, 0.15); border-left: 4px solid #f59e0b; color: #fcd34d; }
        .log-err { background: rgba(239, 68, 68, 0.15); border-left: 4px solid #ef4444; color: #fca5a5; }
        .footer { margin-top: 24px; border-top: 1px solid rgba(255,255,255,0.1); padding-top: 16px; display: flex; justify-content: space-between; align-items: center; }
        .btn { display: inline-block; background: var(--brand-gold); color:var(--brand-blue); font-weight: 700; padding: 10px 20px; border-radius: 8px; text-decoration: none; font-size: 14px; }
        .btn:hover { background: #e0b000; }
    </style>
</head>
<body>
<div class="container">
    <h1>Institutional Database Migration Engine</h1>
<?php
}

function logMsg(string $msg, string $type = 'info') {
    global $isCli;
    if ($isCli) {
        echo "[$type] $msg\n";
    } else {
        $cls = 'log-' . $type;
        echo "<div class='log-item $cls'>" . htmlspecialchars($msg) . "</div>\n";
    }
}

try {
    // 1. PDO Connection
    $dsn = "mysql:host=" . DB_HOST;
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `" . DB_NAME . "`");
    logMsg("Connected to database '" . DB_NAME . "' successfully.", "success");

    // 2. Optional schema.sql
    $schemaPath = __DIR__ . '/../schema.sql';
    if (file_exists($schemaPath)) {
        $sql = file_get_contents($schemaPath);
        if (!empty(trim($sql))) {
            $pdo->exec($sql);
            logMsg("Executed base schema.sql.", "success");
        }
    }

    // 3. system_settings table & official school branding
    $pdo->exec("CREATE TABLE IF NOT EXISTS system_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(100) NOT NULL UNIQUE,
        setting_value TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $brandingSettings = [
        'school_name'            => "Oviajul God's Wisdom School",
        'school_short_name'      => 'OGWNPS',
        'school_motto'           => 'God gives wisdom we impact lives together',
        'school_address'         => 'Dutse Baupma, Abuja',
        'school_level'           => 'Nursery & Primary',
        'school_logo'            => 'school_logo.png',
        'portal_logo_url'        => '/assets/img/logo.png',
        'portal_favicon_url'     => '/assets/img/favicon.png',
        'portal_primary_color'   => '#006808',
        'portal_secondary_color' => '#FDC801',
        'portal_darkgold_color'  => '#B45309',
        'portal_accent_color'    => '#D60000',
        'portal_bg_color'        => '#F4F5F8',
        'current_session'        => '2026/2027',
        'current_term'           => 'First Term',
        'adm_prefix'             => 'OGW',
        'adm_year_format'        => 'YYYY',
        'adm_digits'             => '4',
        'adm_type'               => 'Sequential',
    ];

    $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) 
                           VALUES (:k, :v) 
                           ON DUPLICATE KEY UPDATE setting_value = :v2");
    foreach ($brandingSettings as $k => $v) {
        $stmt->execute([':k' => $k, ':v' => $v, ':v2' => $v]);
    }
    logMsg("System settings & school branding (OGWNPS) configured.", "success");

    // Ensure table columns are properly sized on production (prevents Warning 1265 Data truncated)
    try {
        $pdo->exec("ALTER TABLE classes MODIFY COLUMN section VARCHAR(50) NOT NULL DEFAULT 'Primary'");
        $pdo->exec("ALTER TABLE classes MODIFY COLUMN category VARCHAR(50) NOT NULL DEFAULT 'General'");
        $pdo->exec("ALTER TABLE classes MODIFY COLUMN arm VARCHAR(50) NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE classes MODIFY COLUMN class_code VARCHAR(50) NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE classes MODIFY COLUMN capacity INT(11) NULL DEFAULT 50");
    } catch (Exception $e) {}

    try {
        $pdo->exec("ALTER TABLE subjects MODIFY COLUMN category VARCHAR(50) NOT NULL DEFAULT 'General'");
        $pdo->exec("ALTER TABLE subjects MODIFY COLUMN subject_type VARCHAR(50) NOT NULL DEFAULT 'General'");
        $pdo->exec("ALTER TABLE subjects MODIFY COLUMN subject_code VARCHAR(50) NOT NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE subjects MODIFY COLUMN subject_name VARCHAR(150) NOT NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE subjects MODIFY COLUMN pass_mark INT(11) NULL DEFAULT 40");
        $pdo->exec("ALTER TABLE subjects MODIFY COLUMN max_score INT(11) NULL DEFAULT 100");
        $pdo->exec("ALTER TABLE subjects MODIFY COLUMN include_in_gpa TINYINT(1) NULL DEFAULT 1");
        $pdo->exec("ALTER TABLE subjects MODIFY COLUMN is_practical TINYINT(1) NULL DEFAULT 0");
    } catch (Exception $e) {}

    try {
        $chkNum = $pdo->query("SHOW COLUMNS FROM students LIKE 'admission_number'")->fetchAll();
        if (empty($chkNum)) {
            $pdo->exec("ALTER TABLE students ADD COLUMN admission_number VARCHAR(50) NULL AFTER admission_no");
        }
    } catch (Exception $e) {}

    try {
        $cols = $pdo->query("SHOW COLUMNS FROM students LIKE 'admission_year'")->fetchAll();
        if (empty($cols)) {
            $pdo->exec("ALTER TABLE students ADD COLUMN admission_year INT(4) NULL AFTER admission_no");
        }
    } catch (Exception $e) {}

    try {
        $pdo->exec("ALTER TABLE students MODIFY COLUMN date_of_birth DATE NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE students MODIFY COLUMN gender VARCHAR(20) NULL DEFAULT 'Male'");
        $pdo->exec("ALTER TABLE students MODIFY COLUMN middle_name VARCHAR(100) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE students MODIFY COLUMN passport VARCHAR(255) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE students MODIFY COLUMN admission_number VARCHAR(50) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE students MODIFY COLUMN admission_no VARCHAR(50) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE students MODIFY COLUMN admission_year INT(4) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE students MODIFY COLUMN student_id VARCHAR(50) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE students MODIFY COLUMN uuid VARCHAR(36) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE students MODIFY COLUMN status VARCHAR(20) NULL DEFAULT 'Active'");
        $pdo->exec("UPDATE students SET student_id = admission_no, username = admission_no WHERE admission_no IS NOT NULL AND admission_no != ''");
    } catch (Exception $e) {}

    try {
        $pdo->exec("ALTER TABLE student_academic MODIFY COLUMN arm VARCHAR(50) NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE student_academic MODIFY COLUMN entry_class VARCHAR(100) NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE student_academic MODIFY COLUMN admission_date DATE NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE student_academic MODIFY COLUMN boarding_type VARCHAR(50) NULL DEFAULT 'Day'");
        $pdo->exec("ALTER TABLE student_academic MODIFY COLUMN current_session VARCHAR(20) NULL DEFAULT '2026/2027'");
    } catch (Exception $e) {}

    try {
        $pdo->exec("ALTER TABLE student_contact MODIFY COLUMN residential_address TEXT NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE student_contact MODIFY COLUMN religion VARCHAR(50) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE student_contact MODIFY COLUMN state_of_origin VARCHAR(100) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE student_contact MODIFY COLUMN lga VARCHAR(100) NULL DEFAULT NULL");
    } catch (Exception $e) {}

    try {
        $chkP1 = $pdo->query("SHOW COLUMNS FROM student_parents LIKE 'parent_name'")->fetchAll();
        if (empty($chkP1)) {
            $pdo->exec("ALTER TABLE student_parents ADD COLUMN parent_name VARCHAR(255) NULL");
        }
        $chkP2 = $pdo->query("SHOW COLUMNS FROM student_parents LIKE 'parent_phone'")->fetchAll();
        if (empty($chkP2)) {
            $pdo->exec("ALTER TABLE student_parents ADD COLUMN parent_phone VARCHAR(255) NULL");
        }
        $chkP3 = $pdo->query("SHOW COLUMNS FROM student_parents LIKE 'parent_relationship'")->fetchAll();
        if (empty($chkP3)) {
            $pdo->exec("ALTER TABLE student_parents ADD COLUMN parent_relationship VARCHAR(100) NULL DEFAULT 'Parent / Guardian'");
        }
        $pdo->exec("ALTER TABLE student_parents MODIFY COLUMN parent_name VARCHAR(255) NULL");
        $pdo->exec("ALTER TABLE student_parents MODIFY COLUMN parent_phone VARCHAR(255) NULL");
        $pdo->exec("ALTER TABLE student_parents MODIFY COLUMN parent_relationship VARCHAR(100) NULL DEFAULT 'Parent / Guardian'");
        $pdo->exec("ALTER TABLE student_parents MODIFY COLUMN father_name VARCHAR(255) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE student_parents MODIFY COLUMN father_phone VARCHAR(255) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE student_parents MODIFY COLUMN father_occupation VARCHAR(100) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE student_parents MODIFY COLUMN mother_name VARCHAR(255) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE student_parents MODIFY COLUMN mother_phone VARCHAR(255) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE student_parents MODIFY COLUMN mother_occupation VARCHAR(100) NULL DEFAULT NULL");
    } catch (Exception $e) {}

    try {
        $chkPar1 = $pdo->query("SHOW COLUMNS FROM parents LIKE 'parent_id'")->fetchAll();
        if (empty($chkPar1)) {
            $pdo->exec("ALTER TABLE parents ADD COLUMN parent_id VARCHAR(50) NULL");
        }
        $chkPar2 = $pdo->query("SHOW COLUMNS FROM parents LIKE 'username'")->fetchAll();
        if (empty($chkPar2)) {
            $pdo->exec("ALTER TABLE parents ADD COLUMN username VARCHAR(100) NULL");
        }
        $chkPar3 = $pdo->query("SHOW COLUMNS FROM parents LIKE 'status'")->fetchAll();
        if (empty($chkPar3)) {
            $pdo->exec("ALTER TABLE parents ADD COLUMN status VARCHAR(20) DEFAULT 'Active'");
        }
        $chkPar4 = $pdo->query("SHOW COLUMNS FROM parents LIKE 'full_name'")->fetchAll();
        if (empty($chkPar4)) {
            $pdo->exec("ALTER TABLE parents ADD COLUMN full_name VARCHAR(255) NULL");
        }
        $pdo->exec("ALTER TABLE parents MODIFY COLUMN parent_id VARCHAR(50) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE parents MODIFY COLUMN full_name VARCHAR(255) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE parents MODIFY COLUMN gender VARCHAR(20) NULL DEFAULT 'Other'");
        $pdo->exec("ALTER TABLE parents MODIFY COLUMN email VARCHAR(150) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE parents MODIFY COLUMN phone VARCHAR(255) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE parents MODIFY COLUMN nin VARCHAR(50) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE parents MODIFY COLUMN username VARCHAR(100) NULL DEFAULT NULL");
        $pdo->exec("ALTER TABLE parents MODIFY COLUMN status VARCHAR(20) NULL DEFAULT 'Active'");

        // Remove any UNIQUE constraints on parents.phone to allow siblings and missing phones
        $idxList = $pdo->query("SHOW INDEX FROM `parents` WHERE Column_name = 'phone' AND Non_unique = 0")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($idxList as $idx) {
            $keyName = $idx['Key_name'] ?? $idx['key_name'] ?? '';
            if ($keyName !== '' && strtolower($keyName) !== 'primary') {
                $pdo->exec("ALTER TABLE `parents` DROP INDEX `" . $keyName . "`");
            }
        }
    } catch (Exception $e) {}

    // 4. academic_sessions table & active session seed
    $pdo->exec("CREATE TABLE IF NOT EXISTS academic_sessions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        uuid VARCHAR(36) UNIQUE NOT NULL,
        name VARCHAR(20) NOT NULL,
        term VARCHAR(20) NOT NULL DEFAULT 'First Term',
        start_date DATE NULL,
        end_date DATE NULL,
        is_active TINYINT(1) DEFAULT 0,
        status ENUM('upcoming','active','completed') DEFAULT 'upcoming',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $chkSession = $pdo->query("SELECT COUNT(*) FROM academic_sessions WHERE name = '2026/2027'")->fetchColumn();
    if ($chkSession == 0) {
        $pdo->exec("UPDATE academic_sessions SET is_active = 0, status = 'completed'");
        $pdo->exec("INSERT INTO academic_sessions (uuid, name, term, is_active, status) 
                    VALUES (UUID(), '2026/2027', 'First Term', 1, 'active')");
        logMsg("Seeded active academic session: 2026/2027 - First Term.", "success");
    } else {
        $pdo->exec("UPDATE academic_sessions SET is_active = 1, status = 'active' WHERE name = '2026/2027'");
        logMsg("Academic session 2026/2027 activated.", "info");
    }

    // 5. student_settings table
    $pdo->exec("CREATE TABLE IF NOT EXISTS student_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_group ENUM('dropdown', 'section_toggle') NOT NULL,
        setting_key VARCHAR(100) NOT NULL,
        setting_value VARCHAR(255),
        display_title VARCHAR(100),
        is_active BOOLEAN DEFAULT TRUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $chkStudentSettings = $pdo->query("SELECT COUNT(*) FROM student_settings")->fetchColumn();
    if ($chkStudentSettings == 0) {
        $stSchema = __DIR__ . '/../manage/student-settings-schema.sql';
        if (file_exists($stSchema)) {
            $pdo->exec(file_get_contents($stSchema));
            logMsg("Initialized student_settings options and section toggles.", "success");
        }
    } else {
        logMsg("Student settings verified.", "info");
    }

    // 6. Educational modules (lesson_logs, syllabus, assignments)
    $eduTables = [
        "CREATE TABLE IF NOT EXISTS `lesson_logs` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `staff_id` int(11) NOT NULL,
          `class_id` int(11) NOT NULL,
          `subject_id` int(11) NOT NULL,
          `topic` varchar(255) NOT NULL,
          `sub_topic` varchar(255) DEFAULT NULL,
          `teaching_note` text DEFAULT NULL,
          `homework_given` text DEFAULT NULL,
          `status` varchar(50) DEFAULT 'Completed',
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

        "CREATE TABLE IF NOT EXISTS `syllabus` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `subject_id` int(11) NOT NULL,
          `topic` varchar(255) NOT NULL,
          `description` text DEFAULT NULL,
          `term` varchar(50) DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

        "CREATE TABLE IF NOT EXISTS `assignments` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `type` enum('Assignment','Material','Notes') DEFAULT 'Assignment',
          `class_id` int(11) NOT NULL,
          `subject_id` int(11) NOT NULL,
          `staff_id` int(11) NOT NULL,
          `title` varchar(255) NOT NULL,
          `description` text DEFAULT NULL,
          `due_date` date DEFAULT NULL,
          `file_path` varchar(255) DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"
    ];

    foreach ($eduTables as $sql) {
        $pdo->exec($sql);
    }
    logMsg("Educational modules verified (lesson_logs, syllabus, assignments).", "success");

    // 7. Migration files in core/migrations
    //
    // Each file runs AT MOST ONCE. Completion is recorded in the `migrations`
    // table, so a second visit cannot re-run an `ALTER TABLE … ADD COLUMN` or an
    // INSERT and blow up with "duplicate column"/"duplicate entry". A file that
    // FAILS is not recorded, so it retries next time.
    //
    // Control flags: ?force=1 re-runs even applied files,
    //                ?fresh=1 forgets the whole history.
    $migrationsDir = __DIR__ . '/migrations';
    $migReport     = [];   // rows for the on-screen report
    $migSummary    = ['applied' => 0, 'skipped' => 0, 'failed' => 0, 'pending' => 0, 'changed' => 0];

    $forceMigrations = isset($_GET['force']) && in_array((string) $_GET['force'], ['1', 'true'], true);
    $freshMigrations = isset($_GET['fresh']) && in_array((string) $_GET['fresh'], ['1', 'true'], true);
    /*
     * ?only=026  or  ?only=019,021,025,026
     *
     * Re-run ONLY the matching migration files (by filename substring),
     * ignoring the "already applied" record. This is the safe way to re-apply
     * the closure-style migrations that older runner versions silently no-op'd
     * (019,020,021,022,025,026) without force-re-running every SQL seed.
     */
    $onlyMigrations = [];
    if (isset($_GET['only']) && trim((string) $_GET['only']) !== '') {
        foreach (explode(',', (string) $_GET['only']) as $needle) {
            $needle = trim($needle);
            if ($needle !== '') { $onlyMigrations[] = $needle; }
        }
    }
    $onlyMode = !empty($onlyMigrations);

    if (is_dir($migrationsDir)) {
        try {
            migration_table_ensure($pdo);
            if ($freshMigrations) {
                $pdo->exec("DELETE FROM `migrations`");
                logMsg("Migration history cleared (?fresh=1).", "warn");
            }
        } catch (Throwable $e) {
            logMsg("Could not prepare the migration table: " . $e->getMessage(), "err");
        }

        $applied   = migration_applied($pdo);
        $inventory = migration_inventory($migrationsDir, $applied);

        // The Database wrapper is what PHP migrations expect as `$db`.
        $db = new Database();

        foreach ($inventory as $item) {
            $name  = $item['file'];
            $state = $item['state'];
            $migSummary['changed'] += $state === 'changed' ? 1 : 0;

            // ?only=… : run JUST the matching files, ignore applied-state.
            $onlyMatch = false;
            foreach ($onlyMigrations as $needle) {
                if (stripos($name, $needle) !== false) { $onlyMatch = true; break; }
            }
            if ($onlyMode && !$onlyMatch) {
                $migSummary['skipped']++;
                continue;
            }

            if ($state === 'applied' && !$forceMigrations && !$onlyMatch) {
                $migSummary['skipped']++;
                $migReport[] = [
                    'name'   => $name, 'type' => $item['type'], 'state' => 'applied',
                    'note'   => 'already applied on ' . $item['applied_at'],
                ];
                continue;
            }

            [$ok, $detail, $ms] = migration_execute($pdo, $item, $db);

            if ($ok) {
                migration_record($pdo, $name, $item['checksum'], max(1, (int) $detail), $ms);
                $migSummary['applied']++;
                $migReport[] = [
                    'name' => $name, 'type' => $item['type'], 'state' => 'ran',
                    'note' => ($detail === 'empty' ? 'empty file' : $detail . ' statement(s)') . ' · ' . $ms . 'ms',
                ];
            } else {
                $migSummary['failed']++;
                $migReport[] = ['name' => $name, 'type' => $item['type'], 'state' => 'failed', 'note' => $detail];
                logMsg("Migration {$name} FAILED: {$detail}", "err");
            }
        }

        $migSummary['pending'] = count(array_filter($inventory, static fn($i) => $i['state'] === 'pending'));
    } else {
        logMsg("No migrations directory found at core/migrations.", "warn");
    }


    // 8. Default Administrator
    $chkAdmin = $pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn();
    if ($chkAdmin == 0) {
        $uuid = bin2hex(random_bytes(18));
        $hashedPass = password_hash('Hawwal771.com', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO admins (uuid, username, password, full_name, email) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$uuid, 'admin', $hashedPass, 'Super Admin', 'admin@ogwnps.edu.ng']);
        logMsg("Default admin created: Username: admin | Password: Hawwal771.com", "warn");
    } else {
        logMsg("Administrator accounts verified.", "info");
    }

    // 9. Initial Seed Check or Manual Seed Trigger (?seed=1)
    $chkClasses = $pdo->query("SELECT COUNT(*) FROM classes")->fetchColumn();
    $forceSeed = isset($_GET['seed']) && ($_GET['seed'] == '1' || $_GET['seed'] == 'true');

    if (($chkClasses == 0 || $forceSeed) && file_exists(__DIR__ . '/seed_school_data.php')) {
        logMsg("Seeding school classes, curriculum and 326 pupils (2026/2027)...", "info");
        ob_start();
        require __DIR__ . '/seed_school_data.php';
        $seedLog = ob_get_clean();
        
        $stCount = $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
        $clCount = $pdo->query("SELECT COUNT(*) FROM classes")->fetchColumn();
        logMsg("Seeding completed! Students: $stCount | Classes: $clCount | Academic Session: 2026/2027.", "success");
    }

    // ---- Accurate migration summary ----
    $migTotal = count($migReport);
    if ($migTotal === 0) {
        logMsg("Nothing to migrate.", "info");
    } else {
        $parts = [];
        if ($migSummary['applied'] > 0) { $parts[] = $migSummary['applied'] . ' applied'; }
        if ($migSummary['skipped'] > 0) { $parts[] = $migSummary['skipped'] . ' already done'; }
        if ($migSummary['failed'] > 0)  { $parts[] = $migSummary['failed'] . ' failed'; }
        if ($migSummary['changed'] > 0) { $parts[] = $migSummary['changed'] . ' changed since applied'; }
        logMsg(
            $migSummary['failed'] > 0
                ? "Migrations finished with errors: " . implode(' · ', $parts) . "."
                : "Migrations completed: " . implode(' · ', $parts) . ".",
            $migSummary['failed'] > 0 ? 'err' : 'success'
        );
    }

    if (!$isCli && !empty($migReport)) {
        // Migration table (HTML only). Each row shows what ran, what was skipped
        // and why — so "nothing happened" never looks like a silent failure.
        ?>
        <style>
            .mig-table { width:100%; border-collapse:collapse; margin-top:8px; font-size:12.5px; }
            .mig-table th { text-align:left; padding:8px 10px; font-size:10px; text-transform:uppercase;
                            letter-spacing:.06em; color:#93c5fd; border-bottom:1px solid rgba(255,255,255,.12); }
            .mig-table td { padding:8px 10px; border-bottom:1px solid rgba(255,255,255,.06); vertical-align:top; }
            .mig-table code { font-size:12px; color:#e5e7eb; }
            .mig-st { display:inline-block; padding:1px 8px; border-radius:999px; font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; }
            .mig-st-ran     { background:rgba(16,185,129,.18); color:#6ee7b7; }
            .mig-st-applied { background:rgba(148,163,184,.18); color:#cbd5e1; }
            .mig-st-failed  { background:rgba(239,68,68,.18); color:#fca5a5; }
            .mig-note { color:#cbd5e1; }
        </style>
        <div class="log-item log-info" style="display:block;">
            <div style="margin-bottom:6px;"><strong>Migration report</strong></div>
            <div style="overflow-x:auto;">
                <table class="mig-table">
                    <thead><tr><th>#</th><th>File</th><th>Status</th><th>Details</th></tr></thead>
                    <tbody>
                    <?php foreach ($migReport as $i => $row): ?>
                        <tr>
                            <td><?php echo $i + 1; ?></td>
                            <td><code><?php echo htmlspecialchars($row['name']); ?></code></td>
                            <td><span class="mig-st mig-st-<?php echo htmlspecialchars($row['state']); ?>"><?php
                                echo $row['state'] === 'ran' ? 'Ran' : ($row['state'] === 'applied' ? 'Done' : 'Failed');
                            ?></span></td>
                            <td class="mig-note"><?php echo htmlspecialchars($row['note']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }

} catch (PDOException $e) {
    logMsg("Migration Error: " . $e->getMessage(), "err");
} catch (Exception $e) {
    logMsg("General Error: " . $e->getMessage(), "err");
}

if (!$isCli) {
?>
    <div class="footer">
        <span style="font-size:12px; opacity:0.7;">Oviajul God's Wisdom Nursery &amp; Primary School</span>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <a href="/migrate?force=1" class="btn" style="background:#082956; color:#FDC801; border:1px solid #FDC801;" onclick="return confirm('Re-run every migration even if already applied? Only do this if you know the files are safe to repeat.')">&#x21bb; Force Re-run All</a>
            <a href="/migrate?seed=1" class="btn" style="background:#082956; color:#FDC801; border:1px solid #FDC801;" onclick="return confirm('Clear previous records and seed all 326 students into 2026/2027?')">&#x21bb; Clear &amp; Seed 326 Pupils</a>
            <a href="/manage/login" class="btn">Proceed to Admin Portal &rarr;</a>
        </div>
    </div>
</div>
</body>
</html>
<?php
}
