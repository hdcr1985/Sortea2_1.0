# MEMORY: Memoria y Base de Conocimiento del Proyecto Base

Este documento es la **fuente ├║nica de verdad (Single Source of Truth)** sobre la arquitectura, estado, m├│dulos, base de datos y decisiones t├®cnicas de este proyecto base. Permite que cualquier agente o desarrollador conozca de inmediato todo el contexto hist├│rico y operativo.

---

## 1. Identidad y Prop├│sito del Proyecto

- **Nombre**: Proyecto Base (Starter Kit Administrativo Metronic + CodeIgniter 3).
- **Prop├│sito**: Servir como cimiento reutilizable, seguro y modular para desarrollar **cualquier sistema personal o empresarial** (ERP, CRM, Inventarios, Facturaci├│n, Gesti├│n de Citas, Paneles de Control, etc.).
- **Regla Estricta de B├║squeda y Referencias UI**:
  - **├ÜNICO DIRECTORIO DE REFERENCIA PERMITIDO**: `c:\xampp\htdocs\proyecto_base_metronic\`.
  - Queda **terminantemente prohibido** buscar, inspeccionar o leer directorios ajenos (como `PROYECTO_NUEVO`, `rose`, etc.). Todo componente, estilo, HTML o script de referencia debe obtenerse **exclusivamente** de `proyecto_base_metronic`.
- **Pila Tecnol├│gica**:
  - **Backend**: PHP 7.4+ / 8.x con framework CodeIgniter 3.
  - **Servidor Local**: XAMPP (Apache + MySQL / MariaDB).
  - **Frontend / UI**: Metronic demo1 (Bootstrap 5, KeenIcons, DataTables, SweetAlert2, Select2, Flatpickr).
  - **Almacenamiento de Sesiones**: Archivos nativos de CodeIgniter (`ci_session*`).
  - **Manejo de Medios**: Controlador virtual seguro (`Media.php`) para evitar exposici├│n directa del sistema de archivos.

---

## 2. Decisiones de Arquitectura Registradas (ADRs)

### ADR-001: Rutas Din├ímicas desde BD vs `routes.php` Fijo
- **Decisi├│n**: Los m├│dulos del sistema NO se agregan manualmente a `application/config/routes.php`. Se registran en la tabla `cab_menu` (`men_url` y `men_urlamigable`).
- **Motivo**: Permite crear m├│dulos, renombrar URLs y asignar permisos din├ímicamente sin modificar el c├│digo fuente del framework ni reiniciar servicios.
- **Excepci├│n**: En `routes.php` ├║nicamente viven rutas p├║blicas o fijas del sistema (`login`, `logout`, `verificar-correo`, etc.).

### ADR-002: Contrato Estricto Server-Side DataTables
- **Decisi├│n**: Toda tabla administrativa debe operar en modo **server-side** a trav├®s del endpoint `tabla()` y el modelo correspondiente.
- **Formato Obligatorio**:
  ```json
  {
    "draw": 1,
    "recordsTotal": 150,
    "recordsFiltered": 25,
    "data": [ ... ]
  }
  ```
- **Regla**: `recordsTotal` es el total de registros no eliminados; `recordsFiltered` es el conteo tras aplicar el filtro `$search`. Nunca deben confundirse.

### ADR-003: Servido de Medios Protegidos v├¡a `Media.php`
- **Decisi├│n**: Los avatares y archivos de usuarios no se colocan en carpetas p├║blicas con acceso web directo.
- **Motivo**: Previene la descarga indiscriminada de archivos y ejecuci├│n de scripts maliciosos. El controlador `Media::usuario($id)` valida sesi├│n, detecta el tipo MIME real (`finfo`) e inyecta cabeceras `nosniff`.

### ADR-004: Monitor de Sesiones Activas en Tiempo Real
- **Decisi├│n**: El reporte de sesiones activas (`ReportesSesionesActivas`) NO usa una tabla hist├│rica `cab_session`. Lee directamente los archivos `ci_session*` generados por el driver de sesiones de CI.
- **Motivo**: Garantiza datos 100% reales en tiempo de ejecuci├│n, permitiendo cerrar sesiones remotamente o banear usuarios eliminando sus archivos de sesi├│n al instante.
- **Lectura concurrente (Windows)**: el driver de CI mantiene un `flock(LOCK_EX)` sobre el archivo de la petici├│n en curso; en Windows `file_get_contents()` devuelve vac├¡o. Por eso la sesi├│n propia se resuelve desde `$_SESSION` y el resto se lee con `fopen` + `flock(LOCK_SH | LOCK_NB)` y reintentos breves. Un archivo bloqueado por una petici├│n concurrente larga puede omitirse temporalmente.
- **Parseo seguro**: se usa un parser nativo del formato `clave|valor_serializado` con `unserialize(..., ['allowed_classes' => FALSE])`; no se usa `session_decode()` para no mutar `$_SESSION`.
- **Referencia opaca**: la tabla expone un `session_token` HMAC-SHA256 del nombre del archivo, nunca `ci_session<session_id>` ni la ruta f├¡sica. `detalle` compara con `hash_equals()`.
- **Autorizaci├│n**: adem├ís del chequeo de `MY_Controller`, cada endpoint llama `_autorizar_modulo()` (men├║ `sesiones-activas`); `banear` y `cerrar_sesion` exigen POST y protegen al rol con cobertura total cuando el actor no la tiene. La vista se auto-refresca cada 10 s pausando con pesta├▒a oculta, modal o SweetAlert.

### ADR-005: Protecci├│n del Rol de Cobertura Total (Admin Master)
- **Decisi├│n**: El rol con cobertura de todos los men├║s activos est├í reservado al superadministrador; en la base de datos actual es `1000`, pero el c├│digo no lo referencia por ID.
- **Motivo**: Ning├║n usuario con menor cobertura puede asignar ese rol, modificar sus cuentas ni desactivarlas. El backend compara cobertura de men├║s (`Menu_model::rol_es_master()` / `cobertura_rol()`) y la interfaz oculta las opciones.

### ADR-006: Separaci├│n de Estado Funcional y Borrado L├│gico
- **Decisi├│n**: Se utilizan dos banderas independientes:
  - `<prefijo>_status`: `1` (Activo) / `0` (Inactivo o Suspendido).
  - `<prefijo>_eliminado`: `0` (Visible) / `1` (Papelera / Borrado L├│gico).
- **Motivo**: Evita la p├®rdida accidental de datos hist├│ricos y permite reactivar registros sin corromper la integridad referencial.

### ADR-007: Consulta Preferente de Demo 10 y Uso de Demos de Metronic (`proyecto_base_metronic/dist/html/`)
- **Decisi├│n**: Al maquetar vistas, dashboards o componentes nuevos, la fuente de referencia principal y **preferida** es `c:\xampp\htdocs\proyecto_base_metronic\dist\html\demo10/`. No obstante, **queda plenamente habilitada la consulta e importaci├│n de componentes y layouts de cualquiera de los dem├ís demos** (`demo1`, `demo2`, ..., `demo9`) dentro de `proyecto_base_metronic/dist/html/`.
- **Motivo**: Aunque `demo10` concentra plantillas de alta fidelidad para tiendas, membres├¡as, perfiles y tablas administrativas, otros demos (como `demo1`, `demo2`, etc.) ofrecen barras laterales, headers, tarjetas de anal├¡tica y widgets especializados que complementan y enriquecen la interfaz.
- **Cat├ílogo de Referencia en `demo10` (Preferido)**:
  * `account/billing/`: Facturaci├│n, planes, historial de cobros.
  * `account/members/`: Roles, permisos toggle, tablas de integrantes y equipos (`team-members-datatable.html`).
  * `account/security/`: IPs permitidas, sesiones activas, logs de auditor├¡a y seguridad.
  * `store-client/`: E-commerce, inventario, cat├ílogo, productos, carrito, checkout, ├│rdenes y recibos.
  * `network/user-table/`: Tablas especializadas (`app-roster.html`, `saas-users.html`, `store-clients.html`, `visitors.html`).
  * `public-profile/`: Vistas de perfil CRM, corporativo, tarjetas y proyectos.
  * `plugins/`: Calendarios e integraciones avanzadas.
- **Otros Demos Habilitados (`dist/html/`)**:
  * `demo1/`: Layout can├│nico, sidebars oscuros/claros (`dashboards/dark-sidebar.html`), headers y widgets generales.
  * `demo2` a `demo9`: Tableros anal├¡ticos, CRM, paneles de control y vistas complementarias.
- **Procedimiento**:
  1. Revisar preferentemente `demo10` o el demo id├│neo (`demo1` a `demo9`) seg├║n el tipo de componente requerido.
  2. Extraer o adaptar la apariencia, clases CSS, badges y KeenIcons en `application/views/pages/<modulo>/index.php`.
  3. Vincular los formularios y DataTables al est├índar can├│nico server-side y endpoints de `proyecto_base`.

### ADR-008: Autenticaci├│n Social OAuth (Google & Apple)
- **Decisi├│n**: Los botones de inicio de sesi├│n con Google y Apple son completamente configurables desde `ConfiguracionTema`.
- **Comportamiento**:
  - Si ambos est├ín inactivos, la interfaz de login y registro oculta los botones y el separador, dejando ├║nicamente los campos tradicionales.
  - Si uno o ambos est├ín activos, se muestran en grilla responsiva (`col-6` si est├ín ambos, `col-12` si est├í uno).
  - Al autenticar:
    * Si el email ya existe en `cab_usuarios`, valida que est├® activo y loguea directamente registrando en `cab_bitacora` (`LOGIN_GOOGLE` / `LOGIN_APPLE`).
    * Si no existe y el registro p├║blico est├í activado, crea el usuario autom├íticamente con estado verificado (`usu_status = '1'`) y el rol p├║blico asignado, iniciando sesi├│n sin pasos intermedios.
    * Si no existe y el registro p├║blico est├í desactivado, muestra mensaje explicativo bloqueando el acceso.

### ADR-009: MY_Email y Resiliencia en Transporte SMTP
- **Decisi├│n**: Extender `CI_Email` mediante `application/libraries/MY_Email.php` para implementar negociaci├│n TLS moderna (TLS 1.2 / TLS 1.3), `stream_context` con opciones SSL seguras y detecci├│n de timeout en streams.
- **Motivo**: CodeIgniter 3 original utiliza constantes TLS obsoletas en `stream_socket_enable_crypto()` que provocan `SSL: Handshake timed out` o exceden el `max_execution_time` de 30s en PHP 8.x en entornos Windows/XAMPP locales si el servidor SMTP bloquea o retarda la negociaci├│n. Adem├ís, el flujo de recuperaci├│n de clave ahora captura excepciones de env├¡o sin interrumpir la experiencia del usuario.

### ADR-010: Redise├▒o del M├│dulo de Perfil basado en Metronic Demo 10
- **Decisi├│n**: Reestructurar la vista `application/views/pages/perfil/index.php` adoptando el patr├│n hero banner y navegaci├│n por pesta├▒as de `account/home/user-profile.html`, los controles de formulario y avatar de `account/home/settings-sidebar.html`, y las tablas de sesiones y auditor├¡a de `account/security/current-sessions.html` y `account/security/security-log.html`.
- **Mejoras**:
  1. Hero card superior con avatar de 130px, indicador de estado online, badges de rol, correo, tel├®fono y m├®tricas r├ípidas.
  2. Pesta├▒as (`Informaci├│n Personal`, `Seguridad y Clave`, `Sesiones y Actividad`) sin recarga de p├ígina.
  3. Soporte del componente nativo `KTImageInput` para previsualizaci├│n inmediata de imagen sin guardar.
  4. Selector de visibilidad de contrase├▒a (ojito) en los 3 campos de clave.

### ADR-011: Autenticaci├│n de Dos Pasos (2FA) Demo10 Classic y Mitigaci├│n de Fuerza Bruta
- **Decisi├│n**: Implementar la verificaci├│n 2FA basada en Metronic Demo10 Classic (`application/views/auth/dos_factores.php`) con inputs PIN compactos en una sola l├¡nea, avance y retroceso autom├ítico, soporte de pegado r├ípido (paste de 6 d├¡gitos) y protecci├│n estricta contra fuerza bruta a nivel de base de datos.
- **Mecanismo de Seguridad Anti-Fuerza Bruta**:
  1. **L├¡mite de Intentos**: M├íximo 5 intentos consecutivos fallidos de verificaci├│n del c├│digo token.
  2. **Bloqueo Persistente en BD**: En la tabla `cab_usuarios` se registran `usu_2fa_intentos` y `usu_2fa_bloqueado_hasta = DATE_ADD(NOW(), INTERVAL 15 MINUTE)`. Al persistirse en base de datos, el atacante no puede eludir el bloqueo abriendo nuevas ventanas en inc├│gnito o cambiando de sesi├│n.
  3. **Comportamiento Progresivo**:
     - Intentos 1 al 4: Notifica al usuario en pantalla la cantidad de intentos restantes antes del bloqueo de seguridad.
     - 5┬░ intento fallido: Bloquea la cuenta por 15 minutos, expulsa la sesi├│n temporal 2FA, env├¡a un correo de alerta de seguridad inmediata (`_enviar_alerta_bloqueo_2fa`) y redirige al login con el tiempo de espera.
  4. **Protecci├│n en Todos los Puntos de Entrada**: `autenticar()`, `dos_factores()`, `verificar_factor()` y `reenviar_factor()` verifican si existe un bloqueo activo antes de procesar cualquier acci├│n.
  5. **Autocuraci├│n**: Al cumplirse el plazo de 15 minutos o al introducir el c├│digo correcto, los contadores se restablecen autom├íticamente (`usu_2fa_intentos = 0`, `usu_2fa_bloqueado_hasta = NULL`).
  6. **Auditor├¡a Completa**: Registros detallados en `cab_bitacora` (`LOGIN_2FA_FALLIDO`, `LOGIN_2FA_BLOQUEO_FUERZA_BRUTA`, `LOGIN_2FA_BLOQUEADO`, `LOGIN_2FA`).
  5. **Tablas con estilo Metronic nativo**:
     - *Inicios de Sesi├│n Recientes* (`current-sessions.html`): `table-row-dashed table-row-gray-200 align-middle`, iconos din├ímicos de navegadores (Chrome, Firefox, Safari, Edge, Android), badge con vi├▒eta (`bullet-dot`) y fecha relativa + exacta.
     - *Registro de Seguridad y Auditor├¡a* (`security-log.html`): columnas estructuradas (*Evento*, *Acci├│n y Detalle*, *IP Origen*, *Navegador*, *Fecha/Hora*), filas con micro-interacci├│n hover (`hover-elevate-up`) y badges seg├║n severidad/tipo de acci├│n.

### ADR-011: Estandarizaci├│n de Tablas Administrativas y Directorio de Referencia
- **Decisi├│n 1 (Directorio de Referencia Exclusivo)**: ├Ünicamente est├í permitido consultar el proyecto hermano `c:\xampp\htdocs\proyecto_base_metronic\`. Queda terminantemente prohibido acceder o solicitar acceso a directorios ajenos (`PROYECTO_NUEVO`, `rose`, etc.).
- **Decisi├│n 2 (Dise├▒o de Tablas y Acciones Metronic)**: Todas las tablas administrativas (`Usuarios`, `Perfil`, etc.) deben adoptar la estructura visual de Metronic Demo 10 (`network/user-table/saas-users.html` y `account/members/team-members-datatable.html`):
  1. Card contenedora: `card card-flush shadow-sm` con buscador integrado en el header (`card-title`).
  2. Encabezado de tabla: `table table-row-dashed table-row-gray-200 align-middle gs-0 gy-4` con `text-start text-gray-500 fw-bold fs-7 text-uppercase gs-0 border-bottom border-gray-200`.
  3. Estado: Badges con vi├▒eta (`bullet bullet-dot bg-success/danger me-1`).
  4. Acciones: Botones compactos con elevaci├│n sutil (`shadow-xs`), tooltips nativos de Bootstrap y badge protegido con icono para registros de alta jerarqu├¡a.

### ADR-012: M├│dulo N├║cleo de Configuraci├│n General y Control Global
- **Decisi├│n**: Implementar un m├│dulo maestro `ConfiguracionGeneral` respaldado por la tabla clave-valor `cab_configuracion_general` para centralizar:
  1. **Identidad Corporativa**: Nombre comercial, identificaci├│n fiscal (RIF/Tax ID), canales de soporte (correo, tel├®fono, WhatsApp) y direcci├│n f├¡sica.
  2. **Configuraci├│n Multi-Moneda y Tasas**: Moneda principal (ej. USD, $), moneda secundaria (ej. VES, Bs.) y tasa de cambio del d├¡a, listas para ser consumidas por cualquier m├│dulo de ventas, rifas o recargas.
  3. **Modo de Mantenimiento Global**: Switch que restringe el acceso a todo el sistema a roles sin cobertura total mostrando una pantalla con t├¡tulo y mensaje personalizados, permitiendo a los roles con cobertura total seguir operando.
  4. **Banner Global de Avisos**: Cintillo informativo configurable (tipo de alerta: info, warning, danger, success) que se proyecta en la parte superior de todas las pantallas protegidas a trav├®s de `MY_Controller` y `main.php`.
- **Dise├▒o**: Basado en `account/home/company-profile.html` de Metronic Demo 10 con cards `card-flush`, switch components y validaci├│n server-side.

### ADR-013: Arquitectura del Sidebar Oscuro Demo 1 y su Integraci├│n con el Sistema de Temas Din├ímicos
- **Decisi├│n**: Adoptar la estructura visual, dimensiones y micro-interacciones del sidebar oscuro de Metronic Demo 1 (`proyecto_base_metronic/dist/html/demo1/dashboards/dark-sidebar.html`) centralizado en `assets/css/demo1-dark-sidebar.css` y `application/views/partials/_sidebar.php`, garantizando al mismo tiempo la **configurabilidad total** desde el m├│dulo `ConfiguracionTema`.
- **Componentes y Estilo Metronic Demo 1**:
  1. **Estructura y Dimensiones**: Ancho can├│nico de 280px (80px al colapsar), cabecera de 70px con l├¡nea divisoria s├│lida y soporte responsivo completo (`data-kt-drawer`).
  2. **Bot├│n Toggle Flotante**: Bot├│n circular de 30x30px (`app-sidebar-toggle`) posicionado directamente sobre el borde divisorio derecho, con fondo blanco, sombra sutil (`box-shadow: 0 1px 4px rgba(0,0,0,0.12)`), borde de 1px e icono `ki-black-left-line`.
  3. **Hover Refinado**: Reemplazo de bloques opacos invasivos por un efecto moderno con fondo transl├║cido (`rgba(255, 255, 255, 0.05)`), texto en brillo activo e icono iluminado con el color primario/activo.
  4. **├ürbol de Submen├║s**: L├¡nea vertical de jerarqu├¡a (`border-left: 1px solid var(--demo1-sidebar-border)`) con vi├▒etas circulares de 6px (`.menu-bullet`) que escalan e iluminan en hover y activo.
  5. **Submen├║ Activo en P├¡ldora**: Resaltado estilizado con fondo transl├║cido al 15% y borde al 25% del color activo configurado.
- **Contrato de Configurabilidad Total (Tema Din├ímico)**:
  - Todas las variables CSS del sidebar consumen los valores din├ímicos administrados en `cab_configuracion_tema` v├¡a `Configuracion_tema_model.php`:
    * `sidebar_bg_color` ÔåÆ `--app-sidebar-bg` / `--demo1-sidebar-bg`: Fondo del sidebar.
    * `sidebar_text_color` ÔåÆ `--app-sidebar-text` / `--demo1-sidebar-text`: Color de t├¡tulos y men├║s inactivos.
    * `sidebar_active_bg_color` ÔåÆ `--app-sidebar-active-bg` / `--demo1-sidebar-primary`: Fondo del ├¡tem activo ra├¡z, p├¡ldora de submen├║s activos, icono activo/hover y vi├▒etas.
    * `sidebar_active_text_color` ÔåÆ `--app-sidebar-active-text` / `--demo1-sidebar-active-text`: Color de texto del ├¡tem activo y texto en hover.
    * `sidebar_width_px` ÔåÆ `--app-sidebar-width` / `--demo1-sidebar-width`: Ancho del sidebar y desplazamiento del layout.
    * `sidebar_font_weight` ÔåÆ `--app-sidebar-font-weight` / `--demo1-sidebar-font-weight`: Peso tipogr├ífico del men├║.
    * `dashboard_logo_height_px` ÔåÆ `--app-dashboard-logo-height`: Altura del logo principal en la cabecera.
  - Se eliminaron las reglas inline r├¡gidas con `!important` que bloqueaban la personalizaci├│n o ensuciaban el hover, manteniendo un puente desacoplado entre el CSS de Demo 1 y el generador de estilos en tiempo de ejecuci├│n.

### ADR-014: Trazabilidad y Registro Obligatorio en Bit├ícora en Todo Nuevo M├│dulo
- **Decisi├│n**: **ABSOLUTAMENTE TODOS los m├│dulos nuevos** que se creen en el sistema (administrativos, operativos, comerciales, inventarios, facturaci├│n, etc.) **DEBEN registrar en `cab_bitacora`** cada una de las mutaciones o eventos de cambio de estado a trav├®s del helper nativo de `MY_Controller`:
  ```php
  $this->bitacora($accion, $detalle);
  ```
- **Reglas Estrictas de Implementaci├│n**:
  1. **Nomenclatura Est├índar de `$accion`**: Formato `<MODULO>_<OPERACION>` en may├║sculas (ejemplos: `CLIENTE_CREAR`, `CLIENTE_ACTUALIZAR`, `CLIENTE_ELIMINAR`, `VENTA_PROCESAR`, `PRODUCTO_STOCK_AJUSTAR`, `PEDIDO_CAMBIAR_ESTADO`).
  2. **Contenido Obligatorio de `$detalle`**: Debe especificar como m├¡nimo el identificador (`ID`) del registro impactado y un resumen legible de los campos clave o el cambio realizado (ejemplo: `ID: 120 | Nombre: Juan P├®rez | RIF: V-12345678 | Acci├│n: Registro creado`).
  3. **M├®todos Mutadores Afectados**: Todo m├®todo que altere la base de datos (`crear()`, `actualizar()`, `eliminar()`, cambio de switches de estado, etc.) debe invocar `bitacora()` **inmediatamente despu├®s de confirmar la persistencia exitosa** y antes de retornar la respuesta JSON.
- **Motivo**: Garantizar auditor├¡a forense integral, trazabilidad de responsabilidades (usuario, fecha, hora, direcci├│n IP) y transparencia operativa en cualquier vertical construida sobre este proyecto base.

### ADR-015: Estandarizaci├│n de Botones de Acci├│n Compactos (btn-sm) e Iconograf├¡a Obligatoria
- **Decisi├│n 1 (Tama├▒o Compacto `btn-sm`)**: Todos los botones de acci├│n del sistema (Guardar, Cancelar, Enviar, Actualizar, Volver, etc.), tanto en modales (`modal-footer`), como en tarjetas de configuraci├│n y barras de herramientas (`card-toolbar` / `card-footer`), **deben utilizar obligatoriamente el modificador de tama├▒o compacto `btn-sm`** (ejemplos: `btn btn-sm btn-primary`, `btn btn-sm btn-light`, `btn btn-sm btn-light-primary`).
- **Decisi├│n 2 (Iconograf├¡a Obligatoria en Botones con Texto)**: **Absolutamente todo bot├│n de acci├│n que contenga texto DEBE incluir un icono de la librer├¡a KeenIcons (`ki-duotone`) representativo de la acci├│n que realiza**:
  * **Guardar / Confirmar**: `<i class="ki-duotone ki-check fs-4 me-1"><span class="path1"></span><span class="path2"></span></i>`
  * **Cancelar**: `<i class="ki-duotone ki-cross fs-4 me-1"><span class="path1"></span><span class="path2"></span></i>`
  * **Volver**: `<i class="ki-duotone ki-arrow-left fs-4 me-1"><span class="path1"></span><span class="path2"></span></i>`
  * **Enviar**: `<i class="ki-duotone ki-send fs-4 me-1"><span class="path1"></span><span class="path2"></span></i>`
  * **Actualizar Clave / Seguridad**: `<i class="ki-duotone ki-key fs-4 me-1"><span class="path1"></span><span class="path2"></span></i>`
  * **Nuevo Registro**: `<i class="ki-duotone ki-plus fs-4 me-1"><span class="path1"></span><span class="path2"></span></i>`
  * **Exportar**: `<i class="ki-duotone ki-exit-up fs-4 me-1"><span class="path1"></span><span class="path2"></span></i>`
  * **Eliminar**: `<i class="ki-duotone ki-trash fs-4 me-1"><span class="path1"></span><span class="path2"></span></i>`
- **Prohibici├│n**: Queda terminantemente prohibido utilizar botones de tama├▒o por defecto sin `btn-sm`, botones con padding sobredimensionado (`px-6 py-3`), o botones con texto plano sin icono en acciones de formularios o modales.
- **Motivo**: Mantener una interfaz refinada, compacta, profesional y visualmente autoexplicativa coherente con Metronic Demo 10.

### ADR-016: Adaptaci├│n y Visibilidad de ├ìconos en Colapso del Sidebar Metronic Demo 1
- **Decisi├│n**: El colapso del sidebar mediante `#kt_app_sidebar_toggle` (`body[data-kt-app-sidebar-minimize="on"]`) adapta integralmente la interfaz tanto en modo retra├¡do (80px) como en expansi├│n flotante por hover:
  1. **Adaptaci├│n de Contenedores Globales**: En pantallas de escritorio (`min-width: 992px`), `.app-wrapper` y `.app-header` transicionan fluidamente a `margin-left: 80px` y `left: 80px` (sin dejar espacios vac├¡os respecto al sidebar).
  2. **Contenedores y Centrado de ├ìconos con Separaci├│n Vertical**: `#kt_app_sidebar_menu_wrapper`, `#kt_app_sidebar_menu_scroll` y `.menu` adaptan su ancho al 100% (80px), y cada enlace (`.menu-link`) se convierte en una baldosa cuadrada centrada de 44x44px (`border-radius: 8px`). Los ├¡tems cuentan con una generosa separaci├│n vertical (`gap: 14px` en colapso, `gap: 8px` en expandido) para evitar que se vean amontonados. El ├¡cono KeenIcons se mantiene centrado (20px), perfectamente visible y con sus colores configurados.
  3. **Ocultamiento Limpio y Flecha de Acorde├│n (`menu-arrow`)**: T├¡tulos (`.menu-title`), flechas (`.menu-arrow`), submen├║s (`.menu-sub-accordion`) y encabezados se ocultan limpiamente en colapso (`display: none !important`), mientras que en modo expandido y hover `.menu-arrow:after` renderiza un chevron SVG n├¡tido y visible (`background-color: rgba(255, 255, 255, 0.6)`) que rota 90┬░ hacia abajo (`rotate(90deg)`) y se ilumina en blanco al abrir el submen├║ (`.show`).
  4. **Logos y Bot├│n Toggle**: Oculta el logo extendido y centra el logo compacto (`.app-sidebar-logo-minimize`). El bot├│n `#kt_app_sidebar_toggle` mantiene su acabado limpio y neutro original en blanco/gris (sin tintes de color), incorporando el ├¡cono moderno de doble chevron (`ki-duotone ki-double-left`) que rota 180┬░ indicando con precisi├│n la direcci├│n de repliegue/expansi├│n.
  5. **Expansi├│n al Posicionar Cursor (Hover Expansion)**: Al pasar el cursor sobre el sidebar colapsado, este se expande a 280px con sombra `0 0 32px rgba(0,0,0,0.45)`, mostrando temporalmente los textos y men├║s sin desplazar el contenido del layout, y repleg├índose suavemente al retirar el cursor.

### ADR-017: Barra Superior: Foto de Perfil (shrink-0), Men├║ de Usuario y Notificaciones estilo Metronic Demo 1
- **Decisi├│n**: Modernizar la cabecera del sistema (`application/views/partials/_header.php`) y los estilos complementarios en `assets/css/demo1-dark-sidebar.css` siguiendo con total fidelidad el dise├▒o de **Metronic Demo 1** (`demo1/index.html`):
  1. **Disparador de Foto de Usuario (`shrink-0`)**:
     - Contenedor con la clase `.shrink-0` y activaci├│n por click/hover.
     - Foto de 36px (`.topbar-avatar-user`) o iniciales fallback (`.topbar-avatar-user-initial`) con anillo de conexi├│n verde esmeralda id├®ntico a Demo 1 (`border: 2px solid #22c55e`), y efecto de resplandor `box-shadow` al estar en hover o desplegado (`.shrink-0.open` / `.shrink-0.show`).
  2. **Men├║ Desplegable de Usuario (`kt-dropdown-menu` / `menu-sub-dropdown`)**:
     - Cabecera compacta con foto de 36px, nombre de usuario, correo electr├│nico y badge outline din├ímico con el rol (`Admin Master` / perfil actual).
     - ├ìtems de navegaci├│n con KeenIcons (`Mi Perfil` con `ki-profile-circle`, `Configuraci├│n` con `ki-setting-2`).
     - Fila interactiva de Modo Oscuro con interruptor switch (`#kt_user_menu_dark_mode_toggle`) que alterna din├ímicamente entre `light` y `dark` persistiendo en `localStorage`.
     - Bot├│n de cierre de sesi├│n estilizado (`btn btn-sm btn-outline btn-outline-default`) con icono obligatorio `ki-exit-right`.
  3. **Disparador y Men├║ de Notificaciones**:
     - Bot├│n circular fantasma de 35px con icono `ki-notification-status`, punto indicador animado (`animation-blink`) y contador de insignias.
     - Men├║ con cabecera, bot├│n de marcado de lectura, pesta├▒as de filtrado ("Todas" y "No le├¡das"), contenedor con scroll y pie de enlace a la vista completa con icono `ki-eye`.

### ADR-018: Gesti├│n de Paletas de Alto Contraste (Claro y Oscuro) en Configuraci├│n del Tema
- **Decisi├│n**: Separar y organizar integralmente los colores del sistema en dos pesta├▒as dentro del m├│dulo `ConfiguracionTema` (*Modo Claro* y *Modo Oscuro*), dotando a la barra superior (`#kt_app_header`), sidebar, footer y login de variables independientes para ambos modos.
- **Valores por Defecto (Inspirados en Metronic Demo 1 y Demo 10)**:
  * **Modo Oscuro**:
    - `dark_primary_color`: `#1B84FF` (azul vibrante Metronic).
    - `dark_button_hover_color`: `#056EE9`.
    - `dark_header_bg_color`: `#0D0E12` (header oscuro can├│nico con borde `rgba(255, 255, 255, 0.07)` y sin sombras blancas).
    - `dark_header_text_color`: `#FFFFFF` (texto y botones de alto contraste).
    - `dark_sidebar_bg_color`: `#0F1014` (sidebar Demo 1).
    - `dark_sidebar_text_color`: `#9A9CAE`.
    - `dark_sidebar_active_bg_color`: `#1B84FF`.
    - `dark_sidebar_active_text_color`: `#FFFFFF`.
    - `dark_footer_bg_color`: `#0D0E12`.
    - `dark_footer_text_color`: `#78829D`.
    - `dark_body_bg_color`: `#0F1014`.
    - `dark_login_card_bg_color`: `#15171C`.
- **Implementaci├│n T├®cnica**:
  1. `cab_configuracion_tema`: Nuevas claves almacenadas y migradas en `database/2026-10-25_add_dark_mode_colors_cab_configuracion_tema.sql`.
  2. `Configuracion_tema_model::build_theme_css()`: Genera din├ímicamente las variables CSS bajo `:root, [data-bs-theme="light"]` y `[data-bs-theme="dark"]`, permitiendo una alternancia instant├ínea sin recarga al accionar el switch de la barra superior.
  3. Vista `pages/configuracion_tema/index.php`: Pesta├▒as Metronic `nav-line-tabs` con selector interactivo de color e indicaci├│n visual de c├│digo hexadecimal.
  4. **Regla Obligatoria para Nuevos M├│dulos**: Todo nuevo m├│dulo debe maquetarse sin colores fijos quemados (`style="background: #fff"`, `style="color: #000"`), empleando clases utilitarias sem├ínticas de Bootstrap/Metronic (`text-gray-900`, `text-muted`, `bg-body`, `card card-flush`, `table-row-dashed`) o variables CSS de tema (`var(--bs-primary)`, `var(--bs-body-bg)`), garantizando una adaptaci├│n autom├ítica e impecable tanto en Modo Claro como en Modo Oscuro.

### ADR-019: Grupos de Destinatarios Segmentados en Correos Promocionales
- **Decisi├│n**: Extender el m├│dulo `CorreosPromocionales` con capacidad para crear, editar, eliminar y aplicar grupos de usuarios segmentados (ej. "Usuarios M├ís Activos", "Clientes VIP", "Administradores") para seleccionar destinatarios en masa con un solo clic.
- **Estructura de Datos**:
  - `cab_correo_grupos`: `cgr_id`, `cgr_nombre`, `cgr_descripcion`, `cgr_color`, `cgr_status`, `cgr_eliminado`, marcas de tiempo.
  - `det_correo_grupos_usuarios`: `dgu_id`, `dgu_grupo_id`, `dgu_usuario_id VARCHAR(50)`, `dgu_created_at`.
- **Implementaci├│n**:
  1. **Barra de Pills Din├ímica**: Renderiza los grupos activos con distintivos de color y conteo de miembros. Al hacer clic en un pill, marca autom├íticamente todos los destinatarios correspondientes mediante `/CorreosPromocionales/grupo_usuarios/:id` y actualiza el contador global.
  2. **Modal Gestionar Grupos (`#modal_grupos`)**: Pesta├▒as para ver mis grupos (con opciones de usar, editar o eliminar con SweetAlert) y pesta├▒a para crear/editar con buscador de usuarios y selecci├│n masiva.
  3. **Auditor├¡a**: Registra eventos en `cab_bitacora` (`CORREO_GRUPO_CREAR`, `CORREO_GRUPO_ACTUALIZAR`, `CORREO_GRUPO_ELIMINAR`).
  4. **Migraci├│n SQL y Auto-curaci├│n**: `database/2026-10-25_create_cab_correo_grupos.sql` y `database/2026-10-25_alter_det_correo_grupos_usuarios_varchar.sql` con auto-aseguramiento en tiempo de ejecuci├│n en `asegurar_tablas_grupos()`.

### ADR-020: Convenci├│n Estricta de Identificadores de Usuario Alfanum├®ricos (`usu_id VARCHAR`)
- **Decisi├│n**: En `cab_usuarios`, los identificadores de usuario (`usu_id`) se generan con ceros a la izquierda (formato alfanum├®rico fijo de longitud 6, ej. `"000001"`, `"000002"`).
- **Regla de Integridad**:
  - Toda tabla relacional o de detalle que guarde una referencia a un usuario debe definir el campo como `VARCHAR(50) NOT NULL` (nunca `INT` o `BIGINT`), para evitar la truncaci├│n o p├®rdida de los ceros a la izquierda.
  - En backend (controladores y modelos PHP), se debe tratar el ID siempre como `string` (mediante `trim((string)$uid)` o `strval()`), prohibiendo expresamente el casteo `(int)$uid`.
  - En vistas HTML y frontend JavaScript, los valores de checkboxes y opciones deben imprimirse como cadena (`value="<?php echo htmlspecialchars((string)$dest['usu_id']); ?>"`) y compararse como strings normalizados (`String(id).trim()`).

### ADR-021: Control de Sesiones por Inactividad Real (Sliding Expiration) y Mitigaci├│n de Concurrencia CI3
- **Decisi├│n**: La expiraci├│n de la sesi├│n se rige exclusivamente por el tiempo de **inactividad real del usuario**, y nunca por un plazo fijo desde el inicio de sesi├│n.
- **Implementaci├│n T├®cnica**:
  1. **Sliding Expiration en `MY_Controller::_verificar_sesion()`**:
     - Cada interacci├│n genuina del usuario actualiza la marca de tiempo `last_activity` y desliza la expiraci├│n de la cookie del navegador mediante `_renovar_cookie_sesion()`.
     - Si el tiempo transcurrido desde `last_activity` supera el l├¡mite configurado (`sesion_inactividad_minutos` de `ConfiguracionGeneral` o `SESSION_EXPIRATION`), la sesi├│n se destruye y se redirige a `login?expired=1` (o c├│digo HTTP 401 en AJAX).
  2. **Aislamiento de Sondeos en Segundo Plano (`X-Background-Poll`)**:
     - Las consultas autom├íticas como el feed de notificaciones cada 60s env├¡an la cabecera `X-Background-Poll: 1`. Esto permite verificar que la sesi├│n siga viva sin renovar artificialmente `last_activity` si el usuario abandon├│ el equipo.
  3. **Heartbeat de Interacci├│n en Cliente (`_scripts.php`)**:
     - Un detector pasivo en JavaScript (`mousemove`, `keydown`, `mousedown`, `scroll`, `touchstart`) env├¡a un ping liviano a `/ping-sesion` como m├íximo cada 2 minutos mientras el usuario interact├║a, protegiendo tareas largas de redacci├│n o edici├│n sin necesidad de recargar la p├ígina.
  4. **Eliminaci├│n de Condiciones de Carrera (`SESSION_TIME_TO_UPDATE=0`)**:
     - Se desactiv├│ la regeneraci├│n autom├ítica de ID de sesi├│n a mitad de uso (`SESSION_TIME_TO_UPDATE=0`), eliminando la creaci├│n de sesiones vac├¡as hu├®rfanas por concurrencia AJAX. La regeneraci├│n se realiza de forma segura y ├║nica al autenticar con ├®xito en `Auth.php` (`$this->session->sess_regenerate(FALSE)`).
  5. **Configuraci├│n Din├ímica en `ConfiguracionGeneral`**:
     - Se incorpor├│ el control visual `Tiempo de Inactividad de Sesi├│n` en `ConfiguracionGeneral` (120 minutos por defecto, editable entre 5 y 1440 min).





### ADR-022: M├│dulo de Plantillas de Correo Transaccionales (`PlantillasCorreo`)
- **Decisi├│n**: Centralizar y dinamizar los correos del sistema en la tabla `cab_plantillas_correo` (`BIENVENIDA`, `RECUPERAR_CLAVE`, `VERIFICAR_CORREO`, `LOGIN_2FA`, `AVISO_SEGURIDAD_IP`), permitiendo al administrador editar el asunto, cuerpo HTML con CKEditor 5, botones CTA y footer sin tocar c├│digo fuente.
- **Caracter├¡sticas**:
  - P├¡ldoras clicables de variables din├ímicas (`{usuario_nombre}`, `{enlace_accion}`, `{codigo_verificacion}`, `{empresa_nombre}`, etc.).
  - Previsualizador responsivo con conmutador Desktop (600px) y M├│vil (375px).
  - Env├¡o de prueba inmediato a cualquier direcci├│n usando el transporte SMTP configurado.
  - Integraci├│n nativa con `Auth.php` para que los flujos de recuperaci├│n y verificaci├│n usen las plantillas din├ímicas con fallback seguro a archivos PHP.
  - Protecci├│n de plantillas del sistema (no pueden ser eliminadas, solo desactivadas o editadas).

---

### ADR-023: Endurecimiento de Seguridad Integral (RBAC, CSRF, Sesiones, Correo y Cabeceras)

- **Fecha**: 2026-10-28.
- **Contexto**: La auditor├¡a encontr├│ bypass de RBAC por URL directa, ausencia de
  CSRF global, contrase├▒as heredadas en MD5, OAuth sin 2FA, verificaci├│n TLS
  desactivada en SMTP, XSS en plantillas/preview, archivos sensibles servidos
  p├║blicamente y un rol de registro p├║blico (`1002`) con CRUD sobre Usuarios.
- **Decisi├│n 1 ÔÇö RBAC deny-by-default**: `MY_Controller::_verificar_acceso_url()`
  resuelve el m├│dulo actual desde el snapshot de men├║s de la sesi├│n
  (`menu_estructura`) comparando la URL con `men_url`/`men_urlamigable`. Si el
  m├│dulo no est├í en la estructura del rol, se bloquea. El rol con cobertura
  total es la ├║nica excepci├│n global. `media`, `errors`, `perfil`, `dashboard`,
  `logout`, `ping-sesion`, `sin-permisos` y `mantenimiento` son rutas libres; el
  feed de notificaciones se declara en `$metodos_libres`.
- **Decisi├│n 2 ÔÇö Autorizaci├│n por acci├│n**: Todo endpoint de mutaci├│n debe llamar
  `autorizar_accion('incluir|consultar|modificar|eliminar', 'Mensaje')` despu├®s
  de validar que sea AJAX/POST. El men├║ se resuelve por la URL del m├│dulo, sin
  IDs. Aplicado en `Usuarios`, `Menus`, `Permisos`, `Notificaciones`,
  `ConfiguracionTema`, `ConfiguracionCorreos`, `CorreosPromocionales`,
  `ConfiguracionGeneral`, `PlantillasCorreo`, `ReportesSesionesActivas`,
  `ReportesBitacora` y `ReportesLogins`. Toda mutaci├│n exige POST (GET devuelve
  405/404); `Permisos` impide que un rol sin cobertura total modifique el rol
  maestro.
- **Decisi├│n 3 ÔÇö Jerarqu├¡a de roles**: `Usuarios` y `Permisos` comparan la
  cobertura de men├║s de los roles (`Menu_model::cobertura_rol()`), no IDs:
  nadie asigna roles de cobertura igual o superior a la propia, nadie gestiona
  cuentas de cobertura igual/superior (salvo la propia) y solo el rol con
  cobertura total cambia la clave de otro usuario. Un usuario no puede cambiar
  su propio rol.
- **Decisi├│n 4 ÔÇö Registro p├║blico**: La configuraci├│n
  `public_registration_role_id` apunta actualmente al rol `1002`; el rol `1004`
  ("Registrado") solo existe en `cab_permisologia` y no en `cab_grupopermi`, por
  lo que no es asignable. `rol_registro_publico_valido()` exige rol activo, no
  maestro y sin men├║s administrativos sensibles (resueltos por
  `men_urlamigable`). Migraci├│n:
  `database/2026-10-28_security_hardening_rbac.sql` (idempotente).
- **Decisi├│n 5 ÔÇö CSRF global**: `csrf_protection=TRUE` con token `csrf_token`,
  cookie `csrf_cookie`, sin regeneraci├│n por petici├│n y exclusi├│n ├║nicamente de
  los flujos de `Auth`. `partials/_csrf.php` publica `csrf-name`/`csrf-token` e
  inyecta el token en `fetch`, `XMLHttpRequest` y formularios POST del mismo
  origen. Se incluye desde `partials/_head.php` y `auth/_auth_top.php`.
- **Decisi├│n 6 ÔÇö Contrase├▒as**: Se acepta MD5 solo para cuentas heredadas,
  comparando con `hash_equals` y re-hasheando inmediatamente a
  `password_hash(PASSWORD_DEFAULT)`; tambi├®n se re-hashea cuando
  `password_needs_rehash()` lo indica. Las claves nuevas se guardan siempre con
  `password_hash`.
- **Decisi├│n 7 ÔÇö OAuth**: Un usuario con `usu_2fa=1` no puede entrar por Google o
  Apple; debe usar usuario/contrase├▒a + 2FA. El `id_token` de Apple se verifica
  criptogr├íficamente (RS256, JWKS de Apple con cach├® de 1 h, `iss`, `aud`, `exp`
  e `iat`), no solo se decodifica.
- **Decisi├│n 8 ÔÇö Correo**: `MY_Email` verifica TLS por defecto
  (`MAIL_VERIFY_PEER=1`); solo un servidor heredado puede desactivarlo por
  entorno. La clave SMTP nunca se imprime en la vista: el campo queda vac├¡o con
  placeholder y, si se env├¡a vac├¡o, el controlador conserva la clave guardada.
- **Decisi├│n 9 ÔÇö XSS en correo**: El cuerpo de plantillas se sanitiza al guardar
  (elimina `script/iframe/object/embed/form/meta/link/base`, manejadores `on*` y
  esquemas `javascript:`/`data:`/`vbscript:`). La previsualizaci├│n se sirve con
  `Content-Security-Policy: sandbox; default-src 'none'`. Los SweetAlert usan
  `text:` en lugar de `html:` cuando interpolan datos del usuario.
- **Decisi├│n 10 ÔÇö Archivos y cabeceras**: `.htaccess` (Apache) y `web.config`
  (IIS) bloquean `.env*`, `composer.*`, `MEMORY.md`, `AGENTS.md`, `README.md`,
  `web.config`, `*.sql|md|ini|log|lock|bak|dist|swp|old` y los directorios
  `application`, `system`, `database`, `.git`, `upload`. Las cabeceras
  `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`,
  `Permissions-Policy`, `X-Permitted-Cross-Domain-Policies` y
  `Cross-Origin-Opener-Policy` se env├¡an desde el servidor web para cubrir
  est├íticos; `hooks/Security_headers.php` agrega CSP, HSTS (solo HTTPS) y elimina
  `X-Powered-By` en respuestas din├ímicas.
- **Regla para m├│dulos nuevos**: registrar el men├║ en `cab_menu`, asignarlo en
  `cab_permisologia`, crear su fila en `cab_permiaccion`, llamar
  `autorizar_accion()` en cada mutaci├│n, usar `partials/_csrf.php` (ya incluido
  por el layout) y no introducir colores r├¡gidos ni HTML sin escapar.
- **Validaci├│n ejecutada el 2026-10-28**:
  - `php -l` sobre 139 archivos PHP: 0 errores.
  - `.env`, `MEMORY.md`, `database/*.sql` y `application/*`: HTTP 403.
  - Rol `1004`: dashboard 200; `Usuarios`, `Menus` y `ConfiguracionGeneral`
    redirigen a `sin-permisos`; `notificaciones/feed` responde 200.
  - Rol `1001`: reportes (93/115) y correos promocionales (118) 200; m├│dulos de
    administraci├│n 403/redirecci├│n.
  - Rol `1000`: Usuarios, Men├║s, Permisos, Configuraci├│n y Notificaciones 200.
  - POST AJAX sin token CSRF: 403; con token pero sin permiso: 403 JSON.
  - GET a endpoints de mutaci├│n (`Usuarios/eliminar`, `Menus/eliminar`,
    `Permisos/eliminar`, `PlantillasCorreo/eliminar`,
    `Notificaciones/eliminar`, `CorreosPromocionales/grupo_eliminar`): 405.
  - `Perfil/guardar` y `Perfil/cambiar_clave` por GET: 404; solo aceptan POST.
  - El usuario temporal de QA (`999999`) fue eliminado al terminar.


### ADR-024: Visor de Errores del Log de CodeIgniter

- **Fecha**: 2026-10-28.

---

### Men├║ Planes ÔÇô Verificaci├│n (2026-11-01)

- **Estado**: Implementado. `men_id` 138 registrado en `cab_menu` con
  `men_url='Plan/index'`, `men_urlamigable='planes'`, y permisos/acciones en
  `cab_permisologia`/`cab_permiaccion` para el rol con cobertura total.
- **Resoluci├│n**: `MY_Controller` resuelve el men├║ por URL (`Plan/index` o
  `planes`), sin ID en el controlador.
- **Decisi├│n**: Crear el m├│dulo de solo lectura `ReportesErrores` para consultar
  `application/logs` desde la web. El controlador extiende `MY_Controller`, el
  men├║ se resuelve din├ímicamente desde `cab_menu` y todos los endpoints llaman
  `autorizar_accion('consultar', 'Mensaje')`. Solo el rol con cobertura total
  recibe el permiso inicial por la sensibilidad de los logs.
- **Configuraci├│n**: claves `logs_reporte_activo` (`bool`, `1/0`),
  `logs_reporte_dias` (`number`, 1..90) y `logs_reporte_max_entradas`
  (`number`, 50..5000) en `cab_configuracion_general`, editables desde
  Configuraci├│n General. Los valores se normalizan tambi├®n en backend.
- **L├¡mites de lectura**: 2 MB de cola por archivo, 8 MB de mensajes por
  petici├│n, 8 KB por entrada y 64 KB por detalle. La ventana se recorta a
  `[hoy-(dias-1), hoy]`; los offsets del detalle son absolutos
  (`YYYY-MM-DD|offset`) y el offset `0` es v├ílido.
- **Seguridad**: no se hace `include/require` del log, no se llama
  `log_message()` desde el parser, se valida `realpath` dentro del directorio de
  logs, se normalizan rutas f├¡sicas, se enmascaran credenciales, se sanea UTF-8
  y se escapan todos los campos de salida. Las respuestas llevan `no-store`,
  `no-cache` y `nosniff`. CSRF es global y `tabla`/`detalle` exigen POST + AJAX.
- **Migraci├│n**: `database/2026-10-28_create_reporte_errores.sql` (idempotente),
  aplicada el 2026-10-28 en la BD de desarrollo configurada en `.env`. Crea las tres claves, el men├║
  `men_id=137` (`reporte-errores`) y el permiso `1000_137` de solo consulta.
- **Validaci├│n**: `php -l` sin errores; migraci├│n ejecutada dos veces sin
  duplicados; HTTP autenticado 200 en p├ígina, DataTables y detalle; 403 para rol
  `1001`, visor desactivado y POST sin CSRF; 404 para detalle inexistente; 405
  para GET en endpoints POST; 422 para fechas invertidas, IDs, niveles,
  paginaci├│n y arreglos inv├ílidos. Se corrigi├│ el detalle de la primera entrada
  (`offset=0`) y se sustituyeron iconos inexistentes (`ki-arrow-path`,
  `ki-information-5`) por `ki-arrows-circle` y `ki-information-4`.
- **Riesgos residuales**: la lectura no se registra en `cab_bitacora` (solo se
  audita la configuraci├│n); los logs pueden contener secretos que el enmascarado
  no detecte; una ventana de 90 d├¡as con archivos grandes puede ser lenta. Las
  pruebas visuales de tema claro/oscuro, responsive y teclado quedaron
  `NOT_RUN`; deben hacerse en navegador antes de una entrega formal.

### ADR-025: Arquitectura y Regla Estricta de Claves RBAC (`cab_menu`, `cab_permisologia`, `cab_permiaccion`)
- **Problema Detectado**: En m├│dulos nuevos (por ejemplo, Planes), modelos anteriores no supieron c├│mo generar las claves for├íneas en las tablas de permisos, intentando asignar n├║meros secuenciales arbitrarios o el ID del men├║ (`men_id`) en `cab_permiaccion.acc_id`. Esto causaba una ruptura total de la integridad referencial y bloqueos "403 Sin Permisos", ya que el sistema consulta permisos mediante un `INNER JOIN` estricto entre `cab_permiaccion.acc_id` y `cab_permisologia.mis_id`.
- **Decisi├│n y Regla de Oro Contractual**:
  1. **`cab_menu`** (`men_id` INT PK): Define el ├¡tem de navegaci├│n.
     - `men_url`: `'<Controlador>/index'` o slug del m├│dulo.
     - `men_urlamigable`: slug amigable sin barras (ej. `'planes'`).
     - `men_tipo`: `0` para ra├¡z (primer nivel) o `1` para submen├║.
     - `sub_men_id`: `0` para ra├¡z o el `men_id` padre para submen├║.
  2. **`cab_permisologia`** (`mis_id` VARCHAR PK): Asigna el men├║ a un rol.
     - **Regla de Formaci├│n de `mis_id`**: Clave compuesta alfanum├®rica formada obligatoriamente por:
       `mis_id = CONCAT(mis_permiso, '_', mis_menu)`  (Ejemplo: `'1000_138'`).
     - `mis_permiso`: ID del rol en `cab_grupopermi` (ej. `1000`).
     - `mis_menu`: ID del men├║ en `cab_menu` (ej. `138`).
     - `mis_tipomenu`: Copiado de `men_tipo` (`0` o `1`).
     - `mis_tipoper`: Tipo de rol obtenido de `cab_grupopermi.per_tipo`.
     - `mis_activo`: `'1'`.
  3. **`cab_permiaccion`** (`acc_id` VARCHAR PK & FK): Asigna las banderas de acciones CRUD (`acc_consultar`, `acc_incluir`, `acc_modificar`, `acc_eliminar`, `acc_imprimir`, `acc_extra1`, `acc_extra2`).
     - **Regla Estricta de `acc_id`**: **DEBE SER EXACTAMENTE IGUAL AL `mis_id` DE `cab_permisologia`**.
       `acc_id = p.mis_id = CONCAT(rol_id, '_', men_id)` (Ejemplo: `'1000_138'`).
     - **`acc_id` NUNCA es un entero autoincremental ni el ID del men├║**.
     - `acc_permiso`: ID del rol asignado (ej. `1000`).
  4. **Regla de Exclusividad en Migraciones (Solo Rol 1000)**:
     - Al registrar un nuevo men├║ o m├│dulo mediante scripts de migraci├│n, los permisos deben asignarse **├ÜNICA Y EXCLUSIVAMENTE al rol Admin Master (`1000`)**.
     - **PROHIBIDO asignar permisos a otros roles/grupos (1001, 1002, 1003, 1004, etc.) en las migraciones SQL**.
     - Los dem├ís grupos permanecen sin acceso por defecto (principio de menor privilegio). Si un rol secundario requiere acceso, el administrador debe habilitarlo expl├¡citamente desde la interfaz administrativa (`/permisos/asignar`).
- **Fundamento en el C├│digo N├║cleo**:
  - `Menu_model::verificar_permiso()`:
    ```sql
    FROM cab_permiaccion a
    INNER JOIN cab_permisologia p ON p.mis_id = a.acc_id
    INNER JOIN cab_grupopermi g ON g.per_id = p.mis_permiso
    WHERE p.mis_menu = ? AND g.per_id = ?
    ```
  - `Permisos_model::guardar_permisos()`:
    ```php
    $mis_id = $rol_id . '_' . $men_id;
    $this->db->insert('cab_permisologia', ['mis_id' => $mis_id, ...]);
    $this->db->insert('cab_permiaccion',  ['acc_id' => $mis_id, 'acc_permiso' => $rol_id, ...]);
    ```
  - `Permisos_model::get_permisos_rol()`:
    ```php
    $this->db->join('cab_permiaccion a', 'a.acc_id = p.mis_id', 'left');
    ```
- **Plantilla Can├│nica SQL Idempotente (Exclusiva para Rol 1000)**:
  Toda migraci├│n que agregue un m├│dulo debe otorgar acceso ├║nica y exclusivamente al rol `1000` siguiendo rigurosamente esta estructura:
  ```sql
  -- 1. Insertar en cab_menu
  INSERT INTO cab_menu (men_id, sub_men_id, men_nombre, men_url, men_urlamigable, men_orden, men_tipo, men_img, men_imgmenu, men_inicio)
  SELECT <NUEVO_ID>, 0, '<Nombre>', '<Controlador>/index', '<slug>', <orden>, 0, '<icono>', NULL, 0
  WHERE NOT EXISTS (SELECT 1 FROM cab_menu WHERE men_id = <NUEVO_ID> OR men_urlamigable = '<slug>');

  -- 2. Asignar rol 1000 en cab_permisologia (mis_id = CONCAT('1000_', men_id))
  INSERT INTO cab_permisologia (mis_id, mis_permiso, mis_menu, mis_tipomenu, mis_tipoper, mis_activo)
  SELECT 
      CONCAT('1000_', m.men_id),
      1000,
      m.men_id,
      m.men_tipo,
      COALESCE((SELECT per_tipo FROM cab_grupopermi WHERE per_id = 1000 LIMIT 1), 1),
      '1'
  FROM cab_menu m
  WHERE m.men_id = <NUEVO_ID>
    AND NOT EXISTS (SELECT 1 FROM cab_permisologia p WHERE p.mis_permiso = 1000 AND p.mis_menu = m.men_id);

  -- 3. Asignar acciones CRUD en cab_permiaccion (acc_id = p.mis_id)
  INSERT INTO cab_permiaccion (acc_id, acc_permiso, acc_consultar, acc_incluir, acc_modificar, acc_eliminar, acc_imprimir, acc_extra1, acc_extra2)
  SELECT 
      p.mis_id,
      1000,
      1, 1, 1, 1, 1, 1, 1
  FROM cab_permisologia p
  WHERE p.mis_id = CONCAT('1000_', <NUEVO_ID>)
    AND NOT EXISTS (SELECT 1 FROM cab_permiaccion a WHERE a.acc_id = p.mis_id);
  ```

### ADR-026: Autorizaci├│n Din├ímica por URL y Snapshot de Men├║s en Sesi├│n

- **Fecha**: 2026-11-01.
- **Problema**: Centralizar los IDs de men├║ y rol en constantes segu├¡a
  obligando a declarar y mantener IDs en el c├│digo. Adem├ís, la sesi├│n ya
  conoce el rol del usuario y la base de datos ya contiene la relaci├│n
  rol-men├║-acciones, por lo que comparar IDs literales era redundante y
  fr├ígil ante cambios de `men_id`/`per_id`.
- **Decisi├│n**:
  1. Al iniciar sesi├│n, `Auth` construye y serializa en sesi├│n
     (`menu_estructura`) la estructura plana de men├║s autorizados para el
     rol, con sus flags CRUD (`acc_consultar`, `acc_incluir`,
     `acc_modificar`, `acc_eliminar`, `acc_imprimir`, `acc_extra1`,
     `acc_extra2`).
  2. `MY_Controller` resuelve el men├║ del m├│dulo actual comparando la URL
     de la petici├│n contra `men_url` (Controlador/acci├│n) y
     `men_urlamigable` (URL amigable). No se declaran `men_id` en
     controladores ni vistas.
  3. `tiene_permiso($accion)` y `autorizar_accion($accion, $mensaje)`
     validan la acci├│n contra los flags del men├║ resuelto. Las firmas
     heredadas con `$men_id` se conservan como adaptador para m├│dulos que
     resuelven su men├║ din├ímicamente (`GoogleAnalytics`,
     `ReportesErrores`).
  4. El rol se toma siempre de la sesi├│n (`usu_tipoper`). Un rol con
     cobertura de todos los men├║s activos se considera de nivel maestro
     (`Menu_model::rol_es_master()`); no se codifica ning├║n `per_id`.
     La jerarqu├¡a operativa se compara por cobertura de men├║s
     (`Menu_model::cobertura_rol()`), no por IDs.
  5. Los m├│dulos sensibles para el registro p├║blico se resuelven por
     `men_urlamigable` (`Menu_model::ids_menus_por_slugs()`), no por
     `men_id`.
  6. `Permisos_model::bump_permisos_version()` actualiza
     `cab_configuracion_general.permisos_version` al guardar roles o
     permisos. `MY_Controller` compara esa versi├│n con la de la sesi├│n y
     reconstruye el snapshot cuando cambia, sin exigir un nuevo login.
- **Reglas**:
  - Prohibido escribir IDs num├®ricos de men├║ o rol en controladores,
    modelos, vistas, hooks o bibliotecas.
  - Para autorizar una acci├│n se usa el m├│dulo actual:
    `$this->autorizar_accion('modificar', 'Mensaje')`.
  - Para controles cruzados se usa `tiene_permiso_url($url, $accion)`.
  - El snapshot de sesi├│n es la fuente de verdad durante la petici├│n; la
    base de datos solo se consulta al iniciar sesi├│n o al cambiar la
    versi├│n de permisos.
  - Las migraciones `database/*.sql` conservan IDs porque el SQL no consume
    constantes PHP; son la fuente que alimenta `cab_menu`,
    `cab_permisologia` y `cab_permiaccion`.
- **Archivos principales**:
  `application/core/MY_Controller.php`,
  `application/controllers/Auth.php`,
  `application/models/Menu_model.php`,
  `application/models/Permisos_model.php`,
  `application/models/Usuarios_model.php`,
  `application/models/Reportes_sesiones_activas_model.php`,
  `application/config/constants.php` (sin IDs),
  `application/views/partials/_header.php`.
- **Validaci├│n**: `php -l` sin errores en los 124 archivos PHP de
  `application/`; resoluci├│n de men├║s y construcci├│n de ├írbol verificadas
  con un script aislado; `GET /login` responde 200. Las pruebas
  funcionales autenticadas de cada m├│dulo quedaron `NOT_RUN` por no
  disponer de credenciales en el entorno de revisi├│n.

### ADR-027: M├│dulo Comprar Cr├®ditos, pasarelas y liquidaci├│n transaccional (2026-11-03)
- **Decisi├│n**: Portar el m├│dulo completo de Comprar Cr├®ditos desde VerifyCode2.0 a proyecto_base:
  1. Controladores `BuyCredits`, `ConfiguracionPasarelas` y `Webhook`; modelos `Buy_credits_model` y `Configuracion_pasarelas_model`; librer├¡as `Stripe_client` y `Btcpay_client`; vistas `buy_credits` y `configuracion_pasarelas`.
  2. Tablas nuevas: `cab_movplanes`, `cab_movsms`, `cab_configuracion_pasarelas`, `cab_mov_btcpay`, `cab_mov_btcpay_webhooks`, `cab_mov_stripe` y `cab_mov_stripe_webhooks`.
  3. `cab_usuarios` se convierte a InnoDB y las referencias de usuario de las tablas nuevas usan `utf8mb3_general_ci` para alinear JOINs.
  4. Men├║s `Comprar Cr├®ditos` (`comprar-creditos`) y `Pasarelas de Pago` (`pasarelas-de-pago`), permisos exclusivos del rol `1000`.
  5. Webhooks p├║blicos `/webhook/btcpay`, `/webhook/stripe` y alias `/BuyCredits/btcpay_webhook`, protegidos por HMAC y excluidos de CSRF.
- **Sem├íntica de cr├®ditos**: `cab_movsms` es detalle de la orden creada en `procesar_compra()`, no un ledger. El saldo real se acredita ├║nicamente en `liquidar_pago_stripe()` o `liquidar_pago_aprobado()` tras la confirmaci├│n de la pasarela.
- **Seguridad**: no se sembraron credenciales; se mantiene el guard de credenciales filtradas. Los secretos deben configurarse desde `/payment-gateways`. El CA bundle TLS se documenta en `.env.example` mediante `CURL_CA_BUNDLE`.
- **Validaci├│n**: QA y Seguridad emitieron `ACCEPTED_WITH_RISKS`; las pruebas reales de Stripe/BTCPay, webhooks firmados y navegador quedaron `NOT_RUN` por falta de credenciales/sesi├│n.

### ADR-028: `.env` autoritativo frente a variables persistentes de Apache/PHP (2026-11-05)
- **Problema**: en recargas intermitentes, `load_env_file()` omit├¡a claves que ya exist├¡an en `$_ENV`, `$_SERVER` o `getenv()`. Un worker Apache/PHP pod├¡a conservar `DB_DATABASE=PROYECTO_NUEVO` de otra vhost/petici├│n y consultar la base equivocada.
- **Decisi├│n**: `index.php::load_env_file()` ahora **sobrescribe siempre** `putenv`, `$_ENV` y `$_SERVER` con los valores del `.env` del proyecto. El `.env` es la fuente autoritativa para `DB_DATABASE`, `APP_BASE_URL`, `APP_ENCRYPTION_KEY`, sesiones y dem├ís configuraci├│n local.
- **Validaci├│n**: ejecutando con `DB_DATABASE=PROYECTO_NUEVO` y `APP_BASE_URL=http://localhost/otro/` en el proceso, el bootstrap debe resolver `proyecto_base` y `http://localhost/proyecto_base/`. No se modifica `.env`.
---

## 3. Inventario de M├│dulos Existentes

| M├│dulo / Controlador | Modelo Asociado | Vista Principal | Responsabilidad |
| :--- | :--- | :--- | :--- |
| **Usuarios** (`Usuarios.php`) | `Usuarios_model.php` | `pages/usuarios/index.php` | **Patr├│n Can├│nico**: CRUD completo, DataTables server-side, modal reactivo, borrado l├│gico y protecci├│n del rol con cobertura total. |
| **Perfil** (`Perfil.php`) | `Perfil_model.php` | `pages/perfil/index.php` | Gesti├│n del perfil del usuario en sesi├│n, cambio de clave, avatar con `KTImageInput`, tabla de sesiones y logs de seguridad. |
| **Men├║s** (`Menus.php`) | `Menus_model.php` | `pages/menus/index.php` | Gesti├│n del ├írbol de navegaci├│n lateral y registro de rutas amigables. |
| **Permisos** (`Permisos.php`) | `Permisos_model.php` | `pages/permisos/index.php`, `asignar.php` | Administraci├│n de roles (`cab_grupopermi`) y matriz de permisos sobre el men├║ con buscador y switches estilo Demo 10. |
| **ConfiguracionTema** (`ConfiguracionTema.php`) | `Configuracion_tema_model.php` | `pages/configuracion_tema/index.php` | Personalizaci├│n visual: colores, tipograf├¡a, logo claro/oscuro, favicon y registro p├║blico. |
| **ConfiguracionGeneral** (`ConfiguracionGeneral.php`) | `Configuracion_general_model.php` | `pages/configuracion_general/index.php` | Identidad corporativa, monedas principal y secundaria, tasa de cambio, banner global y modo mantenimiento. |
| **ConfiguracionCorreos** (`ConfiguracionCorreos.php`) | `Configuracion_correos_model.php` | `pages/configuracion_correos/index.php` | Par├ímetros del servidor SMTP para el env├¡o de notificaciones por email. |
| **PlantillasCorreo** (`PlantillasCorreo.php`) | `Plantillas_correo_model.php` | `pages/plantillas_correo/index.php` | Gesti├│n de plantillas de correo transaccionales con editor, variables din├ímicas, preview responsivo y env├¡o de prueba. **Traducci├│n al ingl├®s completada**: UI, seeds, DB rows (`cab_plantillas_correo`), mensajes del controlador, etiquetas de vista y JavaScript traducidos; todas las plantillas y descriptores ahora est├ín en ingl├®s. |
| **Planes** (`Plan.php`) | `Plan_model.php` | `pages/planes/index.php` | Gesti├│n de planes de compra de cr├®ditos/suscripci├│n. Incluye configuraci├│n de cr├®ditos (`pla_numero`), precio para pasarelas (`pla_precio`), tipo de moneda (`pla_moneda`), pasarelas Stripe (`pla_paypal`) y BTCPay (`pla_crypto`), y borrado l├│gico (`pla_eliminado`). |
| **BuyCredits / Comprar Planes** (`BuyCredits.php`) | `Buy_credits_model.php`, `Plan_compra_model.php` | `pages/buy_credits/index.php` | M08: showcase de planes/lotes de rifa, compra por cantidad, creaci├│n de ├│rdenes, pago con Stripe/BTCPay, creaci├│n idempotente del lote al liquidar, cancelaci├│n e historial. URL can├│nica `comprar-creditos`, nombre visible `Comprar Planes`. |
| **ConfiguracionPasarelas** (`ConfiguracionPasarelas.php`) | `Configuracion_pasarelas_model.php` | `pages/configuracion_pasarelas/index.php` | Configuraci├│n segura de Stripe/BTCPay, prueba de conexi├│n y URLs de webhook. |
| **Webhook** (`Webhook.php`) | `Configuracion_pasarelas_model.php` | N/A (endpoint p├║blico) | Recepci├│n HMAC de webhooks BTCPay/Stripe, binding de orden y liquidaci├│n idempotente. |
| **CorreosPromocionales** (`CorreosPromocionales.php`) | `Correos_promocionales_model.php` | `pages/correos_promocionales/index.php` | Env├¡o masivo y plantillas de campa├▒as promocionales. |
| **Notificaciones** (`Notificaciones.php`) | `Notificaciones_model.php` | `pages/notificaciones/index.php` | Centro de alertas y notificaciones internas del sistema. |
| **ReportesBitacora** (`ReportesBitacora.php`) | `Reportes_bitacora_model.php` | `pages/reportes_bitacora/index.php` | Auditor├¡a de acciones administrativas realizadas por los usuarios. |
| **ReportesLogins** (`ReportesLogins.php`) | `Reportes_logins_model.php` | `pages/reportes_logins/index.php` | Historial de conexiones IP, navegador, pa├¡s y ciudad. |
| **ReportesSesionesActivas** (`ReportesSesionesActivas.php`) | `Reportes_sesiones_activas_model.php` | `pages/reportes_sesiones_activas/index.php` | Monitor en vivo de sesiones en archivos CI con expulsi├│n y baneo remoto. |
| **ReportesErrores** (`ReportesErrores.php`) | `Reportes_errores_model.php` | `pages/reportes_errores/index.php` | Visor de solo lectura de `application/logs`, filtros, DataTables y detalle; permiso inicial rol `1000`. |
| **Organizadores** (`Organizadores.php`) | `Organizador_model.php` | `pages/organizadores/index.php` | CRUD admin de tenants M01: listado, edici├│n, estado, cambio de subdominio y borrado l├│gico. Los permisos se registran solo para el rol `1000`. |
| **MiVitrina** (`MiVitrina.php`) | `Organizador_model.php`, `Plan_asignacion_model.php` | `pages/mi_vitrina/index.php` | Autoservicio M01 para usuarios autenticados: alta de vitrina/subdominio, edici├│n de datos y cambio de slug. Incluye la tarjeta **Mi Plan** de M02. URL libre `mi-vitrina` (alias retrocompatible `mi-tienda`). |
| **PlanesRifa** (`PlanesRifa.php`) | `Plan_rifa_model.php`, `Plan_asignacion_model.php`, `Numeracion_model.php` | `pages/planes_rifa/index.php` | M02/M02.1: cat├ílogo de numeraciones, planes con opciones/precio por rifa, lotes por cantidad, vencimiento y consumos. Men├║ `planes-rifa`, permisos solo rol `1000`. |
| **MisRifas** (`MisRifas.php`) | `Rifa_model.php`, `Rifa_imagen_model.php`, `Rifa_ticket_model.php` | `pages/mis_rifas/index.php` | M03/M03.1/M03.2/M03.3: autoservicio del organizador para crear/editar rifas seleccionando lote/numeraci├│n, descripci├│n con CKEditor sanitizado, galer├¡a de hasta 3 im├ígenes con portada, inventario de n├║meros con bloqueos/liberaciones/venta presencial, modo manual o autom├ítico aleatorio, visibilidad configurable, publicar/pausar/reactivar/solicitar cancelaci├│n/finalizar. URL libre `mis-rifas`. |
| **Rifas** (`Rifas.php`) | `Rifa_model.php`, `Rifa_imagen_model.php`, `Rifa_ticket_model.php` | `pages/rifas/index.php` | M03/M03.2/M03.3: vista administrativa de solo lectura de todas las rifas, con descripci├│n HTML sanitizada, galer├¡a y resumen de ocupaci├│n de n├║meros. Men├║ `rifas`, permisos solo rol `1000`. |
| **Monedas** (`Monedas.php`) | `Moneda_model.php` | `pages/monedas/index.php` | M04: cat├ílogo de monedas con base USD y tasas hist├│ricas contra USD (`1 USD = X`). CRUD admin, protecci├│n de USD, bloqueo de eliminaci├│n/desactivaci├│n de moneda en uso, historial de tasas y estructura de fuente API futura. Men├║ `monedas` (145), permisos solo rol `1000`. |
| **MetodosPago** (`MetodosPago.php`) | `Metodo_pago_model.php` | `pages/metodos_pago/index.php` | M05: CRUD admin de m├®todos de pago globales y sus campos din├ímicos (text/email/tel/number/url/textarea/select). Protege m├®todos en uso y no permite desactivar si hay organizadores configurados o rifas activas. Men├║ `metodos-pago` (146), permisos solo rol `1000`. |
| **MisMetodosPago** (`MisMetodosPago.php`) | `Org_metodo_model.php` | `pages/mis_metodos_pago/index.php` | M05: autoservicio del organizador. Configura m├®todos globales con sus valores, crea m├®todos propios con campos personalizados, activa/desactiva y completa datos. URL libre `mis-metodos-pago`; identidad siempre desde sesi├│n. |
| **Publico** (`Publico.php`) | `Orden_model.php`, `Rifa_model.php`, `Rifa_ticket_model.php`, `Org_metodo_model.php`, `Tenant.php` (librer├¡a) | `publico/index.php`, `publico/rifa.php`, `publico/orden.php` | M07: sitio p├║blico del tenant por host o `/sitio/<slug>`. Home de rifas activas, ficha/checkout, disponibilidad p├║blica, creaci├│n de orden y p├ígina de orden. No exige sesi├│n; el tenant se resuelve por host/slug. |
| **MisOrdenes** (`MisOrdenes.php`) | `Orden_model.php`, `Organizador_model.php` | `pages/mis_ordenes/index.php` | M07: ├│rdenes del organizador. Lista, detalle, aprobar y rechazar pagos. URL libre `mis-ordenes`; organizaci├│n desde sesi├│n. |
| **Media** (`Media.php`) | `Rifa_imagen_model.php` | N/A (Stream binario) | Controlador virtual para servir de forma segura im├ígenes y recursos internos, incluyendo portada y galer├¡a de rifas con autorizaci├│n por estado/rol/organizaci├│n. |

---

## 4. Estructura de la Base de Datos

### Tablas Principales del N├║cleo
1. **`cab_usuarios`**: Usuarios del sistema (`usu_id`, `usu_usuario`, `usu_clave`, `usu_nombre`, `usu_apellido`, `usu_correo`, `usu_tipoper`, `usu_foto`, `usu_status`, `usu_2fa`, `usu_2fa_intentos`, `usu_2fa_bloqueado_hasta`, `usu_fecha`, `usu_hora`, `usu_created_at`, `usu_updated_at`). No asumir `usu_email`, `usu_eliminado` o `usu_fechareg` sin una migraci├│n que los agregue.
2. **`cab_grupopermi`**: Roles y perfiles (`per_id`, `per_nombre`, `per_tipo`, `per_activo`). Rol `1000` = Admin Master.
3. **`cab_menu`**: M├│dulos del sistema (`men_id`, `sub_men_id`, `men_nombre`, `men_url`, `men_urlamigable`, `men_orden`, `men_tipo`, `men_img`, `men_imgmenu`, `men_externo`, `men_inicio`).
4. **`cab_permisologia`**: Relaci├│n entre rol y men├║.
   - `mis_id`: Clave primaria alfanum├®rica compuesta: **`CONCAT(mis_permiso, '_', mis_menu)`** (ej. `'1000_138'`).
   - `mis_permiso`: ID del rol en `cab_grupopermi`.
   - `mis_menu`: ID del men├║ en `cab_menu`.
   - `mis_tipomenu`: `0` (ra├¡z) o `1` (submen├║).
   - `mis_tipoper`: Tipo de rol (`per_tipo`).
   - `mis_activo`: `'1'` (activo).
5. **`cab_permiaccion`**: Acciones CRUD asignadas a cada permiso.
   - `acc_id`: Clave primaria y for├ínea que **DEBE COINCIDIR EXACTAMENTE** con `cab_permisologia.mis_id` (ej. `'1000_138'`). **NUNCA usar n├║meros secuenciales ni el ID del men├║.**
   - `acc_permiso`: ID del rol en `cab_grupopermi` (ej. `1000`).
   - Flags booleanos: `acc_consultar`, `acc_incluir`, `acc_modificar`, `acc_eliminar`, `acc_imprimir`, `acc_extra1`, `acc_extra2`.
   - *Raz├│n*: `Menu_model::verificar_permiso()` y `Permisos_model` enlazan mediante `INNER JOIN cab_permisologia p ON p.mis_id = a.acc_id`. Si `acc_id` no coincide con `mis_id`, el acceso se bloquea con 403.
6. **`cab_bitacora`**: Auditor├¡a de acciones (`bit_id`, `bit_usuario`, `bit_accion`, `bit_detalles`, `bit_ip`, `bit_date`).
7. **`cab_bitacora_ip`**: Auditor├¡a de logins (`bit_id`, `bit_usuario`, `bit_ip`, `bit_navegador`, `bit_city`, `bit_country_code`, `bit_date`).
8. **`cab_usuario_verificacion`**: Tokens de verificaci├│n y recuperaci├│n con clave compuesta (`uver_usuario_id`, `uver_tipo`, `uver_token_hash`, `uver_expira`, `uver_ip_address`, `uver_send_count`, `uver_window_started_at`, `uver_last_sent_at`, `uver_created_at`, `uver_updated_at`).
9. **`cab_configuracion_tema`**: Ajustes de personalizaci├│n y branding del sistema.
10. **`cab_configuracion_correo`**: Configuraci├│n de transporte SMTP.
11. **`cab_configuracion_general`**: Almac├®n clave-valor de identidad corporativa, moneda primaria/secundaria, tasa de cambio, banner global, switch de mantenimiento y configuraci├│n del visor de errores (`logs_reporte_*`).
12. **`cab_plantillas_correo`**: Plantillas HTML transaccionales personalizables (`plc_id`, `plc_codigo`, `plc_nombre`, `plc_asunto`, `plc_cuerpo`, `plc_status`) que gestionan mensajes como `LOGIN_2FA`, `BIENVENIDA`, `RECUPERAR_CLAVE`, etc.
13. **`cab_planes`**: Configuraci├│n de ofertas vendibles (`pla_id`, `pla_nombre`, `pla_descripcion`, `pla_numero`, `pla_precio`, `pla_moneda`, `pla_paypal`, `pla_crypto`, `pla_status`, `pla_eliminado`, `pla_tipo` creditos/plan_rifa, `pla_rif_plan_id`, `pla_rif_num_id` 0=ilimitado, `pla_rif_periodo`, `pla_created_at`, `pla_updated_at`). Las ofertas `plan_rifa` se sincronizan desde `rif_planes`, `rif_plan_numeraciones` y `rif_numeraciones` tras mutaciones administrativas. `pla_precio` y `pla_moneda` representan el monto y divisa procesados por pasarelas (Stripe, BTCPay).
14. **`cab_movplanes`**: ├ôrdenes de compra (`mov_id`, usuario, plan, monto, `mov_sms` = cantidad de lotes o cr├®ditos, estado, referencias Stripe/BTCPay). Motor InnoDB. Para M08 el tipo real se deriva de `cab_planes.pla_tipo` y de la fila en `rif_plan_compras`; una orden de plan sin esa fila no se liquida como cr├®ditos.
15. **`cab_movsms`**: Detalle de cr├®ditos por orden; no es un ledger. El saldo se aplica en `cab_usuarios.usu_credit` al liquidar.
16. **`cab_configuracion_pasarelas`**: Configuraci├│n de Stripe/BTCPay, sin credenciales sembradas.
17. **`cab_mov_btcpay`** y **`cab_mov_btcpay_webhooks`**: Auditor├¡a forense de invoices y eventos BTCPay.
18. **`cab_mov_stripe`** y **`cab_mov_stripe_webhooks`**: Auditor├¡a y deduplicaci├│n de sesiones/eventos Stripe.
19. **`rif_organizadores`**: Tenants M01 (`org_id`, `org_usuario_id` UNIQUE, `org_slug` UNIQUE, `org_nombre_publico`, `org_email`, `org_telefono`, `org_status`, `org_verificado`, `org_eliminado`, timestamps). Un usuario = una vitrina. `org_usuario_id` es referencia l├│gica a `cab_usuarios.usu_id` sin FK f├¡sica.
20. **`rif_dominios`**: Hosts de cada tenant (`dom_id`, `dom_org_id` FK CASCADE, `dom_host` UNIQUE, `dom_tipo` subdominio/personalizado, `dom_verificado`, `dom_token`, `dom_ssl_status`, `dom_status`, timestamps). La resoluci├│n de tenant consulta esta tabla; nunca conf├¡a en el `Host` por s├¡ solo.
21. **`rif_planes`**: Planes de rifa M02 (`plan_id`, `plan_nombre` UNIQUE, `plan_descripcion`, `plan_tipo` rifas/ilimitado, `plan_limite`, `plan_periodo` sin_limite/mensual/anual, `plan_precio`, `plan_moneda`, `plan_status`, `plan_eliminado`, timestamps). Los planes por rifas no caducan; los ilimitados son mensuales/anuales.
22. **`rif_plan_asignaciones`**: Lotes/asignaciones de plan a organizador (`asig_id`, `asig_org_id` FK RESTRICT, `asig_plan_id` FK RESTRICT, `asig_num_id` FK SET NULL, `asig_cantidad` NULL = ilimitado, `asig_rifas_usadas`, `asig_precio_unitario`, `asig_total`, `asig_origen`, `asig_inicio`, `asig_fin` NULL = sin caducidad, `asig_estado` activa/vencida/reemplazada/cancelada, `asig_notas`, timestamps). Un organizador puede tener varios lotes activos.
23. **`rif_plan_consumos`**: Consumos y devoluciones de cupo (`cons_id`, `cons_asig_id` FK CASCADE, `cons_org_id` FK CASCADE, `cons_rifa_id` referencia l├│gica a `rif_rifas`, `cons_estado` consumido/devuelto, `cons_motivo`, timestamps, UNIQUE `(cons_asig_id, cons_rifa_id)`). La idempotencia de negocio es por org+rifa.
24. **`rif_rifas`**: Rifas M03 (`rifa_id`, `rifa_org_id` FK CASCADE, `rifa_asig_id` FK SET NULL, `rifa_num_id` FK SET NULL, `rifa_slug` UNIQUE por org, t├¡tulo, descripci├│n, condiciones, tipo paga/gratuita, precio/moneda, numeraci├│n 2/3/4/custom, total, max por compra, TTL/auto-reserva, `rifa_modo_asignacion` manual/automatica, `rifa_mostrar_reservados`, fecha de sorteo, imagen, estado, estado previo, fechas de publicaci├│n/finalizaci├│n/cancelaci├│n, motivos, timestamps, borrado l├│gico). Estados: borrador, pendiente_aprobacion, activa, pausada, cancelacion_solicitada, finalizada, cancelada, rechazada.
25. **`rif_numeraciones`**: Cat├ílogo global de numeraciones (`num_id`, `num_label`, `num_cantidad`, `num_desde`, `num_hasta`, `num_padding`, `num_status`, `num_orden`). Semillas 100/1.000/10.000.
26. **`rif_plan_numeraciones`**: Opciones de numeraci├│n por plan (`pnum_id`, `pnum_plan_id` FK CASCADE, `pnum_num_id` FK RESTRICT, `pnum_precio` por rifa, `pnum_status`, `pnum_orden`). Unique plan+numeraci├│n.
27. **`rif_rifa_imagenes`**: Galer├¡a de im├ígenes por rifa (`img_id`, `img_rifa_id` FK CASCADE, `img_archivo`, `img_principal`, `img_orden`, timestamps). M├íximo 3 por rifa; una sola principal; la portada se sincroniza con `rif_rifas.rifa_imagen`.
28. **`rif_tickets`**: Inventario sparse de n├║meros ocupados de una rifa (`tick_id`, `tick_rifa_id` FK CASCADE, `tick_numero` con padding, `tick_numero_int`, `tick_estado` reservado/pagado/bloqueado, `tick_orden_id` y `tick_comprador_id` l├│gicos para M07, `tick_comprador_nombre`, `tick_precio`, `tick_moneda`, `tick_motivo`, fechas, timestamps). UNIQUE `(tick_rifa_id, tick_numero)` y `(tick_rifa_id, tick_numero_int)`; los n├║meros sin fila est├ín disponibles.
29. **`rif_ticket_historial`**: Trazabilidad de reservas/ventas/bloqueos/liberaciones (`hist_id`, `hist_rifa_id` FK CASCADE, `hist_numero`, `hist_orden_id`, `hist_accion`, `hist_actor`, `hist_motivo`, `hist_at`).
30. **`rif_monedas`**: Cat├ílogo M04 (`mon_id`, `mon_codigo` VARCHAR(10) UNIQUE, `mon_nombre`, `mon_simbolo`, `mon_decimales`, `mon_es_base`, `mon_orden`, `mon_status`, `mon_api_fuente`, `mon_api_codigo`, `mon_api_ultima_sync`, `mon_eliminado`, timestamps). Semillas USD base + EUR/VES/COP/MXN/USDT/GBP. `mon_codigo` es VARCHAR(10) para admitir USDT.
31. **`rif_tasas_cambio`**: Tasas hist├│ricas por moneda y fecha (`tasa_id`, `tasa_mon_id` FK CASCADE, `tasa_valor` DECIMAL(20,10) = unidades por 1 USD, `tasa_fecha`, `tasa_origen` manual/api, `tasa_status`, timestamps). UNIQUE (moneda, fecha); la tasa actual es la ├║ltima con fecha <= hoy. USD siempre 1.0.
32. **`rif_metodos_pago`**: Plantillas de m├®todos de pago (`met_id`, `met_scope` global/organizador, `met_org_id` FK CASCADE para propios, `met_nombre`, `met_descripcion`, `met_instrucciones`, `met_icono` KeenIcons, `met_imagen` archivo local del logo, `met_status`, `met_orden`, `met_created_by`, `met_eliminado`, timestamps). Semillas: Transferencia bancaria, Pago m├│vil, Zelle, Binance Pay, PayPal y Efectivo, con iconos por defecto.
33. **`rif_metodo_campos`**: Campos din├ímicos de un m├®todo (`campo_id`, `campo_met_id` FK CASCADE, `campo_clave`, `campo_etiqueta`, `campo_tipo`, `campo_requerido`, `campo_placeholder`, `campo_ayuda`, `campo_opciones`, `campo_orden`, `campo_status`, timestamps). UNIQUE (m├®todo, clave).
34. **`rif_org_metodos`**: Instancia de un m├®todo global para un organizador o m├®todo propio (`orgmet_id`, `orgmet_org_id` FK CASCADE, `orgmet_met_id` FK CASCADE, `orgmet_activo`, `orgmet_orden`, `orgmet_notas`, timestamps). UNIQUE (org, m├®todo).
35. **`rif_org_metodo_valores`**: Valores que completa el organizador por campo (`val_id`, `val_orgmet_id` FK CASCADE, `val_campo_id` FK CASCADE, `val_valor`, timestamps). UNIQUE (instancia, campo).
36. **`rif_rifa_metodos`**: M├®todos seleccionados por una rifa (`rm_id`, `rm_rifa_id` FK CASCADE, `rm_orgmet_id` FK CASCADE, `rm_orden`, `rm_created_at`). UNIQUE (rifa, instancia). Una rifa paga debe conservar al menos un m├®todo activo y completo para publicarse/reactivarse.
37. **`rif_ordenes`**: ├ôrdenes del checkout p├║blico M07 (`ord_id`, `ord_rifa_id` FK CASCADE, `ord_org_id` FK CASCADE, `ord_codigo` UNIQUE de alta entrop├¡a, comprador nombre/email/tel├®fono/documento, cantidad, precio unitario, total, moneda, `ord_orgmet_id` FK SET NULL, `ord_metodo_snapshot` JSON, `ord_estado` pendiente/en_revision/pagada/rechazada/cancelada/expirada, notas, motivo de rechazo, expiraci├│n, fechas de pago/rechazo/cancelaci├│n/expiraci├│n, IP/UA, timestamps). `rif_tickets.tick_orden_id` enlaza los n├║meros reservados/pagados; `idx_ticket_orden` acelera la consulta.
38. **`rif_plan_compras`**: Compra M08 de un plan/lote de rifa (`compra_id`, `compra_mov_id` UNIQUE referencia l├│gica a `cab_movplanes`, `compra_org_id` FK RESTRICT, `compra_plan_id` FK RESTRICT, `compra_num_id` 0=ilimitado, `compra_cantidad` 0=ilimitado, `compra_periodo`, `compra_precio_unitario`, `compra_total`, `compra_moneda`, `compra_asig_id` FK RESTRICT, `compra_estado` pendiente/pagada/cancelada/expirada/error, timestamps). Se crea junto con la orden y se marca pagada al crear el lote `rif_plan_asignaciones`; es idempotente por `compra_mov_id`.

---
## 5. Gu├¡a de Extensi├│n para Nuevos Sistemas

Cuando este proyecto base se utilice para crear un nuevo sistema personal (ej. Sistema de Ventas e Inventario):

1. **Mantener el N├║cleo Intacto**: No modificar `MY_Controller`, `Auth.php` ni las tablas base salvo para extender funcionalidad general.
2. **Crear Nuevos M├│dulos seg├║n el Patr├│n Can├│nico**:
   - **Paso 0 (Inspecci├│n Visual Previa)**: Revisar preferentemente `c:\xampp\htdocs\proyecto_base_metronic\dist\html\demo10\` o cualquiera de los dem├ís demos (`demo1` a `demo9`) para localizar el template HTML o componentes correspondientes a la funci├│n del m├│dulo y adoptar su estructura.
    - Ejecutar la migraci├│n SQL (`database/YYYY-MM-DD_*.sql`) creando las tablas (`cab_articulos`, `cab_facturas`, etc.) e insertando sus filas en `cab_menu`, `cab_permisologia` y `cab_permiaccion`.
   - Crear el modelo extendiendo `CI_Model` con el contrato DataTables.
   - Crear el controlador extendiendo `MY_Controller` con `module_path()`.
   - **Registro Obligatorio en Bit├ícora**: En cada m├®todo mutador (`crear()`, `actualizar()`, `eliminar()`, cambio de switches de estado, etc.) invocar obligatoriamente `$this->bitacora('<MODULO>_<ACCION>', 'ID: ... | Detalle: ...')`.
   - **Botones Compactos con Icono Obligatorios (`btn-sm`)**: Todo bot├│n de formulario, modal o barra de herramientas que contenga texto (Guardar, Cancelar, etc.) debe usar obligatoriamente `btn-sm` e incorporar su respectivo icono KeenIcons (`ki-check`, `ki-cross`, `ki-arrow-left`, `ki-send`, etc.).
   - Crear la vista en `application/views/pages/<modulo>/index.php` implementando la apariencia seleccionada con la integraci├│n AJAX / DataTables de `proyecto_base`.
3. **Documentar**:
   - Registrar los nuevos m├│dulos en este `MEMORY.md`.
    - Asegurar que las reglas de `AGENTS.md` se respeten.

### Estado verificado de la base de datos

Verificado contra la base `proyecto_base` el 2026-10-27, sin leer secretos,
contrase├▒as ni tokens:

- Motor: MariaDB 11.8.9; base y tablas nuevas usan principalmente `utf8mb4`.
- El esquema contiene tablas heredadas MyISAM/utf8mb3 y tablas nuevas
  InnoDB/utf8mb4; no asumir uniformidad de motor, colaci├│n o claves for├íneas.
- Las tablas RBAC reales son `cab_grupopermi`, `cab_menu`,
  `cab_permisologia` y `cab_permiaccion`.
- Solo se detect├│ una clave for├ínea declarada en el esquema actual:
  `cab_correos_promocionales_destinatarios.cpd_promocion_id` hacia
  `cab_correos_promocionales.cpr_id`.
- `cab_usuarios` usa `usu_id` como `char(100)`, `usu_status` como `char(2)` y
  no contiene `usu_eliminado` ni `usu_fechareg`; conserva columnas heredadas
  como `usu_fecha`, `usu_hora`, `usu_created_at` y `usu_updated_at`.
- `cab_usuario_verificacion` usa clave compuesta (`uver_usuario_id`,
  `uver_tipo`) y `uver_token_hash`; no asumir las columnas gen├®ricas
  `uver_id`, `uver_token` o `uver_expira_en`.
- La matriz de permisos qued├│ normalizada el 2026-10-28: Admin Master (`1000`)
  tiene CRUD completo en todos sus men├║s; `1001` conserva consulta en reportes y
  CRUD en correos promocionales; `1002` y `1003` solo tienen dashboard; `1004`
  (Registrado) solo dashboard. Aun as├¡, verificar la acci├│n espec├¡fica antes de
  mutar datos de roles personalizados.
- Verificaci├│n de c├│digo del 2026-10-28: `MY_Controller` aplica deny-by-default
  por controlador registrado en `cab_menu` y valida el men├║ activo del rol;
  `autorizar_accion()` se llama en los endpoints de mutaci├│n de los m├│dulos
  administrativos. El rol `1000` es la ├║nica excepci├│n global. Las rutas directas
  deben probarse con roles reales antes de dar por aplicada la matriz CRUD.
- La protecci├│n CSRF global est├í activa en `application/config/config.php` con
  `csrf_token`/`csrf_cookie`; `partials/_csrf.php` inyecta el token en fetch,
  XHR y formularios. `Auth.php` conserva adem├ís sus tokens propios para login,
  registro y recuperaci├│n, y esas rutas est├ín excluidas del CSRF global.
- `Usuarios_model::eliminar()` ejecuta un `DELETE` f├¡sico; la regla de borrado
  l├│gico para m├│dulos nuevos no describe el comportamiento actual de Usuarios.

### ADR-029: Segundo factor adicional con aplicaci├│n autenticadora TOTP (2026-11-07)
- **Decisi├│n**: conservar el 2FA por correo (`usu_2fa`) y a├▒adir un m├®todo TOTP opcional e independiente. El usuario puede activar ambos; en el inicio de sesi├│n TOTP es el m├®todo principal y el correo queda como alternativa cuando tambi├®n est├í habilitado.
- **Datos**: `usu_2fa_totp_enabled`, `usu_2fa_totp_secret` (AES-256-GCM), `usu_2fa_totp_confirmed_at` y `usu_2fa_totp_last_step` en `cab_usuarios`; tabla `cab_usuario_2fa_recovery` con hashes bcrypt de c├│digos de recuperaci├│n de un solo uso.
- **Flujo**: `Perfil/totp_iniciar` genera un secreto pendiente en sesi├│n; `Perfil/totp_confirmar` valida el primer c├│digo, cifra el secreto y entrega 8 c├│digos de recuperaci├│n una sola vez; `Perfil/totp_desactivar` exige la contrase├▒a actual. `Auth::dos_factores` muestra TOTP o correo, `Auth::verificar_factor` valida TOTP/c├│digo de recuperaci├│n y aplica el mismo bloqueo de 5 intentos, y `dos-factores/usar-totp` permite volver al m├®todo TOTP.
- **QR**: el modal muestra un QR local generado con `assets/plugins/custom/qrcode/qrcode.min.js` (MIT) a partir de la URI `otpauth://`; no se env├¡a el secreto a servicios externos. Se conserva el bot├│n **Abrir en aplicaci├│n autenticadora**.
- **Seguridad**: secreto cifrado con la `APP_ENCRYPTION_KEY`, c├│digos de recuperaci├│n hasheados con bcrypt, ventana TOTP ┬▒30s, `usu_2fa_totp_last_step` evita reutilizaci├│n, auditor├¡a `LOGIN_2FA_TOTP`, `LOGIN_2FA_RECOVERY`, `PERFIL_2FA_TOTP_ACTIVADO/DESACTIVADO`.
- **Validaci├│n**: migraci├│n aplicada en `proyecto_base`; login TOTP real y setup/recovery codes probados; `php -l` correcto. Datos temporales eliminados.
- **Despliegue**: rotar `APP_ENCRYPTION_KEY` antes de producci├│n; el valor de ejemplo del repositorio es p├║blico.

### ADR-030: Operaci├│n de producci├│n y variables de entorno (2026-11-07)
- **Documento can├│nico**: `DEPLOYMENT.md` contiene variables de `.env`, rotaci├│n de `APP_ENCRYPTION_KEY`, configuraci├│n de PHP/servidor, permisos y checklist de despliegue.
- **Tareas programadas**: `proyecto_base` no tiene workers SMS, archivos `.bat` ni `Sms_worker`; no se deben programar las tareas de VerifyCode2.0 contra esta aplicaci├│n. La referencia de Task Scheduler est├í en `C:\xampp\htdocs\VerifyCode2.0\DEPLOYMENT.md`.
- **Variables cr├¡ticas de producci├│n**: `CI_ENV=production`, `APP_BASE_URL` con HTTPS, `APP_ENCRYPTION_KEY` aleatoria, `DB_*` reales y de m├¡nimo privilegio, sesiones/cookies seguras, `CURL_CA_BUNDLE`, NTP y permisos de escritura en logs/cache.
- **Pendiente bloqueante**: rotar `APP_ENCRYPTION_KEY` antes de producci├│n y re-cifrar o reinscribir los secretos TOTP existentes; el fallback de `config.php` es p├║blico.
- **Validaci├│n**: documento creado; no se ejecutaron tareas de Task Scheduler ni pruebas de servidor de producci├│n en este entorno.

### ADR-031: Est├índar visual obligatorio de la columna Acciones/Actions en tablas (2026-11-07)
- **Regla obligatoria para todo CRUD nuevo o modificado**: todas las tablas con columna de acciones deben usar el mismo componente visual; no se permite inventar estilos por m├│dulo.
- **Encabezado**: `min-w-120px text-end pe-2`.
- **Contenedor**: `d-flex justify-content-end align-items-center gap-2`.
- **Bot├│n**: `btn btn-sm btn-icon btn-light-{color} shadow-xs`, sin texto visible, sin `me-1`, sin `py-1 px-2`, sin `fs-8`.
- **Icono**: `ki-duotone ki-{accion} fs-4` con sus `pathN`.
- **Tooltip**: `data-bs-toggle="tooltip" data-bs-placement="top" title="..." aria-label="..."`.
- **Celdas DataTables**: `className: 'text-end pe-2'`.
- **Tooltips din├ímicos**: el layout global los inicializa desde `application/views/partials/_scripts.php`.
- **Colores**: primary editar/ver/reutilizar; danger eliminar/banear; warning desactivar/cerrar; success activar/asignar/usar.
- **Excepci├│n**: badges de estado protegido/no disponible pueden conservarse.
- **Validaci├│n**: revisar todas las tablas del m├│dulo antes de cerrar un CRUD; `php -l`, `node --check` y consistencia visual claro/oscuro.

### ADR-032: N├║cleo multi-tenant por subdominio ÔÇö M01 (2026-11-09)
- **Decisi├│n**: Sortea2 opera como SaaS multi-tenant sobre una sola base de datos. Cada organizador se identifica por `rif_organizadores.org_id`; sus hosts se resuelven contra `rif_dominios.dom_host`. El panel administrativo vive en el host principal (`APP_BASE_URL`); el sitio p├║blico en `<slug>.<TENANT_BASE_DOMAIN>`.
- **Resoluci├│n**: `application/libraries/Tenant.php` consulta la BD por host (nunca conf├¡a en el subdominio) y expone `base_url`, `url()`, `asset()` y `theme()`. En desarrollo se habilitan `/sitio/<slug>` y `?org=<slug>` con `TENANT_ALLOW_PATH_RESOLUTION=true`; en producci├│n debe ser `false`.
- **Aislamiento**: `application/hooks/Tenant_host_guard.php` (`pre_controller`) permite en hosts tenant solo `Publico`, `Media` y `Errors`; cualquier controlador administrativo o de login devuelve 404. Hosts no registrados (incluido `evil.example.com`) tambi├®n devuelven 404 por deny-by-default.
- **Modelo**: `rif_organizadores` (`org_usuario_id` UNIQUE, `org_slug` UNIQUE, `org_status`, `org_verificado`, `org_eliminado`) y `rif_dominios` (`dom_host` UNIQUE, `dom_tipo`, `dom_verificado`, `dom_status`, FK CASCADE). Un usuario = una vitrina. El alta es autoservicio en `/mi-vitrina` (alias retrocompatible `/mi-tienda`); el admin gestiona en `/organizadores` (men├║ RBAC, permisos solo rol `1000`).
- **Slugs**: 3-63 caracteres, regex `^[a-z0-9]+(?:-[a-z0-9]+)*$`; lista de reservados centralizada en `Organizador_model::$slugs_reservados`. Se rechazan may├║sculas, guiones consecutivos, guiones en extremos y caracteres no permitidos con HTTP 422.
- **Tema**: `Tenant::theme()` devuelve valores por defecto hasta M04. El sitio p├║blico M01 es un placeholder "en construcci├│n", sin formularios ni CSRF.
- **Seguridad**: CSRF global en formularios admin; `MiVitrina` deriva el propietario de la sesi├│n y nunca acepta `org_id` del request; bit├ícora `ORGANIZADOR_*` en toda mutaci├│n; `db_debug` debe estar desactivado en producci├│n.
- **Riesgos/pendientes**: el borrado l├│gico bloquea la recreaci├│n por UNIQUE (pol├¡tica de restauraci├│n pendiente); dominios personalizados quedan para una fase posterior; wildcard DNS/TLS es requisito operativo; `TENANT_BASE_DOMAIN` debe existir en el `.env` de producci├│n. Security document├│ riesgos residuales de hosts/plantilla `.env`/reactivaci├│n de dominio.
- **Validaci├│n**: migraci├│n aplicada dos veces sin duplicados; BACKEND/FRONTEND con `php -l`; SECURITY `ACCEPTED_WITH_RISKS`; QA `ACCEPTED` (hosts, RBAC, CSRF, DataTables, duplicados, slugs y limpieza). Sin datos temporales en la BD.

### ADR-033: Planes de rifa, cupos y asignaciones ÔÇö M02 (2026-11-09)
- **Decisi├│n**: cada organizador publica rifas bajo un plan asignado. Planes `rifas` (l├¡mite N, sin caducidad) o `ilimitado` (vigencia mensual/anual). El plan se asigna desde `/planes-rifa` y el organizador ve su estado en la tarjeta **Mi Plan** de `/mi-vitrina`.
- **Asignaciones**: una sola activa por organizador. `Plan_asignacion_model::asignar` bloquea organizador y plan con `FOR UPDATE`; si ya existe una activa requiere `reemplazar=1` y la anterior pasa a `reemplazada`. `cancelar` usa transacci├│n y `FOR UPDATE`.
- **Cuota**: `consumir_para_rifa($org_id,$rifa_id)` usa transacci├│n + `FOR UPDATE` + UNIQUE `(asig_id,rifa_id)`. Primero eval├║a idempotencia (`ya_consumido`), luego cupo (`sin_cupo`). `devolver_por_rifa` es idempotente, usa `IF(usadas>0, usadas-1, 0)` y permite re-consumir la misma rifa reutilizando la fila `devuelto`.
- **Vencimiento**: `asig_fin` se calcula a +1 mes o +1 a├▒o; los planes por rifas quedan sin caducidad. `normalizar_vencidas` se ejecuta en escrituras; en GET se calcula el estado efectivo sin escribir. `get_estado_por_org` devuelve `vencida` cuando corresponde.
- **Integridad**: no se elimina un plan con asignaciones activas ni se cambian tipo/cupo/vigencia con asignaciones activas; `Plan_rifa_model::actualizar/eliminar` bloquean el plan y revalidan. `plan_precio` se valida finito y dentro de `DECIMAL(10,2)`; los campos POST/GET se validan como escalares.
- **Admin**: `/planes-rifa` con tabs Planes/Asignaciones (DataTables, modales, Select2, CSRF, RBAC). Men├║ `planes-rifa` (`men_id=143`), permisos solo rol `1000`; bit├ícora `PLAN_RIFA_*`, `PLAN_ASIGNAR`, `PLAN_ASIGNACION_CANCELAR`.
- **Integraci├│n M03**: M03 debe verificar que `rifa_id` pertenece a `org_id` antes de `consumir_para_rifa` y registrar `PLAN_CONSUMO`/`PLAN_DEVOLUCION` en `cab_bitacora`. La cancelaci├│n/finalizaci├│n de una rifa debe llamar `devolver_por_rifa`.
- **Riesgos/pendientes**: el deploy debe usar `CI_ENV=production` y `db_debug=false`; la cancelaci├│n concurrente puede devolver 500 al perdedor (la invariante de estado se cumple); el admin opera globalmente (revisar al delegar permisos); el historial de re-consumo conserva `cons_created_at` original.
- **Validaci├│n**: migraci├│n aplicada dos veces; SECURITY `ACCEPTED_WITH_RISKS` tras corregir H1/H2/M1-M5; QA `ACCEPTED` (planes, asignaciones, cuota, re-consumo, underflow, vencimiento, orden DataTables, arrays y limpieza). `tu-suerte` intacto; sin datos temporales.

### ADR-034: Rifas, numeraci├│n y ciclo de estados ÔÇö M03 (2026-11-09)
- **Decisi├│n**: el organizador gestiona sus rifas en `/mis-rifas` (URL libre, `org_id` desde la sesi├│n); el admin supervisa todas en `/rifas` (solo lectura, men├║ `rifas`, permisos solo rol `1000`).
- **Numeraci├│n**: presets `2` (00ÔÇô99), `3` (000ÔÇô999) y `4` (0000ÔÇô9999), m├ís `custom` con desde/hasta/padding. Validaci├│n: `0 <= desde < hasta <= 999999`, total <= 1,000,000, padding 1ÔÇô6. `rifa_total_numeros` se persiste para M07.
- **Estados**: `borrador`, `pendiente_aprobacion`, `activa`, `pausada`, `cancelacion_solicitada`, `finalizada`, `cancelada`, `rechazada`. Transiciones en `Rifa_model` con transacci├│n y `FOR UPDATE`.
- **Cuota**: publicar una rifa paga consume un cupo de M02; una gratuita pasa a `pendiente_aprobacion` sin consumir; finalizar y `cancelar_aprobada` devuelven cupo; reactivar exige plan vigente (no exige cupo libre, porque esta rifa ya lo consumi├│).
- **Imagen**: opcional, JPG/PNG/WEBP <= 4MB, MIME real, nombre aleatorio, `upload/rifas/{org_id}/`; se sirve por `Media::rifa($id)` con acceso p├║blico solo para rifas activas de organizaciones activas, propietario/master autenticados y `nosniff`.
- **Integridad**: la edici├│n en activa/pausada/pendiente/cancelacion_solicitada bloquea tipo, precio, moneda, numeraci├│n, max, TTL y auto; solo permite t├¡tulo, descripci├│n, condiciones, imagen y fecha. Borrado l├│gico solo en borrador/rechazada/cancelada/finalizada. `bit_detalles` se trunca a 255 y las escrituras desactivan `db_debug` temporalmente para devolver 422 ante slugs duplicados sin filtrar SQL.
- **M09**: el modelo ya expone `aprobar_gratuita`, `rechazar_gratuita`, `cancelar_aprobada` y `rechazar_cancelacion`, con validaci├│n de estado y `rifa_tipo='gratuita'`; falta la UI/endpoints administrativos y su autorizaci├│n.
- **Riesgos/pendientes**: deploy con `CI_ENV=production` y `db_debug=false`; `/rifas` depende del RBAC (no impone rol 1000 por c├│digo); `DB_CHARSET=utf8` vs `utf8mb4`; migraci├│n sin lock concurrente; sin rate limiting; propiedad de `rifa_id` y auditor├¡a de consumos quedan en M03/M07.
- **Validaci├│n**: migraci├│n aplicada dos veces; SECURITY `ACCEPTED_WITH_RISKS` tras corregir H1/M1/M2/M3 y LOW; QA `ACCEPTED` (CRUD, numeraci├│n, estados, cuota, concurrencia, IDOR, uploads, Media, admin, Mi Vitrina y limpieza). `tu-suerte` intacto; sin datos temporales.

### ADR-035: Numeraciones, opciones por plan y lotes por cantidad ÔÇö M02.1 (2026-11-10)
- **Decisi├│n**: el admin define un cat├ílogo global de numeraciones (`rif_numeraciones`) y cada plan b├ísico ofrece una o varias opciones con precio por rifa (`rif_plan_numeraciones`). El organizador compra/recibe un lote: plan + numeraci├│n + cantidad (ej. 5 rifas de 100). Puede tener varios lotes activos; ya no se reemplaza el plan anterior.
- **Planes**: `plan_tipo='rifas'` exige al menos una opci├│n activa y no usa `plan_limite` como cupo ├║nico; `plan_tipo='ilimitado'` (mensual/anual) no tiene cantidad ni numeraci├│n fija. El precio real de un lote limitado se toma de `pnum_precio`; el de un ilimitado, de `plan_precio`.
- **Lotes**: `rif_plan_asignaciones` agrega `asig_num_id`, `asig_cantidad`, `asig_precio_unitario` y `asig_total`. `asig_cantidad=NULL` representa ilimitado. `get_disponibles_por_org` devuelve todos los lotes vigentes con restantes.
- **Consumo**: `consumir_para_rifa` acepta lote espec├¡fico; limita por restantes en lotes finitos y no limita en ilimitados. La devoluci├│n se aplica al lote del consumo.
- **UI**: tercer tab **Numeraciones** en `/planes-rifa`, opciones de numeraci├│n en el modal de plan y asignaci├│n de lote con cantidad/precio/total. Mi Vitrina y Mis Rifas muestran los lotes disponibles.
- **Backfill**: `database/2026-11-10_backfill_legacy_lots.sql` crea la opci├│n faltante de planes legacy y vincula lotes/rifas existentes. El plan real `Sortea2 S1` (121) qued├│ con opci├│n 100/$2.00, lote 89 activo y rifa 103 vinculada a 87/num 1.
- **Validaci├│n**: migraci├│n aplicada dos veces; SECURITY `ACCEPTED_WITH_RISKS`; QA `ACCEPTED` (numeraciones, planes, lotes, precios, consumos, concurrencia y limpieza). `tu-suerte` intacto.

### ADR-036: La rifa usa lote y numeraci├│n del plan ÔÇö M03.1 (2026-11-10)
- **Decisi├│n**: una rifa paga selecciona un lote (`rifa_asig_id`) y la numeraci├│n se deriva del lote (`rifa_num_id`). En un lote limitado la numeraci├│n es fija; en uno ilimitado el organizador elige una numeraci├│n activa. La numeraci├│n libre del formulario queda oculta y el backend la ignora.
- **Persistencia**: `rif_rifas.rifa_asig_id` y `rifa_num_id` se guardan al crear/editar. Una rifa gratuita queda sin lote/numeraci├│n (`NULL`) hasta que M09 la apruebe y el admin defina la numeraci├│n.
- **Publicaci├│n**: consume el lote exacto; finalizar/cancelar devuelve ese lote. Reactivar exige que el lote siga vigente. La idempotencia de consumo es por organizaci├│n+rifa, no por lote.
- **Edici├│n**: en borrador/rechazada se puede cambiar lote/numeraci├│n; en estados publicados se bloquea. El chequeo estructural compara el POST crudo antes de normalizar las gratuitas pendientes.
- **Regresi├│n**: se corrigi├│ la edici├│n de gratuitas pendientes para permitir solo t├¡tulo/descripci├│n/condiciones/imagen/fecha y rechazar precio/numeraci├│n/tipo/lote con 422.
- **Validaci├│n**: SECURITY `ACCEPTED_WITH_RISKS`; QA `ACCEPTED` (lote/numeraci├│n, publicaci├│n, gratuita, bloqueos, IDOR, arrays, UI y limpieza). `tu-suerte` intacto.

### ADR-037: Editor HTML y galer├¡a de im├ígenes por rifa ÔÇö M03.2 (2026-11-10)
- **Editor**: la descripci├│n de la rifa usa CKEditor 5 Classic con fallback a textarea. El HTML se sanitiza en el servidor con `Html_sanitizer` (allowlist de etiquetas/atributos, URLs http/https/mailto, im├ígenes externas http/https, sin script/iframe/style/on*). El admin renderiza la descripci├│n sanitizada. **Actualizaci├│n 2026-11-11**: en Mis Rifas se retir├│ CKEditor por un fallo del bundle con Chrome actual y la descripci├│n qued├│ como textarea simple (ver ADR-047); el saneamiento del backend se mantiene.
- **Galer├¡a**: `rif_rifa_imagenes` guarda hasta 3 im├ígenes por rifa; una principal. La portada se sincroniza con `rif_rifas.rifa_imagen`. Se puede subir, marcar portada y eliminar; al eliminar la portada se promueve la siguiente. Portada obligatoria para publicar (`motivo=sin_portada`).
- **Archivos**: `upload/rifas/{org_id}/` con MIME real, <=4MB, nombre aleatorio. `Media::rifa($id)` sirve la portada y `Media::rifa_imagen($img_id)` la galer├¡a, con autorizaci├│n por estado/rol real/BD/organizaci├│n.
- **Concurrencia**: `Rifa_imagen_model` bloquea la rifa padre (`FOR UPDATE`) antes de contar/insertar/marcar/eliminar; el m├íximo 3 y la unicidad de portada se mantienen. Quedan LOW no bloqueantes de `img_orden` duplicado y 500 transitorio en borrado concurrente.
- **Seguridad**: `Media` revalida `usu_tipoper` real desde `cab_usuarios` (no conf├¡a en `es_master` de sesi├│n) y exige `usu_status=1`; el m├íster real puede ver im├ígenes de organizaciones suspendidas por moderaci├│n.
- **Validaci├│n**: SECURITY `ACCEPTED_WITH_RISKS`; QA `ACCEPTED` (sanitizer/XSS, CKEditor, galer├¡a, portada, concurrencia, Media, publicaci├│n, IDOR, CSRF, admin, regresi├│n M03.1/M02.1 y limpieza). `tu-suerte` intacto.

### ADR-038: Inventario de tickets, bloqueos y venta presencial ÔÇö M03.3 (2026-11-10)
- **Modelo de inventario**: `rif_tickets` guarda solo n├║meros ocupados (sparse). `disponibles = total - reservados - pagados - bloqueados`; no se precargan millones de filas. La numeraci├│n total sigue en `rif_rifas`. El UNIQUE por `tick_numero` y por `tick_numero_int` evita dobles ventas y duplicados si cambia el padding.
- **Estados**: `reservado` (comprador, pago pendiente), `pagado` (confirmado por organizador o venta presencial) y `bloqueado` (retirado de la venta por el organizador). Las transiciones se auditan en `rif_ticket_historial`; liberar borra la fila y deja historial.
- **Bloqueos**: el organizador acepta rangos y listas (`10-20, 25, 86`); la operaci├│n es todo o nada. Bloquear/liberar usa `SELECT ... FOR UPDATE` sobre la rifa, parseo previo al lock, `affected_rows` y transacci├│n. Liberar solo acepta n├║meros bloqueados. El listado de bloqueos se limita a 2,000 filas y la UI avisa si hay m├ís.
- **Venta presencial**: el organizador puede marcar n├║meros como pagados con nombre de comprador, para eventos sin compra web; no pisa reservados/pagados, convierte bloqueados a pagados y guarda snapshot de precio/moneda.
- **Asignaci├│n**: `rifa_modo_asignacion` manual/automatica. En autom├ítica `reservar_automatico()` asigna N n├║meros aleatorios con `random_int`, sin duplicados, con lock y UNIQUE; exige modo automatic y admite `org_id`. M07 la usar├í en el checkout.
- **Visibilidad**: `rifa_mostrar_reservados=1` mostrar├í reservados/bloqueados en el sitio p├║blico; `0` mostrar├í solo disponibles. M03.3 solo persiste el ajuste; el endpoint p├║blico es M07 y no debe reutilizar `get_mapa()` del organizador (expone comprador/motivo).
- **Integridad**: en borrador/rechazada se bloquea cambiar numeraci├│n/lote/padding/tipo si ya existen tickets, con revalidaci├│n despu├®s de normalizar el lote. Los endpoints de organizador filtran por `org_id` de sesi├│n; el admin solo lee con `autorizar_accion('consultar')`.
- **Validaci├│n**: DATABASE doble aplicaci├│n idempotente (`create_tickets_inventory` + `harden_tickets_inventory`); SECURITY `ACCEPTED`; QA `ACCEPTED_WITH_RISKS` (86/86 pruebas; NOT_RUN HTTP autenticado/CSRF/IDOR din├ímico y UI visual por falta de credenciales). `tu-suerte`/rifa 103 intactos; `rif_tickets=0`, `rif_ticket_historial=0` tras limpieza.
- **Pendiente M07**: endpoint p├║blico de disponibilidad que respete `rifa_mostrar_reservados`, FKs de `tick_orden_id`/`tick_comprador_id`, rate limiting y prueba de carrera `actualizar` vs `bloquear`.

### ADR-039: Monedas y tasas de cambio ÔÇö M04 (2026-11-10)
- **Cat├ílogo**: `rif_monedas` con base USD y seeds EUR/VES/COP/MXN/USDT/GBP. `mon_codigo` es VARCHAR(10) para admitir USDT; se ampliaron `rif_rifas.rifa_moneda`, `rif_planes.plan_moneda` y `rif_tickets.tick_moneda` a VARCHAR(10).
- **Tasas**: `rif_tasas_cambio` guarda `tasa_valor` como unidades de la moneda por 1 USD, con UNIQUE (moneda, fecha). La tasa actual es la ├║ltima con fecha <= hoy. USD siempre 1.0000. El historial queda en la misma tabla; `get_tasa_actual`/`get_tasas` alimentan el modal.
- **Reglas**: USD no puede eliminarse, desactivarse ni cambiar de c├│digo. No se elimina/desactiva una moneda en uso por rifas, planes, tickets, ├│rdenes o planes de cr├®dito, ni se cambia su c├│digo si est├í referenciada. Las tasas no-USD se validan con regex de hasta 9 enteros y 10 decimales; valores que redondean a 0 se rechazan.
- **UI**: `/monedas` con DataTables, modal de moneda (c├│digo, nombre, s├¡mbolo, decimales, orden, estado, fuente API futura y tasa inicial) y modal de tasas (vigente + historial + alta/edici├│n por fecha). La vista oculta acciones seg├║n permisos; el backend autoriza por endpoint.
- **Integraci├│n**: `MisRifas` y `PlanesRifa` obtienen monedas activas del cat├ílogo y validan contra ├®l; si el cat├ílogo no est├í disponible, el guardado falla con 422 (sin fallback de validaci├│n). Los `<select>` muestran el cat├ílogo activo.
- **API futura**: `mon_api_fuente`, `mon_api_codigo`, `mon_api_ultima_sync` y `tasa_origen=api` quedan preparados; la sincronizaci├│n autom├ítica no est├í implementada.
- **Validaci├│n**: DATABASE idempotente (`create_monedas_module`, `widen_currency_columns`); SECURITY `ACCEPTED` (sin MEDIUM/HIGH abiertos); QA `ACCEPTED_WITH_RISKS` (100/100 pruebas; NOT_RUN HTTP autenticado, CSRF/403 din├ímico y UI visual). `tu-suerte`/rifa 103 intactos; `rif_monedas=7`, `rif_tasas_cambio=1`. Nota: rifa 103 tiene 4 tickets bloqueados reales (05,07,22,76, motivo "Para sorteo de premios", actor `hcrespo`) que deben preservarse.
- **Pendientes**: M05 m├®todos de pago din├ímicos; sincronizaci├│n API de tasas; rechazo estricto de USD distinto de 1 en `guardar-tasa` si se desea; ├¡ndices en `rif_tickets.tick_moneda` y `cab_movplanes.mov_moneda`; prueba de carrera entre creaci├│n de rifa/plan y borrado de moneda.

### ADR-040: M├®todos de pago din├ímicos ÔÇö M05 (2026-11-10)
- **Cat├ílogo**: `rif_metodos_pago` distingue plantillas globales (`met_scope='global'`) de m├®todos propios (`met_scope='organizador'`, `met_org_id`). Los campos viven en `rif_metodo_campos` y soportan text/email/tel/number/url/textarea/select, obligatoriedad, placeholder, ayuda y opciones.
- **Configuraci├│n**: cada organizador crea una instancia en `rif_org_metodos` y completa valores en `rif_org_metodo_valores`. Los globales no se editan por el organizador; solo se completan sus valores. Los propios permiten editar nombre, instrucciones y campos.
- **Selecci├│n por rifa**: `rif_rifa_metodos` vincula la rifa con instancias activas y completas. `MisRifas` sincroniza `rifa_metodos[]` solo si el bloque fue enviado (`rifa_metodos_present`). Una rifa paga no puede publicarse/reactivarse sin al menos un m├®todo activo y completo; una rifa activa/pausada no puede quedar sin m├®todos al editar.
- **Protecciones**: no se elimina un m├®todo propio vinculado a cualquier rifa (hist├│rico incluido); no se desactiva un global con organizadores configurados o rifas activas; no se modifican campos de un m├®todo vinculado a una rifa no cerrada. El estado global solo cambia por el endpoint de status, no por el formulario de edici├│n.
- **UI**: `/metodos-pago` administra plantillas globales y campos. `/mis-metodos-pago` permite usar/desconfigurar globales, crear m├®todos propios, completar valores, activar/desactivar y eliminar propios sin v├¡nculos. El formulario de rifa muestra checkboxes de m├®todos completos.
- **Validaci├│n**: DATABASE idempotente (`create_payment_methods_module`); SECURITY `ACCEPTED` (M1/M2/M3 y LOW relevantes cerrados); QA `ACCEPTED_WITH_RISKS` (F1 corregido; 77/77 regresi├│n; NOT_RUN HTTP autenticado/UI visual/IDOR real). Datos reales preservados: `orgmet 44` (Binance Pay, org 33) con 2 valores, sin v├¡nculos a rifas; 4 tickets bloqueados de rifa 103; `rif_monedas=7`, `rif_tasas_cambio=1`.
- **Pendientes**: M07 checkout p├║blico que use los m├®todos/valores seleccionados y respete `rifa_mostrar_reservados`; snapshots de m├®todo/valores en ├│rdenes; guarda de edici├│n de campos acotada a `activa`/`pausada` si se desea permitir editar m├®todos de borradores; pruebas HTTP autenticadas y UI visual.

### ADR-041: Checkout p├║blico y ├│rdenes ÔÇö M07 (2026-11-10)
- **Sitio p├║blico**: `/sitio/{slug}` muestra rifas activas; `/sitio/{slug}/rifa/{rifa_slug}` es la ficha/checkout; `/orden/{codigo}` muestra la orden. Se agregaron rutas equivalentes para hosts tenant (`/rifa/...`, `/orden/...`) y se mantiene la resoluci├│n de tenant por host o slug. La ficha respeta `rifa_mostrar_reservados`: si es 0 solo devuelve n├║meros disponibles y oculta estados; el mapa p├║blico nunca expone comprador ni motivo.
- **├ôrdenes**: `rif_ordenes` guarda comprador, cantidad, precio/total/moneda, m├®todo elegido, snapshot JSON del m├®todo/valores, estado y expiraci├│n. La creaci├│n es transaccional: lock de rifa, parseo/validaci├│n previa, reserva at├│mica de tickets `reservado` y rollback ante conflicto. Manual usa n├║meros elegidos; autom├ítica asigna aleatorios con `random_int`.
- **Estados**: `pendiente` ÔåÆ `pagada` (aprueba organizador, tickets pasan a `pagado`) o `rechazada`/`expirada` (tickets se liberan y queda historial). No se aprueban/rechazan/expiran ├│rdenes cerradas y no se borran tickets pagados. La aprobaci├│n/rechazo se hace desde `/mis-ordenes` (URL libre, organizaci├│n desde sesi├│n).
- **Abuso**: tope de 10 tickets pendientes por IP y tope global del 80% del inventario; rate-limit de 20 ├│rdenes/IP/15 min; token de checkout por rifa en sesi├│n (m├íximo 10 tokens por rifa, 5 rifas) y throttle de 10 s; validaci├│n/rate-limit antes del lock y revalidaci├│n bajo `FOR UPDATE`. TTL: `auto=1` + TTL 0 usa 60 min; `auto=0` no expira.
- **Privacidad**: la orden p├║blica enmascara nombre, email, tel├®fono y documento; `noindex, nofollow` + `no-store` en `/orden/{codigo}`. CSRF global en el checkout; se usa `REMOTE_ADDR` para rate-limit (no headers CDN).
- **Validaci├│n**: DATABASE idempotente (`create_orders_module`); SECURITY `ACCEPTED_WITH_RISKS` (tope distribuido 80% y dependencia de IP real/proxy; sin CAPTCHA/verificaci├│n email); QA `ACCEPTED_WITH_RISKS` (120/120 aserciones, HTTP p├║blico 200/403/409/422; NOT_RUN E2E autenticado, IDOR con dos organizadores y UI visual). Datos reales intactos: `rif_ordenes=0`, 4 tickets bloqueados de rifa 103, historial 4, orgmet 44 Binance Pay + 2 valores, monedas 7, tasas 1, m├®todos 6, campos 16.
- **Pendientes**: CAPTCHA/verificaci├│n de email; agregaci├│n IPv6 /64; garantizar IP real detr├ís de proxy/CDN; m├¡nimo disponible real; cron de expiraci├│n; ├¡ndices `(ord_rifa_id, ord_ip, ord_created_at)` y `(ord_estado, ord_reserva_expira_at)`; E2E autenticado/IDOR/UI; posible snapshots inmutables en ├│rdenes.

### ADR-042: Icono y logo de m├®todos de pago ÔÇö M05/M07 (2026-11-10)
- **Medios**: `rif_metodos_pago` agrega `met_icono` (clase KeenIcons de una whitelist) y `met_imagen` (archivo local del logo). Los globales se siembran con iconos (`ki-bank`, `ki-phone`, `ki-dollar`, `ki-wallet`, `ki-credit-cart`, `ki-bill`). Los m├®todos propios permiten subir un logo y elegir icono.
- **Subida**: `Metodo_logo` procesa `met_logo` (JPG/PNG/WEBP, m├íximo 4 MB), valida MIME real y guarda en `upload/metodos/` con nombre aleatorio. No se aceptan URLs externas. `Media::metodo_imagen()` sirve el logo; los activos son p├║blicos y los inactivos solo master/propietario.
- **Persistencia**: admin (`Metodo_pago_model`) y organizador (`Org_metodo_model`) guardan icono/archivo; al reemplazar o quitar el logo se borra el archivo anterior. El snapshot de la orden incluye la URL del logo vigente.
- **Render**: icono/logo se muestran en admin, Mis M├®todos, selecci├│n de m├®todos de la rifa, checkout p├║blico y orden. Fallback `ki-bill` si no hay logo.
- **Validaci├│n**: SECURITY `ACCEPTED_WITH_RISKS` (residual bajo de im├ígenes externas ya eliminado; ahora archivos locales con MIME/l├¡mite); QA manual PASS (persistencia global/custom, snapshot, Media 200/404, validaci├│n de archivos, sin residuos). NOT_RUN: admin/organizador autenticado y UI visual.
- **Pendientes**: fallback visual si el archivo se pierde; unificar whitelist de iconos en un helper; limpieza de logos hu├®rfanos si se borra un m├®todo directamente en BD.

### ADR-043: Compra de planes/lotes reutilizando Comprar Cr├®ditos - M08 (2026-11-10)
- **Decisi├│n**: `Comprar Cr├®ditos` (`comprar-creditos`) se reutiliza como **Comprar Planes**. El organizador compra lotes de rifa por cantidad; el men├║ `Plan/index` se retir├│ y `men_id=139` se renombr├│ a `Comprar Planes` conservando URL, slug y permisos del rol `1000`. No se cre├│ un alias sin men├║ porque `MY_Controller` aplica deny-by-default por URL registrada.
- **Ofertas**: `cab_planes` agrega `pla_tipo` (`creditos`/`plan_rifa`), `pla_rif_plan_id`, `pla_rif_num_id` (0=ilimitado) y `pla_rif_periodo`; UNIQUE `(pla_rif_plan_id, pla_rif_num_id)`. `Plan_compra_model` sincroniza ofertas desde `rif_planes`, `rif_plan_numeraciones` y `rif_numeraciones` solo despu├®s de mutaciones POST de `PlanesRifa` (crear/actualizar/eliminar/status de planes y numeraciones), nunca desde el GET de compra.
- **Autoridad de datos**: `get_oferta()` relee la fuente autoritativa y devuelve precio/moneda/periodo actuales; rechaza opciones o numeraciones inactivas y tipos incompatibles. `get_ofertas_activas()` tambi├®n calcula precio/moneda/periodo desde la fuente. El total se calcula siempre en servidor; la cantidad se valida estrictamente como entero 1..10000.
- **Orden y lote**: `rif_plan_compras` guarda `compra_mov_id` UNIQUE, org, plan, opci├│n, cantidad (0=ilimitado), periodo, precio unitario, total, moneda, lote y estado. Al liquidar Stripe/BTCPay se crea `rif_plan_asignaciones` en la misma transacci├│n; `crear_lote_para_orden()` es idempotente por `compra_mov_id`/`compra_asig_id`. Finitos: `asig_num_id` + `asig_cantidad`; ilimitados: ambos NULL y `asig_fin` +1 mes/a├▒o.
- **Protecciones**: no se degrada una orden de plan a cr├®ditos si falta `rif_plan_compras`; `_orden_es_plan()` aborta el settlement. La cancelaci├│n es transaccional y rechaza compras pagadas o con lote. FKs de `rif_plan_compras` y `rif_plan_asignaciones` hacia organizador/lote usan `RESTRICT` para preservar trazabilidad.
- **Migraciones**: `2026-11-10_merge_plan_purchase.sql` (columnas, tabla, backfill, men├║) y `2026-11-10_z_harden_plan_purchase_fks.sql` (FKs RESTRICT). Ambas aplicadas e idempotentes; la segunda debe ejecutarse despu├®s de la primera.
- **Validaci├│n**: SECURITY `ACCEPTED_WITH_RISKS` sin hallazgos altos/cr├¡ticos; QA `ACCEPTED_WITH_RISKS` tras corregir QA-M08-01/02/03 (ilimitados con vencimiento, cantidad estricta, cancelaci├│n at├│mica). Pruebas CLI con rollback: finitos 2 lotes, ilimitados mensual/anual, Stripe/BTCPay idempotentes, sin degradaci├│n a cr├®ditos, FKs RESTRICT, datos reales intactos. NOT_RUN: HTTP autenticado, webhooks firmados reales, concurrencia multi-request y UI visual.
- **Pendientes**: prueba E2E autenticada y visual; persistir un tipo inmutable de orden (`mov_tipo`) para no depender de `cab_planes`; rate-limit de sincronizaci├│n; `compra_mov_id` sin FK f├¡sica.

### ADR-045: Planes ilimitados mensual, semestral y anual (2026-11-11)
- **Decisi├│n**: se agreg├│ el periodo `semestral` y se crearon tres planes ilimitados de lanzamiento:
  - `Sortea2 Ilimitado Mensual` ÔÇö USD 9.99 ÔÇö 1 mes (`plan_id=176`, oferta `pla_id=27`).
  - `Sortea2 Ilimitado Semestral` ÔÇö USD 49.99 ÔÇö 6 meses (`plan_id=177`, oferta `pla_id=28`).
  - `Sortea2 Ilimitado Anual` ÔÇö USD 79.99 ÔÇö 12 meses (`plan_id=178`, oferta `pla_id=29`).
- **Semestral**: migraci├│n `2026-11-11_add_semestral_period.sql` ampl├¡a `rif_planes.plan_periodo`, `cab_planes.pla_rif_periodo` y `rif_plan_compras.compra_periodo`. La asignaci├│n/compra calcula `asig_fin` a +6 meses; mensual +1 mes; anual +1 a├▒o.
- **UI**: en el modal de Planes de Rifa, el campo **Vigencia** se oculta para planes `rifas` y se muestra para `ilimitado` con opciones Mensual, Semestral y Anual. Antes el select deshabilitado solo dejaba ver ÔÇ£Sin l├¡miteÔÇØ para quien no cambiaba el tipo.
- **Seed**: `database/2026-11-11_seed_unlimited_plans.sql` es idempotente y no crea opciones de numeraci├│n (los ilimitados eligen numeraci├│n por rifa). Se sincronizaron las ofertas en `cab_planes`.
- **Validaci├│n**: migraci├│n aplicada; `get_oferta`/`get_ofertas_activas` devuelven precios 9.99/49.99/79.99 y periodos correctos; compra/assignment de prueba en transacci├│n semestral gener├│ `asig_fin` +6 meses y `asig_cantidad=NULL`; rollback sin residuos. `php -l` y `node --check` OK. Se detect├│ una asignaci├│n real mensual activa para `org_id=33` (`asig_id=160`, plan 176, fin 2026-12-11, notas "Para prueba mensual"); se preserv├│ sin modificarla.

### ADR-044: Precios de lanzamiento de planes de rifa (2026-11-11)
- **Decisi├│n**: iniciar con precios bajos para atraer organizadores. Los precios son por lote, no por ticket final; el organizador define el precio de venta de cada n├║mero.
- **Planes y precios**:
  - `Sortea2 S1` ÔÇö 100 n├║meros ÔÇö **USD 1.00** (`plan_id=121`).
  - `Sortea2 S2` ÔÇö 1.000 n├║meros ÔÇö **USD 7.00** (`plan_id=167`).
  - `Sortea2 S3` ÔÇö 10.000 n├║meros ÔÇö **USD 50.00** (`plan_id=168`).
- **Seed**: `database/2026-11-11_seed_launch_plans.sql` es idempotente y crea/actualiza planes y opciones `rif_plan_numeraciones`. Luego se ejecut├│ `Plan_compra_model::sincronizar_todas()` para generar las ofertas `cab_planes` 12, 25 y 26.
- **Precio tachado**: para planes por rifas, `rif_planes.plan_precio` guarda el precio regular de lista ($2.00/$18.00/$150.00) y `rif_plan_numeraciones.pnum_precio` el precio actual de lanzamiento ($1.00/$7.00/$50.00). `Plan_compra_model` expone `pla_precio_regular`; la vista muestra el regular tachado, el badge de descuento y el precio actual. El cobro sigue usando `pnum_precio`.
- **Configuraci├│n**: en el modal de Planes de Rifa, para `plan_tipo='rifas'` el campo se etiqueta **Precio regular (tachado)** y cada opci├│n usa **Precio actual por rifa**. El porcentaje se calcula autom├íticamente; no hay campo de porcentaje separado. Para planes ilimitados el campo vuelve a ser **Precio del plan** y no genera descuento.
- **Datos preservados**: la asignaci├│n real del plan 121 y la rifa 103 no se tocaron; solo se actualiz├│ el precio de la opci├│n de 100 n├║meros y `plan_limite` a 100. El precio de lotes ya asignados no cambia.
- **Validaci├│n**: seed aplicado, sincronizaci├│n `sync=1`, consultas confirman planes/opciones/ofertas con precios 1.00/7.00/50.00 USD. No se ejecut├│ compra HTTP real.

### ADR-046: Moderaci├│n de rifas gratuitas y cancelaciones - M09 (2026-11-11)
- **Decisi├│n**: `/rifas` deja de ser solo lectura. El admin puede aprobar/rechazar rifas gratuitas pendientes y aprobar/rechazar solicitudes de cancelaci├│n. Las transiciones se hacen con `Rifa_model` y `FOR UPDATE`, no mediante SQL directo.
- **Rifas gratuitas**: aprobar exige una numeraci├│n activa (`num_id`); el modelo valida rango, padding, cantidad, portada, t├¡tulo y fecha futura, asigna `rifa_num_id` y campos de numeraci├│n, y publica la rifa (`activa`). Rechazar exige motivo y deja la rifa en `rechazada`.
- **Cancelaciones**: aprobar solo desde `cancelacion_solicitada`; cancela, devuelve cupo y conserva/actualiza el motivo. Rechazar restaura `rifa_estado_previo` y limpia la solicitud. Se bloquea la aprobaci├│n si hay tickets `pagado` u ├│rdenes `pagada` para evitar cerrar una rifa con ventas sin reembolso.
- **UI**: acciones en DataTables (`btn-aprobar-gratuita`, `btn-rechazar-gratuita`, `btn-aprobar-cancelacion`, `btn-rechazar-cancelacion`), modales independientes, selector de numeraci├│n activa y motivos con validaci├│n. Los botones se generan solo si el rol tiene `modificar`.
- **Rutas**: `rifas/aprobar-gratuita/:id`, `rifas/rechazar-gratuita/:id`, `rifas/aprobar-cancelacion/:id`, `rifas/rechazar-cancelacion/:id`. Son POST+AJAX, usan CSRF global y `autorizar_accion('modificar')`.
- **Auditor├¡a**: `RIFA_APROBAR_GRATUITA`, `RIFA_RECHAZAR_GRATUITA`, `RIFA_CANCELACION_APROBAR`, `RIFA_CANCELACION_RECHAZAR`.
- **Validaci├│n**: `php -l` OK; render y `node --check` OK; CLI transaccional aprob├│ una gratuita con numeraci├│n 1.000 y revirti├│; cancelar/rechazar cancelaci├│n OK; cancelaci├│n con ticket pagado devuelve `ventas_activas` y sin ticket cancela; rollback sin residuos. Rutas nuevas responden 403 sin sesi├│n. SECURITY `ACCEPTED_WITH_RISKS`; QA `ACCEPTED_WITH_RISKS` (28 PASS / 0 FAIL / 7 NOT_RUN) tras bloquear cancelaciones con ventas pagadas.
- **Riesgos pendientes**: la aprobaci├│n no congela ediciones posteriores de portada/fecha/contenido (M-01); bit├ícora no at├│mica; TOCTOU de numeraci├│n; falta prueba HTTP autenticada y concurrencia real. No hay datos reales de prueba modificados.

### ADR-047: Correcci├│n de UI de Mis Rifas: descripci├│n, im├ígenes y portada (2026-11-11)
- **Problema**: al crear una rifa, la descripci├│n no aceptaba escritura; la vista previa de "Imagen de la rifa" y de las im├ígenes adicionales no se mostraba; el campo ├║nico de imagen duplicaba la galer├¡a y su selecci├│n de portada.
- **Causa ra├¡z**:
  1. El bundle `ckeditor-classic.bundle.js` lanza `TypeError: Cannot read properties of undefined (reading 'flush')` al escribir, incluso en una p├ígina aislada sin el resto del sistema. El editor quedaba inutilizable.
  2. El CSP enviado por `Security_headers.php` usaba `img-src 'self' data: https:` y bloqueaba las URL `blob:` que genera `URL.createObjectURL()` para las vistas previas locales.
- **Decisi├│n**:
  1. Retirar CKEditor 5 de `MisRifas` (vista y assets del controlador) y dejar `rifa_descripcion` como `textarea` normal. El backend conserva `Html_sanitizer` y el l├¡mite de 20000 caracteres.
  2. Eliminar el input legacy `rifa_imagen` de la vista. La galer├¡a (`rifa_imagenes[]` en creaci├│n y `imagen-subir` en edici├│n) es la ├║nica v├¡a de im├ígenes y define la portada. El backend mantiene el fallback legacy para compatibilidad, pero ya no se expone en el formulario.
  3. Agregar `blob:` a `img-src` del CSP para permitir las vistas previas locales de la galer├¡a.
- **Archivos**: `application/views/pages/mis_rifas/index.php`, `application/controllers/MisRifas.php`, `application/hooks/Security_headers.php`.
- **Validaci├│n**: `php -l` OK en los tres archivos; `git diff --check` OK. Playwright con Chrome headless y sesi├│n real: el textarea acepta texto; no existen `#rifa_imagen`, etiqueta "Imagen de la rifa", `.ck-editor` ni script de CKEditor; al seleccionar 2 im├ígenes la galer├¡a muestra 2 tarjetas con `blob:` y ambas im├ígenes visibles (`naturalWidth > 0`); CSP incluye `blob:`; sin errores de p├ígina ni de CSP. No se guard├│ ninguna rifa de prueba.
- **Riesgos/pendientes**: los m├│dulos `CorreosPromocionales` y `PlantillasCorreo` siguen cargando el bundle CKEditor y podr├¡an presentar el mismo fallo; no se tocaron en este cambio. La edici├│n de una rifa existente no se pudo probar desde la tabla porque la sesi├│n de prueba no mostr├│ acciones de organizador; el flujo de edici├│n no se modific├│ salvo la eliminaci├│n del campo legacy.

### ADR-048: Precio del ticket en rifas gratuitas (2026-11-11)
- **Decisi├│n**: el tipo `gratuita` significa **publicaci├│n gratuita**: no consume un lote del plan y queda en `pendiente_aprobacion` hasta que el admin la apruebe (M09). No significa que el ticket sea gratis. Toda rifa, incluida la gratuita, debe definir un precio de ticket mayor que cero para recaudar fondos.
- **Backend**: `MisRifas::_recoger_post` normaliza el precio para ambos tipos; `_validar` exige `rifa_precio > 0` y `_mapear_data_guardado` ya no fuerza `0.00` en gratuitas. `Rifa_model::_validar_publicacion` exige precio v├ílido tambi├®n antes de publicar/aprobar una gratuita. `Orden_model` acepta `paga` y `gratuita` siempre que el precio sea mayor que cero, y `Publico` muestra el checkout de gratuitas con precio en lugar de bloquearlas.
- **UI**: en Mis Rifas el precio, la moneda y los m├®todos de pago permanecen visibles para gratuitas; el selector aclara ÔÇ£Gratuita (publicaci├│n gratis)ÔÇØ y el aviso explica que la numeraci├│n se asigna al aprobar. Las tablas de Mis Rifas y Rifas muestran el precio tambi├®n para gratuitas.
- **Compatibilidad**: el fallback legacy de `rifa_imagen` se conserva en el backend, aunque la vista usa solo la galer├¡a. Las gratuitas hist├│ricas con precio 0 no podr├ín publicarse/aprobarse hasta que se corrija su precio.
- **Validaci├│n**: `php -l` OK en controladores, modelos y vistas; `git diff --check` OK. Pruebas aisladas: `Rifa_model::_validar_publicacion` acepta gratuita con precio 5 y rechaza precio 0; `MisRifas::_validar` acepta gratuita con precio 5 y rechaza 0; `_tipo_html` de Rifas y MisRifas muestra ÔÇ£Gratuita 5.00 USDÔÇØ. Playwright/Chrome: al elegir gratuita el precio y m├®todos siguen visibles, el plan se oculta, se exige precio y el submit con precio 5 pas├│ la validaci├│n (petici├│n interceptada y abortada; no se cre├│ ninguna rifa).
- **Riesgos/pendientes**: los m├®todos de pago siguen siendo opcionales al crear, pero `publicar` y `reactivar` exigen al menos uno activo y completo para cualquier rifa con precio > 0; una activa/pausada tampoco puede quedarse sin m├®todos. No se prob├│ un checkout p├║blico real de una gratuita porque no hab├¡a datos de prueba; queda pendiente E2E con una gratuita aprobada.

### ADR-047: Agrupaci├│n de Organizadores y Rifas bajo Administraci├│n (2026-11-11)
- **Decisi├│n**: crear el men├║ padre `Administraci├│n` y mover `Organizadores` y `Rifas` como submen├║s. El objetivo es separar la operaci├│n administrativa de los m├│dulos de configuraci├│n y reportes.
- **Men├║**: padre `men_id=147`, slug `administracion`, `men_tipo=0`, orden 9, icono `ki-duotone ki-shield-tick`. Hijos: `Organizadores` (`men_id=142`, orden 1) y `Rifas` (`men_id=144`, orden 2), ambos `men_tipo=1` y `sub_men_id=147`.
- **Permisos**: se cre├│ `cab_permisologia`/`cab_permiaccion` `1000_147` para el rol Admin Master. Los permisos existentes de los hijos no se modificaron.
- **Migraci├│n**: `database/2026-11-11_move_admin_menus.sql`, idempotente. Invalida `permisos_version` para que las sesiones reconstruyan el snapshot del men├║.
- **Validaci├│n**: `Menu_model::get_arbol_por_usuario('000001','1000')` devuelve `Administraci├│n` con `Organizadores` y `Rifas` como hijos; el resto del ├írbol permanece igual.

### ADR-048: URLs de media en el sitio p├║blico multi-tenant (2026-11-11)
- **Problema**: `Publico_Controller` reescribe `base_url` a `/sitio/<slug>/`; al generar im├ígenes con `base_url('media/rifa/...')` el HTML apuntaba a `/sitio/<slug>/media/...`, que devuelve 404.
- **Decisi├│n**: las im├ígenes del sitio p├║blico se construyen con `Tenant::asset('media/...')`, que usa la ra├¡z de la app en resoluci├│n local y el host del tenant en producci├│n. Las vistas reciben `media_base` desde `Publico`.
- **Aplicaci├│n**: portada y galer├¡a de la ficha, tarjetas del home y logos de m├®todos de pago.
- **Validaci├│n**: `/sitio/tu-suerte` y `/sitio/tu-suerte/rifa/gran-rifa-de-aniversario` generan URLs `http://localhost/Sortea2_1.0/media/rifa/...`; `media/rifa/103`, `media/rifa/285` y `media/rifa-imagen/1` responden 200 con `image/jpeg`.

### ADR-049: Redise├▒o de ficha p├║blica, selecci├│n de n├║meros y comprobante de pago (2026-11-13)
- **Decisi├│n**: modernizar la ficha p├║blica del organizador con hero visual, progreso de venta, n├║meros seleccionables sin checkbox, buscador exacto, selecci├│n al azar por cantidad, m├®todos de pago como tarjetas con icono/imagen, galer├¡a modal y soporte/captura del pago en el mismo checkout.
- **UI**: `application/views/publico/rifa.php` reemplaza el select de m├®todos por radios tipo tarjeta, agrega chips de selecci├│n, barra de progreso, modal de galer├¡a, preview de captura, animaciones/transiciones y soporte claro/oscuro. La selecci├│n de n├║meros usa botones con estados `disponible`, `reservado`, `pagado` y `bloqueado`, sin checkbox.
- **Backend**: `Publico` agrega b├║squeda exacta (`buscar`), aleatorios (`aleatorios`) y captura p├║blica; `Rifa_ticket_model` implementa `buscar_numero_publico()` y `get_aleatorios_publicos()` con `random_int`. `Orden_model` guarda `ord_pago_soporte`, `ord_pago_captura`, `ord_pago_captura_mime`, `ord_pago_captura_size` y `ord_pago_captura_at`.
- **Persistencia**: migraciones `2026-11-13_add_payment_proof_to_orders.sql` y `2026-11-13_create_public_rate_limits.sql`. La captura se valida por MIME real (JPG/PNG/WEBP, m├íximo 5 MB) y se guarda en `upload/ordenes/<org_id>/`; se sirve por ruta p├║blica con c├│digo de orden y por `Media::orden_captura()` para el organizador/master.
- **Seguridad/abuso**: precheck de m├®todo/cantidad/n├║meros antes de subir la captura; l├¡mites por `REMOTE_ADDR` en `rif_rate_limits` (disponibilidad 120/60s, aleatorios 30/60s, subida 5/300s); rechazo/expiraci├│n limpian soporte, captura y archivo; `upload/ordenes/*` est├í en `.gitignore`; `X-Robots-Tag` y `no-store` en la captura.
- **Validaci├│n**: `php -l` y `node --check` OK; Chrome headless verifica selecci├│n, b├║squeda, azar, m├®todos, preview, galer├¡a, modo oscuro, m├│vil 390 sin overflow, flujo real con captura y limpieza. SECURITY `ACCEPTED_WITH_RISKS`; QA `ACCEPTED_WITH_RISKS`.
- **Riesgos**: M2 Medium residual en rifas de gran volumen/offset alto; rate limit depende de `REMOTE_ADDR` (detr├ís de proxy puede compartir clave); token de checkout reutilizable en fallos; pol├¡tica de retenci├│n de comprobantes y capability URL pendientes de decisi├│n de producto.

### ADR-050: Soporte de Google Tag Manager en Google Analytics (2026-11-30)
- **Decision**: agregar campo y switch para contenedor GTM (`GTM-XXXXXXXX`) al modulo `GoogleAnalytics`, manteniendo GA4 directo como alternativa excluyente.
- **Database**: migracion `2026-11-30_add_gtm_google_analytics.sql` agrega `ga_gtm_id` y `ga_gtm_activo` a `cab_google_analytics`; configura `GTM-W39GZDXB` y desactiva GA4 directo para evitar doble conteo.
- **Backend**: `GoogleAnalytics::guardar()` valida `GTM-[A-Z0-9]{4,16}`, exige ID si GTM esta activo y rechaza GTM + GA4 directo simultaneos.
- **Frontend**: campo `gtm_id`, switch `gtm_activo`, errores inline y exclusion mutua en JS. `partials/_google_analytics.php` renderiza el snippet GTM en el head; `partials/_google_analytics_body.php` agrega el `<noscript>` justo despues de `<body>` en `layouts/main.php` y `publico/layout.php`.
- **Docs**: `GOOGLE_ANALYTICS.md` y `DEPLOYMENT.md` actualizados.
- **Validacion**: migracion aplicada en `db_sortea2_1`; `php -l` sin errores. Sitio publico renderiza el contenedor en head y noscript. Render autenticado y POST real quedan `NOT_RUN` sin credenciales.

### ADR-051: IP real del cliente en Auth y plantillas (2026-11-30)
- **Problema**: `Auth` usaba `$this->input->ip_address()` en registro, recuperacion y bloqueo 2FA; detras de Cloudflare eso devuelve la IP del proxy.
- **Decision**: usar `_resolver_ip_cliente()` (que consume `app_resolver_client_ip` y `CF-Connecting-IP`/`True-Client-IP`/`X-Forwarded-For`) en esos flujos y en el preview de `PlantillasCorreo`.
- **Validacion**: `php -l` sin errores en `Auth.php` y `PlantillasCorreo.php`. La prueba con cabeceras Cloudflare queda cubierta por el helper compartido `network_helper`. No hay modulo de alertas ni tablas `cab_alertas_*` en este proyecto.
