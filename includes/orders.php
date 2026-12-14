<?php
/**
 * Facts read from the shop's own orders: shipping, payment, coupons, cities. Nothing is stored for them, so they also
 * cover orders from before the plugin, and leaving out an account or an address works backwards.
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

// Enough for a quarter of most shops; the screen says when it was not.
const MAX_ORDERS = 1000;

/**
 * Orders placed by customers in the shop, newest first. Not the ones typed in by staff.
 *
 * @param string $from   First day.
 * @param string $device Device; WooCommerce keeps it with the order since version 8.5.
 * @return \WC_Order[]
 */
function get_shop_orders( string $from, string $device ): array {
	$orders = \wc_get_orders(
		[
			'type'         => 'shop_order',
			'status'       => \array_diff( \array_keys( \wc_get_order_statuses() ), [ 'wc-checkout-draft' ] ),
			'date_created' => '>=' . ( new \DateTimeImmutable( $from, \wp_timezone() ) )->getTimestamp(),
			'limit'        => MAX_ORDERS,
		]
	);

	\cache_users( \array_unique( \array_filter( \array_map( static fn( $order ) => $order->get_customer_id(), $orders ) ) ) );

	return \array_filter(
		$orders,
		static function ( $order ) use ( $device ): bool {
			$used = (string) $order->get_meta( '_wc_order_attribution_device_type' );
			$user = $order->get_user();

			return \in_array( $order->get_created_via(), [ 'checkout', 'store-api' ], true )
				&& ( '' === $device || ( '' !== $used && ( 'Desktop' === $used ? 'd' : 'm' ) === $device ) )
				&& ! is_excluded( $user ? $user->roles : [], $order->get_customer_ip_address() );
		}
	);
}

/**
 * Orders summed by shipping, payment, coupon, city and account.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<string, mixed>
 */
function get_order_facts( string $from, string $device ): array {
	$facts = \array_fill_keys( [ 'shipping', 'payment', 'coupons', 'cities', 'accounts' ], [] );
	$total = [
		'n'     => 0,
		'paid'  => 0,
		'value' => 0.0,
		'items' => 0,
	];

	foreach ( get_shop_orders( $from, $device ) as $order ) {
		$paid  = $order->is_paid() || $order->has_status( 'refunded' );
		$value = (float) $order->get_total();
		$names = [
			// The titles at the time of the order: a method may be renamed or gone by now.
			'shipping' => \array_map( static fn( $item ) => $item->get_name(), $order->get_shipping_methods() ),
			'payment'  => [ $order->get_payment_method_title() ],
			'coupons'  => $order->get_coupon_codes(),
			'cities'   => [ \mb_convert_case( \trim( $order->get_shipping_city() ? $order->get_shipping_city() : $order->get_billing_city() ), MB_CASE_TITLE, 'UTF-8' ) ],
			'accounts' => [ $order->get_customer_id() ? \__( 'With an account', 'isudev-shop-stats' ) : \__( 'As a guest', 'isudev-shop-stats' ) ],
		];

		++$total['n'];
		$total['paid']  += (int) $paid;
		$total['value'] += $value;
		$total['items'] += $order->get_item_count();

		foreach ( $names as $fact => $list ) {
			foreach ( \array_unique( $list ) as $name ) {
				$name = '' !== (string) $name ? (string) $name : \__( 'None', 'isudev-shop-stats' );

				$facts[ $fact ][ $name ] ??= [
					'name'  => $name,
					'n'     => 0,
					'paid'  => 0,
					'value' => 0.0,
				];

				++$facts[ $fact ][ $name ]['n'];
				$facts[ $fact ][ $name ]['paid']  += (int) $paid;
				$facts[ $fact ][ $name ]['value'] += $value;
			}
		}
	}

	return [
		'total' => $total,
		'limit' => MAX_ORDERS,
	] + \array_map(
		static function ( $rows ) {
			\usort( $rows, static fn( $a, $b ) => $b['n'] <=> $a['n'] );

			return \array_slice( $rows, 0, 20 );
		},
		$facts
	);
}
