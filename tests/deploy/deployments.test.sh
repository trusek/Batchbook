#!/bin/sh
# Test dziennika wdrożeń, retencji obrazów i kroków powrotu bin/deployments.sh (#105). Działa
# w kontenerze docker:cli z gniazdem Dockera. Gniazdo należy do hosta, więc projekt Compose
# i obrazy mają losową nazwę: skrypt nie widzi prawdziwych obrazów batchbook.
# Uruchomienie: README, „Dziennik wdrożeń”.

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
    # Obrazy, którym ponowne wdrożenie tej samej Wersji zabrało tag.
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
check() { # check <opis> <polecenie...>
    description=$1
    shift
    if "$@"; then ok "$description"; else not_ok "$description"; fi
}
contains() { echo "$1" | grep -qF -- "$2"; } # contains <tekst> <fragment>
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

# Kopia bazy jak z bin/backup-db.sh: potrzebuje działającego kontenera i pendrive'a.
cat > backup-db.sh <<'BACKUP'
docker exec "$BATCHBOOK_PROJECT-app-1" true || exit 1
[ -f copy-name ] || { echo 'błąd: brak znacznika' >&2; exit 1; }
echo "zapisano $(cat copy-name)"
BACKUP

# Aplikacja z busyboxa. Udaje to, o co pyta skrypt: migracje (wykonane pamięta
# na wolumenie bazy) i odpowiedź HTTP. Usterki: crash = kontener wstaje w kółko
# po migracjach, crash-early = przed nimi, mute = działa, ale nie odpowiada.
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

upload() { # upload <Wersja> [migracje] [usterka]: jak docker load przy wdrożeniu, przestawia też :prod
    rm -f "$work"/rootfs/migrations/* "$work"/rootfs/crash* "$work/rootfs/mute"
    for migration in ${2:-}; do touch "$work/rootfs/migrations/$migration.php"; done
    [ -z "${3:-}" ] || touch "$work/rootfs/$3"
    # Każde wgranie ma własne ID obrazu.
    date +%s%N > "$work/rootfs/id"
    tar -C "$work/rootfs" -c . | docker import \
        --change "ENV APP_VERSION=$1" --change "LABEL $name=1" --change 'CMD ["/start"]' - "$name:$1" > /dev/null
    docker tag "$name:$1" "$name:prod"
}
start_container() { docker compose up -d --no-build --force-recreate > /dev/null 2>&1; }
# Ta sama kolejność co w bin/deploy.ps1; kroki powrotu w $steps, reszta w $output.
deploy() { # deploy <Wersja> [migracje obrazu] [usterka]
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
return_to() { docker tag "$name:$1" "$name:prod" && start_container; } # return_to <Wersja>: ręczny powrót
reset() {
    remove_everything
    rm -f "$server"/deployments.*
    echo app-20270101-000000.db > copy-name
}
versions() { docker image ls --format '{{.Tag}}' "$name" | grep -v '^prod$' | sort | tr '\n' ' ' | sed 's/ $//'; }
image_id() { docker image inspect --format '{{.Id}}' "$name:$1"; }
log_lines() { if [ -f "$BATCHBOOK_DEPLOY_LOG" ]; then wc -l < "$BATCHBOOK_DEPLOY_LOG" | tr -d ' '; else echo 0; fi; }
last_log() { tail -n 1 "$BATCHBOOK_DEPLOY_LOG"; }
returns_to() { contains "$steps" "docker tag $name:$1 $name:prod"; } # returns_to <Wersja>

echo '# pierwsze wdrożenie, bez dziennika wdrożeń'
reset
deploy 1.0 Version1
check 'udaje się' [ $status -eq 0 ]
check 'dziennik wdrożeń ma jedną linię' [ "$(log_lines)" = 1 ]
check 'linia ma czas RRRR-MM-DD GG:MM:SS' sh -c "grep -qE '^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2} ' '$BATCHBOOK_DEPLOY_LOG'"
check 'linia ma Wersję, wszystkie migracje i brak kopii' contains "$(last_log)" '| Wersja 1.0 | migracje: Version1 | kopia bazy: brak'
check 'poprzednia Wersja nie jest znana' contains "$steps" 'previous version is not known'
check 'bez polecenia przestawienia obrazu' lacks "$steps" 'docker tag'

echo '# wdrożenie z migracjami i kopią bazy'
echo app-20270103-040506.db > copy-name
deploy 1.1 'Version1 Version2 Version3'
check 'poprzednia linia zostaje, dochodzi jedna' [ "$(log_lines)" = 2 ]
check 'linia ma Wersję, nowe migracje i nazwę kopii' contains "$(last_log)" '| Wersja 1.1 | migracje: Version2, Version3 | kopia bazy: app-20270103-040506.db'

echo '# polecenia powrotu'
check 'przestawiają :prod na poprzednią Wersję' returns_to 1.0
check 'odtwarzają kontener' contains "$steps" 'docker compose up -d --no-build --force-recreate'
check 'wskazują dziennik wdrożeń' contains "$steps" "$BATCHBOOK_DEPLOY_LOG"
check 'bez nieudanej próby: bez ostrzeżenia o migracjach spoza dziennika' lacks "$steps" 'may have run'
docker image rm "$name:1.0" > /dev/null
steps=$(sh "$script" return-steps 1.0)
check 'obrazu już nie ma: wdrożenie z tagu' contains "$steps" 'git checkout v1.0'
check 'obrazu już nie ma: bez docker tag' lacks "$steps" 'docker tag'

echo '# wdrożenie bez migracji'
deploy 1.2 'Version1 Version2 Version3'
check 'zapisuje „brak”' contains "$(last_log)" '| Wersja 1.2 | migracje: brak | kopia bazy: brak'

echo '# nieudana kopia bazy'
rm copy-name
deploy 1.3 'Version1 Version2 Version3 Version4'
check 'kończy się kodem różnym od 0' [ $status -ne 0 ]
check 'mówi, że działa stary kontener' contains "$output" 'backup failed, the old container still runs'
check 'stary kontener działa' [ "$(docker exec "$name-app-1" printenv APP_VERSION)" = 1.2 ]
check 'nie dopisuje linii do dziennika wdrożeń' [ "$(log_lines)" = 3 ]
check 'podaje powrót do działającej Wersji' returns_to 1.2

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
sh "$script" prepare 1.7 1.6 > /dev/null 2>&1
docker tag "$name:1.3" "$name:prod"
sh "$script" record > /dev/null
check 'obraz spod :prod zostaje' [ "$(versions)" = '1.1 1.3 1.4 1.5 1.6 1.7' ]
check ':prod dalej wskazuje ten sam obraz' [ "$(image_id 1.3)" = "$(image_id prod)" ]

echo '# obrazy spoza dziennika wdrożeń (zgubiony dziennik albo nieudane wdrożenie)'
reset
for version in 2.0 2.1 2.2 2.3; do upload $version; done
deploy 2.4
check 'zostają, dopóki mieszczą się w pięciu' [ "$(versions)" = '2.0 2.1 2.2 2.3 2.4' ]
deploy 2.5
deploy 2.6
check 'wypadają przed obrazami z dziennika' contains "$(versions)" '2.4 2.5 2.6'
check 'razem zostaje pięć' [ "$(versions | wc -w | tr -d ' ')" = 5 ]

echo '# ręczny powrót do najdawniej wgranej Wersji'
reset
for version in 1.0 1.1 1.2 1.3 1.4; do deploy $version; done
return_to 1.0
deploy 1.5
check 'zostaje Wersja, która działała tuż przed wdrożeniem' [ "$(versions)" = '1.0 1.1 1.2 1.3 1.4 1.5' ]
check 'i do niej prowadzą kroki powrotu' returns_to 1.0
deploy 1.6
check 'przy następnym wdrożeniu znów wypada najdawniej wgrana' [ "$(versions)" = '1.2 1.3 1.4 1.5 1.6' ]

echo '# powrót po ręcznym wycofaniu Wersji'
reset
deploy 1.0
deploy 1.1
deploy 1.2
return_to 1.1
deploy 1.1
check 'ponowne wdrożenie działającej Wersji: ta sprzed niej, nie wycofana' returns_to 1.0
deploy 1.1
check 'i jeszcze raz: bez zmian' returns_to 1.0
rm "$BATCHBOOK_DEPLOY_LOG"
deploy 1.1
check 'bez dziennika wdrożeń: poprzednia nie jest znana' contains "$steps" 'previous version is not known'
check 'i wskazuje dziennik wdrożeń' contains "$steps" "$BATCHBOOK_DEPLOY_LOG"

echo '# ponowienie wdrożenia, które nie zdążyło odpowiedzieć'
reset
deploy 1.0
deploy 1.1
deploy 1.2
return_to 1.1
deploy 1.3 '' mute
check 'nieudane: powrót do Wersji, która działała' returns_to 1.1
docker exec "$name-app-1" rm /mute
deploy 1.3
check 'ponowione udaje się' [ $status -eq 0 ]
check 'ponowione: dalej ta sama, nie wycofana' returns_to 1.1

echo '# następne wdrożenie po nieudanym, które wykonało migracje'
reset
deploy 1.0 Version1
deploy 1.1 Version1
echo app-20270102-000000.db > copy-name
deploy 1.2 'Version1 Version2' crash
check 'nieudane kończy się kodem różnym od 0' [ $status -ne 0 ]
check 'nieudane nie dopisuje linii do dziennika wdrożeń' [ "$(log_lines)" = 2 ]
check 'nieudane: kroki powrotu mówią o jego migracjach' contains "$steps" 'deployment of 1.2 may have run Version2'
check 'nieudane: i o kopii sprzed nich' contains "$steps" 'app-20270102-000000.db'
return_to 1.1
deploy 1.1 Version1
check 'Wersja bez tych migracji ich nie dostaje' contains "$(last_log)" '| Wersja 1.1 | migracje: brak | kopia bazy: brak'
check 'osobna linia przypisuje je nieudanemu wdrożeniu, z kopią' contains "$(cat "$BATCHBOOK_DEPLOY_LOG")" '| nieudane wdrożenie Wersji 1.2 | migracje, które mogły się wykonać: Version2 | kopia bazy: app-20270102-000000.db'
deploy 1.3 'Version1 Version2'
check 'kolejne już ich nie powtarza' [ "$(log_lines)" = 5 ]

echo '# kilka nieudanych prób z migracjami'
echo app-20270103-000000.db > copy-name
deploy 1.4 'Version1 Version2 Version3' crash
return_to 1.3
echo app-20270104-000000.db > copy-name
deploy 1.4 'Version1 Version2 Version3 Version4' crash-early
return_to 1.3
echo app-20270105-000000.db > copy-name
deploy 1.4 'Version1 Version2 Version3 Version4'
check 'każda wykonana migracja ma kopię sprzed siebie' contains "$(tail -n 2 "$BATCHBOOK_DEPLOY_LOG")" '| nieudane wdrożenie Wersji 1.4 | migracje, które mogły się wykonać: Version3 | kopia bazy: app-20270103-000000.db'
check 'migracja, która się wtedy nie wykonała, ma nową kopię' contains "$(last_log)" '| Wersja 1.4 | migracje: Version4 | kopia bazy: app-20270105-000000.db'

echo '# kontener, który wstaje w kółko, nie jest działającą Wersją'
reset
deploy 1.0
deploy 1.1
deploy 1.2
return_to 1.1
deploy 1.3 Version1 crash
sleep 2
check 'kontener naprawdę wstaje w kółko' [ "$(docker inspect --format '{{.RestartCount}}' "$name-app-1")" -gt 0 ]
prod_before=$(image_id prod)
deploy 1.3 Version1
check 'ponowienie: odmowa' [ $status -ne 0 ]
check 'nie twierdzi, że stary kontener działa' lacks "$output" 'old container still runs'
check 'mówi, co jest nie tak' contains "$output" 'version 1.3 does not work'
check 'każe najpierw wrócić' contains "$output" 'First return to a version that works'
check 'podaje Wersję, która działała, nie wycofaną' contains "$output" "docker tag $name:1.1 $name:prod"
check ':prod zostaje, jaki był' [ "$(image_id prod)" = "$prod_before" ]
return_to 1.1
deploy 1.3 Version1
check 'po powrocie wdrożenie się udaje' [ $status -eq 0 ]
return_to 1.2
docker exec "$name-app-1" touch /mute
deploy 1.4
check 'uruchomiony, ale nie odpowiada: odmowa' [ $status -ne 0 ]
check 'zepsuła się Wersja z dziennika wdrożeń: ta sprzed niej' contains "$output" "docker tag $name:1.1 $name:prod"
rm "$BATCHBOOK_DEPLOY_LOG"
deploy 1.4
check 'poprzednia nieznana: mówi to' contains "$output" 'previous version is not known'

echo '# kontener zatrzymany albo usunięty'
return_to 1.2
docker compose stop > /dev/null 2>&1
deploy 1.4
check 'zatrzymany: odmowa' [ $status -ne 0 ]
check 'zatrzymany: każe go uruchomić' contains "$output" 'docker compose start app'
docker compose down > /dev/null 2>&1
deploy 1.4
check 'usunięty, a wolumen z bazą jest: odmowa' [ $status -ne 0 ]
check 'usunięty: mówi, że kontenera nie ma' contains "$output" 'there is no app container'
return_to 1.2
deploy 1.4 '' crash
docker compose stop > /dev/null 2>&1
deploy 1.4
check 'zatrzymany po nieudanym wdrożeniu: powrót, nie uruchamianie' lacks "$output" 'docker compose start app'
docker compose down > /dev/null 2>&1
deploy 1.4
check 'usunięty po nieudanym wdrożeniu: Wersja, która działała' contains "$output" "docker tag $name:1.2 $name:prod"

echo
if [ $failures -eq 0 ]; then echo 'Wszystkie testy przeszły.'; else echo "Nieudanych sprawdzeń: $failures"; exit 1; fi
