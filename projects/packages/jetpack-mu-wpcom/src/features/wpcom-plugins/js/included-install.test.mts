import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
	POLL_INTERVAL,
	bindIncludedInstall,
	installIncluded,
	type Deps,
} from './included-install.ts';

const strings = {
	installing: 'Installing…',
	transferring: 'Setting up',
	error: 'Generic error',
	reload: 'Reload later',
	transferFailed: 'Transfer failed',
	transferSlow: 'Transfer slow',
};

const ATOMIC_TAB_URL = 'https://example.org/wp-admin/plugin-install.php?tab=wpcom-marketplace';
// Where a finished transfer leads: the tab, told which product to wait for.
const RESUME_URL = `${ ATOMIC_TAB_URL }&wpcom-marketplace-installing=woocommerce-bookings`;

type Request = { path: string; method?: string };

/**
 * Dependencies on a fake clock, which only moves when the code under test waits.
 *
 * @param answer - Answers each request, or throws to reject it.
 * @return The dependencies and every request they saw.
 */
function fakes( answer: ( request: Request, now: number ) => unknown ) {
	let clock = 0;
	const requests: Request[] = [];

	const deps: Deps = {
		apiFetch: async request => {
			requests.push( request );
			return answer( request, clock );
		},
		sleep: async ms => {
			clock += ms;
		},
		now: () => clock,
		atomicTabUrl: ATOMIC_TAB_URL,
		strings,
	};

	return { deps, requests, posts: () => requests.filter( r => r.method === 'POST' ) };
}

describe( 'installIncluded', () => {
	it( 'sends one POST for the slug and reloads when it is installed at once', async () => {
		const { deps, requests } = fakes( () => ( {
			status: 'installed',
			slug: 'woocommerce-bookings',
		} ) );

		assert.deepEqual( await installIncluded( 'woocommerce-bookings', deps ), { kind: 'reload' } );
		assert.deepEqual( requests, [
			{ path: '/wpcom/v2/woo-bundle-extensions/woocommerce-bookings', method: 'POST' },
		] );
	} );

	it( 'polls the plugin list after in_progress, and reloads once the plugin is there', async () => {
		const { deps, requests, posts } = fakes( ( request, now ) => {
			if ( request.method === 'POST' ) {
				return { status: 'in_progress', slug: 'woocommerce-bookings' };
			}
			return now >= 3 * POLL_INTERVAL
				? [
						{ plugin: 'woocommerce/woocommerce' },
						{ plugin: 'woocommerce-bookings/woocommerce-bookings' },
					]
				: [ { plugin: 'woocommerce/woocommerce' } ];
		} );

		assert.deepEqual( await installIncluded( 'woocommerce-bookings', deps ), { kind: 'reload' } );
		assert.equal( posts().length, 1 );
		assert.deepEqual(
			requests.slice( 1 ).map( r => r.path ),
			[ '/wp/v2/plugins', '/wp/v2/plugins', '/wp/v2/plugins' ]
		);
	} );

	it( 'does not take a plugin whose directory only starts with the slug', async () => {
		const { deps } = fakes( request =>
			request.method === 'POST'
				? { status: 'in_progress' }
				: [ { plugin: 'woocommerce-bookings-addon/woocommerce-bookings-addon' } ]
		);

		assert.equal( ( await installIncluded( 'woocommerce-bookings', deps ) ).kind, 'message' );
	} );

	it( 'stops the plugin poll at two minutes, asks for a reload, and never POSTs again', async () => {
		let lastPoll = 0;
		const { deps, requests, posts } = fakes( ( request, now ) => {
			if ( request.method === 'POST' ) {
				return { status: 'in_progress' };
			}
			lastPoll = now;
			return [];
		} );

		assert.deepEqual( await installIncluded( 'woocommerce-bookings', deps ), {
			kind: 'message',
			text: 'Reload later',
			retry: false,
		} );
		assert.equal( posts().length, 1 );
		assert.equal( requests.length - 1, 24 );
		assert.equal( lastPoll, 120000 );
	} );

	it( 'keeps polling the plugin list through a failed read', async () => {
		let polls = 0;
		const { deps } = fakes( request => {
			if ( request.method === 'POST' ) {
				return { status: 'in_progress' };
			}
			if ( ++polls === 1 ) {
				throw { code: 'fetch_error', message: 'offline' };
			}
			return [ { plugin: 'woocommerce-bookings/woocommerce-bookings' } ];
		} );

		assert.deepEqual( await installIncluded( 'woocommerce-bookings', deps ), { kind: 'reload' } );
	} );

	it( 'polls the transfer after transferring, and goes to the Atomic tab URL from PHP, naming the product, once it completes', async () => {
		const statuses: string[] = [];
		const { deps, requests, posts } = fakes( ( request, now ) => {
			if ( request.method === 'POST' ) {
				return { status: 'transferring', slug: 'woocommerce-bookings', transfer_id: 7 };
			}
			return { status: now >= 2 * POLL_INTERVAL ? 'completed' : 'active' };
		} );

		assert.deepEqual(
			await installIncluded( 'woocommerce-bookings', deps, text => statuses.push( text ) ),
			{
				kind: 'navigate',
				url: RESUME_URL,
			}
		);
		assert.deepEqual( statuses, [ 'Setting up' ] );
		assert.equal( posts().length, 1 );
		assert.deepEqual(
			requests.slice( 1 ).map( r => r.path ),
			[ '/wpcom/v2/atomic/transfers/latest', '/wpcom/v2/atomic/transfers/latest' ]
		);
	} );

	it( 'takes complete as done, as Calypso does', async () => {
		const { deps } = fakes( request =>
			request.method === 'POST' ? { status: 'transferring' } : { status: 'complete' }
		);

		assert.equal( ( await installIncluded( 'woocommerce-bookings', deps ) ).kind, 'navigate' );
	} );

	for ( const status of [ 'error', 'failure', 'reverted' ] ) {
		it( `shows the notice and allows a retry when the transfer ends in ${ status }`, async () => {
			const { deps, requests } = fakes( ( request, now ) => {
				if ( request.method === 'POST' ) {
					return { status: 'transferring' };
				}
				return { atomic_transfer_id: 8, status: now > POLL_INTERVAL ? status : 'active' };
			} );

			assert.deepEqual( await installIncluded( 'woocommerce-bookings', deps ), {
				kind: 'message',
				text: 'Transfer failed',
				retry: true,
			} );
			assert.equal( requests.length, 3, 'Stops at the first failed status.' );
		} );
	}

	it( 'does not take an older transfer that failed, still the latest at first, for this one', async () => {
		const { deps } = fakes( ( request, now ) => {
			if ( request.method === 'POST' ) {
				return { status: 'transferring' };
			}
			return now > POLL_INTERVAL
				? { atomic_transfer_id: 8, status: now >= 3 * POLL_INTERVAL ? 'completed' : 'active' }
				: { atomic_transfer_id: 7, status: 'reverted' };
		} );

		assert.equal( ( await installIncluded( 'woocommerce-bookings', deps ) ).kind, 'navigate' );
	} );

	it( 'shows the notice and allows a retry when the transfer is not done in five minutes', async () => {
		const { deps, requests, posts } = fakes( request => {
			if ( request.method === 'POST' ) {
				return { status: 'transferring' };
			}
			throw { code: 'no_transfer_record', message: 'No transfer' };
		} );

		assert.deepEqual( await installIncluded( 'woocommerce-bookings', deps ), {
			kind: 'message',
			text: 'Transfer failed',
			retry: true,
		} );
		assert.equal( posts().length, 1 );
		assert.equal( requests.length - 1, 60 );
	} );

	it( 'does not call a transfer failed when it was running and its status then stops arriving', async () => {
		const { deps, posts } = fakes( ( request, now ) => {
			if ( request.method === 'POST' ) {
				return { status: 'transferring' };
			}
			if ( now > POLL_INTERVAL ) {
				throw { code: 'fetch_error', message: 'Offline' };
			}
			return { atomic_transfer_id: 8, status: 'active' };
		} );

		assert.deepEqual( await installIncluded( 'woocommerce-bookings', deps ), {
			kind: 'message',
			text: 'Transfer slow',
			retry: false,
		} );
		assert.equal( posts().length, 1 );
	} );

	it( 'shows the error response message and allows a retry', async () => {
		const { deps, requests } = fakes( () => {
			throw {
				code: 'woo_bundle_site_busy',
				message: 'Another job is running.',
				data: { status: 409 },
			};
		} );

		assert.deepEqual( await installIncluded( 'woocommerce-bookings', deps ), {
			kind: 'message',
			text: 'Another job is running.',
			retry: true,
		} );
		assert.equal( requests.length, 1 );
	} );

	it( 'falls back to a generic message when the error has none', async () => {
		const { deps } = fakes( () => {
			throw { code: 'internal_server_error' };
		} );

		assert.deepEqual( await installIncluded( 'woocommerce-bookings', deps ), {
			kind: 'message',
			text: 'Generic error',
			retry: true,
		} );
	} );

	it( 'treats an unknown status as an error', async () => {
		const { deps } = fakes( () => ( { status: 'queued' } ) );

		assert.equal( ( await installIncluded( 'woocommerce-bookings', deps ) ).kind, 'message' );
	} );
} );

describe( 'bindIncludedInstall', () => {
	/**
	 * A card with an Install button, in a results form, recording what the page is told to do.
	 *
	 * @param answer     - Answers each request.
	 * @param resumeSlug - The product the page was told to wait for, if any.
	 * @return The button, the message line, page actions, requests, a way to click, and the wait the page started.
	 */
	function page( answer: ( request: Request, now: number ) => unknown, resumeSlug = '' ) {
		type OnClick = ( event: { target: unknown } ) => Promise< void >;

		let onClick: OnClick | undefined;
		const actions: string[] = [];
		const classes = new Set< string >();
		const line: { textContent: string; role?: string } = { textContent: '' };
		let lineAdded = false;

		const element = {
			className: '',
			setAttribute: ( _name: string, value: string ) => ( line.role = value ),
			set textContent( value: string ) {
				line.textContent = value;
			},
			remove: () => ( lineAdded = false ),
		};
		const card = {
			querySelector: ( selector: string ) => {
				if ( selector === '.wpcom-marketplace-card__message' ) {
					return lineAdded ? element : null;
				}
				return { append: () => ( lineAdded = true ) };
			},
			ownerDocument: { createElement: () => element },
		};
		const attributes = new Map( [ [ 'aria-label', 'Install WooCommerce Bookings' ] ] );
		const button = {
			disabled: false,
			textContent: 'Install',
			getAttribute: ( name: string ) => attributes.get( name ) ?? null,
			setAttribute: ( name: string, value: string ) => attributes.set( name, value ),
			removeAttribute: ( name: string ) => attributes.delete( name ),
			dataset: { wpcomMarketplaceSlug: 'woocommerce-bookings' },
			classList: {
				add: ( c: string ) => classes.add( c ),
				remove: ( c: string ) => classes.delete( c ),
			},
			closest: ( selector: string ) =>
				selector === 'button[data-wpcom-marketplace-slug]' ? button : card,
			parentElement: card,
		};
		const root = {
			addEventListener: ( _type: string, handler: OnClick ) => ( onClick = handler ),
			querySelectorAll: () => [ button ],
		} as unknown as HTMLElement;

		const { deps, requests, posts } = fakes( answer );
		const resumed = bindIncludedInstall(
			root,
			deps,
			{
				reload: () => actions.push( 'reload' ),
				assign: url => actions.push( url ),
			},
			resumeSlug
		);

		return {
			button,
			line,
			classes,
			actions,
			requests,
			posts,
			resumed,
			click: ( target: unknown = { closest: button.closest } ) => onClick?.( { target } ),
		};
	}

	it( 'sends one POST for repeat clicks, on the same button or a redrawn one', async () => {
		const { button, classes, actions, posts, click } = page( () => ( { status: 'installed' } ) );

		const first = click();
		assert.equal( button.disabled, true );
		assert.equal( button.textContent, 'Installing…' );
		assert.equal( button.getAttribute( 'aria-label' ), null );
		assert.ok( classes.has( 'updating-message' ) );
		await click();
		// Live search draws a fresh, enabled button for the same product.
		button.disabled = false;
		await click();
		await first;

		assert.equal( posts().length, 1 );
		assert.deepEqual( actions, [ 'reload' ] );
	} );

	it( 'shows an error on the card and enables the button again', async () => {
		const { button, line, classes, actions, click } = page( () => {
			throw { code: 'woo_bundle_not_available', message: 'Not on this plan.' };
		} );

		await click();

		assert.equal( line.textContent, 'Not on this plan.' );
		assert.equal( line.role, 'alert' );
		assert.equal( button.disabled, false );
		assert.equal( button.textContent, 'Install' );
		assert.equal( button.getAttribute( 'aria-label' ), 'Install WooCommerce Bookings' );
		assert.ok( ! classes.has( 'updating-message' ) );
		assert.deepEqual( actions, [] );
	} );

	it( 'goes to the Atomic tab URL when the transfer completes', async () => {
		const { actions, click } = page( request =>
			request.method === 'POST' ? { status: 'transferring' } : { status: 'completed' }
		);

		await click();

		assert.deepEqual( actions, [ RESUME_URL ] );
	} );

	it( 'waits for the named product on the moved site without a POST, then goes to the tab', async () => {
		const { button, actions, requests, posts, resumed } = page(
			( _request, now ) =>
				now >= 2 * POLL_INTERVAL ? [ { plugin: 'woocommerce-bookings/woocommerce-bookings' } ] : [],
			'woocommerce-bookings'
		);

		assert.equal( button.disabled, true );
		assert.equal( button.textContent, 'Installing…' );
		await resumed;

		assert.equal( posts().length, 0 );
		assert.deepEqual(
			requests.map( r => r.path ),
			[ '/wp/v2/plugins', '/wp/v2/plugins' ]
		);
		assert.deepEqual( actions, [ ATOMIC_TAB_URL ] );
	} );

	it( 'does not wait for a product whose card has no Install button', async () => {
		const { button, requests, resumed } = page( () => [], 'woocommerce-subscriptions' );

		await resumed;

		assert.equal( button.disabled, false );
		assert.deepEqual( requests, [] );
	} );

	it( 'keeps the button off after the plugin poll runs out, so only a reload follows', async () => {
		const { button, line, posts, click } = page( request =>
			request.method === 'POST' ? { status: 'in_progress' } : []
		);

		await click();

		assert.equal( line.textContent, 'Reload later' );
		assert.equal( button.disabled, true );
		assert.equal( posts().length, 1 );
	} );

	it( 'ignores clicks outside an Install button', async () => {
		const { requests, click } = page( () => ( { status: 'installed' } ) );

		await click( { closest: () => null } );

		assert.deepEqual( requests, [] );
	} );
} );
