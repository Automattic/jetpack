import { render, screen } from '@testing-library/react';
import withMediaPlaceholderUpgradable from '../media-placeholder';
import withMediaReplaceFlowUpgradable from '../media-replace-flow';

jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	...jest.requireActual( '@automattic/jetpack-shared-extension-utils' ),
	isUpgradable: () => true,
} ) );

jest.mock( '@wordpress/block-editor', () => ( {
	...jest.requireActual( '@wordpress/block-editor' ),
	useBlockEditContext: () => ( { name: 'core/cover' } ),
} ) );

const CoreComponent = () => <div>core component</div>;

describe( 'Paid block media components', () => {
	it.each( [
		[ 'MediaPlaceholder', withMediaPlaceholderUpgradable ],
		[ 'MediaReplaceFlow', withMediaReplaceFlowUpgradable ],
	] )( 'render the core %s in a block without an upgrade banner', ( _label, withUpgradable ) => {
		const Component = withUpgradable( CoreComponent );
		render( <Component /> );

		expect( screen.getByText( 'core component' ) ).toBeInTheDocument();
	} );
} );
