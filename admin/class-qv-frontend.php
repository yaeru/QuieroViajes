<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('wp_enqueue_scripts', function() {
    if ( ! is_singular( 'viaje' ) ) {
        return;
    }

    $provider = QV_Map_Provider::provider();
    $deps     = [];

    if ( 'google' === $provider ) {
        $api_key = QV_Settings_Page::get( 'google_maps_api_key' );

        if ( $api_key ) {
            // Cargar Google Maps API
            wp_enqueue_script(
                'google-maps',
                'https://maps.googleapis.com/maps/api/js?key=' . rawurlencode( $api_key ) . '&libraries=places&loading=async&callback=qvGmapsCallback',
                [],
                QV_VERSION,
                true
            );
            $deps[] = 'google-maps';
        }
    } else {
        // Proveedor OpenStreetMap: Leaflet local + tiles de OSM
        wp_enqueue_style(
            'leaflet',
            QV_URL . 'assets/vendor/leaflet/leaflet.css',
            [],
            '1.9.4'
        );
        wp_enqueue_script(
            'leaflet',
            QV_URL . 'assets/vendor/leaflet/leaflet.js',
            [],
            '1.9.4',
            true
        );
        $deps[] = 'leaflet';
    }

    // Cargar tu JS de mapa
    wp_enqueue_script(
        'qv-map',
        QV_URL . 'assets/js/qv-map.js',
        $deps,
        filemtime( QV_PATH . 'assets/js/qv-map.js' ),
        true
    );

    wp_localize_script( 'qv-map', 'qvMapData', [
        'provider' => $provider,
        'ajaxurl'  => admin_url( 'admin-ajax.php' ),
        'nonce'    => wp_create_nonce( QV_Map_Provider::AJAX_NONCE ),
        'tilesUrl' => QV_Map_Provider::tiles_url(),
    ] );
});
