# composer-json/require-properties

📝 Require that properties be present.

💼 This rule is enabled in the ✅ `recommended` config.

🔧💡 This rule is automatically fixable by the [`--fix` CLI option](https://eslint.org/docs/latest/user-guide/command-line-interface#--fix) and manually fixable by [editor suggestions](https://eslint.org/docs/latest/use/core-concepts#rule-suggestions).

<!-- end auto-generated rule header -->

## Options

The options object specifies the properties to check, with keys being the property path (e.g. `require` or `extra.foo.bar`) and values being a boolean (indicating required or not with no fix) or an object configuring the fixes. The object form has the following keys:

| Name                    | Description                                                            | Type     |
| :---------------------- | :--------------------------------------------------------------------- | :------- |
| `defaultValue`          | With `--fix`, add the property with this as the value if it's missing. |          |
| `suggestValues`         | Provide these suggested values if it's missing.                        | Object[] |
| `suggestValues[].desc`  | Description for the suggestion.                                        | String   |
| `suggestValues[].value` | Suggested value.                                                       |          |
| `missingMessage`        | Custom message to emit when the property is missing.                   | String   |

The object form can also require that the property, when present, has a specific value. These can be combined with the above:

| Name                    | Description                                                            | Type     |
| :---------------------- | :--------------------------------------------------------------------- | :------- |
| `requireValue`          | Require that the property, if present, has this value.                 |          |
| `badValueMessage`       | Custom message to emit when the property has the wrong value.          | String   |

Note that only objects that already exist are checked for missing proprties: if you've configured that `config.foo` is required, but `config` itself is absent from the file, then there will be no error raised. List both `config` _and_ `config.foo` to ensure the latter is always present.

Several collections are checked by default (those that are required or highly recommended for published packages). The effective configuration works similarly to `{ ...defaults, ...userOptions }`.

<!-- begin extracted defaults -->
```js
{
	"name": true,
	"description": true,
	"license": true,
	"authors": true
}
```
<!-- end extracted defaults -->

## Related rules

* [`no-empty-collections`](./no-empty-collections.md) - Remove collections if they're empty; may conflict with this rule's requirements.
* [`prohibit-properties`](./prohibit-properties.md) - Require properties be omitted entirely; may conflict with this rule's requirements.
