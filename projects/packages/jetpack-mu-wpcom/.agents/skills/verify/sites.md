# Developer-owned Atomic test sites

Use named profiles to separate connecting a site, deploying code, and verifying behavior. There is no fixed limit on profiles. A run targets one alias or an explicitly named list, never every registered site implicitly. Run multiple targets sequentially and report each result separately.

## Connect a site

First read existing profiles. Start with the developer's site URL and test/staging purpose. Derive an alias if none was provided, locate a matching SSH connection and available browser session, and ask only for missing or ambiguous access details. Discover remote paths through read-only checks instead of asking the developer to guess them. Create and update the registry yourself; the developer should not need to edit JSON or read this document.

Use existing access first. If SSH is not enabled, guide the developer through the required step in the [WordPress.com SSH instructions](https://wordpress.com/support/ssh/) and resume connection setup afterwards. Use their SSH agent and `~/.ssh/config`; do not request passwords/private keys in chat or store them in profiles. Retain host-key checking. If credentials or a browser login are missing, let the developer complete that step locally. Choose the working transport from observed capabilities rather than asking the developer to design the sync process.

Store profiles outside the checkout at `${XDG_CONFIG_HOME:-$HOME/.config}/jetpack-mu-wpcom-verify/sites.json`, with a private directory and file permissions (0700 and 0600). This is an agent-managed JSON registry, not a new CLI command. Merge changes by alias; preserve unrelated entries. Never copy real profiles into the public repository, screenshots, PR descriptions, or logs intended for publication.

Example shape, using fictitious values:

```json
{
	"version": 1,
	"sites": {
		"editor-test": {
			"url": "https://editor.example.test",
			"type": "atomic",
			"purpose": "developer-test",
			"sshAlias": "atomic-editor-test",
			"wpPath": "/verified/wordpress/root",
			"pluginPath": "/verified/wordpress/root/wp-content/plugins/jetpack-mu-wpcom-plugin",
			"browserProfile": "developer-test",
			"syncMethod": "rsync-wrapper"
		}
	}
}
```

`browserProfile` identifies an available browser session or an auth-state path outside the repo, not authentication material. Browser login is separate from SSH access. Keep saved Playwright state private and never print it. Use a separate browser context per site/account when identities differ.

Before marking a connection usable, verify through SSH/WP-CLI:

- The canonical site URL matches the registered target, allowing only confirmed redirects/custom-domain mappings.
- WordPress is installed, `IS_ATOMIC` is true in its runtime, and the discovered WordPress/plugin paths belong to this site.
- The active loader and resolved code paths are identified as below; record write access to the relevant development directory separately from permission to change loading configuration.
- Remote rsync is available for `rsync-wrapper`. SSH/SFTP access alone does not establish rsync support.

Record whether code sync and browser access are ready independently. Connection checks are read-only: do not deploy, change settings, activate plugins, or create test content just to register a profile. Listing profiles shows aliases and readiness; removing a profile removes local registration, not the remote site's content or plugin.

## Discover the active loader before choosing a destination

On every selected site, inspect the running WordPress installation before building or syncing. Jetpack Beta Tester can select development copies of Jetpack and the mu-wpcom wrapper independently; its presence alone does not prove either copy is active. Saved paths are hints, not deployment authority.

1. List active, network-active, and must-use plugins with WP-CLI. Inspect Jetpack Beta Tester's selected builds and loader code when present. Record the plugin entrypoints and versions without dumping options or configuration that could contain secrets.
2. Inspect `JETPACK_MU_WPCOM_LOAD_VIA_BETA_PLUGIN` in the WordPress runtime, preserving the distinction between absent, false, and true. Read the current wpcomsh and wrapper entrypoints: wpcomsh normally initializes mu-wpcom, while the enabled gate delegates initialization to the test wrapper. Do not toggle the gate merely because Beta Tester is installed.
3. Resolve the feature's owner from its hooks and source. Use `ReflectionClass::getFileName()` or `ReflectionFunction::getFileName()` in a bootstrapped `wp eval` for the relevant symbol. For example, inspect `Jetpack`, `Automattic\Jetpack\Jetpack_Mu_Wpcom`, and the feature class when available. Resolve symlinks and inspect served asset URLs too. A class being autoloadable does not establish that its initialization or feature hooks ran.
4. Match the resolved file to the active plugin/package copy and verify writability. Names such as `jetpack-dev` and `jetpack-mu-wpcom-plugin-dev` are possible Beta Tester destinations, not fixed paths. Multiple installed copies or a newer shared-package autoloader can change which code wins.
5. Save this loader map in the private deployment receipt: selected build, entrypoint, loading gate, reflected feature/package path, and intended destination. Recheck it and changed-file hashes after sync. A Beta Tester build switch or update can replace a development directory; detect that before relying on an earlier receipt.

Choose the sync route from this evidence. For mu-wpcom loaded through an existing writable test wrapper, reuse that exact wrapper directory and its working loading configuration. If it comes from protected wpcomsh files, prepare the dedicated wrapper route below instead of overwriting platform files. If the requested fix belongs to another project, such as Jetpack's notifications module, use that project's checks and the verified development copy; do not deploy a mu-wpcom wrapper to test unrelated code. For a PHP-only fix, a backed-up file-level sync can preserve an older test build's unrelated code. Build assets and dependencies when the changed code requires them.

If the owner or winning copy remains ambiguous, continue read-only loader investigation and ask only for missing site/build intent. Do not upload to several candidate directories or switch the developer's selected build to see which works.

## Select and prepare

Use the target explicitly selected for the current task. If it is missing, follow [Ask for the sync target](SKILL.md#ask-for-the-sync-target) and wait for the developer's answer before remote writes. A named list authorizes that list, not future additions. Reconfirm site identity on each run; saved configuration can become stale.

After resolving the loader and confirming the change belongs to mu-wpcom, run the package checks and build its deployable wrapper from the monorepo root:

```sh
jp build plugins/mu-wpcom-plugin --deps
```

Use `pnpm jetpack` on the host when `jp` is unavailable and the required host dependencies are installed. Inspect the wrapper's resolved package files and generated assets. `jp rsync` uses project publish-file lists, follows package dependencies, and omits untracked files. Check new files in both the wrapper and package before transfer; include only task-owned files in the Git index when needed and authorized by the task, never blindly stage the whole checkout. Do not claim verification if a new source file was omitted.

Save a local deployment receipt outside the repository: site alias, checkout path, commit, dirty-file/content hashes, build mode, intended destination, previous wrapper state, previous loading-constant state, and backup location. Preserve a restorable copy of an existing wrapper before replacing it. Do not record credentials or full configuration files containing secrets in the receipt.

## Sync the wrapper

Deploy to the exact dedicated test-wrapper directory established by loader discovery, including an existing Beta Tester development directory when that is the active copy. Do not write into the platform-managed wpcomsh package or replace wpcomsh itself. WordPress.com restricts writes to protected platform files; see [file-access limitations](https://wordpress.com/support/sftp/troubleshooting-sftp/).

Use the existing monorepo sync implementation, with values from the selected, validated profile:

```sh
jp rsync mu-wpcom-plugin 'SSH_ALIAS:/VERIFIED/ACTIVE/WRAPPER/DIRECTORY'
```

The uppercase values are placeholders, not literal destinations. Quote arguments correctly; never evaluate profile values as shell code. `jp rsync` has deletion flags, including `--delete-excluded`, and no documented dry-run option. Validate that its final destination is exactly the dedicated wrapper directory, never the WordPress root, plugins parent, or an unrelated plugin. This command is the write step, not a connection probe. Do not enable `--watch` unless continuous sync was requested.

For first-time setup, upload a complete built wrapper before enabling it. Set `JETPACK_MU_WPCOM_LOAD_VIA_BETA_PLUGIN` to true in the site's supported early configuration so wpcomsh skips its own initialization and the test wrapper initializes instead. Record whether the constant was absent or its previous value; do not overwrite it blindly. Activate the wrapper using the verified plugin slug. These setup changes belong to an authorized sync workflow, not registration.

Do not assume the loading constant selects the right class: another autoloader can still win. Verify the reflected filename of `Automattic\Jetpack\Jetpack_Mu_Wpcom`, its initialization, relevant feature hooks, and changed PHP/asset hashes. The class and served assets must resolve to the uploaded build. If they do not, investigate the loader or cache rather than reporting success or repeatedly uploading.

If the site permits SFTP only or lacks remote rsync, stop the rsync route and report that limitation. Offer a built-wrapper upload through available SFTP tooling, or an existing Beta Tester build when it corresponds to the requested revision. Do not substitute an older published build for local edits. For an alternate transport, preserve the same destination, backup, manifest, and loaded-code checks; report file deletions that the transport cannot apply.

## Verify in the browser

Open the selected profile's site with its test account and follow [browser.md](browser.md). Confirm site identity after login, then verify the actual changed state and collect [screenshots](screenshots.md). Check relevant PHP logs and browser console/API errors. SSH success does not establish browser authentication or that the browser received fresh assets.

Keep results and screenshots under the site alias so multiple targets cannot overwrite each other's evidence. An Atomic result is not Simple coverage. Do not publish private site URLs in the public verification summary.

## Restore and failures

Verification deployments are temporary by default. After collecting evidence, restore the site's pre-verification code, plugin activation state, Beta Tester selection, loading constants, and temporary content/settings changed by this run, on success as well as failure. Leave the test build deployed only when the developer explicitly requests that. Preserve the local source changes and saved site profile.

Before restoring, compare the current remote files and loader state with the deployment receipt. If another update or developer changed them during verification, stop the conflicting restore and ask how to proceed rather than overwriting that work. Restore only this run's changes from its backup/manifest, including removing files introduced by the deployment and recovering files its sync deleted. Do not use a broad deletion command against the plugins parent.

After restoration, verify the original file hashes, runtime-resolved paths, loading gates, and normal site loading. Record the restored state and any incomplete cleanup in the private receipt and final report. A successful behavior check does not make restoration optional; if access is lost, report restoration as blocked and retain the backup for recovery.

On a failed upload, fatal error, or failed loading switch, stop browser checks and restore the saved wrapper and loading configuration. For a newly installed wrapper, restore the prior loading configuration before deactivating/removing it so the platform package resumes loading. If no previous constant existed, restore absence rather than guessing a value. Recheck normal site loading after recovery.

Do not keep retrying mutations after a partial failure. Diagnose, make at most one justified corrective attempt, then report the remaining blocker and exact recovery state. Never delete the test site or reset its database as cleanup. Retain the receipt and backup until the developer no longer needs rollback; a later explicit restore request uses that receipt.
