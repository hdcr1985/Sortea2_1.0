-- =====================================================
-- Migration: Payment received alert event
-- Date: 2026-12-04
-- =====================================================
-- Emitted when a gateway webhook reports a received or processing payment,
-- before the final settlement. Terminal states remain payment_confirmed and
-- payment_failed.
-- =====================================================

INSERT INTO `cab_alertas_eventos`
    (`ale_codigo`, `ale_nombre`, `ale_descripcion`, `ale_titulo`, `ale_cuerpo`,
     `ale_categoria`, `ale_severidad`, `ale_alert_type`, `ale_icono`, `ale_prioridad`,
     `ale_activo`, `ale_cooldown`, `ale_ultimo_resultado`)
SELECT
    'payment_received',
    'Pago recibido',
    'Un pago fue recibido y está en proceso de confirmación',
    '{{emoji}} Pago recibido {{order}}',
    'Orden: {{order}}\nPasarela: {{gateway}}\nTransacción: {{transaction}}\nPlan: {{plan}}\nMonto: {{amount}} {{currency}}\nEstado: {{status}}\nResultado: {{result}}\nUsuario: {{full_name}} ({{user}})\nID de usuario: {{user_id}}\nCorreo: {{email}}\nTeléfono: {{phone}}\nIP: {{ip}}\nISP: {{isp}}\nASN: {{asn}}\nOrganización: {{organization}}\nUbicación: {{city}}, {{region}}, {{country}}\nNavegador: {{browser}}\nFecha: {{date}} {{time}}',
    'purchases',
    'info',
    'information',
    'money',
    'normal',
    1,
    30,
    ''
WHERE NOT EXISTS (
    SELECT 1 FROM `cab_alertas_eventos` WHERE `ale_codigo` = 'payment_received'
);

-- Verification:
-- SELECT ale_codigo, ale_nombre, ale_activo, ale_cooldown
-- FROM cab_alertas_eventos WHERE ale_codigo = 'payment_received';
