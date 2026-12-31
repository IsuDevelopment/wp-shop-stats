/**
 * WordPress dependencies
 */
import {
	Card,
	CardBody,
	CardHeader,
	Tooltip,
	__experimentalHeading as Heading, // eslint-disable-line @wordpress/no-unsafe-wp-apis
	__experimentalToggleGroupControl as ToggleGroupControl, // eslint-disable-line @wordpress/no-unsafe-wp-apis
	__experimentalToggleGroupControlOption as ToggleGroupControlOption, // eslint-disable-line @wordpress/no-unsafe-wp-apis
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { config } from './report';

const locale = document.documentElement.lang || undefined;
const whole = new Intl.NumberFormat( locale );
const percent = new Intl.NumberFormat( locale, {
	style: 'percent',
	maximumFractionDigits: 1,
} );

export const number = ( value ) => whole.format( value );

const currency = new Intl.NumberFormat( locale, {
	style: 'currency',
	currency: config.currency,
} );

export const money = ( value ) => currency.format( value );

// Seconds as 4:05.
export const duration = ( seconds ) =>
	`${ Math.floor( seconds / 60 ) }:${ String(
		Math.round( seconds ) % 60
	).padStart( 2, '0' ) }`;

const languages = new Intl.DisplayNames( locale, { type: 'language' } );

export const languageName = ( code ) =>
	/^[a-z]{2}$/.test( code )
		? languages.of( code )
		: __( 'Unknown', 'isudev-shop-stats' );

export const share = ( part, all ) =>
	all > 0 ? percent.format( part / all ) : '–';

export function Box( { title, note, actions, children } ) {
	return (
		<Card className="ss-box" size="small">
			<CardHeader>
				<div>
					<Heading level={ 2 } size={ 15 }>
						{ title }
					</Heading>
					{ note && <p className="ss-note">{ note }</p> }
				</div>
				{ actions }
			</CardHeader>
			<CardBody>{ children }</CardBody>
		</Card>
	);
}

/**
 * A card with a few views of one subject, one at a time.
 *
 * @param {Object} props
 * @param {string} props.title Title.
 * @param {string} props.first Key of the view to begin with; the first one when it is not here.
 * @param {Array}  props.views Views { key, label, note, content }.
 */
export function SwitchBox( { title, first, views } ) {
	const [ key, setKey ] = useState( first );
	const view = views.find( ( one ) => one.key === key ) || views[ 0 ];

	return (
		<Box title={ title } note={ view.note }>
			<div className="ss-toolbar">
				<Choice
					label={ title }
					value={ view.key }
					onChange={ setKey }
					options={ views.map( ( one ) => [ one.key, one.label ] ) }
				/>
			</div>
			{ view.content }
		</Box>
	);
}

// Part of a whole as a number; nothing to divide by = null, shown as a dash.
export const ratio = ( part, all ) => ( all > 0 ? part / all : null );

const signed = new Intl.NumberFormat( locale, {
	style: 'percent',
	maximumFractionDigits: 0,
	signDisplay: 'exceptZero',
} );

// Today is not over, so a percentage against the whole of yesterday would always look like a loss.
// The same for a share: “+2%” next to “2.9%” reads as points.
function Change( { now, before, format, days, plain } ) {
	if ( ! before || now === null ) {
		return null;
	}

	const value = format( before );
	const was =
		days === 1
			? sprintf(
					/* translators: %s: value of yesterday. */
					__( 'yesterday %s', 'isudev-shop-stats' ),
					value
				)
			: sprintf(
					/* translators: %s: value in the period before. */
					__( 'was %s', 'isudev-shop-stats' ),
					value
				);
	const change = Math.round( ( 100 * ( now - before ) ) / before ) / 100;
	const direction = change > 0 ? 'is-up' : 'is-down';

	return (
		<dd className="ss-change">
			{ days > 1 && ! plain && (
				<b className={ change ? direction : undefined }>
					{ signed.format( change ) }
				</b>
			) }
			<span>{ was }</span>
		</dd>
	);
}

/**
 * A few main numbers.
 *
 * @param {Object} props
 * @param {Array}  props.tiles Lines [name, value or null, value before or 0, format( value ), true = no percentage of change].
 * @param {number} props.days  Length of the period, when there is something to compare with.
 */
export const Tiles = ( { tiles, days } ) => (
	<dl className="ss-tiles">
		{ tiles.map( ( [ name, value, before, format, plain ] ) => (
			<div key={ name }>
				<dt>{ name }</dt>
				<dd>{ value === null ? '–' : format( value ) }</dd>
				<Change
					now={ value }
					before={ before }
					format={ format }
					days={ days }
					plain={ plain }
				/>
			</div>
		) ) }
	</dl>
);

/**
 * One measure of the days; a long period by weeks, because 365 bars cannot be told apart.
 *
 * @param {Array}  days    Rows of the report.
 * @param {string} measure Key of the measure.
 * @return {Array} Rows { name, n } for Columns.
 */
export function byWeek( days, measure ) {
	if ( days.length <= 90 ) {
		return days.map( ( day ) => ( { name: day.name, n: day[ measure ] } ) );
	}

	const rows = [];

	// From the end, so only the oldest week may be shorter.
	for ( let end = days.length; end > 0; end -= 7 ) {
		const week = days.slice( Math.max( 0, end - 7 ), end );

		rows.unshift( {
			name: [ ...new Set( [ week[ 0 ].name, week.at( -1 ).name ] ) ].join(
				' – '
			),
			n: week.reduce( ( sum, day ) => sum + day[ measure ], 0 ),
		} );
	}

	return rows;
}

export const Empty = ( { children } ) => (
	<p className="ss-empty">
		{ children || __( 'No data in this period yet.', 'isudev-shop-stats' ) }
	</p>
);

/**
 * One choice of a few, the same control as in the block editor.
 *
 * @param {Object}   props
 * @param {string}   props.label    Name of the group for screen readers.
 * @param {string}   props.value    Chosen value.
 * @param {Array}    props.options  Pairs [value, label].
 * @param {Function} props.onChange Gets the new value.
 */
export function Choice( { label, value, options, onChange } ) {
	return (
		<ToggleGroupControl
			className="ss-choice"
			label={ label }
			hideLabelFromVision
			value={ value }
			onChange={ onChange }
			isAdaptiveWidth
			__next40pxDefaultSize
			__nextHasNoMarginBottom
		>
			{ options.map( ( [ key, text ] ) => (
				<ToggleGroupControlOption
					key={ key }
					value={ key }
					label={ text }
				/>
			) ) }
		</ToggleGroupControl>
	);
}

export function Bar( { name, n, max, all } ) {
	return (
		<>
			<span className="ss-bar-name">{ name }</span>
			<span className="ss-bar-value">
				{ number( n ) }
				{ all !== undefined && <small>{ share( n, all ) }</small> }
			</span>
			<span className="ss-bar" aria-hidden="true">
				<i style={ { width: `${ max ? ( 100 * n ) / max : 0 }%` } } />
			</span>
		</>
	);
}

/**
 * Names with bars, the longest is the largest number.
 *
 * @param {Object} props
 * @param {Array}  props.rows Rows { name, n }, largest first.
 * @param {number} props.all  Show the share of this whole.
 */
export function Bars( { rows, all } ) {
	if ( ! rows.length ) {
		return <Empty />;
	}

	return (
		<ul className="ss-bars">
			{ rows.map( ( row, index ) => (
				<li key={ index }>
					<Bar { ...row } max={ rows[ 0 ].n } all={ all } />
				</li>
			) ) }
		</ul>
	);
}

/**
 * Upright bars of one measure over time. The value shows on hover and on keyboard focus.
 *
 * @param {Object}   props
 * @param {string}   props.label  What the bars show, for screen readers.
 * @param {Array}    props.rows   Rows { name, n } in time order.
 * @param {Function} props.format Formats a value.
 */
export function Columns( { label, rows, format = number } ) {
	const max = Math.max( ...rows.map( ( { n } ) => n ) );

	if ( ! max ) {
		return <Empty />;
	}

	const last = rows.length - 1;

	return (
		<figure className="ss-columns-chart">
			<figcaption>{ format( max ) }</figcaption>
			<ul aria-label={ label }>
				{ rows.map( ( { name, n } ) => (
					<Tooltip
						key={ name }
						text={ `${ name }: ${ format( n ) }` }
						delay={ 0 }
					>
						<li
							tabIndex={ 0 }
							aria-label={ `${ name }: ${ format( n ) }` }
						>
							<i
								style={ { height: `${ ( 100 * n ) / max }%` } }
							/>
						</li>
					</Tooltip>
				) ) }
			</ul>
			<p aria-hidden="true">
				<span>{ rows[ 0 ].name }</span>
				{ last > 0 && <span>{ rows[ last ].name }</span> }
			</p>
		</figure>
	);
}

/**
 * Column definitions of a table from short lines.
 *
 * @param {Array} list Lines [key, label, render( row ) or nothing for a plain number].
 * @return {Array} Columns for Table.
 */
export const columns = ( list ) =>
	list.map( ( [ key, label, render ] ) => ( {
		key,
		label,
		render: render || ( ( row ) => number( row[ key ] ) ),
	} ) );

/**
 * Table. The first column names the row.
 *
 * @param {Object} props
 * @param {Array}  props.columns Columns { key, label (node), sorted (aria-sort), render( row ) }.
 * @param {Array}  props.rows    Rows.
 */
export function Table( { columns: list, rows } ) {
	if ( ! rows.length ) {
		return <Empty />;
	}

	const [ first, ...rest ] = list;

	return (
		<div className="ss-scroll">
			<table className="ss-table">
				<thead>
					<tr>
						{ list.map( ( { key, label, sorted } ) => (
							<th key={ key } scope="col" aria-sort={ sorted }>
								{ label }
							</th>
						) ) }
					</tr>
				</thead>
				<tbody>
					{ rows.map( ( row, index ) => (
						<tr key={ row.id ?? index }>
							<th scope="row">{ first.render( row ) }</th>
							{ rest.map( ( { key, render } ) => (
								<td key={ key }>{ render( row ) }</td>
							) ) }
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

// The same markup as in includes/screen.php, so the switch from PHP to the app is not seen.
export const Skeleton = () => (
	<div className="ss-skeleton" aria-hidden="true">
		{ [ 3, 9 ].map( ( lines ) => (
			<div key={ lines }>
				{ Array.from( { length: lines }, ( _, index ) => (
					<i key={ index } />
				) ) }
			</div>
		) ) }
	</div>
);
