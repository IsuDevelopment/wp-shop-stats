<?php
/**
 * Plugin Name:          IsuDev Shop Stats
 * Plugin URI:           https://github.com/IsuDevelopment/wp-shop-stats
 * Description:          First-party shop statistics for WooCommerce: where visitors drop off, what they view, click and search for. Anonymous daily sums for everyone, linked visits only with analytics consent. No external services.
 * Version:              0.3.0
 * Requires at least:    7.0
 * Requires PHP:         8.2
 * Requires Plugins:     woocommerce
 * WC requires at least: 9.0
 * Author:               IsuDev
 * Author URI:           https://isudev.com
 * Update URI:           https://github.com/IsuDevelopment/wp-shop-stats
 * License:              GPL-3.0-or-later
 * Text Domain:          isudev-shop-stats
 * Domain Path:          /languages
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

const VERSION = '0.3.0';
const FILE    = __FILE__;
const COLLECT = 'isudev-shop-stats/v1/collect';

// The counter's request ends here; see collect.php.
// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared.
if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && \str_contains( $_SERVER['REQUEST_URI'] ?? '', '/' . COLLECT ) ) {
	require __DIR__ . '/collect.php';
}

\add_action(
	'init',
	static function (): void {
		\load_plugin_textdomain( 'isudev-shop-stats', false, \dirname( \plugin_basename( FILE ) ) . '/languages' );
	}
);

// Orders are only read through the order object, so both order storages work.
\add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( \class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', FILE, true );
		}
	}
);

\array_map( fn( $file ) => require_once $file, (array) \glob( __DIR__ . '/includes/*.php' ) );

\register_deactivation_hook( FILE, static fn() => \wp_clear_scheduled_hook( CLEANUP_HOOK ) );
