#!/bin/sh
# Copies the database from the running container to the USB drive (#33). Runs on the server
# without arguments: daily from cron and from bin/deploy.ps1 before migrations.
#
# A consistent copy via VACUUM INTO in the container, then docker cp. Saves
# app-YYYYMMDD-HHMMSS.db only when the content differs from the latest copy,
# and never deletes old ones. Writes only to a directory with the marker
# .batchbook-backup (USB drive mounted, #41). Every run appends one
# line to the log and saves a status file in the app container
# (/app/var/data/backup-status on the database volume), read by the "Service
# health" page (#42). Exit code: 0 = saved or no changes, 1 = error.
#
# Variables for tests (tests/backup/backup-db.test.sh), defaults on the server:
#   BATCHBOOK_CONTAINER   app container
#   BATCHBOOK_BACKUP_DIR  directory of the copies
#   BATCHBOOK_BACKUP_LOG  log file

set -u

container=${BATCHBOOK_CONTAINER:-batchbook-app-1}
dir=${BATCHBOOK_BACKUP_DIR:-/mnt/backup/batchbook}
log_file=${BATCHBOOK_BACKUP_LOG:-$HOME/batchbook/backup.log}
marker=.batchbook-backup
inner=/tmp/batchbook-backup.db
tmp=$dir/.app-new.db.tmp

# Line with a timestamp to the log and without it to the output. Cron redirects the output to the
# same log (so that errors from outside the script are visible), so then we do not duplicate it.
log() {
    echo "$(date '+%Y-%m-%d %H:%M:%S') $1" >> "$log_file"
    [ /dev/stdout -ef "$log_file" ] || echo "$1"
}

# Status file for the app: result=ok|error, at=time of the run, message=the same
# as in the log. Written via docker exec, because the app cannot see the host's files; when
# the container is not running, the status cannot be saved, but then the app does not work either.
# Atomically (tmp + mv), so that the app does not read half of the file.
status() {
    printf 'result=%s\nat=%s\nmessage=%s\n' "$1" "$(date '+%Y-%m-%dT%H:%M:%S%z')" "$2" \
        | docker exec -i "$container" sh -c 'cat > /app/var/data/backup-status.tmp && mv /app/var/data/backup-status.tmp /app/var/data/backup-status' \
        > /dev/null 2>&1
}

fail() {
    log "error: $1" >&2
    status error "$1"
    exit 1
}

succeed() {
    log "$1"
    status ok "$1"
    exit 0
}

# Output of a command as one line for the log.
one_line() { tr '\n' ' ' | cut -c 1-300; }

if [ ! -f "$dir/$marker" ]; then
    fail "no marker $dir/$marker (USB drive not mounted?)"
fi

# Cron and a deployment may collide: the second run waits for the first.
# The lock is on the marker, so the fixed names of temporary files do not clash.
# Without -w, because BusyBox (the test container) does not have it.
exec 9< "$dir/$marker"
flock 9 || fail "cannot lock $dir/$marker"

trap 'rm -f "$tmp"; docker exec "$container" rm -f "$inner" > /dev/null 2>&1' EXIT
trap 'exit 1' HUP INT TERM

docker exec "$container" rm -f "$inner" > /dev/null 2>&1
if ! out=$(docker exec "$container" php bin/console dbal:run-sql "VACUUM INTO '$inner'" 2>&1); then
    fail "VACUUM INTO in container $container: $(echo "$out" | one_line)"
fi
if ! out=$(docker cp "$container:$inner" "$tmp" 2>&1); then
    fail "docker cp: $(echo "$out" | one_line)"
fi

latest=$(ls "$dir" | grep '^app-[0-9]\{8\}-[0-9]\{6\}\.db$' | sort | tail -n 1)
if [ -n "$latest" ] && cmp -s "$tmp" "$dir/$latest"; then
    succeed "no changes (latest copy $latest)"
fi

name=app-$(date '+%Y%m%d-%H%M%S').db
if [ -e "$dir/$name" ]; then
    fail "copy $name already exists"
fi
if ! out=$(mv "$tmp" "$dir/$name" 2>&1); then
    fail "cannot write $dir/$name: $(echo "$out" | one_line)"
fi
succeed "saved $name"
