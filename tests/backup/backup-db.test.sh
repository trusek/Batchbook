#!/bin/sh
# Test skryptu kopii bazy bin/backup-db.sh (#33). Działa w kontenerze docker:cli
# z gniazdem Dockera, na tymczasowym kontenerze aplikacji z obrazu prod
# i katalogu kopii wewnątrz kontenera testu. Nie dotyka serwera.
# Uruchomienie: README, „Kopie zapasowe bazy”.

set -u

image=${TEST_IMAGE:-batchbook-backup-test}
app=batchbook-backup-test-app
script=/repo/bin/backup-db.sh
work=$(mktemp -d)
failures=0

export BATCHBOOK_CONTAINER=$app
export BATCHBOOK_BACKUP_DIR=$work/backup
export BATCHBOOK_BACKUP_LOG=$work/backup.log

cleanup() {
    docker rm -f $app > /dev/null 2>&1
    rm -rf "$work"
}
trap cleanup EXIT

ok() { echo "ok   - $1"; }
not_ok() { echo "FAIL - $1"; failures=$((failures + 1)); }
check() { # check <opis> <polecenie...>
    description=$1
    shift
    if "$@"; then ok "$description"; else not_ok "$description"; fi
}

backups() { ls "$BATCHBOOK_BACKUP_DIR" 2>/dev/null | grep '^app-[0-9]\{8\}-[0-9]\{6\}\.db$'; }
backup_count() { backups | wc -l | tr -d ' '; }
log_lines() { if [ -f "$BATCHBOOK_BACKUP_LOG" ]; then wc -l < "$BATCHBOOK_BACKUP_LOG" | tr -d ' '; else echo 0; fi; }
last_log() { tail -n 1 "$BATCHBOOK_BACKUP_LOG"; }
dir_entries() { ls -A "$BATCHBOOK_BACKUP_DIR" | wc -l | tr -d ' '; }
contains() { echo "$1" | grep -q "$2"; } # contains <tekst> <wzorzec>
md5() { md5sum "$1" | cut -d ' ' -f 1; }
# Plik stanu kopii w kontenerze aplikacji (czyta go strona „Stan usług”, #42).
status_field() { docker exec $app sed -n "s/^$1=//p" /app/var/data/backup-status 2>/dev/null; }
status_at_valid() { status_field at | grep -q '^[0-9]\{4\}-[0-9]\{2\}-[0-9]\{2\}T[0-9]\{2\}:[0-9]\{2\}:[0-9]\{2\}[+-][0-9]\{4\}$'; }

run_backup() { # wynik w $status, $stdout, $stderr
    sh "$script" > "$work/out" 2> "$work/err"
    status=$?
    stdout=$(cat "$work/out")
    stderr=$(cat "$work/err")
}

sql() { docker exec $app php bin/console dbal:run-sql "$1" > /dev/null; }
add_batch() {
    sql "INSERT INTO batch (name, type, created_at) VALUES ('$1', 'wine', '2026-12-13 12:00:00')"
}

# Uruchamia PHP na pliku kopii wewnątrz kontenera aplikacji (na hoście nie ma sqlite3).
query_copy() { # query_copy <plik> <sql>
    docker cp "$1" $app:/tmp/check.db > /dev/null
    docker exec $app php -r '$p = new PDO("sqlite:/tmp/check.db"); foreach ($p->query($argv[1]) as $r) { echo $r[0], "\n"; }' "$2"
}

echo "# start kontenera aplikacji z obrazu $image"
docker rm -f $app > /dev/null 2>&1
docker run -d --name $app -e APP_SECRET=test $image > /dev/null || exit 1
i=0
until docker exec $app php bin/console doctrine:migrations:up-to-date > /dev/null 2>&1; do
    i=$((i + 1))
    if [ $i -gt 60 ]; then echo "Kontener aplikacji nie wstał"; docker logs $app; exit 1; fi
    sleep 1
done
add_batch 'Nastaw przed kopią'

echo '# bez znacznika .batchbook-backup'
mkdir -p "$BATCHBOOK_BACKUP_DIR"
run_backup
check 'kończy się kodem różnym od 0' [ "$status" -ne 0 ]
check 'mówi na stderr o brakującym znaczniku' contains "$stderr" batchbook-backup
check 'nie tworzy żadnego pliku w katalogu kopii' [ -z "$(ls -A "$BATCHBOOK_BACKUP_DIR")" ]
check 'dopisuje do logu linię z błędem' contains "$(last_log)" 'błąd'
check 'plik stanu: result=error' [ "$(status_field result)" = error ]
check 'plik stanu: powód z brakującym znacznikiem' contains "$(status_field message)" batchbook-backup
check 'plik stanu: czas przebiegu RRRR-MM-DDTGG:MM:SS+ZZZZ' status_at_valid

echo '# pierwsza kopia'
touch "$BATCHBOOK_BACKUP_DIR/.batchbook-backup"
run_backup
first=$(backups)
check 'kończy się kodem 0' [ "$status" -eq 0 ]
check 'zapisuje jedną kopię app-RRRRMMDD-GGMMSS.db' [ "$(backup_count)" = 1 ]
check 'kopia przechodzi PRAGMA integrity_check' [ "$(query_copy "$BATCHBOOK_BACKUP_DIR/$first" 'PRAGMA integrity_check')" = ok ]
check 'kopia zawiera dane z chwili kopii' [ "$(query_copy "$BATCHBOOK_BACKUP_DIR/$first" 'SELECT name FROM batch')" = 'Nastaw przed kopią' ]
check 'log: zapisano' contains "$(last_log)" "zapisano $first"
check 'plik stanu: result=ok' [ "$(status_field result)" = ok ]
check 'plik stanu: zapisano' [ "$(status_field message)" = "zapisano $first" ]
check 'nie zostawia plików tymczasowych' [ "$(dir_entries)" = 2 ]

echo '# drugi przebieg bez zmian w bazie'
lines_before=$(log_lines)
sleep 1
run_backup
check 'kończy się kodem 0' [ "$status" -eq 0 ]
check 'nie zapisuje drugiej kopii' [ "$(backup_count)" = 1 ]
check 'dopisuje do logu dokładnie jedną linię' [ "$(log_lines)" = $((lines_before + 1)) ]
check 'log: bez zmian' contains "$(last_log)" 'bez zmian'
check 'plik stanu: bez zmian' [ "$(status_field message)" = "bez zmian (najnowsza kopia $first)" ]
check 'nie zostawia plików tymczasowych' [ "$(dir_entries)" = 2 ]

echo '# przebieg po dodaniu wpisu'
first_sum=$(md5 "$BATCHBOOK_BACKUP_DIR/$first")
add_batch 'Nastaw po kopii'
sleep 1
run_backup
second=$(backups | tail -n 1)
check 'kończy się kodem 0' [ "$status" -eq 0 ]
check 'zapisuje nową kopię obok starej' [ "$(backup_count)" = 2 -a "$second" != "$first" ]
check 'nowa kopia jest najnowsza po nazwie' [ "$(backups | sort | tail -n 1)" = "$second" ]
check 'nowa kopia zawiera nowy wpis' [ "$(query_copy "$BATCHBOOK_BACKUP_DIR/$second" 'SELECT COUNT(*) FROM batch')" = 2 ]
check 'stara kopia jest nietknięta' [ "$(md5 "$BATCHBOOK_BACKUP_DIR/$first")" = "$first_sum" ]

echo '# wyjście skierowane do logu (jak w cronie)'
lines_before=$(log_lines)
sh "$script" >> "$BATCHBOOK_BACKUP_LOG" 2>&1
check 'dopisuje do logu dokładnie jedną linię' [ "$(log_lines)" = $((lines_before + 1)) ]

echo '# nieudany docker cp'
add_batch 'Nastaw przed nieudaną kopią'
mkdir -p "$work/bin"
cat > "$work/bin/docker" <<EOS
#!/bin/sh
if [ "\$1" = cp ]; then echo 'docker cp: symulowany błąd' >&2; exit 1; fi
exec $(command -v docker) "\$@"
EOS
chmod +x "$work/bin/docker"
count_before=$(backup_count)
real_path=$PATH
PATH=$work/bin:$PATH
run_backup
PATH=$real_path
check 'kończy się kodem różnym od 0' [ "$status" -ne 0 ]
check 'log: błąd docker cp' contains "$(last_log)" 'docker cp'
check 'plik stanu: result=error' [ "$(status_field result)" = error ]
check 'plik stanu: błąd docker cp' contains "$(status_field message)" 'docker cp'
check 'nie zapisuje kopii' [ "$(backup_count)" = "$count_before" ]
check 'nie zostawia plików tymczasowych w katalogu kopii' [ "$(dir_entries)" = 3 ]
check 'nie zostawia plików tymczasowych w kontenerze' [ -z "$(docker exec $app ls /tmp | grep batchbook-backup)" ]

echo '# brak kontenera aplikacji'
docker stop $app > /dev/null
count_before=$(backup_count)
run_backup
check 'kończy się kodem różnym od 0' [ "$status" -ne 0 ]
check 'mówi o błędzie na stderr' [ -n "$stderr" ]
check 'nie zapisuje kopii' [ "$(backup_count)" = "$count_before" ]
check 'dopisuje do logu linię z błędem' contains "$(last_log)" 'błąd'
check 'nie zostawia plików tymczasowych' [ "$(dir_entries)" = 3 ]

echo
if [ $failures -eq 0 ]; then echo 'Wszystkie testy przeszły.'; else echo "Nieudanych sprawdzeń: $failures"; exit 1; fi
