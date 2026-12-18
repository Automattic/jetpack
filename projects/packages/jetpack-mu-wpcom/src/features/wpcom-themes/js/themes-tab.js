// Runs before DOM ready, so core's theme.js finds the tab when it routes `?browse=wpcom`.
( () => {
	const config = window.wpcomThemesTab;
	if ( ! config ) {
		return;
	}

	const list = document.querySelector( '.wp-filter .filter-links' );
	if ( list ) {
		const link = document.createElement( 'a' );
		link.href = '#';
		link.dataset.sort = config.sort;
		link.textContent = config.label;

		const item = document.createElement( 'li' );
		item.appendChild( link );
		list.prepend( item );

		// Says which side has tabs scrolled out of view, for the stylesheet to fade.
		if ( window.ResizeObserver ) {
			const markClipped = () => {
				const scrolled = Math.abs( list.scrollLeft );
				list.classList.toggle( 'is-clipped-start', scrolled > 1 );
				list.classList.toggle(
					'is-clipped-end',
					scrolled + list.clientWidth < list.scrollWidth - 1
				);
			};
			list.addEventListener( 'scroll', markClipped, { passive: true } );
			new window.ResizeObserver( markClipped ).observe( list );
		}

		// A mouse wheel only turns one way, so it scrolls the tabs while they have further to go.
		list.addEventListener(
			'wheel',
			event => {
				if ( event.ctrlKey || Math.abs( event.deltaX ) >= Math.abs( event.deltaY ) ) {
					return;
				}

				// Firefox counts a wheel in lines, and a page is the whole of what shows.
				const unit = [ 1, 16, list.clientWidth ][ event.deltaMode ] || 1;
				const forward = document.dir === 'rtl' ? -1 : 1;
				const before = list.scrollLeft;
				list.scrollLeft += event.deltaY * unit * forward;

				// At either end, and where the tabs do not scroll at all, the page scrolls as usual.
				if ( list.scrollLeft !== before ) {
					event.preventDefault();
				}
			},
			{ passive: false }
		);
	}

	const views = window.wp && window.wp.themes && window.wp.themes.view;
	if ( ! views ) {
		return;
	}

	// The stylesheet hides core's label to save room, so the search box says what it is for.
	if ( views.InstallerSearch && config.searchLabel ) {
		views.InstallerSearch.prototype.attributes = {
			...views.InstallerSearch.prototype.attributes,
			placeholder: config.searchLabel,
		};
	}

	/**
	 * What a theme has to be bought with, if anything, before it can be installed.
	 *
	 * @param {object} theme - The theme being rendered.
	 * @return {?object} Where to send the reader and what to call it, or null to leave core's button.
	 */
	const purchaseFor = theme => {
		if ( theme.upgrade_url ) {
			return {
				action: 'upgrade',
				url: theme.upgrade_url,
				text: config.upgrade,
				label: config.upgradeLabel,
			};
		}

		if ( theme.purchase_url ) {
			return {
				action: 'subscribe',
				url: theme.purchase_url,
				text: config.subscribe,
				label: config.subscribeLabel,
			};
		}

		return null;
	};

	/**
	 * Offers that purchase in place of the install core would otherwise run.
	 *
	 * The button is replaced rather than relabelled: core installs on a click anywhere in
	 * `.theme-install`, and this theme is not one the site may install yet.
	 *
	 * @param {Element} button   - Core's install or activate button.
	 * @param {object}  theme    - The theme being rendered.
	 * @param {object}  purchase - Where to send the reader and what to call it.
	 * @param {string}  context  - Where it is offered: `card` or `preview`.
	 * @return {void}
	 */
	const offerPurchase = ( button, theme, purchase, context ) => {
		const link = document.createElement( 'a' );
		link.className = button.classList.contains( 'button-compact' )
			? 'button button-primary button-compact'
			: 'button button-primary';
		link.href = purchase.url;
		link.dataset.wpcomThemesTrack = purchase.action;
		link.dataset.theme = theme.slug;
		link.dataset.themeTier = theme.theme_tier;
		link.dataset.requiredPlan = theme.required_plan;
		link.dataset.context = context;
		link.dataset.source = theme.wpcom_search_slot ? 'search' : 'marketplace';
		link.textContent = purchase.text;
		// Core labels its own buttons per theme, which a grid of them needs.
		if ( purchase.label ) {
			link.setAttribute( 'aria-label', purchase.label.replace( '%s', theme.name ) );
		}
		button.replaceWith( link );
	};

	let catalog;

	/**
	 * What the store charges this reader, which is priced where the request comes from.
	 *
	 * @return {Promise<object>} Products by slug, or an empty set if the store cannot be read.
	 */
	const products = () => {
		catalog =
			catalog ||
			fetch( config.products )
				.then( response => ( response.ok ? response.json() : {} ) )
				.catch( () => ( {} ) );

		return catalog;
	};

	/**
	 * Says what a partner theme costs, once the store has answered.
	 *
	 * @param {Element} badge - The badge to fill in.
	 * @param {object}  theme - The theme being rendered.
	 * @return {void}
	 */
	const showPrice = ( badge, theme ) => {
		products().then( catalogue => {
			const price = catalogue[ theme.price_product ]?.cost_per_month_display;
			if ( ! price ) {
				return;
			}

			badge.textContent = theme.price_plan
				? config.priceWithPlan.replace( '%1$s', price ).replace( '%2$s', theme.price_plan )
				: config.price.replace( '%s', price );
			badge.hidden = false;
		} );
	};

	/**
	 * Names the plan a theme needs, so the upgrade says what it buys.
	 *
	 * @param {object} theme    - The theme being rendered.
	 * @param {string} modifier - Extra class for where the badge is going.
	 * @return {Element} The badge.
	 */
	const planBadge = ( theme, modifier ) => {
		const badge = document.createElement( 'span' );
		badge.className = modifier ? `wpcom-themes-tab__plan ${ modifier }` : 'wpcom-themes-tab__plan';

		if ( theme.price_product ) {
			// Nothing to say until the store answers, and nothing at all if it does not.
			badge.hidden = true;
			showPrice( badge, theme );
		} else {
			badge.textContent = theme.plan_badge;
		}

		return badge;
	};

	/**
	 * Patches a rendered theme with what its plan costs this site.
	 *
	 * @param {Element}  el      - The view's element.
	 * @param {object}   theme   - The theme being rendered.
	 * @param {Function} badge   - Places the plan badge for this view.
	 * @param {string}   context - Where the view is shown: `card` or `preview`.
	 * @return {void}
	 */
	const showPlan = ( el, theme, badge, context ) => {
		if ( ! el || ! theme || ( ! theme.plan_badge && ! theme.price_product ) ) {
			return;
		}

		// Only a theme the site cannot install yet needs its install taken away.
		const purchase = purchaseFor( theme );
		if ( purchase ) {
			const button = el.querySelector( '.theme-install, .activate' );
			if ( button ) {
				offerPurchase( button, theme, purchase, context );
			}
		}

		badge( el, theme );
	};

	const ORIGIN_PARAM = 'wpcom_themes_origin';
	const ORIGIN = 'marketplace-tab';

	// Core switches filters without reloading, so the latest render says where a theme is listed.
	const tabSlugs = new Set();

	/**
	 * Remembers whether the tab, rather than another filter, last listed this theme.
	 *
	 * @param {object} theme - The theme being rendered.
	 * @return {void}
	 */
	const noteOrigin = theme => {
		if ( ! theme.slug ) {
			return;
		}

		if ( theme.wpcom_marketplace_tab ) {
			tabSlugs.add( theme.slug );
		} else {
			tabSlugs.delete( theme.slug );
		}
	};

	if ( window.jQuery && window.jQuery.ajaxPrefilter ) {
		window.jQuery.ajaxPrefilter( options => {
			if ( typeof options.data !== 'string' ) {
				return;
			}

			const params = new URLSearchParams( options.data );
			if ( params.get( 'action' ) === 'install-theme' && tabSlugs.has( params.get( 'slug' ) ) ) {
				options.data += `&${ ORIGIN_PARAM }=${ ORIGIN }`;
			}
		} );
	}

	// Capture phase, so the marker is on the link before default handling, whichever button opens it.
	[ 'click', 'auxclick' ].forEach( type =>
		document.addEventListener(
			type,
			event => {
				const link = event.target.closest && event.target.closest( 'a[href]' );
				if ( ! link ) {
					return;
				}

				const url = new URL( link.href, window.location.href );
				// Simple sites activate a WordPress.com theme by its directory too, as `pub/<slug>`.
				const slug = ( url.searchParams.get( 'stylesheet' ) || '' ).split( '/' ).pop();
				if (
					url.pathname.endsWith( '/themes.php' ) &&
					url.searchParams.get( 'action' ) === 'activate' &&
					tabSlugs.has( slug )
				) {
					url.searchParams.set( ORIGIN_PARAM, ORIGIN );
					link.href = url.href;
				}
			},
			true
		)
	);

	/**
	 * Decorates what a core view renders, leaving its own markup to core.
	 *
	 * @param {object}   view     - A Backbone view class from core's theme.js.
	 * @param {Function} decorate - Runs against the rendered element, then the theme and the view.
	 * @return {void}
	 */
	const afterRender = ( view, decorate ) => {
		const render = view.prototype.render;
		view.prototype.render = function () {
			const result = render.apply( this, arguments );
			// A throw here would take the whole grid with it, so a view without a model is left alone.
			if ( this.model ) {
				const theme = this.model.toJSON();
				noteOrigin( theme );
				decorate( this.el, theme, this );
			}
			return result;
		};
	};

	/**
	 * Swaps the preview frame for a screenshot linked to the demo, which a partner may not let us frame.
	 *
	 * @param {Element} el    - The preview overlay.
	 * @param {object}  theme - The theme being previewed.
	 * @param {object}  view  - Core's preview view, which waits on the frame to finish loading.
	 * @return {void}
	 */
	const linkDemo = ( el, theme, view ) => {
		if ( ! theme.is_externally_managed || ! theme.preview_url ) {
			return;
		}

		const frame = el.querySelector( '.wp-full-overlay-main iframe' );
		if ( ! frame ) {
			return;
		}

		const link = document.createElement( 'a' );
		link.className = 'wpcom-themes-tab__demo';
		link.href = theme.preview_url;
		link.target = '_blank';
		link.rel = 'noopener noreferrer';

		const button = document.createElement( 'span' );
		button.className = 'button button-primary wpcom-themes-tab__demo-button';
		button.textContent = config.previewDemo;
		const icon = document.createElement( 'span' );
		icon.className = 'dashicons dashicons-external';
		icon.setAttribute( 'aria-hidden', 'true' );
		const newTab = document.createElement( 'span' );
		newTab.className = 'screen-reader-text';
		newTab.textContent = config.newTab;
		button.appendChild( icon );
		button.appendChild( newTab );
		link.appendChild( button );

		if ( theme.preview_screenshot_url ) {
			const screenshot = document.createElement( 'img' );
			screenshot.src = theme.preview_screenshot_url;
			screenshot.alt = config.screenshotAlt.replace( '%s', theme.name );
			link.appendChild( screenshot );
		}

		frame.replaceWith( link );

		// Core clears its spinner when the frame loads, which a removed frame never will.
		if ( typeof view.iframeLoaded === 'function' ) {
			view.iframeLoaded();
		}
	};

	// On a card the badge sits over the screenshot; in the preview it follows the author line.
	afterRender( views.Theme, ( el, theme ) =>
		showPlan(
			el,
			theme,
			() => {
				const screenshot = el.querySelector( '.theme-screenshot' );
				if ( screenshot ) {
					screenshot.appendChild( planBadge( theme, 'wpcom-themes-tab__plan--on-screenshot' ) );
				}
			},
			'card'
		)
	);

	if ( views.Preview ) {
		afterRender( views.Preview, ( el, theme, view ) => {
			linkDemo( el, theme, view );
			showPlan(
				el,
				theme,
				() => {
					const author = el.querySelector( '.theme-by' );
					if ( author ) {
						author.insertAdjacentElement( 'afterend', planBadge( theme ) );
					}
				},
				'preview'
			);
		} );
	}

	const Collection = window.wp.themes.Collection;
	if ( ! list || ! Collection ) {
		return;
	}

	const PRICING_PARAM = 'wpcom_pricing';

	const select = document.createElement( 'select' );
	select.id = 'wpcom-themes-tab-pricing';
	select.dataset.wpcomThemesPricing = '';
	[
		[ 'all', config.allPlans ],
		[ config.included, config.includedLabel ],
	].forEach( ( [ value, text ] ) => {
		const option = document.createElement( 'option' );
		option.value = value;
		option.textContent = text;
		select.appendChild( option );
	} );

	const label = document.createElement( 'label' );
	label.className = 'screen-reader-text';
	label.htmlFor = select.id;
	label.textContent = config.pricingLabel;

	const pricing = document.createElement( 'span' );
	pricing.className = 'wpcom-themes-tab__pricing';
	pricing.hidden = true;
	pricing.appendChild( label );
	pricing.appendChild( select );
	list.insertAdjacentElement( 'afterend', pricing );

	let onTab = false;
	let tabFiltered = false;
	let applyingFilters = false;

	// Core's Feature Filter sends its tags without `browse`, which would leave the tab for WordPress.org.
	const Installer = views.Installer;
	if ( Installer && Installer.prototype.applyFilters ) {
		const applyFilters = Installer.prototype.applyFilters;
		Installer.prototype.applyFilters = function () {
			applyingFilters = true;
			try {
				return applyFilters.apply( this, arguments );
			} finally {
				applyingFilters = false;
			}
		};
	}

	// Every view's request passes through here, so the filter shows only while the tab is listed.
	const query = Collection.prototype.query;
	Collection.prototype.query = function ( request ) {
		if ( applyingFilters && onTab && request && request.tag ) {
			request = { ...request, browse: config.sort };
		}

		onTab = !! request && request.browse === config.sort;
		tabFiltered = onTab && !! request.tag;
		pricing.hidden = ! onTab;

		if ( onTab && select.value === config.included ) {
			return query.call( this, { ...request, [ PRICING_PARAM ]: select.value } );
		}

		return query.call( this, request );
	};

	select.addEventListener( 'change', () => {
		const installer = window.wp.themes.RunInstaller?.view;
		// Core's applyFilters() requests nothing once every box is unchecked.
		if ( tabFiltered && installer?.filtersChecked() ) {
			installer.applyFilters();
		} else {
			installer?.browse( config.sort );
		}
	} );
} )();
