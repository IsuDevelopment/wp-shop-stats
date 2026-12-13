<?php
/**
 * Read queries for the screen. Every function takes the first day (Y-m-d) and a device ('' = all, m, d).
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own tables, admin screen only.

/**
 * Sums per kind.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<string, int>
 */
function get_totals( string $from, string $device ): array {
	global $wpdb;

	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT IF(kind = 'page', CONCAT('page:', label), kind) AS name, SUM(n) AS n FROM %i WHERE day >= %s AND device LIKE %s GROUP BY name", table( 'daily' ), $from, $device ? $device : '%' ), ARRAY_A );

	return \array_map( 'intval', \array_column( (array) $rows, 'n', 'name' ) );
}

/**
 * Labels of one kind, largest first.
 *
 * @param string $kind   Kind.
 * @param string $from   First day.
 * @param string $device Device.
 * @param int    $limit  Rows.
 * @return array<string, int>
 */
function get_labels( string $kind, string $from, string $device, int $limit = 30 ): array {
	global $wpdb;

	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT label, SUM(n) AS n FROM %i WHERE kind = %s AND day >= %s AND device LIKE %s AND label <> '' GROUP BY label ORDER BY n DESC LIMIT %d", table( 'daily' ), $kind, $from, $device ? $device : '%', $limit ), ARRAY_A );

	return \array_map( 'intval', \array_column( (array) $rows, 'n', 'label' ) );
}

/**
 * Numbers per product: see, pick, open, time, add, remove, sold.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<int, array<string, int>>
 */
function get_products( string $from, string $device ): array {
	global $wpdb;

	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT object_id, IF(kind = 'page', 'open', kind) AS name, SUM(n) AS n FROM %i WHERE day >= %s AND device LIKE %s AND object_id > 0 AND (kind IN ('see','pick','time','add','remove','sold') OR (kind = 'page' AND label = 'product')) GROUP BY object_id, name", table( 'daily' ), $from, $device ? $device : '%' ), ARRAY_A );
	$data = [];

	foreach ( (array) $rows as $row ) {
		$id            = (int) $row['object_id'];
		$data[ $id ] ??= \array_fill_keys( [ 'see', 'pick', 'open', 'time', 'add', 'remove', 'sold' ], 0 );

		$data[ $id ][ $row['name'] ] = (int) $row['n'];
	}

	return $data;
}

/**
 * Views and clicks of product cards per place.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<int, array{place: string, see: string, pick: string}>
 */
function get_places( string $from, string $device ): array {
	global $wpdb;

	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT label AS place, SUM(IF(kind = 'see', n, 0)) AS see, SUM(IF(kind = 'pick', n, 0)) AS pick FROM %i WHERE kind IN ('see','pick') AND day >= %s AND device LIKE %s GROUP BY label ORDER BY see DESC", table( 'daily' ), $from, $device ? $device : '%' ), ARRAY_A );
}

/**
 * Products with the most clicks of one name, for "which sold-out size do people want".
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @param int    $limit  Rows.
 * @return array<int, array{object_id: string, label: string, n: string}>
 */
function get_product_clicks( string $from, string $device, int $limit = 30 ): array {
	global $wpdb;

	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT object_id, label, SUM(n) AS n FROM %i WHERE kind = 'click' AND object_id > 0 AND day >= %s AND device LIKE %s GROUP BY object_id, label ORDER BY n DESC LIMIT %d", table( 'daily' ), $from, $device ? $device : '%', $limit ), ARRAY_A );
}

/**
 * Visits that got at least as far as each step.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<int, int> Step => visits.
 */
function get_funnel( string $from, string $device ): array {
	global $wpdb;

	$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT step, COUNT(*) AS n FROM %i WHERE started >= %s AND device LIKE %s GROUP BY step', table( 'visits' ), $from, $device ? $device : '%' ), ARRAY_A );
	$ended  = \array_map( 'intval', \array_column( (array) $rows, 'n', 'step' ) );
	$funnel = [];

	foreach ( \range( STEP_VISIT, STEP_ORDER ) as $step ) {
		$funnel[ $step ] = \array_sum( \array_filter( $ended, static fn( $last ) => $last >= $step, ARRAY_FILTER_USE_KEY ) );
	}

	return $funnel;
}

/**
 * Visits, carts and orders per source.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<int, array{source: string, visits: string, carts: string, orders: string}>
 */
function get_sources( string $from, string $device ): array {
	global $wpdb;

	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT source, COUNT(*) AS visits, SUM(step >= %d) AS carts, SUM(step >= %d) AS orders FROM %i WHERE started >= %s AND device LIKE %s GROUP BY source ORDER BY visits DESC LIMIT 15', STEP_ADD, STEP_ORDER, table( 'visits' ), $from, $device ? $device : '%' ), ARRAY_A );
}

/**
 * Last pages of visits without an order.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<int, array{last_page: string, last_id: string, n: string}>
 */
function get_exits( string $from, string $device ): array {
	global $wpdb;

	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT last_page, last_id, COUNT(*) AS n FROM %i WHERE step < %d AND last_page <> '' AND started >= %s AND device LIKE %s GROUP BY last_page, last_id ORDER BY n DESC LIMIT 15", table( 'visits' ), STEP_ORDER, $from, $device ? $device : '%' ), ARRAY_A );
}

/**
 * The last field touched in visits that reached the checkout and did not order.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<string, int>
 */
function get_last_fields( string $from, string $device ): array {
	global $wpdb;

	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT e.label, COUNT(*) AS n FROM %i e JOIN (SELECT MAX(f.id) AS id FROM %i f JOIN %i v ON v.visit = f.visit WHERE f.kind = 'field' AND v.step = %d AND v.started >= %s AND v.device LIKE %s GROUP BY f.visit) l ON l.id = e.id GROUP BY e.label ORDER BY n DESC", table( 'events' ), table( 'events' ), table( 'visits' ), STEP_CHECKOUT, $from, $device ? $device : '%' ), ARRAY_A );

	return \array_map( 'intval', \array_column( (array) $rows, 'n', 'label' ) );
}

/**
 * Latest visits.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @param string $show   '' all, "cart" = added to the cart but no order, "order" = ordered.
 * @param int    $limit  Rows.
 * @return array<int, array<string, string>>
 */
function get_visits( string $from, string $device, string $show, int $limit = 50 ): array {
	global $wpdb;

	[ $min, $max ] = match ( $show ) {
		'cart'  => [ STEP_ADD, STEP_CHECKOUT ],
		'order' => [ STEP_ORDER, STEP_ORDER ],
		default => [ STEP_VISIT, STEP_ORDER ],
	};

	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE started >= %s AND device LIKE %s AND step BETWEEN %d AND %d ORDER BY started DESC LIMIT %d', table( 'visits' ), $from, $device ? $device : '%', $min, $max, $limit ), ARRAY_A );
}

/**
 * Steps of the given visits, in time order.
 *
 * @param string[] $visits Visit numbers.
 * @return array<string, array<int, array<string, string>>>
 */
function get_events( array $visits ): array {
	global $wpdb;

	if ( ! $visits ) {
		return [];
	}

	// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL -- One %s per visit.
	$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT visit, at, kind, object_id, label FROM %i WHERE visit IN (' . \implode( ',', \array_fill( 0, \count( $visits ), '%s' ) ) . ") ORDER BY at, kind IN ('add','order'), id", \array_merge( [ table( 'events' ) ], $visits ) ), ARRAY_A );
	$events = [];

	foreach ( (array) $rows as $row ) {
		$events[ $row['visit'] ][] = $row;
	}

	return $events;
}

/**
 * First day with any data, or '' before the first one.
 *
 * @return string
 */
function get_first_day(): string {
	global $wpdb;

	return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(day) FROM %i', table( 'daily' ) ) );
}
