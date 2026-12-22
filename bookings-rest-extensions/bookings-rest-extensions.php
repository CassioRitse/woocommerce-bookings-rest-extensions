<?php
/**
 * Plugin Name:       Bookings REST Extensions for WooCommerce
 * Description:       REST endpoints WooCommerce Bookings does not ship: batch create/update of resources (with availability), and create/batch create/batch delete of bookings.
 * Version:           1.0.1
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, woocommerce-bookings
 * License:           GPL-2.0-or-later
 * Text Domain:       bookings-rest-extensions
 *
 * @package BookingsRestExtensions
 */

defined( 'ABSPATH' ) || exit;

define( 'WCBRE_NAMESPACE', 'wc-bookings-ext/v1' );

// The plugin does not touch orders; declaring it avoids WooCommerce's "incompatible plugin" warning when HPOS is on.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

/*
 * The official product endpoints (PUT /wc-bookings/v1/products/{id}) return
 * resource_ids and resources_assignment but ignore them on write. Apply them
 * here; Bookings' product save() then stores the product/resource links.
 */
add_filter(
	'woocommerce_rest_pre_insert_product_object',
	static function ( $product, $request ) {
		if ( $product instanceof WC_Product_Booking ) {
			$product->set_props( array_intersect_key( $request->get_params(), array_flip( array( 'resource_ids', 'resources_assignment' ) ) ) );
		}
		return $product;
	},
	10,
	2
);

add_action(
	'rest_api_init',
	static function () {
		if ( ! class_exists( 'WC_Bookings_REST_Booking_Controller' ) ) {
			return; // WooCommerce Bookings is not active.
		}

		require_once __DIR__ . '/includes/class-wcbre-bookings-controller.php';
		require_once __DIR__ . '/includes/class-wcbre-resources-controller.php';

		( new WCBRE_Bookings_Controller() )->register_routes();
		( new WCBRE_Resources_Controller() )->register_routes();
	}
);
