/**
 * External dependencies
 */
import { Button, EmptyState, Icon, ButtonLink, Link } from '@jetpack-premium-analytics/externals';
import { search } from '@jetpack-premium-analytics/icons';
import { __ } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import styles from './chart-empty-state.module.scss';
import type { JSX } from 'react';

export type EmptyStateAction =
	| { label: string; href: string; openInNewTab?: boolean; onClick?: never }
	| { label: string; onClick: () => void };

/** A quiet text link in place of the action button: an `href`, or a router link to `render`. */
export type EmptyStateLink = { label: string; onClick?: () => void } & (
	{ href: string } | { render: JSX.Element }
);

export type ChartEmptyStateProps = {
	/**
	 * Defaults to the `search` magnifier when omitted. `null` draws none.
	 */
	icon?: React.ComponentProps< typeof Icon >[ 'icon' ] | null;

	/**
	 * A few words over the description.
	 */
	title?: string;

	/**
	 * @default "We couldn’t find results for this time period."
	 */
	text?: string;
	/** One action under the description. */
	action?: EmptyStateAction;
	/** A text link under the description, drawn when there is no `action`. */
	link?: EmptyStateLink;
};

/**
 * The element a text link renders: its `href`, or the router link it was given.
 *
 * @param link - The link.
 * @return The props that place the link.
 */
function linkTarget( link: EmptyStateLink ) {
	return 'href' in link ? { href: link.href } : { render: link.render };
}

/**
 * The empty state chart wrappers render when their data has nothing to show.
 */
export function ChartEmptyState( {
	icon = search,
	title,
	text = __( 'We couldn’t find results for this time period.', 'jetpack-premium-analytics-pkg' ),
	action,
	link,
}: ChartEmptyStateProps ) {
	return (
		<div className={ styles.root }>
			<EmptyState.Root className={ styles.container }>
				{ icon && (
					<EmptyState.Visual className={ styles.icon }>
						<Icon size={ 40 } icon={ icon } />
					</EmptyState.Visual>
				) }
				{ title && <div className={ styles.title }>{ title }</div> }
				<EmptyState.Description>{ text }</EmptyState.Description>
				{ action && (
					<EmptyState.Actions>
						{ 'href' in action ? (
							<ButtonLink
								variant="outline"
								size="compact"
								href={ action.href }
								openInNewTab={ action.openInNewTab }
							>
								{ action.label }
							</ButtonLink>
						) : (
							<Button variant="outline" size="compact" onClick={ action.onClick }>
								{ action.label }
							</Button>
						) }
					</EmptyState.Actions>
				) }
				{ ! action && link && (
					<EmptyState.Actions>
						<Link { ...linkTarget( link ) } onClick={ link.onClick }>
							{ link.label }
						</Link>
					</EmptyState.Actions>
				) }
			</EmptyState.Root>
		</div>
	);
}
