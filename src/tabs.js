/**
 * WordPress dependencies
 */
import { Button, PanelBody, SearchControl } from '@wordpress/components';
import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import {
	Bar,
	Bars,
	Box,
	Choice,
	Columns,
	Empty,
	Table,
	Tiles,
	columns,
	duration,
	languageName,
	money,
	number,
	share,
} from './parts';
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

const named = ( { name, url } ) =>
	url ? <a href={ url }>{ name }</a> : name;

// Whether every visitor is counted or only those with consent; see the settings.
const whoNote = () =>
	config.everyone
		? __(
				'Each visitor counts once a day, without cookies.',
				'isudev-shop-stats'
			)
		: __(
				'Only visits with consent to analytics: counting without cookies is switched off in the settings.',
				'isudev-shop-stats'
			);

const SourceTable = ( { label, rows } ) => (
	<Table
		rows={ rows }
		columns={ columns( [
			[ 'name', label, named ],
			[ 'visitors', __( 'Visitors', 'isudev-shop-stats' ) ],
			[
				'carts',
				__( 'Added to cart', 'isudev-shop-stats' ),
				( row ) => withShare( row.carts, row.visitors ),
			],
			[
				'orders',
				__( 'Ordered', 'isudev-shop-stats' ),
				( row ) => withShare( row.orders, row.visitors ),
			],
			[
				'value',
				__( 'Value of orders', 'isudev-shop-stats' ),
				( row ) => money( row.value ),
			],
		] ) }
	/>
);

export function TrafficTab( { report } ) {
	const { totals, days, hours, traits } = report;
	const [ measure, setMeasure ] = useState( 'visitor' );
	const measures = [
		[ 'visitor', __( 'Visitors', 'isudev-shop-stats' ) ],
		[ 'entry', __( 'Entries', 'isudev-shop-stats' ) ],
		[ 'add', __( 'Added to cart', 'isudev-shop-stats' ) ],
		[ 'order', __( 'Orders', 'isudev-shop-stats' ) ],
		[ 'value', __( 'Value of orders', 'isudev-shop-stats' ) ],
	];
	const label = measures.find( ( [ key ] ) => key === measure )[ 1 ];
	const traitNames = [
		__( 'Browser', 'isudev-shop-stats' ),
		__( 'System', 'isudev-shop-stats' ),
		__( 'Screen width', 'isudev-shop-stats' ),
	];

	return (
		<>
			<Box
				title={ __( 'Visitors', 'isudev-shop-stats' ) }
				note={ whoNote() }
			>
				<Tiles
					tiles={ [
						[
							__( 'Visitors', 'isudev-shop-stats' ),
							number( totals.visitor ),
						],
						[
							__( 'Page views', 'isudev-shop-stats' ),
							number( totals.page ),
						],
						[
							__( 'Left after one page', 'isudev-shop-stats' ),
							share(
								totals.visitor - totals.deeper,
								totals.visitor
							),
						],
						[
							__( 'Visitors who ordered', 'isudev-shop-stats' ),
							share(
								report.funnel[ report.funnel.length - 1 ].n,
								totals.visitor
							),
						],
						[
							__( 'Average time on a page', 'isudev-shop-stats' ),
							totals.page
								? duration( totals.time / totals.page )
								: '–',
						],
					] }
				/>
			</Box>
			<Box title={ __( 'Day by day', 'isudev-shop-stats' ) }>
				<div className="ss-toolbar">
					<Choice
						label={ __( 'What to show', 'isudev-shop-stats' ) }
						value={ measure }
						onChange={ setMeasure }
						options={ measures }
					/>
				</div>
				<Columns
					label={ label }
					rows={ days.map( ( day ) => ( {
						name: day.name,
						n: day[ measure ],
					} ) ) }
					format={ measure === 'value' ? money : number }
				/>
			</Box>
			<Box
				title={ __( 'Which source buys', 'isudev-shop-stats' ) }
				note={ __(
					'The first source of the visitor that day.',
					'isudev-shop-stats'
				) }
			>
				<SourceTable
					label={ __( 'Source', 'isudev-shop-stats' ) }
					rows={ report.sources }
				/>
			</Box>
			<Box
				title={ __( 'Campaigns', 'isudev-shop-stats' ) }
				note={ __(
					'Links with utm_campaign in the address: newsletters, adverts, posts.',
					'isudev-shop-stats'
				) }
			>
				<SourceTable
					label={ __( 'Campaign', 'isudev-shop-stats' ) }
					rows={ report.camps }
				/>
			</Box>
			<div className="ss-columns">
				<Box title={ __( 'First page', 'isudev-shop-stats' ) }>
					<Bars rows={ report.landings } all={ totals.entry } />
				</Box>
				<Box
					title={ __( 'Time of day', 'isudev-shop-stats' ) }
					note={ __(
						'Entries by hour, in the time zone of the shop.',
						'isudev-shop-stats'
					) }
				>
					<Columns
						label={ __( 'Entries by hour', 'isudev-shop-stats' ) }
						rows={ Array.from( { length: 24 }, ( _, hour ) => {
							const name = String( hour ).padStart( 2, '0' );

							return {
								name: `${ name }:00`,
								n: hours[ name ] ?? hours[ hour ] ?? 0,
							};
						} ) }
					/>
				</Box>
			</div>
			<div className="ss-columns">
				{ traits.map( ( rows, index ) => (
					<Box key={ index } title={ traitNames[ index ] }>
						<Bars rows={ rows } all={ totals.entry } />
					</Box>
				) ) }
				<Box title={ __( 'Language', 'isudev-shop-stats' ) }>
					<Bars
						rows={ Object.entries( report.language )
							.map( ( [ code, n ] ) => ( {
								name: languageName( code ),
								n,
							} ) )
							.sort( ( a, b ) => b.n - a.n ) }
						all={ totals.entry }
					/>
				</Box>
			</div>
		</>
	);
}

export function FunnelTab( { report } ) {
	const { totals, funnel } = report;
	const visitors = funnel[ 0 ].n;
	let note =
		whoNote() +
		' ' +
		__(
			'A visitor who skipped a step and got further counts in the earlier steps too.',
			'isudev-shop-stats'
		);

	if ( visitors && visitors < SMALL_SAMPLE ) {
		note +=
			' ' +
			sprintf(
				/* translators: %s: number of visitors. */
				__(
					'So far %s visitors: too few to trust the percentages.',
					'isudev-shop-stats'
				),
				number( visitors )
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
				<Tiles
					tiles={ [
						[
							__( 'Entries to the shop', 'isudev-shop-stats' ),
							number( totals.entry ),
						],
						[
							__( 'Product views', 'isudev-shop-stats' ),
							number( totals.product ),
						],
						[
							__( 'Added to cart', 'isudev-shop-stats' ),
							number( totals.add ),
						],
						[
							__( 'Checkout views', 'isudev-shop-stats' ),
							number( totals.checkout ),
						],
						[
							__( 'Orders placed', 'isudev-shop-stats' ),
							number( totals.order ),
						],
						[
							__( 'Value of orders', 'isudev-shop-stats' ),
							money( totals.value ),
						],
					] }
				/>
			</Box>
			<Box
				title={ __( 'Path to an order', 'isudev-shop-stats' ) }
				note={ note }
			>
				<Funnel steps={ funnel } />
			</Box>
			<Box
				title={ __( 'Last page before leaving', 'isudev-shop-stats' ) }
				note={ __( 'Visitors without an order.', 'isudev-shop-stats' ) }
			>
				<Bars
					rows={ report.exits }
					all={ visitors - funnel[ funnel.length - 1 ].n }
				/>
			</Box>
		</>
	);
}

export function PagesTab( { report } ) {
	const read = [
		[ 'views', __( 'Views', 'isudev-shop-stats' ) ],
		[
			'time',
			__( 'Average time', 'isudev-shop-stats' ),
			( { time } ) => duration( time ),
		],
		[
			'half',
			__( 'Got to the middle', 'isudev-shop-stats' ),
			( { half, views } ) => share( half, views ),
		],
		[
			'full',
			__( 'Got to the end', 'isudev-shop-stats' ),
			( { full, views } ) => share( full, views ),
		],
	];

	return (
		<>
			<Box
				title={ __( 'How pages are read', 'isudev-shop-stats' ) }
				note={ __(
					'Fast = the largest picture or text showed up within 2.5 seconds, Google’s limit for a good result. Not every browser measures it.',
					'isudev-shop-stats'
				) }
			>
				<Table
					rows={ report.types }
					columns={ columns( [
						[ 'name', __( 'Page', 'isudev-shop-stats' ), named ],
						...read,
						[
							'good',
							__( 'Fast', 'isudev-shop-stats' ),
							( { good, measured } ) => share( good, measured ),
						],
					] ) }
				/>
			</Box>
			<Box title={ __( 'Articles and pages', 'isudev-shop-stats' ) }>
				<Table
					rows={ report.contents }
					columns={ columns( [
						[ 'name', __( 'Title', 'isudev-shop-stats' ), named ],
						...read,
					] ) }
				/>
			</Box>
			<Box
				title={ __( 'Addresses not found', 'isudev-shop-stats' ) }
				note={ __(
					'Visitors got an error page here. Redirect the ones that repeat.',
					'isudev-shop-stats'
				) }
			>
				<Bars rows={ report.lost } />
			</Box>
		</>
	);
}

export function OrdersTab( { report } ) {
	const { total, limit, shipping, payment, coupons, cities, accounts } =
		report.orders;
	const table = ( label, rows, paid = false ) => (
		<Table
			rows={ rows }
			columns={ columns( [
				[ 'name', label, named ],
				[
					'n',
					__( 'Orders', 'isudev-shop-stats' ),
					( { n } ) => withShare( n, total.n ),
				],
				...( paid
					? [
							[
								'paid',
								__( 'Paid or accepted', 'isudev-shop-stats' ),
								( row ) => withShare( row.paid, row.n ),
							],
						]
					: [] ),
				[
					'value',
					__( 'Average order', 'isudev-shop-stats' ),
					( { value, n } ) => money( value / n ),
				],
			] ) }
		/>
	);

	return (
		<>
			<Box
				title={ __( 'Orders', 'isudev-shop-stats' ) }
				note={
					__(
						'Read from the orders themselves, also from before this plugin. Orders typed in by staff and the accounts and addresses left out in the settings are not here.',
						'isudev-shop-stats'
					) +
					( total.n >= limit
						? ' ' +
							sprintf(
								/* translators: %s: number of orders. */
								__(
									'Only the latest %s orders.',
									'isudev-shop-stats'
								),
								number( limit )
							)
						: '' )
				}
			>
				<Tiles
					tiles={ [
						[
							__( 'Orders', 'isudev-shop-stats' ),
							number( total.n ),
						],
						[
							__( 'Paid or accepted', 'isudev-shop-stats' ),
							share( total.paid, total.n ),
						],
						[
							__( 'Value of orders', 'isudev-shop-stats' ),
							money( total.value ),
						],
						[
							__( 'Average order', 'isudev-shop-stats' ),
							total.n ? money( total.value / total.n ) : '–',
						],
						[
							__( 'Pieces per order', 'isudev-shop-stats' ),
							total.n
								? number(
										Math.round(
											( 10 * total.items ) / total.n
										) / 10
									)
								: '–',
						],
					] }
				/>
			</Box>
			<Box title={ __( 'Shipping methods', 'isudev-shop-stats' ) }>
				{ table( __( 'Method', 'isudev-shop-stats' ), shipping ) }
			</Box>
			<Box
				title={ __( 'Payment methods', 'isudev-shop-stats' ) }
				note={ __(
					'A low share of paid orders points at a payment that fails or that people give up.',
					'isudev-shop-stats'
				) }
			>
				{ table( __( 'Method', 'isudev-shop-stats' ), payment, true ) }
			</Box>
			<div className="ss-columns">
				<Box title={ __( 'Coupons', 'isudev-shop-stats' ) }>
					{ table( __( 'Code', 'isudev-shop-stats' ), coupons ) }
				</Box>
				<Box title={ __( 'Account or guest', 'isudev-shop-stats' ) }>
					{ table( __( 'Order', 'isudev-shop-stats' ), accounts ) }
				</Box>
			</div>
			<Box title={ __( 'Cities', 'isudev-shop-stats' ) }>
				{ table( __( 'City', 'isudev-shop-stats' ), cities ) }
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

	const numbers = [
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
			'gone',
			__( 'Opened when sold out', 'isudev-shop-stats' ),
			( { gone } ) => number( gone ),
		],
		[
			'time',
			__( 'Average time', 'isudev-shop-stats' ),
			( { time, open } ) => ( open ? duration( time ) : '–' ),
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
					...numbers,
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
			<Box
				title={ __( 'Other links and buttons', 'isudev-shop-stats' ) }
				note={ __(
					'Everything else that can be clicked, except on account and checkout pages.',
					'isudev-shop-stats'
				) }
			>
				<Bars rows={ report.taps } />
			</Box>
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

function Loyalty( { types, orders, days, visits, sources, pairs } ) {
	return (
		<>
			<Box
				title={ __( 'New and returning', 'isudev-shop-stats' ) }
				note={ sprintf(
					/* translators: %d: number of days. */
					__(
						'Consent only. Came back = the same browser was here earlier in the last %d days.',
						'isudev-shop-stats'
					),
					config.visitDays
				) }
			>
				<Table
					rows={ types }
					columns={ columns( [
						[ 'name', __( 'Visit', 'isudev-shop-stats' ), named ],
						[ 'visits', __( 'Visits', 'isudev-shop-stats' ) ],
						[
							'carts',
							__( 'Added to cart', 'isudev-shop-stats' ),
							( row ) => withShare( row.carts, row.visits ),
						],
						[
							'orders',
							__( 'Ordered', 'isudev-shop-stats' ),
							( row ) => withShare( row.orders, row.visits ),
						],
						[
							'value',
							__( 'Value of orders', 'isudev-shop-stats' ),
							( row ) => money( row.value ),
						],
					] ) }
				/>
			</Box>
			<div className="ss-columns">
				<Box
					title={ __(
						'How many visits an order takes',
						'isudev-shop-stats'
					) }
					note={
						orders
							? sprintf(
									/* translators: %s: number of days. */
									__(
										'Consent only. On average %s days from the first visit.',
										'isudev-shop-stats'
									),
									number( days )
								)
							: __( 'Consent only.', 'isudev-shop-stats' )
					}
				>
					<Bars rows={ visits } all={ orders } />
				</Box>
				<Box
					title={ __(
						'What first brought the buyers',
						'isudev-shop-stats'
					) }
					note={ __(
						'Source of the first visit of those who ordered; consent only.',
						'isudev-shop-stats'
					) }
				>
					<Bars rows={ sources } all={ orders } />
				</Box>
			</div>
			<Box
				title={ __( 'Viewed together', 'isudev-shop-stats' ) }
				note={ __(
					'Products opened in the same visit, at least twice; consent only. Good candidates for upsells.',
					'isudev-shop-stats'
				) }
			>
				<Bars rows={ pairs } />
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
		<>
			<Loyalty { ...report.loyalty } />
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
							[
								'order',
								__( 'With an order', 'isudev-shop-stats' ),
							],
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
										: __(
												'Computer',
												'isudev-shop-stats'
											) }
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
								<strong>
									{ visit.result }
									{ visit.value > 0 &&
										` (${ money( visit.value ) })` }
								</strong>
							</span>
						}
					>
						<ol>
							{ visit.events.map(
								( { time, kind, text }, step ) => (
									<li
										key={ step }
										className={ `is-${ kind }` }
									>
										<time>{ time }</time>
										<span>{ text }</span>
									</li>
								)
							) }
						</ol>
					</PanelBody>
				) ) }
			</Box>
		</>
	);
}
