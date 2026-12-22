import { useCallback, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, sprintf } from '@wordpress/i18n';
import { Button, Dialog, InputControl, Notice, SelectControl, Stack, Text } from '@wordpress/ui';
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

export type Action = { type: 'add' } | { type: 'edit' | 'remove'; rule: PaywallRule };

type Props = {
	state: PaywallState;
	options: PaywallOptions;
	action: Action;
	onChange: ( next: PaywallState ) => void;
	onClose: () => void;
};

/**
 * Convert the shared term picker selection to the settings API format.
 *
 * @param terms    - Draft term selections.
 * @param taxonomy - Taxonomy slug.
 * @return The filter, or null for all terms.
 */
function toFilter( terms: TermRule[], taxonomy: string ): PaywallFilter {
	const rule = getTermRule( terms, taxonomy );
	return rule ? { mode: rule.mode, terms: rule.ids } : null;
}

/**
 * Edit a draft rule or confirm removal of a saved rule.
 *
 * @param {Props} props - Dialog properties.
 * @return The rule dialog.
 */
export default function PaywallRuleDialog( { state, options, action, onChange, onClose }: Props ) {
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
	const handleLookup = useCallback( ( taxonomy: string, lookup: TermLookup ) => {
		setLookups( current => new Map( current ).set( taxonomy, lookup ) );
	}, [] );
	const handleTerms = useCallback( ( taxonomy: string, patch: TermRuleChange ) => {
		setTerms( current => setTermRule( current, taxonomy, patch ) );
	}, [] );
	const audience = [
		{ value: 'subscribers', label: __( 'Subscribers', 'jetpack-newsletter' ) },
		{ value: 'paid', label: __( 'Paid subscribers', 'jetpack-newsletter' ) },
	];
	const plans = [
		{ value: '0', label: __( 'All paid subscribers', 'jetpack-newsletter' ) },
		...options.tiers.map( plan => ( {
			value: String( plan.id ),
			label: decodeEntities( plan.name ),
		} ) ),
	];
	const selected = plans.find( plan => plan.value === String( tier ) );
	const invalid =
		! name.trim() ||
		( paid && ( ! options.hasActivePlan || ! selected ) ) ||
		terms.some(
			term => ! term.ids.length || term.ids.some( id => ! lookups.get( term.taxonomy )?.has( id ) )
		);

	const submit = useCallback( async () => {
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
					categories: toFilter( terms, 'category' ),
					tags: toFilter( terms, 'post_tag' ),
				};
				let rules = state.rules;
				if ( removing ) {
					rules = rules.filter( rule => rule.id !== original?.id );
				} else if ( original ) {
					rules = rules.map( rule => ( rule.id === original.id ? draft : rule ) );
				} else {
					rules = [ ...rules, draft ];
				}
				next = await savePaywallRules( { revision: state.revision, rules } );
			}
			if ( ! next ) {
				throw new Error( __( 'Could not load paywall rules.', 'jetpack-newsletter' ) );
			}
			onChange( next );
			onClose();
		} catch ( caught ) {
			const failure = caught as {
				status?: number;
				response?: { message?: string };
				message?: string;
			};
			if ( failure.status === 409 ) {
				setStale( true );
			}
			setError(
				failure.response?.message ||
					failure.message ||
					__( 'Could not update paywall rules.', 'jetpack-newsletter' )
			);
			setSaving( false );
		}
	}, [
		stale,
		state,
		original,
		originalName,
		removing,
		name,
		paid,
		tier,
		terms,
		onChange,
		onClose,
	] );
	const handleOpen = useCallback(
		( open: boolean ) => {
			if ( ! open && ! saving ) {
				onClose();
			}
		},
		[ saving, onClose ]
	);
	const handleAudience = useCallback(
		( item: { value: string } | null ) => setPaid( item?.value === 'paid' ),
		[]
	);
	const handleTier = useCallback(
		( item: { value: string } | null ) => setTier( Number( item?.value ?? 0 ) ),
		[]
	);
	const title = {
		add: __( 'Add rule', 'jetpack-newsletter' ),
		edit: __( 'Edit rule', 'jetpack-newsletter' ),
		remove: __( 'Remove rule', 'jetpack-newsletter' ),
	}[ action.type ];
	const submitLabel = removing ? title : __( 'Save rule', 'jetpack-newsletter' );
	return (
		<Dialog.Root open onOpenChange={ handleOpen }>
			<Dialog.Popup size="medium">
				<Dialog.Header>
					<Dialog.Title>{ title }</Dialog.Title>
					<Dialog.CloseIconButton disabled={ saving } />
				</Dialog.Header>
				<Dialog.Content>
					<Stack direction="column" gap="lg">
						{ removing ? (
							<Dialog.Description>
								{ sprintf(
									/* translators: %s: rule name. */
									__(
										'Remove “%s”? Posts will follow other matching rules or their individual access settings.',
										'jetpack-newsletter'
									),
									originalName
								) }
							</Dialog.Description>
						) : (
							<>
								<Dialog.Description>
									{ __(
										'This rule applies to all posts unless you filter by category or tag.',
										'jetpack-newsletter'
									) }
								</Dialog.Description>
								<InputControl
									label={ __( 'Rule name', 'jetpack-newsletter' ) }
									value={ name }
									maxLength={ 200 }
									required
									disabled={ saving }
									onValueChange={ setName }
								/>
								<SelectControl
									label={ __( 'Who can read', 'jetpack-newsletter' ) }
									items={ audience }
									value={ audience[ paid ? 1 : 0 ] }
									disabled={ saving }
									onValueChange={ handleAudience }
								/>
								{ paid && ! options.hasActivePlan && (
									<Text>
										{ __(
											'Add a paid newsletter plan before selecting paid subscribers.',
											'jetpack-newsletter'
										) }
									</Text>
								) }
								{ paid && ( options.tiers.length > 1 || tier > 0 ) && (
									<SelectControl
										label={ __( 'Newsletter plan', 'jetpack-newsletter' ) }
										items={ plans }
										value={ selected ?? null }
										disabled={ saving }
										onValueChange={ handleTier }
									/>
								) }
								{ paid && ! selected && (
									<Text>
										{ __( 'This plan is unavailable. Select another plan.', 'jetpack-newsletter' ) }
									</Text>
								) }
								{ BUILT_IN_TAXONOMIES.map( taxonomy => {
									const filter = getTermRule( terms, taxonomy.slug );
									return (
										<TermRulesField
											key={ taxonomy.slug }
											taxonomy={ taxonomy }
											mode={ filter?.mode ?? 'all' }
											ids={ filter?.ids ?? [] }
											readOnly={ saving }
											onChange={ handleTerms }
											onLookup={ handleLookup }
										/>
									);
								} ) }
							</>
						) }
						{ error && (
							<Notice.Root intent="error">
								<Notice.Description>{ decodeEntities( error ) }</Notice.Description>
							</Notice.Root>
						) }
					</Stack>
				</Dialog.Content>
				<Dialog.Footer>
					<Button variant="outline" disabled={ saving } onClick={ onClose }>
						{ __( 'Cancel', 'jetpack-newsletter' ) }
					</Button>
					<Button disabled={ saving || ( ! stale && ! removing && invalid ) } onClick={ submit }>
						{ stale ? __( 'Reload rules', 'jetpack-newsletter' ) : submitLabel }
					</Button>
				</Dialog.Footer>
			</Dialog.Popup>
		</Dialog.Root>
	);
}
