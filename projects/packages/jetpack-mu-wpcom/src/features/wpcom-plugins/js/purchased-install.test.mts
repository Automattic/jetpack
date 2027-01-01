import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { POLL_INTERVAL, type Deps } from './included-install.ts';
import { followPurchase, type Purchased } from './purchased-install.ts';

const strings = {
	installing: 'Installing…',
	transferring: 'Setting up',
	error: 'Generic error',
	reload: 'Reload later',
	transferFailed: 'Transfer failed',
	transferSlow: 'Transfer slow',
	progressTitle: 'Installing plugin',
	purchaseFailed: 'Contact support',
};

const ATOMIC_TAB_URL =
	'https://example.wpcomstaging.com/wp-admin/plugin-install.php?tab=wpcom-marketplace';
const ACTIVE_URL = 'https://example.org/wp-admin/plugins.php?activate=true&plugin_status=active';

const atomic: Purchased = {
	slug: 'woocommerce-bookings',
	moving: false,
	blogId: 0,
	activeUrl: ACTIVE_URL,
	installing: 'Installing WooCommerce Bookings.',
};
const simple: Purchased = { ...atomic, moving: true, blogId: 123 };

type PerPage = {
	blogId: number;
	showModal: boolean;
	initiate: () => Promise< { transfer_id?: number } >;
	afterTransfer: () => Promise< never >;
};

/**
 * Follows a purchase on a fake clock, which only moves when the code under test waits.
 *
 * @param purchased - The product, as PHP gives it.
 * @param answer    - Answers each request.
 * @param modal     - WordPress.com's overlay, when the page has it.
 * @return What the page showed and where it went, the requests, and what the overlay was started with.
 */
async function follow(
	purchased: Purchased,
	answer: ( path: string, now: number ) => unknown,
	modal?: Deps[ 'modal' ]
) {
	let clock = 0;
	const paths: string[] = [];
	const shown: Array< [ string, boolean ] > = [];
	const went: string[] = [];

	await followPurchase(
		purchased,
		{
			apiFetch: async ( { path } ) => {
				paths.push( path );
				return answer( path, clock );
			},
			sleep: async ms => {
				clock += ms;
			},
			now: () => clock,
			atomicTabUrl: ATOMIC_TAB_URL,
			strings,
			modal,
		},
		{ assign: url => went.push( url ) },
		( text, alert ) => shown.push( [ text, alert ] )
	);

	return { shown, went, paths, clock };
}

describe( 'followPurchase', () => {
	it( 'goes to the active plugins only once the product is active, not as soon as it is installed', async () => {
		const { shown, went, clock } = await follow( atomic, ( _path, now ) => [
			{
				plugin: 'woocommerce-bookings/woocommerce-bookings.php',
				status: now >= 3 * POLL_INTERVAL ? 'active' : 'inactive',
			},
		] );

		assert.deepEqual( shown, [ [ 'Installing WooCommerce Bookings.', false ] ] );
		assert.deepEqual( went, [ ACTIVE_URL ] );
		assert.equal( clock, 3 * POLL_INTERVAL );
	} );

	it( 'waits five minutes for the install, as Calypso does, then says it is still going', async () => {
		const { shown, went, clock } = await follow( atomic, () => [] );

		assert.deepEqual( shown.at( -1 ), [ 'Reload later', true ] );
		assert.deepEqual( went, [] );
		assert.equal( clock, 5 * 60 * 1000 );
	} );

	it( 'hands the move on Simple to the overlay, which follows the running transfer and then the install on the moved site', async () => {
		const started: PerPage[] = [];
		const { shown, went, paths } = await follow( simple, () => assert.fail( 'No request.' ), {
			open: () => assert.fail( 'No modal before the move.' ),
			start: perPage => void started.push( perPage as PerPage ),
			ownInitiate: true,
		} );

		assert.equal( started.length, 1 );
		assert.equal( started[ 0 ].blogId, 123 );
		assert.equal( started[ 0 ].showModal, false );
		assert.deepEqual( await started[ 0 ].initiate(), {}, 'The purchase started the move.' );
		assert.deepEqual( [ shown, went, paths ], [ [], [], [] ] );

		void started[ 0 ].afterTransfer();
		assert.deepEqual( went, [
			`${ ATOMIC_TAB_URL }&wpcom-marketplace-purchased=woocommerce-bookings`,
		] );
	} );

	it( 'follows the move itself on Simple without the overlay, then waits for the install on the moved site', async () => {
		const { shown, went } = await follow( simple, ( _path, now ) => ( {
			atomic_transfer_id: 8,
			status: now >= 2 * POLL_INTERVAL ? 'completed' : 'active',
		} ) );

		assert.deepEqual( shown, [ [ 'Setting up', false ] ] );
		assert.deepEqual( went, [
			`${ ATOMIC_TAB_URL }&wpcom-marketplace-purchased=woocommerce-bookings`,
		] );
	} );

	it( 'sends a failed move to support rather than asking for another try, which would mean buying again', async () => {
		const { shown, went } = await follow( simple, ( _path, now ) => ( {
			atomic_transfer_id: 8,
			status: now > POLL_INTERVAL ? 'reverted' : 'active',
		} ) );

		assert.deepEqual( shown.at( -1 ), [ 'Contact support', true ] );
		assert.deepEqual( went, [] );
	} );
} );
