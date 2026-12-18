import { expect, it, jest } from '@jest/globals';
import { getBlockType, parse, serialize, unregisterBlockType } from '@wordpress/blocks';
import { select } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { registerMissingBlock } from './helpers/register-missing-block.jsx';

const LEGACY_FORM =
	'<!-- wp:jetpack/contact-form {"hasFormSettingsSet":"yes","submitButtonText":"Send it now"} -->\n' +
	'<!-- wp:jetpack/field-name {"required":true} /-->\n' +
	'<!-- /wp:jetpack/contact-form -->';

const loadFullEditorAssets = jest.fn();
await jest.unstable_mockModule( '../../../../src/blocks/contact-form/load-full-editor.js', () => ( {
	default: loadFullEditorAssets,
} ) );
registerMissingBlock();
const { loadFullEditor } =
	await import( '../../../../src/blocks/contact-form/editor-inactive.jsx' );

it( "keeps a legacy form's submit button settings, which its migration would drop without the button block", () => {
	expect( serialize( parse( LEGACY_FORM ) ) ).toBe( LEGACY_FORM );
	expect( console ).toHaveWarned();
	expect( console ).toHaveErrored();
} );

it( 'puts the placeholder back and unlocks saving when the full block fails to load', async () => {
	loadFullEditorAssets.mockImplementation( async () => {
		unregisterBlockType( 'jetpack/contact-form' );
		return false;
	} );

	await expect( loadFullEditor() ).resolves.toBe( false );
	expect( select( editorStore ).isPostSavingLocked() ).toBe( false );
	expect( select( editorStore ).isPostAutosavingLocked() ).toBe( false );
	expect( getBlockType( 'jetpack/contact-form' ) ).toBeDefined();
} );
