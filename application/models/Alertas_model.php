<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Alertas_model
 *
 * System event catalog, delivery log and configuration of the
 * PushMasters API integration.
 */
class Alertas_model extends CI_Model
{
    private $tabla_eventos = 'cab_alertas_eventos';
    private $tabla_envios  = 'cab_alertas_envios';
    private $tabla_config  = 'cab_configuracion_general';

    private $config_default = [
        'alertas_activo'     => '0',
        'alertas_api_url'    => '',
        'alertas_api_key'    => '',
        'alertas_api_secret' => '',
        'alertas_timeout'    => '3',
    ];

    public function __construct()
    {
        parent::__construct();
    }

    public function tablas_existen()
    {
        return $this->db->table_exists($this->tabla_eventos)
            && $this->db->table_exists($this->tabla_envios)
            && $this->db->table_exists($this->tabla_config);
    }

    // ------------------------------------------------------------------
    // Configuration
    // ------------------------------------------------------------------

    public function configuracion()
    {
        $config = $this->config_default;

        if (!$this->db->table_exists($this->tabla_config)) {
            return $config;
        }

        $rows = $this->db
            ->select('cfg_clave, cfg_valor')
            ->where_in('cfg_clave', array_keys($this->config_default))
            ->get($this->tabla_config)
            ->result_array();

        foreach ($rows as $row) {
            $clave = (string)$row['cfg_clave'];

            if (array_key_exists($clave, $config)) {
                $config[$clave] = (string)$row['cfg_valor'];
            }
        }

        return $config;
    }

    public function guardar_config(array $data)
    {
        if (!$this->db->table_exists($this->tabla_config)) {
            return FALSE;
        }

        $tipos = [
            'alertas_activo'     => 'number',
            'alertas_api_url'    => 'text',
            'alertas_api_key'    => 'text',
            'alertas_api_secret' => 'text',
            'alertas_timeout'    => 'number',
        ];

        $ok = TRUE;

        foreach ($data as $clave => $valor) {
            if (!array_key_exists($clave, $tipos)) {
                continue;
            }

            $ok = $this->_set_config($clave, (string)$valor, $tipos[$clave]) && $ok;
        }

        return $ok;
    }

    private function _set_config($clave, $valor, $tipo)
    {
        $existe = $this->db->where('cfg_clave', $clave)->count_all_results($this->tabla_config) > 0;

        if ($existe) {
            return (bool)$this->db
                ->where('cfg_clave', $clave)
                ->update($this->tabla_config, [
                    'cfg_valor'      => $valor,
                    'cfg_tipo'       => $tipo,
                    'cfg_updated_at' => date('Y-m-d H:i:s'),
                ]);
        }

        return (bool)$this->db->insert($this->tabla_config, [
            'cfg_clave'      => $clave,
            'cfg_valor'      => $valor,
            'cfg_tipo'       => $tipo,
            'cfg_created_at' => date('Y-m-d H:i:s'),
            'cfg_updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    // ------------------------------------------------------------------
    // Event catalog
    // ------------------------------------------------------------------

    public function get_eventos()
    {
        if (!$this->db->table_exists($this->tabla_eventos)) {
            return [];
        }

        return $this->db
            ->order_by('ale_categoria', 'ASC')
            ->order_by('ale_nombre', 'ASC')
            ->get($this->tabla_eventos)
            ->result_array();
    }

    public function get_evento($id)
    {
        if (!$this->db->table_exists($this->tabla_eventos)) {
            return NULL;
        }

        $row = $this->db
            ->where('ale_id', (int)$id)
            ->limit(1)
            ->get($this->tabla_eventos)
            ->row_array();

        return $row ?: NULL;
    }

    public function get_evento_por_codigo($codigo)
    {
        if (!$this->db->table_exists($this->tabla_eventos)) {
            return NULL;
        }

        $row = $this->db
            ->where('ale_codigo', (string)$codigo)
            ->limit(1)
            ->get($this->tabla_eventos)
            ->row_array();

        return $row ?: NULL;
    }

    public function toggle($id, $activo)
    {
        if (!$this->db->table_exists($this->tabla_eventos)) {
            return FALSE;
        }

        return (bool)$this->db
            ->where('ale_id', (int)$id)
            ->update($this->tabla_eventos, [
                'ale_activo'     => $activo ? 1 : 0,
                'ale_updated_at' => date('Y-m-d H:i:s'),
            ]);
    }

    public function guardar_plantilla($id, array $data)
    {
        if (!$this->db->table_exists($this->tabla_eventos)) {
            return FALSE;
        }

        return (bool)$this->db
            ->where('ale_id', (int)$id)
            ->update($this->tabla_eventos, [
                'ale_titulo'     => (string)($data['titulo'] ?? ''),
                'ale_cuerpo'     => (string)($data['cuerpo'] ?? ''),
                'ale_alert_type' => (string)($data['alert_type'] ?? 'information'),
                'ale_icono'      => (string)($data['icono'] ?? ''),
                'ale_prioridad'  => (string)($data['prioridad'] ?? 'normal'),
                'ale_updated_at' => date('Y-m-d H:i:s'),
            ]);
    }

    public function variables_disponibles()
    {
        return [
            'emoji'       => 'Icono o emoji del evento',
            'event'       => 'Nombre del evento',
            'date'        => 'Fecha actual (d/m/Y)',
            'time'        => 'Hora actual (H:i)',
            'ip'          => 'IP del cliente',
            'country'     => 'País',
            'region'      => 'Región o estado',
            'city'        => 'Ciudad',
            'isp'         => 'Proveedor de internet',
            'asn'         => 'Número de sistema autónomo',
            'organization' => 'Organización de red',
            'browser'     => 'Navegador y sistema operativo',
            'user'        => 'Usuario (login)',
            'user_id'     => 'ID del usuario',
            'first_name'  => 'Nombre',
            'last_name'   => 'Apellido',
            'full_name'   => 'Nombre completo',
            'email'       => 'Correo',
            'phone'       => 'Teléfono',
            'order'       => 'Orden o ID de compra',
            'plan'        => 'Plan',
            'provider'    => 'Proveedor SMS',
            'service'     => 'Servicio SMS',
            'context'     => 'Contexto del evento',
            'amount'      => 'Monto',
            'currency'    => 'Moneda',
            'status'      => 'Estado de la orden',
            'gateway'     => 'Pasarela de pago',
            'transaction' => 'ID de transacción',
            'result'      => 'Resultado',
            'detail'      => 'Detalle técnico',
            'channel'     => 'Canal',
            'notification'=> 'Notificación',
            'source'      => 'Origen',
            'type'        => 'Tipo',
            'message'     => 'Mensaje',
        ];
    }

    public function marcar_intento($codigo, $resultado)
    {
        if (!$this->db->table_exists($this->tabla_eventos)) {
            return FALSE;
        }

        $resultado = (string)$resultado === 'sent' ? 'sent' : 'failed';

        return (bool)$this->db
            ->where('ale_codigo', (string)$codigo)
            ->update($this->tabla_eventos, [
                'ale_ultimo_intento'   => date('Y-m-d H:i:s'),
                'ale_ultimo_resultado' => $resultado,
            ]);
    }

    public function marcar_envio($codigo)
    {
        if (!$this->db->table_exists($this->tabla_eventos)) {
            return FALSE;
        }

        return (bool)$this->db
            ->where('ale_codigo', (string)$codigo)
            ->update($this->tabla_eventos, [
                'ale_ultimo_envio'     => date('Y-m-d H:i:s'),
                'ale_ultimo_resultado' => 'sent',
            ]);
    }

    // ------------------------------------------------------------------
    // DataTables server-side
    // ------------------------------------------------------------------

    public function count_todos()
    {
        if (!$this->db->table_exists($this->tabla_eventos)) {
            return 0;
        }

        return (int)$this->db->count_all_results($this->tabla_eventos);
    }

    public function count_filtrados($search = '')
    {
        if (!$this->db->table_exists($this->tabla_eventos)) {
            return 0;
        }

        $this->_datatable_query($search);

        return (int)$this->db->count_all_results($this->tabla_eventos);
    }

    public function get_datatable($start, $length, $search = '', $order_col = 0, $order_dir = 'asc')
    {
        if (!$this->db->table_exists($this->tabla_eventos)) {
            return [];
        }

        $columnas = [
            0 => 'ale_nombre',
            1 => 'ale_categoria',
            2 => 'ale_severidad',
            3 => 'ale_cooldown',
            4 => 'ale_ultimo_envio',
            5 => 'ale_ultimo_envio',
            6 => 'ale_nombre',
        ];

        $order_col = isset($columnas[(int)$order_col]) ? $columnas[(int)$order_col] : 'ale_nombre';
        $order_dir = strtolower((string)$order_dir) === 'desc' ? 'DESC' : 'ASC';

        $this->_datatable_query($search);

        $start  = max(0, (int)$start);
        $length = (int)$length;
        $length = $length <= 0 ? 100 : min(100, $length);

        if ($length > 0) {
            $this->db->limit($length, $start);
        }

        return $this->db
            ->order_by($order_col, $order_dir)
            ->get($this->tabla_eventos)
            ->result_array();
    }

    private function _datatable_query($search = '')
    {
        $search = trim((string)$search);

        if ($search !== '') {
            $this->db->group_start()
                ->like('ale_nombre', $search)
                ->or_like('ale_codigo', $search)
                ->or_like('ale_descripcion', $search)
                ->or_like('ale_categoria', $search)
                ->group_end();
        }
    }

    // ------------------------------------------------------------------
    // Delivery log
    // ------------------------------------------------------------------

    public function registrar_envio(array $data)
    {
        if (!$this->db->table_exists($this->tabla_envios)) {
            return FALSE;
        }

        return (bool)$this->db->insert($this->tabla_envios, [
            'alen_evento'    => substr((string)($data['evento'] ?? ''), 0, 60),
            'alen_estado'    => substr((string)($data['estado'] ?? 'sent'), 0, 20),
            'alen_http'      => max(0, (int)($data['http'] ?? 0)),
            'alen_error'     => substr((string)($data['error'] ?? ''), 0, 500),
            'alen_titulo'    => substr((string)($data['titulo'] ?? ''), 0, 150),
            'alen_contexto'  => isset($data['contexto']) ? (string)$data['contexto'] : NULL,
            'alen_created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function ultimos_envios($limit = 15)
    {
        if (!$this->db->table_exists($this->tabla_envios)) {
            return [];
        }

        $limit = max(1, min(50, (int)$limit));

        return $this->db
            ->order_by('alen_id', 'DESC')
            ->limit($limit)
            ->get($this->tabla_envios)
            ->result_array();
    }

    // ------------------------------------------------------------------
    // Delivery log DataTables server-side
    // ------------------------------------------------------------------

    public function count_envios()
    {
        if (!$this->db->table_exists($this->tabla_envios)) {
            return 0;
        }

        return (int)$this->db->count_all_results($this->tabla_envios);
    }

    public function count_envios_filtrados($search = '')
    {
        if (!$this->db->table_exists($this->tabla_envios)) {
            return 0;
        }

        $this->_envios_query($search);

        return (int)$this->db->count_all_results($this->tabla_envios);
    }

    public function get_envios_datatable($start, $length, $search = '', $order_col = 4, $order_dir = 'desc')
    {
        if (!$this->db->table_exists($this->tabla_envios)) {
            return [];
        }

        $columnas = [
            0 => 'alen_evento',
            1 => 'alen_estado',
            2 => 'alen_http',
            3 => 'alen_error',
            4 => 'alen_created_at',
        ];

        $order_col = isset($columnas[(int)$order_col]) ? $columnas[(int)$order_col] : 'alen_created_at';
        $order_dir = strtolower((string)$order_dir) === 'asc' ? 'ASC' : 'DESC';

        $this->_envios_query($search);

        $start  = max(0, (int)$start);
        $length = (int)$length;
        $length = $length <= 0 ? 100 : min(100, $length);

        return $this->db
            ->order_by($order_col, $order_dir)
            ->order_by('alen_id', 'DESC')
            ->limit($length, $start)
            ->get($this->tabla_envios)
            ->result_array();
    }

    private function _envios_query($search = '')
    {
        $search = trim((string)$search);

        if ($search !== '') {
            $this->db->group_start()
                ->like('alen_evento', $search)
                ->or_like('alen_estado', $search)
                ->or_like('alen_titulo', $search)
                ->or_like('alen_error', $search)
                ->group_end();
        }
    }

    public function resumen()
    {
        $resumen = [
            'eventos'          => 0,
            'activos'          => 0,
            'enviados_24h'     => 0,
            'fallidos_24h'     => 0,
            'ultimo_envio'     => NULL,
        ];

        if (!$this->db->table_exists($this->tabla_eventos)) {
            return $resumen;
        }

        $resumen['eventos'] = (int)$this->db->count_all_results($this->tabla_eventos);
        $resumen['activos'] = (int)$this->db
            ->where('ale_activo', 1)
            ->count_all_results($this->tabla_eventos);

        $ultimo = $this->db
            ->select('ale_ultimo_envio')
            ->where('ale_ultimo_envio IS NOT NULL', NULL, FALSE)
            ->order_by('ale_ultimo_envio', 'DESC')
            ->limit(1)
            ->get($this->tabla_eventos)
            ->row_array();

        $resumen['ultimo_envio'] = $ultimo['ale_ultimo_envio'] ?? NULL;

        if (!$this->db->table_exists($this->tabla_envios)) {
            return $resumen;
        }

        $desde = date('Y-m-d H:i:s', time() - 86400);

        $resumen['enviados_24h'] = (int)$this->db
            ->where('alen_estado', 'sent')
            ->where('alen_created_at >=', $desde)
            ->count_all_results($this->tabla_envios);

        $resumen['fallidos_24h'] = (int)$this->db
            ->where('alen_estado', 'failed')
            ->where('alen_created_at >=', $desde)
            ->count_all_results($this->tabla_envios);

        return $resumen;
    }
}
