<?php
/**
 * The browser script and its configuration. The configuration depends only on the page, never on the visitor, so
 * the HTML stays page-cacheable.
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

\add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\do_enqueue' );
\add_action( 'admin_init', __NAMESPACE__ . '\\do_add_privacy_text' );

/**
 * Page type and its main object (product, term or post ID).
 *
 * @return array{0: string, 1: int}
 */
function get_page(): array {
	$id = (int) \get_queried_object_id();

	return match ( true ) {
		\is_404()                               => [ 'lost', 0 ],
		\is_wc_endpoint_url( 'order-received' ) => [ 'order', 0 ],
		\is_checkout()                          => [ 'checkout', 0 ],
		\is_cart()                              => [ 'cart', 0 ],
		\is_account_page()                      => [ 'account', 0 ],
		\is_search()                            => [ 'search', 0 ],
		\is_product()                           => [ 'product', $id ],
		\is_front_page()                        => [ 'home', 0 ],
		\is_shop()                              => [ 'list', 0 ],
		\is_product_taxonomy()                  => [ 'list', $id ],
		\is_singular( 'post' )                  => [ 'post', $id ],
		\is_page()                              => [ 'page', $id ],
		default                                 => [ 'other', 0 ],
	};
}

/**
 * What the script watches. Themes with their own markup add to it through the filter.
 *
 * - cards: selector of product cards. The ID is read from data-product-id, data-product_id or a post-{ID} class.
 * - places: selector => name of the place a card stands in; without a match it is the page type.
 * - clicks: rules [ selector, name, value ]. Value "text" adds the element's text ("size: M"), "value" adds the
 *   value of a form field and listens to "change".
 * - errors: selector of messages shown to the visitor.
 *
 * @return array{cards: string, places: array<string, string>, clicks: array<int, array<int, string>>, errors: string}
 */
function get_watched(): array {
	$watched = [
		'cards'  => 'li.product, .wc-block-product, .wc-block-grid__product',
		'places' => [
			'.related.products'   => 'related',
			'.up-sells, .upsells' => 'upsell',
			'.cross-sells, .wp-block-woocommerce-cart-cross-sells-block' => 'cross-sell',
		],
		'clicks' => [
			[ '.woocommerce-product-gallery, .wp-block-woocommerce-product-image-gallery, .wp-block-woocommerce-product-gallery', 'gallery', '' ],
			[ '.variations select, .wc-block-add-to-cart-with-options select', 'option', 'value' ],
			[ '.woocommerce-tabs .tabs a, .wc-block-components-accordion-button', 'details', 'text' ],
			[ '.woocommerce-ordering select, .wc-block-sort-select__select', 'sort', 'value' ],
			[ '.wc-block-product-filters input, .wc-block-components-checkbox-list input', 'filter', 'value' ],
			[ '.wc-block-components-shipping-rates-control input[type="radio"], input[name^="shipping_method"]', 'shipping', 'value' ],
			[ 'input[name="radio-control-wc-payment-method-options"], input[name="payment_method"]', 'payment', 'value' ],
		],
		'errors' => '.wc-block-components-validation-error, .wc-block-components-notice-banner.is-error, .woocommerce-error',
	];

	/**
	 * Filter what the script watches.
	 *
	 * @param array $watched Selectors, see get_watched().
	 */
	return (array) \apply_filters( 'isudev_shop_stats_watched', $watched );
}

/**
 * Print the script. Not for the roles left out in the settings: pages of logged-in people are not served from the cache,
 * so this does not leak to visitors. An address left out is checked only by the collector, for the same reason.
 *
 * @return void
 */
function do_enqueue(): void {
	if ( ! \function_exists( 'WC' ) || \array_intersect( \wp_get_current_user()->roles, get_options()['roles'] ) || \is_preview() ) {
		return;
	}

	[ $page, $id ] = get_page();

	$config = [
		'url'  => \rest_url( COLLECT ),
		'page' => $page,
		'id'   => $id,
		'days' => VISIT_DAYS,
	] + get_watched();

	if ( 'product' === $page && ! \wc_get_product( $id )?->is_in_stock() ) {
		$config['gone'] = true;
	}

	if ( 'search' === $page ) {
		$config['term'] = \get_search_query( false );
		$config['hits'] = (int) $GLOBALS['wp_query']->found_posts;
	}

	\wp_enqueue_script(
		'isudev-shop-stats',
		\plugins_url( 'assets/tracker.js', FILE ),
		[],
		(string) \filemtime( \dirname( FILE ) . '/assets/tracker.js' ),
		[
			'in_footer' => true,
			'strategy'  => 'defer',
		]
	);
	\wp_add_inline_script( 'isudev-shop-stats', 'window.isudevShopStatsConfig=' . \wp_json_encode( $config, \JSON_HEX_TAG | \JSON_UNESCAPED_SLASHES ) . ';', 'before' );
}

/**
 * Suggested text for the privacy policy.
 *
 * @return void
 */
function do_add_privacy_text(): void {
	\wp_add_privacy_policy_content(
		'IsuDev Shop Stats',
		'<p>' . \sprintf(
			/* translators: 1: cookie name, 2: cookie name, 3: number of days. */
			\esc_html__( 'We keep our own statistics of the shop, without external services. Daily totals (for example how often a product was opened) contain no data about visitors. To count each visitor once a day, we turn the IP address and the browser name into a code with a random key; the IP address itself is not stored, and the code and the key are deleted when the day ends. A browser that sends a "do not track" signal is left out of this. Only with your consent to analytics we also store two cookies: %1$s with a random visit number for 30 minutes after your last page, and %2$s with a random visitor number for %3$d days, to see which steps one visit took and whether you came back. We do not store your name, email, IP address or order number with them, and delete visits after %3$d days.', 'isudev-shop-stats' ),
			'<code>' . COOKIE . '</code>',
			'<code>' . VISITOR_COOKIE . '</code>',
			VISIT_DAYS
		) . '</p>'
	);
}
