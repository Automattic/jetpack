import { Guide } from '@wordpress/components';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { SafeShield } from '../../sections/scan/safe-state';
import FeaturesArt from './features-art';
import ScanArt from './scan-art';
import './style.scss';
import type { ReactElement, ReactNode } from 'react';

const SEEN_KEY = `jetpack-protect-welcome-seen-${ window.location.host }`;
const SHELL_PAGE = 'jetpack-protect';
const PAGE_HIDDEN = 'jetpack-admin-shell:page-hidden';
const PAGE_SHOWN = 'jetpack-admin-shell:page-shown';

/**
 * Whether the welcome guide was already dismissed in this browser.
 *
 * @return True once dismissed; also true when storage is unreadable, so it never nags.
 */
function hasSeenWelcome(): boolean {
	try {
		return window.localStorage.getItem( SEEN_KEY ) === '1';
	} catch {
		return true;
	}
}

/**
 * Remember the dismissal, ignoring unavailable storage.
 */
function saveDismissal(): void {
	try {
		window.localStorage.setItem( SEEN_KEY, '1' );
	} catch {
		// Private browsing or full quota: the guide just greets them again next load.
	}
}

type WelcomePage = {
	art: ReactNode;
	title: string;
	body: string;
};

/**
 * The guide's pages: the new dashboard, Scan, then what's now bundled in.
 *
 * @return The pages, translated at render time.
 */
const getPages = (): WelcomePage[] => [
	{
		art: (
			<span className="jp-protect-welcome__art-badge">
				<SafeShield justScanned />
			</span>
		),
		title: __( 'Meet the new Protect', 'jetpack-protect-pkg' ),
		body: __(
			'Everything that keeps your site safe now lives on one dashboard. See your security status at a glance, and fix issues without leaving the page.',
			'jetpack-protect-pkg'
		),
	},
	{
		art: <ScanArt />,
		title: __( 'Daily vulnerability checks', 'jetpack-protect-pkg' ),
		body: __(
			'Every day, Protect checks WordPress, your plugins, and your themes against a database of known vulnerabilities, and shows you how to fix what it finds.',
			'jetpack-protect-pkg'
		),
	},
	{
		art: <FeaturesArt />,
		title: __( 'More protection, now built in', 'jetpack-protect-pkg' ),
		body: __(
			'Downtime monitoring, the firewall, and login protection now come with Protect. Enable them and manage them from this dashboard.',
			'jetpack-protect-pkg'
		),
	},
];

/**
 * First-visit welcome guide explaining what the Protect dashboard does.
 * `&welcome=1` re-opens it, and so does a new `openRequest`.
 *
 * @param props             - Component props.
 * @param props.deferred    - Skip it on this load (read once on mount) without recording a dismissal.
 * @param props.openRequest - Increment to open the guide again. Closing still records a dismissal.
 * @return The guide, or null once dismissed.
 */
export default function WelcomeModal( {
	deferred = false,
	openRequest = 0,
}: { deferred?: boolean; openRequest?: number } = {} ): ReactElement | null {
	const [ isOpen, setIsOpen ] = useState(
		() =>
			new URLSearchParams( window.location.search ).get( 'welcome' ) === '1' ||
			( ! deferred && ! hasSeenWelcome() )
	);
	// A request from before this mount was already answered, so only a later one opens the guide.
	const seenRequest = useRef( openRequest );

	useEffect( () => {
		if ( openRequest === seenRequest.current ) {
			return;
		}
		seenRequest.current = openRequest;
		setIsOpen( true );
	}, [ openRequest ] );

	/*
	 * The admin shell closes a page's dialogs with Escape as it hides the page; the close lands after page-hidden.
	 * That is leaving the page, not dismissing the guide, so it doesn't count.
	 */
	const leaving = useRef( false );
	useEffect( () => {
		if ( ! isOpen ) {
			return;
		}
		const onSwitch = ( event: Event ) => {
			if ( ( event as CustomEvent ).detail?.page === SHELL_PAGE ) {
				leaving.current = event.type === PAGE_HIDDEN;
			}
		};
		leaving.current = false;
		window.addEventListener( PAGE_HIDDEN, onSwitch );
		window.addEventListener( PAGE_SHOWN, onSwitch );
		return () => {
			window.removeEventListener( PAGE_HIDDEN, onSwitch );
			window.removeEventListener( PAGE_SHOWN, onSwitch );
		};
	}, [ isOpen ] );

	const dismiss = useCallback( () => {
		if ( ! leaving.current ) {
			saveDismissal();
		}
		setIsOpen( false );
	}, [] );

	if ( ! isOpen ) {
		return null;
	}

	return (
		<Guide
			className="jp-protect-welcome"
			contentLabel={ __( 'Welcome to Protect', 'jetpack-protect-pkg' ) }
			finishButtonText={ __( 'Get started', 'jetpack-protect-pkg' ) }
			onFinish={ dismiss }
			pages={ getPages().map( ( page, index ) => ( {
				image: (
					<div
						className={ `jp-protect-welcome__art jp-protect-welcome__art--${ index + 1 }` }
						aria-hidden="true"
					>
						{ page.art }
					</div>
				),
				content: (
					<>
						<h1 className="jp-protect-welcome__heading">{ page.title }</h1>
						<p className="jp-protect-welcome__text">{ page.body }</p>
					</>
				),
			} ) ) }
		/>
	);
}
