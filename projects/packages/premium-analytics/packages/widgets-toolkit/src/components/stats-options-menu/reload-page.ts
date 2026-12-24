/**
 * Load the page again, so the dashboard drops the tabs the server stopped offering.
 *
 * Its own module, so tests can mock it: jsdom implements no navigation.
 */
export function reloadPage(): void {
	window.location.reload();
}
