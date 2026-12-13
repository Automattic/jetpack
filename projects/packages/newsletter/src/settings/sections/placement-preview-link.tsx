/**
 * External dependencies
 */
import { useCallback, useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link, Text, Tooltip, VisuallyHidden } from '@wordpress/ui';
/**
 * Internal dependencies
 */
import './placement-preview-link.scss';
import type { JSX } from 'react';

type PlacementPreviewLinkProps = {
	/**
	 * Where the link goes.
	 */
	href: string;
	/**
	 * The placement's setting key, passed back to `onClick`.
	 */
	name: string;
	/**
	 * Opens the link in a new tab.
	 */
	openInNewTab?: boolean;
	/**
	 * Shows the link greyed out instead, with this reason in a tooltip.
	 */
	disabledReason?: string;
	/**
	 * Called with `name` when the link is clicked.
	 */
	onClick?: ( name: string ) => void;
};

/**
 * The "Preview and edit" link under a placement card.
 *
 * @param {PlacementPreviewLinkProps} props - Component props.
 * @return {JSX.Element} The link.
 */
export default function PlacementPreviewLink( {
	href,
	name,
	openInNewTab,
	disabledReason,
	onClick,
}: PlacementPreviewLinkProps ): JSX.Element {
	const reasonId = useId();
	const label = __( 'Preview and edit', 'jetpack-newsletter' );

	const handleClick = useCallback( () => onClick?.( name ), [ name, onClick ] );

	if ( ! disabledReason ) {
		return (
			<Link href={ href } openInNewTab={ openInNewTab } onClick={ handleClick }>
				{ label }
			</Link>
		);
	}

	return (
		<>
			<Tooltip.Root>
				{ /* A focusable span, not a disabled button, so the tooltip opens on hover and focus. */ }
				<Tooltip.Trigger
					delay={ 0 }
					render={
						<Text
							variant="body-sm"
							className="newsletter-placement-preview-link--disabled"
							render={ <span /> }
							role="link"
							tabIndex={ 0 }
							aria-disabled="true"
							aria-describedby={ reasonId }
						/>
					}
				>
					{ label }
				</Tooltip.Trigger>
				<Tooltip.Popup>{ disabledReason }</Tooltip.Popup>
			</Tooltip.Root>
			<VisuallyHidden id={ reasonId }>{ disabledReason }</VisuallyHidden>
		</>
	);
}
