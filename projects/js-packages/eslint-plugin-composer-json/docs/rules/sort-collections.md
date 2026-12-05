# composer-json/sort-collections

📝 Require that various collections are sorted.

💼 This rule is enabled in the ✅ `recommended` config.

🔧 This rule is automatically fixable by the [`--fix` CLI option](https://eslint.org/docs/latest/user-guide/command-line-interface#--fix).

<!-- end auto-generated rule header -->

## Options

The options object specifies the collections to sort, with keys being the collection path (e.g. `requires` or `extra.foo.bar`) and values being one of the following:

* A string naming a sorting method.
  * `natural`: Sort using a [natural sort order](https://en.wikipedia.org/wiki/Natural_sort_order).
  * `lexicographic`: Sort in lexicographical order (i.e. "10" comes between "1" and "2").
  * `packages`: Sort package names like Composer's [`sort-packages`](https://getcomposer.org/doc/06-config.md#sort-packages) configuration option does.
  * `none`: Disable sorting. Mainly useful for overriding defaults.
* An array specifying the specific ordering of known keys; any unknown keys come after, ordered by `natural`.
* An object with keys `order` and `sort`, where `order` is an array of known keys and `sort` is a string naming the fallback method.

Several collections are sorted by default. The effective configuration works similarly to `{ ...defaults, ...userOptions }`.

<!-- begin extracted defaults -->
```js
{
	"archive": [
		"name",
		"exclude"
	],
	"autoload": [
		"psr-4",
		"psr-0",
		"classmap",
		"exclude-from-classmap",
		"files"
	],
	"autoload.psr-4": "natural",
	"autoload.psr-0": "natural",
	"autoload.exclude-from-classmap": "natural",
	"autoload-dev": [
		"psr-4",
		"psr-0",
		"classmap",
		"exclude-from-classmap",
		"files"
	],
	"autoload-dev.psr-4": "natural",
	"autoload-dev.psr-0": "natural",
	"autoload-dev.exclude-from-classmap": "natural",
	"bin": "natural",
	"config": "natural",
	"config.allow-plugins": "packages",
	"config.platform": "packages",
	"config.policy": "natural",
	"config.policy.[]": "natural",
	"config.policy.[].[]": "natural",
	"config.policy.[].ignore": "packages",
	"config.policy.[].ignore.[]": [
		"constraint",
		"on-audit",
		"reason"
	],
	"config.policy.[].sources.[]": [
		"type",
		"url"
	],
	"config.preferred-install": "packages",
	"conflict": "packages",
	"extra": "natural",
	"provide": "packages",
	"replace": "packages",
	"repositories.[]": [
		"name",
		"type",
		"url",
		"canonical",
		"only",
		"exclude",
		"options"
	],
	"require": "packages",
	"require-dev": "packages",
	"scripts": [
		"pre-install-cmd",
		"post-install-cmd",
		"pre-update-cmd",
		"post-update-cmd",
		"pre-status-cmd",
		"post-status-cmd",
		"pre-archive-cmd",
		"post-archive-cmd",
		"pre-autoload-dump",
		"post-autoload-dump",
		"post-root-package-install",
		"post-create-project-cmd",
		"pre-operations-exec",
		"pre-package-install",
		"post-package-install",
		"pre-package-update",
		"post-package-update",
		"pre-package-uninstall",
		"post-package-uninstall",
		"init",
		"command",
		"pre-file-download",
		"post-file-download",
		"pre-command-run",
		"pre-pool-create"
	],
	"scripts-descriptions": "natural",
	"scripts-aliases": "natural",
	"suggest": "packages"
}
```
<!-- end extracted defaults -->

## Related rules

* [`order-properties`](./order-properties.md) - Sort the top-level object's properties.
