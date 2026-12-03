-- =====================================================
-- Migration: Public registration attempt log
-- Date: 2026-12-03
-- =====================================================
-- Stores allowed/blocked registration attempts for rate limiting and
-- monitoring. No passwords, tokens, request bodies or full phone numbers are
-- stored. The email address is stored only as a SHA-256 hash plus its domain.
-- =====================================================

CREATE TABLE IF NOT EXISTS `cab_registro_intentos` (
    `rint_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `rint_ip` VARCHAR(45) NOT NULL,
    `rint_email_hash` CHAR(64) NULL,
    `rint_email_domain` VARCHAR(100) NULL,
    `rint_result` VARCHAR(20) NOT NULL DEFAULT 'blocked',
    `rint_reason` VARCHAR(64) NULL,
    `rint_user_agent` VARCHAR(255) NULL,
    `rint_created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`rint_id`),
    KEY `idx_registro_intentos_ip_created` (`rint_ip`, `rint_created_at`),
    KEY `idx_registro_intentos_email_created` (`rint_email_hash`, `rint_created_at`),
    KEY `idx_registro_intentos_result_created` (`rint_result`, `rint_created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verification (run manually after applying):
-- SELECT COUNT(*) FROM cab_registro_intentos;
-- SELECT rint_result, rint_reason, COUNT(*) n
-- FROM cab_registro_intentos
-- GROUP BY rint_result, rint_reason;
