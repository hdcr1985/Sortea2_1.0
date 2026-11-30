-- ============================================================
-- Google Tag Manager support for Google Analytics settings
-- Date: 2026-11-30
-- Adds a GTM container field and enables the provided container.
-- ============================================================

SET NAMES utf8mb4;

SET @existe_gtm_id = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cab_google_analytics'
      AND COLUMN_NAME = 'ga_gtm_id'
);

SET @sql_gtm_id = IF(
    @existe_gtm_id = 0,
    'ALTER TABLE `cab_google_analytics` ADD COLUMN `ga_gtm_id` VARCHAR(20) NOT NULL DEFAULT '''' AFTER `ga_measurement_id`',
    'SELECT "La columna ga_gtm_id ya existe" AS resultado'
);

PREPARE stmt_gtm_id FROM @sql_gtm_id;
EXECUTE stmt_gtm_id;
DEALLOCATE PREPARE stmt_gtm_id;

SET @existe_gtm_activo = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cab_google_analytics'
      AND COLUMN_NAME = 'ga_gtm_activo'
);

SET @sql_gtm_activo = IF(
    @existe_gtm_activo = 0,
    'ALTER TABLE `cab_google_analytics` ADD COLUMN `ga_gtm_activo` TINYINT(1) NOT NULL DEFAULT 0 AFTER `ga_gtm_id`',
    'SELECT "La columna ga_gtm_activo ya existe" AS resultado'
);

PREPARE stmt_gtm_activo FROM @sql_gtm_activo;
EXECUTE stmt_gtm_activo;
DEALLOCATE PREPARE stmt_gtm_activo;

-- Configure the container supplied by the project owner and disable direct
-- GA4 tracking to avoid double counting. Both can still be changed in the UI.
UPDATE `cab_google_analytics`
SET `ga_gtm_id` = 'GTM-W39GZDXB',
    `ga_gtm_activo` = 1,
    `ga_activo` = 0
WHERE `ga_id` = 1;
