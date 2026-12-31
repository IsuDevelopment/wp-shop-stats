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

	$checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker( REPOSITORY, FILE, 'isudev-shop-stats' );
	$api     = $checker->getVcsApi();

	// Only a release with our ZIP. Without one the library falls back to a tag or the branch: GitHub's source archive,
	// which has no vendor/, so the shop would never hear of an update again.
	$checker->addFilter( 'vcs_update_detection_strategies', static fn( $strategies ) => \array_intersect_key( $strategies, [ 'latest_release' => true ] ) );

	if ( \method_exists( $api, 'enableReleaseAssets' ) ) {
		$api->enableReleaseAssets( '/isudev-shop-stats-[\d.]+\.zip$/', $api::REQUIRE_RELEASE_ASSETS );
	}
}
register_update_checker();
