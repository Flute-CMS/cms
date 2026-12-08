# Changelog

Notable changes of the engine, newest first. Modules and themes keep their own
changelogs on the [marketplace](https://flute-cms.com/market).

## [Unreleased]

## [2.0.2-beta.1]

### Fixed

- The Players list in the admin opens again on sites with many accounts. With the database tables in a different encoding than the connection, the list read every account against every linked player and ran into a 504 at around 18 000 accounts; on some MySQL 8 setups it failed with "Illegal mix of collations" instead.
- A link followed by an icon, such as "All cases →", keeps the space between the words and the arrow.

## [2.0.1]

### Added

- YouTube and Kick sign-in.
- CSHOST as a source of game servers.
- Read-only site mode for demonstration sites.
- Social links in the footer can be reordered: drag a row in the structure editor or use Up and Down in its menu. The site footer and emails follow that order.
- A Flute AI approval card offers "Allow for this answer": the same tool then runs without asking again until the answer ends.

### Changed

- Social sign-in drivers follow the providers' current docs: X on OAuth 2.0, GitLab and LinkedIn on OpenID Connect, Facebook on the current Graph API. Each provider has step-by-step setup instructions.
- Dependencies are updated, Composer 2.11.3 with its security fixes among them.

### Fixed

- New players can sign up through Steam, Discord and other services again. Once the site had cached its list of sign-in services, a first sign-in failed with a database error.
- Signing in with Discord, Steam or another service no longer ends in "Unknown error" when the site can't complete it, for example when the app keys are missing or the server can't reach the service. Visitors are told the sign-in is set up wrong and to tell the administrator, who also sees the reason.
- Apple sign-in works again, and Steam sign-in works on a site behind an HTTPS proxy.
- With "sign in only in a pop-up" turned on, the /login address still opens the full sign-in page, so you can sign in even when the theme's header has no sign-in button.
- A player takes its account's name whenever the account is saved, from the profile or the admin. Players still showing an old login or Steam name catch up on the next save.
- Exporting a user's data from the admin downloads the archive at once. The download works only in the admin session that started it, and only for an admin allowed to edit that user.
- The site owner sees every role in the role editor, their own top role too.
- Removing a role from a user no longer loses the audit record, and a notification no longer re-saves its user.
- Studio: changing the site colours or corner radius no longer fails with "the server did not respond" on Apache with mod_fcgid (shared hosting).
- Flute AI scripts work on released sites: the PHP parser now ships with Flute.
- On PostgreSQL, the payment proof clean-up, the media usage scan and the journal search no longer fail.
- GameLink calls from a game server work while the site is closed for maintenance.
- A Discord bot without the Manage Roles permission logs one warning instead of an error for every role.
- The server scan reads SwiftlyS2's `database.jsonc` and finds the database of plugins that name it as `DatabaseConnection` or build the name in (Admins, WeaponSkins, CS2_Admin, T3-Admin).
- The X (Twitter) sign-in steps say the app has to be added to a project; without it X refuses the sign-in with `client-not-enrolled`.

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
