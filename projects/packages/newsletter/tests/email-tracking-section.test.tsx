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
				name: 'Send newsletter emails without open and click tracking',
				checked: initialValue,
			} );
			expect( screen.getByText( /Applies to all subscribers/ ) ).toBeInTheDocument();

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
				name: 'Send newsletter emails without open and click tracking',
			} )
		).toBeDisabled();
	} );
} );
