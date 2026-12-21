<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class QV_Admin {

	public function init() {
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_scripts' ] );
		add_action( 'add_meta_boxes', [ $this, 'register_metaboxes' ] );
		add_action( 'save_post_viaje', [ $this, 'save_viaje' ], 10, 2 );

		/* Avisos de error Google Maps */
		add_action( 'admin_head', [ $this, 'gmaps_auth_failure_handler' ] );
		add_action( 'admin_notices', [ $this, 'gmaps_admin_notice' ] );
	}

	public function enqueue_admin_scripts( $hook ) {
		if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || $screen->post_type !== 'viaje' ) {
			return;
		}

		wp_enqueue_style(
			'qv-admin-style',
			QV_URL . 'assets/css/admin.css',
			[],
			filemtime( QV_PATH . 'assets/css/admin.css' )
		);

		$provider    = QV_Map_Provider::provider();
		$api_key     = QV_Settings_Page::get( 'google_maps_api_key' );
		$script_deps = [ 'jquery' ];

		if ( 'google' === $provider && $api_key ) {
			wp_enqueue_script(
				'google-maps',
				'https://maps.googleapis.com/maps/api/js?key=' . rawurlencode( $api_key ) . '&libraries=places&loading=async',
				[],
				QV_VERSION,
				true
			);
			$script_deps[] = 'google-maps';
		}

		wp_enqueue_script(
			'qv-admin',
			QV_URL . 'assets/js/qv-admin.js',
			$script_deps,
			filemtime( QV_PATH . 'assets/js/qv-admin.js' ),
			true
		);

		wp_localize_script( 'qv-admin', 'qvAjax', [
			'ajaxurl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'qv_filtrar_pasajeros' ),
			'provider' => $provider,
			'mapNonce' => wp_create_nonce( QV_Map_Provider::AJAX_NONCE ),
			'country'  => QV_Map_Provider::country(),
		] );
	}

	/* Inyecta handler para capturar errores de Google Maps */
	public function gmaps_auth_failure_handler() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->post_type !== 'viaje' ) return;
		if ( ! QV_Map_Provider::is_google() ) return;
		if ( ! QV_Settings_Page::get( 'google_maps_api_key' ) ) return;
		?>
		<script>
			window.gm_authFailure = function() {
				console.error("Error con la API Key de Google Maps.");
				var event = new Event("gm_auth_failure");
				window.dispatchEvent(event);
			};
		</script>
		<?php
	}

	/* Muestra aviso en admin si hay error */
	public function gmaps_admin_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->post_type !== 'viaje' ) return;
		if ( ! QV_Map_Provider::is_google() ) return;
		if ( ! QV_Settings_Page::get( 'google_maps_api_key' ) ) return;
		?>
		<div class="notice notice-error is-dismissible qv-gmaps-error" style="display:none;">
			<p><strong>⚠️ Error con la API de Google Maps:</strong> Verificá tu API Key en Google Cloud Console.</p>
		</div>
		<script>
			window.addEventListener("gm_auth_failure", function() {
				document.querySelector(".qv-gmaps-error").style.display = "block";
			});
		</script>
		<?php
	}

	public function register_metaboxes() {
		add_meta_box(
			'qv_origen_destino',
			'Origen y Destino',
			[ $this, 'render_origen_destino_metabox' ],
			'viaje',
			'normal',
			'high'
		);

		add_meta_box(
			'qv_detalles_viaje',
			'Detalles del viaje',
			[ $this, 'render_detalles_metabox' ],
			'viaje',
			'normal',
			'high'
		);

		add_meta_box(
			'qv_pasajero_empresa',
			'Pasajero y Empresa',
			[ $this, 'render_pasajero_empresa_metabox' ],
			'viaje',
			'normal',
			'high'
		);

		if ( current_user_can('manage_options') ) {
			add_meta_box(
				'viaje_gastos_extra',
				'Gastos Extra',
				[ $this, 'render_gastos_extra_metabox' ],
				'viaje',
				'normal',
				'default'
			);
		}

		add_meta_box(
			'qv_resumen_viaje',
			'Resumen del viaje',
			[ $this, 'render_resumen_metabox' ],
			'viaje',
			'side',
			'default'
		);
	}

	/* Metabox Origen destino */
	public function render_origen_destino_metabox( $post ) {
		wp_nonce_field( 'qv_save_origen_destino', 'qv_origen_destino_nonce' );

		$origen      = get_post_meta( $post->ID, '_qv_origen', true );
		$origen_lat  = get_post_meta( $post->ID, '_qv_origen_lat', true );
		$origen_lng  = get_post_meta( $post->ID, '_qv_origen_lng', true );

		$destino     = get_post_meta( $post->ID, '_qv_destino', true );
		$destino_lat = get_post_meta( $post->ID, '_qv_destino_lat', true );
		$destino_lng = get_post_meta( $post->ID, '_qv_destino_lng', true );
		
		// LÓGICA DE IMPORTE POR KM POR DEFECTO
		$importe_km  = get_post_meta( $post->ID, '_qv_importe_km', true );
		
		if ( $importe_km === '' ) { // Validación estricta: solo si está totalmente vacío
			$empresa_id = get_post_meta( $post->ID, '_qv_empresa', true );
			if ( $empresa_id ) {
				// Intentamos extraer el importe del perfil de la empresa
				$importe_km = get_user_meta( $empresa_id, 'importe_km_empresa', true );
			}
			// Si sigue estando vacío (no hay empresa seleccionada o la empresa tiene el campo vacío)
			if ( $importe_km === '' ) {
				$importe_km = QV_Settings_Page::get( 'importe_km_default' );
			}
		}

		// TARIFA PLANA (importe fijo al viaje)
		$tarifa_plana       = get_post_meta( $post->ID, '_qv_tarifa_plana', true );
		$tarifa_plana_monto = get_post_meta( $post->ID, '_qv_tarifa_plana_monto', true );
		?>
		<table class="form-table qv-metabox">
			<tbody>
				<tr>
					<th>
						<label>Origen:</label>
					</th>
					<td>
						<input type="text" id="qv_origen" name="qv_origen" value="<?php echo esc_attr( $origen ); ?>" style="width:100%;">
						<input type="hidden" id="qv_origen_lat" name="qv_origen_lat" value="<?php echo esc_attr( $origen_lat ); ?>">
						<input type="hidden" id="qv_origen_lng" name="qv_origen_lng" value="<?php echo esc_attr( $origen_lng ); ?>">
					</td>
				</tr>
				<tr>
					<th>
						<label>Destino:</label>
					</th>
					<td>
						<input type="text" id="qv_destino" name="qv_destino" value="<?php echo esc_attr( $destino ); ?>" style="width:100%;">
						<input type="hidden" id="qv_destino_lat" name="qv_destino_lat" value="<?php echo esc_attr( $destino_lat ); ?>">
						<input type="hidden" id="qv_destino_lng" name="qv_destino_lng" value="<?php echo esc_attr( $destino_lng ); ?>">
					</td>
				</tr>
				<tr id="qvImportePorKm">
					<th>
						<label for="qv_importe_km">Importe por km:</label>
					</th>
					<td>
						<?php 
						$is_admin = current_user_can('administrator'); 
						$readonly = $is_admin ? '' : 'readonly';
						?>
						
						<input type="number" id="qv_importe_km" step="0.01" name="qv_importe_km" value="<?php echo esc_attr( $importe_km ); ?>" <?php echo esc_attr( $readonly ); ?> <?php echo $tarifa_plana ? 'disabled' : ''; ?>>
						<?php if (!$is_admin): ?>
							<p style="font-size:11px;color:#666;margin-top:4px;">
								Este valor sólo puede ser modificado por administradores.
							</p>
						<?php endif; ?>
					</td>
				</tr>

				<tr id="qvTarifaPlana">
					<th>
						<label>Tarifa plana:</label>
					</th>
					<td>
						<label style="display:block;margin-bottom:6px;">
							<input type="checkbox" id="qv_tarifa_plana" name="qv_tarifa_plana" value="1" <?php echo checked( $tarifa_plana, '1', false ); ?>>
							Activar tarifa plana (desactiva el importe por km)
						</label>
						<input type="number" id="qv_tarifa_plana_monto" name="qv_tarifa_plana_monto"
							step="0.01" min="0"
							value="<?php echo esc_attr( $tarifa_plana_monto ); ?>"
							placeholder="Importe fijo del viaje ($)"
							style="max-width:220px;"
							<?php echo $tarifa_plana ? '' : 'disabled'; ?>>
						<p style="font-size:11px;color:#666;margin-top:4px;">
							Al activarla se usa este importe fijo y se ignora el cálculo por distancia.
						</p>
					</td>
				</tr>

			</tbody>
		</table>

		<?php
	}

	/* Metabox Detalles del Viaje */
	public function render_detalles_metabox( $post ) {
		wp_nonce_field( 'qv_save_detalles', 'qv_detalles_nonce' );

		$estado        = get_post_meta( $post->ID, '_qv_estado', true );
		$fecha         = get_post_meta( $post->ID, '_qv_fecha', true );
		$hora          = get_post_meta( $post->ID, '_qv_hora', true );
		$pago          = get_post_meta( $post->ID, '_qv_pago', true );
		$observaciones = get_post_meta( $post->ID, '_qv_observaciones', true );
		$conductor_id  = get_post_meta( $post->ID, '_qv_conductor', true );

		/* Conductores */
		$conductores = get_users( [ 'role' => 'conductor' ] );

		?>
		<table class="form-table qv-metabox">
			<tbody>
				<tr>
					<th>
						<label>Estado:</label>
					</th>
					<td>
						<select name="qv_estado" <?php echo current_user_can('administrator') ? '' : 'disabled'; ?>>
							<?php foreach ( QV_Viajes_Utils::get_estados_viaje() as $key => $label ) : ?>
								<option value="<?php echo esc_attr($key); ?>" <?php selected( $key, $estado ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>

						<?php if ( ! current_user_can('administrator') ) : ?>
							<input type="hidden" name="qv_estado" value="<?php echo esc_attr( $estado ); ?>">
						<?php endif; ?>
					</td>
				</tr>

				<tr>
					<th>
						<label>Fecha programada:</label>
					</th>
					<td>
						<input type="date" name="qv_fecha" value="<?php echo esc_attr( $fecha ); ?>">
					</td>
				</tr>
				<tr>
					<th>
						<label>Hora programada:</label>
					</th>
					<td>
						<input type="time" name="qv_hora" value="<?php echo esc_attr( $hora ); ?>">
					</td>
				</tr>
				
				<tr>
					<th>
						<label>Forma de pago:</label>
					</th>
					<td>
						<select name="qv_pago">
							<?php
							$formas_pago = [ 'efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'cuentaCorriente' => 'Cuenta Corriente', 'tarjeta' => 'Tarjeta' ];
							foreach ( $formas_pago as $key => $label ) {
								echo '<option value="'.esc_attr($key).'" '.selected($pago, $key, false).'>'.esc_html($label).'</option>';
							}
							?>
						</select>
					</td>
				</tr>
				<tr>
					<th>
						<label>Observaciones:</label>
					</th>
					<td>
						<textarea name="qv_observaciones" rows="4" style="width:100%;"><?php echo esc_textarea( $observaciones ); ?></textarea>
					</td>
				</tr>
				<tr id="qvConductor">
					<?php if ( current_user_can('administrator') ) : ?>
						<th>
							<label>Conductor:</label>
						</th>
						<td>
							<select name="qv_conductor">
								<option value="">-- Seleccionar --</option>
								<?php foreach ( $conductores as $conductor ) : ?>
									<option value="<?php echo esc_attr( $conductor->ID ); ?>" <?php selected( $conductor_id, $conductor->ID ); ?>>
										<?php echo esc_html( $conductor->display_name ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					<?php endif; ?>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/* Metabox Pasajero */
	public function render_pasajero_empresa_metabox( $post ) {
		wp_nonce_field( 'qv_save_pasajero_empresa', 'qv_pasajero_empresa_nonce' );

		$empresa_id  = get_post_meta( $post->ID, '_qv_empresa', true );
		$pasajero_id = get_post_meta( $post->ID, '_qv_pasajero', true );
		$current_user = wp_get_current_user();

		/* Si el usuario actual es empresa, forzamos solo su empresa */
		$empresas = [];
		if ( in_array( 'empresa', (array) $current_user->roles ) ) {
			$empresas[] = $current_user;
		} else {
			$empresas = get_users( [ 'role' => 'empresa', 'orderby' => 'display_name', 'order' => 'ASC' ] );
		}

		/* Filtrar pasajeros */
		$pasajeros_args = [ 'role' => 'pasajero', 'orderby' => 'display_name', 'order' => 'ASC' ];
		$pasajeros = get_users( $pasajeros_args );

		/* Si el usuario empresa está logueado, filtrar pasajeros de su empresa */
		if ( in_array( 'empresa', (array) $current_user->roles ) ) {
			$empresa_id = $current_user->ID;
			$pasajeros = array_filter( $pasajeros, function( $u ) use ( $empresa_id ) {
				return get_user_meta( $u->ID, 'empresa_id', true ) == $empresa_id;
			});
		} else if ( $empresa_id ) {
			$pasajeros = array_filter( $pasajeros, function( $u ) use ( $empresa_id ) {
				return get_user_meta( $u->ID, 'empresa_id', true ) == $empresa_id;
			});
		}

		$importe_general = QV_Settings_Page::get( 'importe_km_default' );
		?>
		<table class="form-table qv-metabox">
			<tbody>
				<tr>
					<th><label>Empresa:</label></th>
					<td>
						<select name="qv_empresa" id="qv_empresa" data-importe-general="<?php echo esc_attr($importe_general); ?>" <?php echo in_array('empresa', (array)$current_user->roles) ? 'disabled' : ''; ?>>
							<option value="" data-importe-km="<?php echo esc_attr($importe_general); ?>">-- Seleccionar --</option>
							<?php foreach ( $empresas as $empresa ) : 
			// Obtenemos el valor real. Si no tiene nada, $imp_empresa será una cadena vacía ''
			$imp_empresa = get_user_meta($empresa->ID, 'importe_km_empresa', true);
			?>
			<option value="<?php echo esc_attr( $empresa->ID ); ?>" 
			        data-importe-km="<?php echo esc_attr($imp_empresa); ?>" 
			        <?php selected( $empresa_id, $empresa->ID ); ?>>
				<?php echo esc_html( $empresa->display_name ); ?>
			</option>
		<?php endforeach; ?>
						</select>
						<?php if ( in_array('empresa', (array)$current_user->roles) ) : ?>
							<input type="hidden" name="qv_empresa" value="<?php echo esc_attr( $empresa_id ); ?>">
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th><label>Pasajero:</label></th>
					<td>
						<select name="qv_pasajero" id="qv_pasajero" <?php disabled( empty( $empresa_id ) ); ?>>
							<option value="">-- Seleccionar pasajero --</option>
							<?php foreach ( $pasajeros as $p ) : ?>
								<option value="<?php echo esc_attr( $p->ID ); ?>" <?php selected( $pasajero_id, $p->ID ); ?>>
									<?php echo esc_html( $p->display_name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/* Metabox Gastos extra */
	public function render_gastos_extra_metabox( $post ) {
		wp_nonce_field( 'guardar_gastos_extra', 'gastos_extra_nonce' );

		$gastos_extra = get_post_meta( $post->ID, '_gastos_extra', true );
		if ( ! is_array( $gastos_extra ) ) {
			$gastos_extra = [ [ 'descripcion' => '', 'importe' => '' ] ];
		}
		?>

		<table id="qvGastosExtraTable" class="widefat">
			<thead>
				<tr>
					<th>Descripción</th>
					<th>Importe ($)</th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $gastos_extra as $index => $gasto ) : ?>
					<tr>
						<td><input type="text" name="gastos_extra[<?php echo esc_attr( $index ); ?>][descripcion]" value="<?php echo esc_attr( $gasto['descripcion'] ); ?>" /></td>
						<td><input type="number" step="0.01" name="gastos_extra[<?php echo esc_attr( $index ); ?>][importe]" value="<?php echo esc_attr( $gasto['importe'] ); ?>" /></td>
						<td><button type="button" class="remove-row">🗑️</button></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<p><button type="button" class="button" id="add-gasto-extra">+ Añadir otro gasto</button></p>
		<?php
	}

	public function render_resumen_metabox( $post ) {
		wp_nonce_field( 'qv_save_resumen', 'qv_resumen_nonce' );

		/* Obtener valores guardados */
		$origen       = get_post_meta( $post->ID, '_qv_origen', true );
		$origen_lat   = get_post_meta( $post->ID, '_qv_origen_lat', true );
		$origen_lng   = get_post_meta( $post->ID, '_qv_origen_lng', true );
		$destino      = get_post_meta( $post->ID, '_qv_destino', true );
		$destino_lat  = get_post_meta( $post->ID, '_qv_destino_lat', true );
		$destino_lng  = get_post_meta( $post->ID, '_qv_destino_lng', true );
		/* Cálculo canónico del servidor (misma fórmula que recalcular_total) */
		$calc                  = $this->calcular_totales( $post->ID );
		$distancia             = $calc['distancia'];
		$importe_km            = $calc['importe_km'];
		$adicional_viaje_corto = $calc['adicional_config'];
		$umbral_viaje_corto    = $calc['umbral'];
		$importe_estimado      = $calc['importe_base'];
		$adicional_aplicado    = $calc['adicional_aplicado'];
		$total_gastos          = $calc['total_gastos'];
		$total_general         = $calc['total_general'];

		/* Gastos extra (para el listado del resumen) */
		$gastos_extra = get_post_meta( $post->ID, '_gastos_extra', true );
		if ( ! is_array( $gastos_extra ) ) $gastos_extra = [];

		?>
		<div id="qvResumen" data-adicional-viaje-corto="<?php echo esc_attr($adicional_viaje_corto); ?>" data-umbral-viaje-corto="<?php echo esc_attr($umbral_viaje_corto); ?>">
			<p><strong>Origen:</strong> <?php echo esc_html($origen); ?></p>
			<p><strong>Destino:</strong> <?php echo esc_html($destino); ?></p>

			<div style="display:none" data-origen-lat="<?php echo esc_attr($origen_lat); ?>" data-origen-lng="<?php echo esc_attr($origen_lng); ?>" data-destino-lat="<?php echo esc_attr($destino_lat); ?>" data-destino-lng="<?php echo esc_attr($destino_lng); ?>">
			</div>

			<div style="display:none" id="qv-hidden-importe-meta" data-importe-km="<?php echo esc_attr($importe_km); ?>">
			</div>

			<input type="hidden" id="_qv_adicional_aplicado" value="<?php echo esc_attr($adicional_aplicado); ?>" />
			<input type="hidden" name="qv_distancia" id="qv_distancia_input" value="<?php echo esc_attr($distancia); ?>">
			<input type="hidden" name="qv_importe" id="qv_importe_input" value="<?php echo esc_attr($importe_estimado); ?>">
			<input type="hidden" name="qv_total_general" id="" value="<?php echo esc_attr($total_general); ?>">

			<hr>
			<p><strong>Distancia:</strong> <span id="qv-distancia"><?php echo $distancia > 0 ? esc_html( number_format( $distancia, 2, ',', '.' ) ) . ' km' : '-'; ?></span></p>
			<p><strong>Importe por Km:</strong> $<span id="qv-importe-km-display"><?php echo esc_html( number_format( floatval( $importe_km ), 2, ',', '.' ) ); ?></span></p>
			<p><strong>Importe estimado:</strong> $<span id="qv-importe"><?php echo esc_html( number_format( $importe_estimado, 2, ',', '.' ) ); ?></span></p>

			<?php if ( ! empty( $gastos_extra ) ) : ?>
				<hr>
				<p><strong>Gastos extra:</strong></p>
				<ul class="qv-resumen-extras">
					<?php foreach ( $gastos_extra as $gasto ) : 
						if ( empty( $gasto['descripcion'] ) && ( ! isset($gasto['importe']) || $gasto['importe'] === '' ) ) continue; ?>
						<li>
							<?php echo esc_html( $gasto['descripcion'] ); ?> —
							<strong>$<?php echo esc_html( number_format( floatval( $gasto['importe'] ), 2, ',', '.' ) ); ?></strong>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<p id="qv-adicional" style="<?php echo ($adicional_aplicado > 0) ? '' : 'display:none;'; ?>">
				<strong>Adicional por viaje corto:</strong> 
				$<span id="qv-adicional-valor"><?php echo esc_html( number_format( $adicional_aplicado, 2, ',', '.' ) ); ?></span>
			</p>

			<hr>
			<p class="qv-resumen-total"><strong>Total:</strong> $<?php echo esc_html( number_format( $total_general, 2, ',', '.' ) ); ?></p>
		</div>
		<?php
	}

	/**
	 * Guardado unificado de todos los campos del viaje y recálculo del total.
	 */
	public function save_viaje( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) return;
		if ( ! $post || $post->post_type !== 'viaje' ) return;
		if ( ! current_user_can( 'edit_post', $post_id ) ) return;

		$es_admin   = current_user_can( 'manage_options' );
		$usuario    = wp_get_current_user();
		$es_empresa = in_array( 'empresa', (array) $usuario->roles, true );

		/* Origen, destino y tarifas */
		if ( isset( $_POST['qv_origen_destino_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['qv_origen_destino_nonce'] ) ), 'qv_save_origen_destino' ) ) {
			$campos_ubicacion = [
				'qv_origen'      => '_qv_origen',
				'qv_origen_lat'  => '_qv_origen_lat',
				'qv_origen_lng'  => '_qv_origen_lng',
				'qv_destino'     => '_qv_destino',
				'qv_destino_lat' => '_qv_destino_lat',
				'qv_destino_lng' => '_qv_destino_lng',
			];
			foreach ( $campos_ubicacion as $form_field => $meta_key ) {
				if ( isset( $_POST[ $form_field ] ) ) {
					update_post_meta( $post_id, $meta_key, sanitize_text_field( wp_unslash( $_POST[ $form_field ] ) ) );
				}
			}

			if ( $es_admin ) {
				if ( isset( $_POST['qv_importe_km'] ) ) {
					$importe_km_post = sanitize_text_field( wp_unslash( $_POST['qv_importe_km'] ) );
					update_post_meta( $post_id, '_qv_importe_km', max( 0, floatval( str_replace( ',', '.', $importe_km_post ) ) ) );
				}
				update_post_meta( $post_id, '_qv_tarifa_plana', empty( $_POST['qv_tarifa_plana'] ) ? '' : '1' );
				if ( isset( $_POST['qv_tarifa_plana_monto'] ) ) {
					$tarifa_plana_post = sanitize_text_field( wp_unslash( $_POST['qv_tarifa_plana_monto'] ) );
					update_post_meta( $post_id, '_qv_tarifa_plana_monto', max( 0, floatval( str_replace( ',', '.', $tarifa_plana_post ) ) ) );
				}
			}
		}

		/* Detalles del viaje */
		if ( isset( $_POST['qv_detalles_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['qv_detalles_nonce'] ) ), 'qv_save_detalles' ) ) {
			if ( $es_admin && isset( $_POST['qv_estado'] ) ) {
				$estado = sanitize_text_field( wp_unslash( $_POST['qv_estado'] ) );
				if ( array_key_exists( $estado, QV_Viajes_Utils::get_estados_viaje() ) ) {
					update_post_meta( $post_id, '_qv_estado', $estado );
				}
			}
			if ( isset( $_POST['qv_fecha'] ) ) {
				update_post_meta( $post_id, '_qv_fecha', sanitize_text_field( wp_unslash( $_POST['qv_fecha'] ) ) );
			}
			if ( isset( $_POST['qv_hora'] ) ) {
				update_post_meta( $post_id, '_qv_hora', sanitize_text_field( wp_unslash( $_POST['qv_hora'] ) ) );
			}
			if ( isset( $_POST['qv_pago'] ) ) {
				$formas_pago = [ 'efectivo', 'transferencia', 'cuentaCorriente', 'tarjeta' ];
				$pago = sanitize_text_field( wp_unslash( $_POST['qv_pago'] ) );
				if ( in_array( $pago, $formas_pago, true ) ) {
					update_post_meta( $post_id, '_qv_pago', $pago );
				}
			}
			if ( isset( $_POST['qv_observaciones'] ) ) {
				update_post_meta( $post_id, '_qv_observaciones', sanitize_textarea_field( wp_unslash( $_POST['qv_observaciones'] ) ) );
			}
			if ( $es_admin && isset( $_POST['qv_conductor'] ) ) {
				update_post_meta( $post_id, '_qv_conductor', intval( $_POST['qv_conductor'] ) );
			}
		}

		/* Pasajero y empresa */
		if ( isset( $_POST['qv_pasajero_empresa_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['qv_pasajero_empresa_nonce'] ) ), 'qv_save_pasajero_empresa' ) ) {
			if ( $es_empresa ) {
				/* Una empresa solo puede asociar sus propios viajes */
				update_post_meta( $post_id, '_qv_empresa', $usuario->ID );
			} elseif ( $es_admin && isset( $_POST['qv_empresa'] ) ) {
				update_post_meta( $post_id, '_qv_empresa', intval( $_POST['qv_empresa'] ) );
			}
			if ( isset( $_POST['qv_pasajero'] ) ) {
				update_post_meta( $post_id, '_qv_pasajero', intval( $_POST['qv_pasajero'] ) );
			}
		}

		/* Gastos extra (solo administradores) */
		if ( $es_admin && isset( $_POST['gastos_extra_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gastos_extra_nonce'] ) ), 'guardar_gastos_extra' ) ) {
			if ( isset( $_POST['gastos_extra'] ) && is_array( $_POST['gastos_extra'] ) ) {
				$gastos_extra_raw = wp_unslash( $_POST['gastos_extra'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$sanitized = [];
				foreach ( $gastos_extra_raw as $item ) {
					if ( ! is_array( $item ) ) continue;
					$sanitized[] = [
						'descripcion' => sanitize_text_field( $item['descripcion'] ?? '' ),
						'importe'     => max( 0, floatval( str_replace( ',', '.', sanitize_text_field( $item['importe'] ?? 0 ) ) ) ),
					];
				}
				update_post_meta( $post_id, '_gastos_extra', $sanitized );
			} else {
				delete_post_meta( $post_id, '_gastos_extra' );
			}
		}

		/* Distancia calculada por el JS (el importe base y el total se recalculan en el servidor) */
		if ( isset( $_POST['qv_resumen_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['qv_resumen_nonce'] ) ), 'qv_save_resumen' ) ) {
			if ( isset( $_POST['qv_distancia'] ) && $_POST['qv_distancia'] !== '' ) {
				$distancia_post = sanitize_text_field( wp_unslash( $_POST['qv_distancia'] ) );
				update_post_meta( $post_id, '_qv_distancia', max( 0, floatval( str_replace( ',', '.', $distancia_post ) ) ) );
			}
		}

		$this->recalcular_total( $post_id );

		/* Estado por defecto para viajes nuevos */
		if ( '' === get_post_meta( $post_id, '_qv_estado', true ) ) {
			update_post_meta( $post_id, '_qv_estado', 'programado' );
		}
	}

	/**
	 * Cálculo canónico delegado en QV_Viajes_Utils (misma fórmula para admin y frontend).
	 */
	private function calcular_totales( $post_id ) {
		return QV_Viajes_Utils::calcular_totales( $post_id );
	}

	/**
	 * Persiste los valores calculados por el servidor.
	 */
	private function recalcular_total( $post_id ) {
		QV_Viajes_Utils::recalcular_total( $post_id );
	}


}

