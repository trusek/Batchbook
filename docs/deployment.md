# Deploying to the home server

The application runs on the home server at http://192.168.1.12:8080 (home network) and at the `ts.net` address from the internet ([Internet access](internet-access.md)). Deploying from the PC (PowerShell or cmd, with Docker Desktop running):

```sh
powershell -ExecutionPolicy Bypass -File bin\deploy.ps1
```

Only a **Version** ([`GLOSSARY.md`](../GLOSSARY.md)) can be deployed, that is a commit with an annotated `vX.Y` tag. The script refuses before building, and says what to do, when the tree has uncommitted or untracked files or the current commit (HEAD) has no such tag (a lightweight tag is not enough). There is no way around it, so every Version on the server can be reproduced from git. The steps from collecting changes to deployment, and also for returning to the previous Version: [`docs/releases.md`](releases.md); an agent can carry out a release with the `/release` skill. What each Version changed: [`CHANGELOG.md`](../CHANGELOG.md).

The script builds the image `batchbook:X.Y` locally from the files of the tagged commit, points `batchbook:prod` at it (the pointer to the current Version, from which Compose runs the application), uploads both tags over SSH (alias `serwer` from `~/.ssh/config`) and starts it in `~/batchbook` on the server. The Version, the commit SHA and the build date are in the image's OCI labels (`docker image inspect batchbook:prod`), and the Version is also on the [Service Health](service-health.md) page and in the [log](logs.md). The image contains the code and dependencies, and runs migrations on start. The data is on the `batchbook_db_data` volume and survives later deployments. The application's variables (`APP_SECRET` and the secrets described in [Login](login.md), [Feedback](feedback.md) and [Reminders](reminders.md), including `DISCORD_BOT_TOKEN` and `DISCORD_CHANNEL_ID` of the bot, `DISCORD_PUBLIC_KEY` and `DISCORD_OWNER_ID` of its buttons, and the fallback `DISCORD_WEBHOOK_URL`) are only in `~/batchbook/app.env` on the server, the Tailscale variables in `~/batchbook/tailscale.env`. The script creates both files on the first deployment (`app.env` with a random `APP_SECRET`, `tailscale.env` with an empty key) and does not change them afterwards. `~/batchbook/.env` is read only by Compose itself (e.g. `HTTP_PORT`), it does not reach the containers. After changing any of these files: `cd ~/batchbook && docker compose up -d`.

If the new image has migrations to run (`doctrine:migrations:up-to-date` on the production volume), the script backs up the database before replacing the container ([Database backups](backups.md)). When the backup fails (e.g. the USB drive is not mounted), the deployment is aborted and the old container keeps running. Without new migrations and on the first deployment (no `batchbook_db_data` volume) there is no backup.

A deployment replaces only a working application. When the container on the server does not respond over HTTP (e.g. it keeps restarting after a failed deployment), is stopped, or does not exist although the database volume does, the script refuses before loading the image and says what to do: usually first [return to the previous Version](releases.md#returning-to-the-previous-version), then deploy again.

## Deployment log

Every successful deployment appends one line to `~/batchbook/deployments.log` on the server (server time): the Version, the migrations that ran, the database backup from before them and the previous Version, that is the one that was running before the deployment. "none" means that there were no migrations or no backup, and that the previous Version is not known. This is done by `bin/deployments.sh`, uploaded during the deployment.

```
2027-01-10 18:20:11 | Version 1.1 | migrations: none | database backup: none | previous: 1.0
2027-02-03 19:02:45 | Version 1.2 | migrations: Version20270201120000 | database backup: app-20270203-190231.db | previous: 1.1
2027-03-01 17:40:12 | failed deployment of Version 1.3 | migrations that may have run: Version20270228090000 | database backup: app-20270301-173655.db
```

Lines from before the switch to English have "Wersja", "poprzednia:", "brak" and "nieznane" instead of "Version", "previous:", "none" and "unknown"; the script reads both.

Successful means that after replacing the container the application responded over HTTP (the script waits up to 120 s). A deployment aborted at the database backup leaves no trace. One after which the application did not start leaves the file `~/batchbook/deployments.pending` (the Version, the previous Version, the migrations, the database backup). If its migrations may have run, the next deployment moves them to a separate "failed deployment" line, because its own image may not contain them.

Then the script removes the `batchbook:X.Y` images outside the 5 most recently deployed according to the deployment log (an old Version deployed again counts as the newest). Images that are not in it (e.g. after a failed deployment) go first. The image behind `batchbook:prod` and the image of the previous Version always stay, so after a manual return to an old Version the next deployment may leave a sixth.

At the end of a deployment, including one that failed after loading the image, the script prints the commands for returning to the previous Version. When the same Version is deployed again, that is the one that was running before it. When it is not known, the script says so and refers to the deployment log. The whole procedure, with the decision about the database after migrations: [Returning to the previous Version](releases.md#returning-to-the-previous-version).

**The image from before Versions.** The first deployment of a Version has nothing to return to in the deployment log, but the image used until then, `dziennik-nastawow:prod`, stays on the server and no script touches it. Returning to it: `cd ~/batchbook && docker tag dziennik-nastawow:prod batchbook:prod && docker compose up -d --no-build --force-recreate`. Once the first Version proves itself, remove it once, by hand:

```sh
ssh serwer "docker image rm dziennik-nastawow:prod"
```

The script's test (locally, from PowerShell, with Docker Desktop running) creates small images and a Compose project with a random name, and cleans up after itself. It does not touch the server or the `batchbook` images:

```sh
docker run --rm -v //var/run/docker.sock:/var/run/docker.sock -v "${PWD}:/repo:ro" docker:cli sh /repo/tests/deploy/deployments.test.sh
```
