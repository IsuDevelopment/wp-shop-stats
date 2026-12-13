<?php
/**
 * Updates from GitHub releases, for shops that installed the release ZIP.
 *
 * Only the ZIP contains vendor/: a Composer install has none and is updated by its own lock file.
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

const REPOSITORY = 'https://github.com/IsuDevelopment/wp-shop-stats/';

/**
 * Offer new releases on the Plugins screen. A git checkout never updates itself.
 *
 * @return void
 */
function register_update_checker(): void {
	$autoload = \dirname( FILE ) . '/vendor/autoload.php';

	if (
		! ( \is_admin() || \wp_doing_cron() || \defined( 'WP_CLI' ) )
		|| \is_dir( \dirname( FILE ) . '/.git' )
		|| ! \is_readable( $autoload )
	) {
		return;
	}

	require_once $autoload;

	$api = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker( REPOSITORY, FILE, 'isudev-shop-stats' )->getVcsApi();

	if ( \is_object( $api ) && \method_exists( $api, 'enableReleaseAssets' ) ) {
		$api->enableReleaseAssets();
	}
}
register_update_checker();
