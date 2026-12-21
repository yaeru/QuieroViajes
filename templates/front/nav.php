<?php
if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Navegación del panel frontend.
 * Variables: $links (slug => etiqueta), $current, $es_admin, $logout.
 */
?>
<nav class="qv-front-nav" aria-label="Navegación del panel">
	<?php foreach ( $links as $slug => $label ) : ?>
		<a class="qv-nav-link<?php echo $current === $slug ? ' is-active' : ''; ?>" href="<?php echo esc_url( QV_Frontend_App::page_url( $slug ) ); ?>"<?php echo $current === $slug ? ' aria-current="page"' : ''; ?>>
			<?php echo esc_html( $label ); ?>
		</a>
	<?php endforeach; ?>
	<?php if ( $es_admin ) : ?>
		<a class="qv-nav-link qv-nav-admin" href="<?php echo esc_url( admin_url() ); ?>">Admin</a>
	<?php endif; ?>
	<a class="qv-nav-link qv-nav-logout" href="<?php echo esc_url( $logout ); ?>">Cerrar sesión</a>
</nav>
