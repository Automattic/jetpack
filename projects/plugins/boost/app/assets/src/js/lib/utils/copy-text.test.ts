import { copyText } from './copy-text';

test( 'removes its fallback field and returns false when execCommand throws', async () => {
	const execCommand = jest.fn( () => {
		throw new Error( 'Not allowed' );
	} );
	Object.defineProperty( navigator, 'clipboard', { value: undefined, configurable: true } );
	Object.defineProperty( document, 'execCommand', { value: execCommand, configurable: true } );

	await expect( copyText( 'Prompt', document ) ).resolves.toBe( false );
	expect( execCommand ).toHaveBeenCalledWith( 'copy' );
	expect( document.body.childElementCount ).toBe( 0 );
} );
