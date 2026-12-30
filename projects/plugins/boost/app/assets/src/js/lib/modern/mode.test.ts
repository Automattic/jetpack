import {
	SETTINGS_SLOT_ID,
	SUBPAGE_SLOT_ID,
	TOP_NOTICE_SLOT_ID,
} from '../../../../../../_inc/runtime-contract';
import { waitForSlots } from './mode';

const addRoot = ( id: string ) => {
	const root = document.createElement( 'div' );
	root.id = id;
	document.body.appendChild( root );

	return root;
};

describe( 'waitForSlots', () => {
	afterEach( () => {
		document.body.innerHTML = '';
	} );

	it( 'resolves immediately when every slot already exists', async () => {
		const settings = addRoot( SETTINGS_SLOT_ID );
		const subpage = addRoot( SUBPAGE_SLOT_ID );
		const topNotice = addRoot( TOP_NOTICE_SLOT_ID );

		await expect( waitForSlots() ).resolves.toEqual( { settings, subpage, topNotice } );
	} );

	it( 'waits for slots the chassis has not rendered yet', async () => {
		const pending = waitForSlots();
		addRoot( SETTINGS_SLOT_ID );
		const subpage = addRoot( SUBPAGE_SLOT_ID );
		const topNotice = addRoot( TOP_NOTICE_SLOT_ID );

		await expect( pending ).resolves.toEqual( {
			settings: document.getElementById( SETTINGS_SLOT_ID ),
			subpage,
			topNotice,
		} );
	} );

	it( 'stays pending while a slot is missing', async () => {
		let settled = false;
		waitForSlots().then( () => {
			settled = true;
		} );
		addRoot( SETTINGS_SLOT_ID );
		addRoot( SUBPAGE_SLOT_ID );

		await Promise.resolve();

		expect( settled ).toBe( false );
	} );
} );
