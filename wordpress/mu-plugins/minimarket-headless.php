<?php
/**
 * Plugin Name: Minimarket Headless
 * Description: WordPress como backend del minimarket: CORS para el frontend Astro, redirección del sitio público y panel simplificado para la tienda.
 * Version: 1.0.0
 */

defined( 'ABSPATH' ) || exit;

function mm_frontend_url() {
	return rtrim( defined( 'FRONTEND_URL' ) ? FRONTEND_URL : 'http://localhost:4321', '/' );
}

/* ---------------------------------------------------------------- */
/* CORS: permitir que el frontend lea la API                         */
/* ---------------------------------------------------------------- */
add_action( 'rest_api_init', function () {
	remove_filter( 'rest_pre_serve_request', 'rest_send_cors_headers' );
	add_filter( 'rest_pre_serve_request', function ( $value ) {
		$origin = get_http_origin();
		if ( $origin && $origin === mm_frontend_url() ) {
			header( 'Access-Control-Allow-Origin: ' . esc_url_raw( $origin ) );
			header( 'Access-Control-Allow-Methods: GET, POST, OPTIONS' );
			header( 'Access-Control-Allow-Credentials: true' );
			header( 'Access-Control-Allow-Headers: Content-Type, Nonce, Cart-Token' );
			header( 'Access-Control-Expose-Headers: Nonce, Cart-Token, X-WP-Total, X-WP-TotalPages' );
			header( 'Vary: Origin' );
		}
		return $value;
	} );
}, 15 );

/* ---------------------------------------------------------------- */
/* El sitio público de WordPress no se usa: redirigir a la tienda    */
/* ---------------------------------------------------------------- */
add_action( 'template_redirect', function () {
	if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_preview() ) {
		return;
	}
	$target = mm_frontend_url();
	if ( is_singular( 'product' ) ) {
		$target .= '/producto/' . get_post_field( 'post_name', get_queried_object_id() );
	} elseif ( is_tax( 'product_cat' ) ) {
		$target .= '/productos?cat=' . get_queried_object()->slug;
	}
	wp_redirect( $target, 302 );
	exit;
} );

// "Ver producto" en el panel abre la ficha en la tienda Astro.
add_filter( 'post_type_link', function ( $link, $post ) {
	if ( 'product' === $post->post_type && 'publish' === $post->post_status && is_admin() ) {
		return mm_frontend_url() . '/producto/' . $post->post_name;
	}
	return $link;
}, 10, 2 );

/* ---------------------------------------------------------------- */
/* Panel simplificado para el rol "Gestor de tienda"                 */
/* ---------------------------------------------------------------- */
function mm_is_shop_manager() {
	$u = wp_get_current_user();
	return $u && in_array( 'shop_manager', (array) $u->roles, true );
}

add_action( 'admin_menu', function () {
	if ( ! mm_is_shop_manager() ) {
		return;
	}
	foreach ( array( 'edit.php', 'edit-comments.php', 'tools.php', 'themes.php', 'edit.php?post_type=page', 'upload.php' ) as $slug ) {
		remove_menu_page( $slug );
	}
	remove_submenu_page( 'woocommerce', 'wc-admin&path=/extensions' );
	remove_submenu_page( 'woocommerce', 'wc-addons' );
}, 999 );

add_action( 'admin_bar_menu', function ( $bar ) {
	$bar->remove_node( 'comments' );
	$bar->remove_node( 'new-post' );
	$bar->remove_node( 'new-page' );
	$bar->remove_node( 'wp-logo' );
	$bar->remove_node( 'view-site' );
	$bar->add_node( array(
		'id'    => 'mm-ver-tienda',
		'title' => '🛒 Ver la tienda',
		'href'  => mm_frontend_url(),
		'meta'  => array( 'target' => '_blank' ),
	) );
	$bar->add_node( array(
		'id'    => 'mm-nuevo-producto',
		'title' => '＋ Nuevo producto',
		'href'  => admin_url( 'post-new.php?post_type=product' ),
	) );
}, 999 );

// Tras iniciar sesión, la tienda va directo a la lista de productos.
add_filter( 'login_redirect', function ( $redirect, $requested, $user ) {
	if ( $user instanceof WP_User && in_array( 'shop_manager', (array) $user->roles, true ) ) {
		return admin_url( 'index.php' );
	}
	return $redirect;
}, 10, 3 );

/* ---------------------------------------------------------------- */
/* Widget de ayuda en el Escritorio                                  */
/* ---------------------------------------------------------------- */
add_action( 'wp_dashboard_setup', function () {
	wp_add_dashboard_widget( 'mm_ayuda', '🛒 Cómo gestionar la tienda', function () {
		$new    = esc_url( admin_url( 'post-new.php?post_type=product' ) );
		$list   = esc_url( admin_url( 'edit.php?post_type=product' ) );
		$orders = esc_url( admin_url( 'admin.php?page=wc-orders' ) );
		$cats   = esc_url( admin_url( 'edit-tags.php?taxonomy=product_cat&post_type=product' ) );
		echo '<p style="font-size:14px"><a class="button button-primary button-hero" href="' . $new . '">＋ Subir un producto nuevo</a></p>';
		echo '<ol style="font-size:14px;line-height:1.7">';
		echo '<li><strong>Nombre</strong>: escríbelo arriba (por ejemplo, “Arroz Costeño 5 kg”).</li>';
		echo '<li><strong>Precio</strong>: en la caja “Datos del producto”, campo <em>Precio normal (S/)</em>. Para una oferta, usa <em>Precio rebajado</em>.</li>';
		echo '<li><strong>Stock</strong>: pestaña <em>Inventario</em> → marca “Gestionar inventario” y escribe la cantidad.</li>';
		echo '<li><strong>Foto y categoría</strong>: a la derecha, “Imagen del producto” y marca su categoría. Pulsa <em>Publicar</em>.</li>';
		echo '</ol>';
		echo '<p>El producto aparece en la web al instante. <a href="' . $list . '">Ver todos los productos</a> · <a href="' . $cats . '">Categorías</a></p>';
		echo '<hr><p style="font-size:14px">📦 <strong>Pedidos</strong>: entra en <a href="' . $orders . '">WooCommerce → Pedidos</a>. Los pedidos nuevos llegan como <em>Procesando</em>. Cuando lo entregues, cámbialo a <em>Completado</em>.</p>';
	} );

	if ( mm_is_shop_manager() ) {
		global $wp_meta_boxes;
		$keep = array( 'mm_ayuda', 'woocommerce_dashboard_status' );
		foreach ( (array) $wp_meta_boxes['dashboard'] as $context => $prios ) {
			foreach ( $prios as $prio => $boxes ) {
				foreach ( array_keys( (array) $boxes ) as $id ) {
					if ( ! in_array( $id, $keep, true ) ) {
						unset( $wp_meta_boxes['dashboard'][ $context ][ $prio ][ $id ] );
					}
				}
			}
		}
	}
}, 999 );

/* ---------------------------------------------------------------- */
/* Mostrar los datos de entrega guardados por el frontend            */
/* ---------------------------------------------------------------- */
add_action( 'woocommerce_admin_order_data_after_shipping_address', function ( $order ) {
	$mode = $order->get_meta( '_mm_entrega' );
	if ( $mode ) {
		echo '<p><strong>Entrega:</strong> ' . esc_html( 'recojo' === $mode ? 'Recojo en tienda' : 'Delivery a domicilio' ) . '</p>';
	}
} );
