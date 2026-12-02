<?php
/**
 * Datos iniciales del minimarket. Se ejecuta con: wp eval-file /scripts/seed.php
 * Idempotente: busca por slug / SKU / login antes de crear.
 */

if ( ! class_exists( 'WooCommerce' ) ) {
	WP_CLI::error( 'WooCommerce no está activo.' );
}

require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

/* ------------------------------------------------------------------ */
/* Categorías                                                          */
/* ------------------------------------------------------------------ */
$categories = array(
	'abarrotes'        => array( 'Abarrotes', '#C9772B' ),
	'lacteos-y-huevos' => array( 'Lácteos y huevos', '#3B7DD8' ),
	'bebidas'          => array( 'Bebidas', '#E0B21B' ),
	'panaderia'        => array( 'Panadería', '#B5651D' ),
	'limpieza-y-hogar' => array( 'Limpieza y hogar', '#2E9E8F' ),
);
$cat_ids = array();
foreach ( $categories as $slug => $def ) {
	$term = get_term_by( 'slug', $slug, 'product_cat' );
	if ( ! $term ) {
		$res = wp_insert_term( $def[0], 'product_cat', array( 'slug' => $slug ) );
		if ( is_wp_error( $res ) ) {
			WP_CLI::error( $res->get_error_message() );
		}
		$cat_ids[ $slug ] = $res['term_id'];
	} else {
		$cat_ids[ $slug ] = $term->term_id;
	}
}
// La categoría "Sin categorizar" de WooCommerce no se muestra en la tienda.
WP_CLI::log( 'Categorías: ' . count( $cat_ids ) );

/* ------------------------------------------------------------------ */
/* Productos de muestra (precios de referencia en soles, Lima)         */
/* ------------------------------------------------------------------ */
$products = array(
	array( 'MM-001', 'Arroz Costeño Extra 5 kg', 'abarrotes', '22.90', 'Arroz extra de grano largo, bolsa de 5 kg. Ideal para el consumo diario de la familia.' ),
	array( 'MM-002', 'Aceite vegetal Primor Clásico 900 ml', 'abarrotes', '10.30', 'Aceite vegetal para cocinar y freír, botella de 900 ml.' ),
	array( 'MM-003', 'Azúcar rubia Cartavio 1 kg', 'abarrotes', '4.50', 'Azúcar rubia doméstica, bolsa de 1 kg.' ),
	array( 'MM-004', 'Fideo spaghetti Don Vittorio 450 g', 'abarrotes', '3.80', 'Fideos tipo spaghetti, paquete de 450 g.' ),
	array( 'MM-005', 'Atún Florida en trozos 140 g', 'abarrotes', '6.50', 'Trozos de atún en aceite vegetal, lata de 140 g.' ),
	array( 'MM-006', 'Leche Gloria entera lata 390 g', 'lacteos-y-huevos', '4.50', 'Leche entera en lata de 390 g (etiqueta azul).' ),
	array( 'MM-007', 'Huevos pardos La Calera x15', 'lacteos-y-huevos', '13.90', 'Paquete de 15 huevos de gallina pardos.' ),
	array( 'MM-008', 'Gaseosa Inca Kola 1.5 L', 'bebidas', '7.00', 'Gaseosa sabor original, botella de 1.5 litros.' ),
	array( 'MM-009', 'Pan de molde blanco Bimbo 600 g', 'panaderia', '9.90', 'Pan de molde blanco grande, bolsa de 600 g.' ),
	array( 'MM-010', 'Papel higiénico Elite doble hoja x4', 'limpieza-y-hogar', '6.90', 'Papel higiénico doble hoja, paquete de 4 rollos.' ),
);

/**
 * Genera una imagen PNG de muestra (color de la categoría + nombre del producto).
 * La persona de la tienda la reemplaza por la foto real desde el panel.
 */
function mm_placeholder_image( $sku, $title, $hex ) {
	$existing = get_posts( array(
		'post_type'   => 'attachment',
		'meta_key'    => '_mm_placeholder',
		'meta_value'  => $sku,
		'numberposts' => 1,
		'fields'      => 'ids',
	) );
	if ( $existing ) {
		return (int) $existing[0];
	}
	if ( ! function_exists( 'imagecreatetruecolor' ) ) {
		return 0;
	}

	$w = 800; $h = 800;
	$img = imagecreatetruecolor( $w, $h );
	list( $r, $g, $b ) = sscanf( $hex, '#%02x%02x%02x' );
	$bg    = imagecolorallocate( $img, (int) ( 255 - ( 255 - $r ) * 0.18 ), (int) ( 255 - ( 255 - $g ) * 0.18 ), (int) ( 255 - ( 255 - $b ) * 0.18 ) );
	$fg    = imagecolorallocate( $img, $r, $g, $b );
	$white = imagecolorallocate( $img, 255, 255, 255 );
	imagefilledrectangle( $img, 0, 0, $w, $h, $bg );
	imagefilledellipse( $img, 400, 330, 360, 360, $fg );

	// Iniciales grandes dentro del círculo (fuente interna escalada).
	$words    = preg_split( '/\s+/', $title );
	$initials = strtoupper( substr( $words[0], 0, 1 ) . ( isset( $words[1] ) ? substr( $words[1], 0, 1 ) : '' ) );
	$small    = imagecreatetruecolor( 40, 20 );
	imagefilledrectangle( $small, 0, 0, 40, 20, imagecolorallocate( $small, $r, $g, $b ) );
	imagestring( $small, 5, (int) ( ( 40 - imagefontwidth( 5 ) * strlen( $initials ) ) / 2 ), 2, $initials, imagecolorallocate( $small, 255, 255, 255 ) );
	imagecopyresized( $img, $small, 400 - 160, 330 - 80, 0, 0, 320, 160, 40, 20 );
	imagedestroy( $small );

	// Nombre del producto en dos líneas.
	$lines = explode( "\n", wordwrap( remove_accents( $title ), 22, "\n", true ) );
	$y     = 580;
	foreach ( array_slice( $lines, 0, 3 ) as $line ) {
		$tw    = imagefontwidth( 5 ) * strlen( $line );
		$strip = imagecreatetruecolor( $tw, 16 );
		$sbg   = imagecolorallocate( $strip, imagecolorsforindex( $img, $bg )['red'], imagecolorsforindex( $img, $bg )['green'], imagecolorsforindex( $img, $bg )['blue'] );
		imagefilledrectangle( $strip, 0, 0, $tw, 16, $sbg );
		imagestring( $strip, 5, 0, 0, $line, imagecolorallocate( $strip, 40, 40, 40 ) );
		$scale = 3;
		imagecopyresized( $img, $strip, (int) ( ( $w - $tw * $scale ) / 2 ), $y, 0, 0, $tw * $scale, 16 * $scale, $tw, 16 );
		imagedestroy( $strip );
		$y += 56;
	}

	$tmp = wp_tempnam( $sku . '.png' );
	imagepng( $img, $tmp );
	imagedestroy( $img );

	$file = array( 'name' => strtolower( $sku ) . '-muestra.png', 'tmp_name' => $tmp );
	$id   = media_handle_sideload( $file, 0, $title . ' (imagen de muestra)' );
	if ( is_wp_error( $id ) ) {
		WP_CLI::warning( 'Imagen ' . $sku . ': ' . $id->get_error_message() );
		return 0;
	}
	update_post_meta( $id, '_mm_placeholder', $sku );
	return (int) $id;
}

$hex_by_cat = array_map( function ( $d ) { return $d[1]; }, $categories );
$created    = 0;
foreach ( $products as $i => $p ) {
	list( $sku, $name, $cat, $price, $desc ) = $p;
	$id = wc_get_product_id_by_sku( $sku );
	if ( $id ) {
		continue;
	}
	$product = new WC_Product_Simple();
	$product->set_name( $name );
	$product->set_sku( $sku );
	$product->set_status( 'publish' );
	$product->set_regular_price( $price );
	$product->set_short_description( $desc );
	$product->set_description( $desc );
	$product->set_category_ids( array( $cat_ids[ $cat ] ) );
	$product->set_manage_stock( true );
	$product->set_stock_quantity( 50 );
	$product->set_featured( $i < 8 );
	$image_id = mm_placeholder_image( $sku, $name, $hex_by_cat[ $cat ] );
	if ( $image_id ) {
		$product->set_image_id( $image_id );
	}
	$product->save();
	$created++;
}
WP_CLI::log( "Productos creados: $created (existentes se mantienen)" );

/* ------------------------------------------------------------------ */
/* Usuario de la tienda (Gestor de tienda)                             */
/* ------------------------------------------------------------------ */
$shop_user = getenv( 'SHOP_USER' ) ?: 'tienda';
if ( ! username_exists( $shop_user ) ) {
	$uid = wp_insert_user( array(
		'user_login'   => $shop_user,
		'user_pass'    => getenv( 'SHOP_PASSWORD' ) ?: 'tienda123',
		'user_email'   => $shop_user . '@minimarket.local',
		'display_name' => 'Tienda',
		'role'         => 'shop_manager',
		'locale'       => 'es_PE',
	) );
	if ( is_wp_error( $uid ) ) {
		WP_CLI::warning( $uid->get_error_message() );
	} else {
		WP_CLI::log( "Usuario '$shop_user' creado (rol Gestor de tienda)." );
	}
}

/* ------------------------------------------------------------------ */
/* Claves REST para el frontend (solo se guardan en frontend/.env)     */
/* ------------------------------------------------------------------ */
$env_file = '/frontend/.env';
$env      = file_exists( $env_file ) ? file_get_contents( $env_file ) : '';
if ( strpos( $env, 'WC_CONSUMER_KEY=ck_' ) === false ) {
	global $wpdb;
	$admin  = get_user_by( 'login', getenv( 'WP_ADMIN_USER' ) ?: 'admin' );
	$key    = 'ck_' . wc_rand_hash();
	$secret = 'cs_' . wc_rand_hash();
	$wpdb->insert(
		$wpdb->prefix . 'woocommerce_api_keys',
		array(
			'user_id'         => $admin->ID,
			'description'     => 'Frontend Astro (pedidos)',
			'permissions'     => 'read_write',
			'consumer_key'    => wc_api_hash( $key ),
			'consumer_secret' => $secret,
			'truncated_key'   => substr( $key, -7 ),
		)
	);
	$wp_url = getenv( 'WP_URL' ) ?: 'http://localhost:8080';
	$out    = "# Generado por scripts/seed.php. No subir a git.\n"
		. "WP_URL=$wp_url\n"
		. "WC_CONSUMER_KEY=$key\n"
		. "WC_CONSUMER_SECRET=$secret\n";
	if ( false === @file_put_contents( $env_file, $out ) ) {
		WP_CLI::warning( "No se pudo escribir $env_file. Copia estas líneas a frontend/.env:\n$out" );
	} else {
		WP_CLI::log( 'Claves REST escritas en frontend/.env' );
	}
}

flush_rewrite_rules();
WP_CLI::success( 'Datos iniciales listos.' );
