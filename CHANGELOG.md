# Changelog

Notable changes of the engine, newest first. Modules and themes keep their own
changelogs on the [marketplace](https://flute-cms.com/market).

## [Unreleased]

## [2.0.0]

Moving from 1.x: [adapting a module to 2.0](https://docs.flute-cms.com/en/modules/adapting-to-2-0).
Modules and themes written for 1.x do not run on 2.0 without changes.

### Added

- **Studio**, a visual editor at `/studio`: pages, header and footer are edited in place, with versions, share links and a check before publishing.
- **GameLink**: a plugin on the game server sends events and takes commands over signed HTTPS, without open ports.
- **Discord and Telegram bots** with one shared set of commands.
- **Moderation**: the staff desk, queues, reports and write restrictions.
- **REST API** with OAuth, scoped keys and an OpenAPI description.
- **Web installer** with guides for FASTPANEL, ispmanager, HestiaCP, cPanel, Plesk and a plain server, and `./install.sh` for Docker.
- **Servers from a hosting panel**: import from Pterodactyl, PufferPanel, AMP, Multicraft, Nitrado and others.
- **Signed updates**: every release is checked against an ed25519 signature before it is applied.
- **Languages**: 15 in the box; a site can add its own, translate it in the admin panel and take finished translations from the community.
- **Flute AI**, optional: an assistant in Studio and the admin panel, installed as a module.
- `php flute serve` (also `composer dev`): a local server on FrankenPHP when it is available, on PHP's own otherwise.

### Changed

- PHP 8.2 or newer is required.
- The admin panel and the standard theme are rebuilt on one component kit.
- Icons are Solar throughout; icons picked by site owners keep working.
- The license is [PolyForm Shield 1.0.0](LICENSE).
- Deployment files live in `docker/`, and the base file is `compose.yaml`. Rename a local `docker-compose.override.yml` to `compose.override.yaml`: Compose silently ignores the old name.

### Removed

- The page builder with its tables, permissions and `builder:*` commands. Studio replaces it.
- Third-party scripts nothing loaded any more: Swiper, EasyMDE, Shepherd, Notyf, flatpickr, Tom Select, confetti and the GridStack styles. A theme or module that used one ships its own copy.
