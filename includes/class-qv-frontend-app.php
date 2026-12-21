<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Frontend del pasajero: login, registro, listado de viajes, solicitud y perfil.
 * Se renderiza con shortcodes en páginas de WordPress (tema Astra por defecto).
 */
class QV_Frontend_App {

	private static $errors = [];
	private static $old    = [];

	const PAGES = [
		'ingresar'        => [ 'title' => 'Ingresar',                  'shortcode' => '[qv_login]' ],
		'registro'        => [ 'title' => 'Crear cuenta de pasajero',  'shortcode' => '[qv_registro_pasajero]' ],
		'mis-viajes'      => [ 'title' => 'Mis viajes',                'shortcode' => '[qv_mis_viajes]' ],
		'solicitar-viaje' => [ 'title' => 'Solicitar viaje',           'shortcode' => '[qv_solicitar_viaje]' ],
		'mi-perfil'       => [ 'title' => 'Mi perfil',                 'shortcode' => '[qv_mi_perfil]' ],
	];

	public function init() {
		add_action( 'init', [ $this, 'maybe_create_pages' ], 20 );
		add_action( 'template_redirect', [ $this, 'handle_post' ], 5 );
		add_action( 'template_redirect', [ $this, 'redirect_logged_in_from_auth' ], 6 );

		add_filter( 'login_redirect', [ $this, 'filtrar_login_redirect' ], 20, 3 );
		add_action( 'admin_init', [ $this, 'bloquear_admin_roles' ] );
		add_filter( 'show_admin_bar', [ $this, 'ocultar_admin_bar_roles' ] );

		add_shortcode( 'qv_login', [ $this, 'shortcode_login' ] );
		add_shortcode( 'qv_registro_pasajero', [ $this, 'shortcode_registro' ] );
		add_shortcode( 'qv_mis_viajes', [ $this, 'shortcode_mis_viajes' ] );
		add_shortcode( 'qv_solicitar_viaje', [ $this, 'shortcode_solicitar_viaje' ] );
		add_shortcode( 'qv_mi_perfil', [ $this, 'shortcode_mi_perfil' ] );

		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ], 20 );
	}

	/* -----------------------------------------------------------------
	 * Páginas y URLs
	 * ----------------------------------------------------------------- */
	public static function page_url( $slug ) {
		$page = get_page_by_path( $slug );
		if ( $page && 'publish' === $page->post_status ) {
			return get_permalink( $page );
		}
		return home_url( '/' . trim( $slug, '/' ) . '/' );
	}

	public function maybe_create_pages() {
		if ( get_option( 'qv_frontend_pages_version' ) === QV_VERSION ) {
			return;
		}

		foreach ( self::PAGES as $slug => $config ) {
			if ( get_page_by_path( $slug ) ) {
				continue;
			}
			wp_insert_post( [
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'post_title'     => $config['title'],
				'post_name'      => $slug,
				'post_content'   => $config['shortcode'],
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			] );
		}

		update_option( 'qv_frontend_pages_version', QV_VERSION );
	}

	/* -----------------------------------------------------------------
	 * Roles / accesos
	 * ----------------------------------------------------------------- */
	public static function tiene_rol( $rol, $user = null ) {
		if ( ! $user && is_user_logged_in() ) {
			$user = wp_get_current_user();
		}
		if ( is_numeric( $user ) ) {
			$user = get_userdata( intval( $user ) );
		}
		return $user && in_array( $rol, (array) $user->roles, true );
	}

	public static function es_pasajero( $user = null ) {
		return self::tiene_rol( 'pasajero', $user );
	}

	public static function es_conductor( $user = null ) {
		return self::tiene_rol( 'conductor', $user );
	}

	public static function es_empresa( $user = null ) {
		return self::tiene_rol( 'empresa', $user );
	}

	public static function es_admin( $user = null ) {
		return self::tiene_rol( 'administrator', $user );
	}

	public static function rol_etiqueta( $user = null ) {
		if ( ! $user && is_user_logged_in() ) {
			$user = wp_get_current_user();
		}
		if ( self::es_admin( $user ) ) return 'Administrador';
		if ( self::es_empresa( $user ) ) return 'Empresa';
		if ( self::es_conductor( $user ) ) return 'Conductor';
		if ( self::es_pasajero( $user ) ) return 'Pasajero';
		return 'Usuario';
	}

	/** Roles que usan el frontend como panel y no tienen acceso a wp-admin */
	public static function roles_sin_admin() {
		return apply_filters( 'qv_roles_sin_admin', [ 'pasajero', 'conductor', 'empresa' ] );
	}

	private static function es_rol_sin_admin( $user = null ) {
		if ( ! $user && is_user_logged_in() ) {
			$user = wp_get_current_user();
		}
		if ( ! $user ) return false;
		return (bool) array_intersect( (array) $user->roles, self::roles_sin_admin() );
	}

	private function url_panel_para( $user = null ) {
		return self::page_url( 'mis-viajes' );
	}

	public function bloquear_admin_roles() {
		if ( wp_doing_ajax() || ! is_user_logged_in() ) {
			return;
		}
		if ( self::es_rol_sin_admin() ) {
			wp_safe_redirect( self::page_url( 'mis-viajes' ) );
			exit;
		}
	}

	public function ocultar_admin_bar_roles( $show ) {
		if ( is_user_logged_in() && self::es_rol_sin_admin() ) {
			return false;
		}
		return $show;
	}

	public function filtrar_login_redirect( $redirect_to, $requested_redirect_to, $user ) {
		if ( $user instanceof WP_User && empty( $requested_redirect_to ) ) {
			if ( self::es_rol_sin_admin( $user ) ) {
				return self::page_url( 'mis-viajes' );
			}
		}
		return $redirect_to;
	}

	public function redirect_logged_in_from_auth() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		if ( is_page( 'ingresar' ) || is_page( 'registro' ) ) {
			wp_safe_redirect( self::page_url( 'mis-viajes' ) );
			exit;
		}
	}

	/* -----------------------------------------------------------------
	 * Assets
	 * ----------------------------------------------------------------- */
	public function enqueue_assets() {
		if ( is_admin() ) {
			return;
		}

		$deps = [];
		if ( is_page( 'solicitar-viaje' ) && QV_Map_Provider::is_google() ) {
			$api_key = QV_Settings_Page::get( 'google_maps_api_key' );
			if ( $api_key ) {
				$maps_url = 'https://maps.googleapis.com/maps/api/js?key=' . rawurlencode( $api_key ) . '&libraries=places&language=es';
				$region   = QV_Map_Provider::country();
				if ( '' !== $region ) {
					$maps_url .= '&region=' . rawurlencode( $region );
				}
				wp_enqueue_script(
					'google-maps',
					$maps_url,
					[],
					QV_VERSION,
					true
				);
				$deps[] = 'google-maps';
			}
		}

		wp_enqueue_script(
			'qv-frontend-app',
			QV_URL . 'assets/js/qv-frontend.js',
			$deps,
			filemtime( QV_PATH . 'assets/js/qv-frontend.js' ),
			true
		);

		$data = [
			'ajaxurl'  => admin_url( 'admin-ajax.php' ),
			'mapNonce' => wp_create_nonce( QV_Map_Provider::AJAX_NONCE ),
			'provider' => QV_Map_Provider::provider(),
			'country'  => QV_Map_Provider::country(),
		];

		if ( is_user_logged_in() && ( self::es_pasajero() || self::es_empresa() ) ) {
			$uid        = get_current_user_id();
			$empresa_id = self::es_empresa() ? $uid : intval( get_user_meta( $uid, 'empresa_id', true ) );
			$importe_km = $empresa_id ? get_user_meta( $empresa_id, 'importe_km_empresa', true ) : '';
			if ( $importe_km === '' || $importe_km === null ) {
				$importe_km = QV_Settings_Page::get( 'importe_km_default' );
			}
			$data['importeKm'] = floatval( str_replace( ',', '.', (string) $importe_km ) );
			$data['adicional'] = floatval( QV_Settings_Page::get( 'adicional_viaje_corto' ) );
			$data['umbral']    = floatval( QV_Settings_Page::get( 'umbral_viaje_corto', 10 ) );
		}

		wp_localize_script( 'qv-frontend-app', 'qvFrontData', $data );
	}

	/* -----------------------------------------------------------------
	 * POST handlers
	 * ----------------------------------------------------------------- */
	public function handle_post() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}

		$action = isset( $_POST['qv_front_action'] ) ? sanitize_key( wp_unslash( $_POST['qv_front_action'] ) ) : '';
		if ( ! $action ) {
			return;
		}

		$nonce = isset( $_POST['qv_front_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['qv_front_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'qv_front_' . $action ) ) {
			self::$errors[] = 'No se pudo verificar la solicitud. Recargá la página e intentá nuevamente.';
			return;
		}

		switch ( $action ) {
			case 'login':
				$this->procesar_login();
				break;
			case 'registro':
				$this->procesar_registro();
				break;
			case 'solicitud':
				$this->procesar_solicitud();
				break;
			case 'perfil':
				$this->procesar_perfil();
				break;
		}
	}

	private function procesar_login() {
		$login = isset( $_POST['qv_login_user'] ) ? sanitize_text_field( wp_unslash( $_POST['qv_login_user'] ) ) : '';
		$pass  = isset( $_POST['qv_login_pass'] ) ? (string) wp_unslash( $_POST['qv_login_pass'] ) : '';
		self::$old['qv_login_user'] = $login;

		if ( '' === $login || '' === $pass ) {
			self::$errors[] = 'Ingresá tu usuario o email y tu contraseña.';
			return;
		}

		$user = wp_signon( [
			'user_login'    => $login,
			'user_password' => $pass,
			'remember'      => true,
		], is_ssl() );

		if ( is_wp_error( $user ) ) {
			self::$errors[] = 'Usuario o contraseña incorrectos.';
			return;
		}

		wp_set_current_user( $user->ID );

		$redirect_to = $this->requested_redirect();
		if ( $redirect_to ) {
			wp_safe_redirect( $redirect_to );
			exit;
		}

		wp_safe_redirect( $this->url_panel_para( $user ) );
		exit;
	}

	private function procesar_registro() {
		if ( is_user_logged_in() ) {
			self::$errors[] = 'Ya tenés una sesión iniciada.';
			return;
		}

		$nombre   = isset( $_POST['qv_reg_nombre'] ) ? sanitize_text_field( wp_unslash( $_POST['qv_reg_nombre'] ) ) : '';
		$apellido = isset( $_POST['qv_reg_apellido'] ) ? sanitize_text_field( wp_unslash( $_POST['qv_reg_apellido'] ) ) : '';
		$email    = isset( $_POST['qv_reg_email'] ) ? sanitize_email( wp_unslash( $_POST['qv_reg_email'] ) ) : '';
		$telefono = isset( $_POST['qv_reg_telefono'] ) ? sanitize_text_field( wp_unslash( $_POST['qv_reg_telefono'] ) ) : '';
		$empresa  = isset( $_POST['qv_reg_empresa'] ) ? intval( $_POST['qv_reg_empresa'] ) : 0;
		$pass     = isset( $_POST['qv_reg_pass'] ) ? (string) wp_unslash( $_POST['qv_reg_pass'] ) : '';
		$pass2    = isset( $_POST['qv_reg_pass2'] ) ? (string) wp_unslash( $_POST['qv_reg_pass2'] ) : '';

		self::$old = [
			'qv_reg_nombre'   => $nombre,
			'qv_reg_apellido' => $apellido,
			'qv_reg_email'    => $email,
			'qv_reg_telefono' => $telefono,
			'qv_reg_empresa'  => $empresa,
		];

		if ( '' === $nombre ) {
			self::$errors[] = 'Ingresá tu nombre.';
		}
		if ( '' === $apellido ) {
			self::$errors[] = 'Ingresá tu apellido.';
		}
		if ( ! is_email( $email ) ) {
			self::$errors[] = 'Ingresá un email válido.';
		} elseif ( email_exists( $email ) ) {
			self::$errors[] = 'Ya existe una cuenta con ese email.';
		}
		if ( '' === $telefono ) {
			self::$errors[] = 'Ingresá un teléfono de contacto.';
		}
		$empresa_user = $empresa ? get_userdata( $empresa ) : null;
		if ( ! $empresa_user || ! in_array( 'empresa', (array) $empresa_user->roles, true ) ) {
			self::$errors[] = 'Seleccioná tu empresa.';
		}
		if ( strlen( $pass ) < 6 ) {
			self::$errors[] = 'La contraseña debe tener al menos 6 caracteres.';
		} elseif ( $pass !== $pass2 ) {
			self::$errors[] = 'Las contraseñas no coinciden.';
		}

		if ( ! empty( self::$errors ) ) {
			return;
		}

		$base_login = sanitize_user( strstr( $email, '@', true ), true );
		if ( '' === $base_login ) {
			$base_login = 'pasajero';
		}
		$username = $base_login;
		$i        = 1;
		while ( username_exists( $username ) ) {
			$username = $base_login . $i;
			$i++;
		}

		$uid = wp_create_user( $username, $pass, $email );
		if ( is_wp_error( $uid ) ) {
			self::$errors[] = 'No se pudo crear la cuenta: ' . $uid->get_error_message();
			return;
		}

		$user = new WP_User( $uid );
		$user->set_role( 'pasajero' );

		wp_update_user( [
			'ID'           => $uid,
			'first_name'   => $nombre,
			'last_name'    => $apellido,
			'display_name' => trim( $nombre . ' ' . $apellido ),
			'nickname'     => $username,
		] );
		update_user_meta( $uid, 'empresa_id', $empresa );
		update_user_meta( $uid, 'telefono', $telefono );

		wp_set_auth_cookie( $uid, true );
		wp_set_current_user( $uid );

		wp_safe_redirect( add_query_arg( 'qv_msg', 'registro_ok', self::page_url( 'mis-viajes' ) ) );
		exit;
	}

	private function procesar_solicitud() {
		if ( ! is_user_logged_in() ) {
			self::$errors[] = 'Tenés que iniciar sesión para solicitar un viaje.';
			return;
		}

		$user        = wp_get_current_user();
		$es_pasajero = self::es_pasajero( $user );
		$es_empresa  = self::es_empresa( $user );
		if ( ! $es_pasajero && ! $es_empresa ) {
			self::$errors[] = 'Solo los usuarios pasajeros o empresas pueden solicitar viajes.';
			return;
		}

		$uid         = $user->ID;
		$pasajero_id = 0;
		$empresa_id  = 0;
		if ( $es_empresa ) {
			$empresa_id  = $uid;
			$pasajero_id = isset( $_POST['qvf_pasajero'] ) ? intval( $_POST['qvf_pasajero'] ) : 0;
		} else {
			$pasajero_id = $uid;
			$empresa_id  = intval( get_user_meta( $uid, 'empresa_id', true ) );
		}
		$empresa  = $empresa_id ? get_userdata( $empresa_id ) : null;
		$pasajero = $pasajero_id ? get_userdata( $pasajero_id ) : null;

		$origen  = isset( $_POST['qvf_origen'] ) ? sanitize_text_field( wp_unslash( $_POST['qvf_origen'] ) ) : '';
		$destino = isset( $_POST['qvf_destino'] ) ? sanitize_text_field( wp_unslash( $_POST['qvf_destino'] ) ) : '';
		$fecha   = isset( $_POST['qvf_fecha'] ) ? sanitize_text_field( wp_unslash( $_POST['qvf_fecha'] ) ) : '';
		$hora    = isset( $_POST['qvf_hora'] ) ? sanitize_text_field( wp_unslash( $_POST['qvf_hora'] ) ) : '';
		$obs     = isset( $_POST['qvf_observaciones'] ) ? sanitize_textarea_field( wp_unslash( $_POST['qvf_observaciones'] ) ) : '';

		$olat = isset( $_POST['qvf_origen_lat'] ) && $_POST['qvf_origen_lat'] !== '' ? floatval( $_POST['qvf_origen_lat'] ) : '';
		$olng = isset( $_POST['qvf_origen_lng'] ) && $_POST['qvf_origen_lng'] !== '' ? floatval( $_POST['qvf_origen_lng'] ) : '';
		$dlat = isset( $_POST['qvf_destino_lat'] ) && $_POST['qvf_destino_lat'] !== '' ? floatval( $_POST['qvf_destino_lat'] ) : '';
		$dlng = isset( $_POST['qvf_destino_lng'] ) && $_POST['qvf_destino_lng'] !== '' ? floatval( $_POST['qvf_destino_lng'] ) : '';
		$dist = isset( $_POST['qvf_distancia'] ) ? max( 0.0, floatval( str_replace( ',', '.', wp_unslash( $_POST['qvf_distancia'] ) ) ) ) : 0.0;

		if ( $olat === '' || abs( $olat ) > 90 || $olng === '' || abs( $olng ) > 180 ) {
			$olat = '';
			$olng = '';
		}
		if ( $dlat === '' || abs( $dlat ) > 90 || $dlng === '' || abs( $dlng ) > 180 ) {
			$dlat = '';
			$dlng = '';
		}

		self::$old = [
			'qvf_pasajero'      => $pasajero_id,
			'qvf_origen'        => $origen,
			'qvf_destino'       => $destino,
			'qvf_fecha'         => $fecha,
			'qvf_hora'          => $hora,
			'qvf_observaciones' => $obs,
		];

		if ( ! $empresa || ! in_array( 'empresa', (array) $empresa->roles, true ) ) {
			self::$errors[] = 'Tu cuenta no tiene una empresa asignada. Contactá al administrador.';
		}
		if ( $es_empresa ) {
			$pasajero_valido = $pasajero
				&& in_array( 'pasajero', (array) $pasajero->roles, true )
				&& intval( get_user_meta( $pasajero_id, 'empresa_id', true ) ) === $empresa_id;
			if ( ! $pasajero_valido ) {
				self::$errors[] = 'Seleccioná un empleado válido de tu empresa.';
			}
		}
		if ( '' === $origen ) {
			self::$errors[] = 'Ingresá el origen del viaje.';
		}
		if ( '' === $destino ) {
			self::$errors[] = 'Ingresá el destino del viaje.';
		}

		$fecha_obj = DateTime::createFromFormat( 'Y-m-d', $fecha );
		if ( ! $fecha_obj || $fecha_obj->format( 'Y-m-d' ) !== $fecha ) {
			self::$errors[] = 'Ingresá una fecha válida.';
		} elseif ( $fecha < wp_date( 'Y-m-d' ) ) {
			self::$errors[] = 'La fecha del viaje no puede ser anterior a hoy.';
		}
		if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $hora ) ) {
			self::$errors[] = 'Ingresá una hora válida.';
		}

		if ( ! empty( self::$errors ) ) {
			return;
		}

		/* Fallback servidor: si el JS no calculó la distancia, geocodificar y rutear */
		if ( $dist <= 0 && '' !== $origen && '' !== $destino ) {
			if ( '' === $olat || '' === $olng ) {
				$geo = QV_Map_Provider::geocode( $origen );
				if ( ! empty( $geo[0] ) ) {
					$olat = $geo[0]['lat'];
					$olng = $geo[0]['lng'];
				}
			}
			if ( '' === $dlat || '' === $dlng ) {
				$geo = QV_Map_Provider::geocode( $destino );
				if ( ! empty( $geo[0] ) ) {
					$dlat = $geo[0]['lat'];
					$dlng = $geo[0]['lng'];
				}
			}
			if ( '' !== $olat && '' !== $olng && '' !== $dlat && '' !== $dlng ) {
				$ruta = QV_Map_Provider::route( $olat, $olng, $dlat, $dlng );
				if ( is_array( $ruta ) && ! empty( $ruta['distance'] ) ) {
					$dist = round( floatval( $ruta['distance'] ) / 1000, 3 );
				}
			}
		}

		$titulo = trim( $origen . ' → ' . $destino );
		if ( function_exists( 'mb_substr' ) ) {
			$titulo = mb_substr( $titulo, 0, 120 );
		}

		$post_id = wp_insert_post( [
			'post_type'   => 'viaje',
			'post_status' => 'publish',
			'post_title'  => $titulo,
			'post_author' => $uid,
			'meta_input'  => [
				'_qv_origen'        => $origen,
				'_qv_origen_lat'    => $olat,
				'_qv_origen_lng'    => $olng,
				'_qv_destino'       => $destino,
				'_qv_destino_lat'   => $dlat,
				'_qv_destino_lng'   => $dlng,
				'_qv_fecha'         => $fecha,
				'_qv_hora'          => $hora,
				'_qv_observaciones' => $obs,
				'_qv_pasajero'      => $pasajero_id,
				'_qv_empresa'       => $empresa_id,
				'_qv_creado_por'    => $uid,
				'_qv_estado'        => 'pendiente',
				'_qv_distancia'     => $dist,
				'_qv_solicitado_frontend' => 1,
			],
		], true );

		if ( is_wp_error( $post_id ) ) {
			self::$errors[] = 'No se pudo guardar la solicitud: ' . $post_id->get_error_message();
			return;
		}

		QV_Viajes_Utils::recalcular_total( $post_id );

		$qv_msg = $es_empresa ? 'viaje_creado' : 'solicitud_ok';
		wp_safe_redirect( add_query_arg( 'qv_msg', $qv_msg, self::page_url( 'mis-viajes' ) ) );
		exit;
	}

	private function procesar_perfil() {
		if ( ! is_user_logged_in() ) {
			self::$errors[] = 'Tenés que iniciar sesión para editar tu perfil.';
			return;
		}

		$uid  = get_current_user_id();
		$user = wp_get_current_user();

		$nombre   = isset( $_POST['qv_perf_nombre'] ) ? sanitize_text_field( wp_unslash( $_POST['qv_perf_nombre'] ) ) : '';
		$apellido = isset( $_POST['qv_perf_apellido'] ) ? sanitize_text_field( wp_unslash( $_POST['qv_perf_apellido'] ) ) : '';
		$telefono = isset( $_POST['qv_perf_telefono'] ) ? sanitize_text_field( wp_unslash( $_POST['qv_perf_telefono'] ) ) : '';
		$empresa_nombre = isset( $_POST['qv_perf_empresa_nombre'] ) ? sanitize_text_field( wp_unslash( $_POST['qv_perf_empresa_nombre'] ) ) : '';
		$pass     = isset( $_POST['qv_perf_pass'] ) ? (string) wp_unslash( $_POST['qv_perf_pass'] ) : '';
		$pass2    = isset( $_POST['qv_perf_pass2'] ) ? (string) wp_unslash( $_POST['qv_perf_pass2'] ) : '';

		self::$old = [
			'qv_perf_nombre'         => $nombre,
			'qv_perf_apellido'       => $apellido,
			'qv_perf_telefono'       => $telefono,
			'qv_perf_empresa_nombre' => $empresa_nombre,
		];

		$es_pasajero  = self::es_pasajero( $user );
		$es_conductor = self::es_conductor( $user );
		$es_empresa   = self::es_empresa( $user );
		$es_admin     = self::es_admin( $user );

		if ( $es_pasajero || $es_conductor || $es_admin ) {
			if ( '' === $nombre ) {
				self::$errors[] = 'Ingresá tu nombre.';
			}
		}
		if ( $es_empresa && '' === $empresa_nombre ) {
			self::$errors[] = 'Ingresá el nombre de la empresa.';
		}
		if ( $es_pasajero && '' === $telefono ) {
			self::$errors[] = 'Ingresá un teléfono de contacto.';
		}
		if ( $es_conductor && '' === $telefono ) {
			self::$errors[] = 'Ingresá un número de celular.';
		}

		if ( '' !== $pass || '' !== $pass2 ) {
			if ( strlen( $pass ) < 6 ) {
				self::$errors[] = 'La nueva contraseña debe tener al menos 6 caracteres.';
			} elseif ( $pass !== $pass2 ) {
				self::$errors[] = 'Las contraseñas nuevas no coinciden.';
			}
		}

		/* Datos del conductor */
		$conductor_campos = [ 'dni', 'direccion', 'registro', 'registro_vencimiento', 'marca', 'modelo', 'patente', 'anio', 'aire' ];
		if ( $es_conductor ) {
			foreach ( $conductor_campos as $campo ) {
				$post_key = 'qv_perf_' . $campo;
				if ( isset( $_POST[ $post_key ] ) ) {
					self::$old[ $post_key ] = sanitize_text_field( wp_unslash( $_POST[ $post_key ] ) );
				}
			}
		}

		if ( ! empty( self::$errors ) ) {
			return;
		}

		$userdata = [ 'ID' => $uid ];
		if ( $es_empresa ) {
			$userdata['display_name'] = $empresa_nombre;
		} elseif ( $es_pasajero || $es_conductor || $es_admin ) {
			$display_name = trim( $nombre . ' ' . $apellido );
			$userdata['first_name']   = $nombre;
			$userdata['last_name']    = $apellido;
			if ( $es_pasajero || $es_conductor ) {
				$userdata['display_name'] = $display_name ? $display_name : $user->user_login;
			} elseif ( '' !== $display_name ) {
				$userdata['display_name'] = $display_name;
			}
		}
		wp_update_user( $userdata );

		if ( $es_pasajero || $es_empresa || $es_admin ) {
			update_user_meta( $uid, 'telefono', $telefono );
		}
		if ( $es_conductor ) {
			update_user_meta( $uid, 'celular', $telefono );
			foreach ( $conductor_campos as $campo ) {
				$post_key = 'qv_perf_' . $campo;
				if ( isset( $_POST[ $post_key ] ) ) {
					update_user_meta( $uid, $campo, sanitize_text_field( wp_unslash( $_POST[ $post_key ] ) ) );
				}
			}
			$this->guardar_foto_vehiculo( $uid );
		}

		if ( '' !== $pass ) {
			wp_set_password( $pass, $uid );
			wp_set_auth_cookie( $uid, true );
			wp_set_current_user( $uid );
		}

		if ( ! empty( self::$errors ) ) {
			return;
		}

		wp_safe_redirect( add_query_arg( 'qv_msg', 'perfil_ok', self::page_url( 'mi-perfil' ) ) );
		exit;
	}

	private function guardar_foto_vehiculo( $uid ) {
		if ( isset( $_POST['qv_perf_delete_foto_auto'] ) && $_POST['qv_perf_delete_foto_auto'] ) {
			$old_id = get_user_meta( $uid, 'foto_auto', true );
			if ( $old_id ) {
				wp_delete_attachment( intval( $old_id ), true );
				delete_user_meta( $uid, 'foto_auto' );
			}
		}

		if ( empty( $_FILES['qv_perf_foto_auto'] ) || empty( $_FILES['qv_perf_foto_auto']['name'] ) ) {
			return;
		}

		$file = $_FILES['qv_perf_foto_auto'];
		if ( ! empty( $file['error'] ) && UPLOAD_ERR_OK !== intval( $file['error'] ) ) {
			self::$errors[] = 'No se pudo subir la foto del vehículo.';
			return;
		}
		$check = wp_check_filetype( $file['name'] );
		if ( empty( $check['type'] ) || 0 !== strpos( $check['type'], 'image/' ) ) {
			self::$errors[] = 'La foto del vehículo debe ser una imagen.';
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$uploaded = wp_handle_upload( $file, [ 'test_form' => false ] );
		if ( ! empty( $uploaded['error'] ) ) {
			self::$errors[] = 'No se pudo subir la foto: ' . $uploaded['error'];
			return;
		}

		$attachment = [
			'post_mime_type' => $check['type'],
			'post_title'     => sanitize_file_name( basename( $uploaded['file'] ) ),
			'post_content'   => '',
			'post_status'    => 'inherit',
		];
		$attach_id = wp_insert_attachment( $attachment, $uploaded['file'] );
		if ( is_wp_error( $attach_id ) || ! $attach_id ) {
			self::$errors[] = 'No se pudo guardar la foto del vehículo.';
			return;
		}
		$attach_data = wp_generate_attachment_metadata( $attach_id, $uploaded['file'] );
		wp_update_attachment_metadata( $attach_id, $attach_data );

		$old_id = get_user_meta( $uid, 'foto_auto', true );
		if ( $old_id && intval( $old_id ) !== intval( $attach_id ) ) {
			wp_delete_attachment( intval( $old_id ), true );
		}
		update_user_meta( $uid, 'foto_auto', intval( $attach_id ) );
	}

	/* -----------------------------------------------------------------
	 * Helpers de render
	 * ----------------------------------------------------------------- */
	private function old( $key, $default = '' ) {
		return isset( self::$old[ $key ] ) ? self::$old[ $key ] : $default;
	}

	/** Renderiza un template de templates/front/ con las variables indicadas. */
	private function render_template( $template, $vars = [] ) {
		$file = QV_PATH . 'templates/front/' . basename( $template ) . '.php';
		if ( ! file_exists( $file ) ) {
			return;
		}
		extract( $vars, EXTR_SKIP );
		include $file;
	}

	private function requested_redirect() {
		$url = '';
		if ( isset( $_POST['redirect_to'] ) ) {
			$url = wp_unslash( $_POST['redirect_to'] );
		} elseif ( isset( $_GET['redirect_to'] ) ) {
			$url = wp_unslash( $_GET['redirect_to'] );
		}
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}
		return wp_validate_redirect( $url, '' );
	}

	private function render_notices() {
		$msg = isset( $_GET['qv_msg'] ) ? sanitize_key( wp_unslash( $_GET['qv_msg'] ) ) : '';
		$messages = [
			'registro_ok'  => '¡Cuenta creada! Ya podés solicitar tus viajes.',
			'solicitud_ok' => 'Tu solicitud de viaje fue enviada. Te avisaremos cuando sea asignada.',
			'viaje_creado' => 'El viaje fue creado y quedó pendiente de autorización por el administrador.',
			'perfil_ok'    => 'Tu perfil se actualizó correctamente.',
			'logout'       => 'Cerraste sesión correctamente.',
		];
		$this->render_template( 'notices', [
			'mensaje_exito' => ( $msg && isset( $messages[ $msg ] ) ) ? $messages[ $msg ] : '',
			'errores'       => self::$errors,
		] );
	}

	private function render_nav( $current ) {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$user = wp_get_current_user();

		if ( self::es_admin( $user ) ) {
			$links = [ 'mis-viajes' => 'Resumen', 'mi-perfil' => 'Mi perfil' ];
		} elseif ( self::es_empresa( $user ) ) {
			$links = [ 'mis-viajes' => 'Viajes', 'solicitar-viaje' => 'Nuevo viaje', 'mi-perfil' => 'Mi perfil' ];
		} elseif ( self::es_conductor( $user ) ) {
			$links = [ 'mis-viajes' => 'Mis viajes', 'mi-perfil' => 'Mi perfil' ];
		} else {
			$links = [ 'mis-viajes' => 'Mis viajes', 'solicitar-viaje' => 'Solicitar viaje', 'mi-perfil' => 'Mi perfil' ];
		}

		$this->render_template( 'nav', [
			'links'    => $links,
			'current'  => $current,
			'es_admin' => self::es_admin( $user ),
			'logout'   => wp_logout_url( add_query_arg( 'qv_msg', 'logout', self::page_url( 'ingresar' ) ) ),
		] );
	}

	/** Imprime la navegación del frontend (usado también por la plantilla single-viaje.php) */
	public static function render_nav_frontend( $current = 'mis-viajes' ) {
		$app = new self();
		$app->render_nav( $current );
	}

	private function render_acceso_requerido( $mensaje = 'Ingresá con tu cuenta para ver esta sección.' ) {
		?>
		<div class="qv-front">
			<div class="qv-front-card qv-auth-card">
				<h1 class="qv-front-title">Acceso requerido</h1>
				<p><?php echo esc_html( $mensaje ); ?></p>
				<div class="qv-form-actions">
					<?php if ( is_user_logged_in() ) : ?>
						<a class="qv-btn qv-btn-primary" href="<?php echo esc_url( self::page_url( 'mis-viajes' ) ); ?>">Ir a mi panel</a>
						<a class="qv-btn qv-btn-secondary" href="<?php echo esc_url( self::page_url( 'mi-perfil' ) ); ?>">Mi perfil</a>
					<?php else : ?>
						<a class="qv-btn qv-btn-primary" href="<?php echo esc_url( self::page_url( 'ingresar' ) ); ?>">Ingresar</a>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/* -----------------------------------------------------------------
	 * Login
	 * ----------------------------------------------------------------- */
	public function shortcode_login() {
		ob_start();
		?>
		<div class="qv-front qv-front-auth">
			<div class="qv-front-card qv-auth-card">
				<h1 class="qv-front-title">Ingresar</h1>
				<p class="qv-front-subtitle">Accedé con tu cuenta para gestionar tus viajes.</p>
				<?php $this->render_notices(); ?>

				<?php if ( is_user_logged_in() ) : ?>
					<?php $user = wp_get_current_user(); ?>
					<div class="qv-notice qv-notice-info">
						Ya estás conectado como <strong><?php echo esc_html( $user->display_name ); ?></strong>.
					</div>
					<div class="qv-form-actions">
						<a class="qv-btn qv-btn-primary" href="<?php echo esc_url( $this->url_panel_para( $user ) ); ?>">Ir a mi panel</a>
						<a class="qv-btn qv-btn-secondary" href="<?php echo esc_url( wp_logout_url( add_query_arg( 'qv_msg', 'logout', self::page_url( 'ingresar' ) ) ) ); ?>">Cerrar sesión</a>
					</div>
				<?php else : ?>
					<form method="post" class="qv-form" novalidate>
						<?php wp_nonce_field( 'qv_front_login', 'qv_front_nonce' ); ?>
						<input type="hidden" name="qv_front_action" value="login">
						<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $this->requested_redirect() ); ?>">

						<div class="qv-field">
							<label for="qv_login_user">Usuario o email</label>
							<input type="text" id="qv_login_user" name="qv_login_user" value="<?php echo esc_attr( $this->old( 'qv_login_user' ) ); ?>" autocomplete="username" required>
						</div>
						<div class="qv-field">
							<label for="qv_login_pass">Contraseña</label>
							<input type="password" id="qv_login_pass" name="qv_login_pass" autocomplete="current-password" required>
						</div>

						<div class="qv-form-actions">
							<button type="submit" class="qv-btn qv-btn-primary">Ingresar</button>
						</div>
					</form>

					<p class="qv-auth-links">
						<a href="<?php echo esc_url( self::page_url( 'registro' ) ); ?>">Crear cuenta de pasajero</a>
						<span aria-hidden="true">·</span>
						<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>">¿Olvidaste tu contraseña?</a>
					</p>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/* -----------------------------------------------------------------
	 * Registro de pasajeros
	 * ----------------------------------------------------------------- */
	public function shortcode_registro() {
		ob_start();
		?>
		<div class="qv-front qv-front-auth">
			<div class="qv-front-card qv-auth-card qv-auth-card-wide">
				<h1 class="qv-front-title">Crear cuenta de pasajero</h1>
				<p class="qv-front-subtitle">Completá tus datos para solicitar viajes.</p>
				<?php $this->render_notices(); ?>

				<?php if ( is_user_logged_in() ) : ?>
					<?php $user = wp_get_current_user(); ?>
					<div class="qv-notice qv-notice-info">
						Ya estás conectado como <strong><?php echo esc_html( $user->display_name ); ?></strong>.
					</div>
					<div class="qv-form-actions">
						<a class="qv-btn qv-btn-primary" href="<?php echo esc_url( $this->url_panel_para( $user ) ); ?>">Ir a mi panel</a>
					</div>
				<?php else : ?>
					<?php
					$empresas = get_users( [
						'role'    => 'empresa',
						'orderby' => 'display_name',
						'order'   => 'ASC',
					] );
					$empresa_sel = intval( $this->old( 'qv_reg_empresa', 0 ) );
					?>
					<?php if ( empty( $empresas ) ) : ?>
						<div class="qv-notice qv-notice-error">Todavía no hay empresas disponibles para asignar. Contactá al administrador.</div>
					<?php else : ?>
						<form method="post" class="qv-form" novalidate>
							<?php wp_nonce_field( 'qv_front_registro', 'qv_front_nonce' ); ?>
							<input type="hidden" name="qv_front_action" value="registro">

							<div class="qv-form-grid qv-form-grid-2">
								<div class="qv-field">
									<label for="qv_reg_nombre">Nombre</label>
									<input type="text" id="qv_reg_nombre" name="qv_reg_nombre" value="<?php echo esc_attr( $this->old( 'qv_reg_nombre' ) ); ?>" autocomplete="given-name" required>
								</div>
								<div class="qv-field">
									<label for="qv_reg_apellido">Apellido</label>
									<input type="text" id="qv_reg_apellido" name="qv_reg_apellido" value="<?php echo esc_attr( $this->old( 'qv_reg_apellido' ) ); ?>" autocomplete="family-name" required>
								</div>
							</div>

							<div class="qv-form-grid qv-form-grid-2">
								<div class="qv-field">
									<label for="qv_reg_email">Email</label>
									<input type="email" id="qv_reg_email" name="qv_reg_email" value="<?php echo esc_attr( $this->old( 'qv_reg_email' ) ); ?>" autocomplete="email" required>
								</div>
								<div class="qv-field">
									<label for="qv_reg_telefono">Teléfono</label>
									<input type="text" id="qv_reg_telefono" name="qv_reg_telefono" value="<?php echo esc_attr( $this->old( 'qv_reg_telefono' ) ); ?>" autocomplete="tel" required>
								</div>
							</div>

							<div class="qv-field">
								<label for="qv_reg_empresa">Empresa</label>
								<select id="qv_reg_empresa" name="qv_reg_empresa" required>
									<option value="">— Seleccioná tu empresa —</option>
									<?php foreach ( $empresas as $empresa ) : ?>
										<option value="<?php echo esc_attr( $empresa->ID ); ?>" <?php selected( $empresa_sel, $empresa->ID ); ?>>
											<?php echo esc_html( $empresa->display_name ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>

							<div class="qv-form-grid qv-form-grid-2">
								<div class="qv-field">
									<label for="qv_reg_pass">Contraseña</label>
									<input type="password" id="qv_reg_pass" name="qv_reg_pass" autocomplete="new-password" minlength="6" required>
								</div>
								<div class="qv-field">
									<label for="qv_reg_pass2">Repetir contraseña</label>
									<input type="password" id="qv_reg_pass2" name="qv_reg_pass2" autocomplete="new-password" minlength="6" required>
								</div>
							</div>

							<div class="qv-form-actions">
								<button type="submit" class="qv-btn qv-btn-primary">Crear cuenta</button>
							</div>
						</form>
					<?php endif; ?>

					<p class="qv-auth-links">
						<a href="<?php echo esc_url( self::page_url( 'ingresar' ) ); ?>">Ya tengo cuenta · Ingresar</a>
					</p>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/* -----------------------------------------------------------------
	 * Mis viajes (listado / historial)
	 * ----------------------------------------------------------------- */
	public function shortcode_mis_viajes() {
		if ( ! is_user_logged_in() ) {
			ob_start();
			$this->render_acceso_requerido();
			return ob_get_clean();
		}

		$user = wp_get_current_user();
		$uid  = $user->ID;
		$rol  = self::rol_etiqueta( $user );
		$boton = '';
		$es_empresa = self::es_empresa( $user );
		$periodo = 'todo';

		if ( self::es_conductor( $user ) ) {
			$viajes        = $this->obtener_viajes_conductor( $uid );
			$contexto      = 'conductor';
			$titulo        = 'Mis viajes';
			$subtitulo     = 'Historial de viajes asignados, ' . ( $user->first_name ? $user->first_name : $user->display_name ) . '.';
			$vacio_titulo  = 'Todavía no tenés viajes asignados';
			$vacio_texto   = 'Cuando te asignen un viaje programado, va a aparecer acá con su detalle y estado.';
		} elseif ( $es_empresa ) {
			$viajes        = $this->obtener_viajes( '_qv_empresa', $uid );
			$contexto      = 'empresa';
			$titulo        = 'Viajes de la empresa';
			$subtitulo     = 'Viajes de tus empleados y gastos por período, ' . $user->display_name . '.';
			$vacio_titulo  = 'Todavía no hay viajes de la empresa';
			$vacio_texto   = 'Creá un viaje para un empleado para empezar a ver el historial y los gastos acá.';
			$boton         = '<a class="qv-btn qv-btn-primary" href="' . esc_url( self::page_url( 'solicitar-viaje' ) ) . '">+ Crear viaje</a>';
			$periodo       = isset( $_GET['qv_periodo'] ) ? sanitize_key( wp_unslash( $_GET['qv_periodo'] ) ) : 'todo';
			if ( ! in_array( $periodo, [ 'todo', '15', '30' ], true ) ) {
				$periodo = 'todo';
			}
			if ( '15' === $periodo ) {
				$viajes = $this->filtrar_viajes_periodo( $viajes, 15 );
			} elseif ( '30' === $periodo ) {
				$viajes = $this->filtrar_viajes_periodo( $viajes, 30 );
			}
			if ( 'todo' !== $periodo && empty( $viajes ) ) {
				$vacio_titulo = 'No hay viajes en este período';
				$vacio_texto  = 'Probá con otro rango de fechas o creá un nuevo viaje para un empleado.';
			}
		} elseif ( self::es_admin( $user ) ) {
			$viajes        = $this->obtener_todos_viajes();
			$contexto      = 'admin';
			$titulo        = 'Resumen de viajes';
			$subtitulo     = 'Vista de prueba del frontend como administrador.';
			$vacio_titulo  = 'No hay viajes todavía';
			$vacio_texto   = 'Cuando se creen viajes van a aparecer acá.';
			$boton         = '<a class="qv-btn qv-btn-secondary" href="' . esc_url( admin_url() ) . '">Ir al admin</a>';
		} else {
			$viajes        = $this->obtener_viajes( '_qv_pasajero', $uid );
			$contexto      = 'pasajero';
			$titulo        = 'Mis viajes';
			$subtitulo     = 'Hola, ' . ( $user->first_name ? $user->first_name : $user->display_name ) . '. Acá ves tus solicitudes y viajes.';
			$vacio_titulo  = 'Todavía no tenés viajes';
			$vacio_texto   = 'Cuando solicites un viaje, va a aparecer acá con su estado y detalle.';
			$boton         = '<a class="qv-btn qv-btn-primary" href="' . esc_url( self::page_url( 'solicitar-viaje' ) ) . '">+ Solicitar viaje</a>';
		}

		$total_viajes      = count( $viajes );
		$proximos          = 0;
		$finalizados       = 0;
		$gastos            = 0.0;
		$gastos_finalizados = 0.0;
		foreach ( $viajes as $viaje_item ) {
			$est_item = get_post_meta( $viaje_item->ID, '_qv_estado', true );
			if ( in_array( $est_item, [ 'pendiente', 'programado', 'curso' ], true ) ) {
				$proximos++;
			} elseif ( 'finalizado' === $est_item ) {
				$finalizados++;
			}
			if ( $es_empresa ) {
				$importe_item = get_post_meta( $viaje_item->ID, '_qv_total_general', true );
				if ( '' === $importe_item || null === $importe_item ) {
					$importe_item = get_post_meta( $viaje_item->ID, '_qv_importe_total', true );
				}
				if ( '' === $importe_item || null === $importe_item ) {
					$importe_item = get_post_meta( $viaje_item->ID, '_qv_importe', true );
				}
				if ( '' !== $importe_item && null !== $importe_item && is_numeric( $importe_item ) ) {
					if ( 'cancelado' !== $est_item ) {
						$gastos += floatval( $importe_item );
					}
					if ( 'finalizado' === $est_item ) {
						$gastos_finalizados += floatval( $importe_item );
					}
				}
			}
		}

		ob_start();
		?>
		<div class="qv-front">
			<?php $this->render_nav( 'mis-viajes' ); ?>

			<header class="qv-front-header">
				<div>
					<h1 class="qv-front-title"><?php echo esc_html( $titulo ); ?> <span class="qv-role-chip"><?php echo esc_html( $rol ); ?></span></h1>
					<p class="qv-front-subtitle"><?php echo esc_html( $subtitulo ); ?></p>
				</div>
				<?php echo wp_kses_post( $boton ); ?>
			</header>

			<?php $this->render_notices(); ?>

			<?php if ( $es_empresa ) : ?>
				<div class="qv-period-filter" role="group" aria-label="Filtrar viajes por período">
					<span class="qv-period-label">Período</span>
					<?php foreach ( [ 'todo' => 'Todo', '15' => 'Últimos 15 días', '30' => 'Últimos 30 días' ] as $val => $label ) : ?>
						<a class="qv-period-link<?php echo $periodo === $val ? ' is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'qv_periodo', $val, self::page_url( 'mis-viajes' ) ) ); ?>"<?php echo $periodo === $val ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<div class="qv-stats<?php echo $es_empresa ? ' qv-stats-4' : ''; ?>">
				<div class="qv-stat-card">
					<span class="qv-stat-value"><?php echo (int) $total_viajes; ?></span>
					<span class="qv-stat-label">Viajes totales</span>
				</div>
				<div class="qv-stat-card">
					<span class="qv-stat-value"><?php echo (int) $proximos; ?></span>
					<span class="qv-stat-label">Pendientes / próximos</span>
				</div>
				<div class="qv-stat-card">
					<span class="qv-stat-value"><?php echo (int) $finalizados; ?></span>
					<span class="qv-stat-label">Finalizados</span>
				</div>
				<?php if ( $es_empresa ) : ?>
					<div class="qv-stat-card qv-stat-card-gastos">
						<span class="qv-stat-value">$<?php echo esc_html( number_format( $gastos, 2, ',', '.' ) ); ?></span>
						<span class="qv-stat-label"><?php echo 'todo' === $periodo ? 'Gastos hasta el momento' : 'Gastos del período'; ?></span>
						<span class="qv-stat-note">Finalizados: $<?php echo esc_html( number_format( $gastos_finalizados, 2, ',', '.' ) ); ?></span>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( empty( $viajes ) ) : ?>
				<div class="qv-front-card qv-empty-state">
					<h2><?php echo esc_html( $vacio_titulo ); ?></h2>
					<p><?php echo esc_html( $vacio_texto ); ?></p>
					<?php if ( $es_empresa ) : ?>
						<a class="qv-btn qv-btn-primary" href="<?php echo esc_url( self::page_url( 'solicitar-viaje' ) ); ?>">Crear viaje para un empleado</a>
					<?php elseif ( self::es_pasajero( $user ) ) : ?>
						<a class="qv-btn qv-btn-primary" href="<?php echo esc_url( self::page_url( 'solicitar-viaje' ) ); ?>">Solicitar mi primer viaje</a>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<?php $this->render_lista_viajes( $viajes, $contexto ); ?>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	private function obtener_viajes_conductor( $uid ) {
		$viajes = $this->obtener_viajes( '_qv_conductor', $uid );
		return array_values( array_filter( $viajes, function ( $viaje ) {
			$estado = get_post_meta( $viaje->ID, '_qv_estado', true );
			/* El conductor solo ve viajes autorizados (programados o posteriores), nunca pendientes */
			return '' !== $estado && 'pendiente' !== $estado;
		} ) );
	}

	private function filtrar_viajes_periodo( $viajes, $dias ) {
		$dias = intval( $dias );
		if ( $dias <= 0 ) {
			return $viajes;
		}
		$hoy    = current_time( 'Y-m-d' );
		$inicio = gmdate( 'Y-m-d', strtotime( '-' . ( $dias - 1 ) . ' days', current_time( 'timestamp' ) ) );
		$res    = [];
		foreach ( $viajes as $viaje ) {
			$fecha = get_post_meta( $viaje->ID, '_qv_fecha', true );
			if ( ! $fecha ) {
				$fecha = get_the_date( 'Y-m-d', $viaje );
			}
			if ( $fecha >= $inicio && $fecha <= $hoy ) {
				$res[] = $viaje;
			}
		}
		return $res;
	}

	private function obtener_viajes( $meta_key, $uid ) {
		return get_posts( [
			'post_type'      => 'viaje',
			'post_status'    => [ 'publish', 'private' ],
			'posts_per_page' => -1,
			'meta_key'       => $meta_key,
			'meta_value'     => intval( $uid ),
			'orderby'        => 'date',
			'order'          => 'DESC',
		] );
	}

	private function obtener_todos_viajes() {
		return get_posts( [
			'post_type'      => 'viaje',
			'post_status'    => [ 'publish', 'private' ],
			'posts_per_page' => 200,
			'orderby'        => 'date',
			'order'          => 'DESC',
		] );
	}

	private function datos_tarjeta_viaje( $viaje, $contexto ) {
		$id           = $viaje->ID;
		$estado       = get_post_meta( $id, '_qv_estado', true );
		$fecha        = get_post_meta( $id, '_qv_fecha', true );
		$hora         = get_post_meta( $id, '_qv_hora', true );
		$origen       = get_post_meta( $id, '_qv_origen', true );
		$destino      = get_post_meta( $id, '_qv_destino', true );
		$pasajero_id  = intval( get_post_meta( $id, '_qv_pasajero', true ) );
		$empresa_id   = intval( get_post_meta( $id, '_qv_empresa', true ) );
		$conductor_id = intval( get_post_meta( $id, '_qv_conductor', true ) );
		$pasajero     = $pasajero_id ? get_userdata( $pasajero_id ) : null;
		$empresa      = $empresa_id ? get_userdata( $empresa_id ) : null;
		$conductor    = $conductor_id ? get_userdata( $conductor_id ) : null;
		$total        = get_post_meta( $id, '_qv_total_general', true );
		if ( '' === $total || null === $total ) {
			$total = get_post_meta( $id, '_qv_importe_total', true );
		}
		if ( '' === $total || null === $total ) {
			$total = get_post_meta( $id, '_qv_importe', true );
		}

		$fecha_txt = '-';
		if ( $fecha ) {
			$ts = strtotime( $fecha );
			if ( $ts ) {
				$fecha_txt = date_i18n( 'd/m/Y', $ts );
			}
		}

		$estado_label = $estado ? QV_Viajes_Utils::get_label_estado( $estado ) : 'Pendiente';
		$estado_key   = $estado ? $estado : 'pendiente';
		$total_txt    = ( $total !== '' && $total !== null && is_numeric( $total ) )
			? 'ARS $' . number_format( floatval( $total ), 2, ',', '.' )
			: 'A confirmar';

		$direcciones = QV_Viajes_Utils::formatear_origen_destino( $origen, $destino );

		$detalles = [];
		if ( 'conductor' === $contexto ) {
			$detalles[] = 'Pasajero: ' . ( $pasajero ? $pasajero->display_name : '—' );
			$detalles[] = 'Empresa: ' . ( $empresa ? $empresa->display_name : '—' );
		} elseif ( 'empresa' === $contexto ) {
			$detalles[] = 'Pasajero: ' . ( $pasajero ? $pasajero->display_name : '—' );
			$detalles[] = 'Conductor: ' . ( $conductor ? $conductor->display_name : 'Sin asignar' );
		} elseif ( 'admin' === $contexto ) {
			$detalles[] = 'Pasajero: ' . ( $pasajero ? $pasajero->display_name : '—' );
			$detalles[] = 'Empresa: ' . ( $empresa ? $empresa->display_name : '—' );
			$detalles[] = 'Conductor: ' . ( $conductor ? $conductor->display_name : 'Sin asignar' );
		} else {
			if ( $conductor ) {
				$linea = 'Conductor: ' . $conductor->display_name;
				$patente = get_user_meta( $conductor_id, 'patente', true );
				if ( $patente ) {
					$linea .= ' · Patente ' . $patente;
				}
				$detalles[] = $linea;
			}
		}

		return [
			'id'            => $id,
			'estado_key'    => $estado_key,
			'estado_label'  => $estado_label,
			'fecha_txt'     => $fecha_txt,
			'hora_txt'      => $hora ? $hora . ' hs' : '',
			'origen_txt'    => $direcciones[0],
			'destino_txt'   => $direcciones[1],
			'detalles'      => $detalles,
			'total_txt'     => $total_txt,
			'permalink'     => get_permalink( $viaje ),
		];
	}

	private function render_lista_viajes( $viajes, $contexto = 'pasajero' ) {
		$tarjetas_html = '';
		foreach ( $viajes as $viaje ) {
			ob_start();
			$this->render_template( 'trip-card', $this->datos_tarjeta_viaje( $viaje, $contexto ) );
			$tarjetas_html .= ob_get_clean();
		}
		$this->render_template( 'lista-viajes', [ 'tarjetas_html' => $tarjetas_html ] );
	}

	/* -----------------------------------------------------------------
	 * Solicitar viaje
	 * ----------------------------------------------------------------- */
	public function shortcode_solicitar_viaje() {
		if ( ! is_user_logged_in() ) {
			ob_start();
			$this->render_acceso_requerido();
			return ob_get_clean();
		}

		$user        = wp_get_current_user();
		$es_pasajero = self::es_pasajero( $user );
		$es_empresa  = self::es_empresa( $user );
		if ( ! $es_pasajero && ! $es_empresa ) {
			ob_start();
			$this->render_acceso_requerido( 'Esta sección es para usuarios pasajeros o empresas.' );
			return ob_get_clean();
		}

		$uid        = $user->ID;
		$empresa_id = $es_empresa ? $uid : intval( get_user_meta( $uid, 'empresa_id', true ) );
		$empresa    = $empresa_id ? get_userdata( $empresa_id ) : null;
		$empleados  = $es_empresa ? get_users( [
			'role'       => 'pasajero',
			'meta_key'   => 'empresa_id',
			'meta_value' => $empresa_id,
			'orderby'    => 'display_name',
			'order'      => 'ASC',
		] ) : [];

		$mensaje_error = '';
		if ( $es_empresa ) {
			if ( empty( $empleados ) ) {
				$mensaje_error = 'No hay pasajeros registrados en tu empresa. El administrador debe crear o asignar pasajeros antes de poder crear viajes.';
			}
		} elseif ( ! $empresa || ! in_array( 'empresa', (array) $empresa->roles, true ) ) {
			$mensaje_error = 'Tu cuenta no tiene una empresa asignada. Contactá al administrador para poder solicitar viajes.';
		}

		$titulo_form    = $es_empresa ? 'Nuevo viaje para un empleado' : 'Solicitar viaje';
		$subtitulo_form = $es_empresa
			? 'Creá un viaje para un pasajero de tu empresa. El administrador lo revisará y autorizará.'
			: 'Completá los datos del traslado. El importe es estimado y puede variar según recargos.';

		ob_start();
		?>
		<div class="qv-front">
			<?php $this->render_nav( 'solicitar-viaje' ); ?>

			<header class="qv-front-header">
				<div>
					<h1 class="qv-front-title"><?php echo esc_html( $titulo_form ); ?></h1>
					<p class="qv-front-subtitle"><?php echo esc_html( $subtitulo_form ); ?></p>
				</div>
				<?php if ( $es_empresa ) : ?>
					<a class="qv-btn qv-btn-secondary" href="<?php echo esc_url( self::page_url( 'mis-viajes' ) ); ?>">Volver a mis viajes</a>
				<?php endif; ?>
			</header>

			<?php $this->render_notices(); ?>

			<?php if ( $mensaje_error ) : ?>
				<div class="qv-front-card">
					<div class="qv-notice qv-notice-error"><?php echo esc_html( $mensaje_error ); ?></div>
				</div>
			<?php else : ?>
				<form method="post" class="qv-form qv-request-layout" id="qvSolicitudForm" novalidate>
					<?php wp_nonce_field( 'qv_front_solicitud', 'qv_front_nonce' ); ?>
					<input type="hidden" name="qv_front_action" value="solicitud">
					<input type="hidden" name="qvf_origen_lat" id="qvf_origen_lat" value="">
					<input type="hidden" name="qvf_origen_lng" id="qvf_origen_lng" value="">
					<input type="hidden" name="qvf_destino_lat" id="qvf_destino_lat" value="">
					<input type="hidden" name="qvf_destino_lng" id="qvf_destino_lng" value="">
					<input type="hidden" name="qvf_distancia" id="qvf_distancia" value="0">

					<div class="qv-front-card">
						<h2 class="qv-card-title">Datos del viaje</h2>

						<?php if ( $es_empresa ) : ?>
							<div class="qv-field">
								<label for="qvf_pasajero">Pasajero / Empleado</label>
								<select id="qvf_pasajero" name="qvf_pasajero" required>
									<option value="">— Seleccioná un empleado —</option>
									<?php foreach ( $empleados as $empleado ) : ?>
										<option value="<?php echo esc_attr( $empleado->ID ); ?>" <?php selected( (int) $this->old( 'qvf_pasajero', 0 ), (int) $empleado->ID ); ?>>
											<?php echo esc_html( $empleado->display_name ? $empleado->display_name : $empleado->user_login ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>
						<?php endif; ?>

						<div class="qv-form-grid qv-form-grid-2">
							<div class="qv-field">
								<label for="qvf_fecha">Fecha</label>
								<input type="date" id="qvf_fecha" name="qvf_fecha" value="<?php echo esc_attr( $this->old( 'qvf_fecha' ) ); ?>" min="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" required>
							</div>
							<div class="qv-field">
								<label for="qvf_hora">Hora</label>
								<input type="time" id="qvf_hora" name="qvf_hora" value="<?php echo esc_attr( $this->old( 'qvf_hora' ) ); ?>" required>
							</div>
						</div>

						<div class="qv-field qv-autocomplete-field">
							<label for="qvf_origen">Origen</label>
							<input type="text" id="qvf_origen" name="qvf_origen" value="<?php echo esc_attr( $this->old( 'qvf_origen' ) ); ?>" placeholder="Dirección, localidad o punto de referencia" autocomplete="off" required>
						</div>
						<div class="qv-field qv-autocomplete-field">
							<label for="qvf_destino">Destino</label>
							<input type="text" id="qvf_destino" name="qvf_destino" value="<?php echo esc_attr( $this->old( 'qvf_destino' ) ); ?>" placeholder="Dirección, localidad o punto de referencia" autocomplete="off" required>
						</div>

						<div class="qv-field">
							<label for="qvf_observaciones">Observaciones <span class="qv-optional">(opcional)</span></label>
							<textarea id="qvf_observaciones" name="qvf_observaciones" rows="4" placeholder="Cantidad de pasajeros, equipaje, horario de regreso, etc."><?php echo esc_textarea( $this->old( 'qvf_observaciones' ) ); ?></textarea>
						</div>

						<p class="qv-request-empresa">
							Empresa: <strong><?php echo esc_html( $empresa->display_name ); ?></strong>
							<?php if ( $es_empresa ) : ?>
								· El viaje quedará pendiente de autorización.
							<?php endif; ?>
						</p>

						<div class="qv-form-actions">
							<button type="submit" class="qv-btn qv-btn-primary"><?php echo $es_empresa ? 'Crear viaje' : 'Enviar solicitud'; ?></button>
						</div>
					</div>

					<aside class="qv-front-card qv-estimate-card" aria-live="polite">
						<h2 class="qv-card-title">Estimación</h2>
						<div class="qv-estimate-row">
							<span>Distancia</span>
							<strong id="qvf-distancia-text">— km</strong>
						</div>
						<div class="qv-estimate-row">
							<span>Importe estimado</span>
							<strong id="qvf-importe-text">—</strong>
						</div>
						<p class="qv-estimate-note" id="qvf-estimate-note">Seleccioná origen y destino para calcular la distancia.</p>
						<p class="qv-estimate-note">El importe final puede incluir recargos adicionales (viaje corto, peajes, etc.).</p>
					</aside>
				</form>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/* -----------------------------------------------------------------
	 * Mi perfil
	 * ----------------------------------------------------------------- */
	private function render_campos_personales( $user ) {
		$uid          = $user->ID;
		$es_pasajero  = self::es_pasajero( $user );
		$es_conductor = self::es_conductor( $user );
		$telefono     = $this->old( 'qv_perf_telefono', $es_conductor ? get_user_meta( $uid, 'celular', true ) : get_user_meta( $uid, 'telefono', true ) );
		$nombre       = $this->old( 'qv_perf_nombre', $user->first_name ? $user->first_name : ( self::es_admin( $user ) ? $user->display_name : '' ) );
		$apellido     = $this->old( 'qv_perf_apellido', $user->last_name );
		$label_tel    = $es_conductor ? 'Celular' : 'Teléfono';
		$empresa_nombre = 'Sin empresa asignada';
		if ( $es_pasajero ) {
			$empresa_id = intval( get_user_meta( $uid, 'empresa_id', true ) );
			$empresa    = $empresa_id ? get_userdata( $empresa_id ) : null;
			if ( $empresa && in_array( 'empresa', (array) $empresa->roles, true ) ) {
				$empresa_nombre = $empresa->display_name;
			}
		}
		?>
		<div class="qv-form-grid qv-form-grid-2">
			<div class="qv-field">
				<label for="qv_perf_nombre">Nombre</label>
				<input type="text" id="qv_perf_nombre" name="qv_perf_nombre" value="<?php echo esc_attr( $nombre ); ?>" autocomplete="given-name" required>
			</div>
			<div class="qv-field">
				<label for="qv_perf_apellido">Apellido</label>
				<input type="text" id="qv_perf_apellido" name="qv_perf_apellido" value="<?php echo esc_attr( $apellido ); ?>" autocomplete="family-name">
			</div>
		</div>

		<div class="qv-form-grid qv-form-grid-2">
			<div class="qv-field">
				<label for="qv_perf_telefono"><?php echo esc_html( $label_tel ); ?><?php echo $es_pasajero ? '' : ' <span class="qv-optional">(opcional)</span>'; ?></label>
				<input type="text" id="qv_perf_telefono" name="qv_perf_telefono" value="<?php echo esc_attr( $telefono ); ?>" autocomplete="tel"<?php echo ( $es_pasajero || $es_conductor ) ? ' required' : ''; ?>>
			</div>
			<div class="qv-field">
				<label>Email</label>
				<input type="email" value="<?php echo esc_attr( $user->user_email ); ?>" disabled>
			</div>
		</div>

		<?php if ( $es_pasajero ) : ?>
			<div class="qv-field">
				<label>Empresa</label>
				<input type="text" value="<?php echo esc_attr( $empresa_nombre ); ?>" disabled>
			</div>
		<?php elseif ( self::es_admin( $user ) ) : ?>
			<p class="qv-estimate-note">Estás viendo el perfil desde el frontend como administrador para probar el flujo.</p>
		<?php endif; ?>
		<?php
	}

	private function render_campos_conductor( $uid ) {
		$foto_id  = intval( get_user_meta( $uid, 'foto_auto', true ) );
		$foto_url = $foto_id ? wp_get_attachment_url( $foto_id ) : '';

		$campos = [
			'dni'                  => [ 'label' => 'Número de DNI', 'type' => 'number' ],
			'direccion'            => [ 'label' => 'Dirección', 'type' => 'text' ],
			'registro'             => [ 'label' => 'Registro habilitante', 'type' => 'text' ],
			'registro_vencimiento' => [ 'label' => 'Vencimiento del registro', 'type' => 'date' ],
			'marca'                => [ 'label' => 'Marca', 'type' => 'text' ],
			'modelo'               => [ 'label' => 'Modelo', 'type' => 'text' ],
			'patente'              => [ 'label' => 'Patente', 'type' => 'text' ],
			'anio'                 => [ 'label' => 'Año', 'type' => 'number' ],
		];
		?>
		<h2 class="qv-card-title qv-card-title-separated">Datos del conductor y del vehículo</h2>

		<div class="qv-form-grid qv-form-grid-2">
			<?php foreach ( $campos as $key => $config ) :
				$valor = $this->old( 'qv_perf_' . $key, get_user_meta( $uid, $key, true ) );
			?>
				<div class="qv-field">
					<label for="qv_perf_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $config['label'] ); ?></label>
					<input type="<?php echo esc_attr( $config['type'] ); ?>" id="qv_perf_<?php echo esc_attr( $key ); ?>" name="qv_perf_<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $valor ); ?>">
				</div>
			<?php endforeach; ?>
		</div>

		<div class="qv-field">
			<label>Aire acondicionado</label>
			<label class="qv-radio-inline"><input type="radio" name="qv_perf_aire" value="si" <?php checked( $this->old( 'qv_perf_aire', get_user_meta( $uid, 'aire', true ) ), 'si' ); ?>> Sí</label>
			<label class="qv-radio-inline"><input type="radio" name="qv_perf_aire" value="no" <?php checked( $this->old( 'qv_perf_aire', get_user_meta( $uid, 'aire', true ) ), 'no' ); ?>> No</label>
		</div>

		<div class="qv-field">
			<label for="qv_perf_foto_auto">Foto del vehículo</label>
			<?php if ( $foto_url ) : ?>
				<div class="qv-photo-current">
					<img class="qv-vehicle-photo" src="<?php echo esc_url( $foto_url ); ?>" alt="Foto del vehículo">
					<label class="qv-radio-inline"><input type="checkbox" name="qv_perf_delete_foto_auto" value="1"> Eliminar foto actual</label>
				</div>
			<?php endif; ?>
			<input type="file" id="qv_perf_foto_auto" name="qv_perf_foto_auto" accept="image/*">
			<p class="qv-estimate-note">Podés subir una foto del vehículo o reemplazar la actual.</p>
		</div>
		<?php
	}

	public function shortcode_mi_perfil() {
		if ( ! is_user_logged_in() ) {
			ob_start();
			$this->render_acceso_requerido();
			return ob_get_clean();
		}

		$user = wp_get_current_user();
		$uid  = $user->ID;
		$rol  = self::rol_etiqueta( $user );
		$es_empresa   = self::es_empresa( $user );
		$es_conductor = self::es_conductor( $user );

		$empresa_nombre = 'Sin empresa asignada';
		if ( self::es_pasajero( $user ) ) {
			$empresa_id = intval( get_user_meta( $uid, 'empresa_id', true ) );
			$empresa    = $empresa_id ? get_userdata( $empresa_id ) : null;
			if ( $empresa && in_array( 'empresa', (array) $empresa->roles, true ) ) {
				$empresa_nombre = $empresa->display_name;
			}
		} elseif ( $es_empresa ) {
			$empresa_nombre = $user->display_name;
		}

		$side_linea = '';
		if ( $es_conductor ) {
			$marca   = get_user_meta( $uid, 'marca', true );
			$modelo  = get_user_meta( $uid, 'modelo', true );
			$patente = get_user_meta( $uid, 'patente', true );
			$vehiculo = trim( $marca . ' ' . $modelo );
			if ( $vehiculo || $patente ) {
				$side_linea = trim( $vehiculo . ( $patente ? ' · ' . $patente : '' ) );
			}
		} elseif ( $es_empresa ) {
			$tarifa = get_user_meta( $uid, 'importe_km_empresa', true );
			$tarifa_txt = ( $tarifa !== '' && $tarifa !== null && is_numeric( $tarifa ) )
				? '$' . number_format( floatval( $tarifa ), 2, ',', '.' ) . ' / km'
				: 'Tarifa general del sistema';
			$side_linea = 'Tarifa: ' . $tarifa_txt;
		} elseif ( self::es_pasajero( $user ) ) {
			$side_linea = $empresa_nombre;
		} elseif ( self::es_admin( $user ) ) {
			$side_linea = 'Vista de prueba del frontend';
		}

		ob_start();
		?>
		<div class="qv-front">
			<?php $this->render_nav( 'mi-perfil' ); ?>

			<header class="qv-front-header">
				<div>
					<h1 class="qv-front-title">Mi perfil <span class="qv-role-chip"><?php echo esc_html( $rol ); ?></span></h1>
					<p class="qv-front-subtitle">Actualizá tus datos de contacto y contraseña.</p>
				</div>
			</header>

			<?php $this->render_notices(); ?>

			<div class="qv-profile-layout">
				<form method="post" enctype="multipart/form-data" class="qv-form qv-front-card">
					<?php wp_nonce_field( 'qv_front_perfil', 'qv_front_nonce' ); ?>
					<input type="hidden" name="qv_front_action" value="perfil">

					<?php if ( $es_empresa ) : ?>
						<h2 class="qv-card-title">Datos de la empresa</h2>
						<div class="qv-field">
							<label for="qv_perf_empresa_nombre">Nombre de la empresa</label>
							<input type="text" id="qv_perf_empresa_nombre" name="qv_perf_empresa_nombre" value="<?php echo esc_attr( $this->old( 'qv_perf_empresa_nombre', $user->display_name ) ); ?>" required>
						</div>
						<div class="qv-form-grid qv-form-grid-2">
							<div class="qv-field">
								<label for="qv_perf_telefono">Teléfono de contacto</label>
								<input type="text" id="qv_perf_telefono" name="qv_perf_telefono" value="<?php echo esc_attr( $this->old( 'qv_perf_telefono', get_user_meta( $uid, 'telefono', true ) ) ); ?>" autocomplete="tel">
							</div>
							<div class="qv-field">
								<label>Email</label>
								<input type="email" value="<?php echo esc_attr( $user->user_email ); ?>" disabled>
							</div>
						</div>
						<div class="qv-field">
							<label>Tarifa por km</label>
							<input type="text" value="<?php echo esc_attr( $side_linea ); ?>" disabled>
						</div>
					<?php else : ?>
						<h2 class="qv-card-title">Datos personales</h2>
						<?php $this->render_campos_personales( $user ); ?>
						<?php if ( $es_conductor ) : ?>
							<?php $this->render_campos_conductor( $uid ); ?>
						<?php endif; ?>
					<?php endif; ?>

					<h2 class="qv-card-title qv-card-title-separated">Cambiar contraseña <span class="qv-optional">(opcional)</span></h2>
					<div class="qv-form-grid qv-form-grid-2">
						<div class="qv-field">
							<label for="qv_perf_pass">Nueva contraseña</label>
							<input type="password" id="qv_perf_pass" name="qv_perf_pass" autocomplete="new-password" minlength="6">
						</div>
						<div class="qv-field">
							<label for="qv_perf_pass2">Repetir contraseña</label>
							<input type="password" id="qv_perf_pass2" name="qv_perf_pass2" autocomplete="new-password" minlength="6">
						</div>
					</div>

					<div class="qv-form-actions">
						<button type="submit" class="qv-btn qv-btn-primary">Guardar cambios</button>
						<?php if ( self::es_admin( $user ) ) : ?>
							<a class="qv-btn qv-btn-secondary" href="<?php echo esc_url( admin_url() ); ?>">Ir al admin</a>
						<?php endif; ?>
					</div>
				</form>

				<aside class="qv-front-card qv-profile-side">
					<img class="qv-profile-avatar" src="<?php echo esc_url( get_avatar_url( $uid, [ 'size' => 120 ] ) ); ?>" alt="<?php echo esc_attr( $user->display_name ); ?>" width="120" height="120">
					<h2 class="qv-profile-name"><?php echo esc_html( $user->display_name ); ?></h2>
					<p class="qv-profile-email"><?php echo esc_html( $user->user_email ); ?></p>
					<p class="qv-profile-empresa"><span class="qv-role-chip"><?php echo esc_html( $rol ); ?></span></p>
					<?php if ( $side_linea ) : ?>
						<p class="qv-profile-empresa"><?php echo esc_html( $side_linea ); ?></p>
					<?php endif; ?>
					<a class="qv-btn qv-btn-secondary" href="<?php echo esc_url( wp_logout_url( add_query_arg( 'qv_msg', 'logout', self::page_url( 'ingresar' ) ) ) ); ?>">Cerrar sesión</a>
				</aside>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
}
