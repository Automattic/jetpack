# View tokens

A WordPress.com app (in ChatGPT or Claude, say) frames the owner's site with a short-lived token from
WordPress.com in `?wpcom_view_token=`. A valid token shows the site as a signed-out visitor sees it, past Coming
Soon, in a frame on the app hosts only. `frame.js` keeps the token on the site's own links and talks to the
app with `postMessage`.

Tokens count only on front-end pages the browser loads in a frame (`Sec-Fetch-Dest: iframe`). Everywhere else,
including tabs and clients that don't send Fetch Metadata, the token is only scrubbed from the request.

## Messages

Out, to `window.parent`, as `{ source: 'wpcom-view', type, ... }`:

| Type            | Fields                                                                       | When                                                                       |
| --------------- | ---------------------------------------------------------------------------- | -------------------------------------------------------------------------- |
| `ready`         | `protocolVersion`, `capabilities`, `state`                                   | On load for valid tokens, before the app identifies itself.                |
| `page`          | `protocolVersion`, `capabilities`, `url`, `title`, `state`, `expires`, `wp?` | On every page. The URL never has the token.                                |
| `token-invalid` | `reason`, `url`                                                              | Expired, refused or missing token: mint one, reload at url.                |
| `open-link`     | `url`                                                                        | Another site, a non-front-end path or a new-tab link, to open outside.     |
| `inspector`     | `payload`                                                                    | Forwarded from the lazy-loaded external inspector via `__wpcomViewBridge`. |

In, only from `window.parent`, as `{ source: 'wpcom-view-host', type, ... }`:

| Type             | Fields            | Effect                                                                                   |
| ---------------- | ----------------- | ---------------------------------------------------------------------------------------- |
| `init`           |                   | Pins the sender's origin (must match `allowedHosts`); later messages go there.           |
| `renew`          | `token`           | A fresh token for links clicked from then on.                                            |
| `reload`         | `preserveScroll?` | Reloads the current page carrying the active token, optionally restoring scroll.         |
| `load-inspector` |                   | Loads the server-pinned external inspector script once and installs `__wpcomViewBridge`. |
| `inspector`      | `payload`         | Delivered to listeners registered on `window.__wpcomViewBridge.onMessage`.               |

Everything but `ready` waits for `init`.
