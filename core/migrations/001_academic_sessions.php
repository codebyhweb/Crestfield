<?php
/**
 * Migration: Create academic_sessions table
 * Run: php core\migrate.php
 */

require_once __DIR__ . '/../Database.php';

$db = new Database();

// Create academic_sessions table
$db->query("CREATE TABLE IF NOT EXISTS academic_sessions (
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
$db->execute();

// Check if data already exists
$db->query("SELECT COUNT(*) as cnt FROM academic_sessions");
$exists = $db->single()->cnt;

if ($exists == 0) {
    // Get current values from system_settings (use direct PDO since functions.php may not be loaded)
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
    $currentSession = '2025/2026';
    $currentTerm = 'First Term';
    $stmt = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key = 'current_session' LIMIT 1");
    if ($row = $stmt->fetch(PDO::FETCH_OBJ)) $currentSession = $row->setting_value;
    $stmt = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key = 'current_term' LIMIT 1");
    if ($row = $stmt->fetch(PDO::FETCH_OBJ)) $currentTerm = $row->setting_value;
    
    // Seed current session as active
    $uuid = bin2hex(random_bytes(16));
    $db->query("INSERT INTO academic_sessions (uuid, name, term, start_date, end_date, is_active, status) 
                VALUES (:uuid, :name, :term, :start, :end, 1, 'active')");
    $db->bind(':uuid', $uuid);
    $db->bind(':name', $currentSession);
    $db->bind(':term', $currentTerm);
    $db->bind(':start', date('Y-m-d', strtotime('first day of september last year')));
    $db->bind(':end', date('Y-m-d', strtotime('last day of july next year')));
    $db->execute();
    
    // Seed previous session
    $parts = explode('/', $currentSession);
    if (count($parts) == 2) {
        $prevStart = ((int)$parts[0] - 1) . '/' . ((int)$parts[1] - 1);
        $uuid2 = bin2hex(random_bytes(16));
        $db->query("INSERT INTO academic_sessions (uuid, name, term, start_date, end_date, is_active, status) 
                    VALUES (:uuid, :name, 'Third Term', :start, :end, 0, 'completed')");
        $db->bind(':uuid', $uuid2);
        $db->bind(':name', $prevStart);
        $db->bind(':start', date('Y-m-d', strtotime('first day of september ' . ((int)$parts[0] - 2))));
        $db->bind(':end', date('Y-m-d', strtotime('last day of july ' . ((int)$parts[1] - 2))));
        $db->execute();
    }
    
    echo "Academic sessions table created and seeded with {$currentSession} (active) and previous session.\n";
} else {
    echo "Academic sessions table already exists with {$exists} session(s).\n";
}

echo "Migration complete.\n";
