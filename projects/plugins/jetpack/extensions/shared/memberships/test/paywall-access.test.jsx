import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { EntityProvider, store as coreStore } from '@wordpress/core-data';
import { createRegistry, RegistryProvider } from '@wordpress/data';
import {
	MANUAL_ACCESS,
	META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS as EMAIL_OFF,
	META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS as ACCESS,
	META_NAME_FOR_POST_TIER_ID_SETTINGS as TIER,
} from '../constants';
import { useAccessLevel } from '../edit';
import { NewsletterAccessRadioButtons } from '../settings';
import SubscribersAffirmation from '../subscribers-affirmation';

jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	...jest.requireActual( '@automattic/jetpack-shared-extension-utils' ),
	useModuleStatus: () => ( { isModuleActive: false } ),
} ) );

function Audience() {
	const level = useAccessLevel( 'post' );
	return (
		<NewsletterAccessRadioButtons accessLevel={ level } stripeConnectUrl={ null } hasTierPlans />
	);
}

const rule = {
	id: 'travel',
	name: 'Itineraries',
	access: 'paid_subscribers',
	tier_id: 42,
	conflict: false,
};
const products = [ { id: 42, title: 'Travel Club' } ];
const counts = { totalSubscribers: 150, paidSubscribers: 20 };

function renderAudience( overrides = {}, defaultCategory = null, children = <Audience /> ) {
	const registry = createRegistry();
	registry.register( coreStore );
	const core = registry.dispatch( coreStore );
	const entity = [ 'postType', 'post', 9 ];
	core.addEntities( [
		{ kind: 'postType', name: 'post', key: 'id', mergedEdits: { meta: true } },
	] );
	const post = {
		id: 9,
		status: 'draft',
		meta: { [ ACCESS ]: 'everybody', [ TIER ]: 7, [ MANUAL_ACCESS ]: false, [ EMAIL_OFF ]: true },
		jetpack_newsletter_access: {
			default_category: defaultCategory,
			rule: { ...rule, ...overrides },
			effective: { access_level: rule.access, tier_id: rule.tier_id },
		},
	};
	core.receiveEntityRecords( 'postType', 'post', post );
	core.finishResolution( 'getEntityRecord', entity );
	const edited = () => registry.select( coreStore ).getEditedEntityRecord( ...entity );
	registry.registerStore( 'core/editor', {
		reducer: () => ( {} ),
		selectors: {
			getCurrentPost: () => post,
			getCurrentPostType: () => 'post',
			isCurrentPostScheduled: () => false,
			getPostEdits: () => registry.select( coreStore ).getEntityRecordEdits( ...entity ) || {},
			getEditedPostAttribute: ( state, key ) => edited()[ key ],
		},
	} );
	registry.registerStore( 'core/block-editor', {
		reducer: () => ( {} ),
		selectors: { getBlocksByName: () => [], getBlocks: () => [] },
	} );
	registry.registerStore( 'jetpack/membership-products', {
		reducer: () => ( {} ),
		selectors: {
			getAccessPreview: () => undefined,
			getNewsletterCategories: () => [],
			getNewsletterCategoriesEnabled: () => false,
			getPostEmailSentState: () => null,
			getAlreadySentPostModifiedInSession: () => false,
			getPublishedWithEmailEnabledInSession: () => false,
			getNewsletterTierProducts: () => products,
			getSubscriberCounts: () => counts,
			isApiStateLoading: () => false,
		},
	} );
	const memberships = registry.dispatch( 'jetpack/membership-products' );
	memberships.finishResolution( 'getNewsletterCategories', [] );
	memberships.finishResolution( 'getPostEmailSentState', [ post.id ] );
	render(
		<RegistryProvider value={ registry }>
			<EntityProvider kind="postType" type="post" id={ 9 }>
				{ children }
			</EntityProvider>
		</RegistryProvider>
	);
	return { edited, edit: changes => act( () => core.editEntityRecord( ...entity, changes ) ) };
}

test( 'shows the inherited tier in the email preview until edits require a new rule check', async () => {
	const { edit } = renderAudience(
		{},
		null,
		<SubscribersAffirmation accessLevel={ rule.access } prePublish />
	);
	await edit( { meta: { [ EMAIL_OFF ]: false } } );
	expect( screen.getByText( /will be emailed to paid subscribers \(Travel Club\)/ ) ).toBeVisible();
	await edit( { tags: [ 9 ] } );
	expect( screen.getByText( 'Checking paywall rules…' ) ).toBeVisible();
	expect( screen.queryByText( /will be emailed/ ) ).not.toBeInTheDocument();
} );

test( 'keeps the rule separate from email edits, manual choices and reset', async () => {
	const { edited, edit } = renderAudience();
	const user = userEvent.setup();
	const inherited = () =>
		screen.getByRole( 'radio', { name: /Use the rule: Paid subscribers .*Travel Club/ } );
	expect( inherited() ).toBeChecked();
	await edit( { meta: { [ EMAIL_OFF ]: false } } );
	expect( edited().meta ).toEqual( {
		[ ACCESS ]: 'everybody',
		[ TIER ]: 7,
		[ MANUAL_ACCESS ]: false,
		[ EMAIL_OFF ]: false,
	} );
	await user.click( screen.getByRole( 'radio', { name: 'Everyone' } ) );
	expect( screen.getByText( 'Set by hand' ) ).toBeVisible();
	expect( edited().meta ).toEqual( {
		[ ACCESS ]: 'everybody',
		[ TIER ]: 0,
		[ MANUAL_ACCESS ]: true,
		[ EMAIL_OFF ]: false,
	} );
	await user.click( inherited() );
	expect( edited().meta ).toEqual( {
		[ ACCESS ]: 'everybody',
		[ TIER ]: 0,
		[ MANUAL_ACCESS ]: false,
		[ EMAIL_OFF ]: false,
	} );
	expect( inherited() ).toBeChecked();
	await user.click( screen.getByRole( 'radio', { name: /^Paid subscribers/ } ) );
	expect( edited().meta ).toMatchObject( {
		[ ACCESS ]: 'paid_subscribers',
		[ TIER ]: 0,
		[ MANUAL_ACCESS ]: true,
	} );
} );

test( 'keeps checking the default category after the first autosave changes status to draft', () => {
	renderAudience( {}, 1 );
	expect( screen.getByText( 'Checking paywall rules…' ) ).toBeVisible();
} );

test( 'keeps the manual audience visible while terms change', async () => {
	const { edit } = renderAudience();
	await userEvent.click( screen.getByRole( 'radio', { name: 'Everyone' } ) );
	await edit( { tags: [ 9 ] } );
	expect( screen.getByText( 'Everyone' ) ).toBeVisible();
	expect( screen.getByText( 'Checking paywall rules…' ) ).toBeVisible();
} );

test( 'pauses audience changes while checking edited categories', async () => {
	const { edited, edit } = renderAudience();
	await edit( { categories: [ 17 ] } );
	expect( screen.getByText( 'Checking paywall rules…' ) ).toBeVisible();
	expect( screen.queryByRole( 'radio' ) ).not.toBeInTheDocument();
	expect( edited().meta[ MANUAL_ACCESS ] ).toBe( false );
} );

test( 'lets an editor override a conflict without presenting the inherited tier as readable', async () => {
	const { edited } = renderAudience( { conflict: true } );
	expect( screen.getByText( /different currencies/ ) ).toBeVisible();
	expect( screen.getByRole( 'radio', { name: /^Paid subscribers/ } ) ).not.toBeChecked();
	expect( screen.queryByText( /Travel Club/ ) ).not.toBeInTheDocument();
	await userEvent.click( screen.getByRole( 'radio', { name: /^Paid subscribers/ } ) );
	expect( edited().meta[ MANUAL_ACCESS ] ).toBe( true );
} );
