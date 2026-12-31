<?php
/**
 * GET isudev-shop-stats/v1/report: everything the screen shows for one period and device, in one response, so tabs,
 * sorting and searching need no further request. POST isudev-shop-stats/v1/settings: who is not counted.
 * (POST …/v1/collect is not a REST route; see collect.php.)
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

const CAPABILITY = 'view_woocommerce_reports';
const REPORT     = '/isudev-shop-stats/v1/report';
const SAVE       = '/isudev-shop-stats/v1/settings';
const PERIODS    = [ 1, 7, 30, 90, 365 ];

\add_action( 'rest_api_init', __NAMESPACE__ . '\\do_register_routes' );

/**
 * Register the routes.
 *
 * @return void
 */
function do_register_routes(): void {
	\register_rest_route(
		'isudev-shop-stats/v1',
		'/report',
		[
			'methods'             => \WP_REST_Server::READABLE,
			'permission_callback' => static fn() => \current_user_can( CAPABILITY ),
			'callback'            => static fn( \WP_REST_Request $request ) => \rest_ensure_response( get_report( (int) $request['days'], (string) $request['device'] ) ),
			'args'                => [
				'days'   => [
					'type'    => 'integer',
					'enum'    => PERIODS,
					'default' => 30,
				],
				'device' => [
					'type'    => 'string',
					'enum'    => [ '', 'm', 'd' ],
					'default' => '',
				],
			],
		]
	);

	\register_rest_route(
		'isudev-shop-stats/v1',
		'/settings',
		[
			'methods'             => \WP_REST_Server::CREATABLE,
			'permission_callback' => static fn() => \current_user_can( 'manage_woocommerce' ),
			'callback'            => __NAMESPACE__ . '\\save_settings',
			'args'                => [
				'roles'    => [
					'type'     => 'array',
					'items'    => [ 'type' => 'string' ],
					'required' => true,
				],
				'ips'      => [
					'type'     => 'array',
					'items'    => [ 'type' => 'string' ],
					'maxItems' => 100,
					'required' => true,
				],
				'visitors' => [
					'type'     => 'boolean',
					'required' => true,
				],
			],
		]
	);
}

/**
 * Save the settings. One wrong address stops the whole save: silently dropping it would keep counting that person.
 *
 * @param \WP_REST_Request $request Request.
 * @return \WP_REST_Response|\WP_Error
 */
function save_settings( \WP_REST_Request $request ) {
	$ips = \array_values( \array_unique( \array_filter( \array_map( 'trim', $request['ips'] ) ) ) );

	foreach ( $ips as $range ) {
		[ $ip, $bits ] = \explode( '/', $range, 2 ) + [ 1 => '8' ];

		if ( ! \filter_var( $ip, FILTER_VALIDATE_IP ) || ! \ctype_digit( $bits ) || (int) $bits < 8 || (int) $bits > ( \str_contains( $ip, ':' ) ? 128 : 32 ) ) {
			/* translators: %s: what was typed. */
			return new \WP_Error( 'isudev_shop_stats_ip', \sprintf( \__( 'This is not an IP address or range: %s', 'isudev-shop-stats' ), $range ), [ 'status' => 400 ] );
		}
	}

	\update_option(
		SETTINGS,
		[
			'roles'    => \array_values( \array_intersect( $request['roles'], \array_keys( \wp_roles()->role_objects ) ) ),
			'ips'      => $ips,
			'visitors' => $request['visitors'],
		],
		true
	);

	return \rest_ensure_response( get_options() );
}

/**
 * Address of the person looking at the settings, as it should be left out. Devices change the second half of an IPv6
 * address all the time, so that one becomes the range of the whole home or office.
 *
 * @return string
 */
function own_range(): string {
	$ip = client_ip();

	return \str_contains( $ip, ':' ) ? \inet_ntop( \substr( (string) \inet_pton( $ip ), 0, 8 ) . \str_repeat( "\0", 8 ) ) . '/64' : $ip;
}

/**
 * Labels as a list with shown names. Labels with the same name (city of the billing and of the shipping address) become
 * one row.
 *
 * @param array<array-key, int> $labels Stored label => number.
 * @param bool                  $raw    Show the label as it is (search terms).
 * @return array<int, array{name: string, n: int}>
 */
function get_named( array $labels, bool $raw = false ): array {
	$names = [];

	foreach ( $labels as $label => $n ) {
		$name           = $raw ? (string) $label : label_name( (string) $label );
		$names[ $name ] = ( $names[ $name ] ?? 0 ) + $n;
	}

	\arsort( $names );

	return \array_map(
		static fn( $name, $n ) => [
			'name' => (string) $name,
			'n'    => $n,
		],
		\array_keys( $names ),
		$names
	);
}

/**
 * Products with their numbers, image and address.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<int, array<string, mixed>>
 */
function get_product_rows( string $from, string $device ): array {
	$products = get_products( $from, $device );
	$ids      = \array_keys( $products );
	$rows     = [];

	\_prime_post_caches( $ids, false, true );
	\_prime_post_caches( \array_filter( \array_map( static fn( $id ) => (int) \get_post_thumbnail_id( $id ), $ids ) ), false, true );

	foreach ( $products as $id => $row ) {
		$rows[] = [
			'id'    => $id,
			'name'  => plain_title( $id ),
			'url'   => (string) \get_permalink( $id ),
			'image' => (string) \get_the_post_thumbnail_url( $id, 'woocommerce_gallery_thumbnail' ),
			'time'  => $row['open'] ? (int) \round( $row['time'] / $row['open'] ) : 0,
		] + $row;
	}

	return $rows;
}

/**
 * Latest visits with their steps: 50 of all, 50 that left with a cart and 50 that ordered, without repeats.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<int, array<string, mixed>>
 */
function get_visit_rows( string $from, string $device ): array {
	$visits = [];

	foreach ( [ '', 'cart', 'order' ] as $show ) {
		foreach ( get_visits( $from, $device, $show ) as $visit ) {
			$visits[ $visit['visit'] ] = $visit;
		}
	}

	\uasort( $visits, static fn( $a, $b ) => $b['started'] <=> $a['started'] );

	$events = get_events( \array_map( 'strval', \array_keys( $visits ) ) );
	$rows   = [];

	\_prime_post_caches( \array_unique( \array_map( 'intval', \array_column( \array_merge( ...\array_values( $events ) ), 'object_id' ) ) ), false, false );

	foreach ( $visits as $id => $visit ) {
		$rows[] = [
			'date'   => (string) \mysql2date( 'j M, H:i', $visit['started'] ),
			'device' => $visit['device'],
			'source' => source_name( $visit['source'] ),
			'pages'  => (int) $visit['pages'],
			'step'   => (int) $visit['step'],
			'result' => step_name( (int) $visit['step'] ),
			'value'  => (int) $visit['value'] / 100,
			'events' => \array_map(
				static fn( $event ) => [
					'time' => \substr( $event['at'], 11, 8 ),
					'kind' => $event['kind'],
					'text' => event_text( $event ),
				],
				$events[ $id ] ?? []
			),
		];
	}

	return $rows;
}

/**
 * Sources or campaigns with names.
 *
 * @param string $kind   "from" or "camp".
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<int, array<string, mixed>>
 */
function get_source_rows( string $kind, string $from, string $device ): array {
	return \array_map(
		static fn( $row ) => [
			'name'     => 'from' === $kind ? source_name( $row['label'] ) : $row['label'],
			'visitors' => (int) $row['visitors'],
			'carts'    => (int) $row['carts'],
			'orders'   => (int) $row['orders'],
			'value'    => (int) $row['value'] / 100,
		],
		get_sources( $kind, $from, $device )
	);
}

/**
 * How a page was read: views, seconds per view, how many got to the middle and to the end.
 *
 * @param int $views Views.
 * @param int $time  Seconds of all views.
 * @param int $half  Views that got to the middle.
 * @param int $full  Views that got to the end.
 * @return array{views: int, time: int, half: int, full: int}
 */
function get_read( int $views, int $time, int $half, int $full ): array {
	return [
		'views' => $views,
		'time'  => $views ? (int) \round( $time / $views ) : 0,
		'half'  => $half,
		'full'  => $full,
	];
}

/**
 * Pages with titles.
 *
 * @param string $kind   "exit" or "landing".
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<int, array{name: string, n: int}>
 */
function get_page_rows( string $kind, string $from, string $device ): array {
	return \array_map(
		static fn( $row ) => [
			'name' => page_title( $row['label'], (int) $row['object_id'] ),
			'n'    => (int) $row['n'],
		],
		get_pages( $kind, $from, $device )
	);
}

/**
 * Every day of the period, also the empty ones.
 *
 * @param string                                     $from   First day.
 * @param string                                     $device Device.
 * @param array<string, array{n: int, value: float}> $sales  See get_order_sums().
 * @return array<int, array<string, mixed>>
 */
function get_day_rows( string $from, string $device, array $sales ): array {
	$days = get_days( $from, $device );
	$rows = [];

	$now = now();

	for ( $day = new \DateTimeImmutable( $from, \wp_timezone() ); $day <= $now; $day = $day->modify( '+1 day' ) ) {
		$date   = $day->format( 'Y-m-d' );
		$row    = $days[ $date ] ?? [];
		$rows[] = [
			'name'    => (string) \wp_date( 'D, j M', $day->getTimestamp() ),
			'visitor' => $row['visitor'] ?? 0,
			'entry'   => $row['entry'] ?? 0,
			'add'     => $row['add'] ?? 0,
			'order'   => $sales[ $date ]['n'] ?? 0,
			'value'   => \round( $sales[ $date ]['value'] ?? 0, 2 ),
		];
	}

	return $rows;
}

/**
 * What only a visitor number can tell: who came back, and how long the way to an order was.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<string, mixed>
 */
function get_loyalty( string $from, string $device ): array {
	$returning = get_returning( $from, $device );
	$orders    = get_orders( $from, $device );
	$visits    = \array_count_values( \array_map( static fn( $row ) => \min( 5, (int) $row['visits'] ), $orders ) );
	$sources   = \array_count_values( \array_column( $orders, 'source' ) );

	\ksort( $visits );
	\arsort( $sources );

	return [
		'types'   => \array_map(
			static fn( $type, $name ) => [
				'name'   => $name,
				'visits' => (int) ( $returning[ $type ]['visits'] ?? 0 ),
				'carts'  => (int) ( $returning[ $type ]['carts'] ?? 0 ),
				'orders' => (int) ( $returning[ $type ]['orders'] ?? 0 ),
				'value'  => (int) ( $returning[ $type ]['value'] ?? 0 ) / 100,
			],
			[ 'new', 'back' ],
			[ \__( 'First visit', 'isudev-shop-stats' ), \__( 'Came back', 'isudev-shop-stats' ) ]
		),
		'orders'  => \count( $orders ),
		'days'    => $orders ? \round( \array_sum( \array_column( $orders, 'days' ) ) / \count( $orders ), 1 ) : 0,
		'visits'  => \array_map(
			static fn( $count, $n ) => [
				/* translators: %s: which visit in a row, "2" or "5+". */
				'name' => \sprintf( \__( 'On visit %s', 'isudev-shop-stats' ), 5 === $count ? '5+' : $count ),
				'n'    => $n,
			],
			\array_keys( $visits ),
			$visits
		),
		'sources' => \array_map(
			static fn( $source, $n ) => [
				'name' => source_name( (string) $source ),
				'n'    => $n,
			],
			\array_keys( $sources ),
			$sources
		),
		'pairs'   => \array_map(
			static fn( $row ) => [
				'name' => plain_title( (int) $row['a'] ) . ' + ' . plain_title( (int) $row['b'] ),
				'n'    => (int) $row['n'],
			],
			get_pairs( $from, $device )
		),
	];
}

/**
 * Main numbers of a period.
 *
 * @param array<string, int>                         $totals See get_totals().
 * @param array<string, array{n: int, value: float}> $sales  See get_order_sums(); only days of the period.
 * @return array{visitors: int, buyers: int, orders: int, value: float}
 */
function get_main( array $totals, array $sales ): array {
	return [
		'visitors' => $totals['visitor'] ?? 0,
		'buyers'   => $totals[ 'reach:' . STEP_ORDER ] ?? 0,
		'orders'   => (int) \array_sum( \array_column( $sales, 'n' ) ),
		'value'    => \round( \array_sum( \array_column( $sales, 'value' ) ), 2 ),
	];
}

/**
 * The whole report.
 *
 * @param int    $days   Number of days up to today.
 * @param string $device '' = all, m, d.
 * @return array<string, mixed>
 */
function get_report( int $days, string $device ): array {
	$from     = now()->modify( '-' . ( $days - 1 ) . ' days' )->format( 'Y-m-d' );
	$previous = now()->modify( '-' . ( 2 * $days - 1 ) . ' days' )->format( 'Y-m-d' );
	$first    = get_first_day();
	$totals   = get_totals( $from, $device );
	$funnel   = get_funnel( $totals );
	$types    = get_page_types( $from, $device );
	$sales    = get_order_sums( $previous, $device );
	$current  = \array_filter( $sales, static fn( $day ) => $day >= $from, ARRAY_FILTER_USE_KEY );
	$before   = get_main( get_totals( $previous, $device, $from ), \array_diff_key( $sales, $current ) );

	// Visitors are compared only when the whole previous period was counted; orders go back further.
	if ( '' === $first || $first > $previous ) {
		$before['visitors'] = 0;
		$before['buyers']   = 0;
	}

	return [
		'empty'    => '' === $first,
		'since'    => $first > $from ? (string) \mysql2date( 'j F Y', $first ) : '',
		'main'     => get_main( $totals, $current ),
		'before'   => $before,
		'devices'  => \array_map(
			static function ( $one ) use ( $from ): array {
				$sums = get_totals( $from, $one );

				return [
					'visitors' => $sums['visitor'] ?? 0,
					'buyers'   => $sums[ 'reach:' . STEP_ORDER ] ?? 0,
				];
			},
			[
				'm' => 'm',
				'd' => 'd',
			]
		),
		'totals'   => [
			'visitor'  => $totals['visitor'] ?? 0,
			'deeper'   => $totals['deeper'] ?? 0,
			'entry'    => $totals['entry'] ?? 0,
			'page'     => \array_sum( \array_filter( $totals, static fn( $name ) => \str_starts_with( $name, 'page:' ), ARRAY_FILTER_USE_KEY ) ),
			'time'     => $totals['time'] ?? 0,
			'checkout' => $totals['page:checkout'] ?? 0,
		],
		'days'     => get_day_rows( $from, $device, $current ),
		'hours'    => get_labels( 'hour', $from, $device ),
		'landings' => get_page_rows( 'landing', $from, $device ),
		'camps'    => get_source_rows( 'camp', $from, $device ),
		'traits'   => \array_map( static fn( $kind ) => get_named( get_labels( $kind, $from, $device, 10 ) ), [ 'browser', 'system', 'screen' ] ),
		'language' => get_labels( 'language', $from, $device, 10 ),
		'types'    => \array_map(
			static fn( $page, $row ) => [ 'name' => page_name( (string) $page ) ] + get_read( $row['page'], $row['time'] ?? 0, $row[50] ?? 0, $row[100] ?? 0 ) + [
				'good'     => $row['good'] ?? 0,
				'poor'     => $row['poor'] ?? 0,
				'measured' => ( $row['good'] ?? 0 ) + ( $row['fair'] ?? 0 ) + ( $row['poor'] ?? 0 ),
			],
			\array_keys( $types ),
			$types
		),
		'contents' => \array_map(
			static fn( $row ) => [
				'name' => plain_title( (int) $row['object_id'] ),
				'url'  => (string) \get_permalink( (int) $row['object_id'] ),
			] + get_read( (int) $row['page'], (int) $row['time'], (int) $row['half'], (int) $row['full'] ),
			get_contents( $from, $device )
		),
		'lost'     => get_named( get_labels( 'lost', $from, $device ), true ),
		'taps'     => get_named( get_labels( 'tap', $from, $device, 40 ) ),
		'orders'   => get_order_facts( $from, $device ),
		'loyalty'  => get_loyalty( $from, $device ),
		'funnel'   => \array_map(
			static fn( $step, $n ) => [
				'name' => step_name( $step ),
				'n'    => $n,
			],
			\array_keys( $funnel ),
			$funnel
		),
		'exits'    => get_page_rows( 'exit', $from, $device ),
		'sources'  => get_source_rows( 'from', $from, $device ),
		'products' => get_product_rows( $from, $device ),
		'clicks'   => get_named( get_labels( 'click', $from, $device, 40 ) ),
		'places'   => \array_map(
			static fn( $row ) => [
				'name' => label_name( $row['place'] ),
				'see'  => (int) $row['see'],
				'pick' => (int) $row['pick'],
			],
			get_places( $from, $device )
		),
		'details'  => \array_map(
			static fn( $row ) => [
				'name'  => plain_title( (int) $row['object_id'] ),
				'url'   => (string) \get_permalink( (int) $row['object_id'] ),
				'click' => label_name( $row['label'] ),
				'n'     => (int) $row['n'],
			],
			get_product_clicks( $from, $device )
		),
		'none'     => get_named( get_labels( 'none', $from, $device ), true ),
		'found'    => get_named( get_labels( 'search', $from, $device ), true ),
		'last'     => get_named( get_last_fields( $from, $device ) ),
		'errors'   => get_named( get_labels( 'error', $from, $device ) ),
		'fields'   => get_named( get_labels( 'field', $from, $device ) ),
		'visits'   => get_visit_rows( $from, $device ),
	];
}
