<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/readme/header-dark.png">
    <img src=".github/readme/header-light.png" alt="Flute" width="100%">
  </picture>
</p>

<h3 align="center">Self-hosted CMS for game server communities</h3>

<p align="center">
  <img src="https://img.shields.io/badge/version-2.0-fb691e?style=flat-square" alt="Version 2.0">
  <img src="https://img.shields.io/badge/php-8.2%2B-777bb4?style=flat-square" alt="PHP 8.2+">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-PolyForm%20Shield%201.0-555?style=flat-square" alt="License: PolyForm Shield 1.0"></a>
  <a href="https://docs.flute-cms.com/en/start/install"><img src="https://img.shields.io/badge/docs-docs.flute--cms.com-fb691e?style=flat-square" alt="Documentation"></a>
  <a href="https://community.flute-cms.com"><img src="https://img.shields.io/badge/community-forum-555?style=flat-square" alt="Community"></a>
  <a href="https://flute-cms.com/market"><img src="https://img.shields.io/badge/marketplace-modules%20%26%20themes-555?style=flat-square" alt="Marketplace"></a>
</p>

<p align="center">
  <a href="https://flute-cms.com">Website</a> · <a href="https://flute-cms.com/market">Marketplace</a> · <a href="README.ru.md">Русский</a>
</p>

Flute is a free CMS for game server communities, and it runs on your own hosting. One engine gives you a site with live server status, a shop, a forum and the admin panel behind all of it. You put pages together in a visual editor, and modules and themes from the marketplace add what is missing.

<p align="center">
  <a href="https://docs.flute-cms.com/en/"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/btn-docs-en-dark.png"><img src=".github/readme/btn-docs-en-light.png" alt="Documentation" width="300"></picture></a>
  <a href="https://community.flute-cms.com"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/btn-community-en-dark.png"><img src=".github/readme/btn-community-en-light.png" alt="Community" width="300"></picture></a>
  <a href="https://community.flute-cms.com/forum"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/btn-forum-en-dark.png"><img src=".github/readme/btn-forum-en-light.png" alt="Forum" width="300"></picture></a>
  <a href="https://community.flute-cms.com/translate"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/btn-translate-en-dark.png"><img src=".github/readme/btn-translate-en-light.png" alt="Translations" width="300"></picture></a>
  <a href="https://community.flute-cms.com/issues"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/btn-bugs-en-dark.png"><img src=".github/readme/btn-bugs-en-light.png" alt="Bug reports" width="300"></picture></a>
  <a href="https://discord.gg/BcBMeVJJsd"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/btn-discord-en-dark.png"><img src=".github/readme/btn-discord-en-light.png" alt="Discord" width="300"></picture></a>
</p>

> [!NOTE]
> Development happens on the `early` branch. The `main` branch holds stable releases.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/readme/home-dark.webp">
  <img src=".github/readme/home-light.webp" alt="Home page of a multi-game community in the standard theme">
</picture>

<p align="center"><sub>Northside, a made-up community with CS2 and Minecraft servers, on the standard theme.</sub></p>

## What's inside

### Each project looks like itself

Six themes ship with the engine, the standard one and five made for games. The animation shows three made-up communities: a Minecraft server, a CS2 project and a hub for several games.

<img src=".github/readme/studio-themes.gif" alt="Three sites built on Flute" width="100%">

### Pages are edited on the page

Click a block and change it in the panel on the left, and the preview follows as you type. Colours, fonts and the light and dark scheme live in the same editor.

<img src=".github/readme/studio-edit.gif" alt="Editing a slide in Studio" width="100%">

### Servers with live online

Source (CS2, CS:GO, TF2), GoldSrc and Minecraft servers show the map, the players and a connect button. Players filter by mode and copy the address in one click.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/readme/servers-dark.webp">
  <img src=".github/readme/servers-light.webp" alt="Server monitoring page" width="100%">
</picture>

### A shop with a site balance

Players top up through payment gateways built on Omnipay and spend the balance on ranks, kits and cases.

<img src=".github/readme/theme-classic.webp" alt="A CS2 community with cases on the home page" width="100%">

### One admin panel

The dashboard shows what needs attention, and ⌘K finds any player, role, setting or section. Roles and permissions, analytics and one-click updates are here too.

<img src=".github/readme/admin-tour.gif" alt="A pass through the admin panel" width="100%">

### Installs from the browser

The web installer walks you through FASTPANEL, ispmanager, HestiaCP, cPanel, Plesk or a plain server over SSH.

<img src=".github/readme/installer.webp" alt="Install wizard" width="100%">

## Quick start

```bash
git clone https://github.com/flute-cms/cms.git && cd cms
composer install
php flute serve
```

Then open `http://127.0.0.1:8088` and the installer takes it from there.

## Documentation

Getting started: [requirements](https://docs.flute-cms.com/en/start/requirements) · [installation](https://docs.flute-cms.com/en/start/install) · [Docker](https://docs.flute-cms.com/en/start/docker) · [first steps](https://docs.flute-cms.com/en/start/first-steps)

Development: [architecture](https://docs.flute-cms.com/en/dev/architecture) · [modules](https://docs.flute-cms.com/en/dev/modules) · [CLI](https://docs.flute-cms.com/en/reference/cli) · [adapting a 1.x module to 2.0](https://docs.flute-cms.com/en/modules/adapting-to-2-0) · [community](https://docs.flute-cms.com/en/community)

## Community and feedback

Bug reports, ideas and translations go to [community.flute-cms.com](https://community.flute-cms.com). GitHub issues and pull requests are not read, so a report filed there gets no answer.

| You have | Post it here |
|---|---|
| A bug | [Bugs](https://community.flute-cms.com/issues). Include the steps, your Flute and PHP versions and what you expected |
| An idea or a question | [Forum](https://community.flute-cms.com/forum) |
| A wrong string or a missing language | [Translations](https://community.flute-cms.com/translate) |
| A module or a theme to share or sell | [Marketplace](https://flute-cms.com/market) |
| A question for a quick answer | [Discord](https://discord.gg/BcBMeVJJsd) |

Found a fix in the code? Put the patch into the bug report.

Writing a module or a theme? The coding rules live in nested `AGENTS.md` files: start with [`AGENTS.md`](AGENTS.md) and the [module guide](https://docs.flute-cms.com/en/dev/modules).

## Security

If you discover a security vulnerability, please email [flamesworkk@gmail.com](mailto:flamesworkk@gmail.com). Do not post it in bug reports or on the forum: those are public. All security issues will be addressed promptly.

## Games

A plugin on the game server connects it to the site through GameLink: it sends online players, stats and sanctions, runs site commands such as bans and granting privileges, and lets players link their account and open the site menu in game.

<p align="center">
  <a href="https://github.com/Flute-CMS/flute-cs2"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-cs2-en-dark.png"><img src=".github/readme/game-cs2-en-light.png" alt="Counter-Strike 2" width="300"></picture></a>
  <a href="https://github.com/Flute-CMS/flute-source"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-source-en-dark.png"><img src=".github/readme/game-source-en-light.png" alt="Source games" width="300"></picture></a>
  <a href="https://github.com/Flute-CMS/flute-cs16"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-cs16-en-dark.png"><img src=".github/readme/game-cs16-en-light.png" alt="Counter-Strike 1.6" width="300"></picture></a>
  <a href="https://github.com/Flute-CMS/flute-gmod"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-gmod-en-dark.png"><img src=".github/readme/game-gmod-en-light.png" alt="Garry's Mod" width="300"></picture></a>
  <a href="https://github.com/Flute-CMS/flute-rust"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-rust-en-dark.png"><img src=".github/readme/game-rust-en-light.png" alt="Rust" width="300"></picture></a>
  <a href="https://github.com/Flute-CMS/flute-samp"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-samp-en-dark.png"><img src=".github/readme/game-samp-en-light.png" alt="SA-MP" width="300"></picture></a>
  <a href="https://github.com/Flute-CMS/flute-fivem"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-fivem-en-dark.png"><img src=".github/readme/game-fivem-en-light.png" alt="FiveM" width="300"></picture></a>
  <a href="https://github.com/Flute-CMS/flute-minecraft"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-minecraft-en-dark.png"><img src=".github/readme/game-minecraft-en-light.png" alt="Minecraft" width="300"></picture></a>
</p>

## License

Flute is licensed under the [PolyForm Shield License 1.0.0](LICENSE). You may use, change and run it for your own projects, including commercial ones. You may not use it to build a product or service that competes with Flute.

### Bundled icon sets

| Set | License |
| --- | --- |
| [Solar](https://www.figma.com/community/file/1166831539721848736) by 480 Design | [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/) |
| [Phosphor Icons](https://phosphoricons.com) | MIT |
| [Lucide](https://lucide.dev) | ISC |
| [Tabler Icons](https://tabler.io/icons) | MIT |
| [Font Awesome Free](https://fontawesome.com) | CC BY 4.0 (icons) |
| [Simple Icons](https://simpleicons.org) | CC0 1.0 |

---

<p align="center">Created by <a href="https://github.com/FlamesONE">Flames</a></p>
