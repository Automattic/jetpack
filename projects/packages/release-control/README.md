# Release Control

Lets a released Jetpack be switched off, slowed down or rolled back without a new release.

This is a prototype. `src/keys.php` holds no key, so no site accepts any instruction yet.

## What it does

- **Crash breaker**: when Jetpack crashes a page, checks that a plain visit crashes too, then turns off the module at fault for a day. When no module can be blamed, it pauses Jetpack for an hour and offers the previous version. Needs no connection. A crash that only an administrator meets pauses Jetpack in wp-admin only.
- **Request limit**: stops a site from asking WordPress.com the same question more than 60 times an hour in the background, or 720 times for signed-in users.
- **Off switches**: a signed manifest can turn off a module, a feature flag or Jetpack's abilities, limit an endpoint, block a version, or set how far a rollout reaches. It cannot do anything else.
- **Staged updates**: background updates start over 48 hours for a planned release and 6 hours for a point release. An update started by a person is never held.
- **Version rollback**: offers an older version from WordPress.org to sites on a blocked one, through WordPress's own updater. Only sites with automatic updates on install it by themselves.

## Manifest

```json
{
	"serial": 12,
	"issued": 1798155799,
	"expires": 1798242199,
	"rules": [
		{ "id": "flood", "action": "limit_requests", "versions": [ ">=16.5", "<16.5.2" ], "path": "/rest/v1.*/upgrades", "per_hour": 1 },
		{ "id": "bad", "action": "block_version", "versions": [ "=16.5" ], "to": "16.4" }
	]
}
```

A site accepts a manifest only with a valid Ed25519 signature, a serial no lower than the last one, and an expiry at most 30 days after it was issued. Rules stop when the manifest expires, so a forgotten switch lifts itself.

Sites fetch it with the daily heartbeat, or at the end of the current request when a WordPress.com response carries a higher serial in `X-Jetpack-Release-Control`.

```bash
php sign.php keygen k1 secret.key
php sign.php sign k1 secret.key < payload.json > release-control.json
```

## Multisite

Each subsite recovers from its own crash. The manifest, the rollout and a blocked version are shared, because all subsites run the same files. A crash on a subsite only offers the previous version to the network administrator. A crash on the main site installs it, if automatic updates are on.

## Loading

`bootstrap.php` loads without the autoloader, before anything else in the plugin, so it still works when a release breaks the autoloader.
