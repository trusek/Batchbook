#!/bin/sh
# Test dziennika wdrożeń i retencji obrazów bin/deployments.sh (#105). Działa
# w kontenerze docker:cli z gniazdem Dockera. Gniazdo należy do hosta, więc
# obrazy i kontener mają losową nazwę: skrypt nie widzi prawdziwych obrazów batchbook.
# Uruchomienie: README, „Dziennik wdrożeń”.

set -u

script=/repo/bin/deployments.sh
work=$(mktemp -d)
name=batchbook-deployments-test-$(tr -dc 'a-z0-9' < /dev/urandom | head -c 8)
failures=0

export BATCHBOOK_IMAGE=$name
export BATCHBOOK_CONTAINER=$name
export BATCHBOOK_DEPLOY_LOG=$work/deployments.log
export BATCHBOOK_START_TIMEOUT=3

remove_images() {
    for reference in $(docker image ls --format '{{.Repository}}:{{.Tag}}' "$name"); do
        docker image rm "$reference" > /dev/null
    done
}
cleanup() {
    docker rm -f "$name" > /dev/null 2>&1
    remove_images
    rm -rf "$work"
}
trap cleanup EXIT
trap 'exit 1' HUP INT TERM

ok() { echo "ok   - $1"; }
not_ok() { echo "FAIL - $1"; failures=$((failures + 1)); }
check() { # check <opis> <polecenie...>
    description=$1
    shift
    if "$@"; then ok "$description"; else not_ok "$description"; fi
}
contains() { echo "$1" | grep -qF -- "$2"; } # contains <tekst> <fragment>
lacks() { ! contains "$1" "$2"; }

reset() {
    remove_images
    rm -f "$work"/deployments.*
}

# Obraz bez warstwy bazowej, z unikalną treścią, żeby każda Wersja miała własne ID.
upload() { # upload <Wersja>: jak docker load przy wdrożeniu, przestawia też :prod
    mkdir -p "$work/rootfs"
    date +%s%N > "$work/rootfs/id"
    echo "$1" >> "$work/rootfs/id"
    replaced=$(image_id "$1" 2> /dev/null)
    tar -C "$work/rootfs" -c id | docker import - "$name:$1" > /dev/null
    docker tag "$name:$1" "$name:prod"
    # Bez tagu nie znalazłoby go sprzątanie, a docker image prune objąłby cudze obrazy.
    [ -z "$replaced" ] || docker image rm "$replaced" > /dev/null
}
deploy() { # deploy <Wersja> [migracje] [kopia]
    upload "$1"
    sh "$script" prepare "${2:-brak}" "${3:-brak}" && sh "$script" record "$1" > "$work/out" 2>&1
}
versions() { docker image ls --format '{{.Tag}}' "$name" | grep -v '^prod$' | sort | tr '\n' ' ' | sed 's/ $//'; }
image_id() { docker image inspect --format '{{.Id}}' "$name:$1"; }
log_lines() { if [ -f "$BATCHBOOK_DEPLOY_LOG" ]; then wc -l < "$BATCHBOOK_DEPLOY_LOG" | tr -d ' '; else echo 0; fi; }
last_log() { tail -n 1 "$BATCHBOOK_DEPLOY_LOG"; }

# Aplikacja, która odpowiada: skrypt pyta ją przez php w jej kontenerze.
start_app() {
    printf '#!/bin/sh\nexit 0\n' > "$work/php"
    chmod +x "$work/php"
    docker run -d --name "$name" busybox sleep 3600 > /dev/null
    docker cp -q "$work/php" "$name:/bin/php"
}
start_app || exit 1

echo '# pierwsze wdrożenie, bez dziennika'
deploy 1.0
check 'dziennik ma jedną linię' [ "$(log_lines)" = 1 ]
check 'linia ma czas RRRR-MM-DD GG:MM:SS' sh -c "grep -qE '^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2} ' '$BATCHBOOK_DEPLOY_LOG'"
check 'linia ma Wersję, a bez migracji i kopii „brak”' contains "$(last_log)" '| Wersja 1.0 | migracje: brak | kopia bazy: brak'

echo '# wdrożenie z migracjami i kopią bazy'
deploy 1.1 Version20270101000000,Version20270102000000 app-20270103-040506.db
check 'poprzednia linia zostaje, dochodzi jedna' [ "$(log_lines)" = 2 ]
check 'linia ma Wersję, migracje i nazwę kopii' contains "$(last_log)" '| Wersja 1.1 | migracje: Version20270101000000, Version20270102000000 | kopia bazy: app-20270103-040506.db'

echo '# szóste wgranie'
reset
for version in 1.0 1.1 1.2 1.3 1.4; do deploy $version; done
check 'pięć obrazów zostaje' [ "$(versions)" = '1.0 1.1 1.2 1.3 1.4' ]
deploy 1.5
check 'znika najdawniej wgrany, zostaje pięć' [ "$(versions)" = '1.1 1.2 1.3 1.4 1.5' ]

echo '# ponownie wgrana stara Wersja'
deploy 1.1
deploy 1.6
check 'liczy się jako świeża, wypada następna w kolejce' [ "$(versions)" = '1.1 1.3 1.4 1.5 1.6' ]

echo '# :prod na najdawniej wgranym obrazie'
upload 1.7
docker tag "$name:1.3" "$name:prod"
sh "$script" prepare brak brak
sh "$script" record 1.7 > /dev/null
check 'obraz spod :prod zostaje' [ "$(versions)" = '1.1 1.3 1.4 1.5 1.6 1.7' ]
check ':prod dalej wskazuje ten sam obraz' [ "$(image_id 1.3)" = "$(image_id prod)" ]

echo '# obrazy spoza dziennika (zgubiony dziennik albo nieudane wdrożenie)'
reset
for version in 2.0 2.1 2.2 2.3; do upload $version; done
deploy 2.4
check 'zostają, dopóki mieszczą się w pięciu' [ "$(versions)" = '2.0 2.1 2.2 2.3 2.4' ]
deploy 2.5
deploy 2.6
check 'wypadają przed obrazami z dziennika' contains "$(versions)" '2.4 2.5 2.6'
check 'razem zostaje pięć' [ "$(versions | wc -w | tr -d ' ')" = 5 ]

echo '# aplikacja nie odpowiada po podmianie kontenera'
reset
deploy 1.0
docker stop -t 0 "$name" > /dev/null
deploy 1.1 Version20270101000000 app-20270101-000000.db
status=$?
check 'kończy się kodem różnym od 0' [ $status -ne 0 ]
check 'nie dopisuje linii do dziennika' [ "$(log_lines)" = 1 ]
docker start "$name" > /dev/null

echo '# następne udane wdrożenie po nieudanym'
deploy 1.2
check 'zapisuje migracje i kopię z nieudanej próby' contains "$(last_log)" '| Wersja 1.2 | migracje: Version20270101000000 | kopia bazy: app-20270101-000000.db'
deploy 1.3
check 'kolejne już ich nie powtarza' contains "$(last_log)" '| Wersja 1.3 | migracje: brak | kopia bazy: brak'

echo '# kilka nieudanych prób z migracjami'
sh "$script" prepare Version1,Version2 app-20270102-000000.db
sh "$script" prepare Version2,Version3 app-20270103-000000.db
deploy 1.4 Version3 app-20270104-000000.db
check 'migracje bez powtórzeń, kopia sprzed pierwszej z nich' contains "$(last_log)" '| Wersja 1.4 | migracje: Version1, Version2, Version3 | kopia bazy: app-20270102-000000.db'
sh "$script" prepare Version4 app-20270105-000000.db
deploy 1.5 Version4 app-20270106-000000.db
check 'migracja, która się wtedy nie wykonała, ma nową kopię' contains "$(last_log)" '| Wersja 1.5 | migracje: Version4 | kopia bazy: app-20270106-000000.db'

echo '# polecenia powrotu'
return_steps() { sh "$script" return-steps "$@" 2>&1; }
reset
check 'bez dziennika: poprzedniej Wersji nie ma' contains "$(return_steps 1.0)" 'No previous version'
check 'bez dziennika: żadnych poleceń docker' lacks "$(return_steps 1.0)" 'docker tag'
deploy 1.0
check 'po pierwszym wdrożeniu: poprzedniej Wersji nie ma' contains "$(return_steps 1.0 brak)" 'No previous version'
deploy 1.1
steps=$(return_steps 1.1 1.0)
check 'przestawiają :prod na poprzednią Wersję' contains "$steps" "docker tag $name:1.0 $name:prod"
check 'odtwarzają kontener' contains "$steps" 'docker compose up -d --no-build --force-recreate'
check 'wskazują dziennik wdrożeń' contains "$steps" "$BATCHBOOK_DEPLOY_LOG"
check 'nieudane wdrożenie 1.2: powrót do ostatniej z dziennika' contains "$(return_steps 1.2 brak)" "docker tag $name:1.1 $name:prod"
check 'po ręcznym powrocie: Wersja, która działała, nie ostatnia z dziennika' contains "$(return_steps 1.2 1.0)" "docker tag $name:1.0 $name:prod"
check 'działała nieudana Wersja spoza dziennika: ostatnia z dziennika' contains "$(return_steps 1.3 1.2)" "docker tag $name:1.1 $name:prod"
check 'ponowne wdrożenie tej samej Wersji: wcześniejsza' contains "$(return_steps 1.1 1.1)" "docker tag $name:1.0 $name:prod"
check 'bez nieudanej próby: bez ostrzeżenia o migracjach spoza dziennika' lacks "$steps" 'failed deployment'
sh "$script" prepare Version5 app-20270107-000000.db
steps=$(return_steps 1.2 1.1)
check 'nieudane wdrożenie: migracje, których nie ma w dzienniku' contains "$steps" 'Version5'
check 'nieudane wdrożenie: kopia sprzed tych migracji' contains "$steps" 'app-20270107-000000.db'
rm "$work/deployments.pending"
docker image rm "$name:1.0" > /dev/null
steps=$(return_steps 1.1 1.0)
check 'obrazu już nie ma: wdrożenie z tagu' contains "$steps" 'git checkout v1.0'
check 'obrazu już nie ma: bez docker tag' lacks "$steps" 'docker tag'

echo
if [ $failures -eq 0 ]; then echo 'Wszystkie testy przeszły.'; else echo "Nieudanych sprawdzeń: $failures"; exit 1; fi
