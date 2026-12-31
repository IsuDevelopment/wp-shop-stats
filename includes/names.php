<?php
/**
 * Names shown in the reports instead of the stored keys. Plain text: the screen escapes it.
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

/**
 * Title as plain text, for JSON.
 *
 * @param int $id Product or post.
 * @return string
 */
function plain_title( int $id ): string {
	$title = \html_entity_decode( \wp_strip_all_tags( \get_the_title( $id ) ), ENT_QUOTES, 'UTF-8' );

	/* translators: %d: product or page ID. */
	return '' !== $title ? $title : \sprintf( \__( 'Deleted: %d', 'isudev-shop-stats' ), $id );
}

/**
 * Name of a page type.
 *
 * @param string $page Page type.
 * @return string
 */
function page_name( string $page ): string {
	$names = [
		'home'     => \__( 'Home page', 'isudev-shop-stats' ),
		'list'     => \__( 'Product list', 'isudev-shop-stats' ),
		'search'   => \__( 'Search results', 'isudev-shop-stats' ),
		'product'  => \__( 'Product', 'isudev-shop-stats' ),
		'cart'     => \__( 'Cart', 'isudev-shop-stats' ),
		'checkout' => \__( 'Checkout', 'isudev-shop-stats' ),
		'order'    => \__( 'Order confirmation', 'isudev-shop-stats' ),
		'account'  => \__( 'My account', 'isudev-shop-stats' ),
		'post'     => \__( 'Article', 'isudev-shop-stats' ),
		'page'     => \__( 'Page', 'isudev-shop-stats' ),
		'other'    => \__( 'Other page', 'isudev-shop-stats' ),
		'lost'     => \__( 'Page not found', 'isudev-shop-stats' ),
	];

	return $names[ $page ] ?? $page;
}

/**
 * Page type with the title of its object.
 *
 * @param string $page Page type.
 * @param int    $id   Product, term or post ID.
 * @return string
 */
function page_title( string $page, int $id ): string {
	if ( ! $id ) {
		return page_name( $page );
	}

	if ( 'list' === $page ) {
		$term = \get_term( $id );

		return $term instanceof \WP_Term ? page_name( $page ) . ': ' . \html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) : page_name( $page );
	}

	return page_name( $page ) . ': ' . plain_title( $id );
}

/**
 * Name of a funnel step.
 *
 * @param int $step Step.
 * @return string
 */
function step_name( int $step ): string {
	return [
		STEP_VISIT    => \__( 'Came to the shop', 'isudev-shop-stats' ),
		STEP_PRODUCT  => \__( 'Opened a product', 'isudev-shop-stats' ),
		STEP_ADD      => \__( 'Added to cart', 'isudev-shop-stats' ),
		STEP_CART     => \__( 'Opened the cart', 'isudev-shop-stats' ),
		STEP_CHECKOUT => \__( 'Opened the checkout', 'isudev-shop-stats' ),
		STEP_ORDER    => \__( 'Placed an order', 'isudev-shop-stats' ),
	][ $step ] ?? '';
}

/**
 * Name of a place, click or field: the filter lets a theme translate its own ones. "size: M" is translated up to the colon.
 *
 * @param string $label Stored label.
 * @return string
 */
function label_name( string $label ): string {
	$names = [
		'related'          => \__( 'Related products', 'isudev-shop-stats' ),
		'upsell'           => \__( 'Upsells', 'isudev-shop-stats' ),
		'cross-sell'       => \__( 'Cross-sells', 'isudev-shop-stats' ),
		'gallery'          => \__( 'Product gallery', 'isudev-shop-stats' ),
		'option'           => \__( 'Option chosen', 'isudev-shop-stats' ),
		'details'          => \__( 'Product details', 'isudev-shop-stats' ),
		'sort'             => \__( 'Sorting', 'isudev-shop-stats' ),
		'sort: date'       => \__( 'Sorting: newest', 'isudev-shop-stats' ),
		'sort: popularity' => \__( 'Sorting: bestsellers', 'isudev-shop-stats' ),
		'sort: rating'     => \__( 'Sorting: rating', 'isudev-shop-stats' ),
		'sort: price'      => \__( 'Sorting: cheapest', 'isudev-shop-stats' ),
		'sort: price-desc' => \__( 'Sorting: most expensive', 'isudev-shop-stats' ),
		'filter'           => \__( 'Filter', 'isudev-shop-stats' ),
		'shipping'         => \__( 'Shipping method', 'isudev-shop-stats' ),
		'payment'          => \__( 'Payment method', 'isudev-shop-stats' ),
		'direct'           => \__( 'Direct', 'isudev-shop-stats' ),
		'unknown'          => \__( 'Unknown', 'isudev-shop-stats' ),
		'main'             => \__( 'Page content', 'isudev-shop-stats' ),
		'header'           => \__( 'Header', 'isudev-shop-stats' ),
		'footer'           => \__( 'Footer', 'isudev-shop-stats' ),
	];

	/**
	 * Filter names of places, clicks and fields.
	 *
	 * @param array<string, string> $names Stored name => shown name.
	 */
	$names = (array) \apply_filters( 'isudev_shop_stats_names', $names );

	// Checkout fields carry WooCommerce's own labels: shipping_city, billing_email, email.
	$fields = \array_map( static fn( $field ) => $field['label'] ?? '', \WC()->countries->get_default_address_fields() ) + [
		'email' => \__( 'Email', 'isudev-shop-stats' ),
		'phone' => \__( 'Phone number', 'isudev-shop-stats' ),
	];
	$field  = (string) \preg_replace( '/^(shipping|billing)_/', '', $label );

	if ( ! empty( $fields[ $field ] ) ) {
		return $fields[ $field ];
	}

	if ( isset( $names[ $label ] ) ) {
		return $names[ $label ];
	}

	$parts = \explode( ': ', $label, 2 );
	$name  = $names[ $parts[0] ] ?? ( \in_array( $parts[0], [ 'home', 'list', 'search', 'product', 'cart', 'post', 'page', 'other', 'checkout', 'order' ], true ) ? page_name( $parts[0] ) : $parts[0] );

	return isset( $parts[1] ) ? $name . ': ' . $parts[1] : $name;
}

/**
 * Name of a source: proper names as their owners write them, everything else (a host, an utm_source) as it is.
 *
 * @param string $source Stored source.
 * @return string
 */
function source_name( string $source ): string {
	return [
		''             => \__( 'Unknown', 'isudev-shop-stats' ),
		'google'       => 'Google',
		'google-ads'   => 'Google Ads',
		'facebook'     => 'Facebook',
		'instagram'    => 'Instagram',
		'bing.com'     => 'Bing',
		'duckduckgo.com' => 'DuckDuckGo',
		'tiktok.com'   => 'TikTok',
		'pinterest.com' => 'Pinterest',
		'youtube.com'  => 'YouTube',
		'chatgpt.com'  => 'ChatGPT',
	][ $source ] ?? label_name( $source );
}

/**
 * One event as a sentence.
 *
 * @param array<string, string> $event Row.
 * @return string
 */
function event_text( array $event ): string {
	$id    = (int) $event['object_id'];
	$label = $event['label'];

	return match ( $event['kind'] ) {
		'page'   => page_title( $label, $id ),
		/* translators: %s: product name. */
		'pick'   => \sprintf( \__( 'Clicked in a list: %s', 'isudev-shop-stats' ), plain_title( $id ) ),
		/* translators: %s: product name. */
		'add'    => \sprintf( \__( 'Added to cart: %s', 'isudev-shop-stats' ), plain_title( $id ) ),
		/* translators: %s: product name. */
		'remove' => \sprintf( \__( 'Removed from cart: %s', 'isudev-shop-stats' ), plain_title( $id ) ),
		/* translators: %s: name of the clicked element. */
		'click', 'tap' => \sprintf( \__( 'Click: %s', 'isudev-shop-stats' ), label_name( $label ) ),
		/* translators: %s: search term. */
		'search' => \sprintf( \__( 'Searched: %s', 'isudev-shop-stats' ), $label ),
		/* translators: %s: search term. */
		'none'   => \sprintf( \__( 'Searched without results: %s', 'isudev-shop-stats' ), $label ),
		/* translators: %s: checkout field. */
		'field'  => \sprintf( \__( 'Checkout field: %s', 'isudev-shop-stats' ), label_name( $label ) ),
		/* translators: %s: error message or field. */
		'error'  => \sprintf( \__( 'Error: %s', 'isudev-shop-stats' ), label_name( $label ) ),
		'order'  => \__( 'Placed an order', 'isudev-shop-stats' ),
		default  => $label,
	};
}
