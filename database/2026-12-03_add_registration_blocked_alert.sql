-- =====================================================
-- Migration: Alert event for blocked public registrations
-- Date: 2026-12-03
-- =====================================================
-- Emitted by Auth::registrar() when Registration_guard rejects a sign-up
-- (honeypot, time trap, spam content, disposable email, rate limit or CAPTCHA).
-- The cooldown avoids flooding PushMasters during bot attacks.
-- =====================================================

INSERT INTO `cab_alertas_eventos`
    (`ale_codigo`, `ale_nombre`, `ale_descripcion`, `ale_titulo`, `ale_cuerpo`,
     `ale_categoria`, `ale_severidad`, `ale_alert_type`, `ale_icono`,
     `ale_prioridad`, `ale_activo`, `ale_cooldown`)
SELECT
    'registration_blocked',
    'Blocked public registration',
    'A public registration was blocked by an anti-abuse validation.',
    '{{emoji}} Blocked registration: {{reason}}',
    'Reason: {{reason}}\nUsername: {{user}}\nEmail domain: {{email_domain}}\nIP: {{ip}}\nLocation: {{city}}, {{region}}, {{country}}\nISP: {{isp}}\nBrowser: {{browser}}\nDetail: {{detail}}\nDate: {{date}} {{time}}',
    'security', 'warning', 'warning', 'lock', 'high', 1, 300
WHERE NOT EXISTS (
    SELECT 1 FROM `cab_alertas_eventos` WHERE `ale_codigo` = 'registration_blocked'
);

-- Verification (run manually after applying):
-- SELECT ale_codigo, ale_nombre, ale_activo, ale_cooldown
-- FROM cab_alertas_eventos WHERE ale_codigo = 'registration_blocked';
