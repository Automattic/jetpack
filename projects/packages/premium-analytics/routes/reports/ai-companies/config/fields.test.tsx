/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
/**
 * Internal dependencies
 */
import { getMockRouteLinkUrl } from '../../../../tests/js/route-test-utils';
import { getAiCompanyFields } from './fields';
import type { AiCompanyRecord } from '@jetpack-premium-analytics/widgets-toolkit';

jest.mock(
	'@wordpress/route',
	() => jest.requireActual( '../../../../tests/js/route-test-utils' ).mockWordPressRoute
);

const ROWS: AiCompanyRecord[] = [
	{ id: 'openai', label: 'OpenAI', requests: 400, blocked: 12 },
	{
		id: 'openai/GPTBot',
		parentId: 'openai',
		companyLabel: 'OpenAI',
		label: 'GPTBot',
		requests: 300,
		blocked: 12,
	},
	{ id: 'other', label: 'Other', requests: 20, blocked: 0 },
	{ id: 'unknown', label: 'Unattributed', requests: 50, blocked: 0 },
];

describe( 'getAiCompanyFields', () => {
	it( 'links a company to its page, and not a bot, the overflow or the unowned bots', () => {
		const [ company ] = getAiCompanyFields();
		// eslint-disable-next-line testing-library/render-result-naming-convention -- `render` is the DataViews field render component.
		const CompanyField = company.render;

		if ( ! CompanyField ) {
			throw new Error( 'The company field has no render component' );
		}

		render(
			<>
				{ ROWS.map( item => (
					<CompanyField key={ item.id } item={ item } field={ company as never } />
				) ) }
			</>
		);

		expect( screen.getAllByRole( 'link' ) ).toHaveLength( 1 );
		expect( getMockRouteLinkUrl( screen.getByRole( 'link', { name: 'OpenAI' } ) ).pathname ).toBe(
			'/report/ai-company/openai'
		);
	} );
} );
