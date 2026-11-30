<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Push_icons
 *
 * Catálogo de iconos para el encabezado de las notificaciones. El usuario puede
 * elegir un icono desde el dashboard o enviarlo por la API como clave del
 * catálogo o como emoji.
 */
class Push_icons
{
    private $catalog = [
        'bell'      => ['icon' => '🔔', 'label' => 'Campana'],
        'info'      => ['icon' => 'ℹ️', 'label' => 'Información'],
        'success'   => ['icon' => '✅', 'label' => 'Éxito'],
        'warning'   => ['icon' => '⚠️', 'label' => 'Advertencia'],
        'danger'    => ['icon' => '❌', 'label' => 'Peligro'],
        'alert'     => ['icon' => '🚨', 'label' => 'Alerta'],
        'fire'      => ['icon' => '🔥', 'label' => 'Fuego'],
        'rocket'    => ['icon' => '🚀', 'label' => 'Cohete'],
        'megaphone' => ['icon' => '📢', 'label' => 'Megáfono'],
        'gift'      => ['icon' => '🎁', 'label' => 'Regalo'],
        'cart'      => ['icon' => '🛒', 'label' => 'Carrito'],
        'money'     => ['icon' => '💰', 'label' => 'Dinero'],
        'card'      => ['icon' => '💳', 'label' => 'Tarjeta'],
        'message'   => ['icon' => '💬', 'label' => 'Mensaje'],
        'calendar'  => ['icon' => '📅', 'label' => 'Calendario'],
        'pin'       => ['icon' => '📍', 'label' => 'Ubicación'],
        'star'      => ['icon' => '⭐', 'label' => 'Estrella'],
        'heart'     => ['icon' => '❤️', 'label' => 'Corazón'],
        'globe'     => ['icon' => '🌐', 'label' => 'Globo'],
        'lock'      => ['icon' => '🔒', 'label' => 'Candado'],
        'package'   => ['icon' => '📦', 'label' => 'Paquete'],
        'user'      => ['icon' => '👤', 'label' => 'Usuario'],
        'chart'     => ['icon' => '📊', 'label' => 'Gráfico'],
        'clock'     => ['icon' => '⏰', 'label' => 'Reloj'],
        'bolt'      => ['icon' => '⚡', 'label' => 'Rayo'],
        'check'     => ['icon' => '✔️', 'label' => 'Check'],
    ];

    public function catalog()
    {
        return $this->catalog;
    }

    public function default_icon()
    {
        return '🔔';
    }

    /**
     * Acepta una clave del catálogo o un emoji/símbolo corto.
     */
    public function resolve($input)
    {
        $input = trim((string)$input);

        if ($input === '') {
            return '';
        }

        $key = strtolower($input);

        if (isset($this->catalog[$key])) {
            return $this->catalog[$key]['icon'];
        }

        if (mb_strlen($input) > 8) {
            return '';
        }

        if (preg_match('/[\x00-\x1F\x7F<>]/u', $input)) {
            return '';
        }

        // Evita texto normal: solo símbolos/emoji, no letras ni números.
        if (preg_match('/[\p{L}\p{N}]/u', $input)) {
            return '';
        }

        return $input;
    }
}
