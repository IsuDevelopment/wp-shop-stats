<?php
/**
 * Tables and writes. Shared by the plugin and collect.php, which runs while plugins are still loading: no hooks here,
 * nothing from WooCommerce.
 *
 * Three levels of data:
 * - daily: sums per day × kind × device × object × label. Nothing about a person, counted for every visitor.
 * - visitors: how far each visitor of today got, only to raise the sums above once per visitor. The key is a hash with
 *   a salt that is deleted with the whole table when the day ends, so nobody can be recognised on another day.
 * - visits + events: the steps of one visit under a random number. Written only after analytics consent, kept for
 *   VISIT_DAYS. Never a name, email, IP address, user ID or order number.
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

const COOKIE           = 'isudev_ss_visit';
const VISITOR_COOKIE   = 'isudev_ss_visitor';
const SETTINGS         = 'isudev_shop_stats_settings';
const SALT             = 'isudev_shop_stats_salt_';
const MAX_DAILY_ROWS   = 60000;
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
 * @param string $name daily, visitors, visits or events.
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
 * Settings with their defaults. Nobody saved them yet = roles that run the shop are not counted.
 *
 * @return array{roles: string[], ips: string[], visitors: bool}
 */
function get_options(): array {
	$saved = (array) \get_option( SETTINGS, [] );

	return [
		'roles'    => $saved['roles'] ?? \array_keys( \array_filter( \wp_roles()->role_objects, static fn( $role ) => $role->has_cap( 'edit_posts' ) || $role->has_cap( 'manage_woocommerce' ) ) ),
		'ips'      => $saved['ips'] ?? [],
		'visitors' => $saved['visitors'] ?? true,
	];
}

/**
 * Address of the visitor. Only compared and hashed, never stored.
 *
 * @return string
 */
function client_ip(): string {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPressVIPMinimum.Variables -- Validated here. A made-up header can only miscount its sender.
	return (string) \filter_var( \trim( (string) ( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '' ) ), FILTER_VALIDATE_IP );
}

/**
 * Whether an address is the given one or inside the given range.
 *
 * @param string $ip    Address.
 * @param string $range Address or range: 203.0.113.7, 203.0.113.0/24, 2001:db8::/64.
 * @return bool
 */
function ip_matches( string $ip, string $range ): bool {
	[ $net, $bits ] = \explode( '/', $range, 2 ) + [ 1 => '' ];

	if ( ! \filter_var( $ip, FILTER_VALIDATE_IP ) || ! \filter_var( $net, FILTER_VALIDATE_IP ) ) {
		return false;
	}

	$ip  = (string) \inet_pton( $ip );
	$net = (string) \inet_pton( $net );

	if ( \strlen( $ip ) !== \strlen( $net ) ) {
		return false;
	}

	$bits = '' === $bits ? 8 * \strlen( $net ) : (int) $bits;
	$mask = \str_pad( \str_repeat( "\xff", \intdiv( $bits, 8 ) ) . ( $bits % 8 ? \chr( 0xff << ( 8 - $bits % 8 ) & 0xff ) : '' ), \strlen( $net ), "\0" );

	return ( $ip & $mask ) === ( $net & $mask );
}

/**
 * Accounts and addresses the shop does not want to count.
 *
 * @param string[] $roles Roles of the visitor's account.
 * @param string   $ip    Address of the visitor.
 * @return bool
 */
function is_excluded( array $roles, string $ip ): bool {
	$settings = get_options();

	return (bool) \array_intersect( $roles, $settings['roles'] )
		|| \array_filter( $settings['ips'], static fn( $range ) => ip_matches( $ip, $range ) );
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
 * @param array<array-key, array{0: string, 1: int, 2: string, 3: int}> $rows   Kind, object ID, label, amount.
 * @param string                                                        $device Device, when it is not the one of this request.
 * @return void
 */
function add_daily( array $rows, string $device = '' ): void {
	global $wpdb;

	if ( ! $rows ) {
		return;
	}

	$table = table( 'daily' );
	$day   = now()->format( 'Y-m-d' );

	$device = $device ? $device : device();

	// The collector is public: a script sending made-up labels must not fill the database. On a full day known rows
	// still grow and orders still count; only new names are left out.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
	if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE day = %s', $table, $day ) ) > MAX_DAILY_ROWS ) {
		$rows = \array_filter(
			$rows,
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			static fn( $row ) => \in_array( $row[0], [ 'order', 'value', 'sold', 'visitor', 'reach' ], true ) || $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE day = %s AND kind = %s AND device = %s AND object_id = %d AND label = %s', $table, $day, $row[0], $device, $row[1], $row[2] ) )
		);

		if ( ! $rows ) {
			return;
		}
	}

	$values = [];

	foreach ( $rows as $row ) {
		$values[] = $wpdb->prepare( '(%s,%s,%s,%d,%s,%d)', $day, $row[0], $device, $row[1], $row[2], $row[3] );
	}

	// phpcs:ignore WordPress.DB -- Own table, values prepared above.
	$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day,kind,device,object_id,label,n) VALUES ', $table ) . \implode( ',', $values ) . ' ON DUPLICATE KEY UPDATE n = n + VALUES(n)' );
}

/**
 * Today's key of the visitor. Without cookies it is a hash that cannot be repeated tomorrow. When that is switched off,
 * or the browser asks not to be tracked, only a visit with consent has a key.
 *
 * @param string $visit Visit number from the cookie.
 * @return string Empty = not counted as a visitor.
 */
function visitor_key( string $visit ): string {
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- Only compared and hashed.
	if ( get_options()['visitors'] && '1' !== ( $_SERVER['HTTP_SEC_GPC'] ?? '' ) && '1' !== ( $_SERVER['HTTP_DNT'] ?? '' ) ) {
		return \substr( \hash_hmac( 'sha256', client_ip() . '|' . ( $_SERVER['HTTP_USER_AGENT'] ?? '' ), day_salt() ), 0, 16 );
	}
	// phpcs:enable

	day_salt();

	return is_visit_id( $visit ) ? $visit : '';
}

/**
 * Random salt of today. The first request of a day makes it, and deletes the old one and yesterday's visitors.
 * Straight from the database: an object cache could keep the old salt.
 *
 * @return string
 */
function day_salt(): string {
	global $wpdb;

	$name = SALT . now()->format( 'Y-m-d' );
	$read = $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $name );
	// phpcs:disable WordPress.DB -- See above; prepared.
	$salt = (string) $wpdb->get_var( $read );

	if ( '' !== $salt ) {
		return $salt;
	}

	// Only one of two requests at the same moment inserts the row.
	if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name,option_value,autoload) VALUES (%s,%s,'off')", $wpdb->options, $name, \bin2hex( \random_bytes( 32 ) ) ) ) ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s AND option_name <> %s', $wpdb->options, $wpdb->esc_like( SALT ) . '%', $name ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', table( 'visitors' ) ) );
	}

	return (string) $wpdb->get_var( $read );
	// phpcs:enable
}

/**
 * Note how far a visitor of today got and add only the difference to the sums, so each visitor counts once.
 *
 * @param string                                                  $key   See visitor_key().
 * @param array<int, array{0: string, 1: int, 2: string, 3: int}> $rows  Kind, object ID, label, amount.
 * @param array<string, string|int>                               $about Known facts: source, campaign, value.
 * @return void
 */
function add_visitor( string $key, array $rows, array $about = [] ): void {
	global $wpdb;

	if ( '' === $key || ! $rows ) {
		return;
	}

	$table = table( 'visitors' );
	$pages = \array_values( \array_filter( $rows, static fn( $row ) => 'page' === $row[0] ) );
	$last  = \end( $pages );
	$step  = \max( \array_map( static fn( $row ) => step_of( $row[0], $row[2] ), $rows ) );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own table.
	$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (visitor) VALUES (%s)', $table, $key ) );

	// A second request of the same visitor may change the row in between; then read it again.
	for ( $try = 0; $try < 3; $try++ ) {
		$old = $wpdb->get_row( $wpdb->prepare( 'SELECT step, pages, source, campaign, value, last_page, last_id FROM %i WHERE visitor = %s', $table, $key ), ARRAY_A );

		if ( ! $old ) {
			return;
		}

		$new = [
			'step'      => (string) \max( (int) $old['step'], $step ),
			'pages'     => (string) \min( 65000, (int) $old['pages'] + \count( $pages ) ),
			'source'    => '' !== $old['source'] ? $old['source'] : (string) ( $about['source'] ?? '' ),
			'campaign'  => '' !== $old['campaign'] ? $old['campaign'] : (string) ( $about['campaign'] ?? '' ),
			'value'     => (string) ( (int) $old['value'] + (int) ( $about['value'] ?? 0 ) ),
			'last_page' => $last ? $last[2] : $old['last_page'],
			'last_id'   => $last ? (string) $last[1] : $old['last_id'],
		];

		if ( $new === $old ) {
			return;
		}

		if ( $wpdb->update( $table, $new, [ 'visitor' => $key ] + $old ) ) {
			$change = visitor_rows( $new );

			foreach ( visitor_rows( $old ) as $name => $row ) {
				$change[ $name ] = [ $row[0], $row[1], $row[2], ( $change[ $name ][3] ?? 0 ) - $row[3] ];
			}

			add_daily( \array_filter( $change, static fn( $row ) => 0 !== $row[3] ) );
			return;
		}
	}
	// phpcs:enable
}

/**
 * What one visitor adds to the sums of the day.
 *
 * @param array<string, string> $visitor Row of the visitors table; step 0 = just created.
 * @return array<string, array{0: string, 1: int, 2: string, 3: int}>
 */
function visitor_rows( array $visitor ): array {
	$step = (int) $visitor['step'];
	$rows = [];

	if ( ! $step ) {
		return [];
	}

	$rows[] = [ 'visitor', 0, '', 1 ];

	for ( $reached = STEP_PRODUCT; $reached <= $step; $reached++ ) {
		$rows[] = [ 'reach', 0, (string) $reached, 1 ];
	}

	if ( (int) $visitor['pages'] > 1 ) {
		$rows[] = [ 'deeper', 0, '', 1 ];
	}

	foreach ( [
		'from' => $visitor['source'],
		'camp' => $visitor['campaign'],
	] as $kind => $label ) {
		if ( '' !== $label ) {
			$rows[] = [ $kind, 0, $label, 1 ];
			$rows[] = [ $kind . 'cart', 0, $label, (int) ( $step >= STEP_ADD ) ];
			$rows[] = [ $kind . 'order', 0, $label, (int) ( $step >= STEP_ORDER ) ];
			$rows[] = [ $kind . 'value', 0, $label, (int) $visitor['value'] ];
		}
	}

	if ( '' !== $visitor['last_page'] && $step < STEP_ORDER ) {
		$rows[] = [ 'exit', (int) $visitor['last_id'], $visitor['last_page'], 1 ];
	}

	return \array_combine( \array_map( static fn( $row ) => \implode( '|', \array_slice( $row, 0, 3 ) ), $rows ), $rows );
}

/**
 * Add steps to a visit; creates the visit when needed (a server event may arrive before the browser's first one).
 *
 * @param string                                                  $visit Visit number, 16 hex characters.
 * @param array<int, array{0: string, 1: int, 2: string, 3: int}> $rows  Kind, object ID, label, seconds ago.
 * @param array<string, string|int>                               $about Known facts: visitor (number), source, campaign, value.
 * @return void
 */
function add_visit( string $visit, array $rows, array $about = [] ): void {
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

	$visitor = (string) ( $about['visitor'] ?? '' );
	$now     = now();
	$values  = [];
	$step    = STEP_VISIT;
	$first   = null;
	$last    = null;
	$pages   = 0;
	$oldest  = 0;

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
			"INSERT INTO %i (visit,visitor,started,ended,device,source,campaign,landing,landing_id,last_page,last_id,step,pages,events,value)
			VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%d,%s,%d,%d,%d,%d,%d)
			ON DUPLICATE KEY UPDATE
				started = LEAST(started, VALUES(started)),
				ended = GREATEST(ended, VALUES(ended)),
				visitor = IF(visitor = '', VALUES(visitor), visitor),
				source = IF(source = '', VALUES(source), source),
				campaign = IF(campaign = '', VALUES(campaign), campaign),
				landing_id = IF(landing = '', VALUES(landing_id), landing_id),
				landing = IF(landing = '', VALUES(landing), landing),
				last_id = IF(VALUES(last_page) = '', last_id, VALUES(last_id)),
				last_page = IF(VALUES(last_page) = '', last_page, VALUES(last_page)),
				step = GREATEST(step, VALUES(step)),
				pages = pages + VALUES(pages),
				events = events + VALUES(events),
				value = value + VALUES(value)",
			$visits,
			$visit,
			is_visit_id( $visitor ) ? $visitor : '',
			$now->modify( "-{$oldest} seconds" )->format( 'Y-m-d H:i:s' ),
			$now->format( 'Y-m-d H:i:s' ),
			device(),
			$about['source'] ?? '',
			$about['campaign'] ?? '',
			$first[2] ?? '',
			$first[1] ?? 0,
			$last[2] ?? '',
			$last[1] ?? 0,
			$step,
			$pages,
			\count( $rows ),
			$about['value'] ?? 0
		)
	);
	// phpcs:enable
}

/**
 * Whether the value looks like a visit or visitor number made by tracker.js.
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
