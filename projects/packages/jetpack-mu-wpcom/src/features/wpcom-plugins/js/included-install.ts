/**
 * Installs a Marketplace product the site's plan includes, from its card's Install button.
 */

type ApiFetch = ( options: { path: string; method?: string } ) => Promise< unknown >;

export type Strings = {
	installing: string;
	transferring: string;
	error: string;
	reload: string;
	transferFailed: string;
	transferSlow: string;
	progressTitle: string;
	purchaseFailed: string;
};

// What WordPress.com's "One more step" modal needs to follow the move of this site. WordPress.com supplies it.
export type Move = { blogId: number; showModal: boolean; [ key: string ]: unknown };

// window.wpcomTransferModal on a Simple site. It says what the move to Atomic changes, then shows its progress.
export type TransferModal = {
	open: ( perPage: object ) => void;
	start: ( perPage: object ) => void;
	// Whether it lets the page send the request that starts the move. An older one would start a move that installs nothing.
	ownInitiate?: boolean;
};

export type Deps = {
	apiFetch: ApiFetch;
	sleep: ( ms: number ) => Promise< void >;
	now: () => number;
	atomicTabUrl: string;
	strings: Strings;
	move?: Move | null;
	modal?: TransferModal;
};

export type Outcome =
	| { kind: 'reload' }
	| { kind: 'navigate'; url: string }
	// `retry` says whether the button comes back. A job that may still finish keeps it off.
	| { kind: 'message'; text: string; retry: boolean };

export const POLL_INTERVAL = 5000;
export const PLUGIN_POLL_LIMIT = 2 * 60 * 1000;
export const TRANSFER_POLL_LIMIT = 5 * 60 * 1000;

// On the tab of the moved site, names the product WordPress.com is still installing.
export const RESUME_PARAM = 'wpcom-marketplace-installing';

const TRANSFER_DONE = [ 'completed', 'complete' ];
const TRANSFER_FAILED = [ 'error', 'failure', 'reverted' ];
const TRANSFER_RUNNING = [ 'pending', 'active', 'provisioned', 'relocating_switcheroo' ];
const PLUGIN_ACTIVE = [ 'active', 'network-active' ];

/**
 * The message an apiFetch rejection carries, if any.
 *
 * @param error - What apiFetch rejected with: the error body, or its own fetch_error.
 * @return The message, or an empty string.
 */
function messageOf( error: unknown ): string {
	const message = ( error as { message?: unknown } | null )?.message;

	return typeof message === 'string' ? message : '';
}

/**
 * The tab on the moved site, told which product WordPress.com is still installing.
 *
 * @param slug  - Plugin slug.
 * @param deps  - Fetch, timers and strings.
 * @param param - The parameter that names it, which says what the tab waits for.
 * @return URL.
 */
export function resumeUrl( slug: string, deps: Deps, param: string = RESUME_PARAM ): string {
	const url = new URL( deps.atomicTabUrl );
	url.searchParams.set( param, slug );

	return url.toString();
}

/**
 * Asks WordPress.com to install a product, which on a Simple site starts the move to Atomic.
 *
 * @param slug - Plugin slug.
 * @param deps - Fetch, timers and strings.
 * @return The response. Rejects as apiFetch does.
 */
function requestInstall(
	slug: string,
	deps: Deps
): Promise< { status?: string; transfer_id?: number } | null > {
	return deps.apiFetch( {
		path: `/wpcom/v2/woo-bundle-extensions/${ encodeURIComponent( slug ) }`,
		method: 'POST',
	} ) as Promise< { status?: string; transfer_id?: number } | null >;
}

/**
 * Waits for the site's own plugin list to show the product, as the install job finishes.
 *
 * @param slug           - Plugin slug, which is also its directory.
 * @param deps           - Fetch, timers and strings.
 * @param options        - How the wait ends.
 * @param options.active - Whether the product also has to be active.
 * @param options.limit  - How long to wait.
 * @return Reload once it is there, or a message after the limit.
 */
export async function pollPlugins(
	slug: string,
	deps: Deps,
	{ active = false, limit = PLUGIN_POLL_LIMIT }: { active?: boolean; limit?: number } = {}
): Promise< Outcome > {
	const start = deps.now();

	while ( deps.now() - start < limit ) {
		await deps.sleep( POLL_INTERVAL );

		try {
			const plugins = ( await deps.apiFetch( { path: '/wp/v2/plugins' } ) ) as Array< {
				plugin?: string;
				status?: string;
			} >;
			const found = ( p: { plugin?: string; status?: string } ) =>
				!! p.plugin?.startsWith( `${ slug }/` ) &&
				( ! active || PLUGIN_ACTIVE.includes( p.status ?? '' ) );

			if ( Array.isArray( plugins ) && plugins.some( found ) ) {
				return { kind: 'reload' };
			}
		} catch {
			// One failed read says nothing about the job. The next one may answer.
		}
	}

	return { kind: 'message', text: deps.strings.reload, retry: false };
}

/**
 * Waits for the move to Atomic to finish, which WordPress.com follows with the install.
 *
 * After the limit, a transfer that was seen running gets a message that does not call it failed.
 *
 * The transfer is done before WordPress.com queues the install, so the tab on the moved site
 * is told which product to wait for.
 *
 * @param slug  - Plugin slug.
 * @param deps  - Fetch, timers and strings.
 * @param param - The parameter that names the product on the moved site's tab.
 * @return The tab on the moved site once the transfer is done, or a message on failure or after the limit.
 */
export async function pollTransfer(
	slug: string,
	deps: Deps,
	param: string = RESUME_PARAM
): Promise< Outcome > {
	const start = deps.now();
	let runningId: number | undefined;
	let failed = false;

	while ( deps.now() - start < TRANSFER_POLL_LIMIT ) {
		await deps.sleep( POLL_INTERVAL );

		try {
			const transfer = ( await deps.apiFetch( {
				path: '/wpcom/v2/atomic/transfers/latest',
			} ) ) as { atomic_transfer_id?: number; status?: string } | null;
			const status = transfer?.status ?? '';
			const id = transfer?.atomic_transfer_id;

			if ( TRANSFER_DONE.includes( status ) ) {
				return { kind: 'navigate', url: resumeUrl( slug, deps, param ) };
			}
			if ( TRANSFER_RUNNING.includes( status ) ) {
				runningId = id;
			}
			// Until ours is recorded, the site's latest transfer is an older one, which may have failed.
			if ( TRANSFER_FAILED.includes( status ) && id !== undefined && id === runningId ) {
				failed = true;
				break;
			}
		} catch {
			// The transfer record can lag the request that started it, so no_transfer_record is not final.
		}
	}

	// A transfer that was running and showed no failed status may still finish, or has finished unseen.
	if ( runningId !== undefined && ! failed ) {
		return { kind: 'message', text: deps.strings.transferSlow, retry: false };
	}

	return { kind: 'message', text: deps.strings.transferFailed, retry: true };
}

/**
 * Asks WordPress.com to install a product once, then follows the job it started.
 *
 * @param slug     - Plugin slug.
 * @param deps     - Fetch, timers and strings.
 * @param onStatus - Shows a progress line while a long job runs.
 * @return What the card should do next.
 */
export async function installIncluded(
	slug: string,
	deps: Deps,
	onStatus: ( text: string ) => void = () => undefined
): Promise< Outcome > {
	let response: { status?: string } | null;

	try {
		response = await requestInstall( slug, deps );
	} catch ( error ) {
		return { kind: 'message', text: messageOf( error ) || deps.strings.error, retry: true };
	}

	switch ( response?.status ) {
		case 'installed':
			return { kind: 'reload' };
		case 'in_progress':
			return pollPlugins( slug, deps );
		case 'transferring':
			onStatus( deps.strings.transferring );
			return pollTransfer( slug, deps );
		default:
			return { kind: 'message', text: deps.strings.error, retry: true };
	}
}

type Page = {
	reload: () => void;
	assign: ( url: string ) => void;
};

/**
 * Installs a product on a Simple site through the modal, which warns before the move and then follows it.
 *
 * Nothing is sent until the modal starts the move: closing it leaves the site as it was.
 *
 * @param slug  - Plugin slug.
 * @param deps  - Fetch, timers and strings.
 * @param page  - Reloads or leaves the page.
 * @param modal - WordPress.com's modal.
 * @param move  - Its settings for this site.
 */
export function installThroughModal(
	slug: string,
	deps: Deps,
	page: Page,
	modal: TransferModal,
	move: Move
) {
	// The modal's progress screen stays up until the browser has left the page.
	const leave = ( url: string ) => {
		page.assign( url );

		return new Promise< never >( () => undefined );
	};

	const perPage = {
		...move,
		activating: deps.strings.progressTitle,
		// In place of the modal's own request, which would start a move that installs nothing.
		initiate: async () => {
			let response;

			try {
				response = await requestInstall( slug, deps );
			} catch ( error ) {
				// The modal reads `error` for its Tracks event, then shows its own failure screen.
				throw Object.assign( new Error( messageOf( error ) || deps.strings.error ), {
					error: ( error as { code?: unknown } | null )?.code,
				} );
			}

			switch ( response?.status ) {
				case 'transferring':
					return { transfer_id: response.transfer_id };
				// The site moved since this page loaded, in another tab.
				case 'installed':
					return leave( deps.atomicTabUrl );
				case 'in_progress':
					return leave( resumeUrl( slug, deps ) );
				default:
					throw new Error( deps.strings.error );
			}
		},
		// The transfer is done before WordPress.com queues the install. The tab on the moved site waits for it.
		afterTransfer: () => leave( resumeUrl( slug, deps ) ),
	};

	if ( move.showModal ) {
		modal.open( perPage );
	} else {
		modal.start( perPage );
	}
}

/**
 * Shows a line on the card, under its buttons.
 *
 * @param card  - The card.
 * @param text  - Plain text.
 * @param alert - Whether screen readers should interrupt with it.
 */
function showMessage( card: HTMLElement, text: string, alert: boolean ) {
	let line = card.querySelector< HTMLElement >( '.wpcom-marketplace-card__message' );

	if ( ! line ) {
		line = card.ownerDocument.createElement( 'p' );
		line.className = 'wpcom-marketplace-card__message';
		( card.querySelector( '.plugin-card-top' ) ?? card ).append( line );
	}

	line.setAttribute( 'role', alert ? 'alert' : 'status' );
	line.textContent = text;
}

/**
 * Handles clicks on Install buttons anywhere in the results, which live search replaces.
 *
 * @param root       - The results form, #plugin-filter.
 * @param deps       - Fetch, timers and strings.
 * @param page       - Reloads or leaves the page.
 * @param resumeSlug - The product a move to Atomic left for WordPress.com to install, if this page follows one.
 * @return Settles when the wait for that product ends, or at once without one.
 */
export function bindIncludedInstall(
	root: HTMLElement,
	deps: Deps,
	page: Page,
	resumeSlug: string = ''
): Promise< void > {
	// By slug, not button: live search redraws the cards, with a fresh Install button, mid-install.
	const busy = new Set< string >();

	/**
	 * Shows a card as installing while a job runs, then acts on its outcome.
	 *
	 * @param button - The card's Install button.
	 * @param slug   - Plugin slug.
	 * @param job    - Starts or follows the install.
	 */
	async function run(
		button: HTMLButtonElement,
		slug: string,
		job: ( onStatus: ( text: string ) => void ) => Promise< Outcome >
	) {
		const card = button.closest< HTMLElement >( '.plugin-card' ) ?? button.parentElement;
		const label = button.textContent;
		// Read before the install starts, because the install removes the attribute.
		// eslint-disable-next-line @wordpress/no-unused-vars-before-return
		const ariaLabel = button.getAttribute( 'aria-label' );

		busy.add( slug );
		button.disabled = true;
		button.classList.add( 'updating-message' );
		button.textContent = deps.strings.installing;
		// Otherwise screen readers keep announcing "Install …" while it installs.
		button.removeAttribute( 'aria-label' );
		card?.querySelector( '.wpcom-marketplace-card__message' )?.remove();

		const outcome = await job( text => {
			if ( card ) {
				showMessage( card, text, false );
			}
		} );

		if ( outcome.kind === 'reload' ) {
			page.reload();
			return;
		}
		if ( outcome.kind === 'navigate' ) {
			page.assign( outcome.url );
			return;
		}

		if ( card ) {
			showMessage( card, outcome.text, true );
		}
		button.classList.remove( 'updating-message' );
		if ( outcome.retry ) {
			busy.delete( slug );
			button.disabled = false;
			button.textContent = label;
			if ( ariaLabel !== null ) {
				button.setAttribute( 'aria-label', ariaLabel );
			}
		}
	}

	root.addEventListener( 'click', async event => {
		const button = ( event.target as Element ).closest< HTMLButtonElement >(
			'button[data-wpcom-marketplace-slug]'
		);
		const slug = button?.dataset.wpcomMarketplaceSlug;

		if ( ! button || ! slug || button.disabled || busy.has( slug ) ) {
			return;
		}

		if ( deps.move && deps.modal?.ownInitiate ) {
			installThroughModal( slug, deps, page, deps.modal, deps.move );
			return;
		}

		await run( button, slug, onStatus => installIncluded( slug, deps, onStatus ) );
	} );

	// Compared in script, not in a selector: the slug comes from the URL.
	const waiting = resumeSlug
		? Array.from(
				root.querySelectorAll< HTMLButtonElement >( 'button[data-wpcom-marketplace-slug]' )
			).find( button => button.dataset.wpcomMarketplaceSlug === resumeSlug )
		: undefined;

	if ( ! waiting ) {
		return Promise.resolve();
	}

	// No request to install: WordPress.com queues the install itself after the move. This only watches for it.
	return run( waiting, resumeSlug, async () => {
		const outcome = await pollPlugins( resumeSlug, deps );

		// Not a reload, which would keep the parameter that started this.
		return outcome.kind === 'reload' ? { kind: 'navigate', url: deps.atomicTabUrl } : outcome;
	} );
}
