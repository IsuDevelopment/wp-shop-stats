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
 * Sums per kind; "page" and "reach" per label too, as "page:cart" and "reach:6".
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @param string $before Day after the last one.
 * @return array<string, int>
 */
function get_totals( string $from, string $device, string $before = '9999-12-31' ): array {
	global $wpdb;

	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT IF(kind IN ('page','reach'), CONCAT(kind, ':', label), kind) AS name, SUM(n) AS n FROM %i WHERE day >= %s AND day < %s AND device LIKE %s GROUP BY name", table( 'daily' ), $from, $before, $device ? $device : '%' ), ARRAY_A );

	return \array_map( 'intval', \array_column( (array) $rows, 'n', 'name' ) );
}

/**
 * Labels of one kind, largest first.
 *
 * @param string $kind   Kind.
 * @param string $from   First day.
 * @param string $device Device.
 * @param int    $limit  Rows.
 * @return array<array-key, int> Label => number; PHP turns numeric labels into integers.
 */
function get_labels( string $kind, string $from, string $device, int $limit = 30 ): array {
	global $wpdb;

	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT label, SUM(n) AS n FROM %i WHERE kind = %s AND day >= %s AND device LIKE %s AND label <> '' GROUP BY label HAVING SUM(n) > 0 ORDER BY n DESC LIMIT %d", table( 'daily' ), $kind, $from, $device ? $device : '%', $limit ), ARRAY_A );

	return \array_map( 'intval', \array_column( (array) $rows, 'n', 'label' ) );
}

/**
 * Objects of one kind (last page of a visitor, first page of a visit), largest first.
 *
 * @param string $kind   Kind whose label is a page type.
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<int, array{label: string, object_id: string, n: string}>
 */
function get_pages( string $kind, string $from, string $device ): array {
	global $wpdb;

	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT label, object_id, SUM(n) AS n FROM %i WHERE kind = %s AND day >= %s AND device LIKE %s GROUP BY label, object_id HAVING SUM(n) > 0 ORDER BY n DESC LIMIT 15', table( 'daily' ), $kind, $from, $device ? $device : '%' ), ARRAY_A );
}

/**
 * Main numbers per day.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<string, array<string, int>> Day => kind => number.
 */
function get_days( string $from, string $device ): array {
	global $wpdb;

	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT day, kind, SUM(n) AS n FROM %i WHERE kind IN ('visitor','entry','add') AND day >= %s AND device LIKE %s GROUP BY day, kind", table( 'daily' ), $from, $device ? $device : '%' ), ARRAY_A );
	$days = [];

	foreach ( (array) $rows as $row ) {
		$days[ $row['day'] ][ $row['kind'] ] = (int) $row['n'];
	}

	return $days;
}

/**
 * Views, time, scrolling and speed per page type.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<string, array<array-key, int>> Page type => page, time, 50, 100, good, fair, poor.
 */
function get_page_types( string $from, string $device ): array {
	global $wpdb;

	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT kind, label, SUM(n) AS n FROM %i WHERE kind IN ('page','time','scroll','speed') AND day >= %s AND device LIKE %s GROUP BY kind, label", table( 'daily' ), $from, $device ? $device : '%' ), ARRAY_A );
	$types = [];

	foreach ( (array) $rows as $row ) {
		[ $page, $name ] = \explode( ':', $row['label'], 2 ) + [ 1 => $row['kind'] ];

		// Version 0.2 counted time only on products, without a label.
		$page = $page ? $page : 'product';

		$types[ $page ][ $name ] = ( $types[ $page ][ $name ] ?? 0 ) + (int) $row['n'];
	}

	$types = \array_filter( $types, static fn( $type ) => ! empty( $type['page'] ) );
	\uasort( $types, static fn( $a, $b ) => $b['page'] <=> $a['page'] );

	return $types;
}

/**
 * Views, time and scrolling of articles and pages.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<int, array{object_id: string, page: string, time: string, half: string, full: string}>
 */
function get_contents( string $from, string $device ): array {
	global $wpdb;

	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT object_id, SUM(IF(kind = 'page', n, 0)) AS page, SUM(IF(kind = 'time', n, 0)) AS time, SUM(IF(label IN ('post:50','page:50'), n, 0)) AS half, SUM(IF(label IN ('post:100','page:100'), n, 0)) AS full FROM %i WHERE object_id > 0 AND ((kind IN ('page','time') AND label IN ('post','page')) OR (kind = 'scroll' AND label IN ('post:50','post:100','page:50','page:100'))) AND day >= %s AND device LIKE %s GROUP BY object_id ORDER BY page DESC LIMIT 30", table( 'daily' ), $from, $device ? $device : '%' ), ARRAY_A );
}

/**
 * Numbers per product: see, pick, open, time, gone, add, remove, sold.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<int, array<string, int>>
 */
function get_products( string $from, string $device ): array {
	global $wpdb;

	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT object_id, IF(kind = 'page', 'open', kind) AS name, SUM(n) AS n FROM %i WHERE day >= %s AND device LIKE %s AND object_id > 0 AND (kind IN ('see','pick','gone','add','remove','sold') OR (kind = 'page' AND label = 'product') OR (kind = 'time' AND label IN ('','product'))) GROUP BY object_id, name", table( 'daily' ), $from, $device ? $device : '%' ), ARRAY_A );
	$data = [];

	foreach ( (array) $rows as $row ) {
		$id            = (int) $row['object_id'];
		$data[ $id ] ??= \array_fill_keys( [ 'see', 'pick', 'open', 'time', 'gone', 'add', 'remove', 'sold' ], 0 );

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
 * Visitors that got at least as far as each step.
 *
 * @param array<string, int> $totals See get_totals().
 * @return array<int, int> Step => visitors.
 */
function get_funnel( array $totals ): array {
	$funnel = [ STEP_VISIT => $totals['visitor'] ?? 0 ];

	foreach ( \range( STEP_PRODUCT, STEP_ORDER ) as $step ) {
		$funnel[ $step ] = $totals[ "reach:{$step}" ] ?? 0;
	}

	return $funnel;
}

/**
 * Visitors, carts, orders and their value per source or campaign.
 *
 * @param string $kind   "from" or "camp", see visitor_rows().
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<int, array{label: string, visitors: string, carts: string, orders: string, value: string}>
 */
function get_sources( string $kind, string $from, string $device ): array {
	global $wpdb;

	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT label, SUM(IF(kind = %s, n, 0)) AS visitors, SUM(IF(kind = %s, n, 0)) AS carts, SUM(IF(kind = %s, n, 0)) AS orders, SUM(IF(kind = %s, n, 0)) AS value FROM %i WHERE kind LIKE %s AND day >= %s AND device LIKE %s GROUP BY label HAVING visitors > 0 ORDER BY visitors DESC LIMIT 15', $kind, $kind . 'cart', $kind . 'order', $kind . 'value', table( 'daily' ), $kind . '%', $from, $device ? $device : '%' ), ARRAY_A );
}

/**
 * Visits of new and returning visitors. Returning = this visitor number had an earlier visit that is still kept.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<string, array<string, string>> "new" and "back" => visits, carts, orders, value.
 */
function get_returning( string $from, string $device ): array {
	global $wpdb;

	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT IF(v.started > f.started, 'back', 'new') AS type, COUNT(*) AS visits, SUM(v.step >= %d) AS carts, SUM(v.step >= %d) AS orders, SUM(v.value) AS value FROM %i v JOIN (SELECT visitor, MIN(started) AS started FROM %i WHERE visitor <> '' GROUP BY visitor) f ON f.visitor = v.visitor WHERE v.started >= %s AND v.device LIKE %s GROUP BY type", STEP_ADD, STEP_ORDER, table( 'visits' ), table( 'visits' ), $from, $device ? $device : '%' ), ARRAY_A );

	return \array_column( (array) $rows, null, 'type' );
}

/**
 * The way to each order: which visit it was, days since the first one, and where the visitor came from first.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<int, array{visits: string, days: string, source: string}>
 */
function get_orders( string $from, string $device ): array {
	global $wpdb;

	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT COUNT(*) AS visits, DATEDIFF(v.started, MIN(p.started)) AS days, SUBSTRING_INDEX(GROUP_CONCAT(p.source ORDER BY p.started SEPARATOR '\n'), '\n', 1) AS source FROM %i v JOIN %i p ON p.visitor = v.visitor AND p.started <= v.started WHERE v.visitor <> '' AND v.step = %d AND v.started >= %s AND v.device LIKE %s GROUP BY v.visit, v.started ORDER BY v.started DESC LIMIT 1000", table( 'visits' ), table( 'visits' ), STEP_ORDER, $from, $device ? $device : '%' ), ARRAY_A );
}

/**
 * Products opened in the same visit, at least twice.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return array<int, array{a: string, b: string, n: string}>
 */
function get_pairs( string $from, string $device ): array {
	global $wpdb;

	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT x.object_id AS a, y.object_id AS b, COUNT(DISTINCT x.visit) AS n FROM %i v JOIN %i x ON x.visit = v.visit AND x.kind = 'page' AND x.label = 'product' JOIN %i y ON y.visit = v.visit AND y.kind = 'page' AND y.label = 'product' AND y.object_id > x.object_id WHERE v.started >= %s AND v.device LIKE %s GROUP BY x.object_id, y.object_id HAVING n > 1 ORDER BY n DESC LIMIT 20", table( 'visits' ), table( 'events' ), table( 'events' ), $from, $device ? $device : '%' ), ARRAY_A );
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
