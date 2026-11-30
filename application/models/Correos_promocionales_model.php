<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Correos_promocionales_model extends CI_Model
{
    const MAX_ATTEMPTS = 3;
    const DEFAULT_BATCH_SIZE = 20;
    const DEFAULT_DELAY_SECONDS = 2;
    const DEFAULT_MAX_PER_MINUTE = 20;

    private $tabla = 'cab_correos_promocionales';
    private $tabla_destinatarios = 'cab_correos_promocionales_destinatarios';
    private $tabla_grupos = 'cab_correo_grupos';
    private $tabla_grupos_usuarios = 'det_correo_grupos_usuarios';

    private function _collation_sql()
    {
        $charset = (string) $this->db->char_set;
        $collation = (string) $this->db->dbcollat;

        if (strcasecmp($charset, 'utf8mb4') !== 0) {
            $charset = 'utf8mb4';
        }
        if (!preg_match('/^[a-z0-9_]+$/i', $collation) || strpos($collation, 'utf8mb4_') !== 0) {
            $collation = 'utf8mb4_general_ci';
        }

        return 'DEFAULT CHARSET=' . $charset . ' COLLATE=' . $collation;
    }

    public function tablas_existen()
    {
        return $this->db->table_exists($this->tabla) && $this->db->table_exists($this->tabla_destinatarios);
    }

    public function asegurar_tablas_grupos()
    {
        $collation_sql = $this->_collation_sql();

        if (!$this->db->table_exists($this->tabla_grupos)) {
            $this->db->query("CREATE TABLE IF NOT EXISTS `cab_correo_grupos` (
              `cgr_id` int(11) NOT NULL AUTO_INCREMENT,
              `cgr_nombre` varchar(100) NOT NULL,
              `cgr_descripcion` varchar(255) DEFAULT NULL,
              `cgr_color` varchar(20) NOT NULL DEFAULT 'primary',
              `cgr_status` tinyint(1) NOT NULL DEFAULT 1,
              `cgr_eliminado` tinyint(1) NOT NULL DEFAULT 0,
              `cgr_created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `cgr_updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`cgr_id`)
            ) ENGINE=InnoDB {$collation_sql};");
        }

        if (!$this->db->table_exists($this->tabla_grupos_usuarios)) {
            $this->db->query("CREATE TABLE IF NOT EXISTS `det_correo_grupos_usuarios` (
              `dgu_id` int(11) NOT NULL AUTO_INCREMENT,
              `dgu_grupo_id` int(11) NOT NULL,
              `dgu_usuario_id` varchar(50) NOT NULL,
              `dgu_created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`dgu_id`),
              UNIQUE KEY `uk_grupo_usuario` (`dgu_grupo_id`, `dgu_usuario_id`),
              KEY `idx_grupo_id` (`dgu_grupo_id`),
              KEY `idx_usuario_id` (`dgu_usuario_id`)
            ) ENGINE=InnoDB {$collation_sql};");
        } else {
            // Asegurar que dgu_usuario_id sea VARCHAR(50) para IDs con ceros a la izquierda tipo "000001"
            $campo = $this->db->query("SHOW COLUMNS FROM `det_correo_grupos_usuarios` LIKE 'dgu_usuario_id'")->row_array();
            if ($campo && stripos($campo['Type'], 'varchar') === FALSE) {
                $this->db->query("ALTER TABLE `det_correo_grupos_usuarios` MODIFY COLUMN `dgu_usuario_id` VARCHAR(50) NOT NULL;");
            }
        }
    }

    public function get_grupos()
    {
        $this->asegurar_tablas_grupos();
        if (!$this->db->table_exists($this->tabla_grupos)) {
            return [];
        }

        return $this->db
            ->select('g.cgr_id, g.cgr_nombre, g.cgr_descripcion, g.cgr_color, g.cgr_status, COUNT(d.dgu_usuario_id) AS total_usuarios')
            ->from($this->tabla_grupos . ' g')
            ->join($this->tabla_grupos_usuarios . ' d', 'd.dgu_grupo_id = g.cgr_id', 'left')
            ->where('g.cgr_eliminado', 0)
            ->group_by('g.cgr_id')
            ->order_by('g.cgr_nombre', 'ASC')
            ->get()
            ->result_array();
    }

    public function get_grupo($id)
    {
        $this->asegurar_tablas_grupos();
        $grupo = $this->db
            ->where('cgr_id', (int)$id)
            ->where('cgr_eliminado', 0)
            ->get($this->tabla_grupos)
            ->row_array();

        if (!$grupo) {
            return NULL;
        }

        $rows = $this->db
            ->select('dgu_usuario_id')
            ->where('dgu_grupo_id', (int)$id)
            ->get($this->tabla_grupos_usuarios)
            ->result_array();

        $grupo['usuarios_ids'] = array_values(array_map('strval', array_column($rows, 'dgu_usuario_id')));
        return $grupo;
    }

    public function get_grupo_usuarios_ids($grupo_id)
    {
        $this->asegurar_tablas_grupos();
        $rows = $this->db
            ->select('dgu_usuario_id')
            ->where('dgu_grupo_id', (int)$grupo_id)
            ->get($this->tabla_grupos_usuarios)
            ->result_array();

        return array_values(array_map('strval', array_column($rows, 'dgu_usuario_id')));
    }

    public function guardar_grupo(array $data, array $usuarios_ids = [], $id = 0)
    {
        $this->asegurar_tablas_grupos();
        $id = (int)$id;
        $this->db->trans_start();

        if ($id > 0) {
            $data['cgr_updated_at'] = date('Y-m-d H:i:s');
            $this->db->where('cgr_id', $id)->update($this->tabla_grupos, $data);
            $grupo_id = $id;
            $this->db->where('dgu_grupo_id', $grupo_id)->delete($this->tabla_grupos_usuarios);
        } else {
            $data['cgr_created_at'] = date('Y-m-d H:i:s');
            $data['cgr_updated_at'] = date('Y-m-d H:i:s');
            $this->db->insert($this->tabla_grupos, $data);
            $grupo_id = (int)$this->db->insert_id();
        }

        if ($grupo_id > 0 && !empty($usuarios_ids)) {
            $batch = [];
            $now = date('Y-m-d H:i:s');
            foreach (array_unique($usuarios_ids) as $uid) {
                $uid = trim((string)$uid);
                if ($uid !== '') {
                    $batch[] = [
                        'dgu_grupo_id'   => $grupo_id,
                        'dgu_usuario_id' => $uid,
                        'dgu_created_at' => $now,
                    ];
                }
            }
            if (!empty($batch)) {
                $this->db->insert_batch($this->tabla_grupos_usuarios, $batch);
            }
        }

        $this->db->trans_complete();
        return $this->db->trans_status() ? $grupo_id : 0;
    }

    public function eliminar_grupo($id)
    {
        $this->asegurar_tablas_grupos();
        return $this->db
            ->where('cgr_id', (int)$id)
            ->update($this->tabla_grupos, [
                'cgr_eliminado'  => 1,
                'cgr_updated_at' => date('Y-m-d H:i:s'),
            ]);
    }

    public function crear_campana(array $data)
    {
        $data['cpr_created_at'] = date('Y-m-d H:i:s');
        $data['cpr_updated_at'] = date('Y-m-d H:i:s');

        if ($this->db->insert($this->tabla, $data)) {
            return (int)$this->db->insert_id();
        }

        return 0;
    }

    public function crear_campana_con_destinatarios(array $data, array $destinatarios)
    {
        if (empty($destinatarios)) {
            return 0;
        }

        $validos = [];

        foreach ($destinatarios as $destinatario) {
            $correo = trim((string)($destinatario['usu_correo'] ?? ''));

            if ($correo !== '' && filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                $validos[] = $destinatario;
            }
        }

        if (empty($validos)) {
            return 0;
        }

        $destinatarios = $validos;
        $data['cpr_total_destinatarios'] = count($destinatarios);

        $this->db->trans_start();

        $campana_id = $this->crear_campana($data);

        if ($campana_id <= 0) {
            $this->db->trans_rollback();
            return 0;
        }

        foreach (array_chunk($destinatarios, 500) as $chunk) {
            $batch = [];

            foreach ($chunk as $destinatario) {
                $correo = trim((string)($destinatario['usu_correo'] ?? ''));

                if ($correo === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }

                $batch[] = [
                    'cpd_promocion_id' => $campana_id,
                    'cpd_usuario_id'   => (string)($destinatario['usu_id'] ?? ''),
                    'cpd_usuario'      => (string)($destinatario['usu_usuario'] ?? ''),
                    'cpd_nombre'       => (string)($destinatario['usu_nombre'] ?? ''),
                    'cpd_correo'       => $correo,
                    'cpd_estado'       => 'pendiente',
                    'cpd_attempts'     => 0,
                ];
            }

            if (!empty($batch) && !$this->db->insert_batch($this->tabla_destinatarios, $batch)) {
                $this->db->trans_rollback();
                return 0;
            }
        }

        $this->db->trans_complete();

        return $this->db->trans_status() ? $campana_id : 0;
    }

    public function get_campana($campana_id)
    {
        return $this->db
            ->where('cpr_id', (int)$campana_id)
            ->get($this->tabla)
            ->row_array();
    }

    /**
     * Returns the oldest campaign with queued work.
     *
     * @return array|null
     */
    public function get_campana_para_worker()
    {
        return $this->db
            ->where_in('cpr_estado', ['en_cola', 'procesando'])
            ->order_by('cpr_last_run_at', 'ASC')
            ->order_by('cpr_id', 'ASC')
            ->limit(1)
            ->get($this->tabla)
            ->row_array();
    }

    /**
     * Releases recipients left in "enviando" by a crashed worker.
     *
     * @param  int $minutes
     * @return int
     */
    public function recuperar_bloqueados($minutes = 15)
    {
        $minutes = max(1, min(120, (int)$minutes));

        $this->db
            ->where('cpd_estado', 'enviando')
            ->where('cpd_locked_at <', date('Y-m-d H:i:s', time() - ($minutes * 60)))
            ->update($this->tabla_destinatarios, [
                'cpd_estado'      => 'pendiente',
                'cpd_locked_at'   => NULL,
                'cpd_claim_token' => NULL,
                'cpd_error'       => 'Reintentado después de una interrupción del worker.',
            ]);

        return (int)$this->db->affected_rows();
    }

    /**
     * Atomically claims a small batch of recipients.
     *
     * @param  int $campana_id
     * @param  int $limit
     * @return array
     */
    public function reclamar_lote($campana_id, $limit = 20)
    {
        $campana_id = (int)$campana_id;
        $limit      = max(1, min(500, (int)$limit));

        if ($campana_id <= 0) {
            return [];
        }

        $this->db->trans_start();

        $claim_token = bin2hex(random_bytes(16));

        $rows = $this->db->query(
            "SELECT cpd_id, cpd_promocion_id, cpd_usuario_id, cpd_usuario,
                    cpd_nombre, cpd_correo, cpd_attempts
             FROM {$this->tabla_destinatarios}
             WHERE cpd_promocion_id = ?
               AND (
                   cpd_estado = 'pendiente'
                   OR (cpd_estado = 'fallido'
                       AND cpd_attempts < ?
                       AND (cpd_next_attempt_at IS NULL OR cpd_next_attempt_at <= NOW()))
               )
               AND (cpd_next_attempt_at IS NULL OR cpd_next_attempt_at <= NOW())
             ORDER BY cpd_id ASC
             LIMIT ? FOR UPDATE",
            [$campana_id, self::MAX_ATTEMPTS, $limit]
        )->result_array();

        if (empty($rows)) {
            $this->db->trans_complete();
            return [];
        }

        $ids = array_map(static function ($row) {
            return (int)$row['cpd_id'];
        }, $rows);

        $this->db
            ->where_in('cpd_id', $ids)
            ->where_in('cpd_estado', ['pendiente', 'fallido'])
            ->update($this->tabla_destinatarios, [
                'cpd_estado'      => 'enviando',
                'cpd_locked_at'   => date('Y-m-d H:i:s'),
                'cpd_claim_token' => $claim_token,
                'cpd_error'       => NULL,
            ]);

        $claimed = $this->db->affected_rows() === count($rows);

        if ($claimed) {
            foreach ($rows as &$row) {
                $row['cpd_claim_token'] = $claim_token;
            }
            unset($row);
        }

        if (!$claimed) {
            $this->db->trans_rollback();
            return [];
        }

        $this->db->trans_complete();

        return $this->db->trans_status() ? $rows : [];
    }

    public function marcar_enviado($cpd_id, $attempts, $message_id = '', $claim_token = '')
    {
        if ((string)$claim_token === '') {
            return FALSE;
        }

        $this->db
            ->where('cpd_id', (int)$cpd_id)
            ->where('cpd_estado', 'enviando')
            ->where('cpd_claim_token', (string)$claim_token);

        $ok = $this->db->update($this->tabla_destinatarios, [
            'cpd_estado'          => 'enviado',
            'cpd_attempts'        => max(1, (int)$attempts),
            'cpd_locked_at'       => NULL,
            'cpd_claim_token'     => NULL,
            'cpd_next_attempt_at' => NULL,
            'cpd_message_id'      => mb_substr((string)$message_id, 0, 255),
            'cpd_sent_at'         => date('Y-m-d H:i:s'),
            'cpd_error'           => NULL,
        ]);

        return $ok && $this->db->affected_rows() === 1;
    }

    public function marcar_fallido($cpd_id, $attempts, $error, $next_attempt_at = NULL, $claim_token = '')
    {
        if ((string)$claim_token === '') {
            return FALSE;
        }

        $this->db
            ->where('cpd_id', (int)$cpd_id)
            ->where('cpd_estado', 'enviando')
            ->where('cpd_claim_token', (string)$claim_token);

        $ok = $this->db->update($this->tabla_destinatarios, [
            'cpd_estado'          => 'fallido',
            'cpd_attempts'        => max(1, (int)$attempts),
            'cpd_locked_at'       => NULL,
            'cpd_claim_token'     => NULL,
            'cpd_next_attempt_at' => $next_attempt_at,
            'cpd_sent_at'         => NULL,
            'cpd_error'           => mb_substr(trim(strip_tags((string)$error)), 0, 1000),
        ]);

        return $ok && $this->db->affected_rows() === 1;
    }

    /**
     * @param  int $campana_id
     * @return array{total:int,enviados:int,fallidos:int,pendientes:int}
     */
    public function get_estadisticas($campana_id)
    {
        $row = $this->db->query(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(cpd_estado = 'enviado'), 0) AS enviados,
                    COALESCE(SUM(cpd_estado = 'fallido' AND cpd_attempts >= ?), 0) AS fallidos,
                    COALESCE(SUM(
                        cpd_estado IN ('pendiente', 'enviando')
                        OR (cpd_estado = 'fallido' AND cpd_attempts < ?)
                    ), 0) AS pendientes
             FROM {$this->tabla_destinatarios}
             WHERE cpd_promocion_id = ?",
            [self::MAX_ATTEMPTS, self::MAX_ATTEMPTS, (int)$campana_id]
        )->row_array();

        return [
            'total'      => (int)($row['total'] ?? 0),
            'enviados'   => (int)($row['enviados'] ?? 0),
            'fallidos'   => (int)($row['fallidos'] ?? 0),
            'pendientes' => (int)($row['pendientes'] ?? 0),
        ];
    }

    public function actualizar_estado_campana($campana_id, array $stats, $estado, $completed = FALSE)
    {
        $data = [
            'cpr_total_enviados' => (int)($stats['enviados'] ?? 0),
            'cpr_total_fallidos' => (int)($stats['fallidos'] ?? 0),
            'cpr_estado'         => (string)$estado,
            'cpr_last_run_at'    => date('Y-m-d H:i:s'),
            'cpr_updated_at'     => date('Y-m-d H:i:s'),
        ];

        if ($completed) {
            $data['cpr_completed_at'] = date('Y-m-d H:i:s');
        }

        return $this->db
            ->where('cpr_id', (int)$campana_id)
            ->update($this->tabla, $data);
    }

    public function pausar_campana($campana_id)
    {
        return $this->db
            ->where('cpr_id', (int)$campana_id)
            ->where_in('cpr_estado', ['en_cola', 'procesando'])
            ->update($this->tabla, [
                'cpr_estado'     => 'pausado',
                'cpr_updated_at' => date('Y-m-d H:i:s'),
            ]);
    }

    public function reanudar_campana($campana_id)
    {
        return $this->db
            ->where('cpr_id', (int)$campana_id)
            ->where('cpr_estado', 'pausado')
            ->update($this->tabla, [
                'cpr_estado'     => 'en_cola',
                'cpr_updated_at' => date('Y-m-d H:i:s'),
            ]);
    }

    public function registrar_bitacora($accion, $detalle)
    {
        if (!$this->db->table_exists('cab_bitacora')) {
            return FALSE;
        }

        return (bool)$this->db->insert('cab_bitacora', [
            'bit_usuario'   => 'sistema',
            'bit_date'      => date('Y-m-d H:i:s'),
            'bit_accion'    => (string)$accion,
            'bit_detalles'  => mb_substr((string)$detalle, 0, 255),
            'bit_navegador' => 'CLI',
            'bit_ip'        => '127.0.0.1',
        ]);
    }


    public function registrar_destinatario(array $data)
    {
        $data['cpd_created_at'] = date('Y-m-d H:i:s');
        return $this->db->insert($this->tabla_destinatarios, $data);
    }

    public function actualizar_resumen($campana_id, $enviados, $fallidos, $estado)
    {
        return $this->db
            ->where('cpr_id', (int)$campana_id)
            ->update($this->tabla, [
                'cpr_total_enviados' => (int)$enviados,
                'cpr_total_fallidos' => (int)$fallidos,
                'cpr_estado' => (string)$estado,
                'cpr_updated_at' => date('Y-m-d H:i:s'),
            ]);
    }

    public function get_historial($limit = 10)
    {
        return $this->db
            ->select('cpr_id, cpr_asunto, cpr_template, cpr_from_email, cpr_from_name, cpr_batch_size, cpr_delay_seconds, cpr_max_per_minute, cpr_total_destinatarios, cpr_total_enviados, cpr_total_fallidos, cpr_estado, cpr_last_run_at, cpr_completed_at, cpr_usuario, cpr_created_at')
            ->from($this->tabla)
            ->order_by('cpr_id', 'DESC')
            ->limit((int)$limit)
            ->get()
            ->result_array();
    }
}