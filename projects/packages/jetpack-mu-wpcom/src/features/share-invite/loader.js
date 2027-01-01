( config => {
	// `sb` is short for "shared by".
	const readCode = param => new URLSearchParams( param ).get( 'sb' );
	// Any other value isn't ours. The username part is open, because usernames can contain spaces.
	const isCode = param => /.\.\d+\.\d+\.[\w-]{22}$/.test( readCode( param ) );
	const params = window.location.search.slice( 1 ).split( '&' );
	const param = params.find( isCode );
	if ( ! param ) {
		return;
	}

	const root = document.documentElement;
	const releasePopup = () => delete root.dataset.subscribePopupHold;

	const giveUpAfter = ms =>
		new Promise( ( resolve, reject ) => setTimeout( () => reject( new Error( 'timeout' ) ), ms ) );

	const loadScript = src =>
		new Promise( ( resolve, reject ) => {
			const script = document.createElement( 'script' );
			script.src = src;
			script.onload = resolve;
			script.onerror = reject;
			document.head.append( script );
		} );

	// Always signed out: browsers hide the visitor's WordPress.com session from other domains.
	const lookUp = async code => {
		const query = new URLSearchParams( { blog_id: config.blogId, post_id: config.postId } );
		const response = await fetch(
			`https://public-api.wordpress.com/rest/v1.1/share-invite/${ encodeURIComponent(
				code
			) }?${ query }`,
			{ credentials: 'omit' }
		);
		return response.json();
	};

	const start = async () => {
		const rest = params.filter( item => ! isCode( item ) ).join( '&' );
		const { origin, pathname, hash } = window.location;
		window.history.replaceState(
			window.history.state,
			'',
			origin + pathname + ( rest ? `?${ rest }` : '' ) + hash
		);

		const code = readCode( param );
		// The signature alone, because the rest of the code contains the sharer's username.
		const storageKey = `wpcom_share_invite_${ code.slice( -22 ) }`;
		if ( window.localStorage.getItem( storageKey ) ) {
			return;
		}

		root.dataset.subscribePopupHold = 'share-invite';
		const invitation = await Promise.race( [ lookUp( code ), giveUpAfter( 10000 ) ] );
		if ( ! invitation.eligible ) {
			releasePopup();
			return;
		}

		await loadScript( invitation.modal_url );
		// The modal only queues its Tracks events, and not every Atomic site loads the script that sends them.
		if ( ! document.querySelector( 'script[src*="stats.wp.com/w.js"]' ) ) {
			loadScript( 'https://stats.wp.com/w.js' ).catch( () => {} );
		}

		const modal = document.createElement( 'wpcom-share-invite' );
		Object.assign( modal, {
			config,
			invitation,
			releasePopup,
			remember: () => window.localStorage.setItem( storageKey, '1' ),
		} );
		if ( document.readyState === 'loading' ) {
			await new Promise( resolve =>
				document.addEventListener( 'DOMContentLoaded', resolve, { once: true } )
			);
		}
		document.body.append( modal );
	};

	start().catch( releasePopup );
} )( /* wpcom-share-invite-config */ {} );
