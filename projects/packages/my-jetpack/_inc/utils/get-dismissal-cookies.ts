/**
 * The notice dismissal cookies, as "name=value", for the red bubble REST route.
 *
 * Most are scoped to the admin path, so the browser leaves them off REST requests.
 *
 * @return The dismissal cookies.
 */
const getDismissalCookies = (): string[] =>
	document.cookie
		.split( ';' )
		.map( cookie => cookie.trim() )
		.filter( cookie => cookie.includes( '_dismissed' ) );

export default getDismissalCookies;
