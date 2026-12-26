jest.mock( '@wordpress/dataviews', () => ( {
	__esModule: true,
	DataForm: ( {
		data,
		fields,
		onChange,
	}: {
		data: Record< string, string >;
		fields: Array< { id: string; label: string } >;
		onChange: ( updates: Record< string, string > ) => void;
	} ) =>
		fields.map( field => (
			<input
				key={ field.id }
				aria-label={ field.label }
				value={ data[ field.id ] ?? '' }
				// Test-only mock; rebinding is irrelevant to this isolated render.
				// eslint-disable-next-line react/jsx-no-bind
				onChange={ event => onChange( { [ field.id ]: event.target.value } ) }
			/>
		) ),
} ) );

jest.mock( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: { tracks: { recordEvent: jest.fn() } },
} ) );

jest.mock( '@automattic/jetpack-script-data', () => ( {
	getSiteData: jest.fn( () => ( { title: 'Test site' } ) ),
	getSiteType: jest.fn( () => 'jetpack' ),
} ) );

import { fireEvent, render, screen } from '@testing-library/react';
import { EmailFooterSection } from '../src/settings/sections/email-footer-section';
import type { NewsletterSettings } from '../src/settings/types';

/**
 * Render the Email footer card with saveable defaults and optional state overrides.
 *
 * @param props - Component prop overrides.
 * @return Render spies for change and save behavior.
 */
function renderSection( props: Partial< React.ComponentProps< typeof EmailFooterSection > > = {} ) {
	const onChange = jest.fn();
	const onSave = jest.fn();
	render(
		<EmailFooterSection
			data={ {} as NewsletterSettings }
			onChange={ onChange }
			onSave={ onSave }
			isSaving={ false }
			hasChanges
			changedKeys={ [ 'jetpack_subscriptions_copyright' ] }
			isNewsletterEnabled
			{ ...props }
		/>
	);
	return { onChange, onSave };
}

describe( 'EmailFooterSection', () => {
	it( 'saves the edited mailing address and copyright name', () => {
		const { onChange, onSave } = renderSection();

		// user-event is not a dependency of this package.
		/* eslint-disable testing-library/prefer-user-event */
		fireEvent.change( screen.getByRole( 'textbox', { name: 'Mailing address' } ), {
			target: { value: '1 Main St' },
		} );
		fireEvent.change( screen.getByRole( 'textbox', { name: 'Copyright name' } ), {
			target: { value: 'Pineapple Press' },
		} );
		fireEvent.click( screen.getByRole( 'button', { name: 'Save' } ) );
		/* eslint-enable testing-library/prefer-user-event */

		expect( onChange ).toHaveBeenCalledWith( {
			jetpack_subscriptions_mailing_address: '1 Main St',
		} );
		expect( onChange ).toHaveBeenCalledWith( {
			jetpack_subscriptions_copyright: 'Pineapple Press',
		} );
		expect( onSave ).toHaveBeenCalledTimes( 1 );
	} );

	it.each( [
		[ 'there are no pending changes', { hasChanges: false } ],
		[ 'the newsletter is disabled', { isNewsletterEnabled: false } ],
	] )( 'does not save when %s', ( _condition, props ) => {
		const { onSave } = renderSection( props );

		// user-event is not a dependency of this package.
		// eslint-disable-next-line testing-library/prefer-user-event
		fireEvent.click( screen.getByRole( 'button', { name: 'Save' } ) );

		expect( onSave ).not.toHaveBeenCalled();
	} );
} );
