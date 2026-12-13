/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from '@wordpress/element';
import { addQueryArgs } from '@wordpress/url';

export const config = window.isudevShopStatsScreen;

const cache = new Map( [
	[ `${ config.days }|${ config.device }`, config.report ],
] );

/**
 * Report of a period and device. A report seen before comes from memory, so going back to it is instant.
 *
 * @param {number} days   Number of days.
 * @param {string} device '', m or d.
 * @return {{report: ?Object, error: string, reload: Function}} No report and no error = loading.
 */
export function useReport( days, device ) {
	const key = `${ days }|${ device }`;
	const [ , setVersion ] = useState( 0 );
	const [ failed, setFailed ] = useState( {} );
	const report = cache.get( key ) ?? null;
	const error = ! report && failed.key === key ? failed.message : '';

	useEffect( () => {
		if ( report || error ) {
			return undefined;
		}

		const controller = new AbortController();

		apiFetch( {
			path: addQueryArgs( config.path, { days, device } ),
			signal: controller.signal,
		} )
			.then( ( data ) => {
				cache.set( key, data );
				setVersion( ( version ) => version + 1 );
			} )
			.catch( ( reason ) => {
				if ( ! controller.signal.aborted ) {
					setFailed( {
						key,
						message: reason?.message || String( reason ),
					} );
				}
			} );

		return () => controller.abort();
	}, [ key, days, device, report, error ] );

	const reload = () => {
		cache.clear();
		setFailed( {} );
		setVersion( ( version ) => version + 1 );
	};

	return { report, error, reload };
}
