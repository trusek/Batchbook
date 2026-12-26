#!/bin/sh
# Deployment log, image retention and return steps on the server (#105). Called by bin/deploy.ps1
# in the directory with compose.yaml, in this order:
#   check-running <version>             before docker load; prints the previous version that can be returned to
#   prepare <version> <previous>        before replacing the container, when :prod already points to the new image
#   record                              after the replacement
#   return-steps <previous>             at the end, also after an error
# <previous> is a version number, or "none" when it is not known.
# In the deployment log and in deployments.pending "none" means that there was nothing, and "unknown" that there
# were migrations, but their names could not be read.
#
# Files written before the script was translated have the Polish words ("Wersja", "poprzednia", "brak",
# "nieznane") and stay on the server, so every read accepts both.
#
# Messages are ASCII only, because they go to the PowerShell console
# together with the messages of bin/deploy.ps1.
#
# Variables for tests (tests/deploy/deployments.test.sh), defaults on the server:
#   BATCHBOOK_PROJECT        Compose project, and also the image name without a tag
#   BATCHBOOK_DEPLOY_LOG     deployment log
#   BATCHBOOK_START_TIMEOUT  how many seconds to wait for the app to respond after the container is replaced

set -u

project=${BATCHBOOK_PROJECT:-batchbook}
image=$project
container=$project-app-1
log_file=${BATCHBOOK_DEPLOY_LOG:-$HOME/batchbook/deployments.log}
start_timeout=${BATCHBOOK_START_TIMEOUT:-120}
keep=5
# Deployment in progress: stays after a failed start, because that start may have run migrations.
pending_file=${log_file%.log}.pending

fail() {
    echo "ERROR: $1" >&2
    exit 1
}

# pending <version|previous|migrations|backup>
pending() { sed -n "s/^$1=//p" "$pending_file" 2> /dev/null | sed 's/^brak$/none/; s/^nieznane$/unknown/'; }

container_exists() { docker container inspect "$container" > /dev/null 2>&1; }

running_version() {
    docker container inspect --format '{{range .Config.Env}}{{println .}}{{end}}' "$container" 2> /dev/null \
        | sed -n 's/^APP_VERSION=\([0-9][0-9]*\.[0-9][0-9]*\)$/\1/p'
}

# The version that worked well before the given one was deployed. Not the previous line of the deployment log:
# after a manual return that is the version that was withdrawn.
working_before() { # working_before <version>
    before=
    [ "$(pending version)" != "$1" ] || before=$(pending previous)
    if [ "${before:-none}" = none ] && [ -f "$log_file" ]; then
        before=$(sed -n -E 's/^.* \| (Wersja|Version) ([0-9.]*) \| .* \| (poprzednia|previous): ([0-9.]*)$/\2 \4/p' "$log_file" \
            | awk -v version="$1" '$1 "" == version { before = $2 } END { print before }')
    fi
    echo "${before:-none}"
}

# A container that keeps restarting or does not respond is not a version that can be returned to or
# whose database can be backed up before migrations. Refused before docker load, so that :prod does not change.
check_running() { # check_running <version>
    running=$(running_version)
    if ! container_exists; then
        if docker volume inspect "${project}_db_data" > /dev/null 2>&1; then
            working=$(pending previous)
            refuse 'there is no app container, but its database volume exists' "${working:-none}"
        fi
        echo none
    elif [ "$(docker container inspect --format '{{.State.Status}}' "$container")" = exited ] && ! { [ -f "$pending_file" ] && [ "$(pending version)" = "$running" ]; }; then
        fail 'the app container is stopped, nothing was deployed. On the server: cd ~/batchbook, docker compose start app. Then deploy again.'
    elif ! wait_for_app 10; then
        refuse "the running version ${running:-(not known)} does not work: no HTTP response, see its log above" "$(working_before "$running")"
    elif [ "$running" = "$1" ]; then
        working_before "$1"
    else
        echo "${running:-none}"
    fi
}

refuse() { # refuse <reason> <version that worked>
    {
        echo "ERROR: $1. Nothing was deployed."
        echo 'First return to a version that works, then deploy again.'
        return_steps "$2"
    } >&2
    exit 1
}

append_to_log() {
    line="$(date '+%Y-%m-%d %H:%M:%S') | $1"
    echo "$line" >> "$log_file" || fail "cannot write $log_file"
    echo "Recorded in $log_file: $line"
}

# Migrations run by a failed start are no longer seen by the next deployment, which will not make a backup before
# them, and its image may not have them at all. So they get their own line before the trace of them disappears.
# Those still waiting to run certainly did not run.
log_failed_deployment() { # log_failed_deployment <migrations waiting to run>
    executed=
    for migration in $(pending migrations | tr ',' ' '); do
        case ",$1,none," in
            *",$migration,"*) ;;
            *) executed="$executed, $migration" ;;
        esac
    done
    [ -z "$executed" ] || append_to_log "failed deployment of Version $(pending version) | migrations that may have run: ${executed#, } | database backup: $(pending backup)"
}

migration_names() { grep -o 'Version[0-9]*' | paste -s -d , -; }

# The list of migrations must be requested before the start: later it is not known which ones this deployment ran.
prepare() {
    migrations=none
    backup=none
    if ! container_exists; then
        echo 'First deployment, no backup'
        # ls instead of the console, so as not to create the volume before the start.
        migrations=$(docker run --rm "$image:prod" ls migrations | migration_names)
    elif docker compose run --rm --no-deps -T app php bin/console doctrine:migrations:up-to-date; then
        echo 'No new migrations, no backup'
    else
        echo 'New migrations, backup first'
        migrations=$(docker compose run --rm --no-deps -T app php bin/console doctrine:migrations:list | grep 'not migrated' | migration_names)
        message=$(sh backup-db.sh) || fail "backup failed, the old container still runs, deployment of $1 not recorded"
        echo "$message"
        # The message has the file name also when the database has not changed since the latest copy.
        backup=$(echo "$message" | grep -o 'app-[0-9-]*[.]db')
    fi
    log_failed_deployment "$migrations"
    printf 'version=%s\nprevious=%s\nmigrations=%s\nbackup=%s\n' "$1" "$2" "${migrations:-unknown}" "${backup:-none}" > "$pending_file" \
        || fail "cannot write $pending_file"
}

# docker compose up ends before the entrypoint runs the migrations and starts the server,
# so only an HTTP response means that the version works.
wait_for_app() { # wait_for_app <seconds>
    deadline=$(($(date +%s) + $1))
    until docker exec "$container" php -r 'exit(@file_get_contents("http://localhost/") === false ? 1 : 0);' > /dev/null 2>&1; do
        if [ "$(date +%s)" -ge $deadline ]; then
            docker logs --tail 20 "$container" >&2
            return 1
        fi
        sleep 1
    done
}

record() {
    [ -f "$pending_file" ] || fail "no $pending_file, run prepare first"
    version=$(pending version)
    wait_for_app "$start_timeout" || fail "the app did not respond within $start_timeout s, deployment of $version not recorded in $log_file"
    append_to_log "Version $version | migrations: $(pending migrations | sed 's/,/, /g') | database backup: $(pending backup) | previous: $(pending previous)"
    prune_images
    rm -f "$pending_file"
}

# Versions from the deployment log, most recently uploaded first, each once. Docker does not remember the date
# of docker load, so only this log knows the order of uploads.
logged_versions() {
    [ -f "$log_file" ] || return 0
    sed -n -E 's/^.* \| (Wersja|Version) ([0-9.]*) \| .*$/\2/p' "$log_file" \
        | awk '{ line[NR] = $0 } END { for (i = NR; i > 0; i--) if (!seen[line[i]]++) print line[i] }'
}

image_id() { docker image inspect --format '{{.Id}}' "$image:$1" 2>/dev/null; }

# Images missing from the deployment log (failed deployment, lost deployment log) go to the end
# of the queue instead of being dropped at once: losing the log does not delete the way back.
prune_images() {
    prod_id=$(image_id prod) || {
        echo "WARNING: no $image:prod image, old images not removed" >&2
        return 0
    }
    previous_id=$(image_id "$(pending previous)")
    kept=0
    for version in $( { logged_versions; docker image ls --format '{{.Tag}}' "$image" | grep '^[0-9][0-9]*\.[0-9][0-9]*$'; } | awk '!seen[$0]++'); do
        id=$(image_id "$version") || continue
        kept=$((kept + 1))
        if [ $kept -le $keep ] || [ "$id" = "$prod_id" ] || [ "$id" = "$previous_id" ]; then
            continue
        fi
        # The new version already works, so a failed cleanup is not a deployment error.
        docker image rm "$image:$version" > /dev/null \
            && echo "Removed old image $image:$version" \
            || echo "WARNING: cannot remove $image:$version" >&2
    done
}

return_steps() { # return_steps <previous>
    if [ "$1" = none ]; then
        echo "The previous version is not known. Choose one from $log_file and follow docs/releases.md (Returning to the previous Version)."
        echo 'First deployment of a version: see README, Deployment log (Image from before Versions).'
        return
    fi
    echo "To return to the previous version $1:"
    echo "  1. Check in $log_file whether migrations ran after $1."
    if [ -f "$pending_file" ] && [ "$(pending migrations)" != none ]; then
        echo "     Not in the log: the deployment of $(pending version) may have run $(pending migrations), database copy from before: $(pending backup)."
    fi
    if image_id "$1" > /dev/null; then
        echo '  2. On the server:'
        echo '       cd ~/batchbook'
        echo "       docker tag $image:$1 $image:prod"
        echo '       docker compose up -d --no-build --force-recreate'
    else
        echo '  2. Its image is no longer on the server, so deploy it again from the PC:'
        echo "       git checkout v$1"
        echo '       powershell -ExecutionPolicy Bypass -File bin\deploy.ps1'
        echo "     If the app does not work now, first switch to a version whose image is still there: docker image ls $image."
    fi
}

command=${1:-}
[ $# -gt 0 ] && shift
case $command:$# in
    check-running:1) check_running "$1" ;;
    prepare:2) prepare "$1" "$2" ;;
    record:0) record ;;
    return-steps:1) return_steps "$1" ;;
    *) fail 'usage: deployments.sh check-running <version> | prepare <version> <previous> | record | return-steps <previous>' ;;
esac
