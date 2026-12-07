import { askWordPressAgent } from '../wordpress-agent';

type TestWindow = Window & { __agentsManagerActions?: Record< string, unknown > };

describe( 'askWordPressAgent', () => {
	afterEach( () => {
		delete ( window as TestWindow ).__agentsManagerActions;
	} );

	it( 'starts a fresh chat, opens it, then fills in the prompt', () => {
		const calls: string[] = [];
		( window as TestWindow ).__agentsManagerActions = {
			isReady: true,
			chatNavigate: ( path: string ) => calls.push( `navigate:${ path }` ),
			setChatOpen: ( isOpen: boolean ) => calls.push( `open:${ isOpen }` ),
			setChatInput: ( prompt: string ) => calls.push( `input:${ prompt }` ),
		};

		expect( askWordPressAgent( 'Write an excerpt' ) ).toBe( true );
		expect( calls ).toEqual( [ 'navigate:/', 'open:true', 'input:Write an excerpt' ] );
	} );

	it.each( [
		[ 'the Agents Manager has not loaded', undefined ],
		[ 'it is not ready', { isReady: false, setChatInput: jest.fn() } ],
		[ 'it cannot take a prompt', { isReady: true, setChatOpen: jest.fn() } ],
	] )( 'reports failure when %s', ( _reason, actions ) => {
		( window as TestWindow ).__agentsManagerActions = actions;

		expect( askWordPressAgent( 'Write an excerpt' ) ).toBe( false );
	} );
} );
