# Changelog

Notable changes of the engine, newest first. Modules and themes keep their own
changelogs on the [marketplace](https://flute-cms.com/market).

## [Unreleased]

## [2.1.4]

### Fixed

- A new site could not be installed from 2.1.2 or 2.1.3: the installer stopped at 14%, on preparing the database. Sites that were updated to these versions are not affected. An install that stopped there continues once the files are replaced.
- A large private file, such as a match demo, no longer fails to download on hosting with PHP output buffering: it is sent in parts instead of being read into memory whole.

## [2.1.3]

The stable release of 2.1.3. It includes everything from 2.1.3-beta.1 and 2.1.3-beta.2 listed below. Modules and themes made for 2.0 work with it as they are.

### Fixed

- The download of an engine update goes on when its page is left in a background tab. Before, it stood still until the tab was opened again. If the site stops answering during the download, the page now says so and shows the error code.
- "Remember me" survives a browser update. With "Sign out when the browser changes" on, the site compared the browser together with its version, so every update silently signed people out. Another browser or device is still refused.
- The download of an engine update no longer stands still on servers whose nginx puts a long cache lifetime on every answer (`expires max`). A site already stuck on such a server gets through by reloading the update page a few times.
- On the same servers module installs, the payment window, the first-run installer and live parts of the admin no longer show an old answer from the browser's cache.
- A rollback that could not finish is tried again by the site itself every five minutes, and the update page has a Retry button. Before, the site stayed in maintenance until someone ran a command on the server.
- Studio shows the blocks of a page on servers with nginx's default buffers. Before, the list of blocks and the block settings stayed empty there once a page had about a dozen blocks. If a page's blocks cannot be read, the panel now says so and offers to try again.
- Pages carried over from 1.x show their text again when it was saved per language. Before, such a block printed raw `{"ru":"…"}`.
- Pages with a live chat or timers no longer slow down because of the cookie notice.
- The header and the side menu no longer blink on every page change in Firefox, and the loading bar no longer flashes on background refreshes.
- Links to other sites in the profile menu open as ordinary pages.
- Names with `_` inside are shown as they are in notification pop-ups.
- Profile effects stay visible with "reduce motion" on: without the intro and replays.

### Added

- Search engines get more about a page: collections, articles, products and FAQ are marked up, a page built in Studio lists only the languages it is fully translated into, and service addresses are closed from indexing.
- The starter home page comes with an English translation and a picture in its first block.

### Changed

- Feature cards without pictures and the FAQ block have a new default look: open columns and rows instead of plates.
- Side menu items without an icon get a `#` mark, and the current page is marked on the edge of the menu.
- The AI chat in the admin folds long reasoning.
- Predis 3.9.0 and nette/php-generator 4.2.7 close security issues found in their previous versions.

## [2.1.3-beta.2]

Early build of 2.1.3. Also includes everything from 2.1.3-beta.1.

### Fixed

- The download of an engine update no longer stands still on servers whose nginx puts a long cache lifetime on every answer (`expires max`). A site already stuck on such a server gets through by reloading the update page a few times.
- On the same servers module installs, the payment window, the first-run installer and live parts of the admin no longer show an old answer from the browser's cache.
- A rollback that could not finish is tried again by the site itself every five minutes, and the update page has a Retry button. Before, the site stayed in maintenance until someone ran a command on the server.
- Studio shows the blocks of a page on servers with nginx's default buffers. Before, the list of blocks and the block settings stayed empty there once a page had about a dozen blocks. If a page's blocks cannot be read, the panel now says so and offers to try again.
- Pages carried over from 1.x show their text again when it was saved per language. Before, such a block printed raw `{"ru":"…"}`.
- Pages with a live chat or timers no longer slow down because of the cookie notice.
- The header and the side menu no longer blink on every page change in Firefox, and the loading bar no longer flashes on background refreshes.
- Links to other sites in the profile menu open as ordinary pages.
- Names with `_` inside are shown as they are in notification pop-ups.
- Profile effects stay visible with "reduce motion" on: without the intro and replays.

### Added

- Search engines get more about a page: collections, articles, products and FAQ are marked up, a page built in Studio lists only the languages it is fully translated into, and service addresses are closed from indexing.
- The starter home page comes with an English translation and a picture in its first block.

### Changed

- Feature cards without pictures and the FAQ block have a new default look: open columns and rows instead of plates.
- Side menu items without an icon get a `#` mark, and the current page is marked on the edge of the menu.
- The AI chat in the admin folds long reasoning.
- nette/php-generator 4.2.7 closes a security issue left in 4.2.6.

## [2.1.3-beta.1]

Early build of 2.1.3.

### Fixed

- The download of an engine update goes on when its page is left in a background tab. Before, it stood still until the tab was opened again. If the site stops answering during the download, the page now says so and shows the error code.
- "Remember me" survives a browser update. With "Sign out when the browser changes" on, the site compared the browser together with its version, so every update silently signed people out. Another browser or device is still refused.

### Changed

- Predis 3.9.0 and nette/php-generator 4.2.6 close security issues found in their previous versions.

## [2.1.2]

The stable release of 2.1.2. It includes everything from 2.1.2-beta.1 and 2.1.2-beta.2 listed below. Modules and themes made for 2.0 work with it as they are.

### Fixed

- Home page templates and new servers no longer fail on hostings that create databases in the old latin1 encoding. The installer switches such a database to utf8mb4, and the update converts the tables of a site that already runs on one. Before, a template answered "The starter could not be applied", and a server with a Cyrillic or Georgian name was not saved.
- When the database refuses to save something, the log now says why. Before, the write was lost without a trace.
- An update started from the admin panel is no longer rolled back when the site's cron steps in halfway on a server where PHP keeps old code in memory (`opcache.validate_timestamps=0`).
- An address with a list where a single value is expected, such as `?page[]=1`, answers "Bad request" instead of an error page and is not counted as a crash.
- When the server cannot refresh a cached page in the background, the reason goes to the log instead of being reported as a crash each time.
- Checking a request limit could fail for a new visitor if the daily cleanup ran at the same moment.
- Payment logos no longer cause an error on hostings with `open_basedir`.

### Changed

- Guzzle, Illuminate, Monolog, PHP-DI, the AWS SDK and other libraries are updated to their latest compatible versions.

## [2.1.2-beta.2]

Early build of 2.1.2. Also includes everything from 2.1.2-beta.1.

### Fixed

- A home page that was created but not published yet opens in Studio. Before, `/` kept showing the "This page is empty for now" card, so a home page made from a template looked as if it had not been created.
- On a site without a home page, Studio opened at `/` offers to create one or start from a template, instead of calling the empty page a built-in section.
- Blocks added to an empty page no longer land inside the narrow "This page is empty for now" card, where their text was squeezed to a letter per line.
- When a template cannot be applied, the message is shown in the template window and tells the site owner the reason. The log keeps the full error.
- A template picks the live page at its address, even when another page's draft names the same address. Before, applying it failed.

### Security

- The database layer refuses a condition whose operator came as SQL text, and an empty group of conditions no longer drops the filter from a query. JSON paths are escaped on every database. These are the fixes of cycle/database 2.23.3 to 2.24.2, carried into the bundled copy.
- Predis 3.8.2 and Carbon 3.17.0 for the 2026-12-25 and 2026-12-26 advisories.

## [2.1.2-beta.1]

Early build of 2.1.2. Also includes everything from 2.1.1.

### Fixed

- Moving between pages no longer shows the new page without its styles for a moment. The page is drawn once the styles it brings have loaded; if they take longer than two seconds, it is drawn anyway.

## [2.1.1]

The stable release of 2.1.1. It includes everything from 2.1.1-beta.1 and 2.1.1-beta.2 listed below. Modules and themes made for 2.0 work with it as they are.

### Changed

- The AI panel can answer fast or at the usual speed. Pick it in the composer menu next to the access mode; the menu also shows how many free fast answers are left this month.
- AI usage moved from the top bar into the composer: a ring shows how much of the month's limit is used, and a click on it opens the plan with the fast answers next to the limit.
- Release images are also published to Docker Hub as `flamesina/flute-cms`.

### Security

- Guzzle 7.19.1 and PSR-7 2.13.8 for the 2026-12-17 Guzzle advisory.
- Symfony 7.4.27 and nette/php-generator 4.2.5 for the 2026-12-16 advisories.

## [2.1.1-beta.2]

Early build of 2.1.1. Also includes everything from 2.1.1-beta.1.

### Fixed

- In Studio's colour picker the colour code field looks like a field again, so a code like `CCFF01` can be pasted straight into it.
- Players no longer get the "Staff" mark just because their role has some rights. Until staff roles are chosen in the staff settings, only roles with admin or moderation rights count as staff.
- The "Owners" column of frames, effects and name styles counts people who wear a free item, not only those who bought one.

## [2.1.1-beta.1]

Early build of 2.1.1.

### Changed

- When you turn down an AI step, you can say what to do instead. The assistant gets your note and tries another way.
- If you edit an earlier message in the AI panel after the assistant has already changed the site, the panel asks whether to undo those changes or keep them.
- The unused context meter is gone from the AI panel.

## [2.1.0]

The stable release of 2.1.0. It includes everything from 2.1.0-beta.1 to 2.1.0-beta.6 listed below. Modules and themes made for 2.0 work with it as they are.

### Fixed

- Debug mode turns off with its switch even when "Addresses that see error details" is filled in. Before, those addresses kept seeing detailed errors until they were removed from the list.
- When Flute AI asks for the password before running with full access and the password is not confirmed, the run ends at once and says how to go on. Before, it waited for several minutes.
- A step cut off by "Stop" in the AI panel shows its result once the server finishes it, instead of staying "Interrupted". A stopped run says what was saved and can be resumed with "Continue".
- Runs still going in the background are listed in the AI panel's archive, and a click opens the conversation they belong to.
- Scheduled AI tasks can be edited, and deleting one asks first. The pause button shows what a click does.
- Undoing a setting the AI assistant changed works for settings stored in another section's file, the site name among them.
- Links to records in a table inside an AI answer stay clickable, and a number such as "50." at the end of a sentence no longer turns into a list.
- The AI limit estimate uses the right plural forms for page builds and short tasks in every language.
- Attaching a file that is not an image to an AI message shows a message instead of doing nothing.
- The AI button of a text field translates into the languages of the site, never over one tab of a multilingual field. CSS, keyword, robots.txt and token fields no longer have an AI button.
- Page previews in the site search no longer try to load a picture that has no address.
- The admin bell no longer shows "0" after everything is read or cleared.
- The schedule form in the AI side panel has proper Save and Cancel buttons, and "Once a week" and the weekday fit their fields. Deleting a task asks with a "Delete task" button, and an emptied form is no longer outlined in red after a save.
- The waiting mark on an AI approval card is no longer cut to one letter.
- The AI panel and the dashboard switch from afternoon to evening greetings at the same hour.
- The debug mode notice has its spelling fixed in Russian and Ukrainian.
- A site installed in a folder named `/app/` (as in many Docker images) no longer breaks script paths that contain `/app/` inside them.

## [2.1.0-beta.6]

An early build of 2.1.0. It includes everything from 2.1.0-beta.5.

### Fixed

- The button that confirms a protected action through a social network works in Chrome. In 2.1.0-beta.5 the browser stopped the form on its way to the network's page, and nothing happened after the click.
- A module update keeps what its migration changed on a site whose folder is reached through a symlink as well.
- The role editor, the permission picker and a new role no longer show permissions of a removed module under their raw names. Roles, API keys and pages keep those grants through a save, so reinstalling the module brings them back.
- "Clear all" in the admin bell stays cleared. An alert comes back only when it changes, for example when the number of items waiting for attention changes. New alerts still arrive.
- The admin alert scan and the permission catalog check no longer run on every request when the cache cannot be written.
- The install wizard no longer logs warnings about the module manager and the container on every page.
- The AI panel shows why a run was refused before it started, for example when the owner closes the sign-in confirmation, instead of an empty error.

## [2.1.0-beta.5]

An early build of 2.1.0. It includes everything from 2.1.0-beta.4, which was not rolled out to sites.

### Security

- Confirming a protected action through a social network starts only from the button on the page. In 2.1.0-beta.4 a plain link started it too, so a page elsewhere could open the confirmation in the visitor's browser without a click on the site.
- predis 3.8.1 with its security fix.

## [2.1.0-beta.4]

An early build of 2.1.0. It includes everything from 2.1.0-beta.3.

### Fixed

- A module update no longer takes back a change its own migration has just made. When an update widened a column, the engine could compare the database with the module's previous code, still loaded in the same request, and narrow the column again: saving then failed with "Data too long". A module that was hit needs its next update to put the column right.
- An account that signs in only through a social network, with no password and no two-factor code, can confirm a protected action again. The "Confirm the action" window offered nothing but "Cancel"; it now asks to sign in through the linked network once more and returns to the page. Another account of that network opens nothing.
- A redirect keeps the cache lifetime its controller set. The engine treated every redirect as a page and added `no-cache`, so the browser asked the site again for each file a module serves through a signed link.
- An error in one deferred section of a page no longer takes the other sections with it.
- `php flute optimize` reads the folders of every module again, so files put into a module by hand show without a new version.
- The marketplace says which PHP versions paid modules run on when the site's version is outside them, instead of a generic failure.

### Changed

- "About the system" in the admin panel has a short text for a bug report: the versions of the engine, PHP, the database, the theme and the modules, with nothing that names the site.

## [2.1.0-beta.3]

An early build of 2.1.0. It includes everything from 2.1.0-beta.2.

### Fixed

- An announcement, the site search and whatever a module adds to every page (falling snow, for one) no longer go missing after a click on a menu link or after typing the address in the browser. A page the browser loaded ahead of the click came without them, and that copy was the one shown.
- The cache of pages for guests no longer fills the disk. Every address with its own query string left two copies of the page behind, and they stayed until the daily cleanup: a few thousand such visits a day took gigabytes on a hosting plan with a small quota. A page is now kept once and removed a minute after it stops being served.

## [2.1.0-beta.2]

An early build of 2.1.0. It includes everything from 2.1.0-beta.1.

### Fixed

- A Telegram bot behind a proxy answers commands again after the update. The bot now switches to fetching messages on its own: it removes a webhook left from before, where earlier it waited for "Check again" and stayed silent in the meantime.
- The bot answers within seconds instead of up to a minute later: one scheduler run keeps listening for about 50 seconds.
- The Telegram page says when messages are not being fetched, with the time of the last try and the error. Before, a failing bot looked healthy as long as the scheduler ran.

### Security

- Guzzle 7.18.0, guzzlehttp/psr7 2.13.7 and Composer 2.11.4 with their security fixes.

## [2.1.0-beta.1]

An early build of 2.1.0. Modules and themes made for 2.0 work with it as they are: nothing to change.

### Security

- A redirect saved over the API can only lead to a page address or a web link. A `javascript:` target is refused, and one already stored is ignored instead of running in the visitor's browser.
- The "Moderator" role template no longer grants the child rights of sensitive permissions, so it matches its description "everything except money and site settings". "Junior moderator" no longer grants AI assistant or money rights.
- Turning on "Full access (owner)" for a role that already has members asks for confirmation and names how many people get it. The switch is marked as dangerous.
- An API key mask shows the last 4 characters of the real key, such as `••••1ee8`, instead of the end of its hash. Older keys show dots only.
- A new webhook shows its signing secret once, in a card with a copy button. Before, the secret was never shown. Webhooks also gained "Change signing secret".
- A new OAuth application, or one whose secret was changed, shows the secret once together with the client ID. Before, it was not shown at all.
- The one-time secret card for API keys, OAuth applications and webhooks asks before you close it without copying, and the browser warns when you close the tab.
- Webhook addresses must start with `https://`. An address in a private network is refused with a translated message on both the create and edit forms.
- Promo codes accept only Latin letters, digits, hyphens and underscores, and the API now enforces the same rule as the form.

### Fixed

- Icons no longer disappear after an update uploaded as an archive over the site. The archive carried an icon file from the developer's site that replaced the site's own, and the browser kept the broken copy for a year. Icons now live in `public/assets/sprites/`, which no archive contains, and the old files are removed on their own.
- A Telegram bot that reaches Telegram through a proxy now fetches messages itself once a minute instead of waiting for Telegram to deliver them, which on such hosting arrived an hour late or never. Press "Check again" on the bot page to switch an existing bot.
- Players behind one shared address (a club, a dorm) are no longer locked out of signing in after five tries a minute between them. One address now gets 30 tries a minute, and each account still gets 5.
- A new player signing in through Steam, Discord or another service no longer hits a database error in the cases the 2.0.1 fix missed. If the account still can't be saved, the player is asked to tell the administrator instead of seeing "Unknown error", and the administrator sees the reason.
- The countdown on the maintenance page shows days when the work lasts longer than a day: 47 hours now read as 1 day 23 hours instead of 47 hours.
- The Players list in the admin marks as staff only the roles the staff desk counts: the roles picked in its settings, or else any role with a right. A role carried over from 1.x with a priority but no rights no longer marks every player as staff.
- The CS2 plugin setup command in the admin gives the site without `https://`, so it works in hosting consoles that strip the quotes.
- After a cache clear, pages no longer fail with a 500 while several visitors open them at once: one worker compiles each template and the others wait for its file.
- The Telegram bot recognizes people who linked Telegram as a sign-in method in their profile, including links carried over from 1.x. Before, /profile and the other personal commands asked them to link an account that was already linked.
- The Telegram bot behind a proxy gives each request more time to connect. With a distant proxy the old two seconds often ran out, and after a few such failures the site stopped talking to Telegram for a minute at a time.
- The Telegram bot check in the admin warns when Telegram failed to deliver messages to the site in the last hour, and shows its error. Telegram retries those messages less and less often, which is why the bot answered minutes or an hour late.
- The text editor's selection toolbar no longer covers the editor's own toolbar. When there is no room above the selection, it opens below. "Ask AI" now sits at the end of that toolbar, so it no longer covers the text or the Paragraph and Heading list.
- Deleting an account makes the password fields required, so the browser stops the form before the confirmation dialog instead of after it.
- After signing up, a new player landed on a 404. A signed-in visitor who opens /login, /register or /forgot-password is now sent to the home page.
- The sign-up form showed field errors one at a time. All of them now appear at once, and a password mismatch is shown under the confirmation field in every form that has one.
- The settings dialog lost unsaved changes when closed with Escape, a click outside or the cross. It now asks first, as the close button already did.
- Notifications sent by an administrator arrived in the sender's language. They now show in the reader's language, with the stored text as a fallback.
- The "New" notifications tab showed already read items after it was opened again, and never showed its empty state.
- The mobile notifications panel could open nearly empty.
- The email confirmation badge showed on profiles even on sites that don't ask for confirmation.
- Floating buttons covered the forms on the sign-in, sign-up, reset and confirmation pages. They are hidden there now.
- Links and buttons such as "Log in" and "Forgot password?" had no visible focus ring when used from the keyboard.
- The "Top-up" button disappeared from the finance settings and from the top-up buttons on the site when no payment gateway was connected. It stays, and the top-up page explains that payments aren't set up yet.
- Opening the top-up page (/lk) directly returned a 404.
- A settings link to the balance tab opened the wrong tab.
- The refund switch "through the payment gateway" showed for a gateway that wasn't connected. It now shows only for a working one.
- Searching invoices found only transaction and gateway IDs. It now finds the buyer's name or login too.
- Numbers outside the allowed range in the site settings were saved silently with a green toast. The error now shows at the field, and number settings such as comment length, upload limits, fees and transfer amounts have proper limits.
- A page whose address belongs to a built-in section, such as /rules, was saved without warning. The first save now warns that the page will only replace the section's title and description.
- Page addresses were transliterated wrongly: "Тестовая" became `testovaa`. It is now `testovaya`.
- A redirect to a deleted or draft page showed as working. It now reads "Leads to a missing page" or "Leads to a draft", and a "Needs attention" tab lists such redirects.
- Redirect addresses with spaces were accepted.
- The Languages and Interface tabs counted untranslated text differently, so a language could show 100% with a phrase missing. Both use one rule now.
- The "Wrong language" filter gave a different count depending on the admin's language.
- The AI pop-up in Studio slid under the inspector tabs.
- The legal documents editor inserted raw keys such as `{site_name}`. It now shows "Site name" and keeps the key in the text.
- The server wizard lost its answers when "Check connection" was pressed: a parallel request or a second window could bring back an old copy. Each wizard now keeps its own draft and check result, and warns when they are lost instead of quietly going back to step 1.
- The "Checking…" indicator in the server wizard could spin forever.
- "Issue token" for GameLink could return a 403 and do nothing when the password prompt had been lost on a page refresh. A lost prompt now counts as cancelled and a new one opens.
- A GameLink token could vanish the first time it was shown. It is now kept for 10 minutes, so a slow or repeated opening of the window still shows it with the command.
- Renaming a server didn't update the page header.
- A server or player that doesn't exist returns a 404 with a "not found" state instead of an empty page.
- The "Open log" button on a server card showed every server's records.
- The 24-hour peak on stat cards could be lower than the current value.
- The "Punish player" dialog said "Nobody found" while the search field was empty. It now lists players by last visit.
- The punishment dialog opened on the harshest option. It now starts on the mildest one, and a custom term starts at 1 day instead of "forever".
- Report titles on the staff desk showed in the language of the person who sent them.
- Creating a role with an empty name showed only a red border, with no message in the open window.
- Some English role permissions and the Moderation group had no translation.
- The Flute key banner showed on every admin page. It now shows on the dashboard only.
- A wrong link or email in an admin form gets a plain message instead of "Invalid value", and a form shows every field error at once, required pickers included.
- Focus stayed on the page behind a newly opened dialog and could jump to the content under it. It now goes to the first field, stays inside the dialog and returns to the button that opened it.
- About system showed `0.0.0.0` as the host when the server listened on all addresses, and mentioned PHP-FPM on servers that don't use it.
- The error log in the admin pointed at compiled Blade files. They now show the source template, with paths relative to the site root.
- A data transfer draft or a checked dry run showed planned numbers as if the data had already moved. They are now marked as a plan.

### Changed

#### Site

- A guest on a closed page can sign in right there and is returned to that page, instead of seeing a large 401.
- A wrong login or password marks both fields and shows the message under the password. A lockout says when to try again, for example "in 10 minutes".
- When password reset by email is off, "Forgot password?" opens a short note to contact the site staff, with the site's social links.
- The profile editor shows labels on its tiles, previews name changes live, keeps one width and no longer paints the name grey for a role without a colour.
- Accounts that must confirm their email get a "Send email" button on the Account tab.
- The open settings tab is kept in the address, so a reload or a shared link opens the same tab.
- The bell opens the full list when there is nothing unread. Same alerts no longer pile up, and the welcome notification suggests adding an avatar and linking a game account.
- For signed-in visitors the home page hides a "Join" button that leads to sign-in or sign-up.
- On phones the sign-in form fits on the first screen, the cookie banner is smaller, and header buttons get a 44 px tap area.
- Balances use one number format for the reader's language everywhere.
- Accessibility: dialogs, header buttons and the mobile logo have proper names for screen readers.

#### Admin: users and roles

- The journal shows translated event names, the record's name instead of its number, the changed settings by their labels and newest entries first. Technical details fold into their own block.
- Navigation, such as opening a screen or picking a provider, is no longer written to the journal, and old rows of that kind are hidden.
- Creating or editing a role logs only what changed: the name and the rights added or removed.
- The security audit shows newest entries first and has an "Event" filter. System events no longer show the address `0.0.0.0`.
- The player card groups its actions menu by topic, folds empty sections, has stable tab addresses such as `#tab-money` and collapses repeated activity into one line.
- The balance dialog refuses a negative result before sending, and "Add balance" stays visible with the reason when it can't be used.
- The staff desk shows a short delivery summary for a punishment, keeps the record's action bar on screen and shows ages in one unit.
- The inbox opens on the busiest queue and orders queues like the staff desk: overdue first, empty last. Each row's main action is "Open".
- Staff KPI shows the current period first, defaults to the last 7 days and splits its unclear column into three.
- Roles: "Create role" moved to the top, reordering hints mention Alt+↑ and Alt+↓, and a failed create shows an error.
- On phones player lists, stat cards and permission headers fit the screen without cut-off text.

#### Admin: content

- A new announcement ends with "Publish" and "Save draft" and is a draft by default. Before, creating one published it at once.
- Pages: built-in sections get a "Title only" badge, every page can be edited in Studio from its row, and published pages have "Open on site".
- The "New address" field of a redirect starts its search with the first typed character, and an address that leads to a 404 is flagged before saving.
- The menu and footer editor has "Add item" in every card header, an honest unsaved-changes bar and legal links in the footer preview.
- The translations Interface tab reads the source text first and shows keys as small grey text.
- Studio: the page switcher shows more pages, the versions pop-up shows the current draft at once, and Help opens the Studio docs in the admin's language.
- Long dashes are gone from the starter content and the legal templates.
- Sticker packs, avatar frames and other profile decorations have clearer empty states and labels.
- "Add page", "Add redirect" and other create buttons open their form at once without a loading placeholder.

#### Admin: servers and GameLink

- The add-server wizard moves on with one click on a game, groups plugins by purpose with GameLink first, and shows the real result of a failed check.
- The GameLink token window keeps the copy button beside the command, and commands with a placeholder token no longer offer copying.
- A plugin database that won't connect gets a plain reason: host not found, timeout, port closed, wrong login or password, no database or no access.
- When GitHub is down, plugin downloads show the last good list of builds for up to 30 days.
- The server card folds empty sections into "Empty sections", gives the others counters and has stable tab addresses such as `#tab-plugins`.
- Deleting a server names it and lists what goes with it: plugin database connections, the GameLink token and the command queue.
- The server list shows short integration names with a status dot, and offline rows say so in words.
- Server settings have one Save button and return name and address errors together.

#### Admin: settings

- Settings search matches word stems and treats "ё" as "е". Enter jumps to the first match, and an empty result says so.
- Saving with errors names how many fields to fix, and leaving a changed form asks in the admin's own dialog.
- Sign-in methods: every provider has the same "Connect" button, a "Where to get the key" link and its console in the "…" menu. Discord keys are asked in one place.
- Notification templates show variables as `{name}` with highlighting, and the preview shows the variable's label.
- Backups are split into tabs by type, show sizes such as "18 MB" and name the copy and its date in confirmations.
- The getting-started checklist lets you skip a step and bring it back later.
- Updates: switching to early access asks first, and channels read "Stable" and "Early access".
- The scheduler has a status filter, puts failed tasks first, shows the reason in the row and reads schedules as "Every hour".
- The error list has a "Copy for developer" action, plain source names and one sort control.
- About system shows the core version, a Docker mark inside a container, and sizes in the same format as the rest of the page.
- Most settings groups and admin screens link to their own docs page.
- Help texts are cut to one line, English labels use sentence case and curly quotes, and durations are declined correctly.
- Translations filled in for all 15 languages.

#### Payments

- The payment gateway wizard explains an empty first step, offers "Reset search", and keeps rarely used fields under "More".
- Stripe shows the webhook address above the key fields.
- Amounts in invoices, disputes, the journal and the wallet use one format with two decimals for the reader's language.
- Clicking a transaction ID in any admin table copies it.
- "Record a chargeback" is now "Mark dispute" and explains what happens to the player's balance.
- An invoice of a deleted gateway is marked "(deleted)".
- Promo code deletion names the code and says that bonuses already given stay. An old code with a space can still be saved when the code itself is unchanged.
- A warning above invoices offers to connect a gateway when none is connected.

#### For developers

- `ResourceInterface` is unchanged.
- New optional helpers `format_bytes()` and `format_amount()` format sizes and money for the reader's language. Theme views may call them too.
- `Field::requiredMessage()` in admin forms sets the message of a required field.
- A settings section can link its docs with `docs()`.
- `LinkLiveState::anyOnline()` and `LinkLiveState::firstServer()` tell whether a GameLink plugin is live on any server.
- A staff desk source can implement `HasDocs` to give its queue its own docs page.
- `Table::headerAction()` takes an optional `variant`.
- An admin `Page` can override `httpStatus()` to answer 404 for a record it can't find, and `crumbRecord()` to name the record in the breadcrumbs.
- API keys can be sorted by newest, last used or name, and the API sandbox lists ready requests by section in the admin's language.
- Webhook events are grouped by section with readable names, and an active webhook has "Send test".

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
