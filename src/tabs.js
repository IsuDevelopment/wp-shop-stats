/**
 * WordPress dependencies
 */
import { Button, PanelBody, SearchControl } from '@wordpress/components';
import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { Bar, Bars, Box, Choice, Empty, Table, number, share } from './parts';
import { config } from './report';

// Below this many visits a percentage says little.
const SMALL_SAMPLE = 100;
const PRODUCTS_STEP = 50;

const withShare = ( n, all ) => (
	<>
		{ number( n ) }
		<small>{ share( n, all ) }</small>
	</>
);

function Funnel( { steps } ) {
	const all = steps[ 0 ].n;

	if ( ! all ) {
		return <Empty />;
	}

	const lost = steps.map( ( { n }, index ) =>
		index ? steps[ index - 1 ].n - n : 0
	);
	const worst = Math.max( ...lost );

	return (
		<ol className="ss-funnel">
			{ steps.flatMap( ( { name, n }, index ) => [
				index > 0 && (
					<li
						key={ `lost-${ index }` }
						className={ `ss-lost${ worst && lost.indexOf( worst ) === index ? ' is-worst' : '' }` }
					>
						{ sprintf(
							/* translators: 1: number of visits, 2: percentage. */
							__( '%1$s left here (%2$s)', 'isudev-shop-stats' ),
							number( lost[ index ] ),
							share( lost[ index ], steps[ index - 1 ].n )
						) }
					</li>
				),
				<li key={ index } className="ss-step">
					<Bar name={ name } n={ n } max={ all } all={ all } />
				</li>,
			] ) }
		</ol>
	);
}

export function FunnelTab( { report } ) {
	const { totals, funnel } = report;
	const visits = funnel[ 0 ].n;
	const tiles = [
		[ __( 'Entries to the shop', 'isudev-shop-stats' ), totals.entry ],
		[ __( 'Product views', 'isudev-shop-stats' ), totals.product ],
		[ __( 'Added to cart', 'isudev-shop-stats' ), totals.add ],
		[ __( 'Checkout views', 'isudev-shop-stats' ), totals.checkout ],
		[ __( 'Orders placed', 'isudev-shop-stats' ), totals.order ],
	];
	let note = __(
		'Only visits with consent to analytics. A visit that skipped a step and got further counts in the earlier steps too.',
		'isudev-shop-stats'
	);

	if ( visits && visits < SMALL_SAMPLE ) {
		note +=
			' ' +
			sprintf(
				/* translators: %s: number of visits. */
				__(
					'So far %s visits: too few to trust the percentages.',
					'isudev-shop-stats'
				),
				number( visits )
			);
	}

	return (
		<>
			<Box
				title={ __( 'All visitors', 'isudev-shop-stats' ) }
				note={ __(
					'How often each thing happened. Anonymous totals, also without consent.',
					'isudev-shop-stats'
				) }
			>
				<dl className="ss-tiles">
					{ tiles.map( ( [ name, n ] ) => (
						<div key={ name }>
							<dt>{ name }</dt>
							<dd>{ number( n ) }</dd>
						</div>
					) ) }
				</dl>
			</Box>
			<Box
				title={ __( 'Path to an order', 'isudev-shop-stats' ) }
				note={ note }
			>
				<Funnel steps={ funnel } />
			</Box>
			<div className="ss-columns">
				<Box
					title={ __(
						'Last page before leaving',
						'isudev-shop-stats'
					) }
					note={ __(
						'Visits without an order; consent only.',
						'isudev-shop-stats'
					) }
				>
					<Bars
						rows={ report.exits }
						all={ visits - funnel[ funnel.length - 1 ].n }
					/>
				</Box>
				<Box
					title={ __( 'Where they come from', 'isudev-shop-stats' ) }
					note={ __(
						'All entries, also without consent.',
						'isudev-shop-stats'
					) }
				>
					<Bars rows={ report.entries } all={ totals.entry } />
				</Box>
			</div>
			<Box
				title={ __( 'Which source buys', 'isudev-shop-stats' ) }
				note={ __( 'Consent only.', 'isudev-shop-stats' ) }
			>
				<Table
					rows={ report.sources }
					columns={ [
						{
							key: 'name',
							label: __( 'Source', 'isudev-shop-stats' ),
							render: ( { name } ) => name,
						},
						{
							key: 'visits',
							label: __( 'Visits', 'isudev-shop-stats' ),
							render: ( row ) => number( row.visits ),
						},
						{
							key: 'carts',
							label: __( 'Added to cart', 'isudev-shop-stats' ),
							render: ( row ) =>
								withShare( row.carts, row.visits ),
						},
						{
							key: 'orders',
							label: __( 'Ordered', 'isudev-shop-stats' ),
							render: ( row ) =>
								withShare( row.orders, row.visits ),
						},
					] }
				/>
			</Box>
		</>
	);
}

export function ProductsTab( { report } ) {
	const [ search, setSearch ] = useState( '' );
	const [ show, setShow ] = useState( 'all' );
	const [ sort, setSort ] = useState( { key: 'open', up: false } );
	const [ limit, setLimit ] = useState( PRODUCTS_STEP );

	const rows = useMemo( () => {
		const words = search.trim().toLowerCase();

		return report.products
			.filter(
				( { name, open, sold } ) =>
					( ! words || name.toLowerCase().includes( words ) ) &&
					( show === 'all' || ( open >= 5 && ! sold ) )
			)
			.sort( ( a, b ) =>
				sort.up
					? a[ sort.key ] - b[ sort.key ]
					: b[ sort.key ] - a[ sort.key ]
			);
	}, [ report, search, show, sort ] );

	const columns = [
		[
			'see',
			__( 'Seen in lists', 'isudev-shop-stats' ),
			( { see } ) => number( see ),
		],
		[
			'pick',
			__( 'Clicked in lists', 'isudev-shop-stats' ),
			( { pick, see } ) => withShare( pick, see ),
		],
		[
			'open',
			__( 'Opened', 'isudev-shop-stats' ),
			( { open } ) => number( open ),
		],
		[
			'time',
			__( 'Average time', 'isudev-shop-stats' ),
			( { time, open } ) =>
				open
					? sprintf(
							/* translators: %s: number of seconds. */
							__( '%s s', 'isudev-shop-stats' ),
							number( time )
						)
					: '–',
		],
		[
			'add',
			__( 'Added to cart', 'isudev-shop-stats' ),
			( { add, open } ) => withShare( add, open ),
		],
		[
			'sold',
			__( 'Pieces ordered', 'isudev-shop-stats' ),
			( { sold } ) => number( sold ),
		],
	].map( ( [ key, label, render ] ) => {
		const active = sort.key === key;
		const direction = sort.up ? 'ascending' : 'descending';

		return {
			key,
			render,
			sorted: active ? direction : undefined,
			label: (
				<Button
					size="small"
					className={ `ss-sort${ active ? ` is-${ direction }` : '' }` }
					onClick={ () =>
						setSort( { key, up: active && ! sort.up } )
					}
				>
					{ label }
				</Button>
			),
		};
	} );

	return (
		<Box
			title={ __( 'Products', 'isudev-shop-stats' ) }
			note={ __(
				'All visitors. The small percentage is clicks per card seen and additions per opening; a product can also be added from a list.',
				'isudev-shop-stats'
			) }
		>
			<div className="ss-toolbar">
				<SearchControl
					label={ __( 'Find a product', 'isudev-shop-stats' ) }
					placeholder={ __( 'Find a product', 'isudev-shop-stats' ) }
					value={ search }
					onChange={ setSearch }
					__nextHasNoMarginBottom
				/>
				<Choice
					label={ __( 'Which products', 'isudev-shop-stats' ) }
					value={ show }
					onChange={ setShow }
					options={ [
						[ 'all', __( 'All', 'isudev-shop-stats' ) ],
						[
							'unsold',
							__(
								'Opened 5 times or more, no orders',
								'isudev-shop-stats'
							),
						],
					] }
				/>
			</div>
			<Table
				rows={ rows.slice( 0, limit ) }
				columns={ [
					{
						key: 'name',
						label: __( 'Product', 'isudev-shop-stats' ),
						render: ( { name, url, image } ) => (
							<span className="ss-product">
								{ image ? (
									<img
										src={ image }
										alt=""
										loading="lazy"
										width="36"
										height="36"
									/>
								) : (
									<i />
								) }
								{ url ? <a href={ url }>{ name }</a> : name }
							</span>
						),
					},
					...columns,
				] }
			/>
			{ rows.length > limit && (
				<p className="ss-more">
					<Button
						variant="secondary"
						__next40pxDefaultSize
						onClick={ () => setLimit( limit + PRODUCTS_STEP ) }
					>
						{ sprintf(
							/* translators: 1: number of products shown, 2: number of all products. */
							__(
								'Show more (%1$s of %2$s)',
								'isudev-shop-stats'
							),
							number( limit ),
							number( rows.length )
						) }
					</Button>
				</p>
			) }
		</Box>
	);
}

export function ClicksTab( { report } ) {
	return (
		<>
			<div className="ss-columns">
				<Box
					title={ __( 'What they click', 'isudev-shop-stats' ) }
					note={ __(
						'Counted once per page view.',
						'isudev-shop-stats'
					) }
				>
					<Bars rows={ report.clicks } />
				</Box>
				<Box
					title={ __(
						'Where product cards work',
						'isudev-shop-stats'
					) }
					note={ __(
						'Seen = at least half of the card on the screen for a second.',
						'isudev-shop-stats'
					) }
				>
					<Table
						rows={ report.places }
						columns={ [
							{
								key: 'name',
								label: __( 'Place', 'isudev-shop-stats' ),
								render: ( { name } ) => name,
							},
							{
								key: 'see',
								label: __( 'Seen', 'isudev-shop-stats' ),
								render: ( { see } ) => number( see ),
							},
							{
								key: 'pick',
								label: __( 'Clicked', 'isudev-shop-stats' ),
								render: ( { pick, see } ) =>
									withShare( pick, see ),
							},
						] }
					/>
				</Box>
			</div>
			<Box title={ __( 'Clicks on product pages', 'isudev-shop-stats' ) }>
				<Table
					rows={ report.details }
					columns={ [
						{
							key: 'name',
							label: __( 'Product', 'isudev-shop-stats' ),
							render: ( { name, url } ) =>
								url ? <a href={ url }>{ name }</a> : name,
						},
						{
							key: 'click',
							label: __( 'Click', 'isudev-shop-stats' ),
							render: ( { click } ) => click,
						},
						{
							key: 'n',
							label: __( 'Times', 'isudev-shop-stats' ),
							render: ( { n } ) => number( n ),
						},
					] }
				/>
			</Box>
		</>
	);
}

export function SearchTab( { report } ) {
	return (
		<div className="ss-columns">
			<Box
				title={ __( 'Searched without results', 'isudev-shop-stats' ) }
				note={ __(
					'What people wanted and did not find.',
					'isudev-shop-stats'
				) }
			>
				<Bars rows={ report.none } />
			</Box>
			<Box title={ __( 'Searched with results', 'isudev-shop-stats' ) }>
				<Bars rows={ report.found } />
			</Box>
		</div>
	);
}

export function CheckoutTab( { report } ) {
	return (
		<>
			<div className="ss-columns">
				<Box
					title={ __(
						'Last field before leaving',
						'isudev-shop-stats'
					) }
					note={ __(
						'Visits that opened the checkout, filled something in and did not order; consent only.',
						'isudev-shop-stats'
					) }
				>
					<Bars
						rows={ report.last }
						all={ report.last.reduce(
							( sum, { n } ) => sum + n,
							0
						) }
					/>
				</Box>
				<Box
					title={ __( 'Errors shown', 'isudev-shop-stats' ) }
					note={ __(
						'A field name means that field was empty or wrong. All pages, all visitors.',
						'isudev-shop-stats'
					) }
				>
					<Bars rows={ report.errors } />
				</Box>
			</div>
			<Box
				title={ __( 'Fields used', 'isudev-shop-stats' ) }
				note={ __(
					'Share of all checkout views in which the field was used.',
					'isudev-shop-stats'
				) }
			>
				<Bars rows={ report.fields } all={ report.totals.checkout } />
			</Box>
		</>
	);
}

export function VisitsTab( { report } ) {
	const [ show, setShow ] = useState( 'all' );
	const { add, order } = config.visitSteps;
	const visits = report.visits
		.filter(
			( { step } ) =>
				show === 'all' ||
				( show === 'order'
					? step >= order
					: step >= add && step < order )
		)
		.slice( 0, 50 );

	return (
		<Box
			title={ __( 'Latest visits', 'isudev-shop-stats' ) }
			note={ sprintf(
				/* translators: 1: number of visits, 2: number of days. */
				__(
					'Last %1$d visits with consent to analytics, without names or contact details. Deleted after %2$d days. Open a visit to see its steps.',
					'isudev-shop-stats'
				),
				50,
				config.visitDays
			) }
		>
			<div className="ss-toolbar">
				<Choice
					label={ __( 'Which visits', 'isudev-shop-stats' ) }
					value={ show }
					onChange={ setShow }
					options={ [
						[ 'all', __( 'All', 'isudev-shop-stats' ) ],
						[
							'cart',
							__(
								'Added to cart, no order',
								'isudev-shop-stats'
							),
						],
						[ 'order', __( 'With an order', 'isudev-shop-stats' ) ],
					] }
				/>
			</div>
			{ ! visits.length && <Empty /> }
			{ visits.map( ( visit, index ) => (
				<PanelBody
					key={ `${ show }-${ index }` }
					initialOpen={ false }
					className="ss-visit"
					title={
						<span className="ss-visit-title">
							<span>{ visit.date }</span>
							<span>
								{ visit.device === 'm'
									? __( 'Phone', 'isudev-shop-stats' )
									: __( 'Computer', 'isudev-shop-stats' ) }
							</span>
							<span>{ visit.source }</span>
							<span>
								{ sprintf(
									/* translators: %s: number of pages. */
									_n(
										'%s page',
										'%s pages',
										visit.pages,
										'isudev-shop-stats'
									),
									number( visit.pages )
								) }
							</span>
							<strong>{ visit.result }</strong>
						</span>
					}
				>
					<ol>
						{ visit.events.map( ( { time, kind, text }, step ) => (
							<li key={ step } className={ `is-${ kind }` }>
								<time>{ time }</time>
								<span>{ text }</span>
							</li>
						) ) }
					</ol>
				</PanelBody>
			) ) }
		</Box>
	);
}
