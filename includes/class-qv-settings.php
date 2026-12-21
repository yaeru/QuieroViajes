<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class QV_Settings_Page {

	const OPTION_GROUP = 'qv_settings_group';
	const PAGE_SLUG    = 'qv-settings';

	public function __construct() {
		add_action( 'admin_menu', [ $this, 'add_settings_page' ], 12 );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
	}

	/** Defaults de todas las opciones del plugin (sin prefijo qv_). */
	public static function defaults() {
		return [
			'google_maps_api_key'        => '',
			'map_provider'               => 'google',
			'map_country'                => 'AR',
			'osm_nominatim_url'          => 'https://nominatim.openstreetmap.org',
			'osm_osrm_url'               => 'https://router.project-osrm.org',
			'adicional_viaje_corto'      => 0,
			'umbral_viaje_corto'         => 10,
			'importe_km_default'         => 0,
			'email_admin_notificaciones' => '',
			'debug_mails'                => 0,
		];
	}

	/** Lee una opción del plugin. Ej: QV_Settings_Page::get( 'importe_km_default' ) */
	public static function get( $key, $default = null ) {
		$defaults = self::defaults();
		if ( null === $default ) {
			$default = array_key_exists( $key, $defaults ) ? $defaults[ $key ] : '';
		}
		return get_option( 'qv_' . $key, $default );
	}

	/* Añadir submenú dentro de "Quiero Viajes" */
	public function add_settings_page() {
		add_submenu_page(
			'quiero-viajes',
			'Ajustes de Quiero Viajes',
			'Ajustes',
			'manage_options',
			self::PAGE_SLUG,
			[ $this, 'render_settings_page' ]
		);
	}

	/* Registrar los ajustes */
	public function register_settings() {
		$defaults = self::defaults();

		register_setting( self::OPTION_GROUP, 'qv_google_maps_api_key', [
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => $defaults['google_maps_api_key'],
		] );

		register_setting( self::OPTION_GROUP, 'qv_map_provider', [
			'type'              => 'string',
			'sanitize_callback' => function( $v ) {
				return in_array( $v, [ 'google', 'osm' ], true ) ? $v : 'google';
			},
			'default'           => $defaults['map_provider'],
		] );

		register_setting( self::OPTION_GROUP, 'qv_map_country', [
			'type'              => 'string',
			'sanitize_callback' => function( $v ) {
				$v = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $v ) );
				if ( '' === $v ) {
					return ''; // Sin límite (global)
				}
				return 2 === strlen( $v ) ? $v : 'AR';
			},
			'default'           => $defaults['map_country'],
		] );

		register_setting( self::OPTION_GROUP, 'qv_osm_nominatim_url', [
			'type'              => 'string',
			'sanitize_callback' => function( $v ) use ( $defaults ) {
				$v = esc_url_raw( trim( (string) $v ) );
				return $v ? untrailingslashit( $v ) : $defaults['osm_nominatim_url'];
			},
			'default'           => $defaults['osm_nominatim_url'],
		] );

		register_setting( self::OPTION_GROUP, 'qv_osm_osrm_url', [
			'type'              => 'string',
			'sanitize_callback' => function( $v ) use ( $defaults ) {
				$v = esc_url_raw( trim( (string) $v ) );
				return $v ? untrailingslashit( $v ) : $defaults['osm_osrm_url'];
			},
			'default'           => $defaults['osm_osrm_url'],
		] );

		register_setting( self::OPTION_GROUP, 'qv_adicional_viaje_corto', [
			'type'              => 'number',
			'sanitize_callback' => 'floatval',
			'default'           => $defaults['adicional_viaje_corto'],
		] );

		register_setting( self::OPTION_GROUP, 'qv_umbral_viaje_corto', [
			'type'              => 'number',
			'sanitize_callback' => function( $v ) {
				$v = floatval( $v );
				return $v > 0 ? $v : 10;
			},
			'default'           => $defaults['umbral_viaje_corto'],
		] );

		register_setting( self::OPTION_GROUP, 'qv_importe_km_default', [
			'type'              => 'number',
			'sanitize_callback' => 'floatval',
			'default'           => $defaults['importe_km_default'],
		] );

		register_setting( self::OPTION_GROUP, 'qv_email_admin_notificaciones', [
			'type'              => 'string',
			'sanitize_callback' => function( $email ) {
				$email = sanitize_email( $email );
				return is_email( $email ) ? $email : '';
			},
			'default'           => $defaults['email_admin_notificaciones'],
		] );

		register_setting( self::OPTION_GROUP, 'qv_debug_mails', [
			'type'              => 'boolean',
			'sanitize_callback' => function( $v ) { return $v ? 1 : 0; },
			'default'           => $defaults['debug_mails'],
		] );
	}

	private function tabs() {
		return [
			'general'        => 'General',
			'tarifas'        => 'Tarifas',
			'mapa'           => 'Mapa',
			'notificaciones' => 'Notificaciones',
		];
	}

	/* Renderizar la página de ajustes */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) return;

		$tabs   = $this->tabs();
		$active = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general';
		if ( ! isset( $tabs[ $active ] ) ) $active = 'general';

		$base_url = admin_url( 'admin.php?page=' . self::PAGE_SLUG );

		$api_key              = QV_Settings_Page::get( 'google_maps_api_key' );
		$map_provider         = QV_Settings_Page::get( 'map_provider' );
		$map_country          = QV_Map_Provider::country();
		$countries            = QV_Map_Provider::countries();
		$osm_nominatim_url    = QV_Settings_Page::get( 'osm_nominatim_url' );
		$osm_osrm_url         = QV_Settings_Page::get( 'osm_osrm_url' );
		$adicional            = QV_Settings_Page::get( 'adicional_viaje_corto' );
		$umbral               = QV_Settings_Page::get( 'umbral_viaje_corto' );
		$importe_km_default   = QV_Settings_Page::get( 'importe_km_default' );
		$email_notificaciones = QV_Settings_Page::get( 'email_admin_notificaciones' );
		$debug_mails          = QV_Settings_Page::get( 'debug_mails' );
		?>
		<div class="wrap">
			<h1>Ajustes de Quiero Viajes</h1>

			<nav class="nav-tab-wrapper" aria-label="Secciones de ajustes">
				<?php foreach ( $tabs as $tab => $label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'tab', $tab, $base_url ) ); ?>"
						class="nav-tab <?php echo $active === $tab ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<form method="post" action="options.php">
				<?php settings_fields( self::OPTION_GROUP ); ?>

				<!-- Panel: General -->
				<div class="qv-settings-panel" <?php echo $active !== 'general' ? 'style="display:none"' : ''; ?>>
					<h2>General</h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="qv_debug_mails">Modo debug de emails</label></th>
							<td>
								<label>
									<input type="checkbox"
										name="qv_debug_mails"
										id="qv_debug_mails"
										value="1"
										<?php checked( 1, $debug_mails ); ?> />
									No enviar emails (solo registrar en debug.log)
								</label>
								<p class="description">
									Si está activado, ningún correo se enviará realmente. Todos los envíos quedarán registrados en el log de depuración.
								</p>
							</td>
						</tr>
					</table>
				</div>

				<!-- Panel: Tarifas -->
				<div class="qv-settings-panel" <?php echo $active !== 'tarifas' ? 'style="display:none"' : ''; ?>>
					<h2>Tarifas</h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="qv_importe_km_default">Importe por KM por defecto ($)</label></th>
							<td>
								<input type="number" step="0.01" name="qv_importe_km_default" id="qv_importe_km_default"
									value="<?php echo esc_attr( $importe_km_default ); ?>" class="small-text" />
								<p class="description">Valor que se cargará automáticamente al crear un nuevo viaje. Las empresas pueden sobrescribirlo con su propio importe.</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="qv_adicional_viaje_corto">Adicional viaje corto ($)</label></th>
							<td>
								<input type="number" step="0.01" name="qv_adicional_viaje_corto" id="qv_adicional_viaje_corto"
									value="<?php echo esc_attr( $adicional ); ?>" class="small-text" />
								<p class="description">Importe adicional aplicado a viajes de hasta el umbral configurado abajo (en pesos). Dejalo en 0 para desactivar el adicional.</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="qv_umbral_viaje_corto">Umbral de viaje corto (km)</label></th>
							<td>
								<input type="number" step="0.1" min="0.1" name="qv_umbral_viaje_corto" id="qv_umbral_viaje_corto"
									value="<?php echo esc_attr( $umbral ); ?>" class="small-text" />
								<p class="description">Distancia máxima (en km) para considerar un viaje como corto y aplicar el adicional. Por defecto: 10 km.</p>
							</td>
						</tr>
					</table>
				</div>

				<!-- Panel: Mapa -->
				<div class="qv-settings-panel" <?php echo $active !== 'mapa' ? 'style="display:none"' : ''; ?>>
					<h2>Mapa y cálculo de distancias</h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="qv_map_provider">Proveedor de mapas</label></th>
							<td>
								<select name="qv_map_provider" id="qv_map_provider">
									<option value="google" <?php selected( $map_provider, 'google' ); ?>>Google Maps (requiere API Key)</option>
									<option value="osm" <?php selected( $map_provider, 'osm' ); ?>>OpenStreetMap (open source, sin API Key)</option>
								</select>
								<p class="description">Define qué servicio se usa para autocompletar direcciones, calcular distancias y mostrar el mapa del viaje.</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="qv_map_country">Limitar búsquedas a un país</label></th>
							<td>
								<select name="qv_map_country" id="qv_map_country">
									<option value="" <?php selected( $map_country, '' ); ?>>Sin límite (todo el mundo)</option>
									<?php foreach ( $countries as $code => $label ) : ?>
										<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $map_country, $code ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
									<?php if ( $map_country && ! isset( $countries[ $map_country ] ) ) : ?>
										<option value="<?php echo esc_attr( $map_country ); ?>" selected><?php echo esc_html( $map_country ); ?></option>
									<?php endif; ?>
								</select>
								<p class="description">Limita las sugerencias de origen y destino a este país (por defecto Argentina). Dejalo en “Sin límite” para permitir direcciones de todo el mundo.</p>
							</td>
						</tr>
						<tr class="qv-map-row-google">
							<th scope="row"><label for="qv_google_maps_api_key">Google Maps API Key</label></th>
							<td>
								<input type="text" name="qv_google_maps_api_key" id="qv_google_maps_api_key"
									value="<?php echo esc_attr( $api_key ); ?>" class="regular-text" />
								<p class="description">
									Tu clave de la API de Google Maps (no se mostrará públicamente). Necesitás habilitar Places API, Distance Matrix API y Directions API.
								</p>
							</td>
						</tr>
						<tr class="qv-map-row-osm">
							<th scope="row"><label for="qv_osm_nominatim_url">Servidor Nominatim (búsqueda de direcciones)</label></th>
							<td>
								<input type="url" name="qv_osm_nominatim_url" id="qv_osm_nominatim_url"
									value="<?php echo esc_attr( $osm_nominatim_url ); ?>" class="regular-text" />
								<p class="description">Instancia de Nominatim para geocodificar direcciones. Por defecto el servicio público de OpenStreetMap; para uso intensivo conviene uno propio.</p>
							</td>
						</tr>
						<tr class="qv-map-row-osm">
							<th scope="row"><label for="qv_osm_osrm_url">Servidor OSRM (cálculo de rutas)</label></th>
							<td>
								<input type="url" name="qv_osm_osrm_url" id="qv_osm_osrm_url"
									value="<?php echo esc_attr( $osm_osrm_url ); ?>" class="regular-text" />
								<p class="description">Instancia de OSRM para calcular distancia y recorrido en auto. Por defecto el servidor de demostración público.</p>
							</td>
						</tr>
					</table>
					<script>
					(function(){
						var sel = document.getElementById('qv_map_provider');
						if (!sel) return;
						function toggle(){
							var isOsm = sel.value === 'osm';
							document.querySelectorAll('.qv-map-row-google').forEach(function(el){ el.style.display = isOsm ? 'none' : ''; });
							document.querySelectorAll('.qv-map-row-osm').forEach(function(el){ el.style.display = isOsm ? '' : 'none'; });
						}
						sel.addEventListener('change', toggle);
						toggle();
					})();
					</script>
				</div>

				<!-- Panel: Notificaciones -->
				<div class="qv-settings-panel" <?php echo $active !== 'notificaciones' ? 'style="display:none"' : ''; ?>>
					<h2>Notificaciones</h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="qv_email_admin_notificaciones">Email de notificaciones</label></th>
							<td>
								<input type="email" name="qv_email_admin_notificaciones" id="qv_email_admin_notificaciones"
									value="<?php echo esc_attr( $email_notificaciones ); ?>" class="regular-text" />
								<p class="description">Email al que se enviarán las notificaciones de nuevos viajes enviados para revisión por las Empresas.</p>
							</td>
						</tr>
					</table>
				</div>

				<?php submit_button( 'Guardar ajustes' ); ?>
			</form>
		</div>
		<?php
	}
}
