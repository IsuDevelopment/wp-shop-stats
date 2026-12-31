/**
 * Internal dependencies
 */
import { getHints } from '../hints';

const quiet = {
	devices: {
		m: { visitors: 500, buyers: 10 },
		d: { visitors: 500, buyers: 12 },
	},
	products: [ { name: 'Cap', open: 60, gone: 0, sold: 1 } ],
	none: [],
	errors: [],
	lost: [],
	types: [ { name: 'Home', views: 100, poor: 10, measured: 100 } ],
	orders: { payment: [ { name: 'Card', n: 20, sales: 19 } ] },
};
const hints = ( change ) =>
	getHints( { ...quiet, ...change }, String, ( a, b ) => `${ a }/${ b }` );

describe( 'getHints', () => {
	it( 'says nothing when all is well', () => {
		expect( hints( {} ) ).toEqual( [] );
	} );

	it( 'stays silent about small numbers', () => {
		expect(
			hints( {
				devices: {
					m: { visitors: 50, buyers: 0 },
					d: { visitors: 50, buyers: 5 },
				},
				products: [ { name: 'Cap', open: 9, gone: 9, sold: 0 } ],
				none: [ { name: 'koc', n: 4 } ],
				errors: [ { name: 'City', n: 9 } ],
				lost: [ { name: '/x/', n: 9 } ],
				orders: { payment: [ { name: 'Card', n: 9, sales: 0 } ] },
			} )
		).toEqual( [] );
	} );

	it( 'does not call a sold-out product unsold', () => {
		expect(
			hints( {
				products: [ { name: 'Cap', open: 90, gone: 90, sold: 0 } ],
			} ).map( ( { key } ) => key )
		).toEqual( [ 'gone' ] );
	} );

	it( 'finds every problem and names the worst', () => {
		const found = hints( {
			devices: {
				m: { visitors: 500, buyers: 5 },
				d: { visitors: 500, buyers: 20 },
			},
			products: [
				{ name: 'Cap', open: 60, gone: 0, sold: 0 },
				{ name: 'Belt', open: 80, gone: 0, sold: 0 },
				{ name: 'Polo', open: 20, gone: 20, sold: 0 },
			],
			none: [ { name: 'koc', n: 5 } ],
			errors: [ { name: 'City', n: 10 } ],
			lost: [ { name: '/x/', n: 10 } ],
			types: [ { name: 'Home', views: 100, poor: 30, measured: 100 } ],
			orders: { payment: [ { name: 'Card', n: 20, sales: 10 } ] },
		} );

		expect( found.map( ( { key } ) => key ) ).toEqual( [
			'payment',
			'phone',
			'error',
			'gone',
			'unsold',
			'none',
			'slow',
			'lost',
		] );
		expect( found[ 4 ].title ).toContain( 'Belt' );
	} );
} );
