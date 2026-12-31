/* eslint-disable testing-library/prefer-user-event -- user-event is not a dependency of this package. */
/**
 * Tests for the Subscriptions section.
 *
 * `@wordpress/ui` / `@wordpress/components` are stubbed to plain HTML so we can
 * assert on the rendered links directly.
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
		openInNewTab,
		onClick,
		'data-placement': placement,
	}: {
		children: React.ReactNode;
		href?: string;
		openInNewTab?: boolean;
		onClick?: () => void;
		'data-placement'?: string;
	} ) => (
		<a
			href={ href }
			target={ openInNewTab ? '_blank' : undefined }
			rel="noreferrer"
			onClick={ onClick }
			data-placement={ placement }
		>
			{ children }
		</a>
	),
	Stack: ( { children }: { children: React.ReactNode } ) => <div>{ children }</div>,
	Text: ( {
		children,
		id,
		role,
		tabIndex,
		'aria-disabled': ariaDisabled,
		'aria-describedby': ariaDescribedBy,
	}: React.HTMLAttributes< HTMLSpanElement > & { tabIndex?: number } ) => (
		<span
			id={ id }
			role={ role }
			tabIndex={ tabIndex }
			aria-disabled={ ariaDisabled }
			aria-describedby={ ariaDescribedBy }
		>
			{ children }
		</span>
	),
	Tooltip: {
		Root: ( { children }: { children: React.ReactNode } ) => <>{ children }</>,
		Trigger: ( { render, children }: { render: React.ReactElement; children: React.ReactNode } ) =>
			jest
				.requireActual< typeof import( 'react' ) >( 'react' )
				.cloneElement( render, {}, children ),
		Popup: () => null,
	},
	VisuallyHidden: ( { children, id }: { children: React.ReactNode; id?: string } ) => (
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

jest.mock( '../src/settings/sections/term-rules-field', () => ( {
	useRuleTaxonomies: () => [],
} ) );

import analytics from '@automattic/jetpack-analytics';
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
	// Defaults to `data`, as if everything shown were saved.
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

const POST_END_KEY = 'jetpack_subscriptions_subscribe_post_end_enabled';
const POST_END_REASON = "You can preview and edit once you've clicked Save";

/**
 * The placement-grid "Preview and edit" links, leaving out the Navigation ones, which open `//index`.
 *
 * @return The placement-grid "Preview and edit" anchors.
 */
function previewLinks(): HTMLAnchorElement[] {
	return (
		screen.queryAllByRole( 'link', { name: 'Preview and edit' } ) as HTMLAnchorElement[]
	 ).filter(
		link => link.hasAttribute( 'href' ) && ! link.getAttribute( 'href' ).includes( '%2F%2Findex' )
	);
}

describe( 'SubscriptionsSection — Preview and edit', () => {
	beforeEach( () => {
		jest.clearAllMocks();
	} );

	// Catches the link waiting for a save again, which these template parts never needed.
	it.each( [
		[ 'saved', true ],
		[ 'not yet saved', false ],
	] )( 'links a ticked overlay that is %s', ( _, saved ) => {
		renderSection( {
			data: buildData( { [ OVERLAY_KEY ]: true } ),
			savedData: buildData( { [ OVERLAY_KEY ]: saved } ),
		} );
		expect( previewLinks() ).toHaveLength( 1 );
	} );

	it( 'hides the link for an unticked placement', () => {
		renderSection( {
			data: buildData( { [ OVERLAY_KEY ]: false } ),
			savedData: buildData( { [ OVERLAY_KEY ]: true } ),
		} );
		expect( previewLinks() ).toHaveLength( 0 );
	} );

	// Catches the end-of-post preview opening a template the block has not been added to yet.
	it( 'greys out the end-of-post link until it is saved', () => {
		renderSection( {
			data: buildData( { [ POST_END_KEY ]: true } ),
			savedData: buildData( { [ POST_END_KEY ]: false } ),
		} );
		expect( previewLinks() ).toHaveLength( 0 );
		const greyedOut = screen
			.getAllByRole( 'link', { name: 'Preview and edit' } )
			.filter( link => link.getAttribute( 'aria-disabled' ) === 'true' );
		expect( greyedOut ).toHaveLength( 1 );
		expect( greyedOut[ 0 ] ).toHaveAccessibleDescription( POST_END_REASON );
	} );

	it( 'links the end-of-post block once it is saved', () => {
		renderSection( {
			data: buildData( { [ POST_END_KEY ]: true } ),
			savedData: buildData( { [ POST_END_KEY ]: true } ),
		} );
		expect( previewLinks() ).toHaveLength( 1 );
		expect( screen.queryByText( POST_END_REASON ) ).not.toBeInTheDocument();
	} );

	// Catches the link leaving the page, and its unsaved changes, behind the browser's warning.
	it.each( [
		[ 'a new tab while changes are unsaved', true, '_blank' ],
		[ 'the same tab when nothing is unsaved', false, '' ],
	] )( 'opens the link in %s', ( _, hasChanges, target ) => {
		renderSection( { data: buildData( { [ OVERLAY_KEY ]: true } ), hasChanges } );
		expect( previewLinks()[ 0 ].target ).toBe( target );
	} );

	// Catches the click event losing the placement it reports.
	it( 'records which placement was previewed', () => {
		renderSection( { data: buildData( { [ OVERLAY_KEY ]: true } ) } );
		previewLinks()[ 0 ].click();
		expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
			'jetpack_newsletter_placement_preview_click',
			expect.objectContaining( { placement: 'overlay' } )
		);
	} );

	it( 'hides the link when the site does not support the Site Editor link', () => {
		( getNewsletterScriptData as jest.Mock ).mockReturnValueOnce( {
			isBlockTheme: false,
			themeStylesheet: '',
			isSubscriptionSiteEditSupported: false,
		} );
		renderSection( {
			data: buildData( { [ OVERLAY_KEY ]: true, [ POST_END_KEY ]: true } ),
			savedData: buildData(),
		} );
		expect( previewLinks() ).toHaveLength( 0 );
		expect( screen.queryByText( POST_END_REASON ) ).not.toBeInTheDocument();
	} );

	it.each( [
		{ name: 'hides the block-theme note on a block theme', isBlockTheme: true, noteCount: 0 },
		{ name: 'shows the block-theme note on a classic theme', isBlockTheme: false, noteCount: 1 },
	] )( '$name', ( { isBlockTheme, noteCount } ) => {
		( getNewsletterScriptData as jest.Mock ).mockReturnValueOnce( {
			isBlockTheme,
			themeStylesheet: 'twentytwentyfive',
			isSubscriptionSiteEditSupported: isBlockTheme,
		} );
		renderSection();
		expect(
			screen.queryAllByText( /You can only edit their text and appearance with a block theme/ )
		).toHaveLength( noteCount );
	} );
} );

describe( 'SubscriptionsSection — share invite toggle', () => {
	const LABEL = 'Show who shared a post';

	it( 'is hidden unless the server enables it', () => {
		renderSection();
		expect( screen.queryByRole( 'checkbox', { name: LABEL } ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ undefined, true ],
		[ true, true ],
		[ false, false ],
	] )(
		'with a stored value of %p, is checked: %p, and stages the opposite',
		( stored, checked ) => {
			( getNewsletterScriptData as jest.Mock ).mockReturnValueOnce( { shareInviteEnabled: true } );
			const onChange = jest.fn();
			renderSection( { data: buildData( { show_share_invite: stored } ), onChange } );

			fireEvent.click( screen.getByRole( 'checkbox', { name: LABEL, checked } ) );
			expect( onChange ).toHaveBeenCalledWith( { show_share_invite: ! checked } );
		}
	);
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

describe( 'SubscriptionsSection — Post-comment subscribe modal toggle', () => {
	const LABEL = /Enable subscription pop-up for commenters/;

	beforeEach( () => {
		jest.clearAllMocks();
		( isSimpleSite as jest.Mock ).mockReturnValue( false );
	} );

	it.each( [
		{
			name: 'is hidden on Jetpack sites when the Comments module is inactive',
			simple: false,
			data: { comments: false, jetpack_verbum_subscription_modal: true },
		},
		{
			name: 'is hidden on WordPress.com Simple when Verbum commenting is disabled',
			simple: true,
			data: { enable_verbum_commenting: false, jetpack_verbum_subscription_modal: true },
		},
	] )( '$name', ( { simple, data } ) => {
		( isSimpleSite as jest.Mock ).mockReturnValue( simple );
		renderSection( { data: buildData( data ) } );
		expect( screen.queryByRole( 'checkbox', { name: LABEL } ) ).not.toBeInTheDocument();
	} );

	it.each( [
		{
			name: 'renders checked on Jetpack sites when Comments is active and the option is on',
			simple: false,
			data: { comments: true, jetpack_verbum_subscription_modal: true },
		},
		{
			name: 'renders checked on WordPress.com Simple when Verbum commenting is enabled',
			simple: true,
			data: { enable_verbum_commenting: true, jetpack_verbum_subscription_modal: true },
		},
	] )( '$name', ( { simple, data } ) => {
		( isSimpleSite as jest.Mock ).mockReturnValue( simple );
		renderSection( { data: buildData( data ) } );
		expect( screen.getByRole( 'checkbox', { name: LABEL } ) ).toBeChecked();
	} );

	it( 'renders unchecked on Jetpack sites when Comments is active and the option is off', () => {
		renderSection( {
			data: buildData( { comments: true, jetpack_verbum_subscription_modal: false } ),
		} );
		expect( screen.getByRole( 'checkbox', { name: LABEL } ) ).not.toBeChecked();
	} );

	it.each( [
		[ 'off', true, false ],
		[ 'on', false, true ],
	] )( 'stages the updated value when toggled %s', ( _, initial, next ) => {
		const onChange = jest.fn();
		renderSection( {
			data: buildData( { comments: true, jetpack_verbum_subscription_modal: initial } ),
			onChange,
		} );
		fireEvent.click( screen.getByRole( 'checkbox', { name: LABEL } ) );
		expect( onChange ).toHaveBeenCalledWith( { jetpack_verbum_subscription_modal: next } );
	} );
} );

describe( 'SubscriptionsSection — Edit rules', () => {
	const overlayRules = { delay: null, scroll: 50, dismiss_wait: 'day' };
	const modalRules = { delay: 30, scroll: null, dismiss_wait: 'week', terms: [] };
	const floatingButtonRules = { terms: [ { taxonomy: 'category', mode: 'exclude', ids: [ 3 ] } ] };
	const data = buildData( {
		[ OVERLAY_KEY ]: true,
		jetpack_subscribe_overlay_rules: overlayRules,
		sm_enabled: true,
		jetpack_subscribe_modal_rules: modalRules,
		jetpack_subscribe_floating_button_enabled: true,
		jetpack_subscribe_floating_button_rules: floatingButtonRules,
	} as Partial< NewsletterSettings > );

	beforeEach( () => {
		jest.mocked( getNewsletterScriptData ).mockReturnValue( {
			formRulesEnabled: true,
		} as ReturnType< typeof getNewsletterScriptData > );
	} );

	afterEach( () => {
		jest.mocked( getNewsletterScriptData ).mockReturnValue( {
			isBlockTheme: true,
			themeStylesheet: 'twentytwentyfive',
			isSubscriptionSiteEditSupported: true,
		} as ReturnType< typeof getNewsletterScriptData > );
	} );

	it( 'hides the link while the newsletter-form-rules flag is off', () => {
		jest.mocked( getNewsletterScriptData ).mockReturnValue( {
			formRulesEnabled: false,
		} as ReturnType< typeof getNewsletterScriptData > );
		renderSection( { data } );

		expect( screen.queryByRole( 'link', { name: 'Edit rules' } ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ 'overlay', { jetpack_subscribe_overlay_rules: overlayRules } ],
		[ 'modal', { jetpack_subscribe_modal_rules: modalRules } ],
		[ 'floating_button', { jetpack_subscribe_floating_button_rules: floatingButtonRules } ],
	] )( 'saves the %s rules through onSaveRules, not as a staged change', ( placement, saved ) => {
		const onChange = jest.fn();
		const onSaveRules = jest.fn();
		const { container } = renderSection( { data, onChange, onSaveRules } );

		expect( screen.getAllByRole( 'link', { name: 'Edit rules' } ) ).toHaveLength( 3 );
		// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access -- The links share a name.
		fireEvent.click( container.querySelector( `[data-placement="${ placement }"]` ) as Element );
		fireEvent.click( screen.getByRole( 'button', { name: 'Save rules' } ) );

		expect( onSaveRules ).toHaveBeenCalledWith( saved );
		expect( onChange ).not.toHaveBeenCalled();
	} );
} );
