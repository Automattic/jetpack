# composer-json/no-empty-collections

📝 Disallow empty collections.

💼 This rule is enabled in the ✅ `recommended` config.

🔧 This rule is automatically fixable by the [`--fix` CLI option](https://eslint.org/docs/latest/user-guide/command-line-interface#--fix).

<!-- end auto-generated rule header -->

Note that properties that are not collections (objects or arrays) are not checked. No error is raised.

## Options

The options object specifies the collections to check, with keys being the collection path (e.g. `requires` or `extra.foo.bar`) and values being a boolean.

Several collections are checked by default. The effective configuration works similarly to `{ ...defaults, ...userOptions }`.

<!-- begin extracted defaults -->
```js
{
	"archive": true,
	"authors": false,  // Not checked by default to avoid conflict with the `require-properties` defaults.
	"autoload": true,
	"autoload.psr-4": true,
	"autoload.psr-0": true,
	"autoload.classmap": true,
	"autoload.files": true,
	"autoload.exclude-from-classmap": true,
	"autoload-dev": true,
	"autoload-dev.psr-4": true,
	"autoload-dev.psr-0": true,
	"autoload-dev.classmap": true,
	"autoload-dev.files": true,
	"autoload-dev.exclude-from-classmap": true,
	"bin": true,
	"config": true,
	"config.allow-plugins": true,
	"config.platform": true,
	"config.policy": true,
	"config.policy.[]": true,
	"config.policy.[].[]": true,
	"config.policy.[].ignore": true,
	"config.policy.[].ignore.[]": true,
	"config.policy.[].sources.[]": true,
	"config.preferred-install": true,
	"conflict": true,
	"extra": true,
	"funding": true,
	"keywords": true,
	"non-feature-branches": true,
	"provide": true,
	"replace": true,
	"repositories": true,
	"require": true,
	"require-dev": true,
	"scripts": true,
	"scripts-descriptions": true,
	"scripts-aliases": true,
	"suggest": true,
	"support": true
}
```
<!-- end extracted defaults -->

## Related rules

* [`prohibit-properties`](./prohibit-properties.md) - Require properties be omitted entirely.
* [`require-properties`](./require-properties.md) - Require properties be present; may conflict with this rule's removals.
