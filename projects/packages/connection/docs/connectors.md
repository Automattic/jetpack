# Connectors screen card

WordPress 7.0 introduces a core **Connectors** screen (`wp-admin/options-connectors.php`) where sites manage their connections to external cloud services. The Connection package registers a Jetpack card on that screen so users can view and manage their WordPress.com connection from a single, native location.

The relevant class is `Automattic\Jetpack\Connection\Jetpack_Connector`.

> **Requirements:** The Connectors registry (`wp_connectors_init` / `WP_Connector_Registry`) ships with WordPress 7.0+. On older versions the registration hook never fires and the script module is never enqueued, so everything below is a safe no-op. The card also works with the Connectors screen provided by the Gutenberg plugin.

## How it works

`Jetpack_Connector::init()` is called automatically when you configure the connection package (it runs from `Manager::configure()`), so no extra setup is required in your plugin. Initialization wires up three things:

1. **Connector registration** — on `wp_connectors_init`, registers a `wordpress_com` connector (a `cloud_service` type with `authentication.method = none`) in the core registry.
2. **Script module** — on the Connectors admin screen, enqueues the `@automattic/jetpack-connection-connectors` script module (and its stylesheet), which provides a custom render function for the card. The module is built by webpack into `dist/connectors/`, and its `connectors-card.asset.php` lists the script modules (`module_dependencies`) and classic scripts (`dependencies`) it imports; the classic scripts are enqueued beside it. If either built file is missing, the card is skipped. The Tracks script (`jp-tracks`, w.js) is enqueued too when tracking is allowed (`Tracking::should_enable_tracking()`, as on My Jetpack), so the shared components' events are recorded. It sets `window.jpTracksContext.blog_id` beside it, so every event on the screen carries `blog_id`. The card identifies the viewer to Tracks by their WordPress.com account (`initializeTracksIdentity()`), so dialogs that don't do it themselves still attribute their events.
3. **Auth error capture** — on `jetpack_client_authorize_error`, stores the error so it can be surfaced in the card after an authorization attempt.

## What the card shows

Depending on connection state, the card surfaces:

- **Connection / registration status** — whether the site is registered (has a blog token) and connected (registered _and_ has a connected owner), and whether it is in offline mode.
- **Site details** — blog ID, site URL, and home URL once registered.
- **Your account** — the viewer's WordPress.com name, login, email, and avatar, and whether they own the connection. Still shown when the owner's token is broken.
- **Connection owner** — name and avatar, linked to their profile when the viewer can edit that user. When the owner's token is missing or malformed, the store's owner of record is still named (viewers with `jetpack_connect` only), and the card prompts them to reconnect, while the notice tells other admins what they can do.
- **Connected plugins** — the plugins currently sharing the connection.
- **SSO status** — when the Jetpack plugin is connected.
- **Safe Mode / Identity Crisis** — when the site is in Safe Mode, the status badge swaps to "Safe Mode" and the card renders the resolution options (migrate / start fresh / stay in safe mode). With the `connection-idc-screen` flag on, it renders the shared `IdentityCrisis` screen instead, with the card's own **Disconnect site** button, and the Safe Mode details below don't apply. The screen then records the connection package's [Safe Mode events](../../../js-packages/connection/README.md#safe-mode-events) in place of the `jetpack_idc_*` events below, apart from `jetpack_idc_disconnect_site`, which the card still sends. **Close** hides that screen without unmounting it, so an action still running, and the admin's answers, carry over to the next **Resolve**. After that screen's address update succeeds, **Close** (or **Resolve**, if the card was closed before the update finished) reloads the page, because only a reload shows that Safe Mode has ended. **Close** also drops `connector` from the address first, so the card stays closed.
- **Hosting context** — `isWoaSite` and `isVipSite` flags.
- **Auth errors** — any error captured from the last authorization attempt.
- **Connection errors** — the shared connection error notice (`ConnectionErrorView`, fed by the card's own `useConnectionErrorNotice()` call) at the top of the expanded details, with an error or warning status badge. Hidden in offline mode. While the notice shows, the connect prompt is hidden for every viewer, as in My Jetpack: connecting fails while the site connection is broken, and while the owner's token is broken (which leaves the owner unlinked too) connecting can move the owner's slot, which the notice explains first. The notice decides who acts: it offers a connected admin the reconnect, or is informational only for them when ownership is locked, and it offers an unconnected admin Connect your account. Its CTA returns to the Connectors page (`connectorsUrl`) rather than My Jetpack.

Connect and disconnect actions performed from the card go through the package's existing connection REST endpoints. Connecting and disconnecting are disabled while the site is in offline mode.

A link to the Connectors page with `connector=wordpress_com` in its query string, as My Jetpack's **Manage connection** sends, opens the card with its details already expanded: the Safe Mode options while in Safe Mode. Opening it that way sends no `details_open` event.

**Disconnect site** opens the package's shared `DisconnectDialog`, the same one My Jetpack shows: it lists the connected plugins and links to help. The card leaves out the dialog's disconnect survey by not passing `connectedSiteId`. Its Tracks events carry `context: connectors`. The Safe Mode panel's disconnect keeps its own confirmation, which explains that only this site's stale connection is cleared.

## Where the card's data comes from

The card reads connection state from the `jetpack-connection` store, which `Initial_State` fills, so it shows the same facts as the package's own components on the screen (the transfer and protected-owner dialogs):

| Card shows                | Store source                                                                                                                                                                                                                                                                              |
| ------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Registered / connected    | `getConnectionStatus()` — `isRegistered`, `hasConnectedOwner`                                                                                                                                                                                                                             |
| Safe Mode                 | `getConnectionStatus()` — `isInSafeMode`                                                                                                                                                                                                                                                  |
| Offline mode              | `getIsOfflineMode()`                                                                                                                                                                                                                                                                      |
| Blog ID, first connection | `getBlogId()`, with `isRegistered`                                                                                                                                                                                                                                                        |
| Your account              | `getUserConnectionData().currentUser`, with `isUserConnected` from the status. Its local `displayName` and `email` fill in when the WordPress.com lookup fails                                                                                                                            |
| Connection owner          | `getConnectionOwner()` — only for users with `jetpack_connect`. It comes from the `master_user` option, so the card shows it, and your account, only while the owner's token works (`hasConnectedOwner`). Other viewers get the name alone from `getUserConnectionData().connectionOwner` |
| Connected plugins         | `getConnectedPlugins()`                                                                                                                                                                                                                                                                   |
| Connect prompt            | `getCanTakeOwnerSlot()` — so the owner slot is only offered when connecting would take it                                                                                                                                                                                                 |

Everything else is card-only and comes from `Jetpack_Connector::get_connector_data()` through the `script_module_data_@automattic/jetpack-connection-connectors` filter. Some of it stays there because the store has no equivalent:

- `connectionOwnerEditUrl` — the owner's profile URL, or null when the viewer may not open it (no `jetpack_connect` outside offline mode, or no `edit_user`, as for multisite site admins).
- `pluginLogos` — logo URLs by plugin slug, which third parties add through the `jetpack_connection_plugin_logos` filter. Left out in Safe Mode, when the card lists no plugins; the store carries them then, as `identityCrisis.pluginLogos`, for the shared Safe Mode screen.
- `apiRoot` / `apiNonce` — the store drops these from its initial state and has no selector for them.

The rest — site and home URLs, SSO status, Safe Mode details, protected-owner state, hosting flags, auth errors, the connector's name, description, and logo, the redirect path, and the connected users link — is specific to the card. Card-only data is not added to `Initial_State`, which every consumer of the connection package receives.

Actions that change only store data update the card in place, such as a non-owner disconnecting their own account. Actions that also change card-only data reload the page.

## Tracking

For overlap between browser and server-side registration failure counts, see [Tracking connection events](../../../js-packages/connection/README.md#tracking-connection-events).

Every card event carries `context: 'connectors'` and `viewer_connection_type`: `owner` (connection owner), `user` (connected, not the owner) or `site_only` (the viewer's own account isn't connected, including an owner whose token is missing). Events are skipped in offline mode, where the card's actions are disabled. The card cannot bundle `@automattic/jetpack-analytics`, so it records through `trackConnectionEvent()` from the shared `jetpack-connection` script and does nothing when an older bundle lacks it.

| Event | Fired when | Extra properties |
| --- | --- | --- |
| `jetpack_connection_card_view` | The card renders, once per page load. | |
| `jetpack_connection_card_action_click` | A link or button on the card is clicked, before any dialog opens. | `action`: `connect_register` or `connect_authorize` (Connect or Connect account, depending on whether the site is registered), `disconnect_site`, `disconnect_account`, `transfer_ownership`, `connected_users` (best-effort: the link navigates away, which can drop the event), `details_open` (the card is expanded, via Details or Resolve), `details_modal`, `confirm_protected_owner`, `release_protected_owner`, or `safe_mode_disconnect_site` (Disconnect site in Safe Mode). |
| `jetpack_connection_registration_error` | Connect fails to register the site, or Connect account fails to hand off to WordPress.com for authorization. | `error_code`: the REST error code, else the error's name, else `unknown` |
| `jetpack_idc_migrate`, `jetpack_idc_start_fresh`, `jetpack_idc_confirm_safe_mode` | A Safe Mode resolution is clicked. Names shared with the standard Identity Crisis screen, so split by `context`. Like that screen, also bumps the `jetpack-idc` MC stat (`migrate`, `start-fresh`, `confirm-safe-mode`), but only when the site allows tracking (`idc.bumpStats`). | `platform`: `woa`, `vip`, `newspack` or `self-hosted`, as on the Identity Crisis screen |
| `jetpack_idc_disconnect_site` | The Safe Mode panel's disconnect is confirmed, after its `safe_mode_disconnect_site` click (before the request). With the flag on, once the disconnect dialog has disconnected the site and is left, through `trackIdentityCrisisEvent()`, so it carries the Safe Mode events' properties instead; closing the tab first drops it. For exact counts with the flag on, use the dialog's `jetpack_disconnect_dialog_click_disconnect` for attempts and `jetpack_disconnect_dialog_step` with `step: disconnect_confirm` for successes. | `platform`; `use_beacon` with the flag on |

The shared dialogs track by default, with the `context` their host passes (`trackingContext`, or `context` for the disconnect dialogs) and `null` when it passes none, plus `placement` when the host renders them in more than one place on a page (My Jetpack's `header` and `connection_card`). The shared header reports the page hosting it as `context`, e.g. `boost` on Boost's dashboard. They send no `viewer_connection_type`:

| Event | Fired when | Extra properties |
| --- | --- | --- |
| `jetpack_connection_owner_transfer_click` | The transfer link in the owner's disconnect dialog is clicked. | `location`: `owner_disconnect_dialog` |
| `jetpack_connection_owner_transfer_attempt`, `_success`, `_error` | An ownership transfer is submitted, accepted or refused. | `reason` on `_error`: the REST refusal code, `unknown` or `candidates_load_failed` |
| `jetpack_connection_protected_owner_confirm`, `_release` | The confirm or release button is clicked. | |

Not tracked: other buttons inside the shared dialogs, such as "Stay connected". Already tracked by the shared components, with the same context: the disconnect dialogs, and the connection error notice's reconnect and link clicks.

## Customization

Consumers can adjust the card-only payload by hooking the `script_module_data_@automattic/jetpack-connection-connectors` filter.

The Safe Mode / Identity Crisis data mirrors what `\Automattic\Jetpack\IdentityCrisis\UI::get_initial_state_data()` provides, and is only added when the `Identity_Crisis` class is available and the site is actually in Safe Mode.
