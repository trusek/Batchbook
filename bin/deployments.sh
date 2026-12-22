#!/bin/sh
# Dziennik wdrożeń, retencja obrazów i kroki powrotu na serwerze (#105). Wywołuje go bin/deploy.ps1
# w katalogu z compose.yaml, w tej kolejności:
#   check-running <Wersja>              przed docker load; na wyjściu poprzednia Wersja, do której można wrócić
#   prepare <Wersja> <poprzednia>       przed podmianą kontenera, gdy :prod wskazuje już nowy obraz
#   record                              po podmianie
#   return-steps <poprzednia>           na końcu, także po błędzie
# <poprzednia> to numer Wersji albo „brak”, gdy nie jest znana.
# W dzienniku wdrożeń i w deployments.pending „brak” znaczy, że czegoś nie było, a „nieznane”, że były
# migracje, ale nie udało się odczytać ich nazw.
#
# Komunikaty po angielsku i bez polskich znaków, bo idą na konsolę PowerShella
# razem z komunikatami bin/deploy.ps1.
#
# Zmienne do testów (tests/deploy/deployments.test.sh), na serwerze domyślne:
#   BATCHBOOK_PROJECT        projekt Compose, a zarazem nazwa obrazu bez tagu
#   BATCHBOOK_DEPLOY_LOG     dziennik wdrożeń
#   BATCHBOOK_START_TIMEOUT  ile sekund czekać na odpowiedź aplikacji po podmianie kontenera

set -u

project=${BATCHBOOK_PROJECT:-batchbook}
image=$project
container=$project-app-1
log_file=${BATCHBOOK_DEPLOY_LOG:-$HOME/batchbook/deployments.log}
start_timeout=${BATCHBOOK_START_TIMEOUT:-120}
keep=5
# Trwające wdrożenie: zostaje po nieudanym starcie, bo ten mógł wykonać migracje.
pending_file=${log_file%.log}.pending

fail() {
    echo "ERROR: $1" >&2
    exit 1
}

pending() { sed -n "s/^$1=//p" "$pending_file" 2> /dev/null; } # pending <version|previous|migrations|backup>

container_exists() { docker container inspect "$container" > /dev/null 2>&1; }

running_version() {
    docker container inspect --format '{{range .Config.Env}}{{println .}}{{end}}' "$container" 2> /dev/null \
        | sed -n 's/^APP_VERSION=\([0-9][0-9]*\.[0-9][0-9]*\)$/\1/p'
}

# Wersja, która dobrze działała, zanim wdrożono podaną. Nie poprzednia linia dziennika wdrożeń: po
# ręcznym powrocie jest nią Wersja, z której się wycofano.
working_before() { # working_before <Wersja>
    before=
    [ "$(pending version)" != "$1" ] || before=$(pending previous)
    if [ "${before:-brak}" = brak ] && [ -f "$log_file" ]; then
        before=$(sed -n 's/^.* | \(Wersja [0-9.]*\) | .* | poprzednia: \([0-9.]*\)$/\1 \2/p' "$log_file" \
            | awk -v version="$1" '$2 "" == version { before = $3 } END { print before }')
    fi
    echo "${before:-brak}"
}

# Kontener, który wstaje w kółko albo nie odpowiada, nie jest Wersją, do której można wrócić ani z
# której da się zrobić kopię bazy przed migracjami. Odmowa przed docker load, żeby :prod się nie zmienił.
check_running() { # check_running <Wersja>
    running=$(running_version)
    if ! container_exists; then
        if docker volume inspect "${project}_db_data" > /dev/null 2>&1; then
            working=$(pending previous)
            refuse 'there is no app container, but its database volume exists' "${working:-brak}"
        fi
        echo brak
    elif [ "$(docker container inspect --format '{{.State.Status}}' "$container")" = exited ] && ! { [ -f "$pending_file" ] && [ "$(pending version)" = "$running" ]; }; then
        fail 'the app container is stopped, nothing was deployed. On the server: cd ~/batchbook, docker compose start app. Then deploy again.'
    elif ! wait_for_app 10; then
        refuse "the running version ${running:-(not known)} does not work: no HTTP response, see its log above" "$(working_before "$running")"
    elif [ "$running" = "$1" ]; then
        working_before "$1"
    else
        echo "${running:-brak}"
    fi
}

refuse() { # refuse <powód> <Wersja, która działała>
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

# Migracji, które wykonał nieudany start, następne wdrożenie już nie widzi i nie zrobi przed nimi kopii,
# a jego obraz może ich wcale nie mieć. Dlatego dostają własną linię, zanim zniknie po nich ślad.
# Te, które wciąż czekają na wykonanie, na pewno się nie wykonały.
log_failed_deployment() { # log_failed_deployment <migracje czekające na wykonanie>
    executed=
    for migration in $(pending migrations | tr ',' ' '); do
        case ",$1,brak," in
            *",$migration,"*) ;;
            *) executed="$executed, $migration" ;;
        esac
    done
    [ -z "$executed" ] || append_to_log "nieudane wdrożenie Wersji $(pending version) | migracje, które mogły się wykonać: ${executed#, } | kopia bazy: $(pending backup)"
}

migration_names() { grep -o 'Version[0-9]*' | paste -s -d , -; }

# Listę migracji trzeba spytać przed startem: potem nie wiadomo, które wykonało to wdrożenie.
prepare() {
    migrations=brak
    backup=brak
    if ! container_exists; then
        echo 'First deployment, no backup'
        # ls zamiast konsoli, żeby nie założyć wolumenu przed startem.
        migrations=$(docker run --rm "$image:prod" ls migrations | migration_names)
    elif docker compose run --rm --no-deps -T app php bin/console doctrine:migrations:up-to-date; then
        echo 'No new migrations, no backup'
    else
        echo 'New migrations, backup first'
        migrations=$(docker compose run --rm --no-deps -T app php bin/console doctrine:migrations:list | grep 'not migrated' | migration_names)
        message=$(sh backup-db.sh) || fail "backup failed, the old container still runs, deployment of $1 not recorded"
        echo "$message"
        # Komunikat ma nazwę pliku także wtedy, gdy baza się nie zmieniła od najnowszej kopii.
        backup=$(echo "$message" | grep -o 'app-[0-9-]*[.]db')
    fi
    log_failed_deployment "$migrations"
    printf 'version=%s\nprevious=%s\nmigrations=%s\nbackup=%s\n' "$1" "$2" "${migrations:-nieznane}" "${backup:-brak}" > "$pending_file" \
        || fail "cannot write $pending_file"
}

# docker compose up kończy się, zanim entrypoint wykona migracje i uruchomi serwer,
# więc dopiero odpowiedź HTTP znaczy, że Wersja działa.
wait_for_app() { # wait_for_app <sekundy>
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
    append_to_log "Wersja $version | migracje: $(pending migrations | sed 's/,/, /g') | kopia bazy: $(pending backup) | poprzednia: $(pending previous)"
    prune_images
    rm -f "$pending_file"
}

# Wersje z dziennika wdrożeń od najpóźniej wgranej, każda raz. Docker nie pamięta daty
# docker load, więc kolejność wgrań zna tylko ten dziennik.
logged_versions() {
    [ -f "$log_file" ] || return 0
    sed -n 's/^.* | Wersja \([0-9.]*\) | .*$/\1/p' "$log_file" \
        | awk '{ line[NR] = $0 } END { for (i = NR; i > 0; i--) if (!seen[line[i]]++) print line[i] }'
}

image_id() { docker image inspect --format '{{.Id}}' "$image:$1" 2>/dev/null; }

# Obrazy spoza dziennika wdrożeń (nieudane wdrożenie, zgubiony dziennik wdrożeń) idą na koniec
# kolejki zamiast od razu wypadać: jego zgubienie nie kasuje drogi powrotu.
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
        # Nowa Wersja już działa, więc nieudane sprzątanie nie jest błędem wdrożenia.
        docker image rm "$image:$version" > /dev/null \
            && echo "Removed old image $image:$version" \
            || echo "WARNING: cannot remove $image:$version" >&2
    done
}

return_steps() { # return_steps <poprzednia>
    if [ "$1" = brak ]; then
        echo "The previous version is not known. Choose one from $log_file and follow docs/wydania.md (Powrot do poprzedniej Wersji)."
        echo 'First deployment of a version: see README, Dziennik wdrozen (Obraz sprzed Wersji).'
        return
    fi
    echo "To return to the previous version $1:"
    echo "  1. Check in $log_file whether migrations ran after $1."
    if [ -f "$pending_file" ] && [ "$(pending migrations)" != brak ]; then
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
