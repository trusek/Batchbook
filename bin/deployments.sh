#!/bin/sh
# Dziennik wdrożeń i retencja obrazów na serwerze (#105). Wywołuje go bin/deploy.ps1, w tej kolejności:
#   prepare <migracje> <kopia>        przed podmianą kontenera
#   record <Wersja>                   po niej: czeka na odpowiedź aplikacji i dopisuje linię,
#                                     potem usuwa obrazy spoza 5 najpóźniej wgranych
#   return-steps <Wersja> [<działająca przed wdrożeniem>]
#                                     wypisuje polecenia powrotu do poprzedniej Wersji
# Listy migracji są rozdzielone przecinkami bez spacji; „brak” znaczy, że nic nie było.
#
# Komunikaty po angielsku i bez polskich znaków, bo idą na konsolę PowerShella
# razem z komunikatami bin/deploy.ps1.
#
# Zmienne do testów (tests/deploy/deployments.test.sh), na serwerze domyślne:
#   BATCHBOOK_IMAGE          nazwa obrazu bez tagu
#   BATCHBOOK_CONTAINER      kontener aplikacji
#   BATCHBOOK_DEPLOY_LOG     dziennik wdrożeń
#   BATCHBOOK_START_TIMEOUT  ile sekund czekać na odpowiedź aplikacji

set -u

image=${BATCHBOOK_IMAGE:-batchbook}
container=${BATCHBOOK_CONTAINER:-batchbook-app-1}
log_file=${BATCHBOOK_DEPLOY_LOG:-$HOME/batchbook/deployments.log}
start_timeout=${BATCHBOOK_START_TIMEOUT:-120}
keep=5
pending_file=${log_file%.log}.pending

fail() {
    echo "ERROR: $1" >&2
    exit 1
}

# Nieudany start mógł wykonać migracje, a następna próba już ich nie zobaczy
# i nie zrobi kopii. Dlatego migracje nieudanej próby, których nowa próba nie ma
# na liście (czyli się wykonały), przechodzą razem z ówczesną kopią do następnej
# linii dziennika.
prepare() {
    migrations=$1
    backup=$2
    if [ -f "$pending_file" ]; then
        executed=
        for migration in $(sed -n 1p "$pending_file" | tr ',' ' '); do
            case ",$1,brak," in
                *",$migration,"*) ;;
                *) executed=$executed$migration, ;;
            esac
        done
        if [ -n "$executed" ]; then
            if [ "$migrations" = brak ]; then migrations=${executed%,}; else migrations=$executed$migrations; fi
            pending_backup=$(sed -n 2p "$pending_file")
            [ "$pending_backup" = brak ] || backup=$pending_backup
        fi
    fi
    printf '%s\n%s\n' "$migrations" "$backup" > "$pending_file" || fail "cannot write $pending_file"
}

# docker compose up kończy się, zanim entrypoint wykona migracje i uruchomi serwer,
# więc dopiero odpowiedź HTTP znaczy, że nowa Wersja działa.
wait_for_app() {
    deadline=$(($(date +%s) + start_timeout))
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
    wait_for_app || fail "the app did not respond within $start_timeout s, deployment of $1 not recorded in $log_file"
    migrations=$(sed -n 1p "$pending_file" | sed 's/,/, /g')
    backup=$(sed -n 2p "$pending_file")
    line="$(date '+%Y-%m-%d %H:%M:%S') | Wersja $1 | migracje: $migrations | kopia bazy: $backup"
    echo "$line" >> "$log_file" || fail "cannot write $log_file"
    rm -f "$pending_file"
    echo "Recorded in $log_file: $line"
    prune_images
}

# Wersje z dziennika od najpóźniej wgranej, każda raz. Docker nie pamięta daty
# docker load, więc kolejność wgrań zna tylko dziennik.
logged_versions() {
    [ -f "$log_file" ] || return 0
    sed -n 's/^.* | Wersja \([0-9.]*\) | .*$/\1/p' "$log_file" \
        | awk '{ line[NR] = $0 } END { for (i = NR; i > 0; i--) if (!seen[line[i]]++) print line[i] }'
}

image_id() { docker image inspect --format '{{.Id}}' "$image:$1" 2>/dev/null; }

# Obrazy spoza dziennika (nieudane wdrożenie, zgubiony dziennik) idą na koniec
# kolejki zamiast od razu wypadać: zgubiony dziennik nie kasuje drogi powrotu.
prune_images() {
    prod_id=$(image_id prod) || {
        echo "WARNING: no $image:prod image, old images not removed" >&2
        return 0
    }
    kept=0
    for version in $( { logged_versions; docker image ls --format '{{.Tag}}' "$image" | grep '^[0-9][0-9]*\.[0-9][0-9]*$'; } | awk '!seen[$0]++'); do
        id=$(image_id "$version") || continue
        kept=$((kept + 1))
        if [ $kept -le $keep ] || [ "$id" = "$prod_id" ]; then
            continue
        fi
        # Nowa Wersja już działa, więc nieudane sprzątanie nie jest błędem wdrożenia.
        docker image rm "$image:$version" > /dev/null \
            && echo "Removed old image $image:$version" \
            || echo "WARNING: cannot remove $image:$version" >&2
    done
}

# Wersja, która działała przed wdrożeniem, a nie ostatnia z dziennika: po ręcznym
# powrocie ostatnia w dzienniku jest ta, z której właśnie się wycofano. Spoza
# dziennika się nie liczy, bo jej wdrożenie się nie udało.
previous_version() { # previous_version <wdrażana> <działająca przed wdrożeniem>
    { logged_versions | grep -xF -e "$2"; logged_versions; } | grep -vxF -e "$1" | head -n 1
}

return_steps() {
    previous=$(previous_version "$1" "${2:-brak}")
    if [ -z "$previous" ]; then
        echo "No previous version in $log_file, nothing to return to (first deployment: see README, Dziennik wdrozen)."
        return
    fi
    echo "To return to the previous version $previous:"
    echo "  1. Check in $log_file whether migrations ran after $previous."
    # Nieudanego wdrożenia nie ma w dzienniku, ale jego migracje mogły się wykonać.
    if [ -f "$pending_file" ] && [ "$(sed -n 1p "$pending_file")" != brak ]; then
        echo "     Not in the log: a failed deployment may have run $(sed -n 1p "$pending_file"), database copy from before: $(sed -n 2p "$pending_file")."
    fi
    if image_id "$previous" > /dev/null; then
        echo '  2. On the server:'
        echo '       cd ~/batchbook'
        echo "       docker tag $image:$previous $image:prod"
        echo '       docker compose up -d --no-build --force-recreate'
    else
        echo '  2. Its image is no longer on the server, so deploy it again from the PC:'
        echo "       git checkout v$previous"
        echo '       powershell -ExecutionPolicy Bypass -File bin\deploy.ps1'
    fi
}

command=${1:-}
[ $# -gt 0 ] && shift
case $command in
    prepare) prepare "$1" "$2" ;;
    record) record "$1" ;;
    return-steps) return_steps "$@" ;;
    *) fail 'usage: deployments.sh prepare <migrations> <backup> | record <version> | return-steps <version> [<running version>]' ;;
esac
