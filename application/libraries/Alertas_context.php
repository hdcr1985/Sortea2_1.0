<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Alertas_context
 *
 * Builds sanitized scalar context for System_alertas events and emits them
 * without ever breaking the originating request.
 */
class Alertas_context
{
    private $CI;

    public function __construct()
    {
        $this->CI =& get_instance();
    }

    /**
     * Emits a catalog event. Never throws.
     *
     * @return array{ok:bool,status:int,error:string,skipped:bool}
     */
    public function emitir($codigo, array $contexto = [], $forzar = FALSE)
    {
        try {
            $this->CI->load->library('system_alertas');

            return $this->CI->system_alertas->emitir(
                (string)$codigo,
                $this->limpiar($contexto),
                (bool)$forzar
            );
        } catch (Throwable $e) {
            log_message('error', 'Alertas_context::emitir ' . $codigo . ': ' . $e->getMessage());

            return ['ok' => FALSE, 'status' => 0, 'error' => 'exception', 'skipped' => FALSE];
        }
    }

    /**
     * Maps a cab_usuarios row (usu_*) plus network data to alert context.
     */
    public function usuario(array $usuario = [], $ip = NULL, $incluir_red = TRUE)
    {
        $contexto = [];

        $id = $this->scalar($usuario['usu_id'] ?? '');
        if ($id !== '') {
            $contexto['user_id'] = $id;
        }

        $user = $this->scalar($usuario['usu_usuario'] ?? '');
        if ($user !== '') {
            $contexto['user'] = $user;
        }

        $first = $this->scalar($usuario['usu_nombre'] ?? '');
        if ($first !== '') {
            $contexto['first_name'] = $first;
        }

        $last = $this->scalar($usuario['usu_apellido'] ?? '');
        if ($last !== '') {
            $contexto['last_name'] = $last;
        }

        $full = trim($first . ' ' . $last);
        if ($full === '') {
            $full = $user;
        }
        if ($full !== '') {
            $contexto['full_name'] = $full;
        }

        $email = $this->scalar($usuario['usu_correo'] ?? '');
        if ($email !== '') {
            $contexto['email'] = $email;
        }

        $phone = $this->scalar($usuario['usu_celular'] ?? '');
        if ($phone !== '') {
            $contexto['phone'] = $phone;
        }

        return $incluir_red ? $this->merge($contexto, $this->red($ip)) : $contexto;
    }

    /**
     * User data plus the latest network/GeoIP record stored in cab_bitacora_ip.
     * Useful when the current request has no user IP (webhooks/workers).
     */
    public function usuario_con_red_historial(array $usuario = [])
    {
        $contexto = $this->usuario($usuario, '', FALSE);
        $username = $this->scalar($usuario['usu_usuario'] ?? '');

        if ($username === '') {
            return $contexto;
        }

        try {
            if (!$this->CI->db->table_exists('cab_bitacora_ip')) {
                return $contexto;
            }

            $row = $this->CI->db
                ->select('bit_ip, bit_isp, bit_asn, bit_organization, bit_country_code, bit_region, bit_city, bit_navegador')
                ->where('bit_usuario', $username)
                ->order_by('bit_date', 'DESC')
                ->limit(1)
                ->get('cab_bitacora_ip')
                ->row_array();

            if (empty($row)) {
                return $contexto;
            }

            return $this->merge($contexto, [
                'ip'           => $row['bit_ip'] ?? '',
                'isp'          => $row['bit_isp'] ?? '',
                'asn'          => $row['bit_asn'] ?? '',
                'organization' => $row['bit_organization'] ?? '',
                'country'      => $row['bit_country_code'] ?? '',
                'region'       => $row['bit_region'] ?? '',
                'city'         => $row['bit_city'] ?? '',
                'browser'      => $row['bit_navegador'] ?? '',
            ]);
        } catch (Throwable $e) {
            log_message('error', 'No se pudo leer la red historica del usuario: ' . $e->getMessage());
            return $contexto;
        }
    }

    /**
     * Maps a cab_movplanes row (mov_*) to alert context.
     */
    public function compra(array $orden = [], array $extra = [])
    {
        $map = [
            'order'       => 'mov_id',
            'plan'        => 'mov_nomplan',
            'amount'      => 'mov_precioplan',
            'currency'    => 'mov_moneda',
            'status'      => 'mov_statuspag',
            'gateway'     => 'mov_tippago',
            'transaction' => 'mov_idpago',
            'user_id'     => 'mov_idusuario',
        ];

        $contexto = [];

        foreach ($map as $destino => $origen) {
            $valor = $this->scalar($orden[$origen] ?? '');
            if ($valor !== '') {
                $contexto[$destino] = $valor;
            }
        }

        if (empty($contexto['transaction'])) {
            $valor = $this->scalar($orden['mov_stripe_payment_intent'] ?? '');
            if ($valor === '') {
                $valor = $this->scalar($orden['mov_stripe_session_id'] ?? '');
            }
            if ($valor !== '') {
                $contexto['transaction'] = $valor;
            }
        }

        if (empty($contexto['transaction'])) {
            $valor = $this->scalar($orden['mov_refid'] ?? '');
            if ($valor !== '') {
                $contexto['transaction'] = $valor;
            }
        }

        return $this->merge($contexto, $this->limpiar($extra));
    }

    /**
     * Extracts structured fields from an audit detail string.
     */
    public function desde_detalle($detalle, array $extra = [])
    {
        $texto = $this->scalar($detalle);
        $contexto = [];

        if ($texto !== '') {
            $contexto['detail'] = $texto;
        }

        if (preg_match('/Order\s*#?\s*([A-Za-z0-9]+)/i', $texto, $m)) {
            $contexto['order'] = $m[1];
        } elseif (preg_match('/#\s*([A-Za-z0-9]+)/', $texto, $m)) {
            $contexto['order'] = $m[1];
        }

        if (preg_match('/Plan:\s*([^|]+)/i', $texto, $m)) {
            $contexto['plan'] = trim($m[1]);
        }

        if (stripos($texto, 'BTCPay') !== FALSE) {
            $contexto['gateway'] = 'BTCPay';
        } elseif (stripos($texto, 'Stripe') !== FALSE) {
            $contexto['gateway'] = 'Stripe';
        }

        if (preg_match('/(?:Invoice|Session|PaymentIntent):\s*([A-Za-z0-9_\-]+)/i', $texto, $m)) {
            $contexto['transaction'] = $m[1];
        }

        if (preg_match('/Amount:\s*([0-9.]+)\s*([A-Z]{3})/i', $texto, $m)) {
            $contexto['amount'] = $m[1];
            $contexto['currency'] = $m[2];
        }

        return $this->merge($contexto, $this->limpiar($extra));
    }

    /**
     * Network and geolocation context.
     */
    public function red($ip = NULL)
    {
        $contexto = [];

        if ($ip === NULL) {
            $this->CI->load->helper('network');
            $ip = function_exists('app_resolver_client_ip')
                ? app_resolver_client_ip($this->CI->input)
                : (string)$this->CI->input->ip_address();
        }

        $ip = $this->scalar($ip);
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6)) {
            $contexto['ip'] = $ip;
        } else {
            $ip = '';
        }

        $browser = $this->browser();
        if ($browser !== '') {
            $contexto['browser'] = $browser;
        }

        return $this->merge($contexto, $this->geo($ip));
    }

    /**
     * Merges scalar contexts, drops empty values and normalizes keys.
     */
    public function merge(array ...$contextos)
    {
        $salida = [];

        foreach ($contextos as $contexto) {
            foreach ($contexto as $clave => $valor) {
                if (!is_scalar($valor) && $valor !== NULL) {
                    continue;
                }

                $clave = $this->clave($clave);
                if ($clave === '') {
                    continue;
                }

                $valor = $this->scalar($valor);
                if ($valor === '') {
                    continue;
                }

                $salida[$clave] = $valor;
            }
        }

        return $salida;
    }

    private function limpiar(array $contexto)
    {
        return $this->merge($contexto);
    }

    private function clave($clave)
    {
        $clave = strtolower(trim((string)$clave));

        return preg_match('/\A[a-z0-9_]{1,30}\z/', $clave) ? $clave : '';
    }

    private function scalar($valor)
    {
        if (is_bool($valor)) {
            return $valor ? '1' : '0';
        }

        if (!is_scalar($valor) && $valor !== NULL) {
            return '';
        }

        $valor = trim((string)$valor);
        $valor = str_replace(["\r", "\n", "\t"], ' ', $valor);
        $valor = strip_tags($valor);
        $valor = str_replace(['<', '>'], '', $valor);

        return mb_substr($valor, 0, 300);
    }

    private function browser()
    {
        try {
            if (!isset($this->CI->agent)) {
                $this->CI->load->library('user_agent');
            }

            if ($this->CI->agent->is_browser()) {
                return trim($this->CI->agent->browser() . ' ' . $this->CI->agent->version());
            }

            if ($this->CI->agent->is_mobile()) {
                return 'Mobile device';
            }

            return 'Web browser';
        } catch (Throwable $e) {
            return '';
        }
    }

    private function geo($ip)
    {
        if ($ip === '') {
            return [];
        }

        try {
            if (!isset($this->CI->geoip_service)) {
                $this->CI->load->library('geoip_service');
            }

            $geo = $this->CI->geoip_service->enrich_ip($ip);
            if (!is_array($geo)) {
                return [];
            }

            $map = [
                'country'      => 'bit_country_code',
                'region'       => 'bit_region',
                'city'         => 'bit_city',
                'isp'          => 'bit_isp',
                'asn'          => 'bit_asn',
                'organization' => 'bit_organization',
            ];

            $salida = [];

            foreach ($map as $destino => $origen) {
                $valor = $this->scalar($geo[$origen] ?? '');
                if ($valor !== '') {
                    $salida[$destino] = $valor;
                }
            }

            return $salida;
        } catch (Throwable $e) {
            return [];
        }
    }
}
