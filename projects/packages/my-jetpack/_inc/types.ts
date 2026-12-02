import {
	JETPACK_MODULES,
	JETPACK_PRODUCTS_WITH_CARD,
	JETPACK_PRODUCTS_WITHOUT_CARD,
} from './constants';
import type { MyJetpackScriptData } from '@automattic/jetpack-script-data';

export type JetpackProductWithCard = ( typeof JETPACK_PRODUCTS_WITH_CARD )[ number ];

export type JetpackProductWithoutCard = ( typeof JETPACK_PRODUCTS_WITHOUT_CARD )[ number ];

export type JetpackProductSlug = JetpackProductWithCard | JetpackProductWithoutCard;

export type JetpackModuleSlug = ( typeof JETPACK_MODULES )[ number ];

export type MyJetpackModule = {
	available: boolean;
	requires_user_connection?: boolean;
	module_tags?: string[];
	unavailable_reason?: string | false;
	module: string;
	name: string;
	activated: boolean;
	override?: false | 'active' | 'inactive';
	// Set by withoutPluginForcedOverrides(): forced on only by its own active standalone plugin.
	forcedOnByPlugin?: true;
	// Jetpack's settings search for the module unless the module points somewhere of its own.
	configure_url?: string;
	// Keyed by option name; PHP sends an empty array when the module has none.
	options?: Record< string, unknown > | unknown[];
	description: string;
	long_description: string;
	search_terms: string;
};

// Declared in `@automattic/jetpack-script-data`, so the footer in `jetpack-components` reads the
// same shape this package prints.
export type SiteEditorData = NonNullable< MyJetpackScriptData[ 'siteEditor' ] >;
