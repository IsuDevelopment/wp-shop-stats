<?php
/**
 * WooCommerce → Shop stats.
 *
 * @package IsuDev\ShopStats
 */

declare( strict_types = 1 );

namespace IsuDev\ShopStats;

defined( 'ABSPATH' ) || exit;

const PAGE       = 'isudev-shop-stats';
const CAPABILITY = 'view_woocommerce_reports';
const PERIODS    = [ 1, 7, 30, 90 ];
// Below this many visits a percentage says little.
const SMALL_SAMPLE = 100;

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
 * Styles of the screen.
 *
 * @param string $hook Screen hook.
 * @return void
 */
function do_enqueue_screen( $hook ): void {
	if ( \str_ends_with( (string) $hook, '_page_' . PAGE ) ) {
		\wp_enqueue_style( 'isudev-shop-stats', \plugins_url( 'assets/screen.css', FILE ), [], (string) \filemtime( \dirname( FILE ) . '/assets/screen.css' ) );
	}
}

/**
 * Tabs of the screen: key => [ label, render function ].
 *
 * @return array<string, array{0: string, 1: callable}>
 */
function get_tabs(): array {
	return [
		'funnel'   => [ \__( 'Where they drop off', 'isudev-shop-stats' ), __NAMESPACE__ . '\\render_funnel' ],
		'products' => [ \__( 'Products', 'isudev-shop-stats' ), __NAMESPACE__ . '\\render_products' ],
		'clicks'   => [ \__( 'Clicks', 'isudev-shop-stats' ), __NAMESPACE__ . '\\render_clicks' ],
		'search'   => [ \__( 'Search', 'isudev-shop-stats' ), __NAMESPACE__ . '\\render_search' ],
		'checkout' => [ \__( 'Checkout', 'isudev-shop-stats' ), __NAMESPACE__ . '\\render_checkout' ],
		'visits'   => [ \__( 'Visits', 'isudev-shop-stats' ), __NAMESPACE__ . '\\render_visits' ],
	];
}

/**
 * Filters from the address, limited to known values.
 *
 * @return array{tab: string, days: int, device: string, show: string, sort: string}
 */
function get_state(): array {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filters.
	$get  = \array_map( 'sanitize_key', \array_filter( \wp_unslash( $_GET ), 'is_string' ) );
	$pick = static fn( string $key, array $allowed ) => \in_array( $get[ $key ] ?? null, $allowed, true ) ? $get[ $key ] : $allowed[0];

	return [
		'tab'    => $pick( 'tab', \array_keys( get_tabs() ) ),
		'days'   => \in_array( (int) ( $get['days'] ?? 30 ), PERIODS, true ) ? (int) ( $get['days'] ?? 30 ) : 30,
		'device' => $pick( 'device', [ '', 'm', 'd' ] ),
		'show'   => $pick( 'show', [ '', 'cart', 'order', 'unsold' ] ),
		'sort'   => $pick( 'sort', [ 'open', 'see', 'pick', 'time', 'add', 'sold' ] ),
	];
}

/**
 * Address of the screen with some filters changed.
 *
 * @param array<string, string|int> $change Filters to change.
 * @return string
 */
function get_url( array $change ): string {
	return \add_query_arg( \array_filter( \array_merge( get_state(), $change ) ) + [ 'page' => PAGE ], \admin_url( 'admin.php' ) );
}

/* Small parts ---------------------------------------------------------------------------------------------------- */

/**
 * Whole number in the site's format.
 *
 * @param int $value Value.
 * @return string
 */
function number( int $value ): string {
	return \number_format_i18n( $value );
}

/**
 * Share as a percentage, or a dash without a base.
 *
 * @param int $part  Part.
 * @param int $whole Whole.
 * @return string
 */
function share( int $part, int $whole ): string {
	return $whole > 0 ? \number_format_i18n( 100 * $part / $whole, 1 ) . '%' : '–';
}

/**
 * Row of links that change one filter.
 *
 * @param string                    $key    Filter.
 * @param array<int|string, string> $values Value => label.
 * @param string                    $label  Name of the group for screen readers.
 * @return string
 */
function links( string $key, array $values, string $label ): string {
	$state = get_state();
	$html  = '';

	foreach ( $values as $value => $text ) {
		$html .= \sprintf( '<a href="%1$s"%2$s>%3$s</a>', \esc_url( get_url( [ $key => $value ] ) ), (string) $state[ $key ] === (string) $value ? ' aria-current="true"' : '', \esc_html( $text ) );
	}

	return \sprintf( '<div class="ss-links" role="group" aria-label="%1$s">%2$s</div>', \esc_attr( $label ), $html );
}

/**
 * Table. The first cell of a row is its name; cells are escaped HTML.
 *
 * @param string[]   $head Column names, escaped HTML.
 * @param string[][] $rows Rows.
 * @return string
 */
function table_html( array $head, array $rows ): string {
	if ( ! $rows ) {
		return '<p class="ss-empty">' . \esc_html__( 'No data in this period yet.', 'isudev-shop-stats' ) . '</p>';
	}

	$html = '<div class="ss-scroll"><table class="widefat striped ss-table"><thead><tr><th scope="col">' . \implode( '</th><th scope="col">', $head ) . '</th></tr></thead><tbody>';

	foreach ( $rows as $row ) {
		$html .= '<tr><th scope="row">' . \array_shift( $row ) . '</th><td>' . \implode( '</td><td>', $row ) . '</td></tr>';
	}

	return $html . '</tbody></table></div>';
}

/**
 * List of names with a bar, its number and share of the largest or of a given whole.
 *
 * @param array<int, array{0: string, 1: int}> $rows  Escaped name and number, largest first.
 * @param int                                  $whole Show the share of this whole; 0 = no share.
 * @return string
 */
function bars( array $rows, int $whole = 0 ): string {
	if ( ! $rows ) {
		return '<p class="ss-empty">' . \esc_html__( 'No data in this period yet.', 'isudev-shop-stats' ) . '</p>';
	}

	$max  = \max( 1, ...\array_column( $rows, 1 ) );
	$html = '';

	foreach ( $rows as [ $name, $n ] ) {
		$html .= \sprintf(
			'<li><span class="ss-bar-name">%1$s</span><span class="ss-bar-value">%2$s%3$s</span><span class="ss-bar" aria-hidden="true"><i style="width:%4$s%%"></i></span></li>',
			$name,
			\esc_html( number( $n ) ),
			$whole ? ' <small>' . \esc_html( share( $n, $whole ) ) . '</small>' : '',
			\esc_attr( (string) \round( 100 * $n / $max, 1 ) )
		);
	}

	return '<ul class="ss-bars">' . $html . '</ul>';
}

/**
 * Box with a heading and an optional explanation.
 *
 * @param string $title Heading.
 * @param string $body  Escaped HTML.
 * @param string $note  Explanation.
 * @return string
 */
function box( string $title, string $body, string $note = '' ): string {
	return '<section class="ss-box"><h2>' . \esc_html( $title ) . '</h2>' . ( $note ? '<p class="ss-note">' . \esc_html( $note ) . '</p>' : '' ) . $body . '</section>';
}

/* Names ---------------------------------------------------------------------------------------------------------- */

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

	$term  = 'list' === $page ? \get_term( $id ) : null;
	$title = $term instanceof \WP_Term ? $term->name : ( 'list' === $page ? '' : \get_the_title( $id ) );

	return '' !== $title ? page_name( $page ) . ': ' . \html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) : page_name( $page );
}

/**
 * Product name linked to its page.
 *
 * @param int $id Product.
 * @return string Escaped HTML.
 */
function product_link( int $id ): string {
	$title = \get_the_title( $id );

	return '' === $title
		/* translators: %d: product ID. */
		? \esc_html( \sprintf( \__( 'Deleted product %d', 'isudev-shop-stats' ), $id ) )
		: \sprintf( '<a href="%1$s">%2$s</a>', \esc_url( (string) \get_permalink( $id ) ), \esc_html( \html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) ) );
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

/* Tabs ----------------------------------------------------------------------------------------------------------- */

/**
 * Funnel, sources and last pages.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return string
 */
function render_funnel( string $from, string $device ): string {
	$totals = get_totals( $from, $device );
	$tiles  = '';

	foreach ( [
		[ \__( 'Entries to the shop', 'isudev-shop-stats' ), $totals['entry'] ?? 0 ],
		[ \__( 'Product views', 'isudev-shop-stats' ), $totals['page:product'] ?? 0 ],
		[ \__( 'Added to cart', 'isudev-shop-stats' ), $totals['add'] ?? 0 ],
		[ \__( 'Checkout views', 'isudev-shop-stats' ), $totals['page:checkout'] ?? 0 ],
		[ \__( 'Orders placed', 'isudev-shop-stats' ), $totals['order'] ?? 0 ],
	] as [ $label, $n ] ) {
		$tiles .= '<div class="ss-tile"><dt>' . \esc_html( $label ) . '</dt><dd>' . \esc_html( number( $n ) ) . '</dd></div>';
	}

	$html = box( \__( 'All visitors', 'isudev-shop-stats' ), '<dl class="ss-tiles">' . $tiles . '</dl>', \__( 'How often each thing happened. Anonymous totals, also without consent.', 'isudev-shop-stats' ) );

	$funnel = get_funnel( $from, $device );
	$rows   = '';
	$worst  = 0;
	$lost   = [];

	foreach ( $funnel as $step => $n ) {
		if ( $step > STEP_VISIT ) {
			$lost[ $step ] = $funnel[ $step - 1 ] - $n;
		}
	}

	if ( $lost && \max( $lost ) > 0 ) {
		$worst = (int) \array_search( \max( $lost ), $lost, true );
	}

	foreach ( $funnel as $step => $n ) {
		if ( $step > STEP_VISIT ) {
			$rows .= \sprintf(
				'<li class="ss-lost%1$s">%2$s</li>',
				$step === $worst ? ' is-worst' : '',
				/* translators: 1: number of visits, 2: percentage. */
				\esc_html( \sprintf( \__( '%1$s left here (%2$s)', 'isudev-shop-stats' ), number( $lost[ $step ] ), share( $lost[ $step ], $funnel[ $step - 1 ] ) ) )
			);
		}

		$rows .= \sprintf(
			'<li class="ss-step"><span class="ss-bar-name">%1$s</span><span class="ss-bar-value">%2$s <small>%3$s</small></span><span class="ss-bar" aria-hidden="true"><i style="width:%4$s%%"></i></span></li>',
			\esc_html( step_name( $step ) ),
			\esc_html( number( $n ) ),
			\esc_html( share( $n, $funnel[ STEP_VISIT ] ) ),
			\esc_attr( (string) ( $funnel[ STEP_VISIT ] ? \round( 100 * $n / $funnel[ STEP_VISIT ], 1 ) : 0 ) )
		);
	}

	$note = \__( 'Only visits with consent to analytics. A visit that skipped a step and got further counts in the earlier steps too.', 'isudev-shop-stats' );

	if ( $funnel[ STEP_VISIT ] && $funnel[ STEP_VISIT ] < SMALL_SAMPLE ) {
		/* translators: %s: number of visits. */
		$note .= ' ' . \sprintf( \__( 'So far %s visits: too few to trust the percentages.', 'isudev-shop-stats' ), number( $funnel[ STEP_VISIT ] ) );
	}

	$html .= box( \__( 'Path to an order', 'isudev-shop-stats' ), $funnel[ STEP_VISIT ] ? '<ol class="ss-funnel">' . $rows . '</ol>' : bars( [] ), $note );

	$exits = \array_map( static fn( $row ) => [ \esc_html( page_title( $row['last_page'], (int) $row['last_id'] ) ), (int) $row['n'] ], get_exits( $from, $device ) );
	$html .= '<div class="ss-columns">' . box( \__( 'Last page before leaving', 'isudev-shop-stats' ), bars( $exits, $funnel[ STEP_VISIT ] - $funnel[ STEP_ORDER ] ), \__( 'Visits without an order; consent only.', 'isudev-shop-stats' ) );

	$entries = [];

	foreach ( get_labels( 'entry', $from, $device, 15 ) as $label => $n ) {
		$entries[] = [ \esc_html( label_name( (string) $label ) ), $n ];
	}

	$html .= box( \__( 'Where they come from', 'isudev-shop-stats' ), bars( $entries, $totals['entry'] ?? 0 ), \__( 'All entries, also without consent.', 'isudev-shop-stats' ) ) . '</div>';

	$sources = \array_map(
		static fn( $row ) => [
			\esc_html( '' === $row['source'] ? \__( 'Unknown', 'isudev-shop-stats' ) : label_name( $row['source'] ) ),
			\esc_html( number( (int) $row['visits'] ) ),
			\esc_html( number( (int) $row['carts'] ) . ' (' . share( (int) $row['carts'], (int) $row['visits'] ) . ')' ),
			\esc_html( number( (int) $row['orders'] ) . ' (' . share( (int) $row['orders'], (int) $row['visits'] ) . ')' ),
		],
		get_sources( $from, $device )
	);

	return $html . box(
		\__( 'Which source buys', 'isudev-shop-stats' ),
		table_html( [ \esc_html__( 'Source', 'isudev-shop-stats' ), \esc_html__( 'Visits', 'isudev-shop-stats' ), \esc_html__( 'Added to cart', 'isudev-shop-stats' ), \esc_html__( 'Ordered', 'isudev-shop-stats' ) ], $sources ),
		\__( 'Consent only.', 'isudev-shop-stats' )
	);
}

/**
 * Products.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return string
 */
function render_products( string $from, string $device ): string {
	$state    = get_state();
	$products = get_products( $from, $device );

	if ( 'unsold' === $state['show'] ) {
		$products = \array_filter( $products, static fn( $row ) => ! $row['sold'] && $row['open'] >= 5 );
	}

	$average = static fn( array $row ): int => $row['open'] ? (int) \round( $row['time'] / $row['open'] ) : 0;
	$value   = static fn( array $row ): int => 'time' === $state['sort'] ? $average( $row ) : $row[ $state['sort'] ];

	\uasort( $products, static fn( $a, $b ) => $value( $b ) <=> $value( $a ) );

	$products = \array_slice( $products, 0, 200, true );
	\_prime_post_caches( \array_keys( $products ), false, false );

	$head = [ \esc_html__( 'Product', 'isudev-shop-stats' ) ];

	foreach ( [
		'see'  => \__( 'Seen in lists', 'isudev-shop-stats' ),
		'pick' => \__( 'Clicked in lists', 'isudev-shop-stats' ),
		'open' => \__( 'Opened', 'isudev-shop-stats' ),
		'time' => \__( 'Average time', 'isudev-shop-stats' ),
		'add'  => \__( 'Added to cart', 'isudev-shop-stats' ),
		'sold' => \__( 'Pieces ordered', 'isudev-shop-stats' ),
	] as $key => $label ) {
		$head[] = \sprintf( '<a href="%1$s"%2$s>%3$s</a>', \esc_url( get_url( [ 'sort' => $key ] ) ), $key === $state['sort'] ? ' aria-current="true"' : '', \esc_html( $label ) );
	}

	$rows = [];

	foreach ( $products as $id => $row ) {
		$rows[] = [
			product_link( $id ),
			\esc_html( number( $row['see'] ) ),
			\esc_html( number( $row['pick'] ) ) . ' <small>' . \esc_html( share( $row['pick'], $row['see'] ) ) . '</small>',
			\esc_html( number( $row['open'] ) ),
			/* translators: %s: number of seconds. */
			\esc_html( $row['open'] ? \sprintf( \__( '%s s', 'isudev-shop-stats' ), number( $average( $row ) ) ) : '–' ),
			\esc_html( number( $row['add'] ) ) . ' <small>' . \esc_html( share( $row['add'], $row['open'] ) ) . '</small>',
			\esc_html( number( $row['sold'] ) ),
		];
	}

	return box(
		\__( 'Products', 'isudev-shop-stats' ),
		links(
			'show',
			[
				''       => \__( 'All', 'isudev-shop-stats' ),
				'unsold' => \__( 'Opened 5 times or more, no orders', 'isudev-shop-stats' ),
			],
			\__( 'Which products', 'isudev-shop-stats' )
		) . table_html( $head, $rows ),
		\__( 'All visitors. The small percentage is clicks per card seen and additions per opening; a product can also be added from a list.', 'isudev-shop-stats' )
	);
}

/**
 * Clicks and places of cards.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return string
 */
function render_clicks( string $from, string $device ): string {
	$clicks = [];

	foreach ( get_labels( 'click', $from, $device, 40 ) as $label => $n ) {
		$clicks[] = [ \esc_html( label_name( (string) $label ) ), $n ];
	}

	$places = \array_map(
		static fn( $row ) => [
			\esc_html( label_name( $row['place'] ) ),
			\esc_html( number( (int) $row['see'] ) ),
			\esc_html( number( (int) $row['pick'] ) ),
			\esc_html( share( (int) $row['pick'], (int) $row['see'] ) ),
		],
		get_places( $from, $device )
	);

	$products = \array_map(
		static fn( $row ) => [ product_link( (int) $row['object_id'] ), \esc_html( label_name( $row['label'] ) ), \esc_html( number( (int) $row['n'] ) ) ],
		get_product_clicks( $from, $device )
	);

	return '<div class="ss-columns">'
		. box( \__( 'What they click', 'isudev-shop-stats' ), bars( $clicks ), \__( 'Counted once per page view.', 'isudev-shop-stats' ) )
		. box( \__( 'Where product cards work', 'isudev-shop-stats' ), table_html( [ \esc_html__( 'Place', 'isudev-shop-stats' ), \esc_html__( 'Seen', 'isudev-shop-stats' ), \esc_html__( 'Clicked', 'isudev-shop-stats' ), \esc_html__( 'Share', 'isudev-shop-stats' ) ], $places ), \__( 'Seen = at least half of the card on the screen for a second.', 'isudev-shop-stats' ) )
		. '</div>'
		. box( \__( 'Clicks on product pages', 'isudev-shop-stats' ), table_html( [ \esc_html__( 'Product', 'isudev-shop-stats' ), \esc_html__( 'Click', 'isudev-shop-stats' ), \esc_html__( 'Times', 'isudev-shop-stats' ) ], $products ) );
}

/**
 * Searches.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return string
 */
function render_search( string $from, string $device ): string {
	$list = static function ( string $kind ) use ( $from, $device ): string {
		$rows = [];

		foreach ( get_labels( $kind, $from, $device ) as $label => $n ) {
			$rows[] = [ \esc_html( (string) $label ), $n ];
		}

		return bars( $rows );
	};

	return '<div class="ss-columns">'
		. box( \__( 'Searched without results', 'isudev-shop-stats' ), $list( 'none' ), \__( 'What people wanted and did not find.', 'isudev-shop-stats' ) )
		. box( \__( 'Searched with results', 'isudev-shop-stats' ), $list( 'search' ) )
		. '</div>';
}

/**
 * Checkout fields and errors.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return string
 */
function render_checkout( string $from, string $device ): string {
	$rows = static function ( array $labels ): array {
		$list = [];

		foreach ( $labels as $label => $n ) {
			$list[] = [ \esc_html( label_name( (string) $label ) ), $n ];
		}

		return $list;
	};

	$totals = get_totals( $from, $device );
	$last   = get_last_fields( $from, $device );

	return '<div class="ss-columns">'
		. box( \__( 'Last field before leaving', 'isudev-shop-stats' ), bars( $rows( $last ), (int) \array_sum( $last ) ), \__( 'Visits that opened the checkout, filled something in and did not order; consent only.', 'isudev-shop-stats' ) )
		. box( \__( 'Errors shown', 'isudev-shop-stats' ), bars( $rows( get_labels( 'error', $from, $device ) ) ), \__( 'A field name means that field was empty or wrong. All pages, all visitors.', 'isudev-shop-stats' ) )
		. '</div>'
		. box( \__( 'Fields used', 'isudev-shop-stats' ), bars( $rows( get_labels( 'field', $from, $device ) ), $totals['page:checkout'] ?? 0 ), \__( 'Share of all checkout views in which the field was used.', 'isudev-shop-stats' ) );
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
		'pick'   => \sprintf( \__( 'Clicked in a list: %s', 'isudev-shop-stats' ), \html_entity_decode( \get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ),
		/* translators: %s: product name. */
		'add'    => \sprintf( \__( 'Added to cart: %s', 'isudev-shop-stats' ), \html_entity_decode( \get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ),
		/* translators: %s: product name. */
		'remove' => \sprintf( \__( 'Removed from cart: %s', 'isudev-shop-stats' ), \html_entity_decode( \get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ),
		/* translators: %s: name of the clicked element. */
		'click'  => \sprintf( \__( 'Click: %s', 'isudev-shop-stats' ), label_name( $label ) ),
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

/**
 * Latest visits with their steps.
 *
 * @param string $from   First day.
 * @param string $device Device.
 * @return string
 */
function render_visits( string $from, string $device ): string {
	$visits = get_visits( $from, $device, get_state()['show'] );
	$events = get_events( \array_column( $visits, 'visit' ) );
	$html   = '';

	\_prime_post_caches( \array_unique( \array_map( 'intval', \array_column( \array_merge( ...\array_values( $events ) ), 'object_id' ) ) ), false, false );

	foreach ( $visits as $visit ) {
		$steps = '';

		foreach ( $events[ $visit['visit'] ] ?? [] as $event ) {
			$steps .= \sprintf( '<li class="is-%1$s"><time>%2$s</time> %3$s</li>', \esc_attr( $event['kind'] ), \esc_html( \substr( $event['at'], 11, 8 ) ), \esc_html( event_text( $event ) ) );
		}

		$html .= \sprintf(
			'<details class="ss-visit"><summary><span>%1$s</span><span>%2$s</span><span>%3$s</span><span>%4$s</span><strong>%5$s</strong></summary><ol>%6$s</ol></details>',
			\esc_html( (string) \mysql2date( 'j M, H:i', $visit['started'] ) ),
			'm' === $visit['device'] ? \esc_html__( 'Phone', 'isudev-shop-stats' ) : \esc_html__( 'Computer', 'isudev-shop-stats' ),
			\esc_html( '' === $visit['source'] ? \__( 'Unknown', 'isudev-shop-stats' ) : label_name( $visit['source'] ) ),
			/* translators: %s: number of pages. */
			\esc_html( \sprintf( \_n( '%s page', '%s pages', (int) $visit['pages'], 'isudev-shop-stats' ), number( (int) $visit['pages'] ) ) ),
			\esc_html( step_name( (int) $visit['step'] ) ),
			$steps
		);
	}

	return box(
		\__( 'Latest visits', 'isudev-shop-stats' ),
		links(
			'show',
			[
				''      => \__( 'All', 'isudev-shop-stats' ),
				'cart'  => \__( 'Added to cart, no order', 'isudev-shop-stats' ),
				'order' => \__( 'With an order', 'isudev-shop-stats' ),
			],
			\__( 'Which visits', 'isudev-shop-stats' )
		) . ( $html ? $html : bars( [] ) ),
		/* translators: 1: number of visits, 2: number of days. */
		\sprintf( \__( 'Last %1$d visits with consent to analytics, without names or contact details. Deleted after %2$d days. Open a visit to see its steps.', 'isudev-shop-stats' ), 50, VISIT_DAYS )
	);
}

/**
 * The screen.
 *
 * @return void
 */
function render_screen(): void {
	$state = get_state();
	$tabs  = get_tabs();
	$first = get_first_day();
	$from  = now()->modify( '-' . ( $state['days'] - 1 ) . ' days' )->format( 'Y-m-d' );
	$nav   = '';

	foreach ( $tabs as $key => [ $label ] ) {
		$nav .= \sprintf(
			'<a class="nav-tab%1$s" href="%2$s"%3$s>%4$s</a>',
			$key === $state['tab'] ? ' nav-tab-active' : '',
			\esc_url(
				get_url(
					[
						'tab'  => $key,
						'show' => '',
					]
				)
			),
			$key === $state['tab'] ? ' aria-current="page"' : '',
			\esc_html( $label )
		);
	}

	$periods = [];

	foreach ( PERIODS as $days ) {
		/* translators: %d: number of days. */
		$periods[ $days ] = 1 === $days ? \__( 'Today', 'isudev-shop-stats' ) : \sprintf( \__( '%d days', 'isudev-shop-stats' ), $days );
	}

	$devices = [
		''  => \__( 'All devices', 'isudev-shop-stats' ),
		'm' => \__( 'Phone', 'isudev-shop-stats' ),
		'd' => \__( 'Computer', 'isudev-shop-stats' ),
	];

	echo '<div class="wrap ss-screen"><h1>' . \esc_html__( 'Shop stats', 'isudev-shop-stats' ) . '</h1>';

	if ( '' === $first ) {
		echo '<div class="notice notice-info"><p>' . \esc_html__( 'Nothing counted yet. Open the shop in a private window, leave the page and come back here. If nothing shows up, the server may block this address:', 'isudev-shop-stats' ) . ' <code>' . \esc_html( \rest_url( COLLECT ) ) . '</code></p></div>';
	} elseif ( $first > $from ) {
		/* translators: %s: date. */
		echo '<p class="ss-note">' . \esc_html( \sprintf( \__( 'Counting since %s.', 'isudev-shop-stats' ), \mysql2date( 'j F Y', $first ) ) ) . '</p>';
	}

	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the helpers above.
	echo '<nav class="nav-tab-wrapper" aria-label="' . \esc_attr__( 'Reports', 'isudev-shop-stats' ) . '">' . $nav . '</nav>';
	echo '<div class="ss-filters">' . links( 'days', $periods, \__( 'Period', 'isudev-shop-stats' ) ) . links( 'device', $devices, \__( 'Device', 'isudev-shop-stats' ) ) . '</div>';
	echo $tabs[ $state['tab'] ][1]( $from, $state['device'] );
	// phpcs:enable
	echo '</div>';
}
