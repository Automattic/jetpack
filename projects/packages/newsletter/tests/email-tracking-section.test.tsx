jest.mock( '@wordpress/ui', () => ( {
	__esModule: true,
	Card: {
		Root: ( { children }: { children: React.ReactNode } ) => <div>{ children }</div>,
		Header: ( { children }: { children: React.ReactNode } ) => <div>{ children }</div>,
		Title: ( { children }: { children: React.ReactNode } ) => <h2>{ children }</h2>,
		Content: ( { children }: { children: React.ReactNode } ) => <div>{ children }</div>,
	},
	Fieldset: {
		Root: ( { children, disabled }: { children: React.ReactNode; disabled?: boolean } ) => (
			<fieldset disabled={ disabled }>{ children }</fieldset>
		),
	},
} ) );

jest.mock( '@wordpress/dataviews', () => ( {
	__esModule: true,
	DataForm: ( {
		data,
		fields,
		onChange,
	}: {
		data: Record< string, unknown >;
		fields: Array< {
			id: string;
			label: string;
			description?: string;
			Edit?: React.ComponentType< {
				data: Record< string, unknown >;
				field: { id: string; label: string; description?: string };
				onChange: ( updates: Record< string, unknown > ) => void;
			} >;
		} >;
		onChange: ( updates: Record< string, unknown > ) => void;
	} ) => (
		<>
			{ fields.map( field => {
				const Edit = field.Edit;
				return Edit ? (
					<Edit key={ field.id } data={ data } field={ field } onChange={ onChange } />
				) : null;
			} ) }
		</>
	),
} ) );

import { fireEvent, render, screen } from '@testing-library/react';
import { EmailTrackingSection } from '../src/settings/sections/email-tracking-section';
import type { NewsletterSettings } from '../src/settings/types';

/**
 * Render `<EmailTrackingSection>` with default props and optional overrides.
 *
 * @param props - Component prop overrides.
 * @return Render spies for change behavior.
 */
function renderSection(
	props: Partial< React.ComponentProps< typeof EmailTrackingSection > > = {}
) {
	const onChange = jest.fn();
	render(
		<EmailTrackingSection
			data={
				{
					wpcom_subscription_emails_only_track_if_allowed: false,
				} as NewsletterSettings
			}
			onChange={ onChange }
			isNewsletterEnabled={ true }
			{ ...props }
		/>
	);
	return { onChange };
}

describe( 'EmailTrackingSection', () => {
	it.each( [
		[ false, true ],
		[ true, false ],
	] )(
		'reflects stored value %s and emits %s when toggled',
		( initialValue, expectedNextValue ) => {
			const { onChange } = renderSection( {
				data: {
					wpcom_subscription_emails_only_track_if_allowed: initialValue,
				} as NewsletterSettings,
			} );

			const toggle = screen.getByRole( 'checkbox', {
				name: 'Only track subscribers who allow it',
				checked: initialValue,
			} );
			expect(
				screen.getByText(
					"When on, newsletter emails are sent without open and click tracking, so opens and clicks won't appear in your stats."
				)
			).toBeInTheDocument();

			// user-event is not a dependency of this package.
			// eslint-disable-next-line testing-library/prefer-user-event
			fireEvent.click( toggle );

			expect( onChange ).toHaveBeenCalledWith( {
				wpcom_subscription_emails_only_track_if_allowed: expectedNextValue,
			} );
		}
	);

	it( 'disables the toggle when the newsletter is disabled', () => {
		renderSection( { isNewsletterEnabled: false } );

		expect(
			screen.getByRole( 'checkbox', {
				name: 'Only track subscribers who allow it',
			} )
		).toBeDisabled();
	} );
} );
