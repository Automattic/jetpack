const ACTION_BAR_SCRIPT = '../src/action-bar/action-bar.js';

/**
 * Render the minimal Action Bar DOM needed to exercise subscribe handlers.
 */
function buildActionBarDom() {
	document.body.innerHTML = `
		<div id="actionbar" style="display: none;">
			<span class="actnbr-live" aria-live="polite"></span>
			<ul>
				<li class="actnbr-btn actnbr-hidden">
					<a class="actnbr-action actnbr-actn-follow" href="#">Subscribe</a>
					<a class="actnbr-action actnbr-actn-following no-display" href="#">Subscribed</a>
					<div class="actnbr-popover tip tip-top-left actnbr-notice" id="follow-bubble">
						<div class="actnbr-message no-display"></div>
						<input id="toggle-input-notify-posts" type="checkbox" />
						<input id="toggle-input-email-posts" type="checkbox" />
						<div id="email-new-posts-details">
							<a class="frequency-instantly" data-frequency="instantly" role="radio"></a>
						</div>
						<input id="toggle-input-email-comments" type="checkbox" />
					</div>
				</li>
				<li class="actnbr-ellipsis actnbr-hidden">
					<button type="button" class="actnbr-more-toggle"></button>
					<div class="actnbr-popover actnbr-menu"></div>
				</li>
			</ul>
			<div class="actnbr-undo no-display">
				<span>Unsubscribed</span>
				<button class="actnbr-undo__button">Undo</button>
			</div>
		</div>
	`;
}

/**
 * Initialize action-bar.js in an isolated module scope with stubbed fetch and proxy globals.
 *
 * @param {object} dataOverrides - Fields to override on window.actionbardata.
 * @return {{ fetchMock: Function, proxyMock: Function }} Mock handles for assertions.
 */
function initActionBar( dataOverrides = {} ) {
	delete window.wpcom;
	window.actionbardata = {
		siteID: 123,
		postID: 42,
		siteURL: 'https://example.wordpress.com',
		xhrURL: 'https://example.wordpress.com/wp-admin/admin-ajax.php',
		nonce: 'test-nonce',
		isLoggedIn: true,
		statusMessage: false,
		statusSubscribed: false,
		subsEmailDefault: 'instantly',
		proxyScriptUrl: 'https://s0.wp.com/wp-content/js/wpcom-proxy-request.js',
		i18n: {
			followedText: 'Followed',
			foldBar: 'Collapse',
			unfoldBar: 'Expand',
			shortLinkCopied: 'Copied',
		},
		...dataOverrides,
	};

	const proxyMock = jest.fn();
	window.WPCOM_Proxy_Request = proxyMock;

	const fetchMock = jest.fn( () =>
		Promise.resolve( {
			ok: true,
			json: () => Promise.resolve( {} ),
		} )
	);
	global.fetch = fetchMock;

	buildActionBarDom();

	jest.isolateModules( () => {
		require( ACTION_BAR_SCRIPT );
	} );

	return { fetchMock, proxyMock };
}

/**
 * Flush queued microtasks and macrotasks so chained promises finish before assertions.
 */
async function flushTasks() {
	await new Promise( resolve => setTimeout( resolve, 0 ) );
}

describe( 'Action Bar subscribe tracking', () => {
	let originalFetch;

	beforeEach( () => {
		originalFetch = global.fetch;
	} );

	afterEach( () => {
		document.body.innerHTML = '';
		delete window.wpcom;
		delete window.actionbardata;
		delete window.WPCOM_Proxy_Request;
		global.fetch = originalFetch;
	} );

	it( 'passes post_id and track_source on logged-in follow from a singular post', async () => {
		const { fetchMock, proxyMock } = initActionBar( { postID: 42 } );

		document.querySelector( '.actnbr-actn-follow' ).click();
		await flushTasks();

		const subscribeCall = fetchMock.mock.calls.find(
			( [ , init ] ) => init.body.get( 'action' ) === 'ab_subscribe_to_blog'
		);
		expect( subscribeCall ).toBeDefined();
		expect( subscribeCall[ 1 ].body.get( 'source' ) ).toBe( 'actionbar' );
		expect( subscribeCall[ 1 ].body.get( 'blog_id' ) ).toBe( '123' );
		expect( subscribeCall[ 1 ].body.get( 'post_id' ) ).toBe( '42' );

		const emailSubCall = proxyMock.mock.calls.find(
			( [ req ] ) => req.path === '/read/site/123/post_email_subscriptions/new'
		);
		expect( emailSubCall ).toBeDefined();
		expect( emailSubCall[ 0 ].body ).toEqual( {
			delivery_frequency: 'instantly',
			track_source: 'actionbar',
			post_id: 42,
		} );
	} );

	it( 'omits post_id on non-singular pages while keeping track_source', async () => {
		const { fetchMock, proxyMock } = initActionBar( { postID: 0 } );

		document.querySelector( '.actnbr-actn-follow' ).click();
		await flushTasks();

		const subscribeCall = fetchMock.mock.calls.find(
			( [ , init ] ) => init.body.get( 'action' ) === 'ab_subscribe_to_blog'
		);
		expect( subscribeCall ).toBeDefined();
		expect( subscribeCall[ 1 ].body.get( 'post_id' ) ).toBeNull();

		const emailSubCall = proxyMock.mock.calls.find(
			( [ req ] ) => req.path === '/read/site/123/post_email_subscriptions/new'
		);
		expect( emailSubCall ).toBeDefined();
		expect( emailSubCall[ 0 ].body ).toEqual( {
			delivery_frequency: 'instantly',
			track_source: 'actionbar',
		} );
	} );

	it( 'omits post_id on unfollow', async () => {
		const { fetchMock } = initActionBar( { postID: 42 } );

		document.querySelector( '.actnbr-actn-following' ).click();
		await flushTasks();

		const unfollowCall = fetchMock.mock.calls.find(
			( [ , init ] ) => init.body.get( 'action' ) === 'ab_unsubscribe_from_blog'
		);
		expect( unfollowCall ).toBeDefined();
		expect( unfollowCall[ 1 ].body.get( 'post_id' ) ).toBeNull();
	} );

	it( 'omits post_id when toggling email posts off', async () => {
		const { proxyMock } = initActionBar( { postID: 42 } );

		const toggle = document.querySelector( '#toggle-input-email-posts' );
		toggle.checked = true;
		// Clicking a checked checkbox toggles it off (`e.target.checked === false`).
		toggle.click();
		await flushTasks();

		const deleteCall = proxyMock.mock.calls.find(
			( [ req ] ) => req.path === '/read/site/123/post_email_subscriptions/delete'
		);
		expect( deleteCall ).toBeDefined();
		expect( deleteCall[ 0 ].body ).toEqual( {} );
	} );
} );
