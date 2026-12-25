/**
 * Renders the shared header's controls into the container dashboards built outside My Jetpack, such as Boost's, put in their header.
 *
 * A webpack script, so `@automattic/jetpack-connection` resolves to the page's shared copy instead of a second bundled one.
 */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { createRoot } from '@wordpress/element';
import HeaderControls from './components/header-controls';
import { HEADER_CONTROLS_CONTAINER_ID } from './components/header-controls/slot';
import NoticeContextProvider from './context/notices/noticeContext';

const renderInto = ( container: HTMLElement ) => {
	createRoot( container ).render(
		<NoticeContextProvider>
			<QueryClientProvider client={ new QueryClient() }>
				{ /* The host page names itself through `getHeaderControlsSlot()`; an older host sends none. */ }
				<HeaderControls trackingContext={ container.dataset.trackingContext } />
			</QueryClientProvider>
		</NoticeContextProvider>
	);
};

const filled = new WeakSet< HTMLElement >();

// Every container: the admin shell keeps a hidden dashboard's header, and its container, in the document.
const fillContainers = () => {
	document
		.querySelectorAll< HTMLElement >( `#${ HEADER_CONTROLS_CONTAINER_ID }` )
		.forEach( container => {
			if ( ! filled.has( container ) ) {
				filled.add( container );
				renderInto( container );
			}
		} );
};

const observer = new MutationObserver( fillContainers );
let timeout: ReturnType< typeof setTimeout >;

// A dashboard mounts its container after this script runs; give up after 30s, as the JITM script does.
const watchForContainers = () => {
	fillContainers();
	observer.observe( document.body, { childList: true, subtree: true } );
	clearTimeout( timeout );
	timeout = setTimeout( () => observer.disconnect(), 30000 );
};

watchForContainers();
// The admin shell opens another dashboard without running this script again.
window.addEventListener( 'jetpack-admin-shell:page-shown', watchForContainers );
