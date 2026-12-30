/**
 * Discover view: a catalog of skills the site owner can hand to an AI agent,
 * a row per category, or one grid once filtered or searched. Each card sends
 * its skill to an agent through the shared hand-off (use-send-skill.js) and
 * opens it in the side panel beside the catalog (skill-panel.jsx).
 */

import { formatNumber } from '@automattic/number-formatters';
import { speak } from '@wordpress/a11y';
import { getScrollContainer } from '@wordpress/dom';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { closeSmall, search } from '@wordpress/icons';
import {
	ButtonLink,
	EmptyState,
	Icon,
	IconButton,
	InputControl,
	InputLayout,
	Text,
} from '@wordpress/ui';
import LoadingSpinner from '../components/loading-spinner';
import { EVENTS, recordAiHubEvent } from '../tracks';
import CategoryFilter, { ALL } from './category-filter';
import CategoryRow, { CategoryHeading } from './category-row';
import SendToAgentMenu from './send-to-agent';
import SkillCard from './skill-card';
import {
	PANEL_TITLE_ID,
	SKILLS_TITLE_ID,
	openSkillPanel,
	useOpenSkillSlug,
} from './skill-panel-state';
import {
	LEADING_SKILL_SLUGS,
	getCategoryName,
	getOrderedCategoryKeys,
	isInCategory,
	useCatalog,
} from './skills';
import SkillsBanner from './skills-banner';
import useSendSkill from './use-send-skill';
import useToolbarOffset from './use-toolbar-offset';
import { useIsWordPressAgentAvailable } from './wordpress-agent';

import './style.scss';

// Suggest a skill is a hand-off too: the agent files it through the connector's feedback tool.
const getSuggestion = () => ( {
	slug: 'suggest-a-skill',
	prompt: __(
		'I’d like to suggest a new skill for the WordPress.com skills catalog. Ask me what I’d like the skill to do, then use the WordPress.com connector’s send feedback tool to submit my suggestion.',
		'jetpack'
	),
} );
export const CATALOG_URL = 'https://agentskills.wordpress.com/';

// How long the search box must sit still before its result count is announced and recorded.
export const SEARCH_SETTLE_MS = 1000;

/**
 * Scroll the page back to its top: AdminPage's scrolling middle, or the window.
 *
 * @param {HTMLElement} node - An element inside the page.
 */
function scrollToTop( node ) {
	const reduce = window.matchMedia?.( '(prefers-reduced-motion: reduce)' ).matches;
	const options = { top: 0, behavior: reduce ? 'auto' : 'smooth' };
	( ( node && getScrollContainer( node.parentElement ) ) || window ).scrollTo( options );
}

/**
 * A category's skills, its leading ones first, the rest in the order given.
 *
 * @param {Array}  skills - The skills to pick from.
 * @param {string} key    - The category key.
 * @return {Array} The category's skills.
 */
function inCategory( skills, key ) {
	const members = skills.filter( skill => isInCategory( skill, key ) );
	const leaders = ( LEADING_SKILL_SLUGS[ key ] ?? [] )
		.map( slug => members.find( skill => skill.slug === slug ) )
		.filter( Boolean );
	return [ ...leaders, ...members.filter( skill => ! leaders.includes( skill ) ) ];
}

/**
 * Discover view.
 *
 * @return {object} Component markup.
 */
export default function Discover() {
	const { skills: catalog, isLoading, failure } = useCatalog();
	const showWordPressAgent = useIsWordPressAgentAvailable();
	const [ category, setCategory ] = useState( ALL );
	const [ query, setQuery ] = useState( '' );
	const searchRef = useRef( null );
	const emptyTitleRef = useRef( null );
	const toolbarUsedRef = useRef( false );
	// Announce only a failure this view waited for, not one it found on mount.
	const loadsHereRef = useRef( isLoading );

	// The toolbar sticks just under the hub's tab strip, not on top of it.
	const rootRef = useRef( null );
	useToolbarOffset( rootRef );

	// The cards' hand-off. The side panel runs its own, with its own location.
	const { send } = useSendSkill( { location: 'card' } );

	// Like SearchControl's clear button: empty the field and put the caret back.
	const clearSearch = useCallback( () => {
		setQuery( '' );
		searchRef.current?.focus();
	}, [] );

	const markToolbarUsed = useCallback( () => {
		toolbarUsedRef.current = true;
	}, [] );

	// Firefox leaves a search box's text on Escape; clear it as other browsers do.
	const handleSearchKeyDown = useCallback( event => {
		if ( event.key === 'Escape' && event.currentTarget.value ) {
			setQuery( '' );
		}
	}, [] );

	// The skill open in the side panel, which its card marks.
	const openSlug = useOpenSkillSlug();

	// The control that opened the panel, which takes focus back when it closes.
	const returnFocusRef = useRef( null );

	const openSkill = useCallback(
		skill => {
			// The open skill's View skill sends focus over to its panel.
			if ( skill.slug === openSlug ) {
				document.getElementById( PANEL_TITLE_ID )?.focus();
				return;
			}
			const { activeElement } = document;
			returnFocusRef.current = activeElement !== document.body ? activeElement : null;
			openSkillPanel( skill.slug, { source: 'card' } );
		},
		[ openSlug ]
	);

	// Closing the panel (X, Escape or Back) returns focus to the card's View
	// skill link, unless focus has already moved somewhere else. The panel
	// unmounts first, so its focus has dropped to the body by the next frame.
	// A card the filters hid hands it to the search box instead.
	const lastOpenRef = useRef( openSlug );
	useEffect( () => {
		const closed = lastOpenRef.current;
		lastOpenRef.current = openSlug;
		if ( ! closed || openSlug ) {
			return;
		}
		const frame = window.requestAnimationFrame( () => {
			const { activeElement } = document;
			if (
				activeElement &&
				activeElement !== document.body &&
				document.contains( activeElement ) &&
				// The closing panel stays until its column has gone; focus in it is as good as lost.
				! activeElement.closest( '.jetpack-ai-skill-panel' )
			) {
				return;
			}
			const opener = returnFocusRef.current;
			returnFocusRef.current = null;
			// A panel that opened from a link has no opener; Safari never focuses
			// a clicked link. Either way the card's own link stands in.
			const target = opener?.isConnected
				? opener
				: Array.from( document.querySelectorAll( '.jetpack-ai-discover__card-open' ) ).find( link =>
						link.getAttribute( 'href' )?.endsWith( '/' + closed )
					);
			( target ?? searchRef.current )?.focus();
		} );
		return () => window.cancelAnimationFrame( frame );
	}, [ openSlug ] );

	// A new category starts from the top, not wherever the last one was scrolled.
	const handleCategory = useCallback( key => {
		setCategory( key );
		recordAiHubEvent( EVENTS.DISCOVER_FILTERED, { category: key } );
		scrollToTop( rootRef.current );
	}, [] );

	// A skill counts toward each category it's in.
	const counts = { [ ALL ]: catalog.length };
	catalog.forEach( item =>
		item.categories.forEach( key => ( counts[ key ] = ( counts[ key ] ?? 0 ) + 1 ) )
	);
	const trimmed = query.trim();
	const needle = trimmed.toLocaleLowerCase();
	// A category's leading skills head it, as a row or filtered; a search
	// keeps catalog order.
	const isNarrowed = category !== ALL || !! needle;
	// The summary too: it is the text the card shows.
	const searched = catalog.filter(
		item =>
			! needle ||
			[ item.title, item.humanDescription, item.summary, item.description ]
				.filter( Boolean )
				.join( ' ' )
				.toLocaleLowerCase()
				.includes( needle )
	);
	let matching = searched;
	if ( category !== ALL ) {
		matching = needle
			? searched.filter( item => isInCategory( item, category ) )
			: inCategory( searched, category );
	}

	// Once a search settles, changes category or is cleared, announce the count, and record a
	// search but never its text. A loading or empty catalog has no count to give.
	const resultCount = matching.length;
	const hasCatalog = catalog.length > 0;
	const wasSearching = useRef( false );
	useEffect( () => {
		if ( isLoading || ! hasCatalog || ! ( needle || wasSearching.current ) ) {
			return;
		}
		const panelAtStart = lastOpenRef.current;
		const timer = setTimeout( () => {
			wasSearching.current = !! needle;
			// A panel that opened or closed meanwhile moved focus, which is read instead.
			if ( lastOpenRef.current === panelAtStart ) {
				speak(
					resultCount
						? sprintf(
								/* translators: %s: how many skills match the search. */
								_n( '%s skill found.', '%s skills found.', resultCount, 'jetpack' ),
								formatNumber( resultCount )
							)
						: __( 'No skills found.', 'jetpack' )
				);
			}
			if ( needle ) {
				recordAiHubEvent( EVENTS.DISCOVER_SEARCHED, { results: resultCount, category } );
			}
		}, SEARCH_SETTLE_MS );
		return () => clearTimeout( timer );
	}, [ needle, resultCount, category, isLoading, hasCatalog ] );

	// Nothing loaded: the catalog link leads, and there is nothing to search or filter.
	// Not while loading: useToolbarOffset finds the toolbar only on mount.
	const isCatalogEmpty = ! isLoading && ! catalog.length;
	// Offline Mode fetches nothing, so an empty catalog there is expected, not a failure.
	const isOffline = window?.jetpackAiSettings?.isOfflineMode === true;
	const hasFailed = isCatalogEmpty && ! isOffline;
	useEffect( () => {
		if ( hasFailed ) {
			recordAiHubEvent( EVENTS.DISCOVER_LOAD_FAILED, { reason: failure } );
		}
	}, [ hasFailed, failure ] );

	let emptyTitle = __( 'No skills match', 'jetpack' );
	let emptyDescription = __(
		'Tell us what you need, or browse everything in the public catalog.',
		'jetpack'
	);
	if ( isCatalogEmpty && isOffline ) {
		emptyTitle = __( 'Skills load once Offline Mode is off', 'jetpack' );
		emptyDescription = __( 'Until then, browse everything in the public catalog.', 'jetpack' );
	} else if ( isCatalogEmpty ) {
		emptyTitle = __( 'Skills couldn’t be loaded', 'jetpack' );
		// Only a reload asks again, and the site holds a failure for FAILURE_CACHE_TTL.
		emptyDescription = __(
			'Reload the page in a few minutes, or browse everything in the public catalog.',
			'jetpack'
		);
	} else if ( trimmed ) {
		emptyTitle = sprintf(
			/* translators: %s: what the user searched for. */
			__( 'No skills match “%s”', 'jetpack' ),
			trimmed
		);
	}

	// A failed load removes the toolbar: focus the message if focus went with it, otherwise announce it.
	useEffect( () => {
		if ( ! hasFailed || ! loadsHereRef.current ) {
			return;
		}
		const doc = rootRef.current?.ownerDocument;
		const lost = ! doc?.activeElement || doc.activeElement === doc.body;
		// A focused heading is read whatever the screen reader's settings; a live region spoken with it is dropped.
		if ( toolbarUsedRef.current && lost && emptyTitleRef.current ) {
			emptyTitleRef.current.focus();
			return;
		}
		speak(
			sprintf(
				/* translators: 1: why skills aren't listed, e.g. "Skills couldn’t be loaded". 2: what to do next. */
				__( '%1$s. %2$s', 'jetpack' ),
				emptyTitle,
				emptyDescription
			)
		);
	}, [ hasFailed, emptyTitle, emptyDescription ] );

	const renderCard = ( item, headingLevel ) => (
		<SkillCard
			key={ item.slug }
			skill={ item }
			headingLevel={ headingLevel }
			onView={ openSkill }
			isOpen={ item.slug === openSlug }
			onSend={ send }
			showWordPressAgent={ showWordPressAgent }
		/>
	);

	const suggest = useCallback( agent => send( getSuggestion(), agent, 'suggest' ), [ send ] );
	const suggestFromEmpty = useCallback(
		agent => send( getSuggestion(), agent, 'suggest_empty' ),
		[ send ]
	);

	// Each empty state's catalog link counts apart from the others.
	let linkType = 'discover';
	if ( hasFailed ) {
		linkType = 'discover_failed';
	} else if ( isCatalogEmpty ) {
		linkType = 'discover_offline';
	}
	const recordLink = link => () =>
		recordAiHubEvent( EVENTS.LINK_CLICK, { link_type: linkType, link } );

	const catalogLink = (
		<ButtonLink
			href={ CATALOG_URL }
			openInNewTab
			variant={ isCatalogEmpty ? 'solid' : 'outline' }
			tone={ isCatalogEmpty ? 'brand' : 'neutral' }
			onClick={ recordLink( 'catalog' ) }
		>
			{ __( 'Browse the full catalog', 'jetpack' ) }
		</ButtonLink>
	);

	return (
		<div className="jetpack-ai-discover" ref={ rootRef }>
			<div className="jetpack-ai-discover__intro">
				<div className="jetpack-ai-discover__intro-text">
					<Text render={ <h2 id={ SKILLS_TITLE_ID } tabIndex={ -1 } /> } variant="heading-xl">
						{ __( 'Skills for your AI agent', 'jetpack' ) }
					</Text>
					<Text render={ <p /> } variant="body-md" className="jetpack-ai-discover__muted">
						{ __( 'Give your agent the expertise to run your site.', 'jetpack' ) }
					</Text>
				</div>
				<SendToAgentMenu
					variant="minimal"
					className="jetpack-ai-discover__suggest"
					triggerText={ __( 'Suggest a skill', 'jetpack' ) }
					onSend={ suggest }
					showWordPressAgent={ false }
				/>
			</div>

			<SkillsBanner />

			{ ! isCatalogEmpty && (
				<div className="jetpack-ai-discover__toolbar" onFocus={ markToolbarUsed }>
					<CategoryFilter value={ category } counts={ counts } onChange={ handleCategory } />
					<InputControl
						ref={ searchRef }
						className="jetpack-ai-discover__search"
						type="search"
						label={ __( 'Search skills', 'jetpack' ) }
						hideLabelFromVision
						placeholder={ __( 'Search skills', 'jetpack' ) }
						value={ query }
						onValueChange={ setQuery }
						onKeyDown={ handleSearchKeyDown }
						prefix={
							<InputLayout.Slot className="jetpack-ai-discover__search-icon">
								<Icon icon={ search } size={ 20 } />
							</InputLayout.Slot>
						}
						suffix={
							query ? (
								<InputLayout.Slot padding="minimal">
									<IconButton
										icon={ closeSmall }
										label={ __( 'Clear search', 'jetpack' ) }
										variant="minimal"
										tone="neutral"
										size="compact"
										onClick={ clearSearch }
									/>
								</InputLayout.Slot>
							) : null
						}
					/>
				</div>
			) }

			{ /* Unfiltered, a row per category; a filter or a search shows one grid. */ }
			{ matching.length > 0 && ! isNarrowed && (
				<div className="jetpack-ai-discover__rows">
					{ getOrderedCategoryKeys( counts ).map( key => (
						<CategoryRow key={ key } title={ getCategoryName( key ) } count={ counts[ key ] }>
							{ inCategory( matching, key ).map( item => renderCard( item, 4 ) ) }
						</CategoryRow>
					) ) }
				</div>
			) }
			{ matching.length > 0 && isNarrowed && (
				<div className="jetpack-ai-discover__row">
					{ /* A filtered category keeps its heading, as its row has. */ }
					{ category !== ALL && (
						<div className="jetpack-ai-discover__row-header">
							<CategoryHeading title={ getCategoryName( category ) } count={ matching.length } />
						</div>
					) }
					<div className="jetpack-ai-discover__grid">
						{ matching.map( item => renderCard( item, category !== ALL ? 4 : 3 ) ) }
					</div>
				</div>
			) }
			{ isLoading && <LoadingSpinner /> }
			{ ! isLoading && matching.length === 0 && (
				<EmptyState.Root className="jetpack-ai-discover__empty">
					<EmptyState.Icon icon={ search } />
					<EmptyState.Title
						ref={ emptyTitleRef }
						className="jetpack-ai-discover__empty-title"
						tabIndex={ -1 }
					>
						{ emptyTitle }
					</EmptyState.Title>
					<EmptyState.Description>{ emptyDescription }</EmptyState.Description>
					<EmptyState.Actions>
						{ isCatalogEmpty && catalogLink }
						<SendToAgentMenu
							variant={ isCatalogEmpty ? 'outline' : 'solid' }
							size="default"
							triggerText={ __( 'Suggest a skill', 'jetpack' ) }
							onSend={ suggestFromEmpty }
							showWordPressAgent={ false }
						/>
						{ ! isCatalogEmpty && catalogLink }
					</EmptyState.Actions>
				</EmptyState.Root>
			) }
		</div>
	);
}
