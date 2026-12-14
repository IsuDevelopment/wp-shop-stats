<?php
/**
 * Cart and order events, counted in PHP: these hooks run for every theme, the classic and the block checkout and the
 * Store API, also when the browser script is blocked. Linked to a visit only when the visit cookie exists, and
 * tracker.js sets that cookie only after analytics consent.
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

const ORDER_META = '_isudev_ss_counted';

\add_action( 'woocommerce_add_to_cart', __NAMESPACE__ . '\\do_count_add', 10, 2 );
\add_action( 'woocommerce_cart_item_removed', __NAMESPACE__ . '\\do_count_remove', 10, 2 );
\add_action( 'woocommerce_store_api_checkout_order_processed', __NAMESPACE__ . '\\do_count_order' );
\add_action( 'woocommerce_checkout_order_created', __NAMESPACE__ . '\\do_count_order' );

/**
 * Bots and the accounts and addresses left out in the settings.
 *
 * @return bool
 */
function is_ignored(): bool {
	return is_bot() || is_excluded( \wp_get_current_user()->roles, client_ip() );
}

/**
 * Store one server event.
 *
 * @param array<int, array{0: string, 1: int, 2: string, 3: int}> $daily Rows for the daily sums.
 * @param string                                                  $kind  Visit step.
 * @param int                                                     $id    Object of the step.
 * @param int                                                     $value Order value in hundredths.
 * @return void
 */
function record( array $daily, string $kind, int $id = 0, int $value = 0 ): void {
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- Only 16 hex characters are accepted later.
	$visit = \is_string( $_COOKIE[ COOKIE ] ?? null ) ? $_COOKIE[ COOKIE ] : '';
	$about = [
		'visitor' => \is_string( $_COOKIE[ VISITOR_COOKIE ] ?? null ) ? $_COOKIE[ VISITOR_COOKIE ] : '',
		'value'   => $value,
	];
	// phpcs:enable

	add_daily( $daily );
	add_visitor( visitor_key( $visit ), [ [ $kind, $id, '', 1 ] ], $about );
	add_visit( $visit, [ [ $kind, $id, '', 0 ] ], $about );
}

/**
 * Product added to the cart.
 *
 * @param string $key        Cart item key.
 * @param int    $product_id Product.
 * @return void
 */
function do_count_add( $key, $product_id ): void {
	if ( ! is_ignored() ) {
		record( [ [ 'add', (int) $product_id, '', 1 ] ], 'add', (int) $product_id );
	}
}

/**
 * Product removed from the cart.
 *
 * @param string   $key  Cart item key.
 * @param \WC_Cart $cart Cart.
 * @return void
 */
function do_count_remove( $key, $cart ): void {
	$product_id = (int) ( $cart->removed_cart_contents[ $key ]['product_id'] ?? 0 );

	if ( $product_id && ! is_ignored() ) {
		record( [ [ 'remove', $product_id, '', 1 ] ], 'remove', $product_id );
	}
}

/**
 * Order placed (paid or not). A repeated payment attempt for the same order is not counted again.
 *
 * @param \WC_Order $order Order.
 * @return void
 */
function do_count_order( \WC_Order $order ): void {
	if ( is_ignored() || $order->get_meta( ORDER_META ) ) {
		return;
	}

	$value = \max( 0, (int) \round( 100 * (float) $order->get_total() ) );
	$rows  = [ [ 'order', 0, '', 1 ], [ 'value', 0, '', $value ] ];

	foreach ( $order->get_items() as $item ) {
		if ( $item instanceof \WC_Order_Item_Product ) {
			$rows[] = [ 'sold', $item->get_product_id(), '', \max( 1, (int) $item->get_quantity() ) ];
		}
	}

	$order->update_meta_data( ORDER_META, '1' );
	$order->save_meta_data();

	record( $rows, 'order', 0, $value );
}
