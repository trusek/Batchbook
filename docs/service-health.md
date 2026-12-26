# Service Health

The application checks the services it depends on whose failures are not visible straight away ([`GLOSSARY.md`](../GLOSSARY.md)):

- **Database backups**: the status file saved by `backup-db.sh`. They are not working when the last run failed (e.g. the USB drive is not mounted), was more than 26 hours ago (the backup cron does not work, one missed backup is enough) or there is no status file.
- **Feedback (GitHub)**: reading the repository with `GITHUB_TOKEN`, without creating an issue. It is not working when there is no token, the token is rejected or expired, GitHub is unavailable, and when the token expires within 14 days. It does not check the token's permissions (access to the repository, writing issues): the repository is public, so reading succeeds with any valid token, and writing cannot be checked without creating an issue.
- **Discord (reminders)**: every configured route separately, without sending a message, so a working webhook does not hide a bot failure. It works when everything that is configured works and there is at least one sending route: the webhook alone or the bot alone is enough. The description lists all problems found. The variables are described in the [reminders configuration](reminders.md#configuration).
  - **Bot**: Discord accepts the token (`GET /applications/@me`), and the bot sees the channel (`GET /channels/<ID>`). The bot is configured when at least one of the variables `DISCORD_BOT_TOKEN`, `DISCORD_CHANNEL_ID`, `DISCORD_PUBLIC_KEY` and `DISCORD_OWNER_ID` is set; the lack of any of the others is then a problem, and the description names it. It does not check the bot's permission to write to the channel: its lack shows only in the [log](logs.md), as sending through the webhook or a failure.
  - **Click handling**: the address in the Discord application's settings (the `interactions_endpoint_url` field) is the one that follows from `APP_URL`, that is `<APP_URL>/discord/clicks` (or the older `<APP_URL>/discord/klikniecia`, which keeps working). Discord itself removes this address when the application checks signatures incorrectly. An empty `APP_URL` and a mistyped `DISCORD_PUBLIC_KEY` are also problems. Whether Funnel works is not checked.
  - **Webhook**: reading the webhook (`GET` on `DISCORD_WEBHOOK_URL`).
- **Login**: the password hash in `OWNER_PASSWORD_HASH` and the Security Key in `OWNER_SECURITY_KEY`. It works when at least one method is set and no non-empty value is malformed; the description lists the available methods. A malformed value is a problem even when the other method works: a hash that is not a password hash (e.g. entered without single quotes, so Compose swallowed the `$` characters), a truncated Security Key line, a Security Key read for a different domain than in `APP_URL`, or an `APP_URL` without HTTPS. See [Login](login.md).

The last result of each service is in the file `var/data/service-status.json` (overwritten on every check, without history), not in the database: otherwise the daily check would change the database and the backup script would save a new backup every night.

Only the Owner sees Service Health. The dot at the right edge of the row with the application name in the sidebar shows the last result: green when everything works, orange when some services do not work, red when none does, grey when nothing has been checked yet or the last check is older than 48 hours. It leads to the `/health` page with a description of what to fix, a "Check now" button (without a Discord message) and the deployed **Version** ("dev" outside a deployment; it is set by the image's `APP_VERSION` variable). When not everything works, the dashboard shows a message above the lists with the names of the services that do not work (or about the unknown state) and a link to that page.

On the server the check is run by the crontab of the user `wojtek` every day at 7:05 host time (UTC), after the backup and the reminders. The line with the `# batchbook-health` marker is installed by `bin/deploy.ps1`. When something does not work, one message arrives on the reminders channel with a list of problems and a link to the Service Health page (from `APP_URL`); when everything works, nothing arrives. The output goes to `~/batchbook/health.log`.

```sh
php bin/console app:health:check            # checks, saves the result, reports problems on Discord
php bin/console app:health:check --dry-run  # checks and saves, but only prints the message content
```

When all routes for sending to Discord are broken, the message does not arrive: then only the dot shows it. Tests do not connect to GitHub or Discord (`tests/Fake/`), and they write the backup status file themselves (`AppWebTestCase::backupRan()`).
