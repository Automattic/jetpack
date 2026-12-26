/**
 * Load the page again, so the dashboard's tabs and widgets follow a setting the server reads at page load.
 *
 * @param location - The window's location, unless a test hands in a stand-in.
 */
export function reloadPage( location: Pick< Location, 'reload' > = window.location ): void {
	location.reload();
}
