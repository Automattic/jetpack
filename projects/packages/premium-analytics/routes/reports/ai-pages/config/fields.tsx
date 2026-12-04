/**
 * External dependencies
 */
import {
	ExternalLink,
	MetricValue,
	type AiPageRecord,
	type DataFormat,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { __ } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import styles from './fields.module.scss';
import type { Field } from '@jetpack-premium-analytics/externals';

const COUNT_FORMAT: DataFormat = {
	type: 'number',
	options: { decimals: 0, useMultipliers: false },
};

/**
 * DataViews field config for the AI pages records table.
 *
 * @return The field config.
 */
export function getAiPageFields(): Field< AiPageRecord >[] {
	return [
		{
			id: 'page',
			label: __( 'Page', 'jetpack-premium-analytics-pkg' ),
			enableGlobalSearch: true,
			enableHiding: false,
			getValue: ( { item } ) => item.label,
			// `buildAiPageRecords` already passed the href through `safeHttpUrl`.
			render: ( { item } ) =>
				item.href ? (
					<ExternalLink href={ item.href } variant="default" className={ styles.page }>
						{ item.label }
					</ExternalLink>
				) : (
					<span className={ styles.page }>{ item.label }</span>
				),
		},
		{
			// Out of the view's columns; lets search match the path of a row that shows a title.
			id: 'path',
			label: __( 'URL', 'jetpack-premium-analytics-pkg' ),
			enableGlobalSearch: true,
			enableSorting: false,
			getValue: ( { item } ) => item.path,
		},
		{
			id: 'requests',
			label: __( 'Requests', 'jetpack-premium-analytics-pkg' ),
			getValue: ( { item } ) => item.requests,
			render: ( { item } ) => (
				<MetricValue value={ item.requests } dataFormat={ COUNT_FORMAT } fontSize="md" />
			),
		},
	];
}
