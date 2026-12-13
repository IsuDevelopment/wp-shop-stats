<?php
/**
 * GET isudev-shop-stats/v1/report: everything the screen shows for one period and device, in one response, so tabs,
 * sorting and searching need no further request. (POST …/v1/collect is not a REST route; see collect.php.)
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

const CAPABILITY = 'view_woocommerce_reports';
const REPORT     = '/isudev-shop-stats/v1/report';
const PERIODS    = [ 1, 7, 30, 90 ];

\add_action( 'rest_api_init', __NAMESPACE__ . '\\do_register_route' );

/**
 * Register the route.
 *
 * @return void
 */
function do_register_route(): void {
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
}

/**
 * Labels as a list with shown names.
 *
 * @param array<string, int> $labels Stored label => number.
 * @param bool               $raw    Show the label as it is (search terms).
 * @return array<int, array{name: string, n: int}>
 */
function get_named( array $labels, bool $raw = false ): array {
	return \array_map(
		static fn( $label, $n ) => [
			'name' => $raw ? (string) $label : label_name( (string) $label ),
			'n'    => $n,
		],
		\array_keys( $labels ),
		$labels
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
			'source' => '' === $visit['source'] ? \__( 'Unknown', 'isudev-shop-stats' ) : label_name( $visit['source'] ),
			'pages'  => (int) $visit['pages'],
			'step'   => (int) $visit['step'],
			'result' => step_name( (int) $visit['step'] ),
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
 * The whole report.
 *
 * @param int    $days   Number of days up to today.
 * @param string $device '' = all, m, d.
 * @return array<string, mixed>
 */
function get_report( int $days, string $device ): array {
	$from   = now()->modify( '-' . ( $days - 1 ) . ' days' )->format( 'Y-m-d' );
	$first  = get_first_day();
	$totals = get_totals( $from, $device );
	$funnel = get_funnel( $from, $device );

	return [
		'empty'    => '' === $first,
		'since'    => $first > $from ? (string) \mysql2date( 'j F Y', $first ) : '',
		'totals'   => [
			'entry'    => $totals['entry'] ?? 0,
			'product'  => $totals['page:product'] ?? 0,
			'add'      => $totals['add'] ?? 0,
			'checkout' => $totals['page:checkout'] ?? 0,
			'order'    => $totals['order'] ?? 0,
		],
		'funnel'   => \array_map(
			static fn( $step, $n ) => [
				'name' => step_name( $step ),
				'n'    => $n,
			],
			\array_keys( $funnel ),
			$funnel
		),
		'exits'    => \array_map(
			static fn( $row ) => [
				'name' => page_title( $row['last_page'], (int) $row['last_id'] ),
				'n'    => (int) $row['n'],
			],
			get_exits( $from, $device )
		),
		'entries'  => get_named( get_labels( 'entry', $from, $device, 15 ) ),
		'sources'  => \array_map(
			static fn( $row ) => [
				'name'   => '' === $row['source'] ? \__( 'Unknown', 'isudev-shop-stats' ) : label_name( $row['source'] ),
				'visits' => (int) $row['visits'],
				'carts'  => (int) $row['carts'],
				'orders' => (int) $row['orders'],
			],
			get_sources( $from, $device )
		),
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
