<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__ . '/Registration_guard.php';

/**
 * Login_guard
 *
 * Applies the same Cloudflare Turnstile verification used by the public
 * registration form to the sign-in form, using the dedicated action `login`.
 *
 * If the login CAPTCHA is enabled but the Turnstile credentials are missing,
 * the guard logs the configuration error and falls back to the normal login
 * flow so a broken CAPTCHA cannot lock every administrator out.
 */
class Login_guard extends Registration_guard
{
    public function __construct()
    {
        parent::__construct();

        $active = '0';

        if ($this->CI->db->table_exists('cab_configuracion_general')) {
            $this->CI->load->model('Configuracion_general_model');
            $active = (string)$this->CI->Configuracion_general_model->get_valor('login_captcha_activo', '0');
        }

        $captcha   = $this->config['captcha'] ?? [];
        $provider  = strtolower(trim((string)($captcha['provider'] ?? '')));
        $siteKey   = trim((string)($captcha['turnstile_site_key'] ?? ''));
        $secret    = trim((string)($captcha['turnstile_secret'] ?? ''));
        $ready     = $provider === 'turnstile' && $siteKey !== '' && $secret !== '';

        if ($active === '1' && !$ready) {
            log_message('error', 'Login captcha: enabled but Turnstile credentials are incomplete; bypassing login CAPTCHA.');
        }

        $this->config['captcha']['activo'] = ($active === '1' && $ready);
        $this->config['captcha']['turnstile_action'] = 'login';
    }

    /**
     * @param  string $token
     * @param  string $ip
     * @return string Error message or an empty string.
     */
    public function check_captcha($token, $ip)
    {
        return $this->_check_captcha($token, $ip);
    }
}
