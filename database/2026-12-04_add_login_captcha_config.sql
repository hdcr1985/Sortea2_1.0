-- =====================================================
-- Migration: Login CAPTCHA toggle
-- Date: 2026-12-04
-- =====================================================
-- Reuses the existing Turnstile site key and secret configured in
-- Configuración General. The widget and server validation use action=login.
-- =====================================================

INSERT INTO `cab_configuracion_general`
    (`cfg_clave`, `cfg_valor`, `cfg_tipo`, `cfg_created_at`, `cfg_updated_at`)
SELECT
    'login_captcha_activo',
    '1',
    'bool',
    NOW(),
    NOW()
WHERE NOT EXISTS (
    SELECT 1 FROM `cab_configuracion_general`
    WHERE `cfg_clave` = 'login_captcha_activo'
);

-- Verification:
-- SELECT cfg_clave, cfg_valor FROM cab_configuracion_general
-- WHERE cfg_clave = 'login_captcha_activo';
