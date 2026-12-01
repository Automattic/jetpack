/**
 * External dependencies
 */
import { DrilldownLeafCell } from '@jetpack-premium-analytics/ui';
import {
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
 * None of them sorts: sorting the tree would pull the bots away from their company.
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
			enableSorting: false,
			getValue: ( { item } ) => item.label,
			render: ( { item } ) =>
				item.parentId ? (
					<DrilldownLeafCell groupLabel={ item.companyLabel }>{ item.label }</DrilldownLeafCell>
				) : (
					item.label
				),
		},
		{
			id: 'requests',
			label: __( 'Crawl requests', 'jetpack-premium-analytics-pkg' ),
			enableSorting: false,
			getValue: ( { item } ) => item.requests,
			render: ( { item } ) => (
				<MetricValue value={ item.requests } dataFormat={ COUNT_FORMAT } fontSize="md" />
			),
		},
		{
			id: 'blocked',
			label: __( 'Blocked', 'jetpack-premium-analytics-pkg' ),
			enableSorting: false,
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
