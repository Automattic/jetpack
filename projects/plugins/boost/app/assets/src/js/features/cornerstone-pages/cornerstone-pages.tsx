import { formatNumber } from '@automattic/number-formatters';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useCustomCornerstonePages } from './lib/stores/cornerstone-pages';

export const useCornerstoneSummary = () => {
	const [ cornerstonePages ] = useCustomCornerstonePages();
	if ( ! Array.isArray( cornerstonePages ) ) {
		return null;
	}

	return cornerstonePages.length === 0
		? __( 'Homepage', 'jetpack-boost' )
		: sprintf(
				/* translators: %s is the number of pages in the custom cornerstone pages list. */
				_n( 'Homepage + %s page', 'Homepage + %s pages', cornerstonePages.length, 'jetpack-boost' ),
				formatNumber( cornerstonePages.length )
			);
};
