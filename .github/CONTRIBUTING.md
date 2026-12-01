# Contributing to Flute CMS

Flute takes feedback on its community site, not on GitHub. Issues and pull requests here are not read.

| You have | Post it here |
|---|---|
| A bug | [Bugs](https://community.flute-cms.com/issues). Include the steps, your Flute and PHP versions and what you expected |
| An idea or a question | [Forum](https://community.flute-cms.com/forum) |
| A wrong string or a missing language | [Translations](https://community.flute-cms.com/translate) |
| A module or a theme | [Marketplace](https://flute-cms.com/market) |
| A question for a quick answer | [Discord](https://discord.gg/BcBMeVJJsd) |

Found a fix in the code? Put the patch into the bug report.

A security vulnerability goes to [flamesworkk@gmail.com](mailto:flamesworkk@gmail.com), never to a public report.

## Writing a module or a theme

```bash
git clone https://github.com/flute-cms/cms.git
cd cms
composer install
php flute serve
```

- Rules live in nested `AGENTS.md` files. Start with [`AGENTS.md`](../AGENTS.md), then the one closest to the file you touch.
- Module guide: [docs.flute-cms.com/en/dev/modules](https://docs.flute-cms.com/en/dev/modules).
- Before you publish, run `composer test` (lint, format check, PHPStan, PHPUnit).

## License

By sending a patch you agree that it is licensed under the project's [license](../LICENSE) and that the project owner may relicense it, including under other terms in later versions.
