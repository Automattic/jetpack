# composer-json/order-properties

📝 Enforce that package properties are declared in a consistent order.

💼 This rule is enabled in the ✅ `recommended` config.

🔧 This rule is automatically fixable by the [`--fix` CLI option](https://eslint.org/docs/latest/user-guide/command-line-interface#--fix).

<!-- end auto-generated rule header -->

The default ordering is taken from https://getcomposer.org/schema.json.

## Options

<!-- begin auto-generated rule options list -->

| Name    | Description                                                                                                 | Type  | Default                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| :------ | :---------------------------------------------------------------------------------------------------------- | :---- | :----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `order` | Specifies the sorting order of top-level properties. Keys not listed are appended in lexicographical order. | Array | [`name`, `description`, `license`, `type`, `abandoned`, `version`, `non-feature-branches`, `keywords`, `readme`, `time`, `authors`, `homepage`, `support`, `funding`, `source`, `dist`, `_comment`, `require`, `require-dev`, `replace`, `conflict`, `provide`, `suggest`, `repositories`, `minimum-stability`, `prefer-stable`, `autoload`, `autoload-dev`, `target-dir`, `include-path`, `bin`, `archive`, `php-ext`, `config`, `extra`, `scripts`, `scripts-descriptions`, `scripts-aliases`] |

<!-- end auto-generated rule options list -->

## Related rules

* [`sort-collections`](./sort-collections.md) - Sort objects and arrays within properties.
