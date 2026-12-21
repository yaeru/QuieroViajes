<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Menú principal "Quiero Viajes" y página de Resumen.
 */
class QV_Admin_Menu {

	const MENU_SLUG = 'quiero-viajes';

	public function __construct() {
		add_action( 'admin_menu', [ $this, 'register_menu' ], 9 );
		add_action( 'admin_menu', [ $this, 'register_add_new' ], 11 );
	}

	public function register_add_new() {
		add_submenu_page(
			self::MENU_SLUG,
			'Añadir nuevo viaje',
			'Añadir nuevo',
			'edit_viajes',
			'post-new.php?post_type=viaje'
		);
	}

	public function register_menu() {
		add_menu_page(
			'Quiero Viajes',
			'Quiero Viajes',
			'edit_viajes',
			self::MENU_SLUG,
			[ $this, 'render_dashboard' ],
			'dashicons-location-alt',
			25
		);

		add_submenu_page(
			self::MENU_SLUG,
			'Resumen',
			'Resumen',
			'edit_viajes',
			self::MENU_SLUG,
			[ $this, 'render_dashboard' ]
		);
	}

	public function render_dashboard() {
		if ( ! current_user_can( 'edit_viajes' ) ) {
			wp_die( 'No tenés permiso para ver esta página.' );
		}

		/* Rol Empresa: accesos simples a sus viajes */
		if ( ! current_user_can( 'manage_options' ) ) {
			$list_url = admin_url( 'edit.php?post_type=viaje' );
			$new_url  = admin_url( 'post-new.php?post_type=viaje' );
			?>
			<div class="wrap">
				<h1>Quiero Viajes</h1>
				<p>Gestioná tus viajes desde el menú:</p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( $new_url ); ?>">Solicitar un viaje</a>
					<a class="button" href="<?php echo esc_url( $list_url ); ?>">Ver mis viajes</a>
				</p>
			</div>
			<?php
			return;
		}

		/* Estadísticas por estado */
		$counts_estado = [];
		foreach ( array_keys( QV_Viajes_Utils::get_estados_viaje() ) as $estado ) {
			$q = new WP_Query( [
				'post_type'      => 'viaje',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'post_status'    => 'any',
				'meta_key'       => '_qv_estado',
				'meta_value'     => $estado,
			] );
			$counts_estado[ $estado ] = (int) $q->found_posts;
		}

		$q_total = new WP_Query( [
			'post_type'      => 'viaje',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'post_status'    => [ 'publish', 'pending', 'draft', 'future', 'private' ],
		] );
		$total_viajes = (int) $q_total->found_posts;

		$post_counts = wp_count_posts( 'viaje' );
		$pendientes  = isset( $post_counts->pending ) ? (int) $post_counts->pending : 0;

		$user_counts  = count_users();
		$por_rol      = $user_counts['avail_roles'] ?? [];
		$empresas     = isset( $por_rol['empresa'] ) ? (int) $por_rol['empresa'] : 0;
		$pasajeros    = isset( $por_rol['pasajero'] ) ? (int) $por_rol['pasajero'] : 0;
		$conductores  = isset( $por_rol['conductor'] ) ? (int) $por_rol['conductor'] : 0;

		$recientes = get_posts( [
			'post_type'      => 'viaje',
			'post_status'    => 'any',
			'posts_per_page' => 8,
			'orderby'        => 'date',
			'order'          => 'DESC',
		] );

		$estados_labels = QV_Viajes_Utils::get_estados_viaje();
		?>
		<div class="wrap">
			<h1>Quiero Viajes</h1>

			<?php if ( $pendientes > 0 ) : ?>
				<div class="notice notice-warning inline">
					<p>
						Hay <strong><?php echo (int) $pendientes; ?></strong> viaje(s) pendientes de revisión.
						<a href="<?php echo esc_url( admin_url( 'edit.php?post_status=pending&post_type=viaje' ) ); ?>">Revisarlos</a>
					</p>
				</div>
			<?php endif; ?>

			<div style="display:flex;gap:12px;flex-wrap:wrap;margin:16px 0;">
				<div class="card" style="padding:12px 16px;min-width:130px;margin:0;">
					<strong style="font-size:24px;display:block;"><?php echo (int) $total_viajes; ?></strong>
					Viajes totales
				</div>
				<div class="card" style="padding:12px 16px;min-width:130px;margin:0;">
					<strong style="font-size:24px;display:block;"><?php echo (int) $pendientes; ?></strong>
					Pendientes de revisión
				</div>
				<?php foreach ( $estados_labels as $clave => $label ) : ?>
					<div class="card" style="padding:12px 16px;min-width:110px;margin:0;">
						<strong style="font-size:24px;display:block;"><?php echo (int) ( $counts_estado[ $clave ] ?? 0 ); ?></strong>
						<?php echo esc_html( $label ); ?>
					</div>
				<?php endforeach; ?>
			</div>

			<div style="display:flex;gap:12px;flex-wrap:wrap;margin:16px 0;">
				<div class="card" style="padding:12px 16px;min-width:130px;margin:0;">
					<strong style="font-size:20px;display:block;"><?php echo (int) $empresas; ?></strong>
					Empresas
				</div>
				<div class="card" style="padding:12px 16px;min-width:130px;margin:0;">
					<strong style="font-size:20px;display:block;"><?php echo (int) $pasajeros; ?></strong>
					Pasajeros
				</div>
				<div class="card" style="padding:12px 16px;min-width:130px;margin:0;">
					<strong style="font-size:20px;display:block;"><?php echo (int) $conductores; ?></strong>
					Conductores
				</div>
			</div>

			<h2>Últimos viajes</h2>
			<?php if ( empty( $recientes ) ) : ?>
				<p>Todavía no hay viajes cargados.</p>
			<?php else : ?>
				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th style="width:60px;">ID</th>
							<th>Fecha programada</th>
							<th>Empresa</th>
							<th>Origen → Destino</th>
							<th>Estado</th>
							<th>Total</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $recientes as $viaje ) :
							$vid          = $viaje->ID;
							$fecha        = get_post_meta( $vid, '_qv_fecha', true );
							$hora         = get_post_meta( $vid, '_qv_hora', true );
							$origen       = get_post_meta( $vid, '_qv_origen', true );
							$destino      = get_post_meta( $vid, '_qv_destino', true );
							$estado       = get_post_meta( $vid, '_qv_estado', true );
							$empresa_id   = (int) get_post_meta( $vid, '_qv_empresa', true );
							$total        = get_post_meta( $vid, '_qv_total_general', true );
							$empresa_user = $empresa_id ? get_userdata( $empresa_id ) : null;
							$fecha_fmt    = $fecha ? date_i18n( 'd/m/Y', strtotime( $fecha ) ) : '-';
							if ( $hora ) $fecha_fmt .= ' ' . $hora . ' hs';
							?>
							<tr>
								<td><a href="<?php echo esc_url( get_edit_post_link( $vid ) ); ?>">#<?php echo (int) $vid; ?></a></td>
								<td><?php echo esc_html( $fecha_fmt ); ?></td>
								<td><?php echo $empresa_user ? esc_html( $empresa_user->display_name ) : '-'; ?></td>
								<td><?php echo esc_html( $origen ); ?> → <?php echo esc_html( $destino ); ?></td>
								<td><?php echo $estado ? esc_html( $estados_labels[ $estado ] ?? ucfirst( $estado ) ) : '-'; ?></td>
								<td><?php echo $total !== '' ? '$' . esc_html( number_format( (float) $total, 0, ',', '.' ) ) : '-'; ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
