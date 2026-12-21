<?php
if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Listado de viajes.
 * Variable: $tarjetas_html (HTML de cada tarjeta, ya renderizada con trip-card.php).
 */
?>
<div class="qv-trip-list">
	<?php echo $tarjetas_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
