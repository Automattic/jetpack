import {
	currentUserCan,
	getMyJetpackUrl,
	getScriptData,
	isSimpleSite,
} from '@automattic/jetpack-script-data';
import { __, sprintf } from '@wordpress/i18n';
import { MyJetpackRoutes } from '../../constants';
import { getRouteHref } from '../../utils/route-href';
import {
	MY_JETPACK_SECTION_FEATURES,
	MY_JETPACK_SECTION_HELP,
	MY_JETPACK_SECTION_OVERVIEW,
	MY_JETPACK_SECTION_LEGACY_PRODUCTS,
} from './constants';
import type { MyJetpackSection } from './types';

// Carried by a pricing page opened from a feature's details, so checkout can return there.
const RETURN_FEATURE_PARAM = 'return_feature';

/**
 * Link to a pricing page that sends checkout back to a feature's details.
 *
 * @param path    - The pricing route, such as `/add-social`.
 * @param feature - The feature's slug.
 * @return The hash link.
 */
export function getFeaturePricingHref( path: string, feature: string ) {
	return `#${ path }?${ new URLSearchParams( { [ RETURN_FEATURE_PARAM ]: feature } ) }`;
}

/**
 * Where checkout returns to when the pricing page was opened from a feature's details.
 *
 * Read from the URL rather than the router, so the detail cards outside a route can use it.
 *
 * @param route - The current route, such as `/features?return_feature=stats`.
 * @return The admin URL of the feature's details, or an empty string.
 */
export function getFeatureCheckoutReturnUrl( route = getRouteHref() ) {
	const feature = new URLSearchParams( route.split( '?' )[ 1 ] ?? '' ).get( RETURN_FEATURE_PARAM );

	return feature
		? getMyJetpackUrl( `#${ MyJetpackRoutes.Features }?${ new URLSearchParams( { feature } ) }` )
		: '';
}

/**
 * The admin URL of the pricing page on screen, for checkout's Back button.
 *
 * Keeps `return_feature`, so buying after going Back still returns to that feature, and drops the rest of the query.
 *
 * @param route - The current route, such as `/add-boost?return_feature=boost`.
 * @return The admin URL, such as `…/admin.php?page=my-jetpack#/add-boost?return_feature=boost`.
 */
export function getPricingCheckoutBackUrl( route = getRouteHref() ) {
	const [ path, query = '' ] = route.split( '#' )[ 0 ].split( '?' );
	const feature = new URLSearchParams( query ).get( RETURN_FEATURE_PARAM );

	return getMyJetpackUrl( feature ? getFeaturePricingHref( path, feature ) : `#${ path }` );
}

// What an account connection started from Features brings back: the open feature, layout, search, tag
// and filter. A status filter is left behind, since connecting can move the feature out of it.
const CONNECT_RETURN_PARAMS = [ 'feature', 'view', 'search', 'module_tag', 'filter' ];
const STATUS_FILTERS = [ 'available', 'active', 'inactive' ];

/**
 * Where an account connection started from Features returns to.
 *
 * Read from the URL rather than the router, so it still answers once an install has replaced the button that asked.
 *
 * @param route - The current route, such as `/features?view=list`.
 * @param extra - More query values for the return, such as the click it comes back for.
 * @return The admin URL of the same Features view.
 */
export function getFeatureConnectReturnUrl(
	route = getRouteHref(),
	extra: Record< string, string > = {}
) {
	const current = new URLSearchParams( route.split( '?' )[ 1 ] ?? '' );
	const kept = new URLSearchParams();
	CONNECT_RETURN_PARAMS.forEach( key => {
		const value = current.get( key );
		if ( value && ! ( key === 'filter' && STATUS_FILTERS.includes( value ) ) ) {
			kept.set( key, value );
		}
	} );
	Object.entries( extra ).forEach( ( [ key, value ] ) => kept.set( key, value ) );
	const query = kept.toString();

	return getMyJetpackUrl( `#${ MyJetpackRoutes.Features }${ query ? `?${ query }` : '' }` );
}

/**
 * Where links to manage Jetpack modules go, as the server decided: the Features tab when the site can use it, else the classic Modules screen.
 *
 * @param classicUrl - Classic Modules screen URL, used when the page data has no URL (an older My Jetpack package, or a page that does not send one).
 * @return The management URL.
 */
export function getModulesManagementUrl( classicUrl: string ): string {
	const data = getScriptData()?.myJetpack as { modulesManagementUrl?: string } | undefined;
	return data?.modulesManagementUrl || classicUrl;
}

/**
 * Get the My Jetpack sections.
 *
 * @return The sections for the My Jetpack tab panel.
 */
export function getMyJetpackSections() {
	const tabs: { name: MyJetpackSection; title: string }[] = [
		{
			name: MY_JETPACK_SECTION_OVERVIEW,
			title: __( 'Overview', 'jetpack-my-jetpack' ),
		},
		{
			name: MY_JETPACK_SECTION_FEATURES,
			title: __( 'Features', 'jetpack-my-jetpack' ),
		},
		{
			name: MY_JETPACK_SECTION_HELP,
			title: __( 'Help', 'jetpack-my-jetpack' ),
		},
	];

	// WordPress.com Simple sites only get the Features section.
	if ( isSimpleSite() ) {
		return tabs.filter( tab => tab.name === MY_JETPACK_SECTION_FEATURES );
	}

	if ( currentUserCan( 'manage_options' ) ) {
		return tabs;
	}

	// If the user is not an admin, remove the Features tab.
	return tabs.filter( tab => tab.name !== MY_JETPACK_SECTION_FEATURES );
}

/**
 * Resolve a URL section to the section to render.
 *
 * The retired `products` section resolves to Features, so saved links and older plugins still land.
 *
 * @param section - The section from the URL.
 * @return The resolved section, or the first available section when it is not valid.
 */
export function resolveMyJetpackSection( section?: string ) {
	const aliased =
		section === MY_JETPACK_SECTION_LEGACY_PRODUCTS ? MY_JETPACK_SECTION_FEATURES : section;
	const sections = getMyJetpackSections();

	return sections.some( item => item.name === aliased ) ? aliased : sections[ 0 ].name;
}

/**
 * The badge label for whether something is switched on.
 *
 * Both labels here and in getSwitchLabel() are bound before the branch: minification folds
 * `c ? __( a ) : __( b )` into one call with a ternary msgid, which the i18n check rejects.
 *
 * @param isActive - Whether the feature or module is running.
 * @return The translated label.
 */
export function getActivationStatusLabel( isActive: boolean ): string {
	const activeText = __( 'Active', 'jetpack-my-jetpack' );
	const inactiveText = __( 'Inactive', 'jetpack-my-jetpack' );

	return isActive ? activeText : inactiveText;
}

/**
 * The label for a control that switches a feature on or off.
 *
 * @param isOn - Whether the feature is currently on.
 * @param name - The feature's name.
 * @return The label for what the control will do.
 */
export function getSwitchLabel( isOn: boolean, name: string ): string {
	const deactivateLabel = sprintf(
		/* translators: %s is the feature name. */
		__( 'Deactivate %s', 'jetpack-my-jetpack' ),
		name
	);
	const activateLabel = sprintf(
		/* translators: %s is the feature name. */
		__( 'Activate %s', 'jetpack-my-jetpack' ),
		name
	);

	return isOn ? deactivateLabel : activateLabel;
}
