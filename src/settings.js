/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	Notice,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { Box } from './parts';
import { config } from './report';

const lines = ( value ) =>
	value
		.split( /[\s,;]+/ )
		.map( ( line ) => line.trim() )
		.filter( Boolean );

export function SettingsTab() {
	const { saved, roles: allRoles, ip, path } = config.settings;
	const [ roles, setRoles ] = useState( saved.roles );
	const [ ips, setIps ] = useState( saved.ips.join( '\n' ) );
	const [ visitors, setVisitors ] = useState( saved.visitors );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	const save = () => {
		setBusy( true );
		setNotice( null );

		apiFetch( {
			path,
			method: 'POST',
			data: { roles, ips: lines( ips ), visitors },
		} )
			.then( ( data ) => {
				// The tab is built anew when the visitor comes back to it.
				config.settings.saved = data;
				config.everyone = data.visitors;
				setIps( data.ips.join( '\n' ) );
				setNotice( {
					status: 'success',
					text: __(
						'Saved. The change applies from now on; press Refresh to recount the orders too.',
						'isudev-shop-stats'
					),
				} );
			} )
			.catch( ( reason ) =>
				setNotice( {
					status: 'error',
					text: reason?.message || String( reason ),
				} )
			)
			.finally( () => setBusy( false ) );
	};

	return (
		<>
			<Box
				title={ __( 'Who is not counted', 'isudev-shop-stats' ) }
				note={ __(
					'Visits, clicks and orders of these people stay out of the statistics.',
					'isudev-shop-stats'
				) }
			>
				<fieldset className="ss-roles">
					<legend>
						{ __(
							'Logged-in accounts with the role',
							'isudev-shop-stats'
						) }
					</legend>
					{ Object.entries( allRoles ).map( ( [ role, name ] ) => (
						<CheckboxControl
							key={ role }
							label={ name }
							checked={ roles.includes( role ) }
							onChange={ ( checked ) =>
								setRoles(
									checked
										? [ ...roles, role ]
										: roles.filter(
												( other ) => other !== role
											)
								)
							}
							__nextHasNoMarginBottom
						/>
					) ) }
				</fieldset>
				<TextareaControl
					label={ __( 'IP addresses', 'isudev-shop-stats' ) }
					help={ __(
						'One per line, also when nobody is logged in. Ranges work too: 203.0.113.0/24. Home and mobile addresses change from time to time.',
						'isudev-shop-stats'
					) }
					value={ ips }
					onChange={ setIps }
					rows={ 5 }
					className="ss-ips"
					__nextHasNoMarginBottom
				/>
				{ ip && ! lines( ips ).includes( ip ) && (
					<Button
						variant="secondary"
						__next40pxDefaultSize
						onClick={ () =>
							setIps( [ ...lines( ips ), ip ].join( '\n' ) )
						}
					>
						{ sprintf(
							/* translators: %s: IP address. */
							__( 'Add my address: %s', 'isudev-shop-stats' ),
							ip
						) }
					</Button>
				) }
			</Box>
			<Box title={ __( 'Without cookies', 'isudev-shop-stats' ) }>
				<ToggleControl
					label={ __(
						'Count every visitor once a day',
						'isudev-shop-stats'
					) }
					help={ __(
						'The IP address and browser name become a code with a random key. The address is not stored; the code and the key are deleted when the day ends. Describe it in the privacy policy. Switched off, only visitors with consent to analytics are in “Visitors”, “Path to an order” and the sources.',
						'isudev-shop-stats'
					) }
					checked={ visitors }
					onChange={ setVisitors }
					__nextHasNoMarginBottom
				/>
			</Box>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.text }
				</Notice>
			) }
			<p>
				<Button
					variant="primary"
					__next40pxDefaultSize
					isBusy={ busy }
					disabled={ busy }
					accessibleWhenDisabled
					onClick={ save }
				>
					{ __( 'Save', 'isudev-shop-stats' ) }
				</Button>
			</p>
		</>
	);
}
