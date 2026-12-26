#!/bin/sh
# Test of the database backup script bin/backup-db.sh (#33). Runs in a docker:cli container
# with the Docker socket, on a temporary app container from the prod image
# and a backup directory inside the test container. Does not touch the server.
# How to run: README, "Database backups".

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
check() { # check <description> <command...>
    description=$1
    shift
    if "$@"; then ok "$description"; else not_ok "$description"; fi
}

backups() { ls "$BATCHBOOK_BACKUP_DIR" 2>/dev/null | grep '^app-[0-9]\{8\}-[0-9]\{6\}\.db$'; }
backup_count() { backups | wc -l | tr -d ' '; }
log_lines() { if [ -f "$BATCHBOOK_BACKUP_LOG" ]; then wc -l < "$BATCHBOOK_BACKUP_LOG" | tr -d ' '; else echo 0; fi; }
last_log() { tail -n 1 "$BATCHBOOK_BACKUP_LOG"; }
dir_entries() { ls -A "$BATCHBOOK_BACKUP_DIR" | wc -l | tr -d ' '; }
contains() { echo "$1" | grep -q "$2"; } # contains <text> <pattern>
md5() { md5sum "$1" | cut -d ' ' -f 1; }
# Backup status file in the app container (read by the "Service health" page, #42).
status_field() { docker exec $app sed -n "s/^$1=//p" /app/var/data/backup-status 2>/dev/null; }
status_at_valid() { status_field at | grep -q '^[0-9]\{4\}-[0-9]\{2\}-[0-9]\{2\}T[0-9]\{2\}:[0-9]\{2\}:[0-9]\{2\}[+-][0-9]\{4\}$'; }

run_backup() { # result in $status, $stdout, $stderr
    sh "$script" > "$work/out" 2> "$work/err"
    status=$?
    stdout=$(cat "$work/out")
    stderr=$(cat "$work/err")
}

sql() { docker exec $app php bin/console dbal:run-sql "$1" > /dev/null; }
add_batch() {
    sql "INSERT INTO batch (name, type, created_at) VALUES ('$1', 'wine', '2026-12-13 12:00:00')"
}

# Runs PHP on a copy inside the app container (the host has no sqlite3).
query_copy() { # query_copy <file> <sql>
    docker cp "$1" $app:/tmp/check.db > /dev/null
    docker exec $app php -r '$p = new PDO("sqlite:/tmp/check.db"); foreach ($p->query($argv[1]) as $r) { echo $r[0], "\n"; }' "$2"
}

echo "# starting the app container from image $image"
docker rm -f $app > /dev/null 2>&1
docker run -d --name $app -e APP_SECRET=test $image > /dev/null || exit 1
i=0
until docker exec $app php bin/console doctrine:migrations:up-to-date > /dev/null 2>&1; do
    i=$((i + 1))
    if [ $i -gt 60 ]; then echo "The app container did not start"; docker logs $app; exit 1; fi
    sleep 1
done
add_batch 'Batch before backup'

echo '# without the .batchbook-backup marker'
mkdir -p "$BATCHBOOK_BACKUP_DIR"
run_backup
check 'exits with a non-zero code' [ "$status" -ne 0 ]
check 'reports the missing marker on stderr' contains "$stderr" batchbook-backup
check 'creates no file in the backup directory' [ -z "$(ls -A "$BATCHBOOK_BACKUP_DIR")" ]
check 'appends an error line to the log' contains "$(last_log)" 'error: '
check 'status file: result=error' [ "$(status_field result)" = error ]
check 'status file: the reason with the missing marker' contains "$(status_field message)" batchbook-backup
check 'status file: time of the run YYYY-MM-DDTHH:MM:SS+ZZZZ' status_at_valid

echo '# first copy'
touch "$BATCHBOOK_BACKUP_DIR/.batchbook-backup"
run_backup
first=$(backups)
check 'exits with code 0' [ "$status" -eq 0 ]
check 'saves one copy app-YYYYMMDD-HHMMSS.db' [ "$(backup_count)" = 1 ]
check 'the copy passes PRAGMA integrity_check' [ "$(query_copy "$BATCHBOOK_BACKUP_DIR/$first" 'PRAGMA integrity_check')" = ok ]
check 'the copy contains the data from the moment of the backup' [ "$(query_copy "$BATCHBOOK_BACKUP_DIR/$first" 'SELECT name FROM batch')" = 'Batch before backup' ]
check 'log: saved' contains "$(last_log)" "saved $first"
check 'status file: result=ok' [ "$(status_field result)" = ok ]
check 'status file: saved' [ "$(status_field message)" = "saved $first" ]
check 'leaves no temporary files' [ "$(dir_entries)" = 2 ]

echo '# second run without changes in the database'
lines_before=$(log_lines)
sleep 1
run_backup
check 'exits with code 0' [ "$status" -eq 0 ]
check 'does not save a second copy' [ "$(backup_count)" = 1 ]
check 'appends exactly one line to the log' [ "$(log_lines)" = $((lines_before + 1)) ]
check 'log: no changes' contains "$(last_log)" 'no changes'
check 'status file: no changes' [ "$(status_field message)" = "no changes (latest copy $first)" ]
check 'leaves no temporary files' [ "$(dir_entries)" = 2 ]

echo '# run after adding a batch'
first_sum=$(md5 "$BATCHBOOK_BACKUP_DIR/$first")
add_batch 'Batch after backup'
sleep 1
run_backup
second=$(backups | tail -n 1)
check 'exits with code 0' [ "$status" -eq 0 ]
check 'saves a new copy next to the old one' [ "$(backup_count)" = 2 -a "$second" != "$first" ]
check 'the new copy is the latest by name' [ "$(backups | sort | tail -n 1)" = "$second" ]
check 'the new copy contains the new batch' [ "$(query_copy "$BATCHBOOK_BACKUP_DIR/$second" 'SELECT COUNT(*) FROM batch')" = 2 ]
check 'the old copy is untouched' [ "$(md5 "$BATCHBOOK_BACKUP_DIR/$first")" = "$first_sum" ]

echo '# output redirected to the log (as in cron)'
lines_before=$(log_lines)
sh "$script" >> "$BATCHBOOK_BACKUP_LOG" 2>&1
check 'appends exactly one line to the log' [ "$(log_lines)" = $((lines_before + 1)) ]

echo '# failed docker cp'
add_batch 'Batch before failed backup'
mkdir -p "$work/bin"
cat > "$work/bin/docker" <<EOS
#!/bin/sh
if [ "\$1" = cp ]; then echo 'docker cp: simulated failure' >&2; exit 1; fi
exec $(command -v docker) "\$@"
EOS
chmod +x "$work/bin/docker"
count_before=$(backup_count)
real_path=$PATH
PATH=$work/bin:$PATH
run_backup
PATH=$real_path
check 'exits with a non-zero code' [ "$status" -ne 0 ]
check 'log: docker cp error' contains "$(last_log)" 'docker cp'
check 'status file: result=error' [ "$(status_field result)" = error ]
check 'status file: docker cp error' contains "$(status_field message)" 'docker cp'
check 'does not save a copy' [ "$(backup_count)" = "$count_before" ]
check 'leaves no temporary files in the backup directory' [ "$(dir_entries)" = 3 ]
check 'leaves no temporary files in the container' [ -z "$(docker exec $app ls /tmp | grep batchbook-backup)" ]

echo '# no app container'
docker stop $app > /dev/null
count_before=$(backup_count)
run_backup
check 'exits with a non-zero code' [ "$status" -ne 0 ]
check 'reports the error on stderr' [ -n "$stderr" ]
check 'does not save a copy' [ "$(backup_count)" = "$count_before" ]
check 'appends an error line to the log' contains "$(last_log)" 'error: '
check 'leaves no temporary files' [ "$(dir_entries)" = 3 ]

echo
if [ $failures -eq 0 ]; then echo 'All tests passed.'; else echo "Failed checks: $failures"; exit 1; fi
