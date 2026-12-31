/**
 * IsuDev Shop Stats, browser side. Counts what happens on one page view and sends it with one beacon when the page is
 * hidden. Without consent only sums leave the browser and nothing is stored on the device. With analytics consent the
 * cookie `isudev_ss_visit` holds a random visit number for 30 minutes, so the steps of one visit can be linked, and
 * `isudev_ss_visitor` a random visitor number for as long as visits are kept, so a visitor who comes back is known.
 *
 * Public API: window.isudevShopStats
 * - click( name, value = '', productId = 0 ): count a click the selectors cannot describe
 * - search( term, hits ): live search results; only the last term of a pause is counted
 * - consent( allowed ): for consent banners other than IsuDev Consent and the WP Consent API
 */
( () => {
	const config = window.isudevShopStatsConfig;

	// Automated browsers are not counted. Staff do not get the configuration.
	if ( ! config || navigator.webdriver ) {
		return;
	}

	const VISIT = 'isudev_ss_visit';
	const VISITOR = 'isudev_ss_visitor';
	const VISIT_SECONDS = 1800;
	const VISITOR_SECONDS = config.days * 86400;
	const productId = config.page === 'product' ? config.id : 0;

	let daily = new Map();
	let steps = [];
	let seen = new Set();
	let visit = '';
	let visitor = '';
	let source = '';
	let campaign = '';
	let painted = 0;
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
			const name = text( params.get( 'utm_source' ) ).toLowerCase();

			// Meta's adverts write the short names.
			return { fb: 'facebook', ig: 'instagram' }[ name ] || name;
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

	const readCookie = ( name ) =>
		document.cookie.match(
			new RegExp( `(?:^|; )${ name }=([0-9a-f]{16})(?:;|$)` )
		)?.[ 1 ] || '';

	const writeCookie = ( name, value, age ) => {
		const secure = window.location.protocol === 'https:' ? ';Secure' : '';

		document.cookie = `${ name }=${ value };path=/;max-age=${ age };SameSite=Lax${ secure }`;
	};

	const keepCookies = () => {
		writeCookie( VISIT, visit, VISIT_SECONDS );
		writeCookie( VISITOR, visitor, VISITOR_SECONDS );
	};

	const randomId = () =>
		[ ...window.crypto.getRandomValues( new Uint8Array( 8 ) ) ]
			.map( ( byte ) => byte.toString( 16 ).padStart( 2, '0' ) )
			.join( '' );

	const setConsent = ( allowed ) => {
		if ( ! allowed ) {
			visit = '';
			visitor = '';
			steps = [];

			[ VISIT, VISITOR ].forEach(
				( name ) => readCookie( name ) && writeCookie( name, '', 0 )
			);
		} else if ( ! visit ) {
			visit = readCookie( VISIT ) || randomId();
			visitor = readCookie( VISITOR ) || randomId();
			keepCookies();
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

		if ( field.id?.startsWith( 'validate-error-' ) ) {
			return fieldName( field.id.slice( 15 ) );
		}

		// The classic checkout names the field in data-id; a login or coupon error has none.
		return /^(billing|shipping|account|order)_/.test( element.dataset.id )
			? fieldName( element.dataset.id )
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
			if ( ! element.getClientRects().length ) {
				return;
			}

			// One message may list several errors.
			const list = [ ...element.querySelectorAll( 'li' ) ];

			( list.length ? list : [ element ] ).forEach( ( one ) => {
				const label = errorLabel( one );

				if ( label ) {
					once( 'error', productId, label );
				}
			} );
		} );
	};

	/* Clicks and fields ------------------------------------------------------------------------------------------ */

	const watch = ( event ) => {
		let counted = false;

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

			counted = true;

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

		return counted;
	};

	// Any other link or button. Links by address and not by text, which may greet a customer by name. Not on pages
	// that show the customer's own data.
	const countTap = ( target ) => {
		const element = target.closest?.(
			'a[href], button, summary, [role="button"]'
		);

		if (
			! element ||
			[ 'account', 'checkout', 'order' ].includes( config.page )
		) {
			return;
		}

		let name =
			text( element.getAttribute( 'aria-label' ) ) ||
			text( element.textContent );

		if ( element.href ) {
			const { protocol, origin, host, pathname, hash } = element;

			if ( protocol === 'tel:' || protocol === 'mailto:' ) {
				name = protocol;
			} else if ( origin !== window.location.origin ) {
				name = host;
			} else {
				name =
					pathname === window.location.pathname && hash
						? hash
						: pathname;
			}
		}

		const area =
			[ 'main', 'footer', 'header, nav' ].find( ( selector ) =>
				element.closest( selector )
			) || 'main';

		if ( name ) {
			once( 'tap', 0, text( `${ area.split( ',' )[ 0 ] }: ${ name }` ) );
		}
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

		if ( ! watch( event ) && ! ( card && cardId( card ) ) ) {
			countTap( event.target );
		}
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

	/* Scrolling and speed ---------------------------------------------------------------------------------------- */

	// Quarters of the page the visitor got to. Products are too many to keep one by one.
	const countScroll = () => {
		const { scrollHeight } = document.documentElement;
		const part = ( window.scrollY + window.innerHeight ) / scrollHeight;

		[ 25, 50, 75, 100 ].forEach( ( mark ) => {
			// The last pixels are hard to reach on a phone.
			if ( part >= Math.min( mark, 97 ) / 100 ) {
				once(
					'scroll',
					productId ? 0 : config.id,
					`${ config.page }:${ mark }`,
					false
				);
			}
		} );
	};

	// Largest Contentful Paint, in the three grades Google uses.
	const countSpeed = () => {
		const grade =
			( painted <= 2500 && 'good' ) ||
			( painted <= 4000 && 'fair' ) ||
			'poor';

		count( 'speed', 0, `${ config.page }:${ grade }` );
		painted = -1;
	};

	const watchSpeed = () => {
		try {
			new window.PerformanceObserver( ( list ) => {
				const start =
					window.performance.getEntriesByType( 'navigation' )[ 0 ]
						?.activationStart || 0;

				if ( painted >= 0 ) {
					painted = Math.max(
						1,
						list.getEntries().at( -1 ).startTime - start
					);
				}
			} ).observe( { type: 'largest-contentful-paint', buffered: true } );
		} catch {
			// The browser does not measure it.
		}
	};

	const screenSize = () => {
		const sizes = [ 360, 390, 430, 768, 1024, 1440, 1920 ];
		const next = sizes.findIndex( ( size ) => window.innerWidth < size );

		if ( next === 0 ) {
			return '< 360';
		}

		return next < 0
			? '≥ 1920'
			: `${ sizes[ next - 1 ] }–${ sizes[ next ] - 1 }`;
	};

	/* Page view -------------------------------------------------------------------------------------------------- */

	const begin = ( entry ) => {
		daily = new Map();
		steps = [];
		seen = new Set();
		visit = '';
		seconds = 0;
		lastInput = Date.now();
		source = '';
		campaign = '';

		count( 'page', config.id, config.page );

		if ( entry ) {
			source = findSource();
			campaign = text(
				new URLSearchParams( window.location.search ).get(
					'utm_campaign'
				)
			).toLowerCase();
			count( 'entry', 0, source );
			count( 'landing', config.id, config.page );
			count( 'screen', 0, screenSize() );
		}

		if ( config.gone ) {
			count( 'gone', config.id );
		}

		if ( config.page === 'lost' ) {
			count( 'lost', 0, text( window.location.pathname ) );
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

		countScroll();

		if ( painted > 0 ) {
			countSpeed();
		}

		if ( seconds ) {
			count( 'time', config.id, config.page, seconds );
			seconds = 0;
		}

		if ( ! daily.size && ! steps.length ) {
			return;
		}

		const now = Date.now();
		const body = { d: [ ...daily.values() ], s: source, c: campaign };

		if ( visit ) {
			body.v = visit;
			body.u = visitor;
			body.h = steps.map( ( [ kind, id, label, at ] ) => [
				kind,
				id,
				label,
				Math.round( ( now - at ) / 1000 ),
			] );
			keepCookies();
		}

		navigator.sendBeacon( config.url, JSON.stringify( body ) );
		daily = new Map();
		steps = [];
	};

	const start = () => {
		begin( isEntry() );
		scan();
		watchSpeed();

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

		let scrolling = 0;

		window.addEventListener(
			'scroll',
			() => {
				scrolling ||= window.setTimeout( () => {
					scrolling = 0;
					countScroll();
				}, 250 );
			},
			{ passive: true }
		);

		// Time on the page: visible tab, some input in the last 30 seconds.
		window.setInterval( () => {
			if ( ! document.hidden && Date.now() - lastInput < 30000 ) {
				seconds++;
			}
		}, 1000 );

		document.addEventListener( 'visibilitychange', () => {
			if ( document.hidden ) {
				send();
			} else if ( visit ) {
				keepCookies();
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
