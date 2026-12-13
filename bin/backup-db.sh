#!/bin/sh
# Kopia bazy z działającego kontenera na pendrive (#33). Uruchamiana na serwerze
# bez argumentów: codziennie z crona i przez bin/deploy.ps1 przed migracjami.
#
# Spójna kopia przez VACUUM INTO w kontenerze, potem docker cp. Zapisuje
# app-RRRRMMDD-GGMMSS.db tylko wtedy, gdy treść różni się od najnowszej kopii,
# i nigdy nie kasuje starych. Pisze tylko do katalogu ze znacznikiem
# .batchbook-backup (pendrive zamontowany, #41). Każdy przebieg dopisuje jedną
# linię do logu. Kod wyjścia: 0 = zapisano albo bez zmian, 1 = błąd.
#
# Zmienne do testów (tests/backup/backup-db.test.sh), na serwerze domyślne:
#   BATCHBOOK_CONTAINER   kontener aplikacji
#   BATCHBOOK_BACKUP_DIR  katalog kopii
#   BATCHBOOK_BACKUP_LOG  plik logu

set -u

container=${BATCHBOOK_CONTAINER:-batchbook-app-1}
dir=${BATCHBOOK_BACKUP_DIR:-/mnt/backup/batchbook}
log=${BATCHBOOK_BACKUP_LOG:-$HOME/batchbook/backup.log}
marker=.batchbook-backup
inner=/tmp/batchbook-backup.db
tmp=$dir/.app-new.db.tmp

log() {
    echo "$(date '+%Y-%m-%d %H:%M:%S') $1" >> "$log"
    echo "$1"
}

fail() {
    echo "$(date '+%Y-%m-%d %H:%M:%S') błąd: $1" >> "$log"
    echo "backup-db: błąd: $1" >&2
    exit 1
}

# Wyjście polecenia w jednej linii do logu.
one_line() { tr '\n' ' ' | cut -c 1-300; }

if [ ! -f "$dir/$marker" ]; then
    fail "brak znacznika $dir/$marker (pendrive niezamontowany?)"
fi

trap 'rm -f "$tmp"' EXIT

docker exec "$container" rm -f "$inner" > /dev/null 2>&1
if ! out=$(docker exec "$container" php bin/console dbal:run-sql "VACUUM INTO '$inner'" 2>&1); then
    fail "VACUUM INTO w kontenerze $container: $(echo "$out" | one_line)"
fi
if ! out=$(docker cp "$container:$inner" "$tmp" 2>&1); then
    fail "docker cp: $(echo "$out" | one_line)"
fi
docker exec "$container" rm -f "$inner" > /dev/null 2>&1

latest=$(ls "$dir" | grep '^app-[0-9]\{8\}-[0-9]\{6\}\.db$' | sort | tail -n 1)
if [ -n "$latest" ] && cmp -s "$tmp" "$dir/$latest"; then
    log "bez zmian (najnowsza kopia $latest)"
    exit 0
fi

name=app-$(date '+%Y%m%d-%H%M%S').db
if [ -e "$dir/$name" ]; then
    fail "kopia $name już istnieje"
fi
if ! out=$(mv "$tmp" "$dir/$name" 2>&1); then
    fail "zapis $dir/$name: $(echo "$out" | one_line)"
fi
log "zapisano $name"
