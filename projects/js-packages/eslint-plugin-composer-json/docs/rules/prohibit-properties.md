# composer-json/prohibit-properties

📝 Require that properties be omitted.

💼 This rule is enabled in the ✅ `recommended` config.

🔧 This rule is automatically fixable by the [`--fix` CLI option](https://eslint.org/docs/latest/user-guide/command-line-interface#--fix).

<!-- end auto-generated rule header -->

## Options

The options object specifies the properties to check, with keys being the property path (e.g. `requires` or `extra.foo.bar`) and values being false (to override a default), a string (indicating the message to emit when the property is present), or an object configuring the check. The object form has the following keys:

| Name        | Description                                                | Type    |
| :---------- | :--------------------------------------------------------- | :------ |
| `fix`       | Whether to remove the property with `--fix`. Default true. | Boolean |
| `message`   | Message to emit when the property is present.              | String  |
<!-- Have to have this in the source or eslint-doc-generator complains:
| `messageId` | Internal message ID, instead of `message`. Don't use externally. | String  |
-->

Several collections are checked by default. The effective configuration works similarly to `{ ...defaults, ...userOptions }`.

<!-- begin extracted defaults -->
```js
{
	"version": {
		"message": "Property `{{property}}` is prohibited. This is normally derived from the VCS."
	},
	"source": {
		"message": "Property `{{property}}` is prohibited. This is normally derived from the VCS."
	},
	"dist": {
		"message": "Property `{{property}}` is prohibited. This is normally derived from the VCS."
	},
	"default-branch": {
		"message": "Property `{{property}}` is prohibited. This is normally derived from the VCS."
	},
	"include-path": {
		"fix": false,
		"message": "Property `{{property}}` is prohibited. Use autoloading instead."
	},
	"target-dir": {
		"fix": false,
		"message": "Property `{{property}}` is prohibited. Use autoloading instead."
	}
}
```
<!-- end extracted defaults -->

## Related rules

* [`no-empty-collections`](./no-empty-collections.md) - Remove collections only if they're empty.
* [`require-properties`](./require-properties.md) - Require properties be present; may conflict with this rule's removals.
