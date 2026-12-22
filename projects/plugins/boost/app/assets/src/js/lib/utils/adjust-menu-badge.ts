// Matches JETPACK_BOOST_SLUG, which Boost registers its menu badge under.
const MENU_SLUG = 'jetpack-boost';

/**
 * Change the count on Boost's admin menu badge without a page load.
 *
 * @param change - Amount to add to the count.
 */
export function adjustMenuBadge( change: number ) {
	const badge = document.querySelector( `[data-jp-menu-badge="${ MENU_SLUG }"]` );
	const count = Number( badge?.getAttribute( 'data-jp-menu-count' ) ?? 0 );

	window.jetpackMenuBadges?.setCount( MENU_SLUG, count + change );
}
