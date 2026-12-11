/*
 * Keep a hidden dashboard's snackbars out of the `core/notices` store every dashboard renders.
 * See "Admin shell" in the README.
 */
import { log } from './debug';

// What a frame's script URL looks like in Chrome, Firefox and Safari stacks: it ends in `:line:column`.
const FRAME_URL = /(?:https?|file):\/\/[^\s()@]+?(?=:\d+:\d+)/g;
// A wp-build package's output directory, from one of its route modules.
const BUILD_DIR = /^(.*\/build\/)routes\//;
// As many as `SnackbarNotices` shows at once.
const MAX_PARKED = 3;
const GLOBAL = 'global';

const withoutQuery = url => url.split( /[?#]/ )[ 0 ];

// What a returning user still needs to see: what failed, what waits to be dismissed, and what they can act on.
const keeps = notice =>
	notice.status === 'error' || !! notice.explicitDismiss || notice.actions?.length > 0;

const sameMessage = ( a, b ) => a.status === b.status && a.content === b.content;

/**
 * The page whose module is innermost on a stack.
 *
 * @param {string}   stack   - An `Error` stack, in any browser's format.
 * @param {Function} ownerOf - Returns the page that owns a script URL, or null.
 * @return {string|null} Page slug, or null when no frame is a page's.
 */
export function ownerOnStack( stack, ownerOf ) {
	for ( const [ url ] of stack.matchAll( FRAME_URL ) ) {
		const owner = ownerOf( url );
		if ( owner ) {
			return owner;
		}
	}
	return null;
}

const captureStack = () => {
	const limit = Error.stackTraceLimit;
	try {
		Error.stackTraceLimit = 100; // V8 keeps 10 frames, fewer than wp.data puts between us and the caller.
		return new Error().stack ?? '';
	} finally {
		Error.stackTraceLimit = limit;
	}
};

/**
 * Take snackbars from hidden dashboards out of the shared notices store.
 *
 * @param {Function} getVisible - Returns the slug of the page on screen.
 * @param {Function} ownerOf    - Returns the page that owns a script URL, or null.
 * @return {object|null} `hide( slug )` and `show( slug )`, or null when the page has no notices store yet.
 */
export function trackNotices( getVisible, ownerOf ) {
	const { data, notices } = globalThis.wp ?? {};
	if ( ! data?.subscribe || ! notices?.store ) {
		return null;
	}
	const actions = data.dispatch( notices.store );
	const removeNotice = actions.removeNotice;
	const snackbars = () =>
		data
			.select( notices.store )
			.getNotices()
			.filter( n => n.type === 'snackbar' );
	const owner = () => ownerOnStack( captureStack(), ownerOf );

	// Notices are kept by reference in the store, so a new object is a new notice.
	const seen = new WeakSet();
	const parked = new Map();
	const parkedOf = slug => parked.get( slug ) ?? [];
	const forget = ( slug, drop ) =>
		parked.set(
			slug,
			parkedOf( slug ).filter( n => ! drop( n ) )
		);
	// The shell ending a notice counts as dismissing it, as the snackbar's own timeout does.
	const end = notice => {
		log( 'notices', `dropped "${ notice.content }"` );
		notice.onDismiss?.();
	};

	let restoring = false;
	const create = ( { status, content, spokenMessage, __unstableHTML, ...options }, speak ) => {
		restoring = true;
		try {
			actions.createNotice( status, content, {
				...options,
				...( __unstableHTML && { __unstableHTML } ),
				speak: speak && !! spokenMessage,
			} );
		} finally {
			restoring = false;
		}
	};

	const park = ( slug, notice ) => {
		removeNotice( notice.id );
		// A notice replaces the one with its ID, as in the store.
		forget( slug, n => n.id === notice.id );
		if ( ! keeps( notice ) ) {
			end( notice );
			return;
		}
		log( 'notices', `kept ${ slug }'s "${ notice.content }" for when it shows again` );
		// A failure that repeats while hidden comes back once, and only the newest few come back.
		const repeats = parkedOf( slug ).filter( n => sameMessage( n, notice ) );
		repeats.forEach( end );
		const next = [ ...parkedOf( slug ).filter( n => ! repeats.includes( n ) ), notice ];
		next.slice( 0, -MAX_PARKED ).forEach( end );
		parked.set( slug, next.slice( -MAX_PARKED ) );
	};

	let last = snackbars();
	last.forEach( n => seen.add( n ) );
	data.subscribe( () => {
		const before = last;
		last = snackbars();
		const fresh = last.filter( n => ! seen.has( n ) );
		fresh.forEach( n => seen.add( n ) );
		if ( ! fresh.length || restoring ) {
			return;
		}
		const visible = getVisible();
		const from = owner() ?? visible;
		if ( from === visible ) {
			// A page's newer notice wins over its parked one with the same ID.
			forget( visible, n => fresh.some( f => f.id === n.id ) );
			return;
		}
		for ( const notice of fresh ) {
			park( from, notice );
			// Reusing an ID replaced the visible page's notice in the store: put it back.
			const replaced = before.find( n => n.id === notice.id && n !== notice );
			if ( replaced ) {
				create( replaced, false );
			}
		}
		last = snackbars();
	}, notices.store );

	// A page removing its own notice reaches it where it is parked, as while its feature check is out.
	const removals = {
		removeNotice: ( id, context = GLOBAL ) => context === GLOBAL && ( n => n.id === id ),
		removeNotices: ( ids, context = GLOBAL ) =>
			context === GLOBAL && ( n => [].concat( ids ).includes( n.id ) ),
		removeAllNotices: ( type = 'default', context = GLOBAL ) =>
			context === GLOBAL && type === 'snackbar' && ( () => true ),
	};
	for ( const [ name, match ] of Object.entries( removals ) ) {
		const original = actions[ name ];
		if ( typeof original !== 'function' ) {
			continue;
		}
		// A read-only action object costs only this, not the whole shell.
		try {
			actions[ name ] = ( ...args ) => {
				const drop = match( ...args );
				const from = drop && owner();
				if ( from ) {
					forget( from, drop );
				}
				return original( ...args );
			};
		} catch ( error ) {
			log( 'notices', `can't follow ${ name } to parked snackbars`, error );
		}
	}

	return {
		// Every snackbar in the store is the visible page's: other pages' were parked as they came.
		hide: slug => snackbars().forEach( n => park( slug, n ) ),
		show: slug => {
			const inStore = new Set( snackbars().map( n => n.id ) );
			const list = parkedOf( slug ).filter( n => ! inStore.has( n.id ) );
			parked.delete( slug );
			list.forEach( n => create( n, true ) );
		},
	};
}

/**
 * Which page owns a script URL: its own route modules, then anything else in its package's build
 * directory, such as widgets it imports later. A module or directory two pages share is neither's.
 *
 * @param {object} members - Members keyed by slug, each with its wp-build `routes`.
 * @param {object} imports - The page's import map: URL by module ID.
 * @return {Function} Returns the page slug for a script URL, or null.
 */
export function moduleOwners( members, imports ) {
	const files = new Map();
	const dirs = new Map();
	const claim = ( map, key, slug ) =>
		map.set( key, map.has( key ) && map.get( key ) !== slug ? null : slug );
	for ( const [ slug, { routes = [] } ] of Object.entries( members ) ) {
		for ( const route of routes ) {
			for ( const id of [ route.route_module, route.content_module ] ) {
				let url;
				try {
					url = id && imports[ id ] && withoutQuery( new URL( imports[ id ], location.href ).href );
				} catch {
					continue;
				}
				if ( url ) {
					claim( files, url, slug );
					const dir = url.match( BUILD_DIR )?.[ 1 ];
					if ( dir ) {
						claim( dirs, dir, slug );
					}
				}
			}
		}
	}
	return url => {
		const key = withoutQuery( url );
		if ( files.has( key ) ) {
			return files.get( key );
		}
		let owner = null;
		let longest = 0;
		for ( const [ dir, slug ] of dirs ) {
			if ( key.startsWith( dir ) && dir.length > longest ) {
				owner = slug;
				longest = dir.length;
			}
		}
		return owner;
	};
}
