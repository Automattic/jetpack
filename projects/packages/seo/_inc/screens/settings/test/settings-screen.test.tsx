import '@testing-library/jest-dom';
import { jest } from '@jest/globals';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { useCallback } from 'react';
import type { SettingsResponse } from '../../../data/settings-types';
import type { SettingsForm } from '../../../data/use-settings';
import type { ReactElement, ReactNode } from 'react';

// `--experimental-vm-modules` (true ESM): mock with `jest.unstable_mockModule`
// and import the components under test dynamically after the mocks are registered.

const useSearch = jest.fn< () => { focus?: string } >( () => ( {} ) );
jest.unstable_mockModule( '@wordpress/route', () => ( {
	useSearch,
	Link: ( { children }: { children?: ReactNode } ) => <a href="#">{ children }</a>,
} ) );

// Stub the cards that own their own header, so each assertion below is
// unambiguously about the module it names. The verification card is left real —
// its completion threshold is one of the rules under test — but the keyring fields
// inside it reach for the verify endpoints, so those are stubbed.
jest.unstable_mockModule( '../author-profile-card', () => ( {
	default: ( { disabled }: { disabled?: boolean } ) => (
		<div data-testid="author" aria-disabled={ disabled }>
			author
		</div>
	),
} ) );
jest.unstable_mockModule( '../schema-card', () => ( {
	default: ( { disabled }: { disabled?: boolean } ) => (
		<div data-testid="schema" aria-disabled={ disabled }>
			schema
		</div>
	),
} ) );
// Records its props so the wiring into it (the live title format) can be checked.
const SocialPreviewsCard = jest.fn< ( props: Record< string, unknown > ) => ReactElement >( () => (
	<div>social previews</div>
) );
jest.unstable_mockModule( '../social-previews-card', () => ( {
	default: SocialPreviewsCard,
} ) );
jest.unstable_mockModule( '../title-structure-field', () => ( {
	default: () => <div>title structure</div>,
} ) );
jest.unstable_mockModule( '../site-verification-field', () => ( {
	default: ( { service }: { service: { key: string } } ) => <div>{ service.key } field</div>,
} ) );

const IndexnowSettings = jest.fn< ( props: Record< string, unknown > ) => ReactElement >( () => (
	<div>notification settings</div>
) );
jest.unstable_mockModule( '../indexnow-settings', () => ( { default: IndexnowSettings } ) );
const SeoToolsCard = ( {
	active,
	onChange,
	disabled,
}: {
	active: boolean;
	onChange: ( next: boolean ) => void;
	disabled: boolean;
} ) => {
	const flip = useCallback( () => onChange( ! active ), [ active, onChange ] );
	return (
		<button
			data-testid="seo-tools-switch"
			data-active={ String( active ) }
			disabled={ disabled }
			onClick={ flip }
		/>
	);
};
jest.unstable_mockModule( '../seo-tools-card', () => ( { default: SeoToolsCard } ) );
jest.unstable_mockModule( '../seo-tools-off-notice', () => ( {
	default: ( { onTurnOn, disabled }: { onTurnOn: () => void; disabled: boolean } ) => (
		<button data-testid="seo-tools-off" disabled={ disabled } onClick={ onTurnOn } />
	),
} ) );

let routeForm: SettingsForm;
let routeSeoToolsActive = false;
jest.unstable_mockModule( '../../../dashboard/dashboard-page', () => ( {
	default: ( { children, showTabs }: { children: ReactNode; showTabs?: boolean } ) => (
		<div data-testid="page" data-show-tabs={ String( showTabs ?? true ) }>
			{ children }
		</div>
	),
} ) );
jest.unstable_mockModule( '../../../data/is-seo-tools-active', () => ( {
	default: () => routeSeoToolsActive,
	useSeoToolsActive: () => routeSeoToolsActive,
} ) );
jest.unstable_mockModule( '../../../data/use-ensure-tab-data', () => ( {
	default: () => ( { status: 'ready' } ),
} ) );
jest.unstable_mockModule( '../../../data/use-settings', () => ( {
	useSettingsForm: () => routeForm,
} ) );

const sharingFetch = jest.fn< ( options: unknown ) => Promise< unknown > >();
jest.unstable_mockModule( '@wordpress/api-fetch', () => ( { default: sharingFetch } ) );

const { default: SettingsScreen } = await import( '../index' );
const { stage: SettingsStage } = await import( '../../../../routes/settings/stage' );

const EMPTY_VERIFICATION = {
	google: '',
	bing: '',
	pinterest: '',
	yandex: '',
	facebook: '',
};

/**
 * Settings form stub whose stored values can be varied per test; the screen
 * reads `local` for rendering and the callbacks are no-ops here.
 *
 * @param overrides - Stored settings to override on top of an all-off baseline.
 * @return A stub Settings form.
 */
const buildForm = ( overrides: Partial< SettingsResponse > = {} ): SettingsForm => {
	const local: SettingsResponse = {
		front_page_description: '',
		has_legacy_front_page_meta: false,
		title_formats: {},
		title_separator: '-',
		title_formats_editable: true,
		verification_tools_active: true,
		seo_tools_active: false,
		verification: { ...EMPTY_VERIFICATION },
		search_engines_visible: false,
		site_is_private: false,
		site_is_coming_soon: false,
		site_visibility_url: '',
		sitemap_active: false,
		sitemap_switchable: true,
		sitemap_url: '',
		canonical_active: false,
		canonical_switchable: true,
		canonical_conflicted: false,
		schema: {} as SettingsResponse[ 'schema' ],
		...overrides,
	};

	return {
		local,
		isSaving: false,
		setField: jest.fn(),
		setSchemaSettings: jest.fn(),
		setVerification: jest.fn(),
		saveVerification: jest.fn(),
		commit: jest.fn(),
		commitFields: jest.fn(),
		isDirty: () => false,
		commitTitleFormat: jest.fn(),
		isTitleFormatDirty: () => false,
	} as unknown as SettingsForm;
};

const STATUS_LABELS = [ 'Not started', 'Incomplete', 'Complete', 'Paused' ];

/**
 * Report Jetpack's SEO output as paused in the page bootstrap `getOutput()` reads.
 *
 * @param plugin - The SEO plugin that manages the site's SEO, or '' for none.
 */
const setPaused = ( plugin: string ) => {
	( window as unknown as { JetpackScriptData?: unknown } ).JetpackScriptData = {
		site: { admin_url: 'https://example.com/wp-admin/' },
		seo: { output: { paused: true, conflicting_plugin: plugin } },
	};
};

/**
 * The status shown in a given module's header. `Card.Title` is itself an
 * element wrapping only the title, so walk out from the title until reaching the
 * header row that also holds the status — the nearest such ancestor is this
 * module's own header, not a neighbouring module's.
 *
 * @param moduleTitle - The module's visible title.
 * @return The status label text for that module, or undefined if it has none.
 */
const statusFor = ( moduleTitle: string ): string | undefined => {
	let node: HTMLElement | null = screen.getByText( moduleTitle );
	// Bounded so a module with no status can't climb out and report a sibling's.
	for ( let depth = 0; node && depth < 4; depth++ ) {
		const text = node.textContent ?? '';
		const found = STATUS_LABELS.find( label => text.includes( label ) );
		if ( found ) {
			return found;
		}
		// eslint-disable-next-line testing-library/no-node-access -- walking from the title out to its header row.
		node = node.parentElement;
	}
	return undefined;
};

describe( 'Jetpack SEO output paused', () => {
	afterEach( () => {
		delete ( window as unknown as { JetpackScriptData?: unknown } ).JetpackScriptData;
	} );

	const openDescription = () => {
		// eslint-disable-next-line testing-library/prefer-user-event -- Match the package's existing disclosure tests without adding a dependency.
		fireEvent.click( screen.getByRole( 'button', { name: 'Front-page description' } ) );
		return screen.findByRole( 'textbox', { name: 'Home page description' } );
	};

	// A filter can switch Jetpack's output off without a plugin; the lock can't depend on the name.
	it.each( [
		[ 'Yoast SEO', 'Paused while Yoast SEO is active.' ],
		[ '', 'Paused on this site.' ],
	] )( 'with "%s" in charge, locks the cards it feeds', async ( plugin, line ) => {
		setPaused( plugin );
		render( <SettingsScreen form={ buildForm( { title_formats_editable: false } ) } /> );

		expect( statusFor( 'Front-page description' ) ).toBe( 'Paused' );
		expect( screen.getByTestId( 'schema' ) ).toHaveAttribute( 'aria-disabled', 'true' );
		expect( screen.getByTestId( 'author' ) ).toHaveAttribute( 'aria-disabled', 'true' );
		await expect( openDescription() ).resolves.toBeDisabled();
		expect( screen.getByText( line ) ).toBeInTheDocument();
		// The description keeps its usual help; the banner carries the cause.
		expect( screen.getByText( /^Shown under your site name/ ) ).toBeInTheDocument();
		// The previews stay visible, read-only, with the same line.
		expect( SocialPreviewsCard.mock.lastCall?.[ 0 ] ).toEqual(
			expect.objectContaining( { paused: true, disabled: true } )
		);
	} );

	it( 'leaves everything alone while Jetpack owns the output', async () => {
		render( <SettingsScreen form={ buildForm() } /> );

		expect( screen.queryByText( /SEO titles, descriptions/ ) ).not.toBeInTheDocument();
		expect( screen.queryByText( /^Paused (while|on)/ ) ).not.toBeInTheDocument();
		expect( screen.getByTestId( 'schema' ) ).not.toHaveAttribute( 'aria-disabled', 'true' );
		expect( SocialPreviewsCard.mock.lastCall?.[ 0 ] ).toEqual(
			expect.objectContaining( { paused: false } )
		);
		await expect( openDescription() ).resolves.toBeEnabled();
	} );
} );

describe( 'Indexing toggle on an unpublished site', () => {
	afterEach( () => {
		jest.useRealTimers();
	} );

	const indexingToggle = () =>
		screen.getByRole( 'switch', { name: /Allow search engines to index this site/i } );

	const visibilityLink = () => screen.queryByRole( 'link', { name: 'Manage site visibility' } );
	const visibilityUrl = 'http://example.com/wp-admin/options-reading.php';

	it.each( [
		[ 'private', { site_is_private: true }, /Your site is private/i ],
		[
			'Coming Soon',
			{ site_is_private: true, site_is_coming_soon: true },
			/Your site is in Coming Soon mode/i,
		],
	] )( 'is disabled, explained and linked when the site is %s', ( _, overrides, help ) => {
		render(
			<SettingsScreen form={ buildForm( { ...overrides, site_visibility_url: visibilityUrl } ) } />
		);

		expect( indexingToggle() ).toHaveAttribute( 'aria-disabled', 'true' );
		expect( indexingToggle() ).toHaveAccessibleDescription( help );
		expect( visibilityLink() ).toHaveAttribute( 'href', visibilityUrl );
		expect( statusFor( 'Site visibility' ) ).toBeUndefined();
	} );

	it.each( [
		[ 'shows', true ],
		[ 'hides', false ],
	] )( '%s the managed-elsewhere tooltip on hover', ( _, locked ) => {
		jest.useFakeTimers();
		render( <SettingsScreen form={ buildForm( { site_is_private: locked } ) } /> );

		// A real pointer enters the toggle's wrapper on its way in and rests there.
		// eslint-disable-next-line testing-library/no-node-access -- the tooltip wrapper has no role or name.
		const wrapper = indexingToggle().closest(
			'[data-base-ui-tooltip-trigger], [data-trigger-disabled]'
		) as Element;
		/* eslint-disable testing-library/prefer-user-event -- Match the package's existing interaction tests without adding a dependency. */
		fireEvent.pointerMove( wrapper, { pointerType: 'mouse' } );
		fireEvent.mouseEnter( wrapper );
		fireEvent.mouseMove( wrapper );
		/* eslint-enable testing-library/prefer-user-event */
		act( () => jest.runAllTimers() );

		expect( Boolean( screen.queryByText( 'Managed in your site visibility settings' ) ) ).toBe(
			locked
		);
	} );

	it( 'is enabled with the usual help text on a public site', () => {
		render( <SettingsScreen form={ buildForm( { site_visibility_url: visibilityUrl } ) } /> );

		expect( indexingToggle() ).not.toHaveAttribute( 'aria-disabled' );
		expect(
			screen.queryByText( /Your site is (private|in Coming Soon)/i )
		).not.toBeInTheDocument();
		expect( visibilityLink() ).not.toBeInTheDocument();
	} );
} );

describe( 'Overview deep link', () => {
	it( 'moves keyboard focus to the linked section', async () => {
		// eslint-disable-next-line jest/prefer-spy-on -- jsdom has no scrollIntoView to spy on.
		Element.prototype.scrollIntoView = jest.fn();
		useSearch.mockReturnValueOnce( { focus: 'visibility' } );
		render( <SettingsScreen form={ buildForm() } /> );

		await waitFor( () =>
			expect( screen.getByRole( 'button', { name: /Site visibility/ } ) ).toHaveFocus()
		);
	} );
} );

describe( 'Settings module completion status', () => {
	afterEach( () => {
		delete ( window as unknown as { JetpackScriptData?: unknown } ).JetpackScriptData;
	} );

	it( 'keeps platform-managed sitemap and canonical controls read-only', async () => {
		render(
			<SettingsScreen
				form={ buildForm( {
					search_engines_visible: true,
					sitemap_active: true,
					sitemap_switchable: false,
					canonical_active: true,
					canonical_switchable: false,
				} ) }
			/>
		);
		expect( screen.getByRole( 'switch', { name: /Generate an XML sitemap/i } ) ).toHaveAttribute(
			'aria-disabled',
			'true'
		);
		// eslint-disable-next-line testing-library/prefer-user-event -- Match the package's existing disclosure tests without adding a dependency.
		fireEvent.click( screen.getByRole( 'button', { name: 'Canonical URLs' } ) );
		await expect(
			screen.findByRole( 'switch', { name: /Add canonical URLs/i } )
		).resolves.toHaveAttribute( 'aria-disabled', 'true' );
		expect( screen.getAllByText( /managed by your hosting platform/i ) ).toHaveLength( 2 );
	} );

	it( 'locks the canonical switch at its saved state while another SEO plugin is active', async () => {
		setPaused( 'Yoast SEO' );
		render(
			<SettingsScreen
				form={ buildForm( { canonical_active: true, canonical_conflicted: true } ) }
			/>
		);
		// eslint-disable-next-line testing-library/prefer-user-event -- Match the package's existing disclosure tests without adding a dependency.
		fireEvent.click( screen.getByRole( 'button', { name: 'Canonical URLs' } ) );
		await expect(
			screen.findByRole( 'switch', { name: /Add canonical URLs/i, checked: true } )
		).resolves.toHaveAttribute( 'aria-disabled', 'true' );
		// Its saved "on" no longer prints a tag, so the header doesn't call it complete.
		expect( statusFor( 'Canonical URLs' ) ).toBe( 'Paused' );
		expect( screen.getAllByText( 'Paused while Yoast SEO is active.' ) ).not.toHaveLength( 0 );
		expect( screen.getByText( /^Points search engines to one preferred URL/ ) ).toBeVisible();
	} );

	// Canonical output only steps aside for a plugin, not for the general switch.
	it( 'keeps the canonical switch live while SEO output is off without a plugin', async () => {
		setPaused( '' );
		render( <SettingsScreen form={ buildForm( { canonical_active: true } ) } /> );
		// eslint-disable-next-line testing-library/prefer-user-event -- Match the package's existing disclosure tests without adding a dependency.
		fireEvent.click( screen.getByRole( 'button', { name: 'Canonical URLs' } ) );
		await expect(
			screen.findByRole( 'switch', { name: /Add canonical URLs/i, checked: true } )
		).resolves.not.toHaveAttribute( 'aria-disabled' );
		expect( statusFor( 'Canonical URLs' ) ).toBe( 'Complete' );
	} );

	describe( 'Site visibility — counts its two toggles', () => {
		it( 'reports not started when neither indexing nor the sitemap is on', () => {
			render( <SettingsScreen form={ buildForm() } /> );
			expect( statusFor( 'Site visibility' ) ).toBe( 'Not started' );
		} );

		it( 'reports in progress when indexing is on but the sitemap is not', () => {
			render( <SettingsScreen form={ buildForm( { search_engines_visible: true } ) } /> );
			expect( statusFor( 'Site visibility' ) ).toBe( 'Incomplete' );
		} );

		it( 'reports complete when both are on', () => {
			render(
				<SettingsScreen
					form={ buildForm( { search_engines_visible: true, sitemap_active: true } ) }
				/>
			);
			expect( statusFor( 'Site visibility' ) ).toBe( 'Complete' );
		} );

		// A sitemap can't be built while indexing is blocked, so a stored-on sitemap
		// preference must not count toward completion until indexing is allowed.
		it( 'does not count a stored sitemap preference while indexing is blocked', () => {
			render(
				<SettingsScreen
					form={ buildForm( { search_engines_visible: false, sitemap_active: true } ) }
				/>
			);
			expect( statusFor( 'Site visibility' ) ).toBe( 'Not started' );
		} );
	} );

	describe( 'binary modules — no partial state', () => {
		it( 'reports canonical URLs as not started when off and complete when on', () => {
			const { unmount } = render( <SettingsScreen form={ buildForm() } /> );
			expect( statusFor( 'Canonical URLs' ) ).toBe( 'Not started' );
			unmount();

			render( <SettingsScreen form={ buildForm( { canonical_active: true } ) } /> );
			expect( statusFor( 'Canonical URLs' ) ).toBe( 'Complete' );
		} );

		it( 'reports the front-page description as not started when empty and complete when set', () => {
			const { unmount } = render( <SettingsScreen form={ buildForm() } /> );
			expect( statusFor( 'Front-page description' ) ).toBe( 'Not started' );
			unmount();

			render(
				<SettingsScreen form={ buildForm( { front_page_description: 'A description.' } ) } />
			);
			expect( statusFor( 'Front-page description' ) ).toBe( 'Complete' );
		} );
	} );

	describe( 'Front-page description character count', () => {
		it( 'counts an empty description as zero, pluralized', () => {
			render( <SettingsScreen form={ buildForm() } /> );
			expect( screen.getByText( '0 characters' ) ).toBeInTheDocument();
		} );

		it( 'uses the singular form for a one-character description', () => {
			render( <SettingsScreen form={ buildForm( { front_page_description: 'x' } ) } /> );
			expect( screen.getByText( '1 character' ) ).toBeInTheDocument();
		} );

		it( 'reports the length of a filled-in description', () => {
			const description = 'A summary of the site.';
			render( <SettingsScreen form={ buildForm( { front_page_description: description } ) } /> );
			expect( screen.getByText( `${ description.length } characters` ) ).toBeInTheDocument();
		} );

		it.each( [
			{ name: '299 letters', description: 'x'.repeat( 299 ), count: 299, atMax: false },
			{ name: '300 letters', description: 'x'.repeat( 300 ), count: 300, atMax: true },
			{
				name: '10 emoji and 280 letters',
				description: '😀'.repeat( 10 ) + 'x'.repeat( 280 ),
				count: 290,
				atMax: true,
			},
		] )( 'says whether the maximum is reached with $name', ( { description, count, atMax } ) => {
			render( <SettingsScreen form={ buildForm( { front_page_description: description } ) } /> );
			const text = screen.getByText( new RegExp( `^${ count } characters` ) );
			expect( text.textContent?.includes( 'Maximum characters reached.' ) ).toBe( atMax );
		} );
	} );

	describe( 'Site verification — one service is enough', () => {
		it( 'reports not started with no codes stored', () => {
			render( <SettingsScreen form={ buildForm() } /> );
			expect( statusFor( 'Site verification' ) ).toBe( 'Not started' );
		} );

		// Deliberate: verifying with a single search engine is the realistic end
		// state, so this module goes straight to complete and never sits at
		// incomplete. Bing rather than Google, to show no single
		// service is privileged.
		it( 'reports complete — not incomplete — with a single service verified', () => {
			render(
				<SettingsScreen
					form={ buildForm( {
						verification: { ...EMPTY_VERIFICATION, bing: 'bing-code' },
					} ) }
				/>
			);
			expect( statusFor( 'Site verification' ) ).toBe( 'Complete' );
		} );
	} );
} );

describe( 'Settings module title icons', () => {
	// The icon must not swallow the title text: the header is how these modules are
	// found by assistive tech, and by every other test in this file.
	it.each( [ 'Site visibility', 'Site verification', 'Canonical URLs', 'Front-page description' ] )(
		'renders %s with its title text and a leading icon',
		moduleTitle => {
			render( <SettingsScreen form={ buildForm() } /> );

			// `getByText` resolves to the title wrapper, whose text content is the title
			// alone — the glyph beside it is a decorative SVG with no role.
			const title = screen.getByText( moduleTitle );

			expect( title ).toBeInTheDocument();
			// eslint-disable-next-line testing-library/no-node-access -- asserting the decorative glyph rendered.
			expect( title.querySelector( 'svg' ) ).toBeInTheDocument();
		}
	);
} );

describe( 'WordPress.com Simple settings', () => {
	/**
	 * Flip the dashboard into WordPress.com Simple mode by seeding the global
	 * `isSimpleSite()` reads, rather than mocking the module — that keeps
	 * `isSimpleSite()` itself in the code path under test.
	 */
	const setSimpleSite = () => {
		( window as unknown as { JetpackScriptData?: unknown } ).JetpackScriptData = {
			site: { host: 'wpcom' },
			seo: { hosting_options_url: 'https://wordpress.com/support/activate-your-plan/' },
		};
	};

	afterEach( () => {
		delete ( window as unknown as { JetpackScriptData?: unknown } ).JetpackScriptData;
	} );

	it.each( [
		[ 'wpcom', true ],
		[ 'wpcom', false ],
		[ 'woa', true ],
		[ 'woa', false ],
		[ 'unknown', true ],
		[ 'unknown', false ],
	] )( 'keeps the canonical switch functional on %s when active is %s', ( host, active ) => {
		( window as unknown as { JetpackScriptData?: unknown } ).JetpackScriptData = {
			site: { host },
		};
		const form = buildForm( { canonical_active: active } );

		render( <SettingsScreen form={ form } /> );
		// eslint-disable-next-line testing-library/prefer-user-event -- Match this file's existing disclosure tests.
		fireEvent.click( screen.getByRole( 'button', { name: 'Canonical URLs' } ) );

		const toggle = screen.getByRole( 'switch', { name: /Add canonical URLs/i, checked: active } );
		expect( toggle ).not.toHaveAttribute( 'aria-disabled' );
		// eslint-disable-next-line testing-library/prefer-user-event -- Exercise the module-switch callback directly.
		fireEvent.click( toggle );

		expect( form.commit ).toHaveBeenCalledWith( { canonical_active: ! active } );
	} );

	it.each( [
		[ 'wpcom', false ],
		[ 'woa', true ],
		[ 'unknown', true ],
	] )(
		'keeps verification codes editable and respects module availability on %s',
		( host, switchable ) => {
			( window as unknown as { JetpackScriptData?: unknown } ).JetpackScriptData = {
				site: { host },
				seo: {
					preload: {
						'/jetpack/v4/seo/overview': { body: { verification_switchable: switchable } },
					},
				},
			};
			const form = buildForm();

			render( <SettingsScreen form={ form } /> );
			// eslint-disable-next-line testing-library/prefer-user-event -- Match this file's existing disclosure tests.
			fireEvent.click( screen.getByRole( 'button', { name: 'Site verification' } ) );

			const input = screen.getByRole( 'textbox', { name: /Yandex/ } );
			expect( input ).toBeEnabled();
			// eslint-disable-next-line testing-library/prefer-user-event -- Exercise the controlled field's change callback directly.
			fireEvent.change( input, { target: { value: 'yandex-code' } } );
			fireEvent.blur( input );
			expect( form.setVerification ).toHaveBeenCalledWith( 'yandex', 'yandex-code' );
			expect( form.commitFields ).toHaveBeenCalledWith( [ 'verification' ] );

			const toggle = screen.queryByRole( 'switch', { name: /Enable site verification/ } );
			expect( toggle !== null ).toBe( switchable );
			if ( toggle ) {
				// eslint-disable-next-line testing-library/prefer-user-event -- Exercise only the module-switch callback.
				fireEvent.click( toggle );
			}
			expect( jest.mocked( form.commit ).mock.calls ).toEqual(
				switchable ? [ [ { verification_tools_active: false } ] ] : []
			);
		}
	);

	it.each( [ true, false ] )(
		'makes the read-only Simple sitemap switch follow indexing, not the module, when indexing is %s',
		searchEnginesVisible => {
			setSimpleSite();
			const form = buildForm( {
				search_engines_visible: searchEnginesVisible,
				sitemap_active: false,
				sitemap_switchable: true,
				sitemap_url: 'https://example.com/sitemap.xml',
			} );

			render( <SettingsScreen form={ form } /> );

			const toggle = screen.getByRole( 'switch', {
				name: /Generate an XML sitemap/i,
				checked: searchEnginesVisible,
			} );
			expect( toggle ).toHaveAttribute( 'aria-disabled', 'true' );
			expect( statusFor( 'Site visibility' ) ).toBe(
				searchEnginesVisible ? 'Complete' : 'Not started'
			);
			expect( toggle ).toHaveAccessibleDescription(
				'WordPress.com manages sitemap generation for this site. Additional hosting features let you turn sitemap generation on or off.'
			);
			expect( screen.getByRole( 'link', { name: /Explore hosting options/ } ) ).toHaveAttribute(
				'href',
				'https://wordpress.com/support/activate-your-plan/'
			);
			expect( screen.queryByRole( 'link', { name: /View sitemap/ } ) ).not.toBeInTheDocument();
			expect( form.commit ).not.toHaveBeenCalled();
		}
	);

	it.each( [ 'woa', 'self-hosted' ] )( 'keeps the sitemap control available on %s', host => {
		( window as unknown as { JetpackScriptData?: unknown } ).JetpackScriptData = {
			site: { host },
		};

		render( <SettingsScreen form={ buildForm( { search_engines_visible: true } ) } /> );

		expect(
			screen.getByRole( 'switch', { name: /Generate an XML sitemap/i } )
		).not.toHaveAttribute( 'aria-disabled' );
		expect(
			screen.queryByText(
				'WordPress.com manages sitemap generation for this site. Additional hosting features let you turn sitemap generation on or off.'
			)
		).not.toBeInTheDocument();
		expect(
			screen.queryByRole( 'link', { name: /Explore hosting options/ } )
		).not.toBeInTheDocument();
	} );
} );

describe( 'Settings module text hierarchy', () => {
	// One rule: the small muted treatment (`body-sm`) is for explainer text attached
	// to a field. A module's own prose is body copy (`body-md`). Pinned because the
	// failure is silent — muted text still renders, it's just harder to read, which
	// is how five modules drifted into it one copy-paste at a time.
	it( 'renders a module description as body copy, not explainer text', () => {
		// Site verification is the one module this suite leaves unmocked, so it's the
		// one whose description actually renders here.
		render( <SettingsScreen form={ buildForm() } /> );

		const description = screen.getByText( /Confirm you own this site/ );
		expect( description.className ).toMatch( /body-md/ );
		expect( description.className ).not.toMatch( /body-sm/ );
		// `body-md` is also `Text`'s default, so the class alone would still pass if the
		// `variant` prop were deleted outright. The `<p>` pins that it's a real paragraph.
		expect( description.tagName ).toBe( 'P' );
	} );
} );

describe( 'Search & social previews', () => {
	// Earlier tests render the card too. Clear their calls so each assertion reads
	// this test's render, and fails if the card isn't rendered at all.
	beforeEach( () => {
		SocialPreviewsCard.mockClear();
	} );

	// The previews show the home page's title, so they are fed the Front page
	// format being edited in Title structure, not only the saved one.
	it( 'passes the Front page title format and the separator to the previews', () => {
		const frontPage = [
			{ type: 'token', value: 'site_name' },
			{ type: 'string', value: ' | ' },
			{ type: 'token', value: 'tagline' },
		] as SettingsResponse[ 'title_formats' ][ string ];

		render(
			<SettingsScreen
				form={ buildForm( { title_formats: { front_page: frontPage }, title_separator: '–' } ) }
			/>
		);

		expect( SocialPreviewsCard.mock.lastCall?.[ 0 ] ).toEqual(
			expect.objectContaining( { frontPageTitleFormat: frontPage, titleSeparator: '–' } )
		);
	} );

	it( 'passes an empty format when the Front page keeps the default title', () => {
		render( <SettingsScreen form={ buildForm() } /> );

		expect( SocialPreviewsCard.mock.lastCall?.[ 0 ] ).toEqual(
			expect.objectContaining( { frontPageTitleFormat: [] } )
		);
	} );

	it( 'keeps the default share image editable in the manual settings', () => {
		const image = { id: 12, src: 'https://example.com/share.jpg', alt_text: 'Share image' };
		const form = buildForm( { default_share_image: image, share_image_preview: image.src } );

		render( <SettingsScreen form={ form } /> );

		const props = SocialPreviewsCard.mock.lastCall?.[ 0 ];
		expect( props ).toEqual(
			expect.objectContaining( {
				defaultImage: image,
				resolvedImage: image.src,
				disabled: false,
			} )
		);
		( props?.onImageChange as ( image: number ) => void )( 34 );
		expect( form.commit ).toHaveBeenCalledWith( { default_share_image: 34 } );
	} );
} );

describe( 'Notification settings inside Site visibility', () => {
	beforeEach( () => {
		( window as unknown as { JetpackScriptData?: unknown } ).JetpackScriptData = {
			seo: { indexnow_available: true },
		};
		IndexnowSettings.mockClear();
	} );

	afterEach( () => {
		delete ( window as unknown as { JetpackScriptData?: unknown } ).JetpackScriptData;
	} );

	it.each( [ false, undefined ] )(
		'does not mount notifications when host availability is %s',
		available => {
			( window as unknown as { JetpackScriptData?: unknown } ).JetpackScriptData = {
				seo: { indexnow_available: available },
			};
			render( <SettingsScreen form={ buildForm() } /> );
			expect( IndexnowSettings ).not.toHaveBeenCalled();
			expect( screen.queryByText( 'notification settings' ) ).not.toBeInTheDocument();
		}
	);

	it( 'places notifications after the sitemap and forwards the parent save state', () => {
		const form = { ...buildForm(), isSaving: true };
		render( <SettingsScreen form={ form } /> );
		expect( IndexnowSettings.mock.lastCall?.[ 0 ] ).toEqual(
			expect.objectContaining( { isSaving: true, onSavingChange: expect.any( Function ) } )
		);
		const sitemap = screen.getByRole( 'switch', { name: /Generate an XML sitemap/i } );
		const notifications = screen.getByText( 'notification settings' );
		expect( sitemap.compareDocumentPosition( notifications ) ).toBe(
			Node.DOCUMENT_POSITION_FOLLOWING
		);
		// eslint-disable-next-line testing-library/no-node-access -- The section anchor owns the inline controls.
		expect( notifications.closest( '#visibility' ) ).not.toBeNull();
	} );

	it( 'locks visibility toggles only while a notification save is in flight', () => {
		render( <SettingsScreen form={ buildForm( { search_engines_visible: true } ) } /> );
		const indexing = screen.getByRole( 'switch', { name: /Allow search engines/i } );
		const sitemap = screen.getByRole( 'switch', { name: /Generate an XML sitemap/i } );
		const onSavingChange = IndexnowSettings.mock.lastCall?.[ 0 ].onSavingChange as (
			saving: boolean
		) => void;
		act( () => onSavingChange( true ) );
		expect( indexing ).toHaveAttribute( 'aria-disabled', 'true' );
		expect( sitemap ).toHaveAttribute( 'aria-disabled', 'true' );
		act( () => onSavingChange( false ) );
		expect( indexing ).not.toHaveAttribute( 'aria-disabled' );
		expect( sitemap ).not.toHaveAttribute( 'aria-disabled' );
	} );
} );

describe( 'Settings and the SEO tools switch', () => {
	afterEach( () => {
		delete ( window as unknown as { JetpackScriptData?: unknown } ).JetpackScriptData;
		routeSeoToolsActive = false;
	} );

	it.each( [ false, true ] )(
		'keeps the module-independent settings when SEO tools active is %s',
		async active => {
			routeSeoToolsActive = active;
			routeForm = buildForm( { search_engines_visible: true } );
			render( <SettingsStage /> );

			expect(
				screen.getByRole( 'switch', { name: 'Generate an XML sitemap' } )
			).toBeInTheDocument();
			expect( screen.getByText( 'google field' ) ).toBeInTheDocument();
			// eslint-disable-next-line testing-library/prefer-user-event -- Existing disclosure-test convention.
			fireEvent.click( screen.getByRole( 'button', { name: 'Canonical URLs' } ) );
			await expect(
				screen.findByRole( 'switch', { name: 'Add canonical URLs to archive pages' } )
			).resolves.toBeInTheDocument();
			expect( screen.queryByTestId( 'schema' ) !== null ).toBe( active );
			expect( screen.queryByText( 'title structure' ) !== null ).toBe( active );
			expect( routeForm.commit ).not.toHaveBeenCalled();
		}
	);

	it( 'drops the tabs, tops Settings with the off notice and ends it with the switch while SEO tools are off', () => {
		routeForm = buildForm();
		render( <SettingsStage /> );

		expect( screen.getByTestId( 'page' ) ).toHaveAttribute( 'data-show-tabs', 'false' );
		const notice = screen.getByTestId( 'seo-tools-off' );
		const googleField = screen.getByText( 'google field' );
		const toggle = screen.getByTestId( 'seo-tools-switch' );
		expect( notice.compareDocumentPosition( googleField ) ).toBe(
			Node.DOCUMENT_POSITION_FOLLOWING
		);
		expect( googleField.compareDocumentPosition( toggle ) ).toBe(
			Node.DOCUMENT_POSITION_FOLLOWING
		);
		expect( toggle ).toHaveAttribute( 'data-active', 'false' );
	} );

	it( 'hides the tabs as soon as SEO tools are being turned off', () => {
		routeSeoToolsActive = true;
		routeForm = buildForm( { seo_tools_active: false } );
		render( <SettingsStage /> );

		expect( screen.getByTestId( 'page' ) ).toHaveAttribute( 'data-show-tabs', 'false' );
	} );

	it.each( [
		[ 'Settings switch', 'seo-tools-switch', true ],
		[ '"Turn on SEO tools" notice button', 'seo-tools-off', false ],
	] )(
		'the %s waits for another setting to save, then saves through the form',
		( _control, testId, active ) => {
			routeSeoToolsActive = active;
			routeForm = { ...buildForm( { seo_tools_active: active } ), isSaving: true };
			const { rerender } = render( <SettingsStage /> );

			expect( screen.getByTestId( testId ) ).toBeDisabled();

			routeForm = { ...routeForm, isSaving: false };
			rerender( <SettingsStage /> );
			// eslint-disable-next-line testing-library/prefer-user-event -- fireEvent keeps this off the @testing-library/user-event devDep.
			fireEvent.click( screen.getByTestId( testId ) );

			expect( routeForm.commit ).toHaveBeenCalledWith( { seo_tools_active: ! active } );
		}
	);

	it( 'keeps the tabs and ends Settings with the switch while SEO tools are on', () => {
		routeSeoToolsActive = true;
		routeForm = buildForm( { seo_tools_active: true } );
		render( <SettingsStage /> );

		expect( screen.getByTestId( 'page' ) ).toHaveAttribute( 'data-show-tabs', 'true' );
		expect(
			screen
				.getByText( 'social previews' )
				.compareDocumentPosition( screen.getByTestId( 'seo-tools-switch' ) )
		).toBe( Node.DOCUMENT_POSITION_FOLLOWING );
		expect( screen.getByTestId( 'seo-tools-switch' ) ).toHaveAttribute( 'data-active', 'true' );
		expect( screen.queryByTestId( 'seo-tools-off' ) ).not.toBeInTheDocument();
	} );

	it( 'leaves the switch out on WordPress.com Simple, which runs SEO tools on every site', () => {
		( window as unknown as { JetpackScriptData?: unknown } ).JetpackScriptData = {
			site: { host: 'wpcom' },
		};
		render( <SettingsScreen form={ buildForm() } /> );

		expect( screen.queryByTestId( 'seo-tools-switch' ) ).not.toBeInTheDocument();
	} );
} );

describe( 'sharing save coordination', () => {
	it.each( [ 'saved', 'rejected' ] )(
		'locks other settings until consent is %s and confirmed',
		async outcome => {
			sharingFetch.mockReset();
			const initial = {
				prevent_sharing: false,
				locked: false,
				privacy_url: '/wp-admin/options-reading.php',
			};
			sharingFetch.mockResolvedValueOnce( initial );
			const form = buildForm( { data_sharing_available: true, search_engines_visible: true } );
			render( <SettingsScreen form={ form } /> );
			const sharing = await screen.findByRole( 'switch', { name: 'Prevent third-party sharing' } );
			await waitFor( () => expect( sharing ).toBeEnabled() );
			let resolveSave!: ( value: unknown ) => void;
			let rejectSave!: ( reason: Error ) => void;
			sharingFetch.mockReturnValueOnce(
				new Promise( ( resolve, reject ) => {
					resolveSave = resolve;
					rejectSave = reject;
				} )
			);
			// eslint-disable-next-line testing-library/prefer-user-event -- Match the package settings tests.
			fireEvent.click( sharing );
			const indexing = screen.getByRole( 'switch', {
				name: 'Allow search engines to index this site',
			} );
			expect( indexing ).toHaveAttribute( 'aria-disabled', 'true' );
			expect( SocialPreviewsCard.mock.lastCall?.[ 0 ] ).toEqual(
				expect.objectContaining( { disabled: true } )
			);
			indexing.click();
			expect( form.commit ).not.toHaveBeenCalled();
			let confirm!: ( value: unknown ) => void;
			sharingFetch.mockReturnValueOnce(
				new Promise( resolve => {
					confirm = resolve;
				} )
			);
			await act( async () => {
				if ( outcome === 'saved' ) {
					resolveSave( { ...initial, prevent_sharing: true } );
				} else {
					rejectSave( new Error( 'Rejected' ) );
				}
			} );
			expect( indexing ).toHaveAttribute( 'aria-disabled', 'true' );
			await act( async () => confirm( outcome === 'saved' ? { crawlers: {} } : initial ) );
			await waitFor( () => expect( indexing ).not.toHaveAttribute( 'aria-disabled' ) );
			// eslint-disable-next-line jest-dom/prefer-checked -- Compare the table's expected state without conditional assertions.
			expect( sharing ).toHaveAttribute( 'aria-checked', String( outcome === 'saved' ) );
			expect( sharingFetch ).toHaveBeenCalledTimes( 3 );
		}
	);
} );
