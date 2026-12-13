<?php
/**
 * Collector for assets/tracker.js (navigator.sendBeacon). Pages come from a page cache, so one request per page view
 * must stay cheap: isudev-shop-stats.php loads this file as soon as WordPress loads the plugin and the request ends
 * here, before WooCommerce, the theme and "init". Sets no cookie and stores no IP address.
 *
 * The address looks like a REST route but is not registered as one. It must never be a PHP file under /wp-content/:
 * hosts block those, and some ban the visitor's IP after a few requests.
 *
 * Body (JSON): d = rows for the daily sums [kind, object, label, amount]; with analytics consent also
 * v = visit number, h = steps of the visit [kind, object, label, seconds ago], s = source.
 *
 * @package IsuDev\ShopStats
 */

// phpcs:disable WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification -- Public counter without a session; every value is cast or matched below.

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/storage.php';

// Kinds the browser may send, with the largest amount per page view. "add", "remove", "order" and "sold" come from PHP.
const BROWSER_KINDS = [
	'page'   => 1,
	'entry'  => 1,
	'see'    => 1,
	'pick'   => 1,
	'time'   => 1800,
	'click'  => 1,
	'search' => 1,
	'none'   => 1,
	'field'  => 1,
	'error'  => 1,
];

/**
 * End without a body.
 *
 * @param int $status HTTP status.
 * @return never
 */
function end_request( int $status ): void {
	\http_response_code( $status );
	\header( 'Cache-Control: no-store' );
	exit;
}

/**
 * Valid rows of one list.
 *
 * @param mixed $rows Raw rows.
 * @param int   $max  Maximum number of rows.
 * @param bool  $ago  The fourth value is an age in seconds (visit steps), not an amount.
 * @return array<int, array{0: string, 1: int, 2: string, 3: int}>
 */
function parse_rows( $rows, int $max, bool $ago ): array {
	$valid = [];

	foreach ( \array_slice( \is_array( $rows ) ? $rows : [], 0, $max ) as $row ) {
		$kind = \is_array( $row ) && \is_string( $row[0] ?? null ) ? $row[0] : '';

		if ( isset( BROWSER_KINDS[ $kind ] ) ) {
			$number  = (int) ( $row[3] ?? 0 );
			$valid[] = [
				$kind,
				\max( 0, (int) ( $row[1] ?? 0 ) ),
				clean_label( $row[2] ?? '' ),
				$ago ? \min( 43200, \max( 0, $number ) ) : \min( BROWSER_KINDS[ $kind ], \max( 1, $number ) ),
			];
		}
	}

	return $valid;
}

// Same site only.
$isudev_ss_host   = \strtolower( (string) \strtok( (string) ( $_SERVER['HTTP_HOST'] ?? '' ), ':' ) );
$isudev_ss_origin = \strtolower( (string) \wp_parse_url( (string) ( $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '' ), PHP_URL_HOST ) );

if ( '' === $isudev_ss_host || $isudev_ss_origin !== $isudev_ss_host ) {
	end_request( 403 );
}

$isudev_ss_raw  = (string) \file_get_contents( 'php://input', false, null, 0, 32769 );
$isudev_ss_data = \strlen( $isudev_ss_raw ) <= 32768 ? \json_decode( $isudev_ss_raw, true ) : null;

if ( ! \is_array( $isudev_ss_data ) || is_bot() ) {
	end_request( 204 );
}

$GLOBALS['wpdb']->suppress_errors();
add_daily( parse_rows( $isudev_ss_data['d'] ?? [], 200, false ) );
add_visit( (string) ( \is_string( $isudev_ss_data['v'] ?? null ) ? $isudev_ss_data['v'] : '' ), parse_rows( $isudev_ss_data['h'] ?? [], 100, true ), clean_label( $isudev_ss_data['s'] ?? '' ) );

end_request( 204 );
