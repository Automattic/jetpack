/* eslint-disable testing-library/prefer-user-event -- user-event is not a dependency of this package. */
/**
 * Tests for the "Preview and edit" link gating in the Subscriptions section.
 *
 * `@wordpress/ui` / `@wordpress/components` are stubbed to plain HTML so we can
 * assert on the rendered links directly. The component's own visibility logic —
 * show the per-placement link only when the placement is enabled AND saved, and
 * only when the site supports the Site Editor link — is exercised against the
 * real source.
 */

jest.mock( '@wordpress/ui', () => ( {
	__esModule: true,
	Button: ( {
		children,
		onClick,
		disabled,
	}: {
		children: React.ReactNode;
		onClick?: () => void;
		disabled?: boolean;
	} ) => (
		<button onClick={ onClick } disabled={ disabled }>
			{ children }
		</button>
	),
	Card: {
		Root: ( { children }: { children: React.ReactNode } ) => <div>{ children }</div>,
		FullBleed: ( { children }: { children: React.ReactNode } ) => <div>{ children }</div>,
		Header: ( { children }: { children: React.ReactNode } ) => <div>{ children }</div>,
		Title: ( { children }: { children: React.ReactNode } ) => <h2>{ children }</h2>,
		Content: ( { children }: { children: React.ReactNode } ) => <div>{ children }</div>,
	},
	Fieldset: {
		Root: ( { children }: { children: React.ReactNode } ) => <fieldset>{ children }</fieldset>,
	},
	Field: {
		Root: ( { children }: { children: React.ReactNode } ) => <div>{ children }</div>,
		Label: ( { children }: { children: React.ReactNode } ) => <span>{ children }</span>,
	},
	Checkbox: ( {
		id,
		checked,
		onCheckedChange,
		'aria-labelledby': labelledBy,
	}: {
		id?: string;
		checked?: boolean;
		onCheckedChange?: ( next: boolean ) => void;
		'aria-labelledby'?: string;
	} ) => (
		<input
			type="checkbox"
			id={ id }
			checked={ checked }
			aria-labelledby={ labelledBy }
			// Test-only mock; the re-bind-per-render cost is irrelevant in a jest render.
			// eslint-disable-next-line react/jsx-no-bind
			onChange={ e => onCheckedChange?.( e.target.checked ) }
		/>
	),
	Link: ( {
		children,
		href,
		onClick,
		'data-placement': placement,
	}: {
		children: React.ReactNode;
		href?: string;
		onClick?: () => void;
		'data-placement'?: string;
	} ) => (
		<a href={ href } onClick={ onClick } data-placement={ placement }>
			{ children }
		</a>
	),
	Stack: ( { children }: { children: React.ReactNode } ) => <div>{ children }</div>,
	Text: ( { children, id }: { children: React.ReactNode; id?: string } ) => (
		<span id={ id }>{ children }</span>
	),
} ) );

jest.mock( '@wordpress/components', () => ( {
	__esModule: true,
	CheckboxControl: ( {
		id,
		checked,
		onChange,
	}: {
		id?: string;
		checked?: boolean;
		onChange?: ( next: boolean ) => void;
	} ) => (
		<input
			type="checkbox"
			id={ id }
			checked={ checked }
			// Test-only mock; the re-bind-per-render cost is irrelevant in a jest render.
			// eslint-disable-next-line react/jsx-no-bind
			onChange={ e => onChange?.( e.target.checked ) }
		/>
	),
	ToggleControl: ( {
		label,
		help,
		checked,
		onChange,
	}: {
		label: React.ReactNode;
		help?: React.ReactNode;
		checked?: boolean;
		onChange?: ( next: boolean ) => void;
	} ) => (
		<div>
			{ /* Wrapping mirrors ToggleControl's own label association, so element
			     labels (text plus an inline link) still name the control. */ }
			{ /* eslint-disable-next-line jsx-a11y/label-has-associated-control */ }
			<label>
				<input
					type="checkbox"
					checked={ checked }
					// Test-only mock; the re-bind-per-render cost is irrelevant in a jest render.
					// eslint-disable-next-line react/jsx-no-bind
					onChange={ e => onChange?.( e.target.checked ) }
				/>
				{ label }
			</label>
			{ help }
		</div>
	),
} ) );

jest.mock( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: {
		tracks: { recordEvent: jest.fn() },
	},
} ) );

jest.mock( '@automattic/jetpack-script-data', () => ( {
	getSiteType: jest.fn( () => 'jetpack' ),
	getAdminUrl: jest.fn( ( p: string ) => `https://example.com/wp-admin/${ p }` ),
	isSimpleSite: jest.fn( () => false ),
} ) );

jest.mock( '../src/settings/script-data', () => ( {
	getNewsletterScriptData: jest.fn( () => ( {
		isBlockTheme: true,
		themeStylesheet: 'twentytwentyfive',
		isSubscriptionSiteEditSupported: true,
	} ) ),
} ) );

// Stand-in for the dialog: one button that saves the rules it was opened with.
jest.mock( '../src/settings/sections/placement-rules-dialog', () => ( {
	__esModule: true,
	default: ( { rules, onSave }: { rules: object; onSave: ( rules: object ) => void } ) => (
		// eslint-disable-next-line react/jsx-no-bind -- Test stub.
		<button onClick={ () => onSave( rules ) }>Save rules</button>
	),
} ) );

import { isSimpleSite } from '@automattic/jetpack-script-data';
import { render, screen, fireEvent } from '@testing-library/react';
import { getNewsletterScriptData } from '../src/settings/script-data';
import { SubscriptionsSection } from '../src/settings/sections/subscriptions-section';
import type { NewsletterSettings } from '../src/settings/types';

const OVERLAY_KEY = 'jetpack_subscribe_overlay_enabled';

/**
 * Build a `NewsletterSettings`-shaped object with all placement keys present so
 * tests can flip a single placement on/off without leaving the rest undefined.
 *
 * @param overrides - Subset of settings to merge over the defaults.
 * @return Settings object ready to pass to `<SubscriptionsSection data />`.
 */
function buildData( overrides: Partial< NewsletterSettings > = {} ): NewsletterSettings {
	return {
		jetpack_subscribe_overlay_enabled: false,
		sm_enabled: false,
		jetpack_subscriptions_subscribe_post_end_enabled: false,
		jetpack_subscribe_floating_button_enabled: false,
		...overrides,
	} as NewsletterSettings;
}

/**
 * Render `<SubscriptionsSection>` with sensible defaults so each test only has
 * to override the props it cares about.
 *
 * @param props - Prop overrides to apply on top of the defaults.
 * @return RTL render helpers.
 */
function renderSection(
	props: Partial< React.ComponentProps< typeof SubscriptionsSection > > = {}
) {
	const data = ( props.data as NewsletterSettings ) ?? buildData();
	// Default the saved baseline to the displayed data, so a test that only sets
	// `data` exercises the "enabled + saved" case. Tests that need divergence
	// (enabled-but-unsaved, reverted-to-saved) pass `savedData` explicitly.
	const savedData = ( props.savedData as NewsletterSettings | null | undefined ) ?? data;
	return render(
		<SubscriptionsSection
			data={ data }
			savedData={ savedData }
			onChange={ jest.fn() }
			onSaveRules={ jest.fn() }
			onSave={ jest.fn() }
			isSaving={ false }
			hasChanges={ false }
			changedKeys={ [] }
			isNewsletterEnabled={ true }
			{ ...props }
		/>
	);
}

/**
 * Count the placement-grid "Preview and edit" links.
 *
 * The Navigation subgroup renders its own "Preview and edit" links — gated on
 * site capability, not on this fix — and both target the `//index` template.
 * Placement links never point at `//index`, so filtering those out isolates
 * the grid links this fix controls.
 *
 * @return The placement-grid "Preview and edit" anchors.
 */
function previewLinks(): HTMLAnchorElement[] {
	return (
		screen.queryAllByRole( 'link', { name: 'Preview and edit' } ) as HTMLAnchorElement[]
	 ).filter( link => ! link.getAttribute( 'href' )?.includes( '%2F%2Findex' ) );
}

describe( 'SubscriptionsSection — Preview and edit gating', () => {
	beforeEach( () => {
		jest.clearAllMocks();
	} );

	it( 'shows the link for a placement that is enabled and saved', () => {
		renderSection( {
			data: buildData( { [ OVERLAY_KEY ]: true } ),
			savedData: buildData( { [ OVERLAY_KEY ]: true } ),
		} );
		expect( previewLinks() ).toHaveLength( 1 );
	} );

	it( 'hides the link for a disabled placement', () => {
		renderSection( {
			data: buildData( { [ OVERLAY_KEY ]: false } ),
			savedData: buildData( { [ OVERLAY_KEY ]: false } ),
		} );
		expect( previewLinks() ).toHaveLength( 0 );
	} );

	it( 'hides the link for an enabled placement that is not yet saved', () => {
		renderSection( {
			// Toggled on optimistically, but the saved baseline still has it off.
			data: buildData( { [ OVERLAY_KEY ]: true } ),
			savedData: buildData( { [ OVERLAY_KEY ]: false } ),
		} );
		expect( previewLinks() ).toHaveLength( 0 );
	} );

	it( 'keeps the link when a saved-on placement is toggled off then back on (reverted to saved)', () => {
		// The regression this fix targets: gating on the saved baseline, not on
		// "touched since save", so reverting an edit restores the link without a
		// round-trip to the server. `changedKeys` still reports the key as dirty.
		renderSection( {
			data: buildData( { [ OVERLAY_KEY ]: true } ),
			savedData: buildData( { [ OVERLAY_KEY ]: true } ),
			changedKeys: [ OVERLAY_KEY ],
		} );
		expect( previewLinks() ).toHaveLength( 1 );
	} );

	it( 'hides the link when the site does not support the Site Editor link', () => {
		( getNewsletterScriptData as jest.Mock ).mockReturnValueOnce( {
			isBlockTheme: false,
			themeStylesheet: '',
			isSubscriptionSiteEditSupported: false,
		} );
		renderSection( {
			data: buildData( { [ OVERLAY_KEY ]: true } ),
			savedData: buildData( { [ OVERLAY_KEY ]: true } ),
		} );
		expect( previewLinks() ).toHaveLength( 0 );
	} );

	it( 'shows links only for the saved-enabled placements in a mixed grid', () => {
		renderSection( {
			data: buildData( {
				jetpack_subscribe_overlay_enabled: true, // enabled + saved -> link
				sm_enabled: true, // enabled but unsaved -> no link
				jetpack_subscribe_floating_button_enabled: true, // enabled + saved -> link
			} ),
			savedData: buildData( {
				jetpack_subscribe_overlay_enabled: true,
				sm_enabled: false, // baseline still off
				jetpack_subscribe_floating_button_enabled: true,
			} ),
		} );
		expect( previewLinks() ).toHaveLength( 2 );
	} );
} );

describe( 'SubscriptionsSection — Action Bar toggle', () => {
	const LABEL = /Show the Action Bar on the front end of the site/;

	beforeEach( () => {
		jest.clearAllMocks();
	} );

	it( 'is hidden off WordPress.com Simple', () => {
		( isSimpleSite as jest.Mock ).mockReturnValue( false );
		renderSection();
		expect( screen.queryByRole( 'checkbox', { name: LABEL } ) ).not.toBeInTheDocument();
		expect( screen.queryByText( 'Action Bar' ) ).not.toBeInTheDocument();
	} );

	it( 'renders on WordPress.com Simple, checked when the Action Bar is not hidden', () => {
		( isSimpleSite as jest.Mock ).mockReturnValue( true );
		renderSection( { data: buildData( { wpcom_hide_action_bar: false } ) } );
		expect( screen.getByRole( 'checkbox', { name: LABEL } ) ).toBeChecked();
		expect( screen.getByRole( 'link', { name: 'Learn more' } ) ).toHaveAttribute(
			'href',
			'https://wordpress.com/support/action-bar/'
		);
	} );

	it( 'renders unchecked when the Action Bar is hidden', () => {
		( isSimpleSite as jest.Mock ).mockReturnValue( true );
		renderSection( { data: buildData( { wpcom_hide_action_bar: true } ) } );
		expect( screen.getByRole( 'checkbox', { name: LABEL } ) ).not.toBeChecked();
	} );

	it( 'stages the negated value when toggled off', () => {
		( isSimpleSite as jest.Mock ).mockReturnValue( true );
		const onChange = jest.fn();
		renderSection( { data: buildData( { wpcom_hide_action_bar: false } ), onChange } );
		// user-event is not a dependency of this package.

		fireEvent.click( screen.getByRole( 'checkbox', { name: LABEL } ) );
		expect( onChange ).toHaveBeenCalledWith( { wpcom_hide_action_bar: true } );
	} );

	it( 'stages the negated value when toggled on', () => {
		( isSimpleSite as jest.Mock ).mockReturnValue( true );
		const onChange = jest.fn();
		renderSection( { data: buildData( { wpcom_hide_action_bar: true } ), onChange } );
		// user-event is not a dependency of this package.

		fireEvent.click( screen.getByRole( 'checkbox', { name: LABEL } ) );
		expect( onChange ).toHaveBeenCalledWith( { wpcom_hide_action_bar: false } );
	} );
} );

describe( 'SubscriptionsSection — Edit rules', () => {
	const rules = { delay: null, scroll: 50, dismiss_wait: 'day' };

	it( 'saves the overlay rules at once instead of staging them with the section', () => {
		const onChange = jest.fn();
		const onSaveRules = jest.fn();
		renderSection( {
			data: buildData( { [ OVERLAY_KEY ]: true, jetpack_subscribe_overlay_rules: rules } ),
			onChange,
			onSaveRules,
		} );

		expect( screen.getAllByRole( 'link', { name: 'Edit rules' } ) ).toHaveLength( 1 );
		fireEvent.click( screen.getByRole( 'link', { name: 'Edit rules' } ) );
		fireEvent.click( screen.getByRole( 'button', { name: 'Save rules' } ) );

		expect( onSaveRules ).toHaveBeenCalledWith( { jetpack_subscribe_overlay_rules: rules } );
		expect( onChange ).not.toHaveBeenCalled();
	} );
} );
