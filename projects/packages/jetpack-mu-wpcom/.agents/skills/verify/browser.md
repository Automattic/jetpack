# Runtime and browser checks

## Choose a target

For a developer's Atomic site, select its profile and follow [sites.md](sites.md) to connect and sync before browser verification. Prefer an existing environment serving the intended checkout for other checks. Use local Jetpack Docker for behavior it can represent, and a WordPress.com test environment for host-specific behavior. If the required target or login is unknown, ask for the environment and account role while continuing static checks.

| Target                                | Evidence it can provide                  | Confirm before testing                                                           |
| ------------------------------------- | ---------------------------------------- | -------------------------------------------------------------------------------- |
| Local WordPress with test wrapper     | Behavior reachable without host services | Wrapper activation, loading constant, package path, built assets, feature guards |
| WordPress.com Simple test environment | Simple bootstrap and host integration    | Intended revision deployed, actual Simple gates, role/plan/flags                 |
| Atomic test site                      | wpcomsh integration and Atomic gates     | Winning autoloader/package copy, deployed revision, role/plan/flags              |

Defining host constants on a local WordPress install does not establish Simple/Atomic integration coverage. Label fixtures or stubs as simulated. Self-hosted Jetpack is not automatically a supported surface for this package; test it only when the changed integration runs there.

## Local setup

Read `tools/docker/README.md` from the monorepo root for current commands and mounts. From the intended checkout:

```sh
tools/docker/bin/seed-worktree-env.sh
jp docker up -d
```

The seed step isolates worktree project names and ports. Confirm the running container's mounts and published port point to this checkout. Do not reuse another checkout's container or stop a server you did not start. Run `jp docker install` only if this instance needs WordPress installation; a cloned/existing database may already be installed.

For the test-wrapper route:

```sh
jp build plugins/mu-wpcom-plugin --deps
```

Ensure the wrapper is available in this instance's plugins directory using the documented mount configuration. Its entrypoint only calls `Jetpack_Mu_Wpcom::init()` when `JETPACK_MU_WPCOM_LOAD_VIA_BETA_PLUGIN` is true. Configure that in the disposable test instance before activation. Inspect the current entrypoint rather than assuming this gate never changes. Do not edit WordPress core.

Use `jp docker wp --help` to confirm WP-CLI invocation. Inspect activation and the reflected filename of `Automattic\Jetpack\Jetpack_Mu_Wpcom` in the running WordPress process. Confirm initialization and feature hooks/guards separately: an autoloadable class does not prove its feature loaded.

For an existing wpcomsh route, inspect its loader and active package copy instead of enabling a second loader blindly. Rebuild the consumer when dependencies are copied. Compare a served changed asset or its hash/source map with the local build; a package version alone cannot identify an unreleased commit.

## Hosted setup

Use the established deployment/sync mechanism for the specified test site when authorized by the task. Otherwise prepare the build and identify the missing deployment step. Record the deployed commit or equivalent verifiable build identity before testing; report when it cannot be established.

For registered Atomic sites, the concrete sync and rollback procedure is in [sites.md](sites.md). A registered site is not evidence that today's source has been deployed; check its deployment receipt and loaded files on each run.

Calypso Live changes the client, not the site's PHP. Do not reuse Calypso's `window.COMMIT_SHA` as proof of the mu-wpcom revision, its local port conventions, or its session scripts. A missing host service is a blocked integration check, not a reason to bypass a production guard.

## WordPress.com sandbox routing

Before browser verification, trace where the changed PHP, scripts, iframe, and API responses are served. Atomic rsync changes only the selected site's files. Unpublished WordPress.com code may also require routing its serving domains to the developer's sandbox: `s0.wp.com` for relevant assets, `widgets.wp.com` for widgets, `public-api.wordpress.com` for API changes, or the selected Simple site's hostname for its PHP. Use observed request hosts; redirects and iframe URLs can use a different domain. Do not map every domain merely because the feature uses WordPress.com.

Inspect existing `/etc/hosts` entries and the available sandbox configuration. If a required destination is unknown, ask directly:

> Which WordPress.com sandbox should serve the changed code, and what IP should the required hostnames resolve to?

Continue independent checks while waiting. Do not guess an IP, overwrite an existing mapping, or assume a saved sandbox contains this revision. Confirm the intended code is deployed there. When the change only selects already-deployed shared assets, an additional override may be unnecessary; record any existing overrides that affect the result.

Before editing `/etc/hosts`, record the relevant original entries and prepare the exact hostname-to-IP changes. Use the environment's approval mechanism for this protected file. Preserve unrelated entries and track only this run's changes in the private verification receipt. Never commit sandbox addresses or machine-specific configuration.

After applying mappings, refresh the system/browser DNS state as needed and verify actual browser requests reach the intended server and serve the changed revision. A hosts entry alone is not deployment evidence; cached responses, proxies, and redirects may obscure the destination. Keep HTTPS validation enabled; hand off certificate warnings rather than bypassing them.

On success or failure, restore only the mappings changed for this run, preserving pre-existing overrides and concurrent edits. Refresh DNS state again and confirm the site loads with its original routing. Include routing and restoration status in the report; distinguish sandbox-backed coverage from production-hosted coverage.

## Browser and accounts

Use available browser tooling that can navigate, inspect, and capture screenshots; honor the user's browser preference. Use Playwright or developer tools for console/network evidence. If the available tool cannot observe those signals, report them as unchecked. The package declares `@playwright/test`; resolve that installation if a local harness is needed instead of adding another dependency.

Use a dedicated test account and synthetic content. Shared CI/E2E accounts are for read-only checks; perform saves, publishes, installs, and setting changes on an authorized disposable site/account. For the user's account, stay within the agreed site and scope. Record settings before reversible checks and restore them afterwards. Never print or commit credentials, session storage, cookies, nonces, browser profiles, or login traces.

Let the user complete an interactive login when needed. Calypso authentication does not necessarily authenticate the site's wp-admin, especially on Atomic. Confirm final host, path, site, and role after redirects.

## Exercise the change

1. Identify the exact screen, role, flags, data, and interaction that exposes the change. Use observed routes and selectors.
2. Start console/page-error and failed-request observation before navigation where supported. Inspect REST/admin-AJAX application errors as well as HTTP status; 200 responses can contain errors. Keep collected evidence free of secrets and personal data.
3. Wait for meaningful visible content and completed loading states. Avoid `networkidle` as the general readiness condition: heartbeat, autosave, and polling may keep running.
4. Exercise changed behavior, persistence after reload for authorized saves, permission denial for security-sensitive paths, and relevant empty/error states. Use disposable editor content; account for autosaves and iframe-hosted UI.
5. Check desktop, a narrow viewport for responsive changes, and RTL for directional styles. Exercise affected Simple/Atomic branches without duplicating checks on irrelevant platforms.
6. Inspect relevant PHP logs for warnings/fatals as well as browser errors. Compare unexpected errors with the baseline. Label intercepted responses and fixtures as UI-only evidence, not backend verification.
7. Capture evidence using [screenshots.md](screenshots.md), restore test state, and stop only temporary processes created for this verification. Report incomplete cleanup.
