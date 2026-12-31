/**
 * WordPress dependencies
 */
import { Button, PanelBody, SearchControl } from '@wordpress/components';
import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { getHints } from './hints';
import {
	Bar,
	Bars,
	Box,
	Choice,
	Columns,
	Empty,
	SwitchBox,
	Table,
	Tiles,
	byWeek,
	columns,
	duration,
	languageName,
	money,
	number,
	ratio,
	share,
} from './parts';
import { config } from './report';

// Below this many visits a percentage says little.
const SMALL_SAMPLE = 100;
const PRODUCTS_STEP = 25;
const VISITS_STEP = 10;
const HINTS = 5;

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

const measures = [
	[ 'visitor', __( 'Visitors', 'isudev-shop-stats' ) ],
	[ 'add', __( 'Added to cart', 'isudev-shop-stats' ) ],
	[ 'order', __( 'Orders', 'isudev-shop-stats' ) ],
	[ 'value', __( 'Sales', 'isudev-shop-stats' ) ],
];

export function OverviewTab( { report, days, go } ) {
	const { main, before, sources, products } = report;
	const [ measure, setMeasure ] = useState( 'visitor' );
	const [ all, setAll ] = useState( false );
	const hints = getHints( report, number, share );
	let compared = '';

	if ( before.visitors || before.orders ) {
		compared =
			days === 1
				? __(
						'Yesterday’s numbers are for the whole day.',
						'isudev-shop-stats'
					)
				: sprintf(
						/* translators: %d: number of days. */
						__(
							'Compared with the %d days before.',
							'isudev-shop-stats'
						),
						days
					);
	}

	const bestsellers = products
		.filter( ( { sold } ) => sold > 0 )
		.sort( ( a, b ) => b.sold - a.sold )
		.slice( 0, 5 );

	return (
		<>
			<Box
				title={ __( 'Overview', 'isudev-shop-stats' ) }
				note={ compared }
			>
				<Tiles
					days={ days }
					tiles={ [
						[
							__( 'Visitors', 'isudev-shop-stats' ),
							main.visitors,
							before.visitors,
							number,
						],
						[
							__( 'Visitors who ordered', 'isudev-shop-stats' ),
							ratio( main.buyers, main.visitors ),
							ratio( before.buyers, before.visitors ),
							( value ) => share( value, 1 ),
							true,
						],
						[
							__( 'Orders', 'isudev-shop-stats' ),
							main.orders,
							before.orders,
							number,
						],
						[
							__( 'Sales', 'isudev-shop-stats' ),
							main.value,
							before.value,
							money,
						],
						[
							__( 'Average order', 'isudev-shop-stats' ),
							ratio( main.value, main.orders ),
							ratio( before.value, before.orders ),
							money,
						],
					] }
				/>
				{ days > 1 && (
					<>
						<div className="ss-toolbar ss-chart-choice">
							<Choice
								label={ __(
									'What to show',
									'isudev-shop-stats'
								) }
								value={ measure }
								onChange={ setMeasure }
								options={ measures }
							/>
						</div>
						<Columns
							label={
								measures.find(
									( [ key ] ) => key === measure
								)[ 1 ]
							}
							rows={ byWeek( report.days, measure ) }
							format={ measure === 'value' ? money : number }
						/>
					</>
				) }
			</Box>
			<Box title={ __( 'Worth checking', 'isudev-shop-stats' ) }>
				{ hints.length ? (
					<ul className="ss-hints">
						{ hints
							.slice( 0, all ? hints.length : HINTS )
							.map( ( { key, title, text, tab, view } ) => (
								<li key={ key }>
									<div>
										<strong>{ title }</strong>
										<span>{ text }</span>
									</div>
									<Button
										variant="secondary"
										size="compact"
										aria-label={ sprintf(
											/* translators: %s: what will be shown. */
											__(
												'Show: %s',
												'isudev-shop-stats'
											),
											title
										) }
										onClick={ () => go( tab, view ) }
									>
										{ __( 'Show', 'isudev-shop-stats' ) }
									</Button>
								</li>
							) ) }
					</ul>
				) : (
					<Empty>
						{ __(
							'Nothing stands out in this period.',
							'isudev-shop-stats'
						) }
					</Empty>
				) }
				{ hints.length > HINTS && ! all && (
					<p className="ss-more">
						<Button
							variant="tertiary"
							onClick={ () => setAll( true ) }
						>
							{ sprintf(
								/* translators: %d: number of hidden rows. */
								__( 'Show %d more', 'isudev-shop-stats' ),
								hints.length - HINTS
							) }
						</Button>
					</p>
				) }
			</Box>
			<div className="ss-columns">
				<Box
					title={ __(
						'Where visitors come from',
						'isudev-shop-stats'
					) }
				>
					<Bars
						rows={ sources
							.slice( 0, 5 )
							.map( ( { name, visitors } ) => ( {
								name,
								n: visitors,
							} ) ) }
						all={ main.visitors }
					/>
				</Box>
				<Box
					title={ __( 'Most ordered products', 'isudev-shop-stats' ) }
					note={ __( 'Pieces ordered.', 'isudev-shop-stats' ) }
				>
					<Bars
						rows={ bestsellers.map( ( { name, sold } ) => ( {
							name,
							n: sold,
						} ) ) }
					/>
				</Box>
			</div>
		</>
	);
}

export function TrafficTab( { report, view } ) {
	const { totals, hours, traits } = report;
	const all = totals.entry;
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
				title={ __( 'Visitors', 'isudev-shop-stats' ) }
				note={ whoNote() }
			>
				<Tiles
					tiles={ [
						[
							__( 'Visitors', 'isudev-shop-stats' ),
							totals.visitor,
							0,
							number,
						],
						[
							__( 'Page views', 'isudev-shop-stats' ),
							totals.page,
							0,
							number,
						],
						[
							__( 'Left after one page', 'isudev-shop-stats' ),
							ratio(
								totals.visitor - totals.deeper,
								totals.visitor
							),
							0,
							( value ) => share( value, 1 ),
						],
						[
							__( 'Average time on a page', 'isudev-shop-stats' ),
							ratio( totals.time, totals.page ),
							0,
							duration,
						],
					] }
				/>
			</Box>
			<SwitchBox
				title={ __( 'Where they come from', 'isudev-shop-stats' ) }
				views={ [
					{
						key: 'sources',
						label: __( 'Sources', 'isudev-shop-stats' ),
						note: __(
							'The first source of the visitor that day. Orders and their value at the moment of ordering, also the ones cancelled later.',
							'isudev-shop-stats'
						),
						content: (
							<SourceTable
								label={ __( 'Source', 'isudev-shop-stats' ) }
								rows={ report.sources }
							/>
						),
					},
					{
						key: 'campaigns',
						label: __( 'Campaigns', 'isudev-shop-stats' ),
						note: __(
							'Links with utm_campaign in the address: newsletters, adverts, posts.',
							'isudev-shop-stats'
						),
						content: (
							<SourceTable
								label={ __( 'Campaign', 'isudev-shop-stats' ) }
								rows={ report.camps }
							/>
						),
					},
					{
						key: 'landings',
						label: __( 'First page', 'isudev-shop-stats' ),
						note: __(
							'The page they entered the shop on.',
							'isudev-shop-stats'
						),
						content: <Bars rows={ report.landings } all={ all } />,
					},
				] }
			/>
			<SwitchBox
				title={ __( 'Pages', 'isudev-shop-stats' ) }
				first={ view }
				views={ [
					{
						key: 'pages',
						label: __( 'By type', 'isudev-shop-stats' ),
						note: __(
							'Fast = the largest picture or text showed up within 2.5 seconds, Google’s limit for a good result. Not every browser measures it.',
							'isudev-shop-stats'
						),
						content: (
							<Table
								rows={ report.types }
								columns={ columns( [
									[
										'name',
										__( 'Page', 'isudev-shop-stats' ),
										named,
									],
									...read,
									[
										'good',
										__( 'Fast', 'isudev-shop-stats' ),
										( { good, measured } ) =>
											share( good, measured ),
									],
								] ) }
							/>
						),
					},
					{
						key: 'contents',
						label: __( 'Articles and pages', 'isudev-shop-stats' ),
						content: (
							<Table
								rows={ report.contents }
								columns={ columns( [
									[
										'name',
										__( 'Title', 'isudev-shop-stats' ),
										named,
									],
									...read,
								] ) }
							/>
						),
					},
					{
						key: 'lost',
						label: __( 'Not found', 'isudev-shop-stats' ),
						note: __(
							'Visitors got an error page here. Redirect the ones that repeat.',
							'isudev-shop-stats'
						),
						content: <Bars rows={ report.lost } />,
					},
				] }
			/>
			<div className="ss-columns">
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
				<SwitchBox
					title={ __( 'Their device', 'isudev-shop-stats' ) }
					views={ [
						[ 'browser', __( 'Browser', 'isudev-shop-stats' ) ],
						[ 'system', __( 'System', 'isudev-shop-stats' ) ],
						[ 'screen', __( 'Screen width', 'isudev-shop-stats' ) ],
						[ 'language', __( 'Language', 'isudev-shop-stats' ) ],
					].map( ( [ key, label ], index ) => ( {
						key,
						label,
						content: (
							<Bars
								rows={
									traits[ index ] ??
									Object.entries( report.language )
										.map( ( [ code, n ] ) => ( {
											name: languageName( code ),
											n,
										} ) )
										.sort( ( a, b ) => b.n - a.n )
								}
								all={ all }
							/>
						),
					} ) ) }
				/>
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
				title={ __( 'Path to an order', 'isudev-shop-stats' ) }
				note={ note }
			>
				<Funnel steps={ funnel } />
			</Box>
			<div className="ss-columns">
				<Box
					title={ __( 'Errors shown', 'isudev-shop-stats' ) }
					note={ __(
						'A field name means that field was empty or wrong. All pages, all visitors.',
						'isudev-shop-stats'
					) }
				>
					<Bars rows={ report.errors } />
				</Box>
				<SwitchBox
					title={ __( 'Checkout fields', 'isudev-shop-stats' ) }
					views={ [
						{
							key: 'fields',
							label: __( 'Used', 'isudev-shop-stats' ),
							note: __(
								'Share of all checkout views in which the field was used.',
								'isudev-shop-stats'
							),
							content: (
								<Bars
									rows={ report.fields }
									all={ totals.checkout }
								/>
							),
						},
						{
							key: 'last',
							label: __(
								'Last before leaving',
								'isudev-shop-stats'
							),
							note: __(
								'Visits that opened the checkout, filled something in and did not order; consent only.',
								'isudev-shop-stats'
							),
							content: (
								<Bars
									rows={ report.last }
									all={ report.last.reduce(
										( sum, { n } ) => sum + n,
										0
									) }
								/>
							),
						},
					] }
				/>
			</div>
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

export function OrdersTab( { report } ) {
	const { total, limit, shipping, payment, coupons, cities, accounts } =
		report.orders;
	const { orders, value: sales } = report.main;
	const table = ( label, list, paid = false ) => (
		<Table
			rows={ paid ? list : list.filter( ( row ) => row.sales ) }
			columns={ columns( [
				[ 'name', label, named ],
				paid
					? [ 'n', __( 'Tried', 'isudev-shop-stats' ) ]
					: [
							'sales',
							__( 'Orders', 'isudev-shop-stats' ),
							( row ) => withShare( row.sales, total.sales ),
						],
				...( paid
					? [
							[
								'sales',
								__( 'Succeeded', 'isudev-shop-stats' ),
								( row ) => withShare( row.sales, row.n ),
							],
						]
					: [] ),
				[
					'value',
					__( 'Average order', 'isudev-shop-stats' ),
					( row ) =>
						row.sales ? money( row.value / row.sales ) : '–',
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
						'Without cancelled, failed and unpaid ones. Refunds are taken off the day of the order. Orders typed in by staff and the accounts and addresses left out in the settings are not here.',
						'isudev-shop-stats'
					) +
					( total.n >= limit
						? ' ' +
							sprintf(
								/* translators: %s: number of orders. */
								__(
									'The tables below cover only the latest %s orders.',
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
							orders,
							0,
							number,
						],
						[ __( 'Sales', 'isudev-shop-stats' ), sales, 0, money ],
						[
							__( 'Average order', 'isudev-shop-stats' ),
							ratio( sales, orders ),
							0,
							money,
						],
						[
							__( 'Pieces per order', 'isudev-shop-stats' ),
							ratio( total.items, total.sales ),
							0,
							( value ) =>
								number( Math.round( 10 * value ) / 10 ),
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
					'All attempts. Few that succeed point at a payment that fails or that people give up.',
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

function ProductTable( { report, view } ) {
	const [ search, setSearch ] = useState( '' );
	const [ show, setShow ] = useState( view || 'all' );
	const [ sort, setSort ] = useState( { key: 'open', up: false } );
	const [ limit, setLimit ] = useState( PRODUCTS_STEP );

	const rows = useMemo( () => {
		const words = search.trim().toLowerCase();

		return report.products
			.filter(
				( { name, open, sold, gone } ) =>
					( ! words || name.toLowerCase().includes( words ) ) &&
					( show === 'all' ||
						( show === 'gone'
							? gone > 0
							: open - gone >= 5 && ! sold ) )
			)
			.sort( ( a, b ) =>
				sort.up
					? a[ sort.key ] - b[ sort.key ]
					: b[ sort.key ] - a[ sort.key ]
			);
	}, [ report, search, show, sort ] );

	const numbers = [
		[ 'open', __( 'Opened', 'isudev-shop-stats' ) ],
		[
			'add',
			__( 'Added to cart', 'isudev-shop-stats' ),
			( { add, open } ) => withShare( add, open ),
		],
		[ 'sold', __( 'Pieces ordered', 'isudev-shop-stats' ) ],
		[ 'gone', __( 'Opened when sold out', 'isudev-shop-stats' ) ],
		[ 'see', __( 'Seen in lists', 'isudev-shop-stats' ) ],
		[
			'pick',
			__( 'Clicked in lists', 'isudev-shop-stats' ),
			( { pick, see } ) => withShare( pick, see ),
		],
		[
			'time',
			__( 'Average time', 'isudev-shop-stats' ),
			( { time, open } ) => ( open ? duration( time ) : '–' ),
		],
	].map( ( [ key, label, render ] ) => {
		const active = sort.key === key;
		const direction = sort.up ? 'ascending' : 'descending';

		return {
			key,
			render: render || ( ( row ) => number( row[ key ] ) ),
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
				'The small percentage is additions per opening and clicks per card seen; a product can also be added from a list.',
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
							__( 'Opened, not ordered', 'isudev-shop-stats' ),
						],
						[
							'gone',
							__( 'Opened when sold out', 'isudev-shop-stats' ),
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

export function ProductsTab( { report, view } ) {
	return (
		<>
			<ProductTable report={ report } view={ view } />
			<div className="ss-columns">
				<SwitchBox
					title={ __( 'What they search for', 'isudev-shop-stats' ) }
					views={ [
						{
							key: 'none',
							label: __( 'Not found', 'isudev-shop-stats' ),
							note: __(
								'What people wanted and did not find.',
								'isudev-shop-stats'
							),
							content: <Bars rows={ report.none } />,
						},
						{
							key: 'found',
							label: __( 'Found', 'isudev-shop-stats' ),
							content: <Bars rows={ report.found } />,
						},
					] }
				/>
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
				title={ __( 'Viewed together', 'isudev-shop-stats' ) }
				note={ __(
					'Products opened in the same visit, at least twice; consent only. Good candidates for upsells.',
					'isudev-shop-stats'
				) }
			>
				<Bars rows={ report.loyalty.pairs.slice( 0, 10 ) } />
			</Box>
		</>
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

function Loyalty( { types, orders, days, visits, sources } ) {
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
		</>
	);
}

export function VisitsTab( { report } ) {
	const [ show, setShow ] = useState( 'all' );
	const [ limit, setLimit ] = useState( VISITS_STEP );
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
				{ visits.slice( 0, limit ).map( ( visit, index ) => (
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
				{ visits.length > limit && (
					<p className="ss-more">
						<Button
							variant="tertiary"
							onClick={ () => setLimit( limit + VISITS_STEP ) }
						>
							{ __( 'Show more', 'isudev-shop-stats' ) }
						</Button>
					</p>
				) }
			</Box>
			<Loyalty { ...report.loyalty } />
		</>
	);
}
