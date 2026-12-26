# Clicks from Discord arrive over HTTP, and we recognise the Owner by their Discord account

The Owner marks **Plans** as done or cancelled with buttons in a **Reminder** on Discord. The messages are sent by a bot, and Discord delivers the clicks as a signed HTTP request to the application's public address (Funnel, ADR 0003). This is a second way to write besides the Owner's password: instead of the password, a valid Discord signature and the Owner's account ID set in the configuration on the server are enough.

## Options considered

- **Gateway** (a permanent connection between the bot and Discord): needs no public address, but requires a separate, constantly running process that has to be started, supervised and deployed. We already have a public HTTPS address.
- **The channel webhook alone** (the route used so far): Discord does not accept buttons from a webhook that does not belong to a Discord application.
- **Removing the webhook after adding the bot**: one sending route and less configuration. The Owner preferred to keep the webhook as a fallback, so that the Reminder arrives even when the bot is broken.

## Consequences

- Whoever takes over the Owner's Discord account can close Plans from Reminders, but nothing more. All other writing still requires logging in (with the password or the Security Key).
- When Funnel does not work, the Reminder arrives, but its buttons do not work.
- The webhook sends the message without buttons when the bot is not configured, Discord rejects its message or does not answer in time. After no answer it is not known whether the bot's message arrived, so it may come twice: we prefer that to a missing Reminder.
- The webhook would hide a bot failure, so **Service Health** reports every route that is configured but broken.
- Discord deliberately also sends requests with an invalid signature and removes the address of an application that does not reject them. Checking the signature is therefore a condition for the buttons to work, not just a safeguard.
