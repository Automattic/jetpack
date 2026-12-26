/*
 * Admin shell client: switch between Jetpack wp-build dashboards without a page load.
 * Anything that goes wrong falls back to a normal page load.
 */
import {
	bootFor,
	importMap,
	isolateRouters,
	loadPage,
	notifyRouters,
	prefetchBoot,
	preloadModules,
	routeAt,
	routesLoadedBy,
	trackViewTransitions,
	transitionSettled,
} from './adapter';
import { createApp, whenRendered } from './app';
import { liveAppLimit, mayPrewarm } from './budget';
import { announcePage, menuLabel, pageOf, updateChrome } from './chrome';
import { debugEnabled, log, stopwatch } from './debug';
import { checkFeature, showFeatureOff } from './feature';
import { applyGuestAssets } from './guest-assets';
import { configureHeaders, rememberHeader, removeHeader, showHeader } from './header';
import { removeLoader, showLoader } from './loader';
import { moduleOwners, trackNotices } from './notices';
import { closeDialogsOf, closeOverlayAround, showOverlaysOf, trackOverlays } from './overlays';

const CONFIG_ID = 'wp-script-module-data-@automattic/jetpack-admin-shell';
const RENDER_TIMEOUT = 15000;
// A kept-mounted app shown again after this long is `stale` in its page-shown, so it refetches.
const STALE_AFTER = 5 * 60 * 1000;
const INIT_TIMEOUT = 15000;
// How long the pointer rests on a menu link before its dashboard's code downloads, so a sweep down the menu doesn't.
const HOVER_DELAY = 100;

const readConfig = () => {
	try {
		return JSON.parse( document.getElementById( CONFIG_ID )?.textContent ?? 'null' );
	} catch {
		return null;
	}
};

const emit = ( type, detail ) => {
	log( 'shell', `event jetpack-admin-shell:${ type }`, detail );
	window.dispatchEvent( new CustomEvent( `jetpack-admin-shell:${ type }`, { detail } ) );
};

// Ask a member whether it can be opened at another route: the contract is in the README.
const mayLeave = ( page, url ) => {
	const proceed = window.dispatchEvent(
		new CustomEvent( 'jetpack-admin-shell:before-leave', {
			detail: { page, url },
			cancelable: true,
		} )
	);
	log( 'shell', `before-leave ${ page }: ${ proceed ? 'go on' : 'stay' }`, url );
	return proceed;
};

// Query and hash, order-insensitive: two URLs with the same route open the same view.
const routeOf = href => {
	const url = new URL( href, location.href );
	url.searchParams.sort();
	return url.search + url.hash;
};

const start = ( {
	host,
	members,
	guestAssetsUrl,
	headerStorageKey,
	maxLiveApps,
	featureUrl,
	featureOff,
	printed,
} ) => {
	const hostEl = document.getElementById( members[ host ].mountId );
	if ( ! hostEl ) {
		return;
	}
	// The title the host page was printed with, filters included.
	members[ host ].adminTitle = document.title;
	configureHeaders( headerStorageKey, members );
	trackViewTransitions();
	/*
	 * Stand in for a page until it renders: the loader, and the header it declares for the view its bare
	 * menu link opens, or else just its title. Returns what takes both down.
	 */
	const showStandIn = ( slug, el, url ) => {
		const { header, defaultPath, title } = members[ slug ];
		const removeLoaderOf = showLoader( slug, el, menuLabel( slug ) ?? title );
		if ( header === false ) {
			log( 'header', `${ slug } opts out of the stand-in header` );
			return removeLoaderOf;
		}
		const path = new URL( url, location.href ).searchParams.get( 'p' ) ?? '/';
		const landing = [ '/', defaultPath ].includes( path );
		const heading = header?.title ?? menuLabel( slug ) ?? title;
		const removeHeaderOf = showHeader( slug, el, heading, landing ? header : null );
		return () => {
			removeLoaderOf();
			removeHeaderOf();
		};
	};
	const removeStandInOf = slug => {
		removeLoader( slug );
		removeHeader( slug );
	};

	log(
		'shell',
		`started on ${ host }; members: ${ Object.keys( members ).join( ', ' ) }`,
		members
	);
	let visible = host;
	const apps = new Map();
	// Where each page was left, so its menu link reopens it there, and how far it was scrolled.
	const lastUrl = { [ host ]: location.href };
	const scrollOf = {};
	const hiddenAt = {};
	const gate = isolateRouters(
		() => visible,
		() => {
			if ( pageOf( location.href ) === visible ) {
				lastUrl[ visible ] = location.href;
			}
		}
	);

	const isMemberUrl = href => {
		const url = new URL( href, location.href );
		return (
			url.origin === location.origin &&
			url.pathname === location.pathname &&
			Object.hasOwn( members, pageOf( url ) ?? '' )
		);
	};

	// Pages built from one package share an init module; run each once.
	const ranInit = new Set( members[ host ].initModules );
	// The Jetpack config a guest's init set, for another page built from its package.
	const configOfInit = new Map();
	const guestConfigs = new Set();
	// The page's own config is the newest one no guest set: the host's init sets it on DOMContentLoaded.
	let pageConfig;
	const pageConfigNow = () => {
		if ( ! guestConfigs.has( globalThis.jetpackConfig ) ) {
			pageConfig = globalThis.jetpackConfig;
		}
		return pageConfig;
	};
	/*
	 * One guest's init and route-module imports at a time: an init sets globals such as
	 * `window.jetpackConfig` that its route modules read when they are evaluated.
	 */
	let booting = Promise.resolve();
	const oneAtATime = task => {
		const run = booting.then( task ).finally( () => {
			globalThis.jetpackConfig = pageConfigNow();
		} );
		booting = run.catch( () => {} );
		return run;
	};
	// The config each guest's init set; none means the page's current one.
	const configOf = {};
	const imported = new Set();
	// Route modules keep the Jetpack config they are evaluated with: each gets its own page's.
	const evaluateAs = async ( slug, ids ) => {
		// Read first, to keep a config the host's init set since the last guest finished.
		const current = pageConfigNow();
		globalThis.jetpackConfig = configOf[ slug ] ?? current;
		const modules = await Promise.all( ids.map( id => import( /* webpackIgnore: true */ id ) ) );
		ids.forEach( id => imported.add( id ) );
		return modules;
	};
	// What a booted guest's router imports when it first reaches a route.
	const routeModuleLoader = slug => async id => {
		if ( imported.has( id ) ) {
			return import( /* webpackIgnore: true */ id );
		}
		log( 'switch', `${ slug }: importing ${ id } on first use` );
		// Downloaded outside the queue, so a prewarm another guest has queued doesn't hold up the visible one.
		await preloadModules( [ id ] );
		const [ module ] = await oneAtATime( () => evaluateAs( slug, [ id ] ) );
		return module;
	};
	const warm = {};
	const liveLimit = liveAppLimit( maxLiveApps );
	// Past the limit, opening another dashboard loads the page, which frees every hidden one.
	const hasRoomFor = slug =>
		apps.has( slug ) ||
		Object.hasOwn( warm, slug ) ||
		new Set( [ ...apps.keys(), ...Object.keys( warm ) ] ).size < liveLimit;
	// A page load drops the hidden apps too, edits and all; the visible one has its own beforeunload.
	const mayUnload = url =>
		[ ...apps.keys() ].every( slug => slug === visible || mayLeave( slug, url ) );
	// The code the route `url` opens needs, downloaded but not run.
	const download = ( slug, url ) => {
		prefetchBoot().catch( () => {} ); // Download in parallel; bootFor() reports a failure.
		const path = new URL( url, location.href ).searchParams.get( 'p' ) ?? '/';
		const route = routeAt( members[ slug ].routes, path );
		const modules = [ route?.route_module, route?.content_module ].filter( Boolean );
		// Downloaded before this guest takes the queue, which then holds it only to evaluate them.
		const preloaded = preloadModules( [ ...members[ slug ].initModules, ...modules ] );
		return { path, modules, preloaded };
	};
	const downloaded = new Set();
	/*
	 * A hover downloads code only: building the page data can call WordPress.com, so it waits for the
	 * switch, as does running the code, which reads that data.
	 */
	const downloadOnHover = ( slug, url ) => {
		const key = `${ slug } ${ url }`;
		if ( Object.hasOwn( warm, slug ) || downloaded.has( key ) ) {
			return;
		}
		downloaded.add( key );
		log( 'prewarm', `${ slug }: downloading its code (menu hover)`, url );
		download( slug, url );
	};
	/*
	 * Everything short of mounting, for the route `url` opens: a mounted router would start reading
	 * the visible page's URL. Other routes load when the app first reaches them.
	 */
	const prewarm = ( slug, url ) => {
		if ( warm[ slug ] ) {
			return warm[ slug ];
		}
		const total = stopwatch();
		log( 'prewarm', `${ slug }: start`, url );
		const { path, modules, preloaded } = download( slug, url );
		warm[ slug ] = ( async () => {
			let step = stopwatch();
			const added = await applyGuestAssets( guestAssetsUrl, slug, printed );
			await preloaded;
			log( 'prewarm', `${ slug }: page data fetched and applied in ${ step() }`, added );
			return oneAtATime( async () => {
				let guestConfig;
				for ( const id of members[ slug ].initModules ) {
					if ( ranInit.has( id ) ) {
						guestConfig = configOfInit.get( id ) ?? guestConfig;
					} else {
						step = stopwatch();
						// Not bundled: wp-build's modules resolve through the page's import map at runtime.
						const initModule = await import( /* webpackIgnore: true */ id );
						const configBefore = ( globalThis.jetpackConfig = pageConfigNow() );
						let running;
						try {
							running = initModule.init?.();
						} catch ( error ) {
							running = Promise.reject( error );
						}
						// Members set it before their first await; a later change may be the host's own init.
						const ownConfig = globalThis.jetpackConfig;
						if ( ownConfig !== configBefore ) {
							guestConfigs.add( ownConfig );
						}
						/*
						 * Bounded, so a hung init can't hold up every guest queued behind it. A timed-out init
						 * may still finish later and set its globals; it runs again on the next attempt.
						 */
						let timer;
						await Promise.race( [
							running,
							new Promise( ( resolve, reject ) => {
								timer = setTimeout(
									() => reject( new Error( `Admin shell: ${ id } timed out` ) ),
									INIT_TIMEOUT
								);
							} ),
						] ).finally( () => clearTimeout( timer ) );
						// Only once it succeeded, so a failed init runs again on the next attempt.
						ranInit.add( id );
						if ( ownConfig !== configBefore ) {
							configOfInit.set( id, ownConfig );
							guestConfig = ownConfig;
						}
						log( 'prewarm', `${ slug }: ran ${ id } in ${ step() }` );
					}
				}
				const boot = await bootFor( slug );
				step = stopwatch();
				configOf[ slug ] = guestConfig;
				await evaluateAs( slug, modules );
				log(
					'prewarm',
					`${ slug }: imported ${ modules.length } modules for ${ path } in ${ step() }`,
					modules
				);
				log( 'prewarm', `${ slug }: ready to boot, ${ total() } in all` );
				return boot;
			} );
		} )().catch( error => {
			log( 'prewarm', `${ slug }: failed after ${ total() }`, error );
			delete warm[ slug ];
			throw error;
		} );
		return warm[ slug ];
	};

	// Panels standing in for pages whose feature is off, by page.
	const offPanels = new Map();
	const onScreen = slug => visible === slug && ! offPanels.has( slug );
	// Each page's newest feature check, and the pages it last said are off.
	const checks = {};
	const knownOff = new Set();
	const recheckFeature = slug => {
		const check = (
			members[ slug ].gate && featureUrl
				? checkFeature( featureUrl, slug, members[ slug ].gate, members[ slug ].gateNonce )
				: Promise.resolve( { on: true, card: '' } )
		).then( result => {
			if ( checks[ slug ] === check ) {
				knownOff[ result.on ? 'delete' : 'add' ]( slug );
			}
			return result;
		} );
		checks[ slug ] = check;
	};
	// The newest check's answer, so an older one that comes back late can't overrule it.
	const featureOf = async slug => {
		let check, result;
		do {
			check = checks[ slug ];
			result = await check;
		} while ( check !== checks[ slug ] );
		return result;
	};
	// Places the panel only: the switch that opened the page moves focus and announces it.
	const showOff = ( slug, card ) => {
		if ( offPanels.has( slug ) ) {
			return;
		}
		apps.get( slug )?.place( false );
		removeStandInOf( slug );
		offPanels.set(
			slug,
			showFeatureOff( {
				after: [ ...apps.values() ].at( -1 )?.el ?? hostEl,
				slug,
				title: menuLabel( slug ) ?? members[ slug ].title,
				gate: members[ slug ].gate,
				gateNonce: members[ slug ].gateNonce,
				url: featureUrl,
				strings: featureOff,
				card,
			} )
		);
		if ( visible === slug ) {
			document.title = offTitleOf( slug );
		}
	};
	// The tab title while the panel is up: its heading, where admin titles put the page's name.
	const offTitleOf = slug => {
		const heading = offPanels.get( slug )?.querySelector( 'h1' )?.textContent.trim();
		if ( ! heading ) {
			return members[ slug ].adminTitle ?? '';
		}
		const tabTitle = featureOff.tabTitle ?? '';
		// An `admin_title` filter can drop the page's name, and the placeholder with it.
		return tabTitle.includes( '{{name}}' )
			? tabTitle.replace( '{{name}}', () => heading )
			: heading;
	};
	const hideOff = slug => {
		offPanels.get( slug )?.remove();
		offPanels.delete( slug );
	};

	// Once an app's first route is on screen.
	const markReady = app => {
		app.to( 'ready' );
		app.place( onScreen( app.slug ) );
		rememberHeader( app.slug, app.el );
		// Tab bars and actions often render just after the heading.
		setTimeout( () => onScreen( app.slug ) && rememberHeader( app.slug, app.el ), 1000 );
	};

	// Registered and given its stand-in header at once, so a second visit finds it while the check is out.
	const bootGuest = async ( slug, url ) => {
		// Not a div: the host page's critical CSS hides every `#wpbody-content > div` but its own app.
		const el = document.createElement( 'section' );
		el.id = members[ slug ].mountId;
		el.className = hostEl.className;
		[ ...apps.values() ].at( -1 ).el.after( el );
		const app = createApp( slug, el );
		apps.set( slug, app );
		const discard = () => {
			apps.delete( slug );
			el.remove();
		};
		showStandIn( slug, el, url );

		try {
			// After the check, so a page whose feature is off downloads nothing.
			if ( ! ( await featureOf( slug ) ).on ) {
				log( 'switch', `${ slug }: its feature is off, not booting it` );
				removeStandInOf( slug );
				discard();
				return;
			}
			const waited = stopwatch();
			const boot = await prewarm( slug, url );
			log( 'switch', `${ slug }: waited ${ waited() } for prewarm` );
			if ( visible !== slug ) {
				// Left before it could boot; it boots on the next visit, at that visit's URL.
				log( 'switch', `${ slug }: left before it booted` );
				removeStandInOf( slug );
				discard();
				return;
			}
			gate.mount( slug );
			const render = stopwatch();
			log( 'switch', `${ slug }: initSinglePage into #${ el.id }` );
			boot.initSinglePage( {
				mountId: el.id,
				routes: routesLoadedBy( members[ slug ].routes, routeModuleLoader( slug ) ),
			} );
			await whenRendered( el, RENDER_TIMEOUT );
			log( 'switch', `${ slug }: first route rendered ${ render() } after boot` );
		} catch ( error ) {
			discard();
			throw error;
		} finally {
			removeStandInOf( slug );
			gate.mounted( slug );
		}
		markReady( app );
	};

	let noticesOf = null;
	const moduleOwner = moduleOwners( members, importMap() );
	// A page that isn't loaded here can't have made anything.
	const ownerOf = url => {
		const slug = moduleOwner( url );
		return apps.has( slug ) ? slug : null;
	};
	// Started late if the page had no notices store yet: a guest's assets can bring it.
	const trackedNotices = () => ( noticesOf ??= trackNotices( () => visible, ownerOf ) );
	let switches = 0;
	const show = async ( url, { push, via } ) => {
		const slug = pageOf( url );
		const previous = visible;
		if ( slug === previous ) {
			log( 'switch', `${ via }: already on ${ slug }, only the URL changes` );
			if ( push ) {
				if ( routeOf( url ) !== routeOf( location.href ) && ! mayLeave( slug, url ) ) {
					return;
				}
				gate.pushUrl( url );
			}
			notifyRouters();
			return;
		}

		// A booted app opened at another route unmounts the view it was left on, edits and all.
		let retargets =
			apps.has( slug ) && !! lastUrl[ slug ] && routeOf( url ) !== routeOf( lastUrl[ slug ] );
		// Hiding the visible app keeps its edits, so only a retarget asks.
		if ( retargets && ! mayLeave( slug, url ) ) {
			if ( push ) {
				return;
			}
			// Back/Forward can't be called off: reopen the app where it was left, in this same entry.
			url = lastUrl[ slug ];
			gate.replaceUrl( url );
			retargets = false;
		}

		const thisSwitch = ++switches;
		const elapsed = stopwatch();
		log( 'switch', `${ via }: ${ previous } → ${ slug }`, url );
		if ( apps.get( previous )?.state === 'visible' ) {
			rememberHeader( previous, apps.get( previous ).el );
			scrollOf[ previous ] = window.scrollY;
		}
		// Hide the outgoing app before the URL changes, so its router never sees the new URL.
		visible = slug;
		// Back/Forward wrote nothing, so onWrite never saw where this app now is.
		if ( ! push ) {
			lastUrl[ slug ] = url;
		}
		if ( apps.get( previous )?.state === 'loading' ) {
			removeStandInOf( previous );
		}
		apps.get( previous )?.place( false );
		// The panel never showed the page, so taking it down doesn't hide the page either.
		const leavesPanel = offPanels.has( previous );
		hideOff( previous );
		// Asked on every visit: the feature may have been switched off since the menu was drawn.
		recheckFeature( slug );
		// Kept until a page-shown reports it, so a show another switch overtakes doesn't reset it.
		hiddenAt[ previous ] ??= Date.now();
		const dialogsClosed = closeDialogsOf( previous );
		showOverlaysOf( slug );
		trackedNotices()?.hide( previous );
		if ( ! leavesPanel ) {
			emit( 'page-hidden', {
				page: previous,
				previous: null,
				next: slug,
				firstShow: false,
				url: location.href,
			} );
		}
		if ( push ) {
			gate.pushUrl( url );
		}
		updateChrome( slug, members );

		try {
			const app = apps.get( slug );
			if ( app ) {
				log( 'switch', `${ slug } is already booted, showing it` );
				app.place( true );
				// Not the host's: one that never rendered stays `loading`, and nothing would take it down.
				if ( app.state === 'loading' && slug !== host ) {
					showStandIn( slug, app.el, url );
				}
				window.scrollTo( 0, scrollOf[ slug ] ?? 0 );
				// On Back/Forward the browser's own popstate reaches the app; a second one would re-navigate.
				if ( push ) {
					notifyRouters();
				}
			} else {
				log( 'switch', `${ slug } has not booted yet` );
				window.scrollTo( 0, 0 );
				await bootGuest( slug, url );
			}
			// A booted page shows at once, as it usually is still on; swapped for the panel if not.
			const checked = featureOf( slug ).then( ( { on, card } ) => {
				if ( ! on && visible === slug ) {
					showOff( slug, card );
				}
			} );
			// Awaited below, where a failure falls back to a page load; until then it isn't unhandled.
			checked.catch( () => {} );
			// Focus and speech inside a closing modal's `aria-hidden` would go unheard.
			await dialogsClosed;
			// A later switch, even back to this page, takes over its focus and announcement.
			const isCurrent = () => thisSwitch === switches;
			// Not held for the check, unless the last one said off: if it says off, focus moves on to the panel.
			let announced = false;
			if (
				isCurrent() &&
				onScreen( slug ) &&
				! knownOff.has( slug ) &&
				apps.get( slug )?.state === 'visible'
			) {
				apps.get( slug ).focusHeading();
				announcePage( members[ slug ].adminTitle );
				announced = true;
			}
			// eslint-disable-next-line @wordpress/no-global-active-element -- The shell owns the whole document.
			const focusedBefore = document.activeElement;
			await checked;
			const current = isCurrent();
			if ( current && offPanels.has( slug ) ) {
				const heading = offPanels.get( slug ).querySelector( 'h1' );
				// eslint-disable-next-line @wordpress/no-global-active-element -- The shell owns the whole document.
				const at = document.activeElement;
				// Not away from the admin menu or admin bar if the user went there during the wait above.
				if ( at === focusedBefore || ! at?.closest?.( '#adminmenu, #wpadminbar' ) ) {
					heading?.focus( { preventScroll: true } );
				}
				// If the page's title was already spoken, say only what replaced it.
				announcePage( ( announced && heading?.textContent.trim() ) || offTitleOf( slug ) );
			} else if ( current && apps.get( slug )?.state === 'visible' ) {
				log(
					'switch',
					`${ slug } on screen ${ elapsed() } after the switch started`,
					location.search
				);
				if ( ! announced ) {
					apps.get( slug ).focusHeading();
					announcePage( members[ slug ].adminTitle );
				}
				// Not before: the check may put the turned-off panel up instead.
				trackedNotices()?.show( slug );
				const hiddenFor = app ? Math.max( 0, Date.now() - ( hiddenAt[ slug ] ?? Date.now() ) ) : 0;
				delete hiddenAt[ slug ];
				emit( 'page-shown', {
					page: slug,
					previous,
					firstShow: ! app,
					// The member's router saw the new route and recorded the view itself.
					routeChanged: !! app && retargets,
					hiddenFor,
					stale: hiddenFor >= STALE_AFTER,
					url: location.href,
				} );
			} else if ( onScreen( slug ) && apps.get( slug )?.state === 'visible' ) {
				// The user left and came back while this switch was booting the page: the later one found it loading.
				trackedNotices()?.show( slug );
			}
		} catch ( error ) {
			// eslint-disable-next-line no-console -- Shown when a switch falls back to a page load.
			console.error( 'Admin shell: falling back to a page load.', error );
			// The user may have moved on to another page while this one failed to boot.
			if ( visible === slug ) {
				log( 'switch', `${ slug }: falling back to a page load` );
				// Replace: the shell has already pushed this URL. Only its query and hash come from the link.
				const target = new URL( location.pathname, location.origin );
				const { search, hash } = new URL( url, location.href );
				Object.assign( target, { search, hash } );
				location.replace( target.href );
			}
		}
	};

	// A bare menu link reopens its page where it was left, or else at the page's default path.
	const destinationOf = href => {
		const url = new URL( href, location.href );
		const slug = pageOf( url );
		const bare = [ ...url.searchParams.keys() ].length === 1 && ! url.hash;
		if ( bare && slug !== visible && lastUrl[ slug ] ) {
			return lastUrl[ slug ];
		}
		if ( ! url.searchParams.has( 'p' ) && members[ slug ].defaultPath ) {
			url.searchParams.set( 'p', members[ slug ].defaultPath );
		}
		return url.href;
	};

	const navigate = ( href, via ) => show( destinationOf( href ), { push: true, via } );

	// Not gated: the shell itself must hear Back/Forward across pages.
	gate.listen( 'popstate', event => {
		// Back/Forward inside the visible app writes nothing, so record where it now is.
		if ( event.isTrusted && pageOf( location.href ) === visible ) {
			lastUrl[ visible ] = location.href;
		}
		if ( event.isTrusted && isMemberUrl( location.href ) && pageOf( location.href ) !== visible ) {
			const mounting = gate.isMounting();
			if ( mounting || ! hasRoomFor( pageOf( location.href ) ) ) {
				const target = location.href;
				// Keep the visible app on its own URL, and its routers and guards out of a navigation they don't own.
				gate.replaceUrl( lastUrl[ visible ] );
				event.stopImmediatePropagation();
				// Back/Forward can't be called off, so staying keeps the visible app.
				if ( mounting || mayUnload( target ) ) {
					loadPage( target, { replace: true } );
				}
				return;
			}
			show( location.href, { push: false, via: 'back/forward' } );
		}
	} );

	// Bubble phase: an app that handles a link itself (preventDefault) keeps it.
	document.addEventListener( 'click', event => {
		const a = event.target.closest?.( 'a[href]' );
		if (
			! a ||
			( a.target && a.target !== '_self' ) ||
			a.hasAttribute( 'download' ) ||
			event.defaultPrevented ||
			event.button !== 0 ||
			event.metaKey ||
			event.ctrlKey ||
			event.shiftKey ||
			event.altKey ||
			! isMemberUrl( a.href )
		) {
			return;
		}
		// In-app links within the visible member belong to its router.
		const inMenu = !! a.closest( '#adminmenu' );
		if ( pageOf( a.href ) === visible && ! inMenu ) {
			return;
		}
		// While an app mounts, routers set up now are tagged as its; a page load can't mix them up.
		if ( gate.isMounting() ) {
			log( 'switch', 'an app is still mounting: letting the link load the page' );
			return;
		}
		if ( ! hasRoomFor( pageOf( a.href ) ) ) {
			if ( mayUnload( a.href ) ) {
				log( 'switch', `${ liveLimit } dashboards are live: letting the link load the page` );
			} else {
				event.preventDefault();
			}
			return;
		}
		event.preventDefault();
		closeOverlayAround( a )
			.then( closed => closed && transitionSettled() )
			.then( () =>
				// Another switch may have taken the last slot while the overlay closed.
				hasRoomFor( pageOf( a.href ) )
					? navigate( a.href, inMenu ? 'menu click' : 'link click' )
					: mayUnload( a.href ) && loadPage( a.href )
			);
	} );

	const menu = document.getElementById( 'adminmenu' );
	let hovered = null;
	let hoverTimer;
	menu?.addEventListener( 'pointerover', event => {
		const a = event.target.closest?.( 'a[href]' ) ?? null;
		if ( a === hovered ) {
			return;
		}
		clearTimeout( hoverTimer );
		hovered = a;
		const slug = a && isMemberUrl( a.href ) ? pageOf( a.href ) : null;
		if ( ! slug ) {
			return;
		}
		hoverTimer = setTimeout( () => {
			// A hover isn't a visit, so it checks no feature, only skips one a visit found off.
			if ( ! apps.has( slug ) && ! knownOff.has( slug ) && hasRoomFor( slug ) && mayPrewarm() ) {
				downloadOnHover( slug, destinationOf( a.href ) );
			}
		}, HOVER_DELAY );
	} );
	menu?.addEventListener( 'pointerout', event => {
		if ( hovered && ! hovered.contains( event.relatedTarget ) ) {
			clearTimeout( hoverTimer );
			hovered = null;
		}
	} );

	// The host boots on DOMContentLoaded, after this module runs, so its routers are tagged too.
	trackOverlays( () => visible );
	trackedNotices();
	const hostApp = createApp( host, hostEl );
	apps.set( host, hostApp );
	const removeHostStandIn = showStandIn( host, hostEl, location.href );
	// The page load already said its feature is off, and sent the card with the config.
	if ( members[ host ].featureOn === false ) {
		hiddenAt[ host ] = Date.now();
		knownOff.add( host );
		showOff( host, members[ host ].featureCard ?? '' );
	}
	gate.mount( host );
	log( 'host', `${ host } boots from the page load` );
	whenRendered( hostEl, 30000 )
		.then( () => {
			log( 'host', `${ host } rendered its first route` );
			removeHostStandIn();
			markReady( hostApp );
			if ( onScreen( host ) ) {
				// The user may have left and come back before it rendered.
				trackedNotices()?.show( host );
				emit( 'page-shown', {
					page: host,
					previous: null,
					firstShow: true,
					routeChanged: false,
					hiddenFor: 0,
					stale: false,
					url: location.href,
				} );
			}
		} )
		.catch( error => {
			removeHostStandIn();
			log( 'host', `${ host } did not render`, error );
		} )
		.finally( () => gate.mounted( host ) );

	if ( debugEnabled ) {
		window.jetpackAdminShell = {
			apps,
			members,
			liveLimit,
			get visible() {
				return visible;
			},
		};
		log( 'shell', 'inspect it with window.jetpackAdminShell' );
	}
};

const config = readConfig();
if ( config?.members?.[ config.host ] ) {
	start( config );
} else {
	log( 'shell', 'no config on this page, staying off', config );
}
