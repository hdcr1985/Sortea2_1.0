<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Alertas
 *
 * System alert center. Configures the integration with the
 * PushMasters API and enables/disables monitored events.
 */
class Alertas extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();

        $this->load->model('Alertas_model');
        $this->load->library('secret_crypto');

        $this->page_title = 'Alertas del Sistema';
        $this->breadcrumb = [
            ['titulo' => 'Inicio', 'url' => base_url('dashboard')],
            ['titulo' => 'Alertas del Sistema', 'url' => ''],
        ];

        $this->page_styles = [
            'assets/plugins/custom/datatables/datatables.bundle.css',
        ];

        $this->page_vendor_scripts = [
            'assets/plugins/custom/datatables/datatables.bundle.js',
        ];
    }

    public function index()
    {
        $this->autorizar_accion('consultar', 'No tienes permiso para ver las alertas del sistema.');

        $tablas = $this->Alertas_model->tablas_existen();
        $config = $tablas
            ? $this->Alertas_model->configuracion()
            : [
                'alertas_activo'     => '0',
                'alertas_api_url'    => '',
                'alertas_api_key'    => '',
                'alertas_api_secret' => '',
                'alertas_timeout'    => '3',
            ];

        $datos = [
            'tablas_disponibles' => $tablas,
            'config'             => [
                'activo'     => (string)$config['alertas_activo'] === '1',
                'api_url'    => (string)$config['alertas_api_url'],
                'api_key'    => (string)$config['alertas_api_key'],
                'has_secret' => (string)$config['alertas_api_secret'] !== '',
                'timeout'    => (int)($config['alertas_timeout'] ?: 3),
            ],
            'resumen'            => $tablas ? $this->Alertas_model->resumen() : [],
            'puede_modificar'    => $this->tiene_permiso('modificar'),
            'variables'          => $this->Alertas_model->variables_disponibles(),
            'iconos'             => [],
        ];

        $this->load->library('push_icons');
        $datos['iconos'] = $this->push_icons->catalog();

        $this->render('pages/alertas/index', $datos);
    }

    public function tabla()
    {
        if (!$this->input->is_ajax_request()) {
            redirect($this->module_path());
        }

        $this->autorizar_accion('consultar', 'No tienes permiso para ver las alertas del sistema.');

        $draw       = (int)$this->input->post('draw');
        $start      = (int)$this->input->post('start');
        $length     = (int)$this->input->post('length');
        $searchData = $this->input->post('search');
        $search     = is_array($searchData) ? (string)($searchData['value'] ?? '') : '';
        $order      = $this->input->post('order');

        $order_column = 0;
        $order_dir    = 'asc';

        if (is_array($order) && !empty($order[0]) && is_array($order[0])) {
            $order_column = (int)($order[0]['column'] ?? 0);
            $order_dir    = (string)($order[0]['dir'] ?? 'asc');
        }

        $rows = $this->Alertas_model->get_datatable($start, $length, $search, $order_column, $order_dir);

        $this->json([
            'draw'            => $draw,
            'recordsTotal'    => $this->Alertas_model->count_todos(),
            'recordsFiltered' => $this->Alertas_model->count_filtrados($search),
            'data'            => $this->_formatear_filas($rows),
        ]);
    }

    public function entregas()
    {
        if (!$this->input->is_ajax_request()) {
            redirect($this->module_path());
        }

        $this->autorizar_accion('consultar', 'No tienes permiso para ver las alertas del sistema.');

        $draw       = (int)$this->input->post('draw');
        $start      = (int)$this->input->post('start');
        $length     = (int)$this->input->post('length');
        $searchData = $this->input->post('search');
        $search     = is_array($searchData) ? (string)($searchData['value'] ?? '') : '';
        $order      = $this->input->post('order');

        $order_column = 4;
        $order_dir    = 'desc';

        if (is_array($order) && !empty($order[0]) && is_array($order[0])) {
            $order_column = (int)($order[0]['column'] ?? 4);
            $order_dir    = (string)($order[0]['dir'] ?? 'desc');
        }

        $rows = $this->Alertas_model->get_envios_datatable($start, $length, $search, $order_column, $order_dir);

        $this->json([
            'draw'            => $draw,
            'recordsTotal'    => $this->Alertas_model->count_envios(),
            'recordsFiltered' => $this->Alertas_model->count_envios_filtrados($search),
            'data'            => $this->_formatear_entregas($rows),
        ]);
    }

    public function guardar()
    {
        $this->_solo_ajax();
        $this->_metodo('POST');
        $this->autorizar_accion('modificar', 'No tienes permiso para modificar las alertas del sistema.');

        if (!$this->Alertas_model->tablas_existen()) {
            return $this->json(['ok' => FALSE, 'msg' => 'Ejecuta primero la migración del módulo de alertas.'], 422);
        }

        $activo = $this->input->post('activo') === '1' ? '1' : '0';

        $url = $this->_post_scalar('api_url');
        $key = $this->_post_scalar('api_key');
        $secret = $this->_post_scalar('api_secret');

        $timeout = (int)$this->_post_scalar('timeout', '3');
        $timeout = max(2, min(10, $timeout));

        $errores = [];

        $config_actual = $this->Alertas_model->configuracion();

        $url_validada = $url;

        if ($url_validada !== '') {
            $error_url = '';
            $this->load->library('system_alertas');

            if (!$this->system_alertas->url_valida($url_validada, $error_url)) {
                $errores['api_url'] = $error_url;
            }
        }

        if ($key !== '' && !preg_match('/\A[A-Za-z0-9_\-\.]{8,120}\z/', $key)) {
            $errores['api_key'] = 'La clave del proyecto tiene un formato inválido.';
        }

        if ($secret !== '' && (strlen($secret) < 8 || strlen($secret) > 200 || preg_match('/[\x00-\x1F\x7F]/', $secret))) {
            $errores['api_secret'] = 'El secreto debe tener entre 8 y 200 caracteres.';
        }

        $tiene_secreto = (string)$config_actual['alertas_api_secret'] !== '' || $secret !== '';

        if ($activo === '1') {
            if ($url_validada === '' && empty($errores['api_url'])) {
                $errores['api_url'] = 'La URL de la API es obligatoria para activar las alertas.';
            }

            if ($key === '') {
                $errores['api_key'] = 'La clave del proyecto es obligatoria para activar las alertas.';
            }

            if (!$tiene_secreto) {
                $errores['api_secret'] = 'El secreto del proyecto es obligatorio para activar las alertas.';
            }
        }

        if (!empty($errores)) {
            return $this->json(['ok' => FALSE, 'errores' => $errores], 422);
        }

        $data = [
            'alertas_activo'  => $activo,
            'alertas_api_url' => $url_validada,
            'alertas_api_key' => $key,
            'alertas_timeout' => (string)$timeout,
        ];

        if ($secret !== '') {
            $cifrado = $this->secret_crypto->encrypt($secret);

            if ($cifrado === '') {
                return $this->json(['ok' => FALSE, 'msg' => 'No se pudo cifrar el secreto. Revisa encryption_key.'], 500);
            }

            $data['alertas_api_secret'] = $cifrado;
        }

        if (!$this->Alertas_model->guardar_config($data)) {
            return $this->json(['ok' => FALSE, 'msg' => 'No se pudo guardar la configuración.'], 500);
        }

        $this->bitacora('ALERTAS_CONFIG_ACTUALIZAR', 'Configuración de alertas actualizada; integración ' . ($activo === '1' ? 'activa' : 'inactiva') . '.');

        return $this->json(['ok' => TRUE, 'msg' => 'Configuración guardada correctamente.']);
    }

    public function probar()
    {
        $this->_solo_ajax();
        $this->_metodo('POST');
        $this->autorizar_accion('modificar', 'No tienes permiso para probar la integración de alertas.');

        if (!$this->_throttle('alertas_probar_ts', 5)) {
            return $this->json(['ok' => FALSE, 'msg' => 'Espera unos segundos antes de volver a probar.'], 429);
        }

        $this->load->library('system_alertas');
        $resultado = $this->system_alertas->probar_conexion();

        $this->bitacora(
            'ALERTAS_PROBAR',
            'Prueba de conexión de alertas: ' . ($resultado['ok'] ? 'OK' : 'failed') . ' (HTTP ' . (int)$resultado['status'] . ').'
        );

        if (empty($resultado['ok'])) {
            return $this->json([
                'ok'    => FALSE,
                'msg'   => $resultado['error'] !== '' ? $resultado['error'] : 'No se pudo validar la conexión.',
                'http'  => (int)$resultado['status'],
            ], 422);
        }

        return $this->json([
            'ok'      => TRUE,
            'msg'     => 'Conexión correcta' . ($resultado['project'] !== '' ? ': ' . $resultado['project'] : '.'),
            'http'    => (int)$resultado['status'],
            'project' => $resultado['project'],
        ]);
    }

    public function prueba()
    {
        $this->_solo_ajax();
        $this->_metodo('POST');
        $this->autorizar_accion('modificar', 'No tienes permiso para enviar alertas de prueba.');

        if (!$this->_throttle('alertas_prueba_ts', 60)) {
            return $this->json(['ok' => FALSE, 'msg' => 'Puedes enviar una prueba por minuto.'], 429);
        }

        $this->load->library('system_alertas');
        $resultado = $this->system_alertas->enviar_prueba();

        $this->bitacora(
            'ALERTAS_PRUEBA',
            'Envío de alerta de prueba: ' . (!empty($resultado['ok']) ? 'OK' : 'failed') . ' (HTTP ' . (int)$resultado['status'] . ').'
        );

        if (empty($resultado['ok'])) {
            $msg = $resultado['error'] !== ''
                ? $resultado['error']
                : 'No se pudo enviar la alerta de prueba.';

            return $this->json(['ok' => FALSE, 'msg' => $msg, 'http' => (int)$resultado['status']], 422);
        }

        return $this->json([
            'ok'   => TRUE,
            'msg'  => 'Alerta de prueba enviada a los dispositivos del proyecto.',
            'http' => (int)$resultado['status'],
        ]);
    }

    public function toggle($id = 0)
    {
        $this->_solo_ajax();
        $this->_metodo('POST');
        $this->autorizar_accion('modificar', 'No tienes permiso para cambiar el estado del evento.');

        $evento = $this->Alertas_model->get_evento((int)$id);

        if (empty($evento)) {
            return $this->json(['ok' => FALSE, 'msg' => 'Evento no encontrado.'], 404);
        }

        $activo = $this->input->post('activo') === '1' ? 1 : 0;

        if (!$this->Alertas_model->toggle((int)$evento['ale_id'], $activo)) {
            return $this->json(['ok' => FALSE, 'msg' => 'No se pudo actualizar el evento.'], 500);
        }

        $this->bitacora(
            'ALERTAS_EVENTO_ACTUALIZAR',
            'Event ' . $evento['ale_codigo'] . ' ' . ($activo ? 'activado' : 'desactivado') . '.'
        );

        return $this->json([
            'ok'     => TRUE,
            'msg'    => 'Event ' . ($activo ? 'activado' : 'desactivado') . '.',
            'activo' => $activo,
        ]);
    }

    public function datos($id = 0)
    {
        if (!$this->input->is_ajax_request()) {
            redirect($this->module_path());
        }

        $this->autorizar_accion('consultar', 'No tienes permiso para ver las alertas del sistema.');

        $this->_metodo('GET');

        if (!$this->_plantillas_disponibles()) {
            return $this->json(['ok' => FALSE, 'msg' => 'Ejecuta la migración del módulo de alertas.'], 422);
        }

        $evento = $this->Alertas_model->get_evento((int)$id);

        if (empty($evento)) {
            return $this->json(['ok' => FALSE, 'msg' => 'Evento no encontrado.'], 404);
        }

        return $this->json([
            'ok'   => TRUE,
            'data' => [
                'id'         => (int)$evento['ale_id'],
                'codigo'     => (string)$evento['ale_codigo'],
                'nombre'     => (string)$evento['ale_nombre'],
                'descripcion' => (string)$evento['ale_descripcion'],
                'titulo'     => (string)$evento['ale_titulo'],
                'cuerpo'     => (string)$evento['ale_cuerpo'],
                'alert_type' => (string)$evento['ale_alert_type'],
                'icono'      => (string)$evento['ale_icono'],
                'prioridad'  => (string)$evento['ale_prioridad'],
            ],
        ]);
    }

    public function guardar_plantilla($id = 0)
    {
        $this->_solo_ajax();
        $this->_metodo('POST');
        $this->autorizar_accion('modificar', 'No tienes permiso para editar las plantillas de alerta.');

        if (!$this->_plantillas_disponibles()) {
            return $this->json(['ok' => FALSE, 'msg' => 'Ejecuta la migración del módulo de alertas.'], 422);
        }

        $evento = $this->Alertas_model->get_evento((int)$id);

        if (empty($evento)) {
            return $this->json(['ok' => FALSE, 'msg' => 'Evento no encontrado.'], 404);
        }

        $post = [];

        foreach (['titulo', 'cuerpo', 'alert_type', 'prioridad', 'icono'] as $campo) {
            $valor = $this->input->post($campo);

            if (!is_string($valor)) {
                return $this->json(['ok' => FALSE, 'errores' => [$campo => 'Valor inválido.']], 422);
            }

            $post[$campo] = $valor;
        }

        $titulo = trim($post['titulo']);
        $cuerpo = trim($post['cuerpo']);
        $alert_type = strtolower(trim($post['alert_type']));
        $prioridad = strtolower(trim($post['prioridad']));
        $icono = trim($post['icono']);

        $errores = [];

        if (mb_strlen($titulo) < 3 || mb_strlen($titulo) > 150) {
            $errores['titulo'] = 'El título debe tener entre 3 y 150 caracteres.';
        }

        if (mb_strlen($cuerpo) > 4000) {
            $errores['cuerpo'] = 'El cuerpo no puede superar 4000 caracteres.';
        }

        if (strpbrk($titulo, '<>') !== FALSE) {
            $errores['titulo'] = 'Los caracteres < y > no están permitidos en el título.';
        }

        if (strpbrk($cuerpo, '<>') !== FALSE) {
            $errores['cuerpo'] = 'Los caracteres < y > no están permitidos en el cuerpo.';
        }

        if (!in_array($alert_type, ['information', 'warning', 'danger', 'alert', 'alarm'], TRUE)) {
            $errores['alert_type'] = 'Selecciona un tipo de alerta válido.';
        }

        if (!in_array($prioridad, ['low', 'normal', 'high', 'urgent'], TRUE)) {
            $errores['prioridad'] = 'Selecciona una prioridad válida.';
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $post['icono'])) {
            $errores['icono'] = 'El icono contiene caracteres inválidos.';
        }

        if ($icono !== ''
            && !preg_match('/\A[A-Za-z0-9_\-]{1,16}\z/', $icono)
            && !(mb_strlen($icono) <= 8 && !preg_match('/[\p{L}\p{N}<>]/u', $icono))) {
            $errores['icono'] = 'Usa una clave del catálogo o un emoji.';
        }

        if (!empty($errores)) {
            return $this->json(['ok' => FALSE, 'errores' => $errores], 422);
        }

        $ok = $this->Alertas_model->guardar_plantilla((int)$evento['ale_id'], [
            'titulo'     => $titulo,
            'cuerpo'     => $cuerpo,
            'alert_type' => $alert_type,
            'icono'      => $icono,
            'prioridad'  => $prioridad,
        ]);

        if (!$ok) {
            return $this->json(['ok' => FALSE, 'msg' => 'No se pudo guardar la plantilla.'], 500);
        }

        $this->bitacora('ALERTAS_PLANTILLA_ACTUALIZAR', 'Plantilla actualizada: ' . $evento['ale_codigo'] . '.');

        return $this->json(['ok' => TRUE, 'msg' => 'Plantilla guardada correctamente.']);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function _plantillas_disponibles()
    {
        if (!$this->Alertas_model->tablas_existen()) {
            return FALSE;
        }

        foreach (['ale_titulo', 'ale_cuerpo', 'ale_alert_type', 'ale_icono', 'ale_prioridad'] as $columna) {
            if (!$this->db->field_exists($columna, 'cab_alertas_eventos')) {
                return FALSE;
            }
        }

        return TRUE;
    }

    private function _formatear_filas(array $rows)
    {
        $data = [];

        foreach ($rows as $row) {
            $activo = (int)$row['ale_activo'] === 1;

            $data[] = [
                'id'           => (int)$row['ale_id'],
                'codigo'       => htmlspecialchars((string)$row['ale_codigo'], ENT_QUOTES, 'UTF-8'),
                'nombre'       => htmlspecialchars((string)$row['ale_nombre'], ENT_QUOTES, 'UTF-8'),
                'descripcion'  => htmlspecialchars((string)$row['ale_descripcion'], ENT_QUOTES, 'UTF-8'),
                'categoria'    => htmlspecialchars((string)$row['ale_categoria'], ENT_QUOTES, 'UTF-8'),
                'severidad'    => htmlspecialchars((string)$row['ale_severidad'], ENT_QUOTES, 'UTF-8'),
                'cooldown'     => (int)$row['ale_cooldown'],
                'ultimo_envio' => $row['ale_ultimo_envio'] ? date('d/m/Y H:i', strtotime((string)$row['ale_ultimo_envio'])) : '',
                'activo'       => $activo,
            ];
        }

        return $data;
    }

    private function _formatear_entregas(array $rows)
    {
        $data = [];

        foreach ($rows as $row) {
            $estado = (string)($row['alen_estado'] ?? '');
            $detalle = trim((string)($row['alen_error'] ?? ''));

            if ($detalle === '') {
                $detalle = trim((string)($row['alen_titulo'] ?? ''));
            }

            $data[] = [
                'evento'  => htmlspecialchars((string)($row['alen_evento'] ?? ''), ENT_QUOTES, 'UTF-8'),
                'estado'  => $estado === 'sent' ? 'sent' : 'failed',
                'http'    => (int)($row['alen_http'] ?? 0),
                'detalle' => htmlspecialchars($detalle, ENT_QUOTES, 'UTF-8'),
                'fecha'   => !empty($row['alen_created_at'])
                    ? date('d/m/Y H:i', strtotime((string)$row['alen_created_at']))
                    : '',
            ];
        }

        return $data;
    }

    private function _post_scalar($clave, $default = '')
    {
        $valor = $this->input->post($clave);

        if (!is_string($valor) && !is_numeric($valor)) {
            return $default;
        }

        return trim((string)$valor);
    }

    private function _solo_ajax()
    {
        if (!$this->input->is_ajax_request()) {
            redirect($this->module_path());
        }
    }

    private function _metodo($metodo)
    {
        if (strtoupper($this->input->method(TRUE)) !== strtoupper($metodo)) {
            $this->json(['ok' => FALSE, 'msg' => 'Método no permitido.'], 405);
            $this->output->_display();
            exit;
        }
    }

    /**
     * Throttles sensitive actions per session.
     */
    private function _throttle($clave, $segundos)
    {
        $ultimo = (int)$this->session->userdata($clave);

        if ($ultimo > 0 && (time() - $ultimo) < (int)$segundos) {
            return FALSE;
        }

        $this->session->set_userdata($clave, time());

        return TRUE;
    }
}
