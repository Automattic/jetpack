import { render, screen } from '@testing-library/react';
import { PaidNewsletterSection } from '../src/settings/sections/paid-newsletter-section';

const mockScriptData = { setupPaymentPlansUrl: '' };

jest.mock( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: { tracks: { recordEvent: jest.fn() } },
} ) );

jest.mock( '@automattic/jetpack-script-data', () => ( {
	getSiteType: () => 'jetpack',
} ) );

jest.mock( '../src/settings/script-data', () => ( {
	getNewsletterScriptData: () => mockScriptData,
} ) );

jest.mock( '@wordpress/ui', () => ( {
	__esModule: true,
	Button: ( { children }: { children: React.ReactNode } ) => <button>{ children }</button>,
	ButtonLink: ( {
		children,
		href,
		openInNewTab,
	}: {
		children: React.ReactNode;
		href: string;
		openInNewTab?: boolean;
	} ) => (
		<a href={ href } target={ openInNewTab ? '_blank' : undefined } rel="noreferrer">
			{ children }
		</a>
	),
	Card: {
		Root: ( { children }: { children: React.ReactNode } ) => <div>{ children }</div>,
		Header: ( { children }: { children: React.ReactNode } ) => <div>{ children }</div>,
		Title: ( { children }: { children: React.ReactNode } ) => <h2>{ children }</h2>,
		Content: ( { children }: { children: React.ReactNode } ) => <div>{ children }</div>,
	},
	Stack: ( { children }: { children: React.ReactNode } ) => <div>{ children }</div>,
	Text: ( { children }: { children: React.ReactNode } ) => <span>{ children }</span>,
} ) );

describe( 'PaidNewsletterSection', () => {
	const monetize = `${ window.location.origin }/wp-admin/admin.php?page=jetpack-monetize`;
	const calypso = 'https://wordpress.com/earn/payments/example.com';

	it.each( [
		[ 'Add plans', monetize, false, `${ monetize }#add-tier-plan`, undefined ],
		[ 'Manage plans', monetize, true, monetize, undefined ],
		[ 'Add plans', calypso, false, `${ calypso }#add-tier-plan`, '_blank' ],
		[ 'Manage plans', calypso, true, calypso, '_blank' ],
	] )( '%s links to %s (active plan: %s)', ( label, url, hasActivePlan, href, target ) => {
		mockScriptData.setupPaymentPlansUrl = url;

		render( <PaidNewsletterSection isNewsletterEnabled hasActivePlan={ hasActivePlan } /> );

		const link = screen.getByRole( 'link', { name: label } );
		expect( link ).toHaveAttribute( 'href', href );
		expect( link.getAttribute( 'target' ) ?? undefined ).toBe( target );
	} );
} );
