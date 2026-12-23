import { getSiteData } from '@automattic/jetpack-script-data';
import { speak } from '@wordpress/a11y';
import { useCallback, useRef, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	AlertDialog,
	Button,
	Dialog,
	Field,
	Fieldset,
	ValidatedInputControl,
	Notice,
	Radio,
	RadioGroup,
	RadioGroupControl,
	SearchableSelectControl,
	Stack,
	Text,
	Link,
} from '@wordpress/ui';
import { fetchSettings, savePaywallRules } from '../api';
import {
	getTermRule,
	setTermRule,
	type TermLookup,
	type TermRule,
	type TermRuleChange,
} from './placement-rules';
import TermRulesField, { BUILT_IN_TAXONOMIES } from './term-rules-field';
import type { PaywallFilter, PaywallOptions, PaywallRule, PaywallState } from '../types';
import type { RefObject } from 'react';

const AUDIENCE_ITEM = <Stack gap="sm" align="start" />;
const TIER_SEARCH_THRESHOLD = 5;

export type Action = { type: 'add' } | { type: 'edit' | 'remove'; rule: PaywallRule };

type Props = {
	state: PaywallState;
	options: PaywallOptions;
	action: Action;
	plansUrl?: string;
	returnFocus: RefObject< HTMLDivElement | null >;
	onSaved: ( type: Action[ 'type' ] ) => void;
	onChange: ( next: PaywallState ) => void;
	onClose: () => void;
};

/**
 * Link to the Posts screen, limited to the posts of a rule or of a rule change.
 *
 * @param query - Query arguments for the Posts screen.
 * @return The URL.
 */
export function getPostsUrl( query: Record< string, string > ) {
	return `${ getSiteData()?.admin_url ?? '' }edit.php?${ new URLSearchParams( query ) }`;
}

/**
 * Convert the shared term picker selection to the settings API format.
 *
 * @param terms    - Draft term selections.
 * @param taxonomy - Taxonomy slug.
 * @return The filter, or null for all terms.
 */
function toFilter( terms: TermRule[], taxonomy: string ): PaywallFilter {
	const rule = getTermRule( terms, taxonomy );
	return rule?.ids.length ? { mode: rule.mode, terms: rule.ids } : null;
}

/**
 * Say how many posts a change opens to more people.
 *
 * @param count   - Number of posts.
 * @param removed - Name of the rule being removed, if any.
 * @return The warning.
 */
function openingWarning( count: number, removed?: string ) {
	if ( removed === undefined ) {
		return sprintf(
			/* translators: %d: number of posts. */
			_n(
				'Saving this rule lets more people read %d published or scheduled post.',
				'Saving this rule lets more people read %d published or scheduled posts.',
				count,
				'jetpack-newsletter'
			),
			count
		);
	}
	return sprintf(
		/* translators: 1: number of posts. 2: rule name. */
		_n(
			'Removing “%2$s” lets more people read %1$d published or scheduled post.',
			'Removing “%2$s” lets more people read %1$d published or scheduled posts.',
			count,
			'jetpack-newsletter'
		),
		count,
		removed
	);
}

/**
 * Edit a draft rule or confirm removal of a saved rule.
 *
 * @param {Props} props - Dialog properties.
 * @return The rule dialog.
 */
export default function PaywallRuleDialog( {
	state,
	options,
	action,
	onChange,
	onClose,
	plansUrl,
	returnFocus,
	onSaved,
}: Props ) {
	const original = action.type === 'add' ? undefined : action.rule;
	const removing = action.type === 'remove';
	const originalName = decodeEntities( original?.name ?? '' );
	const [ name, setName ] = useState( originalName );
	const [ paid, setPaid ] = useState( original?.access === 'paid_subscribers' );
	const [ tier, setTier ] = useState( original?.tier_id ?? 0 );
	const [ terms, setTerms ] = useState< TermRule[] >( () => {
		const initial: TermRule[] = [];
		if ( original?.categories ) {
			initial.push( {
				taxonomy: 'category',
				mode: original.categories.mode,
				ids: original.categories.terms,
			} );
		}
		if ( original?.tags ) {
			initial.push( { taxonomy: 'post_tag', mode: original.tags.mode, ids: original.tags.terms } );
		}
		return initial;
	} );
	const [ lookups, setLookups ] = useState( () => new Map< string, TermLookup >() );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ stale, setStale ] = useState( false );
	const [ opening, setOpening ] = useState< { count: number; confirm: string } >();
	const handleLookup = useCallback( ( taxonomy: string, lookup: TermLookup ) => {
		setLookups( current => new Map( current ).set( taxonomy, lookup ) );
	}, [] );
	const handleTerms = useCallback( ( taxonomy: string, patch: TermRuleChange ) => {
		setTerms( current => setTermRule( current, taxonomy, patch ) );
	}, [] );
	const rulesReplaced = useRef( false );
	const removalFocus = useCallback(
		() => ( rulesReplaced.current ? returnFocus.current : true ),
		[ returnFocus ]
	);
	const nameInput = useRef< HTMLInputElement >( null );
	const [ discard, setDiscard ] = useState< 'close' | 'reload' | null >( null );
	const categories = toFilter( terms, 'category' );
	const tags = toFilter( terms, 'post_tag' );
	const dirty =
		name !== originalName ||
		paid !== ( original?.access === 'paid_subscribers' ) ||
		( paid && tier !== ( original?.tier_id ?? 0 ) ) ||
		JSON.stringify( categories ) !== JSON.stringify( original?.categories ?? null ) ||
		JSON.stringify( tags ) !== JSON.stringify( original?.tags ?? null );
	const audience = [
		{
			value: 'subscribers',
			description: __(
				'Free and paid subscribers can read them. Others see a preview and can subscribe.',
				'jetpack-newsletter'
			),
			label: __( 'Subscribers', 'jetpack-newsletter' ),
		},
		{
			value: 'paid',
			disabled: ! options.hasActivePlan,
			description: __(
				'Only paid subscribers can read them. Others see a preview and can subscribe.',
				'jetpack-newsletter'
			),
			label: __( 'Paid subscribers', 'jetpack-newsletter' ),
		},
	];
	const plans = [
		{ value: '0', label: __( 'All paid subscribers', 'jetpack-newsletter' ) },
		...options.tiers.map( plan => ( {
			value: String( plan.id ),
			label: decodeEntities( plan.name ),
		} ) ),
	];
	const selected = plans.find( plan => plan.value === String( tier ) );
	const showTierControl = paid && ( options.tiers.length > 1 || tier > 0 );
	const tierControlProps = {
		label: __( 'Newsletter tier', 'jetpack-newsletter' ),
		description:
			tier > 0 && selected
				? __(
						'Subscribers on other tiers can also read these posts if they pay the same or more in the same currency. Monthly and yearly prices are compared separately.',
						'jetpack-newsletter'
					)
				: undefined,
		items: plans,
		disabled: saving,
	};
	const invalid =
		( paid && ( ! options.hasActivePlan || ! selected ) ) ||
		terms.some( term => {
			const lookup = lookups.get( term.taxonomy );
			return lookup !== null && term.ids.some( id => ! lookup?.has( id ) );
		} );

	const submit = useCallback( async () => {
		if ( ! removing && ! stale && ! name.trim() ) {
			nameInput.current?.reportValidity();
			nameInput.current?.focus();
			return;
		}
		setSaving( true );
		setError( '' );
		try {
			let next;
			if ( stale ) {
				next = ( await fetchSettings() ).jetpack_paywall_rules as PaywallState | undefined;
			} else {
				const draft: PaywallRule = {
					id: original?.id ?? '',
					name: original && name === originalName ? original.name : name.trim(),
					post_type: 'post',
					access: paid ? 'paid_subscribers' : 'subscribers',
					tier_id: paid ? tier : 0,
					categories,
					tags,
				};
				let rules = state.rules;
				if ( removing ) {
					rules = rules.filter( rule => rule.id !== original?.id );
				} else if ( original ) {
					rules = rules.map( rule => ( rule.id === original.id ? draft : rule ) );
				} else {
					rules = [ ...rules, draft ];
				}
				next = await savePaywallRules( {
					revision: state.revision,
					rules,
					confirm: opening?.confirm,
				} );
			}
			if ( ! next ) {
				throw new Error( __( 'Could not load paywall rules.', 'jetpack-newsletter' ) );
			}
			rulesReplaced.current = true;
			onChange( next );
			if ( ! stale ) {
				onSaved( action.type );
			}
			onClose();
		} catch ( caught ) {
			const failure = caught as {
				status?: number;
				response?: { message?: string; code?: string; error?: string; data?: typeof opening };
				message?: string;
			};
			// Simple sites return the error code as `error`.
			if (
				( failure.response?.code ?? failure.response?.error ) === 'paywall_rules_confirm' &&
				failure.response?.data
			) {
				setOpening( failure.response.data );
				if ( removing || opening ) {
					// The open dialog changes in place, which screen readers don't announce.
					speak(
						openingWarning( failure.response.data.count, removing ? originalName : undefined ),
						'assertive'
					);
				}
				setSaving( false );
				return { close: false };
			}
			if ( failure.status === 409 ) {
				setOpening( undefined );
				setStale( true );
			}
			const message = decodeEntities(
				failure.response?.message ||
					failure.message ||
					__( 'Could not update paywall rules.', 'jetpack-newsletter' )
			);
			setSaving( false );
			if ( removing ) {
				return { error: message };
			}
			setError( message );
		}
	}, [
		stale,
		state,
		original,
		originalName,
		opening,
		removing,
		name,
		paid,
		tier,
		categories,
		tags,
		onChange,
		onClose,
		onSaved,
		action.type,
	] );

	const cancel = useCallback( () => {
		if ( saving ) {
			return;
		}
		if ( dirty && ! removing ) {
			setDiscard( 'close' );
		} else {
			onClose();
		}
	}, [ dirty, removing, saving, onClose ] );
	const handleOpen = useCallback(
		( open: boolean ) => {
			if ( ! open ) {
				cancel();
			}
		},
		[ cancel ]
	);
	const handleSave = useCallback( () => {
		if ( stale && dirty ) {
			setDiscard( 'reload' );
		} else {
			void submit();
		}
	}, [ stale, dirty, submit ] );
	const handleDiscard = useCallback( () => {
		if ( discard === 'reload' ) {
			setDiscard( null );
			void submit();
		} else {
			onClose();
		}
	}, [ discard, submit, onClose ] );
	const keepEditing = useCallback( ( open: boolean ) => {
		if ( ! open ) {
			setDiscard( null );
		}
	}, [] );
	const handleAudience = useCallback( ( value: string ) => setPaid( value === 'paid' ), [] );
	const handleTier = useCallback( ( value: string ) => setTier( Number( value ) ), [] );
	const handleTierSelect = useCallback(
		( item: { value: string } | null ) => item && handleTier( item.value ),
		[ handleTier ]
	);
	const validateName = useCallback( () => {
		const input = nameInput.current;
		if ( input && ! input.validity.valid ) {
			// Native validation moves focus back to the field even when the user is tabbing away.
			input.dispatchEvent( new Event( 'invalid' ) );
		}
	}, [] );
	const stopOpening = useCallback( ( open: boolean ) => {
		if ( ! open ) {
			setOpening( undefined );
		}
	}, [] );
	const reload = __( 'Reload rules', 'jetpack-newsletter' );
	const openingTitle = __( 'Open posts to more people?', 'jetpack-newsletter' );
	const openingLink = opening && (
		<Link
			href={ getPostsUrl( { post_type: 'post', paywall_opened: opening.confirm } ) }
			openInNewTab
		>
			{ __( 'View affected posts', 'jetpack-newsletter' ) }
		</Link>
	);
	if ( removing ) {
		let removeLabel: string = __( 'Remove rule', 'jetpack-newsletter' );
		if ( stale ) {
			removeLabel = reload;
		} else if ( opening ) {
			removeLabel = __( 'Remove and open posts', 'jetpack-newsletter' );
		}
		return (
			<AlertDialog.Root open onOpenChange={ handleOpen } onConfirm={ submit }>
				<AlertDialog.Popup
					finalFocus={ removalFocus }
					intent={ stale ? 'default' : 'irreversible' }
					title={ opening ? openingTitle : __( 'Remove rule?', 'jetpack-newsletter' ) }
					description={
						opening
							? openingWarning( opening.count, originalName )
							: sprintf(
									/* translators: %s: rule name. */
									__(
										'Removing “%s” may make some posts public. Other rules, individual access settings and Paywall blocks still apply.',
										'jetpack-newsletter'
									),
									originalName
								)
					}
					confirmButtonText={ removeLabel }
					cancelButtonText={ __( 'Cancel', 'jetpack-newsletter' ) }
				>
					{ openingLink }
				</AlertDialog.Popup>
			</AlertDialog.Root>
		);
	}
	const titles = {
		add: __( 'Add a rule', 'jetpack-newsletter' ),
		edit: __( 'Edit rule', 'jetpack-newsletter' ),
	};
	const labels = {
		add: __( 'Add rule', 'jetpack-newsletter' ),
		edit: __( 'Save changes', 'jetpack-newsletter' ),
	};
	return (
		<Dialog.Root open disablePointerDismissal onOpenChange={ handleOpen }>
			<Dialog.Popup size="medium" initialFocus={ nameInput }>
				<Dialog.Header>
					<Dialog.Title>{ titles[ action.type ] }</Dialog.Title>
				</Dialog.Header>
				<Dialog.Content>
					<Stack direction="column" gap="xl">
						<ValidatedInputControl
							ref={ nameInput }
							label={ __( 'Name', 'jetpack-newsletter' ) }
							description={ __( 'Shown in your list of rules.', 'jetpack-newsletter' ) }
							value={ name }
							maxLength={ 200 }
							required
							customValidity={
								name.trim()
									? undefined
									: { type: 'invalid', message: __( 'Enter a name.', 'jetpack-newsletter' ) }
							}
							disabled={ saving }
							onBlur={ validateName }
							onValueChange={ setName }
						/>
						{ BUILT_IN_TAXONOMIES.map( taxonomy => {
							const filter = getTermRule( terms, taxonomy.slug );
							return (
								<TermRulesField
									key={ taxonomy.slug }
									taxonomy={ taxonomy }
									mode={ filter?.mode ?? 'include' }
									emptyMeansAll
									ids={ filter?.ids ?? [] }
									readOnly={ saving }
									onChange={ handleTerms }
									onLookup={ handleLookup }
								/>
							);
						} ) }
						<Field.Root>
							<Fieldset.Root
								render={
									<RadioGroup
										value={ paid ? 'paid' : 'subscribers' }
										disabled={ saving }
										onValueChange={ handleAudience }
									/>
								}
							>
								<Fieldset.Legend>{ __( 'Who can read', 'jetpack-newsletter' ) }</Fieldset.Legend>
								{ audience.map( ( { value, label, description, disabled } ) => {
									const className = disabled ? 'paywall-rules__disabled' : undefined;
									return (
										<Field.Item key={ value } render={ AUDIENCE_ITEM }>
											<Radio value={ value } disabled={ disabled } />
											<Stack direction="column" gap="xs">
												<Field.Label variant="plain" className={ className }>
													{ label }
												</Field.Label>
												<Field.Description className={ className }>
													{ description }
												</Field.Description>
												{ disabled && plansUrl && (
													<Field.Details>
														<Link href={ plansUrl + '#add-tier-plan' } openInNewTab>
															{ __( 'Turn on paid subscribers', 'jetpack-newsletter' ) }
														</Link>
													</Field.Details>
												) }
											</Stack>
										</Field.Item>
									);
								} ) }
							</Fieldset.Root>
						</Field.Root>
						{ showTierControl &&
							( options.tiers.length >= TIER_SEARCH_THRESHOLD ? (
								<SearchableSelectControl
									{ ...tierControlProps }
									value={ selected ?? null }
									onValueChange={ handleTierSelect }
								/>
							) : (
								<RadioGroupControl
									{ ...tierControlProps }
									value={ String( tier ) }
									onValueChange={ handleTier }
								/>
							) ) }
						{ paid && ! selected && (
							<Text>
								{ __( 'This plan is unavailable. Select another plan.', 'jetpack-newsletter' ) }
							</Text>
						) }
						{ error && (
							<Notice.Root intent="error">
								<Notice.Description>{ error }</Notice.Description>
							</Notice.Root>
						) }
					</Stack>
				</Dialog.Content>
				<Dialog.Footer>
					<Button variant="minimal" tone="neutral" disabled={ saving } onClick={ cancel }>
						{ __( 'Cancel', 'jetpack-newsletter' ) }
					</Button>
					<Button disabled={ saving || ( ! stale && invalid ) } onClick={ handleSave }>
						{ stale ? reload : labels[ action.type ] }
					</Button>
				</Dialog.Footer>
				{ opening && (
					<AlertDialog.Root open onOpenChange={ stopOpening } onConfirm={ submit }>
						<AlertDialog.Popup
							title={ openingTitle }
							description={ openingWarning( opening.count ) }
							confirmButtonText={ __( 'Save and open posts', 'jetpack-newsletter' ) }
							cancelButtonText={ __( 'Keep editing', 'jetpack-newsletter' ) }
						>
							{ openingLink }
						</AlertDialog.Popup>
					</AlertDialog.Root>
				) }
				{ discard && (
					<AlertDialog.Root open onOpenChange={ keepEditing } onConfirm={ handleDiscard }>
						<AlertDialog.Popup
							intent="irreversible"
							title={ __( 'Discard unsaved changes?', 'jetpack-newsletter' ) }
							description={ __( 'If you leave, your changes will be lost.', 'jetpack-newsletter' ) }
							confirmButtonText={ __( 'Discard changes', 'jetpack-newsletter' ) }
							cancelButtonText={ __( 'Keep editing', 'jetpack-newsletter' ) }
						/>
					</AlertDialog.Root>
				) }
			</Dialog.Popup>
		</Dialog.Root>
	);
}
