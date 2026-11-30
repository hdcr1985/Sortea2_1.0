-- Migración: cola de envío por lotes para correos promocionales
-- Fecha: 2026-11-25
--
-- Cambios:
--   1. Guarda en la campaña el tamaño de lote, la pausa entre correos y el
--      máximo por minuto elegido por el operador.
--   2. Agrega estado de cola, intentos, backoff y token de claim a cada
--      destinatario.
--   3. Agrega índices para reclamar pendientes y recuperar bloqueados.
--
-- Compatible con MySQL 8 y MariaDB. No usa ADD COLUMN IF NOT EXISTS ni
-- ADD INDEX IF NOT EXISTS, porque MySQL no soporta esa sintaxis.
-- Es idempotente: comprueba information_schema antes de cada ALTER.

-- ---------------------------------------------------------------------------
-- Campos de configuración de la campaña
-- ---------------------------------------------------------------------------

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `cab_correos_promocionales` ADD COLUMN `cpr_batch_size` int(11) NOT NULL DEFAULT 20 AFTER `cpr_body_html`',
        'SELECT 1'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cab_correos_promocionales'
      AND COLUMN_NAME = 'cpr_batch_size'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `cab_correos_promocionales` ADD COLUMN `cpr_delay_seconds` int(11) NOT NULL DEFAULT 2 AFTER `cpr_batch_size`',
        'SELECT 1'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cab_correos_promocionales'
      AND COLUMN_NAME = 'cpr_delay_seconds'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `cab_correos_promocionales` ADD COLUMN `cpr_max_per_minute` int(11) NOT NULL DEFAULT 20 AFTER `cpr_delay_seconds`',
        'SELECT 1'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cab_correos_promocionales'
      AND COLUMN_NAME = 'cpr_max_per_minute'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `cab_correos_promocionales` ADD COLUMN `cpr_last_run_at` datetime DEFAULT NULL AFTER `cpr_estado`',
        'SELECT 1'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cab_correos_promocionales'
      AND COLUMN_NAME = 'cpr_last_run_at'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `cab_correos_promocionales` ADD COLUMN `cpr_completed_at` datetime DEFAULT NULL AFTER `cpr_last_run_at`',
        'SELECT 1'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cab_correos_promocionales'
      AND COLUMN_NAME = 'cpr_completed_at'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------
-- Campos de cola por destinatario
-- ---------------------------------------------------------------------------

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `cab_correos_promocionales_destinatarios` ADD COLUMN `cpd_attempts` int(11) NOT NULL DEFAULT 0 AFTER `cpd_estado`',
        'SELECT 1'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cab_correos_promocionales_destinatarios'
      AND COLUMN_NAME = 'cpd_attempts'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `cab_correos_promocionales_destinatarios` ADD COLUMN `cpd_next_attempt_at` datetime DEFAULT NULL AFTER `cpd_attempts`',
        'SELECT 1'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cab_correos_promocionales_destinatarios'
      AND COLUMN_NAME = 'cpd_next_attempt_at'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `cab_correos_promocionales_destinatarios` ADD COLUMN `cpd_locked_at` datetime DEFAULT NULL AFTER `cpd_next_attempt_at`',
        'SELECT 1'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cab_correos_promocionales_destinatarios'
      AND COLUMN_NAME = 'cpd_locked_at'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `cab_correos_promocionales_destinatarios` ADD COLUMN `cpd_claim_token` varchar(64) DEFAULT NULL AFTER `cpd_locked_at`',
        'SELECT 1'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cab_correos_promocionales_destinatarios'
      AND COLUMN_NAME = 'cpd_claim_token'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `cab_correos_promocionales_destinatarios` ADD COLUMN `cpd_message_id` varchar(255) DEFAULT NULL AFTER `cpd_claim_token`',
        'SELECT 1'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cab_correos_promocionales_destinatarios'
      AND COLUMN_NAME = 'cpd_message_id'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------
-- Índices de cola y recuperación
-- ---------------------------------------------------------------------------

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `cab_correos_promocionales_destinatarios` ADD INDEX `idx_cpd_queue` (`cpd_promocion_id`, `cpd_estado`, `cpd_next_attempt_at`)',
        'SELECT 1'
    )
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cab_correos_promocionales_destinatarios'
      AND INDEX_NAME = 'idx_cpd_queue'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE `cab_correos_promocionales_destinatarios` ADD INDEX `idx_cpd_recovery` (`cpd_estado`, `cpd_locked_at`)',
        'SELECT 1'
    )
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cab_correos_promocionales_destinatarios'
      AND INDEX_NAME = 'idx_cpd_recovery'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
