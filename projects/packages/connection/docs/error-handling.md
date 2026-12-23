# Error Handling

The Connection package detects, stores, and surfaces connection (authentication/signature) errors. `Automattic\Jetpack\Connection\Error_Handler` is the central class: it captures errors for requests in both directions, keeps them in the database, and drives the admin notices and dashboard messages that prompt users to fix a broken connection.

This document describes how errors are captured, classified, stored, displayed, and cleared, and how plugins can customize the experience.

## How errors are captured

### Incoming requests (WordPress.com → site)

When WordPress.com makes a signed request to the site and signature verification fails in `Manager::verify_xml_rpc_signature()`, the resulting error is reported to `Error_Handler::report_error()`. This covers both transports: XML-RPC requests, and signed REST requests, which `REST_Authentication` funnels into the same verification path.

Because anyone can send an unauthenticated request that fails verification, an incoming error cannot be trusted at face value. It goes through a verification round-trip:

1. The error is stored in the database as **unverified**.
2. The error details are encrypted and sent to WordPress.com.
3. WordPress.com checks that the token in the error actually belongs to this site and, if so, calls back the site's `jetpack/v4/verify_xmlrpc_error` REST endpoint with the error's nonce.
4. The site moves the matching error to the **verified** list. Only verified errors are eligible for display and error-recovery workflows.

### Outgoing requests (site → WordPress.com)

Every signed request made through `Client::remote_request()` has its response checked by `Error_Handler::check_api_response_for_errors()`. When a non-200 response carries a known error code — in either the legacy v1 JSON-API envelope (`{"error": ...}`) or the WP-API v2 envelope (`{"code": ...}`) — the error is stored directly as **verified**. No WordPress.com round-trip is needed: the error arrived in a response to a request this site itself initiated and signed, so the failed response is its own evidence.

A request that could not be signed at all never gets a response, so `Client::remote_request()` passes the signing failure to `check_signed_request_for_errors()` instead.

Note: XML-RPC faults arrive as HTTP 200 responses with an XML body. It's response is now checked by `check_xmlrpc_fault_for_errors`, which recovers the code/message pair from the fault string.

### Connection-state errors

Some errors describe a broken connection state that a successful outgoing request cannot disprove, rather than an individual failed request. These are stored with `error_type` set to `local_state` and are reported with `report_error()` skipping the WordPress.com round-trip, because the error is self-evidencing:

* `invalid_connection_owner` — reported by `Manager::get_connection_owner()` when the connection owner cannot be resolved (missing owner token, or the owner's WP user was deleted). The evidence is the site's own database.
* `connection_owner_not_admin` — reported by the same method when the connection owner resolves but no longer has the administrator capability. Their token still works, so it is not a broken owner. When the owner is demoted, `Manager::maybe_transfer_owner_to_another_admin()` hands the connection to another connected administrator unless ownership is locked or the site is on VIP; the error remains when the connection stays with them.
* `xmlrpc_request_blocked` — reported by the connection health tests (`Connection_Health_Tests::evaluate_wpcom_connection_result()`) when WordPress.com reports that its request to the site was rejected (firewall, WAF, or server rule blocking `xmlrpc.php`). The evidence is WordPress.com's response to a signed request this site initiated. This error is invisible to both request flows above — the failing incoming requests never arrive, and outgoing requests keep succeeding — which is exactly why the health test reports it explicitly.
* `wpcom_ssl_verification_failed` — reported by the same health-test path when WordPress.com reports that it could not verify the site's SSL certificate while connecting to it (expired or self-signed certificate, or an incomplete chain — its probe dies with e.g. `cURL error 60`). Like the blocked error, it is invisible to both request flows: the failing incoming requests die in the TLS handshake before PHP runs, and outgoing requests keep succeeding — WordPress.com's response to the signed test-connection request is the only evidence.
* `outbound_wpcom_ssl_verification_failed` — the opposite direction, reported by `Connection_Health_Tests::test__wpcom_connection_test()` when the site's own signed request dies because the site could not verify WordPress.com's SSL certificate (`cURL error 60` or `77`). No request reaches WordPress.com, so nothing reports it from a reply; the transport error on the site is the evidence.
* `xmlrpc_response_invalid` — reported by `evaluate_wpcom_connection_result()`, like the blocked error, when WordPress.com reports that the site answered its request with HTTP 200 but a body that is empty or not XML-RPC (a security plugin, firewall or server rule that stops `xmlrpc.php`, a maintenance or coming-soon page, a cache, or PHP output printed before Jetpack's response). Reconnecting gets the same answer, and the site cannot see the failure itself, so WordPress.com's response is the only evidence.

## Error classification

Each stored error carries two orthogonal classification fields:

| Field | Values | Meaning |
|---|---|---|
| `error_type` | `xmlrpc`, `rest`, `local_state`, `''` | The transport of the failed request; `local_state` marks connection-state errors that a successful outgoing request cannot disprove (stored as `connection` by package versions ≤ 8.8); `''` appears on entries stored by older package versions. |
| `error_direction` | `incoming`, `outgoing`, `''` | Whether the failed request was made to the site or by the site; `''` appears on legacy entries and `local_state`-type errors, which have no direction — the error factory discards any direction passed for them. |

## Supported error codes

Only a fixed list of error codes is handled: the `Error_Handler::$known_errors` allowlist, defined in [`src/class-error-handler.php`](../src/class-error-handler.php). Any error reported with a code outside this list is silently discarded — no log, no storage. The known codes fall into five groups, and each individual code is documented inline where the list is defined:

* **Incoming request token problems** — the request's own token is malformed or references an unknown user (`malformed_user_id`, `unknown_user`).
* **Incoming and outgoing token problems** — `malformed_token`, the one code reported on both sides: `Manager::internal_verify_xml_rpc_signature()` reports it for an incoming request whose token is empty/garbled or version-mismatched, and `Client::build_signed_request()` reports the same code when the local token has no secret half before it can sign an outgoing request. The two are distinguished by `error_direction` (`incoming` vs `outgoing`), not by code.
* **Locally stored token problems** — the token stored on this site is missing or corrupt (e.g. `no_user_tokens`, `token_malformed`, `no_valid_blog_token`).
* **Signature problems** — signing or signature verification failed, either for an incoming request or reported by WordPress.com for an outgoing one (e.g. `invalid_token`, `signature_mismatch`, `invalid_nonce`).
* **Connection state problems** — the connection state is broken in a way requests can't disprove (`invalid_connection_owner`, `connection_owner_not_admin`, `xmlrpc_request_blocked`, `wpcom_ssl_verification_failed`, `outbound_wpcom_ssl_verification_failed`, `xmlrpc_response_invalid`).

If WordPress.com starts returning a new error code, it will be invisible to this system until the code is added to the allowlist. When debugging missing errors, check the response body against this list first (see [Debugging](#debugging)).

## The standard error structure

All reporters build their `WP_Error` objects through the `Error_Handler::build_connection_wp_error()` / `build_connection_error_data()` factory, which defines the standard data shape: a `signature_details` array that always contains a `token` key (empty string when the error is not tied to a specific token), plus validated `error_type` and `error_direction` values. Errors that don't follow this shape are silently discarded by the storage layer, so use the factory rather than assembling the data by hand.

If you are reporting an error yourself, note the security contract of `report_error()`'s `$skip_wpcom_verification` parameter: verified errors trigger user-facing workflows, so only skip the WordPress.com round-trip when the error is self-evidencing (an outgoing response, or local connection state) — never for an error derived from an incoming request.

## Storage

Errors are stored in two options:

* `jetpack_connection_xmlrpc_errors` — unverified errors.
* `jetpack_connection_xmlrpc_verified_errors` — verified errors.

Both names contain "xmlrpc" because they predate REST support; they are intentionally kept as-is to avoid a data migration, and store errors of every type and direction.

Within each option, errors are keyed by error code, then by user ID:

```
[
  'invalid_token' => [
    '123' => [
      'error_code'      => 'invalid_token',
      'user_id'         => '123',
      'error_message'   => 'The token is invalid',
      'error_data'      => [ ... signature details ... ],
      'timestamp'       => 1234567890,
      'nonce'           => 'abc123def',
      'error_type'      => 'xmlrpc',
      'error_direction' => 'incoming',
    ],
  ],
]
```

The user ID identifies the credential that failed:

* `0` — the blog token.
* A positive integer — that user's token.
* `'invalid'` — the token could not be attributed to anyone (empty, truncated, or garbled). Unattributable errors are skipped by the display pipeline, since no viewer can act on them.

Storage limits and hygiene:

* At most 5 user IDs are kept per error code; the oldest is evicted when a sixth arrives.
* Errors expire 24 hours after being stored (checked on read).
* A reporting gate only processes each error code once per hour, protecting both the site and WordPress.com from error storms. The gate is keyed by error code **and direction**: an outgoing error of a given code is verified locally and reported immediately, and that must not block an incoming error of the same code from independently clearing its own hourly gate to reach the WordPress.com verification round-trip (see [Incoming requests](#incoming-requests-wordpresscom--site)) — and vice versa. Deleting errors reopens the gate: `delete_error_by_code()` for its code, and `delete_all_errors()` for `invalid_connection_owner` and `connection_owner_not_admin`, which `Manager::get_connection_owner()` records whenever the owner is looked up. The `jetpack_connection_bypass_error_reporting_gate` filter can disable the gate (useful in tests).
* Only [supported error codes](#supported-error-codes) are stored — anything else is silently discarded.

## Displaying errors

Verified, displayable errors reach the front end through two channels, built from the same `get_displayable_errors()` data:

* **A generic wp-admin notice**, rendered by `handle_verified_errors()` on `admin_init`. This is a PHP-only fallback: plain text as well as a single action link for some codes (see [Display configuration](#display-configuration) below). It has no knowledge of React, and nothing to do with the JS consumers described next.
* **`connectionErrors` in the React initial state**, populated by `Initial_State::get_data()` (`Automattic\Jetpack\Connection\Initial_State`) from the same `get_displayable_errors()` call but via `jetpack_react_dashboard_error()`, and printed to the page as `window.JP_CONNECTION_INITIAL_STATE.connectionErrors` (or merged into a consuming plugin's own `JetpackScriptData.connection.connectionErrors` via `set_connection_script_data()`). This is the channel every React-based consumer reads from.

Only a subset of error codes is user-displayable (see `get_error_display_configs()`), and each displayable error is classified by audience — `site` (blog token), `owner` (the connection owner's token), or `user` (a non-owner user's token, which only that user is ever shown — see the [viewer capability gate](#viewer-capability-gate)) — so consumers can render viewer-appropriate copy, and by the [viewer capability gate](#viewer-capability-gate) below.

### React/JS consumers: `@automattic/jetpack-connection`

Do not re-derive connection-error copy or CTAs from `connectionErrors` by hand. The `@automattic/jetpack-connection` js-package (`projects/js-packages/connection`) is the single source of truth for turning that raw store data into something renderable, and is used across plugins including Jetpack, My Jetpack, Protect, Backup, Search, Publicize, Activity Log, and VideoPress:

* `useConnectionErrorNotice()` (`projects/js-packages/connection/hooks/use-connection-error-notice`) reads `connectionErrors` from the connection store, picks the effective error to show a given viewer (preferring an error with a message and an actionable, non-`'none'` action that isn't another user's to fix — see `isOtherUsersConnectionError`), and resolves it into ready-to-render `actions` via `resolveConnectionErrorActions()`. It also exposes `restoreConnection`/`isRestoringConnection` for the reconnect CTA, `connectionOwner`/`isCurrentUserConnectionOwner`, `currentUserId` for viewer-scoping, and a `severity` (`'error'` or `'warning'`) rating the errors for the viewer: `warning` when every error is the connection owner's and the viewer is not the owner, since only the owner can repair it.
* **Click tracking is built in.** The reconnect CTA and (via `trackNoticeLinkClick`/`trackSupportLinkClick`) the Site Health and support links, record one canonical Tracks event each — `CONNECTION_ERROR_NOTICE_EVENTS` in `hooks/use-connection-error-notice/tracking.ts` — with a `{ context, error_code, audience }` payload. A consumer that renders `<ConnectionError />` (or the notice component) gets this for free; pass a `trackingContext` (e.g. `'my-jetpack'`, `'protect'`) so its events are attributable to that surface, and a `trackingPlacement` (sent as `placement`) when the same page shows the notice in more than one place. Consumers that supply a `trackingCallback` route the events through their own analytics; everyone else records straight to Tracks (so the host must load `jp-tracks` on that screen).
* **Where reconnecting returns.** When the user's own account has to be reauthorized, the reconnect CTA sends them to WordPress.com and back to My Jetpack. A surface outside My Jetpack passes `reconnectRedirectUrl` (and `reconnectFrom`) so the user comes back to it instead.
* `<ConnectionError />` is a thin wrapper around the hook that renders `<ConnectionErrorNotice />` directly, for consumers that don't need the hook's raw data. It passes the hook's `severity` through, so the notice's intent matches the rating. A consumer that already calls the hook (e.g. to read `severity` for a badge) renders `<ConnectionErrorView notice={ result } />` instead, so the hook runs once; `<ConnectionError />` is the hook plus that view.

### Display configuration

`get_error_display_configs()` is the whitelist consulted by `get_displayable_errors()`: every code in `$known_errors` has an entry, either `false` (not shown to users — e.g. `malformed_user_id`, or `no_user_tokens`, which just means the user never connected) or an array of display configuration, kept even when empty (`array()` for a plain "please reconnect" default). A raw verified error whose code maps to `false`, or isn't in the table at all, is never surfaced. Comments on each entry record the display decision only — what the code *means* is documented once, on `$known_errors` itself.

Recognized config keys, all optional:

* `message_callback` — a callable that receives the stored error array and returns the displayable message, in place of the generic "please reconnect" copy.
* `default_admin_notice` — opts the code into the plain wp-admin notice by default (see [Enabling the error message](#enabling-the-error-message)); leave unset unless the error needs that broader, non-React reach.
* `notice_link` — a presentational `label`/`url` link appended to that same default admin notice.
* `support_link` — flags `error_data['support_link']` on the displayable error, for a code where reconnecting isn't reliably the fix and the viewer needs another way out.
* `survives_owner_promotion` — exempts the code from the [owner-promotion reduction](#owner-promotion-reduction). Reserve it for a code that isn't a token problem and so isn't waiting on the owner's reconnect to become actionable.
* `blocks_relink` — makes a code that sets `survives_owner_promotion` still count as a broken site connection (see [Viewer capability gate](#viewer-capability-gate)) when deciding whether a user can relink. Set it for a code that means the site's own requests to WordPress.com fail (`outbound_wpcom_ssl_verification_failed`), since relinking is one of them.

### Special-cased error codes

The one code with special-cased copy today is `invalid_connection_owner`, via `get_invalid_connection_owner_message()`: it distinguishes a merely-missing owner token (the original owner can just reconnect) from an owner whose WordPress user was deleted entirely (nobody can reconnect *as* them; a different admin has to become the new owner). `get_displayable_errors()` further tailors this message per viewer: the owner reading their own missing-token error gets first-person copy (the deleted-user flavor has no such case — an owner who no longer exists can't be the viewer), while a secondary admin's copy of an owner error — and its CTA — depends on whether they have a connection of their own and whether `Manager::can_take_owner_slot()` says connecting would make them the owner. That check is shared with Restore's relink and the Connectors card's connect prompt, so all three promise what `authorize()` will do. Because WordPress.com can still refuse a claim for a blog with a protected owner there, the copy says they *can* become the owner:

| Viewer | Can take the slot | Message adds | Action |
| --- | --- | --- | --- |
| Not connected | Yes | Connecting can make them the new owner | `connect_user` |
| Not connected | No | They can still connect their own account | `connect_user` |
| Connected | Yes | Reconnecting can make them the owner; the copy does not promise what else a full reconnect does | Default (reconnect) |
| Connected | No | Nothing | `'none'` |

When the owner's WordPress user was deleted, the message opens by saying so instead of asking the owner to reconnect, and drops the "instead". `connection_owner_not_admin` does the same with its own opening: the owner is no longer an administrator, which their reconnecting would not change. `Manager::is_owner_slot_unusable()` counts such an owner, so another admin can take the slot; on a locked site the recorded owner stays protected.

With a site-level error also on record, an unconnected admin gets the Connected rows instead, because connecting runs over the blog token and would fail. Codes that set `survives_owner_promotion` don't count, since those leave outbound requests working, unless they also set `blocks_relink`.

`connect_user` is a plain link: `get_displayable_errors()` adds `action_url` and `action_label`, which the JS hook and the Jetpack dashboard already render, so neither has a handler for it. It reuses the reconnect CTA's Tracks event through `tracking_event`, because `tracking.ts` only records canonical event names without a `trackingCallback`; the Jetpack dashboard's link records nothing. The link starts the user connection flow and returns to the admin page the error was built on (keeping only its `page` parameter, so a nonce or `action` is never replayed), or My Jetpack from any other request or a screen with no `page` parameter, except the core Connectors screen. It sends `jetpack-connector` from the Connectors screens and `connection_notice_owner_error` from anywhere else. `Manager::authorize()` then [claims the owner slot](authorize-user.md) when ownership is transferable, and WordPress.com's answer decides whether they become the owner. The reconnect CTA would reach the same `authorize()` call, but its label promises more than linking an account, and it can run a full reconnect if the blog token check fails. When the blog token and the viewer's own token are both healthy and the owner has a recorded error, `Manager::restore()` relinks only the viewer (`refresh_user_token()`, then `authorize()`) instead of reconnecting the site, but only when `can_take_owner_slot()` says the relink would make the viewer the owner. The other special-cased codes are `xmlrpc_request_blocked`, `wpcom_ssl_verification_failed`, `outbound_wpcom_ssl_verification_failed` and `xmlrpc_response_invalid`: reconnecting cannot fix them — the first because the reconnect would be rejected by the same firewall rule, the two SSL codes because it would run over the same broken TLS, and the last because WordPress.com would get the same non-XML-RPC body back. Their (deliberately brief) messages name the real cause and point at Site Health — the source of truth with the detailed diagnosis — which the admin notice also links to via `notice_link`. All four set `survives_owner_promotion`, since none is a token problem the owner reconnecting would fix.

### Viewer capability gate

`get_displayable_errors()` is viewer-specific: an error is dropped entirely for a viewer who lacks the capability to resolve it, rather than being shown without its call to action.

Before capabilities are consulted at all, a `user`-audience error belonging to someone other than the viewer is skipped outright — another user's broken token is invisible, not merely non-actionable. `invalid_connection_owner` is exempt, since it lands in the `user` audience by ID alone when there is no current owner to compare against.

The capability split then follows the scope of the remedy:

* `user` audience (the viewer's own broken token, excluding `invalid_connection_owner`) needs `jetpack_connect_user`, which non-admins hold once the site has a connected owner — relinking their own account is self-service.
* `site` and `owner` audiences, and `invalid_connection_owner` at any audience, need `jetpack_connect`. Their remedy is `Manager::restore()`, which for a broken blog token tears down the whole site connection and re-registers it — a `manage_options` action, and destructive for every other connected user. An unconnected admin viewing an owner error is offered `connect_user` instead (see [Special-cased error codes](#special-cased-error-codes)).

A viewer holding only `jetpack_connect_user` still gets the default reconnect CTA for their own token error. `/connection/reconnect` accepts `jetpack_connect_user`, and sends a caller without `jetpack_reconnect` to `Manager::refresh_user_token( false )` instead of `restore()`. That refreshes only their own user token: it never touches the site connection, refuses the connection owner, returns an error asking for an administrator when the blog token is unhealthy (or a retryable one when its health cannot be checked), and removes the local token only once WordPress.com confirms the unlink, so a failed unlink never leaves the user without a token.

The relink runs over the site connection, so while a displayable site-audience error is on record (other than those that set `survives_owner_promotion` without `blocks_relink`, which are inbound failures and leave the outbound relink working), that viewer's own error instead gets `action = 'none'` and a message asking an administrator to restore the site connection first. A reporter-declared action is left alone. The record can be stale, so `refresh_user_token( false )` still checks the blog token live when the CTA is used.

The gate applies only when there is a current user. Contexts with none (cron, WP-CLI, unauthenticated requests) render no UI and keep the unfiltered set. Errors injected by consumers through `jetpack_connection_get_verified_errors` run after the gate and are not subject to it; the wp-admin notice keeps its own `jetpack_connect` check for that reason.

Because the result is viewer-dependent, the in-request cache is keyed by user ID.

### Owner-promotion reduction

Beyond per-code config, `get_displayable_errors()` applies one cross-cutting reduction: `promote_owner_errors()`. While the connection owner's own connection is broken — any `owner`-audience error other than `connection_owner_not_admin`, or `invalid_connection_owner` at any audience — every other error in the set is dropped (unless its config sets `survives_owner_promotion`), because nothing else is independently actionable until the owner reconnects. This runs before the `jetpack_connection_get_verified_errors` filter, so consumer-injected errors are never dropped by it.

An error's *action* (`error_data['action']`, e.g. `'none'` to suppress the reconnect CTA — readers treat a missing action as `'reconnect'`) can come from either side: most reporters declare it at creation time (see `build_action_error_data()`), while `get_displayable_errors()` also sets it dynamically for the secondary-admin cases and the non-admin's own error while the site connection is broken, both above. It's only ever emitted when it deviates from the default, since injecting an explicit `'reconnect'` could trip consumer code paths reserved for custom actions.

### Enabling the error message

The filters and action below customize only the plain wp-admin notice from `handle_verified_errors()`; they have no effect on the `connectionErrors` React data or on the [`@automattic/jetpack-connection` consumers](#reactjs-consumers-automatticjetpack-connection) that read it — those are customized through the hook's own `actionHandlers`/`customActions` props instead.

By default, no admin notice text is shown — except for error codes whose [display config](#display-configuration) opts into a default message (currently `xmlrpc_request_blocked`, `wpcom_ssl_verification_failed`, `outbound_wpcom_ssl_verification_failed` and `xmlrpc_response_invalid`, which would otherwise be invisible outside Site Health). To enable text for other errors, or to override a default, use the `jetpack_connection_error_notice_message` filter. The second argument is an array with the details of all the errors (if more than one).

This basic example shows how to display a simple error message no matter the specific error type:

```PHP

add_filter( 'jetpack_connection_error_notice_message', 'my_function', 10, 2 );

function my_function( $message, $errors ) {
	return __( 'There is a problem with connection...', 'my_plugin' );
}

```

The example below enables the error message only if there's a specific error with the current logged user.

```PHP

add_filter( 'jetpack_connection_error_notice_message', 'my_function', 10, 2 );

function my_function( $message, $errors ) {

	// each key in the array is an error code.
	foreach ( $errors as $error_code => $user_errors ) {

		// each key in this array is a user ID.
		// This key can also be 0 or 'invalid' for errors with the blog token
		// See Automattic\Jetpack\Connection\Error_Handler for details on the array structure.
		if ( isset( $user_errors[ get_current_user_id() ] ) ) {
			$message = __( 'There is a problem with your user authorization...', 'my_plugin' );
		}

	}

	return $message;
}

```

### Further customizing error notices

If you want to completely change the admin notice, you can ignore the default message and hook into an action that will let you do whatever you want.

```PHP

add_action( 'jetpack_connection_error_notice', 'my_function' );

function my_function( $errors ) {

	// do stuff with the errors array

	// echo the error notice
	$message = sprintf(
		'<p>%s</p><a href="#" class="my-cta">%s</a>',
		esc_html__( 'my message', 'my_plugin' ),
		esc_html__( 'Fix it!', 'my_plugin' )
	);
	wp_admin_notice(
		$message,
		array(
			'type'               => 'error',
			'dismissible'        => true,
			'additional_classes' => array( 'jetpack-message', 'jp-connect' ),
			'paragraph_wrap'     => false,
			'attributes'         => array( 'style' => 'display:block !important;' ),
		)
	);
}

```

On selected hosting platforms (WoA, VIP, Newspack), the displayable errors themselves can additionally be filtered via `jetpack_connection_get_verified_errors`.

## Getting the errors yourself

If you want to access the errors stored in the database, you can use:

```PHP
\Automattic\Jetpack\Connection\Error_Handler::get_instance()->get_verified_errors()
```

Check [the class file](../src/class-error-handler.php) for further documentation on the structure of the stored errors.

## When errors are cleared

Stored errors are deleted automatically when the connection is restored or torn down — on site registration, reconnection, disconnection, token deletion, user unlink, and user-token update. Additionally, a successful API request (`jetpack_get_site_data_success`) clears all `xmlrpc` and `rest` type errors via `delete_all_api_errors()`; `local_state`-type errors are deliberately kept there, because a successful API round-trip refutes token/signature problems but says nothing about state such as a missing connection owner or WordPress.com being blocked from reaching the site.

`local_state` errors are instead cleared by whatever detects their condition. Nothing deletes `connection_owner_not_admin` when its condition clears: the display skips it once the owner is an administrator again or someone else owns the site. For `xmlrpc_request_blocked`, `wpcom_ssl_verification_failed` and `xmlrpc_response_invalid`, a passing WP.com connection test deletes the error via `delete_error_by_code()`; the test runs on Site Health page loads, Core's weekly Site Health cron, and a daily check on the `jetpack_heartbeat` cron (see the [connection health tests doc](connection-health-tests.md)), so the errors both stay fresh while the condition persists and clear within a day of the host resolving it. Results WordPress.com marks `inconclusive` (probe failures it could not classify, such as timeouts) preserve stored errors rather than clearing them. The test also clears these codes across each other: an invalid-response result clears the blocked and SSL errors, since the site answered, and a blocked result clears the SSL and invalid-response errors; an SSL result clears neither. `outbound_wpcom_ssl_verification_failed` is cleared by the same test as soon as it gets any reply from WordPress.com, whatever the reply says. As a safety net, all errors expire 24 hours after they were last stored.

## Debugging

The [Jetpack Debug Tools](https://github.com/Automattic/jetpack/tree/trunk/projects/plugins/debug-helper) plugin's **Broken Token** module is the main tool for exercising this system on a test site: it can corrupt the blog or user token, generate sample errors of any type and direction, and display the raw contents of the stored and verified error options. The easiest way to install it is via the [Jetpack Beta Tester](https://jetpack.com/download-jetpack-beta/) plugin — activate the Bleeding Edge version of Jetpack Debug Tools from its plugin list; alternatively, build it from the monorepo and upload it manually.
