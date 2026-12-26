# Changelog

All notable changes to the application are documented in this file.

The format is based on [Keep a Changelog 1.0.0](https://keepachangelog.com/en/1.0.0/). A **Version** ([`GLOSSARY.md`](GLOSSARY.md)) is numbered MAJOR.MINOR; the project does not follow semantic versioning, the Owner decides how significant the changes are.

- Sections, in this order, skipping empty ones: Added, Changed, Deprecated, Removed, Fixed, Security.
- A change goes into "Unreleased" together with its code, in the same PR. On release, "Unreleased" becomes the entry of the new Version ([workflow](docs/releases.md#releasing-a-new-version)).
- Write for people: in English, including UI names, using the terms from the glossary (Batch, Entry, Reminder), with a link to the issue or PR. Skip changes that do not matter for using or deploying the application (tests, refactoring).
- An item that changes the database names its migration (`VersionYYYYMMDDHHMMSS`): the decision about the database when returning to a previous Version depends on it.

## [Unreleased]

## [1.2] - 2026-12-26

### Added

- The interface is in English, with a language switch (English/Polish) in the sidebar. The browser remembers the choice for a year ([#133](https://github.com/trusek/Batchbook/pull/133)).
- `APP_LOCALE` in `app.env` sets the default language of the interface and the language of Discord messages. Empty means English (`en`); set `pl` to keep Polish ([#133](https://github.com/trusek/Batchbook/pull/133)).

### Changed

- Page addresses are in English, and the old ones redirect to them. The Discord click address is now `/discord/clicks`; the old `/discord/klikniecia` keeps working, so the Discord developer portal needs no change ([#133](https://github.com/trusek/Batchbook/pull/133)).
- Logs, command output and new issues created from Report feedback are in English ([#133](https://github.com/trusek/Batchbook/pull/133)).
- Deploying this change logs out all devices once, because the login cookie was renamed ([#133](https://github.com/trusek/Batchbook/pull/133)).
- After deploying this change Service Health shows "Not checked yet" until the next daily check or "Check now", because its results are saved in a new format ([#133](https://github.com/trusek/Batchbook/pull/133)).

### Fixed

- Logging out over the internet address (HTTPS) shows the dashboard as a Guest. Previously the Owner was logged out, but the page with the Owner's buttons stayed on the screen ([#131](https://github.com/trusek/Batchbook/issues/131)).

## [1.1] - 2026-12-22

### Added

- **Security Key** login: a button on the login page, next to the password. Read the key with `bin/read-security-key.ps1` and paste the `OWNER_SECURITY_KEY` line it prints into `app.env` ([configuration](https://github.com/trusek/Batchbook/blob/v1.1/docs/logowanie.md#klucz)); without it, only the password works. Deploying this change logs out all devices once ([#119](https://github.com/trusek/Batchbook/issues/119)).
- Done and Cancel buttons under every Plan in a Reminder sent by the bot: after confirmation in a dialog the Plan changes its status, and the message shows the current state of its entries. They work only for the Owner's Discord account and require `DISCORD_PUBLIC_KEY` and `DISCORD_OWNER_ID` in `app.env`, plus the interactions endpoint URL in the Discord developer portal ([configuration](https://github.com/trusek/Batchbook/blob/v1.1/docs/przypomnienia.md#przyciski-zrobione-i-anuluj)); without them the bot sends the list without buttons ([#111](https://github.com/trusek/Batchbook/issues/111)).
- Reminders and Service Health messages can be sent by a Discord bot (`DISCORD_BOT_TOKEN` and `DISCORD_CHANNEL_ID` in `app.env`). The webhook is the fallback when the bot is not configured, is rejected or does not respond; without a bot everything works as before ([#110](https://github.com/trusek/Batchbook/issues/110)).

### Changed

- The login check in Service Health covers both the password and the Security Key: it lists the available methods and reports a malformed value even when the other method works ([#119](https://github.com/trusek/Batchbook/issues/119)).
- Service Health checks every configured Discord route: the bot (token and channel access), receiving button clicks (the URL in the Discord developer portal matches `APP_URL`) and the webhook, so a working webhook does not hide a bot failure. An incomplete bot configuration is also a problem, while a bot without a webhook or a webhook without a bot is fine. The description lists all problems and says what to fix ([#112](https://github.com/trusek/Batchbook/issues/112)).

### Fixed

- After a rejected edit of a batch or an entry, the invalid data appears only in the form fields. The rest of the page (title, sidebar, delete confirmation, entry edit label) shows what is saved ([#123](https://github.com/trusek/Batchbook/issues/123)).

### Security

- Updated the libraries the application uses (including Symfony 7.4 and Twig): the new versions fix all known vulnerabilities reported by `composer audit`, 41 in 12 packages ([#125](https://github.com/trusek/Batchbook/issues/125)).

## [1.0] - 2026-12-22

Initial release

[Unreleased]: https://github.com/trusek/Batchbook/compare/v1.2...HEAD
[1.2]: https://github.com/trusek/Batchbook/compare/v1.1...v1.2
[1.1]: https://github.com/trusek/Batchbook/compare/v1.0...v1.1
[1.0]: https://github.com/trusek/Batchbook/releases/tag/v1.0
