/**
 * IsuDev Shop Stats, browser side. Counts what happens on one page view and sends it with one beacon when the page is
 * hidden. Without consent only sums leave the browser and nothing is stored on the device. With analytics consent the
 * cookie `isudev_ss_visit` holds a random visit number for 30 minutes, so the steps of one visit can be linked.
 *
 * Public API: window.isudevShopStats
 * - click( name, value = '', productId = 0 ): count a click the selectors cannot describe
 * - search( term, hits ): live search results; only the last term of a pause is counted
 * - consent( allowed ): for consent banners other than IsuDev Consent and the WP Consent API
 */
( () => {
	const config = window.isudevShopStatsConfig;

	// Staff and automated browsers are not counted.
	if (
		! config ||
		navigator.webdriver ||
		document.getElementById( 'wpadminbar' )
	) {
		return;
	}

	const COOKIE = 'isudev_ss_visit';
	const VISIT_SECONDS = 1800;
	const productId = config.page === 'product' ? config.id : 0;

	let daily = new Map();
	let steps = [];
	let seen = new Set();
	let visit = '';
	let source = '';
	let seconds = 0;
	let lastInput = 0;
	let liveSearch = null;
	let liveTimer;

	const text = ( value ) =>
		String( value ?? '' )
			.replace( /\s+/g, ' ' )
			.trim()
			.slice( 0, 60 );

	const count = ( kind, id = 0, label = '', amount = 1 ) => {
		const key = [ kind, id, label ].join( '|' );
		const row = daily.get( key ) || [ kind, id, label, 0 ];

		row[ 3 ] += amount;
		daily.set( key, row );
	};

	const step = ( kind, id = 0, label = '' ) =>
		visit && steps.push( [ kind, id, label, Date.now() ] );

	// Count once per page view, in the sums and in the visit.
	const once = ( kind, id, label, inVisit = true ) => {
		const key = [ kind, id, label ].join( '|' );

		if ( seen.has( key ) ) {
			return;
		}

		seen.add( key );
		count( kind, id, label );

		if ( inVisit ) {
			step( kind, id, label );
		}
	};

	/* Where the visitor came from ------------------------------------------------------------------------------ */

	const findSource = () => {
		const params = new URLSearchParams( window.location.search );

		if ( params.get( 'utm_source' ) ) {
			return text( params.get( 'utm_source' ) ).toLowerCase();
		}

		if (
			[ 'gclid', 'gbraid', 'wbraid' ].some( ( name ) =>
				params.has( name )
			)
		) {
			return 'google-ads';
		}

		if ( params.has( 'fbclid' ) ) {
			return 'facebook';
		}

		try {
			const host = new URL( document.referrer ).hostname.replace(
				/^(www|m|l|lm)\./,
				''
			);

			return host
				.replace( /^google\..+$/, 'google' )
				.replace( /^(facebook|instagram)\.com$/, '$1' );
		} catch {
			return 'direct';
		}
	};

	// The first page of a visit: not a reload or back button, not from our own page, not the return from a payment.
	const isEntry = () => {
		const type =
			window.performance?.getEntriesByType?.( 'navigation' )[ 0 ]?.type ??
			'navigate';

		return (
			type === 'navigate' &&
			config.page !== 'order' &&
			! document.referrer.startsWith( window.location.origin + '/' )
		);
	};

	/* Consent and the visit cookie ------------------------------------------------------------------------------ */

	const readCookie = () =>
		document.cookie.match(
			/(?:^|; )isudev_ss_visit=([0-9a-f]{16})(?:;|$)/
		)?.[ 1 ] || '';

	const writeCookie = ( value, age ) => {
		const secure = window.location.protocol === 'https:' ? ';Secure' : '';

		document.cookie = `${ COOKIE }=${ value };path=/;max-age=${ age };SameSite=Lax${ secure }`;
	};

	const randomId = () =>
		[ ...window.crypto.getRandomValues( new Uint8Array( 8 ) ) ]
			.map( ( byte ) => byte.toString( 16 ).padStart( 2, '0' ) )
			.join( '' );

	const setConsent = ( allowed ) => {
		if ( ! allowed ) {
			visit = '';
			steps = [];

			if ( readCookie() ) {
				writeCookie( '', 0 );
			}
		} else if ( ! visit ) {
			visit = readCookie() || randomId();
			writeCookie( visit, VISIT_SECONDS );
			step( 'page', config.id, config.page );
		}
	};

	const checkConsent = () => {
		if ( window.isudevConsentApi ) {
			setConsent( window.isudevConsentApi.has( 'analytics' ) );
		} else if ( typeof window.wp_has_consent === 'function' ) {
			setConsent( window.wp_has_consent( 'statistics' ) );
		}
	};

	/* Product cards --------------------------------------------------------------------------------------------- */

	const cardId = ( card ) =>
		Number(
			card.dataset.productId ||
				card.className.match( /(?:^|\s)post-(\d+)(?:\s|$)/ )?.[ 1 ] ||
				card.querySelector( '[data-product_id]' )?.dataset.product_id ||
				0
		);

	const cardPlace = ( card ) =>
		Object.entries( config.places ).find( ( [ selector ] ) =>
			card.closest( selector )
		)?.[ 1 ] || config.page;

	const observed = new WeakSet();
	const timers = new WeakMap();

	// Seen = at least half of the card visible for one second.
	const cards = new window.IntersectionObserver(
		( entries ) =>
			entries.forEach( ( { target, isIntersecting } ) => {
				window.clearTimeout( timers.get( target ) );

				if ( isIntersecting ) {
					timers.set(
						target,
						window.setTimeout( () => {
							cards.unobserve( target );
							once(
								'see',
								cardId( target ),
								cardPlace( target ),
								false
							);
						}, 1000 )
					);
				}
			} ),
		{ threshold: 0.5 }
	);

	/* Messages shown to the visitor ------------------------------------------------------------------------------ */

	// The block checkout writes shipping-city in one place and shipping_city in another.
	const fieldName = ( name ) => text( name ).replaceAll( '-', '_' );

	const errorLabel = ( element ) => {
		const field =
			element.querySelector( '[id^="validate-error-"]' ) || element;

		return field.id?.startsWith( 'validate-error-' )
			? fieldName( field.id.slice( 15 ) )
			: text( element.textContent );
	};

	const scan = () => {
		document.querySelectorAll( config.cards ).forEach( ( card ) => {
			if ( ! observed.has( card ) && cardId( card ) ) {
				observed.add( card );
				cards.observe( card );
			}
		} );

		document.querySelectorAll( config.errors ).forEach( ( element ) => {
			const label = element.getClientRects().length
				? errorLabel( element )
				: '';

			if ( label ) {
				once( 'error', productId, label );
			}
		} );
	};

	/* Clicks and fields ------------------------------------------------------------------------------------------ */

	const watch = ( event ) => {
		config.clicks.forEach( ( [ selector, name, value ] ) => {
			const element =
				( value === 'value' ) === ( event.type === 'change' ) &&
				event.target.closest?.( selector );

			// Switching a filter off is not interest in it.
			if (
				! element ||
				( element.type === 'checkbox' &&
					event.type === 'change' &&
					! element.checked )
			) {
				return;
			}

			const label =
				{ text: element.textContent, value: element.value }[ value ] ||
				'';

			const card = element.closest( config.cards );

			once(
				'click',
				( card && cardId( card ) ) || productId,
				text( label ? `${ name }: ${ text( label ) }` : name )
			);
		} );
	};

	const onClick = ( event ) => {
		const link = event.target.closest?.( 'a[href]' );
		const card = link?.closest( config.cards );

		if ( card && cardId( card ) ) {
			once( 'pick', cardId( card ), cardPlace( card ) );
		}

		// The results page counts this search itself.
		if ( link && /[?&]s=/.test( link.href ) ) {
			liveSearch = null;
		}

		watch( event );
	};

	const onFocus = ( { target } ) => {
		if (
			config.page === 'checkout' &&
			target.matches?.(
				'input:not([type="radio"], [type="checkbox"], [type="submit"], [type="hidden"]), textarea'
			) &&
			target.closest( '.wc-block-checkout, form.woocommerce-checkout' )
		) {
			once( 'field', 0, fieldName( target.id || target.name ) );
		}
	};

	/* Search ----------------------------------------------------------------------------------------------------- */

	const countSearch = ( term, hits ) => {
		const label = text( term ).toLowerCase();

		if ( label ) {
			once( hits > 0 ? 'search' : 'none', 0, label );
		}
	};

	const commitLiveSearch = () => {
		window.clearTimeout( liveTimer );

		if ( liveSearch ) {
			countSearch( ...liveSearch );
			liveSearch = null;
		}
	};

	/* Page view -------------------------------------------------------------------------------------------------- */

	const begin = ( entry ) => {
		daily = new Map();
		steps = [];
		seen = new Set();
		visit = '';
		seconds = 0;
		lastInput = Date.now();
		source = entry ? findSource() : '';

		count( 'page', config.id, config.page );

		if ( entry ) {
			count( 'entry', 0, source );
		}

		checkConsent();

		if ( config.page === 'search' ) {
			countSearch( config.term, config.hits );
		}
	};

	const send = () => {
		// Consent may have been withdrawn in another tab.
		checkConsent();
		commitLiveSearch();

		if ( seconds ) {
			count( 'time', productId, '', seconds );
			seconds = 0;
		}

		if ( ! daily.size && ! steps.length ) {
			return;
		}

		const now = Date.now();
		const body = { d: [ ...daily.values() ] };

		if ( visit ) {
			body.v = visit;
			body.s = source;
			body.h = steps.map( ( [ kind, id, label, at ] ) => [
				kind,
				id,
				label,
				Math.round( ( now - at ) / 1000 ),
			] );
			writeCookie( visit, VISIT_SECONDS );
		}

		navigator.sendBeacon( config.url, JSON.stringify( body ) );
		daily = new Map();
		steps = [];
	};

	const start = () => {
		begin( isEntry() );
		scan();

		let scanning = 0;

		new window.MutationObserver( () => {
			scanning ||= window.setTimeout( () => {
				scanning = 0;
				scan();
			}, 250 );
		} ).observe( document.body, {
			childList: true,
			subtree: true,
			attributes: true,
			attributeFilter: [ 'class', 'hidden' ],
		} );

		document.addEventListener( 'click', onClick, true );
		document.addEventListener( 'change', watch, true );
		document.addEventListener( 'focusin', onFocus );
		document.addEventListener(
			'submit',
			( { target } ) => target.elements?.s && ( liveSearch = null ),
			true
		);

		[ 'pointerdown', 'pointermove', 'keydown', 'scroll' ].forEach(
			( name ) =>
				window.addEventListener(
					name,
					() => ( lastInput = Date.now() ),
					{ passive: true }
				)
		);

		// Time on a product: visible tab, some input in the last 30 seconds.
		if ( productId ) {
			window.setInterval( () => {
				if ( ! document.hidden && Date.now() - lastInput < 30000 ) {
					seconds++;
				}
			}, 1000 );
		}

		document.addEventListener( 'visibilitychange', () => {
			if ( document.hidden ) {
				send();
			} else if ( visit ) {
				writeCookie( visit, VISIT_SECONDS );
			}
		} );
		window.addEventListener( 'pagehide', send );
		window.addEventListener(
			'pageshow',
			( { persisted } ) => persisted && begin( false )
		);

		[ 'isudev-consent:ready', 'isudev-consent:change' ].forEach( ( name ) =>
			window.addEventListener( name, checkConsent )
		);
		document.addEventListener(
			'wp_listen_for_consent_change',
			checkConsent
		);
	};

	window.isudevShopStats = {
		click: ( name, value = '', id = productId ) =>
			once(
				'click',
				id,
				text( value ? `${ name }: ${ text( value ) }` : name )
			),
		search: ( term, hits ) => {
			liveSearch = [ term, hits ];
			window.clearTimeout( liveTimer );
			liveTimer = window.setTimeout( commitLiveSearch, 3000 );
		},
		consent: setConsent,
	};

	// A prerendered page counts only when the visitor really opens it.
	if ( document.prerendering ) {
		document.addEventListener( 'prerenderingchange', start, {
			once: true,
		} );
	} else {
		start();
	}
} )();
