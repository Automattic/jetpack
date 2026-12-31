import { beforeEach, describe, expect, jest, test } from '@jest/globals';

const mockStore = jest.fn( ( namespace, config ) => config );
const mockGetContext = jest.fn();

await jest.unstable_mockModule( '@wordpress/interactivity', () => ( {
	store: mockStore,
	getContext: mockGetContext,
	getConfig: jest.fn( () => ( {} ) ),
	withSyncEvent: callback => callback,
} ) );

await import( '../../../../src/modules/form-step-navigation/view.js' );
const { clearVisibilityMemo } =
	await import( '../../../../src/modules/form/conditional-visibility.js' );

const { actions } = mockStore.mock.calls[ 0 ][ 1 ];

const showOrderWhenReasonIsOrder = {
	enabled: true,
	action: 'show',
	logicalOperator: 'all',
	groups: [
		{ logicalOperator: 'all', rules: [ { field: 'reason', operator: 'is', value: 'Order' } ] },
	],
};

const makeContext = ( reason, conditionalLogic ) => ( {
	formHash: 'a',
	currentStep: 1,
	maxSteps: 2,
	showErrors: false,
	conditionalLogic,
	fields: {
		reason: { id: 'reason', step: 1, value: reason, error: 'yes' },
		order: { id: 'order', step: 1, value: '', error: 'is_required' },
		message: { id: 'message', step: 2, value: '', error: 'is_required' },
	},
} );

describe( 'nextStep', () => {
	beforeEach( clearVisibilityMemo );

	const conditional = {
		types: { reason: 'text', order: 'text', message: 'text' },
		logic: { order: showOrderWhenReasonIsOrder },
	};

	test.each( [
		[ 'goes on when the empty required field is hidden', 'Other', conditional, 2, false ],
		[ 'stays when the empty required field is shown', 'Order', conditional, 1, true ],
		[ 'stays when the form has no conditional logic', 'Other', [], 1, true ],
	] )( '%s', ( _name, reason, conditionalLogic, currentStep, showErrors ) => {
		const context = makeContext( reason, conditionalLogic );
		mockGetContext.mockReturnValue( context );

		actions.nextStep( { preventDefault: jest.fn() } );

		expect( context ).toMatchObject( { currentStep, showErrors } );
	} );
} );
