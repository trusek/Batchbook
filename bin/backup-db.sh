#!/bin/sh
# Kopia bazy z działającego kontenera na pendrive (#33). Uruchamiana na serwerze
# bez argumentów: codziennie z crona i przez bin/deploy.ps1 przed migracjami.
#
# Spójna kopia przez VACUUM INTO w kontenerze, potem docker cp. Zapisuje
# app-RRRRMMDD-GGMMSS.db tylko wtedy, gdy treść różni się od najnowszej kopii,
# i nigdy nie kasuje starych. Pisze tylko do katalogu ze znacznikiem
# .batchbook-backup (pendrive zamontowany, #41). Każdy przebieg dopisuje jedną
# linię do logu i zapisuje plik stanu w kontenerze aplikacji
# (/app/var/data/backup-status na wolumenie bazy), który czyta strona „Stan
# usług” (#42). Kod wyjścia: 0 = zapisano albo bez zmian, 1 = błąd.
#
# Zmienne do testów (tests/backup/backup-db.test.sh), na serwerze domyślne:
#   BATCHBOOK_CONTAINER   kontener aplikacji
#   BATCHBOOK_BACKUP_DIR  katalog kopii
#   BATCHBOOK_BACKUP_LOG  plik logu

set -u

container=${BATCHBOOK_CONTAINER:-batchbook-app-1}
dir=${BATCHBOOK_BACKUP_DIR:-/mnt/backup/batchbook}
log_file=${BATCHBOOK_BACKUP_LOG:-$HOME/batchbook/backup.log}
marker=.batchbook-backup
inner=/tmp/batchbook-backup.db
tmp=$dir/.app-new.db.tmp

# Linia z czasem do logu i bez czasu na wyjście. Cron kieruje wyjście do tego
# samego logu (żeby było widać błędy spoza skryptu), więc wtedy jej nie dublujemy.
log() {
    echo "$(date '+%Y-%m-%d %H:%M:%S') $1" >> "$log_file"
    [ /dev/stdout -ef "$log_file" ] || echo "$1"
}

# Plik stanu dla aplikacji: result=ok|error, at=czas przebiegu, message=to samo
# co w logu. Zapis przez docker exec, bo aplikacja nie widzi plików hosta; gdy
# kontener nie działa, stanu nie da się zapisać, ale wtedy aplikacja też nie działa.
# Atomowo (tmp + mv), żeby aplikacja nie przeczytała połowy pliku.
status() {
    printf 'result=%s\nat=%s\nmessage=%s\n' "$1" "$(date '+%Y-%m-%dT%H:%M:%S%z')" "$2" \
        | docker exec -i "$container" sh -c 'cat > /app/var/data/backup-status.tmp && mv /app/var/data/backup-status.tmp /app/var/data/backup-status' \
        > /dev/null 2>&1
}

fail() {
    log "błąd: $1" >&2
    status error "$1"
    exit 1
}

succeed() {
    log "$1"
    status ok "$1"
    exit 0
}

# Wyjście polecenia w jednej linii do logu.
one_line() { tr '\n' ' ' | cut -c 1-300; }

if [ ! -f "$dir/$marker" ]; then
    fail "brak znacznika $dir/$marker (pendrive niezamontowany?)"
fi

# Cron i wdrożenie mogą trafić na siebie: drugi przebieg czeka na pierwszy.
# Blokada na znaczniku, więc stałe nazwy plików tymczasowych nie kolidują.
# Bez -w, bo BusyBox (kontener testu) go nie ma.
exec 9< "$dir/$marker"
flock 9 || fail "blokada $dir/$marker"

trap 'rm -f "$tmp"; docker exec "$container" rm -f "$inner" > /dev/null 2>&1' EXIT
trap 'exit 1' HUP INT TERM

docker exec "$container" rm -f "$inner" > /dev/null 2>&1
if ! out=$(docker exec "$container" php bin/console dbal:run-sql "VACUUM INTO '$inner'" 2>&1); then
    fail "VACUUM INTO w kontenerze $container: $(echo "$out" | one_line)"
fi
if ! out=$(docker cp "$container:$inner" "$tmp" 2>&1); then
    fail "docker cp: $(echo "$out" | one_line)"
fi

latest=$(ls "$dir" | grep '^app-[0-9]\{8\}-[0-9]\{6\}\.db$' | sort | tail -n 1)
if [ -n "$latest" ] && cmp -s "$tmp" "$dir/$latest"; then
    succeed "bez zmian (najnowsza kopia $latest)"
fi

name=app-$(date '+%Y%m%d-%H%M%S').db
if [ -e "$dir/$name" ]; then
    fail "kopia $name już istnieje"
fi
if ! out=$(mv "$tmp" "$dir/$name" 2>&1); then
    fail "zapis $dir/$name: $(echo "$out" | one_line)"
fi
succeed "zapisano $name"
