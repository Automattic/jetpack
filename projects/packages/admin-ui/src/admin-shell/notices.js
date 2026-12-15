/*
 * Keep a hidden dashboard's snackbars out of the `core/notices` store every dashboard renders.
 * See "Admin shell" in the README.
 */
import { log } from './debug';

// What a frame's script URL looks like in Chrome, Firefox and Safari stacks: it ends in `:line:column`.
const FRAME_URL = /(?:https?|file):\/\/[^\s()@]+?(?=:\d+:\d+)/g;
// As many as `SnackbarNotices` shows at once.
const MAX_PARKED = 3;
const GLOBAL = 'global';

const withoutQuery = url => url.split( /[?#]/ )[ 0 ];

// What a returning user still needs to see: what failed, what waits to be dismissed, and what they can act on.
const keeps = notice =>
	notice.status === 'error' || !! notice.explicitDismiss || notice.actions?.length > 0;

// Never one with actions: each Undo undoes something else.
const repeats = ( a, b ) =>
	a.status === b.status && a.content === b.content && ! a.actions?.length && ! b.actions?.length;

/**
 * The one page whose modules are on a stack.
 *
 * @param {string}   stack   - An `Error` stack, in any browser's format.
 * @param {Function} ownerOf - Returns the page that owns a script URL, or null.
 * @return {string|null} Page slug, or null when no frame is a page's, or they are several pages'.
 */
export function ownerOnStack( stack, ownerOf ) {
	const owners = new Set(
		[ ...stack.matchAll( FRAME_URL ) ].map( ( [ url ] ) => ownerOf( url ) ).filter( Boolean )
	);
	return owners.size === 1 ? [ ...owners ][ 0 ] : null;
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
	// The page that made each snackbar, when that is certain.
	const madeBy = new WeakMap();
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
		try {
			notice.onDismiss?.();
		} catch ( error ) {
			// eslint-disable-next-line no-console -- A page's broken callback must not stop the switch.
			console.error( 'Admin shell: a snackbar’s onDismiss failed.', error );
		}
	};

	let restoring = null;
	const create = ( notice, speak ) => {
		const { status, content, spokenMessage, __unstableHTML, ...options } = notice;
		restoring = notice;
		try {
			actions.createNotice( status, content, {
				...options,
				...( __unstableHTML && { __unstableHTML } ),
				speak: speak && !! spokenMessage,
			} );
		} finally {
			restoring = null;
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
		// A failure that repeats while hidden comes back once.
		const ended = parkedOf( slug ).filter( n => repeats( n, notice ) );
		const list = [ ...parkedOf( slug ).filter( n => ! ended.includes( n ) ), notice ];
		while ( list.length > MAX_PARKED ) {
			// The oldest goes first, but no error while there is anything else.
			const oldest = list.findIndex( n => n.status !== 'error' );
			ended.push( ...list.splice( Math.max( oldest, 0 ), 1 ) );
		}
		parked.set( slug, list );
		ended.forEach( end );
	};

	let last = snackbars();
	last.forEach( n => seen.add( n ) );
	data.subscribe( () => {
		const before = last;
		last = snackbars();
		const fresh = last.filter( n => ! seen.has( n ) );
		fresh.forEach( n => seen.add( n ) );
		if ( restoring ) {
			fresh.forEach( n => madeBy.set( n, madeBy.get( restoring ) ) );
			return;
		}
		if ( ! fresh.length ) {
			return;
		}
		const visible = getVisible();
		const maker = owner();
		fresh.forEach( n => madeBy.set( n, maker ) );
		const from = maker ?? visible;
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

	/*
	 * A page's removals reach its parked snackbars, and a hidden page's leave the ones another page made.
	 * One nobody is known to have made can still be removed by anyone.
	 */
	const removals = {
		removeNotice: ( id, context = GLOBAL ) => context === GLOBAL && ( n => n.id === id ),
		removeNotices: ( ids, context = GLOBAL ) =>
			context === GLOBAL && ( n => [].concat( ids ).includes( n.id ) ),
		removeAllNotices: ( type = 'default', context = GLOBAL ) =>
			context === GLOBAL && type === 'snackbar' && ( () => true ),
	};
	const removeNotices = actions.removeNotices;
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
				if ( ! from ) {
					return original( ...args );
				}
				forget( from, drop );
				const matched = snackbars().filter( drop );
				const others = matched.filter( n => ( madeBy.get( n ) ?? from ) !== from );
				if ( from === getVisible() || ! others.length ) {
					return original( ...args );
				}
				const spared = others.map( n => n.id );
				const ids = name === 'removeNotices' ? [].concat( args[ 0 ] ) : matched.map( n => n.id );
				return removeNotices( ids.filter( id => ! spared.includes( id ) ) );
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
 * Which page owns a script URL: one of its route modules, or of the modules it adds to its import map,
 * such as the widgets it hosts, whichever package built them. A module of two pages is neither's.
 *
 * @param {object} members - Members keyed by slug, each with its wp-build `routes` and its own `modules`.
 * @param {object} imports - The page's import map: URL by module ID.
 * @return {Function} Returns the page slug for a script URL, or null.
 */
export function moduleOwners( members, imports ) {
	const owners = new Map();
	for ( const [ slug, { routes = [], modules = [] } ] of Object.entries( members ) ) {
		const ids = routes.flatMap( route => [ route.route_module, route.content_module ] );
		for ( const id of [ ...ids, ...modules ] ) {
			let url;
			try {
				url = id && imports[ id ] && withoutQuery( new URL( imports[ id ], location.href ).href );
			} catch {
				continue;
			}
			if ( url ) {
				owners.set( url, owners.has( url ) && owners.get( url ) !== slug ? null : slug );
			}
		}
	}
	return url => owners.get( withoutQuery( url ) ) ?? null;
}
