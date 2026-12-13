<?php
/**
 * Remove the tables, options and the cleanup event.
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( [ 'daily', 'visits', 'events' ] as $isudev_ss_table ) {
	$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'DROP TABLE IF EXISTS %i', $GLOBALS['wpdb']->prefix . 'isudev_ss_' . $isudev_ss_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own tables.
}

delete_option( 'isudev_shop_stats_db' );
wp_clear_scheduled_hook( 'isudev_shop_stats_cleanup' );
