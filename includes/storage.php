<?php
/**
 * Tables and writes. Shared by the plugin and collect.php, which runs while plugins are still loading: no hooks here,
 * nothing from WooCommerce.
 *
 * Two levels of data:
 * - daily: sums per day × kind × device × object × label. Nothing about a person, counted for every visitor.
 * - visits + events: the steps of one visit under a random number. Written only after analytics consent, kept for
 *   VISIT_DAYS. Never a name, email, IP address, user ID or order number.
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

const COOKIE           = 'isudev_ss_visit';
const MAX_DAILY_ROWS   = 20000;
const MAX_VISIT_EVENTS = 500;

// Funnel steps; a visit stores the furthest one.
const STEP_VISIT    = 1;
const STEP_PRODUCT  = 2;
const STEP_ADD      = 3;
const STEP_CART     = 4;
const STEP_CHECKOUT = 5;
const STEP_ORDER    = 6;

/**
 * Full table name.
 *
 * @param string $name daily, visits or events.
 * @return string
 */
function table( string $name ): string {
	global $wpdb;

	return $wpdb->prefix . 'isudev_ss_' . $name;
}

/**
 * Now in the shop's time zone; all dates in the tables use it.
 *
 * @return \DateTimeImmutable
 */
function now(): \DateTimeImmutable {
	return new \DateTimeImmutable( 'now', \wp_timezone() );
}

/**
 * Phone or tablet (m) or computer (d), from the user agent. Same rule for browser and server events.
 *
 * @return string
 */
function device(): string {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only matched against a pattern.
	return \preg_match( '/Mobi|Android|iPad|iPhone|Silk\/|Kindle|Opera Mini/i', (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) ? 'm' : 'd';
}

/**
 * Crawlers and monitoring.
 *
 * @return bool
 */
function is_bot(): bool {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only matched against a pattern.
	$agent = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' );

	return '' === $agent || (bool) \preg_match( '/bot|crawl|spider|slurp|headless|lighthouse|preview|monitor|curl|wget|python|axios|facebookexternalhit/i', $agent );
}

/**
 * A label safe to store: one line, no emails or long numbers (a visitor may type either into a search box).
 *
 * @param mixed $value Raw value.
 * @return string
 */
function clean_label( $value ): string {
	if ( ! \is_string( $value ) || ! \preg_match( '//u', $value ) ) {
		return '';
	}

	$value = (string) \preg_replace( [ '/[\p{C}\s]+/u', '/\S+@\S+/u', '/\d(?:[\s-]?\d){5,}/u' ], [ ' ', '***', '***' ], $value );

	return \trim( \mb_substr( \trim( $value ), 0, 60 ) );
}

/**
 * Add to today's sums.
 *
 * @param array<int, array{0: string, 1: int, 2: string, 3: int}> $rows Kind, object ID, label, amount.
 * @return void
 */
function add_daily( array $rows ): void {
	global $wpdb;

	if ( ! $rows ) {
		return;
	}

	$table = table( 'daily' );
	$day   = now()->format( 'Y-m-d' );

	// The collector is public: a script sending made-up labels must not fill the database.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
	if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE day = %s', $table, $day ) ) > MAX_DAILY_ROWS ) {
		return;
	}

	$device = device();
	$values = [];

	foreach ( $rows as $row ) {
		$values[] = $wpdb->prepare( '(%s,%s,%s,%d,%s,%d)', $day, $row[0], $device, $row[1], $row[2], $row[3] );
	}

	// phpcs:ignore WordPress.DB -- Own table, values prepared above.
	$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day,kind,device,object_id,label,n) VALUES ', $table ) . \implode( ',', $values ) . ' ON DUPLICATE KEY UPDATE n = n + VALUES(n)' );
}

/**
 * Add steps to a visit; creates the visit when needed (a server event may arrive before the browser's first one).
 *
 * @param string                                                  $visit  Visit number, 16 hex characters.
 * @param array<int, array{0: string, 1: int, 2: string, 3: int}> $rows   Kind, object ID, label, seconds ago.
 * @param string                                                  $source Where the visit came from, when known.
 * @return void
 */
function add_visit( string $visit, array $rows, string $source = '' ): void {
	global $wpdb;

	if ( ! $rows || ! is_visit_id( $visit ) ) {
		return;
	}

	$visits = table( 'visits' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
	$stored = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT events FROM %i WHERE visit = %s', $visits, $visit ) );

	if ( $stored + \count( $rows ) > MAX_VISIT_EVENTS ) {
		return;
	}

	$now    = now();
	$values = [];
	$step   = STEP_VISIT;
	$first  = null;
	$last   = null;
	$pages  = 0;
	$oldest = 0;

	foreach ( $rows as $row ) {
		$values[] = $wpdb->prepare( '(%s,%s,%s,%d,%s)', $visit, $now->modify( '-' . $row[3] . ' seconds' )->format( 'Y-m-d H:i:s' ), $row[0], $row[1], $row[2] );
		$step     = \max( $step, step_of( $row[0], $row[2] ) );
		$oldest   = \max( $oldest, $row[3] );

		if ( 'page' === $row[0] ) {
			$first ??= $row;
			$last    = $row;
			++$pages;
		}
	}

	// phpcs:ignore WordPress.DB -- Own table, values prepared above.
	$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (visit,at,kind,object_id,label) VALUES ', table( 'events' ) ) . \implode( ',', $values ) );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own table.
	$wpdb->query(
		$wpdb->prepare(
			"INSERT INTO %i (visit,started,ended,device,source,landing,landing_id,last_page,last_id,step,pages,events)
			VALUES (%s,%s,%s,%s,%s,%s,%d,%s,%d,%d,%d,%d)
			ON DUPLICATE KEY UPDATE
				started = LEAST(started, VALUES(started)),
				ended = GREATEST(ended, VALUES(ended)),
				source = IF(source = '', VALUES(source), source),
				landing_id = IF(landing = '', VALUES(landing_id), landing_id),
				landing = IF(landing = '', VALUES(landing), landing),
				last_id = IF(VALUES(last_page) = '', last_id, VALUES(last_id)),
				last_page = IF(VALUES(last_page) = '', last_page, VALUES(last_page)),
				step = GREATEST(step, VALUES(step)),
				pages = pages + VALUES(pages),
				events = events + VALUES(events)",
			$visits,
			$visit,
			$now->modify( "-{$oldest} seconds" )->format( 'Y-m-d H:i:s' ),
			$now->format( 'Y-m-d H:i:s' ),
			device(),
			$source,
			$first[2] ?? '',
			$first[1] ?? 0,
			$last[2] ?? '',
			$last[1] ?? 0,
			$step,
			$pages,
			\count( $rows )
		)
	);
	// phpcs:enable
}

/**
 * Whether the value looks like a visit number made by tracker.js.
 *
 * @param string $value Value.
 * @return bool
 */
function is_visit_id( string $value ): bool {
	return (bool) \preg_match( '/^[0-9a-f]{16}$/', $value );
}

/**
 * Funnel step an event proves.
 *
 * @param string $kind  Event kind.
 * @param string $label Label; the page type for kind "page".
 * @return int
 */
function step_of( string $kind, string $label ): int {
	return match ( 'page' === $kind ? 'page:' . $label : $kind ) {
		'page:product'  => STEP_PRODUCT,
		'add'           => STEP_ADD,
		'page:cart'     => STEP_CART,
		'page:checkout' => STEP_CHECKOUT,
		'order'         => STEP_ORDER,
		default         => STEP_VISIT,
	};
}
