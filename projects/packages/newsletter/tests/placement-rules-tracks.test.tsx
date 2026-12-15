/* eslint-disable testing-library/prefer-user-event -- user-event is not a dependency of this package. */
import analytics from '@automattic/jetpack-analytics';
import { getSiteType } from '@automattic/jetpack-script-data';
import { fireEvent, render, screen } from '@testing-library/react';
import { getNewsletterScriptData } from '../src/settings/script-data';
import {
	DEFAULT_RULES,
	RULES_SETTING_BY_PLACEMENT,
} from '../src/settings/sections/placement-rules';
import { SubscriptionsSection } from '../src/settings/sections/subscriptions-section';
import { useRuleTaxonomies } from '../src/settings/sections/term-rules-field';
import type { NewsletterScriptData, NewsletterSettings } from '../src/settings/types';

jest.mock( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: { tracks: { recordEvent: jest.fn() } },
} ) );
jest.mock( '@automattic/jetpack-script-data' );
jest.mock( '../src/settings/script-data' );
jest.mock( '../src/settings/sections/term-rules-field', () => ( {
	useRuleTaxonomies: jest.fn(),
} ) );

const forms = [
	{ form: 'overlay', key: 'jetpack_subscribe_overlay_enabled' },
	{ form: 'modal', key: 'sm_enabled' },
	{ form: 'floating_button', key: 'jetpack_subscribe_floating_button_enabled' },
] as const;

const renderRules = (
	{ form, key }: ( typeof forms )[ number ],
	editable = false,
	canSendTracks = true
) => {
	jest.mocked( getNewsletterScriptData ).mockReturnValue( {
		formRulesEnabled: true,
		subscribeFormRulesSupported: editable,
		canSendTracks,
	} as NewsletterScriptData );
	const data = {
		[ key ]: true,
		[ RULES_SETTING_BY_PLACEMENT[ form ] ]: DEFAULT_RULES[ form ],
	} as NewsletterSettings;
	const props = {
		data,
		savedData: data,
		onChange: jest.fn(),
		onSaveRules: jest.fn(),
		onSave: jest.fn(),
		isSaving: false,
		hasChanges: false,
		isNewsletterEnabled: true,
	};
	const { rerender } = render( <SubscriptionsSection { ...props } /> );
	fireEvent.click( screen.getByRole( 'link', { name: 'Edit rules' } ) );
	return { rerender: () => rerender( <SubscriptionsSection { ...props } data={ { ...data } } /> ) };
};

describe( 'Edit rules Tracks events', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		jest.mocked( getSiteType ).mockReturnValue( 'woa' );
		jest.mocked( useRuleTaxonomies ).mockReturnValue( [] );
		jest.spyOn( window, 'open' ).mockReturnValue( null );
	} );

	afterEach( () => {
		jest.restoreAllMocks();
	} );

	it.each( forms )(
		'counts each editable $form open once, after taxonomies load',
		async placement => {
			jest.mocked( useRuleTaxonomies ).mockReturnValue( null );
			const { rerender } = renderRules( placement, true );
			expect( analytics.tracks.recordEvent ).not.toHaveBeenCalled();

			jest.mocked( useRuleTaxonomies ).mockReturnValue( [] );
			rerender();
			const cancel = await screen.findByRole( 'button', { name: 'Cancel' } );
			rerender();
			fireEvent.click( cancel );
			expect( analytics.tracks.recordEvent ).toHaveBeenCalledTimes( 1 );
			expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
				'jetpack_newsletter_form_rules_open',
				{ form: placement.form, site_type: 'woa' }
			);

			fireEvent.click( screen.getByRole( 'link', { name: 'Edit rules' } ) );
			expect( analytics.tracks.recordEvent ).toHaveBeenCalledTimes( 2 );
		}
	);

	it.each( forms )( 'counts one read-only $form open and each upgrade click', async placement => {
		renderRules( placement );
		const upgrade = await screen.findByRole( 'button', { name: 'Upgrade to Business' } );
		fireEvent.click( upgrade );
		fireEvent.click( upgrade );
		fireEvent.click( screen.getByText( 'Close' ) );

		const properties = { form: placement.form, site_type: 'woa' };
		expect( jest.mocked( analytics.tracks.recordEvent ).mock.calls ).toEqual( [
			[ 'jetpack_newsletter_form_rules_open', properties ],
			[ 'jetpack_newsletter_form_rules_upgrade_click', properties ],
			[ 'jetpack_newsletter_form_rules_upgrade_click', properties ],
		] );
		expect( window.open ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'still opens Plans when tracking is disabled', async () => {
		renderRules( forms[ 0 ], false, false );
		fireEvent.click( await screen.findByRole( 'button', { name: 'Upgrade to Business' } ) );
		expect( window.open ).toHaveBeenCalledTimes( 1 );
		expect( analytics.tracks.recordEvent ).not.toHaveBeenCalled();
	} );
} );
