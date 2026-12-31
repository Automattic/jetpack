import type { DashboardContext } from '../types';
import type { Threat } from '@automattic/jetpack-scan';

/** A threat as the dashboard's PHP shapes it, with the plugin's own name and directory icon. */
export type ScanThreat = Omit< Threat, 'extension' | 'severity' > & {
	/** Null when the free vulnerability check reports no severity. */
	severity?: number | null;
	source?: string | null;
	/** The id a fixed threat had while it was active; null when Scan didn't keep it. */
	originalId?: number | null;
	context?: { line: number; code: string }[];
	vulnerabilities?: { id?: string; title?: string; source?: string }[];
	/** The table and row a database threat was found in. */
	database?: {
		table: string;
		pkColumn?: string | null;
		pkValue?: string | number | null;
		details?: Record< string, unknown >;
	} | null;
	extension?: Threat[ 'extension' ] & {
		icon?: string | null;
		/** Whether the installed plugin or theme is in use; `parent` is the active theme's parent. */
		state?: 'active' | 'inactive' | 'parent' | null;
		/** Admin links for the current user, and whether the dashboard can delete it, each only when it applies. */
		actions?: { update?: string; deactivate?: string; delete?: boolean; details?: string };
	};
};

export type ScanState = {
	hasPlan: boolean;
	/** Background scans continue, but the host only offers self-serve Scan with an upgrade. */
	upgradeOnly?: boolean;
	/** False when the host doesn't let the site ignore threats. */
	canIgnore?: boolean;
	/** Whether the user may see the site's code; false under DISALLOW_FILE_EDIT or DISALLOW_FILE_MODS. */
	canViewFiles?: boolean;
	/** Where to set Scan's server credentials with a plan, or to buy Scan without one; empty when credentials aren't needed or the site can't buy a plan. */
	url: string;
	/** False where the host lets Scan auto-fix threats without server credentials. Only with a plan. */
	needsCredentials?: boolean;
	/** Whether Scan has server credentials to auto-fix with; null when unknown. Only when they're needed. */
	hasCredentials?: boolean | null;
	/** Which upsell copy this site sees, without Scan. */
	upsellVariant?: number;
	/** Whether a filter chose `upsellVariant`, so it's shown without rotating. */
	upsellVariantForced?: boolean;
	error?: boolean;
	/** False when the site owner turned off the free daily vulnerability check. */
	checksEnabled?: boolean;
	scanning?: boolean;
	lastChecked?: string | null;
	/** Whether the last scan started but failed, so `lastChecked` is when it tried, not when it vouched for the site. */
	lastScanFailed?: boolean;
	/** How far a running scan has got, as a percentage, when Scan reports it. */
	progress?: number | null;
	/** Plugins and themes the last check covered at their installed version. */
	pluginsChecked?: number;
	themesChecked?: number;
	/** Every plugin and theme installed now, which a scan about to run will check. */
	pluginsInstalled?: number;
	themesInstalled?: number;
	threats?: ScanThreat[];
	/** Threats the site ignored, once fetched from Scan history. */
	ignored?: ScanThreat[];
};

/** Undefined when PHP registered no Scan section. */
export type ScanContext = DashboardContext< ScanState | undefined >;
