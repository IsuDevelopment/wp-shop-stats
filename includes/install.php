<?php
/**
 * Tables and the daily cleanup.
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

const DB_VERSION   = '2';
const DB_OPTION    = 'isudev_shop_stats_db';
const CLEANUP_HOOK = 'isudev_shop_stats_cleanup';
const DAILY_DAYS   = 400;
const VISIT_DAYS   = 90;

\add_action( 'init', __NAMESPACE__ . '\\do_install' );
\add_action( CLEANUP_HOOK, __NAMESPACE__ . '\\do_cleanup' );

/**
 * Create or update the tables and schedule the cleanup, once per DB_VERSION.
 *
 * @return void
 */
function do_install(): void {
	if ( DB_VERSION === \get_option( DB_OPTION ) ) {
		if ( ! \wp_next_scheduled( CLEANUP_HOOK ) ) {
			\wp_schedule_event( \time() + HOUR_IN_SECONDS, 'daily', CLEANUP_HOOK );
		}

		return;
	}

	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$collate = $wpdb->get_charset_collate();
	$daily   = table( 'daily' );
	$visits  = table( 'visits' );
	$events  = table( 'events' );
	$today   = table( 'visitors' );

	\dbDelta(
		"CREATE TABLE {$daily} (
  day date NOT NULL,
  kind varchar(10) NOT NULL,
  device char(1) NOT NULL,
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  label varchar(60) NOT NULL DEFAULT '',
  n int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,kind,device,object_id,label),
  KEY kind_day (kind,day)
) {$collate};
CREATE TABLE {$today} (
  visitor char(16) NOT NULL,
  step tinyint(3) unsigned NOT NULL DEFAULT 0,
  pages smallint(5) unsigned NOT NULL DEFAULT 0,
  source varchar(60) NOT NULL DEFAULT '',
  campaign varchar(60) NOT NULL DEFAULT '',
  value int(10) unsigned NOT NULL DEFAULT 0,
  last_page varchar(20) NOT NULL DEFAULT '',
  last_id bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (visitor)
) {$collate};
CREATE TABLE {$visits} (
  visit char(16) NOT NULL,
  visitor char(16) NOT NULL DEFAULT '',
  started datetime NOT NULL,
  ended datetime NOT NULL,
  device char(1) NOT NULL,
  source varchar(60) NOT NULL DEFAULT '',
  campaign varchar(60) NOT NULL DEFAULT '',
  landing varchar(20) NOT NULL DEFAULT '',
  landing_id bigint(20) unsigned NOT NULL DEFAULT 0,
  last_page varchar(20) NOT NULL DEFAULT '',
  last_id bigint(20) unsigned NOT NULL DEFAULT 0,
  step tinyint(3) unsigned NOT NULL DEFAULT 1,
  pages smallint(5) unsigned NOT NULL DEFAULT 0,
  events smallint(5) unsigned NOT NULL DEFAULT 0,
  value int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (visit),
  KEY started (started),
  KEY visitor (visitor,started)
) {$collate};
CREATE TABLE {$events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  visit char(16) NOT NULL,
  at datetime NOT NULL,
  kind varchar(10) NOT NULL,
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  label varchar(60) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY visit (visit),
  KEY at (at)
) {$collate};"
	);

	\update_option( DB_OPTION, DB_VERSION, true );
}

/**
 * Drop old rows. Asking for today's salt deletes yesterday's visitors also on a day nobody came.
 *
 * @return void
 */
function do_cleanup(): void {
	global $wpdb;

	day_salt();

	$visits_from = now()->modify( '-' . VISIT_DAYS . ' days' )->format( 'Y-m-d 00:00:00' );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own tables.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', table( 'daily' ), now()->modify( '-' . DAILY_DAYS . ' days' )->format( 'Y-m-d' ) ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE started < %s', table( 'visits' ), $visits_from ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE at < %s', table( 'events' ), $visits_from ) );
	// phpcs:enable
}
