import { formatNumber } from '@automattic/number-formatters';
import { speak } from '@wordpress/a11y';
import { DropZone, FormTokenField, TextareaControl, ToggleControl } from '@wordpress/components';
import {
	createInterpolateElement,
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, _n, sprintf } from '@wordpress/i18n';
import { check, cloudUpload, Icon } from '@wordpress/icons';
import { Button, Dialog, Notice, Stack, Tabs, Text } from '@wordpress/ui';
import { useAddSubscribersMutation } from '../../data/use-add-subscribers-mutation';
import { isJobInProgress, isJobStale, useImportJobs } from '../../data/use-import-jobs';
import { useNewsletterCategories } from '../../data/use-newsletter-categories';
import { useResetImportMutation } from '../../data/use-reset-import-mutation';
import { useWelcomeEmailDefault } from '../../data/use-welcome-email-default';
import { extractEmailsFromCsv } from '../../lib/csv-parse';
import { recordTracksEvent } from '../../lib/tracks';
import './add-subscribers-modal.scss';
import type { ImportJob, WelcomeEmailDefault } from '../../data/types';
import type { JSX, KeyboardEvent } from 'react';

type Props = {
	isOpen: boolean;
	onClose: () => void;
};

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

// Help-center articles for exporting a subscriber list from each supported platform, linked from
// the CSV upload tab the same way Calypso links them.
const PLATFORM_EXPORT_URLS = {
	beehiiv: 'https://www.beehiiv.com/support/article/12234988536215-how-to-export-subscribers',
	ghost: 'https://ghost.org/help/exports/#members',
	kit: 'https://help.kit.com/en/articles/2502489-how-to-export-subscribers-in-kit',
	mailchimp: 'https://mailchimp.com/help/view-export-contacts/',
	medium: 'https://help.medium.com/hc/en-us/articles/360059837393-Email-subscriptions',
	patreon:
		'https://support.patreon.com/hc/en-gb/articles/360004385971-How-do-I-manage-my-members#h_01EQGYDNF2J3XR12ABBMTZPSQM',
};

// Text formats the importer accepts. The picker's `accept` attribute and the drag-and-drop
// validation both derive from this single list, so click-to-upload and drop enforce the same set.
const ACCEPTED_CSV_EXTENSIONS = [ 'csv', 'txt', 'tsv' ];
const ACCEPTED_CSV_ACCEPT_ATTR = [
	...ACCEPTED_CSV_EXTENSIONS.map( extension => `.${ extension }` ),
	'text/csv',
	'text/plain',
].join( ',' );

/**
 * Whether a file is one of the accepted text exports, by extension. Extension-based because CSV
 * MIME types are unreliable (often empty or `application/vnd.ms-excel`), and this matches the
 * `accept` attribute the file picker already advertises — so a dropped file is held to the same
 * rule the picker enforces.
 *
 * @param file - Candidate file.
 * @return True when the extension is one we parse.
 */
function isAcceptedCsvFile( file: File ): boolean {
	const name = file.name.toLowerCase();
	const dot = name.lastIndexOf( '.' );
	const extension = dot === -1 ? '' : name.slice( dot + 1 );
	return ACCEPTED_CSV_EXTENSIONS.includes( extension );
}

type TabValue = 'manual' | 'upload' | 'substack';

/**
 * Consent + large-import review notice shown under both the manual and CSV entry forms.
 *
 * @return Two-paragraph notice.
 */
function ImportConsentNotice(): JSX.Element {
	return (
		// Match the muted gray of the WordPress control "help" text the notice sits beneath.
		<Stack
			direction="column"
			gap="xs"
			style={ { color: 'var(--wpds-color-foreground-content-neutral-weak)' } }
		>
			<Text variant="body-sm">
				{ __(
					'Large subscriber imports may need a manual review. During the review, new imports and newsletter emails are paused.',
					'jetpack-newsletter'
				) }
			</Text>
			<Text variant="body-sm">
				{ __(
					'By clicking “Add subscribers,” you represent that you’ve obtained the appropriate consent to email each person. Spam complaints or high bounce rate from your subscribers may lead to action against your account.',
					'jetpack-newsletter'
				) }
			</Text>
		</Stack>
	);
}

type CategoriesFieldProps = {
	// Currently selected category ids, owned by the parent tab so they can be sent on submit.
	selectedIds: number[];
	// Called with the next set of selected ids as the user toggles the section or edits tokens.
	onChange: ( ids: number[] ) => void;
	// Whether editing is blocked (an import is already running).
	disabled: boolean;
};

/**
 * Optional "add these subscribers to specific categories" picker, mirroring Calypso's
 * `CategoriesSection` on the Add Subscribers flow. Renders nothing unless the site has Newsletter
 * categories enabled and at least one exists — the same gate Calypso uses — so it stays invisible
 * on sites that don't use categories. A toggle reveals a token field of the site's categories;
 * selected ids are lifted to the parent tab, which sends them with the import.
 *
 * WordPress stores term names HTML-encoded (`Tips &amp; Tricks`), so names are decoded for display
 * and mapped back to ids on change. Two categories sharing a decoded name is not something WP.com
 * prevents, but it's rare enough that a name-keyed lookup is the same tradeoff Calypso makes.
 *
 * @param props             - Component props.
 * @param props.selectedIds - Selected category ids.
 * @param props.onChange    - Selection change handler.
 * @param props.disabled    - Whether editing is blocked.
 * @return Picker element, or null when categories aren't available.
 */
function CategoriesField( {
	selectedIds,
	onChange,
	disabled,
}: CategoriesFieldProps ): JSX.Element | null {
	const { data } = useNewsletterCategories();
	const [ isEnabled, setIsEnabled ] = useState( false );

	const categories = useMemo( () => data?.newsletter_categories ?? [], [ data ] );

	// Name <-> id maps, keyed on the decoded name the token field shows the user.
	const { nameById, idByName } = useMemo( () => {
		const byId = new Map< number, string >();
		const byName = new Map< string, number >();
		for ( const category of categories ) {
			const name = decodeEntities( category.name );
			byId.set( category.id, name );
			byName.set( name, category.id );
		}
		return { nameById: byId, idByName: byName };
	}, [ categories ] );

	const handleToggle = useCallback(
		( next: boolean ) => {
			setIsEnabled( next );
			// Clear any prior selection when the section is switched off so a hidden picker never
			// smuggles categories into the import.
			if ( ! next ) {
				onChange( [] );
			}
		},
		[ onChange ]
	);

	const handleTokensChange = useCallback(
		( tokens: ( string | { value: string } )[] ) => {
			const ids = tokens
				.map( token => idByName.get( typeof token === 'string' ? token : token.value ) )
				.filter( ( id ): id is number => typeof id === 'number' );
			onChange( ids );
		},
		[ idByName, onChange ]
	);

	// Memoized because FormTokenField reopens a focused list whenever it gets a new `value` array.
	const selectedNames = useMemo(
		() =>
			selectedIds
				.map( id => nameById.get( id ) )
				.filter( ( name ): name is string => typeof name === 'string' ),
		[ selectedIds, nameById ]
	);

	// Only offer the picker when the feature is on and there's at least one category to pick.
	if ( ! data?.enabled || categories.length === 0 ) {
		return null;
	}

	return (
		<Stack direction="column" gap="sm" onKeyDown={ keepDialogOpenOnListEscape }>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Add these subscribers to specific categories', 'jetpack-newsletter' ) }
				checked={ isEnabled }
				onChange={ handleToggle }
				disabled={ disabled }
			/>
			{ isEnabled ? (
				<FormTokenField
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					__experimentalExpandOnFocus
					className="jetpack-newsletter__categories-input"
					help=""
					label={ __( 'Categories', 'jetpack-newsletter' ) }
					placeholder={ __( 'Type to add categories', 'jetpack-newsletter' ) }
					value={ selectedNames }
					suggestions={ Array.from( idByName.keys() ) }
					onChange={ handleTokensChange }
					disabled={ disabled }
				/>
			) : null }
		</Stack>
	);
}

/**
 * FormTokenField only preventDefaults Escape, which Dialog ignores, so stop it here while the
 * category list is open to close just the list.
 *
 * @param event - Key event bubbling up from the token field.
 */
function keepDialogOpenOnListEscape( event: KeyboardEvent< HTMLDivElement > ): void {
	const isListOpen = ( event.target as HTMLElement ).getAttribute( 'aria-expanded' ) === 'true';
	if ( event.key === 'Escape' && isListOpen ) {
		event.stopPropagation();
	}
}

/**
 * Why the welcome email is off by default, or null when it's on.
 *
 * @param reason - The reason WP.com gave for the site's default.
 * @return Help text, or null.
 */
function getWelcomeEmailOffReason( reason: WelcomeEmailDefault[ 'reason' ] ): string | null {
	switch ( reason ) {
		case 'coming_soon':
			return __( 'Off by default while your site is in Coming Soon mode.', 'jetpack-newsletter' );
		case 'private':
			return __( 'Off by default while your site is private.', 'jetpack-newsletter' );
		case 'staging':
			return __( 'Off by default on staging sites.', 'jetpack-newsletter' );
		default:
			return null;
	}
}

type WelcomeEmailFieldProps = {
	// The user's choice, or undefined until they change the toggle.
	value: boolean | undefined;
	onChange: ( next: boolean ) => void;
	disabled: boolean;
};

/**
 * "Send a welcome email" toggle, preselected from the site's default. Hidden when the default
 * can't be loaded, which leaves the choice to WP.com as before.
 *
 * @param props          - Component props.
 * @param props.value    - The user's choice, if any.
 * @param props.onChange - Change handler.
 * @param props.disabled - Whether editing is blocked.
 * @return Toggle, or null.
 */
function WelcomeEmailField( {
	value,
	onChange,
	disabled,
}: WelcomeEmailFieldProps ): JSX.Element | null {
	const { data } = useWelcomeEmailDefault( true );

	if ( ! data ) {
		return null;
	}

	return (
		<ToggleControl
			__nextHasNoMarginBottom
			label={ __( 'Send a welcome email', 'jetpack-newsletter' ) }
			help={ getWelcomeEmailOffReason( data.reason ) ?? undefined }
			checked={ value ?? data.send_welcome_email }
			onChange={ onChange }
			disabled={ disabled }
		/>
	);
}

/**
 * Calypso's Substack importer wizard. We don't reimplement the multi-step Stripe / paid-plan
 * flow inside the dashboard — we link out, the same way Calypso does on its own subscribers page.
 *
 * @param hostname - Current site hostname (used as the WPCOM site slug).
 * @return Absolute URL.
 */
function getSubstackImportUrl( hostname: string ): string {
	const params = new URLSearchParams( {
		ref: 'wp-admin-newsletter-ui',
		siteSlug: hostname,
	} );
	return `https://wordpress.com/setup/site-setup/importerSubstack?${ params.toString() }`;
}

/**
 * Split a textarea body into individual addresses. Accepts newlines, commas, semicolons, or
 * whitespace as separators — same forgiving parser Calypso uses.
 *
 * @param raw - Raw textarea content.
 * @return Trimmed, non-empty entries.
 */
function splitEntries( raw: string ): string[] {
	return raw
		.split( /[\s,;]+/ )
		.map( entry => entry.trim() )
		.filter( Boolean );
}

/**
 * Sort a list of entries into valid + invalid emails using the same predicate the table search
 * field uses. Keeps both lists deterministic for the inline warning UI.
 *
 * @param entries - Candidate strings.
 * @return Sorted-and-categorized result.
 */
function partitionEmails( entries: string[] ): { valid: string[]; invalid: string[] } {
	return {
		valid: entries.filter( entry => EMAIL_RE.test( entry ) ),
		invalid: entries.filter( entry => ! EMAIL_RE.test( entry ) ),
	};
}

/**
 * Inline warning for entries that couldn't be parsed as emails.
 *
 * @param props         - Component props.
 * @param props.invalid - Entries that failed the email predicate.
 * @return Notice element, or null when the list is empty.
 */
function InvalidEntriesNotice( { invalid }: { invalid: string[] } ): JSX.Element | null {
	if ( invalid.length === 0 ) {
		return null;
	}
	return (
		<Notice.Root intent="warning">
			<Notice.Description>
				{ sprintf(
					// translators: %s: comma-separated list of invalid email addresses.
					__(
						'These entries don’t look like valid email addresses and will be skipped: %s',
						'jetpack-newsletter'
					),
					invalid.slice( 0, 8 ).join( ', ' ) +
						( invalid.length > 8 ? `, +${ invalid.length - 8 }` : '' )
				) }
			</Notice.Description>
		</Notice.Root>
	);
}

/**
 * Status notice shown while WP.com is running an import for this site (one import runs per site
 * at a time, so the form below is disabled). The stale variant mirrors Calypso's
 * `StaleImportJobsNotice`: after 24 hours a stuck job gets a "Cancel import" escape hatch — or,
 * when a previous job was already cancelled, a pointer to support.
 *
 * @param props      - Component props.
 * @param props.jobs - Import jobs, newest first.
 * @return Notice element, or null when no import is running.
 */
function ImportStatusNotice( { jobs }: { jobs: ImportJob[] } ): JSX.Element | null {
	const resetMutation = useResetImportMutation();
	const handleCancelImport = useCallback( () => resetMutation.mutate(), [ resetMutation ] );

	let message: string | null = null;
	let notice: JSX.Element | null = null;
	// Each variant carries a `key` so switching variants remounts the notice instead of reusing
	// the previous variant's subtree state.
	if ( jobs.some( isJobInProgress ) ) {
		if ( ! jobs.some( job => isJobStale( job ) ) ) {
			message = __(
				'Your subscribers are being imported. This may take a few minutes. You can close this window and we’ll notify you when the import is complete.',
				'jetpack-newsletter'
			);
			notice = (
				<Notice.Root key="import-in-progress" intent="info">
					<Notice.Description>{ message }</Notice.Description>
				</Notice.Root>
			);
		} else if ( jobs[ 1 ]?.status === 'cancelled' ) {
			// Mirrors Calypso: once a reset has already been tried (the previous job shows as
			// cancelled), another "Cancel import" is unlikely to help — point at support instead.
			message = __(
				'Your recent import is taking longer than expected to complete. If this issue persists, please contact our support team for assistance.',
				'jetpack-newsletter'
			);
			notice = (
				<Notice.Root key="import-stale-support" intent="warning">
					<Notice.Description>{ message }</Notice.Description>
					<Notice.Actions>
						<Notice.ActionLink
							href="https://jetpack.com/support/newsletter/import-subscribers/"
							openInNewTab
						>
							{ __( 'Learn more', 'jetpack-newsletter' ) }
						</Notice.ActionLink>
					</Notice.Actions>
				</Notice.Root>
			);
		} else {
			message = __(
				'Your recent import is taking longer than expected to complete. Please cancel your import and try again.',
				'jetpack-newsletter'
			);
			notice = (
				<Notice.Root key="import-stale" intent="warning">
					<Notice.Description>{ message }</Notice.Description>
					<Notice.Actions>
						<Notice.ActionButton onClick={ handleCancelImport } loading={ resetMutation.isPending }>
							{ __( 'Cancel import', 'jetpack-newsletter' ) }
						</Notice.ActionButton>
					</Notice.Actions>
				</Notice.Root>
			);
		}
	}

	useEffect( () => {
		if ( message ) {
			speak( message, 'polite' );
		}
	}, [ message ] );

	return notice;
}

type SubmitButtonProps = {
	count: number;
	isPending: boolean;
	disabled?: boolean;
	onClick: () => void;
};

/**
 * Primary submit button reused by both the manual + upload tabs. Pluralizes the label and
 * disables itself when the user has nothing to submit.
 *
 * @param props           - Component props.
 * @param props.count     - Number of valid emails to import.
 * @param props.isPending - Whether the underlying mutation is in flight.
 * @param props.disabled  - Whether submitting is blocked (an import is already running).
 * @param props.onClick   - Submit handler.
 * @return Submit button.
 */
function SubmitButton( { count, isPending, disabled, onClick }: SubmitButtonProps ): JSX.Element {
	const label =
		count > 0
			? sprintf(
					// translators: %s: formatted number of subscribers to add.
					_n( 'Add %s subscriber', 'Add %s subscribers', count, 'jetpack-newsletter' ),
					formatNumber( count )
				)
			: __( 'Add subscribers', 'jetpack-newsletter' );
	return (
		<Button
			onClick={ onClick }
			loading={ isPending }
			disabled={ disabled || isPending || count === 0 }
		>
			{ label }
		</Button>
	);
}

type AddTabProps = {
	mutation: ReturnType< typeof useAddSubscribersMutation >;
	// True while WP.com is already running an import — submitting would be rejected upstream.
	importInProgress: boolean;
	onClose: () => void;
};

/**
 * Manual entry tab. Plain textarea + same forgiving comma/semicolon/whitespace parser the
 * original modal shipped with.
 *
 * @param props                  - Component props.
 * @param props.mutation         - Shared add-subscribers mutation handle.
 * @param props.importInProgress - Whether an import is already running.
 * @param props.onClose          - Close handler invoked after a successful submit.
 * @return Tab body.
 */
function ManualTab( { mutation, importInProgress, onClose }: AddTabProps ): JSX.Element {
	const [ value, setValue ] = useState( '' );
	const [ categoryIds, setCategoryIds ] = useState< number[] >( [] );
	const [ sendWelcomeEmail, setSendWelcomeEmail ] = useState< boolean | undefined >();

	// Submit button reflects the *live* value so the user never has to wait to submit — typing one
	// valid email enables the CTA right away.
	const { valid } = useMemo( () => partitionEmails( splitEntries( value ) ), [ value ] );

	// Inline warning only updates when the textarea loses focus, so a half-typed `reader@`
	// doesn't flash a "looks invalid" notice mid-word. We hold the most-recently-blurred value
	// and re-partition that — clearing it again as the user starts typing again so a stale
	// warning isn't shown after the user starts fixing it.
	const [ blurredValue, setBlurredValue ] = useState( '' );
	const handleChange = useCallback(
		( next: string ) => {
			setValue( next );
			if ( blurredValue !== '' ) {
				setBlurredValue( '' );
			}
		},
		[ blurredValue ]
	);
	const handleBlur = useCallback( () => setBlurredValue( value ), [ value ] );
	const { invalid } = useMemo(
		() => partitionEmails( splitEntries( blurredValue ) ),
		[ blurredValue ]
	);

	const handleSubmit = useCallback( () => {
		if ( valid.length === 0 ) {
			return;
		}
		mutation.mutate(
			{ emails: valid, categories: categoryIds, sendWelcomeEmail },
			{
				onSuccess: () => {
					setValue( '' );
					setBlurredValue( '' );
					setCategoryIds( [] );
					setSendWelcomeEmail( undefined );
					onClose();
				},
			}
		);
	}, [ categoryIds, mutation, onClose, sendWelcomeEmail, valid ] );

	return (
		<Stack direction="column" gap="md">
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __( 'Email addresses', 'jetpack-newsletter' ) }
				help={ __(
					'Enter one email per line. We’ll automatically clean duplicate, incomplete, outdated, or spammy emails.',
					'jetpack-newsletter'
				) }
				value={ value }
				onChange={ handleChange }
				onBlur={ handleBlur }
				rows={ 6 }
				placeholder="reader@example.com&#10;another@example.com"
			/>
			<CategoriesField
				selectedIds={ categoryIds }
				onChange={ setCategoryIds }
				disabled={ importInProgress }
			/>
			<WelcomeEmailField
				value={ sendWelcomeEmail }
				onChange={ setSendWelcomeEmail }
				disabled={ importInProgress }
			/>
			<ImportConsentNotice />
			<InvalidEntriesNotice invalid={ invalid } />
			<Stack direction="row" justify="end" gap="sm">
				<SubmitButton
					count={ valid.length }
					isPending={ mutation.isPending }
					disabled={ importInProgress }
					onClick={ handleSubmit }
				/>
			</Stack>
		</Stack>
	);
}

type CsvDropzoneProps = {
	// Name of the currently selected file, or null before one is chosen.
	fileName: string | null;
	// Whether selection is blocked (an import is already in flight).
	disabled: boolean;
	// Called with the picked or dropped file.
	onFile: ( file: File ) => void;
	// Ref to the hidden <input>, shared with UploadTab so it can reset the value after a submit.
	inputRef: React.RefObject< HTMLInputElement >;
};

/**
 * Clickable + drag-and-drop CSV drop area. Visually replaces the bare file input: the real
 * `<input>` stays in the DOM but hidden and is driven through `inputRef`, so a click anywhere in the
 * box — or a keyboard activation — opens the native picker. Core's `<DropZone>` (the same primitive
 * the modernized VideoPress Library uses) overlays the box and handles the drag-and-drop, showing
 * its accent-colored "drop to upload" overlay while a file is dragged over. The inactive DropZone is
 * `visibility: hidden`, so it never blocks the click target underneath.
 *
 * @param props          - Component props.
 * @param props.fileName - Name of the selected file, or null.
 * @param props.disabled - Whether selection is blocked.
 * @param props.onFile   - Picked/dropped file handler.
 * @param props.inputRef - Ref to the hidden file input.
 * @return Drop area element.
 */
function CsvDropzone( { fileName, disabled, onFile, inputRef }: CsvDropzoneProps ): JSX.Element {
	const openPicker = useCallback( () => {
		if ( ! disabled ) {
			inputRef.current?.click();
		}
	}, [ disabled, inputRef ] );

	const handleInputChange = useCallback(
		( event: React.ChangeEvent< HTMLInputElement > ) => {
			const file = event.target.files?.[ 0 ];
			if ( file ) {
				onFile( file );
			}
		},
		[ onFile ]
	);

	const handleFilesDrop = useCallback(
		( files: File[] ) => {
			const file = files?.[ 0 ];
			if ( file ) {
				onFile( file );
			}
		},
		[ onFile ]
	);

	const className = [ 'jetpack-newsletter__csv-dropzone', fileName && 'has-file' ]
		.filter( Boolean )
		.join( ' ' );

	return (
		<div className="jetpack-newsletter__csv-dropzone-wrap">
			<button type="button" className={ className } onClick={ openPicker } disabled={ disabled }>
				<Icon
					className="jetpack-newsletter__csv-dropzone-icon"
					icon={ fileName ? check : cloudUpload }
					size={ 32 }
				/>
				<Text variant="body-md">
					{ fileName ?? __( 'Drag a file here, or click to upload a file', 'jetpack-newsletter' ) }
				</Text>
			</button>
			{ ! disabled && (
				<DropZone
					icon={ cloudUpload }
					label={ __( 'Drop your CSV file to upload', 'jetpack-newsletter' ) }
					onFilesDrop={ handleFilesDrop }
				/>
			) }
			<input
				ref={ inputRef }
				type="file"
				accept={ ACCEPTED_CSV_ACCEPT_ATTR }
				className="jetpack-newsletter__csv-dropzone-input"
				onChange={ handleInputChange }
				disabled={ disabled }
			/>
		</div>
	);
}

/**
 * CSV upload tab. We don't have multipart pass-through against WPCOM yet, so the file is parsed
 * client-side and the resulting emails are POSTed to the existing `/subscribers/add` proxy. The
 * parser tolerates CSVs from Substack, Beehiiv, Mailchimp, Ghost, Patreon, Kit and Medium because
 * it just pulls email-shaped substrings out of the raw text.
 *
 * @param props                  - Component props.
 * @param props.mutation         - Shared add-subscribers mutation handle.
 * @param props.importInProgress - Whether an import is already running.
 * @param props.onClose          - Close handler invoked after a successful submit.
 * @return Tab body.
 */
function UploadTab( { mutation, importInProgress, onClose }: AddTabProps ): JSX.Element {
	const fileInputRef = useRef< HTMLInputElement | null >( null );
	const [ fileName, setFileName ] = useState< string | null >( null );
	const [ emails, setEmails ] = useState< string[] >( [] );
	const [ readError, setReadError ] = useState< string | null >( null );
	const [ categoryIds, setCategoryIds ] = useState< number[] >( [] );
	const [ sendWelcomeEmail, setSendWelcomeEmail ] = useState< boolean | undefined >();

	const handleFile = useCallback( ( file: File ) => {
		// Drag-and-drop can deliver any file type, so enforce the same allow-list the picker
		// advertises rather than reading an arbitrary file as text.
		if ( ! isAcceptedCsvFile( file ) ) {
			setFileName( null );
			setEmails( [] );
			setReadError(
				__(
					'That file type isn’t supported. Please upload a CSV file (.csv, .txt, or .tsv).',
					'jetpack-newsletter'
				)
			);
			return;
		}
		setFileName( file.name );
		setReadError( null );
		setEmails( [] );

		const reader = new FileReader();
		reader.onerror = () => {
			setReadError( __( 'Could not read the file. Try again.', 'jetpack-newsletter' ) );
		};
		reader.onload = () => {
			const text = typeof reader.result === 'string' ? reader.result : '';
			setEmails( extractEmailsFromCsv( text ) );
		};
		reader.readAsText( file );
	}, [] );

	const handleSubmit = useCallback( () => {
		if ( emails.length === 0 ) {
			return;
		}
		mutation.mutate(
			{ emails, categories: categoryIds, sendWelcomeEmail },
			{
				onSuccess: () => {
					setEmails( [] );
					setFileName( null );
					setCategoryIds( [] );
					setSendWelcomeEmail( undefined );
					if ( fileInputRef.current ) {
						fileInputRef.current.value = '';
					}
					onClose();
				},
			}
		);
	}, [ categoryIds, mutation, onClose, emails, sendWelcomeEmail ] );

	return (
		<Stack direction="column" gap="md">
			<Text variant="body-md">
				{ createInterpolateElement(
					__(
						'Upload a CSV file with your existing subscribers list from platforms like <beehiiv>Beehiiv</beehiiv>, <ghost>Ghost</ghost>, <kit>Kit</kit>, <mailchimp>Mailchimp</mailchimp>, <medium>Medium</medium>, <patreon>Patreon</patreon>, and many others.',
						'jetpack-newsletter'
					),
					{
						beehiiv: <a href={ PLATFORM_EXPORT_URLS.beehiiv } target="_blank" rel="noreferrer" />,
						ghost: <a href={ PLATFORM_EXPORT_URLS.ghost } target="_blank" rel="noreferrer" />,
						kit: <a href={ PLATFORM_EXPORT_URLS.kit } target="_blank" rel="noreferrer" />,
						mailchimp: (
							<a href={ PLATFORM_EXPORT_URLS.mailchimp } target="_blank" rel="noreferrer" />
						),
						medium: <a href={ PLATFORM_EXPORT_URLS.medium } target="_blank" rel="noreferrer" />,
						patreon: <a href={ PLATFORM_EXPORT_URLS.patreon } target="_blank" rel="noreferrer" />,
					}
				) }
			</Text>
			<CsvDropzone
				fileName={ fileName }
				disabled={ mutation.isPending }
				onFile={ handleFile }
				inputRef={ fileInputRef }
			/>
			<CategoriesField
				selectedIds={ categoryIds }
				onChange={ setCategoryIds }
				disabled={ importInProgress }
			/>
			<WelcomeEmailField
				value={ sendWelcomeEmail }
				onChange={ setSendWelcomeEmail }
				disabled={ importInProgress }
			/>
			<ImportConsentNotice />
			{ readError ? (
				<Notice.Root intent="error">
					<Notice.Description>{ readError }</Notice.Description>
				</Notice.Root>
			) : null }
			{ fileName && ! readError ? (
				<Text variant="body-sm">
					{ sprintf(
						// translators: %1$s: file name. %2$s: formatted number of email addresses found.
						_n(
							'Found %2$s email address in %1$s.',
							'Found %2$s email addresses in %1$s.',
							emails.length,
							'jetpack-newsletter'
						),
						fileName,
						formatNumber( emails.length )
					) }
				</Text>
			) : null }
			<Stack direction="row" justify="end" gap="sm">
				<SubmitButton
					count={ emails.length }
					isPending={ mutation.isPending }
					disabled={ importInProgress }
					onClick={ handleSubmit }
				/>
			</Stack>
		</Stack>
	);
}

/**
 * Substack tab. Calypso's importer is a multi-step wizard with Stripe + paid-plan mapping; we
 * link out to it instead of reimplementing it inside the modal — this matches the click-through
 * Calypso itself does from its Add Subscribers picker.
 *
 * @return Tab body.
 */
function SubstackTab(): JSX.Element {
	const hostname = typeof window !== 'undefined' ? window.location.hostname : '';
	const importUrl = getSubstackImportUrl( hostname );

	const handleOpen = useCallback( () => {
		window.location.href = importUrl;
	}, [ importUrl ] );

	return (
		<Stack direction="column" gap="md">
			<Text variant="body-md">
				{ __(
					'Bring your Substack publication over: posts, paid plans (when applicable) and subscribers. The Substack importer runs as a guided wizard on WordPress.com.',
					'jetpack-newsletter'
				) }
			</Text>
			<Stack direction="row" justify="end" gap="sm">
				<Button onClick={ handleOpen }>
					{ __( 'Open Substack importer', 'jetpack-newsletter' ) }
				</Button>
			</Stack>
		</Stack>
	);
}

/**
 * Modal that imports new subscribers by email. Three tabs — manual entry, CSV upload, and a
 * Substack importer hand-off — share a single `useAddSubscribersMutation` so the snackbar
 * feedback + dashboard cache invalidation behave identically across tabs. (Calypso also has a
 * "Migrate from another WordPress.com site" flow; we don't ship it from inside the in-admin
 * dashboard yet because its `/me/sites` lookup needs an oauth token the Jetpack-as-user proxy
 * can't supply server-side. Tracked in #48365 — Phase 5b deferred.)
 *
 * @param props         - Component props.
 * @param props.isOpen  - Whether the modal is open.
 * @param props.onClose - Close handler.
 * @return Modal element or null when closed.
 */
export default function AddSubscribersModal( { isOpen, onClose }: Props ): JSX.Element | null {
	const mutation = useAddSubscribersMutation();
	const [ tab, setTab ] = useState< TabValue >( 'manual' );
	const importJobsQuery = useImportJobs( isOpen );

	const handleOpenChange = useCallback(
		( nextOpen: boolean ) => {
			if ( ! nextOpen ) {
				onClose();
			}
		},
		[ onClose ]
	);

	const handleTabChange = useCallback( ( next: string ) => {
		setTab( next as TabValue );
		// Calypso fires `calypso_subscribers_add_question` per import-method tile click, with a
		// `method` prop. We mirror it on every tab switch so reviewers can read tab-engagement
		// stats the same way.
		recordTracksEvent( 'jetpack_subscribers_add_question', { method: next } );
	}, [] );

	if ( ! isOpen ) {
		return null;
	}

	const importJobs = importJobsQuery.data ?? [];
	const importInProgress = importJobs.some( isJobInProgress );

	return (
		<Dialog.Root open onOpenChange={ handleOpenChange }>
			<Dialog.Popup>
				<Dialog.Header>
					<Dialog.Title>{ __( 'Add subscribers', 'jetpack-newsletter' ) }</Dialog.Title>
					<Dialog.CloseIconButton />
				</Dialog.Header>
				<Dialog.Content>
					<Stack direction="column" gap="lg">
						<ImportStatusNotice jobs={ importJobs } />
						<Tabs.Root
							value={ tab }
							onValueChange={ handleTabChange }
							render={ <Stack direction="column" gap="lg" /> }
						>
							<Tabs.List variant="minimal">
								<Tabs.Tab value="manual">{ __( 'Manual', 'jetpack-newsletter' ) }</Tabs.Tab>
								<Tabs.Tab value="upload">{ __( 'Upload CSV', 'jetpack-newsletter' ) }</Tabs.Tab>
								<Tabs.Tab value="substack">{ __( 'Substack', 'jetpack-newsletter' ) }</Tabs.Tab>
							</Tabs.List>
							<Tabs.Panel value="manual">
								<ManualTab
									mutation={ mutation }
									importInProgress={ importInProgress }
									onClose={ onClose }
								/>
							</Tabs.Panel>
							<Tabs.Panel value="upload">
								<UploadTab
									mutation={ mutation }
									importInProgress={ importInProgress }
									onClose={ onClose }
								/>
							</Tabs.Panel>
							<Tabs.Panel value="substack">
								<SubstackTab />
							</Tabs.Panel>
						</Tabs.Root>
					</Stack>
				</Dialog.Content>
			</Dialog.Popup>
		</Dialog.Root>
	);
}
