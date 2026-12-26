# Home server: the deployed instance

How to deploy: [Deploying to the home server](../deployment.md). Here is what you cannot see in the script.

## Access

- `ssh serwer` works non-interactively (`ssh -o BatchMode=yes serwer "<command>"`), `docker` without sudo.
- `sudo` requires the owner's password. Anything that needs root (packages, `ufw`, systemd) is a `ready-for-human` task: prepare the commands, the owner runs them.

## Deploying from an agent

A new **Version** or a return to the previous one: follow the steps in [`docs/releases.md`](../releases.md). Here are only the details of the script itself.

The owner chooses the **Version** number: do not create or change a tag without their approval, not even to get past [the script's refusal](../deployment.md).

`bin/deploy.ps1` prints the full build log (tens of KB). Redirect it to a file and read the end:

```powershell
powershell -ExecutionPolicy Bypass -File bin\deploy.ps1 *> $env:TEMP\deploy.log; "exit: $LASTEXITCODE"; Get-Content $env:TEMP\deploy.log -Tail 10
```

## Inspecting the instance

The images are `batchbook:X.Y` ([which ones stay](../deployment.md#deployment-log)) and `batchbook:prod`, the pointer to the current Version, which Compose runs. What was deployed and when, with which migrations and database backup, is in the deployment log ([Deployment log](../deployment.md#deployment-log)); the `deployments.pending` file next to it exists only after a failed start. Do not edit either: the order of removing images and the previous Version follow from them. Exception: after restoring the database `deployments.pending` is removed ([return workflow](../releases.md#returning-to-the-previous-version)). What is running and from which commit:

```sh
ssh serwer "tail -n 10 batchbook/deployments.log"
ssh serwer "grep -E '(Version|Wersja) 1[.]2 ' batchbook/deployments.log"
ssh serwer "docker image ls batchbook"
ssh serwer "docker inspect --format '{{json .Config.Labels}}' batchbook-app-1"
```

`dziennik-nastawow:prod`, the image from before Versions, may still be there: the owner removes it ([Deployment log](../deployment.md#deployment-log)).

The Compose project is `batchbook` in `~/batchbook`, the containers `batchbook-app-1` and `batchbook-tailscale-1`, the data on the `batchbook_db_data` volume, the logs on `batchbook_log_data`. The application's variables are in `~/batchbook/app.env`, Tailscale's in `~/batchbook/tailscale.env` (both 600); `~/batchbook/.env` is read only by Compose.

```sh
ssh serwer "cd batchbook && docker compose ps && docker compose logs --tail 50"
ssh serwer 'docker exec batchbook-app-1 php bin/console dbal:run-sql "SELECT COUNT(*) FROM batch"'
```

This is the owner's production data: read only, write solely at their request.

## Reminders (cron)

The crontab of the user `wojtek` (without sudo) has a line with the reminders ([Reminders](../reminders.md)). It is installed by `bin/deploy.ps1`: it removes the line with the `# batchbook-reminders` marker and adds the current one. Do not edit it by hand, change the script.

```sh
ssh serwer "crontab -l"
ssh serwer "tail -n 50 batchbook/reminders.log"
ssh serwer "cd batchbook && docker compose exec -T app php bin/console app:reminders:send --dry-run"
```

`~/batchbook/reminders.log` collects the output of every run (messages start with the day): sent, no entries, disabled (no bot and no webhook) or the reason sending failed. The file grows by one line a day and is not rotated. The same, in a format for programs, is in the [application log](#logs) (channel `discord`). To check that it works in production use only `--dry-run`: without it the command sends a real message to the owner's channel.

## Database backups (cron)

How they work, restoring and the commands for inspecting them: [Database backups](../backups.md). The crontab line with the `# batchbook-backup` marker and `~/batchbook/backup-db.sh` are installed by `bin/deploy.ps1`; do not edit them by hand.

- A manual run (`ssh serwer "sh batchbook/backup-db.sh"`) only reads the database, but it saves a file on the USB drive when the database has changed since the last backup.
- There is no `sqlite3` on the server. Check a backup with PHP in the container:

  ```sh
  docker cp /mnt/backup/batchbook/app-YYYYMMDD-HHMMSS.db batchbook-app-1:/tmp/check.db
  docker exec batchbook-app-1 php -r 'echo (new PDO("sqlite:/tmp/check.db"))->query("PRAGMA integrity_check")->fetchColumn(), "\n";'
  ```

- A failed backup before migrations aborts `bin/deploy.ps1` after the image has been loaded: the `batchbook:prod` tag already points to the new image, but the old container keeps running. Fix the cause (usually the USB drive) and deploy again; do not run `docker compose up` by hand in the meantime, because it would replace the container without a backup. When the deployment cannot be repeated soon, point `:prod` back with the `docker tag` command the script printed at the end.

## Logs

What is in the log and in what format: [Logs](../logs.md). The `prod-YYYY-MM-DD.log` files are in the container in `/app/var/log`, on the `batchbook_log_data` volume (separate from the database, survives a deployment). They rotate daily, and Monolog itself removes files older than the last 30. There is no `jq` on the server, so filter with `grep` on the JSON fields:

```sh
ssh serwer "docker exec batchbook-app-1 ls -l var/log"
ssh serwer "docker exec batchbook-app-1 sh -c 'tail -n 50 \$(ls var/log/prod-*.log | tail -n 1)'"
ssh serwer "docker exec batchbook-app-1 sh -c 'cat var/log/prod-*.log' | grep -E 'level_name.:.(ERROR|CRITICAL|WARNING)'"
ssh serwer "docker exec batchbook-app-1 sh -c 'cat var/log/prod-*.log' | grep 'channel.:.discord'"
```

The `grep` patterns have `.` in place of the JSON quotes, to avoid fighting with quoting in `ssh`. The dates in file names and in the `datetime` field are in Polish time (`Europe/Warsaw`, `docker/php.ini`). `reminders.log` and `health.log` in `~/batchbook` are only the output of the cron commands; the source for programs is the Monolog log.

## Service Health (cron)

How it works: [Service Health](../service-health.md). The crontab line with the `# batchbook-health` marker is installed by `bin/deploy.ps1`; do not edit it by hand.

```sh
ssh serwer "tail -n 20 batchbook/health.log"
ssh serwer "docker exec batchbook-app-1 sh -c 'cat var/log/prod-*.log' | grep 'channel.:.health'"
ssh serwer "docker exec batchbook-app-1 cat var/data/backup-status"
ssh serwer "docker exec batchbook-app-1 cat var/data/service-status.json"
ssh serwer "cd batchbook && docker compose exec -T app php bin/console app:health:check --dry-run"
```

Without `--dry-run` the command sends a real message to the owner's channel if something does not work. `--dry-run` also saves the result to `var/data/service-status.json` (the dot on the page will refresh), which is harmless: the file is outside the database, so it does not change it and does not cause a new backup.

## Tailscale Funnel

How it works and what the owner sets in the Tailscale admin console: [Internet access](../internet-access.md). The console (key, HTTPS, ACL, node key expiry) is a `ready-for-human` task.

The application has two entrances: Funnel from the internet and port 8080 on the home network ([Internet access](../internet-access.md)). `APP_URL` in `app.env` is the `ts.net` address from `tailscale funnel status` (links in reminders and in Service Health); the owner changes it, the deployment script does not touch `app.env`.

```sh
ssh serwer "cd batchbook && docker compose exec -T app php bin/console app:reminders:send --dry-run"
```

The `tailscale` container uses the network of the `app` container (`network_mode: service:app`). Compose recreates it together with `app`, so a plain `docker compose up -d` is enough. Without a key and without saved state the container waits for login (a `login.tailscale.com` link in the log), and the application keeps running.

```sh
ssh serwer "cd batchbook && docker compose logs --tail 50 tailscale"
ssh serwer "cd batchbook && docker compose exec tailscale tailscale status"
ssh serwer "cd batchbook && docker compose exec tailscale tailscale funnel status"
```

The headers that reach the application through Funnel (e.g. with the client IP) can be seen in the Caddy access log. It is disabled by default; a variable of the FrankenPHP image enables it, without a rebuild:

```sh
ssh serwer "cd batchbook && echo CADDY_SERVER_EXTRA_DIRECTIVES=log >> app.env && docker compose up -d"
# open the page through the ts.net address, then:
ssh serwer "cd batchbook && docker compose logs --since 10m app" | grep '"request"'
ssh serwer "cd batchbook && sed -i '/^CADDY_SERVER_EXTRA_DIRECTIVES=/d' app.env && docker compose up -d"
```

The log has the fields `request.remote_ip` (the address the connection to Caddy came from) and `request.headers`. By default Caddy hides `Cookie` and `Authorization` in it. Through Funnel `remote_ip` is `127.0.0.1`, and the client address is in `X-Forwarded-For`. Failed logins in the [log](#logs) (channel `login`) have this IP in the `ip` field.
