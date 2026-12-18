// Stand-in for core's `utils` script, which media-service reads at import time.
const cookies = new Map();
window.wpCookies = {
	get: name => ( cookies.has( name ) ? cookies.get( name ) : null ),
	set: ( name, value ) => cookies.set( name, value ),
	remove: name => cookies.delete( name ),
};
