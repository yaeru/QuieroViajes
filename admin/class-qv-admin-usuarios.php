<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Listados de usuarios por rol dentro del menú "Quiero Viajes".
 */
class QV_Admin_Usuarios {

	private $paginas = [
		'conductor' => [ 'slug' => 'qv-conductores', 'titulo' => 'Conductores', 'singular' => 'Conductor' ],
		'pasajero'  => [ 'slug' => 'qv-pasajeros',  'titulo' => 'Pasajeros',  'singular' => 'Pasajero' ],
		'empresa'   => [ 'slug' => 'qv-empresas',   'titulo' => 'Empresas',   'singular' => 'Empresa' ],
	];

	public function __construct() {
		add_action( 'admin_menu', [ $this, 'register_pages' ], 13 );
	}

	public function register_pages() {
		foreach ( $this->paginas as $role => $cfg ) {
			add_submenu_page(
				'quiero-viajes',
				$cfg['titulo'],
				$cfg['titulo'],
				'manage_options',
				$cfg['slug'],
				function() use ( $role ) {
					$this->render_page( $role );
				}
			);
		}
	}

	public function render_page( $role ) {
		if ( ! current_user_can( 'manage_options' ) ) return;
		if ( ! isset( $this->paginas[ $role ] ) ) return;

		$cfg      = $this->paginas[ $role ];
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged    = isset( $_GET['paged'] ) ? max( 1, intval( $_GET['paged'] ) ) : 1;
		$per_page = 20;

		$args = [
			'role'        => $role,
			'orderby'     => 'display_name',
			'order'       => 'ASC',
			'number'      => $per_page,
			'offset'      => ( $paged - 1 ) * $per_page,
			'count_total' => true,
		];
		if ( $search !== '' ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = [ 'user_login', 'user_email', 'display_name' ];
		}

		$query    = new WP_User_Query( $args );
		$usuarios = $query->get_results();
		$total    = (int) $query->get_total();
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php echo esc_html( $cfg['titulo'] ); ?></h1>
			<a href="<?php echo esc_url( admin_url( 'user-new.php' ) ); ?>" class="page-title-action">Añadir nuevo</a>
			<hr class="wp-header-end">

			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( $cfg['slug'] ); ?>" />
				<p class="search-box">
					<label class="screen-reader-text" for="qv-user-search">Buscar <?php echo esc_html( $cfg['titulo'] ); ?></label>
					<input type="search" id="qv-user-search" name="s" value="<?php echo esc_attr( $search ); ?>" />
					<?php submit_button( 'Buscar', '', '', false ); ?>
				</p>
			</form>

			<p><?php echo (int) $total; ?> <?php echo esc_html( strtolower( $cfg['titulo'] ) ); ?> encontrados.</p>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th>Nombre</th>
						<th>Email</th>
						<?php $this->render_headers( $role ); ?>
						<th style="width:90px;">Acciones</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $usuarios ) ) : ?>
						<tr>
							<td colspan="<?php echo esc_attr( $this->column_count( $role ) ); ?>">No se encontraron usuarios.</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $usuarios as $usuario ) : ?>
							<tr>
								<td>
									<strong><?php echo esc_html( $usuario->display_name ); ?></strong><br>
									<span class="description"><?php echo esc_html( $usuario->user_login ); ?></span>
								</td>
								<td><a href="mailto:<?php echo esc_attr( $usuario->user_email ); ?>"><?php echo esc_html( $usuario->user_email ); ?></a></td>
								<?php $this->render_cells( $role, $usuario ); ?>
								<td>
									<a href="<?php echo esc_url( get_edit_user_link( $usuario->ID ) ); ?>">Editar</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php
			$total_pages = (int) ceil( $total / $per_page );
			if ( $total_pages > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">';
				echo wp_kses_post( paginate_links( [
					'base'      => add_query_arg( 'paged', '%#%' ),
					'format'    => '',
					'current'   => $paged,
					'total'     => $total_pages,
					'prev_text' => '&laquo;',
					'next_text' => '&raquo;',
				] ) );
				echo '</div></div>';
			}
			?>
		</div>
		<?php
	}

	private function column_count( $role ) {
		if ( 'conductor' === $role ) return 7;
		return 5;
	}

	private function render_headers( $role ) {
		if ( 'pasajero' === $role ) {
			echo '<th>Empresa</th><th>Teléfono</th>';
		} elseif ( 'conductor' === $role ) {
			echo '<th>DNI</th><th>Celular</th><th>Vehículo</th><th>Registro</th>';
		} elseif ( 'empresa' === $role ) {
			echo '<th>Importe x KM</th><th>Viajes</th>';
		}
	}

	private function render_cells( $role, $usuario ) {
		$uid = $usuario->ID;
		if ( 'pasajero' === $role ) {
			$empresa_id     = (int) get_user_meta( $uid, 'empresa_id', true );
			$empresa_usuario = $empresa_id ? get_userdata( $empresa_id ) : null;
			$telefono       = get_user_meta( $uid, 'telefono', true );
			echo '<td>' . ( $empresa_usuario ? esc_html( $empresa_usuario->display_name ) : '-' ) . '</td>';
			echo '<td>' . ( $telefono ? esc_html( $telefono ) : '-' ) . '</td>';
		} elseif ( 'conductor' === $role ) {
			$dni        = get_user_meta( $uid, 'dni', true );
			$celular    = get_user_meta( $uid, 'celular', true );
			$marca      = get_user_meta( $uid, 'marca', true );
			$modelo     = get_user_meta( $uid, 'modelo', true );
			$patente    = get_user_meta( $uid, 'patente', true );
			$registro   = get_user_meta( $uid, 'registro', true );
			$vencimiento = get_user_meta( $uid, 'registro_vencimiento', true );

			$vehiculo = trim( $marca . ' ' . $modelo );
			if ( $patente ) $vehiculo .= ( $vehiculo ? ' · ' : '' ) . $patente;

			$registro_txt = $registro ? $registro : '-';
			if ( $vencimiento ) {
				$registro_txt .= ' (vence ' . date_i18n( 'd/m/Y', strtotime( $vencimiento ) ) . ')';
			}

			echo '<td>' . ( $dni ? esc_html( $dni ) : '-' ) . '</td>';
			echo '<td>' . ( $celular ? esc_html( $celular ) : '-' ) . '</td>';
			echo '<td>' . ( $vehiculo ? esc_html( $vehiculo ) : '-' ) . '</td>';
			echo '<td>' . esc_html( $registro_txt ) . '</td>';
		} elseif ( 'empresa' === $role ) {
			$importe_km = get_user_meta( $uid, 'importe_km_empresa', true );
			$q = new WP_Query( [
				'post_type'      => 'viaje',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'post_status'    => 'any',
				'meta_key'       => '_qv_empresa',
				'meta_value'     => $uid,
			] );
			echo '<td>' . ( $importe_km !== '' ? '$' . esc_html( $importe_km ) : '-' ) . '</td>';
			echo '<td>' . (int) $q->found_posts . '</td>';
		}
	}
}
