import { registerJetpackPlugin } from '@automattic/jetpack-shared-extension-utils';
import lazyComponent from '../../shared/lazy-component';

registerJetpackPlugin( 'sharing', {
	render: lazyComponent( () =>
		import( /* webpackChunkName: "editor-panels" */ '.' ).then( ( { settings } ) => ( {
			default: settings.render,
		} ) )
	),
} );
