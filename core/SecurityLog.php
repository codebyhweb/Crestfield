<?php
/**
 * core/SecurityLog.php — Layer 8: security audit logging.
 *
 * Every entry is chained to the previous one with a SHA-256 hash so that
 * deleted or edited rows can be detected (see sec_log_verify_chain()).
 */

if (!defined('SECLOG_LOADED')) {
    define('SECLOG_LOADED', true);

    /**
     * Ensure the table exists.
     */
    function sec_log_table(): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        try {
            $db = new Database();
            $db->query("CREATE TABLE IF NOT EXISTS security_logs (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                event VARCHAR(80) NOT NULL,
                severity ENUM('info','low','medium','high','critical') NOT NULL DEFAULT 'info',
                identity VARCHAR(190) NULL,
                ip VARCHAR(45) NULL,
                user_agent VARCHAR(255) NULL,
                uri VARCHAR(255) NULL,
                meta TEXT NULL,
                prev_hash CHAR(64) NULL,
                entry_hash CHAR(64) NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_event (event),
                INDEX idx_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (\Throwable $e) {
            // Logging must never break the request.
        }
    }

    /**
     * Writes a security event.
     */
    function sec_log(string $event, string $severity = 'info', ?string $identity = null, array $meta = []): void
    {
        try {
            sec_log_table();
            $db = new Database();

            $prev = null;
            $db->query("SELECT entry_hash FROM security_logs ORDER BY id DESC LIMIT 1");
            $row = $db->single();
            if ($row) {
                $prev = $row->entry_hash ?? null;
            }

            $event    = mb_substr(preg_replace('/[^a-z0-9_.\-]/i', '', $event) ?: 'unknown', 0, 80);
            $identity = $identity !== null ? mb_substr($identity, 0, 190) : null;
            $ip       = $_SERVER['REMOTE_ADDR'] ?? null;
            $ua       = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
            $uri      = mb_substr((string) ($_SERVER['REQUEST_URI'] ?? ''), 0, 255);
            $metaJson = $meta ? json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
            $created  = date('Y-m-d H:i:s');

            $hash = hash('sha256', implode('|', [
                (string) $prev, $event, $severity, (string) $identity,
                (string) $ip, (string) $ua, (string) $uri, (string) $metaJson, $created,
            ]));

            $db->query(
                "INSERT INTO security_logs (event, severity, identity, ip, user_agent, uri, meta, prev_hash, entry_hash, created_at)
                 VALUES (:e, :s, :i, :ip, :ua, :u, :m, :p, :h, :c)"
            );
            $db->bind(':e', $event);
            $db->bind(':s', $severity);
            $db->bind(':i', $identity);
            $db->bind(':ip', $ip);
            $db->bind(':ua', $ua);
            $db->bind(':u', $uri);
            $db->bind(':m', $metaJson);
            $db->bind(':p', $prev);
            $db->bind(':h', $hash);
            $db->bind(':c', $created);
            $db->execute();
        } catch (\Throwable $e) {
            @error_log('sec_log failed: ' . $e->getMessage());
        }
    }

    /**
     * Verifies the hash chain. Returns the id of the first broken entry, or 0.
     */
    function sec_log_verify_chain(int $limit = 5000): array
    {
        try {
            sec_log_table();
            $db = new Database();
            $db->query("SELECT * FROM security_logs ORDER BY id ASC LIMIT " . max(1, $limit));
            $rows = $db->resultSet();
        } catch (\Throwable $e) {
            return ['ok' => false, 'broken_at' => 0, 'checked' => 0, 'error' => $e->getMessage()];
        }

        $n = 0;
        foreach ($rows as $r) {
            $r = (array) $r;
            $n++;
            $expect = hash('sha256', implode('|', [
                (string) ($r['prev_hash'] ?? ''), $r['event'], $r['severity'],
                (string) ($r['identity'] ?? ''), (string) ($r['ip'] ?? ''),
                (string) ($r['user_agent'] ?? ''), (string) ($r['uri'] ?? ''),
                (string) ($r['meta'] ?? ''), $r['created_at'],
            ]));
            if (!hash_equals($expect, (string) $r['entry_hash'])) {
                return ['ok' => false, 'broken_at' => (int) $r['id'], 'checked' => $n];
            }
        }
        return ['ok' => true, 'broken_at' => 0, 'checked' => $n];
    }
}
