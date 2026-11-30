-- ============================================================
-- Módulo de Alertas del Sistema (integración con PushMasters)
-- Fecha: 2026-11-30
--
-- Crea el catálogo de eventos, la bitácora de envíos, las claves
-- de configuración y el menú raíz con permisos exclusivos del rol 1000.
-- ============================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `cab_alertas_eventos` (
    `ale_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ale_codigo` VARCHAR(60) NOT NULL,
    `ale_nombre` VARCHAR(120) NOT NULL,
    `ale_descripcion` VARCHAR(255) NOT NULL DEFAULT '',
    `ale_titulo` VARCHAR(180) NOT NULL DEFAULT '',
    `ale_cuerpo` TEXT NULL,
    `ale_categoria` VARCHAR(30) NOT NULL DEFAULT 'sistema',
    `ale_severidad` VARCHAR(20) NOT NULL DEFAULT 'info',
    `ale_alert_type` VARCHAR(20) NOT NULL DEFAULT 'information',
    `ale_icono` VARCHAR(16) NOT NULL DEFAULT '',
    `ale_prioridad` VARCHAR(20) NOT NULL DEFAULT 'normal',
    `ale_activo` TINYINT(1) NOT NULL DEFAULT 1,
    `ale_cooldown` INT UNSIGNED NOT NULL DEFAULT 0,
    `ale_ultimo_envio` DATETIME NULL DEFAULT NULL,
    `ale_ultimo_intento` DATETIME NULL DEFAULT NULL,
    `ale_ultimo_resultado` VARCHAR(10) NOT NULL DEFAULT '',
    `ale_created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ale_updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`ale_id`),
    UNIQUE KEY `uk_alertas_evento_codigo` (`ale_codigo`),
    KEY `idx_alertas_evento_categoria` (`ale_categoria`),
    KEY `idx_alertas_evento_activo` (`ale_activo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cab_alertas_envios` (
    `alen_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `alen_evento` VARCHAR(60) NOT NULL,
    `alen_estado` VARCHAR(20) NOT NULL DEFAULT 'sent',
    `alen_http` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `alen_error` VARCHAR(500) NOT NULL DEFAULT '',
    `alen_titulo` VARCHAR(150) NOT NULL DEFAULT '',
    `alen_contexto` TEXT NULL,
    `alen_created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`alen_id`),
    KEY `idx_alertas_envio_evento` (`alen_evento`),
    KEY `idx_alertas_envio_estado` (`alen_estado`),
    KEY `idx_alertas_envio_fecha` (`alen_created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `cab_alertas_eventos`
    (`ale_codigo`, `ale_nombre`, `ale_descripcion`, `ale_titulo`, `ale_cuerpo`,
     `ale_categoria`, `ale_severidad`, `ale_alert_type`, `ale_icono`,
     `ale_prioridad`, `ale_activo`, `ale_cooldown`)
VALUES
    ('user_registered', 'Nuevo usuario registrado', 'Se registró un usuario en el sitio público.',
     '{{emoji}} Nuevo usuario: {{full_name}}',
     'Usuario: {{full_name}} ({{user}})\nID de usuario: {{user_id}}\nCorreo: {{email}}\nTeléfono: {{phone}}\nIP: {{ip}}\nISP: {{isp}}\nASN: {{asn}}\nOrganización: {{organization}}\nUbicación: {{city}}, {{region}}, {{country}}\nNavegador: {{browser}}\nFecha: {{date}} {{time}}',
     'usuarios', 'info', 'information', 'user', 'normal', 1, 60),

    ('user_verified', 'Usuario verificó su correo', 'Un usuario confirmó su correo electrónico.',
     '{{emoji}} Correo verificado: {{user}}',
     'Usuario: {{full_name}} ({{user}})\nID de usuario: {{user_id}}\nCorreo: {{email}}\nTeléfono: {{phone}}\nIP: {{ip}}\nISP: {{isp}}\nASN: {{asn}}\nOrganización: {{organization}}\nUbicación: {{city}}, {{region}}, {{country}}\nNavegador: {{browser}}\nFecha: {{date}} {{time}}',
     'usuarios', 'info', 'information', 'check', 'normal', 1, 60),

    ('login_failed', 'Intento de inicio de sesión fallido', 'Un inicio de sesión falló por contraseña incorrecta.',
     '{{emoji}} Inicio de sesión fallido: {{user}}',
     'Usuario: {{full_name}} ({{user}})\nID de usuario: {{user_id}}\nCorreo: {{email}}\nIP: {{ip}}\nISP: {{isp}}\nASN: {{asn}}\nOrganización: {{organization}}\nUbicación: {{city}}, {{region}}, {{country}}\nNavegador: {{browser}}\nDetalle: {{detail}}\nFecha: {{date}} {{time}}',
     'seguridad', 'warning', 'warning', 'lock', 'high', 1, 300),

    ('security_2fa_lockout', 'Bloqueo temporal por 2FA', 'La cuenta fue bloqueada tras varios intentos fallidos de 2FA.',
     '{{emoji}} Bloqueo 2FA: {{user}}',
     'Usuario: {{full_name}} ({{user}})\nID de usuario: {{user_id}}\nCorreo: {{email}}\nTeléfono: {{phone}}\nIP: {{ip}}\nISP: {{isp}}\nASN: {{asn}}\nOrganización: {{organization}}\nUbicación: {{city}}, {{region}}, {{country}}\nNavegador: {{browser}}\nEstado: {{status}}\nDetalle: {{detail}}\nFecha: {{date}} {{time}}',
     'seguridad', 'danger', 'danger', 'alert', 'urgent', 1, 300),

    ('purchase_created', 'Nueva orden de compra', 'Se creó una orden de compra o suscripción.',
     '{{emoji}} Nueva compra {{order}}',
     'Orden: {{order}}\nPlan: {{plan}}\nMonto: {{amount}} {{currency}}\nEstado: {{status}}\nUsuario: {{full_name}} ({{user}})\nID de usuario: {{user_id}}\nCorreo: {{email}}\nTeléfono: {{phone}}\nIP: {{ip}}\nISP: {{isp}}\nASN: {{asn}}\nOrganización: {{organization}}\nUbicación: {{city}}, {{region}}, {{country}}\nNavegador: {{browser}}\nFecha: {{date}} {{time}}',
     'compras', 'info', 'information', 'cart', 'normal', 1, 30),

    ('payment_confirmed', 'Pago confirmado', 'Un pago fue liquidado correctamente.',
     '{{emoji}} Pago confirmado {{order}}',
     'Orden: {{order}}\nPasarela: {{gateway}}\nTransacción: {{transaction}}\nPlan: {{plan}}\nMonto: {{amount}} {{currency}}\nEstado: {{status}}\nResultado: {{result}}\nUsuario: {{full_name}} ({{user}})\nID de usuario: {{user_id}}\nCorreo: {{email}}\nTeléfono: {{phone}}\nIP: {{ip}}\nISP: {{isp}}\nASN: {{asn}}\nOrganización: {{organization}}\nUbicación: {{city}}, {{region}}, {{country}}\nNavegador: {{browser}}\nFecha: {{date}} {{time}}',
     'compras', 'info', 'information', 'money', 'normal', 1, 30),

    ('payment_failed', 'Pago rechazado o expirado', 'Un pago fue rechazado, expiró o llegó tarde.',
     '{{emoji}} Pago fallido {{order}}',
     'Orden: {{order}}\nPasarela: {{gateway}}\nTransacción: {{transaction}}\nPlan: {{plan}}\nMonto: {{amount}} {{currency}}\nEstado: {{status}}\nResultado: {{result}}\nDetalle: {{detail}}\nUsuario: {{full_name}} ({{user}})\nID de usuario: {{user_id}}\nCorreo: {{email}}\nTeléfono: {{phone}}\nIP: {{ip}}\nISP: {{isp}}\nASN: {{asn}}\nOrganización: {{organization}}\nUbicación: {{city}}, {{region}}, {{country}}\nNavegador: {{browser}}\nFecha: {{date}} {{time}}',
     'compras', 'warning', 'warning', 'warning', 'high', 1, 60),

    ('payment_fraud', 'Pago sospechoso o fraude', 'Se detectó un desajuste o intento de fraude en un pago.',
     '{{emoji}} Pago sospechoso {{order}}',
     'Orden: {{order}}\nPasarela: {{gateway}}\nTransacción: {{transaction}}\nPlan: {{plan}}\nMonto: {{amount}} {{currency}}\nEstado: {{status}}\nResultado: {{result}}\nDetalle: {{detail}}\nUsuario: {{full_name}} ({{user}})\nID de usuario: {{user_id}}\nCorreo: {{email}}\nTeléfono: {{phone}}\nIP: {{ip}}\nISP: {{isp}}\nASN: {{asn}}\nOrganización: {{organization}}\nUbicación: {{city}}, {{region}}, {{country}}\nNavegador: {{browser}}\nFecha: {{date}} {{time}}',
     'compras', 'danger', 'danger', 'alert', 'urgent', 1, 60),

    ('webhook_error', 'Error al procesar webhook de pago', 'El webhook de pago no pudo liquidar o actualizar la orden.',
     '{{emoji}} Error de webhook',
     'Origen: {{source}}\nTipo: {{type}}\nOrden: {{order}}\nEstado: {{status}}\nDetalle: {{detail}}\nUsuario: {{full_name}} ({{user}})\nCorreo: {{email}}\nIP: {{ip}}\nISP: {{isp}}\nASN: {{asn}}\nOrganización: {{organization}}\nUbicación: {{city}}, {{region}}, {{country}}\nNavegador: {{browser}}\nFecha: {{date}} {{time}}',
     'webhooks', 'danger', 'danger', 'bolt', 'high', 1, 300),

    ('critical_error', 'Error crítico del sistema', 'Una operación importante falló y requiere revisión.',
     '{{emoji}} Error crítico',
     'Origen: {{source}}\nTipo: {{type}}\nOrden: {{order}}\nEstado: {{status}}\nDetalle: {{detail}}\nFecha: {{date}} {{time}}',
     'errores', 'danger', 'danger', 'danger', 'urgent', 1, 300),

    ('test', 'Notificación de prueba', 'Mensaje manual enviado desde el módulo de alertas.',
     '{{emoji}} Prueba de alertas',
     'Mensaje: {{message}}\nUsuario: {{full_name}} ({{user}})\nID de usuario: {{user_id}}\nCorreo: {{email}}\nIP: {{ip}}\nISP: {{isp}}\nASN: {{asn}}\nOrganización: {{organization}}\nUbicación: {{city}}, {{region}}, {{country}}\nNavegador: {{browser}}\nFecha: {{date}} {{time}}',
     'sistema', 'info', 'information', 'rocket', 'normal', 1, 0);

INSERT INTO `cab_configuracion_general` (`cfg_clave`, `cfg_valor`, `cfg_tipo`, `cfg_created_at`, `cfg_updated_at`)
SELECT 'alertas_activo', '0', 'number', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `cab_configuracion_general` WHERE `cfg_clave` = 'alertas_activo');

INSERT INTO `cab_configuracion_general` (`cfg_clave`, `cfg_valor`, `cfg_tipo`, `cfg_created_at`, `cfg_updated_at`)
SELECT 'alertas_api_url', '', 'text', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `cab_configuracion_general` WHERE `cfg_clave` = 'alertas_api_url');

INSERT INTO `cab_configuracion_general` (`cfg_clave`, `cfg_valor`, `cfg_tipo`, `cfg_created_at`, `cfg_updated_at`)
SELECT 'alertas_api_key', '', 'text', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `cab_configuracion_general` WHERE `cfg_clave` = 'alertas_api_key');

INSERT INTO `cab_configuracion_general` (`cfg_clave`, `cfg_valor`, `cfg_tipo`, `cfg_created_at`, `cfg_updated_at`)
SELECT 'alertas_api_secret', '', 'text', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `cab_configuracion_general` WHERE `cfg_clave` = 'alertas_api_secret');

INSERT INTO `cab_configuracion_general` (`cfg_clave`, `cfg_valor`, `cfg_tipo`, `cfg_created_at`, `cfg_updated_at`)
SELECT 'alertas_timeout', '3', 'number', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `cab_configuracion_general` WHERE `cfg_clave` = 'alertas_timeout');

INSERT INTO `cab_menu`
    (`men_id`, `sub_men_id`, `men_nombre`, `men_descripcion`, `men_url`,
     `men_urlamigable`, `men_orden`, `men_tipo`, `men_img`, `men_imgmenu`,
     `men_fecha`, `men_hora`, `men_externo`, `men_inicio`)
SELECT 148, 0, 'Alertas del Sistema', 'Monitorea registros, compras, webhooks y errores',
       'Alertas/index', 'alertas', 10, 0, NULL, 'ki-duotone ki-notification-status',
       CURDATE(), CURTIME(), '0', 0
FROM (SELECT 1) AS seed
WHERE NOT EXISTS (
    SELECT 1 FROM `cab_menu` WHERE `men_id` = 148 OR `men_urlamigable` = 'alertas'
);

SET @alertas_menu_id := (
    SELECT `men_id` FROM `cab_menu`
    WHERE `men_id` = 148 OR `men_urlamigable` = 'alertas'
    ORDER BY `men_id` ASC
    LIMIT 1
);

INSERT INTO `cab_permisologia`
    (`mis_id`, `mis_permiso`, `mis_menu`, `mis_tipomenu`, `mis_tipoper`, `mis_activo`)
SELECT CONCAT('1000_', m.`men_id`), 1000, m.`men_id`, m.`men_tipo`,
       COALESCE((SELECT g.`per_tipo` FROM `cab_grupopermi` g WHERE g.`per_id` = 1000 LIMIT 1), 0), '1'
FROM `cab_menu` m
WHERE m.`men_id` = @alertas_menu_id
  AND NOT EXISTS (
      SELECT 1 FROM `cab_permisologia` p
      WHERE p.`mis_permiso` = 1000 AND p.`mis_menu` = m.`men_id`
  );

INSERT INTO `cab_permiaccion`
    (`acc_id`, `acc_permiso`, `acc_consultar`, `acc_incluir`, `acc_modificar`,
     `acc_eliminar`, `acc_imprimir`, `acc_extra1`, `acc_extra2`)
SELECT p.`mis_id`, 1000, 1, 1, 1, 0, 0, 0, 0
FROM `cab_permisologia` p
WHERE p.`mis_permiso` = 1000
  AND p.`mis_menu` = @alertas_menu_id
ON DUPLICATE KEY UPDATE
    `acc_consultar` = 1,
    `acc_incluir` = 1,
    `acc_modificar` = 1;

INSERT INTO `cab_configuracion_general` (`cfg_clave`, `cfg_valor`, `cfg_tipo`, `cfg_created_at`, `cfg_updated_at`)
VALUES ('permisos_version', CONCAT(UNIX_TIMESTAMP(), '.', MICROSECOND(NOW(6))), 'text', NOW(), NOW())
ON DUPLICATE KEY UPDATE `cfg_valor` = VALUES(`cfg_valor`), `cfg_updated_at` = NOW();
