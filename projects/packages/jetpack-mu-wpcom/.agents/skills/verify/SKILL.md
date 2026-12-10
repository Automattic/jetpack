---
name: verify
description: Connect developers' Atomic test sites, sync built jetpack-mu-wpcom changes to a selected site, and verify them with package checks and signed-in browser evidence. Use when asked to connect a test site, sync this package, verify a change, or capture screenshots.
---

# Verify jetpack-mu-wpcom

Adapted from [Calypso's verify skill](https://github.com/Automattic/wp-calypso/tree/trunk/.agents/skills/verify). Prove the changed behavior with execution evidence; distinguish a passing check from code inspection or an unavailable environment.

## Developer interaction

Execute this workflow for the developer; do not hand them these reference documents or a list of build/deployment commands to perform themselves. Own profile creation, connection checks, path discovery, build selection, sync, runtime checks, browser interactions, evidence, and recovery. Ask only for information or authentication that cannot be obtained from existing configuration and tools.

Route the request before running checks:

| Developer request                            | Agent action                                                                                                                                                                                      |
| -------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| “Connect my Atomic test site.”               | Follow [sites.md](sites.md): collect the site URL and missing access details, verify the connection, and save a named profile. Do not build or deploy.                                            |
| “Show my test sites.”                        | Read the local registry and report aliases and connection readiness. Do not connect to or change every site.                                                                                      |
| “Sync and verify my changes on editor-test.” | Select that profile, resolve the active loader, run the checks below, sync the appropriate build, prove the changed code loaded, complete browser verification, and restore the prior site state. |
| “Verify on editor-test and checkout-test.”   | Verify both named targets sequentially; establish whether local changes need syncing and whether that is authorized before deployment.                                                            |
| “Verify this change.”                        | Inspect the diff and run applicable local checks. For runtime evidence, reuse the task's selected target; otherwise offer registered aliases or guide first-time connection.                      |
| “Restore editor-test.”                       | Use its deployment receipt to restore the prior package/loading state and check site health.                                                                                                      |
| “Forget editor-test.”                        | Remove only its local profile; leave the remote site and its deployed code alone.                                                                                                                 |

### Ask for the sync target

When verification needs a remote sync and the current task has no explicitly selected site, ask the developer directly before any remote writes:

> Which Atomic test site should I sync these changes to and verify in the browser?

Offer saved site aliases as choices and allow a new site URL or multiple named targets. If no profiles exist, ask for the test-site URL and whether SSH access is already configured. Ask even when only one profile exists; a saved profile, open browser tab, or SSH host is not a target selection. Wait for the answer before syncing or changing remote configuration. Continue independent local checks while waiting. If no one can answer, report remote verification as blocked rather than choosing a site.

Once the developer selects a site for sync-and-verify, retain that selection for the current task and proceed through the workflow without repeating the question. For first-time connection, derive a readable alias when none was supplied. Inspect existing SSH configuration and available browser sessions before asking for missing connection details. Never ask the developer to choose package paths, loading constants, build commands, or transfer flags: discover and apply those yourself.

If a human step is necessary, give only the exact next step, such as enabling SSH access or signing in to the selected site, then resume from the saved progress when it is complete. Do not ask them to paste passwords, private keys, cookies, or JSON profiles. Keep code-access and browser-access readiness separate so one missing login does not restart the whole setup.

For a sync-and-verify request, progress through **select → check → build → back up → sync → confirm loaded code → browser verification → restore → confirm original state → report**. Read [sites.md](sites.md), [browser.md](browser.md), and [screenshots.md](screenshots.md) at the relevant stage; do not stop after producing a plan or successful upload. Reuse established authorization for the target. Report a concrete blocker and the remaining coverage if access or tooling prevents completion.

## Scope

Read the monorepo's `AGENTS.md` and any instructions under the changed feature. Inspect branch, staged, unstaged, and relevant untracked changes without absorbing unrelated work. Record the commit and whether verification includes uncommitted edits.

This skill lives in the package, but all commands below run from the **monorepo root** (`git rev-parse --show-toplevel`). Read the package's current `composer.json`, `package.json`, and `tsconfig.json` before choosing commands. Honor the repository's Node and pnpm requirements. Use `jp install packages/jetpack-mu-wpcom` when dependencies are missing or stale.

Before selecting a build or sync destination, follow [active-loader discovery](sites.md#discover-the-active-loader-before-choosing-a-destination), including Jetpack Beta Tester selections and runtime-resolved paths. Trace package-owned features through `src/class-jetpack-mu-wpcom.php` and their own guards. Determine which of Simple, Atomic, or a local test harness can execute it, including plan, capability, connection, theme, and feature-flag conditions. Consumer plugins are runtime context, not an instruction to verify all of Jetpack.

## 1. Static checks

- **PHP:** run `composer phpcs:lint -- <changed-php-files>` and `composer phpcs:compatibility -- <changed-php-files>`, using actual paths. Follow `AGENTS.md` for missing wpcom-only symbols; never hand-edit generated Phan stubs.
- **JavaScript/TypeScript:** run `pnpm run lint-file -- <changed-js-or-ts-files>`.
- **Styles:** run `pnpm run lint-style -- <changed-style-files>`. Also inspect logical properties and RTL behavior.
- **Types:** run `pnpm --dir projects/packages/jetpack-mu-wpcom run typecheck` for TypeScript changes. The solution `tsconfig.json` explicitly references feature configurations; confirm the changed file belongs to one. Report uncovered files rather than claiming a passing solution build covers the whole package.

Compare unexplained failures with the same baseline and environment before calling them pre-existing. Distinguish tool/setup failures from source failures.

## 2. Tests and build

After modifying package code, run:

```sh
jp test php packages/jetpack-mu-wpcom
jp test js packages/jetpack-mu-wpcom
jp phan packages/jetpack-mu-wpcom
```

The PHP suite supplies its own test bootstrap and host stubs; it does not need `jp docker install`. The JS suite currently uses Node's test runner, not Jest. `jp test php` does not accept PHPUnit `--filter` passthrough; use documented project-local runners for focused investigation, then complete required package checks.

Before adding a test, identify the realistic regression it catches that existing tests miss. Extend a data provider or parameterized case for the same behavior. Test both relevant bootstrap paths for host-dependent changes; mocked host functions do not establish live platform coverage. Documentation-only changes need document/skill validation rather than application tests.

For asset changes:

```sh
jp build packages/jetpack-mu-wpcom --deps
```

Read the build scripts when selecting development or production behavior. The bare npm `build` script is a placeholder; Jetpack's build uses the Composer scripts, including webpack and wp-build. Check corresponding output and asset metadata. Build the consumer with dependencies too when the runtime loads a copied package. Follow the repository's version-fixup procedure if package dependency versions changed.

## 3. Runtime checks

For connecting, selecting, or syncing a developer's Atomic test site, follow [sites.md](sites.md). Support any number of named site profiles, but deploy only to explicitly selected targets. Connecting a site records its configuration; syncing is a separate operation. Once the user requests sync-and-verify on a named test site, carry out that workflow without asking again at every step.

For UI, copy, styles, or data displayed to users, follow [browser.md](browser.md). Before navigation, check its [sandbox routing requirements](browser.md#wordpresscom-sandbox-routing) when WordPress.com serves the changed code or assets. For screenshot evidence, also follow [screenshots.md](screenshots.md). For backend-only changes, exercise the changed hook, endpoint, permission boundary, or bootstrap in the appropriate runtime.

Check the affected state, not merely that a page loads. For a bug fix, reproduce the failure on the baseline when possible. A Calypso preview alone cannot verify this package's PHP or WordPress assets.

## 4. Report

Report the revision, relevant dirty files, environment/site type, actual checks and results, screenshot paths, and confirmed restoration status. Follow [restoration](sites.md#restore-and-failures) after verification unless the developer explicitly requested keeping the deployment. Distinguish **passed**, **failed**, **blocked**, and **not applicable**. Name anything simulated, unchecked, or outside the type/test configuration. Do not call the change fully verified while a required runtime check is blocked.

Follow the root `AGENTS.md` for changelog reachability and public-repository confidentiality. The package entry covers Simple users; `mu-wpcom-plugin` is a deployment/test wrapper, not another product changelog. Consider wpcomsh only when its users reach the changed behavior. A request to sync and verify authorizes deployment to the selected test site, but does not request a PR, screenshot upload, or comment.
