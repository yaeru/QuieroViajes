<?php
if ( ! defined( 'ABSPATH' ) ) exit;

global $post;

$user         = wp_get_current_user();
$es_pasajero  = in_array( 'pasajero', (array) $user->roles, true );
$es_conductor = in_array( 'conductor', (array) $user->roles, true );
$es_empresa   = in_array( 'empresa', (array) $user->roles, true );
$es_admin     = current_user_can( 'manage_options' );

$empresa_id   = (int) get_post_meta( $post->ID, '_qv_empresa', true );
$pasajero_id  = (int) get_post_meta( $post->ID, '_qv_pasajero', true );
$conductor_id = (int) get_post_meta( $post->ID, '_qv_conductor', true );
$estado       = get_post_meta( $post->ID, '_qv_estado', true );

/* Privacidad: solo admin, la empresa del viaje, el pasajero asignado o el conductor asignado */
$puede_ver = $es_admin
|| ( $es_empresa && $empresa_id === (int) $user->ID )
|| ( $es_pasajero && $pasajero_id === (int) $user->ID )
|| ( $es_conductor && $conductor_id === (int) $user->ID );

/* El conductor no puede ver viajes pendientes de autorización */
if ( $puede_ver && ! $es_admin && $es_conductor && $conductor_id === (int) $user->ID && ( '' === $estado || 'pendiente' === $estado ) ) {
	$puede_ver = false;
}

if ( ! $puede_ver ) {
	wp_die( 'No tenés permiso para ver este viaje.', 'Acceso denegado', [ 'response' => 403 ] );
}

get_header();

$hora          = get_post_meta( $post->ID, '_qv_hora', true );
$origen        = get_post_meta( $post->ID, '_qv_origen', true );
$destino       = get_post_meta( $post->ID, '_qv_destino', true );
$distancia     = get_post_meta( $post->ID, '_qv_distancia', true );
$total_general = get_post_meta( $post->ID, '_qv_total_general', true );
$observaciones = get_post_meta( $post->ID, '_qv_observaciones', true );

if ( '' === $total_general || null === $total_general ) {
	$total_general = get_post_meta( $post->ID, '_qv_importe_total', true );
}
if ( '' === $total_general || null === $total_general ) {
	$total_general = get_post_meta( $post->ID, '_qv_importe', true );
}

$origen_lat  = get_post_meta( $post->ID, '_qv_origen_lat', true );
$origen_lng  = get_post_meta( $post->ID, '_qv_origen_lng', true );
$destino_lat = get_post_meta( $post->ID, '_qv_destino_lat', true );
$destino_lng = get_post_meta( $post->ID, '_qv_destino_lng', true );
$tiene_mapa  = '' !== $origen_lat && null !== $origen_lat && '' !== $origen_lng && null !== $origen_lng
&& '' !== $destino_lat && null !== $destino_lat && '' !== $destino_lng && null !== $destino_lng;

$conductor   = $conductor_id ? get_userdata( $conductor_id ) : null;
$pasajero    = $pasajero_id ? get_userdata( $pasajero_id ) : null;

if ( ! $pasajero && $empresa_id ) {
	$pasajeros = get_users( [
		'role'       => 'pasajero',
		'meta_key'   => 'empresa_id',
		'meta_value' => $empresa_id,
		'number'     => 1,
	] );
	$pasajero = ! empty( $pasajeros ) ? $pasajeros[0] : null;
}

$empresa_nombre = 'Sin empresa asignada';
if ( $empresa_id > 0 ) {
	$empresa_usuario = get_userdata( $empresa_id );
	if ( $empresa_usuario && in_array( 'empresa', (array) $empresa_usuario->roles, true ) ) {
		$empresa_nombre = $empresa_usuario->display_name;
	}
}

$fecha_txt = '—';
$fecha_valor = get_post_meta( $post->ID, '_qv_fecha', true );
if ( ! empty( $fecha_valor ) ) {
	$ts = strtotime( $fecha_valor );
	if ( $ts ) {
		$fecha_txt = date_i18n( 'd/m/Y', $ts );
	}
}

$titulo_viaje = 'Viaje #' . (int) $post->ID;
if ( '—' !== $fecha_txt ) {
	$titulo_viaje = 'Viaje del ' . $fecha_txt;
	$ts_titulo   = strtotime( $fecha_valor );
	if ( $ts_titulo ) {
		$dia_semana   = date_i18n( 'l', $ts_titulo );
		$dia_mes      = date_i18n( 'j', $ts_titulo );
		$mes          = date_i18n( 'F', $ts_titulo );
		$anio         = date_i18n( 'Y', $ts_titulo );
		$titulo_viaje = ucfirst( $dia_semana ) . ' ' . $dia_mes . ' de ' . ucfirst( $mes ) . ', ' . $anio;
	}
	if ( $hora ) {
		$titulo_viaje .= ' · ' . $hora . ' hs';
	}
} elseif ( $hora ) {
	$titulo_viaje = 'Viaje · ' . $hora . ' hs';
}

$estado_key   = $estado ? $estado : 'pendiente';
$estado_label = QV_Viajes_Utils::get_label_estado( $estado_key );

$direcciones_cortas = QV_Viajes_Utils::formatear_origen_destino( $origen, $destino );
$origen_corto       = $direcciones_cortas[0];
$destino_corto      = $direcciones_cortas[1];

$icon = function ( $name ) {
	$icons = [
		'arrow-left'  => '<path d="M19 12H5"/><path d="m12 19-7-7 7-7"/>',
		'arrow-right' => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
		'calendar'    => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
		'clock'       => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		'map'         => '<path d="m9 18-6 3V6l6-3 6 3 6-3v15l-6 3-6-3Z"/><path d="M9 3v15M15 6v15"/>',
		'wallet'      => '<path d="M20 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h14a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5"/><path d="M16 12h2"/>',
		'phone'       => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.4 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2Z"/>',
		'chat'        => '<path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z"/>',
		'car'         => '<path d="M5 17h14M6 17v2M18 17v2"/><path d="M3 13l2-5a2 2 0 0 1 1.9-1.3h10.2A2 2 0 0 1 19 8l2 5v3a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-3Z"/><circle cx="7" cy="13" r="1"/><circle cx="17" cy="13" r="1"/>',
		'user'        => '<path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="7" r="4"/>',
		'note'        => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8M8 17h6"/>',
	];
	$path = isset( $icons[ $name ] ) ? $icons[ $name ] : '';
	return '<svg class="qv-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
};

$tel_link = function ( $telefono ) {
	$digits = preg_replace( '/\D+/', '', (string) $telefono );
	if ( '' === $digits ) {
		return [ '', '' ];
	}
	$intl = ( 0 === strpos( $digits, '54' ) ) ? $digits : '549' . $digits;
	return [ $intl, 'https://wa.me/' . $intl ];
};
?>

<div class="qv-front qv-viaje-page">
	<?php QV_Frontend_App::render_nav_frontend( 'mis-viajes' ); ?>

	<div class="qv-viaje-topbar">
		<a class="qv-viaje-back" href="<?php echo esc_url( QV_Frontend_App::page_url( 'mis-viajes' ) ); ?>">
			<?php echo $icon( 'arrow-left' ); // phpcs:ignore ?> Volver a mis viajes
		</a>
	</div>

	<header class="qv-front-card qv-viaje-header">
		<div class="qv-viaje-tags">
			<span class="qv-badge qv-estado-<?php echo esc_attr( $estado_key ); ?>"><?php echo esc_html( $estado_label ); ?></span>
			
			<span class="qv-badge qv-trip-id">#<?php echo (int) $post->ID; ?></span>

			<?php if ( ! $es_pasajero && '' !== $distancia && null !== $distancia ) : ?>
				<div class="qv-viaje-meta-row">
					<span class="qv-viaje-meta-item"><?php echo $icon( 'map' ); // phpcs:ignore ?> <?php echo esc_html( $distancia ); ?> km</span>
				</div>
			<?php endif; ?>
		</div>
		<h1 class="qv-viaje-title"><?php echo esc_html( $titulo_viaje ); ?></h1>
	</header>

	<div class="qv-viaje-layout">
		<div class="qv-viaje-main">
			<section class="qv-front-card qv-viaje-route-card">
				<h2 class="qv-card-title">Recorrido</h2>
				<div class="qv-viaje-route">
					<div class="qv-viaje-route-point">
						<span class="qv-viaje-dot qv-viaje-dot-origin" aria-hidden="true"></span>
						<div>
							<span class="qv-viaje-route-label">Origen</span>
							<p class="qv-viaje-route-address"><?php echo esc_html( $origen_corto ? $origen_corto : '—' ); ?></p>
						</div>
					</div>
					<span class="qv-viaje-route-line" aria-hidden="true"></span>
					<div class="qv-viaje-route-point">
						<span class="qv-viaje-dot qv-viaje-dot-dest" aria-hidden="true"></span>
						<div>
							<span class="qv-viaje-route-label">Destino</span>
							<p class="qv-viaje-route-address"><?php echo esc_html( $destino_corto ? $destino_corto : '—' ); ?></p>
						</div>
					</div>
				</div>

				<?php if ( ! $es_conductor ) : ?>
					<div class="qv-viaje-total">
						<span class="qv-viaje-total-label"><?php echo $icon( 'wallet' ); // phpcs:ignore ?> Importe</span>
						<strong class="qv-viaje-total-value">
							<?php echo ( '' !== $total_general && null !== $total_general && is_numeric( $total_general ) ) ? esc_html( 'ARS $' . number_format( floatval( $total_general ), 2, ',', '.' ) ) : '$ —'; ?>
						</strong>
					</div>
					<p class="qv-viaje-note">El importe final puede incluir recargos adicionales.</p>
				<?php endif; ?>
			</section>

			<?php if ( $observaciones ) : ?>
				<section class="qv-front-card qv-viaje-observaciones">
					<h2 class="qv-card-title"><?php echo $icon( 'note' ); // phpcs:ignore ?> Observaciones</h2>
					<p><?php echo nl2br( esc_html( $observaciones ) ); // phpcs:ignore ?></p>
				</section>
			<?php endif; ?>

			<div class="qv-viaje-people">
				<?php if ( ! $es_conductor ) : ?>
					<section class="qv-front-card qv-viaje-person">
						<h2 class="qv-card-title"><?php echo $icon( 'car' ); // phpcs:ignore ?> Conductor y vehículo</h2>
						<?php if ( $conductor ) : ?>
							<?php
							$foto_auto_id  = get_user_meta( $conductor->ID, 'foto_auto', true );
							$foto_auto_url = $foto_auto_id ? wp_get_attachment_url( $foto_auto_id ) : '';
							$marca         = get_user_meta( $conductor->ID, 'marca', true );
							$modelo        = get_user_meta( $conductor->ID, 'modelo', true );
							$patente       = get_user_meta( $conductor->ID, 'patente', true );
							$celular       = get_user_meta( $conductor->ID, 'celular', true );
							?>
							<div class="qv-viaje-person-body">
								<div class="qv-viaje-avatars">
									<img class="qv-viaje-avatar" src="<?php echo esc_url( get_avatar_url( $conductor->ID, [ 'size' => 96 ] ) ); ?>" width="56" height="56" alt="Avatar del conductor">
									<?php if ( $foto_auto_url ) : ?>
										<img class="qv-viaje-avatar qv-viaje-avatar-vehicle" src="<?php echo esc_url( $foto_auto_url ); ?>" width="56" height="56" alt="Vehículo del conductor">
									<?php endif; ?>
								</div>
								<div class="qv-viaje-person-info">
									<p class="qv-viaje-person-name"><?php echo esc_html( $conductor->display_name ); ?></p>
									<?php if ( $marca || $modelo || $patente ) : ?>
										<p class="qv-viaje-person-sub">
											<?php echo esc_html( trim( $marca . ' ' . $modelo ) ); ?>
											<?php if ( $patente ) : ?> · <strong><?php echo esc_html( $patente ); ?></strong><?php endif; ?>
										</p>
									<?php endif; ?>
								</div>
							</div>
							<?php if ( $celular ) : ?>
								<?php list( $tel_intl, $wa_url ) = $tel_link( $celular ); ?>
								<div class="qv-viaje-actions">
									<a class="qv-btn qv-btn-secondary" href="tel:+<?php echo esc_attr( $tel_intl ); ?>"><?php echo $icon( 'phone' ); // phpcs:ignore ?> Llamar</a>
									<a class="qv-btn qv-btn-primary" href="<?php echo esc_url( $wa_url ); ?>" target="_blank" rel="noopener"><?php echo $icon( 'chat' ); // phpcs:ignore ?> WhatsApp</a>
								</div>
							<?php endif; ?>
						<?php else : ?>
							<p class="qv-viaje-empty">No hay conductor asignado aún.</p>
						<?php endif; ?>
					</section>
				<?php endif; ?>

				<?php if ( ! $es_pasajero ) : ?>
					<section class="qv-front-card qv-viaje-person">
						<h2 class="qv-card-title"><?php echo $icon( 'user' ); // phpcs:ignore ?> Pasajero</h2>
						<?php if ( $pasajero ) : ?>
							<?php $telefono = get_user_meta( $pasajero->ID, 'telefono', true ); ?>
							<div class="qv-viaje-person-body">
								<div class="qv-viaje-avatars">
									<img class="qv-viaje-avatar" src="<?php echo esc_url( get_avatar_url( $pasajero->ID, [ 'size' => 96 ] ) ); ?>" width="56" height="56" alt="<?php echo esc_attr( $pasajero->display_name ); ?>">
								</div>
								<div class="qv-viaje-person-info">
									<p class="qv-viaje-person-name"><?php echo esc_html( $pasajero->display_name ); ?></p>
									<p class="qv-viaje-person-sub">Empresa <strong><?php echo esc_html( $empresa_nombre ); ?></strong></p>
								</div>
							</div>
							<?php if ( $telefono ) : ?>
								<?php list( $tel_intl, $wa_url ) = $tel_link( $telefono ); ?>
								<div class="qv-viaje-actions">
									<a class="qv-btn qv-btn-secondary" href="tel:+<?php echo esc_attr( $tel_intl ); ?>"><?php echo $icon( 'phone' ); // phpcs:ignore ?> Llamar</a>
									<a class="qv-btn qv-btn-primary" href="<?php echo esc_url( $wa_url ); ?>" target="_blank" rel="noopener"><?php echo $icon( 'chat' ); // phpcs:ignore ?> WhatsApp</a>
								</div>
							<?php endif; ?>
						<?php else : ?>
							<p class="qv-viaje-empty">No hay pasajeros registrados para esta empresa.</p>
						<?php endif; ?>
					</section>
				<?php endif; ?>
			</div>
		</div>

		<aside class="qv-viaje-map-col">
			<section class="qv-front-card qv-viaje-map-card">
				<h2 class="qv-card-title"><?php echo $icon( 'map' ); // phpcs:ignore ?> Mapa del recorrido</h2>
				<?php if ( $tiene_mapa ) : ?>
					<div id="qvChipMap" class="qv-viaje-map"
					data-origen-lat="<?php echo esc_attr( $origen_lat ); ?>"
					data-origen-lng="<?php echo esc_attr( $origen_lng ); ?>"
					data-destino-lat="<?php echo esc_attr( $destino_lat ); ?>"
					data-destino-lng="<?php echo esc_attr( $destino_lng ); ?>">
				</div>
			<?php else : ?>
				<div class="qv-viaje-map-empty">
					<?php echo $icon( 'map' ); // phpcs:ignore ?>
					<p>No hay coordenadas disponibles para mostrar el mapa de este viaje.</p>
				</div>
			<?php endif; ?>
		</section>
	</aside>
</div>
</div>

<?php get_footer(); ?>
