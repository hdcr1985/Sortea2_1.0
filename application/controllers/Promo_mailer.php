<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Promo_mailer
 *
 * CLI-only worker for promotional email campaigns.
 *
 * Usage:
 *   php index.php promo_mailer process
 *   php index.php promo_mailer process 1   (dry-run)
 *
 * The worker processes one small batch per invocation. Schedule it every
 * minute; the campaign's batch size, per-email delay and per-minute cap are
 * stored in cab_correos_promocionales.
 */
class Promo_mailer extends CI_Controller
{
    private $theme_settings = [];
    private $app_name = 'Sistema';

    public function __construct()
    {
        parent::__construct();

        if (PHP_SAPI !== 'cli' || !is_cli()) {
            show_404();
            return;
        }

        $this->load->model('Correos_promocionales_model');
        $this->load->model('Configuracion_correos_model');
        $this->load->model('Configuracion_tema_model');

        $this->theme_settings = $this->Configuracion_tema_model->get_settings();
        $this->app_name = (string)($this->theme_settings['project_name'] ?? 'Sistema');
    }

    /**
     * @param string $dry_run
     * @return void
     */
    public function process($dry_run = '0')
    {
        $dry_run = in_array(strtolower(trim((string)$dry_run)), ['1', 'true', 'yes', 'dry-run'], TRUE);

        $lock = $this->_acquire_lock();

        if ($lock === NULL) {
            echo "Promo mailer could not acquire its lock (already running or cache not writable).\n";
            exit(1);
        }

        try {
            if (!$dry_run) {
                $recovered = $this->Correos_promocionales_model->recuperar_bloqueados(15);
                if ($recovered > 0) {
                    echo 'Recovered ' . $recovered . " interrupted recipient(s).\n";
                }
            }

            $campaign = $this->Correos_promocionales_model->get_campana_para_worker();

            if (empty($campaign)) {
                echo "No promotional campaign is waiting in the queue.\n";
                return;
            }

            $campaign_id = (int)$campaign['cpr_id'];
            $batch_size  = max(1, min(500, (int)($campaign['cpr_batch_size'] ?? 20)));
            $delay       = max(0, min(60, (int)($campaign['cpr_delay_seconds'] ?? 2)));
            $max_minute  = max(1, min(500, (int)($campaign['cpr_max_per_minute'] ?? 20)));
            $limit       = min($batch_size, $max_minute);

            // Keep a single run below roughly one minute so the next
            // scheduled invocation does not overlap the same worker lock.
            if ($delay > 0) {
                $limit = min($limit, max(1, (int)floor(55 / $delay)));
            }

            if ($dry_run) {
                $stats = $this->Correos_promocionales_model->get_estadisticas($campaign_id);
                echo 'DRY-RUN campaign #' . $campaign_id . ' | pending: ' . $stats['pendientes']
                    . ' | next batch limit: ' . $limit . ' | delay: ' . $delay . "s\n";
                return;
            }

            $mail_settings = $this->Configuracion_correos_model->get_settings();
            $email_config  = (array)($mail_settings['ci_email_config']['config'] ?? []);

            if (empty($mail_settings['ci_email_config']['enabled'])) {
                echo "Outgoing email is disabled. Campaign remains queued.\n";
                exit(1);
            }

            if (empty($email_config)) {
                echo "Email configuration is incomplete. Campaign remains queued.\n";
                exit(1);
            }

            $batch = $this->Correos_promocionales_model->reclamar_lote($campaign_id, $limit);

            if (empty($batch)) {
                $stats = $this->Correos_promocionales_model->get_estadisticas($campaign_id);
                $state = $stats['pendientes'] > 0 ? 'procesando' : $this->_estado_final($stats);
                $this->Correos_promocionales_model->actualizar_estado_campana(
                    $campaign_id,
                    $stats,
                    $state,
                    $stats['pendientes'] === 0
                );

                echo 'Campaign #' . $campaign_id . ' has no recipients ready in this run. State: ' . $state . ".\n";
                return;
            }

            $this->load->library('email');
            $sent = 0;
            $failed = 0;

            foreach ($batch as $index => $recipient) {
                $cpd_id      = (int)$recipient['cpd_id'];
                $attempt     = (int)($recipient['cpd_attempts'] ?? 0) + 1;
                $claim_token = (string)($recipient['cpd_claim_token'] ?? '');
                $ok          = FALSE;
                $error       = '';

                try {
                    $html = $this->Configuracion_correos_model->render_template(
                        (string)$campaign['cpr_template'],
                        $this->_build_view_data($campaign, $recipient),
                        TRUE
                    );

                    if (trim($html) === '') {
                        throw new RuntimeException('The promotional template rendered empty.');
                    }

                    $this->email->clear(TRUE);
                    $this->email->initialize($email_config);
                    $this->email->from((string)$campaign['cpr_from_email'], (string)$campaign['cpr_from_name']);

                    if (trim((string)$campaign['cpr_reply_to']) !== '') {
                        $this->email->reply_to((string)$campaign['cpr_reply_to'], (string)$campaign['cpr_from_name']);
                    }

                    $this->email->to((string)$recipient['cpd_correo']);
                    $this->email->subject((string)$campaign['cpr_asunto']);
                    $this->email->message($html);
                    $ok = (bool)$this->email->send(FALSE);
                } catch (Throwable $e) {
                    $ok    = FALSE;
                    $error = $e->getMessage();
                }

                if ($ok) {
                    $sent++;
                    $this->Correos_promocionales_model->marcar_enviado(
                        $cpd_id,
                        $attempt,
                        'promo-' . $campaign_id . '-' . $cpd_id,
                        $claim_token
                    );
                } else {
                    $failed++;
                    if ($error === '') {
                        $error = trim(strip_tags((string)$this->email->print_debugger(['headers'])));
                    }

                    $next_attempt = $attempt < Correos_promocionales_model::MAX_ATTEMPTS
                        ? date('Y-m-d H:i:s', time() + (300 * $attempt))
                        : NULL;

                    $this->Correos_promocionales_model->marcar_fallido(
                        $cpd_id,
                        $attempt,
                        $error,
                        $next_attempt,
                        $claim_token
                    );
                }

                if ($delay > 0 && $index < count($batch) - 1) {
                    sleep($delay);
                }
            }

            $stats = $this->Correos_promocionales_model->get_estadisticas($campaign_id);
            $final = $stats['pendientes'] === 0;
            $state = $final ? $this->_estado_final($stats) : 'procesando';

            $this->Correos_promocionales_model->actualizar_estado_campana($campaign_id, $stats, $state, $final);
            $this->Correos_promocionales_model->registrar_bitacora(
                'CORREO_PROMOCIONAL_PROCESAR',
                'Campaña ' . $campaign_id . ' | lote: ' . count($batch)
                . ' | enviados: ' . $sent . ' | fallidos: ' . $failed
                . ' | pendientes: ' . $stats['pendientes'] . ' | estado: ' . $state . '.'
            );

            echo 'Campaign #' . $campaign_id . ' processed: '
                . count($batch) . ' recipient(s), sent: ' . $sent
                . ', failed: ' . $failed . ', state: ' . $state . ".\n";
        } catch (Throwable $e) {
            log_message('error', 'Promo mailer failed: ' . $e->getMessage());
            echo "Promo mailer error. Check application/logs.\n";
            exit(1);
        } finally {
            $this->_release_lock($lock);
        }
    }

    /**
     * @param  array $stats
     * @return string
     */
    private function _estado_final(array $stats)
    {
        if ((int)$stats['fallidos'] === 0) {
            return 'enviado';
        }

        return (int)$stats['enviados'] > 0 ? 'parcial' : 'fallido';
    }

    /**
     * @param  array $campaign
     * @param  array $recipient
     * @return array
     */
    private function _build_view_data(array $campaign, array $recipient)
    {
        $logo_url = !empty($this->theme_settings['login_logo_url'])
            ? (string)$this->theme_settings['login_logo_url']
            : base_url('assets/media/logos/default-dark.svg');

        return [
            'email_subject'    => (string)$campaign['cpr_asunto'],
            'email_title'      => (string)$campaign['cpr_asunto'],
            'email_preheader'  => (string)$campaign['cpr_asunto'],
            'email_heading'    => (string)$campaign['cpr_asunto'],
            'email_logo_url'   => $logo_url,
            'email_body_html'  => (string)$campaign['cpr_body_html'],
            'email_footer'     => (string)($this->theme_settings['footer_text'] ?? 'Todos los derechos reservados.'),
            'promo_from_name'  => (string)$campaign['cpr_from_name'],
            'promo_from_email' => (string)$campaign['cpr_from_email'],
            'promo_reply_to'   => (string)$campaign['cpr_reply_to'],
            'recipient_name'   => (string)($recipient['cpd_nombre'] ?? 'Usuario'),
            'recipient_email'  => (string)($recipient['cpd_correo'] ?? ''),
            'nombre'           => (string)($recipient['cpd_nombre'] ?? 'Usuario'),
            'correo'           => (string)($recipient['cpd_correo'] ?? ''),
            'app_name'         => $this->app_name,
        ];
    }

    /**
     * @return resource|null
     */
    private function _acquire_lock()
    {
        $path   = APPPATH . 'cache' . DIRECTORY_SEPARATOR . 'promo_mailer.lock';
        $handle = @fopen($path, 'c');

        if (!$handle) {
            return NULL;
        }

        if (!@flock($handle, LOCK_EX | LOCK_NB)) {
            @fclose($handle);
            return NULL;
        }

        return $handle;
    }

    /**
     * @param  resource $handle
     * @return void
     */
    private function _release_lock($handle)
    {
        if (is_resource($handle)) {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }
}
