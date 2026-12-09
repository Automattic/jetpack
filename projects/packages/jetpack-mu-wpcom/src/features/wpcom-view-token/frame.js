/*
 * View tokens, the frame side, printed inline. The messages it trades with the app are in README.md.
 */
( function ( config ) {
	// eslint-disable-next-line strict -- Printed inline as a classic script, not a module.
	'use strict';
	const TOKEN_PATTERN = /^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/;

	// Take the token out of the address, so links, copies and history don't hold it. Scripts on the page can still
	// read the first address from performance entries; the token's short life is what bounds that.
	let token = '';
	try {
		const arrived = new URL( location.href );
		token = arrived.searchParams.get( config.param ) || '';
		if ( token ) {
			arrived.searchParams.delete( config.param );
			history.replaceState( history.state, '', arrived.href );
		}
	} catch {
		// Leave the address alone.
	}

	if ( window.parent === window ) {
		return;
	}

	let hostOrigin = null;
	const queue = [];

	const post = message => {
		message.source = 'wpcom-view';
		if ( ! hostOrigin ) {
			queue.push( message );
			return;
		}
		window.parent.postMessage( message, hostOrigin );
	};

	const plainUrl = () => {
		const url = new URL( location.href );
		url.searchParams.delete( config.param );
		return url.href;
	};

	const allowedHosts = Array.isArray( config.allowedHosts ) ? config.allowedHosts : [];
	const isAllowedHost = origin => {
		if ( ! /^https?:\/\/[^/]+$/.test( origin ) ) {
			return false;
		}
		let parsed;
		try {
			parsed = new URL( origin );
		} catch {
			return false;
		}
		return allowedHosts.some( pattern => {
			if ( pattern === "'self'" ) {
				return origin === location.origin;
			}
			if ( pattern === origin ) {
				return true;
			}
			const wildcardPort = pattern.match( /^(http:\/\/(?:localhost|127\.0\.0\.1)):\*$/i );
			if ( wildcardPort ) {
				return (
					parsed.protocol + '//' + parsed.hostname === wildcardPort[ 1 ].toLowerCase() &&
					parsed.port !== ''
				);
			}
			const wildcardHost = pattern.match( /^(https:)\/\/\*\.(.+)$/i );
			if ( wildcardHost ) {
				return (
					parsed.protocol === wildcardHost[ 1 ].toLowerCase() &&
					parsed.port === '' &&
					parsed.hostname.endsWith( '.' + wildcardHost[ 2 ].toLowerCase() )
				);
			}
			return false;
		} );
	};

	const PROTOCOL_VERSION = 1;
	const inspectorConfig =
		config.state === 'valid' &&
		config.inspector &&
		typeof config.inspector.url === 'string' &&
		config.inspector.url &&
		typeof config.inspector.integrity === 'string' &&
		config.inspector.integrity
			? config.inspector
			: null;
	const capabilities = inspectorConfig
		? [ 'navigate', 'reload', 'inspector' ]
		: [ 'navigate', 'reload' ];
	const SCROLL_KEY = 'wpcom-view-scroll:' + location.pathname + location.search;
	let reloadHandler = null;
	let inspectorLoaded = false;
	const inspectorListeners = [];

	let bridgeInstalled = false;
	const ensureInspectorBridge = () => {
		// A closure flag, as an element with id="__wpcomViewBridge" would make the global look installed.
		if ( bridgeInstalled ) {
			return;
		}
		bridgeInstalled = true;
		Object.defineProperty( window, '__wpcomViewBridge', {
			value: Object.freeze( {
				post: payload => post( { type: 'inspector', payload } ),
				onMessage: listener => {
					if ( typeof listener === 'function' ) {
						inspectorListeners.push( listener );
					}
				},
			} ),
		} );
	};

	const loadInspector = () => {
		if ( inspectorLoaded || ! inspectorConfig ) {
			return;
		}
		inspectorLoaded = true;
		ensureInspectorBridge();
		const script = document.createElement( 'script' );
		script.src = inspectorConfig.url;
		script.crossOrigin = 'anonymous';
		script.async = true;
		script.integrity = inspectorConfig.integrity;
		( document.head || document.documentElement ).appendChild( script );
	};

	// On tokenless/invalid frames there is no frame-ancestors CSP, so wait for an allowlisted host's init
	// instead of broadcasting ready to arbitrary framing sites.
	if ( config.state === 'valid' ) {
		window.parent.postMessage(
			{
				source: 'wpcom-view',
				type: 'ready',
				protocolVersion: PROTOCOL_VERSION,
				capabilities,
				state: config.state,
			},
			'*'
		);
	}

	window.addEventListener( 'message', event => {
		// Customer scripts and nested frames can post here too; only the parent is the host.
		if ( event.source !== window.parent ) {
			return;
		}
		const data = event.data;
		if ( ! data || typeof data !== 'object' || data.source !== 'wpcom-view-host' ) {
			return;
		}
		if ( data.type === 'init' ) {
			if ( hostOrigin || ! isAllowedHost( event.origin ) ) {
				return;
			}
			hostOrigin = event.origin;
			queue.splice( 0 ).forEach( post );
			return;
		}
		if ( ! hostOrigin || event.origin !== hostOrigin ) {
			return;
		}
		if (
			data.type === 'renew' &&
			typeof data.token === 'string' &&
			data.token.length <= 512 &&
			TOKEN_PATTERN.test( data.token )
		) {
			token = data.token;
		} else if ( data.type === 'reload' && reloadHandler ) {
			reloadHandler( data.preserveScroll !== false );
		} else if ( data.type === 'load-inspector' ) {
			loadInspector();
		} else if ( data.type === 'inspector' ) {
			inspectorListeners.forEach( listener => {
				try {
					listener( data.payload );
				} catch {
					// Keep bridge resilient to inspector listener errors.
				}
			} );
		}
	} );

	if ( config.state !== 'valid' ) {
		post( { type: 'token-invalid', reason: config.state || 'invalid', url: plainUrl() } );
		return;
	}

	const EXCLUDED_PATH =
		/\/(wp-admin|wp-login\.php|wp-signup\.php|wp-activate\.php|xmlrpc\.php|wp-cron\.php|wp-json)(\/|$)/i;
	const isExcludedUrl = url => {
		try {
			const normalized = decodeURIComponent( url.pathname ).replace( /\/{2,}/g, '/' );
			return EXCLUDED_PATH.test( normalized ) || url.searchParams.has( 'rest_route' );
		} catch {
			return true;
		}
	};

	const withToken = href => {
		const url = new URL( href, location.href );
		if ( token && url.origin === location.origin && ! isExcludedUrl( url ) ) {
			url.searchParams.set( config.param, token );
		}
		return url;
	};

	// Whether a link or form with this target attribute (null when it has none) opens in this frame.
	const opensHere = declared => {
		const base = document.querySelector( 'base[target]' );
		const target = declared !== null ? declared : ( base && base.getAttribute( 'target' ) ) || '';
		return [ '', '_self' ].includes( target.trim().toLowerCase() );
	};

	document.addEventListener(
		'click',
		event => {
			// Modifier-clicks open a tab, where the token would only sign the owner out; they get the plain address.
			if (
				event.defaultPrevented ||
				event.button !== 0 ||
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey ||
				event.altKey
			) {
				return;
			}
			const link = event.target.closest && event.target.closest( 'a[href]' );
			if ( ! link || link.hasAttribute( 'download' ) ) {
				return;
			}
			let url;
			try {
				url = new URL( link.getAttribute( 'href' ), document.baseURI );
			} catch {
				return;
			}
			if ( url.protocol !== 'http:' && url.protocol !== 'https:' ) {
				return;
			}
			// A link that opens a tab or another frame goes to the app, as another site's does.
			const inFrame = opensHere( link.getAttribute( 'target' ) );
			if ( inFrame && url.origin === location.origin && ! isExcludedUrl( url ) ) {
				if ( url.pathname === location.pathname && url.search === location.search && url.hash ) {
					return;
				}
				// Last in line, so the page's own handlers can still cancel; the token never touches the DOM.
				window.addEventListener(
					'click',
					late => {
						if ( late === event && ! event.defaultPrevented ) {
							event.preventDefault();
							location.assign( withToken( url.href ).href );
						}
					},
					{ once: true }
				);
				return;
			}
			event.preventDefault();
			event.stopImmediatePropagation();
			url.searchParams.delete( config.param );
			if ( token && url.href.indexOf( token ) !== -1 ) {
				url.search = ''; // A copy nested in another parameter, such as redirect_to.
				if ( url.hash.indexOf( token ) !== -1 ) {
					url.hash = '';
				}
			}
			post( { type: 'open-link', url: url.href } );
		},
		true
	);

	const addTokenToSubmit = event => {
		if ( event.defaultPrevented || ! token ) {
			return;
		}
		const form = event.target;
		const submitter = event.submitter && event.submitter.hasAttribute ? event.submitter : null;
		// A submitter's attribute wins whenever it's present, even empty, as it does for the browser.
		const effective = name =>
			submitter && submitter.hasAttribute( 'form' + name )
				? submitter.getAttribute( 'form' + name )
				: form.getAttribute( name );
		const submitterAction = submitter ? submitter.getAttribute( 'formaction' ) : null;
		if ( ! opensHere( effective( 'target' ) ) ) {
			return;
		}
		let action;
		try {
			const raw = effective( 'action' );
			action = raw ? new URL( raw, document.baseURI ) : new URL( location.href );
		} catch {
			return;
		}
		if ( action.origin !== location.origin || isExcludedUrl( action ) ) {
			return;
		}
		// An empty or unknown method submits as GET; a dialog form doesn't navigate.
		const declared = ( effective( 'method' ) || '' ).trim().toLowerCase();
		if ( declared === 'dialog' ) {
			return;
		}
		const method = declared === 'post' ? 'post' : 'get';
		if ( method === 'get' ) {
			// GET forms replace the query string, so the token has to be a field.
			if ( form.querySelector( 'input[name="' + config.param + '"]' ) ) {
				return;
			}
			const input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = config.param;
			input.value = token;
			form.appendChild( input );
			setTimeout( () => input.remove(), 0 );
		} else if ( submitterAction !== null ) {
			submitter.setAttribute( 'formaction', withToken( action.href ).href );
			setTimeout( () => submitter.setAttribute( 'formaction', submitterAction ), 0 );
		} else {
			const plain = form.getAttribute( 'action' );
			form.setAttribute( 'action', withToken( action.href ).href );
			setTimeout( () => {
				if ( plain === null ) {
					form.removeAttribute( 'action' );
				} else {
					form.setAttribute( 'action', plain );
				}
			}, 0 );
		}
	};
	document.addEventListener( 'submit', event => {
		// Last in line, as for links, so the page's own submit handlers never see the token.
		window.addEventListener(
			'submit',
			late => {
				if ( late === event ) {
					addTokenToSubmit( event );
				}
			},
			{ once: true }
		);
	} );

	reloadHandler = preserveScroll => {
		if ( preserveScroll ) {
			try {
				sessionStorage.setItem(
					SCROLL_KEY,
					JSON.stringify( { x: window.scrollX, y: window.scrollY } )
				);
			} catch {
				// Storage may be unavailable in restricted frames.
			}
		}
		location.assign( withToken( location.href ).href );
	};

	const restoreScroll = () => {
		try {
			const raw = sessionStorage.getItem( SCROLL_KEY );
			if ( ! raw ) {
				return;
			}
			sessionStorage.removeItem( SCROLL_KEY );
			const saved = JSON.parse( raw );
			if ( saved && typeof saved.x === 'number' && typeof saved.y === 'number' ) {
				requestAnimationFrame( () => window.scrollTo( saved.x, saved.y ) );
			}
		} catch {
			// Ignore storage or JSON errors.
		}
	};

	const reportPage = () => {
		const message = {
			type: 'page',
			protocolVersion: PROTOCOL_VERSION,
			capabilities,
			url: plainUrl(),
			title: document.title,
			state: config.state,
			expires: config.expires,
		};
		if ( config.wp && typeof config.wp === 'object' ) {
			message.wp = config.wp;
		}
		post( message );
	};
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', () => {
			restoreScroll();
			reportPage();
		} );
	} else {
		restoreScroll();
		reportPage();
	}
	window.addEventListener( 'pageshow', event => {
		if ( event.persisted ) {
			reportPage();
		}
	} );
	window.addEventListener( 'popstate', reportPage );
	window.addEventListener( 'hashchange', reportPage );
} )( /* wpcom-view-token-config */ {} );
