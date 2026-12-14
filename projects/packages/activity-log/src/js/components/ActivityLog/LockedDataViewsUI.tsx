import { DataViews } from '@wordpress/dataviews';
import { __, _x } from '@wordpress/i18n';
import { funnel, search } from '@wordpress/icons';
import { Stack } from '@wordpress/ui';
import { LockedControl } from '../LockedControl';

/**
 * DataViews' default UI with search and filters locked, for plans without them.
 * It reuses DataViews' class names so the toolbar keeps its layout.
 *
 * @return The toolbar, list and footer.
 */
export function LockedDataViewsUI() {
	const searchLabel = __( 'Search', 'jetpack-activity-log' );

	return (
		<>
			<Stack
				direction="row"
				align="top"
				justify="space-between"
				gap="xs"
				className="dataviews__view-actions"
			>
				<Stack direction="row" justify="start" gap="sm" className="dataviews__search">
					<LockedControl
						name={ searchLabel }
						explanation={ __(
							'Upgrade your plan to search your activity.',
							'jetpack-activity-log'
						) }
						className="jp-activity-log__locked-search"
						size="compact"
						icon={ search }
					>
						{ searchLabel }
					</LockedControl>
					<LockedControl
						name={ _x( 'Filter', 'verb', 'jetpack-activity-log' ) }
						explanation={ __(
							'Upgrade your plan to filter your activity.',
							'jetpack-activity-log'
						) }
						className="jp-activity-log__locked-filter"
						size="compact"
						icon={ funnel }
					/>
				</Stack>
				<Stack direction="row" gap="xs" style={ { flexShrink: 0 } }>
					<DataViews.LayoutSwitcher />
					<DataViews.ViewConfig />
				</Stack>
			</Stack>
			<DataViews.Layout />
			<DataViews.Footer />
		</>
	);
}
