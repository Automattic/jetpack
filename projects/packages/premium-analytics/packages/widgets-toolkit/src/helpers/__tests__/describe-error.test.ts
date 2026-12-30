/**
 * External dependencies
 */
import { StatsResponseShapeError } from '@jetpack-premium-analytics/data';
/**
 * Internal dependencies
 */
import { describeError } from '../describe-error';

const RETRY_DESCRIPTION = "We couldn't load device data. Please try again in a moment.";

describe( 'describeError', () => {
	it( 'describes an unusable response without offering a retry', () => {
		const descriptor = describeError( new StatsResponseShapeError( 'bad shape' ), {
			retryDescription: RETRY_DESCRIPTION,
			onRetry: jest.fn(),
		} );

		expect( descriptor ).toEqual( {
			description: 'This data is unavailable right now.',
		} );
		expect( descriptor ).not.toHaveProperty( 'actions' );
	} );

	it( 'describes a 403 as a neutral error without actions', () => {
		const descriptor = describeError(
			{ error: 'unauthorized', status: 403 },
			{ retryDescription: RETRY_DESCRIPTION, onRetry: jest.fn() }
		);

		expect( descriptor ).toEqual( {
			description: "You don't have access to this data.",
		} );
		expect( descriptor ).not.toHaveProperty( 'actions' );
	} );

	it.each( [
		[
			'names the first day the plan covers',
			{ feature: 'history', earliest_date: '2026-11-22' },
			'Your plan includes this data from November 22, 2026. Upgrade to access your full history.',
		],
		[
			'falls back when the refusal names no day',
			{ feature: 'utm' },
			"Your plan doesn't include this data. Upgrade to access it.",
		],
		[
			'falls back when the refusal carries no data',
			undefined,
			"Your plan doesn't include this data. Upgrade to access it.",
		],
	] )( 'tells a plan refusal apart from a 403: %s', ( _, data, description ) => {
		expect(
			describeError(
				{ error: 'jetpack_stats_requires_plan', data, status: 403 },
				{ retryDescription: RETRY_DESCRIPTION, onRetry: jest.fn() }
			)
		).toEqual( { description } );
	} );

	it( 'keeps a no_connection 403 retryable — a broken connection can heal', () => {
		const onRetry = jest.fn();
		const descriptor = describeError(
			{ error: 'no_connection', status: 403 },
			{ retryDescription: RETRY_DESCRIPTION, onRetry }
		);

		expect( descriptor.description ).toBe( RETRY_DESCRIPTION );
		expect( descriptor.actions ).toEqual( [ { label: 'Retry', onClick: onRetry } ] );
	} );

	it( 'describes a generic failure with the retryable copy and a retry action', () => {
		const onRetry = jest.fn();
		const descriptor = describeError(
			{ status: 500 },
			{ retryDescription: RETRY_DESCRIPTION, onRetry }
		);

		expect( descriptor.description ).toBe( RETRY_DESCRIPTION );
		expect( descriptor.actions ).toEqual( [ { label: 'Retry', onClick: onRetry } ] );
	} );

	it( 'keeps an unexpected 404 retryable', () => {
		const onRetry = jest.fn();
		const descriptor = describeError(
			{ status: 404 },
			{ retryDescription: RETRY_DESCRIPTION, onRetry }
		);

		expect( descriptor.actions ).toEqual( [ { label: 'Retry', onClick: onRetry } ] );
	} );

	it( 'tells a store waiting for its analytics tables that its data is being prepared, with a retry', () => {
		const onRetry = jest.fn();
		const descriptor = describeError(
			{ code: 'woocommerce_analytics_tables_not_ready', data: { status: 503 }, status: 503 },
			{ retryDescription: RETRY_DESCRIPTION, onRetry }
		);

		expect( descriptor.description ).toBe(
			'Your store data is still being prepared. Please try again in a minute.'
		);
		expect( descriptor.actions ).toEqual( [ { label: 'Retry', onClick: onRetry } ] );
	} );

	it( 'explains an outdated analytics schema without a retry, which cannot help', () => {
		const descriptor = describeError(
			{ code: 'woocommerce_analytics_schema_outdated', data: { status: 400 }, status: 400 },
			{ retryDescription: RETRY_DESCRIPTION, onRetry: jest.fn() }
		);

		expect( descriptor ).toEqual( {
			description: "This report will be available after your store's next order or product update.",
		} );
	} );

	it( 'returns the retryable descriptor when there is no error — widgets call it on every render', () => {
		const onRetry = jest.fn();

		for ( const noError of [ null, undefined ] ) {
			const descriptor = describeError( noError, {
				retryDescription: RETRY_DESCRIPTION,
				onRetry,
			} );

			expect( descriptor.description ).toBe( RETRY_DESCRIPTION );
			expect( descriptor.actions ).toEqual( [ { label: 'Retry', onClick: onRetry } ] );
		}
	} );
} );
