import { __, _n, sprintf } from '@wordpress/i18n';
import clsx from 'clsx';
import * as React from 'react';
import { Component, Fragment } from 'react';
import { getConstrastingColor } from '../lib/colors';
import {
	MULTISITE_NO_GROUP_VALUE,
	OVERLAY_FOCUS_ANCHOR_ID,
	OVERLAY_SEARCH_BOX_INPUT_CLASS_NAME,
	RELEVANCE_SORT_KEY,
	RESULT_FORMAT_PRODUCT,
} from '../lib/constants';
import { getErrorMessage } from '../lib/errors';
import { getAvailableStaticFilters, getWidenScope } from '../lib/filters';
import AnswersPanel from './answers-panel';
import Gridicon from './gridicon';
import JetpackColophon from './jetpack-colophon';
import Notice from './notice';
import ScrollButton from './scroll-button';
import SearchControls from './search-controls';
import SearchForm from './search-form';
import SearchResult from './search-result';
import SearchSidebar from './sidebar';
import TabbedSearchFilters from './tabbed-search-filters';

import './search-results.scss';

class SearchResults extends Component {
	state = {
		shouldShowMobileSecondary: false,
	};

	toggleMobileSecondary = event => {
		if (
			event.type === 'click' ||
			( event.type === 'keydown' && ( event.key === 'Enter' || event.key === ' ' ) )
		) {
			// Prevent page scroll from pressing spacebar
			if ( event.key === ' ' ) {
				event.preventDefault();
			}
			this.setState( state => ( {
				shouldShowMobileSecondary: ! state.shouldShowMobileSecondary,
			} ) );
		}
	};

	hasFilterOptions() {
		let widgets = [ ...( this.props.widgets ?? [] ) ];
		if ( this.props.widgetOutsideOverlay?.filters?.length > 0 ) {
			widgets = [ this.props.widgetOutsideOverlay, ...widgets ];
		}
		return widgets.length > 0;
	}

	getEmptyStateWidenScope() {
		const { total } = this.props.response;
		if (
			total !== 0 ||
			this.props.hasError ||
			this.props.isLoading ||
			this.props.isQueryPending ||
			! this.props.searchQuery ||
			! this.props.onWidenScope
		) {
			return null;
		}
		return getWidenScope( this.props.staticFilters );
	}

	onClickWidenScope = event => {
		const widenScope = this.getEmptyStateWidenScope();
		if ( ! widenScope ) {
			return;
		}
		this.props.onWidenScope( widenScope.filterId, widenScope.value );
		// Keep keyboard focus in the overlay once the button unmounts; on a tap it would open the phone keyboard.
		if ( event?.detail === 0 ) {
			document.getElementsByClassName( OVERLAY_SEARCH_BOX_INPUT_CLASS_NAME )[ 0 ]?.focus();
		}
	};

	/**
	 * Title for a search with no search text.
	 *
	 * @param {boolean} isLoading - Whether the results are still loading.
	 * @return {string} The title.
	 */
	getEmptySearchTitle( isLoading ) {
		const isRelevanceSort = this.props.sort === RELEVANCE_SORT_KEY;
		const isProductFormat = this.props.resultFormat === RESULT_FORMAT_PRODUCT;

		// The product format stands in for a WooCommerce shop, whose relevance sort boosts best sellers;
		// elsewhere it ranks newer posts first. Dummy args stop Terser merging each pair into one call.
		if ( isRelevanceSort && isProductFormat ) {
			return isLoading
				? __( 'Loading popular results…', 'jetpack-search-pkg' )
				: __( 'Showing popular results', 'jetpack-search-pkg', /* dummy arg */ 0 );
		}
		if ( ! isProductFormat && ( isRelevanceSort || this.props.sort === 'newest' ) ) {
			return isLoading
				? __( 'Loading recent posts…', 'jetpack-search-pkg' )
				: __( 'Showing recent posts', 'jetpack-search-pkg', /* dummy arg */ 0 );
		}
		return isLoading
			? __( 'Loading…', 'jetpack-search-pkg' )
			: __( 'Showing all results', 'jetpack-search-pkg', /* dummy arg */ 0 );
	}

	getSearchTitle() {
		const { total = 0, corrected_query = false } = this.props.response;
		const hasQuery = this.props.searchQuery !== '';
		const hasCorrectedQuery = corrected_query !== false;
		const isMultiSite =
			this.props.staticFilters &&
			this.props.staticFilters.group_id &&
			this.props.staticFilters.group_id !== MULTISITE_NO_GROUP_VALUE;

		// Distinguishes "no search has completed yet" (init state `{}`) from a
		// completed search; `requestId` covers responses that omit `total`.
		const hasCompletedSearch =
			'requestId' in this.props.response || 'total' in this.props.response || this.props.hasError;

		if ( this.props.isLoading || this.props.isQueryPending || ! hasCompletedSearch ) {
			// searchQuery is null (not '') before the query string initializes.
			if ( ! this.props.searchQuery ) {
				return this.getEmptySearchTitle( true );
			}

			return __( 'Searching…', 'jetpack-search-pkg', /* dummy arg to avoid bad minification */ 0 );
		}

		if ( total === 0 || this.props.hasError ) {
			const widenScope = this.getEmptyStateWidenScope();
			if ( widenScope?.currentName ) {
				return sprintf(
					/* translators: %1$s: name of the current search scope, such as a site name. %2$s: search query. */
					__( 'Nothing in %1$s matches “%2$s”', 'jetpack-search-pkg' ),
					widenScope.currentName,
					this.props.searchQuery
				);
			}
			return __( 'No results found', 'jetpack-search-pkg' );
		}

		const num = new Intl.NumberFormat().format( total );
		if ( isMultiSite ) {
			const group = getAvailableStaticFilters().find( item => item.filter_id === 'group_id' );
			const filterKey = group?.filter_id;

			// This is the filter's value selected by the user.
			const userSelectedValue = this.props.staticFilters[ filterKey ];
			// group.selected is the filter's default value set in the options object.
			const defaultValue = group?.selected;
			// failover to the first item if any.
			const firstItem = group?.values?.[ 0 ];

			const selectedValue = userSelectedValue || defaultValue || firstItem?.value;

			const selectedItem = group?.values?.find?.( item => item.value === selectedValue );

			if ( selectedItem?.name ) {
				return sprintf(
					/* translators: %1$s: number of results. - %2$s: site name. */
					_n(
						'Found %1$s result in %2$s',
						'Found %1$s results in %2$s',
						total,
						'jetpack-search-pkg'
					),
					num,
					selectedItem?.name
				);
			}
			return sprintf(
				/* translators: %s: number of results. */
				_n( 'Found %s result', 'Found %s results', total, 'jetpack-search-pkg' ),
				num
			);
		} else if ( hasQuery ) {
			if ( hasCorrectedQuery ) {
				return sprintf(
					/* translators: %1$s: number of results. %2$s: the corrected search query. */
					_n(
						'Found %1$s result for "%2$s"',
						'Found %1$s results for "%2$s"',
						total,
						'jetpack-search-pkg'
					),
					num,
					corrected_query
				);
			}
			return sprintf(
				/* translators: %s: number of results. */
				_n( 'Found %s result', 'Found %s results', total, 'jetpack-search-pkg' ),
				num
			);
		}

		return this.getEmptySearchTitle( false );
	}

	renderPrimaryTopSection() {
		const { highlightColor } = this.props;
		const textColor = getConstrastingColor( highlightColor );

		return (
			<Fragment>
				<style
					// eslint-disable-next-line react/no-danger
					dangerouslySetInnerHTML={ {
						__html: `
							.jetpack-instant-search *::selection,
							.jetpack-instant-search .jetpack-instant-search__search-results .jetpack-instant-search__search-results-primary .jetpack-instant-search__search-result mark {
								color: ${ textColor };
								background-color: ${ highlightColor };
							}
						`,
					} }
				/>
				<AnswersPanel
					status={ this.props.aiStatus }
					text={ this.props.aiText }
					citations={ this.props.aiCitations }
					error={ this.props.aiError }
					loadingHint={ this.props.aiLoadingHint }
					onShowMore={ this.props.onShowMoreAiAnswer }
				/>
				<TabbedSearchFilters />

				<div className="jetpack-instant-search__search-results-header">
					<h2 className="jetpack-instant-search__search-results-title">
						{ this.getSearchTitle() }
					</h2>
					<SearchControls
						enableSort={ this.props.enableSort }
						onChangeSort={ this.props.onChangeSort }
						resultFormat={ this.props.resultFormat }
						sort={ this.props.sort }
					>
						{ ( this.hasFilterOptions() || this.props.hasNonSearchWidgets ) && (
							<div
								role="button"
								onClick={ this.toggleMobileSecondary }
								onKeyDown={ this.toggleMobileSecondary }
								tabIndex="0"
								aria-expanded={ this.state.shouldShowMobileSecondary }
								aria-controls="jetpack-instant-search__search-results-secondary"
								className="jetpack-instant-search__search-results-filter-button"
							>
								{ __( 'Filters', 'jetpack-search-pkg' ) }
								<Gridicon icon="chevron-down" size={ 16 } aria-hidden="true" />
							</div>
						) }
					</SearchControls>
				</div>
			</Fragment>
		);
	}

	renderPrimaryBottomSection() {
		const { searchQuery } = this.props;
		const { results = [], total = 0, corrected_query = false } = this.props.response;
		const hasCorrectedQuery = corrected_query !== false;
		const hasResults = total > 0;
		const isMultiSite =
			this.props.additionalBlogIds?.length > 0 ||
			( this.props.staticFilters &&
				this.props.staticFilters.group_id &&
				this.props.staticFilters.group_id !== MULTISITE_NO_GROUP_VALUE );
		const widenScope = this.getEmptyStateWidenScope();

		return (
			<Fragment>
				{ widenScope && (
					<div className="jetpack-instant-search__search-results-widen-scope">
						<button
							type="button"
							className="jetpack-instant-search__search-results-widen-scope-button"
							onClick={ this.onClickWidenScope }
						>
							{ widenScope.label }
						</button>
						<p className="jetpack-instant-search__search-results-widen-scope-hint">
							{ __( 'Or check the spelling, or try fewer words.', 'jetpack-search-pkg' ) }
						</p>
					</div>
				) }
				{ hasResults && hasCorrectedQuery && (
					<p className="jetpack-instant-search__search-results-unused-query">
						{
							/* translators: %s: Search query. */
							sprintf( __( 'No results for "%s"', 'jetpack-search-pkg' ), searchQuery )
						}
					</p>
				) }
				{ this.props.hasError && (
					<Notice type="warning">{ getErrorMessage( this.props.response.error ) }</Notice>
				) }
				{ hasResults && ! this.props.hasError && this.props.response._isOffline && (
					<Notice type="warning">{ getErrorMessage( { message: 'offline' } ) }</Notice>
				) }
				{ hasResults && ! this.props.hasError && (
					<ol
						className={ `jetpack-instant-search__search-results-list is-format-${ this.props.resultFormat }` }
					>
						{ results.map( ( result, index ) => (
							<SearchResult
								index={ index }
								key={ index }
								staticFilters={ this.props.staticFilters }
								isPhotonEnabled={ this.props.isPhotonEnabled }
								locale={ this.props.locale }
								railcar={ this.props.isVisible ? result.railcar : null }
								result={ result }
								resultFormat={ this.props.resultFormat }
								searchQuery={ this.props.searchQuery }
								isMultiSite={ isMultiSite }
								showPostDate={ this.props.showPostDate }
								enableFallbackImage={ this.props.enableFallbackImage }
								fallbackImageUrl={ this.props.fallbackImageUrl }
								showProductPrice={ this.props.showProductPrice }
							/>
						) ) }
					</ol>
				) }
				{ hasResults && this.props.hasNextPage && (
					<div className="jetpack-instant-search__search-results-pagination">
						<ScrollButton
							enableLoadOnScroll={ this.props.enableLoadOnScroll }
							isLoading={ this.props.isLoading }
							onLoadNextPage={ this.props.onLoadNextPage }
						/>
					</div>
				) }
			</Fragment>
		);
	}

	renderSecondarySection() {
		return (
			<SearchSidebar
				filters={ this.props.filters }
				staticFilters={ this.props.staticFilters }
				isLoading={ this.props.isLoading }
				locale={ this.props.locale }
				postTypes={ this.props.postTypes }
				response={ this.props.response }
				widgets={ this.props.widgets }
				widgetOutsideOverlay={ this.props.widgetOutsideOverlay }
			/>
		);
	}

	closeOverlay = event => {
		event.preventDefault();
		this.props.closeOverlay();
	};

	onKeyPressHandler = event => {
		if ( event.key === 'Enter' ) {
			event.preventDefault();
			this.props.closeOverlay();
		}
	};

	render() {
		return (
			<div
				className={ clsx( 'jetpack-instant-search__search-results-wrapper', {
					'has-colophon': this.props.showPoweredBy,
				} ) }
			>
				<div
					aria-hidden={ this.props.isLoading === true }
					className="jetpack-instant-search__search-results"
				>
					<div className="jetpack-instant-search__search-results-controls" role="form">
						<SearchForm
							aria-controls="jetpack-instant-search__search-results-content"
							className="jetpack-instant-search__search-results-search-form"
							isVisible={ this.props.isVisible }
							onChangeSearch={ this.props.onChangeSearch }
							onSelectFilter={ this.props.onSelectFilter }
							searchQuery={ this.props.searchQuery }
							suggestionsEnabled={ this.props.suggestionsEnabled }
							siteId={ this.props.siteId }
						/>
						<button
							className="jetpack-instant-search__overlay-close"
							onClick={ this.closeOverlay }
							onKeyPress={ this.onKeyPressHandler }
							tabIndex="0"
							aria-label={ __( 'Close search results', 'jetpack-search-pkg' ) }
						>
							<Gridicon icon="cross" size="24" aria-hidden="true" focusable="false" />
						</button>
					</div>

					<div
						aria-live="polite"
						className="jetpack-instant-search__search-results-content"
						id="jetpack-instant-search__search-results-content"
					>
						<div className="jetpack-instant-search__search-results-primary jetpack-instant-search__search-results-primary--top">
							{ this.renderPrimaryTopSection() }
						</div>
						<div className="jetpack-instant-search__search-results-secondary-wrapper">
							<div
								id="jetpack-instant-search__search-results-secondary"
								data-testid="search-results-secondary"
								className={ [
									'jetpack-instant-search__search-results-secondary',
									`${
										this.state.shouldShowMobileSecondary
											? 'jetpack-instant-search__search-results-secondary--show-as-modal'
											: ''
									} `,
								].join( ' ' ) }
							>
								{ this.renderSecondarySection() }
							</div>
						</div>
						<div className="jetpack-instant-search__search-results-primary jetpack-instant-search__search-results-primary--bottom">
							{ this.renderPrimaryBottomSection() }
						</div>
					</div>
					<button id={ OVERLAY_FOCUS_ANCHOR_ID } onClick={ this.closeOverlay }>
						Close Search
					</button>
				</div>

				{ this.props.showPoweredBy && <JetpackColophon locale={ this.props.locale } /> }
			</div>
		);
	}
}

export default SearchResults;
