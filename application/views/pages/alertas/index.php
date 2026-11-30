<?php
$config = $config ?? [];
$resumen = $resumen ?? [];
$variables = $variables ?? [];
$iconos = $iconos ?? [];
$tablas_disponibles = !empty($tablas_disponibles);
$puede_modificar = !empty($puede_modificar);
$disabled = $puede_modificar ? '' : 'disabled';
?>
<?php if (!$tablas_disponibles): ?>
<div class="alert alert-dismissible bg-light-warning d-flex flex-column flex-sm-row p-5 mb-7 border border-warning border-dashed">
    <i class="ki-duotone ki-information-5 fs-2hx text-warning me-4 mb-5 mb-sm-0"><span class="path1"></span><span class="path2"></span><span class="path3"></span></i>
    <div class="d-flex flex-column pe-0 pe-sm-10 justify-content-center">
        <h5 class="mb-1 text-warning fw-bold">Faltan las tablas del centro de alertas</h5>
        <span class="fs-7 text-gray-700">Ejecuta <code>database/2026-11-30_create_alertas_module.sql</code> para habilitar el módulo.</span>
    </div>
</div>
<?php endif; ?>

<div class="row g-6 mb-6">
    <div class="col-sm-6 col-xl-3">
        <div class="card card-flush h-100">
            <div class="card-body d-flex align-items-center">
                <div class="symbol symbol-45px me-4"><span class="symbol-label bg-light-primary"><i class="ki-duotone ki-notification-status fs-2 text-primary"><span class="path1"></span><span class="path2"></span><span class="path3"></span><span class="path4"></span></i></span></div>
                <div>
                    <div class="fs-2 fw-bold text-gray-900"><?php echo (int)($resumen['activos'] ?? 0); ?> / <?php echo (int)($resumen['eventos'] ?? 0); ?></div>
                    <div class="text-muted fs-7">Eventos activos</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card card-flush h-100">
            <div class="card-body d-flex align-items-center">
                <div class="symbol symbol-45px me-4"><span class="symbol-label bg-light-success"><i class="ki-duotone ki-check-circle fs-2 text-success"><span class="path1"></span><span class="path2"></span></i></span></div>
                <div>
                    <div class="fs-2 fw-bold text-gray-900"><?php echo (int)($resumen['enviados_24h'] ?? 0); ?></div>
                    <div class="text-muted fs-7">Enviados (24 h)</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card card-flush h-100">
            <div class="card-body d-flex align-items-center">
                <div class="symbol symbol-45px me-4"><span class="symbol-label bg-light-danger"><i class="ki-duotone ki-cross-circle fs-2 text-danger"><span class="path1"></span><span class="path2"></span></i></span></div>
                <div>
                    <div class="fs-2 fw-bold text-gray-900"><?php echo (int)($resumen['fallidos_24h'] ?? 0); ?></div>
                    <div class="text-muted fs-7">Fallidos (24 h)</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card card-flush h-100">
            <div class="card-body d-flex align-items-center">
                <div class="symbol symbol-45px me-4"><span class="symbol-label bg-light-info"><i class="ki-duotone ki-clock fs-2 text-info"><span class="path1"></span><span class="path2"></span></i></span></div>
                <div>
                    <div class="fs-4 fw-bold text-gray-900"><?php echo !empty($resumen['ultimo_envio']) ? htmlspecialchars(date('d/m/Y H:i', strtotime((string)$resumen['ultimo_envio'])), ENT_QUOTES, 'UTF-8') : '—'; ?></div>
                    <div class="text-muted fs-7">Último envío</div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card card-flush mb-6">
    <div class="card-header border-0 pt-6">
        <div class="card-title flex-column">
            <h3 class="fw-bold text-gray-900 mb-1">Credenciales de la API de PushMasters</h3>
            <span class="text-muted fs-7">Se envían como <code>X-Push-Key</code> and <code>X-Push-Secret</code> al proyecto configurado.</span>
        </div>
        <div class="card-toolbar">
            <span class="badge <?php echo !empty($config['activo']) ? 'badge-light-success' : 'badge-light-secondary'; ?> fw-bold" id="alertas_estado_badge">
                <?php echo !empty($config['activo']) ? 'Integración activa' : 'Integración inactiva'; ?>
            </span>
        </div>
    </div>
    <div class="card-body pt-0">
        <div class="notice d-flex bg-light-warning rounded border-warning border border-dashed p-4 mb-6">
            <i class="ki-duotone ki-shield-tick fs-2 text-warning me-3"><span class="path1"></span><span class="path2"></span></i>
            <div class="text-gray-700 fs-7">
                Las alertas llegan a <strong>todos los suscriptores del proyecto configurado</strong>. Usa un proyecto exclusivo de administradores: las plantillas incluyen datos personales (nombre, correo, IP, ubicación y compras).
            </div>
        </div>
        <form id="alertas_config_form" autocomplete="off">
            <div class="row g-6">
                <div class="col-12">
                    <div class="d-flex flex-stack border-bottom border-gray-200 pb-5 mb-2">
                        <div class="pe-5">
                            <label for="alertas_activo" class="fw-bold text-gray-900">Activar centro de alertas</label>
                            <div class="text-muted fs-7">Cuando está desactivado, ningún evento envía notificaciones.</div>
                        </div>
                        <div class="form-check form-switch form-check-custom form-check-solid">
                            <input class="form-check-input" id="alertas_activo" type="checkbox" name="activo" value="1" <?php echo !empty($config['activo']) ? 'checked' : ''; ?> <?php echo $disabled; ?>>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <label for="alertas_api_url" class="form-label fw-semibold">URL base de la API</label>
                    <input id="alertas_api_url" name="api_url" type="url" class="form-control form-control-solid" maxlength="255" placeholder="https://app.pushmasters.com/" value="<?php echo htmlspecialchars((string)($config['api_url'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" <?php echo $disabled; ?>>
                    <div class="invalid-feedback" id="error_api_url"></div>
                    <div class="form-text"><code>/api/v1/notifications</code> se añadirá automáticamente. En producción se exige HTTPS.</div>
                </div>
                <div class="col-lg-6">
                    <label for="alertas_api_key" class="form-label fw-semibold">Clave del proyecto (<code>X-Push-Key</code>)</label>
                    <input id="alertas_api_key" name="api_key" type="text" class="form-control form-control-solid" maxlength="120" placeholder="Clave pública del proyecto" value="<?php echo htmlspecialchars((string)($config['api_key'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" <?php echo $disabled; ?>>
                    <div class="invalid-feedback" id="error_api_key"></div>
                </div>
                <div class="col-lg-4">
                    <label for="alertas_api_secret" class="form-label fw-semibold">Secreto del proyecto (<code>X-Push-Secret</code>)</label>
                    <input id="alertas_api_secret" name="api_secret" type="password" class="form-control form-control-solid" maxlength="200" placeholder="<?php echo !empty($config['has_secret']) ? '•••••••• (unchanged)' : 'Secreto del proyecto'; ?>" <?php echo $disabled; ?>>
                    <div class="invalid-feedback" id="error_api_secret"></div>
                    <div class="form-text"><?php echo !empty($config['has_secret']) ? 'Ya hay un secreto guardado. Déjalo vacío para conservarlo.' : 'Se guarda cifrado con la clave de la aplicación.'; ?></div>
                </div>
                <div class="col-lg-2">
                    <label for="alertas_timeout" class="form-label fw-semibold">Tiempo de espera (s)</label>
                    <input id="alertas_timeout" name="timeout" type="number" min="2" max="10" step="1" class="form-control form-control-solid" value="<?php echo (int)($config['timeout'] ?? 3); ?>" <?php echo $disabled; ?>>
                    <div class="form-text">2–10 s.</div>
                </div>
                <div class="col-lg-6 d-flex align-items-end">
                    <div class="d-flex flex-wrap flex-md-nowrap justify-content-end align-items-center gap-2 w-100">
                        <button type="submit" class="btn btn-sm btn-primary flex-shrink-0" id="alertas_btn_guardar" <?php echo $disabled; ?>>
                            <i class="ki-duotone ki-check fs-4 me-1"><span class="path1"></span><span class="path2"></span></i> Save
                        </button>
                        <button type="button" class="btn btn-sm btn-light-primary flex-shrink-0" id="alertas_btn_probar" <?php echo $disabled; ?>>
                            <i class="ki-duotone ki-arrows-circle fs-4 me-1"><span class="path1"></span><span class="path2"></span></i> Probar conexión
                        </button>
                        <button type="button" class="btn btn-sm btn-light-warning flex-shrink-0" id="alertas_btn_prueba" <?php echo $disabled; ?>>
                            <i class="ki-duotone ki-send fs-4 me-1"><span class="path1"></span><span class="path2"></span></i> Enviar prueba
                        </button>
                    </div>
                </div>
            </div>
            <div class="mt-5 text-muted" id="alertas_config_msg"></div>
        </form>
    </div>
</div>

<div class="card card-flush mb-6">
    <div class="card-header border-0 pt-6">
        <div class="card-title">
            <div class="d-flex align-items-center position-relative my-1">
                <i class="ki-duotone ki-magnifier fs-3 text-muted position-absolute top-50 translate-middle-y ms-4"><span class="path1"></span><span class="path2"></span></i>
                <input type="text" id="alertas_filtro" class="form-control form-control-solid w-250px ps-12" placeholder="Buscar eventos..." />
            </div>
        </div>
        <div class="card-toolbar">
            <span class="text-muted fs-7">Los cambios de estado se guardan al instante.</span>
        </div>
    </div>
    <div class="card-body pt-0">
        <div class="table-responsive">
            <table class="table table-row-dashed table-row-gray-200 align-middle gs-0 gy-4" id="tabla_alertas">
                <thead>
                    <tr class="text-start text-gray-500 fw-bold fs-7 text-uppercase gs-0 border-bottom border-gray-200">
                        <th class="min-w-250px">Evento</th>
                        <th class="min-w-110px">Categoría</th>
                        <th class="min-w-100px">Severidad</th>
                        <th class="min-w-90px text-center">Enfriamiento</th>
                        <th class="min-w-140px">Último envío</th>
                        <th class="min-w-110px text-center">Estado</th>
                        <th class="min-w-90px text-end pe-2">Acciones</th>
                    </tr>
                </thead>
                <tbody class="text-gray-700 fw-semibold"></tbody>
            </table>
        </div>
    </div>
</div>

<!--begin::Modal plantilla-->
<div class="modal fade" id="modal_plantilla" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h2 class="fw-bold mb-1">Plantilla de alerta</h2>
                    <span class="text-muted fs-7" id="plantilla_evento_nombre"></span>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="plantilla_form" autocomplete="off">
                <div class="modal-body px-8 py-6">
                    <div class="alert alert-danger d-none" id="plantilla_errores"></div>
                    <input type="hidden" id="plantilla_id" value="0">

                    <div class="mb-4">
                        <label for="plantilla_titulo" class="form-label fw-semibold">Título</label>
                        <input id="plantilla_titulo" name="titulo" type="text" class="form-control form-control-solid" maxlength="150" placeholder="{{emoji}} Nuevo usuario: {{full_name}}">
                        <div class="invalid-feedback" id="error_plantilla_titulo"></div>
                        <div class="form-text">Hasta 150 caracteres. Se permiten variables.</div>
                    </div>

                    <div class="mb-4">
                        <label for="plantilla_cuerpo" class="form-label fw-semibold">Cuerpo</label>
                        <textarea id="plantilla_cuerpo" name="cuerpo" class="form-control form-control-solid" rows="9" maxlength="4000" placeholder="Usuario: {{user}}&#10;Correo: {{email}}"></textarea>
                        <div class="invalid-feedback" id="error_plantilla_cuerpo"></div>
                        <div class="form-text">Hasta 4000 caracteres. Se conservan las líneas en blanco.</div>
                    </div>

                    <div class="row g-4 mb-4">
                        <div class="col-md-4">
                            <label for="plantilla_alert_type" class="form-label fw-semibold">Tipo de alerta</label>
                            <select id="plantilla_alert_type" name="alert_type" class="form-select form-select-solid">
                                <option value="information">Información</option>
                                <option value="warning">Advertencia</option>
                                <option value="danger">Peligro</option>
                                <option value="alert">Alerta</option>
                                <option value="alarm">Alarma</option>
                            </select>
                            <div class="invalid-feedback" id="error_plantilla_alert_type"></div>
                        </div>
                        <div class="col-md-4">
                            <label for="plantilla_prioridad" class="form-label fw-semibold">Prioridad</label>
                            <select id="plantilla_prioridad" name="prioridad" class="form-select form-select-solid">
                                <option value="low">Baja</option>
                                <option value="normal">Normal</option>
                                <option value="high">Alta</option>
                                <option value="urgent">Urgente</option>
                            </select>
                            <div class="invalid-feedback" id="error_plantilla_prioridad"></div>
                        </div>
                        <div class="col-md-4">
                            <label for="plantilla_icono" class="form-label fw-semibold">Icono o emoji</label>
                            <input id="plantilla_icono" name="icono" type="text" class="form-control form-control-solid" maxlength="16" list="lista_iconos" placeholder="success, money, 🚀...">
                            <datalist id="lista_iconos">
                                <?php foreach ($iconos as $clave_icono => $item_icono): ?>
                                    <option value="<?php echo htmlspecialchars((string)$clave_icono, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars((string)($item_icono['label'] ?? ''), ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars((string)($item_icono['icon'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </datalist>
                            <div class="invalid-feedback" id="error_plantilla_icono"></div>
                            <div class="form-text">Clave del catálogo o emoji. <span id="icono_preview" class="fs-4"></span></div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-semibold mb-0">Variables disponibles</label>
                            <span class="text-muted fs-7">Haz clic para insertar en el cuerpo</span>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach ($variables as $variable => $etiqueta_variable): ?>
                                <button type="button" class="badge badge-light-primary border-0 js-var" data-var="{{<?php echo htmlspecialchars((string)$variable, ENT_QUOTES, 'UTF-8'); ?>}}" title="<?php echo htmlspecialchars((string)$etiqueta_variable, ENT_QUOTES, 'UTF-8'); ?>">{{<?php echo htmlspecialchars((string)$variable, ENT_QUOTES, 'UTF-8'); ?>}}</button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div>
                        <label class="form-label fw-semibold">Vista previa</label>
                        <div class="border border-gray-200 rounded p-4 bg-light">
                            <div class="fw-bold text-gray-900 mb-2" id="preview_titulo"></div>
                            <pre class="mb-0 text-gray-700 fs-7" id="preview_cuerpo" style="white-space: pre-wrap; font-family: inherit;"></pre>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">
                        <i class="ki-duotone ki-cross fs-4 me-1"><span class="path1"></span><span class="path2"></span></i> Cancelar
                    </button>
                    <button type="submit" class="btn btn-sm btn-primary" id="plantilla_btn_guardar">
                        <i class="ki-duotone ki-check fs-4 me-1"><span class="path1"></span><span class="path2"></span></i> Guardar plantilla
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<!--end::Modal plantilla-->

<div class="card card-flush">
    <div class="card-header border-0 pt-6">
        <div class="card-title flex-column">
            <h3 class="fw-bold text-gray-900 mb-1">Envíos recientes</h3>
            <div class="d-flex align-items-center position-relative my-1">
                <i class="ki-duotone ki-magnifier fs-3 text-muted position-absolute top-50 translate-middle-y ms-4"><span class="path1"></span><span class="path2"></span></i>
                <input type="text" id="filtro_entregas" class="form-control form-control-solid w-250px ps-12" placeholder="Buscar envíos..." />
            </div>
        </div>
        <div class="card-toolbar">
            <span class="text-muted fs-7">Historial completo de envíos</span>
        </div>
    </div>
    <div class="card-body pt-0">
        <div class="table-responsive">
            <table class="table table-row-dashed table-row-gray-200 align-middle gs-0 gy-4" id="tabla_entregas">
                <thead>
                    <tr class="text-start text-gray-500 fw-bold fs-7 text-uppercase gs-0 border-bottom border-gray-200">
                        <th class="min-w-160px">Evento</th>
                        <th class="min-w-100px">Estado</th>
                        <th class="min-w-80px text-center">HTTP</th>
                        <th class="min-w-250px">Detalle</th>
                        <th class="min-w-130px">Fecha</th>
                    </tr>
                </thead>
                <tbody class="text-gray-700 fw-semibold"></tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    var BASE_URL = <?php echo json_encode(base_url($url_base . '/')); ?>;
    var PUEDE_MODIFICAR = <?php echo $puede_modificar ? 'true' : 'false'; ?>;
    var ICON_MAP = <?php echo json_encode(array_map(function ($item) { return (string)($item['icon'] ?? ''); }, $iconos)); ?>;
    var SAMPLE = {
        emoji: '🔔', event: 'New user', date: '30/11/2026', time: '15:00',
        ip: '190.12.34.56', country: 'VE', region: 'Capital District', city: 'Caracas',
        isp: 'ISP Demo', asn: 'AS8048', organization: 'ISP Demo C.A.', browser: 'Chrome / Windows',
        user: 'jdoe', user_id: '42', first_name: 'Juan', last_name: 'Perez',
        full_name: 'Juan Perez', email: 'juan@example.com', phone: '+58 412 0000000',
        order: '1234', plan: 'Pro', amount: '50.00', currency: 'USD', status: 'Paid',
        gateway: 'Stripe', transaction: 'txn_123', result: 'Confirmed',
        provider: 'US1', service: 'WhatsApp', context: 'create',
        detail: 'No issues', channel: 'webpush', notification: 'Campaign',
        source: 'Webhook', type: 'invoice.paid', message: 'Test message'
    };
    var form = document.getElementById('alertas_config_form');
    var msg = document.getElementById('alertas_config_msg');
    var tabla = null;
    var tablaEntregas = null;

    function aviso(tipo, texto) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({icon: tipo, title: texto, buttonsStyling: false, confirmButtonText: 'Entendido', customClass: {confirmButton: 'btn btn-primary'}});
            return;
        }
        if (msg) { msg.textContent = texto; msg.className = 'mt-5 text-' + (tipo === 'success' ? 'success' : 'danger'); }
    }

    function limpiarErrores() {
        ['api_url', 'api_key', 'api_secret'].forEach(function (campo) {
            var input = document.getElementById('alertas_' + campo);
            var error = document.getElementById('error_' + campo);
            if (input) { input.classList.remove('is-invalid'); }
            if (error) { error.textContent = ''; }
        });
        if (msg) { msg.textContent = ''; msg.className = 'mt-5 text-muted'; }
    }

    function pintarErrores(errores) {
        Object.keys(errores || {}).forEach(function (campo) {
            var input = document.getElementById('alertas_' + campo);
            var error = document.getElementById('error_' + campo);
            if (input) { input.classList.add('is-invalid'); }
            if (error) { error.textContent = errores[campo]; }
        });
    }

    function post(url, data) {
        return fetch(url, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        }).then(function (response) {
            return response.json().then(function (json) { return {status: response.status, data: json}; });
        });
    }

    if (form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            limpiarErrores();
            var boton = document.getElementById('alertas_btn_guardar');
            if (boton) { boton.disabled = true; }
            post(BASE_URL + 'guardar', new FormData(form))
                .then(function (r) {
                    if (r.data.errores) { pintarErrores(r.data.errores); }
                    if (r.data.ok) {
                        aviso('success', r.data.msg || 'Configuración guardada.');
                        var badge = document.getElementById('alertas_estado_badge');
                        var activo = document.getElementById('alertas_activo');
                        if (badge && activo) {
                            badge.textContent = activo.checked ? 'Integración activa' : 'Integración inactiva';
                            badge.className = 'badge fw-bold ' + (activo.checked ? 'badge-light-success' : 'badge-light-secondary');
                        }
                    } else {
                        aviso('error', r.data.msg || 'Revisa los campos marcados.');
                    }
                })
                .catch(function () { aviso('error', 'No se pudo guardar la configuración.'); })
                .finally(function () { if (boton) { boton.disabled = false; } });
        });
    }

    var btnProbar = document.getElementById('alertas_btn_probar');
    if (btnProbar) {
        btnProbar.addEventListener('click', function () {
            btnProbar.disabled = true;
            post(BASE_URL + 'probar', new FormData())
                .then(function (r) { aviso(r.data.ok ? 'success' : 'error', r.data.msg || 'Sin respuesta.'); })
                .catch(function () { aviso('error', 'Falló la prueba de conexión.'); })
                .finally(function () { btnProbar.disabled = false; });
        });
    }

    var btnPrueba = document.getElementById('alertas_btn_prueba');
    if (btnPrueba) {
        btnPrueba.addEventListener('click', function () {
            btnPrueba.disabled = true;
            post(BASE_URL + 'prueba', new FormData())
                .then(function (r) { aviso(r.data.ok ? 'success' : 'error', r.data.msg || 'Sin respuesta.'); })
                .catch(function () { aviso('error', 'No se pudo enviar la alerta de prueba.'); })
                .finally(function () { btnPrueba.disabled = false; });
        });
    }

    function resolverEmoji(valor) {
        var v = String(valor || '').trim();
        if (!v) { return ''; }
        var clave = v.toLowerCase();
        if (Object.prototype.hasOwnProperty.call(ICON_MAP, clave)) { return ICON_MAP[clave]; }
        if (v.length <= 8 && !/[A-Za-z0-9<>]/.test(v)) { return v; }
        return '';
    }

    function renderPreview(plantilla, valores) {
        return String(plantilla || '')
            .replace(/\{\{\s*([a-z0-9_]+)\s*\}\}/gi, function (_, clave) {
                return Object.prototype.hasOwnProperty.call(valores, clave.toLowerCase()) ? valores[clave.toLowerCase()] : '';
            })
            .replace(/[ \t]+\n/g, '\n')
            .replace(/\n{3,}/g, '\n\n')
            .trim();
    }

    function actualizarPreview() {
        var titulo = document.getElementById('plantilla_titulo');
        var cuerpo = document.getElementById('plantilla_cuerpo');
        var icono = document.getElementById('plantilla_icono');
        var emoji = resolverEmoji(icono ? icono.value : '');

        var previewIcono = document.getElementById('icono_preview');
        if (previewIcono) { previewIcono.textContent = emoji; }

        var valores = Object.assign({}, SAMPLE, {emoji: emoji});
        var pt = document.getElementById('preview_titulo');
        var pc = document.getElementById('preview_cuerpo');

        if (pt) { pt.textContent = renderPreview(titulo ? titulo.value : '', valores) || '(sin título)'; }
        if (pc) { pc.textContent = renderPreview(cuerpo ? cuerpo.value : '', valores); }
    }

    function limpiarErroresPlantilla() {
        ['titulo', 'cuerpo', 'alert_type', 'prioridad', 'icono'].forEach(function (campo) {
            var input = document.getElementById('plantilla_' + campo);
            var error = document.getElementById('error_plantilla_' + campo);
            if (input) { input.classList.remove('is-invalid'); }
            if (error) { error.textContent = ''; }
        });
    }

    function pintarErroresPlantilla(errores) {
        Object.keys(errores || {}).forEach(function (campo) {
            var input = document.getElementById('plantilla_' + campo);
            var error = document.getElementById('error_plantilla_' + campo);
            if (input) { input.classList.add('is-invalid'); }
            if (error) { error.textContent = errores[campo]; }
        });
    }

    function abrirPlantilla(id) {
        fetch(BASE_URL + 'datos/' + encodeURIComponent(id), {
            credentials: 'same-origin',
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        }).then(function (response) {
            return response.json();
        }).then(function (res) {
            if (!res.ok) {
                aviso('error', res.msg || 'No se pudo cargar el evento.');
                return;
            }

            var d = res.data;
            document.getElementById('plantilla_id').value = d.id;
            document.getElementById('plantilla_evento_nombre').textContent = d.nombre + ' (' + d.codigo + ')';
            document.getElementById('plantilla_titulo').value = d.titulo || '';
            document.getElementById('plantilla_cuerpo').value = d.cuerpo || '';
            document.getElementById('plantilla_alert_type').value = d.alert_type || 'information';
            document.getElementById('plantilla_prioridad').value = d.prioridad || 'normal';
            document.getElementById('plantilla_icono').value = d.icono || '';

            limpiarErroresPlantilla();
            actualizarPreview();

            if (typeof bootstrap !== 'undefined') {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modal_plantilla')).show();
            }
        }).catch(function () {
            aviso('error', 'No se pudo cargar la plantilla.');
        });
    }

    var formPlantilla = document.getElementById('plantilla_form');
    if (formPlantilla) {
        formPlantilla.addEventListener('submit', function (event) {
            event.preventDefault();
            limpiarErroresPlantilla();

            var boton = document.getElementById('plantilla_btn_guardar');
            var id = document.getElementById('plantilla_id').value;
            if (boton) { boton.disabled = true; }

            post(BASE_URL + 'guardar_plantilla/' + encodeURIComponent(id), new FormData(formPlantilla))
                .then(function (r) {
                    if (r.data.errores) { pintarErroresPlantilla(r.data.errores); }

                    if (r.data.ok) {
                        aviso('success', r.data.msg || 'Plantilla guardada.');
                        if (typeof bootstrap !== 'undefined') {
                            var modal = bootstrap.Modal.getInstance(document.getElementById('modal_plantilla'));
                            if (modal) { modal.hide(); }
                        }
                        if (tabla) { tabla.ajax.reload(null, false); }
                    } else {
                        aviso('error', r.data.msg || 'Revisa los campos marcados.');
                    }
                })
                .catch(function () { aviso('error', 'No se pudo guardar la plantilla.'); })
                .finally(function () { if (boton) { boton.disabled = false; } });
        });
    }

    Array.prototype.forEach.call(document.querySelectorAll('.js-var'), function (boton) {
        boton.addEventListener('click', function () {
            var area = document.getElementById('plantilla_cuerpo');
            if (!area) { return; }

            var token = boton.getAttribute('data-var') || '';
            var inicio = area.selectionStart || 0;
            var fin = area.selectionEnd || inicio;

            area.value = area.value.slice(0, inicio) + token + area.value.slice(fin);
            area.focus();
            area.selectionStart = area.selectionEnd = inicio + token.length;
            actualizarPreview();
        });
    });

    ['plantilla_titulo', 'plantilla_cuerpo', 'plantilla_icono'].forEach(function (id) {
        var campo = document.getElementById(id);
        if (campo) { campo.addEventListener('input', actualizarPreview); }
    });

    if (typeof jQuery === 'undefined' || typeof jQuery.fn.DataTable === 'undefined') {
        return;
    }

    tabla = jQuery('#tabla_alertas').DataTable({
        processing: true,
        serverSide: true,
        ajax: {
            url: BASE_URL + 'tabla',
            type: 'POST',
            data: function (d) { d.csrf_token = (document.querySelector('meta[name="csrf-token"]') || {}).content || ''; }
        },
        columns: [
            {data: 'nombre', render: function (data, type, row) {
                return '<div class="d-flex flex-column"><span class="text-gray-900 fw-bold">' + data + '</span>'
                    + '<span class="text-muted fs-7">' + row.codigo + '</span>'
                    + '<span class="text-muted fs-7">' + row.descripcion + '</span></div>';
            }},
            {data: 'categoria', render: function (data) {
                return '<span class="badge badge-light fw-bold text-gray-700">' + data + '</span>';
            }},
            {data: 'severidad', render: function (data) {
                var clase = data === 'danger' ? 'badge-light-danger' : (data === 'warning' ? 'badge-light-warning' : 'badge-light-primary');
                var texto = data === 'danger' ? 'Crítico' : (data === 'warning' ? 'Advertencia' : 'Info');
                return '<span class="badge ' + clase + ' fw-bold">' + texto + '</span>';
            }},
            {data: 'cooldown', className: 'text-center', render: function (data) {
                return data > 0 ? (data + ' s') : '—';
            }},
            {data: 'ultimo_envio', render: function (data) { return data || '—'; }},
            {data: 'activo', className: 'text-center', orderable: false, render: function (data, type, row) {
                var checked = data ? 'checked' : '';
                var disabled = PUEDE_MODIFICAR ? '' : 'disabled';
                return '<div class="form-check form-switch form-check-custom form-check-solid d-inline-block">'
                    + '<input class="form-check-input js-alerta-toggle" type="checkbox" data-id="' + row.id + '" ' + checked + ' ' + disabled + '>'
                    + '</div>';
            }},
            {data: 'id', orderable: false, className: 'text-end pe-2', render: function (data) {
                var disabled = PUEDE_MODIFICAR ? '' : 'disabled';
                return '<button type="button" class="btn btn-sm btn-icon btn-light-primary shadow-xs js-alerta-plantilla" data-id="' + data + '" data-bs-toggle="tooltip" data-bs-placement="top" title="Editar plantilla" aria-label="Editar plantilla" ' + disabled + '>'
                    + '<i class="ki-duotone ki-pencil fs-4"><span class="path1"></span><span class="path2"></span></i>'
                    + '</button>';
            }}
        ],
        order: [[0, 'asc']],
        pageLength: 25,
        lengthMenu: [10, 25, 50, 100],
        language: {emptyTable: 'No hay eventos registrados.', zeroRecords: 'Sin resultados.'}
    });

    tablaEntregas = jQuery('#tabla_entregas').DataTable({
        processing: true,
        serverSide: true,
        ajax: {
            url: BASE_URL + 'entregas',
            type: 'POST',
            data: function (d) { d.csrf_token = (document.querySelector('meta[name="csrf-token"]') || {}).content || ''; }
        },
        columns: [
            {data: 'evento', render: function (data) {
                return '<span class="badge badge-light-primary fw-bold">' + data + '</span>';
            }},
            {data: 'estado', render: function (data) {
                var sent = data === 'sent';
                return '<span class="badge ' + (sent ? 'badge-light-success' : 'badge-light-danger') + ' fw-bold">'
                    + (sent ? 'Enviado' : 'Fallido') + '</span>';
            }},
            {data: 'http', className: 'text-center', render: function (data) {
                return data > 0 ? data : '—';
            }},
            {data: 'detalle', render: function (data) { return data || '—'; }},
            {data: 'fecha', render: function (data) { return data || '—'; }}
        ],
        order: [[4, 'desc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        language: {emptyTable: 'Aún no hay envíos registrados.', zeroRecords: 'Sin resultados.'}
    });

    var filtro = document.getElementById('alertas_filtro');
    if (filtro) {
        filtro.addEventListener('keyup', function () { tabla.search(this.value).draw(); });
    }

    var filtroEntregas = document.getElementById('filtro_entregas');
    if (filtroEntregas) {
        filtroEntregas.addEventListener('keyup', function () { tablaEntregas.search(this.value).draw(); });
    }

    document.getElementById('tabla_alertas').addEventListener('click', function (event) {
        var boton = event.target.closest('.js-alerta-plantilla');
        if (!boton || boton.disabled) { return; }
        abrirPlantilla(boton.getAttribute('data-id'));
    });

    document.getElementById('tabla_alertas').addEventListener('change', function (event) {
        var input = event.target.closest('.js-alerta-toggle');
        if (!input) { return; }

        var id = input.getAttribute('data-id');
        var activo = input.checked ? '1' : '0';
        input.disabled = true;

        var data = new FormData();
        data.append('activo', activo);

        post(BASE_URL + 'toggle/' + id, data)
            .then(function (r) {
                if (!r.data.ok) {
                    input.checked = !input.checked;
                    aviso('error', r.data.msg || 'No se pudo actualizar el evento.');
                }
            })
            .catch(function () {
                input.checked = !input.checked;
                aviso('error', 'No se pudo actualizar el evento.');
            })
            .finally(function () { input.disabled = false; });
    });
});
</script>
