# Reminders

Every morning a **Reminder** ([`GLOSSARY.md`](../GLOSSARY.md)) arrives on a private Discord channel: one message with overdue Plans and Plans whose day is 3 calendar days or 1 calendar day away, in the sections "Overdue", "In 3 days" and "Tomorrow". When there are no such Plans, nothing arrives. The message is sent by a console command through a Discord bot, with a webhook of the same channel as the fallback ([ADR 0004](adr/0004-discord-clicks-over-http.md)):

```sh
php bin/console app:reminders:send                    # sends the reminder for today
php bin/console app:reminders:send --dry-run          # only prints the content
php bin/console app:reminders:send --date=2026-03-15  # calculates as if today were that day
```

The command saves nothing: running it again on the same day sends the message a second time, and days when the server was off are lost.

The same list, but without buttons, goes through the webhook when the bot is not configured (no token or channel ID), Discord answers the bot with something other than 2xx, or does not answer within 10 s. After no answer it is not known whether the bot's message arrived, so it may come twice. Only when all configured routes fail does the command exit with a non-zero code and give the reasons. It retries nothing. The [log](logs.md) says which route the message took and why the fallback was used. [Service Health](service-health.md) messages are sent the same way.

## Done and Cancel buttons

Under each Plan in a message from the bot there are **Done** and **Cancel** buttons. A click opens a dialog with a question, the batch and the note, and only confirming it changes the entry, in the same way as in the application: Done sets today's date, Cancel leaves the date unchanged. Only the Owner, recognised by their Discord account, can click; anyone else gets a refusal visible only to them.

After confirmation the message shows the current state of all its entries: closed ones are struck through, with the note "✅ Done 22.12" or "❌ Cancelled", deleted ones have the note "Deleted", and Plans keep their buttons. The section headings stay as they were when the message was sent. An action on an entry that is no longer a Plan changes nothing and only refreshes the message. The buttons also work in old messages. The application does not store sent messages: the message itself carries the entry IDs.

Discord accepts up to 40 components and 4000 characters in a message, so about 8 Plans fit in it. The rest are replaced with the note "…and N more", and "Overdue" is cut last. A message without buttons (from the webhook or from a bot without full configuration) has a limit of 2000 characters. `--dry-run` prints this version without buttons.

Discord sends clicks to the public address `POST /discord/clicks` ([Internet access](internet-access.md)), signed with the Discord application's key. A request without a valid signature gets a 401. The older address `/discord/klikniecia` keeps working. Accepted and rejected clicks are in the [log](logs.md).

To enable the buttons:

1. In the [Discord Developer Portal](https://discord.com/developers/applications) → the bot's application → *General Information* copy the *Public Key* into `DISCORD_PUBLIC_KEY`.
2. In Discord, in developer mode, right-click your account → *Copy User ID* and put it into `DISCORD_OWNER_ID`.
3. Start the application with the new configuration.
4. In the portal, in *General Information → Interactions Endpoint URL*, enter `https://batchbook.<tailnet>.ts.net/discord/clicks`. Discord checks the address at once, so the application must already be running with the key.

## Configuration

Environment variables (on the server in `~/batchbook/app.env`, then `cd ~/batchbook && docker compose up -d`):

- `DISCORD_BOT_TOKEN`: the bot token ([Discord Developer Portal](https://discord.com/developers/applications) → application → *Bot → Reset Token*). It is a secret: only in `app.env` on the server, never in the repo. The bot must be invited to the Discord server and have permissions to view the reminders channel and send messages in it.
- `DISCORD_CHANNEL_ID`: the ID of the channel the bot writes to (in Discord enable *User Settings → Advanced → Developer Mode*, then right-click the channel → *Copy Channel ID*). Without the token or the channel ID the bot is not used and only the webhook works.
- `DISCORD_PUBLIC_KEY`: the public key of the Discord application, with which the application checks the signature of clicks. Without it or without `DISCORD_OWNER_ID` the bot sends the list without buttons.
- `DISCORD_OWNER_ID`: the ID of the Owner's Discord account, the only one that can use the buttons.
- `DISCORD_WEBHOOK_URL`: the URL of a webhook of the same channel (*Channel settings → Integrations → Webhooks*), the fallback route. This is also a secret. When it is empty and the bot is not configured, reminders and Service Health messages are disabled (the commands exit with code 0).
- `APP_URL`: the address of the application for links next to items, on the server the Funnel address `https://batchbook.<tailnet>.ts.net`. When empty, links are left out. [Service Health](service-health.md) also derives the expected click address from it.
- `APP_LOCALE`: the language of Discord messages, `en` (also when empty) or `pl`. It is also the default language of the interface.

[Service Health](service-health.md) reports an incomplete bot configuration (only some of the first four variables set).

## Cron and tests

On the server the command is run by the crontab of the user `wojtek` every day at 7:00 host time (UTC, that is 8:00 in winter and 9:00 in summer). The crontab line is installed by `bin/deploy.ps1` on every deployment (it replaces the previous one by the `# batchbook-reminders` marker). The output goes to `~/batchbook/reminders.log`, see [`docs/agents/server.md`](agents/server.md).

Tests never send a real message: requests to Discord are intercepted by a fake bot API and webhook (`tests/Fake/DiscordBotApi.php`, `tests/Fake/DiscordWebhook.php`).
