/**
 * External dependencies
 */
import { DrilldownLeafCell } from '@jetpack-premium-analytics/ui';
import {
	AiCompanyDetailLink,
	MetricValue,
	type AiCompanyRecord,
	type DataFormat,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { __ } from '@wordpress/i18n';
import type { Field } from '@jetpack-premium-analytics/externals';

const COUNT_FORMAT: DataFormat = {
	type: 'number',
	options: { decimals: 0, useMultipliers: false },
};

/**
 * DataViews field config for the AI companies records table.
 *
 * @return The field config.
 */
export function getAiCompanyFields(): Field< AiCompanyRecord >[] {
	return [
		{
			id: 'company',
			label: __( 'Company', 'jetpack-premium-analytics-pkg' ),
			enableGlobalSearch: true,
			enableHiding: false,
			getValue: ( { item } ) => item.label,
			render: ( { item } ) =>
				item.parentId ? (
					<DrilldownLeafCell groupLabel={ item.companyLabel }>{ item.label }</DrilldownLeafCell>
				) : (
					<AiCompanyDetailLink companyKey={ item.id }>{ item.label }</AiCompanyDetailLink>
				),
		},
		{
			id: 'requests',
			label: __( 'Crawl requests', 'jetpack-premium-analytics-pkg' ),
			getValue: ( { item } ) => item.requests,
			render: ( { item } ) => (
				<MetricValue value={ item.requests } dataFormat={ COUNT_FORMAT } fontSize="md" />
			),
		},
		{
			id: 'blocked',
			label: __( 'Blocked', 'jetpack-premium-analytics-pkg' ),
			getValue: ( { item } ) => item.blocked,
			render: ( { item } ) => (
				<MetricValue
					value={ item.blocked }
					dataFormat={ COUNT_FORMAT }
					fontSize="md"
					color={ item.blocked > 0 ? 'negative' : 'neutral' }
				/>
			),
		},
	];
}
