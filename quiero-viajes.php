<?php
/**
 * Plugin Name: Quiero Viajes
 * Plugin URI: https://quierohacertuweb.com
 * Description: Gestión de viajes con detalles, origen/destino y cálculo de importes.
 * Version: 0.5.7
 * Author: Yael Duckwen
 * Author URI: https://quierohacertuweb.com/
 * Text Domain: quiero-viajes
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'QV_PATH', plugin_dir_path( __FILE__ ) );
define( 'QV_URL', plugin_dir_url( __FILE__ ) );
define( 'QV_VERSION', '0.5.7' );

// Cargar archivos principales
require_once QV_PATH . 'includes/class-qv-cpt.php';
require_once QV_PATH . 'admin/class-qv-admin.php';
require_once QV_PATH . 'admin/class-qv-admin-menu.php';
require_once QV_PATH . 'admin/class-qv-admin-usuarios.php';
require_once QV_PATH . 'admin/class-qv-frontend.php';

// Dentro de quiero-viajes.php
require_once QV_PATH . 'includes/class-qv-defaults.php';
require_once QV_PATH . 'includes/qv-email.php';
require_once QV_PATH . 'includes/class-qv-emails.php';
require_once QV_PATH . 'includes/class-qv-email-admin-templates.php';
require_once QV_PATH . 'includes/class-qv-email-templates.php';
require_once QV_PATH . 'includes/class-qv-viajes-utils.php';
require_once QV_PATH . 'includes/class-qv-tablas.php';
require_once QV_PATH . 'includes/class-qv-settings.php';
require_once QV_PATH . 'includes/class-qv-map-provider.php';
require_once QV_PATH . 'includes/class-qv-conductores.php';
require_once QV_PATH . 'includes/class-qv-usuarios.php';
require_once QV_PATH . 'includes/class-qv-frontend-app.php';
require_once QV_PATH . 'includes/class-qv-templates.php';
require_once QV_PATH . 'includes/class-qv-dashboard-widgets.php';


/* SOLO USUARIOS VEN LA WEB */
function restringir_acceso_solo_usuarios() {
    if ( is_user_logged_in() ) {
        return;
    }
    // Permitir login y registro de pasajeros sin sesión
    if ( is_page( [ 'ingresar', 'registro' ] ) ) {
        return;
    }

    $login_url = QV_Frontend_App::page_url( 'ingresar' );
    $host      = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
    $uri       = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
    $actual    = $host ? set_url_scheme( 'http://' . $host . $uri ) : home_url( '/' );

    wp_safe_redirect( add_query_arg( 'redirect_to', $actual, $login_url ) );
    exit;
}
add_action( 'template_redirect', 'restringir_acceso_solo_usuarios' );

// Cambiar logo en el login de WordPress
add_action('login_enqueue_scripts', function() {
    ?>
    <style type="text/css">
        /* Cambiar el logo */
        #login h1 a {
            background-image: url('https://remisesaltonivel.com.ar/wp-content/uploads/2024/12/Logo-Alto-Nivel-small.png');
            background-size: contain;
            width: 100%;
            height: 80px; /* ajustar según tu logo */
        }
    </style>
    <?php
});


// Cargar estilos del frontend del plugin
function qv_enqueue_frontend_styles() {
	if ( ! is_admin() ) {
		wp_enqueue_style(
			'qv-frontend-style',
			plugin_dir_url( __FILE__ ) . 'assets/css/style.css',
			array(),
			filemtime( plugin_dir_path( __FILE__ ) . 'assets/css/style.css' )
		);
	}
}
add_action( 'wp_enqueue_scripts', 'qv_enqueue_frontend_styles', 20 );

// Inicializar plugin
function qv_init_plugin() {
    // Registrar CPTs
	$cpt = new QV_CPT();
	$cpt->register();

	// Roles y capacidades (también en frontend, para el registro de pasajeros)
	$qv_usuarios = new QV_Usuarios();
	$qv_usuarios->init();

	// Frontend de pasajeros (login, registro, dashboard, solicitud, perfil)
	$qv_frontend_app = new QV_Frontend_App();
	$qv_frontend_app->init();

	$qv_conductores = new QV_Conductores();
	$qv_conductores->init();

	// Proveedor de mapas (Google Maps u OpenStreetMap)
	QV_Map_Provider::init();

    // Solo en admin (metaboxes, menús, ajustes, etc.)
	if ( is_admin() ) {
		$admin = new QV_Admin();
		$admin->init();

		new QV_Settings_Page();
		new QV_Admin_Menu();
		new QV_Admin_Usuarios();
		new QV_Dashboard_Widgets();
	}

    // En frontend y backend (para interceptar plantillas)
	$qv_templates = new QV_Templates();
	$qv_templates->init();

	$qv_emails = new QV_Emails();
}
add_action( 'plugins_loaded', 'qv_init_plugin' );


/* Limpieza Wordpress opcional */
add_action( 'admin_menu', function() {
	remove_menu_page( 'edit.php' );
	remove_menu_page( 'edit-comments.php' );
	//remove_menu_page( 'tools.php' );
});
add_action( 'admin_head', function() {
    // Ocultar secciones del perfil con CSS
	echo '<style>
	select#role,
	select#display_name {width: 25em;}
	tr.user-admin-color-wrap,
	tr.user-comment-shortcuts-wrap,
	tr.user-admin-bar-front-wrap,
	tr.user-language-wrap,
	tr.user-description-wrap {
		display: none !important;
	}
	</style>';
});


/**/
add_action('wp_ajax_qv_filtrar_pasajeros', function() {

    check_ajax_referer('qv_filtrar_pasajeros', 'nonce');

    $empresa_id = intval($_POST['empresa_id']);

    $args = [
        'role'    => 'pasajero',
        'orderby' => 'display_name',
        'order'   => 'ASC',
    ];

    $pasajeros = get_users($args);

    // Filtrar por empresa
    if ($empresa_id) {
        $pasajeros = array_filter($pasajeros, function($u) use ($empresa_id){
            return get_user_meta($u->ID, 'empresa_id', true ) == $empresa_id;
        });
    }

    // Preparar respuesta
    $data = array_map(function($u){
        return [
            'id'   => $u->ID,
            'name' => $u->display_name
        ];
    }, $pasajeros);

    wp_send_json_success(array_values($data));
});
