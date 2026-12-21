<?php
if (!defined('ABSPATH')) exit;

class QV_Default_Values {

    public function __construct() {
        /* Prioridad 20: corre después de QV_Admin::save_viaje (que guarda empresa/importe) */
        add_action('save_post_viaje', [$this, 'set_default_importe_km'], 20, 3);
    }

    public function set_default_importe_km($post_id, $post, $update) {

        // solo viajes
        if ($post->post_type !== 'viaje') return;

        // evitar autosaves, revisiones y actualizaciones
        if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id) || $update) return;

        // si ya tiene valor, no tocarlo
        if (get_post_meta($post_id, '_qv_importe_km', true) !== '') return;

        // tarifa de la empresa si tiene una propia; si no, el valor por defecto de ajustes
        $empresa_id = intval(get_post_meta($post_id, '_qv_empresa', true));
        $importe_km = $empresa_id ? get_user_meta($empresa_id, 'importe_km_empresa', true) : '';

        if ($importe_km === '' || $importe_km === null) {
            $importe_km = QV_Settings_Page::get('importe_km_default');
        }

        // guardar meta
        update_post_meta($post_id, '_qv_importe_km', max(0, floatval(str_replace(',', '.', (string) $importe_km))));
    }
}

new QV_Default_Values();
