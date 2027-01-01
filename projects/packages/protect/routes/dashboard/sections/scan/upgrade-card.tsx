import { cloneElement, useCallback, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { shield } from '@wordpress/icons';
import { useSearch } from '@wordpress/route';
import { ButtonLink, Stack, Text } from '@wordpress/ui';
import { CardRow, ProtectCard } from '../../components/card';
import { recordEvent, recordViewOnce } from '../../data/tracks';
import { parseThreatIds, REPORT_PARAM } from './group-threats';

// Keep the shield at the standard card size when the longer heading wraps.
const scanShield = cloneElement( shield, { style: { ...shield.props.style, flexShrink: 0 } } );

/**
 * The host already scans the site. Only self-serve features require an upgrade.
 *
 * @param props     - Component props.
 * @param props.url - Plan upgrade URL, empty on sites that can't buy a plan, such as agency-managed ones.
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
		recordEvent( 'jetpack_protect_scan_upgrade_click', { location, use_beacon: true } );
	}, [ location ] );

	return (
		<ProtectCard
			icon={ scanShield }
			title={ __( 'WordPress.com scans your site every day.', 'jetpack-protect-pkg' ) }
		>
			<CardRow>
				<Stack direction="column" align="start" gap="sm">
					<Text variant="body-md">
						{ __(
							'Business adds on-demand scans, detailed results, and scan history.',
							'jetpack-protect-pkg'
						) }
						{ ! url && ' ' + __( 'Ask the site owner to upgrade.', 'jetpack-protect-pkg' ) }
					</Text>
					{ url && (
						<ButtonLink href={ url } onClick={ onUpgrade } size="compact">
							{ __( 'Upgrade to Business', 'jetpack-protect-pkg' ) }
						</ButtonLink>
					) }
				</Stack>
			</CardRow>
		</ProtectCard>
	);
}
