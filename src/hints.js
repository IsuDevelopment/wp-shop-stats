/**
 * WordPress dependencies
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * What in the report deserves a look, most costly first. Only plain facts with a number and a place to go: no scores
 * and no advice the data does not carry. Small numbers stay silent, they are chance.
 *
 * @param {Object}   report Report of get_report().
 * @param {Function} number Formats a whole number.
 * @param {Function} share  Formats part of a whole as a percentage.
 * @return {Array} Hints { key, title, text, tab, view }; tab and view say where the details are.
 */
export function getHints( report, number, share ) {
	const { devices, products, none, errors, lost, types, orders } = report;
	const hints = [];
	const add = ( key, tab, title, text, view = '' ) =>
		hints.push( { key, tab, title, text, view } );
	const most = ( rows, field ) =>
		rows.reduce( ( a, b ) => ( b[ field ] > a[ field ] ? b : a ) );

	const failing = orders.payment.filter(
		( { n, sales } ) => n >= 10 && sales / n < 0.7
	);

	if ( failing.length ) {
		const worst = most(
			failing.map( ( row ) => ( { ...row, lost: row.n - row.sales } ) ),
			'lost'
		);

		add(
			'payment',
			'orders',
			sprintf(
				/* translators: %s: payment method. */
				__( 'Orders not paid: %s', 'isudev-shop-stats' ),
				worst.name
			),
			sprintf(
				/* translators: 1: number of orders, 2: number of all orders. */
				__(
					'%1$s of %2$s orders with this payment were cancelled, failed or still wait for the money.',
					'isudev-shop-stats'
				),
				number( worst.lost ),
				number( worst.n )
			)
		);
	}

	const { m, d } = devices;

	if (
		m.visitors >= 200 &&
		d.visitors >= 200 &&
		d.buyers >= 10 &&
		m.buyers / m.visitors < d.buyers / d.visitors / 2
	) {
		add(
			'phone',
			'funnel',
			__( 'Phones buy much less often', 'isudev-shop-stats' ),
			sprintf(
				/* translators: 1: percentage on phones, 2: percentage on computers. */
				__(
					'%1$s of visitors order on a phone, %2$s on a computer. Go through the shop on a phone up to the payment.',
					'isudev-shop-stats'
				),
				share( m.buyers, m.visitors ),
				share( d.buyers, d.visitors )
			)
		);
	}

	const error = errors[ 0 ];

	if ( error?.n >= 10 ) {
		add(
			'error',
			'funnel',
			sprintf(
				/* translators: %s: checkout field or message. */
				__( 'Most frequent error: %s', 'isudev-shop-stats' ),
				error.name
			),
			sprintf(
				/* translators: %s: number of times. */
				_n(
					'Shown %s time.',
					'Shown %s times.',
					error.n,
					'isudev-shop-stats'
				),
				number( error.n )
			)
		);
	}

	const gone = products.filter( ( row ) => row.gone >= 10 );

	if ( gone.length ) {
		const first = most( gone, 'gone' );

		add(
			'gone',
			'products',
			sprintf(
				/* translators: %s: product. */
				__( 'Sold out, still looked at: %s', 'isudev-shop-stats' ),
				first.name
			),
			sprintf(
				/* translators: 1: number of times, 2: number of products. */
				__(
					'Opened %1$s times when it could not be bought. Products like this: %2$s.',
					'isudev-shop-stats'
				),
				number( first.gone ),
				number( gone.length )
			),
			'gone'
		);
	}

	const unsold = products.filter(
		( row ) => row.open - row.gone >= 50 && ! row.sold
	);

	if ( unsold.length ) {
		const first = most( unsold, 'open' );

		add(
			'unsold',
			'products',
			sprintf(
				/* translators: %s: product. */
				__( 'Opened, never ordered: %s', 'isudev-shop-stats' ),
				first.name
			),
			sprintf(
				/* translators: 1: number of times, 2: number of products. */
				__(
					'Opened %1$s times without an order. Products like this: %2$s.',
					'isudev-shop-stats'
				),
				number( first.open ),
				number( unsold.length )
			),
			'unsold'
		);
	}

	if ( none[ 0 ]?.n >= 5 ) {
		add(
			'none',
			'products',
			sprintf(
				/* translators: %s: search term. */
				__( 'Searched and not found: “%s”', 'isudev-shop-stats' ),
				none[ 0 ].name
			),
			sprintf(
				/* translators: %s: number of times. */
				_n(
					'Searched %s time without a result.',
					'Searched %s times without a result.',
					none[ 0 ].n,
					'isudev-shop-stats'
				),
				number( none[ 0 ].n )
			)
		);
	}

	const slow = types.filter(
		( { poor, measured } ) => measured >= 50 && poor / measured > 0.25
	);

	if ( slow.length ) {
		const first = most( slow, 'views' );

		add(
			'slow',
			'traffic',
			sprintf(
				/* translators: %s: page type. */
				__( 'Loads slowly: %s', 'isudev-shop-stats' ),
				first.name
			),
			sprintf(
				/* translators: %s: percentage. */
				__(
					'In %s of measured views the main picture or text took more than 4 seconds.',
					'isudev-shop-stats'
				),
				share( first.poor, first.measured )
			),
			'pages'
		);
	}

	if ( lost[ 0 ]?.n >= 10 ) {
		add(
			'lost',
			'traffic',
			sprintf(
				/* translators: %s: address. */
				__( 'Address not found: %s', 'isudev-shop-stats' ),
				lost[ 0 ].name
			),
			sprintf(
				/* translators: %s: number of times. */
				_n(
					'Opened %s time. Redirect it to a page that works.',
					'Opened %s times. Redirect it to a page that works.',
					lost[ 0 ].n,
					'isudev-shop-stats'
				),
				number( lost[ 0 ].n )
			),
			'lost'
		);
	}

	return hints;
}
