<?php
if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Avisos de éxito y errores del frontend.
 * Variables: $mensaje_exito (string), $errores (array).
 */
?>
<?php if ( $mensaje_exito ) : ?>
	<div class="qv-notice qv-notice-success" role="status"><?php echo esc_html( $mensaje_exito ); ?></div>
<?php endif; ?>
<?php if ( ! empty( $errores ) ) : ?>
	<div class="qv-notice qv-notice-error" role="alert">
		<ul>
			<?php foreach ( $errores as $error ) : ?>
				<li><?php echo esc_html( $error ); ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
<?php endif; ?>
