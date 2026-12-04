import FoldingElement from '$features/critical-css/folding-element/folding-element';
import { recordBoostEvent } from '$lib/utils/analytics';
import { getRedirectUrl } from '@automattic/jetpack-components';
import { createInterpolateElement } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Notice, Link } from '@wordpress/ui';
import { useLcpState } from '../lib/stores/lcp-state';
import { LcpErrorDetails } from '../lib/stores/lcp-state-types';
import styles from './error-details.module.scss';

type PageErrorProps = {
	url: string;
	error: LcpErrorDetails;
};

const helpAnchors = new Map( [ [ 'load-failed', 'check-page-availability' ] ] );

const PageError = ( { url, error }: PageErrorProps ) => {
	const getErrorLabel = ( { type, meta }: LcpErrorDetails ) => {
		if ( type === 'http-error' ) {
			return createInterpolateElement(
				sprintf(
					/* translators: %d is the HTTP Status Code */
					__(
						'Boost encountered an HTTP error <b>%d</b> when attempting to analyze this page. Please make sure it loads correctly in incognito mode, and try again.',
						'jetpack-boost'
					),
					meta?.code ?? 'unknown'
				),
				{
					b: <strong />,
				}
			);
		}

		if ( type === 'load-failed' ) {
			return __(
				'Boost could not load this page. Please check that it opens in a private browser window, then try again.',
				'jetpack-boost'
			);
		}

		if ( type === 'lcp-timeout' ) {
			return __(
				'The page took too long to load during analysis. Please make sure the page loads correctly in incognito mode, and try again.',
				'jetpack-boost'
			);
		}

		if ( type === 'lcp-metric-timeout' ) {
			return __(
				"Boost couldn't identify the main LCP element within the time limit. This may happen with slow-loading, or complex pages.",
				'jetpack-boost'
			);
		}

		if ( type === 'element-not-unique' ) {
			return sprintf(
				/* translators: %s is the HTML selector */
				__(
					'Boost was unable to identify the main LCP element on the page, due to multiple similar large elements with the same selector (%s).',
					'jetpack-boost'
				),
				meta?.selector ?? 'unknown'
			);
		}

		if ( type === 'unknown' ) {
			return __(
				'Something went wrong while optimizing this page. Please try again later, or contact support if the issue persists.',
				'jetpack-boost'
			);
		}

		if ( type === 'element-not-stable' ) {
			return __(
				"The main LCP element didn't remain visible long enough to analyze. This can occur with slideshows or animated sections.",
				'jetpack-boost'
			);
		}

		if ( type === 'page-navigated' ) {
			return meta?.finalUrl
				? createInterpolateElement(
						/* translators: <url /> is replaced with the URL the page redirected to. */
						__(
							'This page redirected to <url /> during analysis, so Boost could not measure its LCP. Remove it from your Cornerstone Pages, or make sure it loads without redirecting.',
							'jetpack-boost'
						),
						// Pass finalUrl as a React text child, not interpolated into the markup string,
						// so a redirect target containing `<`/`>` renders as inert text instead of
						// corrupting the createInterpolateElement token structure.
						{ url: <strong>{ meta.finalUrl }</strong> }
					)
				: __(
						'This page redirected during analysis, so Boost could not measure its LCP. Remove it from your Cornerstone Pages, or make sure it loads without redirecting.',
						'jetpack-boost'
					);
		}

		return sprintf(
			/* translators: %s is the error type */
			__(
				"An unknown error occurred: %s. Make sure you're using the latest version of Jetpack Boost. If you are, please try again later, or contact support if the issue persists.",
				'jetpack-boost'
			),
			type
		);
	};

	return (
		<li className={ styles.summary__row }>
			{ getErrorLabel( error ) }({ url }){ ' ' }
			<Link
				openInNewTab
				href={ getRedirectUrl( 'jetpack-boost-lcp-errors', {
					anchor: helpAnchors.get( error.type ) ?? error.type,
				} ) }
				onClick={ () => {
					recordBoostEvent( 'lcp_learn_more', {
						error_type: error.type,
					} );
				} }
			>
				{ __( 'Learn more', 'jetpack-boost' ) }
			</Link>
		</li>
	);
};

export const ErrorDetails = () => {
	const [ query ] = useLcpState();
	const lcpState = query?.data;

	if ( lcpState?.status !== 'analyzed' ) {
		return null;
	}

	const pages = lcpState?.pages;
	if ( ! pages || pages.length === 0 ) {
		return null;
	}

	const pagesWithErrors = pages.filter( page => ( page?.errors?.length || 0 ) > 0 );
	if ( pagesWithErrors.length === 0 ) {
		return null;
	}

	const errorMessages = pagesWithErrors.flatMap(
		page => page.errors?.map( error => ( { error, url: page.url } ) ) || []
	);

	return (
		<Notice.Root intent="warning" className={ styles.notice }>
			<Notice.Title>{ __( 'LCP Optimization issues', 'jetpack-boost' ) }</Notice.Title>
			<Notice.Description>
				<div className={ styles.summary }>
					{ sprintf(
						// translators: %d is a number of pages which failed to be optimized
						_n(
							'%d page could not be optimized.',
							'%d pages could not be optimized.',
							errorMessages.length,
							'jetpack-boost'
						),
						errorMessages.length
					) }
				</div>
				<FoldingElement
					labelExpandedText={ __( 'View details', 'jetpack-boost' ) }
					labelCollapsedText={ __( 'Hide details', 'jetpack-boost' ) }
					onExpand={ ( isExpanded: boolean ) => {
						if ( isExpanded ) {
							recordBoostEvent( 'lcp_error_details_expanded', {} );
						}
					} }
				>
					<ul className={ styles.summary__list }>
						{ errorMessages.map( ( { error, url }, index ) => (
							<PageError url={ url } error={ error } key={ index } />
						) ) }
					</ul>
				</FoldingElement>
			</Notice.Description>
		</Notice.Root>
	);
};
