import { __ } from '@wordpress/i18n';
import { VisuallyHidden } from '@wordpress/ui';

/**
 * The dot that marks an empty SEO field, and the count of them.
 *
 * @param {object}  props             - Component props.
 * @param {boolean} props.isAnnounced - Whether to say "Missing" to screen readers.
 * @return {object} The dot.
 */
export default function MissingDot( { isAnnounced = false } ) {
	return (
		<>
			<span className="jetpack-seo-missing-dot" aria-hidden="true" />
			{ isAnnounced && <VisuallyHidden>{ __( 'Missing', 'jetpack' ) }</VisuallyHidden> }
		</>
	);
}
