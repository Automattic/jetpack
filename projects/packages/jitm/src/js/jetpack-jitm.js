import apiFetch from '@wordpress/api-fetch';
import domReady from '@wordpress/dom-ready';
import { addQueryArgs } from '@wordpress/url';
import { ICON_MARKUP, decodeAttributeValue, safeUrl, sanitizeMarkup } from './sanitize';
import '../css/jetpack-admin-jitm.scss';

domReady( function() {

    // Site ID will be automatically added to the request.
    const JITM_ENDPOINT_URL = `/wpcom/v3/jitm`;

    /*
     * The wpcom/v3 route above is served by WordPress.com on Simple sites and by the
     * Jetpack plugin on connected self-hosted sites. Standalone Jetpack plugins ship
     * this script but not that route, so they use the one this package registers
     * for itself in Rest_Api_Endpoints.
     */
    const JITM_FALLBACK_ENDPOINT_URL = `/jetpack/v4/jitm`;

    // Only an explicit "no" skips the wpcom route; a config without the flag keeps the old default.
    const hasWpcomEndpoint = window.jitm_config?.has_wpcom_endpoint ?? true;

    // The route in use, reused for dismissals and later fetches. A 404 still demotes it to the fallback.
    let jitmEndpointUrl = hasWpcomEndpoint ? JITM_ENDPOINT_URL : JITM_FALLBACK_ENDPOINT_URL;

    const isMissingRoute = function(error) {
        return !!error && ('rest_no_route' === error.code || 404 === error?.data?.status);
    };

    const fetchJitms = function(queryArgs) {
        const request = function(path) {
            return apiFetch({
                path: addQueryArgs(path, queryArgs),
                method: 'GET',
            });
        };

        return request(jitmEndpointUrl).catch(function(error) {
            if (jitmEndpointUrl !== JITM_ENDPOINT_URL || !isMissingRoute(error)) {
                throw error;
            }

            // Remember the working route so subsequent fetches skip the 404.
            jitmEndpointUrl = JITM_FALLBACK_ENDPOINT_URL;

            return request(jitmEndpointUrl);
        });
    };

    const createElement = function(tag, attributes, ...children) {
        const element = document.createElement(tag);
        Object.entries(attributes).forEach(function([name, value]) {
            if (null !== value && undefined !== value) {
                element.setAttribute(name, decodeAttributeValue(String(value)));
            }
        });
        element.append(...children);
        return element;
    };

    const templates = {
        default: function(envelope) {
            const EXTERNAL_LINK_ICON = `
                <svg class="gridicon gridicons-external-link" height="17" width="17" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                    <g>
                        <path d="M19 13v6c0 1.105-.895 2-2 2H5c-1.105 0-2-.895-2-2V7c0-1.105.895-2 2-2h6v2H5v12h12v-6h2zM13 3v2h4.586l-7.793 7.793 1.414 1.414L19 6.414V11h2V3h-8z" />
                    </g>
                </svg>
                `;

            const CHECKMARK_ICON = `
                <svg class="gridicon gridicons-checkmark" height="16" width="16" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                    <g>
                        <path d="M9 19.414l-6.707-6.707 1.414-1.414L9 16.586 20.293 5.293l1.414 1.414" />
                    </g>
                </svg>`;

            const checkmarkIcon = sanitizeMarkup(CHECKMARK_ICON, ICON_MARKUP);
            const externalLinkIcon = sanitizeMarkup(EXTERNAL_LINK_ICON, ICON_MARKUP);
            const content = envelope.content;
            const card = createElement('div', {
                class: 'jitm-card jitm-banner is-upgrade-premium',
                'data-stats_url': envelope.jitm_stats_url,
            });
            if (envelope.CTA.message) {
                card.classList.add('has-call-to-action');
            }
            card.classList.add(...String(content.classes ?? '').split(/\s+/).filter(Boolean));

            const info = createElement(
                'div',
                { class: 'jitm-banner__info' },
                createElement('div', { class: 'jitm-banner__title' }, sanitizeMarkup(content.message))
            );
            if (content.description && content.description !== '') {
                const description = createElement(
                    'div',
                    { class: 'jitm-banner__description' },
                    sanitizeMarkup(content.description)
                );
                if (content.list.length > 0) {
                    const list = createElement('ul', { class: 'banner__list' });
                    content.list.forEach(function(entry) {
                        let text = sanitizeMarkup(entry.item);

                        if (entry.url) {
                            text = createElement(
                                'a',
                                {
                                    href: safeUrl(entry.url),
                                    target: '_blank',
                                    rel: 'noopener noreferrer',
                                    'data-module': envelope.feature_class,
                                    'data-jptracks-name': 'nudge_item_click',
                                    'data-jptracks-prop': 'jitm-' + envelope.id,
                                },
                                text,
                                externalLinkIcon.cloneNode(true)
                            );
                        }

                        list.append(createElement('li', {}, checkmarkIcon.cloneNode(true), text));
                    });
                    description.append(list);
                }
                info.append(description);
            }

            card.append(
                createElement('div', { class: 'jitm-banner__background' }),
                createElement(
                    'div',
                    { class: 'jitm-banner__content' },
                    createElement('div', { class: 'jitm-banner__icon-plan' }, sanitizeMarkup(content.icon, ICON_MARKUP)),
                    info
                )
            );

            const buttons = createElement('div', { class: 'jitm-banner__buttons_container' });

            if (envelope.activate_module) {
                buttons.append(
                    createElement(
                        'div',
                        { class: 'jitm-banner__action', id: 'jitm-banner__activate' },
                        createElement(
                            'a',
                            {
                                href: '#',
                                'data-module': envelope.activate_module,
                                'data-settings_link': envelope.module_settings_link || null,
                                type: 'button',
                                class: 'jitm-button is-compact is-primary',
                                'data-jptracks-name': 'nudge_click',
                                'data-jptracks-prop': 'jitm-' + envelope.id + '-activate_module',
                                'data-jitm-path': envelope.message_path,
                            },
                            sanitizeMarkup(window.jitm_config.activate_module_text)
                        )
                    )
                );
                if (envelope.module_settings_link) {
                    buttons.append(
                        createElement(
                            'div',
                            {
                                class: 'jitm-banner__action',
                                id: 'jitm-banner__settings',
                                style: 'display:none;',
                            },
                            createElement(
                                'a',
                                {
                                    href: safeUrl(envelope.module_settings_link),
                                    type: 'button',
                                    class: 'jitm-button is-compact is-primary',
                                    'data-jptracks-name': 'nudge_click',
                                    'data-jptracks-prop': 'jitm-' + envelope.id + '-settings_link',
                                },
                                sanitizeMarkup(window.jitm_config.settings_module_text)
                            )
                        )
                    );
                }
            }
            if (envelope.CTA.message) {
                let ctaClasses = 'jitm-button is-compact';
                if (envelope.CTA.primary && null === envelope.activate_module) {
                    ctaClasses += ' is-primary';
                } else {
                    ctaClasses += ' is-secondary';
                }

                const ajaxAction = envelope.CTA.ajax_action;
                const externalLink = envelope.CTA.newWindow && !ajaxAction;
                const ctaLink = createElement(
                    'a',
                    {
                        href: safeUrl(
                            envelope.CTA.hasOwnProperty('link') && envelope.CTA.link.length
                                ? envelope.CTA.link
                                : envelope.url
                        ),
                        target: externalLink ? '_blank' : '_self',
                        rel: 'noopener noreferrer',
                        'data-module': envelope.feature_class,
                        type: 'button',
                        class: ctaClasses,
                        'data-jptracks-name': 'nudge_click',
                        'data-jptracks-prop': 'jitm-' + envelope.id,
                        'data-jitm-path': envelope.message_path,
                        'data-ajax-action': ajaxAction || null,
                    },
                    sanitizeMarkup(envelope.CTA.message),
                    externalLink ? externalLinkIcon.cloneNode(true) : ''
                );
                ctaLink.setAttribute('title', ctaLink.textContent.trim());
                buttons.append(createElement('div', { class: 'jitm-banner__action' }, ctaLink));
            }

            card.append(buttons);

            if (envelope.is_dismissible) {
                card.append(
                    createElement('a', {
                        href: '#',
                        'data-module': envelope.feature_class,
                        class: 'jitm-banner__dismiss',
                    })
                );
            }

            return card;
        },
    };

    // Calls back with #jp-admin-notices once it mounts, or with null after the timeout.
    const waitForAdminNotices = function(findAdminNotices, callback) {
        const observer = new MutationObserver(function() {
            const adminNotices = findAdminNotices();
            if (adminNotices) {
                observer.disconnect();
                clearTimeout(timeout);
                callback(adminNotices);
            }
        });
        const timeout = setTimeout(function() {
            observer.disconnect();
            callback(null);
        }, 30000);

        observer.observe(document.body, { childList: true, subtree: true });
    };

    // `app` is the admin shell app the card is for, when the shell switched to it.
    const setJITMContent = function(el, response, redirect, app) {
        let template = response.template;

        // if we don't have a template for this version, just use the default template
        if (!template || !templates[template]) {
            template = 'default';
        }

        response.url = response.url + '&redirect=' + encodeURIComponent(redirect);

        const templateEl = templates[template](response);

        // Add dismiss event handler
        const dismissButton = templateEl.querySelector('.jitm-banner__dismiss');
        if (dismissButton) {
            dismissButton.addEventListener('click', function(e) {
                e.preventDefault();
                templateEl.style.display = 'none';

                apiFetch({
                    path: jitmEndpointUrl,
                    method: 'POST',
                    data: {
                        id: response.id,
                        feature_class: response.feature_class,
                    },
                }).catch(function() {
                    // The banner is already hidden locally, so a failed dismissal
                    // is not worth surfacing to the user.
                });
            });
        }

        const placeCard = function(adminNotices) {
            if (!adminNotices && app) {
                // The placeholder belongs to the page the shell loaded, not to the app on screen.
                return;
            }
            if (adminNotices) {
                // Add to Jetpack notices within the Jetpack settings app

                // If we already have a message, replace it
                const existingCard = adminNotices.querySelector('.jitm-card');
                if (existingCard) {
                    existingCard.replaceWith(templateEl);
                } else {
                    // No existing JITM? Add ours to the top of the Jetpack admin notices
                    adminNotices.prepend(templateEl);
                }
            } else {
                // Replace placeholder div on other pages
                el.replaceWith(templateEl);
            }
        };

        // Each shell app can render its own container, so look only in the one on screen.
        const findAdminNotices = function() {
            return app
                ? app.querySelector('#jp-admin-notices')
                : document.getElementById('jp-admin-notices');
        };
        const adminNotices = findAdminNotices();
        if (adminNotices || (!app && el.getClientRects().length)) {
            placeCard(adminNotices);
        } else {
            // A hidden placeholder means the page's app renders the notices container later, as
            // wp-build dashboards do; the placeholder's own spot would keep the card hidden.
            waitForAdminNotices(findAdminNotices, placeCard);
        }

        // Handle Module activation button if it exists
        const activateButton = templateEl.querySelector('#jitm-banner__activate a');
        if (activateButton) {
            activateButton.addEventListener('click', function(e) {
                e.preventDefault();

                // Do not allow any requests if the button is disabled
                if (activateButton.hasAttribute('disabled')) {
                    return false;
                }

                // Make request to activate module
                fetch(
                    window.jitm_config.api_root +
                    'jetpack/v4/module/' +
                    encodeURIComponent(activateButton.dataset.module) +
                    '/active',
                    {
                        method: 'POST',
                        headers: {
                            'X-WP-Nonce': el.dataset.nonce,
                            'Content-Type': 'application/json',
                        },
                        credentials: 'same-origin'
                    }
                ).then(response => {
                    if (response.ok) {
                        // Display the link to settings and hide the activate link
                        activateButton.textContent = window.jitm_config.activated_module_text;
                        activateButton.setAttribute('disabled', true);

                        if (activateButton.dataset.settings_link) {
                            const settingsEl = templateEl.querySelector('.jitm-banner__buttons_container > #jitm-banner__settings');
                            const activateEl = templateEl.querySelector('.jitm-banner__buttons_container > #jitm-banner__activate');

                            if (settingsEl) settingsEl.style.display = 'block';
                            if (activateEl) activateEl.style.display = 'none';
                            return;
                        }

                        // Hide the JITM after 2 seconds
                        setTimeout(function() {
                            templateEl.style.transition = 'opacity 0.5s';
                            templateEl.style.opacity = '0';
                            setTimeout(() => {
                                templateEl.style.display = 'none';
                            }, 500);
                        }, 2000);
                    }
                });
            });
        }

        // Handle CTA ajax actions
        const ajaxButtons = templateEl.querySelectorAll('.jitm-button[data-ajax-action]');
        ajaxButtons.forEach(button => {
            button.addEventListener('click', function(e) {
                e.preventDefault();
                button.setAttribute('disabled', true);

                const formData = new FormData();
                formData.append('action', button.dataset.ajaxAction);
                formData.append('_nonce', el.dataset.ajaxNonce);

                fetch(window.ajaxurl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: formData
                })
                .then(response => {
                    if (response.ok) {
                        templateEl.style.transition = 'opacity 0.5s';
                        templateEl.style.opacity = '0';
                        setTimeout(() => {
                            templateEl.style.display = 'none';
                        }, 500);
                    } else {
                        button.removeAttribute('disabled');
                    }
                })
                .catch(() => {
                    button.removeAttribute('disabled');
                });
                return false;
            });
        });

        // Handle tracking for JITM CTA buttons
        const trackButtons = templateEl.querySelectorAll('.jitm-button');
        trackButtons.forEach(button => {
            button.addEventListener('click', function() {
                const eventName = button.getAttribute('data-jptracks-name');
                if (!eventName) {
                    return;
                }

                const jitmName = button.getAttribute('data-jptracks-prop') || false;
                const messagePath = button.getAttribute('data-jitm-path') || false;
                const eventProp = {
                    clicked: jitmName,
                    jitm_message_path: messagePath,
                };

                if (window.jpTracksAJAX) {
                    window.jpTracksAJAX.record_ajax_event(eventName, 'click', eventProp);
                }
            });
        });
    };

    // My Jetpack keeps its route in the boot router's `?p=`; copies from before keep it in the hash.
    const getMyJetpackRoute = function() {
        const route = new URLSearchParams(location.search).get('p');
        return route ? '#' + route : location.hash;
    };
    let myJetpackRoute = getMyJetpackRoute();

    // Only the latest fetch places a card: an earlier one may be for a page no longer shown.
    let fetches = 0;

    // Kept from the page load: a card placed in a placeholder's spot replaces it.
    const placeholders = Array.from(document.querySelectorAll('.jetpack-jitm-message'));

    // The page the admin shell switched to, which JITMs are for in place of the page that was loaded.
    let shown = null;

    const reFetch = function() {
        const thisFetch = ++fetches;
        myJetpackRoute = getMyJetpackRoute();

        placeholders.forEach(function(el) {
            let message_path = el.dataset.messagePath;
            let query = el.dataset.query;
            let redirect = el.dataset.redirect;
            let hash = location.hash;

            if (shown) {
                // As the page's own load would print them: wp:<screen>:<hook>, its query and its URI.
                const url = new URL(location.href);
                message_path = message_path.replace(/^wp:[^:]*:/, 'wp:jetpack_page_' + shown.page + ':');
                query = encodeURIComponent(
                    Array.from(url.searchParams, function(param) {
                        return encodeURIComponent(param[0]) + '=' + encodeURIComponent(param[1]);
                    }).join(',')
                );
                redirect = encodeURIComponent(url.pathname + url.search);
            }

            hash = hash.replace(/#\//, '_');

            // We always include the route if this is My Jetpack page
            if (message_path.includes('jetpack_page_my-jetpack')) {
                message_path = message_path.replace(
                    'jetpack_page_my-jetpack',
                    'jetpack_page_my-jetpack' + myJetpackRoute.replace(/#\//, '_')
                );
            } else if (message_path.includes('jetpack_page_jetpack-settings:')) {
                // wpcom's Settings rules still name the old page=jetpack screen.
                message_path = message_path.replace(
                    'jetpack_page_jetpack-settings:',
                    'toplevel_page_jetpack' + (hash || '_settings') + ':'
                );
            } else if ('_dashboard' !== hash) {
                message_path = message_path.replace(
                    'toplevel_page_jetpack',
                    'toplevel_page_jetpack' + hash
                );
            }

            const full_jp_logo_exists = document.querySelector('.jetpack-logo__masthead') ? true : false;

            fetchJitms({
                message_path,
                query,
                full_jp_logo_exists,
            })
                .then(function(messages) {
                    const message = messages?.[0];
                    if (thisFetch === fetches && message?.content) {
                        setJITMContent(el, message, redirect, shown?.app);
                    }
                })
                .catch(function() {
                    // JITMs are non-essential. Swallow the failure rather than
                    // leaving an unhandled rejection in the console.
                });
        });
    };

    reFetch();

    const refreshCard = function() {
        const jitm_card = document.querySelector('.jitm-card');
        if (jitm_card) {
            jitm_card.remove();
        }
        reFetch();
    };

    // The admin shell shows another dashboard without a page load, so the card on screen is for the last one.
    window.addEventListener('jetpack-admin-shell:page-shown', function(e) {
        const { page, previous } = e.detail ?? {};
        if (!previous) {
            return;
        }
        const app = document.querySelector('[data-shell-page="' + CSS.escape(page) + '"]');
        shown = app ? { page, app } : null;
        document.querySelectorAll('.jitm-card').forEach(function(card) {
            card.remove();
        });
        // Pages that keep JITMs off have nowhere to show one.
        if (app && app.querySelector('#jp-admin-notices, .jp-jitm-slot')) {
            reFetch();
        } else {
            ++fetches;
        }
    });

    // Back and forward on the boot router fire no hashchange; like the hash router's pushes, its pushes refresh nothing.
    window.navigation?.addEventListener('currententrychange', function(e) {
        const params = new URLSearchParams(location.search);
        if (
            e.navigationType === 'traverse' &&
            params.get('page') === 'my-jetpack' &&
            params.has('p') &&
            getMyJetpackRoute() !== myJetpackRoute
        ) {
            refreshCard();
        }
    });

    window.addEventListener('hashchange', function(e) {
        const newURL = e.newURL;
        const params = new URL(newURL).searchParams;

        // On the boot router My Jetpack's hash holds no route.
        if (params.get('page') === 'my-jetpack' && params.has('p')) {
            return;
        }

        const isJetpackPage = [
            'jetpack',
            'my-jetpack',
            'jetpack-backup',
            'jetpack-boost',
            'jetpack-protect',
            'jetpack-search',
            'jetpack-social',
            'jetpack-videopress',
        ].some(str => newURL.includes(`admin.php?page=${str}`));

        if (isJetpackPage) {
            refreshCard();
        }
    });
});
