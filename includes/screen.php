<?php
/**
 * WooCommerce → Shop stats. The screen is a React app on WordPress components (src/, built to build/); PHP prints a
 * skeleton and the first report, so the page opens with data and without a request.
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

const PAGE = 'isudev-shop-stats';

\add_action( 'admin_menu', __NAMESPACE__ . '\\do_add_page', 60 );
\add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\do_enqueue_screen' );

/**
 * Submenu of WooCommerce.
 *
 * @return void
 */
function do_add_page(): void {
	$title = \__( 'Shop stats', 'isudev-shop-stats' );

	\add_submenu_page( 'woocommerce', $title, $title, CAPABILITY, PAGE, __NAMESPACE__ . '\\render_screen' );
}

/**
 * Script, styles and the first report.
 *
 * @param string $hook Screen hook.
 * @return void
 */
function do_enqueue_screen( $hook ): void {
	$asset = \dirname( FILE ) . '/build/index.asset.php';

	if ( ! \str_ends_with( (string) $hook, '_page_' . PAGE ) || ! \is_readable( $asset ) ) {
		return;
	}

	$asset = require $asset;

	\wp_enqueue_script( PAGE, \plugins_url( 'build/index.js', FILE ), $asset['dependencies'], $asset['version'], [ 'in_footer' => true ] );
	\wp_set_script_translations( PAGE, 'isudev-shop-stats', \dirname( FILE ) . '/languages' );
	\wp_enqueue_style( PAGE, \plugins_url( 'build/style-index.css', FILE ), [ 'wp-components' ], $asset['version'] );

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters, limited to known values.
	$days   = \absint( $_GET['days'] ?? 30 );
	$device = \sanitize_key( \is_string( $_GET['device'] ?? null ) ? $_GET['device'] : '' );
	// phpcs:enable

	$config = [
		'days'       => \in_array( $days, PERIODS, true ) ? $days : 30,
		'device'     => \in_array( $device, [ 'm', 'd' ], true ) ? $device : '',
		'periods'    => PERIODS,
		'path'       => REPORT,
		'collect'    => \rest_url( COLLECT ),
		'visitDays'  => VISIT_DAYS,
		'everyone'   => get_options()['visitors'],
		'currency'   => \get_woocommerce_currency(),
		'visitSteps' => [
			'add'   => STEP_ADD,
			'order' => STEP_ORDER,
		],
	];

	if ( \current_user_can( 'manage_woocommerce' ) ) {
		$config['settings'] = [
			'path'  => SAVE,
			'saved' => get_options(),
			'roles' => \array_map( 'translate_user_role', \wp_roles()->get_names() ),
			'ip'    => own_range(),
		];
	}

	$config['report'] = get_report( $config['days'], $config['device'] );

	\wp_add_inline_script( PAGE, 'window.isudevShopStatsScreen=' . \wp_json_encode( $config, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ';', 'before' );
}

/**
 * Place of the app, with a skeleton until the script runs.
 *
 * @return void
 */
function render_screen(): void {
	echo '<div class="wrap ss-screen" id="isudev-shop-stats"><h1>' . \esc_html__( 'Shop stats', 'isudev-shop-stats' ) . '</h1>';
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
	echo '<div class="ss-skeleton" aria-hidden="true"><i class="is-bar"></i><i class="is-bar"></i><div>' . \str_repeat( '<i></i>', 3 ) . '</div><div>' . \str_repeat( '<i></i>', 9 ) . '</div></div>';
	echo '<noscript>' . \esc_html__( 'This screen needs JavaScript.', 'isudev-shop-stats' ) . '</noscript></div>';
}
