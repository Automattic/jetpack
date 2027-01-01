/**
 * MCP utility functions.
 *
 * Ported from client/me/mcp/utils.js in wp-calypso.
 * Provides helpers for reading and merging MCP ability data from user settings.
 */

import { formatNumber } from '@automattic/number-formatters';
import { __, _n, sprintf } from '@wordpress/i18n';
import { isWriteTool } from './categories';
import { getOrdinaryTools, requiresOptIn } from './group-intents';

const REMOTE_SUBSCRIBER_LIST = 'jetpack-stats/get-subscribers';

/**
 * Describe which tools the bulk switch leaves untouched.
 *
 * @param {number}  count                - Number of tools that require individual approval.
 * @param {boolean} keepSubscriberChoice - Whether the bulk switch preserves a saved subscriber choice before opt-in is enforced.
 * @return {string|undefined} Switch description, if any tools are skipped.
 */
export function getBulkToggleDescription( count, keepSubscriberChoice = false ) {
	const descriptions = [];
	if ( count > 0 ) {
		descriptions.push(
			sprintf(
				/* translators: %s: number of MCP tools that require individual approval. */
				_n(
					'Skips %s locked tool. Turn it on or off individually.',
					'Skips %s locked tools. Turn them on or off individually.',
					count,
					'jetpack'
				),
				formatNumber( count )
			)
		);
	}
	if ( keepSubscriberChoice ) {
		descriptions.push( __( 'Keeps the saved choice for the Stats subscriber list.', 'jetpack' ) );
	}
	return descriptions.join( ' ' ) || undefined;
}

/**
 * Get account-level MCP abilities from user settings.
 *
 * @param {object} userSettings - The user settings object (mcp_abilities response body)
 * @return {Record<string, Object>} Account-level abilities keyed by tool ID
 */
export function getAccountMcpAbilities( userSettings ) {
	if ( userSettings?.account ) {
		return userSettings.account;
	}
	const mcpData = userSettings?.mcp_abilities;
	if ( mcpData?.account ) {
		return mcpData.account;
	}
	if ( mcpData ) {
		return mcpData;
	}
	return {};
}

/**
 * Get the set of tool IDs that are relevant in a site context.
 *
 * @param {object} userSettings - The user settings object (mcp_abilities response body).
 * @return {Set<string>} Set of tool IDs available in site context.
 */
export function getSiteContextToolIds( userSettings ) {
	// Support both flat format (userSettings.site) and nested (userSettings.mcp_abilities.site).
	const siteTools = userSettings?.site || userSettings?.mcp_abilities?.site || {};
	return new Set( Object.keys( siteTools ) );
}

/**
 * Get site-level ability overrides for a specific site.
 *
 * @param {object} userSettings - The user settings object (mcp_abilities response body).
 * @param {number} siteId       - The blog ID of the site.
 * @return {Record<string, boolean>} Site-level ability overrides keyed by tool ID.
 */
export function getSiteMcpAbilities( userSettings, siteId ) {
	// Support both flat format (userSettings.sites) and nested (userSettings.mcp_abilities.sites).
	const mcpSites = userSettings?.sites || userSettings?.mcp_abilities?.sites || [];
	const siteEntry = mcpSites.find( site => site.blog_id === parseInt( siteId ) );
	return siteEntry?.abilities || {};
}

/**
 * Get the remote-ability allowlist for a site.
 *
 * @param {object}        userSettings - The mcp_abilities object.
 * @param {string|number} siteId       - The site ID.
 * @return {Record<string, boolean>} Group and ability keys mapped to enabled.
 */
export function getSiteRemoteGroups( userSettings, siteId ) {
	const mcpSites = userSettings?.sites || [];
	const siteEntry = mcpSites.find( site => site.blog_id === parseInt( siteId ) );
	return siteEntry?.remote_groups || {};
}

/**
 * The allowlist group key of a remote ability: `{read|write|destructive}:{namespace}`.
 * Matches the server: destructive wins over readonly, and only a strict readonly is Read.
 *
 * @param {string} name          - Ability name, e.g. `jetpack-boost/get-modules`.
 * @param {object} [annotations] - Published annotations (readonly, destructive).
 * @return {string} Group key.
 */
export function getRemoteAbilityGroupKey( name, annotations = {} ) {
	const namespace = String( name ).split( '/' )[ 0 ].toLowerCase();
	if ( annotations?.destructive === true ) {
		return `destructive:${ namespace }`;
	}
	if ( annotations?.readonly === true ) {
		return `read:${ namespace }`;
	}
	return `write:${ namespace }`;
}

/**
 * The view an ability belongs on: anything that is not a strict read is Write.
 *
 * @param {string} name          - Ability name.
 * @param {object} [annotations] - Published annotations.
 * @return {'read'|'write'} View key.
 */
export function getRemoteAbilityCategory( name, annotations = {} ) {
	return getRemoteAbilityGroupKey( name, annotations ).startsWith( 'read:' ) ? 'read' : 'write';
}

/**
 * The ability-level allowlist key: `{group}/{ability}`. It wins over the group key.
 *
 * @param {string} name          - Ability name.
 * @param {object} [annotations] - Published annotations.
 * @return {string} Ability-level key.
 */
export function getRemoteAbilityKey( name, annotations = {} ) {
	const namespace = String( name ).split( '/' )[ 0 ];
	return `${ getRemoteAbilityGroupKey( name, annotations ) }${ String( name ).slice(
		namespace.length
	) }`.toLowerCase();
}

/**
 * Check whether a remote ability needs individual opt-in.
 *
 * @param {string}   name          - Ability name.
 * @param {string[]} [remoteOptIn] - Opt-in ability names from the settings service.
 * @return {boolean} Whether the ability requires opt-in.
 */
export function isRemoteAbilityOptIn( name, remoteOptIn = [] ) {
	return remoteOptIn.includes( name );
}

/**
 * Preserve the saved subscriber choice before WordPress.com starts enforcing individual opt-in.
 *
 * @param {string}                  name          - Ability name.
 * @param {Record<string, boolean>} savedGroups   - Saved remote permissions.
 * @param {string[]}                [remoteOptIn] - Opt-in ability names from the settings service.
 * @return {boolean} Whether bulk controls skip the individual setting.
 */
export function isRemoteAbilityExcludedFromBulk( name, savedGroups, remoteOptIn ) {
	return (
		isRemoteAbilityOptIn( name, remoteOptIn ) ||
		( name === REMOTE_SUBSCRIBER_LIST && savedGroups[ `read:${ name }` ] !== undefined )
	);
}

/**
 * Whether a saved remote subscriber choice needs a separate bulk switch explanation.
 *
 * @param {Record<string, boolean>} savedGroups   - Saved remote permissions.
 * @param {string[]}                [remoteOptIn] - Opt-in ability names from the settings service.
 * @return {boolean} Whether the subscriber choice is saved and opt-in is not yet enforced.
 */
export function hasSavedSubscriberChoiceBeforeOptIn( savedGroups, remoteOptIn ) {
	return (
		savedGroups[ `read:${ REMOTE_SUBSCRIBER_LIST }` ] !== undefined &&
		! isRemoteAbilityOptIn( REMOTE_SUBSCRIBER_LIST, remoteOptIn )
	);
}

/**
 * Whether a remote ability is enabled: the ability-level key when saved, else the group
 * key, else the default.
 *
 * @param {Record<string, boolean>} savedGroups      - Saved allowlist.
 * @param {string}                  name             - Ability name.
 * @param {object}                  [annotations]    - Published annotations.
 * @param {boolean}                 [defaultEnabled] - State when neither key is saved.
 * @param {string[]}                [remoteOptIn]    - Opt-in ability names from the settings service.
 * @return {boolean} True when enabled.
 */
export function isRemoteAbilityEnabled(
	savedGroups,
	name,
	annotations = {},
	defaultEnabled = false,
	remoteOptIn = []
) {
	const individual = savedGroups[ getRemoteAbilityKey( name, annotations ) ];
	if ( isRemoteAbilityOptIn( name, remoteOptIn ) ) {
		return individual === true;
	}
	return (
		individual ?? savedGroups[ getRemoteAbilityGroupKey( name, annotations ) ] ?? defaultEnabled
	);
}

/**
 * Default remote access. Uses the WordPress.com value when it sends one; otherwise on only
 * when every ordinary tool in the category is on (tools requiring opt-in don't count).
 *
 * @param {Array<[string, object]>} scopedTools     - Tools in the Read or Write category.
 * @param {boolean}                 [serverDefault] - `remote_defaults` value for the category.
 * @return {boolean} Whether unsaved remote abilities are enabled.
 */
export function getRemoteAbilitiesDefaultEnabled( scopedTools, serverDefault ) {
	if ( typeof serverDefault === 'boolean' ) {
		return serverDefault;
	}
	const ordinaryTools = getOrdinaryTools( scopedTools );
	return ordinaryTools.length > 0 && ordinaryTools.every( ( [ , tool ] ) => tool.enabled );
}

/**
 * Merge account-level abilities with site-level overrides.
 *
 * @param {Record<string, Object>}  accountAbilities - Tool definitions from the API.
 * @param {Record<string, boolean>} siteAbilities    - Explicit per-site overrides by tool ID (only tools the user has explicitly set).
 * @param {boolean|null}            defaultEnabled   - Site fallback for ordinary Read tools with no override.
 * @return {Record<string, Object>} Merged abilities with site overrides applied.
 */
export function mergeSiteMcpAbilities( accountAbilities, siteAbilities, defaultEnabled = null ) {
	return Object.fromEntries(
		Object.entries( accountAbilities ).map( ( [ toolId, tool ] ) => {
			const fallbackEnabled =
				! isWriteTool( toolId, tool ) && ! requiresOptIn( tool )
					? ( defaultEnabled ?? tool.enabled )
					: tool.enabled;
			return [
				toolId,
				{
					...tool,
					enabled: toolId in siteAbilities ? siteAbilities[ toolId ] : fallbackEnabled,
				},
			];
		} )
	);
}

/**
 * Get the ordered display-group descriptors for the settings UI's middle
 * grouping layer, sorted by their `order` field. A group defaults to a STRAP
 * facade, but some facades are merged into another group (e.g. Create Site
 * into Site).
 *
 * @param {object} mcpAbilities - The mcp_abilities response object.
 * @return {Array<{name: string, label: string, description: string, order: number}>} Group descriptors sorted by order.
 */
export function getGroupDescriptors( mcpAbilities ) {
	const groups = mcpAbilities?.groups ?? [];
	return [ ...groups ].sort( ( a, b ) => a.order - b.order );
}

/**
 * Get the account-level group "enable all" intents.
 * Keys are `read`, `write`, or a compound slug like `"write:site"`.
 *
 * @param {object} mcpAbilities - The mcp_abilities response object.
 * @return {Record<string, boolean>} Map of intent keys to enabled state.
 */
export function getGroupIntents( mcpAbilities ) {
	return mcpAbilities?.group_intents ?? {};
}

/**
 * Check if site-level MCP is enabled for a specific site.
 *
 * @param {object} userSettings - The user settings object (mcp_abilities response body).
 * @param {number} siteId       - The blog ID of the site.
 * @return {boolean} Whether site-level MCP access is enabled.
 */
export function getSiteLevelEnabled( userSettings, siteId ) {
	// Support both flat format (userSettings.sites) and nested (userSettings.mcp_abilities.sites).
	const mcpSites = userSettings?.sites || userSettings?.mcp_abilities?.sites || [];
	const siteEntry = mcpSites.find( site => site.blog_id === parseInt( siteId ) );
	if ( siteEntry ) {
		return siteEntry.site_level_enabled === true;
	}
	return (
		( userSettings?.site_level_enabled_default ??
			userSettings?.mcp_abilities?.site_level_enabled_default ) === true
	);
}
