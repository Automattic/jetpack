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
🔧 Automatically fixable by the [`--fix` CLI option](https://eslint.org/docs/user-guide/command-line-interface#--fix).

| Name                                                       | Description                                                                   | 💼 | 🔧 |
| :--------------------------------------------------------- | :---------------------------------------------------------------------------- | :- | :- |
| [no-empty-collections](docs/rules/no-empty-collections.md) | disallow empty collections.                                                   | ✅  | 🔧 |
| [order-properties](docs/rules/order-properties.md)         | enforce that package properties are declared in a consistent order.           | ✅  | 🔧 |
| [sort-collections](docs/rules/sort-collections.md)         | require that various collections are sorted.                                  | ✅  | 🔧 |
| [unique-dependencies](docs/rules/unique-dependencies.md)   | requires that dependencies aren't listed in both `require` and `require-dev`. | ✅  | 🔧 |

### Require properties

This group of rules allows you to require that the associated top-level property must be present in the `composer.json`.

| Name                                                                       | Description                                             | 💼 | 🔧 |
| :------------------------------------------------------------------------- | :------------------------------------------------------ | :- | :- |
| [require-abandoned](docs/rules/require-abandoned.md)                       | require the `abandoned` property be present.            |    | 🔧 |
| [require-archive](docs/rules/require-archive.md)                           | require the `archive` property be present.              |    | 🔧 |
| [require-authors](docs/rules/require-authors.md)                           | require the `authors` property be present.              | ✅  | 🔧 |
| [require-autoload](docs/rules/require-autoload.md)                         | require the `autoload` property be present.             |    | 🔧 |
| [require-autoload-dev](docs/rules/require-autoload-dev.md)                 | require the `autoload-dev` property be present.         |    | 🔧 |
| [require-bin](docs/rules/require-bin.md)                                   | require the `bin` property be present.                  |    | 🔧 |
| [require-config](docs/rules/require-config.md)                             | require the `config` property be present.               |    | 🔧 |
| [require-conflict](docs/rules/require-conflict.md)                         | require the `conflict` property be present.             |    | 🔧 |
| [require-description](docs/rules/require-description.md)                   | require the `description` property be present.          | ✅  | 🔧 |
| [require-extra](docs/rules/require-extra.md)                               | require the `extra` property be present.                |    | 🔧 |
| [require-funding](docs/rules/require-funding.md)                           | require the `funding` property be present.              |    | 🔧 |
| [require-homepage](docs/rules/require-homepage.md)                         | require the `homepage` property be present.             |    | 🔧 |
| [require-keywords](docs/rules/require-keywords.md)                         | require the `keywords` property be present.             |    | 🔧 |
| [require-license](docs/rules/require-license.md)                           | require the `license` property be present.              | ✅  | 🔧 |
| [require-minimum-stability](docs/rules/require-minimum-stability.md)       | require the `minimum-stability` property be present.    |    | 🔧 |
| [require-name](docs/rules/require-name.md)                                 | require the `name` property be present.                 | ✅  | 🔧 |
| [require-non-feature-branches](docs/rules/require-non-feature-branches.md) | require the `non-feature-branches` property be present. |    | 🔧 |
| [require-php-ext](docs/rules/require-php-ext.md)                           | require the `php-ext` property be present.              |    | 🔧 |
| [require-prefer-stable](docs/rules/require-prefer-stable.md)               | require the `prefer-stable` property be present.        |    | 🔧 |
| [require-provide](docs/rules/require-provide.md)                           | require the `provide` property be present.              |    | 🔧 |
| [require-readme](docs/rules/require-readme.md)                             | require the `readme` property be present.               |    | 🔧 |
| [require-replace](docs/rules/require-replace.md)                           | require the `replace` property be present.              |    | 🔧 |
| [require-repositories](docs/rules/require-repositories.md)                 | require the `repositories` property be present.         |    | 🔧 |
| [require-require](docs/rules/require-require.md)                           | require the `require` property be present.              |    | 🔧 |
| [require-require-dev](docs/rules/require-require-dev.md)                   | require the `require-dev` property be present.          |    | 🔧 |
| [require-scripts](docs/rules/require-scripts.md)                           | require the `scripts` property be present.              |    | 🔧 |
| [require-scripts-aliases](docs/rules/require-scripts-aliases.md)           | require the `scripts-aliases` property be present.      |    | 🔧 |
| [require-scripts-descriptions](docs/rules/require-scripts-descriptions.md) | require the `scripts-descriptions` property be present. |    | 🔧 |
| [require-suggest](docs/rules/require-suggest.md)                           | require the `suggest` property be present.              |    | 🔧 |
| [require-support](docs/rules/require-support.md)                           | require the `support` property be present.              |    | 🔧 |
| [require-time](docs/rules/require-time.md)                                 | require the `time` property be present.                 |    | 🔧 |
| [require-type](docs/rules/require-type.md)                                 | require the `type` property be present.                 |    | 🔧 |

### Prohibit properties

This group of rules allows you to prohibit certain top-level properties, which are recognized by Composer but normally should not be set in `composer.json`.

| Name                                                             | Description                                       | 💼 | 🔧 |
| :--------------------------------------------------------------- | :------------------------------------------------ | :- | :- |
| [prohibit-default-branch](docs/rules/prohibit-default-branch.md) | require the `default-branch` property be omitted. | ✅  | 🔧 |
| [prohibit-dist](docs/rules/prohibit-dist.md)                     | require the `dist` property be omitted.           | ✅  | 🔧 |
| [prohibit-include-path](docs/rules/prohibit-include-path.md)     | require the `include-path` property be omitted.   | ✅  |    |
| [prohibit-source](docs/rules/prohibit-source.md)                 | require the `source` property be omitted.         | ✅  | 🔧 |
| [prohibit-target-dir](docs/rules/prohibit-target-dir.md)         | require the `target-dir` property be omitted.     | ✅  |    |
| [prohibit-version](docs/rules/prohibit-version.md)               | require the `version` property be omitted.        | ✅  | 🔧 |

<!-- end auto-generated rules list -->

## Security

Need to report a security vulnerability? Go to [https://automattic.com/security/](https://automattic.com/security/) or directly to our security bug bounty site [https://hackerone.com/automattic](https://hackerone.com/automattic).

## License

eslint-plugin-composer-json is licensed under the [MIT License](./LICENSE.txt)

