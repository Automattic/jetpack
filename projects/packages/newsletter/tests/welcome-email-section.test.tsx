import { render, within } from '@testing-library/react';
import { WelcomeEmailSection } from '../src/settings/sections/welcome-email-section';
import type { NewsletterSettings } from '../src/settings/types';

describe( 'WelcomeEmailSection', () => {
	it( 'exposes the welcome-email anchor on the section card', () => {
		render(
			<WelcomeEmailSection
				data={ { subscription_options: { welcome: '' } } as NewsletterSettings }
				onChange={ jest.fn() }
				onSave={ jest.fn() }
				isSaving={ false }
				hasChanges={ false }
				isNewsletterEnabled={ true }
			/>
		);

		// eslint-disable-next-line testing-library/no-node-access -- scrollToSection looks up the anchor by DOM id.
		const section = document.getElementById( 'welcome-email' );
		expect( section ).not.toBeNull();
		expect(
			within( section as HTMLElement ).getByText( 'Welcome email message' )
		).toBeInTheDocument();
	} );
} );
