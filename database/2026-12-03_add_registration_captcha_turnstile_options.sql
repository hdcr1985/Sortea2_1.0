-- =====================================================
-- Migration: Turnstile action and hostname allowlist
-- Date: 2026-12-03
-- =====================================================
-- These options are managed from Configuración General, next to the existing
-- provider, site key and encrypted secret. They are not environment variables.
-- =====================================================

INSERT INTO `cab_configuracion_general`
    (`cfg_clave`, `cfg_valor`, `cfg_tipo`, `cfg_created_at`, `cfg_updated_at`)
SELECT
    'registration_captcha_action',
    'signup',
    'text',
    NOW(),
    NOW()
WHERE NOT EXISTS (
    SELECT 1 FROM `cab_configuracion_general`
    WHERE `cfg_clave` = 'registration_captcha_action'
);

INSERT INTO `cab_configuracion_general`
    (`cfg_clave`, `cfg_valor`, `cfg_tipo`, `cfg_created_at`, `cfg_updated_at`)
SELECT
    'registration_captcha_hostnames',
    '',
    'text',
    NOW(),
    NOW()
WHERE NOT EXISTS (
    SELECT 1 FROM `cab_configuracion_general`
    WHERE `cfg_clave` = 'registration_captcha_hostnames'
);

-- Keep the action usable if a previous row was stored empty.
UPDATE `cab_configuracion_general`
SET `cfg_valor` = 'signup',
    `cfg_updated_at` = NOW()
WHERE `cfg_clave` = 'registration_captcha_action'
  AND TRIM(`cfg_valor`) = '';

-- Verification:
-- SELECT cfg_clave, cfg_valor FROM cab_configuracion_general
-- WHERE cfg_clave IN ('registration_captcha_action', 'registration_captcha_hostnames');
