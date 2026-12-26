#!/bin/sh
# Test of the deployment log, image retention and return steps of bin/deployments.sh (#105). Runs
# in a docker:cli container with the Docker socket. The socket belongs to the host, so the Compose project
# and the images have a random name: the script does not see the real batchbook images.
# How to run: README, "Deployment log".

set -u

script=/repo/bin/deployments.sh
work=$(mktemp -d)
server=$work/server
name=batchbook-deployments-test-$(tr -dc 'a-z0-9' < /dev/urandom | head -c 8)
failures=0

export COMPOSE_PROJECT_NAME=$name
export BATCHBOOK_PROJECT=$name
export BATCHBOOK_DEPLOY_LOG=$server/deployments.log
export BATCHBOOK_START_TIMEOUT=3

mkdir "$server" "$work/rootfs"
cd "$server" || exit 1

remove_everything() {
    docker compose down --volumes --timeout 0 > /dev/null 2>&1
    for reference in $(docker image ls --format '{{.Repository}}:{{.Tag}}' "$name"); do
        docker image rm "$reference" > /dev/null
    done
    # Images that lost their tag when the same Version was deployed again.
    for id in $(docker image ls --all --quiet --filter "label=$name"); do
        docker image rm "$id" > /dev/null
    done
}
cleanup() {
    remove_everything
    rm -rf "$work"
}
trap cleanup EXIT
trap 'exit 1' HUP INT TERM

ok() { echo "ok   - $1"; }
not_ok() { echo "FAIL - $1"; failures=$((failures + 1)); }
check() { # check <description> <command...>
    description=$1
    shift
    if "$@"; then ok "$description"; else not_ok "$description"; fi
}
contains() { echo "$1" | grep -qF -- "$2"; } # contains <text> <fragment>
lacks() { ! contains "$1" "$2"; }

cat > compose.yaml <<COMPOSE
services:
  app:
    image: $name:prod
    restart: unless-stopped
    stop_grace_period: 0s
    network_mode: none
    volumes:
      - db_data:/data
volumes:
  db_data:
COMPOSE

# Database backup as from bin/backup-db.sh: needs a running container and the USB drive.
cat > backup-db.sh <<'BACKUP'
docker exec "$BATCHBOOK_PROJECT-app-1" true || exit 1
[ -f copy-name ] || { echo 'error: no marker' >&2; exit 1; }
echo "saved $(cat copy-name)"
BACKUP

# An app made of busybox. It fakes what the script asks about: migrations (it remembers the executed ones
# on the database volume) and the HTTP response. Faults: crash = the container keeps restarting
# after the migrations, crash-early = before them, mute = runs, but does not respond.
base=$(docker create busybox) || exit 1
docker export "$base" | tar -x -C "$work/rootfs"
docker rm "$base" > /dev/null
mkdir -p "$work/rootfs/migrations"
cat > "$work/rootfs/bin/php" <<'PHP'
#!/bin/sh
missing() {
    for file in /migrations/*; do
        [ -e "$file" ] || continue
        grep -qx "$(basename "$file" .php)" /data/executed 2> /dev/null || basename "$file" .php
    done
}
case "$*" in
    -r*) [ ! -e /mute ] ;;
    *:up-to-date) [ -z "$(missing)" ] ;;
    *:list) missing | sed 's/.*/| DoctrineMigrations\\& | not migrated |/' ;;
    *:migrate) executed=$(missing); echo "$executed" >> /data/executed ;;
esac
PHP
cat > "$work/rootfs/start" <<'START'
#!/bin/sh
[ ! -e /crash-early ] || exit 1
php bin/console doctrine:migrations:migrate
[ ! -e /crash ] || exit 1
exec sleep 3600
START
chmod +x "$work/rootfs/bin/php" "$work/rootfs/start"

upload() { # upload <version> [migrations] [fault]: like docker load in a deployment, also switches :prod
    rm -f "$work"/rootfs/migrations/* "$work"/rootfs/crash* "$work/rootfs/mute"
    for migration in ${2:-}; do touch "$work/rootfs/migrations/$migration.php"; done
    [ -z "${3:-}" ] || touch "$work/rootfs/$3"
    # Every upload has its own image ID.
    date +%s%N > "$work/rootfs/id"
    tar -C "$work/rootfs" -c . | docker import \
        --change "ENV APP_VERSION=$1" --change "LABEL $name=1" --change 'CMD ["/start"]' - "$name:$1" > /dev/null
    docker tag "$name:$1" "$name:prod"
}
start_container() { docker compose up -d --no-build --force-recreate > /dev/null 2>&1; }
# The same order as in bin/deploy.ps1; return steps in $steps, the rest in $output.
deploy() { # deploy <version> [image migrations] [fault]
    previous=$(sh "$script" check-running "$1" 2> "$work/out")
    status=$?
    if [ $status -eq 0 ]; then
        upload "$@"
        { sh "$script" prepare "$1" "$previous" && start_container && sh "$script" record; } > "$work/out" 2>&1
        status=$?
        steps=$(sh "$script" return-steps "$previous" 2>&1)
    fi
    output=$(cat "$work/out")
    return $status
}
return_to() { docker tag "$name:$1" "$name:prod" && start_container; } # return_to <version>: manual return
reset() {
    remove_everything
    rm -f "$server"/deployments.*
    echo app-20270101-000000.db > copy-name
}
versions() { docker image ls --format '{{.Tag}}' "$name" | grep -v '^prod$' | sort | tr '\n' ' ' | sed 's/ $//'; }
image_id() { docker image inspect --format '{{.Id}}' "$name:$1"; }
log_lines() { if [ -f "$BATCHBOOK_DEPLOY_LOG" ]; then wc -l < "$BATCHBOOK_DEPLOY_LOG" | tr -d ' '; else echo 0; fi; }
last_log() { tail -n 1 "$BATCHBOOK_DEPLOY_LOG"; }
returns_to() { contains "$steps" "docker tag $name:$1 $name:prod"; } # returns_to <version>

echo '# first deployment, without a deployment log'
reset
deploy 1.0 Version1
check 'succeeds' [ $status -eq 0 ]
check 'the deployment log has one line' [ "$(log_lines)" = 1 ]
check 'the line has the time YYYY-MM-DD HH:MM:SS' sh -c "grep -qE '^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2} ' '$BATCHBOOK_DEPLOY_LOG'"
check 'the line has the Version, all migrations and no backup' contains "$(last_log)" '| Version 1.0 | migrations: Version1 | database backup: none'
check 'the previous Version is not known' contains "$steps" 'previous version is not known'
check 'no command to switch the image' lacks "$steps" 'docker tag'

echo '# deployment with migrations and a database backup'
echo app-20270103-040506.db > copy-name
deploy 1.1 'Version1 Version2 Version3'
check 'the previous line stays, one is added' [ "$(log_lines)" = 2 ]
check 'the line has the Version, the new migrations and the name of the copy' contains "$(last_log)" '| Version 1.1 | migrations: Version2, Version3 | database backup: app-20270103-040506.db'

echo '# return commands'
check 'switch :prod to the previous Version' returns_to 1.0
check 'recreate the container' contains "$steps" 'docker compose up -d --no-build --force-recreate'
check 'point to the deployment log' contains "$steps" "$BATCHBOOK_DEPLOY_LOG"
check 'no failed attempt: no warning about migrations missing from the log' lacks "$steps" 'may have run'
docker image rm "$name:1.0" > /dev/null
steps=$(sh "$script" return-steps 1.0)
check 'image is gone: deployment from the tag' contains "$steps" 'git checkout v1.0'
check 'image is gone: no docker tag' lacks "$steps" 'docker tag'

echo '# deployment without migrations'
deploy 1.2 'Version1 Version2 Version3'
check 'records "none"' contains "$(last_log)" '| Version 1.2 | migrations: none | database backup: none'

echo '# failed database backup'
rm copy-name
deploy 1.3 'Version1 Version2 Version3 Version4'
check 'exits with a non-zero code' [ $status -ne 0 ]
check 'says that the old container is running' contains "$output" 'backup failed, the old container still runs'
check 'the old container is running' [ "$(docker exec "$name-app-1" printenv APP_VERSION)" = 1.2 ]
check 'does not append a line to the deployment log' [ "$(log_lines)" = 3 ]
check 'gives the return to the working Version' returns_to 1.2

echo '# sixth upload'
reset
for version in 1.0 1.1 1.2 1.3 1.4; do deploy $version; done
check 'five images stay' [ "$(versions)" = '1.0 1.1 1.2 1.3 1.4' ]
deploy 1.5
check 'the one uploaded longest ago disappears, five stay' [ "$(versions)" = '1.1 1.2 1.3 1.4 1.5' ]

echo '# old Version uploaded again'
deploy 1.1
deploy 1.6
check 'counts as fresh, the next in the queue is dropped' [ "$(versions)" = '1.1 1.3 1.4 1.5 1.6' ]

echo '# :prod on the image uploaded longest ago'
upload 1.7
sh "$script" prepare 1.7 1.6 > /dev/null 2>&1
docker tag "$name:1.3" "$name:prod"
sh "$script" record > /dev/null
check 'the image under :prod stays' [ "$(versions)" = '1.1 1.3 1.4 1.5 1.6 1.7' ]
check ':prod still points to the same image' [ "$(image_id 1.3)" = "$(image_id prod)" ]

echo '# images missing from the deployment log (lost log or failed deployment)'
reset
for version in 2.0 2.1 2.2 2.3; do upload $version; done
deploy 2.4
check 'stay as long as they fit in five' [ "$(versions)" = '2.0 2.1 2.2 2.3 2.4' ]
deploy 2.5
deploy 2.6
check 'are dropped before images from the log' contains "$(versions)" '2.4 2.5 2.6'
check 'five stay in total' [ "$(versions | wc -w | tr -d ' ')" = 5 ]

echo '# manual return to the Version uploaded longest ago'
reset
for version in 1.0 1.1 1.2 1.3 1.4; do deploy $version; done
return_to 1.0
deploy 1.5
check 'the Version that worked just before the deployment stays' [ "$(versions)" = '1.0 1.1 1.2 1.3 1.4 1.5' ]
check 'and the return steps lead to it' returns_to 1.0
deploy 1.6
check 'the next deployment again drops the one uploaded longest ago' [ "$(versions)" = '1.2 1.3 1.4 1.5 1.6' ]

echo '# return after a manual withdrawal of a Version'
reset
deploy 1.0
deploy 1.1
deploy 1.2
return_to 1.1
deploy 1.1
check 'the working Version deployed again: the one before it, not the withdrawn one' returns_to 1.0
deploy 1.1
check 'and once more: no change' returns_to 1.0
rm "$BATCHBOOK_DEPLOY_LOG"
deploy 1.1
check 'without a deployment log: the previous one is not known' contains "$steps" 'previous version is not known'
check 'and points to the deployment log' contains "$steps" "$BATCHBOOK_DEPLOY_LOG"

echo '# repeating a deployment that did not respond in time'
reset
deploy 1.0
deploy 1.1
deploy 1.2
return_to 1.1
deploy 1.3 '' mute
check 'failed: return to the Version that worked' returns_to 1.1
docker exec "$name-app-1" rm /mute
deploy 1.3
check 'repeated: succeeds' [ $status -eq 0 ]
check 'repeated: still the same one, not the withdrawn one' returns_to 1.1

echo '# next deployment after a failed one that ran migrations'
reset
deploy 1.0 Version1
deploy 1.1 Version1
echo app-20270102-000000.db > copy-name
deploy 1.2 'Version1 Version2' crash
check 'the failed one exits with a non-zero code' [ $status -ne 0 ]
check 'the failed one does not append a line to the deployment log' [ "$(log_lines)" = 2 ]
check 'failed: the return steps mention its migrations' contains "$steps" 'deployment of 1.2 may have run Version2'
check 'failed: and the copy from before them' contains "$steps" 'app-20270102-000000.db'
return_to 1.1
deploy 1.1 Version1
check 'a Version without these migrations does not get them' contains "$(last_log)" '| Version 1.1 | migrations: none | database backup: none'
check 'a separate line assigns them to the failed deployment, with the copy' contains "$(cat "$BATCHBOOK_DEPLOY_LOG")" '| failed deployment of Version 1.2 | migrations that may have run: Version2 | database backup: app-20270102-000000.db'
deploy 1.3 'Version1 Version2'
check 'the next one does not repeat them' [ "$(log_lines)" = 5 ]

echo '# several failed attempts with migrations'
echo app-20270103-000000.db > copy-name
deploy 1.4 'Version1 Version2 Version3' crash
return_to 1.3
echo app-20270104-000000.db > copy-name
deploy 1.4 'Version1 Version2 Version3 Version4' crash-early
return_to 1.3
echo app-20270105-000000.db > copy-name
deploy 1.4 'Version1 Version2 Version3 Version4'
check 'every executed migration has a copy from before it' contains "$(tail -n 2 "$BATCHBOOK_DEPLOY_LOG")" '| failed deployment of Version 1.4 | migrations that may have run: Version3 | database backup: app-20270103-000000.db'
check 'a migration that did not run then has a new copy' contains "$(last_log)" '| Version 1.4 | migrations: Version4 | database backup: app-20270105-000000.db'

echo '# a container that keeps restarting is not a working Version'
reset
deploy 1.0
deploy 1.1
deploy 1.2
return_to 1.1
deploy 1.3 Version1 crash
sleep 2
check 'the container really keeps restarting' [ "$(docker inspect --format '{{.RestartCount}}' "$name-app-1")" -gt 0 ]
prod_before=$(image_id prod)
deploy 1.3 Version1
check 'repeated: refused' [ $status -ne 0 ]
check 'does not claim that the old container is running' lacks "$output" 'old container still runs'
check 'says what is wrong' contains "$output" 'version 1.3 does not work'
check 'tells to return first' contains "$output" 'First return to a version that works'
check 'gives the Version that worked, not the withdrawn one' contains "$output" "docker tag $name:1.1 $name:prod"
check ':prod stays as it was' [ "$(image_id prod)" = "$prod_before" ]
return_to 1.1
deploy 1.3 Version1
check 'after the return the deployment succeeds' [ $status -eq 0 ]
return_to 1.2
docker exec "$name-app-1" touch /mute
deploy 1.4
check 'running but not responding: refused' [ $status -ne 0 ]
check 'the Version from the deployment log broke: the one before it' contains "$output" "docker tag $name:1.1 $name:prod"
rm "$BATCHBOOK_DEPLOY_LOG"
deploy 1.4
check 'previous unknown: says so' contains "$output" 'previous version is not known'

echo '# log and pending file written before the script was translated (Polish words)'
reset
for version in 1.0 1.1 1.2 1.3 1.4; do upload $version Version1; done
docker tag "$name:1.0" "$name:prod"
start_container
# The order in the log is the reverse of the order of images in Docker, so the result shows which one was used.
cat > "$BATCHBOOK_DEPLOY_LOG" <<'LOG'
2026-12-20 10:00:00 | Wersja 1.4 | migracje: Version1 | kopia bazy: brak | poprzednia: brak
2026-12-20 11:00:00 | Wersja 1.3 | migracje: brak | kopia bazy: brak | poprzednia: 1.4
2026-12-20 12:00:00 | nieudane wdrożenie Wersji 1.2 | migracje, które mogły się wykonać: Version1 | kopia bazy: app-20261220-120000.db
2026-12-20 13:00:00 | Wersja 1.2 | migracje: nieznane | kopia bazy: app-20261220-120000.db | poprzednia: 1.3
2026-12-20 14:00:00 | Wersja 1.1 | migracje: brak | kopia bazy: brak | poprzednia: 1.2
2026-12-20 15:00:00 | Wersja 1.0 | migracje: brak | kopia bazy: brak | poprzednia: 1.1
LOG
deploy 1.0 Version1
check 'the previous Version is read from an old line' returns_to 1.1
check 'the new line is in English' contains "$(last_log)" '| Version 1.0 | migrations: none | database backup: none | previous: 1.1'
deploy 1.5 Version1
check 'the order of uploads is read from old and new lines' [ "$(versions)" = '1.0 1.1 1.2 1.3 1.5' ]
printf 'version=1.5\nprevious=brak\nmigrations=brak\nbackup=brak\n' > "$server/deployments.pending"
steps=$(sh "$script" return-steps 1.0)
check 'old pending file, no migrations: no warning about them' lacks "$steps" 'may have run'
deploy 1.5 Version1
check 'old pending file without the previous Version: read from a new line' returns_to 1.0
check 'and no line about a failed deployment' [ "$(log_lines)" = 9 ]
printf 'version=1.6\nprevious=1.5\nmigrations=nieznane\nbackup=brak\n' > "$server/deployments.pending"
steps=$(sh "$script" return-steps 1.5)
check 'old pending file, unknown migrations: warning in English' contains "$steps" 'may have run unknown, database copy from before: none.'
printf 'version=1.6\nprevious=1.5\nmigrations=Version2\nbackup=brak\n' > "$server/deployments.pending"
deploy 1.6 Version1
check 'the failed deployment from the old pending file gets an English line' contains "$(tail -n 2 "$BATCHBOOK_DEPLOY_LOG")" '| failed deployment of Version 1.6 | migrations that may have run: Version2 | database backup: none'
reset
deploy 1.2
deploy 1.3

echo '# container stopped or removed'
return_to 1.2
docker compose stop > /dev/null 2>&1
deploy 1.4
check 'stopped: refused' [ $status -ne 0 ]
check 'stopped: tells to start it' contains "$output" 'docker compose start app'
docker compose down > /dev/null 2>&1
deploy 1.4
check 'removed, but the database volume exists: refused' [ $status -ne 0 ]
check 'removed: says that there is no container' contains "$output" 'there is no app container'
return_to 1.2
deploy 1.4 '' crash
docker compose stop > /dev/null 2>&1
deploy 1.4
check 'stopped after a failed deployment: return, not start' lacks "$output" 'docker compose start app'
docker compose down > /dev/null 2>&1
deploy 1.4
check 'removed after a failed deployment: the Version that worked' contains "$output" "docker tag $name:1.2 $name:prod"

echo
if [ $failures -eq 0 ]; then echo 'All tests passed.'; else echo "Failed checks: $failures"; exit 1; fi
