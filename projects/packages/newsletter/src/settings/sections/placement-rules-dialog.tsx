/**
 * "Edit rules" dialog for the subscribe forms that show by themselves, with the rule groups each form takes.
 * On plans without rules it is read-only with an upgrade note.
 */
import { getSiteData } from '@automattic/jetpack-script-data';
import { useCallback, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	Button,
	CheckboxControl,
	Dialog,
	InputControl,
	Notice,
	SelectControl,
	Stack,
} from '@wordpress/ui';
import {
	DISMISS_WAITS,
	MAX_DELAY,
	RULE_GROUPS,
	fromDraft,
	getDraftError,
	getTermRule,
	hasIncludedTerms,
	setTermRule,
	toDraft,
	type DismissWait,
	type RulesPlacement,
	type SubscribeFormRules,
	type TermRuleChange,
	type TermLookup,
} from './placement-rules';
import TermRulesField from './term-rules-field';
import type { RuleTaxonomy } from '../api';
import type { JSX } from 'react';

const COPY: Record<
	RulesPlacement,
	{
		title: string;
		description: string;
		/** For forms with timing rules. */
		secondsLabel?: string;
		scrollLabel?: string;
		upgradeNote: string;
	}
> = {
	overlay: {
		title: __( 'Subscription overlay rules', 'jetpack-newsletter' ),
		description: __(
			"It appears when readers land on your homepage. Subscribers don't see it when they're logged in.",
			'jetpack-newsletter'
		),
		secondsLabel: __( 'Time on the homepage (seconds)', 'jetpack-newsletter' ),
		scrollLabel: __( 'Scroll depth (%)', 'jetpack-newsletter' ),
		upgradeNote: __(
			'Your overlay keeps its standard timing until you upgrade.',
			'jetpack-newsletter'
		),
	},
	modal: {
		title: __( 'Subscription pop-up rules', 'jetpack-newsletter' ),
		description: __(
			"It pops up while readers are on a post. Subscribers don't see it when they're logged in.",
			'jetpack-newsletter'
		),
		secondsLabel: __( 'Time on the post (seconds)', 'jetpack-newsletter' ),
		scrollLabel: __( 'Scroll depth (%)', 'jetpack-newsletter' ),
		upgradeNote: __(
			'Your pop-up keeps its standard timing until you upgrade.',
			'jetpack-newsletter'
		),
	},
	floating_button: {
		title: __( 'Floating button rules', 'jetpack-newsletter' ),
		description: __(
			"The Subscribe button in the bottom corner. Subscribers don't see it when they're logged in.",
			'jetpack-newsletter'
		),
		upgradeNote: __(
			'Your floating button shows on every page until you upgrade.',
			'jetpack-newsletter'
		),
	},
};

const DISMISS_WAIT_ITEMS: Array< { value: DismissWait; label: string } > = [
	{ value: 'session', label: __( 'Once per browser session', 'jetpack-newsletter' ) },
	{ value: 'day', label: __( 'Wait 1 day', 'jetpack-newsletter' ) },
	{ value: 'week', label: __( 'Wait 1 week', 'jetpack-newsletter' ) },
	{ value: 'month', label: __( 'Wait 1 month', 'jetpack-newsletter' ) },
	{ value: 'forever', label: __( 'Never show it again in that browser', 'jetpack-newsletter' ) },
];

const HELP_STYLE = {
	margin: '8px 0 0',
	fontSize: 12,
	lineHeight: '16px',
	color: 'var(--wpds-color-foreground-content-neutral-weak, #757575)',
};

const ERROR_STYLE = {
	...HELP_STYLE,
	color: 'var(--wpds-color-foreground-content-error, #cc1818)',
};

/* Upsell gem, same as the `upsell` icon in the WordPress.com dashboard. */
const diamondIcon = (
	<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
		<path
			d="M18.9397 9.87999L15.4197 6.06999L15.3597 6.00999C15.2897 5.93999 15.1997 5.89999 15.0997 5.89999H8.87973C8.77973 5.89999 8.68973 5.93999 8.61973 6.00999L5.05973 9.87999C4.93973 10.01 4.93973 10.21 5.05973 10.34L11.5397 17.86C11.6497 17.99 11.8197 18.07 11.9997 18.07C12.1797 18.07 12.3397 17.99 12.4597 17.86L18.9397 10.34C19.0597 10.21 19.0497 10.01 18.9397 9.87999ZM15.4097 7.53999L17.3297 9.63999H15.1697L15.4097 7.53999ZM14.4297 6.83999L14.1097 9.63999H10.2897L9.64973 6.83999H14.4297ZM8.68973 7.42999L9.19973 9.63999H6.66973L8.68973 7.42999ZM6.61973 10.6H9.42973L10.8397 15.49L6.61973 10.6ZM12.0397 15.87L10.5297 10.6H13.8597L12.0397 15.87ZM14.9697 10.6H17.3797L13.3697 15.24L14.9697 10.6Z"
			fill="currentColor"
		/>
	</svg>
);

/**
 * Opens the WordPress.com plans page in a new tab.
 */
function openPlans(): void {
	const site = getSiteData();
	const siteSlug = site?.suffix || site?.wpcom?.blog_id || '';
	window.open( `https://wordpress.com/plans/${ siteSlug }`, '_blank' );
}

type Props = {
	placement: RulesPlacement;
	rules: SubscribeFormRules;
	/** The taxonomies the "where it shows" rules offer. */
	taxonomies: RuleTaxonomy[];
	onSave: ( rules: SubscribeFormRules ) => void;
	onClose: () => void;
	onUpgradeClick?: () => void;
	/** Shows the dialog read-only with an upgrade note, for plans without rules. */
	readOnly?: boolean;
};

/**
 * The Edit rules dialog for one form.
 *
 * @param {Props} props - Component props.
 * @return {JSX.Element} The dialog.
 */
export default function PlacementRulesDialog( {
	placement,
	rules,
	taxonomies,
	onSave,
	onClose,
	onUpgradeClick,
	readOnly = false,
}: Props ): JSX.Element {
	const [ draft, setDraft ] = useState( () => toDraft( rules, taxonomies ) );
	const [ lookups, setLookups ] = useState( () => new Map< string, TermLookup >() );
	const copy = COPY[ placement ];
	const groups = RULE_GROUPS[ placement ];
	const error = getDraftError( draft, groups );
	const terms = useMemo( () => {
		const result = [];
		for ( const rule of draft.terms ) {
			const lookup = lookups.get( rule.taxonomy );
			// Keep hidden rules and failed lookups unchanged. Pending lookups cannot confirm a match.
			if ( lookup === null || ! taxonomies.some( taxonomy => taxonomy.slug === rule.taxonomy ) ) {
				result.push( rule );
				continue;
			}
			const ids = rule.ids.filter( id => lookup?.has( id ) );
			if ( ! ids.length ) {
				return null;
			}
			result.push( { ...rule, ids } );
		}
		return result;
	}, [ draft.terms, lookups, taxonomies ] );

	const handleOpenChange = useCallback(
		( open: boolean ) => {
			if ( ! open ) {
				onClose();
			}
		},
		[ onClose ]
	);
	const handleSave = useCallback( () => {
		if ( terms ) {
			onSave( fromDraft( { ...draft, terms }, groups ) );
		}
	}, [ draft, groups, terms, onSave ] );
	const handleUpgradeClick = useCallback( () => {
		onUpgradeClick?.();
		openPlans();
	}, [ onUpgradeClick ] );
	const handleSecondsChange = useCallback(
		( value: string ) => setDraft( current => ( { ...current, seconds: value } ) ),
		[]
	);
	const handleScrollChange = useCallback(
		( value: string ) => setDraft( current => ( { ...current, scroll: value } ) ),
		[]
	);
	const handleDismissWaitChange = useCallback(
		( item: { value: string } | null ) =>
			item && setDraft( current => ( { ...current, dismissWait: item.value as DismissWait } ) ),
		[]
	);

	const handleTermsChange = useCallback(
		( taxonomy: string, patch: TermRuleChange ) =>
			setDraft( current => ( {
				...current,
				terms: setTermRule( current.terms, taxonomy, patch ),
			} ) ),
		[]
	);
	const handleLookup = useCallback( ( taxonomy: string, lookup: TermLookup ) => {
		setLookups( current => new Map( current ).set( taxonomy, lookup ) );
	}, [] );
	const handleOtherPagesChange = useCallback(
		( showOnOtherPages: boolean ) => setDraft( current => ( { ...current, showOnOtherPages } ) ),
		[]
	);

	const dismissWaitItems = DISMISS_WAIT_ITEMS.filter( item =>
		DISMISS_WAITS[ placement ].includes( item.value )
	);
	const dismissWaitItem =
		dismissWaitItems.find( item => item.value === draft.dismissWait ) ?? dismissWaitItems[ 0 ];

	const timingHelp =
		{
			no_trigger: __( 'Fill in at least one box, or the form never opens.', 'jetpack-newsletter' ),
			out_of_range: __(
				'Use whole numbers: up to 3600 seconds, and 0 to 100 percent.',
				'jetpack-newsletter'
			),
		}[ error ?? '' ] ??
		__( 'Whichever comes first. Leave a box empty to switch it off.', 'jetpack-newsletter' );

	return (
		<Dialog.Root open onOpenChange={ handleOpenChange }>
			<Dialog.Popup size="medium">
				<Dialog.Header>
					<Dialog.Title>{ copy.title }</Dialog.Title>
					<Dialog.CloseIconButton />
				</Dialog.Header>
				<Dialog.Content>
					<Stack direction="column" gap="xl">
						<Dialog.Description>{ copy.description }</Dialog.Description>

						{ readOnly && (
							<Notice.Root intent="info" icon={ diamondIcon }>
								<Notice.Title>
									{ __( 'Rules are part of the Business plan', 'jetpack-newsletter' ) }
								</Notice.Title>
								<Notice.Description>{ copy.upgradeNote }</Notice.Description>
								<Notice.Actions>
									<Notice.ActionButton onClick={ handleUpgradeClick }>
										{ __( 'Upgrade to Business', 'jetpack-newsletter' ) }
									</Notice.ActionButton>
								</Notice.Actions>
							</Notice.Root>
						) }

						{ groups.includes( 'timing' ) && (
							<div role="group" aria-label={ __( 'When it appears', 'jetpack-newsletter' ) }>
								<Stack direction="row" gap="md">
									<div style={ { flex: 1 } }>
										<InputControl
											type="number"
											min={ 0 }
											max={ MAX_DELAY }
											label={ copy.secondsLabel }
											value={ draft.seconds }
											disabled={ readOnly }
											onValueChange={ handleSecondsChange }
										/>
									</div>
									<div style={ { flex: 1 } }>
										<InputControl
											type="number"
											min={ 0 }
											max={ 100 }
											label={ copy.scrollLabel }
											value={ draft.scroll }
											disabled={ readOnly }
											onValueChange={ handleScrollChange }
										/>
									</div>
								</Stack>
								<p style={ error && ! readOnly ? ERROR_STYLE : HELP_STYLE }>{ timingHelp }</p>
							</div>
						) }

						{ groups.includes( 'where' ) && (
							<div role="group" aria-label={ __( 'Where it shows', 'jetpack-newsletter' ) }>
								<Stack direction="column" gap="lg">
									{ taxonomies.map( taxonomy => {
										const rule = getTermRule( draft.terms, taxonomy.slug );
										return (
											<TermRulesField
												key={ taxonomy.slug }
												taxonomy={ taxonomy }
												mode={ rule?.mode ?? 'all' }
												ids={ rule?.ids ?? [] }
												readOnly={ readOnly }
												onChange={ handleTermsChange }
												onLookup={ handleLookup }
											/>
										);
									} ) }
									{ groups.includes( 'other_pages' ) && hasIncludedTerms( draft.terms ) && (
										<CheckboxControl
											label={ __(
												'Also show on your homepage, pages and archives',
												'jetpack-newsletter'
											) }
											checked={ draft.showOnOtherPages }
											disabled={ readOnly }
											onCheckedChange={ handleOtherPagesChange }
										/>
									) }
								</Stack>
							</div>
						) }

						{ groups.includes( 'dismiss' ) && (
							<SelectControl
								label={ __( 'After a reader closes it', 'jetpack-newsletter' ) }
								items={ dismissWaitItems }
								value={ dismissWaitItem }
								disabled={ readOnly }
								onValueChange={ handleDismissWaitChange }
							/>
						) }
					</Stack>
				</Dialog.Content>
				<Dialog.Footer>
					{ readOnly ? (
						<Button variant="outline" onClick={ onClose }>
							{ __( 'Close', 'jetpack-newsletter' ) }
						</Button>
					) : (
						<>
							<Button variant="outline" onClick={ onClose }>
								{ __( 'Cancel', 'jetpack-newsletter' ) }
							</Button>
							<Button onClick={ handleSave } disabled={ null !== error || ! terms }>
								{ __( 'Save rules', 'jetpack-newsletter' ) }
							</Button>
						</>
					) }
				</Dialog.Footer>
			</Dialog.Popup>
		</Dialog.Root>
	);
}
