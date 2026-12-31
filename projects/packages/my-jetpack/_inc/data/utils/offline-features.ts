import { getScriptData } from '@automattic/jetpack-script-data';

export const isOfflineFeatures = (): boolean =>
	Boolean( window?.myJetpackInitialState?.isOfflineFeatures );

export const getOfflineFeaturesSeed = (): OfflineFeaturesSeed | undefined =>
	( getScriptData()?.myJetpack as OfflineFeaturesScriptData | undefined )?.offlineFeatures;

// Undefined when the page load sent no list, so nothing can be told about a page.
export const getAvailableAdminPages = (): string[] | undefined =>
	isOfflineFeatures()
		? getOfflineFeaturesSeed()?.mainFeatures.available_admin_pages
		: ( getScriptData()?.myJetpack as OfflineFeaturesScriptData | undefined )?.availableAdminPages;
