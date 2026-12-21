<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class QV_Viajes_Utils {

	public static function get_estados_viaje() {
		return [
			'pendiente'  => 'Pendiente',
			'programado' => 'Programado',
			'curso'      => 'En curso',
			'finalizado' => 'Finalizado',
			'cancelado'  => 'Cancelado',
		];
	}

	public static function get_label_estado( $clave ) {
		$estados = self::get_estados_viaje();
		return isset($estados[$clave]) ? $estados[$clave] : $clave;
	}

	/**
	 * Redondeo hacia arriba evitando artefactos de punto flotante.
	 */
	public static function redondear_arriba( $valor ) {
		return ceil( round( (float) $valor, 6 ) );
	}

	/**
	 * Fuente única de verdad para los cálculos de un viaje.
	 *
	 * Reglas:
	 *  - Importe base = ceil( distancia × importe/km ) salvo tarifa plana (monto fijo).
	 *  - Gastos extra = ceil( suma de gastos extra ); nunca negativos.
	 *  - Adicional viaje corto = config si 0 < distancia <= umbral; no aplica con tarifa plana.
	 *  - Total = ceil( base + gastos + adicional ).
	 *
	 * @return array
	 */
	public static function calcular_totales( $post_id ) {
		$distancia = max( 0.0, floatval( str_replace( ',', '.', (string) get_post_meta( $post_id, '_qv_distancia', true ) ) ) );

		/* Importe por km: meta del viaje -> empresa -> ajuste general */
		$importe_km = get_post_meta( $post_id, '_qv_importe_km', true );
		if ( $importe_km === '' || $importe_km === null ) {
			$empresa_id = intval( get_post_meta( $post_id, '_qv_empresa', true ) );
			$importe_km = $empresa_id ? get_user_meta( $empresa_id, 'importe_km_empresa', true ) : '';
		}
		if ( $importe_km === '' || $importe_km === null ) {
			$importe_km = QV_Settings_Page::get( 'importe_km_default' );
		}
		$importe_km = max( 0.0, floatval( str_replace( ',', '.', (string) $importe_km ) ) );

		/* Gastos extra */
		$total_gastos = 0.0;
		$gastos_extra = get_post_meta( $post_id, '_gastos_extra', true );
		if ( is_array( $gastos_extra ) ) {
			foreach ( $gastos_extra as $gasto ) {
				if ( isset( $gasto['importe'] ) && $gasto['importe'] !== '' ) {
					$total_gastos += max( 0.0, floatval( str_replace( ',', '.', (string) $gasto['importe'] ) ) );
				}
			}
		}

		$adicional_config = max( 0.0, floatval( QV_Settings_Page::get( 'adicional_viaje_corto' ) ) );
		$umbral           = floatval( QV_Settings_Page::get( 'umbral_viaje_corto', 10 ) );
		if ( $umbral <= 0 ) {
			$umbral = 10;
		}

		$tarifa_plana       = (bool) get_post_meta( $post_id, '_qv_tarifa_plana', true );
		$tarifa_plana_monto = max( 0.0, floatval( str_replace( ',', '.', (string) get_post_meta( $post_id, '_qv_tarifa_plana_monto', true ) ) ) );

		$gastos_redondeados = self::redondear_arriba( $total_gastos );

		if ( $tarifa_plana ) {
			$importe_base       = $tarifa_plana_monto;
			$adicional_aplicado = 0.0;
			$total_general      = self::redondear_arriba( $tarifa_plana_monto + $gastos_redondeados );
		} else {
			$importe_base       = $distancia > 0 ? self::redondear_arriba( $distancia * $importe_km ) : 0.0;
			$adicional_aplicado = ( $distancia > 0 && $distancia <= $umbral && $adicional_config > 0 ) ? $adicional_config : 0.0;
			$total_general      = self::redondear_arriba( $importe_base + $gastos_redondeados + $adicional_aplicado );
		}

		return [
			'distancia'          => $distancia,
			'importe_km'         => $importe_km,
			'importe_base'       => $importe_base,
			'total_gastos'       => $total_gastos,
			'gastos_redondeados' => $gastos_redondeados,
			'adicional_config'   => $adicional_config,
			'umbral'             => $umbral,
			'adicional_aplicado' => $adicional_aplicado,
			'tarifa_plana'       => $tarifa_plana,
			'tarifa_plana_monto' => $tarifa_plana_monto,
			'total_general'      => $total_general,
		];
	}

	/**
	 * Persiste los valores calculados por el servidor.
	 */
	public static function recalcular_total( $post_id ) {
		$calc = self::calcular_totales( $post_id );

		update_post_meta( $post_id, '_qv_importe', $calc['importe_base'] );
		update_post_meta( $post_id, '_qv_adicional_aplicado', $calc['adicional_aplicado'] );
		update_post_meta( $post_id, '_qv_total_general', $calc['total_general'] );

		return $calc;
	}

	/* -----------------------------------------------------------------
	 * Formato de direcciones para mostrar
	 * ----------------------------------------------------------------- */

	private static function normalizar_direccion( $texto ) {
		$texto = function_exists( 'remove_accents' ) ? remove_accents( (string) $texto ) : (string) $texto;
		return strtolower( trim( preg_replace( '/\s+/', ' ', $texto ) ) );
	}

	private static function provincias_argentina() {
		return [
			'buenos aires', 'caba', 'capital federal', 'ciudad autonoma de buenos aires',
			'catamarca', 'chaco', 'chubut', 'cordoba', 'corrientes', 'entre rios',
			'formosa', 'jujuy', 'la pampa', 'la rioja', 'mendoza', 'misiones',
			'neuquen', 'rio negro', 'salta', 'san juan', 'san luis', 'santa cruz',
			'santa fe', 'santiago del estero', 'tierra del fuego', 'tucuman',
		];
	}

	private static function es_provincia( $parte ) {
		$norm = self::normalizar_direccion( $parte );
		if ( in_array( $norm, self::provincias_argentina(), true ) ) {
			return true;
		}
		return (bool) preg_match( '/^(?:provincia|estado|region|departamento)\b/', $norm );
	}

	/**
	 * Limpia y normaliza las partes de una dirección:
	 *  - quita país, código postal y jerarquías administrativas duplicadas
	 *  - reordena “número, Calle” a “Calle número”
	 */
	private static function limpiar_partes_direccion( $direccion ) {
		$direccion = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $direccion ) ) );
		if ( '' === $direccion ) {
			return [];
		}

		$partes = preg_split( '/\s*,\s*/', $direccion );
		$partes = array_values( array_filter( array_map( 'trim', $partes ), function ( $p ) { return '' !== $p; } ) );

		$paises = [
			'argentina', 'uruguay', 'chile', 'paraguay', 'brasil', 'brazil', 'bolivia',
			'peru', 'colombia', 'venezuela', 'ecuador', 'mexico', 'espana', 'spain',
			'italia', 'italy', 'francia', 'france', 'alemania', 'germany', 'portugal',
			'reino unido', 'united kingdom', 'estados unidos', 'united states', 'usa', 'canada',
		];
		if ( class_exists( 'QV_Map_Provider' ) ) {
			$nombre_pais = QV_Map_Provider::country_name();
			if ( $nombre_pais ) {
				$paises[] = $nombre_pais;
			}
		}
		$paises = array_map( [ __CLASS__, 'normalizar_direccion' ], array_unique( $paises ) );

		$partes = array_values( array_filter( $partes, function ( $p ) use ( $paises ) {
			return ! in_array( self::normalizar_direccion( $p ), $paises, true );
		} ) );

		$limpias = [];
		foreach ( $partes as $i => $parte ) {
			$parte = trim( $parte );
			if ( $i > 1 && preg_match( '/^\d{4,5}$/', $parte ) ) {
				continue; // Código postal numérico
			}
			if ( preg_match( '/^(?:cp|c\.?p\.?|codigo postal)\s*[:\-]?\s*[a-z]?\d{4}[a-z]{0,3}$/i', $parte ) ) {
				continue;
			}
			if ( preg_match( '/^[a-z]{1,2}\s?\d{4}\s?[a-z]{0,3}$/i', $parte ) && ! preg_match( '/^(?:calle|avenida|av\.?|bv\.?|ruta)/i', $parte ) ) {
				continue; // Código postal tipo B1900ABC o C1425
			}
			$limpias[] = $parte;
		}
		$partes = $limpias;

		if ( count( $partes ) >= 2 && preg_match( '/^\d{1,5}[a-z]?$/i', $partes[0] ) && preg_match( '/^(?:av\.?|avenida|calle|bv\.?|bulevar|boulevard|ruta|pasaje|paseo|diagonal|camino|autopista|colectora|gral\.?|general)\b/i', $partes[1] ) ) {
			$partes[0] = $partes[1] . ' ' . $partes[0];
			unset( $partes[1] );
			$partes = array_values( $partes );
		}

		$norm_todas = array_map( [ __CLASS__, 'normalizar_direccion' ], $partes );
		$provincias = self::provincias_argentina();
		$salida     = [];
		$norm_sal   = [];

		foreach ( $partes as $parte ) {
			$norm = self::normalizar_direccion( $parte );

			if ( preg_match( '/^(provincia|estado|partido|departamento|municipio|comuna|localidad|region)\s+(?:de\s+|del\s+)?(.+)$/i', $parte, $m ) ) {
				$tipo          = strtolower( $m[1] );
				$base_original = trim( $m[2] );
				$base          = self::normalizar_direccion( $base_original );
				if ( in_array( $base, $provincias, true ) && in_array( $tipo, [ 'provincia', 'estado', 'region' ], true ) ) {
					$parte = $base_original;
					$norm  = $base;
				} elseif ( in_array( $base, $norm_todas, true ) || in_array( $base, $norm_sal, true ) ) {
					continue; // “Partido de La Plata” cuando ya está “La Plata”
				} elseif ( in_array( $tipo, [ 'partido', 'departamento', 'municipio', 'comuna', 'localidad' ], true ) && count( $partes ) >= 3 ) {
					continue; // Jerarquía administrativa redundante
				}
			}

			if ( in_array( $norm, $norm_sal, true ) ) {
				continue;
			}

			$salida[] = $parte;
			$norm_sal[] = $norm;
		}

		/* Si ya dice “Buenos Aires”, no repetir CABA/Capital Federal */
		$salida_norm = array_map( [ __CLASS__, 'normalizar_direccion' ], $salida );
		if ( in_array( 'buenos aires', $salida_norm, true ) ) {
			$salida = array_values( array_filter( $salida, function ( $p ) {
				return ! in_array( self::normalizar_direccion( $p ), [ 'ciudad autonoma de buenos aires', 'caba', 'capital federal' ], true );
			} ) );
		}

		return $salida;
	}

	/** Devuelve la provincia/estado normalizado si se puede detectar al final de la dirección. */
	public static function provincia_direccion( $direccion ) {
		$partes = self::limpiar_partes_direccion( $direccion );
		$total  = count( $partes );
		if ( $total < 2 ) {
			return '';
		}
		$ultima = end( $partes );
		if ( ! self::es_provincia( $ultima ) ) {
			return '';
		}
		if ( 2 === $total && preg_match( '/^(?:\d{1,5}\b|av\.?\b|avenida\b|calle\b|bv\.?\b|bulevar\b|boulevard\b|ruta\b|pasaje\b|paseo\b|diagonal\b|camino\b|autopista\b|colectora\b)/i', $partes[0] ) ) {
			/* “Calle 50, Buenos Aires” es calle + localidad, no calle + provincia */
			return '';
		}
		return self::normalizar_direccion( $ultima );
	}

	/**
	 * Formatea una dirección para mostrarla más corta.
	 *
	 * @param string $direccion         Dirección completa.
	 * @param bool   $ocultar_provincia Oculta la provincia final (cuando origen y destino comparten provincia).
	 */
	public static function formatear_direccion( $direccion, $ocultar_provincia = false ) {
		$partes = self::limpiar_partes_direccion( $direccion );
		if ( $ocultar_provincia && count( $partes ) >= 2 ) {
			$ultima = end( $partes );
			if ( self::es_provincia( $ultima ) ) {
				array_pop( $partes );
			}
		}
		return implode( ', ', $partes );
	}

	/**
	 * Formatea origen y destino juntos, ocultando la provincia/estado
	 * en ambos cuando coinciden.
	 *
	 * @return array [ origen_corto, destino_corto ]
	 */
	public static function formatear_origen_destino( $origen, $destino ) {
		$prov_origen  = self::provincia_direccion( $origen );
		$prov_destino = self::provincia_direccion( $destino );
		$misma        = ( '' !== $prov_origen && $prov_origen === $prov_destino );
		return [
			self::formatear_direccion( $origen, $misma ),
			self::formatear_direccion( $destino, $misma ),
		];
	}
}
