<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Capa de abstracción del proveedor de mapas.
 *
 * Proveedores soportados:
 *  - google : Google Maps Places + Distance Matrix (requiere API Key)
 *  - osm    : OpenStreetMap (tiles Leaflet + Nominatim para geocodificar + OSRM para rutas)
 */
class QV_Map_Provider {

	const AJAX_NONCE = 'qv_mapa';

	public static function init() {
		add_action( 'wp_ajax_qv_mapa_geocode', [ __CLASS__, 'ajax_geocode' ] );
		add_action( 'wp_ajax_qv_mapa_route', [ __CLASS__, 'ajax_route' ] );
	}

	/** Proveedor activo: 'google' u 'osm'. */
	public static function provider() {
		$provider = QV_Settings_Page::get( 'map_provider', 'google' );
		return in_array( $provider, [ 'google', 'osm' ], true ) ? $provider : 'google';
	}

	public static function is_google() {
		return self::provider() === 'google';
	}

	public static function is_osm() {
		return self::provider() === 'osm';
	}

	/**
	 * Países disponibles para limitar las búsquedas de direcciones.
	 * Se puede extender con el filtro qv_map_countries.
	 */
	public static function countries() {
		$countries = [
			'AR' => 'Argentina',
			'BO' => 'Bolivia',
			'BR' => 'Brasil',
			'CA' => 'Canadá',
			'CL' => 'Chile',
			'CO' => 'Colombia',
			'CR' => 'Costa Rica',
			'CU' => 'Cuba',
			'EC' => 'Ecuador',
			'SV' => 'El Salvador',
			'ES' => 'España',
			'US' => 'Estados Unidos',
			'GT' => 'Guatemala',
			'HN' => 'Honduras',
			'MX' => 'México',
			'NI' => 'Nicaragua',
			'PA' => 'Panamá',
			'PY' => 'Paraguay',
			'PE' => 'Perú',
			'PR' => 'Puerto Rico',
			'DO' => 'República Dominicana',
			'UY' => 'Uruguay',
			'VE' => 'Venezuela',
		];
		return apply_filters( 'qv_map_countries', $countries );
	}

	/**
	 * Código ISO del país configurado (ej. AR). Vacío = sin límite.
	 */
	public static function country() {
		$code = strtoupper( trim( (string) QV_Settings_Page::get( 'map_country', 'AR' ) ) );
		$code = preg_replace( '/[^A-Z]/', '', $code );
		if ( '' === $code || 'NONE' === $code || 'GLOBAL' === $code ) {
			return '';
		}
		if ( 2 !== strlen( $code ) ) {
			$code = 'AR';
		}
		return apply_filters( 'qv_map_country', $code );
	}

	/** Nombre del país configurado (ej. Argentina). */
	public static function country_name() {
		$code = self::country();
		if ( '' === $code ) {
			return '';
		}
		$countries = self::countries();
		return isset( $countries[ $code ] ) ? $countries[ $code ] : $code;
	}

	public static function nominatim_url() {
		$url = trim( (string) QV_Settings_Page::get( 'osm_nominatim_url', '' ) );
		if ( '' === $url ) {
			$url = 'https://nominatim.openstreetmap.org';
		}
		return untrailingslashit( apply_filters( 'qv_osm_nominatim_url', $url ) );
	}

	public static function osrm_url() {
		$url = trim( (string) QV_Settings_Page::get( 'osm_osrm_url', '' ) );
		if ( '' === $url ) {
			$url = 'https://router.project-osrm.org';
		}
		return untrailingslashit( apply_filters( 'qv_osm_osrm_url', $url ) );
	}

	public static function tiles_url() {
		return apply_filters( 'qv_osm_tiles_url', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png' );
	}

	/** Cabecera User-Agent requerida por la política de uso de Nominatim. */
	private static function user_agent() {
		$version = defined( 'QV_VERSION' ) ? QV_VERSION : '1.0';
		return 'QuieroViajes/' . $version . '; ' . home_url( '/' );
	}

	/** Valida nonce y sesión en los endpoints AJAX del mapa. */
	private static function verify_ajax() {
		if ( ! check_ajax_referer( self::AJAX_NONCE, 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => 'Nonce inválido.' ], 403 );
		}
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => 'No autorizado.' ], 403 );
		}
	}

	/**
	 * Geocodifica una dirección con Nominatim (OSM).
	 *
	 * @param string $query Texto a buscar.
	 * @return array Lista de ['label' => string, 'lat' => float, 'lng' => float].
	 */
	public static function geocode( $query ) {
		$query     = sanitize_text_field( $query );
		if ( strlen( $query ) < 3 ) {
			return [];
		}

		$country   = self::country();
		$cache_key = 'qv_geo_' . md5( strtolower( $query ) . '|' . $country );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$args = [
			'q'               => $query,
			'format'          => 'jsonv2',
			'limit'           => 6,
			'addressdetails'  => 0,
			'accept-language' => 'es',
		];
		if ( '' !== $country ) {
			$args['countrycodes'] = strtolower( $country );
		}

		$url = add_query_arg(
			$args,
			self::nominatim_url() . '/search'
		);

		$response = wp_remote_get(
			$url,
			[
				'timeout' => 8,
				'headers' => [ 'User-Agent' => self::user_agent() ],
			]
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return [];
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) ) {
			return [];
		}

		$results = [];
		foreach ( $body as $item ) {
			if ( empty( $item['lat'] ) || empty( $item['lon'] ) || empty( $item['display_name'] ) ) {
				continue;
			}
			$results[] = [
				'label' => (string) $item['display_name'],
				'lat'   => (float) $item['lat'],
				'lng'   => (float) $item['lon'],
			];
		}

		set_transient( $cache_key, $results, 12 * HOUR_IN_SECONDS );
		return $results;
	}

	/**
	 * Calcula distancia y geometría de ruta en auto con OSRM.
	 *
	 * @return array|null ['distance' => metros, 'duration' => segundos, 'geometry' => [[lat,lng], ...]]
	 */
	public static function route( $origin_lat, $origin_lng, $dest_lat, $dest_lng ) {
		$origin_lat = floatval( $origin_lat );
		$origin_lng = floatval( $origin_lng );
		$dest_lat   = floatval( $dest_lat );
		$dest_lng   = floatval( $dest_lng );

		$coords    = sprintf( '%.6F,%.6F;%.6F,%.6F', $origin_lng, $origin_lat, $dest_lng, $dest_lat );
		$cache_key = 'qv_route_' . md5( $coords );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$url = self::osrm_url() . '/route/v1/driving/' . $coords . '?overview=full&geometries=geojson&steps=false';

		$response = wp_remote_get(
			$url,
			[
				'timeout' => 10,
				'headers' => [ 'User-Agent' => self::user_agent() ],
			]
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['routes'][0]['distance'] ) ) {
			return null;
		}

		$route    = $body['routes'][0];
		$geometry = [];
		if ( ! empty( $route['geometry']['coordinates'] ) && is_array( $route['geometry']['coordinates'] ) ) {
			foreach ( $route['geometry']['coordinates'] as $pair ) {
				if ( isset( $pair[0], $pair[1] ) ) {
					$geometry[] = [ (float) $pair[1], (float) $pair[0] ];
				}
			}
		}

		$result = [
			'distance' => (float) $route['distance'],
			'duration' => isset( $route['duration'] ) ? (float) $route['duration'] : 0.0,
			'geometry' => $geometry,
		];

		set_transient( $cache_key, $result, WEEK_IN_SECONDS );
		return $result;
	}

	public static function ajax_geocode() {
		self::verify_ajax();
		$query = isset( $_REQUEST['q'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['q'] ) ) : '';
		wp_send_json_success( self::geocode( $query ) );
	}

	public static function ajax_route() {
		self::verify_ajax();

		$origin_lat = isset( $_REQUEST['origin_lat'] ) ? floatval( wp_unslash( $_REQUEST['origin_lat'] ) ) : 0;
		$origin_lng = isset( $_REQUEST['origin_lng'] ) ? floatval( wp_unslash( $_REQUEST['origin_lng'] ) ) : 0;
		$dest_lat   = isset( $_REQUEST['dest_lat'] ) ? floatval( wp_unslash( $_REQUEST['dest_lat'] ) ) : 0;
		$dest_lng   = isset( $_REQUEST['dest_lng'] ) ? floatval( wp_unslash( $_REQUEST['dest_lng'] ) ) : 0;

		if ( ! $origin_lat || ! $origin_lng || ! $dest_lat || ! $dest_lng ) {
			wp_send_json_error( [ 'message' => 'Faltan coordenadas.' ], 422 );
		}

		$route = self::route( $origin_lat, $origin_lng, $dest_lat, $dest_lng );
		if ( ! $route ) {
			wp_send_json_error( [ 'message' => 'No se pudo calcular la ruta.' ], 502 );
		}

		wp_send_json_success( $route );
	}
}
