<?php
if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Tarjeta de un viaje en el listado del frontend.
 * Variables: $id, $estado_key, $estado_label, $fecha_txt, $hora_txt,
 *            $origen_txt, $destino_txt, $detalles, $total_txt, $permalink.
 */
?>
<article class="qv-trip-card">
	<div class="qv-trip-main">
		<div class="qv-trip-top">
			<span class="qv-badge qv-estado-<?php echo esc_attr( $estado_key ); ?>"><?php echo esc_html( $estado_label ); ?></span>
			<span class="qv-trip-id">#<?php echo (int) $id; ?></span>
		</div>
		<h2 class="qv-trip-title">
			<span><?php echo esc_html( $origen_txt ? $origen_txt : 'Sin origen' ); ?></span>
			<span class="qv-trip-arrow" aria-hidden="true">→</span>
			<span><?php echo esc_html( $destino_txt ? $destino_txt : 'Sin destino' ); ?></span>
		</h2>
		<p class="qv-trip-meta">
			<span><?php echo esc_html( $fecha_txt ); ?><?php echo $hora_txt ? ' · ' . esc_html( $hora_txt ) : ''; ?></span>
		</p>
		<?php if ( ! empty( $detalles ) ) : ?>
			<p class="qv-trip-meta"><?php echo esc_html( implode( ' · ', $detalles ) ); ?></p>
		<?php endif; ?>
	</div>
	<div class="qv-trip-side">
		<p class="qv-trip-price">
			<span class="qv-trip-price-label">Importe estimado</span>
			<strong><?php echo esc_html( $total_txt ); ?></strong>
		</p>
		<a class="qv-btn qv-btn-secondary" href="<?php echo esc_url( $permalink ); ?>">Ver detalle</a>
	</div>
</article>
