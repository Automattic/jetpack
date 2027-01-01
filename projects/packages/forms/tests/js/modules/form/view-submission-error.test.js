import { beforeEach, describe, expect, jest, test } from '@jest/globals';

const mockStore = jest.fn();
const mockGetContext = jest.fn();
const mockGetElement = jest.fn();

await jest.unstable_mockModule( '@wordpress/interactivity', () => ( {
	store: mockStore,
	getContext: mockGetContext,
	getConfig: () => ( { error_types: { is_required: 'This field is required.' } } ),
	getElement: mockGetElement,
	withSyncEvent: callback => callback,
	withScope: callback => callback,
} ) );

const SUBMISSION_ERROR = 'An error occurred. Please try again later.';

describe( 'Form View - submission error', () => {
	let form;
	let context;

	beforeEach( async () => {
		jest.resetModules();
		mockStore.mockImplementation( ( namespace, definition = {} ) => {
			if ( definition.state && 'showSubmissionError' in definition.state ) {
				form = definition;
			}
			return { state: {}, actions: {}, callbacks: {}, ...definition };
		} );
		await import( '../../../../src/modules/form/view.js' );

		context = {
			formHash: 'test-form',
			showErrors: true,
			submissionError: SUBMISSION_ERROR,
			fields: { email: { id: 'email', type: 'email', value: 'a@example.com', error: 'yes' } },
		};
		mockGetContext.mockImplementation( () => context );
	} );

	test( 'gives way to the validation error when the next attempt is invalid', () => {
		context.isSingleInputForm = true;
		context.fieldId = 'email';
		context.fields.email.value = '';
		context.fields.email.error = 'is_required';

		form.actions.onFormSubmit( { preventDefault: jest.fn(), stopPropagation: jest.fn() } ).next();

		expect( form.state.errorMessage ).toBe( 'This field is required.' );
	} );

	test( 'does not take focus again when a field is edited back to a valid value', () => {
		const focus = jest.fn();
		mockGetElement.mockReturnValue( { ref: { focus } } );

		form.callbacks.focusOnSubmissionError();
		context.fields.email.error = 'invalid_email';
		form.callbacks.focusOnSubmissionError();
		context.fields.email.error = 'yes';
		form.callbacks.focusOnSubmissionError();

		expect( focus ).toHaveBeenCalledTimes( 1 );
	} );
} );
