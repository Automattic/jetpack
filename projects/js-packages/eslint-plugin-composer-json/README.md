# eslint-plugin-composer-json

Rules for consistent composer.json formatting.

## How to install eslint-plugin-composer-json

```
npm i --save-dev eslint-plugin-composer-json
```

## Configs

<!-- begin auto-generated configs list -->

|    | Name          |
| :- | :------------ |
| ✅  | `recommended` |

<!-- end auto-generated configs list -->

## Rules

<!-- begin auto-generated rules list -->

💼 Configurations enabled in.\
✅ Set in the `recommended` configuration.\
🔧 Automatically fixable by the [`--fix` CLI option](https://eslint.org/docs/user-guide/command-line-interface#--fix).\
💡 Manually fixable by [editor suggestions](https://eslint.org/docs/latest/use/core-concepts#rule-suggestions).

| Name                                                       | Description                                                                   | 💼 | 🔧 | 💡 |
| :--------------------------------------------------------- | :---------------------------------------------------------------------------- | :- | :- | :- |
| [no-empty-collections](docs/rules/no-empty-collections.md) | disallow empty collections.                                                   | ✅  | 🔧 |    |
| [order-properties](docs/rules/order-properties.md)         | enforce that package properties are declared in a consistent order.           | ✅  | 🔧 |    |
| [require-properties](docs/rules/require-properties.md)     | require that properties be present.                                           | ✅  | 🔧 | 💡 |
| [sort-collections](docs/rules/sort-collections.md)         | require that various collections are sorted.                                  | ✅  | 🔧 |    |
| [unique-dependencies](docs/rules/unique-dependencies.md)   | requires that dependencies aren't listed in both `require` and `require-dev`. | ✅  | 🔧 |    |

### Prohibit properties

This group of rules allows you to prohibit certain top-level properties, which are recognized by Composer but normally should not be set in `composer.json`.

| Name                                                             | Description                                       | 💼 | 🔧 | 💡 |
| :--------------------------------------------------------------- | :------------------------------------------------ | :- | :- | :- |
| [prohibit-default-branch](docs/rules/prohibit-default-branch.md) | require the `default-branch` property be omitted. | ✅  | 🔧 |    |
| [prohibit-dist](docs/rules/prohibit-dist.md)                     | require the `dist` property be omitted.           | ✅  | 🔧 |    |
| [prohibit-include-path](docs/rules/prohibit-include-path.md)     | require the `include-path` property be omitted.   | ✅  |    |    |
| [prohibit-source](docs/rules/prohibit-source.md)                 | require the `source` property be omitted.         | ✅  | 🔧 |    |
| [prohibit-target-dir](docs/rules/prohibit-target-dir.md)         | require the `target-dir` property be omitted.     | ✅  |    |    |
| [prohibit-version](docs/rules/prohibit-version.md)               | require the `version` property be omitted.        | ✅  | 🔧 |    |

<!-- end auto-generated rules list -->

## Security

Need to report a security vulnerability? Go to [https://automattic.com/security/](https://automattic.com/security/) or directly to our security bug bounty site [https://hackerone.com/automattic](https://hackerone.com/automattic).

## License

eslint-plugin-composer-json is licensed under the [MIT License](./LICENSE.txt)

