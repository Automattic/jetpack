import { getScriptData } from '@automattic/jetpack-script-data';
import {
	Button,
	FormTokenField,
	Modal,
	Notice,
	SelectControl,
	TextControl,
	TextareaControl,
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalHStack as HStack,
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalText as Text,
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { Card } from '@wordpress/ui';
import CategoryPicker from '../category-picker';
import { usePodcastSettings, useUpdatePodcastSettings } from '../hooks/use-podcast-settings';
import { getValidationIssues } from '../hooks/use-validation-issues';
import CoverImageControl from './cover-image-control';
import FeedRedirectCard from './feed-redirect-card';
import './style.scss';
import { TOPICS } from './topics';
import type { PodcastSettings, PodcastSettingsUpdate } from '../types';
import type { FocusEvent } from 'react';

const EXPLICIT_OPTIONS: Array< { label: string; value: string } > = [
	{ label: __( 'No', 'jetpack-podcast' ), value: 'no' },
	{ label: __( 'Yes', 'jetpack-podcast' ), value: 'yes' },
];

const SHOW_TYPE_OPTIONS: Array< { label: string; value: string } > = [
	{ label: __( 'Episodic', 'jetpack-podcast' ), value: 'episodic' },
	{ label: __( 'Serial', 'jetpack-podcast' ), value: 'serial' },
];

const feedLimitMax = getScriptData()?.podcast?.feed_limit_max;
const redirectSiteHosts = getScriptData()?.podcast?.redirect_site_hosts;

// Flatten the Apple Podcasts topic tree into one searchable token list for
// `FormTokenField`. Display strings use `Primary » Subtopic` (matching
// Calypso's renderer); storage strings use the legacy `Primary,Subtopic`
// shape (kept for `<itunes:category>` round-tripping). Two maps cover the
// bidirectional translation at save/read time.
const TOPIC_SUGGESTIONS: string[] = [];
const TOPIC_STORAGE_BY_DISPLAY = new Map< string, string >();
const TOPIC_DISPLAY_BY_STORAGE = new Map< string, string >();
const PARENTS_WITH_SUBTOPICS = new Set< string >();
for ( const topic of TOPICS ) {
	TOPIC_SUGGESTIONS.push( topic.label );
	TOPIC_STORAGE_BY_DISPLAY.set( topic.label, topic.key );
	TOPIC_DISPLAY_BY_STORAGE.set( topic.key, topic.label );
	if ( topic.subtopics.length > 0 ) {
		PARENTS_WITH_SUBTOPICS.add( topic.label );
	}
	for ( const sub of topic.subtopics ) {
		const display = `${ topic.label } » ${ sub.label }`;
		const storage = `${ topic.key },${ sub.key }`;
		TOPIC_SUGGESTIONS.push( display );
		TOPIC_STORAGE_BY_DISPLAY.set( display, storage );
		TOPIC_DISPLAY_BY_STORAGE.set( storage, display );
	}
}

const isKnownTopic = ( input: string ): boolean => TOPIC_SUGGESTIONS.includes( input );

const dropRedundantParents = ( displays: string[] ): string[] => {
	const hasSelectedChild = ( parent: string ): boolean =>
		displays.some( other => other.startsWith( `${ parent } » ` ) );
	return displays.filter( d => d.includes( ' » ' ) || ! hasSelectedChild( d ) );
};

const parentsMissingSubtopic = ( displays: string[] ): string[] =>
	displays.filter( d => ! d.includes( ' » ' ) && PARENTS_WITH_SUBTOPICS.has( d ) );

// String-valued setting keys (the ones used by text/textarea/email controls).
type StringFieldKey =
	| 'podcasting_title'
	| 'podcasting_summary'
	| 'podcasting_talent_name'
	| 'podcasting_copyright'
	| 'podcasting_email';

// Per-field editor used by every text/textarea/email control. Holds local
// state per keystroke, then commits on blur if the value differs from what's
// saved. Re-syncs from `stored` when the saved value changes externally.
// Spread directly onto `<TextControl>` etc. for `value` / `onChange` / `onBlur`.
const useFieldEditor = (
	stored: string,
	onCommit: ( value: string ) => void,
	normalize?: ( value: string ) => string
): { value: string; onChange: ( v: string ) => void; onBlur: () => void } => {
	const [ local, setLocal ] = useState( stored );
	useEffect( () => {
		setLocal( stored );
	}, [ stored ] );
	return {
		value: local,
		onChange: setLocal,
		onBlur: () => {
			const next = normalize ? normalize( local ) : local;
			setLocal( next );
			if ( next !== stored ) {
				onCommit( next );
			}
		},
	};
};

// Leaving a text field starts its save on mousedown, and the click that caused
// it only lands ~100ms later. Locking the instant the save starts would disable
// the control mid-press and swallow that click, so wait out a press first. Long
// enough for the click, short enough that a second deliberate edit still meets a
// locked form — and a save that beats the delay never flashes the tab grey.
const LOCK_DELAY_MS = 250;

// `disabled` covers the native controls; `aria-disabled` the buttons that stay
// focusable while locked.
const isControlDisabled = ( element: HTMLElement ): boolean =>
	( element as HTMLInputElement ).disabled === true ||
	element.getAttribute( 'aria-disabled' ) === 'true';

interface SettingsTabProps {
	onAfterDisable?: () => void;
}

const SettingsTab = ( { onAfterDisable }: SettingsTabProps = {} ) => {
	const { data: settings, isLoading } = usePodcastSettings();
	// Controls lock while a save is in flight: they autosave as you leave each
	// one, so a second edit landing mid-request would race it and be lost.
	const { mutate: saveSettings, mutateAsync, isPending: isSaving } = useUpdatePodcastSettings();
	const { createSuccessNotice } = useDispatch( noticesStore );

	const [ draft, setDraft ] = useState< PodcastSettings | null >( null );
	const [ confirmDisable, setConfirmDisable ] = useState( false );

	useEffect( () => {
		if ( settings && ! draft ) {
			setDraft( settings );
		}
	}, [ settings, draft ] );

	const [ isLocked, setIsLocked ] = useState( false );
	useEffect( () => {
		if ( ! isSaving ) {
			setIsLocked( false );
			return;
		}
		const timer = setTimeout( () => setIsLocked( true ), LOCK_DELAY_MS );
		return () => clearTimeout( timer );
	}, [ isSaving ] );

	// Disabling a control blurs it, and the browser has already moved focus to
	// <body> by the time effects run — so record focus on the way in instead.
	const lastFocused = useRef< HTMLElement | null >( null );
	const rememberFocus = useCallback( ( event: FocusEvent< HTMLDivElement > ) => {
		lastFocused.current = event.target;
	}, [] );

	// Focus leaving a control that is still enabled is the user's own move —
	// clicking into blank space, say — and there's nothing to hand back. Only the
	// lock taking focus away is worth undoing, and that control is already
	// disabled by the time it fires this.
	const forgetFocus = useCallback( ( event: FocusEvent< HTMLDivElement > ) => {
		if ( ! isControlDisabled( event.target ) ) {
			lastFocused.current = null;
		}
	}, [] );

	useEffect( () => {
		if ( isLocked ) {
			return;
		}
		const target = lastFocused.current;
		lastFocused.current = null;
		if ( ! target?.isConnected ) {
			return;
		}
		// Don't pull focus back from wherever the user has since moved it.
		if ( target.ownerDocument.activeElement === target.ownerDocument.body ) {
			target.focus();
		}
	}, [ isLocked ] );

	// The last values the server confirmed. A failed choice rolls back to these,
	// not to the draft, which may hold another choice that is still saving.
	const savedSettings = useRef( settings );
	useEffect( () => {
		savedSettings.current = settings;
	}, [ settings ] );

	// Which save owns each key the user has picked but the server hasn't
	// confirmed yet. Two saves can overlap before the controls lock, and a
	// response must not overwrite a pick a later save is still carrying.
	const pendingSaves = useRef( new Map< keyof PodcastSettings, number >() );
	const lastSaveId = useRef( 0 );

	// Take the server-merged record, but keep every pick that is still saving.
	const acceptSaved = useCallback( ( record: PodcastSettings ) => {
		savedSettings.current = record;
		const pending = Array.from( pendingSaves.current.keys() );
		setDraft( current =>
			current
				? { ...record, ...Object.fromEntries( pending.map( key => [ key, current[ key ] ] ) ) }
				: record
		);
	}, [] );

	// Save a partial update, then resync draft from the server-merged record so
	// `isDirty` and reference checks fall back to false on the saved keys.
	const commit = useCallback(
		( updates: PodcastSettingsUpdate ) => {
			saveSettings( updates, { onSuccess: acceptSaved } );
		},
		[ saveSettings, acceptSaved ]
	);

	// Curry `commit` once per field key so the per-field editor only knows
	// about strings. `useCallback` keeps refs stable for the editor's effect.
	const commitField = useCallback(
		( key: StringFieldKey ) => ( value: string ) =>
			commit( { [ key ]: value } as PodcastSettingsUpdate ),
		[ commit ]
	);

	const titleField = useFieldEditor(
		draft?.podcasting_title ?? '',
		commitField( 'podcasting_title' )
	);
	const summaryField = useFieldEditor(
		draft?.podcasting_summary ?? '',
		commitField( 'podcasting_summary' )
	);
	const talentNameField = useFieldEditor(
		draft?.podcasting_talent_name ?? '',
		commitField( 'podcasting_talent_name' )
	);
	const copyrightField = useFieldEditor(
		draft?.podcasting_copyright ?? '',
		commitField( 'podcasting_copyright' )
	);
	const emailField = useFieldEditor(
		draft?.podcasting_email ?? '',
		commitField( 'podcasting_email' )
	);

	const normalizeFeedLimit = useCallback(
		( value: string ) => {
			const parsed = Number.parseInt( value, 10 );
			if ( Number.isNaN( parsed ) || parsed < 1 ) {
				return String( draft?.podcasting_feed_limit ?? '' );
			}
			return String( feedLimitMax ? Math.min( parsed, feedLimitMax ) : parsed );
		},
		[ draft?.podcasting_feed_limit ]
	);
	const commitFeedLimit = useCallback(
		( value: string ) => commit( { podcasting_feed_limit: Number.parseInt( value, 10 ) } ),
		[ commit ]
	);
	const feedLimitField = useFieldEditor(
		String( draft?.podcasting_feed_limit ?? '' ),
		commitFeedLimit,
		normalizeFeedLimit
	);

	// Discrete choices show the new value right away instead of snapping back
	// to the saved one until the request returns, and roll back if it fails.
	const commitChoice = useCallback(
		( updates: PodcastSettingsUpdate ) => {
			const keys = Object.keys( updates ) as ( keyof PodcastSettings )[];
			const saveId = ++lastSaveId.current;
			keys.forEach( key => pendingSaves.current.set( key, saveId ) );

			// Release the keys this save still owns and return them. A key a
			// later save has taken over is that save's to settle.
			const settle = () =>
				keys.filter( key => {
					if ( pendingSaves.current.get( key ) !== saveId ) {
						return false;
					}
					pendingSaves.current.delete( key );
					return true;
				} );

			setDraft( current => current && { ...current, ...updates } );
			saveSettings( updates, {
				onSuccess: record => {
					settle();
					acceptSaved( record );
				},
				onError: () => {
					const owned = settle();
					const saved = savedSettings.current;
					if ( ! saved || owned.length === 0 ) {
						return;
					}
					const restored = Object.fromEntries( owned.map( key => [ key, saved[ key ] ] ) );
					setDraft( current => current && { ...current, ...restored } );
				},
			} );
		},
		[ saveSettings, acceptSaved ]
	);

	// Discrete-action handlers — these controls "commit" on each user choice
	// (no blur ambiguity), so they save immediately.
	const handleCategorySelect = useCallback(
		( id: number ) => commitChoice( { podcasting_category_id: id } ),
		[ commitChoice ]
	);
	const handleExplicitChange = useCallback(
		( value: string ) => commitChoice( { podcasting_explicit: value === 'yes' } ),
		[ commitChoice ]
	);
	const handleShowTypeChange = useCallback(
		( value: string ) =>
			commitChoice( { podcasting_show_type: value === 'serial' ? 'serial' : 'episodic' } ),
		[ commitChoice ]
	);
	const handleCoverSelect = useCallback(
		( id: number, url: string ) =>
			commitChoice( { podcasting_image: url, podcasting_image_id: id } ),
		[ commitChoice ]
	);
	const handleCoverRemove = useCallback(
		() => commitChoice( { podcasting_image: '', podcasting_image_id: 0 } ),
		[ commitChoice ]
	);
	const topicValue = useMemo(
		() =>
			[ draft?.podcasting_category_1, draft?.podcasting_category_2, draft?.podcasting_category_3 ]
				.map( storage =>
					// Fallback to the raw storage key if a saved value isn't in our
					// flat catalog. Happens when DB holds a category from an older
					// Apple taxonomy revision; surfaces the raw string in the UI
					// instead of dropping the value silently.
					storage ? ( TOPIC_DISPLAY_BY_STORAGE.get( storage ) ?? storage ) : ''
				)
				.filter( ( v ): v is string => !! v ),
		[ draft?.podcasting_category_1, draft?.podcasting_category_2, draft?.podcasting_category_3 ]
	);

	// Topics save on blur, not on every chip add/remove. Saving per change
	// caused the suggestions dropdown to close and reopen on each pick: the
	// `value` prop got a fresh reference after the round-trip, which `FormTokenField`
	// reads as a reason to reset its internal state. Holding a local draft until
	// focus leaves the wrapper keeps the dropdown stable while the user picks
	// multiple topics.
	const [ draftTopics, setDraftTopics ] = useState< string[] >( topicValue );

	// Re-sync from server when the saved values change externally (e.g. a
	// successful save merges new data into `draft`, or a different tab updates
	// the settings).
	useEffect( () => {
		setDraftTopics( topicValue );
	}, [ topicValue ] );

	const subtopicHints = useMemo( () => parentsMissingSubtopic( draftTopics ), [ draftTopics ] );

	const handleTopicsChange = useCallback( ( values: ( string | { value: string } )[] ) => {
		const displays = values.map( v => ( typeof v === 'string' ? v : v.value ) );
		setDraftTopics( dropRedundantParents( displays ).slice( 0, 3 ) );
	}, [] );

	const handleTopicsBlur = useCallback(
		( event: FocusEvent< HTMLDivElement > ) => {
			// Focus is bouncing between the input and a suggestion inside the
			// same wrapper — not a real "user is done" signal.
			if ( event.currentTarget.contains( event.relatedTarget as Node | null ) ) {
				return;
			}
			const stored = draftTopics.map( display => TOPIC_STORAGE_BY_DISPLAY.get( display ) ?? '' );
			const next = {
				podcasting_category_1: stored[ 0 ] ?? '',
				podcasting_category_2: stored[ 1 ] ?? '',
				podcasting_category_3: stored[ 2 ] ?? '',
			};
			if (
				next.podcasting_category_1 === ( draft?.podcasting_category_1 ?? '' ) &&
				next.podcasting_category_2 === ( draft?.podcasting_category_2 ?? '' ) &&
				next.podcasting_category_3 === ( draft?.podcasting_category_3 ?? '' )
			) {
				return;
			}
			commit( next );
		},
		[ draftTopics, draft, commit ]
	);

	const issues = useMemo(
		() => getValidationIssues( settings ?? draft ?? undefined ),
		[ settings, draft ]
	);

	const openConfirmDisable = useCallback( () => setConfirmDisable( true ), [] );
	const closeConfirmDisable = useCallback( () => setConfirmDisable( false ), [] );
	const onDisablePodcasting = useCallback( () => {
		setConfirmDisable( false );
		saveSettings( { podcasting_category_id: 0 }, { onSuccess: () => onAfterDisable?.() } );
	}, [ saveSettings, onAfterDisable ] );

	const handleRedirectSave = useCallback(
		async ( url: string ): Promise< string | null > => {
			const previousUrl = savedSettings.current?.podcasting_redirect_url ?? '';
			try {
				const record = await mutateAsync( { podcasting_redirect_url: url }, { silent: true } );
				acceptSaved( record );
				if ( url && url !== previousUrl && record.podcasting_redirect_url === previousUrl ) {
					return __(
						"Could not save this redirect URL. Enter a valid URL starting with https:// or http:// that isn't your current podcast feed.",
						'jetpack-podcast'
					);
				}
				const enabledMsg = __(
					'Feed redirect saved. Your feed may take a few minutes to update.',
					'jetpack-podcast'
				);
				const removedMsg = __(
					'Feed redirect removed. Your feed may take a few minutes to update.',
					'jetpack-podcast'
				);
				createSuccessNotice( url ? enabledMsg : removedMsg, { type: 'snackbar' } );
				return null;
			} catch {
				const saveErrorMsg = __(
					'Could not save this redirect URL. Please try again.',
					'jetpack-podcast'
				);
				const removeErrorMsg = __(
					'Could not remove the feed redirect. Please try again.',
					'jetpack-podcast'
				);
				return url ? saveErrorMsg : removeErrorMsg;
			}
		},
		[ mutateAsync, acceptSaved, createSuccessNotice ]
	);

	if ( isLoading || ! draft ) {
		return null;
	}

	return (
		<VStack
			spacing={ 4 }
			className="podcast__settings"
			onFocus={ rememberFocus }
			onBlur={ forgetFocus }
		>
			{ issues.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					<strong>{ __( 'Finish setting up your podcast', 'jetpack-podcast' ) }</strong>
					<ul className="podcast__settings-issues">
						{ issues.map( issue => (
							<li key={ issue }>{ issue }</li>
						) ) }
					</ul>
				</Notice>
			) }

			<Card.Root>
				<Card.Header>
					<Card.Title render={ <h2 /> }>{ __( 'Post category', 'jetpack-podcast' ) }</Card.Title>
				</Card.Header>
				<Card.Content>
					<VStack spacing={ 3 }>
						<Text variant="muted">
							{ __(
								'Posts in this category are treated as podcast episodes. Add an audio or video block to each one so listeners have something to play.',
								'jetpack-podcast'
							) }
						</Text>
						<CategoryPicker
							selectedId={ draft.podcasting_category_id }
							onSelect={ handleCategorySelect }
							disabled={ isLocked }
						/>
					</VStack>
				</Card.Content>
			</Card.Root>

			<Card.Root>
				<Card.Header>
					<Card.Title render={ <h2 /> }>{ __( 'Show details', 'jetpack-podcast' ) }</Card.Title>
				</Card.Header>
				<Card.Content>
					<VStack spacing={ 4 }>
						<Text variant="muted">
							{ __(
								'This information appears in podcast apps like Apple Podcasts and Spotify.',
								'jetpack-podcast'
							) }
						</Text>
						<CoverImageControl
							imageUrl={ draft.podcasting_image }
							imageId={ draft.podcasting_image_id }
							onSelect={ handleCoverSelect }
							onRemove={ handleCoverRemove }
							disabled={ isLocked }
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Title', 'jetpack-podcast' ) }
							disabled={ isLocked }
							{ ...titleField }
						/>
						<TextareaControl
							__nextHasNoMarginBottom
							label={ __( 'Summary/Description', 'jetpack-podcast' ) }
							rows={ 4 }
							disabled={ isLocked }
							{ ...summaryField }
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Hosts/Artist/Producer', 'jetpack-podcast' ) }
							disabled={ isLocked }
							{ ...talentNameField }
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Copyright', 'jetpack-podcast' ) }
							disabled={ isLocked }
							{ ...copyrightField }
						/>
					</VStack>
				</Card.Content>
			</Card.Root>

			<Card.Root>
				<Card.Header>
					<Card.Title render={ <h2 /> }>{ __( 'Feed settings', 'jetpack-podcast' ) }</Card.Title>
				</Card.Header>
				<Card.Content>
					<VStack spacing={ 4 }>
						<Text variant="muted">
							{ __(
								'Configure how your podcast appears in directories and apps.',
								'jetpack-podcast'
							) }
						</Text>
						<VStack spacing={ 1 }>
							<div onBlur={ handleTopicsBlur }>
								<FormTokenField
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									__experimentalExpandOnFocus
									__experimentalValidateInput={ isKnownTopic }
									help=""
									label={ __( 'Podcast topics', 'jetpack-podcast' ) }
									value={ draftTopics }
									suggestions={ TOPIC_SUGGESTIONS }
									onChange={ handleTopicsChange }
									maxLength={ 3 }
									disabled={ isLocked }
								/>
							</div>
							<Text variant="muted">
								{ __(
									'Choose how your podcast should be categorized within Apple Podcasts and other podcasting services. Pick up to three.',
									'jetpack-podcast'
								) }
							</Text>
							{ subtopicHints.length > 0 && (
								<Notice status="warning" isDismissible={ false }>
									{ __(
										'These topics have subtopics. Picking one helps Apple Podcasts and other directories place your show accurately:',
										'jetpack-podcast'
									) }
									<ul className="podcast__settings-issues">
										{ subtopicHints.map( name => (
											<li key={ name }>{ name }</li>
										) ) }
									</ul>
								</Notice>
							) }
						</VStack>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Explicit content', 'jetpack-podcast' ) }
							value={ draft.podcasting_explicit ? 'yes' : 'no' }
							onChange={ handleExplicitChange }
							options={ EXPLICIT_OPTIONS }
							disabled={ isLocked }
						/>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Show type', 'jetpack-podcast' ) }
							help={ __(
								'Episodic shows play in any order. Serial shows are meant to be heard oldest to newest, and Apple Podcasts orders them that way.',
								'jetpack-podcast'
							) }
							value={ draft.podcasting_show_type }
							onChange={ handleShowTypeChange }
							options={ SHOW_TYPE_OPTIONS }
							disabled={ isLocked }
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							type="email"
							label={ __( 'Owner email address', 'jetpack-podcast' ) }
							help={ __(
								'Included in your feed so podcast directories can verify ownership. Most require it for submission.',
								'jetpack-podcast'
							) }
							disabled={ isLocked }
							{ ...emailField }
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							type="number"
							min={ 1 }
							max={ feedLimitMax }
							step={ 1 }
							label={ __( 'Episodes in feed', 'jetpack-podcast' ) }
							help={ __(
								'How many of your most recent episodes the feed includes.',
								'jetpack-podcast'
							) }
							disabled={ isLocked }
							{ ...feedLimitField }
						/>
					</VStack>
				</Card.Content>
			</Card.Root>

			{ ( draft.podcasting_category_id > 0 ||
				Boolean( draft.podcasting_feed_url ) ||
				Boolean( draft.podcasting_redirect_url ) ) && (
				<FeedRedirectCard
					redirectUrl={ draft.podcasting_redirect_url }
					feedUrl={ draft.podcasting_feed_url }
					categoryId={ draft.podcasting_category_id }
					siteHosts={ redirectSiteHosts }
					disabled={ isLocked }
					onSave={ handleRedirectSave }
				/>
			) }

			<Card.Root>
				<Card.Header>
					<Card.Title render={ <h2 /> }>
						{ __( 'Stop publishing your podcast', 'jetpack-podcast' ) }
					</Card.Title>
				</Card.Header>
				<Card.Content>
					<VStack spacing={ 3 } alignment="flex-start">
						<Text variant="muted">
							{ __(
								'Stops publishing your podcast feed. Your show details stay saved, so you can set it up again later.',
								'jetpack-podcast'
							) }
						</Text>
						<Button
							variant="secondary"
							isDestructive
							onClick={ openConfirmDisable }
							disabled={ isLocked }
							accessibleWhenDisabled
						>
							{ __( 'Stop publishing', 'jetpack-podcast' ) }
						</Button>
					</VStack>
				</Card.Content>
			</Card.Root>

			{ confirmDisable && (
				<Modal
					title={ __( 'Stop publishing your podcast?', 'jetpack-podcast' ) }
					onRequestClose={ closeConfirmDisable }
				>
					<VStack spacing={ 4 }>
						<p>
							{ __(
								'Your podcast feed will stop being generated. Existing episodes stay in the assigned category and you can start publishing again at any time.',
								'jetpack-podcast'
							) }
						</p>
						<HStack justify="flex-end" spacing={ 3 }>
							<Button variant="tertiary" onClick={ closeConfirmDisable }>
								{ __( 'Cancel', 'jetpack-podcast' ) }
							</Button>
							<Button variant="primary" isDestructive onClick={ onDisablePodcasting }>
								{ __( 'Stop publishing', 'jetpack-podcast' ) }
							</Button>
						</HStack>
					</VStack>
				</Modal>
			) }
		</VStack>
	);
};

export default SettingsTab;
