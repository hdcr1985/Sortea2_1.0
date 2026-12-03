-- =====================================================
-- Migration: Public registration CAPTCHA configuration
-- Date: 2026-12-03
-- =====================================================
-- Adds the Turnstile keys managed from Configuración General. The secret is
-- stored encrypted by the controller (Secret_crypto, enc:v1:...).
-- Empty values keep the .env fallback until the administrator saves the form.
-- =====================================================

INSERT INTO `cab_configuracion_general` (`cfg_clave`, `cfg_valor`, `cfg_tipo`, `cfg_created_at`, `cfg_updated_at`)
SELECT 'registration_captcha_activo', '', 'bool', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `cab_configuracion_general` WHERE `cfg_clave` = 'registration_captcha_activo');

INSERT INTO `cab_configuracion_general` (`cfg_clave`, `cfg_valor`, `cfg_tipo`, `cfg_created_at`, `cfg_updated_at`)
SELECT 'registration_captcha_provider', '', 'text', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `cab_configuracion_general` WHERE `cfg_clave` = 'registration_captcha_provider');

INSERT INTO `cab_configuracion_general` (`cfg_clave`, `cfg_valor`, `cfg_tipo`, `cfg_created_at`, `cfg_updated_at`)
SELECT 'registration_captcha_site_key', '', 'text', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `cab_configuracion_general` WHERE `cfg_clave` = 'registration_captcha_site_key');

INSERT INTO `cab_configuracion_general` (`cfg_clave`, `cfg_valor`, `cfg_tipo`, `cfg_created_at`, `cfg_updated_at`)
SELECT 'registration_captcha_secret', '', 'text', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `cab_configuracion_general` WHERE `cfg_clave` = 'registration_captcha_secret');

-- Verification (run manually after applying):
-- SELECT cfg_clave, cfg_tipo, LENGTH(cfg_valor) AS valor_len
-- FROM cab_configuracion_general
-- WHERE cfg_clave LIKE 'registration_captcha_%';
