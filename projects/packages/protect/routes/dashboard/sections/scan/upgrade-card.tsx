import { useCallback, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { backup, listView, search, shield } from '@wordpress/icons';
import { useSearch } from '@wordpress/route';
import { ButtonLink, Stack, Text } from '@wordpress/ui';
import { CardRow, ProtectCard } from '../../components/card';
import { FeatureList } from '../../components/feature-upsell';
import { recordEvent, recordViewOnce } from '../../data/tracks';
import { parseThreatIds, REPORT_PARAM } from './group-threats';

/**
 * The host already scans the site. Only self-serve features require an upgrade.
 *
 * @param props     - Component props.
 * @param props.url - Plan upgrade URL, empty for users who cannot purchase.
 * @return The same Scan card on Overview and Settings.
 */
export default function ScanUpgradeCard( { url }: { url: string } ) {
	const params: Record< string, unknown > = useSearch( { from: '/' as never, strict: false } );
	const tab = params.tab === 'settings' ? 'settings' : 'overview';
	const location = parseThreatIds( params[ REPORT_PARAM ] ).length ? 'alert' : tab;

	useEffect( () => {
		recordViewOnce( 'jetpack_protect_scan_upgrade_view', { location } );
	}, [ location ] );

	const onUpgrade = useCallback( () => {
		recordEvent( 'jetpack_protect_scan_upgrade_click', { location } );
	}, [ location ] );

	return (
		<ProtectCard
			icon={ shield }
			title={ __( 'Scan', 'jetpack-protect-pkg' ) }
			description={ __( 'WordPress.com scans your site every day.', 'jetpack-protect-pkg' ) }
		>
			<CardRow>
				<Stack direction="column" gap="md">
					<Text variant="body-md" className="jp-protect-feature-upsell__heading">
						{ __( 'See your scan results and scan whenever you want', 'jetpack-protect-pkg' ) }
					</Text>
					<FeatureList
						features={ [
							[
								search,
								__( 'Scan on demand', 'jetpack-protect-pkg' ),
								__( 'Run a scan at any time.', 'jetpack-protect-pkg' ),
							],
							[
								listView,
								__( 'Detailed results', 'jetpack-protect-pkg' ),
								__( 'See what each scan found.', 'jetpack-protect-pkg' ),
							],
							[
								backup,
								__( 'Scan history', 'jetpack-protect-pkg' ),
								__( 'Look back at previous scans.', 'jetpack-protect-pkg' ),
							],
						] }
					/>
				</Stack>
			</CardRow>
			<CardRow className="jp-protect-scan-upgrade">
				<Text variant="body-md">
					{ url
						? __(
								'Upgrade to Business to run scans on demand and view detailed results.',
								'jetpack-protect-pkg'
							)
						: __(
								'Self-serve Scan is available on the Business plan. Ask the site owner to upgrade.',
								'jetpack-protect-pkg'
							) }
				</Text>
				{ url && (
					<ButtonLink
						href={ url }
						onClick={ onUpgrade }
						className="jp-protect-scan-upgrade__button"
					>
						{ __( 'Upgrade to Business', 'jetpack-protect-pkg' ) }
					</ButtonLink>
				) }
			</CardRow>
		</ProtectCard>
	);
}
