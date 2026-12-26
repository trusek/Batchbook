# Logs

The application logs through Monolog (`config/packages/monolog.yaml`): one record is one JSON line with the fields `datetime`, `level_name` (and the numeric `level`), `channel`, `message`, `context` and `extra`. In `extra.version` every record has the application **Version** ("dev" outside a deployment). The log always contains:

- **application errors**: uncaught exceptions and PHP errors, at the `ERROR` or `CRITICAL` level (all channels except `http_client`);
- **every attempt to send to Discord** (channel `discord`), including dry-run, disabled (no bot and no webhook) and "nothing to send": sent and skipped at `INFO`, failed at `ERROR`. The context has `kind` (`reminder`, `service_status`), `outcome` (`sent`, `dry_run`, `disabled`, `nothing_to_send`, `failed`), for a sent one `route` (`bot`, `webhook`), for the webhook `fallback_reason`, that is why the bot did not send it, and for a failed or disabled one `reason`;
- **clicks on the buttons in a reminder** (channel `discord`): accepted at `INFO`, rejected at `WARNING`. For accepted ones the context has `step` (`button`, `confirmation`), `action` (`done`, `cancel`), `entry` (the entry ID) and `outcome` (`asked`: the dialog was opened, `changed`, `unchanged`: the entry was no longer a Plan). For rejected ones `reason` (`signature`, `not_owner`, `unknown`), and for `not_owner` also `user`, the Discord account ID. The request body is not logged because it contains the click token;
- **every Service Health check** (channel `health`), from cron and from the "Check now" button: one record per service, a working one at `INFO`, a broken one at `WARNING`. The context has `service` (`backups`, `feedback`, `discord`) and `detail`, the description of what to fix.
- **failed login attempts and lockouts** (channel `login`), at the `WARNING` level; the typed password never goes into the log. A rejected Security Key response has `ip` and `reason` in its context.

The webhook URL, the Discord bot token and the GitHub token do not go into the log. The `http_client` channel is left out because its records contain request URLs.

The files are in `var/log/` as `<environment>-YYYY-MM-DD.log` (`prod-…` on the server). They rotate daily and we keep the last 30. On the server `var/log` is a separate volume, `batchbook_log_data`, so the logs survive a deployment, just like the database, and do not go into the database backup. How to read them: [`docs/agents/server.md`](agents/server.md#logs).

Tests write to a separate `var/log/test.log` (cleared before each test), never to the dev or prod log.
