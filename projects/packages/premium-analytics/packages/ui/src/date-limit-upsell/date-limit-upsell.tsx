/**
 * External dependencies
 */
import { type DateLimitUpsellCopy } from '@jetpack-premium-analytics/data';
import { ButtonLink } from '@jetpack-premium-analytics/externals';
import { ExternalLink } from '@wordpress/components';
import { createInterpolateElement } from '@wordpress/element';
import { Fragment } from 'react';
/**
 * Internal dependencies
 */
import styles from './date-limit-upsell.module.scss';

type DateLimitUpsellProps = {
	upsell: DateLimitUpsellCopy;
	descriptionId?: string;
};

/**
 * Why some date options are locked, and where to unlock them.
 *
 * @param props               - Component props.
 * @param props.upsell        - The copy, where `<link>` wraps the link to its `linkUrl`, and its action; an empty `linkUrl` omits the link.
 * @param props.descriptionId - Ids the copy alone, to describe locked options without the action.
 * @return The upsell.
 */
export function DateLimitUpsell( { upsell, descriptionId }: DateLimitUpsellProps ) {
	return (
		<div className={ styles.root }>
			<p id={ descriptionId } className={ styles.description }>
				{ createInterpolateElement( upsell.description, {
					link: upsell.linkUrl ? (
						<ExternalLink href={ upsell.linkUrl }>{ null }</ExternalLink>
					) : (
						<Fragment />
					),
				} ) }
			</p>
			{ upsell.action && (
				<ButtonLink href={ upsell.action.url } onClick={ upsell.action.onClick }>
					{ upsell.action.label }
				</ButtonLink>
			) }
		</div>
	);
}
