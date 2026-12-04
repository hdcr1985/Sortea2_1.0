<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Registration_guard
 *
 * Layered anti-abuse checks for the public sign-up form. It runs before the
 * user row is created, so blocked attempts never reach PushMasters.
 */
class Registration_guard
{
    protected $CI;
    protected $config = [];
    protected $table  = 'cab_registro_intentos';

    public function __construct()
    {
        $this->CI =& get_instance();

        $this->CI->config->load('registration', TRUE);
        // config->load($file, TRUE) stores the file array under
        // $this->config['registration']; item($item, $index) reads the inner
        // section. Using only item('registration') would return the wrapper.
        $config = $this->CI->config->item('registration', 'registration');
        $this->config = is_array($config) ? $config : [];

        $this->CI->load->database();
        $this->_load_captcha_config();
    }

    /**
     * Database configuration (Configuración General) overrides the .env
     * fallback. The secret is stored encrypted and never exposed to the view.
     *
     * @return void
     */
    private function _load_captcha_config()
    {
        $env = is_array($this->config['captcha'] ?? NULL) ? $this->config['captcha'] : [];

        $dbActive = '';
        $dbProvider = '';
        $dbSiteKey = '';
        $dbSecretEncrypted = '';
        $dbAction = '';
        $dbHostnames = '';

        if ($this->CI->db->table_exists('cab_configuracion_general')) {
            $this->CI->load->model('Configuracion_general_model');
            $dbActive = (string)$this->CI->Configuracion_general_model->get_valor('registration_captcha_activo', '');
            $dbProvider = (string)$this->CI->Configuracion_general_model->get_valor('registration_captcha_provider', '');
            $dbSiteKey = (string)$this->CI->Configuracion_general_model->get_valor('registration_captcha_site_key', '');
            $dbSecretEncrypted = (string)$this->CI->Configuracion_general_model->get_valor('registration_captcha_secret', '');
            $dbAction = (string)$this->CI->Configuracion_general_model->get_valor('registration_captcha_action', 'signup');
            $dbHostnames = (string)$this->CI->Configuracion_general_model->get_valor('registration_captcha_hostnames', '');
        }

        $dbSecret = '';

        if ($dbSecretEncrypted !== '') {
            $this->CI->load->library('secret_crypto');
            $dbSecret = (string)$this->CI->secret_crypto->decrypt($dbSecretEncrypted);
        }

        $provider = $dbProvider !== '' ? $dbProvider : (string)($env['provider'] ?? '');
        $siteKey = $dbSiteKey !== '' ? $dbSiteKey : (string)($env['turnstile_site_key'] ?? '');
        $secret = $dbSecret !== '' ? $dbSecret : (string)($env['turnstile_secret'] ?? '');

        if ($dbActive !== '') {
            $active = $dbActive === '1';
        } else {
            $active = $provider !== '' && $siteKey !== '' && $secret !== '';
        }

        $action = strtolower(trim($dbAction !== '' ? $dbAction : 'signup'));
        if (!preg_match('/^[a-z0-9_-]{1,32}$/', $action)) {
            $action = 'signup';
        }

        $this->config['captcha'] = [
            'activo' => $active,
            'provider' => $provider,
            'turnstile_site_key' => $siteKey,
            'turnstile_secret' => $secret,
            'turnstile_action' => $action,
            'turnstile_hostnames' => $this->_captcha_hostnames($dbHostnames),
        ];
    }

    /**
     * Builds the deployment-specific hostname allowlist for Siteverify.
     * The base URL host is always included; localhost is only included when
     * the application is not running in production.
     *
     * @param  string $explicit Comma-separated hostnames.
     * @return array<int,string>
     */
    private function _captcha_hostnames($explicit)
    {
        $hosts        = [];
        $isProduction = defined('ENVIRONMENT') && ENVIRONMENT === 'production';

        foreach (preg_split('/[\s,]+/', strtolower(trim((string)$explicit))) as $host) {
            $host = $this->_normalize_hostname($host);
            if ($host === '') {
                continue;
            }
            if ($isProduction && in_array($host, ['localhost', '127.0.0.1', '::1'], TRUE)) {
                continue;
            }
            $hosts[$host] = TRUE;
        }

        $baseHost = $this->_normalize_hostname((string)parse_url((string)config_item('base_url'), PHP_URL_HOST));
        if ($baseHost !== '') {
            $isLocal = in_array($baseHost, ['localhost', '127.0.0.1', '::1'], TRUE);
            if (!$isLocal || !$isProduction) {
                $hosts[$baseHost] = TRUE;
            }
        }

        if (!$isProduction) {
            $hosts['localhost'] = TRUE;
            $hosts['127.0.0.1'] = TRUE;
        }

        return array_keys($hosts);
    }

    /**
     * @param  string $host
     * @return string
     */
    private function _normalize_hostname($host)
    {
        $host = strtolower(trim((string)$host));

        if ($host === '') {
            return '';
        }

        if (strpos($host, '://') !== FALSE) {
            $host = (string)parse_url($host, PHP_URL_HOST);
        }

        $host = preg_replace('/:\d+$/', '', $host);

        return is_string($host) ? rtrim($host, '.') : '';
    }

    /**
     * @param  array $input
     * @return array{ok:bool,reason:string,message:string}
     */
    public function evaluate(array $input)
    {
        $honeypotField = (string)($this->config['honeypot_field'] ?? 'website');
        $honeypot = isset($input[$honeypotField]) && is_scalar($input[$honeypotField])
            ? trim((string)$input[$honeypotField])
            : '';

        if ($honeypot !== '') {
            return $this->_fail('honeypot', 'We could not process this registration. Please try again later.');
        }

        $startedAt = (int)($input['started_at'] ?? 0);
        $minSeconds = max(0, (int)($this->config['min_seconds'] ?? 3));
        $maxSeconds = max($minSeconds, (int)($this->config['max_seconds'] ?? 3600));
        $elapsed = $startedAt > 0 ? (time() - $startedAt) : -1;

        if ($startedAt <= 0 || $elapsed < $minSeconds || $elapsed > $maxSeconds) {
            return $this->_fail('time_trap', 'We could not process this registration. Please refresh the form and try again.');
        }

        $contentError = $this->_check_content(
            (string)($input['name'] ?? ''),
            (string)($input['username'] ?? ''),
            (string)($input['email'] ?? '')
        );

        if ($contentError !== '') {
            return $this->_fail('content', $contentError);
        }

        $domain = $this->_domain((string)($input['email'] ?? ''));

        if ($domain === '' || $this->_is_disposable($domain)) {
            return $this->_fail('disposable_email', 'Please use a permanent email address. Temporary email domains are not accepted.');
        }

        $rateError = $this->_check_rate_limit(
            (string)($input['ip'] ?? ''),
            (string)($input['email'] ?? '')
        );

        if ($rateError !== '') {
            return $this->_fail('rate_limit', $rateError);
        }

        $captchaError = $this->_check_captcha(
            (string)($input['captcha_token'] ?? ''),
            (string)($input['ip'] ?? '')
        );

        if ($captchaError !== '') {
            return $this->_fail('captcha', $captchaError);
        }

        return ['ok' => TRUE, 'reason' => '', 'message' => ''];
    }

    /**
     * Records an attempt for rate limiting and future monitoring.
     *
     * @param  string $ip
     * @param  string $email
     * @param  string $result allowed|blocked|error
     * @param  string $reason
     * @param  string $userAgent
     * @return bool
     */
    public function record_attempt($ip, $email, $result, $reason = '', $userAgent = '')
    {
        if (!$this->CI->db->table_exists($this->table)) {
            return FALSE;
        }

        $ip = trim((string)$ip);
        $email = strtolower(trim((string)$email));
        $result = strtolower(trim((string)$result));

        if (!in_array($result, ['allowed', 'blocked', 'error'], TRUE)) {
            $result = 'error';
        }

        $reason = preg_replace('/[^a-z_]/', '', strtolower(trim((string)$reason)));

        return (bool)$this->CI->db->insert($this->table, [
            'rint_ip'           => $ip !== '' ? substr($ip, 0, 45) : 'unknown',
            'rint_email_hash'   => $email !== '' ? hash('sha256', $email) : NULL,
            'rint_email_domain' => $email !== '' ? substr($this->_domain($email), 0, 100) : NULL,
            'rint_result'       => $result,
            'rint_reason'       => substr((string)$reason, 0, 64),
            'rint_user_agent'   => substr(trim((string)$userAgent), 0, 255),
            'rint_created_at'   => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @return array{provider:string,site_key:string}
     */
    public function captcha_view_config()
    {
        $captcha = $this->config['captcha'] ?? [];
        $provider = strtolower(trim((string)($captcha['provider'] ?? '')));

        if (empty($captcha['activo']) || $provider !== 'turnstile') {
            return ['provider' => '', 'site_key' => '', 'action' => ''];
        }

        $siteKey = trim((string)($captcha['turnstile_site_key'] ?? ''));
        $secret  = trim((string)($captcha['turnstile_secret'] ?? ''));

        if ($siteKey === '' || $secret === '') {
            return ['provider' => '', 'site_key' => '', 'action' => ''];
        }

        return [
            'provider' => 'turnstile',
            'site_key' => $siteKey,
            'action'   => (string)($captcha['turnstile_action'] ?? 'signup'),
        ];
    }

    /**
     * @param  string $name
     * @param  string $username
     * @param  string $email
     * @return string
     */
    private function _check_content($name, $username, $email)
    {
        $name     = trim($name);
        $username = trim($username);
        $email    = strtolower(trim($email));

        foreach ([$name, $username] as $value) {
            if ($value === '') {
                continue;
            }

            if (!preg_match('//u', $value)) {
                return 'Please enter valid text.';
            }

            if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
                return 'Please enter valid text.';
            }

            if (preg_match('/(?:https?:\/\/|hxxps?:\/\/|www\.|t\.me\/|telegram\.me\/|wa\.me\/)/i', $value)) {
                return 'Please enter your real name without links.';
            }

            if (preg_match('/[\w.+-]+@[\w.-]+\.[a-z]{2,}/i', $value)) {
                return 'Please enter your real name without email addresses.';
            }

            if (preg_match('/\b[a-z0-9-]+\.(?:com|net|org|cc|io|me|ru|xyz|top|shop|site|online|app|link|click|live|pro|info|biz|ws|tv|co)\b/i', $value)) {
                return 'Please enter your real name without links.';
            }

            if (preg_match('/\*{2,}/', $value)) {
                return 'Please enter your real name without special characters.';
            }

            if (preg_match('/\b(?:or|and)\s+1\s*=\s*1\b|union\s+select|sleep\s*\(|benchmark\s*\(|information_schema/i', $value)) {
                return 'Please enter valid text.';
            }

            if (preg_match('/<script|javascript:|onerror\s*=|onload\s*=|onclick\s*=/i', $value)) {
                return 'Please enter valid text.';
            }

            if (preg_match('/\b(?:scam|casino|viagra|cialis|porn|xxx|gambling|betting|forex|carding|dumps|phishing|malware|ransomware)\b/i', $value)) {
                return 'Please enter your real name.';
            }

            $weakMatches = preg_match_all(
                '/\b(?:service|support|marketing|seo|backlink|bitcoin|crypto|telegram|whatsapp)\b/i',
                $value,
                $weak
            );

            if ($weakMatches >= 2) {
                return 'Please enter your real name.';
            }

            if ($weakMatches >= 1
                && (preg_match('/\d/', $value) || preg_match('/[^\p{L}\s\'\.\-]/u', $value) || mb_strlen($value, 'UTF-8') > 40)) {
                return 'Please enter your real name.';
            }
        }

        if ($name !== '') {
            if (!preg_match('/\p{L}/u', $name)) {
                return 'Please enter your real name.';
            }

            if (!preg_match('/^[\p{L}\p{M}\p{N}\s\'\.\,\-]+$/u', $name)) {
                return 'Please enter your real name without special characters.';
            }

            if (preg_match_all('/\d/', $name) >= 3) {
                return 'Please enter your real name without numbers.';
            }

            if (preg_match('/(.)\1{4,}/u', $name)) {
                return 'Please enter your real name.';
            }

            $words = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
            if (count($words) > 7) {
                return 'Please enter your real name.';
            }

            foreach ($words as $word) {
                if (mb_strlen($word, 'UTF-8') > 30) {
                    return 'Please enter your real name.';
                }
            }

            $hasLatin = preg_match('/[A-Za-z]/', $name) === 1;
            $hasCyrillic = preg_match('/\p{Cyrillic}/u', $name) === 1;

            if ($hasLatin && $hasCyrillic) {
                return 'Please enter your real name.';
            }
        }

        if ($username !== '') {
            if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
                return 'Please choose a valid username.';
            }

            if (!preg_match('/[A-Za-z]/', $username)) {
                return 'Please choose a valid username.';
            }

            $digits = preg_match_all('/\d/', $username);
            $length = strlen($username);

            if ($digits >= 3 && $length > 0 && ($digits / $length) >= 0.5 && !preg_match('/[aeiou]/i', $username)) {
                return 'Please choose a valid username.';
            }
        }

        $local = strstr($email, '@', TRUE);

        if ($local === FALSE || $local === '') {
            return 'Enter a valid email address.';
        }

        if (!preg_match('/^[A-Za-z0-9._+\-]{1,64}$/', $local) || !preg_match('/[A-Za-z]/', $local)) {
            return 'Enter a valid email address.';
        }

        return '';
    }

    /**
     * @param  string $ip
     * @param  string $email
     * @return string
     */
    private function _check_rate_limit($ip, $email)
    {
        if (!$this->CI->db->table_exists($this->table)) {
            return '';
        }

        $ip = trim($ip);
        $email = strtolower(trim($email));
        $hash = $email !== '' ? hash('sha256', $email) : '';
        $now = time();

        $count = function ($column, $value, $since, $result = 'allowed') {
            return (int)$this->CI
                ->db
                ->where($column, $value)
                ->where('rint_result', $result)
                ->where('rint_created_at >=', $since)
                ->count_all_results($this->table);
        };

        if ($ip !== '') {
            $blocked = $count('rint_ip', $ip, date('Y-m-d H:i:s', $now - 600), 'blocked');
            $maxBlocked = max(1, (int)($this->config['max_blocked_per_10min'] ?? 20));

            if ($blocked >= $maxBlocked) {
                return 'Too many registration attempts from this connection. Please try again later.';
            }

            $maxIpHour = max(1, (int)($this->config['max_per_ip_hour'] ?? 5));
            if ($count('rint_ip', $ip, date('Y-m-d H:i:s', $now - 3600)) >= $maxIpHour) {
                return 'The temporary registration limit for this connection has been reached. Please try again later.';
            }

            $maxIpDay = max(1, (int)($this->config['max_per_ip_day'] ?? 15));
            if ($count('rint_ip', $ip, date('Y-m-d H:i:s', $now - 86400)) >= $maxIpDay) {
                return 'The temporary registration limit for this connection has been reached. Please try again later.';
            }
        }

        if ($hash !== '') {
            $maxEmailDay = max(1, (int)($this->config['max_per_email_day'] ?? 1));
            if ($count('rint_email_hash', $hash, date('Y-m-d H:i:s', $now - 86400)) >= $maxEmailDay) {
                return 'A registration was already received for this email address. Please try again later.';
            }
        }

        return '';
    }

    /**
     * @param  string $token
     * @param  string $ip
     * @return string
     */
    protected function _check_captcha($token, $ip)
    {
        $captcha = $this->config['captcha'] ?? [];
        $provider = strtolower(trim((string)($captcha['provider'] ?? '')));

        if (empty($captcha['activo'])) {
            return '';
        }

        if ($provider !== 'turnstile') {
            log_message('error', 'Registration captcha: Turnstile is active but the provider is not supported.');
            return 'The security verification is temporarily unavailable. Please try again.';
        }

        $secret    = trim((string)($captcha['turnstile_secret'] ?? ''));
        $siteKey   = trim((string)($captcha['turnstile_site_key'] ?? ''));
        $hostnames = (array)($captcha['turnstile_hostnames'] ?? []);

        if ($secret === '' || $siteKey === '' || empty($hostnames)) {
            log_message('error', 'Registration captcha: Turnstile is active but its credentials or hostnames are incomplete.');
            return 'The security verification is temporarily unavailable. Please try again.';
        }

        $token = trim((string)$token);

        if ($token === '' || strlen($token) > 2048) {
            return 'Please complete the security verification.';
        }

        $payload = [
            'secret'   => $secret,
            'response' => $token,
        ];

        if (trim((string)$ip) !== '') {
            $payload['remoteip'] = trim((string)$ip);
        }

        $body = http_build_query($payload);
        $url  = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
        $response = FALSE;

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => TRUE,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_RETURNTRANSFER => TRUE,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_SSL_VERIFYPEER => TRUE,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);

            $caBundle = $this->_ca_bundle();
            if ($caBundle !== '') {
                curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
            }

            $response = curl_exec($ch);
            $curlError = curl_errno($ch);

            if (PHP_VERSION_ID < 80000) {
                curl_close($ch);
            }

            if ($response === FALSE || $curlError !== 0) {
                $response = $this->_stream_post($url, $body);
            }
        } else {
            $response = $this->_stream_post($url, $body);
        }

        if ($response === FALSE) {
            log_message('error', 'Registration captcha: the verification service is unavailable.');
            return 'The security verification is temporarily unavailable. Please try again.';
        }

        $decoded = json_decode((string)$response, TRUE);

        if (!is_array($decoded)) {
            log_message('error', 'Registration captcha: the verification service returned an invalid response.');
            return 'The security verification is temporarily unavailable. Please try again.';
        }

        return $this->_evaluate_captcha_response($decoded);
    }

    /**
     * Validates the canonical Siteverify result: success, expected action and
     * an approved frontend hostname.
     *
     * @param  array $decoded
     * @return string Error message or an empty string.
     */
    private function _evaluate_captcha_response(array $decoded)
    {
        $captcha        = $this->config['captcha'] ?? [];
        $expectedAction = strtolower(trim((string)($captcha['turnstile_action'] ?? 'signup')));
        $hostnames      = [];

        foreach ((array)($captcha['turnstile_hostnames'] ?? []) as $hostname) {
            $normalized = $this->_normalize_hostname((string)$hostname);
            if ($normalized !== '') {
                $hostnames[] = $normalized;
            }
        }

        $resultAction = strtolower(trim((string)($decoded['action'] ?? '')));
        $resultHost   = $this->_normalize_hostname((string)($decoded['hostname'] ?? ''));
        $errorCodes   = array_slice(array_values(array_filter(
            (array)($decoded['error-codes'] ?? []),
            'is_scalar'
        )), 0, 5);

        $context = [
            'success'     => !empty($decoded['success']),
            'error_codes' => $errorCodes,
            'action'      => $resultAction,
            'hostname'    => $resultHost,
        ];

        if (empty($decoded['success'])) {
            log_message('error', 'Registration captcha rejected: ' . json_encode($context));
            return 'Please complete the security verification and try again.';
        }

        if ($expectedAction === ''
            || $resultAction !== $expectedAction
            || $resultHost === ''
            || !in_array($resultHost, $hostnames, TRUE)) {
            log_message('error', 'Registration captcha rejected: action or hostname mismatch ' . json_encode($context));
            return 'Please complete the security verification and try again.';
        }

        return '';
    }

    /**
     * @param  string $email
     * @return string
     */
    private function _domain($email)
    {
        $email = strtolower(trim((string)$email));
        $pos = strrpos($email, '@');

        if ($pos === FALSE) {
            return '';
        }

        return trim(substr($email, $pos + 1), ". \t\n\r\0\x0B");
    }

    /**
     * @param  string $domain
     * @return bool
     */
    private function _is_disposable($domain)
    {
        $domain = strtolower(trim((string)$domain));
        $blocked = (array)($this->config['disposable_domains'] ?? []);

        foreach ($blocked as $candidate) {
            $candidate = strtolower(trim((string)$candidate));

            if ($candidate === '') {
                continue;
            }

            if ($domain === $candidate) {
                return TRUE;
            }

            $suffix = '.' . $candidate;
            if (strlen($domain) > strlen($suffix) && substr($domain, -strlen($suffix)) === $suffix) {
                return TRUE;
            }
        }

        return FALSE;
    }

    /**
     * @param  string $url
     * @param  string $body
     * @return string|false
     */
    private function _stream_post($url, $body)
    {
        $context = stream_context_create([
            'http' => [
                'method'  => 'POST',
                'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => $body,
                'timeout' => 5,
            ],
        ]);

        return @file_get_contents($url, FALSE, $context);
    }

    /**
     * @return string
     */
    private function _ca_bundle()
    {
        static $bundle = NULL;

        if ($bundle !== NULL) {
            return $bundle;
        }

        $xampp = dirname(FCPATH, 2);
        $candidates = [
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

        foreach ($candidates as $candidate) {
            $candidate = trim((string)$candidate);

            if ($candidate !== '' && is_file($candidate)) {
                $bundle = $candidate;
                return $bundle;
            }
        }

        $bundle = '';
        return $bundle;
    }

    /**
     * @param  string $reason
     * @param  string $message
     * @return array
     */
    private function _fail($reason, $message)
    {
        return ['ok' => FALSE, 'reason' => (string)$reason, 'message' => (string)$message];
    }
}
