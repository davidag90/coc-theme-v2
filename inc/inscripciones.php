<?php

/**
 * Autoridad unica sobre si un producto de capacitacion puede comprarse.
 * Cargado incondicionalmente desde functions.php (no dentro de after_setup_theme)
 * porque el flujo de add-to-cart de WooCommerce corre en wp_loaded, y este
 * archivo tiene que estar disponible antes de eso.
 */

function has_event_started($event_start_date)
{
	// Zona horaria del sitio (Argentina, UTC-3): PHP corre en UTC dentro de WordPress
	$timezone = wp_timezone();
	$event_date = DateTimeImmutable::createFromFormat('Ymd', $event_start_date, $timezone);

	if (!$event_date) {
		return true; // Fecha invalida o vacia: se trata como ya iniciada (cerrada)
	}

	$trigger_date = $event_date->modify('-1 day')->setTime(0, 0, 0);
	$today = new DateTimeImmutable('today', $timezone);

	return $today >= $trigger_date;
}

function coc_get_capacitacion_por_producto($product_id)
{
	static $cache = [];

	$product = wc_get_product($product_id);

	if ($product && $product->is_type('variation')) {
		$product_id = $product->get_parent_id();
	}

	if (isset($cache[$product_id])) {
		return $cache[$product_id];
	}

	$query = new WP_Query([
		'post_type' => 'capacitaciones',
		'post_status' => 'publish',
		'posts_per_page' => 1,
		'fields' => 'ids',
		'no_found_rows' => true,
		'update_post_meta_cache' => false,
		'meta_query' => [
			[
				'key' => 'producto_relacionado',
				'value' => (string) $product_id,
			],
		],
	]);

	$capacitacion_id = !empty($query->posts) ? (int) $query->posts[0] : 0;

	$cache[$product_id] = $capacitacion_id;

	return $capacitacion_id;
}

function coc_inscripcion_permitida($product_id)
{
	$capacitacion_id = coc_get_capacitacion_por_producto($product_id);

	if (!$capacitacion_id) {
		if (apply_filters('coc_producto_sin_capacitacion_permitido', false, $product_id)) {
			return [
				'permitida' => true,
				'motivo' => 'sin_capacitacion_permitido',
				'mensaje' => '',
			];
		}

		return [
			'permitida' => false,
			'motivo' => 'sin_capacitacion',
			'mensaje' => 'Este producto no está disponible para la venta.',
		];
	}

	$titulo = get_the_title($capacitacion_id);
	$estado_inscripciones = get_post_meta($capacitacion_id, 'estado_inscripciones', true);

	if ($estado_inscripciones !== 'abiertas') {
		return [
			'permitida' => false,
			'motivo' => 'cerradas',
			'mensaje' => sprintf('Las inscripciones para «%s» están cerradas.', $titulo),
		];
	}

	$fecha_inicio_dateformat = get_post_meta($capacitacion_id, 'fecha_inicio_dateformat', true);

	if (has_event_started($fecha_inicio_dateformat)) {
		return [
			'permitida' => false,
			'motivo' => 'iniciada',
			'mensaje' => sprintf('«%s» ya ha comenzado y no admite nuevas inscripciones.', $titulo),
		];
	}

	return [
		'permitida' => true,
		'motivo' => 'abierta',
		'mensaje' => '',
	];
}
