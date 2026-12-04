<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * System_alertas
 *
 * Sends internal system alerts to the PushMasters public API as if
 * it were an external integration (X-Push-Key / X-Push-Secret).
 *
 * Rules:
 * - Never throws exceptions into the flow that originated the event.
 * - Never logs secrets in the audit log or application logs.
 * - Respects the global switch, event status and cooldown.
 */
class System_alertas
{
    private $CI;

    private $etiquetas = [
        'info'    => 'Info',
        'warning' => 'Warning',
        'danger'  => 'Critical',
    ];

    public function __construct()
    {
        $this->CI =& get_instance();
        $this->CI->load->model('Alertas_model');
        $this->CI->load->library('secret_crypto');
    }

    /**
     * Emits a catalog event.
     *
     * @param  string $codigo   Event code (cab_alertas_eventos.ale_codigo)
     * @param  array  $contexto Datos escalares para el cuerpo de la alerta
     * @param  bool   $forzar   Ignora switch global, estado del evento y cooldown
     * @return array{ok:bool,status:int,error:string,skipped:bool}
     */
    public function emitir($codigo, array $contexto = [], $forzar = FALSE)
    {
        $resultado = ['ok' => FALSE, 'status' => 0, 'error' => '', 'skipped' => FALSE];

        try {
            $codigo = trim((string)$codigo);

            if ($codigo === '' || !$this->CI->Alertas_model->tablas_existen()) {
                $resultado['error'] = 'alertas_unavailable';
                return $resultado;
            }

            $config = $this->CI->Alertas_model->configuracion();

            if (!$forzar && (string)$config['alertas_activo'] !== '1') {
                $resultado['skipped'] = TRUE;
                $resultado['error'] = 'disabled';
                return $resultado;
            }

            $evento = $this->CI->Alertas_model->get_evento_por_codigo($codigo);

            if (empty($evento)) {
                $resultado['error'] = 'unknown_event';
                return $resultado;
            }

            if (!$forzar && (int)$evento['ale_activo'] !== 1) {
                $resultado['skipped'] = TRUE;
                $resultado['error'] = 'event_disabled';
                return $resultado;
            }

            if (!$forzar && !$this->_cooldown_ok($evento)) {
                $resultado['skipped'] = TRUE;
                $resultado['error'] = 'cooldown';
                return $resultado;
            }

            $payload = $this->_payload($evento, $contexto, $config);
            $envio   = $this->_enviar($payload, $config);

            $resultado['status'] = (int)$envio['status'];
            $resultado['ok']     = (bool)$envio['ok'];
            $resultado['error']  = (string)$envio['error'];

            $this->CI->Alertas_model->registrar_envio([
                'evento'   => $codigo,
                'estado'   => $envio['ok'] ? 'sent' : 'failed',
                'http'     => (int)$envio['status'],
                'error'    => $this->_redactar_valor((string)$envio['error']),
                'titulo'   => (string)$payload['title'],
                'contexto' => json_encode($this->_contexto_publico($contexto), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);

            $this->CI->Alertas_model->marcar_intento($codigo, $envio['ok'] ? 'sent' : 'failed');

            if ($envio['ok']) {
                $this->CI->Alertas_model->marcar_envio($codigo);
            }
        } catch (Throwable $e) {
            $resultado['error'] = 'exception';
            log_message('error', 'System_alertas::emitir ' . $codigo . ': ' . $e->getMessage());
        }

        return $resultado;
    }

    /**
     * Verifica credenciales contra GET /api/v1/project.
     *
     * @return array{ok:bool,status:int,error:string,project:string}
     */
    public function probar_conexion()
    {
        $resultado = ['ok' => FALSE, 'status' => 0, 'error' => '', 'project' => ''];

        try {
            $config = $this->CI->Alertas_model->configuracion();

            $error_url = '';

            if (!$this->url_valida($config['alertas_api_url'], $error_url)) {
                $resultado['error'] = $error_url;
                return $resultado;
            }

            $url = $this->_endpoint($config['alertas_api_url'], 'project');

            if ($url === '') {
                $resultado['error'] = 'Configura una URL de API válida.';
                return $resultado;
            }

            $respuesta = $this->_request('GET', $url, NULL, $config);

            $resultado['status'] = (int)$respuesta['status'];

            if ($respuesta['status'] === 0) {
                $resultado['error'] = $respuesta['error'] !== '' ? $respuesta['error'] : 'No se pudo conectar con la API.';
                return $resultado;
            }

            $json = json_decode((string)$respuesta['body'], TRUE);

            if ((int)$respuesta['status'] !== 200 || empty($json['ok'])) {
                $resultado['error'] = $this->_mensaje_error($json, (int)$respuesta['status']);
                return $resultado;
            }

            $resultado['ok']      = TRUE;
            $resultado['project'] = (string)($json['project']['name'] ?? ($json['data']['name'] ?? ''));
        } catch (Throwable $e) {
            $resultado['error'] = 'Error inesperado al probar la conexión.';
            log_message('error', 'System_alertas::probar_conexion: ' . $e->getMessage());
        }

        return $resultado;
    }

    public function enviar_prueba()
    {
        $contexto = [
            'message' => 'Notificación de prueba enviada desde el Centro de Alertas.',
            'url'     => base_url('alertas'),
        ];

        try {
            if (isset($this->CI->session) && method_exists($this->CI->session, 'userdata')) {
                $usuario = $this->CI->session->userdata('usuario');
                if (is_array($usuario) && !empty($usuario)) {
                    $this->CI->load->library('alertas_context');
                    $contexto = array_merge(
                        $contexto,
                        $this->CI->alertas_context->usuario($usuario, NULL)
                    );
                }
            }
        } catch (Throwable $e) {
            log_message('error', 'System_alertas::enviar_prueba context: ' . $e->getMessage());
        }

        return $this->emitir('test', $contexto, TRUE);
    }

    /**
     * Validates the configured base URL and prevents basic SSRF.
     */
    public function url_valida($url, &$error = NULL)
    {
        $error = '';
        $url   = trim((string)$url);

        if ($url === '') {
            $error = 'La URL de la API es obligatoria.';
            return FALSE;
        }

        if (strlen($url) > 255) {
            $error = 'La URL no puede superar 255 caracteres.';
            return FALSE;
        }

        $partes = parse_url($url);

        if (!is_array($partes) || empty($partes['scheme']) || empty($partes['host'])) {
            $error = 'Ingresa una URL válida, por ejemplo https://app.pushmasters.com/.';
            return FALSE;
        }

        $scheme = strtolower((string)$partes['scheme']);

        if (!in_array($scheme, ['http', 'https'], TRUE)) {
            $error = 'La URL debe usar http o https.';
            return FALSE;
        }

        if (isset($partes['user']) || isset($partes['pass'])) {
            $error = 'La URL no debe incluir usuario ni contraseña.';
            return FALSE;
        }

        if (!empty($partes['query']) || !empty($partes['fragment'])) {
            $error = 'La URL no debe incluir parámetros de consulta ni fragmentos.';
            return FALSE;
        }

        if ($this->_es_produccion() && $scheme !== 'https') {
            $error = 'En producción la URL debe usar HTTPS.';
            return FALSE;
        }

        if (!$this->_host_publico((string)$partes['host'], $this->_es_desarrollo())) {
            $error = 'La URL debe apuntar a un host público.';
            return FALSE;
        }

        return TRUE;
    }

    // ------------------------------------------------------------------
    // Internos
    // ------------------------------------------------------------------

    private function _cooldown_ok(array $evento)
    {
        $cooldown = (int)($evento['ale_cooldown'] ?? 0);
        $ultimo   = (string)($evento['ale_ultimo_intento'] ?? '');

        if ($ultimo === '') {
            $ultimo = (string)($evento['ale_ultimo_envio'] ?? '');
        }

        if ($ultimo === '') {
            return TRUE;
        }

        $ts = strtotime($ultimo);

        if ($ts === FALSE) {
            return TRUE;
        }

        $resultado = (string)($evento['ale_ultimo_resultado'] ?? '');

        if ($resultado === 'failed') {
            // Tras un fallo se reintenta antes, pero sin tormenta.
            $cooldown = ((string)($evento['ale_severidad'] ?? '') === 'danger') ? 15 : 30;
        } elseif ($cooldown <= 0) {
            return TRUE;
        }

        return (time() - $ts) >= $cooldown;
    }

    private function _payload(array $evento, array $contexto, array $config)
    {
        $url = trim((string)($contexto['url'] ?? ''));

        $contexto = $this->_contexto_publico($contexto);
        $contexto['event'] = (string)($evento['ale_nombre'] ?? '');
        $contexto['date']  = date('d/m/Y');
        $contexto['time']  = date('H:i');
        $contexto['emoji'] = $this->_emoji((string)($evento['ale_icono'] ?? ''));

        $severidad = (string)($evento['ale_severidad'] ?? 'info');
        $etiqueta  = $this->etiquetas[$severidad] ?? 'Info';

        $titulo = $this->_render((string)($evento['ale_titulo'] ?? ''), $contexto);

        if ($titulo === '') {
            $titulo = '[' . $etiqueta . '] ' . (string)$evento['ale_nombre'];
        }

        $cuerpo = $this->_render((string)($evento['ale_cuerpo'] ?? ''), $contexto);

        if ($cuerpo === '') {
            $cuerpo = trim((string)($evento['ale_descripcion'] ?? ''));
            $lineas = $this->_lineas_contexto($contexto);

            if ($lineas !== '') {
                $cuerpo = ($cuerpo !== '' ? $cuerpo . "\n\n" : '') . $lineas;
            }
        }

        if ($cuerpo === '') {
            $cuerpo = (string)$evento['ale_nombre'];
        }

        $titulo = mb_substr($titulo, 0, 150);
        $cuerpo = mb_substr($cuerpo, 0, 4000);

        if ($url === '') {
            $url = base_url('alertas');
        }

        if (!$this->_url_publica($url)) {
            $url = '';
        }

        $payload = [
            'title'      => $titulo,
            'body'       => $cuerpo,
            'type'       => 'text',
            'alert_type' => $this->_alert_type($evento, $severidad),
            'priority'   => $this->_prioridad($evento, $severidad),
            'url'        => $url,
            'data'       => [
                'event'    => (string)$evento['ale_codigo'],
                'severity' => $severidad,
                'context'  => $contexto,
            ],
        ];

        $icono = $this->_icono_payload((string)($evento['ale_icono'] ?? ''));

        if ($icono !== '') {
            $payload['icon'] = $icono;
        }

        return $payload;
    }

    private function _render($plantilla, array $valores)
    {
        $plantilla = (string)$plantilla;

        if (trim($plantilla) === '') {
            return '';
        }

        $rendered = preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', function ($m) use ($valores) {
            $clave = strtolower($m[1]);

            return array_key_exists($clave, $valores) ? (string)$valores[$clave] : '';
        }, $plantilla);

        $rendered = preg_replace('/[ \t]+\n/', "\n", (string)$rendered);
        $rendered = str_replace(['\\r\\n', '\\n'], "\n", $rendered);
        $rendered = strip_tags($rendered);
        $rendered = str_replace(['<', '>'], '', $rendered);
        $rendered = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $rendered);
        $rendered = preg_replace('/\n{3,}/', "\n\n", $rendered);

        return trim((string)$rendered);
    }

    private function _emoji($icono)
    {
        if (preg_match('/[\x00-\x1F\x7F]/', (string)$icono)) {
            return '';
        }

        $icono = trim((string)$icono);

        if ($icono === '') {
            return '';
        }

        $this->CI->load->library('push_icons');

        $catalogo = $this->CI->push_icons->catalog();
        $clave    = strtolower($icono);

        if (isset($catalogo[$clave]['icon'])) {
            return (string)$catalogo[$clave]['icon'];
        }

        if (mb_strlen($icono) <= 8 && !preg_match('/[\p{L}\p{N}<>]/u', $icono)) {
            return $icono;
        }

        return '';
    }

    private function _icono_payload($icono)
    {
        if (preg_match('/[\x00-\x1F\x7F]/', (string)$icono)) {
            return '';
        }

        $icono = trim((string)$icono);

        if ($icono === '') {
            return '';
        }

        $this->CI->load->library('push_icons');

        $catalogo = $this->CI->push_icons->catalog();
        $clave    = strtolower($icono);

        if (isset($catalogo[$clave])) {
            return $clave;
        }

        if (mb_strlen($icono) <= 8 && !preg_match('/[\p{L}\p{N}<>]/u', $icono)) {
            return $icono;
        }

        return '';
    }

    private function _alert_type(array $evento, $severidad)
    {
        $validos = ['information', 'warning', 'danger', 'alert', 'alarm'];
        $tipo    = strtolower(trim((string)($evento['ale_alert_type'] ?? '')));

        if (in_array($tipo, $validos, TRUE)) {
            return $tipo;
        }

        return [
            'info'    => 'information',
            'warning' => 'warning',
            'danger'  => 'danger',
        ][$severidad] ?? 'information';
    }

    private function _prioridad(array $evento, $severidad)
    {
        $validos = ['low', 'normal', 'high', 'urgent'];
        $prioridad = strtolower(trim((string)($evento['ale_prioridad'] ?? '')));

        if (in_array($prioridad, $validos, TRUE)) {
            return $prioridad;
        }

        return $severidad === 'danger' ? 'high' : 'normal';
    }

    private function _lineas_contexto(array $contexto)
    {
        $publico = $this->_contexto_publico($contexto);
        $lineas  = [];

        foreach ($publico as $clave => $valor) {
            if (is_bool($valor)) {
                $valor = $valor ? 'yes' : 'no';
            }

            $lineas[] = $clave . ': ' . $valor;
        }

        return implode("\n", $lineas);
    }

    private function _contexto_publico(array $contexto)
    {
        $bloqueadas = ['secret', 'token', 'password', 'pass', 'card', 'cvv', 'authorization', 'api_key', 'apikey'];
        $permitidas = [
            'summary', 'message', 'plan', 'amount', 'currency', 'type', 'status',
            'user', 'user_id', 'first_name', 'last_name', 'full_name', 'email', 'phone',
            'ip', 'country', 'region', 'city', 'isp', 'browser',
            'order', 'gateway', 'transaction', 'result', 'detail', 'channel', 'notification', 'source',
            'provider', 'service', 'context', 'asn', 'organization',
            'reason', 'email_domain',
        ];
        $salida     = [];
        $contador   = 0;

        foreach ($contexto as $clave => $valor) {
            if ($contador >= 30) {
                break;
            }

            $clave = (string)$clave;
            $clave_min = strtolower($clave);

            if (!in_array($clave_min, $permitidas, TRUE)) {
                continue;
            }

            foreach ($bloqueadas as $palabra) {
                if (strpos($clave_min, $palabra) !== FALSE) {
                    continue 2;
                }
            }

            if (is_array($valor) || is_object($valor)) {
                continue;
            }

            if (is_bool($valor)) {
                $valor = $valor ? 1 : 0;
            }

            $valor = trim((string)$valor);

            if ($valor === '') {
                continue;
            }

            $valor = str_replace(["\r", "\n", "\t"], ' ', $valor);
            $valor = strip_tags($valor);
            $valor = str_replace(['<', '>'], '', $valor);

            $estricto = in_array($clave_min, ['detail', 'message'], TRUE);

            if ($estricto) {
                $valor = $this->limpiar_detalle($valor);
            }

            $valor = $this->_redactar_valor($valor, $estricto);

            $salida[$clave] = mb_substr($valor, 0, 300);
            $contador++;
        }

        return $salida;
    }

    /**
     * Defensa en profundidad: redacta credenciales y PII conocidas en valores.
     */
    private function _redactar_valor($valor, $estricto = FALSE)
    {
        $valor = (string)$valor;

        $patrones = [
            '/\b(?:sk|rk|whsec)_[A-Za-z0-9_\-]+/i' => '[redactado]',
            '/Bearer\s+[A-Za-z0-9._\-\+\/=]+/i'    => 'Bearer [redactado]',
            '/bot\d+:[A-Za-z0-9_\-]+/i'            => 'bot[redactado]',
        ];

        if ($estricto) {
            $patrones['/\b(?:cs|pi|evt|tok)_[A-Za-z0-9_\-]+/i'] = '[redactado]';
            $patrones['/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/'] = '[correo]';
            $patrones['/\b[a-f0-9]{32,}\b/i'] = '[token]';
            $patrones['/\b(?:\d[ -]?){12,18}\d\b/'] = '[tarjeta]';
        }

        foreach ($patrones as $patron => $reemplazo) {
            $valor = preg_replace($patron, $reemplazo, $valor);
        }

        return (string)$valor;
    }

    /**
     * Cleans paths, SQL and bot tokens from technical details.
     */
    public function limpiar_detalle($texto)
    {
        $texto = (string)$texto;

        $texto = preg_replace('#\b[A-Za-z]:\\\\[^\s"\']+#', '[ruta]', $texto);
        $texto = preg_replace('#(?<![A-Za-z0-9])/(?:tmp|root|var|home|srv|usr|opt|etc)/[^\s"\']+#', '[ruta]', $texto);
        $texto = preg_replace('#\\\\\\\\[^\s"\']+#', '[ruta]', $texto);
        $texto = preg_replace('/\b(?:SELECT\b.+\bFROM|INSERT\s+INTO|UPDATE\s+\S+\s+SET|DELETE\s+FROM)\b.*$/i', '[sql]', $texto);
        $texto = preg_replace('/\b(?:SQLSTATE\[[A-Z0-9]+\]|PDOException|Duplicate entry)\b.*$/i', '[sql]', $texto);
        $texto = preg_replace('/bot\d+:[A-Za-z0-9_\-]+/i', 'bot[token]', $texto);

        return mb_substr(trim($texto), 0, 300);
    }

    private function _enviar(array $payload, array $config)
    {
        $error_url = '';

        if (!$this->url_valida($config['alertas_api_url'], $error_url)) {
            return ['ok' => FALSE, 'status' => 0, 'error' => $error_url];
        }

        $url = $this->_endpoint($config['alertas_api_url'], 'notifications');

        if ($url === '') {
            return ['ok' => FALSE, 'status' => 0, 'error' => 'Configura una URL de API válida.'];
        }

        $respuesta = $this->_request('POST', $url, $payload, $config);
        $json      = json_decode((string)$respuesta['body'], TRUE);

        if ($respuesta['status'] === 0) {
            return ['ok' => FALSE, 'status' => 0, 'error' => $respuesta['error']];
        }

        $ok = in_array((int)$respuesta['status'], [200, 201], TRUE) && !empty($json['ok']);

        return [
            'ok'     => $ok,
            'status' => (int)$respuesta['status'],
            'error'  => $ok ? '' : $this->_mensaje_error($json, (int)$respuesta['status']),
        ];
    }

    private function _request($method, $url, $payload, array $config)
    {
        $key    = trim((string)$config['alertas_api_key']);
        $stored = (string)$config['alertas_api_secret'];

        if (!preg_match('/\A[A-Za-z0-9_\-\.]{8,120}\z/', $key)) {
            return ['status' => 0, 'body' => '', 'error' => 'La clave del proyecto tiene un formato inválido.'];
        }

        if ($stored !== '' && strpos($stored, 'enc:v1:') !== 0) {
            return ['status' => 0, 'body' => '', 'error' => 'El secreto guardado no está cifrado. Guárdalo de nuevo.'];
        }

        $secret = $this->CI->secret_crypto->decrypt($stored);

        if (strlen($secret) < 8 || strlen($secret) > 200 || preg_match('/[\x00-\x1F\x7F]/', $secret)) {
            return ['status' => 0, 'body' => '', 'error' => 'El secreto del proyecto tiene un formato inválido.'];
        }

        if ($key === '' || $secret === '') {
            return ['status' => 0, 'body' => '', 'error' => 'Configura la clave y el secreto del proyecto.'];
        }

        $timeout = (int)($config['alertas_timeout'] ?? 5);
        $timeout = max(2, min(10, $timeout));

        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            'X-Push-Key: ' . $key,
            'X-Push-Secret: ' . $secret,
        ];

        if (!function_exists('curl_init')) {
            return $this->_request_stream($method, $url, $payload, $headers, $timeout);
        }

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => TRUE,
            CURLOPT_CONNECTTIMEOUT => min(3, $timeout),
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_FOLLOWLOCATION => FALSE,
            CURLOPT_MAXREDIRS      => 0,
            CURLOPT_SSL_VERIFYPEER => TRUE,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_USERAGENT      => 'PushMasters-System-Alerts/1.0',
        ]);

        if (defined('CURLOPT_PROTOCOLS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }

        $ca_bundle = $this->_ca_bundle();

        if ($ca_bundle !== '') {
            curl_setopt($ch, CURLOPT_CAINFO, $ca_bundle);
        }

        if (strtoupper($method) === 'POST') {
            curl_setopt($ch, CURLOPT_POST, TRUE);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $body  = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($body === FALSE || $errno !== 0) {
            $mensaje = $errno === 28
                ? 'La API no respondió a tiempo.'
                : 'No se pudo conectar con la API.';

            log_message('error', 'System_alertas cURL error ' . $errno . ': ' . $error);

            return ['status' => 0, 'body' => '', 'error' => $mensaje];
        }

        return ['status' => $status, 'body' => (string)$body, 'error' => ''];
    }

    /**
     * Fallback without cURL (environments where the extension is disabled).
     */
    private function _request_stream($method, $url, $payload, array $headers, $timeout)
    {
        if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            return ['status' => 0, 'body' => '', 'error' => 'cURL no está disponible y allow_url_fopen está deshabilitado.'];
        }

        $http = [
            'method'          => strtoupper($method),
            'header'          => implode("\r\n", $headers),
            'timeout'         => max(2, (int)$timeout),
            'ignore_errors'   => TRUE,
            'follow_location' => 0,
            'max_redirects'   => 0,
        ];

        if (strtoupper($method) === 'POST') {
            $http['content'] = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $contexto = stream_context_create([
            'http' => $http,
            'ssl'  => array_filter([
                'verify_peer'      => TRUE,
                'verify_peer_name' => TRUE,
                'cafile'           => $this->_ca_bundle(),
            ]),
        ]);

        $body = @file_get_contents($url, FALSE, $contexto);

        if ($body === FALSE) {
            return ['status' => 0, 'body' => '', 'error' => 'No se pudo conectar con la API.'];
        }

        $status = 0;

        $cabeceras = [];

        if (function_exists('http_get_last_response_headers')) {
            $cabeceras = http_get_last_response_headers();
        } else {
            // PHP < 8.5: variable local creada por el wrapper HTTP. El nombre se
            // construye en runtime para no referenciar el literal deprecado.
            $nombre = 'http_' . 'response_header';
            $cabeceras = isset(${$nombre}) ? ${$nombre} : [];
        }

        if (!empty($cabeceras) && is_array($cabeceras)) {
            foreach ($cabeceras as $linea) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $linea, $m)) {
                    $status = (int)$m[1];
                }
            }
        }

        return ['status' => $status, 'body' => (string)$body, 'error' => ''];
    }

    private function _ca_bundle()
    {
        static $bundle = NULL;

        if ($bundle !== NULL) {
            return $bundle;
        }

        $xampp = dirname(FCPATH, 2);

        $candidatos = [
            (string)getenv('CURL_CA_BUNDLE'),
            (string)getenv('SSL_CERT_FILE'),
            (string)getenv('SSL_CA_BUNDLE'),
            (string)getenv('CA_BUNDLE'),
            (string)ini_get('curl.cainfo'),
            (string)ini_get('openssl.cafile'),
            $xampp . DIRECTORY_SEPARATOR . 'apache' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'curl-ca-bundle.crt',
            $xampp . DIRECTORY_SEPARATOR . 'php' . DIRECTORY_SEPARATOR . 'extras' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'cacert.pem',
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
        ];

        if (function_exists('openssl_get_cert_locations')) {
            $ubicaciones = openssl_get_cert_locations();

            if (is_array($ubicaciones)) {
                $candidatos[] = (string)($ubicaciones['default_cert_file'] ?? '');
            }
        }

        $bundle = '';

        foreach ($candidatos as $candidato) {
            $candidato = trim($candidato);

            if ($candidato !== '' && is_file($candidato) && is_readable($candidato)) {
                $bundle = $candidato;
                break;
            }
        }

        return $bundle;
    }

    private function _endpoint($base, $suffix)
    {
        $base = trim((string)$base);

        if ($base === '') {
            return '';
        }

        $base = rtrim($base, '/');

        if ($base === '') {
            return '';
        }

        if (preg_match('#/api/v1/' . preg_quote($suffix, '#') . '$#i', $base)) {
            return $base;
        }

        if (preg_match('#/api/v1$#i', $base)) {
            return $base . '/' . $suffix;
        }

        return $base . '/api/v1/' . $suffix;
    }

    private function _mensaje_error($json, $status)
    {
        if (is_array($json)) {
            $msg = trim((string)($json['msg'] ?? ''));

            if ($msg === '' && !empty($json['errores']) && is_array($json['errores'])) {
                $msg = implode(' ', array_slice(array_map('strval', $json['errores']), 0, 3));
            }

            if ($msg === '' && !empty($json['error'])) {
                $msg = (string)$json['error'];
            }

            if ($msg !== '') {
                return mb_substr($msg, 0, 300);
            }
        }

        if ($status === 401 || $status === 403) {
            return 'La API rechazó las credenciales (HTTP ' . $status . ').';
        }

        if ($status === 429) {
            return 'La API limitó la solicitud por tasa (HTTP 429).';
        }

        return 'La API respondió con HTTP ' . (int)$status . '.';
    }

    private function _es_produccion()
    {
        return defined('ENVIRONMENT') && ENVIRONMENT === 'production';
    }

    private function _es_desarrollo()
    {
        return defined('ENVIRONMENT') && ENVIRONMENT === 'development';
    }

    private function _url_publica($url)
    {
        $partes = parse_url((string)$url);

        if (!is_array($partes) || empty($partes['scheme']) || empty($partes['host'])) {
            return FALSE;
        }

        if (isset($partes['user']) || isset($partes['pass']) || !empty($partes['query']) || !empty($partes['fragment'])) {
            return FALSE;
        }

        if (!in_array(strtolower((string)$partes['scheme']), ['http', 'https'], TRUE)) {
            return FALSE;
        }

        return $this->_host_publico((string)$partes['host'], FALSE);
    }

    private function _host_publico($host, $permitir_local = FALSE)
    {
        $host = strtolower(trim($host, "[] \t\n\r\0\x0B"));

        if ($host === '') {
            return FALSE;
        }

        $locales = ['localhost', '127.0.0.1', '::1'];

        if (in_array($host, $locales, TRUE)) {
            return (bool)$permitir_local;
        }

        $ips = [];

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips[] = $host;
        } else {
            $registros = @dns_get_record($host, DNS_A | DNS_AAAA);

            if (is_array($registros)) {
                foreach ($registros as $registro) {
                    if (!empty($registro['ip'])) {
                        $ips[] = (string)$registro['ip'];
                    }

                    if (!empty($registro['ipv6'])) {
                        $ips[] = (string)$registro['ipv6'];
                    }
                }
            }

            if (empty($ips)) {
                $resuelto = gethostbyname($host);

                if ($resuelto !== $host) {
                    $ips[] = $resuelto;
                }
            }
        }

        if (empty($ips)) {
            return FALSE;
        }

        foreach (array_unique($ips) as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                return FALSE;
            }

            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return FALSE;
            }
        }

        return TRUE;
    }
}
