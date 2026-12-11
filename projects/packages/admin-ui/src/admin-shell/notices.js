/*
 * Every dashboard renders the snackbars of the one `core/notices` store, so a message from one
 * shows on whichever is on screen. A hidden dashboard's snackbars are taken out of the store, and
 * its errors and messages that wait to be dismissed come back when it shows again.
 */
import { log } from './debug';

// What a frame's script URL looks like in Chrome, Firefox and Safari stacks: it ends in `:line:column`.
const FRAME_URL = /(?:https?|file):\/\/[^\s()@]+?(?=:\d+:\d+)/g;

const withoutQuery = url => url.split( /[?#]/ )[ 0 ];

// What a returning user still needs to see: what failed, and what waits to be dismissed.
const keeps = notice => notice.status === 'error' || !! notice.explicitDismiss;

/**
 * Take snackbars from hidden dashboards out of the shared notices store.
 *
 * @param {Function}            getVisible - Returns the slug of the page on screen.
 * @param {Map<string, string>} owners     - Page slug by the URL of a module only that page runs.
 * @return {object|null} `hide( slug )` and `show( slug )`, or null when the page has no notices store.
 */
export function trackNotices( getVisible, owners ) {
	const { data, notices } = globalThis.wp ?? {};
	if ( ! data?.subscribe || ! notices?.store ) {
		return null;
	}
	const select = () => data.select( notices.store );
	const dispatch = () => data.dispatch( notices.store );
	const snackbars = () =>
		select()
			.getNotices()
			.filter( n => n.type === 'snackbar' );

	// Notices are kept by reference in the store, so a new object is a new notice.
	const seen = new WeakSet();
	const parked = new Map();

	// The page whose module made the change being dispatched: its frames are on the stack.
	const ownerOnStack = () => {
		const limit = Error.stackTraceLimit;
		Error.stackTraceLimit = 100; // V8 keeps 10 frames, fewer than wp.data puts between us and the caller.
		const { stack = '' } = new Error();
		Error.stackTraceLimit = limit;
		for ( const [ url ] of stack.matchAll( FRAME_URL ) ) {
			const owner = owners.get( withoutQuery( url ) );
			if ( owner ) {
				return owner;
			}
		}
		return null;
	};

	const park = ( slug, notice ) => {
		dispatch().removeNotice( notice.id );
		if ( ! keeps( notice ) ) {
			log( 'notices', `dropped ${ slug }'s "${ notice.content }"` );
			return;
		}
		log( 'notices', `kept ${ slug }'s "${ notice.content }" for when it shows again` );
		const list = ( parked.get( slug ) ?? [] ).filter( n => n.id !== notice.id );
		parked.set( slug, [ ...list, notice ] );
	};

	let restoring = false;
	data.subscribe( () => {
		const fresh = snackbars().filter( n => ! seen.has( n ) );
		fresh.forEach( n => seen.add( n ) );
		if ( ! fresh.length || restoring ) {
			return;
		}
		const owner = ownerOnStack();
		if ( owner && owner !== getVisible() ) {
			fresh.forEach( n => park( owner, n ) );
		}
	}, notices.store );
	snackbars().forEach( n => seen.add( n ) );

	return {
		// Every snackbar in the store is the visible page's: other pages' were parked as they came.
		hide: slug => snackbars().forEach( n => park( slug, n ) ),
		show: slug => {
			const list = parked.get( slug ) ?? [];
			parked.delete( slug );
			restoring = true;
			try {
				list.forEach( ( { status, content, spokenMessage, __unstableHTML, ...options } ) =>
					dispatch().createNotice( status, content, {
						...options,
						...( __unstableHTML && { __unstableHTML } ),
						speak: !! spokenMessage,
					} )
				);
			} finally {
				restoring = false;
			}
		},
	};
}

/**
 * Which page owns each module URL: a module two pages run belongs to neither.
 *
 * @param {object}   members - Members keyed by slug, each with its wp-build `routes`.
 * @param {Function} urlOf   - Resolves a module ID to its URL, or undefined.
 * @return {Map<string, string>} Page slug by module URL.
 */
export function moduleOwners( members, urlOf ) {
	const owners = new Map();
	const shared = new Set();
	for ( const [ slug, { routes = [] } ] of Object.entries( members ) ) {
		for ( const route of routes ) {
			for ( const id of [ route.route_module, route.content_module ] ) {
				const url = id && urlOf( id );
				if ( ! url ) {
					continue;
				}
				const key = withoutQuery( new URL( url, location.href ).href );
				if ( owners.has( key ) && owners.get( key ) !== slug ) {
					shared.add( key );
				}
				owners.set( key, slug );
			}
		}
	}
	shared.forEach( key => owners.delete( key ) );
	return owners;
}
