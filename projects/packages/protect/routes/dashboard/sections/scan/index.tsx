import ScanInspector from './inspector';
import ScanCard from './scan-card';
import ScanSettingsCard from './settings-card';
import { THREAT_PARAM } from './store';
import ScanUpgradeCard from './upgrade-card';
import type { ProtectSection } from '../types';
import type { ScanContext, ScanState } from './types';

/**
 * The Overview's Scan card, once PHP has printed the Scan state.
 *
 * @param props         - The dashboard context.
 * @param props.state   - The Scan section's state.
 * @param props.openTab - Switches dashboard tabs.
 * @return The card.
 */
function ScanOverviewCard( { state, openTab }: ScanContext ) {
	if ( state?.upgradeOnly ) {
		return <ScanUpgradeCard url={ state.url } />;
	}
	return state ? <ScanCard openTab={ openTab } /> : null;
}

const section: ProtectSection< ScanState | undefined > = {
	key: 'scan',
	OverviewCard: ScanOverviewCard,
	SettingsCard: ScanSettingsCard,
	inspector: { param: THREAT_PARAM, Panel: ScanInspector },
};

export default section;
