import { getSiteData } from '@automattic/jetpack-script-data';
import { useCallback, useContext, useEffect, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Button, ButtonLink, Card, Notice, Stack, Text } from '@wordpress/ui';
import { fetchTerms, type Category } from '../api';
import { CategoriesContext } from '../categories-context';
import PaywallRuleDialog, { type Action } from './paywall-rule-dialog';
import type { PaywallFilter, PaywallOptions, PaywallRule, PaywallState } from '../types';

const EVERY_CATEGORY = __( 'Every category', 'jetpack-newsletter' );
const EVERY_TAG = __( 'Every tag', 'jetpack-newsletter' );

/**
 * Fit term names and the remaining count into 40 characters.
 *
 * @param names - Selected term names in rule order.
 * @return The shortened list.
 */
function summarize( names: string[] ) {
	const all = names.join( ', ' );
	if ( Array.from( all ).length <= 40 ) {
		return all;
	}
	let summary = '';
	for ( const [ index, name ] of names.entries() ) {
		const next = summary ? summary + ', ' + name : name;
		const remaining = names.length - index - 1;
		const suffix = remaining ? ` +${ remaining }` : '';
		if ( Array.from( next ).length + suffix.length > 40 ) {
			if ( summary ) {
				return `${ summary } +${ remaining + 1 }`;
			}
			return (
				Array.from( name )
					.slice( 0, 39 - suffix.length )
					.join( '' ) +
				'…' +
				suffix
			);
		}
		summary = next;
	}
	return summary;
}

/**
 * Describe the terms included in or excluded from a rule.
 *
 * @param filter     - Saved filter, or null for all terms.
 * @param categories - Whether the filter applies to categories.
 * @param terms      - Available terms, or null while loading.
 * @return The filter summary.
 */
function filterLabel( filter: PaywallFilter, categories: boolean, terms: Category[] | null ) {
	if ( ! filter ) {
		return categories ? EVERY_CATEGORY : EVERY_TAG;
	}
	const count = filter.terms.length;
	const excluded = filter.mode === 'exclude';
	let label;
	if ( categories ) {
		label = excluded
			? _n( 'Excluded category', 'Excluded categories', count, 'jetpack-newsletter' )
			: _n( 'Category', 'Categories', count, 'jetpack-newsletter' );
	} else {
		label = excluded
			? _n( 'Excluded tag', 'Excluded tags', count, 'jetpack-newsletter' )
			: _n( 'Tag', 'Tags', count, 'jetpack-newsletter' );
	}
	const names = filter.terms.map( id =>
		decodeEntities( terms?.find( term => term.id === id )?.name ?? `#${ id }` )
	);
	return sprintf(
		/* translators: 1: Filter label. 2: Selected term names. */
		__( '%1$s: %2$s', 'jetpack-newsletter' ),
		label,
		summarize( names )
	);
}

/**
 * Describe who can read posts covered by a rule.
 *
 * @param rule  - Saved paywall rule.
 * @param tiers - Available monthly plans.
 * @return The audience and optional plan name.
 */
function audienceLabel( rule: PaywallRule, tiers: PaywallOptions[ 'tiers' ] ) {
	if ( rule.access === 'subscribers' ) {
		return __( 'Subscribers', 'jetpack-newsletter' );
	}
	if ( ! rule.tier_id ) {
		return __( 'Paid subscribers', 'jetpack-newsletter' );
	}
	const tier = tiers.find( plan => plan.id === rule.tier_id );
	return sprintf(
		/* translators: %s: Paid newsletter plan. */
		__( 'Paid subscribers (%s)', 'jetpack-newsletter' ),
		tier ? decodeEntities( tier.name ) : __( 'Unavailable plan', 'jetpack-newsletter' )
	);
}

type Props = {
	state: PaywallState;
	options: PaywallOptions;
	onChange: ( next: PaywallState ) => void;
};

/**
 * Show saved paywall rules and the actions available on the current plan.
 *
 * @param {Props} props - Card properties.
 * @return The settings card.
 */
export default function PaywallRulesSection( { state, options, onChange }: Props ) {
	const { categories } = useContext( CategoriesContext );
	const [ tags, setTags ] = useState< Category[] >( [] );
	const [ action, setAction ] = useState< Action >();
	const { rules, conflicts } = state;
	const site = getSiteData();
	const add = useCallback( () => setAction( { type: 'add' } ), [] );
	const close = useCallback( () => setAction( undefined ), [] );
	useEffect( () => {
		const ids = Array.from( new Set( rules.flatMap( rule => rule.tags?.terms ?? [] ) ) );
		if ( ! ids.length ) {
			return;
		}
		let active = true;
		fetchTerms( 'tags', { ids } )
			.then( found => {
				if ( active ) {
					setTags( found );
				}
			} )
			.catch( () => undefined );
		return () => {
			active = false;
		};
	}, [ rules ] );

	return (
		<Card.Root>
			<Card.Header>
				<Card.Title>{ __( 'Paywall rules', 'jetpack-newsletter' ) }</Card.Title>
			</Card.Header>
			<Card.Content>
				<Stack direction="column" gap="lg">
					{ ! rules.length && (
						<Text>
							{ __(
								'Limit posts to subscribers or paid subscribers. Apply a rule to all posts or choose categories and tags.',
								'jetpack-newsletter'
							) }
						</Text>
					) }
					{ ! options.canEdit && (
						<Notice.Root intent="info">
							<Notice.Description>
								{ rules.length
									? __(
											'Your rules still apply. You can remove them. Upgrade to Business to add or edit rules.',
											'jetpack-newsletter'
										)
									: __( 'Upgrade to Business to add paywall rules.', 'jetpack-newsletter' ) }
							</Notice.Description>
							<Notice.Actions>
								<ButtonLink
									href={ `https://wordpress.com/plans/${ site?.suffix || site?.wpcom?.blog_id || '' }` }
									openInNewTab
								>
									{ __( 'Upgrade to Business', 'jetpack-newsletter' ) }
								</ButtonLink>
							</Notice.Actions>
						</Notice.Root>
					) }
					{ conflicts.map( ( [ a, b ] ) => (
						<Notice.Root key={ `${ a }-${ b }` } intent="warning">
							<Notice.Description>
								{ sprintf(
									/* translators: 1 and 2: Names of conflicting paywall rules. */
									__(
										'“%1$s” and “%2$s” cover the same posts but use different currencies. Change which posts they cover or select plans in the same currency.',
										'jetpack-newsletter'
									),
									decodeEntities( rules[ a ].name ),
									decodeEntities( rules[ b ].name )
								) }
							</Notice.Description>
						</Notice.Root>
					) ) }
					{ rules.map( rule => (
						<Stack
							key={ rule.id }
							direction="row"
							justify="space-between"
							align="center"
							wrap="wrap"
						>
							<Stack direction="column" gap="xs">
								<Text variant="heading-sm">{ decodeEntities( rule.name ) }</Text>
								<Text variant="body-sm">{ audienceLabel( rule, options.tiers ) }</Text>
								<Text variant="body-sm">{ filterLabel( rule.categories, true, categories ) }</Text>
								<Text variant="body-sm">{ filterLabel( rule.tags, false, tags ) }</Text>
							</Stack>
							<RuleActions rule={ rule } canEdit={ options.canEdit } setAction={ setAction } />
						</Stack>
					) ) }
					{ options.canEdit && (
						<Stack>
							<Button onClick={ add }>{ __( 'Add rule', 'jetpack-newsletter' ) }</Button>
						</Stack>
					) }
				</Stack>
			</Card.Content>
			{ action && (
				<PaywallRuleDialog
					state={ state }
					options={ options }
					action={ action }
					onChange={ onChange }
					onClose={ close }
				/>
			) }
		</Card.Root>
	);
}

/**
 * Keep removal available after a downgrade.
 *
 * @param props           - Row properties.
 * @param props.rule      - Saved rule.
 * @param props.canEdit   - Whether the plan allows editing.
 * @param props.setAction - Opens the selected dialog.
 * @return The row controls.
 */
function RuleActions( {
	rule,
	canEdit,
	setAction,
}: {
	rule: PaywallRule;
	canEdit: boolean;
	setAction: ( action: Action ) => void;
} ) {
	const edit = useCallback( () => setAction( { type: 'edit', rule } ), [ setAction, rule ] );
	const remove = useCallback( () => setAction( { type: 'remove', rule } ), [ setAction, rule ] );
	return (
		<Stack direction="row" gap="sm">
			{ canEdit && (
				<Button
					variant="outline"
					aria-label={ sprintf(
						/* translators: %s: rule name. */
						__( 'Edit %s', 'jetpack-newsletter' ),
						decodeEntities( rule.name )
					) }
					onClick={ edit }
				>
					{ __( 'Edit', 'jetpack-newsletter' ) }
				</Button>
			) }
			<Button
				variant="minimal"
				aria-label={ sprintf(
					/* translators: %s: rule name. */
					__( 'Remove %s', 'jetpack-newsletter' ),
					decodeEntities( rule.name )
				) }
				onClick={ remove }
			>
				{ __( 'Remove', 'jetpack-newsletter' ) }
			</Button>
		</Stack>
	);
}
