<?php
/**
 * Facts read from the shop's own orders: shipping, payment, coupons, cities. Nothing is stored for them, so they also
 * cover orders from before the plugin, and leaving out an account or an address works backwards.
 *
 * Number, value and day of all orders come from one light query (get_order_sums()), so they are complete in a large
 * shop too. The details need whole order objects and stop at MAX_ORDERS.
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

// Enough for a quarter of most shops; the screen says when it was not.
const MAX_ORDERS  = 1000;
const ORDER_VIAS  = [ 'checkout', 'store-api' ];
const DEVICE_META = '_wc_order_attribution_device_type';

/**
 * Statuses that are not a sale: the ones WooCommerce → Analytics leaves out, so both show the same number.
 *
 * @return string[] Without "wc-".
 */
function lost_statuses(): array {
	return \array_merge( (array) \get_option( 'woocommerce_excluded_report_order_statuses', [ 'pending', 'failed', 'cancelled' ] ), [ 'checkout-draft', 'auto-draft', 'trash' ] );
}

/**
 * Whether an order belongs to the report: on the chosen device, not placed by somebody left out in the settings.
 *
 * @param string $wanted Device; '' = all.
 * @param string $used   Device kept by WooCommerce: Desktop, Mobile, Tablet or nothing.
 * @param int    $user   Account, 0 = guest.
 * @param string $ip     Address of the buyer.
 * @return bool
 */
function is_wanted_order( string $wanted, string $used, int $user, string $ip ): bool {
	$account = $user ? \get_userdata( $user ) : false;

	return ( '' === $wanted || ( '' !== $used && ( 'Desktop' === $used ? 'd' : 'm' ) === $wanted ) )
		&& ! is_excluded( $account ? $account->roles : [], $ip );
}

/**
 * Sales per day: number of orders and their value after refunds. The only place that reads the order tables directly,
 * for both order storages: objects of a whole year would take minutes.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<string, array{n: int, value: float}> Day => sums.
 */
function get_order_sums( string $from, string $device ): array {
	global $wpdb;

	$start = \gmdate( 'Y-m-d H:i:s', ( new \DateTimeImmutable( $from, \wp_timezone() ) )->getTimestamp() );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- See above.
	if ( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
		$orders = $wpdb->prefix . 'wc_orders';
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.status, o.date_created_gmt AS created, o.total_amount AS total, o.customer_id AS user, o.ip_address AS ip, m.meta_value AS device,
				(SELECT SUM(r.total_amount) FROM %i r WHERE r.parent_order_id = o.id AND r.type = 'shop_order_refund') AS refunded
				FROM %i o JOIN %i d ON d.order_id = o.id AND d.created_via IN (%s,%s) LEFT JOIN %i m ON m.order_id = o.id AND m.meta_key = %s
				WHERE o.type = 'shop_order' AND o.date_created_gmt >= %s",
				$orders,
				$orders,
				$wpdb->prefix . 'wc_order_operational_data',
				ORDER_VIAS[0],
				ORDER_VIAS[1],
				$wpdb->prefix . 'wc_orders_meta',
				DEVICE_META,
				$start
			),
			ARRAY_A
		);
	} else {
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.post_status AS status, o.post_date_gmt AS created, t.meta_value AS total, u.meta_value AS user, i.meta_value AS ip, m.meta_value AS device,
				(SELECT SUM(x.meta_value) FROM %i r JOIN %i x ON x.post_id = r.ID AND x.meta_key = '_order_total' WHERE r.post_parent = o.ID AND r.post_type = 'shop_order_refund') AS refunded
				FROM %i o JOIN %i v ON v.post_id = o.ID AND v.meta_key = '_created_via' AND v.meta_value IN (%s,%s)
				LEFT JOIN %i t ON t.post_id = o.ID AND t.meta_key = '_order_total'
				LEFT JOIN %i u ON u.post_id = o.ID AND u.meta_key = '_customer_user'
				LEFT JOIN %i i ON i.post_id = o.ID AND i.meta_key = '_customer_ip_address'
				LEFT JOIN %i m ON m.post_id = o.ID AND m.meta_key = %s
				WHERE o.post_type = 'shop_order' AND o.post_date_gmt >= %s",
				$wpdb->posts,
				$wpdb->postmeta,
				$wpdb->posts,
				$wpdb->postmeta,
				ORDER_VIAS[0],
				ORDER_VIAS[1],
				$wpdb->postmeta,
				$wpdb->postmeta,
				$wpdb->postmeta,
				$wpdb->postmeta,
				DEVICE_META,
				$start
			),
			ARRAY_A
		);
	}
	// phpcs:enable

	$lost = lost_statuses();
	$rows = \array_filter( (array) $rows, static fn( $row ) => ! \in_array( \preg_replace( '/^wc-/', '', $row['status'] ), $lost, true ) );
	$zone = \wp_timezone();
	$days = [];

	\cache_users( \array_unique( \array_filter( \array_map( 'intval', \array_column( $rows, 'user' ) ) ) ) );

	foreach ( $rows as $row ) {
		if ( is_wanted_order( $device, (string) $row['device'], (int) $row['user'], (string) $row['ip'] ) ) {
			$day = ( new \DateTimeImmutable( $row['created'], new \DateTimeZone( 'UTC' ) ) )->setTimezone( $zone )->format( 'Y-m-d' );

			$days[ $day ] ??= [
				'n'     => 0,
				'value' => 0.0,
			];

			++$days[ $day ]['n'];
			$days[ $day ]['value'] += (float) $row['total'] + (float) $row['refunded'];
		}
	}

	return $days;
}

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
			return \in_array( $order->get_created_via(), ORDER_VIAS, true )
				&& is_wanted_order( $device, (string) $order->get_meta( DEVICE_META ), $order->get_customer_id(), $order->get_customer_ip_address() );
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
		'sales' => 0,
		'items' => 0,
	];

	foreach ( get_shop_orders( $from, $device ) as $order ) {
		$sale  = ! $order->has_status( lost_statuses() );
		$value = $sale ? (float) $order->get_total() - (float) $order->get_total_refunded() : 0.0;
		$names = [
			// The titles at the time of the order: a method may be renamed or gone by now.
			'shipping' => \array_map( static fn( $item ) => $item->get_name(), $order->get_shipping_methods() ),
			'payment'  => [ $order->get_payment_method_title() ],
			'coupons'  => $order->get_coupon_codes(),
			'cities'   => [ \mb_convert_case( \trim( $order->get_shipping_city() ? $order->get_shipping_city() : $order->get_billing_city() ), MB_CASE_TITLE, 'UTF-8' ) ],
			'accounts' => [ $order->get_customer_id() ? \__( 'With an account', 'isudev-shop-stats' ) : \__( 'As a guest', 'isudev-shop-stats' ) ],
		];

		++$total['n'];
		$total['sales'] += (int) $sale;
		$total['items'] += $sale ? $order->get_item_count() : 0;

		foreach ( $names as $fact => $list ) {
			foreach ( \array_unique( $list ) as $name ) {
				$name = '' !== (string) $name ? (string) $name : \__( 'None', 'isudev-shop-stats' );

				$facts[ $fact ][ $name ] ??= [
					'name'  => $name,
					'n'     => 0,
					'sales' => 0,
					'value' => 0.0,
				];

				++$facts[ $fact ][ $name ]['n'];
				$facts[ $fact ][ $name ]['sales'] += (int) $sale;
				$facts[ $fact ][ $name ]['value'] += $value;
			}
		}
	}

	return [
		'total' => $total,
		'limit' => MAX_ORDERS,
	] + \array_map(
		static function ( $rows ) {
			\usort( $rows, static fn( $a, $b ) => [ $b['sales'], $b['n'] ] <=> [ $a['sales'], $a['n'] ] );

			return \array_slice( $rows, 0, 20 );
		},
		$facts
	);
}
