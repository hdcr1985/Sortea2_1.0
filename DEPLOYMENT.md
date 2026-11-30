# DEPLOYMENT: Produccion y Variables de Entorno

**Proyecto:** Sortea2_1.0
**Actualizado:** 2026-11-07  
**Alcance:** variables de produccion, TOTP, sesiones, base de datos y checklist.  
**Documento canonico:** este archivo. `MEMORY.md` lo referencia en el ADR-030.

---

## 1. Tareas programadas

`Sortea2_1.0` **no tiene workers SMS** (`Sms_worker`, `.bat` de SMS ni tareas
de catalogo/precios). No se deben programar los `.bat` de SMS de VerifyCode2.0
contra este proyecto.

Si incluye el worker de correos promocionales:

| Tarea | Archivo | Comando | Frecuencia | Timeout | Lock |
| --- | --- | --- | --- | --- | --- |
| Promo - Mailer | `promo_mailer.bat` | `php index.php promo_mailer process` | Cada 1 minuto | 5 minutos | Si |

- El worker procesa un lote pequeno de la campana promocional mas antigua en
  cola. El tamano del lote, la pausa entre correos y el maximo por minuto se
  configuran en el formulario de la campana.
- Log: `application/logs/promo_mailer.log`. El `.bat` rota el log al superar
  10 MB.
- Requiere SMTP habilitado en **Configuracion de Correos**, `application/cache`
  escribible y `SMS_PHP_EXE` en `.env` o PHP en el `PATH`.
- Prueba sin enviar ni modificar la cola: `php index.php promo_mailer process 1`.
- En Windows Task Scheduler usar **Run whether user is logged on or not**,
  **Do not start a new instance** y reintentar cada 5 minutos hasta 3 veces.

La configuracion de Task Scheduler de SMS sigue documentada en:

```text
C:\xampp\htdocs\VerifyCode2.0\DEPLOYMENT.md
```

Si en el futuro se agrega otro worker a Sortea2_1.0, crear un documento propio
con el archivo, comando, frecuencia, cuenta, timeout, logs y variables.

---

## 2. Variables obligatorias de `.env`

El archivo `.env` es la fuente autoritativa. No subirlo al repositorio.

| Variable | Valor de produccion | Nota |
| --- | --- | --- |
| `CI_ENV` | `production` | Desactiva comportamiento de desarrollo |
| `APP_BASE_URL` | `https://dominio-real/` | Debe terminar en `/` |
| `APP_ENCRYPTION_KEY` | Clave aleatoria de 32 bytes o mas | No reutilizar el valor de ejemplo |
| `APP_EMAIL_USERAGENT` | Nombre real de la aplicacion | Identificacion de correos |
| `CURL_CA_BUNDLE` | Ruta valida al bundle CA | Necesario para pagos/HTTPS |
| `DB_HOSTNAME` | Host real de la base de datos | No usar `127.0.0.1` si la DB es remota |
| `DB_PORT` | Puerto real | Normalmente `3306` |
| `DB_DATABASE` | Base de datos de produccion | No usar la base de desarrollo |
| `DB_USERNAME` | Usuario de base de datos de minimo privilegio | No usar `root` |
| `DB_PASSWORD` | Contrasena robusta | No reutilizar la de desarrollo |
| `DB_CHARSET` | `utf8mb4` | Coincidir con la base y las tablas |
| `DB_COLLATION` | `utf8mb4_general_ci` | Coincidir con la base y las tablas |
| `SESSION_DRIVER` | `files` | Mantener el driver actual |
| `GOOGLE_APPLICATION_CREDENTIALS` | Ruta al JSON de cuenta de servicio | Fuera del webroot; necesario para GA4 Data API |
| `CURL_CA_BUNDLE` | Ruta al bundle CA | Debe existir y ser legible por el proceso PHP |
| `SESSION_COOKIE_NAME` | Nombre unico, por ejemplo `proyecto_base_session` | Evitar el valor generico |
| `SESSION_EXPIRATION` | `7200` o el valor aprobado | Segundos |
| `SESSION_SAVE_PATH` | Ruta fuera del web root y escribible | Por ejemplo `C:\sessions\proyecto_base` |
| `SESSION_MATCH_IP` | `false` | Evitar expulsiones por proxies/NAT |
| `SESSION_TIME_TO_UPDATE` | `300` | Segundos |
| `COOKIE_DOMAIN` | Dominio real | Vacio solo si se usa host-only |
| `COOKIE_PATH` | `/` | Ruta de la cookie |
| `COOKIE_SECURE` | `true` | Obligatorio con HTTPS |
| `COOKIE_HTTPONLY` | `true` | Evita acceso desde JavaScript |
| `SIMULATED_CLIENT_IP` | Vacio | Nunca dejar una IP simulada en produccion |

---

## 3. Secretos que no van en `.env`

Configurar desde la interfaz administrativa o la base de datos:

- Claves de Stripe/BTCPay en la configuracion de pasarelas.
- Servidor SMTP en **Configuracion de Correos**.
- Planes, precios y creditos en sus modulos.
- Roles y permisos en **Permisos**.
- Secretos TOTP: se generan y cifran automaticamente por usuario.

No guardar secretos en `DEPLOYMENT.md`, `MEMORY.md` ni en Git.

---

## 4. Rotacion de `APP_ENCRYPTION_KEY`

`APP_ENCRYPTION_KEY` cifra los secretos TOTP. Cambiarla invalida los secretos
existentes.

Antes de produccion:

1. Respaldar la base de datos y el `.env`.
2. Generar una clave nueva y unica para proyecto_base.
3. Si no hay usuarios con TOTP, guardar la clave y continuar.
4. Si ya hay usuarios con TOTP:
   - Implementar un script de re-cifrado con clave anterior y nueva; o
   - Desactivar/reinscribir TOTP de los usuarios afectados.
5. Actualizar el `.env`, reiniciar PHP/Apache y probar login TOTP.
6. No borrar la clave anterior hasta confirmar que no quedan secretos
   cifrados con ella.

Generacion de una clave en PowerShell 7:

```powershell
$bytes = New-Object byte[] 32
[Security.Cryptography.RandomNumberGenerator]::Fill($bytes)
[Convert]::ToHexString($bytes).ToLower()
```

No reutilizar la misma clave entre proyecto_base y VerifyCode2.0.

`application/config/config.php` conserva un fallback publico de ejemplo. No se
debe depender de el: el `.env` debe sobrescribirlo siempre.

---

## 5. PHP, servidor y permisos

| Elemento | Valor de produccion |
| --- | --- |
| `date.timezone` | `UTC` o la zona oficial aprobada |
| Reloj del servidor | Sincronizado por NTP; critico para TOTP |
| `display_errors` | `Off` |
| `log_errors` | `On` |
| `error_log` | Ruta escribible fuera del web root |
| HTTPS | Certificado valido y redireccion desde HTTP |
| Apache | `AllowOverride All` si se usa `.htaccess` |
| IIS | `web.config` con las mismas reglas de bloqueo |
| Acceso web a `.env` | Bloqueado |
| `application/logs` | Escribible por Apache |
| `application/cache` | Escribible por Apache |

---

## 6. Checklist de produccion

- [ ] Respaldar base de datos, `.env` y archivos de configuracion.
- [ ] Aplicar todas las migraciones pendientes, en orden.
- [ ] Verificar especialmente `2026-11-07_add_totp_2fa.sql`.
- [ ] Configurar `.env` de produccion.
- [ ] Rotar `APP_ENCRYPTION_KEY` y re-cifrar o reinscribir TOTP si aplica.
- [ ] Activar HTTPS, cookies seguras y CA bundle.
- [ ] Configurar NTP y zona horaria.
- [ ] Desactivar errores en pantalla y herramientas de desarrollo.
- [ ] Bloquear `.env` desde HTTP.
- [ ] Probar login normal, TOTP y codigo de recuperacion.
- [ ] Revisar `application/logs/` despues del despliegue.

---

## 7. Verificacion posterior al despliegue

1. Confirmar que la aplicacion carga con el dominio y HTTPS reales.
2. Probar login, logout, recuperacion de contrasena y TOTP.
3. Confirmar que los pagos y webhooks usan credenciales de produccion.
4. Revisar que no haya errores fatales en `application/logs/`.
5. Confirmar que el reloj del servidor esta sincronizado.

---

## 8. Rollback operativo

- Restaurar `.env` y la base de datos desde el respaldo si el cambio de clave o
  las migraciones fallan.
- Si se restaura una base con secretos TOTP cifrados, restaurar tambien la
  `APP_ENCRYPTION_KEY` con la que fueron cifrados.
- Documentar el incidente y la decision en `MEMORY.md` al cerrar.

---

## 9. Google Analytics Data API (GA4)

1. En Google Analytics, obtener el Property ID numerico desde
   `Admin > Property settings > Property ID`. No usar el Measurement ID `G-...`.
2. En Google Cloud, habilitar `analyticsdata.googleapis.com` en el proyecto
   de la cuenta de servicio.
3. Crear una cuenta de servicio y descargar su clave JSON desde
   `IAM & Admin > Service Accounts > Keys > Add key > Create new key > JSON`.
4. Guardar el JSON fuera del webroot y definir:
   `GOOGLE_APPLICATION_CREDENTIALS=C:/ruta/segura/ga4-service-account.json`
5. En GA4, agregar el correo de la cuenta de servicio en
   `Admin > Property access management` con rol `Viewer`.
6. Configurar `CURL_CA_BUNDLE` con un bundle CA existente y legible. No
   desactivar la verificacion SSL.
7. Despues de cambiar el `.env`, reciclar el Application Pool o reiniciar PHP.

Errores frecuentes:

- `403 ... has not been used in project`: habilitar Google Analytics Data API.
- `403 PERMISSION_DENIED`: agregar la cuenta de servicio como Viewer.
- `unable to get local issuer certificate`: corregir `CURL_CA_BUNDLE`.
- `Unexpected token '<'`: el endpoint devolvio HTML; revisar host, sesion o ruta.
---

## 10. Google Tag Manager (GTM)

`cab_google_analytics` admite un contenedor GTM adicional al GA4 directo.

1. Aplicar `database/2026-11-30_add_gtm_google_analytics.sql` (idempotente).
2. En **Configuracion > Google Analytics**, registrar el ID `GTM-XXXXXXXX` y
   activar el switch de GTM.
3. GTM y el seguimiento directo GA4 son excluyentes: el backend rechaza ambos
   activos para evitar doble conteo.
4. El `<noscript>` del contenedor se carga desde
   `application/views/partials/_google_analytics_body.php`, incluido justo
   despues de `<body>` en el layout principal.
