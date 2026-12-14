/**
 * WordPress dependencies
 */
import { Button, Notice, TabPanel } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { addQueryArgs, getQueryArg } from '@wordpress/url';

/**
 * Internal dependencies
 */
import { Choice, Skeleton } from './parts';
import { config, useReport } from './report';
import { SettingsTab } from './settings';
import {
	CheckoutTab,
	ClicksTab,
	FunnelTab,
	OrdersTab,
	PagesTab,
	ProductsTab,
	SearchTab,
	TrafficTab,
	VisitsTab,
} from './tabs';

const tabs = [
	{
		name: 'traffic',
		title: __( 'Traffic', 'isudev-shop-stats' ),
		Tab: TrafficTab,
	},
	{
		name: 'funnel',
		title: __( 'Where they drop off', 'isudev-shop-stats' ),
		Tab: FunnelTab,
	},
	{
		name: 'products',
		title: __( 'Products', 'isudev-shop-stats' ),
		Tab: ProductsTab,
	},
	{
		name: 'pages',
		title: __( 'Pages', 'isudev-shop-stats' ),
		Tab: PagesTab,
	},
	{
		name: 'clicks',
		title: __( 'Clicks', 'isudev-shop-stats' ),
		Tab: ClicksTab,
	},
	{
		name: 'search',
		title: __( 'Search', 'isudev-shop-stats' ),
		Tab: SearchTab,
	},
	{
		name: 'checkout',
		title: __( 'Checkout', 'isudev-shop-stats' ),
		Tab: CheckoutTab,
	},
	{
		name: 'orders',
		title: __( 'Orders', 'isudev-shop-stats' ),
		Tab: OrdersTab,
	},
	{
		name: 'visits',
		title: __( 'Visits', 'isudev-shop-stats' ),
		Tab: VisitsTab,
	},
	config.settings && {
		name: 'settings',
		title: __( 'Settings', 'isudev-shop-stats' ),
		Tab: SettingsTab,
	},
].filter( Boolean );

const wanted = getQueryArg( window.location.href, 'tab' );
const firstTab = tabs.some( ( { name } ) => name === wanted )
	? wanted
	: 'traffic';

export default function App() {
	const [ tab, setTab ] = useState( firstTab );
	const [ days, setDays ] = useState( config.days );
	const [ device, setDevice ] = useState( config.device );
	const { report, error, reload } = useReport( days, device );

	// The address keeps the view: reload, bookmark, send to somebody.
	useEffect( () => {
		window.history.replaceState(
			null,
			'',
			addQueryArgs( window.location.href, {
				tab,
				days,
				device: device || undefined,
			} )
		);
	}, [ tab, days, device ] );

	return (
		<>
			<h1>{ __( 'Shop stats', 'isudev-shop-stats' ) }</h1>
			<div className="ss-filters">
				<Choice
					label={ __( 'Period', 'isudev-shop-stats' ) }
					value={ String( days ) }
					onChange={ ( value ) => setDays( Number( value ) ) }
					options={ config.periods.map( ( count ) => [
						String( count ),
						count === 1
							? __( 'Today', 'isudev-shop-stats' )
							: sprintf(
									/* translators: %d: number of days. */
									__( '%d days', 'isudev-shop-stats' ),
									count
								),
					] ) }
				/>
				<Choice
					label={ __( 'Device', 'isudev-shop-stats' ) }
					value={ device || 'all' }
					onChange={ ( value ) =>
						setDevice( value === 'all' ? '' : value )
					}
					options={ [
						[ 'all', __( 'All devices', 'isudev-shop-stats' ) ],
						[ 'm', __( 'Phone', 'isudev-shop-stats' ) ],
						[ 'd', __( 'Computer', 'isudev-shop-stats' ) ],
					] }
				/>
				<Button
					variant="tertiary"
					__next40pxDefaultSize
					onClick={ reload }
					disabled={ ! report && ! error }
					accessibleWhenDisabled
				>
					{ __( 'Refresh', 'isudev-shop-stats' ) }
				</Button>
				{ report?.since && (
					<span className="ss-note">
						{ sprintf(
							/* translators: %s: date. */
							__( 'Counting since %s.', 'isudev-shop-stats' ),
							report.since
						) }
					</span>
				) }
			</div>
			{ report?.empty && (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'Nothing counted yet. Open the shop in a private window, leave the page and come back here. If nothing shows up, the server may block this address:',
						'isudev-shop-stats'
					) }{ ' ' }
					<code>{ config.collect }</code>
				</Notice>
			) }
			<TabPanel
				className="ss-tabs"
				tabs={ tabs }
				initialTabName={ firstTab }
				onSelect={ setTab }
			>
				{ ( { Tab } ) => (
					<div className="ss-panel" aria-busy={ ! report && ! error }>
						{ error && (
							<Notice
								status="error"
								isDismissible={ false }
								actions={ [
									{
										label: __(
											'Try again',
											'isudev-shop-stats'
										),
										onClick: reload,
									},
								] }
							>
								{ error }
							</Notice>
						) }
						{ ! error &&
							( report ? (
								<Tab report={ report } />
							) : (
								<Skeleton />
							) ) }
					</div>
				) }
			</TabPanel>
		</>
	);
}
