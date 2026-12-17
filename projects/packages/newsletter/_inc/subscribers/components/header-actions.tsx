import { formatNumber } from '@automattic/number-formatters';
import { DropdownMenu, MenuGroup, MenuItem } from '@wordpress/components';
import { useCallback, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { moreVertical } from '@wordpress/icons';
import { Button } from '@wordpress/ui';
import { getCsvDownloadUrl, recordCsvDownload } from '../lib/csv-export';
import SelfOnlyNudge from './self-only-nudge';
import type { SubscribersExportQuery } from '../data/types';
import type { JetpackBlogId } from '../lib/site';
import type { JSX } from 'react';

type Props = {
	blogId: JetpackBlogId | null;
	exportQuery: SubscribersExportQuery;
	onAddSubscribers: () => void;
	showSelfOnlyNudge: boolean;
	onDismissSelfOnlyNudge: () => void;
	matchingCount: number;
	narrowed: boolean;
	isBulkRemoveRunning: boolean;
	isBulkRemoveEnabled: boolean;
	onRemoveAll: () => void;
	onRemoveMatching: () => void;
};

/**
 * Page-header action row — primary "Add subscribers" CTA and a More menu (Download CSV, and the
 * bulk removals: everyone, or everyone matching the table's search and filters).
 * Page already wraps actions in a Stack with `gap="sm"`, so we don't add an extra wrapper here.
 *
 * @param props                        - Component props.
 * @param props.blogId                 - WP.com blog id, used to build the CSV download URL.
 * @param props.exportQuery            - The table's filters, search and sort, reported by the table, so the CSV matches it.
 * @param props.onAddSubscribers       - Callback to open the Add Subscribers modal (owned by the parent so the empty state can trigger it too).
 * @param props.showSelfOnlyNudge      - Whether to point the self-only nudge at the CTA.
 * @param props.onDismissSelfOnlyNudge - Called when the viewer closes the nudge; the parent owns
 *                                     the state because this row unmounts on a tab hop.
 * @param props.matchingCount          - Subscribers matching the table's search and filters.
 * @param props.narrowed               - Whether a search or filter is on.
 * @param props.isBulkRemoveRunning    - True while a bulk removal runs; the remove items are disabled.
 * @param props.isBulkRemoveEnabled    - Whether WP.com has removal turned on for the site; the remove
 *                                     items are hidden until it does.
 * @param props.onRemoveAll            - Open the confirm dialog for removing everyone.
 * @param props.onRemoveMatching       - Open the confirm dialog for removing the matches.
 * @return Action row.
 */
export default function HeaderActions( {
	blogId,
	exportQuery,
	onAddSubscribers,
	showSelfOnlyNudge,
	onDismissSelfOnlyNudge,
	matchingCount,
	narrowed,
	isBulkRemoveRunning,
	isBulkRemoveEnabled,
	onRemoveAll,
	onRemoveMatching,
}: Props ): JSX.Element {
	const [ ctaAnchor, setCtaAnchor ] = useState< HTMLButtonElement | null >( null );

	return (
		<>
			<Button size="compact" ref={ setCtaAnchor } onClick={ onAddSubscribers }>
				{ __( 'Add subscribers', 'jetpack-newsletter' ) }
			</Button>
			{ showSelfOnlyNudge && (
				<SelfOnlyNudge anchor={ ctaAnchor } onDismiss={ onDismissSelfOnlyNudge } />
			) }
			<DropdownMenu icon={ moreVertical } label={ __( 'More options', 'jetpack-newsletter' ) }>
				{ ( { onClose } ) => (
					<MoreMenuItems
						blogId={ blogId }
						exportQuery={ exportQuery }
						matchingCount={ matchingCount }
						narrowed={ narrowed }
						isBulkRemoveRunning={ isBulkRemoveRunning }
						isBulkRemoveEnabled={ isBulkRemoveEnabled }
						onRemoveAll={ onRemoveAll }
						onRemoveMatching={ onRemoveMatching }
						onClose={ onClose }
					/>
				) }
			</DropdownMenu>
		</>
	);
}

type MoreMenuItemsProps = Pick<
	Props,
	| 'blogId'
	| 'exportQuery'
	| 'matchingCount'
	| 'narrowed'
	| 'isBulkRemoveRunning'
	| 'isBulkRemoveEnabled'
	| 'onRemoveAll'
	| 'onRemoveMatching'
> & {
	onClose: () => void;
};

/**
 * The More menu's items: the CSV download, then the bulk removals.
 *
 * @param props                     - Component props.
 * @param props.blogId              - WP.com blog id, used to build the CSV download URL.
 * @param props.exportQuery         - The table's filters, search and sort.
 * @param props.matchingCount       - Subscribers matching the table's search and filters.
 * @param props.narrowed            - Whether a search or filter is on.
 * @param props.isBulkRemoveRunning - True while a bulk removal runs; the remove items are disabled.
 * @param props.isBulkRemoveEnabled - Whether WP.com has removal turned on for the site; the remove
 *                                  items are hidden until it does.
 * @param props.onRemoveAll         - Open the confirm dialog for removing everyone.
 * @param props.onRemoveMatching    - Open the confirm dialog for removing the matches.
 * @param props.onClose             - Close the menu.
 * @return Menu groups.
 */
function MoreMenuItems( {
	blogId,
	exportQuery,
	matchingCount,
	narrowed,
	isBulkRemoveRunning,
	isBulkRemoveEnabled,
	onRemoveAll,
	onRemoveMatching,
	onClose,
}: MoreMenuItemsProps ): JSX.Element {
	const handleDownload = useCallback( () => {
		const url = blogId ? getCsvDownloadUrl( blogId, exportQuery ) : null;
		if ( url ) {
			recordCsvDownload( exportQuery );
			window.open( url, '_blank', 'noopener,noreferrer' );
		}
		onClose();
	}, [ blogId, exportQuery, onClose ] );

	const handleRemoveMatching = useCallback( () => {
		onRemoveMatching();
		onClose();
	}, [ onRemoveMatching, onClose ] );

	const handleRemoveAll = useCallback( () => {
		onRemoveAll();
		onClose();
	}, [ onRemoveAll, onClose ] );

	return (
		<>
			<MenuGroup>
				<MenuItem disabled={ ! blogId } onClick={ handleDownload }>
					{ __( 'Download as CSV', 'jetpack-newsletter' ) }
				</MenuItem>
			</MenuGroup>
			{ isBulkRemoveEnabled ? (
				<MenuGroup>
					{ narrowed && matchingCount > 0 ? (
						<MenuItem
							isDestructive
							disabled={ isBulkRemoveRunning }
							onClick={ handleRemoveMatching }
						>
							{ sprintf(
								// translators: %s: number of subscribers.
								_n(
									'Remove %s matching subscriber',
									'Remove %s matching subscribers',
									matchingCount,
									'jetpack-newsletter'
								),
								formatNumber( matchingCount )
							) }
						</MenuItem>
					) : null }
					<MenuItem isDestructive disabled={ isBulkRemoveRunning } onClick={ handleRemoveAll }>
						{ __( 'Remove all subscribers', 'jetpack-newsletter' ) }
					</MenuItem>
				</MenuGroup>
			) : null }
		</>
	);
}
