import { beforeEach, describe, expect, jest, test } from '@jest/globals';

const mockStore = jest.fn();
const mockGetContext = jest.fn();
const mockGetConfig = jest.fn();

await jest.unstable_mockModule( '@wordpress/interactivity', () => ( {
	store: mockStore,
	getContext: mockGetContext,
	getConfig: mockGetConfig,
	getElement: jest.fn(),
	withSyncEvent: callback => callback,
	withScope: callback => callback,
} ) );

const ERROR_TYPES = {
	is_required: 'This field is required.',
	invalid_form: 'Please fill out the form correctly.',
	invalid_form_empty: 'The form you are trying to submit is empty.',
};

/**
 * Build a form field as it sits in the `jetpack/form` context.
 *
 * @param {string} id        - Field id.
 * @param {object} overrides - Properties to override.
 * @return {object} The field.
 */
const field = ( id, overrides = {} ) => ( {
	id,
	label: id,
	type: 'text',
	value: '',
	error: 'yes',
	...overrides,
} );

/**
 * Build a form context from a list of fields.
 *
 * @param {Array}  fields - Fields in the form.
 * @param {object} extra  - Extra context properties.
 * @return {object} The context.
 */
const formContext = ( fields, extra = {} ) => ( {
	formHash: 'test-form',
	showErrors: true,
	fields: Object.fromEntries( fields.map( f => [ f.id, f ] ) ),
	...extra,
} );

describe( 'Form View - form error message', () => {
	let state;

	beforeEach( async () => {
		jest.resetModules();
		mockStore.mockReset();
		mockGetContext.mockReset();
		mockGetConfig.mockReset();

		mockGetConfig.mockReturnValue( { error_types: ERROR_TYPES } );

		const stores = [];
		mockStore.mockImplementation( ( namespace, definition = {} ) => {
			stores.push( { namespace, definition } );
			return {
				state: definition.state ?? {},
				actions: definition.actions ?? {},
				callbacks: definition.callbacks ?? {},
			};
		} );

		await import( '../../../../src/modules/form/view.js' );

		state = stores.find(
			( { namespace, definition } ) =>
				namespace === 'jetpack/form' &&
				definition.state &&
				'getFormErrorMessage' in definition.state
		).definition.state;
	} );

	test( 'says the form is empty when every field of an optional-only form is blank', () => {
		mockGetContext.mockReturnValue( formContext( [ field( 'g1-name' ), field( 'g1-email' ) ] ) );

		expect( state.isFormValid ).toBe( false );
		expect( state.getFormErrorMessage ).toBe( ERROR_TYPES.invalid_form_empty );
	} );

	test( 'says the form is empty when required fields are all blank', () => {
		mockGetContext.mockReturnValue(
			formContext( [
				field( 'g1-name', { error: 'is_required' } ),
				field( 'g1-email', { error: 'is_required' } ),
			] )
		);

		expect( state.getFormErrorMessage ).toBe( ERROR_TYPES.invalid_form_empty );
	} );

	test( 'keeps the general message once any visible field has a value', () => {
		mockGetContext.mockReturnValue(
			formContext( [
				field( 'g1-name', { value: 'Roo' } ),
				field( 'g1-email', { error: 'is_required' } ),
			] )
		);

		expect( state.getFormErrorMessage ).toBe( ERROR_TYPES.invalid_form );
	} );

	test( 'keeps the general message for an empty multistep form', () => {
		mockGetContext.mockReturnValue(
			formContext(
				[ field( 'g1-name', { step: 1, error: 'is_required' } ), field( 'g1-email', { step: 2 } ) ],
				{ isMultiStep: true, maxSteps: 2, currentStep: 1 }
			)
		);

		expect( state.getFormErrorMessage ).toBe( ERROR_TYPES.invalid_form );
	} );
} );
