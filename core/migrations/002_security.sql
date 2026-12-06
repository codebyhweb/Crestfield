-- ============================================================================
-- 002_security.sql — defence-in-depth security layer
-- Run once on any environment that has not had the Security Centre deployed.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `security_logs` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event`      VARCHAR(80)  NOT NULL,
  `severity`   ENUM('info','low','medium','high','critical') NOT NULL DEFAULT 'info',
  `identity`   VARCHAR(190) DEFAULT NULL,
  `ip`         VARCHAR(45)  DEFAULT NULL,
  `user_agent` VARCHAR(255) DEFAULT NULL,
  `uri`        VARCHAR(255) DEFAULT NULL,
  `meta`       TEXT         DEFAULT NULL,
  `prev_hash`  CHAR(64)     DEFAULT NULL,
  `entry_hash` CHAR(64)     NOT NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_event`   (`event`),
  KEY `idx_created` (`created_at`),
  KEY `idx_severity`(`severity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default security policy (safe values).
INSERT INTO `system_settings` (`setting_key`, `setting_value`) VALUES
  ('security_password_min_length',  '8'),
  ('security_lockout_attempts',     '5'),
  ('security_session_idle_minutes', '120'),
  ('security_force_https',          '0'),
  ('security_admin_ip_allowlist',   '')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);

-- ---------------------------------------------------------------------------
-- Hardening applied to the uploads directory. The application also writes a
-- copy of this .htaccess automatically (see sec_secure_upload_dir()).
-- ---------------------------------------------------------------------------
-- Place the following in uploads/.htaccess:
--   <FilesMatch "\.(php|phtml|php3|php4|php5|php7|phps|pht|phar|cgi|pl|py|sh|asp|aspx|jsp)$">
--       Require all denied
--   </FilesMatch>
--   RemoveHandler .php .phtml .phar
--   RemoveType .php .phtml .phar
--   php_flag engine off
--   Options -ExecCGI -Indexes
