/**
 * The `ButtonLink` replacement the promo suites render links through.
 *
 * Grouped suites share one instance, so each sets in its own `beforeEach` what it reads.
 */
import type { ComponentProps } from 'react';

export { makePromo } from '../../packages/widgets-toolkit/src/stories/promo-fixtures';

export const mockPromoExternals = {
	ButtonLink: ( {
		variant,
		openInNewTab,
		children,
		...props
	}: ComponentProps< 'a' > & { variant: string; openInNewTab?: boolean } ) => (
		<a
			data-variant={ variant }
			data-opens-in-new-tab={ openInNewTab ? 'true' : undefined }
			target={ openInNewTab ? '_blank' : undefined }
			{ ...props }
		>
			{ children }
		</a>
	),
};
