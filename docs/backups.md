# Database backups

Database backups are kept on a USB drive in the server: `/mnt/backup/batchbook/app-YYYYMMDD-HHMMSS.db` (server time). They are made by `bin/backup-db.sh`, run without arguments:

- every day at 3:00 server time from the crontab of the user `wojtek` (the line with the `# batchbook-backup` marker is installed by `bin/deploy.ps1`, the script is in `~/batchbook/backup-db.sh`),
- by `bin/deploy.ps1` before a deployment with new migrations.

The script makes a consistent copy from the running container (`VACUUM INTO`, then `docker cp`) and saves it only when it differs from the latest backup. It does not delete old backups. It writes only to a directory with the marker file `.batchbook-backup` (mounting the USB drive: #41); without the marker it fails and creates nothing, so that backups do not end up on the system disk. Exit code 0 = saved or no changes, 1 = error.

Each run also saves a status file `var/data/backup-status` in the application container (result, time, message), which [Service Health](service-health.md) uses. Each run appends one line to `~/batchbook/backup.log`: `saved app-….db`, `no changes (latest copy app-….db)` or `error: <reason>`. Cron also appends the output of the run there, so errors the script cannot record itself (e.g. a missing script) are visible. Runs from cron and from a deployment do not overlap: the second waits for the first (`flock`).

```sh
ssh serwer "tail -n 20 batchbook/backup.log"
ssh serwer "ls -l /mnt/backup/batchbook"
```

**Restoring the database from a backup** (on the server, `ssh serwer`):

```sh
cd ~/batchbook
sh backup-db.sh                     # first a backup of the current state
docker compose stop app
docker compose run --rm --no-deps -v /mnt/backup/batchbook:/backup:ro app \
  sh -c 'cp /backup/app-YYYYMMDD-HHMMSS.db var/data/app.db && rm -f var/data/app.db-journal var/data/app.db-wal var/data/app.db-shm'
docker compose up -d
```

On start the container runs the migrations the backup does not have yet.

The script's test (locally, from PowerShell, with Docker Desktop running) builds the `prod` image, starts a temporary container from it and makes backups into a directory inside the `docker:cli` container. It does not touch the server:

```sh
docker build --target prod -t batchbook-backup-test .
docker run --rm -v //var/run/docker.sock:/var/run/docker.sock -v "${PWD}:/repo:ro" docker:cli sh /repo/tests/backup/backup-db.test.sh
```
