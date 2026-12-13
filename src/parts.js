/**
 * WordPress dependencies
 */
import {
	Card,
	CardBody,
	CardHeader,
	__experimentalHeading as Heading, // eslint-disable-line @wordpress/no-unsafe-wp-apis
	__experimentalToggleGroupControl as ToggleGroupControl, // eslint-disable-line @wordpress/no-unsafe-wp-apis
	__experimentalToggleGroupControlOption as ToggleGroupControlOption, // eslint-disable-line @wordpress/no-unsafe-wp-apis
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const locale = document.documentElement.lang || undefined;
const whole = new Intl.NumberFormat( locale );
const percent = new Intl.NumberFormat( locale, {
	style: 'percent',
	maximumFractionDigits: 1,
} );

export const number = ( value ) => whole.format( value );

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
 * Table. The first column names the row.
 *
 * @param {Object} props
 * @param {Array}  props.columns Columns { key, label (node), sorted (aria-sort), render( row ) }.
 * @param {Array}  props.rows    Rows.
 */
export function Table( { columns, rows } ) {
	if ( ! rows.length ) {
		return <Empty />;
	}

	const [ first, ...rest ] = columns;

	return (
		<div className="ss-scroll">
			<table className="ss-table">
				<thead>
					<tr>
						{ columns.map( ( { key, label, sorted } ) => (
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
